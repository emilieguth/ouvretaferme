<?php
namespace pass;

/**
 * La finale d'un abonnement que ses avoirs soldent n'attend plus de règlement (`\selling\Invoice::acceptUpdatePaymentUnsettled()`) :
 * elle se dit Soldée sans panneau de règlement (`FinalSettled.t.php`), et un règlement attendu qu'on y poserait ne se
 * dirait jamais payé, le réglé d'un abonnement résilié ne passant pas ce qui reste dû
 * (`PaymentLib::getPaidAmountAccepted()`). Sa page, le moyen attendu choisi depuis la liste des factures et la route
 * `invoice/{id}/payments` de l'API refusent donc de changer ses règlements. La finale à trop-perçu, qui reçoit le remboursement des 5 € de trop, et la finale qui doit encore,
 * qui reçoit le virement attendu, les acceptent.
 *
 * L'offre : 30 € pour six livraisons à la demande, 5 € par livraison, en trois échéances de 10 €, la première réglée.
 *
 * Lancement : dev/test package=pass file=FinalSettledPayment
 */
class FinalSettledPaymentTest extends PassFixtureTest {

	public function testSettledFinalRefusesPayments(): void {

		$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::TRANSFER);

		// Un virement attendu, sans montant, et le remboursement des 5 € de trop
		$expected = ['method' => $eMethod['id'], 'amountIncludingVat' => NULL, 'status' => \payment\Payment::NOT_PAID];
		$refund = ['method' => $eMethod['id'], 'amountIncludingVat' => -5.0, 'status' => \payment\Payment::PAID, 'paidAt' => \Clock::date()];

		foreach([
			'soldée' => [2, $expected, FALSE, 412],
			'à trop-perçu' => [1, $refund, TRUE, 200],
			'qui doit encore' => [3, $expected, TRUE, 200],
		] as $case => [$done, $payment, $accepted, $status]) {

			$body = ['payments' => [$payment]];

			$eInvoice = $this->createCanceledFinal($done);

			$this->assertEquals($accepted, $eInvoice->acceptUpdatePaymentUnsettled(), 'la finale '.$case.' : règlements ouverts');

			$this->assertEquals($accepted === FALSE, $this->runPage('selling/invoice', 'updatePayment', 'GET', ['id' => $eInvoice['id']]) instanceof \NotExpectedAction, 'la finale '.$case.' : le panneau de règlement se refuse');

			$response = $this->callApi('PATCH', 'invoice/{id}/payments', body: $body, get: ['id' => $eInvoice['id']]);

			$this->assertEquals($status, $response['status'], 'la finale '.$case.' : l\'API répond '.json_encode($response['body']));

			// L'appel à l'API a remplacé l'utilisateur en ligne
			\user\ConnectionLib::setOnline($this->getAdmin());

			// Le moyen attendu choisi depuis la liste, là où un virement est attendu : la finale à trop-perçu n'attend rien
			if($payment === $expected) {
				$this->assertEquals($accepted === FALSE, $this->runPage('selling/invoice', 'doUpdatePaymentNotPaidCollection', 'POST', ['ids' => [$eInvoice['id']], 'paymentMethod' => $eMethod['id']]) instanceof \NotExpectedAction, 'la finale '.$case.' : le moyen attendu choisi depuis la liste se refuse');
			}

			if($accepted === FALSE) {
				$this->assertTrue($this->runPage('selling/invoice', 'doUpdatePaymentCollection', 'POST', ['id' => $eInvoice['id'], 'method' => [$eMethod['id']], 'amountIncludingVat' => [''], 'status' => [\payment\Payment::NOT_PAID]]) instanceof \NotExpectedAction, 'la finale soldée : l\'envoi du panneau se refuse');
				$this->assertEquals('accept_update_payment', $response['body'][0]['code'] ?? NULL, 'la finale soldée : refus de l\'état');
				$this->assertEquals(0, \payment\Payment::model()->whereInvoice($eInvoice)->count(), 'la finale soldée ne reçoit aucun règlement');
			}

		}

	}


	/**
	 * Une finale soldée peut ne porter aucun réglé net, son règlement remboursé (/facture 70005 en dev, +60 € et -60 €) :
	 * elle se dit alors non payée, et « Ne sera pas payée », la suppression des règlements et le « Payé » groupé
	 * passeraient la garde ordinaire. Ils la refusent, et la finale qui doit encore les garde.
	 */
	public function testSettledNotPaidRefusesGestures(): void {

		foreach([
			'soldée' => [2, FALSE],
			'qui doit encore' => [3, TRUE],
		] as $case => [$done, $accepted]) {

			$eInvoice = $this->createCanceledFinal($done);

			// Sans build() : l'état de paiement que la finale de 70005 porte, sans rejouer le remboursement qui l'y mène. La
			// finale garde ses 10 € réglés, que 70005 n'a plus : les gardes ne lisent que l'état de paiement, et la règle des
			// finales soldées traite non payé et payé en partie de même (`PaymentLib::getFinalsSettledFrom()`)
			\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => \selling\Invoice::NOT_PAID]);

			$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);

			$this->assertEquals([TRUE, TRUE], [$eInvoice->acceptNeverPaid(), $eInvoice->acceptPayPayment()], 'la finale '.$case.' : témoin, la garde ordinaire laisse passer');

			$this->assertEquals($accepted === FALSE, $this->runPage('selling/invoice', 'updatePaymentStatusCollection', 'GET', ['ids' => [$eInvoice['id']]]) instanceof \NotExpectedAction, 'la finale '.$case.' : le panneau du Payé groupé se refuse');

			if($accepted === FALSE) {

				$this->assertTrue($this->runPage('selling/invoice', 'doUpdatePaymentStatusCollection', 'POST', ['ids' => [$eInvoice['id']], 'paidAt' => \Clock::date()]) instanceof \NotExpectedAction, 'la finale soldée : le Payé groupé se refuse');
				$this->assertTrue($this->runPage('selling/invoice', 'doDeletePaymentCollection', 'POST', ['id' => $eInvoice['id']]) instanceof \NotExpectedAction, 'la finale soldée : la suppression des règlements se refuse');
				$this->assertTrue($this->runPage('selling/invoice', 'doUpdateNeverPaid', 'POST', ['id' => $eInvoice['id']]) instanceof \NotExpectedAction, 'la finale soldée : « Ne sera pas payée » se refuse');

			}

			$response = $this->callApi('PATCH', 'invoice/{id}/neverPaid', get: ['id' => $eInvoice['id']]);

			$this->assertEquals($accepted ? 200 : 412, $response['status'], 'la finale '.$case.' : l\'API de « Ne sera pas payée » répond '.json_encode($response['body']));

			// L'appel à l'API a remplacé l'utilisateur en ligne
			\user\ConnectionLib::setOnline($this->getAdmin());

		}

	}
}
?>
