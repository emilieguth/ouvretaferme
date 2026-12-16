<?php
namespace pass;

/**
 * La notification « facture arrivée à échéance » (`\selling\NotificationLib::getInvoicesDue()`, et `describe()` qui la
 * relit au traitement) n'annonce pas la finale d'un abonnement que ses avoirs de livraisons couvrent : elle reste
 * « à régler » en base, l'argent n'ayant pas été reçu, mais le producteur n'y a rien à encaisser. Une facture
 * ordinaire en retard, et une finale qu'aucun avoir ne couvre, restent annoncées.
 *
 * L'offre : 30 € pour six livraisons à la demande, 5 € par livraison, en trois échéances de 10 €.
 *
 * Lancement : dev/test package=pass file=FinalDue
 */
class FinalDueTest extends PassFixtureTest {

	/**
	 * La première échéance réglée, deux livraisons faites, résilié : la finale de 30 € reçoit l'avoir des quatre
	 * autres, le client doit 10 € et en a réglé 10 €. La finale reste à régler en base, sans être annoncée, et la
	 * fiche la dit payée.
	 */
	public function testFinalCoveredIsNotNotified(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->doneDeliveries($ePass, 2);

		$this->assertTrue($this->cancel($ePass), 'résilié');

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals([10.0, 10.0], [PaymentLib::getDue($ePass, $eSale), PaymentLib::getPaid($eSale)], 'témoin : les avoirs ramènent le dû au réglé');

		$eInvoice = $this->generateFinal($eSale);

		if($this->assertDecorPresent($this->isAwaitingPayment($eInvoice), 'la finale générée reste à régler en base') === FALSE) {
			return;
		}

		$this->assertTrue(PaymentLib::getFinalsCovered(new \Collection([$eInvoice['id'] => $eInvoice]))->offsetExists($eInvoice['id']), 'la finale est couverte par ses avoirs');
		$this->assertFalse($this->isDue($eInvoice), 'la finale couverte n\'entre pas au cron du lendemain de son échéance');
		$this->assertTrue(\selling\NotificationLib::describe(\selling\NotificationLib::INVOICE_DUE, $this->eStructure, $eInvoice['id'])->empty(), 'la finale couverte ne s\'annonce pas au traitement');

		$this->assertEquals($eInvoice['paymentStatus'], \selling\InvoiceLib::getById($eInvoice['id'])['paymentStatus'], 'l\'état de règlement en base ne bouge pas');

		$ePassFiche = $this->getFiche($ePass);

		$this->assertEquals([TRUE, \selling\Sale::PAID, TRUE], [$ePassFiche['finalCovered'], $ePassFiche['settledStatus'], $ePassFiche['isSettled']], 'la fiche dit la finale payée, sans rien à régler');

	}

	/**
	 * Une facture de vente hors abonnement, générée, échue et non réglée, reste annoncée ; une finale que ses avoirs ne
	 * couvrent pas aussi : une échéance de 10 € réglée, trois livraisons faites, résilié, le client doit encore 5 €.
	 */
	public function testOrdinaryInvoiceStaysNotified(): void {

		$eSaleOrdinary = $this->createSale();
		$this->createItem($eSaleOrdinary, unitPrice: 12.0);

		$eInvoiceOrdinary = $this->createInvoiceDue(\selling\SaleLib::getById($eSaleOrdinary['id']));

		if($this->assertDecorPresent($this->isAwaitingPayment($eInvoiceOrdinary), 'la facture ordinaire générée reste à régler') === FALSE) {
			return;
		}

		$this->assertTrue(PaymentLib::getFinalsCovered(new \Collection([$eInvoiceOrdinary['id'] => $eInvoiceOrdinary]))->empty(), 'une facture hors abonnement n\'est jamais une finale couverte');
		$this->assertTrue($this->isDue($eInvoiceOrdinary), 'la facture ordinaire en retard entre au cron');
		$this->assertFalse(\selling\NotificationLib::describe(\selling\NotificationLib::INVOICE_DUE, $this->eStructure, $eInvoiceOrdinary['id'])->empty(), 'la facture ordinaire en retard s\'annonce');

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->doneDeliveries($ePass, 3);

		$this->assertTrue($this->cancel($ePass), 'résilié');

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals([15.0, 10.0], [PaymentLib::getDue($ePass, $eSale), PaymentLib::getPaid($eSale)], 'témoin : l\'avoir ne couvre pas la troisième livraison');

		$eInvoice = $this->generateFinal($eSale);

		if($this->assertDecorPresent($this->isAwaitingPayment($eInvoice), 'la finale générée reste à régler') === FALSE) {
			return;
		}

		$this->assertTrue($this->isDue($eInvoice), 'une finale que ses avoirs ne couvrent pas entre au cron');
		$this->assertFalse(\selling\NotificationLib::describe(\selling\NotificationLib::INVOICE_DUE, $this->eStructure, $eInvoice['id'])->empty(), 'une finale que ses avoirs ne couvrent pas s\'annonce');

	}

	/**
	 * Souscrit et réglé en une fois, résilié avant toute livraison faite : l'avoir rend les six livraisons, le règlement
	 * remboursé, le client ne doit rien et n'a rien réglé. La finale n'est pas annoncée, et la fiche ne dit rien à régler.
	 */
	public function testFinalCoveredNothingPaidIsNotNotified(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertTrue($this->cancel($ePass), 'résilié');

		// Le remboursement noté sur la finale par son panneau, comme l'abonnement 10054 : « Noter le remboursement » le
		// porterait sur l'avoir, et la finale resterait payée
		\payment\PaymentTransactionLib::addCollection(\selling\InvoiceLib::getById($eSale['invoice']['id']), new \Collection([
			new \payment\Payment([
				'structure' => $this->eStructure,
				'amountIncludingVat' => -30.0,
				'status' => \payment\Payment::PAID,
				'updatable' => FALSE,
			] + $this->getRefund()->getArrayCopy())
		]));

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals([0.0, 0.0], [PaymentLib::getDue($ePass, $eSale), PaymentLib::getPaid($eSale)], 'témoin : rien dû, rien réglé');

		$eInvoice = $this->generateFinal($eSale);

		if($this->assertDecorPresent($this->isAwaitingPayment($eInvoice), 'la finale générée reste à régler en base') === FALSE) {
			return;
		}

		$this->assertFalse($this->isDue($eInvoice), 'la finale couverte n\'entre pas au cron du lendemain de son échéance');
		$this->assertTrue(\selling\NotificationLib::describe(\selling\NotificationLib::INVOICE_DUE, $this->eStructure, $eInvoice['id'])->empty(), 'la finale couverte ne s\'annonce pas au traitement');
		$this->assertEquals($eInvoice['paymentStatus'], \selling\InvoiceLib::getById($eInvoice['id'])['paymentStatus'], 'l\'état de règlement en base ne bouge pas');

		$ePassFiche = $this->getFiche($ePass);

		$this->assertEquals([TRUE, NULL, TRUE], [$ePassFiche['finalCovered'], $ePassFiche['settledStatus'], $ePassFiche['isSettled']], 'la fiche ne dit rien à régler');

	}

	/**
	 * La première échéance de 10 € réglée, une livraison faite, résilié : le client doit 5 € et en a réglé 10 €. La finale
	 * n'est pas annoncée, ni avant que le trop-perçu soit rendu, ni après.
	 */
	public function testFinalCoveredOverpaidIsNotNotified(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->doneDeliveries($ePass, 1);

		$this->assertTrue($this->cancel($ePass), 'résilié');

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(5.0, PaymentLib::getOverpaid($ePass, $eSale), 'témoin : 5 € de trop-perçu');

		$eInvoice = $this->generateFinal($eSale);

		if($this->assertDecorPresent($this->isAwaitingPayment($eInvoice), 'la finale générée reste à régler en base') === FALSE) {
			return;
		}

		$this->assertFalse($this->isDue($eInvoice), 'la finale en trop-perçu n\'entre pas au cron');
		$this->assertTrue(\selling\NotificationLib::describe(\selling\NotificationLib::INVOICE_DUE, $this->eStructure, $eInvoice['id'])->empty(), 'elle ne s\'annonce pas au traitement');
		$this->assertEquals(\selling\Sale::OVERPAID, $this->getFiche($ePass)['settledStatus'], 'la fiche dit le trop-perçu');

		$this->assertTrue(PassLib::refundOverpaid($ePass, $this->getRefund()), 'trop-perçu rendu');

		$this->assertFalse($this->isDue($eInvoice), 'rendu, la finale n\'entre toujours pas au cron');
		$this->assertTrue(\selling\NotificationLib::describe(\selling\NotificationLib::INVOICE_DUE, $this->eStructure, $eInvoice['id'])->empty(), 'ni ne s\'annonce');
		$this->assertEquals(\selling\Sale::PAID, $this->getFiche($ePass)['settledStatus'], 'la fiche la dit payée');

	}

	private function createCountOffer(): Offer {
		return $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]);
	}

	private function cancel(Pass $ePass): bool {

		$cDeliveryDone = DeliveryLib::getByPass($ePass)->find(fn(Delivery $e) => $e['status'] === Delivery::DONE);

		// Sans livraison faite, la résiliation prend effet avant la première (`PassLib::getCancelEnds()`)
		return PassLib::cancel(new Pass([
			'id' => $ePass['id'],
			'canceledReason' => 'Déménagement',
			'cancelEnd' => $cDeliveryDone->empty() ? 0 : $cDeliveryDone->last()['id']
		]));

	}

	private function getRefund(): \payment\Payment {

		return new \payment\Payment([
			'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
			'paidAt' => \Clock::date(),
		]);

	}

	private function doneDeliveries(Pass $ePass, int $number): void {

		foreach($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] <= $number and $e['status'] === Delivery::PLANNED) as $eDelivery) {
			$this->assertTrue(DeliveryLib::done($eDelivery));
		}

	}

	// La finale, posée générée sans son PDF, que la notification ne lit pas. Échue du jour de la résiliation, elle
	// s'annonce au traitement grâce à l'horloge avancée d'un jour
	private function generateFinal(\selling\Sale $eSale): \selling\Invoice {

		self::setGenerated(\selling\InvoiceLib::getById($eSale['invoice']['id'], \selling\Invoice::getSelection()));

		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

		$this->setClock(date('Y-m-d', strtotime($eInvoice['dueDate'].' + 1 days')));

		return $eInvoice;

	}

	// Une facture ordinaire de la vente, échue la veille, posée générée comme la finale
	private function createInvoiceDue(\selling\Sale $eSale): \selling\Invoice {

		$eInvoice = \selling\InvoiceLib::getNew($this->eStructure, \selling\Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $eSale['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'cSale' => new \Collection([$eSale]),
			'sales' => [$eSale['id']],
			'dueDate' => date('Y-m-d', strtotime(\Clock::date().' - 1 days')),
		]);

		\selling\InvoiceLib::create($eInvoice);

		self::setGenerated(\selling\InvoiceLib::getById($eInvoice['id'], \selling\Invoice::getSelection()));

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	// L'état de règlement en base, lu sur la facture seule (`\selling\Invoice::isAwaitingPayment()`) : la requête de
	// la notification (`\selling\InvoiceLib::applyAwaitingPayment()`) écarte déjà la finale couverte
	private function isAwaitingPayment(\selling\Invoice $eInvoice): bool {
		return \selling\InvoiceLib::getById($eInvoice['id'])->isAwaitingPayment();
	}

	// Le passage du cron le lendemain de l'échéance
	private function isDue(\selling\Invoice $eInvoice): bool {

		$date = date('Y-m-d', strtotime($eInvoice['dueDate'].' + 1 days'));

		return in_array($eInvoice['id'], \selling\NotificationLib::getInvoicesDue($date)->getIds(), TRUE);

	}

	private function getFiche(Pass $ePass): Pass {

		$action = $this->runOpen(fn() => $this->runPage('pass/pass', '/abonnement/{id}', 'GET', ['id' => (string)$ePass['id']]));

		return $this->getViewData($action)->e;

	}

}
?>
