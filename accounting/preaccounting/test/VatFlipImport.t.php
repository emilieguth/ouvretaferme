<?php
namespace preaccounting;

/**
 * La ligne de bascule de TVA à l'import (bout 27 de l'étude, lot 4).
 *
 * À l'engagement, avec une TVA exigible sur les encaissements, la TVA d'un document attend au 44588
 * (vente) ou au 44589 (achat), et la pièce du règlement la bascule vers le 44571 ou le 44566. Cette
 * ligne de bascule naît sans sa base : la base est dans la pièce du document, sous une autre empreinte,
 * et l'import ne peut donc pas la rattacher par un numéro composé « N-M » comme il le fait pour la TVA
 * d'une pièce de trésorerie. Sans lien, la déclaration de TVA n'a nulle part où lire son taux. La ligne
 * le garde donc elle-même, avec sa règle de TVA.
 *
 * Ce que le bout 28 lira, et que ce fichier fige :
 * - la ligne de 44571 ou de 44566 d'une pièce de règlement porte son taux, sa règle, aucun lien ;
 * - la ligne du compte d'attente ne porte aucun taux, la déclaration ne la lit pas ;
 * - le produit du document porte le compte d'attente dans `vatAccountNumber`, ce qui le distingue d'un
 *   produit dont la TVA est exigible à la facture ;
 * - une ligne de TVA rattachée par son numéro composé garde un taux nul, l'écriture d'origine le porte.
 *
 * Lancement : dev/test package=preaccounting file=VatFlipImport
 */
class VatFlipImportTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];
	private const ITEMS_TWO_RATES = [[105.50, 5.5], [120.00, 20.0]];

	/** Les quatre régimes : la bascule n'existe qu'à l'engagement assujetti, et nulle part ailleurs une ligne de TVA ne porte de taux. */
	public function testFlipLineAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);

			[$eInvoice, $ePayment] = $this->createInvoiceReconciled($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, 120.00);

			$this->import('invoice', $this->getDocumentMonth());
			$this->import('invoice', $this->getPaymentMonth());

			$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
			$this->assertDiffer(NULL, $paymentHash, $label.' : le règlement est importé');

			$vatLines = $this->getVatLines($paymentHash);

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING and $hasVat) {

				$this->assertEquals([
					['44571', \journal\Operation::CREDIT, 20.00, 20.0, \journal\Operation::VAT_STD_COLLECTED, FALSE],
					['44588', \journal\Operation::DEBIT, 20.00, 0.0, \journal\Operation::VAT_HC, FALSE],
				], $vatLines, $label.' : la bascule porte son taux et sa règle, l\'attente aucun taux');

			} else if($hasVat) {

				$this->assertEquals([
					['44571', \journal\Operation::CREDIT, 20.00, 0.0, \journal\Operation::VAT_STD_COLLECTED, TRUE],
				], $vatLines, $label.' : la TVA rattachée à son produit garde un taux nul');

			} else {

				$this->assertEquals([], $vatLines, $label.' : aucune ligne de TVA');

			}

		});

	}

	/** Le produit du document dit que sa TVA attend : c'est ce qui l'écartera de la base à la date de la facture. */
	public function testDocumentProductNamesThePendingAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$this->import('invoice', $this->getDocumentMonth());

		$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];

		$eOperationProduct = $this->getOperations($invoiceHash)
			->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], self::ACCOUNT_SALE), limit: 1, default: new \journal\Operation());

		$this->assertEquals(100.00, $eOperationProduct['amount'], 'document : le produit au HT');
		$this->assertEquals(20.0, (float)$eOperationProduct['vatRate'], 'document : le produit porte son taux');
		$this->assertEquals(TRUE, \account\AccountLabelLib::isFromClass((string)$eOperationProduct['vatAccountNumber'], \account\AccountSetting::VAT_SELL_PENDING_CLASS), 'document : et le compte d\'attente comme compte de TVA');

		$this->assertEquals([
			['44588', \journal\Operation::CREDIT, 20.00, 0.0, \journal\Operation::VAT_STD_COLLECTED, TRUE],
		], $this->getVatLines($invoiceHash), 'document : la TVA en attente rattachée à son produit, sans taux, sous la règle de son produit');

	}

	/** Deux taux, deux bascules : chacune garde le sien, ce qu'un taux déduit du montant ne saurait pas dire. */
	public function testEachRateKeepsItsFlip(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_TWO_RATES, 225.50);

		$this->import('invoice', $this->getDocumentMonth());
		$this->import('invoice', $this->getPaymentMonth());

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->assertEquals([
			['44571', \journal\Operation::CREDIT, 5.50, 5.5, \journal\Operation::VAT_STD_COLLECTED, FALSE],
			['44571', \journal\Operation::CREDIT, 20.00, 20.0, \journal\Operation::VAT_STD_COLLECTED, FALSE],
			['44588', \journal\Operation::DEBIT, 5.50, 0.0, \journal\Operation::VAT_HC, FALSE],
			['44588', \journal\Operation::DEBIT, 20.00, 0.0, \journal\Operation::VAT_HC, FALSE],
		], $this->getVatLines($paymentHash), 'deux taux : une bascule par taux');

	}

	/** Un règlement de la moitié bascule la moitié de la TVA, au taux de la facture. */
	public function testPartialPaymentFlipsItsShare(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 60.00);

		$this->import('invoice', $this->getDocumentMonth());
		$this->import('invoice', $this->getPaymentMonth());

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->assertEquals([
			['44571', \journal\Operation::CREDIT, 10.00, 20.0, \journal\Operation::VAT_STD_COLLECTED, FALSE],
			['44588', \journal\Operation::DEBIT, 10.00, 0.0, \journal\Operation::VAT_HC, FALSE],
		], $this->getVatLines($paymentHash), 'partiel : la moitié de la TVA, au taux de la facture');

	}

	/** Côté achats, quand la facture dit sa TVA exigible à l'encaissement, la bascule va au 44566 et porte la règle de la TVA déductible. */
	public function testPurchaseFlipLine(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, self::VAT_DUE_ON_PAYMENT);
		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Virement fournisseur du décor'));

		$this->import('invoicing', $this->getPaymentMonth(), \invoicing\Invoicing::IN);

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
		$this->assertDiffer(NULL, $paymentHash, 'achat : le règlement est importé');

		$this->assertEquals([
			['44566', \journal\Operation::DEBIT, 20.00, 20.0, \journal\Operation::VAT_STD_DEDUCTIBLE, FALSE],
			['44589', \journal\Operation::CREDIT, 20.00, 0.0, \journal\Operation::VAT_HC, FALSE],
		], $this->getVatLines($paymentHash), 'achat : la bascule porte son taux et la règle de la TVA déductible');

	}

	/** Une facture importée puis réglée en caisse : la bascule de la pièce de caisse garde son taux elle aussi. */
	public function testCashSettlementFlipLine(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eInvoice = $this->createInvoice($this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE));
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->getFinancialYear()['startDate']]);

		$this->import('invoice', $this->getDocumentMonth());

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);
		$eCash = $this->createCashSelling($eInvoice, $this->createPayment($eInvoice, 120.00), 120.00, 20.0);

		$this->importCash();

		$cashHash = $this->getCashForFec($eCash['id'])['accountingHash'];
		$this->assertDiffer(NULL, $cashHash, 'caisse : la ligne est importée');

		$this->assertEquals([
			['44571', \journal\Operation::CREDIT, 20.00, 20.0, \journal\Operation::VAT_STD_COLLECTED, FALSE],
			['44588', \journal\Operation::DEBIT, 20.00, 0.0, \journal\Operation::VAT_HC, FALSE],
		], $this->getVatLines($cashHash), 'caisse : la bascule porte son taux');

	}

	/** Exigible aux débits, rien n'attend : la TVA du document est rattachée à son produit, le règlement n'en porte aucune. */
	public function testVatOnDebitsHasNoFlip(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setVatChargeability(\structure\Configuration::DEBIT);

		try {

			[$eInvoice, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

			$this->import('invoice', $this->getDocumentMonth());
			$this->import('invoice', $this->getPaymentMonth());

			$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
			$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

			$this->assertEquals([
				['44571', \journal\Operation::CREDIT, 20.00, 0.0, \journal\Operation::VAT_STD_COLLECTED, TRUE],
			], $this->getVatLines($invoiceHash), 'débits : la TVA collectée dès la facture, rattachée à son produit');

			$this->assertEquals([], $this->getVatLines($paymentHash), 'débits : aucune ligne de TVA dans la pièce du règlement');

		} finally {
			$this->setVatChargeability(\structure\Configuration::CASH);
		}

	}

	/**
	 * Les lignes de TVA d'une pièce, triées pour être comparées d'un bloc : préfixe du compte sur cinq
	 * chiffres, sens, montant, taux, règle de TVA, et si la ligne est rattachée à une écriture d'origine.
	 */
	private function getVatLines(string $hash): array {

		$lines = [];

		foreach($this->getOperations($hash) as $eOperation) {

			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], (string)\account\AccountSetting::VAT_CLASS) === FALSE) {
				continue;
			}

			$lines[] = [
				substr($eOperation['accountLabel'], 0, 5),
				$eOperation['type'],
				$eOperation['amount'],
				(float)$eOperation['vatRate'],
				$eOperation['vatRule'],
				$eOperation['operation']->notEmpty(),
			];

		}

		sort($lines);

		return $lines;

	}

	private function getOperations(string $hash): \Collection {

		return \journal\Operation::model()
			->select(['id', 'accountLabel', 'amount', 'type', 'vatRate', 'vatRule', 'vatAccountNumber', 'operation'])
			->whereHash($hash)
			->getCollection();

	}

	/** Le mois du document : le premier de l'exercice, échu par construction. */
	private function getDocumentMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';

	}

	/** Le mois du mouvement bancaire : celui du jour. */
	private function getPaymentMonth(): string {

		return substr(\Clock::date(), 0, 7).'-01';

	}

	private function import(string $type, string $from, string $direction = \invoicing\Invoicing::OUT): bool {

		$this->setAdminOnline();

		return ImportLib::do($this->getStructureAccounting(), $type, $from, $this->getRegister(), $direction);

	}

}
