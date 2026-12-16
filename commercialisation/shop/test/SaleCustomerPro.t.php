<?php
namespace shop;

/**
 * Un client professionnel qui commande en ligne sur une date pour les particuliers : sa vente s'enregistre hors taxes
 * (type professionnel, taxes exclues), aux prix toutes taxes comprises de la boutique rendus hors taxes à leur taux
 * (`SaleLib::convertForCustomer()`), livraison comprise. Un dépassement de quelques centimes du total toutes taxes
 * comprises sur la somme affichée s'absorbe par une remise, un total plus bas reste tel quel (décidé le 2026-12-10).
 * Une ligne reprise à son ancien prix ne se reconvertit pas, et un client particulier garde sa vente toutes taxes
 * comprises.
 *
 * La vente ainsi écrite se lit comme une vente professionnelle : factures du mois au filtre Professionnels
 * (`selling\SaleLib::getForMonthlyInvoice()`), bon de livraison (`Sale::acceptDocumentTarget()`), copie. Le
 * back-office, lui, refuse toujours d'associer une vente professionnelle à une date pour les particuliers.
 *
 * Décor : la boutique de particuliers du décor (`CatalogFixtureTest::getShop()`, paiement activé, la commande reste au
 * panier sans règlement écrit, minimum de commande 15 €), une date sur un catalogue de la transaction, et un compte
 * fictif en `example.org` dont la fiche est professionnelle, posée avant la commande.
 *
 * Lancement : dev/test package=shop file=SaleCustomerPro
 */
class SaleCustomerProTest extends \catalog\CatalogFixtureTest {

	private Shop $eShop;
	private \user\User $eUserPro;
	private \selling\Customer $eCustomerPro;

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	public function init(): void {

		parent::init();

		// La commande et sa modification notifient le client : rien ne part, les lignes d'e-mail s'annulent avec la transaction
		\mail\MailSetting::$devSendOnly = [];

	}

	public function setUp(): void {

		parent::setUp();

		$this->eShop = $this->getShop();

		$this->eUserPro = $this->createUser('pro');
		$this->eCustomerPro = $this->createCustomerPro($this->eUserPro, \selling\Customer::NORMAL);

		\user\ConnectionLib::setOnline($this->eUserPro);

	}

	private function createUser(string $name): \user\User {

		$eUser = new \user\User([
			'type' => \user\User::PRIVATE,
			'firstName' => 'Décor',
			'lastName' => 'Client '.$name,
			'email' => 'shop-customer-pro-'.$name.'-'.uniqid().'@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
		]);

		\user\UserLib::create($eUser);

		return \user\UserLib::getById($eUser['id']);

	}

	/**
	 * La fiche professionnelle du compte, que la commande retrouve par le compte (`CustomerLib::getOrAttachByStructure()`).
	 * Sans build() : le formulaire du client jugerait l'identité saisie, le test ne veut qu'un professionnel rattaché au
	 * compte, avec l'application de TVA donnée.
	 */
	private function createCustomerPro(\user\User $eUser, string $vatApplication): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRO,
			'destination' => NULL,
			'user' => $eUser,
			'name' => 'Restaurant du décor '.uniqid(),
			'commercialName' => 'Restaurant du décor',
			'email' => $eUser['email'],
			'vatApplication' => $vatApplication,
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	private function createDate(float $price): Date {

		$eCatalog = new \catalog\Catalog(['structure' => $this->eStructure]);

		$fw = new \FailWatch();
		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), ['name' => 'Boutique client pro '.uniqid(), 'type' => \catalog\Catalog::PRIVATE, 'availability' => \catalog\Catalog::CUSTOM], new \PropertyList('create'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\catalog\CatalogLib::create($eCatalog);

		// Offer::getSelection() résout le catalogue par un cache par structure (CatalogCrud::$cache)
		new \ReflectionProperty(\catalog\CatalogCrud::class, 'cache')->setValue(NULL, []);

		foreach([$this->getProduct(), $this->getProductOther()] as $eProduct) {

			\catalog\OfferLib::create(new \catalog\Offer([
				'structure' => $this->eStructure,
				'type' => \catalog\Offer::PRIVATE,
				'catalog' => $eCatalog,
				'product' => $eProduct,
				'price' => $price,
				'priceInitial' => NULL
			]));

		}

		$eDate = new Date([
			'shop' => $this->eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', strtotime('-1 hour')),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime('+2 day')),
			'deliveryDate' => date('Y-m-d', strtotime('+3 day')),
			'points' => [],
			'catalogs' => [$eCatalog['id']],
			'source' => 'date-catalog'
		]);

		DateLib::create($eDate);

		return $this->reloadDate($eDate);

	}

	private function reloadDate(Date $eDate): Date {

		$eDate = DateLib::getById($eDate['id']);
		$eDate['shop'] = $this->eShop;
		$eDate['structure'] = $this->eStructure;
		$eDate['ccPoint'] = new \Collection();

		return $eDate;

	}

	/** Rejoue :doCreateSale : build() du panier, puis `SaleLib::createForShop()`, au nom du compte. */
	private function order(Date $eDate, array $products, \user\User $eUser, \selling\Customer $eCustomer): \selling\Sale {

		$eDate['cOffer'] = \catalog\OfferLib::getByDate($eDate, $eCustomer, withIngredients: TRUE, public: TRUE);

		$eSaleCreate = new \selling\Sale([
			'shop' => $this->eShop,
			'shopDate' => $eDate,
			'shopShared' => FALSE,
			'cItem' => new \Collection()
		]);

		// Le panier se lit dans $_POST (`Sale::properties()`, productsBasket)
		$_POST = ['products' => $products, 'shopPoint' => ''];

		$fw = new \FailWatch();
		$eSaleCreate->build(['productsBasket', 'shopPoint'], $_POST);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$url = SaleLib::createForShop($eSaleCreate, $eUser, SaleLib::getDiscounts(new \Collection(), new \Collection([$this->eStructure['id'] => $eCustomer])));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue(str_contains((string)$url, 'paiement'), 'la commande part au paiement, lu : '.$url);

		// La fiche d'un compte sans fiche nait à la commande
		return $this->getSale($eDate, \selling\CustomerLib::getByUserAndStructure($eUser, $this->eStructure));

	}

	private function getSale(Date $eDate, \selling\Customer $eCustomer): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereShopDate($eDate)
			->whereCustomer($eCustomer)
			->sort(['id' => SORT_DESC])
			->get();

	}

	private function getItems(\selling\Sale $eSale): \Collection {

		return \selling\Item::model()
			->select(\selling\Item::getSelection())
			->whereSale($eSale)
			->whereIngredientOf(NULL)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'product');

	}

	private function getUnitPriceExcluding(float $price): float {
		return excluding_from_including($price, 5.5, 4);
	}

	/** Le cas signalé : un professionnel commande sur une date pour les particuliers, sa vente est hors taxes. */
	public function testProOrderOnPrivateDateIsExcludingTaxes(): void {

		$eDate = $this->createDate(2.81);
		$eSale = $this->order($eDate, [$this->getProduct()['id'] => ['number' => 10]], $this->eUserPro, $this->eCustomerPro);

		$this->assertEquals(\selling\Sale::PRO, $eSale['type'], 'la vente du professionnel est une vente professionnelle');
		$this->assertEquals(\selling\Sale::EXCLUDING, $eSale['taxes'], 'et ses prix sont hors taxes');
		$this->assertTrue($eSale['hasVat'], 'témoin : la vente porte la TVA');

		$eItem = $this->getItems($eSale)[$this->getProduct()['id']];

		$this->assertEquals($this->getUnitPriceExcluding(2.81), $eItem['unitPrice'], 'le prix de la boutique, 2,81 € TTC, rendu hors taxes à 5,5 %');
		$this->assertEquals(\selling\Sale::PRO, $eItem['type'], 'la ligne suit sa vente');

		$this->assertTrue($eSale['priceIncludingVat'] <= 28.10, 'le client ne paie jamais plus que ce que la boutique a affiché, lu : '.$eSale['priceIncludingVat']);
		$this->assertEquals(0.0, $eSale['discountValue'], 'un total plus bas que la somme affichée reste tel quel');
		$this->assertEquals(round($eSale['priceExcludingVat'] + $eSale['vat'], 2), $eSale['priceIncludingVat'], 'le total TTC est le hors taxes plus la TVA de la vente');

		$this->assertTrue($eSale->acceptDocumentTarget() === in_array($this->eStructure->conf(\selling\Configuration::class)['documentTarget'], [\selling\Configuration::ALL, \selling\Configuration::PRO]), 'le bon de livraison suit le réglage des ventes professionnelles');

	}

	/** 10 × 1,64 € TTC à 5,5 % font 16,41 € une fois hors taxes : le centime de trop part en remise. */
	public function testExcessIsAbsorbedByDiscount(): void {

		$eDate = $this->createDate(1.64);
		$eSale = $this->order($eDate, [$this->getProduct()['id'] => ['number' => 10]], $this->eUserPro, $this->eCustomerPro);

		$this->assertEquals(\selling\Sale::EXCLUDING, $eSale['taxes']);
		// Un centime de remise hors taxes retire 1,055 centime TTC : le total finit sous la somme affichée, jamais au-dessus
		$this->assertEquals(0.01, $eSale['discountValue'], 'le dépassement part en remise d\'un centime');
		$this->assertEquals(16.39, $eSale['priceIncludingVat'], 'et le total TTC ne dépasse plus les 16,40 € affichés');

	}

	/** La livraison de la boutique, toutes taxes comprises, passe hors taxes avec les lignes. */
	public function testShippingIsExcludingTaxes(): void {

		Shop::model()->update($this->eShop, ['shipping' => 5.0, 'shippingUntil' => NULL]);
		$this->eShop = $this->loadShop($this->eShop['id']);

		$eDate = $this->createDate(2.81);
		$eSale = $this->order($eDate, [$this->getProduct()['id'] => ['number' => 10]], $this->eUserPro, $this->eCustomerPro);

		$this->assertEquals(\selling\Sale::EXCLUDING, $eSale['taxes']);
		$this->assertEquals(excluding_from_including(5.0, 5.5), $eSale['shipping'], 'les 5 € de livraison, hors taxes au taux des articles');
		$this->assertTrue($eSale['priceIncludingVat'] <= 33.10, 'le client ne paie pas plus que les articles et la livraison affichés, lu : '.$eSale['priceIncludingVat']);
		$this->assertTrue($eSale['priceIncludingVat'] >= 33.08, 'et pas moins que l\'arrondi de la conversion, lu : '.$eSale['priceIncludingVat']);

	}

	/**
	 * La modification de la commande garde la ligne que le producteur a fixée à son prix hors taxes, et convertit la
	 * ligne ajoutée par le client, posée au prix toutes taxes comprises de la boutique.
	 */
	public function testKeptLineIsNotConvertedAgain(): void {

		$eDate = $this->createDate(2.81);
		$eSale = $this->order($eDate, [$this->getProduct()['id'] => ['number' => 10]], $this->eUserPro, $this->eCustomerPro);

		$eItem = $this->getItems($eSale)[$this->getProduct()['id']];
		$this->assertEquals($this->getUnitPriceExcluding(2.81), $eItem['unitPrice']);

		// Le producteur fixe la ligne, comme son écran le fait : sans build(), qui jugerait le formulaire de la ligne
		\selling\Item::model()->update($eItem, ['customerControl' => \selling\Item::LOCKED]);

		$eDateUpdate = clone $eDate;
		$eDateUpdate['cOffer'] = \catalog\OfferLib::getByDate($eDateUpdate, $this->eCustomerPro, cSaleExclude: new \Collection([$eSale]), withIngredients: TRUE, public: TRUE);

		$eSaleUpdate = $this->getSale($eDate, $this->eCustomerPro)->merge([
			'shop' => $this->eShop,
			'shopDate' => $eDateUpdate,
			'cItem' => $this->getItems($eSale)
		]);

		$_POST = ['products' => [
			$this->getProduct()['id'] => ['number' => 10],
			$this->getProductOther()['id'] => ['number' => 2]
		], 'shopPoint' => ''];

		$fw = new \FailWatch();
		$eSaleUpdate->build(['productsBasket', 'shopPoint'], $_POST);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		SaleLib::updateForShop($eSaleUpdate, new \Collection([$this->eStructure['id'] => $eSaleUpdate]), $this->eUserPro, []);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$cItem = $this->getItems($eSale);

		$this->assertEquals($this->getUnitPriceExcluding(2.81), $cItem[$this->getProduct()['id']]['unitPrice'], 'la ligne fixée garde son prix hors taxes');
		$this->assertEquals($this->getUnitPriceExcluding(2.81), $cItem[$this->getProductOther()['id']]['unitPrice'], 'la ligne ajoutée passe hors taxes');
		$this->assertEquals(\selling\Sale::EXCLUDING, $this->getSale($eDate, $this->eCustomerPro)['taxes'], 'la vente reste hors taxes');

	}

	/** Un client particulier garde sa vente toutes taxes comprises, au prix de la boutique. */
	public function testPrivateOrderIsUnchanged(): void {

		$eUser = $this->createUser('particulier');

		$eDate = $this->createDate(2.81);
		$eSale = $this->order($eDate, [$this->getProduct()['id'] => ['number' => 10]], $eUser, new \selling\Customer());

		$this->assertEquals(\selling\Sale::PRIVATE, $eSale['type']);
		$this->assertEquals(\selling\Sale::INCLUDING, $eSale['taxes']);
		$this->assertEquals(2.81, $this->getItems($eSale)[$this->getProduct()['id']]['unitPrice']);
		$this->assertEquals(28.10, $eSale['priceIncludingVat']);

	}

	/**
	 * Un professionnel sans TVA sur la vente, ici un client intracommunautaire, achète hors taxes à prix inchangés : la
	 * vente n'en porte aucune. La structure non redevable passe par la même branche (`Sale.hasVat`).
	 */
	public function testProWithoutVatKeepsPrices(): void {

		$eUser = $this->createUser('intracom');
		$eCustomer = $this->createCustomerPro($eUser, \selling\Customer::INTRACOM);

		$eDate = $this->createDate(2.81);
		$eSale = $this->order($eDate, [$this->getProduct()['id'] => ['number' => 10]], $eUser, $eCustomer);

		$this->assertEquals(\selling\Sale::PRO, $eSale['type']);
		$this->assertEquals(\selling\Sale::EXCLUDING, $eSale['taxes']);
		$this->assertFalse($eSale['hasVat'], 'témoin : la vente ne porte pas de TVA');
		$this->assertEquals(2.81, $this->getItems($eSale)[$this->getProduct()['id']]['unitPrice'], 'le prix de la boutique, sans taxe à retirer');
		$this->assertEquals(28.10, $eSale['priceIncludingVat']);

	}

	/** Livrée, la vente sort au filtre Professionnels des factures du mois, et plus à celui des Particuliers. */
	public function testMonthlyInvoiceFindsProSale(): void {

		$eDate = $this->createDate(2.81);
		$eSale = $this->order($eDate, [$this->getProduct()['id'] => ['number' => 10]], $this->eUserPro, $this->eCustomerPro);

		// La livraison, sans le parcours des états que l'écran du producteur joue : seule compte ici une vente livrée
		\selling\Sale::model()->update($eSale, ['preparationStatus' => \selling\Sale::DELIVERED]);

		$month = substr($eSale['deliveredAt'], 0, 7);

		$find = fn(string $type): bool => \selling\SaleLib::getForMonthlyInvoice($this->eStructure, $month, $type)->contains(fn($eSaleGroup) => in_array($eSale['id'], array_map(intval(...), explode(',', $eSaleGroup['list']))));

		$this->assertTrue($find(\selling\Customer::PRO), 'la vente est proposée à la facture des professionnels');
		$this->assertFalse($find(\selling\Customer::PRIVATE), 'et plus à celle des particuliers');

	}

	/** La copie d'une vente professionnelle commandée en boutique reste professionnelle et hors taxes. */
	public function testDuplicateStaysExcludingTaxes(): void {

		$eDate = $this->createDate(2.81);
		$eSale = $this->order($eDate, [$this->getProduct()['id'] => ['number' => 10]], $this->eUserPro, $this->eCustomerPro);

		$eSaleCopy = new \ReflectionMethod(\selling\SaleLib::class, 'getClone')->invoke(NULL, \selling\SaleLib::getById($eSale['id']));

		$this->assertEquals(\selling\Sale::PRO, $eSaleCopy['type']);
		$this->assertEquals(\selling\Sale::EXCLUDING, $eSaleCopy['taxes']);

	}

	/** Le back-office n'associe toujours pas une vente professionnelle à une date pour les particuliers. */
	public function testBackOfficeAssociationStaysRefused(): void {

		$eDate = $this->createDate(2.81);

		$eSale = $this->createSale($this->eCustomerPro, [
			'type' => \selling\Sale::PRO,
			'taxes' => \selling\Sale::EXCLUDING,
			'preparationStatus' => \selling\Sale::CONFIRMED
		]);

		$fw = new \FailWatch();

		$eSale->build(['shopDate'], ['shopDate' => $eDate['id']], new \PropertyList('update', origin: 'associate'));

		$this->assertTrue($fw->has('Sale::shopDate.type'), 'la date pour les particuliers est refusée, lu : '.json_encode($fw->get()));

	}

}
?>
