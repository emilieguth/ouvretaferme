<?php
namespace preaccounting;

/**
 * Les pièces à l'engagement (bout 11 de l'étude), derrière la porte `FinancialYear::isAccrualEnabled()`.
 *
 * Deux pièces par document réglé, là où les autres régimes n'en écrivent qu'une au règlement :
 * - la pièce du document, à sa date : produits au crédit, TVA au crédit du compte d'attente (44588)
 *   tant que la structure est exigible à l'encaissement, et le tiers (411) au débit du TTC, sans aucun
 *   règlement ;
 * - la pièce du règlement, à la date du mouvement bancaire (D8) : la banque (512) contre le tiers pour
 *   ce que le règlement solde, et la TVA qui quitte l'attente pour le collecté (44571), au prorata.
 * Un achat (facture électronique reçue) inverse chaque côté : 401, 44589, 44566.
 *
 * Les quatre régimes sont parcourus : le livre des recettes, que le produit tient toujours en
 * trésorerie, ne change pas, assujetti ou non ; et un exercice resté en trésorerie ne change pas non
 * plus. La structure des tests passe la porte, n'étant pas
 * exclue (`ACCRUAL_STRUCTURE_EXCLUDED`) : c'est elle qui en éprouve le côté ouvert.
 *
 * Le document est daté du premier jour de l'exercice et le mouvement du jour : c'est ce qui prouve que
 * chaque pièce porte sa date, et pas celle de l'autre.
 *
 * Lancement : dev/test package=preaccounting file=FecAccrual
 */
class FecAccrualTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];

	/** Les quatre régimes sur une facture réglée par virement rapproché. */
	public function testInvoiceAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);

			[$eInvoice, $ePayment] = $this->createInvoiceReconciled($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, 120.00);

			$fec = $this->generateInvoice($eInvoice);

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {

				$this->assertAccrualDocument($fec, $eInvoice['id'], 120.00, $hasVat ? 20.00 : 0.0, $label);
				$this->assertAccrualPayment($fec, $ePayment['id'], 120.00, $hasVat ? 20.00 : 0.0, $label);

			} else {

				$this->assertNothingAccrual($fec, $label);
				$this->assertEquals(120.00, $this->totals($fec)['credit'], $label.' : produits + TVA = TTC, comme avant');

			}

		});

	}

	/** Un exercice resté en trésorerie, même assujetti et en comptabilité complète, garde ses pièces. */
	public function testCashTypeKeepsTodayPieces(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		[$eInvoice, ] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$fec = $this->generateInvoice($eInvoice);

		$this->assertNothingAccrual($fec, 'trésorerie');
		$this->assertEquals(120.00, $this->totals($fec)['debit'], 'trésorerie : la banque au débit du TTC');
		$this->assertEquals(120.00, $this->totals($fec)['credit'], 'trésorerie : produits + TVA = TTC');

	}

	/** Exigible aux débits : la TVA est due dès la facture, rien n'attend, rien ne bascule au règlement. */
	public function testVatOnDebitsWaitsForNothing(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setVatChargeability(\structure\Configuration::DEBIT);

		try {

			[$eInvoice, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

			$fec = $this->generateInvoice($eInvoice);

			$document = $this->aggregateFec($this->linesOf($fec, $eInvoice['id']));
			$payment = $this->aggregateFec($this->linesOf($fec, $ePayment['id']));

			$this->assertEquals(-20.00, $this->sumFromClass($document, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), 'débits : la TVA collectée dès la facture');
			$this->assertEquals(0.0, $this->sumFromClass($document, \account\AccountSetting::VAT_SELL_PENDING_CLASS), 'débits : rien en attente');
			$this->assertEquals([], array_filter(array_keys($payment), fn($accountLabel) => \account\AccountLabelLib::isFromClass($accountLabel, '445')), 'débits : aucune ligne de TVA dans la pièce du règlement');
			$this->assertEquals(120.00, $this->sumFromClass($payment, \account\AccountSetting::BANK_ACCOUNT_CLASS), 'débits : la banque au débit du réglé');

		} finally {
			$this->setVatChargeability(\structure\Configuration::CASH);
		}

	}

	/** Un règlement partiel : la pièce du document porte tout le dû, celle du règlement ce qu'il solde. */
	public function testPartialPaymentSettlesItsShare(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 60.00);

		$fec = $this->generateInvoice($eInvoice);

		$this->assertAccrualDocument($fec, $eInvoice['id'], 120.00, 20.00, 'partiel');
		$this->assertAccrualPayment($fec, $ePayment['id'], 60.00, 10.00, 'partiel');

	}

	/** Une vente sans facture : la pièce est datée de la livraison, le tiers doit le TTC. */
	public function testSaleWithoutInvoice(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eSale = $this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE);
		$this->createPayment($eSale, 120.00, $this->getMethodTransfer());

		$eSale = $this->getSaleForFec($eSale['id']);

		$fec = $this->generateSale($eSale);

		$this->assertAccrualDocument($fec, $eSale['id'], 120.00, 20.00, 'vente', date('Ymd', strtotime($eSale['deliveredAt'])));

		// Le règlement n'est pas rapproché : D8, il n'entre pas encore
		$this->assertEquals([], $this->linesOf($fec, $eSale['cPayment']->first()['id']), 'vente : un règlement non rapproché n\'a pas de pièce');

	}

	/** Une facture électronique reçue à la TVA exigible à l'encaissement : chaque côté s'inverse, fournisseur, TVA déductible en attente. */
	public function testPurchaseInvoicing(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, self::VAT_DUE_ON_PAYMENT);
		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Virement fournisseur du décor'));

		$eInvoicing = InvoicingLib::getByIds([$eInvoicing['id']])->first();

		[$fec, ] = new FecInvoicingLib($this->getAccounts(), search: $this->getSearch(), cInvoicing: new \Collection([$eInvoicing]))->generate();

		$document = $this->aggregateFec($this->linesOf($fec, $eInvoicing['id']));
		$payment = $this->aggregateFec($this->linesOf($fec, $ePayment['id']));

		$this->assertEquals(-120.00, $this->sumFromClass($document, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), 'achat : le fournisseur au crédit du TTC');
		$this->assertEquals(20.00, $this->sumFromClass($document, \account\AccountSetting::VAT_BUY_PENDING_CLASS), 'achat : la TVA déductible en attente au débit');
		$this->assertEquals(100.00, $this->sumFromClass($document, self::ACCOUNT_PURCHASE), 'achat : la charge au débit du HT');

		$this->assertEquals(-120.00, $this->sumFromClass($payment, \account\AccountSetting::BANK_ACCOUNT_CLASS), 'achat : la banque au crédit');
		$this->assertEquals(120.00, $this->sumFromClass($payment, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), 'achat : le fournisseur soldé');
		$this->assertEquals(-20.00, $this->sumFromClass($payment, \account\AccountSetting::VAT_BUY_PENDING_CLASS), 'achat : l\'attente soldée');
		$this->assertEquals(20.00, $this->sumFromClass($payment, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), 'achat : la TVA déductible');

	}

	/** L'import par règlement (`FecPaymentLib`) n'écrit que la pièce du règlement : le document a la sienne. */
	public function testImportByPaymentWritesOnlyThePaymentPiece(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$cPayment = ResumeLib::getPayments($this->getStructureAccounting(), 'invoice', \Clock::date(), \Clock::date(), \invoicing\Invoicing::OUT)
			->find(fn($e) => $e->is($ePayment));

		$this->assertEquals(1, $cPayment->count(), 'import : le règlement rapproché est servi');

		$fec = $cPayment->first()['operations'];

		$this->assertEquals([], $this->linesOf($fec, $eInvoice['id']), 'import : aucune ligne du document');
		$this->assertAccrualPayment($fec, $ePayment['id'], 120.00, 20.00, 'import');
		$this->assertEquals(0, count(array_filter($fec, fn($line) => \account\AccountLabelLib::isFromClass($line[FecLib::FEC_COLUMN_ACCOUNT_LABEL], self::ACCOUNT_SALE))), 'import : aucun produit dans la pièce du règlement');

		// Les numéros de ligne que l'import lit pour rattacher les écritures entre elles
		$this->assertEquals([1, 2, 3, 4], array_column($fec, FecLib::FEC_COLUMN_NUMBER), 'import : quatre lignes numérotées');

	}

	/** Les lignes qui portent cet élément : le document ou le règlement. */
	private function linesOf(array $fec, int $elementId): array {

		return array_values(array_filter($fec, fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID] === $elementId));

	}

	private function assertAccrualDocument(array $fec, int $elementId, float $priceIncludingVat, float $vat, string $label, ?string $date = NULL): void {

		$lines = $this->linesOf($fec, $elementId);
		$aggregated = $this->aggregateFec($lines);

		$this->assertTrue(count($lines) > 0, $label.' : la pièce du document existe');
		$this->assertEquals([$date ?? date('Ymd', strtotime($this->getFinancialYear()['startDate']))], array_values(array_unique(array_column($lines, FecLib::FEC_COLUMN_DATE))), $label.' : la pièce du document est datée du document');
		$this->assertEquals([NULL], array_values(array_unique(array_column($lines, FecLib::FEC_COLUMN_PAYMENT_DATE))), $label.' : sans date de règlement');

		$this->assertEquals($priceIncludingVat, $this->sumFromClass($aggregated, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : le client au débit du TTC');
		$this->assertEquals(-$vat, $this->sumFromClass($aggregated, \account\AccountSetting::VAT_SELL_PENDING_CLASS), $label.' : la TVA en attente au crédit');
		$this->assertEquals(0.0, $this->sumFromClass($aggregated, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : rien de collecté avant l\'encaissement');
		$this->assertEquals(-($priceIncludingVat - $vat), $this->sumFromClass($aggregated, self::ACCOUNT_SALE), $label.' : le produit au crédit du HT');
		$this->assertEquals(0.0, $this->sumFromClass($aggregated, \account\AccountSetting::BANK_ACCOUNT_CLASS), $label.' : pas de banque dans la pièce du document');

		$totals = $this->totals($lines);
		$this->assertEquals($totals['debit'], $totals['credit'], $label.' : pièce du document équilibrée');

	}

	private function assertAccrualPayment(array $fec, int $elementId, float $paid, float $vat, string $label): void {

		$lines = $this->linesOf($fec, $elementId);
		$aggregated = $this->aggregateFec($lines);

		$this->assertTrue(count($lines) > 0, $label.' : la pièce du règlement existe');
		$this->assertEquals([date('Ymd')], array_values(array_unique(array_column($lines, FecLib::FEC_COLUMN_DATE))), $label.' : la pièce du règlement est datée du mouvement');
		$this->assertEquals([date('Ymd')], array_values(array_unique(array_column($lines, FecLib::FEC_COLUMN_PAYMENT_DATE))), $label.' : et porte sa date de règlement');

		$this->assertEquals($paid, $this->sumFromClass($aggregated, \account\AccountSetting::BANK_ACCOUNT_CLASS), $label.' : la banque au débit du réglé');
		$this->assertEquals(-$paid, $this->sumFromClass($aggregated, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : le client soldé du réglé');
		$this->assertEquals($vat, $this->sumFromClass($aggregated, \account\AccountSetting::VAT_SELL_PENDING_CLASS), $label.' : l\'attente soldée au prorata');
		$this->assertEquals(-$vat, $this->sumFromClass($aggregated, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : la TVA collectée au prorata');
		$this->assertEquals(0.0, $this->sumFromClass($aggregated, self::ACCOUNT_SALE), $label.' : aucun produit dans la pièce du règlement');

		$totals = $this->totals($lines);
		$this->assertEquals($totals['debit'], $totals['credit'], $label.' : pièce du règlement équilibrée');
		$this->assertEquals([0], array_values(array_unique(array_column($lines, FecLib::EXTRA_FEC_COLUMN_IS_SUMMED))), $label.' : rien de vendu dans la pièce du règlement');

	}

	/** Ni tiers ni TVA en attente : ce que les régimes hors engagement écrivent aujourd'hui. */
	private function assertNothingAccrual(array $fec, string $label): void {

		$this->assertTrue(count($fec) > 0, $label.' : génère des lignes');

		$aggregated = $this->aggregateFec($fec);

		$this->assertEquals(0.0, $this->sumFromClass($aggregated, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : pas de client');
		$this->assertEquals(0.0, $this->sumFromClass($aggregated, \account\AccountSetting::VAT_SELL_PENDING_CLASS), $label.' : pas de TVA en attente');

	}

}
?>
