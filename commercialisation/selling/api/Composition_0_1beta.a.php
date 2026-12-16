<?php
namespace selling;

/**
 * Les compositions d'un panier : ce que contient un produit composé à partir d'une date donnée. Une
 * composition est une selling\Sale de profil COMPOSITION, rattachée à son produit par compositionOf,
 * et ses lignes sont les ingrédients du panier (cf CompositionItem_0_1betaApi).
 *
 * Elles se succèdent dans le temps sans se chevaucher : SaleLib::reorderComposition() referme la
 * précédente la veille de l'entrée en vigueur de la suivante, d'où un endAt calculé et jamais écrit.
 * Deux compositions ne peuvent pas commencer le même jour pour un même panier.
 *
 * Écrire une composition est rétroactif : SaleLib::recalculateComposition() réécrit les ingrédients
 * des lignes de vente déjà livrées dans la période qu'elle couvre, sauf celles d'une vente facturée,
 * qui gardent le contenu que porte leur facture. C'est pourquoi le produit ne se laisse plus toucher
 * passé trente jours (Sale::testWriteComposition(), SellingSetting::COMPOSITION_LOCKED), délai au-delà
 * duquel création, modification et suppression sont toutes refusées, comme dans le web.
 */
class Composition_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'products';

	public function __construct() {

		$this->list(
			'compositionList',
			[
				'?product' => Sale::getValidator('compositionOf'),
				'?deliveredAtFrom' => new \FilterValidator('date'),
				'?deliveredAtTo' => new \FilterValidator('date'),
			]
		);

		/**
		 * Le panier est désigné par 'product' et chargé avant la construction, comme saleItem désigne sa
		 * vente : 'customer.check' en a besoin pour dériver le type de vente et la TVA de la composition.
		 * Les ingrédients s'envoient dans le même appel par 'productsList', comme pour une vente.
		 */
		$this->create('composition');
		$this->read('composition/{id}');

		/**
		 * Une composition ne porte que sa date d'entrée en vigueur : la date de fin est calculée, et il
		 * n'y a ici ni client, ni remise, ni livraison. Déplacer une composition rouvre la précédente
		 * d'autant, SaleLib::update() rappelant reorderComposition().
		 */
		$this->update('composition/{id}');

		/**
		 * Supprimer une composition rend sa période à celle qui la précède, et les ventes déjà livrées
		 * dans cette période reprennent le contenu de celle-ci. Sale::acceptDelete() porte déjà le délai
		 * de trente jours.
		 */
		$this->delete('composition/{id}');

		// Les ingrédients accompagnent déjà composition/{id} : cette liste sert à les paginer.
		$this->listBy('composition/{id}/itemsList', fn(\ApiData $data) => new ItemModel()
			->whereStructure($data->eStructure)
			->whereSale($data->e));

		/**
		 * Ajouter des ingrédients à une composition existante, en un seul recalcul pour tout le lot —
		 * le pendant de sale/{id}/addProducts. Un panier ne peut pas en contenir un autre : c'est la
		 * garde 'product.composition' de Item, posée pour les deux chemins.
		 */
		$this->requestPatch('composition/{id}/addProducts', [], function(\ApiData $data) {

			if($data->e->acceptCreateItems() === FALSE) {
				throw new \ApiException('Can not add products to this composition', 'accept_create_items', 412);
			}

			$fw = new \FailWatch();

			$cItem = ItemLib::buildFromInput($data->e, $data->body, TRUE, 'api');

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			ItemLib::createCollection($data->e, $cItem);

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Une composition n'est pas une vente : ni client, ni remise, ni règlement, ni document. Elle
		 * garde ses totaux, qui disent le prix du panier tel que ses ingrédients le composent.
		 *
		 * 'product' et 'endAt' portent les noms du produit qu'ils décrivent plutôt que ceux du modèle :
		 * l'un et l'autre sont en lecture seule, le premier étant posé à la création par la route, le
		 * second calculé.
		 */
		$this->element(
			'selling\Sale',
			fn(\ApiData $data) => [
				'id', 'product', 'deliveredAt', 'endAt',
				'type', 'taxes', 'hasVat',
				'priceExcludingVat', 'priceIncludingVat', 'vat',
				'itemsCount', 'organic', 'conversion', 'nature',
				...($this->isList($data) ? [] : ['items'])
			],
			[
				'product' => fn(\ApiData $data, Sale $e) => $e['compositionOf']->empty() ? NULL : $e['compositionOf']['id'],
				'endAt' => fn(\ApiData $data, Sale $e) => $e['compositionEndAt'],
				'itemsCount' => fn(\ApiData $data, Sale $e) => $e['items'],
				'items' => fn(\ApiData $data, Sale $e) => $data->exportCollection($e['cItem']),
			],
			fn(Sale $e) => $e['profile'] === Sale::COMPOSITION
		);

	}

	/**
	 * Le test est ici et non dans la closure de element() : ApiDocLib::getObjectFields() lit le source
	 * de celle-ci et prend toute chaîne entre apostrophes pour un nom de champ, si bien que 'List' et
	 * 'requestRoute' finissaient publiés comme propriétés du schéma.
	 */
	private function isList(\ApiData $data): bool {

		return str_ends_with($data->routeInfo['requestRoute'], 'List');

	}

	/**
	 * Les ingrédients n'accompagnent que la composition désignée, comme les lignes d'une vente : la
	 * liste en porterait autant que de compositions.
	 */
	public function getSelection(\ModuleModel $m): array {

		return parent::getSelection($m) + [
			'cItem' => ItemLib::delegateBySale()
		];

	}

	public function getList(\ApiData $data): SaleModel {

		return $this->getNewModel($data)
			->whereCompositionOf(fn() => $data->get('product'), if: $data->exists('product'))
			->whereDeliveredAt('>=', fn() => $data->get('deliveredAtFrom'), if: $data->exists('deliveredAtFrom'))
			->whereDeliveredAt('<=', fn() => $data->get('deliveredAtTo'), if: $data->exists('deliveredAtTo'));

	}

	public function getNewModel(\ApiData $data): SaleModel {

		return new SaleModel()
			->whereStructure($data->eStructure)
			->whereProfile(Sale::COMPOSITION);

	}

	/**
	 * Le panier est chargé avant la construction : 'customer.check' lit compositionOf['private'] pour en
	 * dériver le type de vente, et ModuleApi::load() appelle getNewElement() sans connaître le corps de
	 * la requête.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if($routeInfo['requestMethod'] !== 'POST') {
			return;
		}

		if(array_key_exists('product', $data->body) === FALSE) {
			throw new \ApiException('Missing product', 'missing_product', 400);
		}

		$eProduct = new \product\ProductModel()
			->select(\product\Product::getSelection())
			->whereStructure($data->eStructure)
			->whereProfile('IN', \product\Product::COMPOSED)
			->whereId($data->body['product'])
			->get();

		if($eProduct->empty()) {
			throw new \ApiException('Unknown product', 'unknown_product', 404);
		}

		$data->e['compositionOf'] = $eProduct;

		// Une composition n'a pas de client : c'est 'customer.check' qui en dérive le type, les taxes et
		// la TVA, comme le formulaire web les dérive avant de l'afficher (sale.p.php). Le corps n'a donc
		// pas à porter le champ, et une valeur qu'il porterait quand même n'aurait pas de sens.
		$data->body['customer'] = NULL;

	}

	/**
	 * 'source' vaut sale-direct dès la construction, comme pour une vente ordinaire : une composition
	 * ne se remplit pas depuis un catalogue (Sale::acceptCatalog() vaut isMarket()). 'shop' et 'shopDate'
	 * sont attendus vides par les callbacks de date et par ItemLib::prepareCreate().
	 */
	public function getNewElement(\ApiData $data): Sale {

		return new Sale([
			'structure' => $data->eStructure,
			'profile' => Sale::COMPOSITION,
			'source' => 'sale-direct',
			'compositionOf' => new \product\Product(),
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date()
		]);

	}

}
?>
