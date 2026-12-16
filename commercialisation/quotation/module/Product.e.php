<?php
namespace quotation;

class Product extends ProductElement {

	public function canRead(): bool {
		return TRUE;
	}

	/**
	 * Le rattachement d'un produit à une cotation.
	 *
	 * Tout passe par ici, page comme API : la légitimité du produit (il appartient
	 * bien à la structure), celle de la cotation (elle est proposée à la
	 * structure) et le statut recevable. Vérifier ces trois choses dans la page les
	 * ferait diverger dès la première route qui ne serait pas la page.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('product')
			->addAfterCheck('sellable', function(\product\Product $eProduct): bool {

				// La structure est celle du rattachement, jamais celle postée : un
				// identifiant de produit se forge, et rattacher le produit d'une autre
				// structure ferait entrer son tarif dans un prix qui ne lui appartient pas.
				//
				// La production seule. Le prix d'un produit acheté pour être revendu porte
				// une marge de négoce et ne dit rien de ce que la structure produit ; un
				// produit sans distribution renseignée ne dit pas laquelle des deux il est.
				// La règle ne vivait que dans `QuotationLib::attachStructure()` — la liste
				// de rattachement à la main et l'autocomplétion l'ignoraient, et 508
				// produits en revente étaient à un clic d'entrer dans un prix. Ici elle
				// couvre les trois portes, page et API comprises.
				// `plant` avec sa référence : la règle d'espèce ci-dessous compare l'espèce
				// du produit — locale à la structure — à celle de la cotation, qui vient du
				// catalogue de base. Seule la référence les met sur le même plan.
				//
				// Un principal à variantes ne se vend pas (`Product::acceptSell()`), il n'a
				// donc aucun prix propre à relever ; son profil et son espèce étant propagés
				// à sa famille, il entrerait sinon comme une ligne fantôme à côté de ses
				// propres variantes. La condition est ici et pas seulement dans les
				// lectures : `ModuleApi` n'appelle que `build()`.
				$found = \product\Product::model()
					->select(['id', 'name', 'structure', 'plant', 'unit' => ['id', 'fqn', 'singular']])
					->whereStructure($this['structure'])
					->whereStatus(\product\Product::ACTIVE)
					->whereDistribution(\product\Product::PRODUCTION)
					->whereVariants(0)
					->get($eProduct);

				// L'espèce se lit dans la base de la structure du rattachement, qui n'est pas forcément celle connectée
				if($found) {
					\product\ProductLib::fillPlants(new \Collection([$eProduct]), ['name', 'reference']);
				}

				return $found;

			});

		$l->property('quotation')
			->addAfterCheck('active', function(Quotation $eQuotation): bool {

				// La cotation propre à un groupe que la structure n'alimente pas s'arrête ici,
				// avant `checkUnit()` et `checkPlant()`, dont les refus diraient son unité et son
				// espèce. L'unité relue porte `fqn`, que compare la coupure du suivi, et
				// `singular`, que nomme le refus d'une unité incompatible.
				$eQuotationActive = SuggestionLib::getActiveById($this['structure'], $eQuotation['id']);

				if($eQuotationActive->empty()) {
					return FALSE;
				}

				$eQuotation->merge($eQuotationActive);

				return TRUE;

			});

		$l->property('status')
			->replaceCheck(function(string $status): bool {

				// SUGGESTED ne se pose pas de l'extérieur : c'est le rattachement
				// automatique qui propose, l'utilisateur ne fait qu'accepter ou écarter.
				return in_array($status, [Product::ACCEPTED, Product::REFUSED], TRUE);

			});

	}

	public function build(array $properties, array $input, \PropertyList $l = new \PropertyList()): void {

		parent::build($properties, $input, $l);

		self::checkUnit($this);
		self::checkPlant($this);

	}

	/**
	 * L'unité du produit doit se ramener à celle de la cotation.
	 *
	 * Après `parent::build()` et non dans un `setCallback` : la règle porte sur le
	 * **couple**, et un callback ne voit qu'une propriété — celle du produit est
	 * appelée avant que la cotation ne soit posée, et l'inverse selon l'ordre du
	 * tableau reçu.
	 *
	 * Un produit vendu à la botte sur une cotation au kilo était accepté sans un
	 * mot, puis écarté silencieusement du calcul : le panneau le montrait rattaché,
	 * la ligne se comportait comme s'il ne l'était pas. Mesuré avant la règle :
	 * 6 819 rattachements sur 29 947 dans ce cas.
	 *
	 * Ne dit rien quand l'un des deux manque : c'est alors une construction
	 * partielle — `buildIndex(['product'], …)` du panneau — et l'autre moitié sera
	 * validée à la création.
	 */
	/**
	 * L'espèce du produit doit être celle de la cotation.
	 *
	 * Même forme que `checkUnit()` et pour la même raison : la règle porte sur le
	 * **couple**, qu'un callback de propriété ne voit jamais en entier.
	 *
	 * Trois situations, deux réponses. Le produit dont l'espèce se ramène à une
	 * autre que celle de la cotation est refusé : mesuré avant la règle, 79
	 * rattachements dans ce cas, de la cébette rangée sous Oignon jusqu'à un
	 * « Carottes bottes » rangé sous Oignon. Le produit **sans espèce** et celui
	 * dont l'espèce n'est rattachée à aucune référence passent : la comparaison n'a
	 * alors rien à comparer, et 1 732 + 142 rattachements en dépendent — les
	 * refuser reviendrait à punir un référentiel incomplet.
	 */
	private static function checkPlant(self $eQuotationProduct): void {

		if(
			$eQuotationProduct->offsetExists('product') === FALSE or
			$eQuotationProduct->offsetExists('quotation') === FALSE or
			$eQuotationProduct['product']->empty() or
			$eQuotationProduct['quotation']->empty()
		) {
			return;
		}

		if(($eQuotationProduct['status'] ?? Product::ACCEPTED) === Product::REFUSED) {
			return;
		}

		$ePlant = $eQuotationProduct['product']['plant'];

		if($ePlant->empty() or $ePlant['reference']->empty()) {
			return;
		}

		if(self::acceptPlant($ePlant['reference']['id'], $eQuotationProduct['quotation'])) {
			return;
		}

		\Fail::log('quotation\Product::plant.check', [
			'product' => $ePlant['name'] ?? NULL,
		]);

	}

	public static function acceptPlant(?int $plantReferenceId, Quotation $eQuotation): bool {

		if($plantReferenceId === NULL) {
			return TRUE;
		}

		return ($eQuotation['plant']->notEmpty() and $eQuotation['plant']['id'] === $plantReferenceId);

	}

	private static function checkUnit(self $eQuotationProduct): void {

		if(
			$eQuotationProduct->offsetExists('product') === FALSE or
			$eQuotationProduct->offsetExists('quotation') === FALSE or
			$eQuotationProduct['product']->empty() or
			$eQuotationProduct['quotation']->empty()
		) {
			return;
		}

		// Un refus n'a pas à être convertible : c'est justement ce qu'on retire.
		if(($eQuotationProduct['status'] ?? Product::ACCEPTED) === Product::REFUSED) {
			return;
		}

		$convertible = SuggestionLib::isConvertible(
			SuggestionLib::getUnitFqn($eQuotationProduct['product']['unit']),
			$eQuotationProduct['quotation']['unit']['fqn']
		);

		if($convertible === FALSE) {
			\Fail::log('quotation\Product::unit.check', [
				'product' => $eQuotationProduct['product']['unit']['singular'] ?? NULL,
				'quotation' => $eQuotationProduct['quotation']['unit']['singular'] ?? NULL,
			]);
		}

	}

}
?>
