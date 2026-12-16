<?php
namespace bank;

/**
 * Écart de règlement soldé automatiquement : ce que l'écran annonce, ce que l'export écrit, et
 * l'équilibre de la pièce qui en sort, en tenue de trésorerie.
 *
 * Cas d'origine, le 13/09/2026 : la facture FA-2026-353 (37,80 €) est réglée par un virement de
 * 37,40 €. L'opération bancaire est entièrement rapprochée, donc getReconciliationMissing() vaut 0
 * et l'écran n'annonçait rien. En le corrigeant, trois défauts de l'export sont apparus :
 * - un sous-paiement sortait une pièce déséquilibrée : produits proratisés au règlement (37,40),
 *   plus 0,40 € en 658 ;
 * - un achat, dont le règlement est positif face à un débit, comparait 52 € à -52 € et logeait le
 *   double du montant en écart, dans le mauvais sens ;
 * - les règlements d'une vente étaient chargés par la colonne `invoice`, donc la garde « un seul
 *   règlement » ne voyait jamais rien.
 *
 * Les deux écrans et l'export lisent Payment::getAccountingGap(). Ce test vérifie, sur une facture
 * de vente et une facture électronique reçue posées par le décor bancaire aux montants du cas, dans
 * la transaction de la méthode :
 * - le signe et le compte de l'écart pour chaque sens d'écart (facture, banque) ;
 * - en comptabilité complète, une pièce équilibrée ;
 * - au livre des recettes, qui n'écrit pas la contrepartie bancaire, un net égal au mouvement ;
 * - plusieurs factures sur une même opération, ou plusieurs règlements sur une même facture,
 *   coupent la gestion automatique.
 *
 * L'assujettissement ne change rien à ce chemin : la TVA vient de la ventilation portée par la
 * facture, pas de la configuration. Il est parcouru quand même, pour qu'une dépendance future se voie.
 *
 * Le test empruntait jusqu'ici la facture FA-2026-353, son règlement, son mouvement et une facture
 * électronique réelle de la production, dont il réécrivait les montants : un rechargement de la base
 * les emportait.
 *
 * Lancement : dev/test package=bank file=AccountingGap
 */
class AccountingGapTest extends BankFixtureTest {

	/** La facture de vente du cas d'origine : 37,80 € réglés 37,40 €. */
	private const SALE_INVOICED = 37.80;
	private const SALE_PAID = 37.40;

	/** La facture électronique reçue du cas d'origine : 52,18 €. */
	private const PURCHASE_INVOICED = 52.18;

	public function init(): void {

		parent::init();

		// Les décors et l'export lisent la structure connectée, dont la base de test ne charge que id et version
		$eStructureFull = \structure\StructureLib::getById(static::STRUCTURE);

		\structure\Structure::setConnected($eStructureFull);
		$this->eStructure = $eStructureFull;

	}

	public function setUp(): void {

		parent::setUp();

		// L'écart s'éprouve tel que l'export de trésorerie l'écrit : l'engagement passe par la TVA en
		// attente, un autre chemin que ce fichier ne décrit pas.
		$this->requalifyAsCash();

	}

	public function testBankScreenSeesInvoiceGap(): void {

		$eCashflow = $this->getCashflow();

		if($eCashflow === NULL) {
			return;
		}

		$this->assertEquals(0.0, $eCashflow->getReconciliationMissing(), 'opération entièrement rapprochée : la banque seule ne voit aucun écart');
		$this->assertEquals(0.4, $eCashflow['accountingGap'], 'l\'écart de la facture est annoncé sur l\'opération bancaire');

	}

	public function testSaleGaps(): void {

		if($this->requireExportDecor() === FALSE) {
			return;
		}

		// [règlement, mouvement bancaire, écart attendu, compte attendu]
		$cases = [
			'client qui paie moins' => [37.40, 37.40, 0.40, \account\AccountSetting::CHARGES_OTHER_CLASS],
			'client qui paie plus' => [38.00, 38.00, -0.20, \account\AccountSetting::PRODUCT_OTHER_CLASS],
			'banque qui reçoit plus que le règlement' => [37.80, 38.00, -0.20, \account\AccountSetting::PRODUCT_OTHER_CLASS],
			'banque qui reçoit moins que le règlement' => [37.80, 37.75, 0.05, \account\AccountSetting::CHARGES_OTHER_CLASS],
		];

		foreach($cases as $case => $values) {
			$this->eachRegime(fn(string $accountingMode, bool $hasVat) => $this->playSale($case, $accountingMode, $hasVat, ...$values));
		}

	}

	public function testPurchaseGaps(): void {

		if($this->requireExportDecor() === FALSE or $this->requirePartner() === FALSE) {
			return;
		}

		$cases = [
			'paiement d\'un montant inférieur à la facture' => [52.00, -52.00, -0.18, \account\AccountSetting::PRODUCT_OTHER_CLASS],
			'banque qui débite plus que le règlement' => [52.18, -52.50, 0.32, \account\AccountSetting::CHARGES_OTHER_CLASS],
			'banque qui débite moins que le règlement' => [52.18, -52.10, -0.08, \account\AccountSetting::PRODUCT_OTHER_CLASS],
		];

		foreach($cases as $case => $values) {
			$this->eachRegime(fn(string $accountingMode, bool $hasVat) => $this->playPurchase($case, $accountingMode, $hasVat, ...$values));
		}

	}

	public function testSeveralInvoicesOnCashflowStopAutomaticGap(): void {

		$eCashflow = $this->getCashflow();

		if($eCashflow === NULL) {
			return;
		}

		$ePayment = $eCashflow['cReconciliation']->first()['payment'];

		$eCashflow['cReconciliation'][] = new Reconciliation(['amount' => 0.0, 'accountingHash' => NULL, 'payment' => new \payment\Payment(), 'source' => Reconciliation::INVOICE]);

		// L'export lit le règlement, l'écran bancaire passe par le Lib qui écarte l'opération avant
		$this->assertEquals(0.0, $ePayment->getAccountingGap(), 'deux rapprochements sur l\'opération : l\'export ne gère pas l\'écart');

		CashflowLib::attachAccountingGap(new \Collection([$eCashflow]));

		$this->assertEquals(0.0, $eCashflow['accountingGap'], 'deux rapprochements sur l\'opération : l\'écran n\'annonce aucun écart géré automatiquement');

	}

	public function testSeveralPaymentsOnInvoiceStopAutomaticGap(): void {

		$eCashflow = $this->getCashflow();

		if($eCashflow === NULL) {
			return;
		}

		$ePayment = $eCashflow['cReconciliation']->first()['payment'];
		$ePayment->getElement()['cPayment'][] = new \payment\Payment();

		$this->assertEquals(0.0, $ePayment->getAccountingGap(), 'deux règlements sur la facture : aucun écart géré automatiquement');

	}

	public function testSalePaymentsAreLoadedBySale(): void {

		if($this->requireExportDecor() === FALSE) {
			return;
		}

		$eReconciliation = $this->createSaleReconciled(19.90);
		$ePayment = $eReconciliation['payment'];

		$this->prepareStructure();

		$ePaymentLoaded = \preaccounting\ResumeLib::getPayments($this->eStructure, 'sale', $ePayment['paidAt'], $ePayment['paidAt'], \invoicing\Invoicing::OUT)
			->find(fn($e) => $e->is($ePayment), limit: 1, default: new \payment\Payment());

		$this->assertTrue($ePaymentLoaded->notEmpty(), 'règlement #'.$ePayment['id'].' relu par la précomptabilité');
		$this->assertTrue($ePaymentLoaded['sale']['cPayment']->offsetExists($ePayment['id']), 'la vente #'.$eReconciliation['sale']['id'].' porte ses propres règlements');

	}

	private function playSale(string $case, string $accountingMode, bool $hasVat, float $paid, float $bank, float $gap, int $account): void {

		$label = $case.' ('.$accountingMode.', '.($hasVat ? 'TVA' : 'sans TVA').')';

		$this->setRegime($accountingMode, $hasVat);

		$eReconciliation = $this->createInvoiceReconciled(self::SALE_INVOICED, $paid, $bank);

		$this->assertEquals($paid, $eReconciliation['invoice']['paymentAmount'], $label.' : la facture porte son règlement');

		$ePayment = $this->getExportedPayment($eReconciliation['payment']['id'], 'invoice', \invoicing\Invoicing::OUT, $label);

		if($ePayment->notEmpty()) {
			$this->assertPiece($label, $ePayment, $accountingMode, $bank, $gap, $account);
		}

	}

	private function playPurchase(string $case, string $accountingMode, bool $hasVat, float $paid, float $bank, float $gap, int $account): void {

		$label = $case.' ('.$accountingMode.', '.($hasVat ? 'TVA' : 'sans TVA').')';

		$this->setRegime($accountingMode, $hasVat);

		$eReconciliation = $this->createInvoicingReconciled(self::PURCHASE_INVOICED, $paid, $bank);

		$ePayment = $this->getExportedPayment($eReconciliation['payment']['id'], 'invoicing', \invoicing\Invoicing::IN, $label);

		if($ePayment->notEmpty()) {
			$this->assertPiece($label, $ePayment, $accountingMode, $bank, $gap, $account);
		}

	}

	private function assertPiece(string $label, \payment\Payment $ePayment, string $accountingMode, float $bank, float $gap, int $account): void {

		$this->assertEquals($gap, $ePayment['accountingGap'], $label.' : écart annoncé');

		$debit = 0.0;
		$credit = 0.0;
		$debitOutsideBank = 0.0;
		$creditOutsideBank = 0.0;
		$gapLines = [];

		foreach($ePayment['operations'] as $line) {

			$accountLabel = $line[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL];
			$lineDebit = (float)$line[\preaccounting\FecLib::FEC_COLUMN_DEBIT];
			$lineCredit = (float)$line[\preaccounting\FecLib::FEC_COLUMN_CREDIT];

			$debit += $lineDebit;
			$credit += $lineCredit;

			if(str_starts_with($accountLabel, (string)\account\AccountSetting::BANK_ACCOUNT_CLASS) === FALSE) {
				$debitOutsideBank += $lineDebit;
				$creditOutsideBank += $lineCredit;
			}

			if($accountLabel === \account\AccountLabelLib::pad((string)$account)) {
				$gapLines[] = ($gap > 0) ? $lineDebit : -1 * $lineCredit;
			}

		}

		$this->assertEquals([$gap], $gapLines, $label.' : une ligne d\'écart en '.$account.', lignes '.json_encode(array_column($ePayment['operations'], \preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL)));

		if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
			$this->assertEquals(round($debit, 2), round($credit, 2), $label.' : pièce équilibrée');
		} else {
			$this->assertEquals($bank, round($creditOutsideBank - $debitOutsideBank, 2), $label.' : le net de la pièce vaut le mouvement bancaire');
		}

	}

	/** Le règlement tel que l'export du jour le relit, parmi les règlements non importés. */
	private function getExportedPayment(int $paymentId, string $type, string $direction, string $label): \payment\Payment {

		$this->prepareStructure();

		$ePayment = \preaccounting\ResumeLib::getPayments($this->eStructure, $type, \Clock::date(), \Clock::date(), $direction)
			->find(fn($e) => $e['id'] === $paymentId, limit: 1, default: new \payment\Payment());

		if($ePayment->empty()) {
			$this->assertFail($label.' : règlement #'.$paymentId.' introuvable parmi les règlements non importés');
		}

		return $ePayment;

	}

	/**
	 * Le régime de l'exercice du décor et l'assujettissement de la structure, réécrits par le modèle :
	 * le produit ne change pas de régime en cours d'exercice, et c'est justement chaque régime que le
	 * cas parcourt. `FinancialYearLib` mémoïse les exercices, d'où la purge.
	 */
	private function setRegime(string $accountingMode, bool $hasVat): void {

		\financialYear\FinancialYear::model()
			->whereId($this->getFinancialYear())
			->update(['accountingMode' => $accountingMode]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function prepareStructure(): void {

		$this->eStructure['cFinancialYear'] = \financialYear\FinancialYearLib::getAll();
		$this->eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::loadFinancialYear($this->eStructure, TRUE);

	}

	/** Ce que l'export lit sans le poser : l'exercice ouvert du jour et les comptes des pièces du décor. */
	private function requireExportDecor(): bool {

		return (
			$this->requireAccount(\account\AccountSetting::BANK_ACCOUNT_CLASS) and
			$this->requireAccount(self::ACCOUNT_SALE) and
			$this->requireAccount(self::ACCOUNT_PURCHASE)
		);

	}

	/** L'opération bancaire du cas d'origine, rapprochée d'un seul règlement, avec son écart annoncé. */
	private function getCashflow(): ?Cashflow {

		if($this->requireExportDecor() === FALSE) {
			return NULL;
		}

		$eReconciliation = $this->createInvoiceReconciled(self::SALE_INVOICED, self::SALE_PAID, self::SALE_PAID);

		$eCashflow = Cashflow::model()
			->select(Cashflow::getSelection())
			->whereId($eReconciliation['cashflow']['id'])
			->get();

		if(
			$eCashflow['cReconciliation']->count() !== 1 or
			$eCashflow['cReconciliation']->first()['payment']['id'] !== $eReconciliation['payment']['id']
		) {
			$this->assertFail('opération #'.$eCashflow['id'].' : il faut une opération rapprochée d\'un seul règlement, #'.$eReconciliation['payment']['id']);
			return NULL;
		}

		CashflowLib::attachAccountingGap(new \Collection([$eCashflow]));

		return $eCashflow;

	}

}
?>
