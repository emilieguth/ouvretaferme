<?php
namespace bank;

/**
 * Une facture électronique reçue rapprochée d'une opération bancaire déjà écrite à la main
 * (`ReconciliationLib::createForAccounted()`).
 *
 * La facture est réglée par prélèvement, et le prélèvement est déjà passé en comptabilité par une
 * écriture saisie : la facture doit le justifier sans que l'écriture change. Le geste laisse l'état
 * que laisse l'import des achats : un rapprochement et un règlement qui portent l'empreinte du jeu
 * d'écritures existant.
 *
 * Les factures du décor sont hors des statuts de `acceptPaymentSent()` (`createInvoicing()`) :
 * aucune déclaration ne part vers la plateforme.
 *
 * Lancement : dev/test package=bank file=ReconciliationAccounted
 */
class ReconciliationAccountedTest extends ReconciliationFixtureTest {

	public function setUp(): void {

		parent::setUp();

		\structure\FeatureLib::updateFeature($this->eStructure, 'hasPdp', TRUE);
		\structure\FeatureLib::forgetAll();

		// Le geste ne s'ouvre qu'en trésorerie : l'engagement écrit la facture par ses propres écritures
		$this->requalifyAsCash();

	}

	public function tearDown(): void {

		parent::tearDown();

		\structure\FeatureLib::forgetAll();

	}

	private function requireDecor(): bool {

		return (
			$this->requireAllocationDecor(-1 * self::AMOUNT) and
			$this->requirePartner()
		);

	}

	private function reconciliate(Cashflow $eCashflow, \invoicing\Invoicing $eInvoicing): \FailWatch {

		$fw = new \FailWatch();

		ReconciliationLib::createForAccounted(new Reconciliation([
			'cashflow' => $eCashflow,
			'invoicing' => $eInvoicing,
			'paymentMethod' => $this->getMethod(),
		]));

		return $fw;

	}

	private function isJustified(Cashflow $eCashflow): bool {

		return Cashflow::model()
			->whereId($eCashflow)
			->where(\proof\CashflowLib::getJustifiedSql('m1.id', 's'))
			->exists();

	}

	/** L'opération relue et complétée comme la page des opérations bancaires la complète. */
	private function hasInvoicingAccounted(Cashflow $eCashflow): bool {

		$cCashflow = new \Collection([$eCashflow['id'] => CashflowLib::getById($eCashflow['id'])]);

		ReconciliationLib::attachInvoicingAccounted($cCashflow);

		return $cCashflow->first()['hasInvoicingAccounted'];

	}

	private function getOperationIds(string $hash): array {

		return \journal\Operation::model()
			->select(['id'])
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->getIds();

	}

	public function testReusedPaymentJustifiesAllocatedCashflow(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
		$ePayment = $this->createPayment($eInvoicing);
		$eCashflow = $this->createAllocatedCashflow(-1 * self::AMOUNT);

		$hash = $this->getAllocationHash($eCashflow);
		$operationIds = $this->getOperationIds($hash);

		$this->assertFalse($eCashflow->acceptReconciliate(), 'une opération déjà écrite ne se rapproche pas par le panneau ordinaire');
		$this->assertTrue($eCashflow->acceptReconciliateAccounted(), 'elle reçoit une facture électronique');
		$this->assertFalse($this->isJustified($eCashflow), 'avant le geste, l\'opération est à justifier');
		$this->assertTrue(ReconciliationLib::getInvoicingsForAccounted($eCashflow)->offsetExists($eInvoicing['id']), 'la facture est proposée depuis l\'opération');
		$this->assertTrue($this->hasInvoicingAccounted($eCashflow), 'la roue de l\'opération porte le geste');

		$fw = $this->reconciliate($eCashflow, $eInvoicing);

		$this->assertTrue($fw->ok(), 'le geste passe');

		$eReconciliation = Reconciliation::model()
			->select(Reconciliation::getSelection())
			->whereCashflow($eCashflow)
			->get();

		$this->assertEquals(Reconciliation::INVOICING, $eReconciliation['source'], 'le rapprochement porte la facture');
		$this->assertEquals($hash, $eReconciliation['accountingHash'], 'le rapprochement porte l\'empreinte du jeu existant');
		$this->assertEquals($ePayment['id'], $eReconciliation['payment']['id'], 'le règlement de la facture est réemployé');

		$ePaymentAfter = \payment\Payment::model()
			->select(['cashflow', 'accountingHash', 'closed'])
			->whereId($ePayment['id'])
			->get();

		$this->assertEquals($eCashflow['id'], $ePaymentAfter['cashflow']['id'], 'le règlement est rattaché à l\'opération');
		$this->assertEquals($hash, $ePaymentAfter['accountingHash'], 'le règlement porte l\'empreinte du jeu existant');
		$this->assertTrue($ePaymentAfter['closed'], 'le règlement est clos, comme à l\'import');

		$eCashflowAfter = CashflowLib::getById($eCashflow['id']);

		$this->assertEquals(Cashflow::TOTAL, $eCashflowAfter['reconciliationStatus'], 'l\'opération est rapprochée en entier, sans compter deux fois son écriture');
		$this->assertEquals(Cashflow::ALLOCATED, $eCashflowAfter['status'], 'l\'opération reste allouée');
		$this->assertEquals($operationIds, $this->getOperationIds($hash), 'l\'écriture saisie reste telle quelle');
		$this->assertTrue($this->isJustified($eCashflow), 'la facture justifie l\'opération');

		$this->assertFalse($eCashflowAfter->acceptReconciliateAccounted(), 'une opération rapprochée ne reçoit plus de facture');
		$this->assertFalse($eReconciliation->acceptDelete(), 'le rapprochement se tient comme un rapprochement importé');

	}

	public function testPaymentIsCreatedWhenInvoicingHasNone(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
		$eCashflow = $this->createAllocatedCashflow(-1 * self::AMOUNT);
		$hash = $this->getAllocationHash($eCashflow);

		$fw = $this->reconciliate($eCashflow, $eInvoicing);

		$this->assertTrue($fw->ok(), 'le geste passe sur ce qui reste à payer');

		$cPayment = \payment\Payment::model()
			->select(['amountIncludingVat', 'accountingHash', 'cashflow'])
			->whereStructure($this->eStructure)
			->whereInvoicing($eInvoicing)
			->getCollection();

		$this->assertEquals(1, $cPayment->count(), 'un règlement est créé');
		$this->assertEquals(self::AMOUNT, $cPayment->first()['amountIncludingVat'], 'au signe de la facture');
		$this->assertEquals($hash, $cPayment->first()['accountingHash'], 'et à l\'empreinte du jeu existant');
		$this->assertEquals(Cashflow::TOTAL, CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], 'l\'opération est rapprochée en entier');

	}

	public function testNoCandidateHidesGesture(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCashflow = $this->createAllocatedCashflow(-1 * self::AMOUNT);

		$this->assertTrue($eCashflow->acceptReconciliateAccounted(), 'l\'opération pourrait recevoir une facture');
		$this->assertTrue(ReconciliationLib::getInvoicingsForAccounted($eCashflow)->empty(), 'aucune facture ne lui est proposée');
		$this->assertFalse($this->hasInvoicingAccounted($eCashflow), 'la roue ne porte pas le geste, qui ouvrirait un panneau vide');

	}

	/** Le drapeau se pose ligne par ligne : sur une même page, une facture n'ouvre le geste qu'aux opérations de son montant et de son sens. */
	public function testGestureFollowsEachCashflow(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);

		$eCashflowMatching = $this->createAllocatedCashflow(-1 * self::AMOUNT);
		$eCashflowOtherAmount = $this->createAllocatedCashflow(-1 * (self::AMOUNT + 1));
		$eCashflowOtherFlow = $this->createAllocatedCashflow(self::AMOUNT);

		$cCashflow = new \Collection();

		foreach([$eCashflowMatching, $eCashflowOtherAmount, $eCashflowOtherFlow] as $eCashflow) {
			$cCashflow[$eCashflow['id']] = CashflowLib::getById($eCashflow['id']);
		}

		ReconciliationLib::attachInvoicingAccounted($cCashflow);

		$this->assertTrue($cCashflow[$eCashflowMatching['id']]['hasInvoicingAccounted'], 'l\'opération du montant de la facture porte le geste');
		$this->assertFalse($cCashflow[$eCashflowOtherAmount['id']]['hasInvoicingAccounted'], 'l\'opération d\'un autre montant ne le porte pas');

		$this->assertTrue($cCashflow[$eCashflowOtherFlow['id']]->acceptReconciliateAccounted(), 'le crédit pourrait recevoir une facture');
		$this->assertFalse($cCashflow[$eCashflowOtherFlow['id']]['hasInvoicingAccounted'], 'un crédit du même montant ne reçoit pas une facture d\'achat');

	}

	public function testDifferentAmountIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT + 1);
		$eCashflow = $this->createAllocatedCashflow(-1 * self::AMOUNT);

		$this->assertFalse(ReconciliationLib::getInvoicingsForAccounted($eCashflow)->offsetExists($eInvoicing['id']), 'une facture d\'un autre montant n\'est pas proposée');
		$this->assertFalse($this->hasInvoicingAccounted($eCashflow), 'la roue ne porte pas le geste pour une facture d\'un autre montant');

		$fw = $this->reconciliate($eCashflow, $eInvoicing);

		$this->assertTrue($fw->has('Reconciliation::amount.accounted'), 'le geste refuse un autre montant');
		$this->assertFalse(Reconciliation::model()->whereCashflow($eCashflow)->exists(), 'rien n\'est écrit');

	}

	public function testOverpaidInvoicingIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
		$this->createPayment($eInvoicing);
		$eCashflow = $this->createAllocatedCashflow(-1 * self::AMOUNT);

		// Un trop-perçu que la plateforme a transmis : build() n'a rien à valider sur un montant payé
		// qui n'est jamais saisi, et c'est l'état que le geste doit refuser
		\invoicing\Invoicing::model()->update($eInvoicing, ['paymentAmount' => 2 * self::AMOUNT]);

		$this->assertFalse(ReconciliationLib::getInvoicingsForAccounted($eCashflow)->offsetExists($eInvoicing['id']), 'une facture trop payée n\'est pas proposée');

		$fw = $this->reconciliate($eCashflow, $eInvoicing);

		$this->assertTrue($fw->has('Reconciliation::invoicing.accounted'), 'le geste refuse une facture trop payée');
		$this->assertFalse(Reconciliation::model()->whereCashflow($eCashflow)->exists(), 'rien n\'est écrit');

	}

	public function testReconciliatedInvoicingIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
		$eCashflowFirst = $this->createAllocatedCashflow(-1 * self::AMOUNT);
		$eCashflowSecond = $this->createAllocatedCashflow(-1 * self::AMOUNT);

		$this->assertTrue($this->reconciliate($eCashflowFirst, $eInvoicing)->ok(), 'le premier geste passe');

		// Le premier geste solde la facture, et le filtre de montant l'écarterait à lui seul : remise à son
		// reste d'origine, elle n'est plus écartée que par son rapprochement. build() n'a rien à valider sur
		// un montant payé que la plateforme transmet et que personne ne saisit
		\invoicing\Invoicing::model()->update($eInvoicing, ['paymentAmount' => 0]);

		$this->assertFalse(ReconciliationLib::getInvoicingsForAccounted($eCashflowSecond)->offsetExists($eInvoicing['id']), 'une facture rapprochée n\'est plus proposée');

		$fw = $this->reconciliate($eCashflowSecond, $eInvoicing);

		$this->assertTrue($fw->has('Reconciliation::invoicing.accounted'), 'une facture déjà rapprochée est refusée');
		$this->assertFalse(Reconciliation::model()->whereCashflow($eCashflowSecond)->exists(), 'rien n\'est écrit sur la seconde opération');

	}

	public function testWaitingCashflowIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'Prélèvement du décor bancaire');

		$this->assertFalse($eCashflow->acceptReconciliateAccounted(), 'une opération en attente passe par le panneau ordinaire');

	}

	public function testLockedEntryIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCashflow = $this->createAllocatedCashflow(-1 * self::AMOUNT);

		// La numérotation d'une écriture passe par la clôture d'une période : le décor pose seulement le
		// numéro, que `Operation::acceptWrite()` lit, plutôt que de clore un exercice dans la transaction
		\journal\Operation::model()
			->whereHash($this->getAllocationHash($eCashflow))
			->update(['number' => 1]);

		$this->assertFalse(CashflowLib::getById($eCashflow['id'])->acceptReconciliateAccounted(), 'une écriture numérotée ne reçoit plus de facture');

	}

	public function testImportedEntryIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCashflow = $this->createAllocatedCashflow(-1 * self::AMOUNT);
		$hash = $this->getAllocationHash($eCashflow);
		$hashImported = substr($hash, 0, -1).\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING;

		// Le décor rebaptise le jeu saisi en jeu importé : seule sa lettre finale compte ici, et l'import
		// qui l'aurait écrit apporterait sa propre pièce, ce que le cas veut justement écarter
		\journal\Operation::model()->whereHash($hash)->update(['hash' => $hashImported]);
		\journal\OperationCashflow::model()->whereHash($hash)->update(['hash' => $hashImported]);

		$this->assertFalse(CashflowLib::getById($eCashflow['id'])->acceptReconciliateAccounted(), 'un jeu importé ne reçoit pas de facture');

	}

	public function testEntryAlreadyCarriedByPaymentIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
		$eCashflow = $this->createAllocatedCashflow(-1 * self::AMOUNT);

		// Un règlement d'une autre facture déjà rattaché à ce jeu : l'empreinte se pose d'ordinaire par
		// l'import (`PaymentAccountingLib::setImported()`), que le décor ne rejoue pas
		$ePaymentOther = $this->createPayment($this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT));
		\payment\Payment::model()->update($ePaymentOther, ['accountingHash' => $this->getAllocationHash($eCashflow)]);

		$fw = $this->reconciliate($eCashflow, $eInvoicing);

		$this->assertTrue($fw->has('Reconciliation::cashflow.accounted'), 'un jeu qu\'un règlement porte déjà refuse la facture');
		$this->assertFalse(Reconciliation::model()->whereCashflow($eCashflow)->exists(), 'rien n\'est écrit');

	}

	public function testAccrualEntryIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCashflow = $this->createAllocatedCashflow(-1 * self::AMOUNT);

		if($this->assertTrue($this->eStructure->acceptAccrual(), 'la structure '.static::STRUCTURE.' accepte l\'engagement') === FALSE) {
			return;
		}

		// L'exercice du décor est requalifié en trésorerie : seul l'élément chargé passe à l'engagement, ce que
		// `acceptCashflowLinkEdit()` lit, sans toucher l'exercice partagé par les autres cas
		foreach($eCashflow['cOperationCashflow'] as $eOperationCashflow) {
			$eOperationCashflow['operation']['financialYear']['accountingType'] = \financialYear\FinancialYear::ACCRUAL;
		}

		$this->assertFalse($eCashflow->acceptReconciliateAccounted(), 'une écriture à l\'engagement ne reçoit pas de facture');

	}

	public function testSupplierDebtInGroupIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
		$eCashflow = $this->createAllocatedCashflow(-1 * self::AMOUNT);
		$hash = $this->getAllocationHash($eCashflow);

		[$eOperationCharge] = $this->splitAllocation(\journal\Operation::model()
			->select(['id', 'accountLabel'])
			->whereHash($hash)
			->getCollection());

		// Le décor pose une ligne de dette fournisseur que l'opération ne voit pas : la saisie la
		// rattacherait à l'opération, et c'est la relecture du jeu entier dans la transaction qu'on éprouve
		\journal\OperationCashflow::model()
			->whereOperation($eOperationCharge)
			->delete();

		\journal\Operation::model()->update($eOperationCharge, [
			'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS),
		]);

		$fw = $this->reconciliate(CashflowLib::getById($eCashflow['id']), $eInvoicing);

		$this->assertTrue($fw->has('Reconciliation::cashflow.accounted'), 'un jeu qui porte une dette fournisseur est refusé');
		$this->assertFalse(Reconciliation::model()->whereCashflow($eCashflow)->exists(), 'rien n\'est écrit');

	}

}
?>
