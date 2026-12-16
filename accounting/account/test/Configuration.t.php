<?php
namespace account;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Validation de account\Configuration, l'entité de configuration comptable et précomptable, une ligne
 * dans la base de chaque structure.
 *
 * profileAccountNumber est une colonne JSON, que build() ne sait pas contrôler de l'intérieur :
 * ConfigurationLib::update() l'éclate en seize propriétés virtuelles dérivées de l'enum des profils,
 * et c'est build() qui juge chacune.
 *
 * Toutes les écritures vivent dans la transaction annulée de AccountingTest.
 *
 * Lancement : dev/test package=account file=Configuration
 */
class ConfigurationTest extends AccountingTest {

	use \structure\StructureConnectionFixture;

	public function tearDown(): void {

		parent::tearDown();

		self::forget();

	}

	/** Propriété de processus : la transaction ne l'annule pas. */
	private static function forget(): void {
		ConfigurationLib::forgetAll();
	}

	/** Relu en base et non par ConfigurationLib::getByStructure(), qui rend l'élément de la première lecture. */
	private function reload(): Configuration {

		return Configuration::model()
			->select(Configuration::getSelection())
			->get();

	}

	private function write(array $profileAccountNumber): \FailWatch {

		self::forget();

		$eConfiguration = $this->eStructure->conf(Configuration::class);

		$fw = new \FailWatch();

		$eConfiguration->build(['profileAccountNumber'], ['profileAccountNumber' => $profileAccountNumber], new \PropertyList('update'));

		try {
			ConfigurationLib::update($eConfiguration, ['profileAccountNumber']);
		} catch(\FailAction) {
		}

		return $fw;

	}

	/** Sans ligne, l'accesseur rend les défauts du schéma, et la ligne naît au premier enregistrement. */
	public function testDefaultsUntilTheFirstSave(): void {

		// Par le modèle : le produit ne supprime jamais la ligne, son Lib n'a donc pas de suppression, et le
		// cas veut la base d'une structure qui n'a encore rien enregistré. La condition sur id n'est là que parce
		// que le cadriciel refuse une suppression sans condition (Module.php:4487)
		Configuration::model()->whereId('>', 0)->delete();
		$this->assertTrue($this->reload()->empty(), 'la ligne est bien partie');

		self::forget();

		$eConfiguration = $this->eStructure->conf(Configuration::class);

		$this->assertEquals(NULL, $eConfiguration['id'], 'aucune ligne lue');
		$this->assertEquals([], $eConfiguration['profileAccountNumber']);
		$this->assertEquals(\bank\BankSetting::DEFAULT_AMOUNT_DIFFERENCE_RECONCILIATION_AUTOMATIC, $eConfiguration['reconciliationDifferenceAmountMax']);
		$this->assertEquals(\proof\ProofSetting::MISSING_THRESHOLD, $eConfiguration['proofMissingThreshold']);
		$this->assertFalse($eConfiguration['hasAncillaryActivity']);

		$eConfiguration['reconciliationDifferenceAmountMax'] = 3;
		ConfigurationLib::update($eConfiguration, ['reconciliationDifferenceAmountMax']);

		$eConfigurationSaved = $this->reload();

		$this->assertEquals(1, Configuration::model()->count(), 'une seule ligne');
		$this->assertEquals(3, $eConfigurationSaved['reconciliationDifferenceAmountMax'], 'la valeur enregistrée');
		$this->assertEquals(\proof\ProofSetting::MISSING_THRESHOLD, $eConfigurationSaved['proofMissingThreshold'], 'et les défauts pour le reste de la ligne');

		self::forget();

		$eConfiguration = $this->eStructure->conf(Configuration::class);
		$eConfiguration['reconciliationDifferenceAmountMax'] = 4;
		ConfigurationLib::update($eConfiguration, ['reconciliationDifferenceAmountMax']);

		$this->assertEquals(1, Configuration::model()->count(), 'le second enregistrement réécrit la ligne');
		$this->assertEquals(4, $this->reload()['reconciliationDifferenceAmountMax']);

	}

	/** Une structure sans comptabilité n'a pas les tables du package : les défauts, sans requête. */
	public function testStructureWithoutAccountingReadsDefaults(): void {

		$eStructureWithout = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->join(\structure\Feature::model(), 'm1.id = m2.structure AND m2.hasAccounting = 0')
			->get();

		if($this->assertTrue($eStructureWithout->notEmpty(), 'une structure sans comptabilité en dev') === FALSE) {
			return;
		}

		// Sous elle, comme son écran l'ouvre : ses fonctionnalités, qui disent qu'elle n'a pas de comptabilité, vivent dans la base commune
		$eConfiguration = $this->asConnected($eStructureWithout, fn() => $eStructureWithout->conf(Configuration::class));

		$this->assertEquals(NULL, $eConfiguration['id']);
		$this->assertEquals(\bank\BankSetting::DEFAULT_AMOUNT_DIFFERENCE_RECONCILIATION_AUTOMATIC, $eConfiguration['reconciliationDifferenceAmountMax']);

	}

	/** La ligne d'une autre structure comptable est dans une base fermée : lever plutôt que rendre des défauts plausibles. */
	public function testOtherAccountingStructureIsRefused(): void {

		$eStructureOther = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->join(\structure\Feature::model(), 'm1.id = m2.structure AND m2.hasAccounting = 1')
			->where('m1.id', '!=', $this->eStructure['id'])
			->get();

		if($this->assertTrue($eStructureOther->notEmpty(), 'une seconde structure comptable en dev') === FALSE) {
			return;
		}

		// Ses fonctionnalités lues sous elle, dans la base commune : c'est la lecture de sa configuration, sous la
		// structure du test, que le cas éprouve
		$this->asConnected($eStructureOther, fn() => $eStructureOther->hasAccounting());

		$message = NULL;

		try {
			$eStructureOther->conf(Configuration::class);
		} catch(\Exception $e) {
			$message = $e->getMessage();
		}

		$this->assertTrue($message !== NULL and str_contains($message, 'is read without its database'), 'la lecture lève le refus du produit, lu : '.var_export($message, TRUE));

	}

	/** Un numéro de classe 7 passe, et un compte vidé disparaît du JSON plutôt que d'y rester à ''. */
	public function testLegitimateAccountsAreStored(): void {

		$fw = $this->write([
			\product\Product::FOOD => ['privateAccountNumber' => '7071', 'proAccountNumber' => '7072'],
			\product\Product::PLANT => ['privateAccountNumber' => '', 'proAccountNumber' => '70111'],
		]);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$profileAccountNumber = $this->reload()['profileAccountNumber'];

		$this->assertEquals('7071', $profileAccountNumber[\product\Product::FOOD]['privateAccountNumber']);
		$this->assertEquals('7072', $profileAccountNumber[\product\Product::FOOD]['proAccountNumber']);
		$this->assertEquals(['proAccountNumber' => '70111'], $profileAccountNumber[\product\Product::PLANT], 'un compte vidé disparaît');

	}

	/** Le fail porte le nom du champ affiché, c'est lui que [data-wrapper] rattache à la ligne. */
	public function testForbiddenAccountClassIsRejectedUnderTheFieldName(): void {

		$this->write([\product\Product::FOOD => ['privateAccountNumber' => '7071']]);

		$profileAccountNumberBefore = $this->reload()['profileAccountNumber'];

		$fw = $this->write([\product\Product::FOOD => ['privateAccountNumber' => '512']]);

		$this->assertTrue($fw->has('Configuration::foodPrivateAccountNumber.class'), json_encode($fw->get()));
		$this->assertEquals($profileAccountNumberBefore, $this->reload()['profileAccountNumber'], 'rien n\'est écrit');

	}

	/** Les seize rappels se dérivent de l'enum : aucun profil ne doit passer sans contrôle de classe. */
	public function testEveryProfileOfTheEnumIsChecked(): void {

		foreach(\product\Product::model()->getPropertyEnum('profile') as $profile) {

			foreach(['privateAccountNumber' => 'Private', 'proAccountNumber' => 'Pro'] as $key => $suffix) {

				$fw = $this->write([$profile => [$key => '512']]);

				$this->assertTrue(
					$fw->has('Configuration::'.$profile.$suffix.'AccountNumber.class'),
					'le profil '.$profile.' est contrôlé sur '.$key.' : '.json_encode($fw->get())
				);

			}

		}

	}

	/** build() ne juge pas l'index posté : le tri est à la charge du code. */
	public function testForgedKeysAreDroppedWithoutLosingTheStoredAccounts(): void {

		$this->write([\product\Product::PLANT => ['privateAccountNumber' => '70112', 'proAccountNumber' => '70111']]);

		$fw = $this->write([
			\product\Product::PLANT => ['privateAccountNumber' => '70112', 'zorglubAccountNumber' => '512000'],
			'zorglub' => ['privateAccountNumber' => '7071'],
		]);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$profileAccountNumber = $this->reload()['profileAccountNumber'];

		$this->assertFalse(isset($profileAccountNumber['zorglub']), 'un profil hors enum est écarté');
		$this->assertFalse(isset($profileAccountNumber[\product\Product::PLANT]['zorglubAccountNumber']), 'une clé de compte inconnue est écartée');
		$this->assertEquals('70112', $profileAccountNumber[\product\Product::PLANT]['privateAccountNumber'], 'le compte légitime survit');

	}

	/** Le plafond métier n'est pas dans le schéma : il ne tient que par le rappel, et le POST est contournable. */
	public function testReconciliationAmountIsBoundedServerSide(): void {

		$eConfiguration = $this->eStructure->conf(Configuration::class);

		foreach([-1, \bank\BankSetting::MAX_AMOUNT_DIFFERENCE_RECONCILIATION_AUTOMATIC + 1, 99] as $amount) {

			$fw = new \FailWatch();
			$eConfiguration->build(['reconciliationDifferenceAmountMax'], ['reconciliationDifferenceAmountMax' => $amount], new \PropertyList('update'));

			$this->assertTrue(
				$fw->has('Configuration::reconciliationDifferenceAmountMax.check'),
				$amount.' est refusé : '.json_encode($fw->get())
			);

		}

		$fw = new \FailWatch();
		$eConfiguration->build(['reconciliationDifferenceAmountMax'], ['reconciliationDifferenceAmountMax' => \bank\BankSetting::MAX_AMOUNT_DIFFERENCE_RECONCILIATION_AUTOMATIC], new \PropertyList('update'));
		$this->assertTrue($fw->ok(), 'le plafond lui-même passe : '.json_encode($fw->get()));

	}

	/** L'accesseur est mémoïsé par id de structure : la seconde lecture rend le même objet, et une autre structure le sien. */
	public function testAccessorIsMemoisedPerStructure(): void {

		$eStructureWithout = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->join(\structure\Feature::model(), 'm1.id = m2.structure AND m2.hasAccounting = 0')
			->get();

		$first = $this->eStructure->conf(Configuration::class);

		$this->assertTrue($first === $this->eStructure->conf(Configuration::class), 'la seconde lecture rend le même objet');

		if($eStructureWithout->notEmpty()) {
			$this->assertFalse($first === $this->asConnected($eStructureWithout, fn() => $eStructureWithout->conf(Configuration::class)), 'une autre structure rend le sien');
		}

	}

	/** L'élément écrit n'est pas forcément celui que l'accesseur a rendu : la relecture doit voir l'écriture. */
	public function testAccessorReadsWhatWasJustWritten(): void {

		$amountBefore = $this->eStructure->conf(Configuration::class)['reconciliationDifferenceAmountMax'];
		$amountAfter = ($amountBefore === \bank\BankSetting::MAX_AMOUNT_DIFFERENCE_RECONCILIATION_AUTOMATIC) ? 0 : \bank\BankSetting::MAX_AMOUNT_DIFFERENCE_RECONCILIATION_AUTOMATIC;

		// Une copie, pour que la relecture ne puisse pas rendre l'élément même qui a été écrit
		$eConfiguration = clone $this->eStructure->conf(Configuration::class);
		$eConfiguration['reconciliationDifferenceAmountMax'] = $amountAfter;

		ConfigurationLib::update($eConfiguration, ['reconciliationDifferenceAmountMax']);
		$this->assertEquals($amountAfter, $this->eStructure->conf(Configuration::class)['reconciliationDifferenceAmountMax'], 'après update()');

		ConfigurationLib::informTaxOffice($eConfiguration);
		$this->assertEquals(\Clock::date(), $this->eStructure->conf(Configuration::class)['ancillaryTaxOfficeInformedAt'], 'après informTaxOffice()');

		ConfigurationLib::resetTaxOffice($eConfiguration);
		$this->assertEquals(NULL, $this->eStructure->conf(Configuration::class)['ancillaryTaxOfficeInformedAt'], 'après resetTaxOffice()');

	}

}
?>
