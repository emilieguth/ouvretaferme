<?php
namespace proof;

/**
 * La saisie d'un échéancier, une échéance prélevée à la fois (chantier pieces-justificatives, lot
 * echeancier-401) :
 * - à l'engagement, la fiche de l'échéancier écrit l'échéance que prélève la première opération rattachée
 *   qui attend, au 401 de son fournisseur et au montant du prélèvement, puis son règlement par cette
 *   opération, lettré avec elle, tout à la date du prélèvement, dans son exercice ;
 * - le panneau de l'opération ne préremplit pas de charge directe et mène à la fiche, pour cette seule
 *   opération ;
 * - une échéance qui ne peut pas être réglée bloque les suivantes, une échéance passée dans un exercice clos
 *   ne bloque rien ;
 * - une opération qui ne règle aucune échéance, un échéancier sans fournisseur, une ligne de caisse
 *   rattachée, un appel de cotisations, la trésorerie et le livre des recettes laissent la saisie fermée ;
 * - « Payé par » ne propose que l'opération, et une grille qui ne correspond plus à l'échéance est refusée ;
 * - la charge proposée garde 0 % au choix d'un compte qui porte un taux, trame comprise, et un taux saisi à la
 *   main s'écrit ;
 * - une ligne de caisse rattachée à la main à l'échéancier part à 0 %.
 *
 * Le décor vit dans la transaction du test.
 *
 * Lancement : dev/test package=proof file=PaymentScheduleWriting
 */
class PaymentScheduleWritingTest extends PaymentScheduleFixtureTest {

	public function testEachRegime(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->connectAuthor();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$accountingTypes = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS)
				? [\financialYear\FinancialYear::CASH]
				: [\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH];

			foreach($accountingTypes as $accountingType) {

				$this->setRegime($accountingMode, $accountingType, $hasVat);

				$regime = $accountingMode.', '.$accountingType.($hasVat ? ', assujettie' : ', non assujettie');

				$this->checkCashVat($regime, $hasVat);

				if($accountingType === \financialYear\FinancialYear::ACCRUAL) {
					$this->checkAccrual($regime);
					$this->checkAccrualOpenInvoice($regime);
					$this->checkAccrualRefused($regime);
					$this->checkAccrualBlocked($regime);
					$this->checkAccrualChanged($regime);
					$this->checkAccrualVat($regime, $hasVat);
				} else {
					$this->checkClosed($regime, $hasVat);
				}

			}

		});

	}

	/** Deux échéances prélevées, écrites l'une après l'autre, chacune avec son règlement. */
	private function checkAccrual(string $regime): void {

		$amount = $this->getAmount();

		[$eProof, $eThirdParty] = $this->createSchedule([
			['date' => '2026-08-05', 'amount' => $amount],
			['date' => '2026-09-05', 'amount' => $amount],
			['date' => '2026-10-05', 'amount' => $amount],
		]);

		$eCashflowFirst = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-06', $amount);
		$eCashflowSecond = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-09-05', $amount);

		$this->assertTrue($this->isWritable($eProof), $regime.' : l\'échéancier rattaché se saisit depuis sa fiche');
		$this->assertTrue(WritingLib::getInstallmentCashflow(WritingLib::getProof($eProof['id']))->is($eCashflowFirst), $regime.' : la saisie écrit la première échéance prélevée');

		$allocate = $this->getAllocate($eCashflowFirst);
		$this->assertEquals([\preaccounting\BankLib::REASON_PROOF_SCHEDULE, TRUE, []], [$allocate['refusal'], $allocate['isWritable'], $allocate['lines']], $regime.' : le panneau de la première opération ne préremplit pas de charge et mène à la fiche');

		$allocate = $this->getAllocate($eCashflowSecond);
		$this->assertEquals([\preaccounting\BankLib::REASON_PROOF_SCHEDULE, FALSE, []], [$allocate['refusal'], $allocate['isWritable'], $allocate['lines']], $regime.' : le panneau de la seconde attend la première');

		$proofWriting = $this->prepareJournal($eProof);
		$this->assertEquals([TRUE, WritingLib::CASHFLOW, $amount, '2026-08-06'], [$proofWriting['isInstallment'], $proofWriting['payer'], abs($proofWriting['eProof']['amount']), $proofWriting['eProof']['date']], $regime.' : la fiche propose l\'échéance au montant et à la date du prélèvement, payée par l\'opération');

		$this->assertEquals(['Operation::paidBy.installment'], $this->checkJournal($eProof, $eThirdParty, '2026-08-06', $amount, self::SUPPLIER), $regime.' : le 401 seul est refusé');

		$this->assertEquals([], $this->createJournal($eProof, $eThirdParty, '2026-08-06', $amount), $regime.' : la première échéance et son règlement sont écrits');
		$this->checkWritten($regime.', première échéance', $eThirdParty, $eCashflowFirst, '2026-08-06', $amount, 1);

		$this->assertTrue(WritingLib::getInstallmentCashflow(WritingLib::getProof($eProof['id']))->is($eCashflowSecond), $regime.' : la saisie suivante écrit la seconde échéance');
		$this->assertTrue($this->getAllocate($eCashflowSecond)['isWritable'], $regime.' : le panneau de la seconde opération mène à la fiche');
		$this->assertEquals([], $this->createJournal($eProof, $eThirdParty, '2026-09-05', $amount), $regime.' : la seconde échéance et son règlement sont écrits');
		$this->checkWritten($regime.', seconde échéance', $eThirdParty, $eCashflowSecond, '2026-09-05', $amount, 2);

		$this->assertFalse($this->isWritable($eProof), $regime.' : sans autre prélèvement rattaché, rien ne reste à saisir');

		// La troisième, prélevée et rattachée, rouvre la saisie
		$eCashflowThird = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-10-05', $amount);
		$this->assertTrue(WritingLib::getInstallmentCashflow(WritingLib::getProof($eProof['id']))->is($eCashflowThird), $regime.' : rattachée, la troisième échéance se saisit');

	}

	/**
	 * Une facture ouverte d'un autre fournisseur au montant de l'échéance ne détourne pas son prélèvement : le
	 * panneau de la seconde échéance mène encore à la fiche, une fois la première écrite.
	 */
	private function checkAccrualOpenInvoice(string $regime): void {

		$amount = $this->getAmount();

		[$eProof, $eThirdParty] = $this->createSchedule([
			['date' => '2026-08-05', 'amount' => $amount],
			['date' => '2026-09-05', 'amount' => $amount],
		]);

		$eThirdPartyOther = $this->createThirdPartyByName('Autre fournisseur '.uniqid());
		$this->createOperationGroup($amount, 'Facture d\'un autre fournisseur', '2026-08-01', [
			[self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT],
			[self::SUPPLIER, \journal\Operation::CREDIT],
		], $eThirdPartyOther);

		$this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-05', $amount);
		$this->assertEquals([], $this->createJournal($eProof, $eThirdParty, '2026-08-05', $amount), $regime.' : la première échéance et son règlement sont écrits');

		$eCashflowSecond = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-09-05', $amount);

		$allocate = $this->getAllocate($eCashflowSecond);
		$this->assertEquals([\preaccounting\BankLib::REASON_PROOF_SCHEDULE, TRUE, []], [$allocate['refusal'], $allocate['isWritable'], $allocate['lines']], $regime.' : sous une facture ouverte d\'un autre fournisseur au même montant, le panneau de la seconde échéance mène à la fiche, sans charge directe');
		$this->assertEquals([], $this->createJournal($eProof, $eThirdParty, '2026-09-05', $amount), $regime.' : la seconde échéance et son règlement sont écrits');
		$this->checkWritten($regime.', seconde échéance sous une facture ouverte', $eThirdParty, $eCashflowSecond, '2026-09-05', $amount, 2);

	}

	/** Les quatre lignes d'une échéance relues en base : la charge contre le 401, puis le 401 contre la banque. */
	private function checkWritten(string $regime, \thirdParty\ThirdParty $eThirdParty, \bank\Cashflow $eCashflow, string $date, float $amount, int $written): void {

		$this->assertEquals(\bank\Cashflow::ALLOCATED, \bank\CashflowLib::getById($eCashflow['id'])['status'], $regime.' : l\'opération est attribuée');

		$hashSettlement = \journal\OperationCashflow::model()->select('hash')->whereCashflow($eCashflow)->get()['hash'] ?? NULL;

		$cOperationSettlement = \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount', 'date', 'letteredAt'])
			->whereHash($hashSettlement)
			->sort(['type' => SORT_ASC])
			->getCollection();

		$this->assertEquals(
			[[self::SUPPLIER, \journal\Operation::DEBIT], [\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT]],
			$this->getLines($cOperationSettlement),
			$regime.' : le règlement, 401 au débit contre la banque'
		);

		$cOperationSupplier = \journal\Operation::model()
			->select(['hash', 'accountLabel', 'type', 'amount', 'date', 'letteredAt'])
			->whereThirdParty($eThirdParty)
			->whereDate($date)
			->where(\journal\ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASSES))
			->getCollection();

		$hashInvoice = $cOperationSupplier->find(fn(\journal\Operation $eOperation) => $eOperation['type'] === \journal\Operation::CREDIT)->first()['hash'] ?? NULL;

		$cOperationInvoice = \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount', 'date', 'letteredAt'])
			->whereHash($hashInvoice)
			->getCollection();

		$this->assertEquals(
			[[self::SUPPLIER, \journal\Operation::CREDIT], [self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT]],
			$this->getLines($cOperationInvoice),
			$regime.' : l\'échéance, la charge contre le 401, sans TVA'
		);

		$cOperation = $cOperationInvoice->appendCollection($cOperationSettlement);

		$this->assertEquals([$date], array_values(array_unique($cOperation->getColumn('date'))), $regime.' : les quatre lignes à la date du prélèvement');
		$this->assertEquals([$amount], array_values(array_unique(array_map(floatval(...), $cOperation->getColumn('amount')))), $regime.' : au montant du prélèvement');
		$this->assertTrue($cOperationSupplier->count() === 2 and $cOperationSupplier->find(fn(\journal\Operation $eOperation) => $eOperation['letteredAt'] === NULL)->empty(), $regime.' : les deux lignes 401 sont lettrées');
		$this->assertEquals($written, \proof\Operation::model()->whereProof(\proof\Proof::model()->select('id')->whereId(\proof\Cashflow::model()->select('proof')->whereCashflow($eCashflow)->get()['proof']['id'])->get())->count(), $regime.' : l\'échéancier porte une écriture par échéance écrite');

	}

	/** Ce qui ferme la saisie à l'engagement. */
	private function checkAccrualRefused(string $regime): void {

		$amount = $this->getAmount();

		// Une opération rattachée qui ne règle aucune échéance reste une charge directe
		[$eProofOther, $eThirdPartyOther] = $this->createSchedule([['date' => '2026-10-01', 'amount' => $amount], ['date' => '2026-11-01', 'amount' => $amount]]);
		$eCashflowOther = $this->createInstallmentCashflow($eProofOther, $eThirdPartyOther, '2026-10-01', $amount + 1);
		$this->assertFalse($this->isWritable($eProofOther), $regime.' : une opération hors échéance ne se saisit pas depuis l\'échéancier');
		$this->assertTrue($this->getAllocate($eCashflowOther)['refusal'] !== \preaccounting\BankLib::REASON_PROOF_SCHEDULE, $regime.' : son panneau la garde en charge directe');

		// Sans fournisseur, aucun 401 ne porte l'échéance
		[$eProofAlone] = $this->createSchedule([['date' => '2026-10-01', 'amount' => $amount]], withThirdParty: FALSE);
		$eCashflowAlone = $this->createInstallmentCashflow($eProofAlone, new \thirdParty\ThirdParty(), '2026-10-01', $amount);
		$this->assertFalse($this->isWritable($eProofAlone), $regime.' : un échéancier sans fournisseur ne se saisit pas');
		$this->assertFalse($this->getAllocate($eCashflowAlone)['isWritable'], $regime.' : son panneau ne mène pas à la fiche');

		// Une ligne de caisse rattachée doublerait la charge
		[$eProofCash, $eThirdPartyCash] = $this->createSchedule([['date' => '2026-10-01', 'amount' => $amount]]);
		$this->createInstallmentCashflow($eProofCash, $eThirdPartyCash, '2026-10-01', $amount);
		$eCash = $this->createCashForProof($this->createRegisterOpen(1000.0), \cash\Cash::BUY_MANUAL, $amount, 'Échéance en caisse');
		$this->assertTrue($this->attachCash($eProofCash, $eCash)->ok(), 'contrôle du décor : la ligne de caisse se rattache à l\'échéancier');
		$this->assertFalse($this->isWritable($eProofCash), $regime.' : une ligne de caisse rattachée ferme la saisie');

		// Un appel de cotisations à échéances garde sa règle
		[$eProofSocial, $eThirdPartySocial] = $this->createSchedule([['date' => '2026-10-01', 'amount' => $amount], ['date' => '2026-11-01', 'amount' => $amount]], nature: Proof::SOCIAL_CONTRIBUTION);
		$this->createInstallmentCashflow($eProofSocial, $eThirdPartySocial, '2026-10-01', $amount);
		$this->assertFalse($this->isWritable($eProofSocial), $regime.' : un appel de cotisations à échéances ne se saisit pas');
		$this->assertTrue(WritingLib::getInstallmentCashflow(WritingLib::getProof($eProofSocial['id']))->empty(), $regime.' : son prélèvement n\'attend pas la fiche');

		// Une échéance passée dans un exercice clos ne bloque pas la suivante, prélevée dans l'exercice ouvert
		$this->checkAccrualPreviousYear($regime);

	}

	/**
	 * L'échéance du 31/12 prélevée le 02/01 s'écrit le 02/01, dans l'exercice ouvert, et celle prélevée dans
	 * l'exercice clos qui précède ne la bloque pas.
	 */
	private function checkAccrualPreviousYear(string $regime): void {

		$amount = $this->getAmount();

		$eFinancialYearPrevious = ProofLib::getFinancialYear('2025-12-15');

		if($this->assertDecorPresent($eFinancialYearPrevious->notEmpty() and $eFinancialYearPrevious['status'] === \financialYear\FinancialYear::CLOSE, 'un exercice 2025 clos avant l\'exercice ouvert') === FALSE) {
			return;
		}

		[$eProof, $eThirdParty] = $this->createSchedule([
			['date' => '2025-11-30', 'amount' => $amount],
			['date' => '2025-12-31', 'amount' => $amount],
		], date: '2025-11-01');

		$eCashflowClosed = $this->createInstallmentCashflow($eProof, $eThirdParty, '2025-11-30', $amount);
		$eCashflowOpen = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-01-02', $amount);

		$eProofRead = WritingLib::getProof($eProof['id']);

		$this->assertTrue($eCashflowClosed->notEmpty() and WritingLib::getInstallmentCashflow($eProofRead)->is($eCashflowOpen), $regime.' : l\'échéance prélevée dans l\'exercice clos ne bloque pas la suivante');
		$this->assertTrue(WritingLib::getFinancialYearForJournal($eProofRead, $this->getFinancialYear())->is($this->getFinancialYear()), $regime.' : la saisie prend l\'exercice du prélèvement, pas celui de la pièce');
		$this->assertTrue($this->isWritable($eProof), $regime.' : l\'échéancier de l\'exercice clos se saisit dans l\'exercice ouvert');
		$this->assertEquals([], $this->createJournal($eProof, $eThirdParty, '2026-01-02', $amount), $regime.' : l\'échéance du 31/12 prélevée le 02/01 est écrite');
		$this->checkWritten($regime.', échéance du 31/12', $eThirdParty, $eCashflowOpen, '2026-01-02', $amount, 1);

	}

	/** Une échéance qui ne peut pas être réglée bloque les suivantes, et la fiche le dit. */
	private function checkAccrualBlocked(string $regime): void {

		$amount = $this->getAmount();

		[$eProof, $eThirdParty] = $this->createSchedule([
			['date' => '2026-08-05', 'amount' => $amount],
			['date' => '2026-09-05', 'amount' => $amount],
		]);

		$eCashflowBlocked = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-05', $amount, withMethod: FALSE);
		$eCashflowNext = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-09-05', $amount);

		$this->assertTrue(WritingLib::getInstallmentCashflow(WritingLib::getProof($eProof['id']))->is($eCashflowBlocked), $regime.' : la première échéance reste celle à écrire');

		$proofWriting = $this->prepareJournal($eProof);
		$this->assertEquals([WritingLib::ABSENCE_METHOD, NULL, []], [$proofWriting['cashflowAbsence'], $proofWriting['payer'], $proofWriting['eCashflowPayment']->empty() ? [] : ['payée']], $regime.' : la fiche dit pourquoi l\'opération ne la règle pas, sans payeur coché');
		$this->assertEquals(['Operation::paidBy.cashflowGone'], $this->checkJournal($eProof, $eThirdParty, '2026-08-05', $amount), $regime.' : la saisie est refusée');
		$this->assertFalse($this->getAllocate($eCashflowNext)['isWritable'], $regime.' : le panneau de l\'échéance suivante ne mène pas à la fiche');

	}

	/** La grille postée ne correspond plus à l'échéance à écrire. */
	private function checkAccrualChanged(string $regime): void {

		$amount = $this->getAmount();

		[$eProof, $eThirdParty] = $this->createSchedule([['date' => '2026-08-05', 'amount' => $amount]]);
		$this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-05', $amount);

		$this->assertEquals(['Operation::paidBy.installmentChanged'], $this->checkJournal($eProof, $eThirdParty, '2026-08-06', $amount), $regime.' : une date qui n\'est plus celle du prélèvement est refusée');
		$this->assertEquals(['Operation::paidBy.installmentChanged'], $this->checkJournal($eProof, $eThirdParty, '2026-08-05', $amount + 1), $regime.' : un montant qui n\'est plus celui du prélèvement est refusé');

	}

	/**
	 * La charge proposée garde son 0 % au choix d'un compte qui porte un taux (`vatKept`, lu par la grille), à la
	 * saisie comme sous une trame qui répartit à 20 %, et un taux saisi à la main s'écrit.
	 */
	private function checkAccrualVat(string $regime, bool $hasVat): void {

		$amount = $this->getAmount();
		$kept = $hasVat ? \journal\Operation::VAT_KEPT_RATE : NULL;

		[$eProof, $eThirdParty] = $this->createSchedule([['date' => '2026-08-05', 'amount' => $amount]]);
		$this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-05', $amount);

		$proofWriting = $this->prepareJournal($eProof);
		$this->assertEquals([[0.0, 0.0, $kept]], $this->getVat($proofWriting['cOperationCharge']), $regime.' : la charge de l\'échéance garde 0 % au choix du compte');

		$eFinancialYear = WritingLib::getFinancialYearForJournal(WritingLib::getProof($eProof['id']), $this->getFinancialYear());

		$fw = new \FailWatch();
		$applied = WritingLib::applyPattern($proofWriting, $this->createSplitPattern(), $eFinancialYear);

		$this->assertEquals([], $this->getFailNames($fw), $regime.' : la trame qui répartit à 20 % s\'applique');
		$this->assertEquals([[0.0, 0.0, $kept], [0.0, 0.0, $kept]], $this->getVat($applied['cOperationCharge']), $regime.' : ses lignes prennent le 0 % de l\'échéance, pas le taux de la trame');

		if($hasVat === FALSE) {
			return;
		}

		$vat = round($amount - $amount / 1.2, 2);

		$this->assertEquals([], $this->createJournal($eProof, $eThirdParty, '2026-08-05', $amount, $vat), $regime.' : un taux saisi à la main est accepté');

		$hash = \journal\Operation::model()->select('hash')->whereThirdParty($eThirdParty)->whereType(\journal\Operation::CREDIT)->get()['hash'] ?? NULL;

		$cOperationVat = \journal\Operation::model()
			->select(['accountLabel', 'amount'])
			->whereHash($hash)
			->getCollection()
			->find(fn(\journal\Operation $eOperation) => str_starts_with($eOperation['accountLabel'], \account\AccountSetting::VAT_BUY_CLASS_PREFIX));

		$this->assertEquals([$vat], array_map(floatval(...), $cOperationVat->getColumn('amount')), $regime.' : il écrit sa TVA déductible');

	}

	/** Une trame d'achat qui répartit à 20 %, moitié et reste au compte d'achats, comme l'écran la crée. */
	private function createSplitPattern(): \journal\Pattern {

		$input = ['name' => 'Trame du décor '.uniqid(), 'privateShare' => NULL, 'privateAccountNumber' => NULL, 'privateAccountLabel' => NULL];

		$lines = [
			['amountMode' => \journal\PatternLine::PERCENTAGE, 'amountValue' => '50'],
			['amountMode' => \journal\PatternLine::REMAINING, 'amountValue' => NULL],
		];

		foreach($lines as $index => $line) {

			$line += [
				'accountNumber' => self::ACCOUNT_PURCHASE,
				'accountLabel' => \account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE),
				'description' => NULL,
				'type' => \journal\Operation::DEBIT,
				'amountFixed' => NULL,
				'vatRate' => '20',
				'vatCoefficient' => '100',
				'vatRule' => \journal\PatternLine::VAT_STD,
			];

			foreach($line as $property => $value) {
				$input[$property][$index] = $value;
			}

			$input['lineId'][$index] = '';

		}

		$fw = new \FailWatch();

		$ePattern = new \journal\Pattern();
		$ePattern->build(\journal\PatternLib::getPropertiesCreate('fromOperations'), $input);

		$this->assertEquals([], $this->getFailNames($fw), 'contrôle du décor : la trame est acceptée');

		\journal\PatternLib::create($ePattern);

		return \journal\PatternLib::getById($ePattern['id']);

	}

	/**
	 * En trésorerie et au livre des recettes, l'échéance reste une charge directe de l'opération, que le panneau
	 * propose à 0 %, gardé au choix du compte quand la grille montre la TVA.
	 */
	private function checkClosed(string $regime, bool $hasVat): void {

		$amount = $this->getAmount();

		[$eProof, $eThirdParty] = $this->createSchedule([['date' => '2026-10-01', 'amount' => $amount], ['date' => '2026-11-01', 'amount' => $amount]]);
		$eCashflow = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-10-01', $amount);

		$this->assertFalse($this->isWritable($eProof), $regime.' : l\'échéancier ne se saisit pas depuis sa fiche');
		$this->assertTrue(WritingLib::getInstallmentCashflow(WritingLib::getProof($eProof['id']))->empty(), $regime.' : aucune échéance n\'attend la fiche');

		$allocate = $this->getAllocate($eCashflow);
		$this->assertTrue($allocate['refusal'] !== \preaccounting\BankLib::REASON_PROOF_SCHEDULE and $allocate['isWritable'] !== TRUE, $regime.' : le panneau garde la charge directe');
		$this->assertEquals([[0.0, 0.0, $hasVat ? \journal\Operation::VAT_KEPT_RATE : NULL]], $allocate['vat'], $regime.' : la charge directe de l\'échéance garde 0 % au choix du compte');

	}

	/**
	 * Une ligne de caisse rattachée à la main à un échéancier, telle que le panneau de la ligne la prépare : le taux
	 * part à 0 %, sans TVA, et le compte est proposé, que l'échéancier ait déjà une échéance écrite ou non. Une facture
	 * sans taux lu laisse le taux vide.
	 */
	private function checkCashVat(string $regime, bool $hasVat): void {

		$amount = $this->getAmount();

		// La ligne règle une échéance, pas le total de l'échéancier
		[$eProof] = $this->createSchedule([['date' => '2026-10-01', 'amount' => $amount], ['date' => '2026-11-01', 'amount' => $amount]]);
		$eCashRead = $this->getCashUpdate($eProof, $amount, $regime);

		if($hasVat === FALSE) {
			$this->assertEquals(FALSE, $eCashRead['vatRequired'], $regime.' : sans TVA, la ligne de caisse n\'a pas de taux');
			return;
		}

		$this->assertEquals([0.0, 0.0, $amount], [$eCashRead['vatRate'], $eCashRead['vat'], $eCashRead['amountExcludingVat']], $regime.' : la ligne de caisse de l\'échéance part à 0 %');

		// La première échéance déjà écrite ne fait pas de la seconde une pièce écrite. Le fournisseur a assez
		// d'écritures au même compte de charge pour que ce compte soit proposé (`BankSetting::SUGGESTION_THIRD_PARTY_MIN`).
		[$eProofStarted, $eThirdPartyStarted] = $this->createSchedule([['date' => '2026-10-01', 'amount' => $amount], ['date' => '2026-11-01', 'amount' => $amount]]);

		$lines = [[self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT], [\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT]];

		for($history = 1; $history < \bank\BankSetting::SUGGESTION_THIRD_PARTY_MIN; $history++) {
			$this->createOperationGroup($amount, 'Achat précédent', '2026-09-01', $lines, $eThirdPartyStarted);
		}

		$hashFirst = $this->createOperationGroup($amount, 'Première échéance', '2026-10-01', $lines, $eThirdPartyStarted);
		$this->assertTrue($this->attachOperation($eProofStarted, $hashFirst)->ok(), 'contrôle du décor : la première échéance est écrite sur l\'échéancier');

		$eCashStarted = $this->getCashUpdate($eProofStarted, $amount, $regime);
		$this->assertEquals([0.0, 0.0, $amount], [$eCashStarted['vatRate'], $eCashStarted['vat'], $eCashStarted['amountExcludingVat']], $regime.' : la ligne de caisse de la seconde échéance part à 0 %');
		$this->assertEquals([WritingLib::AMOUNT_MISMATCH, TRUE], [$eCashStarted['proofWriting']['fill'], $eCashStarted['proofWriting']['hasAccount']], $regime.' : la ligne de caisse de la seconde échéance reprend le compte du fournisseur');

		[$eProofInvoice] = $this->createSchedule([['date' => '2026-10-01', 'amount' => $amount]], nature: Proof::INVOICE);
		$this->assertEquals(NULL, $this->getCashUpdate($eProofInvoice, $amount, $regime)['vatRate'], $regime.' : une facture sans taux lu laisse le taux de la ligne vide');

	}

	/** Le panneau d'une ligne de caisse neuve, sans compte, rattachée à `$eProof`. */
	private function getCashUpdate(Proof $eProof, float $amount, string $regime): \cash\Cash {

		$eCash = $this->createCashForProof($this->createRegisterOpen(1000.0, $this->createMethod()), \cash\Cash::BUY_MANUAL, $amount, 'Échéance en caisse');
		$this->assertTrue($this->attachCash($eProof, $eCash)->ok(), 'contrôle du décor : la ligne de caisse se rattache au justificatif');

		$action = $this->runPage('update', 'GET', ['id' => (string)$eCash['id']], 'cash/cash');
		$this->assertTrue($action instanceof \ViewAction, $regime.' : le panneau de la ligne de caisse s\'ouvre');

		return ($action instanceof \ViewAction) ? new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->e : new \cash\Cash(['vatRate' => FALSE, 'vat' => FALSE, 'amountExcludingVat' => FALSE, 'vatRequired' => NULL, 'proofWriting' => ['fill' => FALSE, 'hasAccount' => FALSE]]);

	}

	private function isWritable(Proof $eProof): bool {

		$eProofRead = WritingLib::getProof($eProof['id']);

		return WritingLib::isWritable($this->getStructureFull(), $eProofRead, WritingLib::getFinancialYearForJournal($eProofRead, $this->getFinancialYear()));

	}

	private function prepareJournal(Proof $eProof): array {

		$eProofRead = WritingLib::getProof($eProof['id']);

		return WritingLib::prepareJournal($this->getStructureFull(), $eProofRead, WritingLib::getFinancialYearForJournal($eProofRead, $this->getFinancialYear()));

	}

	/**
	 * Les refus de la saisie, par checkJournal(), qui la juge avant d'écrire. Pas par l'action : son refus annule
	 * la transaction entière (`Module::rollBack()`, sans savepoint), celle du test comprise.
	 */
	private function checkJournal(Proof $eProof, \thirdParty\ThirdParty $eThirdParty, string $date, float $amount, string $paidBy = WritingLib::CASHFLOW): array {

		$eStructure = $this->getStructureFull();
		$eStructure['eFinancialYear'] = $this->getFinancialYear();

		$fw = new \FailWatch();

		WritingLib::checkJournal($eStructure, $eProof['id'], $paidBy, $this->getJournalInput($eProof, $eThirdParty, $date, $amount, $paidBy));

		return $this->getFailNames($fw);

	}

}
?>
