<?php
namespace selling;

/**
 * Le critère de règlement de la liste des ventes (`SaleLib::getSalesByStructure()`). À payer
 * (`SaleLib::SEARCH_TO_PAY`) réunit ce qui attend encore un règlement : sans état, non payé, payé en partie,
 * en échec. Les adresses gardées des critères qu'il remplace rendent ce qu'elles rendaient : Non payé les
 * ventes sans état ou non payées, Payé partiellement les seules ventes payées en partie.
 *
 * Payé et À payer ne retiennent que des ventes, et À payer pas une vente annulée. Remboursé et À rembourser
 * (`SaleLib::SEARCH_REFUNDED`, `SaleLib::SEARCH_TO_REFUND`) leur répondent pour les avoirs. Une vente annulée que ses
 * règlements laissent créditrice est un trop-perçu.
 *
 * Une vente facturée se règle sur sa facture et garde l'état qu'elle avait avant : le critère lit alors
 * celui de la facture.
 *
 * Lancement : dev/test package=selling file=SalePaymentStatusSearch
 */
class SalePaymentStatusSearchTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	private Customer $eCustomer;

	public function setUp(): void {

		parent::setUp();

		// Un nom que la base ne connaît pas : la recherche par client borne chaque cas aux ventes qu'il pose.
		$this->eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'destination' => Customer::COLLECTIVE,
			'name' => 'Zr'.strtr(uniqid(), '0123456789', 'ghijklmnop').' règlement',
			'email' => 'sale-payment-status-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		CustomerLib::create($this->eCustomer);

	}

	/**
	 * Une vente livrée du client, dans l'état de règlement voulu. Sans `build()` ni `SaleLib::create()` : l'état
	 * de règlement est un calcul des règlements (`PaymentTransactionLib::recalculate()`), que le test pose tel
	 * quel pour éprouver la recherche seule.
	 */
	private function createSaleWithStatus(?string $paymentStatus, Invoice $eInvoice = new Invoice(), float $price = 10.00, ?float $paymentAmount = NULL, string $preparationStatus = Sale::DELIVERED): Sale {

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'customer' => $this->eCustomer,
			'profile' => Sale::SALE,
			'type' => Sale::PRIVATE,
			'taxes' => Sale::INCLUDING,
			'hasVat' => FALSE,
			'items' => 1,
			'preparationStatus' => $preparationStatus,
			'priceExcludingVat' => $price,
			'priceIncludingVat' => $price,
			'deliveredAt' => \Clock::date(),
			'paymentStatus' => $paymentStatus,
			'paymentAmount' => $paymentAmount,
			'invoice' => $eInvoice,
		]);

		Sale::model()->insert($eSale);

		return $eSale;

	}

	/**
	 * Une facture du client dans l'état de règlement voulu, écrite à plat pour la même raison que la vente.
	 */
	private function createInvoiceWithStatus(?string $paymentStatus, float $price = 10.00): Invoice {

		$eInvoice = new Invoice([
			'structure' => $this->eStructure,
			'customer' => $this->eCustomer,
			'number' => 'ZR-'.uniqid(),
			'profile' => Invoice::FINAL,
			'sales' => [],
			'taxes' => Invoice::INCLUDING,
			'hasVat' => FALSE,
			'vatByRate' => [],
			'vat' => 0.0,
			'priceExcludingVat' => $price,
			'priceIncludingVat' => $price,
			'netPriceIncludingVat' => $price,
			'status' => Invoice::GENERATED,
			'date' => \Clock::date(),
			'paymentStatus' => $paymentStatus,
		]);

		Invoice::model()->insert($eInvoice);

		return $eInvoice;

	}

	/**
	 * Un règlement payé de la vente, écrit à plat : la recherche ne lit que son montant et son état, que
	 * `PaymentTransactionLib` calculerait d'une saisie au panneau de règlement.
	 */
	private function createPayment(Sale $eSale, float $amount): void {

		$eMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new Customer())->first();

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::SALE,
			'sale' => $eSale,
			'customer' => $this->eCustomer,
			'structure' => $this->eStructure,
			'amountIncludingVat' => $amount,
			'method' => $eMethod,
			'methodName' => $eMethod['name'],
			'status' => \payment\Payment::PAID,
			'paidAt' => \Clock::date(),
		]);

		\payment\Payment::model()->insert($ePayment);

	}

	private function searchIds(string $paymentStatus): array {

		$search = new \Search([
			'customerName' => $this->eCustomer['name'],
			'paymentStatus' => $paymentStatus,
		]);

		$ids = SaleLib::getSalesByStructure($this->eStructure, search: $search)->getIds();
		sort($ids);

		return $ids;

	}

	private function getIds(Sale ...$sales): array {

		$ids = array_map(fn(Sale $eSale) => $eSale['id'], $sales);
		sort($ids);

		return $ids;

	}

	public function testToPayRetainsWhatAwaitsPayment(): void {

		$eSaleNone = $this->createSaleWithStatus(NULL);
		$eSaleNotPaid = $this->createSaleWithStatus(Sale::NOT_PAID);
		$eSalePartial = $this->createSaleWithStatus(Sale::PARTIAL_PAID);
		$eSaleFailed = $this->createSaleWithStatus(Sale::FAILED);
		$this->createSaleWithStatus(Sale::PAID);
		$this->createSaleWithStatus(Sale::OVERPAID);
		$this->createSaleWithStatus(Sale::NEVER_PAID);

		$this->assertEquals($this->getIds($eSaleNone, $eSaleNotPaid, $eSalePartial, $eSaleFailed), $this->searchIds(SaleLib::SEARCH_TO_PAY), 'À payer retient les ventes sans état, non payées, payées en partie et en échec, et elles seules');

	}

	public function testPaidStaysPaid(): void {

		$this->createSaleWithStatus(NULL);
		$this->createSaleWithStatus(Sale::NOT_PAID);
		$this->createSaleWithStatus(Sale::PARTIAL_PAID);
		$this->createSaleWithStatus(Sale::FAILED);
		$eSalePaid = $this->createSaleWithStatus(Sale::PAID);

		$this->assertEquals($this->getIds($eSalePaid), $this->searchIds(Sale::PAID), 'Payé ne retient que les ventes payées');

	}

	/**
	 * Une vente ordinaire réglée est payée, avec ou sans avoir face à elle : l'avoir remboursé passe sous Remboursé, sur
	 * la vente comme sur sa facture, et la vente reste sous Payé.
	 */
	public function testPaidLeavesOutCreditNotes(): void {

		$eSalePaid = $this->createSaleWithStatus(Sale::PAID);
		$eSaleInvoicePaid = $this->createSaleWithStatus(NULL, $this->createInvoiceWithStatus(Invoice::PAID));
		$eSaleCreditRefunded = $this->createSaleWithStatus(Sale::PAID, price: -10.00);
		$eSaleCreditInvoiceRefunded = $this->createSaleWithStatus(NULL, $this->createInvoiceWithStatus(Invoice::PAID, price: -10.00), price: -10.00);

		$this->assertEquals($this->getIds($eSalePaid, $eSaleInvoicePaid), $this->searchIds(Sale::PAID), 'Payé retient les ventes réglées, sur la vente ou sur sa facture, et aucun avoir');
		$this->assertEquals($this->getIds($eSaleCreditRefunded, $eSaleCreditInvoiceRefunded), $this->searchIds(SaleLib::SEARCH_REFUNDED), 'Remboursé retient les avoirs réglés, et aucune vente');

	}

	/**
	 * Une vente annulée n'attend plus rien du client : À payer l'écarte, sans règlement comme à l'acompte rendu, et garde
	 * la vente livrée non payée.
	 */
	public function testToPayLeavesOutCanceledSales(): void {

		$eSaleNotPaid = $this->createSaleWithStatus(Sale::NOT_PAID);
		$this->createSaleWithStatus(Sale::NOT_PAID, preparationStatus: Sale::CANCELED);

		$eSaleCanceledRefunded = $this->createSaleWithStatus(Sale::PARTIAL_PAID, preparationStatus: Sale::CANCELED);
		$this->createPayment($eSaleCanceledRefunded, 20.00);
		$this->createPayment($eSaleCanceledRefunded, -20.00);

		$this->assertEquals($this->getIds($eSaleNotPaid), $this->searchIds(SaleLib::SEARCH_TO_PAY), 'À payer garde la vente livrée non payée et écarte les ventes annulées');
		$this->assertEquals([], $this->searchIds(Sale::OVERPAID), 'l\'annulée dont l\'acompte est rendu en entier n\'est pas un trop-perçu');

	}

	/**
	 * À rembourser réunit les avoirs non annulés qui attendent leur remboursement : sans état, non remboursés, remboursés en
	 * partie, sur l'avoir comme sur sa facture d'avoir.
	 */
	public function testToRefundRetainsWhatAwaitsRefund(): void {

		$eSaleCreditNone = $this->createSaleWithStatus(NULL, price: -10.00);
		$eSaleCreditNotPaid = $this->createSaleWithStatus(Sale::NOT_PAID, price: -10.00);
		$eSaleCreditPartial = $this->createSaleWithStatus(Sale::PARTIAL_PAID, price: -10.00, paymentAmount: -4.00);
		$eSaleCreditInvoice = $this->createSaleWithStatus(NULL, $this->createInvoiceWithStatus(NULL, price: -10.00), price: -10.00);
		$this->createSaleWithStatus(Sale::PAID, price: -10.00);
		$this->createSaleWithStatus(NULL, price: -10.00, preparationStatus: Sale::CANCELED);
		$this->createSaleWithStatus(Sale::NOT_PAID);

		$this->assertEquals($this->getIds($eSaleCreditNone, $eSaleCreditNotPaid, $eSaleCreditPartial, $eSaleCreditInvoice), $this->searchIds(SaleLib::SEARCH_TO_REFUND), 'À rembourser retient les avoirs à rembourser, et écarte l\'avoir remboursé, l\'avoir annulé et la vente non payée');

		$cSale = SaleLib::getByIds([$eSaleCreditNone['id'], $eSaleCreditInvoice['id']]);
		SaleLib::fillPaymentStatusShown($cSale);

		$this->assertEquals([Sale::NOT_PAID, Sale::NOT_PAID], $cSale->getColumn('paymentStatusShown'), 'la colonne Règlement dit l\'avoir à rembourser, sur l\'avoir comme sur sa facture');

	}

	/**
	 * Un avoir regroupé dans une facture positive se règle avec elle : il est à payer, ni la recherche À rembourser ni
	 * la colonne Règlement ne le disent à rembourser.
	 */
	public function testCreditNoteInPositiveInvoiceIsToPay(): void {

		$eSaleCredit = $this->createSaleWithStatus(NULL, $this->createInvoiceWithStatus(NULL, price: 30.00), price: -10.00);

		$this->assertEquals([], $this->searchIds(SaleLib::SEARCH_TO_REFUND), 'À rembourser écarte l\'avoir d\'une facture positive');
		$this->assertEquals($this->getIds($eSaleCredit), $this->searchIds(SaleLib::SEARCH_TO_PAY), 'À payer le retient, avec sa facture');

		$cSale = SaleLib::getByIds([$eSaleCredit['id']]);
		SaleLib::fillPaymentStatusShown($cSale);

		$this->assertEquals(NULL, $cSale->first()['paymentStatusShown'], 'la colonne Règlement dit l\'état de la facture');

	}

	/**
	 * La liste des factures suit la même règle : Payé retient la facture réglée et pas la facture d'avoir remboursée,
	 * que Remboursé retrouve.
	 */
	public function testInvoicePaidLeavesOutCreditNotes(): void {

		$eInvoicePaid = $this->createInvoiceWithStatus(Invoice::PAID);
		$eInvoiceCreditRefunded = $this->createInvoiceWithStatus(Invoice::PAID, price: -10.00);

		$searchInvoiceIds = fn(string $paymentStatus) => InvoiceLib::getByStructure($this->eStructure, search: new \Search([
			'ids' => $eInvoicePaid['id'].','.$eInvoiceCreditRefunded['id'],
			'paymentStatus' => $paymentStatus,
		]))[0]->getIds();

		$this->assertEquals([$eInvoicePaid['id']], $searchInvoiceIds(Invoice::PAID), 'Payé retient la facture réglée, et pas la facture d\'avoir');
		$this->assertEquals([$eInvoiceCreditRefunded['id']], $searchInvoiceIds(SaleLib::SEARCH_REFUNDED), 'Remboursé retient la facture d\'avoir réglée');

	}

	/**
	 * Non payé et Payé partiellement ne retiennent que des factures, À rembourser que des factures d'avoir qui attendent
	 * leur remboursement, et la colonne Règlement dit À rembourser sur une facture d'avoir sans règlement.
	 */
	public function testInvoiceToRefundRetainsCreditNotes(): void {

		$eInvoiceNotPaid = $this->createInvoiceWithStatus(Invoice::NOT_PAID);
		$eInvoicePartial = $this->createInvoiceWithStatus(Invoice::PARTIAL_PAID);
		$eInvoiceCreditNotPaid = $this->createInvoiceWithStatus(Invoice::NOT_PAID, price: -10.00);
		$eInvoiceCreditPartial = $this->createInvoiceWithStatus(Invoice::PARTIAL_PAID, price: -10.00);
		$eInvoiceCreditRefunded = $this->createInvoiceWithStatus(Invoice::PAID, price: -10.00);

		$searchInvoiceIds = function(string $paymentStatus) use($eInvoiceNotPaid, $eInvoicePartial, $eInvoiceCreditNotPaid, $eInvoiceCreditPartial, $eInvoiceCreditRefunded): array {

			$ids = InvoiceLib::getByStructure($this->eStructure, search: new \Search([
				'ids' => implode(',', [$eInvoiceNotPaid['id'], $eInvoicePartial['id'], $eInvoiceCreditNotPaid['id'], $eInvoiceCreditPartial['id'], $eInvoiceCreditRefunded['id']]),
				'paymentStatus' => $paymentStatus,
			]))[0]->getIds();
			sort($ids);

			return $ids;

		};

		$this->assertEquals([$eInvoiceNotPaid['id']], $searchInvoiceIds(Invoice::NOT_PAID), 'Non payé écarte la facture d\'avoir');
		$this->assertEquals([$eInvoicePartial['id']], $searchInvoiceIds(Invoice::PARTIAL_PAID), 'Payé partiellement écarte la facture d\'avoir remboursée en partie');
		$this->assertEquals([$eInvoiceCreditNotPaid['id'], $eInvoiceCreditPartial['id']], $searchInvoiceIds(SaleLib::SEARCH_TO_REFUND), 'À rembourser retient les factures d\'avoir qui attendent leur remboursement');

		$cInvoice = new \Collection([
			$eInvoiceNotPaid['id'] => $eInvoiceNotPaid,
			$eInvoiceCreditNotPaid['id'] => $eInvoiceCreditNotPaid,
			$eInvoiceCreditPartial['id'] => $eInvoiceCreditPartial,
		]);
		InvoiceLib::fillPaymentStatusShown($cInvoice);

		$this->assertEquals([NULL, Invoice::NOT_PAID, NULL], $cInvoice->makeArray(fn(Invoice $eInvoice) => $eInvoice['paymentStatusShown']), 'la colonne Règlement dit À rembourser sur la facture d\'avoir sans règlement');

	}

	/**
	 * Une vente annulée qui garde de l'argent, un acompte de 20 € dont 10 € seulement ont été rendus, est un
	 * trop-perçu. Une annulée réglée en entier garde son état Payé.
	 */
	public function testOverpaidRetainsCanceledSaleHoldingMoney(): void {

		$eSaleCanceledHolding = $this->createSaleWithStatus(Sale::PARTIAL_PAID, preparationStatus: Sale::CANCELED);
		$this->createPayment($eSaleCanceledHolding, 20.00);
		$this->createPayment($eSaleCanceledHolding, -10.00);

		$eSaleCanceledPaid = $this->createSaleWithStatus(Sale::PAID, preparationStatus: Sale::CANCELED);
		$this->createPayment($eSaleCanceledPaid, 10.00);

		$eSaleOverpaid = $this->createSaleWithStatus(Sale::OVERPAID);

		$this->assertEquals($this->getIds($eSaleCanceledHolding, $eSaleOverpaid), $this->searchIds(Sale::OVERPAID), 'Trop-perçu retient la vente en trop-perçu et l\'annulée créditrice');
		$this->assertEquals($this->getIds($eSaleCanceledPaid), $this->searchIds(Sale::PAID), 'l\'annulée réglée en entier reste sous Payé');

		$cSale = SaleLib::getByIds([$eSaleCanceledHolding['id'], $eSaleCanceledPaid['id'], $eSaleOverpaid['id']]);
		SaleLib::fillPaymentStatusShown($cSale);

		$this->assertEquals([Sale::OVERPAID, NULL, NULL], $cSale->makeArray(fn(Sale $eSale) => $eSale['paymentStatusShown']), 'la colonne Règlement dit Trop-perçu pour l\'annulée créditrice, comme sa puce, et laisse les autres dire leur état');
		$this->assertEquals(10.0, $cSale->find(fn(Sale $eSale) => $eSale->is($eSaleCanceledHolding))->first()['overpaidShown'], 'et la chiffre de ce que ses règlements gardent');

	}

	/**
	 * Une vente facturée garde l'état d'avant sa facture : À payer lit celui de la facture, des deux côtés.
	 */
	public function testToPayReadsTheInvoice(): void {

		$eSaleInvoiceFailed = $this->createSaleWithStatus(Sale::PAID, $this->createInvoiceWithStatus(Invoice::FAILED));
		$eSaleInvoicePartial = $this->createSaleWithStatus(Sale::PAID, $this->createInvoiceWithStatus(Invoice::PARTIAL_PAID));
		$this->createSaleWithStatus(NULL, $this->createInvoiceWithStatus(Invoice::PAID));

		$this->assertEquals($this->getIds($eSaleInvoiceFailed, $eSaleInvoicePartial), $this->searchIds(SaleLib::SEARCH_TO_PAY), 'À payer retient une vente dont la facture attend son règlement, et écarte celle dont la facture est payée');

	}

	/**
	 * Un document négatif rend de l'argent au client : À payer l'écarte, remboursé en partie comme réglé à
	 * l'envers, sur la vente comme sur sa facture.
	 */
	public function testToPayLeavesOutNegativeDocuments(): void {

		$eSalePartial = $this->createSaleWithStatus(Sale::PARTIAL_PAID, price: 20.00, paymentAmount: 5.00);
		$this->createSaleWithStatus(Sale::PARTIAL_PAID, price: -40.04, paymentAmount: -10.04);
		$this->createSaleWithStatus(Sale::PARTIAL_PAID, price: -47.36, paymentAmount: 47.40);
		$this->createSaleWithStatus(NULL, $this->createInvoiceWithStatus(Invoice::PARTIAL_PAID, price: -40.04));

		$this->assertEquals($this->getIds($eSalePartial), $this->searchIds(SaleLib::SEARCH_TO_PAY), 'À payer retient la vente positive payée en partie, et écarte la vente négative remboursée en partie, celle réglée en positif et la vente dont la facture d\'avoir est remboursée en partie');

	}

	/**
	 * Les adresses gardées de Non payé et de Payé partiellement, qui ne se proposent plus, rendent ce qu'elles
	 * rendaient avant À payer.
	 */
	public function testKeptAddressesKeepTheirResult(): void {

		$eSaleNone = $this->createSaleWithStatus(NULL);
		$eSaleNotPaid = $this->createSaleWithStatus(Sale::NOT_PAID);
		$eSalePartial = $this->createSaleWithStatus(Sale::PARTIAL_PAID);
		$eSaleFailed = $this->createSaleWithStatus(Sale::FAILED);
		$this->createSaleWithStatus(Sale::PAID);

		$this->assertEquals($this->getIds($eSaleNone, $eSaleNotPaid), $this->searchIds(Sale::NOT_PAID), 'Non payé retient toujours les ventes sans état ou non payées');
		$this->assertEquals($this->getIds($eSalePartial), $this->searchIds(Sale::PARTIAL_PAID), 'Payé partiellement retient toujours les seules ventes payées en partie');
		$this->assertEquals($this->getIds($eSaleFailed), $this->searchIds(Sale::FAILED), 'Paiement en échec retient toujours les seules ventes en échec');

	}

}
