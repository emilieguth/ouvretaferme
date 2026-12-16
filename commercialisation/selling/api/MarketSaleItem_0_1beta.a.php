<?php
namespace selling;

/**
 * Les lignes d'une vente encaissée en caisse. Une ligne ne porte pas un produit du catalogue mais un
 * article du marché, désigné par 'parent' : un `unitPrice` nul prend le prix affiché à l'étal, et le
 * caissier ne saisit qu'une quantité. Tout le reste (nom, produit, TVA, unité, qualités) est repris de
 * l'article par Item::fillFromItem(), comme le fait ItemLib::checkNewItems() côté web.
 *
 * Retirer un article du panier se fait par DELETE : c'est le geste explicite qui correspond au champ
 * qu'on vide dans le formulaire de caisse.
 */
class MarketSaleItem_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'market';

	// Un groupe lit sans écrire les ventes et la caisse : l'inscription à une formation écrit seule la vente de la place (`ApiData::validateCommunityWrite()`)
	const COMMUNITY_WRITE = FALSE;

	public function __construct() {

		/**
		 * Pas de liste à plat : une ligne de caisse n'existe que dans son panier, et marketSale/{id}/itemsList
		 * la rend là où elle a un sens. Une liste de toutes les lignes encaissées de la structure ne
		 * correspondrait à aucun écran, et le cadrage par filtre pouvait s'oublier.
		 */

		/**
		 * Pas de modification : Item::acceptUpdate() refuse toute ligne de caisse, et le web ne fait pas
		 * autrement — reposter un article supprime sa ligne et la recrée (ItemLib::updateSaleCollection()).
		 * La création reprend ce geste, elle est donc idempotente par article : renvoyer le même article
		 * avec une autre quantité remplace la ligne au lieu d'en ajouter une seconde.
		 */
		$this->create('marketSaleItem');
		$this->read('marketSaleItem/{id}');
		$this->delete('marketSaleItem/{id}');

		// Un panier encaissé rend son contenu comme n'importe quelle autre ligne, cf Item_0_1betaApi :
		// la composition qui s'appliquait ce jour-là et le détail qu'elle a figé.
		$this->element(
			'selling\Item',
			fn(\ApiData $data, Item $e) => [
				'id', 'sale', 'parent', 'name', 'product', 'unit', 'packaging',
				'number', 'unitPrice', 'unitPriceInitial', 'price',
				'vatRate', 'nature', 'organic', 'qualities', 'status',
				...(($e['composition'] ?? new Sale())->notEmpty() ? ['composition', 'ingredients'] : [])
			],
			[
				'sale' => fn(\ApiData $data, Item $e) => $e['sale']->empty() ? NULL : $e['sale']['id'],
				'ingredients' => fn(\ApiData $data, Item $e) => $data->exportCollection($e['cItemIngredient'] ?? new \Collection()),
			],
			fn(Item $e) => $e['profile'] === Item::SALE_MARKET
		);

	}

	/**
	 * Le caissier ne construit que sa saisie : ItemLib::getPropertiesCreateMarketSale() porte la même
	 * liste que le formulaire web, et 'parent' s'y ajoute puisque l'API désigne l'article du marché au
	 * lieu de le tenir d'un champ caché.
	 */
	public function getPropertiesCreate(\ApiData $data): array {

		return ['parent', ...ItemLib::getPropertiesCreateMarketSale('api')];

	}

	/**
	 * La vente et l'article du marché sont chargés avant la construction : Item::acceptWrite() lit le
	 * statut de la vente, et fillFromItem() doit avoir posé la nature et la TVA avant que build() ne
	 * s'en serve. ModuleApi::load() appelle getNewElement() sans connaître le corps de la requête.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if($routeInfo['requestMethod'] !== 'POST') {
			return;
		}

		if(array_key_exists('sale', $data->body) === FALSE) {
			throw new \ApiException('Missing sale', 'missing_sale', 400);
		}

		$eSale = new SaleModel()
			->select(Sale::getSelection())
			->whereStructure($data->eStructure)
			->whereProfile(Sale::SALE_MARKET)
			->whereId($data->body['sale'])
			->get();

		if($eSale->empty()) {
			throw new \ApiException('Unknown sale', 'unknown_sale', 404);
		}

		$data->e['sale'] = $eSale;
		$data->e->fillFromSale();

		$eItemParent = $this->getNewModel($data)
			->select(Item::getSelection())
			->whereProfile(Item::MARKET)
			->whereSale($eSale['marketParent'])
			->whereId($data->body['parent'] ?? NULL)
			->get();

		if($eItemParent->empty()) {
			throw new \ApiException('Unknown parent item', 'unknown_parent', 404);
		}

		$data->e->fillFromItem($eItemParent);

		// Sans prix saisi, la ligne prend celui de l'étal, que le formulaire de caisse préremplit
		// (MarketUi::getSaleItemWithMerchant()). Les paliers de prix de l'article ne s'appliquent pas ici
		if(($data->body['unitPrice'] ?? NULL) === NULL) {
			$data->body['unitPrice'] = $eItemParent['unitPrice'];
			$data->body['unitPriceInitial'] = $eItemParent['unitPriceInitial'];
		}

		// Le même article ne tient qu'une ligne dans un panier : la précédente cède la place, comme
		// updateSaleCollection() supprime les lignes de même parent avant de recréer. La suppression part avant
		// la création, hors de sa transaction : une ligne refusée ensuite, par build() ou parce qu'un avoir
		// rendrait plus que sa vente (ItemLib::create()), laisse la vente sans la précédente. Elle écrit, et `ModuleApi`
		// jugerait la création après ce `load()` : le geste se juge avant elle.
		$this->validateGesture($data, $routeInfo);

		$cItemPrevious = $this->getNewModel($data)
			->select(Item::getSelection())
			->whereSale($eSale)
			->whereParent($eItemParent)
			->getCollection();

		foreach($cItemPrevious as $eItemPrevious) {
			ItemLib::delete($eItemPrevious);
		}

	}

	/**
	 * Le profil n'est pas filtré ici : load() y charge aussi l'article du marché, qui porte le profil
	 * MARKET. Les routes qui désignent une ligne le posent elles-mêmes.
	 */
	public function getNewModel(\ApiData $data): ItemModel {

		return new ItemModel()
			->whereStructure($data->eStructure)
			->whereIngredientOf(NULL);

	}

	public function getById(\ApiData $data): \Element {

		$e = parent::getById($data);

		if($e['profile'] !== Item::SALE_MARKET) {
			throw new \ApiException('Not found', 'not_found', 404);
		}

		return $e;

	}

	/**
	 * 'profile' est posé dès la construction, avant même que la vente ne soit connue : c'est lui que
	 * lit le prédicat de element(), et convertProperties() l'évalue sur cet élément neuf. ItemLib::prepareCreate()
	 * le repose ensuite depuis la vente, à l'identique.
	 */
	public function getNewElement(\ApiData $data): Item {

		return new Item([
			'structure' => $data->eStructure,
			'profile' => Item::SALE_MARKET,
			'sale' => new Sale(),
			'product' => new \product\Product()
		]);

	}

}
?>
