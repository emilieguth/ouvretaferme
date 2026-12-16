<?php
namespace loan;

/**
 * Les points de clôture des emprunts et de leurs intérêts (lot 2 du prévisionnel, bout 7d, situations 8 et 9) :
 * `ClosingLib::getChecksData()` lit une fois les emprunts qui comptent à la clôture, et chaque point porte, pour lui
 * tout entier, ce que disent les échéanciers en regard de la saisie, qu'il ne pré-remplit pas.
 *
 * Deux emprunts sur le même compte, que les chiffres se lisent de tête. Le Prêt hangar, 12 000 € remboursés in fine
 * au taux de 12 %, paie 120 € d'intérêts chaque mois et doit encore tout son capital au 31 décembre. Le Prêt
 * tracteur, 24 000 € à 0 % en 48 mensualités de 500 € depuis le 15/01/2025, doit 12 000 € au 31/12/2026 et ne paie
 * aucun intérêt.
 *
 * Lancement : dev/test package=loan file=ClosingSchedule
 */
class ClosingScheduleTest extends \account\AccountingTest {

	/** Deux comptes d'emprunt que F1 ne mouvemente pas : le solde n'est fait que des écritures du cas. */
	const ACCOUNT = '16470000';
	const ACCOUNT_PLANNED = '16450000';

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

	/** Le décor tient si F1 a un exercice 2026 ouvert, en comptabilité, qui ne mouvemente pas les comptes du cas. */
	private function assertDecor(): bool {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		return (
			$this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear->isClosed() === FALSE, 'F1 a son exercice 2026 ouvert') and
			$this->assertDecorPresent($eFinancialYear->isCashReceipts() === FALSE, 'l\'exercice 2026 de F1 se tient en comptabilité') and
			$this->assertDecorPresent(\journal\OperationLib::getTotalsByAccount($eFinancialYear, [self::ACCOUNT, self::ACCOUNT_PLANNED])->empty(), 'F1 ne mouvemente aucun des deux comptes du cas en 2026')
		);

	}

	private function create(array $input): Loan {

		$eLoan = new Loan(['eFinancialYear' => LoanLib::getFinancialYear(\structure\Structure::getConnected())]);

		$fw = new \FailWatch();

		$eLoan->build(LoanLib::getPropertiesCreate()($eLoan), $input + [
			'status' => Loan::SIGNED,
			'accountLabel' => self::ACCOUNT,
			'frequency' => Loan::MONTHLY,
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
	 * Les deux emprunts du compte, un troisième soldé le 15/06/2026 (6 000 € in fine à 12 %, 60 € d'intérêts par
	 * mois), un emprunt envisagé sur un autre compte, un emprunt signé sans compte et un emprunt débloqué après la
	 * clôture.
	 */
	private function createLoans(): array {

		$eLoanHangar = $this->create([
			'name' => 'Prêt hangar',
			'capital' => '12000',
			'releasedAt' => '2025-12-15',
			'firstDueAt' => '2026-01-15',
			'dues' => '24',
			'rate' => '12',
			'method' => Loan::BULLET,
		]);

		$eLoanTractor = $this->create([
			'name' => 'Prêt tracteur',
			'capital' => '24000',
			'releasedAt' => '2025-01-01',
			'firstDueAt' => '2025-01-15',
			'dues' => '48',
			'rate' => '0',
			'method' => Loan::CONSTANT_PAYMENT,
		]);

		$eLoanRepaid = $this->create([
			'name' => 'Prêt soldé',
			'capital' => '6000',
			'releasedAt' => '2025-07-01',
			'firstDueAt' => '2025-07-15',
			'dues' => '12',
			'rate' => '12',
			'method' => Loan::BULLET,
		]);

		$this->create([
			'name' => 'Prêt envisagé',
			'status' => Loan::PLANNED,
			'accountLabel' => self::ACCOUNT_PLANNED,
			'capital' => '6000',
			'releasedAt' => '2026-02-01',
			'firstDueAt' => '2026-03-01',
			'dues' => '12',
			'rate' => '12',
			'method' => Loan::BULLET,
		]);

		$this->create([
			'name' => 'Prêt sans compte',
			'accountLabel' => '',
			'capital' => '6000',
			'releasedAt' => '2026-02-01',
			'firstDueAt' => '2026-03-01',
			'dues' => '12',
			'rate' => '12',
			'method' => Loan::BULLET,
		]);

		$this->create([
			'name' => 'Prêt de l\'exercice suivant',
			'capital' => '6000',
			'releasedAt' => '2027-01-10',
			'firstDueAt' => '2027-02-10',
			'dues' => '12',
			'rate' => '12',
			'method' => Loan::BULLET,
		]);

		return [$eLoanHangar, $eLoanTractor, $eLoanRepaid];

	}

	/** Le capital au crédit du compte, que les points des emprunts et de leurs intérêts aient une ligne. */
	private function insertOperation(\financialYear\FinancialYear $eFinancialYear): void {

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'date' => '2026-01-01',
			'accountNumber' => self::ACCOUNT,
			'accountLabel' => self::ACCOUNT,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'Décor des points de clôture des emprunts',
			'type' => \journal\Operation::CREDIT,
			'amount' => 24000.0,
			'isOpening' => TRUE,
		]);

		// Hors build() : le cas pose le solde qu'il éprouve, sans contrepartie, que la saisie exigerait. La
		// transaction de la méthode emporte la ligne.
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	private static function findCheck(array $checks, string $key): array {
		return array_find($checks, fn(array $check) => $check['key'] === $key) ?? [];
	}

	public function testChecksCarryTheSchedules(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		[$eLoanHangar, $eLoanTractor, $eLoanRepaid] = $this->createLoans();
		$this->insertOperation($eFinancialYear);

		$eStructure = \structure\Structure::getConnected();

		$this->assertTrue(LoanSetting::acceptLinks($eStructure), 'l\'auteur du décor lit les emprunts');

		$data = \financialYear\ClosingLib::getChecksData($eStructure, $eFinancialYear);

		$this->assertEquals([$eLoanTractor['id'], $eLoanHangar['id']], $data['loanSchedule']['cLoan']->getIds(), 'le capital restant dû des deux emprunts qui courent à la clôture, par date de déblocage : ni le soldé, ni l\'envisagé, ni celui sans compte, ni celui débloqué après la clôture');
		$this->assertEquals(24000.0, $data['loanSchedule']['remaining'], 'le capital restant dû des deux emprunts au 31/12/2026');
		$this->assertEquals([$eLoanTractor['id'], $eLoanRepaid['id'], $eLoanHangar['id']], $data['loanSchedule']['cLoanInterest']->getIds(), 'les intérêts de l\'exercice comptent aussi l\'emprunt soldé en cours d\'exercice, que le 661 porte');
		$this->assertEquals(1800.0, $data['loanSchedule']['interest'], 'les douze échéances de l\'exercice du Prêt hangar et les six du Prêt soldé, rien pour le Prêt tracteur à 0 %');

		$checks = \financialYear\ClosingLib::getChecks($eStructure, $eFinancialYear, $data);

		$checkLoan = self::findCheck($checks, 'loan');
		$checkLoanInterest = self::findCheck($checks, 'loanInterest');

		$this->assertEquals(24000.0, $checkLoan['loanSchedule']['remaining'], 'le point des emprunts porte le chiffre des échéanciers');
		$this->assertEquals(NULL, $checkLoan['balances'][self::ACCOUNT]['stated'], 'sans le recopier dans la saisie');
		$this->assertEquals(1800.0, $checkLoanInterest['loanSchedule']['interest'], 'le point des intérêts porte celui des échéanciers');
		$this->assertEquals(NULL, $checkLoanInterest['balances'][self::ACCOUNT]['stated'], 'sans le recopier dans la saisie');

	}

	public function testNothingWithoutLinks(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$this->createLoans();
		$this->insertOperation($eFinancialYear);

		// Un utilisateur qui ne lit pas les emprunts : aucun lien ne s'y pose
		\user\ConnectionLib::setOnline(new \user\User());
		\structure\MemberLib::clearCache();

		$eStructure = \structure\Structure::getConnected();

		$this->assertFalse(LoanSetting::acceptLinks($eStructure), 'sans droit de lecture, aucun lien');

		$data = \financialYear\ClosingLib::getChecksData($eStructure, $eFinancialYear);

		$this->assertEquals([], $data['loanSchedule'], 'rien des échéanciers');

	}

	/** Un exercice qui ne suit pas l'année civile compte les échéances de ses bornes, et elles seules. */
	public function testInterestFollowsTheFinancialYear(): void {

		$eLoan = new Loan([
			'id' => 1,
			'accountLabel' => self::ACCOUNT,
			'capital' => 12000.0,
			'releasedAt' => '2025-06-01',
			'firstDueAt' => '2025-07-01',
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
			'cRealignment' => new \Collection(),
		]);

		$this->assertEquals(1440.0, LoanLib::getInterestBetween(new \Collection([1 => $eLoan]), '2025-07-01', '2026-06-30'), 'du 01/07/2025 au 30/06/2026, bornes comprises : douze échéances');
		$this->assertEquals(1320.0, LoanLib::getInterestBetween(new \Collection([1 => $eLoan]), '2025-07-02', '2026-06-30'), 'l\'échéance de la veille de l\'exercice ne compte pas');

	}

}
?>
