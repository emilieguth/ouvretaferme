<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Une structure du décor change d'adresse, de la métropole à La Réunion, puis à la Guyane, puis de
 * retour en métropole, par `StructureLib::update()` comme le formulaire du paramétrage : ses
 * produits et le taux par défaut des ventes suivent la zone de TVA. Un code postal dans la même zone
 * ne change rien, et une adresse dont le régime n'est pas lu rend inconnus tous les taux, sauf le 0 %.
 *
 * Le message du changement attend le commit de la transaction la plus extérieure, que le test garde
 * ouverte : il se lit ici comme absent, et son contenu s'éprouve sur `ProductSetting::getVatZoneChange()`
 * (`base/product/test/VatRealignment.t.php`).
 *
 * Toutes les écritures vivent dans une transaction annulée par tearDown().
 *
 * Lancement : dev/test package=selling file=VatZoneChange
 */
class VatZoneChangeTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	/** F1 du décor, en métropole */
	const STRUCTURE = \structure\FixtureLib::F1;

	protected function getTransactionModel(): \ModuleModel {
		return Configuration::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->openStructure($this->getStructure());

	}

	public function tearDown(): void {

		parent::tearDown();

		// Propriétés de processus : la transaction ne les annule pas
		ConfigurationLib::forgetAll();
		\session\SessionLib::delete(\structure\StructureLib::VAT_ZONE_CHANGE);

	}

	private function getStructure(): \structure\Structure {

		ConfigurationLib::forgetAll();

		return \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

	}

	private function moveTo(string $legalPostcode): \structure\Structure {

		$eStructure = $this->getStructure();
		$eStructure['legalPostcode'] = $legalPostcode;

		\structure\StructureLib::update($eStructure, ['legalPostcode']);

		return $this->getStructure();

	}

	private function countByVat(\structure\Structure $eStructure): array {
		return \product\ProductLib::countByVat($eStructure);
	}

	/**
	 * La structure en métropole, à laquelle le test donne le 5,5 % par défaut et un produit à 5,5 % : le
	 * décor ne porte aucun produit, et son taux par défaut n'est pas le sien à garder.
	 */
	private function prepareDecor(\structure\Structure $eStructure): bool {

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructure->getVatZone() === \product\ProductSetting::VAT_ZONE_FR, 'la structure '.self::STRUCTURE.' en métropole') === FALSE) {
			return FALSE;
		}

		ConfigurationLib::updateProperty($eStructure, 'defaultVat', 2);

		$eProduct = new \product\Product([
			'structure' => $eStructure, 'status' => \product\Product::ACTIVE, 'profile' => \product\Product::OTHER,
			'name' => 'Changement de zone de TVA', 'unit' => new \product\Unit(), 'plant' => new \plant\Plant(),
			'duplicateOf' => new \product\Product(), 'distribution' => \product\Product::PRODUCTION, 'vat' => 2,
			'organic' => \product\Product::NO, 'qualities' => new \Set(), 'private' => TRUE, 'privatePrice' => 2.0,
			'pro' => FALSE, 'proPrice' => NULL,
		]);
		\product\ProductLib::create($eProduct);

		return TRUE;

	}

	public function testProductsAndDefaultVatFollowTheAddress(): void {

		if($this->prepareDecor($this->getStructure()) === FALSE) {
			return;
		}

		$eStructure = $this->getStructure();

		$products = array_sum($this->countByVat($eStructure));

		// La Réunion : le 5,5 % prend le 2,1 %, le taux par défaut aussi
		$eStructure = $this->moveTo('97400');

		$this->assertEquals([1 => $products], $this->countByVat($eStructure), 'à La Réunion, tous les produits au 2,1 %');
		$this->assertEquals(1, $eStructure->conf(Configuration::class)['defaultVat'], 'à La Réunion, le 2,1 % par défaut');
		$this->assertEquals([], \structure\StructureLib::pullVatZoneChange($eStructure), 'sous une transaction encore ouverte, rien n\'est annoncé');

		// Un autre code postal de La Réunion : rien ne bouge
		$eStructure = $this->moveTo('97410');

		$this->assertEquals([1 => $products], $this->countByVat($eStructure), 'dans la même zone, les produits ne bougent pas');

		// La Guyane n'a que le 0 % : tous les taux deviennent inconnus, le taux par défaut part du 0 %
		$eStructure = $this->moveTo('97300');

		$this->assertEquals([\product\ProductSetting::VAT_UNKNOWN => $products], $this->countByVat($eStructure), 'en Guyane, tous les produits à reparamétrer');
		$this->assertEquals(0, $eStructure->conf(Configuration::class)['defaultVat'], 'en Guyane, le 0 % par défaut');

		// Retour en métropole : les produits restent à reparamétrer, le taux par défaut reprend le 5,5 % de départ
		$eStructure = $this->moveTo('75001');

		$this->assertEquals([\product\ProductSetting::VAT_UNKNOWN => $products], $this->countByVat($eStructure), 'en métropole, tous les produits encore à reparamétrer');
		$this->assertEquals(2, $eStructure->conf(Configuration::class)['defaultVat'], 'en métropole, le 5,5 % par défaut');

	}

	/**
	 * Le régime de Saint-Pierre-et-Miquelon n'est pas lu : tous les produits deviennent inconnus, et
	 * chacun garde un taux que les écrans savent lire. Le retour en métropole ne les bouge plus.
	 */
	public function testUnreadAddressMakesEveryRateUnknown(): void {

		if($this->prepareDecor($this->getStructure()) === FALSE) {
			return;
		}

		$eStructure = $this->getStructure();

		$products = array_sum($this->countByVat($eStructure));

		$eStructure = $this->moveTo('97500');

		$this->assertEquals(\product\ProductSetting::VAT_ZONE_FR_UNKNOWN, $eStructure->getVatZone(), 'Saint-Pierre-et-Miquelon, territoire français dont le régime n\'est pas lu');
		$this->assertEquals([\product\ProductSetting::VAT_UNKNOWN => $products], $this->countByVat($eStructure), 'régime non lu, tous les produits à reparamétrer');
		$this->assertEquals(\product\ProductSetting::VAT_UNKNOWN, $eStructure->conf(Configuration::class)['defaultVat'], 'régime non lu, aucun taux par défaut');

		// Ce que tout écran fait d'un produit : lire son taux
		foreach(\product\Product::model()->select(['vat'])->whereStructure($eStructure)->getCollection() as $eProduct) {
			\product\ProductSetting::getVatRate($eStructure, $eProduct['vat']);
		}

		$eStructure = $this->moveTo('75001');

		$this->assertEquals([\product\ProductSetting::VAT_UNKNOWN => $products], $this->countByVat($eStructure), 'au retour en métropole, rien ne bouge');

	}

	/**
	 * Le taux de livraison suit la grille comme les produits, sauf quand il deviendrait inconnu : la
	 * livraison reprend alors le calcul sur les articles vendus, faute de quoi elle s'écrirait sans taux.
	 */
	public function testShippingRateNeverBecomesUnknown(): void {

		if($this->prepareDecor($this->getStructure()) === FALSE) {
			return;
		}

		$eStructure = $this->getStructure();

		ConfigurationLib::updateProperty($eStructure, 'defaultVatShipping', 2);

		$eStructure = $this->moveTo('97400');

		$this->assertEquals(1, $eStructure->conf(Configuration::class)['defaultVatShipping'], 'à La Réunion, la livraison au 2,1 %');

		$eStructure = $this->moveTo('75001');

		$this->assertEquals(NULL, $eStructure->conf(Configuration::class)['defaultVatShipping'], 'en métropole, le 2,1 % des DOM ne se devine pas : la livraison est calculée sur les articles');

		ConfigurationLib::updateProperty($eStructure, 'defaultVatShipping', 4);

		$eStructure = $this->moveTo('97500');

		$this->assertEquals(NULL, $eStructure->conf(Configuration::class)['defaultVatShipping'], 'à Saint-Pierre-et-Miquelon, régime non lu, la livraison est calculée sur les articles');

	}

	/** Le message d'une structure ne se lit pas sur une autre, et ne se lit qu'une fois. */
	public function testMessageStaysWithItsStructure(): void {

		$eStructure = new \structure\Structure(['id' => self::STRUCTURE]);

		\session\SessionLib::set(\structure\StructureLib::VAT_ZONE_CHANGE, ['structure' => self::STRUCTURE, 'vatCountryTo' => \user\UserSetting::RE]);

		$this->assertEquals([], \structure\StructureLib::pullVatZoneChange(new \structure\Structure(['id' => \structure\FixtureLib::F2])), 'une autre structure ne lit rien');
		$this->assertEquals(\user\UserSetting::RE, \structure\StructureLib::pullVatZoneChange($eStructure)['vatCountryTo'], 'la structure lit le sien');
		$this->assertEquals([], \structure\StructureLib::pullVatZoneChange($eStructure), 'le message ne se lit qu\'une fois');

	}

}
?>
