<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Les appels par lesquels le code publié atteint la configuration commerciale (lot N1c du
 * découplage de la commercialisation), chacun avec commercialisation/ puis sans elle : la version
 * publique n'a pas ce package, et ce qu'elle rend alors doit rester une valeur de repli, jamais une
 * erreur.
 *
 * L'absence de commercialisation/ se simule en la retirant de `\Lime::getApps()`, rendue dans un
 * `finally`.
 *
 * Toutes les écritures vivent dans une transaction annulée par tearDown().
 *
 * Lancement : dev/test package=selling file=ConfigurationEvent
 */
class ConfigurationEventTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	protected \structure\Structure $eStructure;
	protected \structure\Structure $eStructureOther;

	public function init(): void {

		$this->eStructure = $this->getStructure(\structure\FixtureLib::F1);
		$this->eStructureOther = $this->getStructure(\structure\FixtureLib::F2);

	}

	private function getStructure(int $id): \structure\Structure {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($id)
			->get();

		if($eStructure->empty()) {
			throw new \Exception('Structure du décor #'.$id.' introuvable');
		}

		return $eStructure;

	}

	protected function getTransactionModel(): \ModuleModel {
		return Configuration::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->openStructure($this->eStructure);

		// La ligne de selling d'une structure du décor n'existe qu'une fois la reprise jouée.
		foreach([$this->eStructure, $this->eStructureOther] as $eStructure) {

			$this->inStructure($eStructure, function() use($eStructure) {

				if(Configuration::model()->whereStructure($eStructure)->exists() === FALSE) {
					ConfigurationLib::createForStructure($eStructure);
				}

			});

		}

	}

	public function tearDown(): void {

		parent::tearDown();

		self::forget();

	}

	/** Propriété de processus : la transaction ne l'annule pas. */
	private static function forget(): void {
		ConfigurationLib::forgetAll();
	}

	private function reload(\structure\Structure $eStructure): Configuration {

		return Configuration::model()
			->select(Configuration::getSelection())
			->whereStructure($eStructure)
			->get();

	}

	/** Le taux proposé à la création d'un produit est celui des réglages des ventes. */
	public function testGetDefaultVat(): void {

		ConfigurationLib::updateProperty($this->eStructure, 'defaultVat', \product\ProductSetting::getStartVat($this->eStructure));

		$defaultVat = $this->reload($this->eStructure)['defaultVat'];

		$this->assertTrue($defaultVat !== NULL, 'un taux posé');
		$this->assertEquals($defaultVat, \product\ProductLib::getDefaultVat($this->eStructure), 'le taux de selling');

		$apps = \Lime::getApps();
		\Lime::setApps(array_values(array_diff($apps, ['commercialisation'])));

		try {
			$this->assertEquals(NULL, \product\ProductLib::getDefaultVat($this->eStructure), 'sans commercialisation/, aucun taux proposé');
		} finally {
			\Lime::setApps($apps);
		}

	}

	/**
	 * Un pays vérifié par l'utilisateur pose le taux de départ de ce pays dans les réglages des ventes. Le cas sans
	 * commercialisation n'est pas couvert : `StructureLib::update()` appelle la vente sous
	 * `StructureSetting::hasCommercialisationApp()`, que seule la version publique ferme.
	 */
	public function testVerifyCountry(): void {

		$eStructure = clone $this->eStructure;
		$eStructure['verifiedCountry'] = TRUE;

		ConfigurationLib::updateProperty($eStructure, 'defaultVat', NULL);

		\structure\StructureLib::update($eStructure, ['verifiedCountry']);

		$this->assertEquals(\product\ProductSetting::getStartVat($eStructure), $this->reload($eStructure)['defaultVat'], 'le taux de départ du pays');

	}

	/**
	 * L'entrée des cagnottes au menu suit la fonctionnalité des cagnottes, et disparait sans elle ou sans
	 * commercialisation/, dont les ventes portent la page.
	 */
	public function testHasMenuWallet(): void {

		\structure\FeatureLib::updateFeature($this->eStructure, 'wallet', TRUE);

		$this->assertTrue(\structure\StructureLib::hasMenuWallet($this->eStructure), 'affichée');
		$this->assertTrue(in_array('wallet', \structure\MenuLib::getCategories($this->eStructure, 'selling')), 'et portée par le menu');

		\structure\FeatureLib::updateFeature($this->eStructure, 'wallet', FALSE);

		$this->assertFalse(\structure\StructureLib::hasMenuWallet($this->eStructure), 'masquée');

		\structure\FeatureLib::updateFeature($this->eStructure, 'wallet', TRUE);

		$apps = \Lime::getApps();
		\Lime::setApps(array_values(array_diff($apps, ['commercialisation'])));

		try {
			$this->assertFalse(\structure\StructureLib::hasMenuWallet($this->eStructure), 'sans commercialisation/, pas d\'entrée');
		} finally {
			\Lime::setApps($apps);
		}

	}

	/** La ferme école place ses compteurs de documents au-dessus de ceux qu'elle a copiés. */
	public function testPlaceDocument(): void {

		$placeDocument = new \ReflectionMethod(SchoolLib::class, 'placeDocument');

		$sales = $this->reload($this->eStructure)['documentSales'];

		$placeDocument->invoke(NULL, $this->eStructure['id'], 'documentSales', $sales + 1000);

		$this->assertEquals($sales + 1000, $this->reload($this->eStructure)['documentSales'], 'le compteur placé');

		$message = NULL;

		try {
			$placeDocument->invoke(NULL, $this->eStructure['id'], 'invoicePrefix', 3);
		} catch(\Exception $e) {
			$message = $e->getMessage();
		}

		$this->assertEquals('Property \'invoicePrefix\' is not a document counter', $message, 'une autre colonne est refusée');

	}

	/**
	 * La copie d'une ferme aligne les taux de TVA proposés sur la source, et le contrôle de la ferme
	 * école en nomme l'écart.
	 */
	public function testAlignConfiguration(): void {

		$getVatErrors = fn() => array_values(array_filter(
			\structure\SchoolLib::checkConfigurationAligned($this->eStructure['id'], $this->eStructureOther['id']),
			fn(string $error) => str_starts_with($error, 'defaultVat ')
		));

		ConfigurationLib::updateProperty($this->eStructure, 'defaultVat', 2);
		$this->inStructure($this->eStructureOther, fn() => ConfigurationLib::updateProperty($this->eStructureOther, 'defaultVat', 3));

		$apps = \Lime::getApps();
		\Lime::setApps(array_values(array_diff($apps, ['commercialisation'])));

		try {
			$this->assertEquals([], \structure\SchoolLib::alignConfiguration($this->eStructure['id'], $this->eStructureOther['id']), 'sans commercialisation/, rien n\'est aligné');
			$this->assertEquals(3, $this->inStructure($this->eStructureOther, fn() => $this->reload($this->eStructureOther))['defaultVat'], 'ni écrit');
			$this->assertEquals([], $getVatErrors(), 'ni contrôlé');
		} finally {
			\Lime::setApps($apps);
		}

		$this->assertEquals(['defaultVat : source 2, ecole 3'], $getVatErrors(), 'l\'écart nommé');

		$changed = \structure\SchoolLib::alignConfiguration($this->eStructure['id'], $this->eStructureOther['id']);

		$this->assertEquals(2, $changed['defaultVat'] ?? NULL, 'la valeur changée rendue');
		$this->assertEquals(2, $this->inStructure($this->eStructureOther, fn() => $this->reload($this->eStructureOther))['defaultVat'], 'écrite');
		$this->assertEquals([], $getVatErrors(), 'plus d\'écart');

	}

	/**
	 * La démonstration ne garde ni les mentions ni le préfixe de la ferme copiée. Lancé par
	 * `DemoLib` sur une base de démonstration recréée, l'appel se lit dans son code, et
	 * l'anonymisation se joue seule sur une ligne posée à l'identifiant de la démonstration, que la
	 * base de développement n'a pas.
	 */
	public function testAnonymizeDemo(): void {

		$method = new \ReflectionMethod(\structure\DemoLib::class, 'anonymizeStructure');

		$lines = array_slice(file($method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1);

		$this->assertTrue(str_contains(implode('', $lines), '\\selling\\ConfigurationLib::anonymizeDemo(new Structure([\'id\' => Structure::DEMO]));'), 'DemoLib appelle ConfigurationLib::anonymizeDemo()');

		$eStructureDemo = new \structure\Structure([
			'id' => \structure\Structure::DEMO,
			'legalCountry' => $this->eStructure['legalCountry'],
			'legalPostcode' => $this->eStructure['legalPostcode'],
		]);

		// Sous la démonstration, comme `DemoLib` la joue sur sa base recréée
		$eConfiguration = $this->inStructure($eStructureDemo, function() use($eStructureDemo) {

			if(Configuration::model()->whereStructure($eStructureDemo)->exists() === FALSE) {
				ConfigurationLib::createForStructure($eStructureDemo);
			}

			$this->setClock('2031-03-04 10:00:00');

			ConfigurationLib::updateProperty($eStructureDemo, 'invoiceHeader', 'Mention de la ferme copiée');

			ConfigurationLib::anonymizeDemo($eStructureDemo);

			return $this->reload($eStructureDemo);

		});

		$this->assertEquals(NULL, $eConfiguration['invoiceHeader'], 'mention effacée');
		$this->assertEquals('FA-20310304-'.\structure\Structure::DEMO.'-', $eConfiguration['invoicePrefix'], 'préfixe propre à la démonstration');
		$this->assertEquals(\structure\DemoLib::getElectronicAddressSiren(\structure\Structure::DEMO), $eConfiguration['defaultElectronicAddress'], 'adresse électronique de démonstration');

	}

}
?>
