<?php
namespace payment;

/**
 * Un règlement écarté des cahiers de caisse repasse en attente quand son moyen change, et seulement
 * alors (chantier cahier-a-traiter, lot 3, CL-30 tranché le 24/09/2026 : « Remettre en
 * attente »).
 *
 * Écarter une vente de la file d'un cahier relié l'écarte de tous les cahiers. Une vente carte écartée
 * puis corrigée en espèces quittait bien la pile du cahier carte, mais restait écartée dans le cahier
 * Espèces, qui n'a pas de pile : elle y devenait invisible.
 *
 * Le second cas est le piège que l'architecte a signalé : `PaymentTransactionLib` repasse `method` à
 * chaque enregistrement des règlements d'une vente, même quand le moyen ne change pas. Corriger le
 * montant d'une vente écartée ne doit pas la remettre dans la file.
 *
 * L'état écarté s'écrit par le modèle : `cash\SuggestionLib::ignore()` le pose en produit, mais il
 * demande une structure connectée et un cahier, que ce fichier n'a pas à monter pour un statut.
 *
 * Lancement : dev/test package=payment file=PaymentMethodCashStatus
 */
class PaymentMethodCashStatusTest extends \dev\ApiTest {

	const AMOUNT = 38.60;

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
	 * sans la vider, le fichier suivant du paquet y trouverait sur F1 le mode que le cas a posé.
	 */
	public function tearDown(): void {

		parent::tearDown();

		MethodLib::deleteCache($this->eStructure);

	}

	/** L'adresse est en `example.org`, domaine réservé où aucun envoi n'est délivré. */
	private function createCustomer(): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => \structure\StructureLib::getById($this->eStructure['id']),
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'name' => 'Client du décor de moyen '.uniqid(),
			'firstName' => 'Décor',
			'lastName' => 'Moyen',
			'email' => 'payment-method-cash-status-ai-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	private function createMethod(): Method {

		$eMethod = new Method([
			'structure' => $this->eStructure,
			'fqn' => NULL,
			'name' => 'Mode du décor de moyen '.uniqid(),
			'online' => FALSE,
			'status' => Method::ACTIVE,
		]);

		MethodLib::create($eMethod);

		return MethodLib::getById($eMethod['id']);

	}

	/** Le règlement payé d'une vente livrée, écarté des cahiers de caisse. */
	private function createPaymentIgnored(Method $eMethod): Payment {

		$eCustomer = $this->createCustomer();

		$eSale = new \selling\Sale([
			'structure' => $this->eStructure,
			'profile' => \selling\Sale::SALE,
			'customer' => $eCustomer,
			'type' => $eCustomer['type'],
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => \selling\Sale::NORMAL,
			'preparationStatus' => \selling\Sale::DRAFT,
			'deliveredAt' => date('Y-m-d'),
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		\selling\SaleLib::create($eSale);

		PaymentTransactionLib::createForTransaction(\selling\SaleLib::getById($eSale['id']), new Payment([
			'method' => $eMethod,
			'status' => Payment::PAID,
			'amountIncludingVat' => self::AMOUNT,
			'paidAt' => date('Y-m-d'),
		]));

		$ePayment = $this->reload(Payment::model()
			->select('id')
			->whereSale($eSale)
			->get());

		$ePayment['cashStatus'] = Payment::IGNORED;

		Payment::model()
			->select(['cashStatus'])
			->update($ePayment);

		return $ePayment;

	}

	private function reload(Payment $ePayment): Payment {

		return Payment::model()
			->select(Payment::getSelection() + [
				'method' => ['name', 'fqn', 'online', 'status', 'structure']
			])
			->whereId($ePayment['id'])
			->get();

	}

	public function testChangedMethodIsWaitingAgain(): void {

		$ePayment = $this->createPaymentIgnored($this->createMethod());

		$this->assertEquals(Payment::IGNORED, $ePayment['cashStatus'], 'le décor écarte le règlement');

		$ePayment['method'] = $this->createMethod();

		PaymentLib::update($ePayment, ['method']);

		$this->assertEquals(Payment::WAITING, $this->reload($ePayment)['cashStatus'], 'le moyen change : le règlement repasse en attente de caisse');

	}

	public function testSameMethodStaysIgnored(): void {

		$ePayment = $this->createPaymentIgnored($this->createMethod());

		$ePayment['amountIncludingVat'] = self::AMOUNT + 1;

		PaymentTransactionLib::replaceCollection(\selling\SaleLib::getById($ePayment['sale']['id']), new \Collection([$ePayment]));

		$ePayment = $this->reload($ePayment);

		$this->assertEquals(self::AMOUNT + 1, $ePayment['amountIncludingVat'], 'le montant corrigé est écrit');
		$this->assertEquals(Payment::IGNORED, $ePayment['cashStatus'], 'le même moyen réenregistré laisse le règlement écarté');

	}

}
?>
