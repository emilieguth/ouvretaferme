<?php
namespace proof;

/**
 * Un justificatif d'achat rapproché d'une opération bancaire avant toute saisie (lot ecriture-justif-rapproche
 * du chantier pieces-justificatives) :
 * - à l'engagement, sa fiche garde la saisie de la facture tant qu'aucune écriture ne le porte, et le panneau
 *   d'attribution de l'opération n'y préremplit pas de charge directe, qui doublerait cette facture ;
 * - la saisie depuis la fiche, une fois la facture rapprochée, ne s'écrit qu'au 401 du fournisseur, et « Payé par »
 *   l'opération rapprochée y écrit dans le même geste son règlement, lettré avec elle ;
 * - en trésorerie, le panneau reprend la charge contre la banque, et la fiche ne la propose que payée par
 *   l'opération, en une seule écriture rattachée à elle ;
 * - l'opération ne se propose en payeur que quand rien ne reste à arbitrer, et la fiche dit pourquoi sinon ;
 * - le rapprochement ne s'annule plus sous une écriture qui dépend de l'opération : l'opération attribuée, ou une
 *   écriture du justificatif rattachée à elle, et en trésorerie toute écriture du justificatif ;
 * - à l'engagement, une facture ouverte du fournisseur de la pièce du justificatif ferme la saisie, une du seul
 *   montant se nomme sur la fiche sans que l'opération la règle, et une facture électronique appariée la ferme ;
 * - à l'engagement, le panneau refuse un règlement au 401 ou au 404 que ne couvrent ni la dette du tiers, à-nouveau
 *   sans tiers de son sous-compte compris, ni les à-nouveaux sans tiers du collectif, sauf avant la clôture d'un
 *   exercice précédent tenu en trésorerie, et « Repartir de » ne propose pas une opération qui n'était qu'un tel
 *   règlement.
 *
 * Lancement : dev/test package=proof file=WritingAttached
 */
class WritingAttachedTest extends ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';

	const SUPPLIER = \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS;

	public function setUp(): void {
		parent::setUp();
		$this->setClock(self::DATE);
	}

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

				if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
					$this->checkCashReceipts($regime, $hasVat);
				} else if($accountingType === \financialYear\FinancialYear::ACCRUAL) {
					$this->checkAccrual($regime, $hasVat);
					$this->checkAccrualCashflow($regime, $hasVat);
					$this->checkAccrualCreditNote($regime, $hasVat);
					$this->checkAccrualOwnAccount($regime, $hasVat);
					$this->checkAccrualDebt($regime, $hasVat);
					$this->checkAbsences($regime, $hasVat);
				} else {
					$this->checkCash($regime, $hasVat);
					$this->checkCashCashflow($regime, $hasVat);
				}

			}

		});

	}

	private function checkAccrual(string $regime, bool $hasVat): void {

		// Rapprochée, pas encore saisie : la fiche garde la saisie, le panneau ne préremplit rien
		[$eProof, $eCashflow, $eThirdParty] = $this->createAttached($hasVat);

		$this->assertTrue($this->isWritable($eProof), $regime.' : la facture rapprochée se saisit depuis sa fiche');

		$allocate = $this->getAllocate($eCashflow);
		$this->assertEquals([WritingLib::INVOICE_FIRST, \preaccounting\BankLib::REASON_PROOF_INVOICE, TRUE, [], FALSE], [$allocate['fill'], $allocate['refusal'], $allocate['isWritable'], $allocate['lines'], $allocate['suggested']], $regime.' : le panneau ne préremplit pas de charge et mène à la saisie de la facture');
		$this->assertEquals([], $this->getAllocate($eCashflow, 'bank-history')['lines'], $regime.' : ni depuis l\'écran de la banque');

		// Le 401 seul, sans facture en face, est refusé
		$this->assertEquals(['Cashflow::allocate.supplierDebt'], $this->checkSupplierDebt($eCashflow, $eThirdParty), $regime.' : le 401 seul est refusé');

		// Depuis la fiche, seul le fournisseur paie : un autre payeur ou la banque doublerait la charge
		$proofWriting = $this->prepareJournal($eProof);
		$this->assertEquals([[self::SUPPLIER], WritingLib::CASHFLOW], [$proofWriting['cAccountPayer']->getColumn('class'), $proofWriting['payer']], $regime.' : la fiche propose le 401 et l\'opération, cochée d\'office');
		$this->assertEquals(['Operation::paidBy.supplierAttached'], $this->checkJournal($eProof, $eThirdParty, \account\AccountSetting::BANK_ACCOUNT_CLASS), $regime.' : la saisie à la banque est refusée');
		$this->assertEquals([], $this->createJournal($eProof, $eThirdParty, self::SUPPLIER), $regime.' : « Pas encore payé » à côté de l\'opération passe');
		$this->assertEquals(\bank\Cashflow::WAITING, \bank\CashflowLib::getById($eCashflow['id'])['status'], $regime.' : « Pas encore payé » n\'écrit que la facture');

		// Saisie, la facture porte le justificatif : la fiche ne la propose plus, et le panneau accepte son règlement
		$this->assertFalse($this->isWritable($eProof), $regime.' : saisie, la facture ne se propose plus');
		$this->assertEquals(['Operation::proof.notWritable'], $this->checkJournal($eProof, $eThirdParty, self::SUPPLIER), $regime.' : une seconde saisie est refusée');
		$this->assertEquals(WritingLib::WRITTEN, $this->getAllocate($eCashflow)['fill'], $regime.' : le panneau ne reprend que le montant');
		$this->assertEquals([], $this->allocateSupplier($eCashflow, $eThirdParty), $regime.' : le règlement de la facture saisie passe');

		// Une facture du tiers ouverte au même montant, sans la pièce du justificatif : un doute, que la fiche nomme
		$hashOpen = '';
		[$eProofOpen, $eCashflowOpen, $eThirdPartyOpen] = $this->createAttached($hasVat, beforeAttach: function(\thirdParty\ThirdParty $eThirdParty, float $amount) use(&$hashOpen) {
			$hashOpen = $this->createInvoice($eThirdParty, $amount);
		});

		$this->assertTrue($this->isWritable($eProofOpen), $regime.' : une facture ouverte du seul montant laisse la saisie');

		$proofWriting = $this->prepareJournal($eProofOpen);
		$this->assertEquals([WritingLib::ABSENCE_OPEN_INVOICE, $hashOpen, [self::SUPPLIER], self::SUPPLIER], [$proofWriting['cashflowAbsence'], $proofWriting['eOperationOpen']['hash'], $proofWriting['cAccountPayer']->getColumn('class'), $proofWriting['payer']], $regime.' : la fiche nomme la facture ouverte et ne propose que « Pas encore payé »');
		$this->assertEquals(['Operation::paidBy.cashflowGone'], $this->checkJournal($eProofOpen, $eThirdPartyOpen, self::SUPPLIER, WritingLib::CASHFLOW), $regime.' : « Payé par » l\'opération est refusé');

		$allocate = $this->getAllocate($eCashflowOpen);
		$this->assertEquals([WritingLib::INVOICE_FIRST, \preaccounting\BankLib::REASON_SETTLEMENT, FALSE, []], [$allocate['fill'], $allocate['refusal'], $allocate['isWritable'], $allocate['lines']], $regime.' : une facture ouverte réglable arrête la charge directe');
		$this->assertEquals([], $this->allocateSupplier($eCashflowOpen, $eThirdPartyOpen), $regime.' : son règlement au 401 passe');

		// La facture ouverte qui porte la pièce du justificatif est la même : la fiche ne la saisit pas, même datée après l'opération
		[$eProofSame] = $this->createAttached($hasVat, beforeAttach: fn(\thirdParty\ThirdParty $eThirdParty, float $amount, string $number) => $this->createInvoice($eThirdParty, $amount, date: '2026-10-20', document: $number));
		$this->assertFalse($this->isWritable($eProofSame), $regime.' : une facture ouverte de sa pièce ferme la saisie');

		// Apparié à une facture électronique, le justificatif s'écrit par l'import de celle-ci
		[$eProofInvoicing] = $this->createAttached($hasVat, withInvoicing: TRUE);
		$this->assertFalse($this->isWritable($eProofInvoicing), $regime.' : une facture électronique appariée ferme la saisie');

	}

	private function checkCash(string $regime, bool $hasVat): void {

		[$eProof, $eCashflow, $eThirdParty] = $this->createAttached($hasVat);

		$this->assertTrue($this->isWritable($eProof), $regime.' : rapprochée, la pièce se saisit depuis sa fiche, payée par l\'opération');
		$this->assertEquals([[], WritingLib::CASHFLOW], [$this->prepareJournal($eProof)['cAccountPayer']->getColumn('class'), $this->prepareJournal($eProof)['payer']], $regime.' : l\'opération est le seul payeur');

		$proofWriting = $this->getAllocate($eCashflow);
		$this->assertEquals(WritingLib::FULL, $proofWriting['fill'], $regime.' : le panneau reprend le justificatif');
		$this->assertEquals([$hasVat ? 20.0 : 0.0], array_column($proofWriting['lines'], 3), $regime.' : une ligne de charge, au taux du justificatif quand la structure est redevable');

		// Le 401 reste ouvert en trésorerie : un fournisseur débiteur ressort au grand livre et à la clôture
		$this->assertEquals([], $this->checkSupplierDebt($eCashflow, $eThirdParty), $regime.' : le 401 seul, sans à-nouveau, est accepté');
		$this->assertEquals([], $this->allocateSupplier($eCashflow, $eThirdParty), $regime.' : et s\'enregistre');

	}

	/**
	 * Cas a à l'engagement : « Payé par » l'opération écrit la facture au 401, puis son règlement contre la banque,
	 * lettrés ensemble, et l'opération passe attribuée.
	 */
	private function checkAccrualCashflow(string $regime, bool $hasVat): void {

		[$eProof, $eCashflow, $eThirdParty] = $this->createAttached($hasVat);

		$this->assertEquals([], $this->createJournal($eProof, $eThirdParty, self::SUPPLIER, WritingLib::CASHFLOW), $regime.' : la facture et son règlement s\'écrivent');

		$eCashflow = \bank\CashflowLib::getById($eCashflow['id']);
		$this->assertEquals(\bank\Cashflow::ALLOCATED, $eCashflow['status'], $regime.' : l\'opération est attribuée');

		$cOperation = \journal\Operation::model()
			->select(['hash', 'accountLabel', 'type', 'amount', 'lettering', 'letteredAt'])
			->whereThirdParty($eThirdParty)
			->where(\journal\ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASSES))
			->getCollection();

		$this->assertEquals(2, count(array_unique($cOperation->getColumn('hash'))), $regime.' : la facture et le règlement sont deux groupes');
		$this->assertEquals([1, 1], [$cOperation->find(fn(\journal\Operation $eOperation) => $eOperation['type'] === \journal\Operation::CREDIT)->count(), $cOperation->find(fn(\journal\Operation $eOperation) => $eOperation['type'] === \journal\Operation::DEBIT)->count()], $regime.' : le 401 au crédit de la facture, au débit du règlement');
		$this->assertTrue($cOperation->find(fn(\journal\Operation $eOperation) => $eOperation['letteredAt'] === NULL)->empty(), $regime.' : les deux lignes 401 sont lettrées');

		$hashSettlement = \journal\OperationCashflow::model()->select('hash')->whereCashflow($eCashflow)->get()['hash'];
		$hashInvoice = \proof\Operation::model()->select('hash')->whereProof($eProof)->get()['hash'];

		$this->assertTrue($hashSettlement !== NULL and $hashInvoice !== NULL and $hashSettlement !== $hashInvoice, $regime.' : le règlement porte l\'opération, la facture le justificatif');
		$this->assertEquals(\account\AccountSetting::BANK_ACCOUNT_CLASS, substr(\journal\Operation::model()->select('accountLabel')->whereHash($hashSettlement)->whereType(\journal\Operation::CREDIT)->get()['accountLabel'], 0, 3), $regime.' : le règlement va à la banque');

		$this->assertFalse($this->isWritable($eProof), $regime.' : écrite, la facture ne se propose plus');

		// Le croisement : l'opération prise par un autre geste après l'ouverture de la fiche
		[$eProofCrossed, $eCashflowCrossed, $eThirdPartyCrossed] = $this->createAttached($hasVat);
		$this->assertEquals(WritingLib::CASHFLOW, $this->prepareJournal($eProofCrossed)['payer'], $regime.' : la fiche s\'ouvre payée par l\'opération');
		$this->setAllocated($eCashflowCrossed);
		$this->assertEquals(['Operation::proof.notWritable'], $this->checkJournal($eProofCrossed, $eThirdPartyCrossed, self::SUPPLIER, WritingLib::CASHFLOW), $regime.' : attribuée entre-temps, rien ne s\'écrit');
		$this->assertTrue(\journal\Operation::model()->whereThirdParty($eThirdPartyCrossed)->exists() === FALSE, $regime.' : aucune écriture au croisement');

		// Un montant changé dans la grille ne se règle pas par l'opération
		[$eProofChanged, , $eThirdPartyChanged] = $this->createAttached($hasVat);
		$this->assertEquals(['Operation::paidBy.cashflowAmount'], $this->checkJournal($eProofChanged, $eThirdPartyChanged, self::SUPPLIER, WritingLib::CASHFLOW, amountDelta: 1.0), $regime.' : un 401 qui ne vaut pas l\'opération est refusé');

	}

	/** Cas a en trésorerie : une seule écriture, la charge contre la banque, rattachée à l'opération. */
	private function checkCashCashflow(string $regime, bool $hasVat): void {

		[$eProof, $eCashflow, $eThirdParty] = $this->createAttached($hasVat);

		$this->assertEquals(['Operation::paidBy.cashflowAttached'], $this->checkJournal($eProof, $eThirdParty, self::SUPPLIER), $regime.' : un autre payeur que l\'opération est refusé');
		$this->assertEquals([], $this->createJournal($eProof, $eThirdParty, NULL, WritingLib::CASHFLOW), $regime.' : la charge payée par l\'opération s\'écrit');

		$eCashflow = \bank\CashflowLib::getById($eCashflow['id']);
		$this->assertEquals(\bank\Cashflow::ALLOCATED, $eCashflow['status'], $regime.' : l\'opération est attribuée');

		$hash = \journal\OperationCashflow::model()->select('hash')->whereCashflow($eCashflow)->get()['hash'];
		$this->assertFalse(\proof\Operation::model()->whereProof($eProof)->exists(), $regime.' : le justificatif reste porté par son opération, le groupe venant d\'elle');
		$this->assertFalse(\journal\Operation::model()->whereThirdParty($eThirdParty)->where(\journal\ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASSES))->exists(), $regime.' : aucune dette du fournisseur, ni facture ni règlement à part');
		$this->assertTrue(\journal\Operation::model()->whereHash($hash)->where('accountLabel LIKE "512%"')->exists(), $regime.' : la banque est dans le groupe');

		// Dissociée, la charge reste sans la banque : le justificatif passe sur elle, et la fiche ne rouvre pas « Payé par »
		\journal\OperationLib::unlinkCashflow(\bank\CashflowLib::getById($eCashflow['id']), 'dissociate');
		$this->assertEquals(\bank\Cashflow::WAITING, \bank\CashflowLib::getById($eCashflow['id'])['status'], $regime.' : dissociée, l\'opération attend de nouveau');
		$this->assertEquals(1, \proof\Operation::model()->whereProof($eProof)->count(), $regime.' : le justificatif porte la charge restée');
		$this->assertFalse($this->isWritable($eProof), $regime.' : la fiche ne propose plus « Payé par »');
		$this->assertFalse($this->getProofCashflow($eProof, $eCashflow)->acceptDeleteWritten(), $regime.' : le rapprochement ne s\'annule pas sous la charge restée');

		// Sans l'option, la fiche ne se saisit pas : le panneau passe la charge
		[$eProofAmount] = $this->createAttached($hasVat, cashflowDelta: 1.0);
		$this->assertFalse($this->isWritable($eProofAmount), $regime.' : sans l\'opération en payeur, rien ne se saisit depuis la fiche');

	}

	/** « Remboursé par » l'opération : l'avoir s'écrit au débit du 401, son remboursement au crédit, lettrés ensemble. */
	private function checkAccrualCreditNote(string $regime, bool $hasVat): void {

		[$eProof, $eCashflow, $eThirdParty] = $this->createAttached($hasVat, creditNote: TRUE);

		$this->assertEquals(WritingLib::CASHFLOW, $this->prepareJournal($eProof)['payer'], $regime.' : l\'avoir se propose remboursé par l\'opération');
		$this->assertEquals([], $this->createJournal($eProof, $eThirdParty, self::SUPPLIER, WritingLib::CASHFLOW, credit: TRUE), $regime.' : l\'avoir et son remboursement s\'écrivent');
		$this->assertEquals(\bank\Cashflow::ALLOCATED, \bank\CashflowLib::getById($eCashflow['id'])['status'], $regime.' : l\'opération est attribuée');

		$cOperation = $this->getSupplierLines($eThirdParty);
		$this->assertEquals([[\journal\Operation::DEBIT, \journal\Operation::CREDIT], TRUE], [$cOperation->getColumn('type'), $cOperation->find(fn(\journal\Operation $eOperation) => $eOperation['letteredAt'] === NULL)->empty()], $regime.' : le 401 au débit de l\'avoir, au crédit du remboursement, lettrés');

	}

	/** Un fournisseur à sous-compte propre : la facture et son règlement y tombent tous deux, lettrés ensemble. */
	private function checkAccrualOwnAccount(string $regime, bool $hasVat): void {

		[$eProof, $eCashflow, $eThirdParty] = $this->createAttached($hasVat, ownAccount: TRUE);

		$this->assertEquals([], $this->createJournal($eProof, $eThirdParty, self::SUPPLIER, WritingLib::CASHFLOW), $regime.' : la facture et son règlement s\'écrivent');

		$cOperation = $this->getSupplierLines($eThirdParty);
		$this->assertEquals([[$eThirdParty['supplierAccountNumber']], 2, TRUE], [array_values(array_unique($cOperation->getColumn('accountLabel'))), $cOperation->count(), $cOperation->find(fn(\journal\Operation $eOperation) => $eOperation['letteredAt'] === NULL)->empty()], $regime.' : les deux lignes au sous-compte propre, lettrées');

	}

	/**
	 * Ce qui couvre un règlement au 401 depuis le panneau : un à-nouveau sans tiers du sous-compte propre, puis les
	 * à-nouveaux sans tiers du compte collectif. Tant que l'exercice précédent, tenu en trésorerie, n'est pas clos,
	 * rien ne se juge : sa clôture inscrira la dette.
	 */
	private function checkAccrualDebt(string $regime, bool $hasVat): void {

		// L'à-nouveau sans tiers du sous-compte propre couvre le règlement, et la fiche y voit une facture ouverte
		$eThirdPartyOwn = $this->createThirdPartyOwn('Fournisseur repris '.uniqid());
		$amount = round(300 + mt_rand(1, 99999) / 100, 2);
		$hashOpening = $this->createInvoice(new \thirdParty\ThirdParty(), $amount, opening: TRUE, accountLabel: $eThirdPartyOwn['supplierAccountNumber']);

		$eCashflowOwn = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'PRLV REPRIS '.uniqid());
		$this->assertEquals([], $this->checkSupplierDebt($eCashflowOwn, $eThirdPartyOwn), $regime.' : l\'à-nouveau sans tiers du sous-compte couvre le règlement');
		$this->assertEquals([$hashOpening, FALSE], [\preaccounting\BankLib::getOpenInvoice($eThirdPartyOwn, $amount, \journal\Operation::CREDIT, NULL)['hash'], \preaccounting\BankLib::getOpenInvoice($eThirdPartyOwn, $amount, \journal\Operation::CREDIT, NULL)['isDocument']], $regime.' : et la fiche le voit comme une facture ouverte');

		// Sans dette du tiers, l'à-nouveau sans tiers du compte collectif couvre ce qu'il peut
		// Le décor peut déjà porter un reliquat au collectif : le règlement le dépasse d'abord, puis un à-nouveau le complète
		[, $eCashflowCollective, $eThirdPartyCollective] = $this->createAttached($hasVat);
		$collective = \journal\ThirdPartyBalanceLib::getSupplierCollectiveBalance('test');
		$delta = max($collective, 0.0);
		$this->assertEquals(['Cashflow::allocate.supplierDebt'], $this->checkSupplierDebt($eCashflowCollective, $eThirdPartyCollective, amountDelta: $delta), $regime.' : ce que le collectif ne couvre pas est refusé');
		$hashCollective = $this->createInvoice(new \thirdParty\ThirdParty(), round(abs($eCashflowCollective['amount']) + $delta - $collective, 2), opening: TRUE);
		$this->assertEquals([], $this->checkSupplierDebt($eCashflowCollective, $eThirdPartyCollective, amountDelta: $delta), $regime.' : l\'à-nouveau sans tiers du collectif le couvre');

		// Le reliquat ne couvre qu'une fois : le règlement orphelin passé l'a pris, le même ne passe plus
		$this->createGroup(round(abs($eCashflowCollective['amount']) + $delta, 2), 'Règlement', '2026-10-15', [
			[self::SUPPLIER, \journal\Operation::DEBIT],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
		], $eThirdPartyCollective);
		$this->assertEquals(['Cashflow::allocate.supplierDebt'], $this->checkSupplierDebt($eCashflowCollective, $eThirdPartyCollective, amountDelta: $delta), $regime.' : le reliquat déjà pris par un règlement orphelin ne couvre pas le suivant');

		// Par le modèle, comme le groupe : le reliquat du collectif couvrirait le 401 seul des régimes suivants
		\journal\Operation::model()->whereHash($hashCollective)->delete();

		// Une ouverture reporte toutes les factures sous un seul hash : chacune y reste une facture ouverte
		$eThirdPartyReported = $this->createThirdPartyByName('Fournisseur reporté '.uniqid());
		$hashReported = $this->createInvoice($eThirdPartyReported, 200.0, opening: TRUE, document: 'REP-1');
		$hashReportedOther = $this->createInvoice($eThirdPartyReported, 300.0, opening: TRUE, document: 'REP-2');

		// Par le modèle, comme le groupe : l'ouverture écrit ses reports sous un seul hash (`OpeningLib`)
		\journal\Operation::model()->whereHash($hashReportedOther)->update(['hash' => $hashReported]);

		$eOperationReported = \preaccounting\BankLib::getOpenInvoice($eThirdPartyReported, 300.0, \journal\Operation::CREDIT, NULL);
		$this->assertEquals([$hashReported, 'REP-2', FALSE], [$eOperationReported['hash'], $eOperationReported['document'], $eOperationReported['isDocument']], $regime.' : un à-nouveau reporté avec un autre se lit à son seul montant');
		$this->assertTrue(\preaccounting\BankLib::getOpenInvoice($eThirdPartyReported, 300.0, \journal\Operation::CREDIT, 'REP-2')['isDocument'], $regime.' : et par sa pièce');
		$this->assertTrue(\preaccounting\BankLib::getOpenInvoice($eThirdPartyReported, 301.0, \journal\Operation::CREDIT, 'REP-2')['isDocument'], $regime.' : la pièce reconnaît la facture même à un autre montant');

		// L'exercice précédent ouvert et tenu en trésorerie : rien ne se juge
		[, $eCashflowSwitch, $eThirdPartySwitch] = $this->createAttached($hasVat);
		$this->assertEquals(['Cashflow::allocate.supplierDebt'], $this->checkSupplierDebt($eCashflowSwitch, $eThirdPartySwitch, amountDelta: 10000.0), $regime.' : contrôle du décor, le règlement non couvert est refusé');
		$this->setPreviousCash();
		$this->assertEquals([], $this->checkSupplierDebt($eCashflowSwitch, $eThirdPartySwitch, amountDelta: 10000.0), $regime.' : avant la clôture de l\'exercice en trésorerie, il passe');
		$this->restorePrevious();

	}

	/** Les lignes 401 et 404 du tiers, dans l'ordre d'écriture. */
	private function getSupplierLines(\thirdParty\ThirdParty $eThirdParty): \Collection {

		return \journal\Operation::model()
			->select(['accountLabel', 'type', 'letteredAt'])
			->whereThirdParty($eThirdParty)
			->where(\journal\ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASSES))
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/** Un fournisseur qui a son propre sous-compte 401. */
	private function createThirdPartyOwn(string $name): \thirdParty\ThirdParty {

		$eThirdParty = $this->createThirdPartyByName($name);
		$eThirdParty['supplierAccountNumber'] = '401'.mt_rand(10000, 99999);

		// Sans build() : le numéro de sous-compte se pose à l'écran du tiers, qui n'est pas l'objet de ces cas
		\thirdParty\ThirdParty::model()->update($eThirdParty, ['supplierAccountNumber' => $eThirdParty['supplierAccountNumber']]);

		return $eThirdParty;

	}

	private ?array $previous = NULL;

	/**
	 * L'exercice qui précède celui du décor, ouvert et tenu en trésorerie, comme avant le passage à l'engagement. Sans
	 * build() ni FinancialYearLib::create(), qui dupliquerait le plan et refuserait de rouvrir un exercice clos : seuls
	 * comptent ses dates, son statut et sa tenue, que lit checkSupplierDebt().
	 */
	private function setPreviousCash(): void {

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		if($eFinancialYearPrevious->notEmpty()) {

			$this->previous = $eFinancialYearPrevious->extracts(['id', 'status', 'accountingType', 'accountingMode']) + ['inserted' => FALSE];

			\financialYear\FinancialYear::model()->update($eFinancialYearPrevious, [
				'status' => \financialYear\FinancialYear::OPEN,
				'accountingType' => \financialYear\FinancialYear::CASH,
				'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
			]);

		} else {

			$endDate = date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day'));

			$eFinancialYearPrevious = new \financialYear\FinancialYear(
				[
					'startDate' => date('Y-m-d', strtotime($endDate.' - 1 year + 1 day')),
					'endDate' => $endDate,
					'status' => \financialYear\FinancialYear::OPEN,
					'taxSystem' => $eFinancialYear['taxSystem'],
					'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
					'accountingType' => \financialYear\FinancialYear::CASH,
				]
				+ $eFinancialYear->extracts(['plan', 'legalCategory'])
				+ ['createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()]
			);

			\financialYear\FinancialYear::model()->insert($eFinancialYearPrevious);

			$this->previous = ['id' => $eFinancialYearPrevious['id'], 'inserted' => TRUE];

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	// Le régime suivant de eachRegime() relit l'exercice précédent : il retrouve son état d'avant setPreviousCash()
	private function restorePrevious(): void {

		$eFinancialYearPrevious = new \financialYear\FinancialYear(['id' => $this->previous['id']]);

		if($this->previous['inserted']) {
			// Sans FinancialYearLib : l'exercice inséré par le test ne porte rien que le Lib aurait à défaire
			\financialYear\FinancialYear::model()->delete($eFinancialYearPrevious);
		} else {
			// Sans build(), comme setPreviousCash() : l'exercice reprend les valeurs qu'il portait
			\financialYear\FinancialYear::model()->update($eFinancialYearPrevious, array_diff_key($this->previous, ['id' => TRUE, 'inserted' => TRUE]));
		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Un cas par raison qui retire l'opération des payeurs, à l'engagement, où la facture se saisit encore au 401. */
	private function checkAbsences(string $regime, bool $hasVat): void {

		$cases = [
			WritingLib::ABSENCE_AMOUNT => ['cashflowDelta' => 6.4],
			WritingLib::ABSENCE_DIRECTION => ['cashflowType' => \bank\Cashflow::CREDIT],
			WritingLib::ABSENCE_METHOD => ['withMethod' => FALSE],
			WritingLib::ABSENCE_SEVERAL => ['severalProofs' => TRUE],
			WritingLib::ABSENCE_FINANCIAL_YEAR => ['cashflowDate' => '2027-03-15'],
		];

		if($hasVat) {
			$cases[WritingLib::ABSENCE_LINES] = ['vatMismatch' => TRUE];
		}

		foreach($cases as $absence => $options) {

			[$eProof] = $this->createAttached($hasVat, ...$options);

			$proofWriting = $this->prepareJournal($eProof);

			$this->assertEquals([$absence, [self::SUPPLIER], self::SUPPLIER], [$proofWriting['cashflowAbsence'], $proofWriting['cAccountPayer']->getColumn('class'), $proofWriting['payer']], $regime.' : '.$absence.', la facture se saisit au 401 seul');

		}

		// Rapprochée en banque : l'opération n'attend plus, la saisie se ferme (cas c)
		[$eProofReconciled, $eCashflowReconciled] = $this->createAttached($hasVat);
		// Sans build() : le statut de rapprochement n'est pas une propriété postée, et seul compte ici l'état que la saisie lit
		\bank\Cashflow::model()->update($eCashflowReconciled, ['reconciliationStatus' => \bank\Cashflow::TOTAL]);
		$this->assertFalse($this->isWritable($eProofReconciled), $regime.' : une opération rapprochée d\'une vente ferme la saisie');

	}

	/**
	 * Le rapprochement ne s'annule pas sous une écriture : ni quand une écriture porte le justificatif, ni quand
	 * l'opération est attribuée. Sans rien d'écrit, il s'annule. Chaque cas passe par l'action de la page.
	 */
	public function testDetachWritten(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->connectAuthor();
		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL, TRUE);

		[$eProofFree, $eCashflowFree] = $this->createAttached(TRUE);
		$this->assertTrue($this->getProofCashflow($eProofFree, $eCashflowFree)->acceptDelete(), 'sans écriture, le rapprochement s\'annule');
		$this->assertEquals([], $this->detach($eProofFree, $eCashflowFree), 'l\'action l\'annule');
		$this->assertFalse(CashflowLib::exists($eProofFree, $eCashflowFree), 'le lien a disparu');

		// À l'engagement, la facture « Pas encore payé » ne doit rien à l'opération : un rapprochement faux se défait encore
		[$eProofUnpaid, $eCashflowUnpaid, $eThirdPartyUnpaid] = $this->createAttached(TRUE);
		$this->assertEquals([], $this->createJournal($eProofUnpaid, $eThirdPartyUnpaid, self::SUPPLIER), 'contrôle du décor : la facture porte le justificatif');
		$this->assertTrue($this->getProofCashflow($eProofUnpaid, $eCashflowUnpaid)->acceptDelete(), 'à l\'engagement, la facture « Pas encore payé » laisse annuler le rapprochement');
		$this->assertEquals([], $this->detach($eProofUnpaid, $eCashflowUnpaid), 'l\'action l\'annule');
		$this->assertFalse(CashflowLib::exists($eProofUnpaid, $eCashflowUnpaid), 'le lien a disparu');

		// « Payé par » l'opération écrit son règlement, qui dépend d'elle
		[$eProofPaid, $eCashflowPaid, $eThirdPartyPaid] = $this->createAttached(TRUE);
		$this->assertEquals([], $this->createJournal($eProofPaid, $eThirdPartyPaid, self::SUPPLIER, WritingLib::CASHFLOW), 'contrôle du décor : la facture et son règlement s\'écrivent');
		$this->assertFalse($this->getProofCashflow($eProofPaid, $eCashflowPaid)->acceptDelete(), 'à l\'engagement, le règlement par l\'opération retient le rapprochement');
		$this->assertTrue($this->detach($eProofPaid, $eCashflowPaid) !== [], 'l\'action le refuse');
		$this->assertTrue(CashflowLib::exists($eProofPaid, $eCashflowPaid), 'le lien reste');

		// Une écriture du justificatif rattachée ensuite à l'opération (`\bank\CashflowLib::attach()`) en dépend aussi
		[$eProofLinked, $eCashflowLinked, $eThirdPartyLinked] = $this->createAttached(TRUE);
		$hashLinked = $this->createInvoice($eThirdPartyLinked, abs($eCashflowLinked['amount']), $eProofLinked);
		$this->linkCashflow(\bank\CashflowLib::getById($eCashflowLinked['id']), $hashLinked);
		$this->assertFalse($this->getProofCashflow($eProofLinked, $eCashflowLinked)->acceptDeleteWritten(), 'une écriture du justificatif rattachée à l\'opération retient le rapprochement');

		// Rattachée à une autre opération, elle ne doit rien à celle du rapprochement, qui reste faux
		[$eProofElsewhere, $eCashflowElsewhere, $eThirdPartyElsewhere] = $this->createAttached(TRUE);
		$hashElsewhere = $this->createInvoice($eThirdPartyElsewhere, abs($eCashflowElsewhere['amount']), $eProofElsewhere);
		$this->linkCashflow($this->createBankCashflow(\bank\Cashflow::DEBIT, $eCashflowElsewhere['amount'], 'PRLV AUTRE '.uniqid()), $hashElsewhere);
		$this->assertTrue($this->getProofCashflow($eProofElsewhere, $eCashflowElsewhere)->acceptDelete(), 'une écriture rattachée à une autre opération laisse annuler le rapprochement');
		$this->assertEquals([], $this->detach($eProofElsewhere, $eCashflowElsewhere), 'l\'action l\'annule');

		// L'année de la bascule, l'opération de l'exercice précédent, tenu en trésorerie, suit sa règle et non celle de la page
		$this->setPreviousCash();
		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($this->getFinancialYear());
		[$eProofSwitch, $eCashflowSwitch, $eThirdPartySwitch] = $this->createAttached(TRUE, cashflowDate: $eFinancialYearPrevious['endDate']);
		$this->createInvoice($eThirdPartySwitch, abs($eCashflowSwitch['amount']), $eProofSwitch);
		$eProofCashflowSwitch = $this->getProofCashflow($eProofSwitch, $eCashflowSwitch);
		$this->assertEquals([TRUE, FALSE, FALSE], [$this->getFinancialYear()->isAccrualEnabled(), $eProofCashflowSwitch->isWrittenAccrual(), $eProofCashflowSwitch->acceptDeleteWritten()], 'l\'année de la bascule, la raison et la règle lisent l\'exercice de l\'opération, tenu en trésorerie');
		$this->restorePrevious();

		// En trésorerie, toute écriture du justificatif retient le rapprochement
		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH, TRUE);
		[$eProofCash, $eCashflowCash] = $this->createAttached(TRUE);
		$this->createInvoice(new \thirdParty\ThirdParty(), abs($eCashflowCash['amount']), $eProofCash);
		$this->assertFalse($this->getProofCashflow($eProofCash, $eCashflowCash)->acceptDelete(), 'en trésorerie, une écriture porte le justificatif, le rapprochement reste');
		$this->assertTrue($this->detach($eProofCash, $eCashflowCash) !== [], 'l\'action le refuse');
		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL, TRUE);

		[$eProofAllocated, $eCashflowAllocated] = $this->createAttached(TRUE);
		$this->setAllocated($eCashflowAllocated);
		$this->assertFalse($this->getProofCashflow($eProofAllocated, $eCashflowAllocated)->acceptDelete(), 'l\'opération est attribuée, le rapprochement reste');
		$this->assertTrue($this->detach($eProofAllocated, $eCashflowAllocated) !== [], 'l\'action le refuse');
		$this->assertTrue(CashflowLib::exists($eProofAllocated, $eCashflowAllocated), 'le lien reste');

		// Le refus relu sous verrou dans delete(), que la page a jugé avant : l'opération attribuée entre les deux
		[$eProofLate, $eCashflowLate] = $this->createAttached(TRUE);
		$eProofCashflowLate = $this->getProofCashflow($eProofLate, $eCashflowLate);
		$this->setAllocated($eCashflowLate);

		$fw = new \FailWatch();
		CashflowLib::delete($eProofCashflowLate);
		$this->assertTrue($fw->has('Cashflow::delete.written'), 'delete() relit la règle sous verrou');
		$this->assertTrue(CashflowLib::exists($eProofLate, $eCashflowLate), 'le lien reste');

	}

	private function getProofCashflow(Proof $eProof, \bank\Cashflow $eCashflow): Cashflow {

		return Cashflow::model()
			->select(Cashflow::getSelection())
			->whereProof($eProof)
			->whereCashflow($eCashflow)
			->get();

	}

	/** L'annulation du rapprochement par l'action de la page : les refus, vide quand elle passe. */
	private function detach(Proof $eProof, \bank\Cashflow $eCashflow): array {

		try {
			$action = $this->runPage('doDetachCashflow', 'POST', ['id' => (string)$this->getProofCashflow($eProof, $eCashflow)['id']], 'proof/proof');
		} catch(\NotExpectedAction) {
			return ['acceptDelete'];
		}

		return ($action instanceof \ReloadAction) ? [] : ($this->getFails($action) ?: [get_class($action)]);

	}

	private function prepareJournal(Proof $eProof): array {
		return WritingLib::prepareJournal($this->getStructureFull(), WritingLib::getProof($eProof['id']), $this->getFinancialYear());
	}

	private function checkCashReceipts(string $regime, bool $hasVat): void {

		[$eProof] = $this->createAttached($hasVat);

		$this->assertFalse($this->isWritable($eProof), $regime.' : le livre des recettes ne propose pas d\'écriture');

	}

	/**
	 * L'opération d'avant, attribuée au seul règlement 401 contre la banque : « Repartir de » ne la propose pas, une
	 * opération attribuée à une charge reste proposée.
	 */
	public function testSimilarSkipsSupplierSettlement(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL, TRUE);

		$memo = 'PRLV REGLEMENT '.uniqid();
		$eThirdParty = $this->createThirdPartyByName('Fournisseur réglé '.uniqid());

		$eCashflowSettled = $this->createBankCashflow(\bank\Cashflow::DEBIT, -120.0, $memo, '2026-09-06');
		$this->linkCashflow($eCashflowSettled, $this->createGroup(120.0, 'Règlement', '2026-09-06', [
			[self::SUPPLIER, \journal\Operation::DEBIT],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
		], $eThirdParty));
		$this->setAllocated($eCashflowSettled);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -130.0, $memo);

		$this->assertTrue(\bank\CashflowLib::getSimilar(\bank\CashflowLib::getById($eCashflow['id']), $this->getFinancialYear())->empty(), 'un règlement 401 seul ne se rejoue pas');

		$eCashflowCharge = $this->createBankCashflow(\bank\Cashflow::DEBIT, -110.0, $memo, '2026-08-06');
		$this->linkCashflow($eCashflowCharge, $this->createGroup(110.0, 'Charge', '2026-08-06', [
			[self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
		], $eThirdParty));
		$this->setAllocated($eCashflowCharge);

		$this->assertEquals([$eCashflowCharge['id']], \bank\CashflowLib::getSimilar(\bank\CashflowLib::getById($eCashflow['id']), $this->getFinancialYear())->getIds(), 'une charge se rejoue');

	}

	/**
	 * En trésorerie, « Repartir de » rejoue aussi un règlement au 401 seul, que l'engagement écarte (décidé le
	 * 2026-11-09).
	 */
	public function testCashReplaysSupplierSettlement(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$memo = 'PRLV REGLEMENT '.uniqid();
		$eThirdParty = $this->createThirdPartyByName('Fournisseur en trésorerie '.uniqid());

		$eCashflowSettled = $this->createBankCashflow(\bank\Cashflow::DEBIT, -120.0, $memo, '2026-09-06');
		$this->linkCashflow($eCashflowSettled, $this->createGroup(120.0, 'Règlement', '2026-09-06', [
			[self::SUPPLIER, \journal\Operation::DEBIT],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
		], $eThirdParty));
		$this->setAllocated($eCashflowSettled);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -130.0, $memo);

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH, TRUE);
		$this->assertEquals([$eCashflowSettled['id']], \bank\CashflowLib::getSimilar(\bank\CashflowLib::getById($eCashflow['id']), $this->getFinancialYear())->getIds(), 'en trésorerie, le règlement se rejoue');

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL, TRUE);
		$this->assertTrue(\bank\CashflowLib::getSimilar(\bank\CashflowLib::getById($eCashflow['id']), $this->getFinancialYear())->empty(), 'à l\'engagement, il ne se rejoue pas');

	}

	/**
	 * Un groupe d'écritures avec le compte de chaque ligne, que « Repartir de » et le règlement d'une facture
	 * relisent. Par le modèle, comme le groupe : seul manque au décor le numéro de compte, que la saisie poserait.
	 */
	private function createGroup(float $amount, string $description, string $date, array $lines, \thirdParty\ThirdParty $eThirdParty): string {

		$hash = $this->createOperationGroup($amount, $description, $date, $lines, $eThirdParty);

		foreach($lines as [$class]) {
			\journal\Operation::model()
				->whereHash($hash)
				->whereAccountLabel(\account\AccountLabelLib::pad($class))
				->update(['accountNumber' => $class]);
		}

		return $hash;

	}

	private function requireDecor(): bool {

		return (
			$this->requireAllocationDecor(-1.0, self::ACCOUNT_PURCHASE) and
			$this->requireAccount(self::SUPPLIER) and
			$this->assertDecorPresent($this->getMethod()->notEmpty(), 'un moyen de paiement pour l\'attribution')
		);

	}

	/**
	 * Le régime de l'exercice du décor, pour la durée de la transaction. Sans build() : l'écran de l'exercice refuserait
	 * de changer la tenue d'un exercice qui porte des écritures, et le décor passe d'un régime à l'autre.
	 */
	private function setRegime(string $accountingMode, string $accountingType, bool $hasVat): void {

		$eFinancialYear = $this->getFinancialYear();

		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => $accountingType,
		]);

		$eFinancialYear['accountingMode'] = $accountingMode;
		$eFinancialYear['accountingType'] = $accountingType;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->setStructureHasVat($hasVat);

	}

	/**
	 * Une facture lue du tiers, rattachée à une opération bancaire de son montant que la banque suggère au tiers. Un
	 * montant par cas, pour qu'aucune facture ouverte d'un cas précédent ne s'y reconnaisse.
	 *
	 * @return array{Proof, \bank\Cashflow, \thirdParty\ThirdParty}
	 */
	private function createAttached(bool $hasVat, ?\Closure $beforeAttach = NULL, float $cashflowDelta = 0.0, string $cashflowType = \bank\Cashflow::DEBIT, bool $withMethod = TRUE, bool $severalProofs = FALSE, string $cashflowDate = '', bool $vatMismatch = FALSE, bool $creditNote = FALSE, bool $ownAccount = FALSE, bool $withInvoicing = FALSE): array {

		$amount = round(300 + mt_rand(1, 99999) / 100, 2);
		$number = 'FR-'.mt_rand(1000, 9999);

		$eThirdParty = $ownAccount
			? $this->createThirdPartyOwn('Fournisseur rapproché '.uniqid())
			: $this->createThirdPartyByName('Fournisseur rapproché '.uniqid());

		if($beforeAttach !== NULL) {
			$beforeAttach($eThirdParty, $amount, $number);
		}

		// Un avoir se lit en négatif, et se rembourse par une entrée d'argent
		$sign = $creditNote ? -1 : 1;

		if($creditNote) {
			$cashflowType = \bank\Cashflow::CREDIT;
		}

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = $creditNote ? Proof::CREDIT_NOTE : Proof::INVOICE;
		$eProof['direction'] = Proof::IN;
		$eProof['number'] = $number;
		$eProof['date'] = \Clock::date();
		$eProof['amount'] = $sign * $amount;
		$eProof['vatByRate'] = $hasVat ? [['rate' => 20, 'base' => $sign * round($amount / 1.2, 2), 'amount' => $sign * (round($amount - round($amount / 1.2, 2), 2) + ($vatMismatch ? 5.0 : 0.0))]] : [];
		$eProof['currency'] = 'EUR';
		$eProof['thirdParty'] = $eThirdParty;

		// Sans build() : ce que la lecture écrit (ReadLib::write()), qui n'est pas l'objet de ces cas
		ProofLib::update($eProof, ['reading', 'nature', 'direction', 'number', 'date', 'amount', 'vatByRate', 'currency', 'thirdParty']);

		// Sans build(), à part : l'appariement que la lecture vient de recalculer (`MatchLib::prepare()`) n'aurait rien trouvé
		if($withInvoicing) {
			$eProof['invoicing'] = $this->createInvoicingReceived(\journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE), $amount);
			ProofLib::update($eProof, ['invoicing']);
		}

		$amountCashflow = round($amount + $cashflowDelta, 2);
		$eCashflow = $this->createBankCashflow($cashflowType, ($cashflowType === \bank\Cashflow::DEBIT) ? -$amountCashflow : $amountCashflow, 'PRLV '.$eThirdParty['name'], $cashflowDate);

		// Par le modèle : le tiers et le moyen de paiement suggérés viennent de l'import du relevé, que le décor ne joue pas
		\bank\Cashflow::model()->update($eCashflow, [
			'suggestedThirdParty' => $eThirdParty,
			'suggestedMethod' => $withMethod ? $this->getMethod() : new \payment\Method(),
		]);

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le justificatif se rapproche de l\'opération');

		if($severalProofs) {
			$this->assertTrue($this->attachCashflow($this->depositOk(), $eCashflow)->ok(), 'contrôle du décor : un second justificatif sur l\'opération');
		}

		return [$eProof, \bank\CashflowLib::getById($eCashflow['id']), $eThirdParty];

	}

	/**
	 * La facture au journal des achats, charge contre le 401 du tiers, ou son à-nouveau au crédit du tiers. Avec un
	 * justificatif, comme la saisie depuis sa fiche, qui le rattache au groupe.
	 */
	private function createInvoice(\thirdParty\ThirdParty $eThirdParty, float $amount, Proof $eProof = new Proof(), bool $opening = FALSE, string $date = '2026-10-01', ?string $document = NULL, ?string $accountLabel = NULL): string {

		$hash = $this->createGroup($amount, 'Facture', $date, [
			[self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT],
			[self::SUPPLIER, \journal\Operation::CREDIT],
		], $eThirdParty);

		// Par le modèle, comme le groupe : la pièce, le sous-compte et le report d'ouverture que la saisie ou l'ouverture poseraient
		if($opening) {
			\journal\Operation::model()->whereHash($hash)->update(['isOpening' => TRUE]);
		}

		if($document !== NULL) {
			\journal\Operation::model()->whereHash($hash)->update(['document' => $document]);
		}

		if($accountLabel !== NULL) {
			\journal\Operation::model()->whereHash($hash)->whereType(\journal\Operation::CREDIT)->update(['accountLabel' => $accountLabel]);
		}

		if($eProof->notEmpty()) {
			$this->assertTrue($this->attachOperation($eProof, $hash)->ok(), 'contrôle du décor : la facture porte le justificatif');
		}

		return $hash;

	}

	private function isWritable(Proof $eProof): bool {
		return WritingLib::isWritable($this->getStructureFull(), WritingLib::getProof($eProof['id']), $this->getFinancialYear());
	}

	/** Le panneau d'attribution tel que la page le prépare : le justificatif repris et les lignes préremplies. */
	private function getAllocate(\bank\Cashflow $eCashflow, ?string $origin = NULL): array {

		$input = ['id' => (string)$eCashflow['id']];

		if($origin !== NULL) {
			$input['origin'] = $origin;
		}

		$action = $this->runPage('allocate', 'GET', $input, 'bank/cashflow');

		if(($action instanceof \ViewAction) === FALSE) {
			return ['fill' => get_class($action), 'refusal' => NULL, 'isWritable' => NULL, 'lines' => [], 'suggested' => FALSE];
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$lines = [];

		foreach($data->cPatternOperation as $eOperation) {
			$lines[] = [$eOperation['accountLabel'] ?? NULL, $eOperation['type'], $eOperation['amount'], $eOperation['vatRate']];
		}

		return [
			'fill' => $data->proofWriting['fill'] ?? NULL,
			'refusal' => $data->proofWriting['refusal'] ?? NULL,
			'isWritable' => $data->proofWriting['isWritable'] ?? NULL,
			'lines' => $lines,
			'suggested' => $data->ePatternSuggested->notEmpty(),
		];

	}

	/** Le règlement au 401 du tiers posté au panneau : les refus, vide quand il passe. */
	private function allocateSupplier(\bank\Cashflow $eCashflow, \thirdParty\ThirdParty $eThirdParty): array {

		$amount = abs($eCashflow['amount']);

		$action = $this->runPage('doAllocate', 'POST', [
			'id' => (string)$eCashflow['id'],
			'financialYear' => (string)$this->getFinancialYear()['id'],
			'journalCode' => (string)$this->getJournalCode(-$amount)['id'],
			'paymentMethod' => (string)$this->getMethod()['id'],
			'paymentDate' => $eCashflow['date'],
			'accountNumber' => [0 => self::SUPPLIER],
			'accountLabel' => [0 => \account\AccountLabelLib::pad(self::SUPPLIER)],
			'thirdParty' => [0 => (string)$eThirdParty['id']],
			'date' => [0 => $eCashflow['date']],
			'description' => [0 => 'Règlement'],
			'document' => [0 => ''],
			'type' => [0 => \journal\Operation::DEBIT],
			'amount' => [0 => (string)$amount],
			'vatRate' => [0 => '0'],
			'vatValue' => [0 => '0'],
		], 'bank/cashflow');

		return $this->getFails($action);

	}

	/**
	 * La grille que poste la saisie depuis la fiche du justificatif : la charge au 601 contre `$accountPayer`, au
	 * tiers du justificatif, ou la charge seule quand l'opération la paie en trésorerie.
	 */
	private function getJournalInput(Proof $eProof, \thirdParty\ThirdParty $eThirdParty, ?string $accountPayer, string $paidBy, float $amountDelta, bool $credit = FALSE): array {

		$eProofRead = WritingLib::getProof($eProof['id']);
		$amount = (string)abs($eProofRead['amount']);
		$date = $eProofRead['date'];

		$input = [
			'proof' => (string)$eProof['id'],
			'paidBy' => $paidBy,
			'financialYear' => (string)$this->getFinancialYear()['id'],
			'journalCode' => (string)$this->getJournalCode(-1.0)['id'],
			'date' => [0 => $date],
			'accountNumber' => [0 => self::ACCOUNT_PURCHASE],
			'accountLabel' => [0 => \account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE)],
			'description' => [0 => 'Facture'],
			'document' => [0 => ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => $credit ? \journal\Operation::CREDIT : \journal\Operation::DEBIT],
			'amount' => [0 => $amount],
			'vatRate' => [0 => '0'],
			'vatValue' => [0 => '0'],
		];

		if($accountPayer !== NULL) {

			$amountPayer = (string)round((float)$amount + $amountDelta, 2);

			$input['date'][1] = $date;
			$input['accountNumber'][1] = $accountPayer;
			$input['accountLabel'][1] = ($accountPayer === self::SUPPLIER) ? $eThirdParty->getSupplierAccountLabel() : \account\AccountLabelLib::pad($accountPayer);
			$input['description'][1] = 'Facture';
			$input['document'][1] = '';
			$input['thirdParty'][1] = (string)$eThirdParty['id'];
			$input['type'][1] = $credit ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;
			$input['amount'][0] = $amountPayer;
			$input['amount'][1] = $amountPayer;
			$input['vatRate'][1] = '0';
			$input['vatValue'][1] = '0';

		}

		return $input;

	}

	/** La saisie depuis la fiche, par l'action de la page, quand elle doit passer : les refus, vide quand elle passe. */
	private function createJournal(Proof $eProof, \thirdParty\ThirdParty $eThirdParty, ?string $accountPayer, string $paidBy = self::SUPPLIER, bool $credit = FALSE): array {

		return $this->getFails($this->runPage('doCreate', 'POST', $this->getJournalInput($eProof, $eThirdParty, $accountPayer, $paidBy, 0.0, $credit)));

	}

	/**
	 * Les refus de la saisie depuis la fiche, par checkJournal(), qui la juge avant d'écrire. Pas par l'action :
	 * son refus annule la transaction entière (`Module::rollBack()`, sans savepoint), celle du test comprise.
	 */
	private function checkJournal(Proof $eProof, \thirdParty\ThirdParty $eThirdParty, ?string $accountPayer, string $paidBy = self::SUPPLIER, float $amountDelta = 0.0): array {

		$input = $this->getJournalInput($eProof, $eThirdParty, $accountPayer, $paidBy, $amountDelta);

		$eStructure = $this->getStructureFull();
		$eStructure['eFinancialYear'] = $this->getFinancialYear();

		$fw = new \FailWatch();

		// La transaction du test tient lieu de celle de doCreate, où checkJournal() pose ses verrous
		WritingLib::checkJournal($eStructure, $eProof['id'], $paidBy, $input);

		return $this->getFailNames($fw);

	}

	/** Le refus du règlement au 401 du tiers, jugé par checkSupplierDebt() sur la ligne que le panneau écrirait. */
	private function checkSupplierDebt(\bank\Cashflow $eCashflow, \thirdParty\ThirdParty $eThirdParty, float $amountDelta = 0.0): array {

		$fw = new \FailWatch();

		\bank\CashflowLib::checkSupplierDebt($this->getFinancialYear(), new \Collection([new \journal\Operation([
			'hash' => 'test'.uniqid(),
			'accountLabel' => \account\AccountLabelLib::pad(self::SUPPLIER),
			'thirdParty' => $eThirdParty,
			'type' => \journal\Operation::DEBIT,
			'amount' => round(abs($eCashflow['amount']) + $amountDelta, 2),
		])]));

		return $this->getFailNames($fw);

	}

	/** Les noms des refus d'une action, sans leur package ; vide pour une action qui passe. */
	private function getFails(\Action $action): array {

		if(($action instanceof \FailAction) === FALSE) {
			return [];
		}

		return $this->getFailNames(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action));

	}

	private function getFailNames(\FailWatch $fw): array {

		return array_values(array_unique(array_map(fn(array $fail) => preg_replace('/^.*\\\\/', '', $fail[1]), $fw->get())));

	}

	private function setAllocated(\bank\Cashflow $eCashflow): void {

		// Sans CashflowLib : l'attribution écrirait ses propres écritures, et seul compte ici le statut que lisent
		// « Repartir de », la saisie depuis la fiche et le détachement
		\bank\Cashflow::model()->update($eCashflow, ['status' => \bank\Cashflow::ALLOCATED]);

	}

}
?>
