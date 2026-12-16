<?php
namespace financialYear;

/**
 * Les pièces à confronter du lot de clôture du même nom : le relevé de compte courant d'associé, le
 * justificatif de dépôt de garantie, le récapitulatif annuel de paie, les intérêts des tableaux
 * d'amortissement et le relevé de placement. ClosingLib::getChecksData() les lit sur le décor F1, dont
 * l'exercice du jour ne porte aucune écriture : les écritures et les montants saisis ici sont les seuls
 * que les points voient.
 *
 * Lancement : dev/test package=financialYear file=ClosingPieces
 */
class ClosingPiecesTest extends \preaccounting\FecFixtureTest {

	/** L'assujettissement mémoïsé avant que setHasVat() le change, rendu en fin de cas. */
	private ?bool $hasVatSaved = NULL;

	/** L'utilisateur connecté au début du cas, que testPiecesRender() remplace. */
	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		if($this->hasVatSaved !== NULL) {
			\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVatSaved;
			$this->hasVatSaved = NULL;
		}

		parent::tearDown();

	}

	/**
	 * Chaque point porte ses lignes, son solde dans le sens de la pièce et l'écart avec ce qui a été
	 * saisi, dans les quatre régimes. Le 64117 du gérant et le 509 n'ont pas de ligne, l'emprunt a sa
	 * ligne d'intérêts, et les intérêts se confrontent au total du 6611.
	 */
	public function testPiecesAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createOperations([
			['4551', \journal\Operation::CREDIT, 3000.00],
			['275', \journal\Operation::DEBIT, 500.00],
			['64111', \journal\Operation::DEBIT, 10000.00],
			['64117', \journal\Operation::DEBIT, 22000.00],
			['645', \journal\Operation::DEBIT, 4000.00],
			['1641', \journal\Operation::CREDIT, 40000.00],
			['6611', \journal\Operation::DEBIT, 1200.00],
			['501', \journal\Operation::DEBIT, 2000.00],
			['509', \journal\Operation::CREDIT, 300.00],
		]);

		$this->createReconciliations([
			ReconciliationLib::CHECK_ASSOCIATE_ACCOUNT => ['45510000' => 2800.00],
			ReconciliationLib::CHECK_PAYROLL => ['64100000' => 10000.00],
			ReconciliationLib::CHECK_LOAN_INTEREST => ['16410000' => 1150.00],
		]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			[, $checks] = $this->getChecks();

			$read = fn(string $key) => array_map(fn(array $line) => [$line['amount'] ?? NULL, $line['stated'], $line['gap'], $line['hasFile']], $checks[$key]['balances']);

			$this->assertEquals(['45510000' => [3000.0, 2800.0, 200.0, TRUE]], $read('associateAccount'), $label.' : le compte courant doit 3 000 €, le relevé 2 800');
			$this->assertEquals(['27500000' => [500.0, NULL, NULL, TRUE]], $read('deposit'), $label.' : la caution, sans justificatif saisi');
			$this->assertEquals(['64100000' => [10000.0, 10000.0, 0.0, TRUE], '64500000' => [4000.0, NULL, NULL, FALSE]], $read('payroll'), $label.' : le 641 sans le gérant, le récapitulatif sur sa ligne');
			$this->assertEquals(['50100000' => [2000.0, NULL, NULL, TRUE]], $read('placement'), $label.' : le placement sans le 509');
			$this->assertEquals(2000.0, $checks['placement']['amount'], $label.' : le total des placements en marge, au débit');

			$this->assertEquals(
				[['16410000'], 1200.0, 1150.0, 50.0],
				[array_map(strval(...), array_keys($checks['loanInterest']['balances'])), $checks['loanInterest']['total'], $checks['loanInterest']['stated'], $checks['loanInterest']['gap']],
				$label.' : 1 200 € d\'intérêts en comptabilité, 1 150 au tableau'
			);

			$keys = array_keys($checks);
			$this->assertEquals([1, 2], [array_search('loanInterest', $keys) - array_search('loan', $keys), array_search('placement', $keys) - array_search('loan', $keys)], $label.' : les intérêts puis les placements suivent les emprunts');

		});

	}

	/**
	 * Les cinq points se comparent à une pièce : ils sont dans la phase des rapprochements, où seul un
	 * écart compte. Deux associés qui partagent le 4551 du plan ont chacun leur ligne, puisque chacun
	 * signe le relevé de son propre compte.
	 */
	public function testPiecesPhaseAndAssociateAccounts(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createOperation('4551', '45510001', \journal\Operation::CREDIT, 3000.00);
		$this->createOperation('4551', '45510002', \journal\Operation::CREDIT, 1200.00);
		$this->createOperation('4551', '45510003', \journal\Operation::DEBIT, 400.00);

		// Saisi avant que le compte devienne débiteur : il ne doit plus faire d'écart.
		$this->createReconciliations([
			ReconciliationLib::CHECK_ASSOCIATE_ACCOUNT => ['45510003' => 400.00],
		]);

		$this->createOperations([
			['275', \journal\Operation::DEBIT, 500.00],
			['64111', \journal\Operation::DEBIT, 10000.00],
			['1641', \journal\Operation::CREDIT, 40000.00],
			['6611', \journal\Operation::DEBIT, 1200.00],
			['501', \journal\Operation::DEBIT, 2000.00],
		]);

		[, $checks] = $this->getChecks();

		foreach(['associateAccount', 'deposit', 'payroll', 'loanInterest', 'placement'] as $key) {
			$this->assertEquals(ClosingLib::PHASE_RECONCILIATION, $checks[$key]['phase'], $key.' se compare à une pièce');
		}

		$this->assertEquals(['45510001', '45510002', '45510003'], array_map(strval(...), array_keys($checks['associateAccount']['associateAccounts']->getArrayCopy())), 'un compte courant par numéro à huit chiffres');
		$this->assertEquals(
			['45510001' => [3000.0, TRUE, NULL], '45510002' => [1200.0, TRUE, NULL], '45510003' => [-400.0, FALSE, NULL]],
			array_map(fn(array $line) => [$line['amount'], $line['comparable'], $line['gap']], $checks['associateAccount']['balances']),
			'chaque associé a son solde, et le compte débiteur ne se compare pas'
		);

		$this->assertEquals(
			[TRUE, FALSE, TRUE],
			[
				ReconciliationLib::acceptAmount(ReconciliationLib::CHECK_ASSOCIATE_ACCOUNT, $checks['associateAccount']['balances']['45510001']),
				ReconciliationLib::acceptAmount(ReconciliationLib::CHECK_ASSOCIATE_ACCOUNT, $checks['associateAccount']['balances']['45510003']),
				ReconciliationLib::acceptAmount(ReconciliationLib::CHECK_BANK, ['amount' => -400.0]),
			],
			'seul un compte courant débiteur refuse un montant'
		);

		// L'action qui passe une écriture relit la ligne : elle doit y trouver « aucune écriture » et refuser, pas lever.
		foreach(['associateAccount', 'deposit', 'payroll', 'loanInterest', 'placement'] as $key) {
			foreach(array_keys($checks[$key]['balances']) as $accountLabel) {
				$this->assertEquals([], ClosingLib::getReconciliationEntry($checks[$key], (string)$accountLabel)[1], $key.' '.$accountLabel.' ne propose aucune écriture');
			}
		}

		// En lecture, la ligne débitrice dit la même chose : « non comparé » laisserait croire à un relevé manquant.
		$html = new \ReflectionMethod(FinancialYearUi::class, 'closeCheck')->invoke(new FinancialYearUi(), $this->getStructureAccounting(), $this->getFinancialYear(), $checks['associateAccount']);

		$this->assertEquals(0, substr_count($html, 'name="amount['), 'en lecture, aucune saisie');

		// Sur un exercice terminé, à qui gère la comptabilité : la seule ligne débitrice dit pourquoi elle n'a pas de saisie.
		$this->connectAuthor();

		$eFinancialYear = $this->getFinancialYear();
		$this->setClock(date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 day')).' 12:00:00');

		[, $checks] = $this->getChecks($eFinancialYear);

		$html = new \ReflectionMethod(FinancialYearUi::class, 'closeCheck')->invoke(new FinancialYearUi(), $this->getStructureAccounting(), $eFinancialYear, $checks['associateAccount']);

		$this->assertEquals(2, substr_count($html, 'name="amount['), 'deux comptes à saisir, un débiteur sans saisie');

	}

	/**
	 * Les rémunérations de l'exploitant et du gérant (64116, 64117) n'ont pas de bulletin : sans autre
	 * salaire, il n'y a pas de récapitulatif de paie à comparer, donc pas de point.
	 */
	public function testPayrollWithoutPayslip(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createOperations([
			['64116', \journal\Operation::DEBIT, 18000.00],
			['646', \journal\Operation::DEBIT, 5000.00],
		]);

		[, $checks] = $this->getChecks();

		$this->assertFalse(array_key_exists('payroll', $checks), 'une rémunération de l\'exploitant seule n\'appelle pas de récapitulatif de paie');

		$this->createOperations([
			['64111', \journal\Operation::DEBIT, 1000.00],
		]);

		[, $checks] = $this->getChecks();

		$this->assertEquals(1000.0, $checks['payroll']['balances']['64100000']['amount'], 'un salaire de bulletin ouvre le point, sans la rémunération de l\'exploitant');

	}

	/**
	 * La carte de chaque point se rend dans les quatre régimes, en saisie sur un exercice terminé et en
	 * lecture seule sur une simulation de clôture.
	 */
	public function testPiecesRender(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createOperations([
			['4551', \journal\Operation::CREDIT, 3000.00],
			['275', \journal\Operation::DEBIT, 500.00],
			['64111', \journal\Operation::DEBIT, 10000.00],
			['645', \journal\Operation::DEBIT, 4000.00],
			['1641', \journal\Operation::CREDIT, 40000.00],
			['6611', \journal\Operation::DEBIT, 1200.00],
			['501', \journal\Operation::DEBIT, 2000.00],
		]);

		$this->createReconciliations([
			ReconciliationLib::CHECK_ASSOCIATE_ACCOUNT => ['45510000' => 2800.00],
			ReconciliationLib::CHECK_DEPOSIT => ['27500000' => 500.00],
			ReconciliationLib::CHECK_PAYROLL => ['64100000' => 9500.00],
			ReconciliationLib::CHECK_LOAN_INTEREST => ['16410000' => 1150.00],
			ReconciliationLib::CHECK_PLACEMENT => ['50100000' => 2000.00],
		]);

		$render = new \ReflectionMethod(FinancialYearUi::class, 'closeCheck');

		$this->connectAuthor();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($render) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			// Lus avant d'avancer l'horloge, qui fait passer le décor à l'exercice suivant.
			$eFinancialYear = $this->getFinancialYear();

			$eStructure = $this->getStructureAccounting();

			foreach([FALSE, TRUE] as $ended) {

				if($ended) {
					$this->setClock(date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 day')).' 12:00:00');
				}

				$mode = $label.($ended ? ' en saisie' : ' en lecture seule');

				$this->assertEquals([TRUE, ! $ended], [$eFinancialYear->canWrite(), $eFinancialYear->isClosingSimulation()], $mode.' : l\'exercice s\'écrit, et il est terminé ou non');

				[, $checks] = $this->getChecks($eFinancialYear);

				// Au livre des recettes, aucun point ne se coche (RL5 de la clôture au livre) : la saisie reste fermée.
				$isEditable = ($ended and $eFinancialYear->isCashReceipts() === FALSE);

				foreach(['associateAccount', 'deposit', 'payroll', 'loanInterest', 'placement'] as $key) {

					$html = $render->invoke(new FinancialYearUi(), $eStructure, $eFinancialYear, $checks[$key]);

					$this->assertEquals($isEditable, str_contains($html, 'name="amount['), $mode.' : '.$key.' ouvre la saisie du montant de la pièce sur un exercice terminé de comptabilité complète seulement');

				}

			}

			\Clock::reset();

		});

	}

	/**
	 * La phrase qui excuse un excédent par les intérêts courus ne vaut qu'à l'engagement en service : en
	 * trésorerie, la comptabilité n'enregistre aucun intérêt couru, et la phrase y enverrait chercher une
	 * écriture qui n'existe pas. Le mode reste en comptabilité complète, seul le type change.
	 */
	public function testAccrualDetailOnlyInAccrual(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createOperations([
			['1641', \journal\Operation::CREDIT, 40000.00],
			['6611', \journal\Operation::DEBIT, 1200.00],
		]);

		$this->createReconciliations([
			ReconciliationLib::CHECK_LOAN_INTEREST => ['16410000' => 1150.00],
		]);

		$this->connectAuthor();

		$render = new \ReflectionMethod(FinancialYearUi::class, 'closeCheck');
		$htmls = [];

		$this->setAccountingMode(FinancialYear::ACCOUNTING);

		foreach([FinancialYear::ACCRUAL, FinancialYear::CASH] as $accountingType) {

			\Clock::reset();
			$this->setAccountingType($accountingType);

			// Lu avant d'avancer l'horloge, qui fait passer le décor à l'exercice suivant : terminé, il se saisit.
			$eFinancialYear = $this->getFinancialYear();
			$this->setClock(date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 day')).' 12:00:00');
			[, $checks] = $this->getChecks($eFinancialYear);

			$htmls[$accountingType] = $render->invoke(new FinancialYearUi(), $this->getStructureAccounting(), $eFinancialYear, $checks['loanInterest']);

			$this->assertEquals(50.0, round($checks['loanInterest']['gap'], 2), $accountingType.' : 1 200 € en comptabilité dépassent les 1 150 € du tableau');
			// Le décor F1 est dans la bêta de l'engagement : le type seul décide, et les deux branches sont parcourues.
			$this->assertEquals($accountingType === FinancialYear::ACCRUAL, $eFinancialYear->isAccrualEnabled(), $accountingType.' : l\'engagement est en service sur le seul type ACCRUAL');

		}

		$this->assertDiffer($htmls[FinancialYear::CASH], $htmls[FinancialYear::ACCRUAL], 'les intérêts courus ne se citent qu\'à l\'engagement en service');

	}

	/** L'administrateur du décor : la carte n'ouvre la saisie qu'à qui gère la comptabilité (FinancialYear::acceptCheck()). */
	private function connectAuthor(): void {

		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

	}

	private function getChecks(FinancialYear $eFinancialYear = new FinancialYear()): array {

		if($eFinancialYear->empty()) {
			$eFinancialYear = $this->getFinancialYear();
		}

		$eStructure = $this->getStructureAccounting();
		$eStructure['eFinancialYear'] = $eFinancialYear;

		$data = ClosingLib::getChecksData($eStructure, $eFinancialYear);
		$checks = [];

		foreach(ClosingLib::getChecks($eStructure, $eFinancialYear, $data) as $check) {
			$checks[$check['key']] = $check;
		}

		return [$data, $checks];

	}

	/** Une écriture d'OD par ligne, au premier jour de l'exercice, sur un compte ouvert au besoin. */
	private function createOperations(array $lines): void {

		foreach($lines as [$class, $type, $amount]) {
			$this->createOperation($class, \account\AccountLabelLib::pad($class), $type, $amount);
		}

	}

	private function createOperation(string $class, string $accountLabel, string $type, float $amount): void {

		$eFinancialYear = $this->getFinancialYear();

		$this->openAccount($class, 'Compte '.$class.' du décor');

		\journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => $class,
			'accountLabel' => $accountLabel,
			'thirdParty' => NULL,
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'TEST '.$accountLabel,
			'document' => 'TEST-'.$accountLabel,
			'amount' => $amount,
			'type' => $type,
			'vatRate' => 0,
		]);

	}

	/** Les montants lus sur les pièces, comme doReconcile les enregistre. */
	private function createReconciliations(array $amounts): void {

		foreach($amounts as $checkKey => $accounts) {

			foreach($accounts as $accountLabel => $amount) {

				ReconciliationLib::create(new Reconciliation([
					'financialYear' => $this->getFinancialYear(),
					'checkKey' => $checkKey,
					'accountLabel' => (string)$accountLabel,
					'amount' => $amount,
					'source' => Reconciliation::MANUAL,
				]));

			}

		}

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Écrit hors build() : il n'y vérifierait que la présence de la valeur (Configuration::properties(),
		// étape `required`), que le test pose toujours.
		$this->hasVatSaved ??= \structure\Structure::getConnected()->conf()['hasVat'];

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
