<?php
namespace structure;

/**
 * Une structure qui devient redevable de la TVA voit, une fois l'enregistrement fait, un message qui l'invite à vérifier
 * le taux de ses produits : ses ventes le prennent dès lors, alors qu'il a pu être saisi sans y prêter attention
 * (`ConfigurationLib::becomesVatLiable()`, `pullHasVatEnabled()`).
 *
 * Seul le passage depuis « non redevable » compte, une redevabilité non renseignée valant déjà redevable. Le message
 * se dépose après l'écriture validée, ce qu'une transaction de test ne laisse jamais arriver : le test éprouve donc la
 * détection et la lecture, et que rien ne se dépose sous une transaction ouverte.
 *
 * Lancement : dev/test package=structure file=HasVatEnabled
 */
class HasVatEnabledTest extends \dev\TransactionTest {

	const STRUCTURE = FixtureLib::F3;

	protected function getTransactionModel(): \ModuleModel {
		return Configuration::model();
	}

	public function tearDown(): void {

		parent::tearDown();

		// Propriétés de processus : la transaction ne les annule pas
		ConfigurationLib::forgetAll();
		\session\SessionLib::delete(ConfigurationLib::HAS_VAT_ENABLED);

	}

	private function configuration(?bool $hasVat): Configuration {

		// Écriture hors Lib : le décor pose la redevabilité de départ sans passer par l'historique
		Configuration::model()
			->whereStructure(self::STRUCTURE)
			->update(['hasVat' => $hasVat]);

		ConfigurationLib::forgetAll();

		$eStructure = Structure::model()->select(Structure::getSelection())->whereId(self::STRUCTURE)->get();

		return ConfigurationLib::readByStructure($eStructure);

	}

	private function becomes(?bool $hasVatFrom, string $hasVatTo): bool {

		$eConfiguration = $this->configuration($hasVatFrom);

		$fw = new \FailWatch();

		$eConfiguration->build(['hasVat'], ['hasVat' => $hasVatTo, 'hasVatHistoryConfirmed' => '1']);

		$this->assertTrue($fw->ok(), (string)$fw);

		return ConfigurationLib::becomesVatLiable($eConfiguration, ['hasVat']);

	}

	public function testOnlyBecomingLiableAsksToCheckTheProducts(): void {

		$this->assertTrue($this->becomes(FALSE, '1'), 'non redevable puis redevable');
		$this->assertFalse($this->becomes(NULL, '1'), 'non renseigné vaut déjà redevable');
		$this->assertFalse($this->becomes(TRUE, '1'), 'redevable et le reste');
		$this->assertFalse($this->becomes(TRUE, '0'), 'redevable puis non redevable');

	}

	public function testNothingIsAnnouncedUnderAnOpenTransaction(): void {

		$eConfiguration = $this->configuration(FALSE);
		$eConfiguration->build(['hasVat'], ['hasVat' => '1', 'hasVatHistoryConfirmed' => '1']);

		ConfigurationLib::update($eConfiguration, ['hasVat']);

		$this->assertEquals([], ConfigurationLib::pullHasVatEnabled($eConfiguration['structure']), 'l\'appelant peut encore annuler le changement');

	}

	public function testMessageIsReadOnceByItsStructure(): void {

		$eStructure = new Structure(['id' => self::STRUCTURE]);

		\session\SessionLib::set(ConfigurationLib::HAS_VAT_ENABLED, ['structure' => self::STRUCTURE, 'products' => 4]);

		$this->assertEquals([], ConfigurationLib::pullHasVatEnabled(new Structure(['id' => FixtureLib::F2])), 'une autre structure ne lit rien');
		$this->assertEquals(['products' => 4, 'effectiveAt' => NULL], ConfigurationLib::pullHasVatEnabled($eStructure), 'la structure lit le sien');
		$this->assertEquals([], ConfigurationLib::pullHasVatEnabled($eStructure), 'le message ne se lit qu\'une fois');

	}

}
?>
