<?php
namespace payment;

/**
 * `PaymentLib::unpay()` et `PaymentLib::close()` écrivent par une condition d'état (`whereStatus()`,
 * `whereClosed()`) et l'id de l'élément reçu. Sur un élément vide, celui que rend `getById()` pour un
 * règlement introuvable, l'écriture n'était plus bornée que par l'état, et passait en échec chaque
 * règlement payé de la table, ou clôturait chaque règlement ouvert. C'est arrivé à la base de dev le
 * 26/11 : après une passe de tests, aucun règlement payé n'y restait.
 *
 * Les deux écritures refusent désormais un élément sans id, et le règlement témoin, payé et ouvert,
 * reste tel quel. Chaque méthode est jouée dans la transaction du test, défaite à la fin, pour qu'un
 * arbre sans la garde n'abime pas la base.
 *
 * Lancement : dev/test package=payment file=PaymentEmptyWrite
 */
class PaymentEmptyWriteTest extends \dev\ApiTest {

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

	public function testUnpayRefusesEmptyPayment(): void {

		$ePayment = $this->createPaid();

		try {
			PaymentLib::unpay(new Payment());
			$this->assertFail('unpay() a écrit sans id');
		} catch(\ElementException) {
			$this->assertPass();
		}

		$this->assertEquals([Payment::PAID, FALSE], $this->read($ePayment), 'le règlement témoin reste payé et ouvert');

		PaymentLib::unpay(PaymentLib::getById($ePayment['id']));

		$this->assertEquals([Payment::FAILED, FALSE], $this->read($ePayment), 'témoin, unpay() passe en échec le règlement qu\'il reçoit');

	}

	public function testCloseRefusesEmptyPayment(): void {

		$ePayment = $this->createPaid();

		try {
			PaymentLib::close(new Payment());
			$this->assertFail('close() a écrit sans id');
		} catch(\ElementException) {
			$this->assertPass();
		}

		$this->assertEquals([Payment::PAID, FALSE], $this->read($ePayment), 'le règlement témoin reste ouvert');

		PaymentLib::close(PaymentLib::getById($ePayment['id']));

		$this->assertEquals([Payment::PAID, TRUE], $this->read($ePayment), 'témoin, close() clôture le règlement qu\'il reçoit');

	}

	/** Un règlement payé et ouvert, sur une vente du décor, par `createForTransaction()` qui recalcule la vente. */
	private function createPaid(): Payment {

		$eCustomer = new \selling\Customer([
			'structure' => \structure\StructureLib::getById($this->eStructure['id']),
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'name' => 'Client du décor des écritures vides '.uniqid(),
			'firstName' => 'Décor',
			'lastName' => 'Écriture vide',
			'email' => 'payment-empty-write-ai-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		// Sans build() : il vérifierait les champs d'un formulaire client, et le décor pose directement une fiche complète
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

		// Sans build() : il vérifierait la saisie d'une vente, et le décor ne veut qu'une vente brouillon où poser un règlement
		\selling\SaleLib::create($eSale);

		// Sans build() : `prepare()` vérifierait un règlement posté, et le décor veut un règlement payé et ouvert, sans saisie
		PaymentTransactionLib::createForTransaction(\selling\SaleLib::getById($eSale['id']), new Payment([
			'method' => MethodLib::getByFqn($this->eStructure, MethodLib::CASH),
			'status' => Payment::PAID,
			'amountIncludingVat' => 6.0,
			'paidAt' => \Clock::date(),
		]));

		$cPayment = PaymentTransactionLib::getAll(\selling\SaleLib::getById($eSale['id']));

		$this->assertEquals(1, $cPayment->count(), 'le décor porte un règlement');

		return $cPayment->first();

	}

	private function read(Payment $ePayment): array {

		$ePaymentRead = Payment::model()
			->select(['status', 'closed'])
			->whereId($ePayment['id'])
			->get();

		return [$ePaymentRead['status'], $ePaymentRead['closed']];

	}

}
?>
