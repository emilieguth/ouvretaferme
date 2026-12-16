<?php
namespace payment;

/**
 * Une carte en ligne que le client a payée sur sa page Stripe ne change plus de mode, de montant ni de date, et ne se
 * supprime plus (décidé le 2026-12-02) : elle se rend par le remboursement.
 *
 * Le paiement Stripe (`externalId`) la figeait déjà (`Payment::isExternallyLinked()`). Un cahier de caisse Stripe règle
 * aussi une carte en ligne dont l'avis n'est jamais arrivé, sans lui (`\cash\TransactionLib::reconciliate()`) : elle
 * redevenait supprimable dès que sa ligne de cahier partait. La demande de remboursement d'un avoir porte une page
 * elle aussi (`Payment::REFUND_KEY_PREFIX`), que l'échec du remboursement retire (`\stripe\RefundLib::release()`).
 *
 * Les règlements sont construits en mémoire : la règle ne lit que leurs colonnes, rien ne s'écrit en base.
 *
 * Lancement : dev/test package=payment file=PaymentStripeCollected
 */
class PaymentStripeCollectedTest extends \Test {

	public function testACollectedPaymentWithoutStripeIdentifierIsFrozen(): void {

		$ePayment = $this->getPayment(MethodLib::ONLINE_CARD, 'cs_test_carte_encaissee');

		$this->assertFalse($ePayment->acceptUpdate(), 'payée sur sa page, la carte ne se modifie pas');
		$this->assertFalse($ePayment->acceptDelete(), 'payée sur sa page, la carte ne se supprime pas');

	}

	public function testARefundClaimIsStillDeletable(): void {

		$ePayment = $this->getPayment(MethodLib::ONLINE_CARD, Payment::REFUND_KEY_PREFIX.'1-test');

		$this->assertTrue($ePayment->acceptDelete(), 'une demande de remboursement se retire encore à son échec');

	}

	public function testOtherPaymentsAreUnchanged(): void {

		$ePayment = $this->getPayment(MethodLib::ONLINE_CARD, NULL);

		$this->assertTrue($ePayment->acceptUpdate(), 'témoin : une carte en ligne sans page reste modifiable');
		$this->assertTrue($ePayment->acceptDelete(), 'témoin : une carte en ligne sans page reste supprimable');

		$ePayment = $this->getPayment(MethodLib::ONLINE_CARD, 'cs_test_carte_attente', Payment::NOT_PAID);

		$this->assertTrue($ePayment->acceptUpdate(), 'témoin : une carte en ligne qui attend le client reste modifiable');

		$ePayment = $this->getPayment(MethodLib::CASH, 'cs_test_carte_abandonnee');

		$this->assertTrue($ePayment->acceptDelete(), 'témoin : une carte abandonnée passée en espèces reste supprimable');

	}

	private function getPayment(string $fqn, ?string $onlineCheckoutId, string $status = Payment::PAID): Payment {

		// Un identifiant fictif : le verrou ne porte que sur un règlement enregistré
		return new Payment([
			'id' => 1,
			'status' => $status,
			'method' => new Method(['fqn' => $fqn]),
			'onlineCheckoutId' => $onlineCheckoutId,
			'externalId' => NULL,
			'updatable' => TRUE,
			'locked' => FALSE,
			'closed' => FALSE,
			'onlineRefunded' => FALSE,
		]);

	}

}
