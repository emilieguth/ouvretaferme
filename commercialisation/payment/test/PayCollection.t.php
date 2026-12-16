<?php
namespace payment;

/**
 * Le geste groupé « Payé » des listes de ventes et de factures demande la date de paiement.
 *
 * Il datait jusqu'ici chaque règlement du jour du geste (`PaymentTransactionLib::updatePaid()`). Une
 * structure a ainsi marqué payées le 19/07/2026, en une fois, des ventes livrées en 2025 : leurs
 * espèces sont entrées dans son cahier de caisse en 2026, puis dans l'exercice 2026, alors que ces
 * ventes étaient déjà comptées en 2025. Le geste ouvre désormais un panneau qui demande la date
 * (demandé le 22/11/2026, puis pour les factures le même jour), et ne porte que sur des pièces d'un même
 * mois.
 *
 * Lancement : dev/test package=payment file=PayCollection
 */
class PayCollectionTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new PaymentModel();
	}

	public function init(): void {

		parent::init();

		// `SaleLib::create()` et `CustomerLib::create()` signent leurs lignes de l'utilisateur connecté.
		\user\ConnectionLib::setOnline($this->getAdmin());

	}

	public function tearDown(): void {

		parent::tearDown();

		MethodLib::deleteCache($this->eStructure);

	}

	public function testTheChosenDateIsThePaymentDate(): void {

		$paidAt = date('Y-m-d', strtotime(\Clock::date().' -40 days'));

		$eSale = $this->createSale();

		PaymentTransactionLib::updatePaid(\selling\SaleLib::getById($eSale['id']), [], $paidAt);

		$ePayment = Payment::model()
			->select('status', 'paidAt', 'amountIncludingVat')
			->whereSale($eSale)
			->get();

		$this->assertEquals(Payment::PAID, $ePayment['status'], 'le règlement est payé');
		$this->assertEquals($paidAt, $ePayment['paidAt'], 'le règlement est daté du jour choisi, et non du jour du geste');
		$this->assertEquals(12.0, $ePayment['amountIncludingVat'], 'il règle tout le prix');
		$this->assertEquals($paidAt, \selling\SaleLib::getById($eSale['id'])['paidAt'], 'la vente aussi');

	}

	public function testWithoutDateTheGestureStaysOfTheDay(): void {

		$eSale = $this->createSale();

		PaymentTransactionLib::updatePaid(\selling\SaleLib::getById($eSale['id']));

		$this->assertEquals(\Clock::date(), \selling\SaleLib::getById($eSale['id'])['paidAt'], 'les autres appelants gardent le jour du geste');

	}

	public function testSalesOfSeveralMonthsAreCounted(): void {

		$this->assertEquals(1, PaymentPageLib::getPayCollectionMonths($this->sales(['2026-11-19', '2026-11-02', '2026-11-30'])), 'trois jours d\'un même mois en font un');
		$this->assertEquals(2, PaymentPageLib::getPayCollectionMonths($this->sales(['2026-10-31', '2026-11-01'])), 'deux jours qui se suivent sur deux mois en font deux');
		$this->assertEquals(2, PaymentPageLib::getPayCollectionMonths($this->sales(['2025-11-15', '2026-11-15'])), 'le même mois de deux années en fait deux');

	}

	public function testThePanelOffersTheSaleDayOnlyWhenItIsShared(): void {

		$past = date('Y-m-d', strtotime(\Clock::date().' -3 days'));
		$future = date('Y-m-d', strtotime(\Clock::date().' +3 days'));

		$this->assertTrue($this->offersSaleDay([$past, $past]), 'des ventes d\'un même jour passé proposent ce jour');
		$this->assertFalse($this->offersSaleDay([$past, date('Y-m-d', strtotime($past.' -1 day'))]), 'des ventes de deux jours n\'en proposent aucun');
		$this->assertFalse($this->offersSaleDay([$future]), 'une vente à venir ne propose pas son jour, qui serait dans le futur');

	}

	public function testInvoicesAreCountedByTheirDateAndPostedToTheirPage(): void {

		$cInvoice = new \Collection([
			1 => new \selling\Invoice(['id' => 1, 'date' => '2026-10-31', 'number' => 'FA1', 'profile' => \selling\Invoice::FINAL, 'priceIncludingVat' => 10.0, 'cPayment' => new \Collection()]),
			2 => new \selling\Invoice(['id' => 2, 'date' => '2026-11-01', 'number' => 'FA2', 'profile' => \selling\Invoice::FINAL, 'priceIncludingVat' => 10.0, 'cPayment' => new \Collection()]),
		]);

		$this->assertEquals(2, PaymentPageLib::getPayCollectionMonths($cInvoice), 'deux factures de deux mois en font deux, lues à leur date');

		$html = PaymentTransactionUi::updatePaymentStatusCollection($cInvoice)->body;

		$this->assertTrue(str_contains($html, 'data-ajax-form="/selling/invoice:doUpdatePaymentStatusCollection"'), 'le panneau des factures poste vers la page des factures');

	}

	private function offersSaleDay(array $dates): bool {

		$html = PaymentTransactionUi::updatePaymentStatusCollection($this->sales($dates))->body;

		$this->assertTrue(str_contains($html, encode('Payment.setPaidAt(this, "'.\Clock::date().'")')), 'témoin : le panneau propose toujours aujourd\'hui');

		return str_contains($html, s("Le jour de la vente"));

	}

	private function sales(array $dates): \Collection {

		$cSale = new \Collection();

		foreach($dates as $position => $date) {
			$cSale[$position + 1] = new \selling\Sale(['id' => $position + 1, 'deliveredAt' => $date, 'document' => $position + 1, 'profile' => \selling\Sale::SALE, 'preparationStatus' => \selling\Sale::DELIVERED, 'compositionEndAt' => NULL, 'priceExcludingVat' => 10.0, 'priceIncludingVat' => 10.0, 'cPayment' => new \Collection()]);
		}

		return $cSale;

	}

	/** Une vente du décor de 12 € en espèces, portée par une seule prestation, au règlement non payé. */
	private function createSale(): \selling\Sale {

		$eCustomer = new \selling\Customer([
			'structure' => \structure\StructureLib::getById($this->eStructure['id']),
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'name' => 'Client du décor de paiement groupé '.uniqid(),
			'firstName' => 'Décor',
			'lastName' => 'Paiement groupé',
			'email' => 'pay-collection-ai-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\CustomerLib::create($eCustomer);

		$eSale = new \selling\Sale([
			'structure' => $this->eStructure,
			'profile' => \selling\Sale::SALE,
			'customer' => \selling\CustomerLib::getById($eCustomer['id']),
			'type' => \selling\Customer::PRIVATE,
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => \selling\Sale::NORMAL,
			'preparationStatus' => \selling\Sale::DRAFT,
			'deliveredAt' => \Clock::date(),
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		\selling\SaleLib::create($eSale);

		$fw = new \FailWatch();

		$cItem = \selling\ItemLib::buildFromInput($eSale, [
			'product' => [''], 'nature' => [\selling\Item::SERVICE], 'organic' => [\product\Product::NO], 'qualities' => [[]],
			'name' => ['Prestation'], 'packaging' => [''], 'locked' => [\selling\Item::PRICE], 'unit' => [''],
			'unitPrice' => [12.0], 'unitPriceDiscount' => [''], 'number' => [1], 'price' => [''], 'vatRate' => [20.0],
		], TRUE);

		$this->assertTrue($fw->ok(), 'la prestation du décor se construit : '.json_encode($fw->get()));

		\selling\ItemLib::createCollection($eSale, $cItem);

		PaymentTransactionLib::createForTransaction(\selling\SaleLib::getById($eSale['id']), new Payment([
			'method' => MethodLib::getByFqn($this->eStructure, MethodLib::CASH),
			'status' => Payment::NOT_PAID,
			'amountIncludingVat' => NULL,
			'paidAt' => NULL,
		]));

		$this->assertEquals(\selling\Sale::NOT_PAID, \selling\SaleLib::getById($eSale['id'])['paymentStatus'], 'la vente du décor attend son paiement');

		return $eSale;

	}

}
?>
