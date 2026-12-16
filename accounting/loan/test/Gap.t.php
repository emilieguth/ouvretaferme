<?php
namespace loan;

/**
 * La carte d'écart de la fiche d'un emprunt (lot 2 du prévisionnel, bout 4, spec règle 12) : le capital restant dû
 * des tableaux contre le solde créditeur du compte d'emprunt au dernier jour du dernier exercice clos, tel que
 * `LoanLib::prepareRead()` le pose sur l'emprunt pour la page.
 *
 * Les emprunts sont à 0 % pour que chaque capital restant dû se compte de tête : 24 000 € en 24 mensualités de
 * 1 000 € à partir du 15/01/2025 doivent encore 12 000 € au 31/12/2025, 6 000 € en 12 mensualités de 500 € à partir
 * du 15/07/2025 en doivent 3 000.
 *
 * Lancement : dev/test package=loan file=Gap
 */
class GapTest extends \account\AccountingTest {

	/** Trois comptes d'emprunt que F1 ne mouvemente pas : le solde n'est fait que des écritures du cas. */
	const ACCOUNT = '16470000';
	const ACCOUNT_OTHER = '16450000';
	const ACCOUNT_EMPTY = '16460000';

	private \structure\Structure $eStructureInitial;
	private \user\User $eUserInitial;
	private array $membersOnlineInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->eStructureInitial = \structure\Structure::getConnected();
		$this->membersOnlineInitial = self::getMemberCache()->getValue();

		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());
		\structure\Structure::setConnected(\structure\StructureLib::getById(static::STRUCTURE));

		$this->setClock('2026-10-23 12:00:00');

		$this->setTenue(\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL);

	}

	public function tearDown(): void {

		self::getMemberCache()->setValue(NULL, $this->membersOnlineInitial);
		\structure\Structure::setConnected($this->eStructureInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);
		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		parent::tearDown();

	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

	private function setTenue(string $accountingMode, string $accountingType): void {

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {
			// Sans build() : la tenue d'un exercice ne se change pas par un formulaire, le cas pose celle qu'il éprouve
			\financialYear\FinancialYear::model()->update($eFinancialYear, ['accountingMode' => $accountingMode, 'accountingType' => $accountingType]);
		}

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

	}

	/** Le décor tient si F1 a son exercice 2025 clos et ne mouvemente pas les comptes du cas. */
	private function assertDecor(): bool {

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		return (
			$this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear->isClosed(), 'F1 a son exercice 2025 clos') and
			$this->assertDecorPresent(\journal\OperationLib::getTotalsByAccount($eFinancialYear, [self::ACCOUNT, self::ACCOUNT_OTHER, self::ACCOUNT_EMPTY])->empty(), 'F1 ne mouvemente aucun des trois comptes du cas en 2025')
		);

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
			'dues' => '24',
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

	private function createSmall(array $input = []): Loan {

		return $this->create($input + [
			'name' => 'Prêt serre',
			'capital' => '6000',
			'releasedAt' => '2025-07-01',
			'firstDueAt' => '2025-07-15',
			'dues' => '12',
		]);

	}

	/** Une écriture sur le compte, à l'exercice de sa date. */
	private function insertOperation(string $accountLabel, float $amount, string $type, string $date, bool $isOpening = FALSE): void {

		$eOperation = new \journal\Operation([
			'financialYear' => $this->findFinancialYearByYear(substr($date, 0, 4)),
			'date' => $date,
			'accountNumber' => $accountLabel,
			'accountLabel' => $accountLabel,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'Décor de l\'écart au compte d\'emprunt',
			'type' => $type,
			'amount' => $amount,
			'isOpening' => $isOpening,
		]);

		// Hors build() : le cas pose le solde qu'il éprouve, sans contrepartie, que la saisie exigerait. La
		// transaction de la méthode emporte la ligne.
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	/**
	 * Un solde créditeur de 12 234,56 € au 31/12/2025 : l'à-nouveau de 2025 et un remboursement, encadrés d'écritures
	 * en 2024 et en 2026 qui ne doivent pas compter, l'à-nouveau de 2026 compris.
	 */
	private function insertBalance(string $accountLabel): void {

		$this->insertOperation($accountLabel, 30000.0, \journal\Operation::CREDIT, '2024-06-01');
		$this->insertOperation($accountLabel, 20234.56, \journal\Operation::CREDIT, '2025-01-01', isOpening: TRUE);
		$this->insertOperation($accountLabel, 8000.0, \journal\Operation::DEBIT, '2025-09-30');
		$this->insertOperation($accountLabel, 12234.56, \journal\Operation::CREDIT, '2026-01-01', isOpening: TRUE);
		$this->insertOperation($accountLabel, 1000.0, \journal\Operation::DEBIT, '2026-01-15');

	}

	private function read(Loan $eLoan): ?array {

		$eLoanRead = LoanLib::getById($eLoan['id']);

		LoanLib::prepareRead($eLoanRead, LoanLib::getFinancialYear(\structure\Structure::getConnected()));

		return $eLoanRead['gap'];

	}

	private function readOpenYears(Loan $eLoan): array {

		$eLoanRead = LoanLib::getById($eLoan['id']);

		LoanLib::prepareRead($eLoanRead, LoanLib::getFinancialYear(\structure\Structure::getConnected()));

		return $eLoanRead['openYears'];

	}

	/** Le livre des recettes n'a pas de compte d'emprunt ; la trésorerie et l'engagement ont la carte. */
	public function testTheRegimes(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$eLoan = $this->create();
		$this->insertBalance(self::ACCOUNT);

		// L'assujettissement ne change rien à l'écart : le scénario parcourt les deux cas sans rien y lire
		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eLoan) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {

				$this->setTenue($accountingMode, \financialYear\FinancialYear::CASH);
				$this->assertEquals(NULL, $this->read($eLoan), 'aucune carte au livre des recettes ('.$label.')');

			} else {

				foreach([\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::ACCRUAL] as $accountingType) {

					$this->setTenue($accountingMode, $accountingType);

					$gap = $this->read($eLoan);

					$this->assertEquals(12000.0, $gap['remaining'], 'le tableau au 31/12/2025, douze mensualités payées ('.$label.', '.$accountingType.')');
					$this->assertEquals(12234.56, $gap['balance'], 'le solde créditeur de 2025 seul, son à-nouveau compté une fois ('.$label.', '.$accountingType.')');
					$this->assertEquals(234.56, $gap['gap'], 'l\'écart ('.$label.', '.$accountingType.')');
					$this->assertEquals([$eLoan['id']], $gap['cLoan']->getIds(), 'un emprunt sur le compte ('.$label.', '.$accountingType.')');
					$this->assertEquals('2025-12-31', $gap['eFinancialYear']['endDate'], 'au dernier jour du dernier exercice clos ('.$label.', '.$accountingType.')');

				}

			}

		});

	}

	/** CL-14 : deux emprunts signés sur un compte, l'écart est celui du compte, et un envisagé n'y entre jamais. */
	public function testTwoLoansOnOneAccount(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$eLoan = $this->create();
		$eLoanSmall = $this->createSmall();
		$eLoanPlanned = $this->createSmall(['name' => 'Prêt hangar', 'status' => Loan::PLANNED]);
		$eLoanOther = $this->createSmall(['name' => 'Prêt bétaillère', 'accountLabel' => self::ACCOUNT_OTHER]);

		$this->insertBalance(self::ACCOUNT);
		$this->insertOperation(self::ACCOUNT_OTHER, 3000.0, \journal\Operation::CREDIT, '2025-07-01');

		foreach([$eLoan, $eLoanSmall] as $eLoanRead) {

			$gap = $this->read($eLoanRead);

			$this->assertEquals(15000.0, $gap['remaining'], 'les deux tableaux ensemble, sans l\'envisagé ni l\'emprunt d\'un autre compte ('.$eLoanRead['name'].')');
			$this->assertEquals(-2765.44, $gap['gap'], 'l\'écart du compte entier ('.$eLoanRead['name'].')');
			$this->assertEquals([$eLoan['id'], $eLoanSmall['id']], $gap['cLoan']->getIds(), 'les deux emprunts signés du compte, que la carte nomme ('.$eLoanRead['name'].')');

		}

		$this->assertEquals(NULL, $this->read($eLoanPlanned), 'un envisagé n\'est jamais comparé au compte');
		$this->assertEquals(NULL, $this->read($eLoanOther), 'l\'autre compte colle à son tableau, 3 000 € de chaque côté');

	}

	/** Un compte débiteur, un compte qui colle au centime près, et un compte sans aucune écriture. */
	public function testTheBalances(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$eLoan = $this->create();
		$this->insertOperation(self::ACCOUNT, 500.0, \journal\Operation::DEBIT, '2025-03-15');

		$gap = $this->read($eLoan);

		$this->assertEquals(-500.0, $gap['balance'], 'un compte débiteur a un solde créditeur négatif');
		$this->assertEquals(-12500.0, $gap['gap'], 'son écart au tableau');

		$eLoanExact = $this->create(['accountLabel' => self::ACCOUNT_OTHER]);
		$this->insertOperation(self::ACCOUNT_OTHER, 11999.99, \journal\Operation::CREDIT, '2025-01-01', isOpening: TRUE);

		$this->assertEquals(-0.01, $this->read($eLoanExact)['gap'], 'un centime d\'écart se montre, sans seuil');

		$this->insertOperation(self::ACCOUNT_OTHER, 0.01, \journal\Operation::CREDIT, '2025-12-31');

		$this->assertEquals(NULL, $this->read($eLoanExact), 'aucune carte quand le compte colle au tableau');

		$eLoanEmpty = $this->create(['accountLabel' => self::ACCOUNT_EMPTY]);

		$this->assertEquals(0.0, $this->read($eLoanEmpty)['balance'], 'un compte sans écriture sur l\'exercice a un solde nul, et l\'écart est le tableau entier');

		$eLoanWithout = $this->create(['accountLabel' => '']);

		$this->assertEquals(NULL, $this->read($eLoanWithout), 'un emprunt sans compte n\'est pas comparé');

	}

	/** Avec une carte, le tableau s'ouvre sur l'année du dernier exercice clos, celle du capital comparé ; sans carte, sur l'année en cours. */
	public function testTheOpenYear(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$eLoan = $this->create();
		$this->insertOperation(self::ACCOUNT, 11000.0, \journal\Operation::CREDIT, '2025-01-01', isOpening: TRUE);

		$this->assertEquals([2025], $this->readOpenYears($eLoan), 'l\'année de l\'écart');

		$this->insertOperation(self::ACCOUNT, 1000.0, \journal\Operation::CREDIT, '2025-12-31');

		$this->assertEquals([2026], $this->readOpenYears($eLoan), 'l\'année en cours, le compte collant au tableau');

	}

	/** Sans exercice clos, rien à comparer : l'exercice ouvert peut encore changer. */
	public function testWithoutClosedFinancialYear(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$eLoan = $this->create();
		$this->insertBalance(self::ACCOUNT);

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {
			// Sans build() : un exercice ne se rouvre pas par un formulaire, le cas pose une structure qui n'a rien clos
			\financialYear\FinancialYear::model()->update($eFinancialYear, ['status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);
		}

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		$this->assertEquals(NULL, $this->read($eLoan), 'aucune carte sans exercice clos');

	}

	/** Un exercice clos au livre des recettes n'a pas de compte d'emprunt à comparer, même si le suivant passe en compta complète. */
	public function testClosedInCashReceipts(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$eLoan = $this->create();
		$this->insertBalance(self::ACCOUNT);

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {

			$accountingMode = $eFinancialYear->isClosed() ? \financialYear\FinancialYear::CASH_RECEIPTS : \financialYear\FinancialYear::ACCOUNTING;

			// Sans build() : la tenue d'un exercice ne se change pas par un formulaire, le cas pose le passage du livre des recettes à la compta complète
			\financialYear\FinancialYear::model()->update($eFinancialYear, ['accountingMode' => $accountingMode, 'accountingType' => \financialYear\FinancialYear::CASH]);

		}

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		$this->assertEquals(\financialYear\FinancialYear::ACCOUNTING, LoanLib::getFinancialYear(\structure\Structure::getConnected())['accountingMode'], 'l\'exercice en cours est en compta complète');
		$this->assertEquals(NULL, $this->read($eLoan), 'aucune carte quand le dernier exercice clos est au livre des recettes');

	}

	/**
	 * Le capital restant dû vient du tableau en vigueur : recalé au 15/06/2025 sur 15 000 € en 15 mensualités, le
	 * prêt doit 9 000 € au 31/12/2025 ; soldé le 01/10/2025, il ne doit plus rien, et soldé après la clôture, il doit
	 * encore ce que son tableau disait au 31/12/2025.
	 */
	public function testRealignedAndSettled(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$eLoan = $this->create();
		$eLoanSmall = $this->createSmall();

		$this->insertBalance(self::ACCOUNT);

		$eRealignment = new Realignment(['id' => NULL, 'loan' => LoanLib::getById($eLoan['id'])]);

		$fw = new \FailWatch();
		$eRealignment->build(RealignmentLib::getPropertiesCreate(), ['date' => '2025-06-15', 'capital' => '15000', 'rate' => '', 'dues' => '15']);
		$this->assertTrue($fw->ok(), 'le recalage s\'enregistre sans refus ('.implode(', ', array_column($fw->get(), 1)).')');
		RealignmentLib::create($eRealignment);

		$this->assertEquals(12000.0, $this->read($eLoan)['remaining'], 'le prêt recalé, 9 000 €, et le petit prêt, 3 000 €');

		foreach(['2025-10-01' => 9000.0, '2026-03-01' => 12000.0] as $endedAt => $remaining) {

			$eLoanSettled = LoanLib::getById($eLoanSmall['id']);

			$fw = new \FailWatch();
			$eLoanSettled->build(['endedAt'], ['endedAt' => $endedAt]);
			$this->assertTrue($fw->ok(), 'le solde au '.$endedAt);
			LoanLib::update($eLoanSettled, ['endedAt']);

			$this->assertEquals($remaining, $this->read($eLoan)['remaining'], 'le petit prêt soldé le '.$endedAt);

		}

		$this->assertEquals(234.56, $this->read($eLoanSmall)['gap'], 'la fiche du prêt soldé porte l\'écart du compte');

	}

}
?>
