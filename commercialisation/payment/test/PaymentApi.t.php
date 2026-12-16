<?php
namespace payment;

/**
 * Test bout-en-bout de la ressource payment\Payment (commercialisation/payment/api/Payment_0_1beta.a.php).
 *
 * La ressource étant en lecture seule, chaque cas pose dans sa transaction les règlements qu'il lit, par
 * une vente et `PaymentTransactionLib::createForTransaction()`, comme le fait l'écran, puis porte sur ce
 * que la liste sait retrouver et sur ce qu'elle refuse de montrer.
 *
 * Lancement : dev/test package=payment file=PaymentApi
 */
class PaymentApiTest extends \dev\ApiTest {

	const DAY = '2026-01-15';

	protected function getTransactionModel(): \ModuleModel {
		return new PaymentModel();
	}

	public function init(): void {

		parent::init();

		// `SaleLib::create()` et `CustomerLib::create()` signent leurs lignes de l'utilisateur connecté.
		\user\ConnectionLib::setOnline($this->getAdmin());

	}

	/**
	 * Un règlement lit son mode dans la mémoire de MethodLib::deferred(), qui survit au retour arrière :
	 * sans la vider, le fichier suivant du paquet y trouverait sur F1 et F2 le mode que le cas a posé.
	 */
	public function tearDown(): void {

		parent::tearDown();

		MethodLib::deleteCache($this->eStructure);
		MethodLib::deleteCache(new \structure\Structure(['id' => \structure\FixtureLib::F2]));

	}

	/** Le formulaire « Ajouter un client », construit comme son doCreate (forme de amap/test/Customer). */
	private function createCustomer(\structure\Structure $eStructure): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => 'Règlement',
			'lastName' => 'API '.uniqid(),
			'email' => '',
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client refusé : '.json_encode($fw->get())));

		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	private function createMethod(\structure\Structure $eStructure): Method {

		$eMethod = new Method([
			'structure' => $eStructure,
			'fqn' => NULL,
			'name' => 'Mode API '.uniqid(),
			'online' => FALSE,
			'status' => Method::ACTIVE,
		]);

		// Hors build(), forme de PaymentMethodCashStatus : seul le nom passe par le formulaire, et
		// build() n'en aurait jugé que la longueur.
		MethodLib::create($eMethod);

		return MethodLib::getById($eMethod['id']);

	}

	/** Un règlement d'une vente livrée, réglé à `$paidAt` ou en attente sans date. */
	private function createPayment(Method $eMethod, string $status = Payment::PAID, ?string $paidAt = self::DAY): Payment {

		$eStructure = \structure\StructureLib::getById($eMethod['structure']['id']);
		$eCustomer = $this->createCustomer($eStructure);

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'profile' => \selling\Sale::SALE,
			'customer' => $eCustomer,
			'type' => $eCustomer['type'],
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => \selling\Sale::NORMAL,
			'preparationStatus' => \selling\Sale::DRAFT,
			'deliveredAt' => self::DAY,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		// Hors build(), forme de PaymentMethodCashStatus : la vente n'est que le support du règlement.
		// build() aurait jugé client, date de livraison et régime de TVA, que le cas pose en dur.
		\selling\SaleLib::create($eSale);

		// Hors build() : build() aurait jugé le moyen, le montant et la date, que le cas pose en dur.
		// createForTransaction() est l'entrée du produit qui rattache un règlement à sa vente.
		PaymentTransactionLib::createForTransaction(\selling\SaleLib::getById($eSale['id']), new Payment([
			'method' => $eMethod,
			'status' => $status,
			'amountIncludingVat' => 12.30,
			'paidAt' => $paidAt,
		]));

		return Payment::model()
			->select(['id', 'sale', 'invoice', 'customer', 'method', 'methodName', 'amountIncludingVat', 'status', 'paidAt', 'source'])
			->whereSale($eSale)
			->get();

	}

	public function testList(): void {

		$ePayment = $this->createPayment($this->createMethod($this->eStructure));

		$response = $this->callApi('GET', 'paymentList', get: ['start' => 1, 'limit' => 500]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue($response['body']['count'] > 0, 'la structure porte le règlement posé');
		$this->assertTrue(in_array($ePayment['id'], array_column($response['body']['list'], 'id')), 'la liste rend le règlement posé');

	}

	public function testRead(): void {

		$ePayment = $this->createPayment($this->createMethod($this->eStructure));

		$this->assertTrue($ePayment->notEmpty(), 'le cas pose un règlement réglé');

		$response = $this->callApi('GET', 'payment/{id}', get: ['id' => $ePayment['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($ePayment['amountIncludingVat'], $response['body']['amountIncludingVat'] ?? NULL);
		$this->assertEquals($ePayment['methodName'], $response['body']['methodName'] ?? NULL);
		$this->assertEquals(Payment::PAID, $response['body']['status'] ?? NULL);

		// Le rapprochement comptable relève de Gestion, pas de qui lit une vente
		$this->assertFalse(array_key_exists('accountingHash', $response['body']));
		$this->assertFalse(array_key_exists('accountingDifference', $response['body']));
		$this->assertFalse(array_key_exists('createdAt', $response['body']));

	}

	/**
	 * Ce qu'on est venu chercher : ce qui a été encaissé sur une période, par mode de règlement.
	 *
	 * Le jour porte deux modes, et un règlement du même mode tombe le lendemain : une liste où tout
	 * partage le même mode et le même jour resterait juste quand le filtre ne s'applique pas.
	 */
	public function testListByPeriodAndMethod(): void {

		$eMethod = $this->createMethod($this->eStructure);
		$eMethodOther = $this->createMethod($this->eStructure);

		$ids = [
			$this->createPayment($eMethod)['id'],
			$this->createPayment($eMethod)['id']
		];

		$this->createPayment($eMethodOther);
		$this->createPayment($eMethod, paidAt: date('Y-m-d', strtotime(self::DAY.' +1 day')));

		$response = $this->callApi('GET', 'paymentList', get: [
			'dateFrom' => self::DAY,
			'dateTo' => self::DAY,
			'method' => $eMethod['id'],
			'limit' => 500
		]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(2, $response['body']['count'], 'le filtre écarte l\'autre mode du jour et le lendemain');

		$listed = array_column($response['body']['list'], 'id');
		sort($listed);
		sort($ids);

		$this->assertEquals($ids, $listed);

		foreach($response['body']['list'] as $payment) {
			$this->assertEquals($eMethod['id'], $payment['method']);
			$this->assertEquals(self::DAY, $payment['paidAt']);
		}

	}

	/** Le filtre d'état sépare ce qui est encaissé de ce qui ne l'est pas. */
	public function testListByStatus(): void {

		$eMethod = $this->createMethod($this->eStructure);

		$ePaymentPaid = $this->createPayment($eMethod);
		$ePaymentNotPaid = $this->createPayment($eMethod, Payment::NOT_PAID, NULL);

		$response = $this->callApi('GET', 'paymentList', get: ['status' => Payment::NOT_PAID, 'limit' => 500]);

		$this->assertEquals(200, $response['status']);

		$listed = array_column($response['body']['list'], 'id');

		$this->assertTrue(in_array($ePaymentNotPaid['id'], $listed), 'le règlement en attente sort');
		$this->assertFalse(in_array($ePaymentPaid['id'], $listed), 'le règlement réglé ne sort pas');

		foreach($response['body']['list'] as $payment) {
			$this->assertEquals(Payment::NOT_PAID, $payment['status']);
		}

	}

	/** Un encaissement d'une autre structure ne se lit pas. */
	public function testReadIsScopedToStructure(): void {

		$ePaymentOther = $this->createPayment($this->createMethod(\structure\StructureLib::getById(\structure\FixtureLib::F2)));

		$this->assertTrue($ePaymentOther->notEmpty(), 'une autre structure du décor porte un règlement');

		$response = $this->callApi('GET', 'payment/{id}', get: ['id' => $ePaymentOther['id']]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Un règlement appartient à la transaction qu'il solde : il se pose par sale/{id}/payments, qui
	 * remplace l'état complet, jamais ligne à ligne ici.
	 */
	public function testWriteRoutesAreNotExposed(): void {

		$ePayment = $this->createPayment($this->createMethod($this->eStructure));

		$responses = [
			['unknown_route', $this->callApi('POST', 'payment', body: [])],
			['method_not_allowed', $this->callApi('PUT', 'payment/{id}', body: [], get: ['id' => $ePayment['id']])],
			['method_not_allowed', $this->callApi('DELETE', 'payment/{id}', get: ['id' => $ePayment['id']])]
		];

		foreach($responses as [$code, $response]) {
			$this->assertEquals($code, $response['body'][0]['code'] ?? NULL);
		}

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'payment/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

}
?>
