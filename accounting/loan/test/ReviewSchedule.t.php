<?php
namespace loan;

/**
 * Les questions de revue sur les emprunts (lot 2 du prévisionnel, bout 7d, situations 10 et 11). B-EMPRUNTS-1, 2 et 4
 * mènent aux emprunts ; B-EMPRUNTS-3 dit, pour chaque emprunt en cours à la clôture, les intérêts courus d'après son
 * échéancier : l'intérêt de l'échéance qui suit, au prorata des jours écoulés depuis le début de sa période
 * (`ScheduleLib::getAccruedInterestAt()`). Rien ne s'écrit.
 *
 * Le Prêt hangar, 12 000 € remboursés in fine au taux de 12 % par mois depuis le 15/01/2026, paie 120 € d'intérêts à
 * chaque échéance : la période qui va du 15 au 15 d'un mois de 31 jours en court 120 / 31 par jour.
 *
 * Lancement : dev/test package=loan file=ReviewSchedule
 */
class ReviewScheduleTest extends \account\AccountingTest {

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

	private function loan(array $values = []): Loan {

		return new Loan($values + [
			'capital' => 12000.0,
			'releasedAt' => '2025-12-15',
			'firstDueAt' => '2026-01-15',
			'frequency' => Loan::MONTHLY,
			'dues' => 24,
			'rate' => 12.0,
			'method' => Loan::BULLET,
			'deferral' => 0,
			'deferralType' => NULL,
			'insurance' => NULL,
			'knownAt' => NULL,
			'knownCapital' => NULL,
			'endedAt' => NULL,
		]);

	}

	private function accrued(Loan $eLoan, string $date): float {
		return ScheduleLib::getAccruedInterestAt($eLoan, ScheduleLib::computeTable($eLoan, new \Collection()), $date);
	}

	public function testAccruedInterest(): void {

		$eLoan = $this->loan();

		$this->assertEquals(61.94, $this->accrued($eLoan, '2026-03-31'), 'seize jours sur les trente et un de la période du 15/03 au 15/04');
		$this->assertEquals(0.0, $this->accrued($eLoan, '2026-03-15'), 'le jour d\'une échéance, la période suivante n\'a encore rien couru');
		$this->assertEquals(81.29, $this->accrued($eLoan, '2026-01-05'), 'la première période part du déblocage');
		$this->assertEquals(0.0, $this->accrued($eLoan, '2025-12-01'), 'rien avant le déblocage');
		$this->assertEquals(0.0, $this->accrued($eLoan, '2027-12-31'), 'rien après la dernière échéance');

		$this->assertEquals(62.86, $this->accrued($this->loan(['releasedAt' => '2025-12-25']), '2026-01-05'), 'débloqué dans la période, les intérêts courent depuis le déblocage : onze jours sur vingt et un');
		$this->assertEquals(0.0, $this->accrued($this->loan(['endedAt' => '2026-06-30']), '2026-07-31'), 'rien après le solde');

		// Débloqué trois mois et demi avant la première échéance : la première période court du 01/10/2025 au
		// 15/01/2026, cent six jours, pour les 120 € d'intérêts que le tableau compte à cette échéance
		$eLoanEarly = $this->loan(['releasedAt' => '2025-10-01']);

		$this->assertEquals(67.92, $this->accrued($eLoanEarly, '2025-11-30'), 'soixante jours sur cent six');
		$this->assertEquals(83.77, $this->accrued($eLoanEarly, '2025-12-14'), 'soixante-quatorze jours sur cent six');
		$this->assertEquals(84.91, $this->accrued($eLoanEarly, '2025-12-15'), 'soixante-quinze jours sur cent six, sans repartir à zéro une période avant l\'échéance');
		$this->assertEquals(103.02, $this->accrued($eLoanEarly, '2025-12-31'), 'quatre-vingt-onze jours sur cent six');

		$this->assertEquals(178.02, $this->accrued($this->loan(['frequency' => Loan::QUARTERLY, 'firstDueAt' => '2026-03-31', 'dues' => 8, 'releasedAt' => '2025-12-31']), '2026-05-15'), 'trimestrielle, 360 € d\'intérêts par échéance : quarante-cinq jours sur les quatre-vingt-onze du 31/03 au 30/06');

	}

	private function create(array $input): Loan {

		$eLoan = new Loan(['eFinancialYear' => LoanLib::getFinancialYear(\structure\Structure::getConnected())]);

		$fw = new \FailWatch();

		$eLoan->build(LoanLib::getPropertiesCreate()($eLoan), $input + [
			'status' => Loan::SIGNED,
			'accountLabel' => self::ACCOUNT,
			'capital' => '12000',
			'releasedAt' => '2025-12-15',
			'firstDueAt' => '2026-01-15',
			'frequency' => Loan::MONTHLY,
			'dues' => '24',
			'rate' => '12',
			'method' => Loan::BULLET,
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

	/** Les emprunts en cours à la date seulement, signés, avec ou sans compte. */
	public function testRunningLoans(): void {

		$eLoanHangar = $this->create(['name' => 'Prêt hangar']);
		$eLoanWithoutAccount = $this->create(['name' => 'Prêt sans compte', 'accountLabel' => '']);
		$this->create(['name' => 'Prêt envisagé', 'status' => Loan::PLANNED]);
		$this->create(['name' => 'Prêt à venir', 'releasedAt' => '2027-01-10', 'firstDueAt' => '2027-02-10']);
		$this->create(['name' => 'Prêt remboursé', 'releasedAt' => '2025-01-01', 'firstDueAt' => '2025-01-15', 'dues' => '12']);

		$cLoan = LoanLib::getAccruedInterestAt('2026-12-31');

		$this->assertEquals([$eLoanHangar['id'], $eLoanWithoutAccount['id']], $cLoan->getIds(), 'ni l\'envisagé, ni celui qui n\'est pas débloqué, ni celui qui ne doit plus rien');
		$this->assertEquals(61.94, $cLoan[$eLoanHangar['id']]['accruedInterest'], 'seize jours sur les trente et un de la période du 15/12 au 15/01');

	}

	public function testReviewQuestions(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear['endDate'] === '2026-12-31', 'F1 a un exercice 2026 clos le 31 décembre') === FALSE) {
			return;
		}

		$eLoan = $this->create(['name' => 'Prêt hangar']);

		foreach(['B-EMPRUNTS-1', 'B-EMPRUNTS-2', 'B-EMPRUNTS-4'] as $questionKey) {

			$dataView = new \stdClass();

			$this->assertEquals(\ViewAction::class, $this->executePage($eFinancialYear, $questionKey, $dataView), $questionKey.' s\'ouvre');
			$this->assertTrue($dataView->loansLink, $questionKey.' mène aux emprunts');
			$this->assertEquals([], $dataView->loansAccrued, $questionKey.' ne compte pas d\'intérêts courus');

		}

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage($eFinancialYear, 'B-EMPRUNTS-3', $dataView), 'B-EMPRUNTS-3 s\'ouvre');
		$this->assertFalse($dataView->loansLink, 'B-EMPRUNTS-3 nomme chaque emprunt, sans le lien vers la liste');
		$this->assertEquals([$eLoan['id']], $dataView->loansAccrued['cLoan']->getIds(), 'l\'emprunt en cours à la clôture');
		$this->assertEquals(61.94, $dataView->loansAccrued['cLoan'][$eLoan['id']]['accruedInterest'], 'ses intérêts courus au 31/12/2026');
		$this->assertEquals(61.94, $dataView->loansAccrued['total'], 'leur total, à confronter au 1688');

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage($eFinancialYear, 'B-EMPRUNTS-5', $dataView), 'B-EMPRUNTS-5 s\'ouvre');
		$this->assertFalse($dataView->loansLink, 'les contrats et garanties ne se lisent pas dans les emprunts');
		$this->assertEquals([], $dataView->loansAccrued, 'ni intérêts courus');

	}

	/** Le panneau d'une question, joué par `\\Page::execute()`, comme `financialYear\\ReviewTest::executePage()`. */
	private function executePage(\financialYear\FinancialYear $eFinancialYear, string $questionKey, \stdClass &$dataView): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		$request = ['id' => (string)$eFinancialYear['id'], 'question' => $questionKey, 'structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		ob_start();

		try {
			\Page::execute([['financialYear/review', 'question', [], NULL]], new \stdClass());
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
