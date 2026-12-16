<?php
namespace loan;

/**
 * Les états financiers et les emprunts (lot 2 du prévisionnel, bout 7d, situations 1, 12 et 13) : le bilan et le
 * compte de résultat préparent les emprunts de chaque numéro de compte pour son menu, la part des dettes à plus
 * d'un an du bilan porte le capital que les échéanciers doivent encore un an après la clôture, et la page des
 * dettes du dossier de gestion mène aux emprunts quand il y en a.
 *
 * Le Prêt tracteur, 24 000 € à 0 % en 48 mensualités de 500 € depuis le 15/01/2025, doit 12 000 € au 31/12/2026 et
 * 6 000 € au 31/12/2027 : la part à plus d'un an d'un exercice clos le 31/12/2026.
 *
 * Lancement : dev/test package=loan file=OverviewSchedule
 */
class OverviewScheduleTest extends \account\AccountingTest {

	const ACCOUNT = '16470000';

	private \structure\Structure $eStructureInitial;
	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->eStructureInitial = \structure\Structure::getConnected();

		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());
		\structure\MemberLib::clearCache();
		\structure\Structure::setConnected(\structure\StructureLib::getById(static::STRUCTURE));

		$this->setClock('2026-10-23 12:00:00');

	}

	public function tearDown(): void {

		\structure\Structure::setConnected($this->eStructureInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);
		\structure\MemberLib::clearCache();

		parent::tearDown();

	}

	private function create(array $input = []): Loan {

		$eLoan = new Loan(['eFinancialYear' => LoanLib::getFinancialYear(\structure\Structure::getConnected())]);

		$fw = new \FailWatch();

		$eLoan->build(LoanLib::getPropertiesCreate()($eLoan), $input + [
			'name' => 'Prêt tracteur',
			'status' => Loan::SIGNED,
			'accountLabel' => self::ACCOUNT,
			'capital' => '24000',
			'releasedAt' => '2025-01-01',
			'firstDueAt' => '2025-01-15',
			'frequency' => Loan::MONTHLY,
			'dues' => '48',
			'rate' => '0',
			'method' => Loan::CONSTANT_PAYMENT,
			'deferral' => '0',
			'deferralType' => '',
			'insurance' => '',
			'fees' => '',
			'knownAt' => '',
			'knownCapital' => '',
		]);

		$this->assertTrue($fw->ok(), 'l\'emprunt se crée sans refus ('.implode(', ', array_column($fw->get(), 1)).')');

		LoanLib::create($eLoan);

		return $eLoan;

	}

	/**
	 * Un an après le lendemain de la clôture, des emprunts qui comptent à la clôture seulement : signés, rattachés à
	 * un compte, débloqués au plus tard ce jour-là et qui doivent encore quelque chose.
	 */
	public function testRemainingBeyondOneYear(): void {

		$eFinancialYear = new \financialYear\FinancialYear(['startDate' => '2026-01-01', 'endDate' => '2026-12-31']);

		$this->assertEquals([], LoanLib::getRemainingBeyondOneYear($eFinancialYear), 'aucun emprunt, rien à montrer');

		$eLoan = $this->create();
		$this->create(['name' => 'Prêt envisagé', 'status' => Loan::PLANNED]);
		$this->create(['name' => 'Prêt sans compte', 'accountLabel' => '']);
		$this->create(['name' => 'Prêt de l\'exercice suivant', 'releasedAt' => '2027-01-10', 'firstDueAt' => '2027-02-10']);
		$this->create(['name' => 'Prêt remboursé', 'releasedAt' => '2024-01-01', 'firstDueAt' => '2024-01-15', 'dues' => '24']);

		$remaining = LoanLib::getRemainingBeyondOneYear($eFinancialYear);

		$this->assertEquals('2027-12-31', $remaining['date'], 'douze mois après le lendemain de la clôture');
		$this->assertEquals(6000.0, $remaining['remaining'], 'les échéances de 2027 retranchées');
		$this->assertEquals([$eLoan['id']], $remaining['cLoan']->getIds(), 'ni l\'emprunt envisagé, ni celui sans compte, ni celui débloqué après la clôture, ni celui remboursé');

		$this->assertEquals('2025-02-28', LoanLib::getRemainingBeyondOneYear(new \financialYear\FinancialYear(['startDate' => '2023-03-01', 'endDate' => '2024-02-29']))['date'], 'un exercice clos le 29 février finit son année suivante le 28');

	}

	/**
	 * Le compte de résultat et le bilan d'un exercice clos, dont le bilan de clôture répartit les dettes : douze mois
	 * après le 31/12/2025, le Prêt tracteur doit encore 12 000 €.
	 */
	public function testStatementsPrepareTheLoans(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		if($this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear->isClosed() and $eFinancialYear['endDate'] === '2025-12-31', 'F1 a son exercice 2025 clos le 31 décembre') === FALSE) {
			return;
		}

		$eLoan = $this->create();

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage($eFinancialYear, 'compte-de-resultat', [], $dataView), 'le compte de résultat s\'ouvre');
		$this->assertEquals([$eLoan['id']], $dataView->eStructure['loans']['164']->getIds(), 'le menu du 164 mène à l\'emprunt');

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage($eFinancialYear, 'bilan', [], $dataView), 'le bilan s\'ouvre');
		$this->assertEquals([$eLoan['id']], $dataView->eStructure['loans']['1647']->getIds(), 'le menu du 1647 mène à l\'emprunt');
		$this->assertEquals(12000.0, $dataView->debtTermCurrent['loans']['remaining'], 'la part à plus d\'un an selon l\'échéancier');
		$this->assertEquals('2026-12-31', $dataView->debtTermCurrent['loans']['date'], 'douze mois après la clôture');

	}

	/** Le dossier de gestion d'un exercice clos. */
	public function testManagementFileLeadsToTheLoans(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		if($this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear->isClosed(), 'F1 a son exercice 2025 clos') === FALSE) {
			return;
		}

		$this->create(['name' => 'Prêt sans compte', 'accountLabel' => '']);

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage($eFinancialYear, 'dossier-de-gestion', ['page' => \overview\ManagementFileLib::PAGE_DEBT], $dataView), 'le dossier de gestion s\'ouvre');
		$this->assertFalse($dataView->loansLink, 'sans emprunt rattaché à un compte, les dettes ne mènent à rien');

		$this->create();

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage($eFinancialYear, 'dossier-de-gestion', ['page' => \overview\ManagementFileLib::PAGE_DEBT], $dataView), 'le dossier de gestion s\'ouvre');
		$this->assertTrue($dataView->loansLink, 'les dettes mènent aux emprunts');

	}

	/** Les états financiers, joués par `\\Page::execute()`, comme `financialYear\\ReviewTest::executePage()`. */
	private function executePage(\financialYear\FinancialYear $eFinancialYear, string $view, array $input, \stdClass &$dataView): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		$request = $input + ['view' => $view, 'financialYear' => (string)$eFinancialYear['id'], 'structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		ob_start();

		try {
			\Page::execute([['overview/index', '/@/etats-financiers/{view}', [], NULL]], new \stdClass());
			return 'aucune action';
		} catch(\ViewAction $action) {
			$dataView = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			return \ViewAction::class;
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			ob_end_clean();
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
?>
