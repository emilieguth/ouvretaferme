<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * L'adresse de facturation électronique que la structure déclare (`Configuration.defaultElectronicAddress`),
 * saisie dans ses informations légales depuis la page d'abonnement : l'étape `siren` refuse une adresse qui
 * nomme une autre entreprise, et l'absence d'adresse reste un choix permis.
 *
 * Décor : F1, établie en France avec son SIRET et sans plateforme agréée. En dev, `\invoicing\ElectronicAddressLib::checkValue()`
 * compare aussi le SIREN, sauf pour les adresses des identifiants de test de la plateforme, qu'aucun cas ne prend.
 * La ligne s'écrit dans une transaction par méthode que \dev\TransactionTest ouvre et annule.
 *
 * Lancement : dev/test package=selling file=ConfigurationElectronicAddress
 */
class ConfigurationElectronicAddressTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	private \structure\Structure $eStructure;

	public function init(): void {

		$this->eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

	}

	public function setUp(): void {

		parent::setUp();

		$this->openStructure($this->eStructure);

	}

	protected function getTransactionModel(): \ModuleModel {
		return Configuration::model();
	}

	public function tearDown(): void {

		parent::tearDown();

		// Propriété de processus : la transaction ne l'annule pas.
		ConfigurationLib::forgetAll();

	}

	private function assertDecor(): bool {

		return (
			$this->assertTrue($this->eStructure->notEmpty(), 'F1 introuvable') and
			$this->assertTrue($this->eStructure->isFrance(), 'F1 est établie en France') and
			$this->assertEquals('000000034', $this->eStructure->siren(), 'le SIREN de F1')
		);

	}

	// La ligne de F1 copiée, comme buildLegalElectronicAddress() la construit : la structure porte le SIRET du formulaire.
	private function build(?string $electronicAddress): array {

		$eConfiguration = clone $this->eStructure->conf(Configuration::class);
		$eConfiguration['structure'] = $this->eStructure;

		$fw = new \FailWatch();

		$eConfiguration->build(['defaultElectronicAddress'], ['defaultElectronicAddress' => $electronicAddress], new \PropertyList('update'));

		return [$eConfiguration, $fw];

	}

	public function testAddressOfTheSiren(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		[$eConfiguration, $fw] = $this->build('000000034');

		$this->assertTrue($fw->ok(), 'le SIREN de la structure est accepté, lu : '.json_encode($fw->get()));
		$this->assertEquals('000000034', $eConfiguration['defaultElectronicAddress']);

		ConfigurationLib::update($eConfiguration, ['defaultElectronicAddress']);

		$this->assertEquals('000000034', Configuration::model()->whereStructure($this->eStructure)->getValue('defaultElectronicAddress'), 'écrite en base');

	}

	public function testAddressOfAnotherSiren(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		[, $fw] = $this->build('123456789');

		$this->assertTrue($fw->has('Configuration::defaultElectronicAddress.siren'), 'une adresse qui nomme un autre SIREN est refusée, lu : '.json_encode($fw->get()));

	}

	public function testNoAddress(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		[$eConfiguration, $fw] = $this->build(NULL);

		$this->assertTrue($fw->ok(), 'le champ est facultatif, lu : '.json_encode($fw->get()));
		$this->assertEquals(NULL, $eConfiguration['defaultElectronicAddress'], 'rien ne s\'écrit');

	}

}
?>
