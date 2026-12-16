<?php
namespace preaccounting;

/**
 * Le règlement d'avance à l'engagement : un règlement daté d'un mois antérieur à celui de son document.
 *
 * Sur son propre mois il attend la pièce de tiers de son document (`ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED`),
 * et il fallait y revenir une fois le document importé. Décision du 21/09/2026 : l'import du
 * mois du document le reprend d'office (`ResumeLib::getMonthPayments()`), à sa propre date, sans changer
 * aucune écriture. Trouvé en recette du lot 4 sur une structure, facture du 15/09 réglée le 29/08.
 *
 * Le décor est l'inverse de `ImportAccrual` : le document est du jour, le mouvement bancaire du
 * premier jour de l'exercice. Les cas sont passés quand l'exercice commence dans le mois du jour, les
 * deux dates tombant alors dans le même mois.
 *
 * Lancement : dev/test package=preaccounting file=ImportAdvancePayment
 */
class ImportAdvancePaymentTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];

	/** Les quatre régimes : le règlement d'avance n'entre avec son document qu'à l'engagement. */
	public function testAdvancePaymentAcrossRegimes(): void {

		if($this->requireAdvanceMonth() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$vat = $hasVat ? 20.00 : 0.0;

			$this->setRegime($accountingMode);

			[$eInvoice, $ePayment] = $this->createInvoiceWithAdvancePayment($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, 120.00);

			$this->assertEquals($this->getFinancialYear()['startDate'], $ePayment['paidAt'], $label.' : le règlement du décor est daté du premier jour de l\'exercice');

			$this->import('invoice', $this->getDocumentMonth());

			$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
			$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {

				$this->assertDiffer(NULL, $invoiceHash, $label.' : la facture entre avec son mois');
				$this->assertDiffer(NULL, $paymentHash, $label.' : son règlement d\'avance entre avec elle');
				$this->assertDiffer($invoiceHash, $paymentHash, $label.' : deux pièces, deux empreintes');

				$this->assertEquals([\Clock::date()], $this->getOperationDates($invoiceHash), $label.' : la pièce de la facture est à sa date');
				$this->assertEquals([$this->getFinancialYear()['startDate']], $this->getOperationDates($paymentHash), $label.' : la pièce du règlement garde la date du règlement');

				$payment = $this->aggregateOperations($paymentHash);
				$this->assertEquals(120.00, $this->sumFromClass($payment, \account\AccountSetting::BANK_ACCOUNT_CLASS), $label.' : la banque au débit');
				$this->assertEquals(-120.00, $this->sumFromClass($payment, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : le client soldé');
				$this->assertEquals($vat, $this->sumFromClass($payment, \account\AccountSetting::VAT_SELL_PENDING_CLASS), $label.' : l\'attente soldée');
				$this->assertEquals(-$vat, $this->sumFromClass($payment, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : la TVA collectée');

				$this->assertEquals(2, count($this->getLetterings([$invoiceHash, $paymentHash])), $label.' : les deux lignes de tiers sont lettrées');
				$this->assertEquals(1, count(array_unique($this->getLetterings([$invoiceHash, $paymentHash]))), $label.' : d\'une seule lettre');

			} else {

				$this->assertEquals(NULL, $invoiceHash, $label.' : la facture n\'a pas d\'empreinte');
				$this->assertEquals(NULL, $paymentHash, $label.' : le règlement d\'un autre mois n\'entre pas avec le mois de la facture');

			}

			$operations = $this->countOperations();

			$this->import('invoice', $this->getPaymentMonth());

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {

				$this->assertEquals($operations, $this->countOperations(), $label.' : revenir sur le mois du règlement n\'écrit rien de plus');
				$this->assertEquals($paymentHash, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], $label.' : l\'empreinte du règlement n\'a pas bougé');

			} else {

				$this->assertDiffer(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], $label.' : le règlement entre avec son propre mois, comme avant');

			}

		});

	}

	/** Sur son propre mois, le règlement d'avance attend toujours : c'est le mois du document qui le reprend. */
	public function testAdvancePaymentStillWaitsOnItsOwnMonth(): void {

		if($this->requireAdvanceMonth() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice, $ePayment] = $this->createInvoiceWithAdvancePayment(self::ITEMS_VAT, 120.00);

		$ignored = $this->import('invoice', $this->getPaymentMonth());

		$this->assertTrue($ignored, 'mois du règlement : l\'import signale qu\'il a laissé quelque chose de côté');
		$this->assertEquals(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], 'mois du règlement : le règlement attend');
		$this->assertEquals(NULL, \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'], 'mois du règlement : la facture d\'un autre mois n\'entre pas');

	}

	/** L'écran du mois du document liste le règlement d'avance à sa date, sans motif d'attente. */
	public function testScreenListsAdvancePaymentWithItsDocument(): void {

		if($this->requireAdvanceMonth() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[, $ePayment] = $this->createInvoiceWithAdvancePayment(self::ITEMS_VAT, 120.00);

		$this->setAdminOnline();

		$eStructure = $this->getStructureAccounting();
		$to = date('Y-m-t', strtotime($this->getDocumentMonth()));

		$cPaymentMonth = ResumeLib::getPayments($eStructure, 'invoice', $this->getDocumentMonth(), $to, \invoicing\Invoicing::OUT);

		$this->assertEquals(0, $cPaymentMonth->find(fn($e) => $e->is($ePayment))->count(), 'écran : le règlement n\'est pas du mois du document');

		$cDocument = ResumeLib::getMonthDocuments($eStructure, 'invoice', $this->getDocumentMonth(), $to, \invoicing\Invoicing::OUT);
		$cPayment = ResumeLib::getMonthPayments($eStructure, 'invoice', $cDocument, $this->getDocumentMonth(), $to, \invoicing\Invoicing::OUT);

		ImportLib::applyIgnoredReasons($cDocument);
		ImportLib::applyIgnoredReasons($cPayment, $cDocument);

		$cPaymentAdvance = $cPayment->find(fn($e) => $e->is($ePayment));

		$this->assertEquals(1, $cPaymentAdvance->count(), 'écran : le règlement d\'avance est listé une fois avec le mois de son document');
		$this->assertEquals($this->getFinancialYear()['startDate'], $cPaymentAdvance->first()['paidAt'], 'écran : à sa propre date');
		$this->assertEquals(NULL, $cPaymentAdvance->first()['ignoredReason'], 'écran : sans motif d\'attente, son document est dans le lot');
		$this->assertEquals($ePayment['id'], $cPayment->first()['id'], 'écran : les règlements d\'avance précèdent ceux du mois');

		$this->assertEquals(0, ResumeLib::getMonthPayments($eStructure, 'invoice', new \Collection(), $this->getDocumentMonth(), $to, \invoicing\Invoicing::OUT)->find(fn($e) => $e->is($ePayment))->count(), 'écran : sans document dans le lot, aucun règlement d\'avance');

		[$eInvoiceOther, $ePaymentOther] = $this->createInvoiceWithAdvancePayment(self::ITEMS_VAT, 120.00);

		$cDocumentOther = ResumeLib::getMonthDocuments($eStructure, 'invoice', $this->getDocumentMonth(), $to, \invoicing\Invoicing::OUT)
			->find(fn($e) => $e->is($eInvoiceOther));

		$this->assertEquals(1, $cDocumentOther->count(), 'écran : la seconde facture est dans le lot de son mois');

		$paymentIds = ResumeLib::getMonthPayments($eStructure, 'invoice', $cDocumentOther, $this->getDocumentMonth(), $to, \invoicing\Invoicing::OUT)->getIds();

		$this->assertTrue(in_array($ePaymentOther['id'], $paymentIds, TRUE), 'écran : le règlement d\'avance suit son document');
		$this->assertTrue(in_array($ePayment['id'], $paymentIds, TRUE) === FALSE, 'écran : pas celui d\'un document absent du lot');

	}

	/** Un document que l'import laisse de côté garde son règlement d'avance en attente. */
	public function testAdvancePaymentOfIgnoredDocumentWaits(): void {

		if($this->requireAdvanceMonth() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice, $ePayment] = $this->createInvoiceWithAdvancePayment(self::ITEMS_VAT, 120.00);

		// Le décor pose le compte de vente sur l'article : le retirer rend la facture incomplète
		foreach(\selling\Item::model()->select(\selling\Item::getSelection())->whereSale('IN', \selling\Sale::model()->select(['id'])->whereInvoice($eInvoice)->getCollection())->getCollection() as $eItem) {
			$eItem['accountNumber'] = NULL;
			\selling\ItemLib::update($eItem, ['accountNumber']);
		}

		$ignored = $this->import('invoice', $this->getDocumentMonth());

		$this->assertTrue($ignored, 'document ignoré : l\'import le signale');
		$this->assertEquals(NULL, \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'], 'document ignoré : la facture sans compte n\'entre pas');
		$this->assertEquals(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], 'document ignoré : son règlement d\'avance attend avec elle');

	}

	/** La borne haute : un règlement de la veille du mois du document est encore un règlement d'avance. */
	public function testPaymentOfTheDayBeforeTheMonthEnters(): void {

		if($this->requireAdvanceMonth() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$dayBefore = date('Y-m-d', strtotime($this->getDocumentMonth().' - 1 DAY'));

		[, $ePayment] = $this->createInvoiceWithAdvancePayment(self::ITEMS_VAT, 120.00, $dayBefore);

		$this->import('invoice', $this->getDocumentMonth());

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->assertDiffer(NULL, $paymentHash, 'veille du mois : le règlement entre avec sa facture');
		$this->assertEquals([$dayBefore], $this->getOperationDates((string)$paymentHash), 'veille du mois : à sa propre date');

	}

	/** Un règlement d'un exercice antérieur ne s'écrit pas dans celui du document. */
	public function testPaymentOfPreviousFinancialYearStaysOut(): void {

		if($this->requireAdvanceMonth() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$previousDate = date('Y-m-d', strtotime($this->getFinancialYear()['startDate'].' - 1 DAY'));

		[$eInvoice, $ePayment] = $this->createInvoiceWithAdvancePayment(self::ITEMS_VAT, 120.00, $previousDate);

		$this->assertEquals($previousDate, $ePayment['paidAt'], 'exercice antérieur : le règlement du décor est de la veille de l\'exercice');

		$this->setAdminOnline();

		$to = date('Y-m-t', strtotime($this->getDocumentMonth()));
		$cDocument = ResumeLib::getMonthDocuments($this->getStructureAccounting(), 'invoice', $this->getDocumentMonth(), $to, \invoicing\Invoicing::OUT);

		$this->assertEquals(1, $cDocument->find(fn($e) => $e->is($eInvoice))->count(), 'exercice antérieur : la facture est dans le lot de son mois');
		$this->assertTrue(in_array($ePayment['id'], ResumeLib::getMonthPayments($this->getStructureAccounting(), 'invoice', $cDocument, $this->getDocumentMonth(), $to, \invoicing\Invoicing::OUT)->getIds(), TRUE) === FALSE, 'exercice antérieur : l\'écran ne liste pas ce règlement');

		$this->import('invoice', $this->getDocumentMonth());

		$this->assertDiffer(NULL, \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'], 'exercice antérieur : la facture entre');
		$this->assertEquals(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], 'exercice antérieur : pas le règlement');

	}

	/** Côté achats : la facture reçue du jour reprend son règlement du premier jour de l'exercice. */
	public function testPurchaseAdvancePayment(): void {

		if($this->requireAdvanceMonth() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$startDate = $this->getFinancialYear()['startDate'];

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, self::VAT_DUE_ON_PAYMENT);
		$ePayment = $this->createPaymentOnInvoicing(
			$eInvoicing,
			120.00,
			$this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Virement fournisseur d\'avance du décor', $startDate),
			['paidAt' => $startDate]
		);

		$this->assertEquals(substr(\Clock::date(), 0, 7), substr(\invoicing\InvoicingLib::getById($eInvoicing['id'])['date'], 0, 7), 'achat : la facture reçue du décor est du mois du jour');

		$this->import('invoicing', $this->getDocumentMonth(), \invoicing\Invoicing::IN);

		$invoicingHash = \invoicing\InvoicingLib::getById($eInvoicing['id'])['accountingHash'];
		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->assertDiffer(NULL, $invoicingHash, 'achat : la facture reçue entre avec son mois');
		$this->assertDiffer(NULL, $paymentHash, 'achat : son règlement d\'avance entre avec elle');
		$this->assertEquals([$startDate], $this->getOperationDates($paymentHash), 'achat : la pièce du règlement garde la date du règlement');

		$payment = $this->aggregateOperations($paymentHash);
		$this->assertEquals(-120.00, $this->sumFromClass($payment, \account\AccountSetting::BANK_ACCOUNT_CLASS), 'achat : la banque au crédit');
		$this->assertEquals(120.00, $this->sumFromClass($payment, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), 'achat : le fournisseur soldé');

		$this->assertEquals(1, count(array_unique($this->getLetterings([$invoicingHash, $paymentHash]))), 'achat : une seule lettre');

	}

	/**
	 * Une facture du jour réglée par un virement antérieur, rapproché de son mouvement bancaire : c'est le
	 * rapprochement qui date le règlement (`ReconciliationLib::create()` pose `paidAt` au jour du mouvement).
	 */
	private function createInvoiceWithAdvancePayment(array $items, float $paid, ?string $paidAt = NULL): array {

		$eInvoice = $this->createInvoice($this->createSaleWithItems($items, withPayment: FALSE));

		\selling\Invoice::model()->update($eInvoice, ['date' => \Clock::date()]);

		$this->createPayment($eInvoice, $paid, $this->getMethodTransfer());

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);

		$ePayment = \payment\PaymentTransactionLib::getAll($eInvoice, \payment\Payment::getSelection() + ['invoice' => \selling\Invoice::getSelection()])
			->find(fn($ePayment) => $ePayment['cashflow']->empty(), limit: 1, default: new \payment\Payment());

		$eReconciliation = new \bank\Reconciliation([
			'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, $paid, 'Virement d\'avance du décor', $paidAt ?? $this->getFinancialYear()['startDate']),
			'source' => \bank\Reconciliation::INVOICE,
			'payment' => $ePayment,
			'invoice' => $eInvoice,
			'amount' => $paid,
		]);

		\bank\ReconciliationLib::create($eReconciliation);

		return [$this->getInvoiceForFec($eInvoice['id']), \payment\PaymentLib::getById($ePayment['id'])];

	}

	/** Faux quand l'exercice commence dans le mois du jour : il n'y a alors aucun mois d'avance à éprouver. */
	private function requireAdvanceMonth(): bool {

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		return $this->getPaymentMonth() < $this->getDocumentMonth();

	}

	/** Le mois du document : celui du jour. */
	private function getDocumentMonth(): string {

		return substr(\Clock::date(), 0, 7).'-01';

	}

	/** Le mois du règlement d'avance : le premier de l'exercice. */
	private function getPaymentMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';

	}

	private function import(string $type, string $from, string $direction = \invoicing\Invoicing::OUT): bool {

		$this->setAdminOnline();

		return ImportLib::do($this->getStructureAccounting(), $type, $from, $this->getRegister(), $direction);

	}

	private function countOperations(): int {

		return \journal\Operation::model()->count();

	}

	/** Les dates distinctes des lignes d'une pièce. */
	private function getOperationDates(string $hash): array {

		return array_values(array_unique(\journal\Operation::model()
			->select(['date'])
			->whereHash($hash)
			->getCollection()
			->getColumn('date')));

	}

	private function getLetterings(array $hashes): array {

		return \journal\Operation::model()
			->select(['id', 'lettering'])
			->whereHash('IN', $hashes)
			->whereLettering('!=', NULL)
			->getCollection()
			->getColumn('lettering');

	}

}
?>
