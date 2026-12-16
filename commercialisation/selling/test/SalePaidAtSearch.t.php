<?php
namespace selling;

/**
 * Le critère de mois de règlement de la liste des ventes (`SaleLib::getSalesByStructure()`, `paidAt`). Une vente
 * sort dans chaque mois où elle a reçu un règlement payé, à elle ou à sa facture quand elle est facturée : réglée en
 * deux fois sur deux mois, elle sort dans les deux. Un règlement non payé ne date rien.
 *
 * Lancement : dev/test package=selling file=SalePaidAtSearch
 */
class SalePaidAtSearchTest extends \catalog\CatalogFixtureTest {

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
			'name' => 'Zr'.strtr(uniqid(), '0123456789', 'ghijklmnop').' mois de règlement',
			'email' => 'sale-paid-at-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		CustomerLib::create($this->eCustomer);

	}

	/**
	 * Une vente livrée du client, écrite à plat sans `build()` : la recherche ne lit que ses règlements, que le test
	 * pose lui-même.
	 */
	private function createPaidSale(Invoice $eInvoice = new Invoice()): Sale {

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'customer' => $this->eCustomer,
			'profile' => Sale::SALE,
			'type' => Sale::PRIVATE,
			'taxes' => Sale::INCLUDING,
			'hasVat' => FALSE,
			'items' => 1,
			'preparationStatus' => Sale::DELIVERED,
			'priceExcludingVat' => 10.00,
			'priceIncludingVat' => 10.00,
			'deliveredAt' => '2026-10-15',
			'paymentStatus' => Sale::PAID,
			'invoice' => $eInvoice,
		]);

		Sale::model()->insert($eSale);

		return $eSale;

	}

	/**
	 * Une facture du client, écrite à plat pour la même raison que la vente.
	 */
	private function createInvoice(): Invoice {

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
			'priceExcludingVat' => 10.00,
			'priceIncludingVat' => 10.00,
			'netPriceIncludingVat' => 10.00,
			'status' => Invoice::GENERATED,
			'date' => '2026-10-15',
			'paymentStatus' => Invoice::PAID,
		]);

		Invoice::model()->insert($eInvoice);

		return $eInvoice;

	}

	/**
	 * Un règlement de la vente ou de la facture, écrit à plat sans `build()` : `PaymentTransactionLib` le
	 * calculerait d'une saisie au panneau de règlement, la recherche n'en lit que la cible, l'état et la date.
	 */
	private function createPayment(Sale|Invoice $eDocument, string $status, ?string $paidAt): void {

		$eMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new Customer())->first();

		$ePayment = new \payment\Payment([
			'source' => ($eDocument instanceof Sale) ? \payment\Payment::SALE : \payment\Payment::INVOICE,
			'sale' => ($eDocument instanceof Sale) ? $eDocument : new Sale(),
			'invoice' => ($eDocument instanceof Invoice) ? $eDocument : new Invoice(),
			'customer' => $this->eCustomer,
			'structure' => $this->eStructure,
			'amountIncludingVat' => 5.00,
			'method' => $eMethod,
			'methodName' => $eMethod['name'],
			'status' => $status,
			'paidAt' => $paidAt,
		]);

		\payment\Payment::model()->insert($ePayment);

	}

	private function searchIds(string $paidAt): array {

		$search = new \Search([
			'customerName' => $this->eCustomer['name'],
			'paidAt' => $paidAt,
		]);

		$ids = SaleLib::getSalesByStructure($this->eStructure, search: $search)->getIds();
		sort($ids);

		return $ids;

	}

	public function testPaidMonth(): void {

		$eSaleTwoMonths = $this->createPaidSale();
		$this->createPayment($eSaleTwoMonths, \payment\Payment::PAID, '2026-10-20');
		$this->createPayment($eSaleTwoMonths, \payment\Payment::PAID, '2026-11-03');

		$eSaleOctober = $this->createPaidSale();
		$this->createPayment($eSaleOctober, \payment\Payment::PAID, '2026-10-31');

		$eInvoice = $this->createInvoice();
		$eSaleInvoiced = $this->createPaidSale($eInvoice);
		$this->createPayment($eInvoice, \payment\Payment::PAID, '2026-11-30');

		$eSaleNotPaid = $this->createPaidSale();
		$this->createPayment($eSaleNotPaid, \payment\Payment::NOT_PAID, NULL);

		$november = [$eSaleTwoMonths['id'], $eSaleInvoiced['id']];
		sort($november);

		$october = [$eSaleTwoMonths['id'], $eSaleOctober['id']];
		sort($october);

		$this->assertEquals($november, $this->searchIds('2026-11'), 'novembre retient la vente réglée en deux fois et la vente réglée sur sa facture');
		$this->assertEquals($october, $this->searchIds('2026-10'), 'octobre retient aussi la vente réglée en deux fois, et le règlement du 31');
		$this->assertEquals([], $this->searchIds('2026-12'), 'aucun règlement en décembre, aucune vente');

	}

}
?>
