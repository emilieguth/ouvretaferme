<?php
namespace catalog;

/**
 * Uniquement les offres rattachées à un catalogue (catalog\Catalog) — les offres liées à une
 * date de vente (shop\Date) restent hors périmètre.
 */
class Offer_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'shops';

	public function __construct() {

		$this->list(
			'catalogOfferList',
			[
				'catalog' => Offer::getValidator('catalog'),
				'?status' => Offer::getValidator('status'),
			]
		);

		$this->create('catalogOffer', function(\ApiData $data, array $properties) {

			$fw = new \FailWatch();

			$l = new \PropertyList('create', 'api');

			$body = $this->convertProperties($data, $properties, $l);

			$data->e->build($properties, $body, $l);

			if($fw->ko()) {
				return;
			}

			// 'catalog'/'product' ne sont délégués que par leur id après build() (comme toute
			// propriété déléguée non sous-sélectionnée) : recharger explicitement ce dont
			// doCreate()/OfferLib::create() a besoin (type du catalogue, prix {type}Price du
			// produit pour calculer priceSource, ses paliers {type}PriceSteps que reprend une
			// ligne au prix du produit, `variants` et `priceMode` pour savoir si la ligne est
			// une tête de famille et ce qu'elle porte alors).
			Catalog::model()->select('type')->get($data->e['catalog']);
			\product\Product::model()->select('proPrice', 'proPriceInitial', 'proPriceSteps', 'privatePrice', 'privatePriceInitial', 'privatePriceSteps', 'variants', 'priceMode')->get($data->e['product']);

			$data->e['date'] = new \shop\Date();
			$data->e['type'] = $data->e['catalog']['type'];

		});

		$this->read('catalogOffer/{id}');
		$this->update('catalogOffer/{id}');
		$this->delete('catalogOffer/{id}');

		$this->element(
			'catalog\Offer',
			fn() => [
				'id',
				'catalog', 'product', 'packaging',
				'promotion', 'promotionCustom',
				'priceSource', 'price', 'priceInitial', 'priceSteps',
				'limitMin', 'limitMax', 'limitStartAt', 'limitEndAt',
				'available', 'status'
			]
		);

	}

	// Lecture allégée : Offer::getSelection() embarque tout le produit/catalogue/date pour
	// l'affichage interne (cf module/Offer.e.php) — inutile ici, exportElement() n'en extrait
	// que l'id par défaut (pas de correlation dessus).
	//
	// Le produit fait exception : OfferLib::update() et delete() interrogent Offer::isFamily() et le
	// rattachement de la ligne à sa famille, tous deux lus sur lui. Sans la sous-sélection, `product`
	// est une propriété déléguée nue et la lecture rend NULL en émettant un avertissement — une tête
	// écrite par l'API passerait alors pour une offre ordinaire.
	public function getSelection(\ModuleModel $m): array {
		return OfferElement::getSelection() + ['product' => ['variants', 'priceMode', 'privatePrice', 'proPrice', 'variantOf' => ['priceMode', 'privatePrice', 'proPrice']]];
	}

	public function getList(\ApiData $data): OfferModel {

		return $this->getNewModel($data)
			->whereCatalog(fn() => $data->get('catalog'))
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'));

	}

	public function getNewModel(\ApiData $data): OfferModel {

		// La tête de famille d'un catalogue n'est pas une offre de l'API : elle porte un contenant,
		// qui ne se vend jamais, et l'API n'a rien à en faire tant que le lot 6 ne lui a pas dessiné
		// sa forme. Posé ici et non sur getList() : les quatre verbes partagent ce modèle, et un
		// DELETE sur l'id d'une tête que la liste ne donne pas retirait trois lignes de catalogue.
		//
		// Par la liste des contenants et non par une jointure : la jointure rendait `structure`
		// ambigu, et elle produit des doublons invisibles dans une collection indexée par id mais
		// bien comptés par count() et la pagination. La liste est bornée par construction — un
		// contenant par famille, 35 dans toute la base de dev, 14 produits par structure en moyenne
		// et 1 120 au maximum en production.
		//
		// `new ProductModel()` et non le singleton : cette lecture s'intercale dans la construction
		// de la requête rendue à l'appelant.
		$productPrincipalIds = new \product\ProductModel()
			->select('id')
			->whereStructure($data->eStructure)
			->whereVariants('>', 0)
			->getColumn('id');

		// Le `if:` n'est pas une précaution : sur une liste vide, le cadriciel rend `(0)` comme
		// condition entière (framework/core/Module.php:1236-1240), pour `NOT IN` comme pour `IN`.
		// Sans lui, une structure sans famille n'exclut pas rien, elle n'expose rien.
		return new OfferModel()
			->whereStructure($data->eStructure)
			->whereProduct('NOT IN', $productPrincipalIds, if: $productPrincipalIds !== []);

	}

	public function getNewElement(\ApiData $data): Offer {

		return new Offer([
			'structure' => $data->eStructure
		]);

	}

}
?>
