<?php
namespace financialYear;

/**
 * Une structure de test essaie le module de gestion sans clore d'exercice (décidé le 2026-11-21).
 *
 * `acceptClose()` et `acceptReClose()` la refusent : les boutons de la carte disparaissent, `doClose`,
 * `doReclose` et `:reclose` refusent par leur `addValidate`. La structure de référence est rendue de
 * test en mémoire, sur l'élément connecté que lit `FinancialYear->acceptClosingStructure()`, et
 * `tearDown()` lui rend son type.
 *
 * Lancement : dev/test package=financialYear file=CloseTestStructure
 */
class CloseTestStructureTest extends \account\AccountingTest {

	private ?string $producerTypeInitial;

	public function setUp(): void {

		parent::setUp();

		$this->producerTypeInitial = \structure\Structure::getConnected()->producerType();

		// L'auteur du décor administre la structure de référence : la page de clôture lui est ouverte
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

	}

	public function tearDown(): void {

		\structure\Structure::getConnected()['producerType'] = $this->producerTypeInitial;

		parent::tearDown();

	}

	private function becomeTest(): void {
		\structure\Structure::getConnected()['producerType'] = \structure\Structure::TEST;
	}

	/** Un exercice que la clôture accepte : terminé, au livre des recettes, sans exercice précédent ouvert. */
	private function getClosable(): FinancialYear {

		$this->setClock('2027-01-15 10:00:00');

		$eFinancialYear = $this->findFinancialYearByYear('2026');
		$eFinancialYear['accountingMode'] = FinancialYear::CASH_RECEIPTS;

		return $eFinancialYear;

	}

	public function testCloseIsRefused(): void {

		$eFinancialYear = $this->getClosable();

		if($this->assertTrue($eFinancialYear->acceptClose(), 'l\'exercice 2026 terminé se clôture') === FALSE) {
			return;
		}

		$this->becomeTest();

		$this->assertFalse($eFinancialYear->acceptClose(), 'une structure de test ne le clôture pas');

	}

	public function testReCloseIsRefused(): void {

		$eFinancialYear = new FinancialYear([
			'closeDate' => '2026-02-10',
			'status' => FinancialYear::OPEN,
		]);

		$this->assertTrue($eFinancialYear->acceptReClose(), 'un exercice rouvert se referme');

		$this->becomeTest();

		$this->assertFalse($eFinancialYear->acceptReClose(), 'une structure de test ne le referme pas');

	}

	public function testDoCloseIsRefused(): void {

		$eFinancialYear = $this->getClosable();

		$this->becomeTest();

		$this->assertEquals(\NotExpectedAction::class, $this->post('doClose', $eFinancialYear), 'doClose refuse la clôture d\'une structure de test sans erreur 500');

	}

	/** La classe de l'action que la page lève, ou la classe et le message d'une exception qui n'en est pas une. */
	private function post(string $action, FinancialYear $eFinancialYear): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		$input = ['id' => (string)$eFinancialYear['id'], 'structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input];

		try {
			\Page::execute([['financialYear/index', $action, [], NULL]], new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
?>
