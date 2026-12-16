<?php
namespace structure;

/**
 * Sur le bac à sable, l'identité légale d'une structure ne se règle pas sur place (`StructureSetting::$legalOpen`,
 * décidé le 2026-11-21) : chaque structure y porte l'identité fictive que le canal de la production lui donne.
 *
 * Les listes des écritures la portent : `StructureLib::getPropertiesUpdate()` (réglages de la structure),
 * `getPropertiesLegal()` (informations légales), `ConfigurationLib::getPropertiesVat()` et
 * `Configuration::acceptUpdateVatNumber()` (écran de la TVA). Le réglage est posé par main/Lime.s.php au démarrage du
 * bac à sable : le test le ferme lui-même, puis joue l'envoi des réglages de la structure par son administratrice.
 *
 * Non joué ici : l'écran 1 de la comptabilité (`company\OnboardingLib::updateStructure()`), code fermé que ce test
 * publié ne nomme pas, et dont l'envoi ouvert interroge l'annuaire des entreprises.
 *
 * Lancement : dev/test package=structure file=LegalClosed
 */
class LegalClosedTest extends \dev\ApiTest {

	const IDENTITY = [
		'siret' => '00000000000123',
		'legalName' => 'zzTest raison sociale',
		'legalStreet1' => '123 rue ZZZ',
		'legalPostcode' => 'ZZZZZ',
		'legalCity' => 'ZZZ',
	];

	private bool $legalOpenInitial;

	protected function getTransactionModel(): \ModuleModel {
		return Structure::model();
	}

	public function setUp(): void {

		$this->legalOpenInitial = StructureSetting::$legalOpen;

		parent::setUp();

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

		StructureSetting::$legalOpen = $this->legalOpenInitial;

	}

	public function testDevKeepsIdentityOpen(): void {
		$this->assertEquals(TRUE, StructureSetting::$legalOpen, 'hors du bac à sable, une structure règle son identité');
	}

	public function testListsFollowTheSetting(): void {

		$eStructure = $this->getLegalStructure();

		if($eStructure->empty()) {
			return;
		}

		$identity = ['siret', 'legalName', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'legalCountry', 'verifiedCountry'];

		$this->assertEquals(array_keys(self::IDENTITY), array_values(array_intersect(array_keys(self::IDENTITY), StructureLib::getPropertiesUpdate()($eStructure))), 'témoin : ouvert, les réglages écrivent l\'identité');
		$this->assertEquals(TRUE, in_array('vatNumber', ConfigurationLib::getPropertiesVat()), 'témoin : ouvert, l\'écran de la TVA écrit le numéro');

		StructureSetting::$legalOpen = FALSE;

		$this->assertEquals([], array_values(array_intersect($identity, StructureLib::getPropertiesUpdate()($eStructure))), 'fermé, les réglages n\'écrivent plus rien de l\'identité');
		$this->assertEquals(['legalCategory'], StructureLib::getPropertiesLegal($eStructure), 'les informations légales n\'écrivent plus que la forme juridique');
		$this->assertEquals(FALSE, in_array('vatNumber', ConfigurationLib::getPropertiesVat()), 'l\'écran de la TVA n\'écrit plus le numéro');
		$this->assertEquals(FALSE, new Configuration()->acceptUpdateVatNumber(), 'et le formulaire du seul numéro est refusé');

	}

	public function testClosedUpdateKeepsIdentity(): void {

		$eStructure = $this->getLegalStructure();

		if($eStructure->empty()) {
			return;
		}

		$eUser = \user\UserLib::getByEmail('decor.f1.admin@example.org');

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte administrateur de F1 du décor') === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($eUser);

		StructureSetting::$legalOpen = FALSE;

		$action = $this->callPage('structure/structure:doUpdate', [], [
			'id' => $eStructure['id'],
			'name' => $eStructure['name'],
			'legalEmail' => $eStructure['legalEmail'],
			'legalCategory' => $eStructure['legalCategory'],
			'organic' => $eStructure['organic'],
			'siret' => '00000009000001',
			'legalName' => 'zzTest vraie raison sociale',
			'legalStreet1' => '1 rue Réelle',
			'legalPostcode' => '75001',
			'legalCity' => 'Paris',
		]);

		$this->assertEquals(\ReloadAction::class, $action, 'l\'envoi est accepté, le reste des réglages s\'écrit');
		$this->assertEquals(self::IDENTITY, StructureLib::getById($eStructure['id'])->extracts(array_keys(self::IDENTITY)), 'fermé, l\'envoi des réglages laisse l\'identité telle quelle');

	}

	/**
	 * F1 du décor en structure légale au pays vérifié, sous une identité connue du test. Sans Lib ni `build()`, qui
	 * vérifieraient la saisie d'un formulaire : le test pose l'état qu'il veut, que la transaction du cas annule.
	 */
	private function getLegalStructure(): Structure {

		$eStructure = StructureLib::getById(FixtureLib::F1);

		if($this->assertDecorPresent($eStructure->notEmpty(), 'la structure F1') === FALSE) {
			return new Structure();
		}

		Structure::model()->update($eStructure, self::IDENTITY + [
			'isLegal' => TRUE,
			'legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]),
			'verifiedCountry' => TRUE,
		]);

		return StructureLib::getById(FixtureLib::F1);

	}

	/** Une page jouée comme `HttpRoute` la résout, en POST. Rend la classe de l'action levée. */
	private function callPage(string $page, array $get, array $post): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$get, $post, $get + $post];

		try {
			$data = new \stdClass();
			$data->eUserOnline = \user\ConnectionLib::getOnline();

			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $page), $data);
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			$requestMethod->setValue(NULL, $requestMethodInitial);
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
		}

	}

}
?>
