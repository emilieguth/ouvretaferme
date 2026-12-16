<?php
namespace selling;

/**
 * Ce que la fiche et la liste des produits montrent des ventes, des prix personnalisés et des
 * compositions vendues. La donnée est posée par ProductLib::loadDisplay() pour la fiche,
 * AnalyzeLib::getProductListSelection() pour la liste, et VariantLib::getGridDivergences() de
 * base/product pour les prix à unifier d'une famille.
 */
class ProductUi {

	public static function getTitleTools(\product\Product $eProduct): string {

		if($eProduct['switchComposition'] === FALSE) {
			return '';
		}

		return SaleUi::getCompositionSwitch($eProduct['structure'], 'btn-outline-secondary');

	}

	public static function getAnalyze(\product\Product $eProduct): string {

		if(
			$eProduct['structure']->canAnalyzeProduction() === FALSE or
			$eProduct['cItemYear']->empty()
		) {
			return '';
		}

		return AnalyzeUi::getRecordFoot($eProduct['cItemYear'], fn(int $year) => '/selling/product:analyze?id='.$eProduct['id'].'&year='.$year, share: TRUE);

	}

	public static function getTabsBefore(\product\Product $eProduct): array {

		if($eProduct->isComposed() === FALSE) {
			return [];
		}

		return [[
			'id' => 'product-composition',
			'label' => s("Composition"),
			'panel' => $eProduct['cSaleComposition']->empty() ?
				self::getEmptyComposition($eProduct) :
				self::getComposition($eProduct)
		]];

	}

	/**
	 * Une composition est une vente (`Sale::acceptCreate()`) : une structure qui n'a pas répondu à la
	 * question de la TVA ne peut pas en créer, et le formulaire refuserait l'ouverture.
	 */
	private static function acceptCreateComposition(\product\Product $eProduct): bool {
		return new Sale(['structure' => $eProduct['structure']])->acceptCreate();
	}

	public static function getGrid(\product\Product $eProduct): string {

		// L'onglet « Prix par client » nomme la grille qu'il porte. En prix par variante, elle suit les variantes
		// dans leur onglet, qui ne la nomme pas, et garde son titre (\product\ProductUi::getTabs()).
		if($eProduct['variants'] > 0) {
			return new GridUi()->getGridByProduct($eProduct, $eProduct['cGrid'], $eProduct['cProductVariant'], title: ($eProduct['priceMode'] === \product\Product::VARIANT));
		} else {
			return new GridUi()->getGridByProduct($eProduct, $eProduct['cGrid'], title: FALSE);
		}

	}

	public static function getTabsAfter(\product\Product $eProduct): array {

		$tabs = [];

		if($eProduct['cItemSale']->notEmpty()) {

			// Les ventes par année, celles de la famille sur un principal, sont au pied de la fiche (getAnalyze()).
			$tabs[] = [
				'id' => 'product-sales',
				'label' => s("Ventes"),
				'panel' => new ItemUi()->getByProduct($eProduct['cItemSale'])
			];

		}

		if($eProduct['cItemPurchase']->notEmpty()) {

			$tabs[] = [
				'id' => 'product-purchases',
				'label' => s("Achats"),
				'panel' => new ItemUi()->getByProduct($eProduct['cItemPurchase'])
			];

		}

		return $tabs;

	}

	// Les deux cellules de la colonne Ventes de la liste, l'année en cours puis la précédente.
	public static function getListTurnover(\structure\Structure $eStructure, \product\Product $eProduct): string {

		$eItemTotal = $eProduct['eItemTotal'];

		$h = '';

		foreach([
			'year' => ['', \Clock::year()],
			'yearBefore' => [' customer-item-year-before', \Clock::year() - 1]
		] as $property => [$class, $year]) {

			$h .= '<td class="text-end t-highlight hide-lg-down'.$class.'">';
				if($eItemTotal->notEmpty() and $eItemTotal[$property]) {
					$amount = \util\TextUi::money($eItemTotal[$property], precision: 0);
					$h .= $eStructure->canAnalyzeProduction() ? '<a href="/selling/product:analyze?id='.$eProduct['id'].'&year='.$year.'">'.$amount.'</a>' : $amount;
				} else {
					$h .= '-';
				}
			$h .= '</td>';

		}

		return $h;

	}

	// En prix par variante, c'est ici que le prix personnalisé se crée : la section Prix personnalisés
	// de la fiche a perdu son propre bouton pour ce régime, deux entrées pour le même geste étant le
	// défaut que ce retour corrige (2026-09-04).
	public static function getVariantEntries(\product\Product $eProduct, \product\Product $eProductVariant): string {

		if(
			$eProduct['priceMode'] !== \product\Product::VARIANT or
			$eProductVariant->acceptSell() === FALSE
		) {
			return '';
		}

		return '<a href="/selling/grid:create?structure='.$eProductVariant['structure']['id'].'&product='.$eProductVariant['id'].'" class="dropdown-item">'.s("Ajouter un prix personnalisé par client").'</a>';

	}

	public static function getUnifyTarget(array $divergence): string {

		return $divergence['eCustomer']->notEmpty() ?
			CustomerUi::link($divergence['eCustomer']) :
			CustomerGroupUi::link($divergence['eCustomerGroup']);

	}

	private static function getEmptyComposition(\product\Product $eProduct): string {

		if(self::acceptCreateComposition($eProduct) === FALSE) {

			$h = '<h3>'.s("Informations requises par rapport à la TVA pour votre structure").'</h3>';
			$h .= new \structure\ConfigurationUi()->updateVat($eProduct['structure'], new \Collection());

			return $h;

		}

		return BasketUi::getEmptyComposition($eProduct, TRUE);

	}

	/**
	 * Les gestes de la page Paniers, en miroir : un panier actif se gère aussi dans Paniers, où mène le geste du bord
	 * droit (retour du 2026-12-05).
	 */
	private static function getComposition(\product\Product $eProduct): string {

		$end = ($eProduct->isBasket() and $eProduct['status'] === \product\Product::ACTIVE) ?
			'<a href="'.BasketUi::url($eProduct['structure'], $eProduct).'" class="btn btn-outline-secondary">'.\main\DesignUi::getGestureLabel('basket', s("Paniers")).'</a>' :
			'';

		$h = BasketUi::getGestures($eProduct, self::acceptCreateComposition($eProduct), $end);
		$h .= BasketUi::getCompositionList($eProduct);

		return $h;

	}

}
?>
