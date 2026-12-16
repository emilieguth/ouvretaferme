<?php
namespace shop;

/**
 * Une boutique collective convertit vente par vente : le même compte, professionnel chez le producteur A et
 * particulier chez le producteur B, commande chez les deux sur une date pour les particuliers. Sa vente chez A est
 * hors taxes et professionnelle, celle chez B reste toutes taxes comprises (`Sale::getTypeForCustomer()`, lu sur la
 * fiche de chaque structure).
 *
 * Décor : les producteurs A et B de `ShopSharedFixtureTest`, semés une fois, une boutique collective, sa date, une
 * offre de 12 € chez chacun et un compte fictif en `example.org`, montés dans la transaction.
 *
 * Lancement : dev/test package=shop file=SaleCustomerProShared
 */
class SaleCustomerProSharedTest extends ShopSharedFixtureTest {

	public function init(): void {

		parent::init();

		\mail\MailSetting::$devSendOnly = [];

	}

	private function createUser(): \user\User {

		$eUser = new \user\User([
			'type' => \user\User::PRIVATE,
			'firstName' => 'Décor',
			'lastName' => 'Client collectif',
			'email' => 'shop-customer-pro-shared-'.uniqid().'@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
		]);

		\user\UserLib::create($eUser);

		return \user\UserLib::getById($eUser['id']);

	}

	/** Comme `SharedCardFixtureTest::createProducerOffer()` : une offre du producteur sur la date. */
	private function createProducerOffer(\structure\Structure $eStructure, Date $eDate, float $price): \catalog\Offer {

		$eProduct = new \product\Product([
			'structure' => $eStructure,
			'name' => 'zzTest produit client pro '.uniqid(),
			'profile' => \product\Product::OTHER,
			'distribution' => \product\Product::PRODUCTION,
			'pro' => FALSE,
			'private' => TRUE,
			'privatePrice' => $price,
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'vat' => \product\ProductSetting::getStartVat($eStructure),
			'discountable' => TRUE,
			'duplicateOf' => new \product\Product()
		]);

		// Sans build() : le décor ne veut qu'un produit du producteur, que l'offre nomme
		\product\ProductLib::create($eProduct);

		$eOffer = new \catalog\Offer([
			'structure' => $eStructure,
			'type' => $eDate['type'],
			'date' => $eDate,
			'catalog' => new \catalog\Catalog(),
			'product' => \product\ProductLib::getById($eProduct['id']),
			'packaging' => NULL,
			'price' => $price,
			'priceInitial' => NULL,
			'priceSteps' => []
		]);

		// Sans build(), qui jugerait la saisie du producteur : le test ne veut que l'offre posée
		\catalog\OfferLib::create($eOffer);

		return $eOffer;

	}

	public function testEachSaleFollowsItsCustomer(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eUser = $this->createUser();

		// La fiche professionnelle du compte chez A, posée avant la commande, sans build() : le test ne veut qu'un
		// professionnel rattaché au compte. Chez B, la commande crée une fiche de particulier
		\selling\CustomerLib::create(new \selling\Customer([
			'structure' => $this->eStructureA,
			'type' => \selling\Customer::PRO,
			'destination' => NULL,
			'user' => $eUser,
			'name' => 'Restaurant du décor '.uniqid(),
			'commercialName' => 'Restaurant du décor',
			'email' => $eUser['email'],
			'vatApplication' => \selling\Customer::NORMAL,
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]));

		$eShop = $this->createSharedShop();
		$eDate = DateLib::getById($this->createDate($eShop, 3)['id']);

		$eShop = ShopLib::getById($eShop['id']);
		$eShop['structure'] = \structure\StructureLib::getById($eShop['structure']);
		$eShop['cShare'] = ShareLib::getByShop($eShop);
		$eShop['cStructure'] = new \Collection([
			$this->eStructureA['id'] => $this->eStructureA,
			$this->eStructureB['id'] => $this->eStructureB
		]);

		$basket = [];

		foreach([$this->eStructureA, $this->eStructureB] as $eStructure) {
			$eOffer = $this->createProducerOffer($eStructure, $eDate, 12.0);
			$basket[$eOffer['product']['id']] = ['offer' => $eOffer, 'number' => 2.0];
		}

		$eSaleCreate = new \selling\Sale([
			'shop' => $eShop,
			'shopDate' => $eDate,
			'shopPoint' => new Point(),
			'basket' => $basket
		]);

		$fw = new \FailWatch();

		$url = SaleLib::createForShop($eSaleCreate, $eUser, []);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($url !== NULL, 'la commande est passée');

		$cSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereShopDate($eDate)
			->whereProfile(\selling\Sale::SALE)
			->getCollection(index: 'structure');

		if($this->assertDecorPresent($cSale->offsetExists($this->eStructureA['id']) and $cSale->offsetExists($this->eStructureB['id']), 'une vente chez A et une chez B') === FALSE) {
			return;
		}

		$eSaleA = $cSale[$this->eStructureA['id']];
		$eSaleB = $cSale[$this->eStructureB['id']];

		$this->assertTrue($eSaleA['customer']['type'] === \selling\Customer::PRO, 'témoin : la fiche chez A est professionnelle');
		$this->assertEquals(\selling\Sale::PRO, $eSaleA['type'], 'chez A, où le compte est professionnel, la vente est professionnelle');
		$this->assertEquals(\selling\Sale::EXCLUDING, $eSaleA['taxes'], 'et hors taxes');

		$this->assertTrue($eSaleB['customer']['type'] === \selling\Customer::PRIVATE, 'témoin : la fiche chez B est de particulier');
		$this->assertEquals(\selling\Sale::PRIVATE, $eSaleB['type'], 'chez B, la vente reste celle d\'un particulier');
		$this->assertEquals(\selling\Sale::INCLUDING, $eSaleB['taxes'], 'toutes taxes comprises');
		$this->assertEquals(24.0, $eSaleB['priceIncludingVat'], 'au prix de la boutique');

		$eSaleShared = \selling\SaleLib::getById($eSaleA['sharedParent']['id']);
		$this->assertEquals(round($eSaleA['priceIncludingVat'] + $eSaleB['priceIncludingVat'], 2), $eSaleShared['priceIncludingVat'], 'la commande commune totalise les deux ventes');

	}

}
?>
