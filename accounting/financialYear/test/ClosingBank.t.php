<?php
namespace financialYear;

/**
 * Les deux points bancaires de la clôture : les opérations de l'exercice sans écriture, qui bloquent,
 * et le solde de chaque 512 confronté au relevé du dernier jour, qui informe. Le registre lui-même,
 * sans base, est éprouvé par ClosingChecks.
 *
 * Sur F7 : 2026, premier exercice, ouvert. Chaque cas pose son compte bancaire et ses opérations dans
 * la transaction.
 *
 * Lancement : dev/test package=financialYear file=ClosingBank
 */
class ClosingBankTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F7;

	/**
	 * Seules les opérations en attente de l'exercice se comptent, chacune du côté de son signe. Une
	 * opération supprimée, une opération qui a son écriture et une opération de l'exercice précédent
	 * n'y entrent pas, mais le compte reste dans la liste dès qu'il a une opération dans l'exercice.
	 */
	public function testWaitingByAccountCountsOnlyWaitingOperationsOfTheYear(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eBankAccount = $this->createBankAccount('512');
		$this->createCashflow($eBankAccount, '2026-03-02', 100.0);
		$this->createCashflow($eBankAccount, '2026-03-03', -30.0);
		$this->createCashflow($eBankAccount, '2026-03-04', -20.0);
		$this->createCashflow($eBankAccount, '2026-03-05', 500.0, \bank\Cashflow::ALLOCATED);
		$this->createCashflow($eBankAccount, '2026-03-06', -40.0, \bank\Cashflow::DELETED);
		$this->createCashflow($eBankAccount, '2025-12-31', 70.0);

		$eBankAccountAllocated = $this->createBankAccount('5121');
		$this->createCashflow($eBankAccountAllocated, '2026-04-01', -15.0, \bank\Cashflow::ALLOCATED);

		$cCashflow = \bank\CashflowLib::getWaitingByAccount($eFinancialYear);

		if($this->assertDecorPresent($cCashflow->find(fn($e) => $e['account']->notEmpty() and $e['account']->is($eBankAccount))->notEmpty(), 'le compte du décor est lu') === FALSE) {
			return;
		}

		$eCashflow = $cCashflow->find(fn($e) => $e['account']->notEmpty() and $e['account']->is($eBankAccount))->first();

		$this->assertEquals(3, $eCashflow['nWaiting'], 'trois opérations en attente dans l\'exercice');
		$this->assertEquals(1, $eCashflow['nCredit'], 'un encaissement');
		$this->assertEquals(100.0, $eCashflow['credit'], 'de 100 €');
		$this->assertEquals(2, $eCashflow['nDebit'], 'deux paiements');
		$this->assertEquals(50.0, $eCashflow['debit'], 'de 50 € en tout, en positif');
		$this->assertEquals('51200000', $eCashflow['accountLabel'], 'le 512 à huit chiffres');

		$eCashflowAllocated = $cCashflow->find(fn($e) => $e['account']->notEmpty() and $e['account']->is($eBankAccountAllocated))->first();

		$this->assertEquals(0, $eCashflowAllocated['nWaiting'], 'un compte dont tout a son écriture reste dans la liste, sans attente');
		$this->assertEquals('51210000', $eCashflowAllocated['accountLabel'], 'avec son 512');

		$this->assertEquals(
			\financialYear\ClosingLib::countCashflowWaiting($cCashflow),
			(int)$cCashflow->sum('nWaiting'),
			'le compte du point est la somme des comptes bancaires'
		);

	}

	/**
	 * Chaque 512 se confronte au relevé une fois ses opérations en attente ajoutées. Un 512 soldé entre
	 * aussi quand un compte bancaire qui lui est rattaché a des opérations, deux comptes bancaires sur
	 * le même 512 s'additionnent, et un compte bancaire sans numéro ne se rapporte à aucun 512. Un 512
	 * prend le nom des comptes bancaires qui le portent, et garde son libellé quand aucun ne le porte.
	 *
	 * Valeurs posées à la main : 512 à 1 000 € au débit et 400 € au crédit, soit 600 € ; en attente
	 * 300 € encaissés et 50 € payés sur le premier compte bancaire, rien sur le second ; relevé à
	 * 900 €. La comptabilité afficherait 600 + 300 − 50 = 850 €, soit 50 € de moins que le relevé.
	 */
	public function testBankReconciliationCompletesTheBalanceWithWaitingOperations(): void {

		$eBankAccountMain = new \bank\BankAccount(['id' => 1, 'accountNumber' => '512', 'description' => 'Courant']);
		$eBankAccountTwin = new \bank\BankAccount(['id' => 2, 'accountNumber' => '512', 'description' => 'Livret']);
		$eBankAccountSilent = new \bank\BankAccount(['id' => 3, 'accountNumber' => '5121', 'description' => 'Privé']);
		$eBankAccountWithoutNumber = new \bank\BankAccount(['id' => 4, 'accountNumber' => NULL, 'description' => 'Sans numéro']);

		$cCashflow = new \Collection([
			$this->waitingRow($eBankAccountMain, '51200000', nCredit: 2, credit: 300.0, nDebit: 1, debit: 50.0),
			$this->waitingRow($eBankAccountTwin, '51200000'),
			$this->waitingRow($eBankAccountSilent, '51210000', nCredit: 1, credit: 20.0),
			$this->waitingRow($eBankAccountWithoutNumber, NULL, nDebit: 1, debit: 8.0),
		]);

		$balances = [
			'51200000' => ['account' => NULL, 'accountDetail' => '51200000', 'debit' => 1000.0, 'credit' => 400.0, 'accountLabel' => 'Banque'],
			'51230000' => ['account' => NULL, 'accountDetail' => '51230000', 'debit' => 70.0, 'credit' => 0.0, 'accountLabel' => 'Caisse du marché'],
		];

		$cReconciliation = new \Collection([
			'51200000' => new Reconciliation(['accountLabel' => '51200000', 'amount' => 900.0, 'checkKey' => ReconciliationLib::CHECK_BANK]),
		]);

		$cBankAccount = new \Collection([$eBankAccountMain, $eBankAccountTwin, $eBankAccountSilent, $eBankAccountWithoutNumber]);

		$balances = ClosingLib::withBankReconciliation($balances, $cCashflow, $cReconciliation, new \Collection(), $cBankAccount);

		$this->assertEquals(['51200000', '51210000', '51230000'], array_map(strval(...), array_keys($balances)), 'le 512 soldé du compte privé entre, le compte sans numéro non');

		$this->assertEquals(600.0, $balances['51200000']['balance'], 'solde du 512');
		$this->assertEquals(3, $balances['51200000']['nWaiting'], 'trois opérations en attente');
		$this->assertEquals(250.0, $balances['51200000']['waitingNet'], 'pour 250 € nets');
		$this->assertEquals(850.0, $balances['51200000']['completed'], 'la comptabilité afficherait 850 €');
		$this->assertEquals(900.0, $balances['51200000']['stated'], 'le relevé dit 900 €');
		$this->assertEquals(-50.0, $balances['51200000']['gap'], 'il manque 50 € en comptabilité');
		$this->assertEquals([1], $balances['51200000']['cBankAccount']->getIds(), 'la note ne mène qu\'au compte bancaire qui attend');
		$this->assertEquals([], $balances['51200000']['entry'], 'aucune écriture proposée');

		$this->assertEquals(0.0, $balances['51210000']['balance'], 'le 512 du compte privé est soldé');
		$this->assertEquals(20.0, $balances['51210000']['completed'], 'mais afficherait 20 €');
		$this->assertEquals(NULL, $balances['51210000']['gap'], 'pas d\'écart tant que rien n\'est saisi');
		$this->assertEquals('Courant, Livret', $balances['51200000']['name'], 'le 512 de la balance prend le nom des deux comptes bancaires qui le portent');
		$this->assertEquals('Privé', $balances['51210000']['name'], 'le 512 soldé est nommé par son compte bancaire');
		$this->assertEquals('Caisse du marché', $balances['51230000']['name'], 'un 512 qu\'aucun compte bancaire ne porte garde son libellé');

	}

	/**
	 * La carte du solde, sur les valeurs du cas précédent : la note sous le compte, le champ qui
	 * accepte un découvert, et l'écart nommé par son compte avec ce que la comptabilité afficherait.
	 */
	public function testTheBankCardSaysWhatTheAccountingWouldShow(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eBankAccount = new \bank\BankAccount(['id' => 1, 'accountNumber' => '512', 'description' => 'Courant']);
		$eBankAccountSilent = new \bank\BankAccount(['id' => 3, 'accountNumber' => '5121', 'description' => 'Privé']);

		$balances = ClosingLib::withBankReconciliation(
			['51200000' => ['account' => NULL, 'accountDetail' => '51200000', 'debit' => 1000.0, 'credit' => 400.0, 'accountLabel' => 'Banque']],
			new \Collection([
				$this->waitingRow($eBankAccount, '51200000', nCredit: 2, credit: 300.0, nDebit: 1, debit: 50.0),
				$this->waitingRow($eBankAccountSilent, '51210000'),
			]),
			new \Collection(['51200000' => new Reconciliation(['accountLabel' => '51200000', 'amount' => 900.0, 'checkKey' => ReconciliationLib::CHECK_BANK])]),
			new \Collection(),
			new \Collection([$eBankAccount, $eBankAccountSilent])
		);

		$check = ['key' => ReconciliationLib::CHECK_BANK, 'balances' => $balances];
		$ui = new FinancialYearUi();

		// La table se rend par elle-même, comme dans Reconciliation : la carte interroge acceptCheck(),
		// qui lit l'utilisateur connecté, et se rend en lecture seule sans lui.
		$fields = new \ReflectionMethod(FinancialYearUi::class, 'getBankFields')->invoke($ui, $this->eStructure, $eFinancialYear, $check);
		$table = new \ReflectionMethod(FinancialYearUi::class, 'getReconciliationTable')->invoke($ui, $this->eStructure, $eFinancialYear, $check, $fields, [
			'subject' => 'Compte bancaire',
			'accounting' => 'Montant en comptabilité',
			'stated' => 'Solde du relevé',
		]);

		$this->assertEquals([3, 250.0], [$balances['51200000']['nWaiting'], $balances['51200000']['waitingNet']], 'la note dit le nombre et le montant net en attente');
		$this->assertEquals(0, $balances['51210000']['nWaiting'], 'le compte sans attente n\'a pas de note');
		$this->assertTrue(str_contains($table, 'bankAccount=1'), 'la note mène au compte bancaire qui attend');
		$this->assertEquals(600.0, $balances['51200000']['balance'], 'le montant en comptabilité reste le solde du 512');
		$this->assertEquals('Courant', $balances['51200000']['name'], 'le 512 est nommé par son compte bancaire, et non par le libellé de son compte comptable');
		$this->assertTrue(str_contains($table, 'grand-livre?accountLabel=51200000'), 'son numéro mène toujours au grand livre');
		$this->assertEquals(2, substr_count($table, 'name="amount['), 'un champ par 512');
		$this->assertFalse(str_contains($table, 'min="0"'), 'le champ du relevé accepte un découvert');

		$tableLoan = new \ReflectionMethod(FinancialYearUi::class, 'getReconciliationTable')->invoke($ui, $this->eStructure, $eFinancialYear, ['key' => ReconciliationLib::CHECK_LOAN] + $check, $fields, [
			'subject' => 'Emprunt',
			'accounting' => 'Montant en comptabilité',
			'stated' => 'Capital restant dû',
		]);

		$this->assertTrue(str_contains($tableLoan, 'min="0"'), 'témoin : la même table garde le plancher pour un autre point');

		$this->assertDiffer('', new \ReflectionMethod(FinancialYearUi::class, 'closeCheckBank')->invoke($ui, $this->eStructure, $eFinancialYear, $check), 'la carte se rend');

		$this->assertEquals(-50.0, $balances['51200000']['gap'], 'l\'écart est nommé par son compte');
		$this->assertEquals([850.0, 900.0], [$balances['51200000']['completed'], $balances['51200000']['stated']], 'avec ce que la comptabilité afficherait, et ce que dit le relevé');
		$this->assertEquals(NULL, $balances['51210000']['gap'], 'pas d\'écart sur un compte sans relevé saisi');

	}

	/**
	 * Le livre des recettes n'a pas de 512 : aucun des deux points. Ailleurs, une opération en attente
	 * bloque, exercice en cours compris, et la clôture le refuse pour la même raison.
	 */
	public function testPointsFollowTheRegime(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$this->createCashflow($this->createBankAccount('512'), $eFinancialYear['startDate'], -12.5);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$eFinancialYear = $this->financialYearByYear('2026');
			$eFinancialYear['accountingMode'] = $accountingMode;

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

			$checks = ClosingLib::getChecks($this->eStructure, $eFinancialYear, ClosingLib::getChecksData($this->eStructure, $eFinancialYear));
			$keys = array_column($checks, 'key');

			if($eFinancialYear->isCashReceipts()) {

				$this->assertFalse(in_array('bankCashflow', $keys), $label.'pas de point des opérations');
				$this->assertFalse(in_array('bank', $keys), $label.'pas de point du solde');

			} else {

				$check = $checks[array_search('bankCashflow', $keys)];

				$this->assertEquals(ClosingLib::STATUS_BLOCKING, $check['status'], $label.'les opérations sans écriture bloquent');
				$this->assertTrue($check['count'] >= 1, $label.'et se comptent');
				$this->assertTrue(str_contains((string)$check['url'], 'status='.\bank\Cashflow::WAITING), $label.'le bouton mène aux opérations en attente');

				$this->assertEquals(ClosingLib::STATUS_INFO, $checks[array_search('bank', $keys)]['status'], $label.'le solde informe sans bloquer');

				$fw = new \FailWatch();
				$this->assertFalse(ClosingLib::closeFinancialYear($this->eStructure, $eFinancialYear), $label.'clôture refusée');
				$this->assertTrue($fw->has('FinancialYear::notClosedBankCashflow'), $label.'refusée pour les opérations sans écriture');

			}

		});

	}

	/**
	 * Les opérations sans compte bancaire se comptent sur une ligne à elles, après les comptes. Tant
	 * qu'aucun import n'attend son compte, le bouton ouvre le premier compte qui attend ; dès qu'un
	 * import attend, il mène à l'écran des opérations sans compte choisi, où le bloc de cet import
	 * porte le geste qui le termine, et son libellé le nomme.
	 */
	public function testAnImportWithoutAccountIsFinishedFromTheOperationsScreen(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		if($this->assertDecorPresent(\bank\ImportLib::getWaitingImports()->empty(), 'aucun import sans compte sur F7 avant le cas') === FALSE) {
			return;
		}

		$this->createCashflow($this->createBankAccount('512'), $eFinancialYear['startDate'], 40.0);
		$this->createCashflow(new \bank\BankAccount(), $eFinancialYear['startDate'], -15.0);

		$check = $this->getBankCashflowCheck($eFinancialYear);

		$this->assertTrue($check['cCashflow']->last()['account']->empty(), 'la ligne sans compte bancaire vient après les comptes');
		$this->assertEquals('Voir ces opérations', FinancialYearUi::getCheckUrlLabel($check, $eFinancialYear), 'sans import en attente, le bouton montre les opérations');
		$this->assertTrue(str_contains($check['url'], 'bankAccount='), 'sur le premier compte qui attend');

		$this->createImportWaiting();

		$check = $this->getBankCashflowCheck($eFinancialYear);

		$this->assertEquals('Terminer l\'import', FinancialYearUi::getCheckUrlLabel($check, $eFinancialYear), 'un import attend son compte');
		$this->assertFalse(str_contains($check['url'], 'bankAccount='), 'le bouton ne choisit pas de compte, le bloc de l\'import est au-dessus de tous');
		$this->assertTrue(str_contains($check['url'], 'status='.\bank\Cashflow::WAITING), 'et garde le filtre des opérations en attente');

		$this->createImportWaiting();

		$this->assertEquals('Terminer les imports', FinancialYearUi::getCheckUrlLabel($this->getBankCashflowCheck($eFinancialYear), $eFinancialYear), 'deux imports attendent leur compte');

	}

	/**
	 * Un import qui attend son compte ne concerne l'exercice que s'il y a des opérations sans compte :
	 * sinon le point reste sur le premier compte qui attend.
	 */
	public function testAnImportWithoutAccountIsIgnoredWithoutOperationWithoutAccount(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$cCashflowBank = \bank\CashflowLib::getWaitingByAccount($eFinancialYear);

		if($this->assertDecorPresent(
			$cCashflowBank->find(fn($eCashflow) => $eCashflow['account']->empty() and $eCashflow['nWaiting'] > 0)->empty(),
			'aucune opération sans compte en attente sur F7 en 2026 avant le cas'
		) === FALSE) {
			return;
		}

		$this->createCashflow($this->createBankAccount('512'), $eFinancialYear['startDate'], 40.0);
		$this->createImportWaiting();

		$check = $this->getBankCashflowCheck($eFinancialYear);

		$this->assertEquals('Voir ces opérations', FinancialYearUi::getCheckUrlLabel($check, $eFinancialYear), 'l\'import ne nomme pas le bouton');
		$this->assertTrue(str_contains($check['url'], 'bankAccount='), 'qui ouvre le compte qui attend');

	}

	/**
	 * Une opération sans compte bancaire, quand aucun compte ni aucun import n'attend : l'écran des
	 * opérations ne la montrerait pas, le point bloque sans mener nulle part.
	 */
	public function testAnOperationWithoutAccountAloneLeadsNowhere(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$cCashflowBank = \bank\CashflowLib::getWaitingByAccount($eFinancialYear);

		if($this->assertDecorPresent(
			\bank\ImportLib::getWaitingImports()->empty() and $cCashflowBank->find(fn($eCashflow) => $eCashflow['account']->notEmpty() and $eCashflow['nWaiting'] > 0)->empty(),
			'aucun compte ni import en attente sur F7 en 2026 avant le cas'
		) === FALSE) {
			return;
		}

		$this->createCashflow(new \bank\BankAccount(), $eFinancialYear['startDate'], -12.0);

		$check = $this->getBankCashflowCheck($eFinancialYear);

		$this->assertEquals(ClosingLib::STATUS_BLOCKING, $check['status'], 'l\'opération sans compte bloque');
		$this->assertEquals(NULL, $check['url'], 'sans bouton');

	}

	/** Sans opération en attente, la clôture ne se refuse pas pour la banque. */
	public function testAllocatedOperationsDoNotRefuse(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$this->createCashflow($this->createBankAccount('512'), $eFinancialYear['startDate'], 25.0, \bank\Cashflow::ALLOCATED);

		// Un compte d'attente non soldé : la clôture se refuse pour cela, et le cas ne peut pas clôturer pour de bon.
		// Sans build() ni OperationLib : le cas pose un solde tel qu'il est en base, et build()
		// vérifierait les champs d'un formulaire de saisie que le cas ne reproduit pas.
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([['51200000', \journal\Operation::DEBIT], ['47100000', \journal\Operation::CREDIT]] as [$accountLabel, $type]) {
			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
				'accountNumber' => rtrim($accountLabel, '0'),
				'accountLabel' => $accountLabel,
				'date' => $eFinancialYear['startDate'],
				'description' => 'Vente',
				'document' => NULL,
				'documentDate' => NULL,
				'amount' => 25.0,
				'type' => $type,
				'hash' => $hash,
				'isOpening' => FALSE,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		$fw = new \FailWatch();
		$this->assertFalse(ClosingLib::closeFinancialYear($this->eStructure, $eFinancialYear), 'clôture refusée faute de compte d\'attente soldé');
		$this->assertTrue($fw->has('FinancialYear::notClosedWaitingAccount'), 'le refus attendu est bien levé');
		$this->assertFalse($fw->has('FinancialYear::notClosedBankCashflow'), 'aucun refus pour la banque');

	}

	/**
	 * Un relevé peut finir à découvert : son montant porte un signe. Les autres pièces disent un montant
	 * que le sens du compte oriente, et le négatif y reste refusé.
	 */
	public function testOnlyTheBankStatementTakesANegativeAmount(): void {

		foreach([ReconciliationLib::CHECK_BANK => TRUE, ReconciliationLib::CHECK_LOAN => FALSE, ReconciliationLib::CHECK_SOCIAL => FALSE] as $checkKey => $accepted) {

			$eReconciliation = new Reconciliation(['checkKey' => $checkKey]);

			$fw = new \FailWatch();
			$eReconciliation->buildIndex(['amount'], ['amount' => ['51200000' => '-1248.60']], '51200000');

			$this->assertEquals($accepted, $fw->ok(), $checkKey.($accepted ? ' : le découvert est accepté' : ' : le négatif est refusé'));

			if($accepted) {
				$this->assertEquals(-1248.60, $eReconciliation['amount'], $checkKey.' : le signe est gardé');
			} else {
				$this->assertTrue($fw->has('Reconciliation::amount.positive'), $checkKey.' : refusé par l\'étape du signe');
			}

		}

	}

	/**
	 * Le journal d'activité nomme le point de chaque rapprochement enregistré, et son match n'a pas de
	 * default : un point sans nom ferait lever la page d'activité de la structure à chaque ouverture.
	 */
	public function testEveryPointHasItsNameInTheActivityLog(): void {

		foreach(\financialYear\ReconciliationLib::CHECK_KEYS as $checkKey) {
			$this->assertTrue(\financialYear\FinancialYearUi::getReconciliationLabel($checkKey) !== '', 'le point '.$checkKey.' a son nom dans le journal');
		}

		$this->assertEquals('512', \financialYear\ReconciliationLib::getAccountPrefix(\financialYear\ReconciliationLib::CHECK_BANK), "le plan comptable du relevé s'ouvre sur le 512");

	}

	/**
	 * Restaurer une opération supprimée la remet en attente : sur un exercice clos, rien ne pourrait
	 * plus lui donner d'écriture.
	 */
	public function testUndoDeleteIsClosedOnAClosedYear(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eCashflow = $this->createCashflow($this->createBankAccount('512'), $eFinancialYear['startDate'], -9.9, \bank\Cashflow::DELETED);

		$this->assertTrue($eCashflow->acceptUndoDelete(), 'sur un exercice ouvert, la suppression s\'annule');

		// Sans FinancialYearLib : la clôture réelle passe par une dizaine de contrôles qui ne sont pas
		// l'objet du cas, seul compte l'état clos de l'exercice, annulé avec la transaction.
		FinancialYear::model()->update($eFinancialYear, [
			'status' => FinancialYear::CLOSE,
			'closeDate' => \Clock::date(),
		]);

		FinancialYearLib::deleteCache($this->eStructure);

		$this->assertFalse($eCashflow->acceptUndoDelete(), 'sur un exercice clos, elle ne s\'annule plus');

	}

	/**
	 * Restaurer une opération ne la remet qu'en attente : rattachée sans écriture, elle sortirait du
	 * décompte des opérations qui bloquent la clôture.
	 */
	public function testUndoDeleteOnlyRestoresAsWaiting(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eCashflow = $this->createCashflow($this->createBankAccount('512'), $eFinancialYear['startDate'], -9.9, \bank\Cashflow::DELETED);

		foreach([\bank\Cashflow::WAITING => TRUE, \bank\Cashflow::ALLOCATED => FALSE, \bank\Cashflow::DELETED => FALSE] as $status => $accepted) {

			$fw = new \FailWatch();
			$eCashflow->build(['status'], ['status' => $status]);

			$this->assertEquals($accepted, $fw->ok(), $status.($accepted ? ' : la restauration est acceptée' : ' : la restauration est refusée'));

			if($accepted === FALSE) {
				$this->assertTrue($fw->has('Cashflow::status.restored'), $status.' : refusée par l\'étape de la restauration');
			}

		}

	}

	private function createBankAccount(string $accountNumber): \bank\BankAccount {

		$eBankAccount = new \bank\BankAccount([
			'description' => 'Compte du décor de clôture '.uniqid(),
			'accountNumber' => $accountNumber,
		]);

		\bank\BankAccountLib::create($eBankAccount);

		return $eBankAccount;

	}

	private function createCashflow(\bank\BankAccount $eBankAccount, string $date, float $amount, string $status = \bank\Cashflow::WAITING): \bank\Cashflow {

		$eCashflow = new \bank\Cashflow([
			'date' => $date,
			'bookingDate' => $date,
			'type' => $amount >= 0 ? \bank\Cashflow::CREDIT : \bank\Cashflow::DEBIT,
			'amount' => $amount,
			'memo' => 'TEST clôture bancaire',
			'fitid' => 'TEST-'.uniqid(),
			'account' => $eBankAccount,
			'import' => \bank\BankFixtureTest::createImport($eBankAccount),
			'status' => $status,
		]);

		\bank\CashflowLib::create($eCashflow);

		return \bank\CashflowLib::getById($eCashflow['id']);

	}

	private function getBankCashflowCheck(FinancialYear $eFinancialYear): array {

		$checks = ClosingLib::getChecks($this->eStructure, $eFinancialYear, ClosingLib::getChecksData($this->eStructure, $eFinancialYear));

		return $checks[array_search('bankCashflow', array_column($checks, 'key'))];

	}

	/** Un import resté sans compte bancaire, tel que l'écran des opérations le propose de terminer. */
	private function createImportWaiting(): \bank\Import {

		// Sans build() : l'import se pose tel qu'un fichier l'a laissé en base, et aucun formulaire
		// n'écrit le résultat d'un import.
		$eImport = new \bank\Import([
			'filename' => 'decor-cloture-sans-compte-'.uniqid().'.ofx',
			'account' => new \bank\BankAccount(),
			'source' => \bank\Import::OFX,
			'startDate' => $this->financialYearByYear('2026')['startDate'].' 00:00:00',
			'endDate' => $this->financialYearByYear('2026')['startDate'].' 00:00:00',
			'processedAt' => \Clock::datetime(),
			'status' => \bank\Import::FULL,
			'result' => ['imported' => ['TEST-'.uniqid()], 'alreadyImported' => []],
		]);

		\bank\ImportLib::create($eImport);

		return $eImport;

	}

	/** Une ligne telle que CashflowLib::getWaitingByAccount() la rend. */
	private function waitingRow(\bank\BankAccount $eBankAccount, ?string $accountLabel, int $nCredit = 0, float $credit = 0.0, int $nDebit = 0, float $debit = 0.0): \bank\Cashflow {

		return new \bank\Cashflow([
			'account' => $eBankAccount,
			'accountLabel' => $accountLabel,
			'nWaiting' => $nCredit + $nDebit,
			'nCredit' => $nCredit,
			'credit' => $credit,
			'nDebit' => $nDebit,
			'debit' => $debit,
		]);

	}

}
?>
