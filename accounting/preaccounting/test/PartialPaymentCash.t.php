<?php
namespace preaccounting;

/**
 * Le règlement partiel en trésorerie.
 *
 * Un document réglé en plusieurs fois entre en comptabilité règlement par règlement, chacun pour sa
 * part. Jusqu'au 21/09/2026, le premier règlement d'une facture de 120 réglée de 60 était lu comme un
 * moins-perçu : au-delà du seuil de la structure, la pièce écrivait le produit et la TVA entiers et
 * logeait les 60 manquants au compte d'attente. Le second règlement écrivait ensuite sa part, le produit
 * montait à 150 pour 120 facturés, la TVA à 30 pour 20, et le compte d'attente ne se soldait jamais.
 *
 * Ce fichier fige la règle : au-delà du seuil, un règlement inférieur au dû n'a pas d'écart
 * (`Payment::getAccountingGap()`), il écrit sa part. Restent en compte d'attente le trop-perçu et
 * l'écart entre un règlement et son mouvement bancaire, que rien d'autre ne viendra solder.
 *
 * L'engagement écrit déjà la part réglée (`VatFlipImport`, `AccountingGapAccrual`).
 *
 * Lancement : dev/test package=preaccounting file=PartialPaymentCash
 */
class PartialPaymentCashTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];

	/** Les quatre régimes, tenus en trésorerie : deux règlements de 60 sur 120, chacun sa moitié, et le document entier à la fin. */
	public function testEachPaymentWritesItsShare(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$product = $hasVat ? 50.00 : 60.00;
			$vat = $hasVat ? 10.00 : 0.0;

			$this->setCashTenue($accountingMode);

			[$eInvoice, $ePaymentFirst] = $this->createInvoiceReconciled($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, 60.00);

			$this->assertEquals(0.0, $this->getAnnouncedGap($ePaymentFirst), $label.' : aucun écart annoncé pour un règlement partiel');

			$this->import('invoice');

			$first = $this->aggregateOperations(\payment\PaymentLib::getById($ePaymentFirst['id'])['accountingHash']);

			$this->assertPaymentShare($first, $accountingMode, $product, $vat, $label.', premier règlement');

			$ePaymentSecond = $this->addPaymentReconciled($eInvoice, 60.00);

			$this->import('invoice');

			$second = $this->aggregateOperations(\payment\PaymentLib::getById($ePaymentSecond['id'])['accountingHash']);

			$this->assertPaymentShare($second, $accountingMode, $product, $vat, $label.', second règlement');

			$this->assertEquals(
				$hasVat ? -100.00 : -120.00,
				round($this->sumFromClass($first, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS) + $this->sumFromClass($second, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS), 2),
				$label.' : le produit des deux pièces vaut le hors taxe de la facture'
			);
			$this->assertEquals(
				$hasVat ? -20.00 : 0.0,
				round($this->sumFromClass($first, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT) + $this->sumFromClass($second, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), 2),
				$label.' : la TVA des deux pièces vaut celle de la facture'
			);

		});

	}

	/** Trois règlements inégaux : le dernier prend le reliquat d'arrondi, et le total reste celui de la facture. */
	public function testThreeUnevenPayments(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setCashTenue(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 33.33);
		$this->import('invoice');
		$pieces = [$this->aggregateOperations(\payment\PaymentLib::getById($ePayment['id'])['accountingHash'])];

		foreach([33.33, 53.34] as $paid) {

			$ePayment = $this->addPaymentReconciled($eInvoice, $paid);
			$this->import('invoice');
			$pieces[] = $this->aggregateOperations(\payment\PaymentLib::getById($ePayment['id'])['accountingHash']);

		}

		$this->assertEquals(-100.00, round(array_sum(array_map(fn($piece) => $this->sumFromClass($piece, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $pieces)), 2), 'trois règlements : le produit de la facture, ni plus ni moins');
		$this->assertEquals(-20.00, round(array_sum(array_map(fn($piece) => $this->sumFromClass($piece, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $pieces)), 2), 'trois règlements : la TVA de la facture');
		$this->assertEquals(120.00, round(array_sum(array_map(fn($piece) => $this->sumFromClass($piece, \account\AccountSetting::BANK_ACCOUNT_CLASS), $pieces)), 2), 'trois règlements : la banque de ce qui est encaissé');
		$this->assertEquals(0.0, round(array_sum(array_map(fn($piece) => $this->sumFromClass($piece, (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS), $pieces)), 2), 'trois règlements : jamais de compte d\'attente');

	}

	/** Le trop-perçu au-delà du seuil reste en compte d'attente : l'argent est en banque et aucun produit ne le porte. */
	public function testOverpaymentStillWaits(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setCashTenue(\financialYear\FinancialYear::ACCOUNTING);

		[, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 130.00);

		$this->assertEquals(-10.00, $this->getAnnouncedGap($ePayment), 'trop-perçu : l\'écart reste annoncé');

		$this->import('invoice');

		$piece = $this->aggregateOperations(\payment\PaymentLib::getById($ePayment['id'])['accountingHash']);

		$this->assertEquals(-10.00, $this->sumFromClass($piece, (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS), 'trop-perçu : 10 au crédit du compte d\'attente');
		$this->assertEquals(-100.00, $this->sumFromClass($piece, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS), 'trop-perçu : le produit de la facture');
		$this->assertEquals(130.00, $this->sumFromClass($piece, \account\AccountSetting::BANK_ACCOUNT_CLASS), 'trop-perçu : la banque de ce qui est encaissé');

	}

	/** Sous le seuil, le petit moins-perçu reste soldé en charge et le document entre entier : rien ne viendra le compléter. */
	public function testSmallUnderpaymentIsStillSettled(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setCashTenue(\financialYear\FinancialYear::ACCOUNTING);

		[, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 119.00);

		$this->assertEquals(1.00, $this->getAnnouncedGap($ePayment), 'petit écart : annoncé');

		$this->import('invoice');

		$piece = $this->aggregateOperations(\payment\PaymentLib::getById($ePayment['id'])['accountingHash']);

		$this->assertEquals(1.00, $this->sumFromClass($piece, \account\AccountSetting::CHARGES_OTHER_CLASS), 'petit écart : 1 en charge');
		$this->assertEquals(-100.00, $this->sumFromClass($piece, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS), 'petit écart : le produit entier');
		$this->assertEquals(-20.00, $this->sumFromClass($piece, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), 'petit écart : la TVA entière');

	}

	/**
	 * Un règlement partiel de 100 dont la banque n'a reçu que 60 : l'écart est entre le règlement et son
	 * mouvement, aucun autre règlement ne viendra le solder, et la banque doit rester au montant du mouvement.
	 */
	public function testGapOnCashflowStillWaits(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setCashTenue(\financialYear\FinancialYear::ACCOUNTING);

		$eInvoice = $this->createInvoice($this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE));
		$this->createPayment($eInvoice, 100.00, $this->getMethodTransfer());

		$ePayment = $this->reconcileInvoicePayment($eInvoice, 60.00)['payment'];

		$this->assertEquals(100.00, \payment\PaymentLib::getById($ePayment['id'])['amountIncludingVat'], 'écart sur le mouvement : le règlement du décor reste à 100');
		$this->assertEquals(40.00, $this->getAnnouncedGap($ePayment), 'écart sur le mouvement : annoncé');

		$this->import('invoice');

		$piece = $this->aggregateOperations(\payment\PaymentLib::getById($ePayment['id'])['accountingHash']);

		$this->assertEquals(60.00, $this->sumFromClass($piece, \account\AccountSetting::BANK_ACCOUNT_CLASS), 'écart sur le mouvement : la banque au montant du mouvement');
		$this->assertEquals(40.00, $this->sumFromClass($piece, (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS), 'écart sur le mouvement : 40 au débit du compte d\'attente');
		$this->assertEquals(-83.33, $this->sumFromClass($piece, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS), 'écart sur le mouvement : le produit de la part du règlement');
		$this->assertEquals(0.0, round(array_sum($piece), 2), 'écart sur le mouvement : pièce équilibrée');

	}

	/** Côté achats : une facture reçue de 120 payée de 60 déduit la moitié de sa charge et de sa TVA, sans compte d'attente. */
	public function testPurchasePartialPayment(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setCashTenue(\financialYear\FinancialYear::ACCOUNTING);

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0);
		$pieces = [];

		foreach(['premier', 'second'] as $rank) {

			$ePayment = $this->createPaymentOnInvoicing(
				$eInvoicing,
				60.00,
				$this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 60.00, 'Virement fournisseur partiel du décor, '.$rank)
			);

			$this->import('invoicing', \invoicing\Invoicing::IN);

			$hash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

			$this->assertDiffer(NULL, $hash, 'achat, '.$rank.' règlement : importé');

			$piece = $this->aggregateOperations($hash);

			$this->assertEquals(-60.00, $this->sumFromClass($piece, \account\AccountSetting::BANK_ACCOUNT_CLASS), 'achat, '.$rank.' règlement : la banque au crédit de ce qui est payé');
			$this->assertEquals(50.00, $this->sumFromClass($piece, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS), 'achat, '.$rank.' règlement : la moitié de la charge');
			$this->assertEquals(10.00, $this->sumFromClass($piece, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), 'achat, '.$rank.' règlement : la moitié de la TVA déductible');
			$this->assertEquals(0.0, $this->sumFromClass($piece, (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS), 'achat, '.$rank.' règlement : pas de compte d\'attente');

			$pieces[] = $piece;

		}

		$this->assertEquals(100.00, round(array_sum(array_map(fn($piece) => $this->sumFromClass($piece, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS), $pieces)), 2), 'achat : la charge des deux pièces vaut le hors taxe de la facture');

	}

	/**
	 * Deux lignes de sens opposés sur un même compte se fusionnent en leur net. Le montant relu par l'import
	 * doit être ce net, et non la somme des deux montants : la banque écrite à 100 puis redressée de 40
	 * valait 140. Une ligne dont le montant est négatif, celle d'un avoir, garde son signe.
	 */
	public function testMergedOppositeLinesCarryTheirNet(): void {

		$items = [];
		FecMergeProbeAi::merge($items, 100.00, \journal\Operation::DEBIT);
		FecMergeProbeAi::merge($items, 40.00, \journal\Operation::CREDIT);

		$this->assertEquals(1, count($items), 'fusion : une seule ligne');
		$this->assertEquals([60.00, 0.0, 60.00], [$items[0][FecLib::FEC_COLUMN_DEBIT], $items[0][FecLib::FEC_COLUMN_CREDIT], $items[0][FecLib::FEC_COLUMN_DEVISE_AMOUNT]], 'fusion : 100 au débit et 40 au crédit valent 60 au débit');

		$items = [];
		FecMergeProbeAi::merge($items, 100.00, \journal\Operation::CREDIT);
		FecMergeProbeAi::merge($items, -120.00, \journal\Operation::DEBIT);

		$this->assertEquals([20.00, 0.0, -20.00], [$items[0][FecLib::FEC_COLUMN_DEBIT], $items[0][FecLib::FEC_COLUMN_CREDIT], $items[0][FecLib::FEC_COLUMN_DEVISE_AMOUNT]], 'fusion : un avoir plus grand que sa facture renverse la ligne et garde son signe');

		$items = [];
		FecMergeProbeAi::merge($items, 100.00, \journal\Operation::CREDIT);
		FecMergeProbeAi::merge($items, 20.00, \journal\Operation::CREDIT);

		$this->assertEquals([0.0, 120.00, 120.00], [$items[0][FecLib::FEC_COLUMN_DEBIT], $items[0][FecLib::FEC_COLUMN_CREDIT], $items[0][FecLib::FEC_COLUMN_DEVISE_AMOUNT]], 'fusion : deux lignes de même sens s\'additionnent');

	}

	private function assertPaymentShare(array $piece, string $accountingMode, float $product, float $vat, string $label): void {

		$this->assertEquals(-$product, $this->sumFromClass($piece, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.' : le produit de sa part');
		$this->assertEquals(-$vat, $this->sumFromClass($piece, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : la TVA de sa part');
		$this->assertEquals(0.0, $this->sumFromClass($piece, (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS), $label.' : pas de compte d\'attente');

		if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
			$this->assertEquals(60.00, $this->sumFromClass($piece, \account\AccountSetting::BANK_ACCOUNT_CLASS), $label.' : la banque au débit de ce qui est encaissé');
			$this->assertEquals(0.0, round(array_sum($piece), 2), $label.' : pièce équilibrée');
		}

	}

	/** La trésorerie dans les deux modes : `setRegime()` pose la comptabilité complète à l'engagement. */
	private function setCashTenue(string $accountingMode): void {

		$this->setAccountingMode($accountingMode);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);

	}

	/** L'écart que les écrans de la banque et de la précomptabilité annoncent, relu comme l'import le sert. */
	private function getAnnouncedGap(\payment\Payment $ePayment): float {

		return ResumeLib::getPayments($this->getStructureAccounting(), 'invoice', \Clock::date(), \Clock::date(), \invoicing\Invoicing::OUT)
			->find(fn($e) => $e->is($ePayment), limit: 1)['accountingGap'];

	}

	private function import(string $type, string $direction = \invoicing\Invoicing::OUT): bool {

		$this->setAdminOnline();

		return ImportLib::do($this->getStructureAccounting(), $type, substr(\Clock::date(), 0, 7).'-01', $this->getRegister(), $direction);

	}

}

/** Ouvre au test la fusion des lignes, protégée dans FecLib. */
class FecMergeProbeAi extends FecLib {

	public static function merge(array &$items, float $amount, string $type): void {

		self::mergeFecLineIntoItemData($items, self::getFecLine(
			eAccount    : new \account\Account(['class' => \account\AccountSetting::BANK_ACCOUNT_CLASS, 'description' => 'Banque']),
			date        : \Clock::date(),
			eCode       : new \journal\JournalCode(),
			ecritureLib : 'Ligne du décor',
			document    : 'DECOR',
			documentDate: \Clock::date(),
			paymentDate : \Clock::date(),
			amount      : $amount,
			type        : $type,
			payment     : 'Virement',
			compAuxNum  : '',
			compAuxLib  : '',
		));

	}

}
?>
