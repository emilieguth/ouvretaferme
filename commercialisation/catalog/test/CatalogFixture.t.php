<?php
namespace catalog;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';
require_once __DIR__.'/../../quotation/test/QuotationBaseFixture.php';

/**
 * Décor commun des tests d'API du catalogue : produits, offres, boutiques, clients, ventes, stock,
 * cotations. Tout ce que les fichiers du lot empruntaient à la base de dev par un identifiant
 * (unité 374, produit 1, boutique 34, client 13, vente 316200...) est posé ici, dans la transaction
 * de la méthode, et emporté par le rollback du `tearDown()`.
 *
 * Doctrine : un test pose l'état sur lequel il porte, il ne le cherche pas. Ce décor ne lit sans
 * poser que ce qui identifie la structure hôte et le référentiel partagé : les unités de la
 * structure par leur `fqn`, son administrateur par le porteur du jeton de dev, la TVA par son taux, l'espèce
 * partagée par son `fqn` (`reference\Plant`). La cotation partagée se lit par son nom, et se pose quand la base
 * ne la porte pas. Chaque lecture qui peut ne rien trouver se déclare par une assertion qui nomme le cas, ou
 * par une garde `requireXxx()`.
 *
 * Les couches sont paresseuses (`once()`) et le sac est vidé dans `setUp()` : `\Test` garde l'objet
 * d'une méthode à l'autre, et une ligne créée dans une transaction annulée n'existe plus dans la
 * suivante.
 *
 * Toutes les écritures passent par la connexion de la base commune, la seule que la transaction
 * du test couvre. Le décor lit et écrit sous la structure dont il touche les lignes, comme le
 * produit une fois une page ouverte : celle du test en `setUp()`, une autre par `inStructure()`.
 * L'une et l'autre s'ouvrent sans migration, une écriture que le décor n'éprouve pas : `SaleLib::create()` et
 * `CustomerLib::create()` connectent la structure du document, mais s'arrêtent sur celle qui est
 * déjà ouverte.
 */
abstract class CatalogFixtureTest extends \dev\ApiTest {

	use \structure\StructureConnectionFixture;
	use \quotation\QuotationBaseFixture;

	private array $fixtures = [];

	public function init(): void {

		parent::init();

		$this->setAdminOnline();

	}

	/**
	 * La structure du test est rouverte à chaque méthode : la précédente, ou un fichier joué avant dans le même
	 * processus, peut en avoir ouvert une autre ou n'en avoir laissé aucune.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->fixtures = [];

		$this->openStructure($this->eStructure);

	}

	protected function once(string $key, \Closure $build): mixed {
		return $this->fixtures[$key] ??= $build();
	}

	/**
	 * Un test n'a personne en ligne, quand plusieurs écritures datent leur geste de l'utilisateur
	 * connecté (`createdBy` d'une boutique, d'un catalogue, d'une offre) : le porteur du jeton de dev
	 * le porte.
	 */
	protected function setAdminOnline(): void {
		\user\ConnectionLib::setOnline($this->getAdmin());
	}

	/**
	 * La TVA d'un produit est un index dans la table des taux du pays (`ProductSetting::getVatRates()`),
	 * une table de code et non une ligne de la base : le décor la nomme par son taux.
	 */
	protected function getVat(float $rate = 5.5): int {

		$vat = array_search($rate, \product\ProductSetting::getVatRates($this->eStructure));

		$this->assertTrue($vat !== FALSE, 'le pays de la structure '.static::STRUCTURE.' connaît le taux de TVA '.$rate.' %');

		return (int)$vat;

	}

	/**
	 * Les unités d'une structure naissent avec elle et la production les lit par leur `fqn`
	 * (`UnitLib::getOneByStructure()` depuis `StockLib`, `SuggestionLib::UNITS` pour les cotations,
	 * les conversions de `UnitLib::getConversion()`). Une unité posée sous un autre nom ne serait
	 * pas celle que la production trouve, et une seconde `kg` est interdite par le schéma
	 * (UNIQUE structure, singular) : le décor lit celle de la structure et déclare son absence.
	 */
	protected function getUnit(string $fqn): \product\Unit {

		return $this->once('unit-'.$fqn, function() use ($fqn) {

			$eUnit = \product\UnitLib::getOneByStructure($this->eStructure, $fqn);

			$this->assertTrue($eUnit->notEmpty(), 'la structure '.static::STRUCTURE.' porte une unité « '.$fqn.' »');

			return $eUnit;

		});

	}

	protected function getUnitKg(): \product\Unit {
		return $this->getUnit('kg');
	}

	protected function getUnitPiece(): \product\Unit {
		return $this->getUnit('one');
	}

	/** Convertible avec le kilo, facteur 0,5. */
	protected function getUnitGram500(): \product\Unit {
		return $this->getUnit('gram-500');
	}

	/** Ne se convertit qu'avec elle-même. */
	protected function getUnitBunch(): \product\Unit {
		return $this->getUnit('bunch');
	}

	/**
	 * N'importe quelle autre structure convient, seule son identité compte : la clé étrangère du
	 * témoin demande qu'elle existe, et rien ne s'y écrit. Le cas se déclare si la base n'en porte
	 * aucune.
	 */
	protected function getStructureForeign(): \structure\Structure {

		return $this->once('structureForeign', fn() => \structure\Structure::model()
			->select(['id'])
			->whereId('!=', static::STRUCTURE)
			->sort(['id' => SORT_ASC])
			->get());

	}

	protected function requireStructureForeign(): bool {
		return $this->assertTrue($this->getStructureForeign()->notEmpty(), 'la base porte une autre structure que la '.static::STRUCTURE.', pour y poser un témoin');
	}

	/**
	 * Une unité propre à une structure, sans `fqn` : ce qu'un utilisateur ajoute à la main dans sa
	 * configuration. Le singulier tient dans les quinze caractères du schéma, et c'est lui que
	 * l'import CSV compare, en minuscules.
	 */
	protected function createUnit(string $singular, \structure\Structure $eStructure = new \structure\Structure()): \product\Unit {

		if($eStructure->empty()) {
			$eStructure = $this->eStructure;
		}

		$eUnit = new \product\Unit([
			'structure' => $eStructure,
			'singular' => $singular,
			'plural' => $singular,
			'short' => mb_substr($singular, 0, 8),
			'fqn' => NULL,
			'approximate' => FALSE,
			'type' => \product\Unit::INTEGER,
		]);

		$this->inStructure($eStructure, fn() => \product\UnitLib::create($eUnit));

		return $eUnit;

	}

	/**
	 * Une unité d'une autre structure : ce qu'un produit de la structure ne peut pas porter. Elle
	 * vit dans la base commune, où la structure est une colonne, et `UnitLib::create()` n'y connecte
	 * rien : le rollback l'emporte.
	 */
	protected function getUnitForeign(): \product\Unit {
		return $this->once('unitForeign', fn() => $this->createUnit('témoin '.substr(uniqid(), -6), $this->getStructureForeign()));
	}

	/**
	 * L'espèce partagée « courgette » du référentiel (`reference\Plant`) : c'est par sa référence
	 * qu'une cotation reconnaît un produit (`QuotationLib::getPlantReferences()`) et que l'import
	 * CSV reconnaît une espèce.
	 */
	protected function getPlantShared(): \reference\Plant {

		return $this->once('plantShared', fn() => \reference\Plant::model()
			->select(['id', 'name', 'fqn'])
			->whereFqn('courgette')
			->get());

	}

	protected function requirePlantShared(): bool {
		return $this->assertTrue($this->getPlantShared()->notEmpty(), 'le référentiel partagé porte l\'espèce « courgette »');
	}

	/** L'espèce des produits du décor, propre à la structure et rattachée à l'espèce partagée quand le référentiel la porte. */
	protected function getPlant(): \plant\Plant {

		return $this->once('plant', function() {

			$ePlant = new \plant\Plant([
				'structure' => $this->eStructure,
				'name' => 'Courgette du décor '.uniqid(),
				'reference' => $this->getPlantShared(),
				'cycle' => \plant\Plant::ANNUAL,
				'family' => new \reference\PlantFamily(),
				'color' => '#373737',
			]);

			\plant\PlantLib::create($ePlant);

			return \plant\PlantLib::getById($ePlant['id']);

		});

	}

	/**
	 * Un produit vendable aux particuliers et aux professionnels, au kilo, de l'espèce du décor.
	 * `$properties` l'emporte sur les valeurs par défaut. Construit à la main, comme le font
	 * `ProductLib::createForStructure()` et l'import CSV, et relu par le Lib pour porter la
	 * sélection complète.
	 */
	protected function createProduct(string $name, array $properties = []): \product\Product {

		$eProduct = new \product\Product($properties + [
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::PLANT,
			'distribution' => \product\Product::PRODUCTION,
			'name' => $name,
			'unit' => $this->getUnitKg(),
			'plant' => $this->getPlant(),
			'variety' => NULL,
			'vat' => $this->getVat(),
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'private' => TRUE,
			'privatePrice' => 3.0,
			'privateStep' => NULL,
			'pro' => TRUE,
			'proPrice' => 2.0,
			'proPackaging' => NULL,
		]);

		return $this->inStructure($eProduct['structure'], function() use($eProduct) {

			\product\ProductLib::create($eProduct);

			return \product\ProductLib::getById($eProduct['id']);

		});

	}

	/**
	 * Une offre du produit, hors catalogue et hors livraison (`Offer.catalog` et `Offer.date` acceptent le vide),
	 * écrite sous la structure du produit, qui peut ne pas être celle du test.
	 */
	protected function createProductOffer(\product\Product $eProduct): Offer {

		$eOffer = new Offer([
			'structure' => $eProduct['structure'],
			'type' => Offer::PRIVATE,
			'shop' => new \shop\Shop(),
			'date' => new \shop\Date(),
			'catalog' => new Catalog(),
			'product' => $eProduct,
			'price' => 1.0,
			'priceInitial' => NULL
		]);

		// Sans build() : il jugerait le prix et le contenant que saisit le producteur ; le test n'éprouve que l'offre posée
		$this->inStructure($eProduct['structure'], fn() => OfferLib::create($eOffer));

		return $eOffer;

	}

	/** Le produit principal du décor : au kilo, 2,70 € aux particuliers par pas de 1 kg, 1,90 € aux professionnels par colis de 10. */
	protected function getProduct(): \product\Product {

		return $this->once('product', fn() => $this->createProduct('Courgette du décor', [
			'privatePrice' => 2.7,
			'privateStep' => 1.0,
			'proPrice' => 1.9,
			'proPackaging' => 10,
		]));

	}

	/**
	 * Retire les produits du décor et leur espèce, pour un cas qui valide son décor pour de bon : aucun rollback ne les
	 * emporte alors, et chaque passe en laisserait autant que de cas. À appeler une fois retirées les lignes qui citent
	 * ces produits, sans quoi `ProductLib::delete()` ne ferait que les passer en DELETED, ce que l'assertion relève.
	 * Retire au passage ceux qu'un lancement tué avant son `finally` a laissés.
	 */
	protected function cleanProducts(): void {

		$this->cleanKilledProducts();

		// Le cas s'est arrêté avant son premier produit : l'espèce paresseuse n'a jamais été créée
		if(isset($this->fixtures['plant']) === FALSE) {
			return;
		}

		$ePlant = $this->fixtures['plant'];

		$fw = new \FailWatch();

		$cProduct = $this->deletePlant($ePlant);

		$this->assertTrue($fw->ok(), 'les produits du décor et leur espèce se retirent : '.json_encode($fw->get()));

		$this->assertEquals(
			['produits' => 0, 'espèce' => 0],
			[
				'produits' => \product\Product::model()->whereId('IN', $cProduct)->count(),
				'espèce' => \plant\Plant::model()->whereId($ePlant)->count(),
			],
			'les produits du décor et leur espèce sont retirés'
		);

		// Un second décor de la même méthode reprendrait sinon un produit retiré
		$this->fixtures = [];

	}

	/**
	 * Les espèces du décor qu'un lancement tué a laissées, avec leurs produits. L'heure de création se lit dans le
	 * `uniqid()` du nom, la colonne `createdAt` ne portant que le jour : un lancement concurrent tient son décor depuis
	 * moins d'une heure, que la borne épargne.
	 */
	protected function cleanKilledProducts(): void {

		$cPlant = \plant\Plant::model()
			->select(\plant\Plant::getSelection())
			->whereStructure($this->eStructure)
			->where('name LIKE '.\plant\Plant::model()->format('Courgette du décor %'))
			->getCollection();

		foreach($cPlant as $ePlant) {

			$createdAt = hexdec(substr($ePlant['name'], strlen('Courgette du décor '), 8));

			if(time() - $createdAt > 3600) {
				$this->deletePlant($ePlant);
			}

		}

	}

	/** Retire une espèce du décor et ses produits, et rend les produits qu'elle portait. */
	protected function deletePlant(\plant\Plant $ePlant): \Collection {

		// `StockLib::disable()`, que `ProductLib::delete()` appelle, éteint `hasStock` dès qu'aucun produit de la structure
		// n'a de stock, alors que ce drapeau appartient au décor. Une structure dont le décor déclare le drapeau reprend sa
		// valeur : relue, elle porterait le 0 qu'un lancement concurrent sur la même base vient de valider, et le reposerait
		if(isset(\structure\FixtureLib::DECOR[$this->eStructure['id']]['features']['hasStock'])) {
			$hasStock = \structure\FixtureLib::DECOR[$this->eStructure['id']]['features']['hasStock'];
		} else {
			$hasStock = \structure\Feature::model()
				->whereStructure($this->eStructure)
				->getValue('hasStock');
		}

		$cProduct = \product\Product::model()
			->select(\product\Product::getSelection())
			->whereStructure($this->eStructure)
			->wherePlant($ePlant)
			->getCollection();

		// Le décor est validé pour de bon : la suppression et la remise de `hasStock` se valident ensemble, sans quoi un
		// lancement tué ou une suppression qui lève (verrou mortel) entre les deux laisserait le drapeau éteint sur la
		// structure du décor pour tous les tests qui suivent
		\product\Product::model()->beginTransaction();

		try {

			foreach($cProduct as $eProduct) {
				\product\ProductLib::delete($eProduct);
			}

			// Sans build(), qui ne contrôlerait que le type d'un booléen : la valeur sort de la colonne, aucune saisie ne la porte
			\structure\FeatureLib::updateFeature($this->eStructure, 'hasStock', $hasStock);

			\product\Product::model()->commit();

		} catch(\Throwable $exception) {

			\product\Product::model()->rollBack();
			throw $exception;

		}

		\plant\PlantLib::delete($ePlant);

		return $cProduct;

	}

	/**
	 * Un second produit, créé après le premier (son identifiant est le plus grand) et qui se trie
	 * avant lui par son nom : 4,00 € aux particuliers, 2,50 € aux professionnels.
	 */
	protected function getProductOther(): \product\Product {

		$this->getProduct();

		return $this->once('productOther', fn() => $this->createProduct('Aubergine du décor', [
			'privatePrice' => 4.0,
			'proPrice' => 2.5,
		]));

	}

	/** Un troisième produit, créé après les deux autres et entre eux par son nom : 3,00 € aux particuliers, 2,00 € aux professionnels par colis de 5. */
	protected function getProductThird(): \product\Product {

		$this->getProductOther();

		return $this->once('productThird', fn() => $this->createProduct('Betterave rouge du décor', [
			'privatePrice' => 3.0,
			'proPrice' => 2.0,
			'proPackaging' => 5,
		]));

	}

	/**
	 * Une boutique de particuliers, ouverte, avec points de retrait et paiement, minimum de
	 * commande de 15 € : la commande reste en panier après création, sans écriture de paiement.
	 * `createdBy` se date de l'utilisateur en ligne.
	 */
	protected function createShop(string $name, array $properties = []): \shop\Shop {

		$this->setAdminOnline();

		$eShop = new \shop\Shop($properties + [
			'structure' => $this->eStructure,
			'shared' => FALSE,
			'name' => $name,
			'fqn' => 'catalog-fixture-ai-'.uniqid(),
			'type' => \shop\Shop::PRIVATE,
			'hasPoint' => TRUE,
			'hasPayment' => TRUE,
			'paymentCard' => TRUE,
			'paymentOffline' => TRUE,
			'orderMin' => 15,
			'status' => \shop\Shop::OPEN,
		]);

		\shop\ShopLib::create($eShop);

		return $this->loadShop($eShop['id']);

	}

	/** La boutique telle que le constructeur de page de `shop/page/public.p.php` la charge. */
	protected function loadShop(int $id): \shop\Shop {

		$eShop = \shop\ShopLib::getById($id);
		$eShop['structure'] = $this->eStructure;
		$eShop['ccPoint'] = \shop\PointLib::getByStructure($this->eStructure);
		$eShop['cStructure'] = new \Collection([$this->eStructure['id'] => $this->eStructure]);

		return $eShop;

	}

	protected function getShop(): \shop\Shop {
		return $this->once('shop', fn() => $this->createShop('Boutique du décor'));
	}

	/** Créée après la première : son identifiant est le plus grand des deux. */
	protected function getShopOther(): \shop\Shop {

		$this->getShop();

		return $this->once('shopOther', fn() => $this->createShop('Seconde boutique du décor'));

	}

	/** Un point de retrait de la structure. */
	protected function getPoint(): \shop\Point {

		return $this->once('point', function() {

			$ePoint = new \shop\Point([
				'structure' => $this->eStructure,
				'name' => 'Point du décor '.uniqid(),
				'type' => \shop\Point::PLACE,
				'status' => \shop\Point::ACTIVE,
			]);

			\shop\PointLib::create($ePoint);

			return \shop\PointLib::getById($ePoint['id']);

		});

	}

	/**
	 * L'utilisateur du client du décor : un client rattaché à un utilisateur ne peut l'être qu'une
	 * fois par structure (UNIQUE structure, user), et l'administrateur en ligne peut déjà l'être.
	 * L'adresse est en `example.org`, domaine réservé où aucun envoi n'est délivré.
	 */
	protected function getUser(): \user\User {

		return $this->once('user', function() {

			$eUser = new \user\User([
				'type' => \user\User::PRIVATE,
				'firstName' => 'Décor',
				'lastName' => 'Catalogue',
				'email' => 'catalog-fixture-ai-'.uniqid().'@example.org',
				'visibility' => \user\User::PRIVATE,
				'roleCustomer' => TRUE,
			]);

			\user\UserLib::create($eUser);

			return \user\UserLib::getById($eUser['id']);

		});

	}

	/** Le client des ventes du décor : un particulier, rattaché à l'utilisateur du décor, avec 25 % de remise. */
	protected function getCustomer(): \selling\Customer {

		return $this->once('customer', function() {

			$eUser = $this->getUser();

			$eCustomer = new \selling\Customer([
				'structure' => $this->eStructure,
				'type' => \selling\Customer::PRIVATE,
				'destination' => \selling\Customer::INDIVIDUAL,
				'user' => $eUser,
				'firstName' => $eUser['firstName'],
				'lastName' => $eUser['lastName'],
				'email' => $eUser['email'],
				'discount' => 25,
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			]);

			\selling\CustomerLib::create($eCustomer);

			return \selling\CustomerLib::getById($eCustomer['id']);

		});

	}

	/** Un autre client particulier, collectif et sans utilisateur, pour les offres limitées à certains clients. */
	protected function getCustomerOther(): \selling\Customer {

		return $this->once('customerOther', function() {

			$eCustomer = new \selling\Customer([
				'structure' => $this->eStructure,
				'type' => \selling\Customer::PRIVATE,
				'destination' => \selling\Customer::COLLECTIVE,
				'name' => 'Vente directe du décor '.uniqid(),
				'email' => 'catalog-fixture-ai-other-'.uniqid().'@example.org',
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			]);

			\selling\CustomerLib::create($eCustomer);

			return \selling\CustomerLib::getById($eCustomer['id']);

		});

	}

	/**
	 * Un client rattaché au groupe du décor : c'est sur lui que se mesure la priorité de la grille
	 * du client sur celle de son groupe. `Customer.groups` est une colonne json encodée par
	 * `json_encode()` (`Customer.m.php`), qui ne connaît que les types natifs : un `\Set` y sortirait
	 * `{}` et le client se retrouverait sans groupe, sans qu'aucune écriture ne se plaigne.
	 */
	protected function getCustomerInGroup(): \selling\Customer {

		return $this->once('customerInGroup', function() {

			$eCustomerGroup = $this->getCustomerGroup();

			$eCustomer = new \selling\Customer([
				'structure' => $this->eStructure,
				'type' => \selling\Customer::PRIVATE,
				'destination' => \selling\Customer::COLLECTIVE,
				'name' => 'Client groupé du décor '.uniqid(),
				'email' => 'catalog-fixture-ai-grouped-'.uniqid().'@example.org',
				'groups' => [$eCustomerGroup['id']],
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			]);

			\selling\CustomerLib::create($eCustomer);

			return \selling\CustomerLib::getById($eCustomer['id']);

		});

	}

	/**
	 * Un client professionnel de la structure : `Sale::type` suit le type du client, et c'est lui qui
	 * fait sortir le prix et le compte professionnels du produit.
	 */
	protected function getCustomerPro(): \selling\Customer {

		return $this->once('customerPro', function() {

			$eCustomer = new \selling\Customer([
				'structure' => $this->eStructure,
				'type' => \selling\Customer::PRO,
				'destination' => \selling\Customer::COLLECTIVE,
				'name' => 'Restaurant du décor '.uniqid(),
				'email' => 'catalog-fixture-ai-pro-'.uniqid().'@example.org',
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			]);

			\selling\CustomerLib::create($eCustomer);

			return \selling\CustomerLib::getById($eCustomer['id']);

		});

	}

	protected function getCustomerGroup(): \selling\CustomerGroup {

		return $this->once('customerGroup', function() {

			$eCustomerGroup = new \selling\CustomerGroup([
				'structure' => $this->eStructure,
				'name' => 'Groupe du décor '.uniqid(),
				'type' => \selling\CustomerGroup::PRIVATE,
			]);

			\selling\CustomerGroupLib::create($eCustomerGroup);

			return $eCustomerGroup;

		});

	}

	/**
	 * Une vente directe de la structure au client du décor, livrée du jour, sans boutique.
	 * `$properties` l'emporte sur les valeurs par défaut. La TVA de la vente suit celle du client,
	 * comme dans la page de création.
	 */
	protected function createSale(\selling\Customer $eCustomer = new \selling\Customer(), array $properties = []): \selling\Sale {

		if($eCustomer->empty()) {
			$eCustomer = $this->getCustomer();
		}

		$eSale = new \selling\Sale($properties + [
			'structure' => $this->eStructure,
			'profile' => \selling\Sale::SALE,
			'customer' => $eCustomer,
			'type' => $eCustomer['type'],
			'taxes' => \selling\Sale::INCLUDING,
			'preparationStatus' => \selling\Sale::DELIVERED,
			'deliveredAt' => \Clock::date(),
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
			'shopPoint' => new \shop\Point(),
			'discountPercent' => 0,
			'discountValue' => 0,
		]);

		return $this->inStructure($eSale['structure'], function() use($eSale) {

			\selling\SaleLib::fillVat($eSale);
			\selling\SaleLib::create($eSale);

			return \selling\SaleLib::getById($eSale['id']);

		});

	}

	/**
	 * Un marché confirmé de la structure, sans client : `Sale::profile` vaut `MARKET`, ce qui suffit
	 * à `isMarket()` et aux règles qui en dépendent, dont le refus d'un produit déjà présent
	 * (`Item::createDuplicateProductMarket`).
	 */
	protected function createMarket(array $properties = []): \selling\Sale {

		$eSale = new \selling\Sale($properties + [
			'structure' => $this->eStructure,
			'profile' => \selling\Sale::MARKET,
			'customer' => new \selling\Customer(),
			'type' => \selling\Customer::PRIVATE,
			'taxes' => \selling\Sale::INCLUDING,
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'deliveredAt' => \Clock::date(),
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
			'shopPoint' => new \shop\Point(),
			'discountPercent' => 0,
			'discountValue' => 0,
		]);

		return $this->inStructure($eSale['structure'], function() use($eSale) {

			\selling\SaleLib::fillVat($eSale);
			\selling\SaleLib::create($eSale);

			return \selling\SaleLib::getById($eSale['id']);

		});

	}

	/**
	 * Un article de vente, construit comme le formulaire le poste (`ItemLib::buildFromInput()`),
	 * sur un produit du décor ou hors catalogue, sans unité si aucune n'est donnée.
	 */
	protected function createItem(\selling\Sale $eSale, \product\Product $eProduct = new \product\Product(), float $number = 1.0, float $unitPrice = 3.0, \product\Unit $eUnit = new \product\Unit()): \Collection {

		$input = [];

		$properties = [
			'product' => $eProduct->empty() ? '' : $eProduct['id'],
			'nature' => \selling\Item::GOOD,
			'organic' => \product\Product::NO,
			'qualities' => [],
			'name' => $eProduct->empty() ? 'Panier du décor' : $eProduct['name'],
			'packaging' => '',
			'locked' => \selling\Item::PRICE,
			'unit' => $eUnit->empty() ? '' : $eUnit['id'],
			'unitPrice' => $unitPrice,
			'unitPriceDiscount' => '',
			'number' => $number,
			'price' => '',
			// Le taux de la structure de la vente, qui n'est pas toujours celle du test
			'vatRate' => \product\ProductSetting::getVatRate($eSale['structure'], $this->getVat()),
		];

		foreach($properties as $property => $value) {
			$input[$property][0] = $value;
		}

		$fw = new \FailWatch();
		$cItem = \selling\ItemLib::buildFromInput($eSale, $input, TRUE);
		$this->assertTrue($fw->ok(), 'article de la vente refusé : '.json_encode($fw->get()));

		\selling\ItemLib::createCollection($eSale, $cItem);

		return $cItem;

	}

	/**
	 * Une tâche de récolte en mémoire, jamais écrite : `StockLib` (`getCompatibleProducts()`,
	 * `remember()`, `getBookmark()`, `forget()`) ne lit que sa structure, son espèce, sa variété,
	 * son unité et son calibre, jamais son identifiant. L'écrire demanderait une action, une
	 * catégorie et une série (`TaskLib::create()`) dont rien ici ne dépend.
	 */
	protected function buildTaskHarvest(): \series\Task {

		return new \series\Task([
			'structure' => $this->eStructure,
			'plant' => $this->getPlant(),
			'variety' => new \plant\Variety(),
			'cultivation' => new \series\Cultivation(),
			'harvestUnit' => \series\Task::KG,
			'harvestSize' => new \plant\Size(),
			'status' => \series\Task::DONE,
		]);

	}

	/**
	 * La cotation partagée « Courgette verte » de l'espèce partagée « courgette », au kilo : une
	 * cotation est une pièce du référentiel (`community IS NULL`), que rien dans le produit ne
	 * pose pour une structure. Le décor la lit par son nom, et la pose dans la transaction quand la
	 * base ne porte pas le référentiel des relevés de prix (`quotation\QuotationBaseFixture`).
	 */
	protected function getQuotation(): \quotation\Quotation {
		return $this->once('quotation', fn() => $this->getQuotationBase('Courgette verte'));
	}

	protected function requireQuotation(): bool {

		if($this->requirePlantShared() === FALSE) {
			return FALSE;
		}

		$eQuotation = $this->getQuotation();

		if($this->assertTrue($eQuotation->notEmpty(), 'le référentiel partagé porte la cotation active « Courgette verte » de l\'espèce « courgette »') === FALSE) {
			return FALSE;
		}

		return $this->assertEquals('kg', $eQuotation['unit']['fqn'], 'la cotation « Courgette verte » se cote au kilo : sans famille d\'unité, aucun prix ne se calcule');

	}

	/**
	 * Le rattachement du produit du décor à la cotation, accepté par la structure, tel que la page
	 * et l'API le construisent.
	 */
	protected function getQuotationProduct(): \quotation\Product {

		return $this->once('quotationProduct', function() {

			$eQuotationProduct = new \quotation\Product([
				'structure' => $this->eStructure,
				'product' => $this->getProduct(),
				'quotation' => $this->getQuotation(),
				'status' => \quotation\Product::ACCEPTED,
			]);

			\quotation\ProductLib::create($eQuotationProduct);

			return $eQuotationProduct;

		});

	}

}
?>
