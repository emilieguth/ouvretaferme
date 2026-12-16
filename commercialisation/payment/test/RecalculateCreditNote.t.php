<?php
namespace payment;

/**
 * Le statut de règlement d'un document négatif, un avoir, se lit dans le sens du document
 * (`PaymentTransactionLib::recalculate()`).
 *
 * Un avoir se rembourse en négatif. Comparés sans le signe, -10,04 € remboursés sur un avoir de -40,04 € passaient
 * pour un trop-perçu, puisque -10,04 > -40,04 : c'est le statut de la facture d'avoir 72862 de la base de dev,
 * remboursée en partie depuis la fiche d'un abonnement, et de la facture d'avoir 71851 (-3,33 € sur -20,00 €). Le
 * remboursement partiel d'un avoir étant ouvert, ce cas devient courant. Les montants attendus sont ceux de 72862.
 * La vente et la facture passent par le même calcul : le décor est une vente, plus simple à poser.
 *
 * Régimes : le statut de règlement ne lit ni le mode de tenue, ni l'assujettissement, ni l'engagement (lu dans
 * `recalculate()`) : un seul décor suffit.
 *
 * Lancement : dev/test package=payment file=RecalculateCreditNote
 */
class RecalculateCreditNoteTest extends \dev\ApiTest {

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

	public function testPartiallyRefundedIsPartiallyPaid(): void {

		$eSale = $this->createSale(-40.04);

		$this->pay($eSale, -10.04);

		$this->assertEquals(\selling\Sale::PARTIAL_PAID, $this->paymentStatus($eSale), 'un avoir remboursé en partie passe pour un trop-perçu (cas de 72862)');
		$this->assertEquals(-10.04, $this->read($eSale)['paymentAmount'], 'le montant remboursé');

	}

	public function testRefundedInFullIsPaid(): void {

		$eSale = $this->createSale(-40.04);

		$this->pay($eSale, -10.04);
		$this->pay($eSale, -30.00);

		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($eSale), 'un avoir remboursé en entier n\'est plus réglé');

	}

	public function testRefundedBeyondIsOverpaid(): void {

		$eSale = $this->createSale(-40.04);

		$this->pay($eSale, -50.00);

		$this->assertEquals(\selling\Sale::OVERPAID, $this->paymentStatus($eSale), 'un avoir remboursé au-delà de son montant n\'est plus un trop-perçu');

	}

	public function testZeroRefundIsNotPaid(): void {

		$eSale = $this->createSale(-40.04);

		$this->pay($eSale, 0.0);

		$this->assertEquals(\selling\Sale::NOT_PAID, $this->paymentStatus($eSale), 'un avoir remboursé de 0 € passe pour un trop-perçu');
		$this->assertEquals(NULL, $this->read($eSale)['paymentAmount'], 'un avoir remboursé de 0 € garde un montant réglé');

	}

	/** Une vente du décor au prix voulu, portée par une seule prestation. */
	private function createSale(float $price): \selling\Sale {

		$eCustomer = new \selling\Customer([
			'structure' => \structure\StructureLib::getById($this->eStructure['id']),
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'name' => 'Client du décor d\'avoir '.uniqid(),
			'firstName' => 'Décor',
			'lastName' => 'Avoir',
			'email' => 'recalculate-credit-note-ai-'.uniqid().'@example.org',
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

}
?>
