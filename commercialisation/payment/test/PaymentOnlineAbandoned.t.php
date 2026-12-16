<?php
namespace payment;

/**
 * Une carte en ligne qui attend le client peut changer de mode (arbitrage 3 du 2026-12-02) : le règlement garde sa
 * page Stripe (`onlineCheckoutId`), que le client peut encore payer. L'avis de Stripe sur cette page ne règle pas le
 * règlement devenu un autre mode, ni ne lui donne l'identifiant du paiement Stripe : ce qu'il dirait payé ne l'a
 * pas été par ce mode.
 *
 * Aucun appel à Stripe : le cas rejoue les deux Libs que le webhook `payment_intent.succeeded` appelle, l'association
 * de la page au paiement Stripe (`PaymentOnlineLib::associateCheckoutExternalId()`, que `\stripe\CheckoutLib` appelle
 * après avoir lu la page chez Stripe) et le règlement (`PaymentOnlineLib::payByPaymentIntentId()`, que
 * `\shop\SaleLib::paymentSucceeded()` appelle).
 *
 * La vente et sa carte se sèment dans la structure du décor du catalogue, dans la transaction de la méthode.
 *
 * Lancement : dev/test package=payment file=PaymentOnlineAbandoned
 */
class PaymentOnlineAbandonedTest extends \catalog\CatalogFixtureTest {

	private const PAYMENT_INTENT = 'pi_test_carte_abandonnee';

	protected function getTransactionModel(): \ModuleModel {
		return Payment::model();
	}

	/**
	 * La page d'un règlement repassé en espèces, associée après coup au paiement Stripe : le règlement espèces ne
	 * reçoit pas l'identifiant, et une carte en ligne qui attend la même page le reçoit.
	 */
	public function testTheCheckoutOfACashPaymentIsNotAssociated(): void {

		[$ePayment, $eMethodOther] = $this->getPaymentWaiting();

		if($ePayment->empty()) {
			return;
		}

		$eStructure = $ePayment['structure'];
		$checkoutId = $ePayment['onlineCheckoutId'];

		// Le changement de mode que le formulaire permet (`PaymentTransactionLib::prepare()`), qui garde la page. Écrit sans
		// `build()` : le test ne rejoue pas la fiche du règlement, qui accepte ce mode manuel, mais ce qui suit le changement
		Payment::model()->update($ePayment, ['method' => $eMethodOther]);

		PaymentOnlineLib::associateCheckoutExternalId($eStructure, $checkoutId, self::PAYMENT_INTENT);
		$this->assertEquals(NULL, $this->read($ePayment)['externalId'], 'le règlement repassé en espèces ne reçoit pas le paiement Stripe');

		Payment::model()->update($ePayment, ['method' => $this->getOnline($eStructure)]);

		PaymentOnlineLib::associateCheckoutExternalId($eStructure, $checkoutId, self::PAYMENT_INTENT);
		$this->assertEquals(self::PAYMENT_INTENT, $this->read($ePayment)['externalId'], 'témoin : la carte en ligne qui attend la page reçoit le paiement Stripe');

	}

	/**
	 * Le paiement Stripe déjà associé, puis le règlement repassé en espèces : l'avis du paiement réussi ne le règle
	 * pas. Une carte en ligne qui l'attend est réglée.
	 */
	public function testAPaidCheckoutDoesNotSettleACashPayment(): void {

		[$ePayment, $eMethodOther] = $this->getPaymentWaiting();

		if($ePayment->empty()) {
			return;
		}

		$eSale = \selling\SaleLib::getById($ePayment['sale']['id']);

		// Sans `build()` : `externalId` n'est écrit que par `associateCheckoutExternalId()`, avant le changement de mode, que
		// le formulaire accepte, et le test part de l'état que ces deux gestes laissent
		Payment::model()->update($ePayment, ['externalId' => self::PAYMENT_INTENT, 'method' => $eMethodOther]);

		$this->assertFalse(PaymentOnlineLib::failByPaymentIntentId($eSale, self::PAYMENT_INTENT), 'l\'échec chez Stripe ne passe pas le règlement en espèces en échec');
		$this->assertFalse(PaymentOnlineLib::payByPaymentIntentId($eSale, self::PAYMENT_INTENT, 5.0), 'l\'avis de Stripe ne règle pas le règlement en espèces');

		$ePaymentAfter = $this->read($ePayment);
		$this->assertEquals([Payment::NOT_PAID, $eMethodOther['id'], FALSE], [$ePaymentAfter['status'], $ePaymentAfter['method']['id'], $ePaymentAfter['closed']], 'il reste non payé, en espèces et ouvert');

		Payment::model()->update($ePayment, ['method' => $this->getOnline($ePayment['structure'])]);

		$this->assertTrue(PaymentOnlineLib::payByPaymentIntentId($eSale, self::PAYMENT_INTENT, 5.0), 'témoin : la carte en ligne qui attend le paiement est réglée');
		$this->assertEquals(Payment::PAID, $this->read($ePayment)['status']);

	}

	private function read(Payment $ePayment): Payment {

		return Payment::model()
			->select(['status', 'method', 'externalId', 'closed'])
			->whereId($ePayment)
			->get();

	}

	private function getOnline(\structure\Structure $eStructure): Method {
		return MethodLib::getByFqn($eStructure, MethodLib::ONLINE_CARD);
	}

	/**
	 * Une carte en ligne de vente qui attend une page Stripe, seule sur une vente neuve de la structure du décor, et un
	 * mode manuel de cette structure.
	 */
	private function getPaymentWaiting(): array {

		$eMethodOnline = $this->getOnline($this->eStructure);

		if($this->assertDecorPresent($eMethodOnline->notEmpty(), 'la carte en ligne parmi les modes de la structure du décor') === FALSE) {
			return [new Payment(), new Method()];
		}

		$eSale = $this->createSale();

		$ePayment = new Payment([
			'method' => $eMethodOnline,
			'status' => Payment::NOT_PAID,
			'amountIncludingVat' => 5.0,
			'onlineCheckoutId' => 'cs_test_carte_abandonnee_'.$eSale['id'],
		]);

		// La page Stripe d'un règlement n'est posée que par le connecteur du prestataire, fermé à la publication : le décor
		// écrit le règlement qu'elle laisse par le Lib des règlements d'une vente, sans `build()`, qui jugerait une saisie
		// du formulaire, où une carte en ligne ne se pose pas
		PaymentTransactionLib::createForTransaction($eSale, $ePayment);

		$eMethodOther = MethodLib::getForManualPayment($this->eStructure, $eSale['customer'])->first();

		if($this->assertDecorPresent($eMethodOther !== NULL, 'un mode manuel de la structure du décor') === FALSE) {
			return [new Payment(), new Method()];
		}

		$ePayment['structure'] = \structure\StructureLib::getById($this->eStructure['id']);
		$ePayment['sale'] = $eSale;

		return [$ePayment, $eMethodOther];

	}

}
