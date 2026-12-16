<?php
namespace selling;

/**
 * Les ingrédients d'une composition : ce que contient un panier à partir d'une date donnée. Une ligne
 * porte un produit du catalogue, avec sa quantité et le prix qu'elle représente dans le panier.
 *
 * Elle ne se confond pas avec l'ingrédient figé dans une vente : celui-ci est une copie, faite au
 * moment où le panier est vendu et répartie au prorata du prix payé (ItemLib::buildIngredients()). Il
 * se lit sous la ligne de vente qui le porte, jamais ici.
 *
 * Un panier ne peut pas en contenir un autre (garde 'product.composition'), et rien ne s'y écrit
 * passé le délai de trente jours que porte Item::acceptWrite() via Sale::acceptUpdateComposition().
 */
class CompositionItem_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'products';

	public function __construct() {

		/**
		 * Pas de liste à plat : un ingrédient n'existe que dans sa composition, et
		 * composition/{id}/itemsList le rend là où il a un sens.
		 */
		$this->create('compositionItem');
		$this->read('compositionItem/{id}');
		$this->update('compositionItem/{id}');
		$this->delete('compositionItem/{id}');

		/**
		 * Un panier n'est ni facturé ni livré : ses lignes n'ont ni compte comptable — Item::acceptWriteAccounting()
		 * ne retient que les ventes et les marchés — ni avancement propre, le statut d'une composition
		 * ne bougeant jamais.
		 */
		$this->element(
			'selling\Item',
			fn(\ApiData $data) => [
				'id', 'name', 'reference', 'additional',
				'product', 'unit', 'packaging', 'number',
				'unitPrice', 'unitPriceInitial', 'price', 'priceInitial',
				'vatRate', 'vatCode',
				'nature', 'organic', 'qualities', 'origin'
			],
			[],
			fn(Item $e) => $e['profile'] === Item::COMPOSITION
		);

	}

	/**
	 * La composition est chargée avant la construction : Item::acceptWrite() lit son délai d'écriture,
	 * et ItemLib::prepareCreate() en tire la date, le type et la TVA de la ligne. ModuleApi::load()
	 * appelle getNewElement() sans connaître le corps de la requête.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if($routeInfo['requestMethod'] !== 'POST') {
			return;
		}

		if(array_key_exists('composition', $data->body) === FALSE) {
			throw new \ApiException('Missing composition', 'missing_composition', 400);
		}

		$eSale = new SaleModel()
			->select(Sale::getSelection())
			->whereStructure($data->eStructure)
			->whereProfile(Sale::COMPOSITION)
			->whereId($data->body['composition'])
			->get();

		if($eSale->empty()) {
			throw new \ApiException('Unknown composition', 'unknown_composition', 404);
		}

		$data->e['sale'] = $eSale;
		$data->e->fillFromSale();

	}

	public function getNewModel(\ApiData $data): ItemModel {

		return new ItemModel()
			->whereStructure($data->eStructure)
			->whereProfile(Item::COMPOSITION);

	}

	/**
	 * 'profile' est posé dès la construction : c'est lui que lit le prédicat de element(), et
	 * convertProperties() l'évalue sur cet élément neuf. ItemLib::prepareCreate() le repose ensuite
	 * depuis la composition, à l'identique. 'product' est attendu vide par Item::isShipping(), que
	 * traverse acceptCreate().
	 */
	public function getNewElement(\ApiData $data): Item {

		return new Item([
			'structure' => $data->eStructure,
			'profile' => Item::COMPOSITION,
			'sale' => new Sale(),
			'product' => new \product\Product()
		]);

	}

}
?>
