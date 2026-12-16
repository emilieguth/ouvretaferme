<?php
namespace payment;

/**
 * Une vente dont les règlements payés se compensent à zéro n'est pas réglée (chantier AMAP, lot D2,
 * arbitré le 04/10).
 *
 * `PaymentTransactionLib::recalculate()` comptait jusqu'ici une vente portant au moins un règlement
 * payé comme réglée en partie dès que le net restait sous le prix, net nul compris : une vente
 * remboursée en totalité s'affichait « Partiellement payé, 0,00 € ». C'est le remboursement d'une
 * vente débitée par la cagnotte (`amap\SaleLib::refundWallet()`) qui l'a fait voir, mais la règle
 * vaut pour toute vente, et deux cas réels de la base de dev la portent :
 * - la vente 343774, réglée 6 € par Stripe puis remboursée de 6 € en espèces ;
 * - la vente 24993, un virement de 0 € enregistré payé.
 *
 * Non réglée, elle rend ce que rend une vente sans règlement payé : ni montant réglé, ni date de
 * règlement (retour du 04/10 sur l'affichage « Non payé le 04/10/2026 »).
 *
 * Les bords ne bougent pas : un net entre zéro et le prix reste réglé en partie, un net égal au prix
 * reste réglé, et une vente à prix nul qu'un règlement de 0 € solde reste réglée.
 *
 * Lancement : dev/test package=payment file=RecalculateNetZero
 */
class RecalculateNetZeroTest extends \dev\ApiTest {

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

	public function testRefundedInFullIsNotPaid(): void {

		$eSale = $this->createSale(6.0);

		$this->pay($eSale, 6.0);
		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($eSale), 'le décor règle la vente');

		$this->pay($eSale, -6.0);

		$this->assertEquals(\selling\Sale::NOT_PAID, $this->paymentStatus($eSale), 'une vente remboursée en totalité reste réglée en partie (cas de la vente 343774)');
		$this->assertNotPaidLeavesNothing($eSale, 'une vente remboursée en totalité (cas de la vente 343774)');

	}

	/**
	 * Remboursée en totalité, la vente attend encore son prix, et ses règlements le disent à l'import des ventes
	 * (`\preaccounting\ResumeLib`, « Partiel ») sans lire son montant réglé NULL comme un nombre : PHP le refuse à
	 * `abs()` (Deprecated, TypeError à venir). Cas révélé par le retour d'une part de cagnotte d'abonnement
	 * (`\pass\PassLib::refundWallet()`).
	 */
	public function testRefundedInFullLeavesItsPriceToPay(): void {

		$eSale = $this->createSale(6.0);

		$this->pay($eSale, 6.0);
		$this->pay($eSale, -6.0);

		// La vente de chaque règlement, avec ce que l'écart lit d'elle
		$properties = Payment::getSelection();
		$properties['sale'] = ['priceIncludingVat', 'paymentAmount'];

		$cPayment = Payment::model()
			->select($properties)
			->whereSale($eSale)
			->getCollection();

		$this->assertEquals(2, $cPayment->count(), 'le décor porte le règlement et son remboursement');

		$deprecations = [];
		set_error_handler(function(int $errno, string $message) use(&$deprecations): bool {
			$deprecations[] = $message;
			return TRUE;
		}, E_DEPRECATED);

		$remaining = [];

		try {
			foreach($cPayment as $ePayment) {
				$remaining[] = $ePayment->getAccountingRemaining();
			}
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $deprecations, 'le montant réglé NULL se lit sans passer NULL à abs()');
		$this->assertEquals([6.0, 6.0], $remaining, 'chaque règlement dit le prix entier encore attendu');

	}

	public function testZeroPaymentIsNotPaid(): void {

		$eSale = $this->createSale(789.78);

		$this->pay($eSale, 0.0);

		$this->assertEquals(\selling\Sale::NOT_PAID, $this->paymentStatus($eSale), 'un règlement de 0 € compte comme un règlement partiel (cas de la vente 24993)');
		$this->assertNotPaidLeavesNothing($eSale, 'une vente réglée par 0 € (cas de la vente 24993)');

	}

	public function testPartialNetStaysPartial(): void {

		$eSale = $this->createSale(6.0);

		$this->pay($eSale, 0.01);

		$this->assertEquals(\selling\Sale::PARTIAL_PAID, $this->paymentStatus($eSale), 'un net d\'un centime n\'est plus réglé en partie');

		$this->pay($eSale, 5.98);

		$this->assertEquals(\selling\Sale::PARTIAL_PAID, $this->paymentStatus($eSale), 'un net d\'un centime sous le prix n\'est plus réglé en partie');

	}

	public function testFullNetStaysPaid(): void {

		$eSale = $this->createSale(6.0);

		$this->pay($eSale, 6.0);
		$this->pay($eSale, -2.0);
		$this->pay($eSale, 2.0);

		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($eSale), 'un net égal au prix n\'est plus réglé');
		$this->assertEquals(6.0, $this->read($eSale)['paymentAmount'], 'un net égal au prix ne porte plus son montant réglé');
		$this->assertEquals(\Clock::date(), $this->read($eSale)['paidAt'], 'un net égal au prix ne porte plus sa date de règlement');

	}

	public function testZeroPriceZeroPaymentStaysPaid(): void {

		$eSale = $this->createSale(0.0);

		$this->pay($eSale, 0.0);

		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($eSale), 'une vente à prix nul soldée par un règlement de 0 € n\'est plus réglée');

	}

	/** Une vente du décor au prix voulu, portée par une seule prestation. */
	private function createSale(float $price): \selling\Sale {

		$eCustomer = new \selling\Customer([
			'structure' => \structure\StructureLib::getById($this->eStructure['id']),
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'name' => 'Client du décor de net nul '.uniqid(),
			'firstName' => 'Décor',
			'lastName' => 'Net nul',
			'email' => 'recalculate-net-zero-ai-'.uniqid().'@example.org',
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

		// Le prix se calcule depuis les articles à chaque écriture de la vente, celle du statut de
		// règlement comprise : il vient donc d'une prestation, et non d'une valeur posée sur la vente.
		$fw = new \FailWatch();

		$cItem = \selling\ItemLib::buildFromInput($eSale, [
			'product' => [''], 'nature' => [\selling\Item::SERVICE], 'organic' => [\product\Product::NO], 'qualities' => [[]],
			'name' => ['Prestation'], 'packaging' => [''], 'locked' => [\selling\Item::PRICE], 'unit' => [''],
			'unitPrice' => [$price], 'unitPriceDiscount' => [''], 'number' => [1], 'price' => [''], 'vatRate' => [20.0],
		], TRUE);

		$this->assertTrue($fw->ok(), 'la prestation du décor se construit : '.json_encode($fw->get()));

		\selling\ItemLib::createCollection($eSale, $cItem);

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals($price, $eSale['priceIncludingVat'], 'la vente du décor porte le prix voulu');

		return $eSale;

	}

	/** Un règlement payé, chacun passant par `PaymentLib::create()` qui recalcule la vente. */
	private function pay(\selling\Sale $eSale, float $amount): void {

		PaymentTransactionLib::createForTransaction(\selling\SaleLib::getById($eSale['id']), new Payment([
			'method' => $this->method(),
			'status' => Payment::PAID,
			'amountIncludingVat' => $amount,
			'paidAt' => \Clock::date(),
		]));

	}

	private function method(): Method {
		return MethodLib::getByFqn($this->eStructure, MethodLib::CASH);
	}

	private function paymentStatus(\selling\Sale $eSale): ?string {
		return $this->read($eSale)['paymentStatus'];
	}

	private function read(\selling\Sale $eSale): \selling\Sale {

		return \selling\Sale::model()
			->select(['paymentStatus', 'paymentAmount', 'paidAt'])
			->whereId($eSale['id'])
			->get();

	}

	/**
	 * Une vente non réglée par un net nul se lit comme une vente qui n'a jamais eu de règlement :
	 * ni montant réglé, ni date de règlement, que l'écran afficherait en « Non payé le … ».
	 */
	private function assertNotPaidLeavesNothing(\selling\Sale $eSale, string $case): void {

		$eSaleRead = $this->read($eSale);

		$this->assertEquals(NULL, $eSaleRead['paymentAmount'], $case.' garde un montant réglé, là où une vente sans règlement n\'en porte pas');
		$this->assertEquals(NULL, $eSaleRead['paidAt'], $case.' garde une date de règlement');

	}

}
?>
