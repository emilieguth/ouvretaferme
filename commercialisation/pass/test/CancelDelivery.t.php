<?php
namespace pass;

/**
 * « Annuler » une livraison à faire d'un abonnement facturé (`DeliveryLib::cancel()`) : l'avoir de sa part, facturé du
 * jour, qui corrige la souscription ; la livraison annulée qui le cite ; sa vente, née de « Créer les ventes »,
 * annulée avec elle. Refusé avant la facture finale, sur une livraison faite, et une seconde fois.
 *
 * Lancement : dev/test package=pass file=CancelDelivery
 */
class CancelDeliveryTest extends PassFixtureTest {

	public function testCancel(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$cDelivery = $this->getDeliveries($ePass);
		$eDelivery = $cDelivery->find(fn(Delivery $e) => $e['position'] === 3)->first();
		$amount = DeliveryLib::getAmount($eDelivery);

		$eDelivery = $this->reload($eDelivery);
		$this->assertTrue($eDelivery->acceptCancel(), 'à faire, abonnement facturé');

		$this->assertTrue(DeliveryLib::cancel($eDelivery));

		$eDelivery = $this->reload($eDelivery);
		$this->assertEquals(Delivery::CANCELED, $eDelivery['status']);
		$this->assertTrue($eDelivery['creditNote']->notEmpty(), 'la livraison cite son avoir');

		$eSaleCredit = \selling\SaleLib::getById($eDelivery['creditNote']['id']);

		$this->assertEquals([-$amount, $ePass['sale']['id'], $ePass['id']], [$eSaleCredit['priceIncludingVat'], $eSaleCredit['duplicateOf']['id'], $eSaleCredit['pass']['id']], 'l\'avoir rend la part de la livraison et corrige la souscription');
		$this->assertTrue($eSaleCredit['invoice']->notEmpty(), 'il est facturé');
		$this->assertEquals(\Clock::date(), \selling\InvoiceLib::getById($eSaleCredit['invoice']['id'])['date'], 'du jour');

		$this->assertFalse($eDelivery->acceptCancel(), 'annulée, elle ne s\'annule plus');
		$this->assertFalse(DeliveryLib::cancel($eDelivery), 'un second envoi est refusé');
		$this->assertEquals(1, \selling\Sale::model()->whereDuplicateOf($ePass['sale'])->count(), 'un seul avoir');

		$ePassAfter = PassLib::getById($ePass['id']);
		$this->assertEquals(Pass::ACTIVE, $ePassAfter['status'], 'l\'abonnement court toujours');

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$this->assertEquals(round(30.0 - $amount, 2), PaymentLib::getDue($ePassAfter, $eSale), 'le dû baisse de la part de la livraison');

		// Réglée d'avance, sa part est un trop-perçu, remboursable sans attendre la fin de l'abonnement
		$ePassAfter['overpaid'] = PaymentLib::getOverpaid($ePassAfter, $eSale);
		$this->assertEquals($amount, $ePassAfter['overpaid'], 'la part réglée de la livraison est un trop-perçu');
		$this->assertTrue($ePassAfter->acceptRefund(), 'l\'abonnement court et se rembourse');

		$this->assertTrue(PassLib::refundOverpaid($ePassAfter, $this->getRefund()), 'remboursé');

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$this->assertEquals(round(30.0 - $amount, 2), PaymentLib::getPaid($eSale), 'le client a réglé ce qu\'il doit');
		$this->assertEquals([-$amount, \selling\Sale::PAID], $this->getRefunded($eSaleCredit), 'le remboursement est noté sur l\'avoir, payé');
		$this->assertEquals(\selling\Sale::PAID, \selling\InvoiceLib::getById($eSale['invoice']['id'])['paymentStatus'], 'la finale reste payée');
		$this->assertEquals(0.0, PaymentLib::getOverpaid($ePassAfter, $eSale), 'plus de trop-perçu');
		$this->assertEquals(Pass::ACTIVE, PassLib::getById($ePass['id'])['status'], 'il court toujours');

		$fw = new \FailWatch();
		$this->assertFalse(PassLib::refundOverpaid($ePassAfter, $this->getRefund()), 'un second remboursement est refusé');
		$this->assertTrue($fw->has('Pass::refund'), 'par la chaîne d\'erreur');

	}

	/**
	 * Deux livraisons annulées l'une après l'autre, un seul remboursement : il est réparti sur les deux avoirs, du plus
	 * ancien au plus récent, chacun à concurrence de son montant. Les deux avoirs et la finale sont payés.
	 */
	public function testRefundSplit(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$cDelivery = $this->getDeliveries($ePass);
		$cSaleCredit = new \Collection();

		foreach([5, 6] as $position) {

			$eDelivery = $this->reload($cDelivery->find(fn(Delivery $e) => $e['position'] === $position)->first());

			$this->assertTrue(DeliveryLib::cancel($eDelivery));
			$cSaleCredit[] = \selling\SaleLib::getById($this->reload($eDelivery)['creditNote']['id']);

		}

		$credits = array_map(fn(float $price) => -$price, array_values($cSaleCredit->getColumn('priceIncludingVat')));

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$ePass['overpaid'] = PaymentLib::getOverpaid($ePass, $eSale);

		$this->assertEquals(round(array_sum($credits), 2), $ePass['overpaid'], 'témoin : le trop-perçu est la somme des deux avoirs');

		$this->assertTrue(PassLib::refundOverpaid($ePass, $this->getRefund()));

		$this->assertEquals([-$credits[0], \selling\Sale::PAID], $this->getRefunded($cSaleCredit->first()), 'le plus ancien reçoit son montant, payé');
		$this->assertEquals([-$credits[1], \selling\Sale::PAID], $this->getRefunded($cSaleCredit->last()), 'le plus récent reçoit le reste, payé');

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(\selling\Sale::PAID, \selling\InvoiceLib::getById($eSale['invoice']['id'])['paymentStatus'], 'la finale reste payée');
		$this->assertEquals(30.0, $this->getPaidOn($eSale), 'rien n\'est noté sur la finale');
		$this->assertEquals(0.0, PaymentLib::getOverpaid($ePass, $eSale), 'plus de trop-perçu');

	}

	/**
	 * Le panneau de la facture d'un avoir ne rend pas plus que son montant : un centime de plus est refusé, par la chaîne
	 * d'erreur, et rien n'est écrit ; son montant juste passe, et l'avoir est payé.
	 */
	public function testCreditNoteCeiling(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$eDelivery = $this->reload($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 4)->first());
		$amount = DeliveryLib::getAmount($eDelivery);

		$this->assertTrue(DeliveryLib::cancel($eDelivery));

		$eSaleCredit = \selling\SaleLib::getById($this->reload($eDelivery)['creditNote']['id']);
		$eInvoiceCredit = \selling\InvoiceLib::getById($eSaleCredit['invoice']['id']);

		$fw = new \FailWatch();
		\payment\PaymentTransactionLib::replaceCollection($eInvoiceCredit, new \Collection([$this->getRefundOf(round(-$amount - 0.01, 2))]));

		$this->assertTrue($fw->has('Payment::passCreditNote'), 'un centime au-delà de l\'avoir est refusé');
		$this->assertEquals(0.0, $this->getPaidOn($eSaleCredit), 'rien n\'est écrit');

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$this->assertEquals($amount, PaymentLib::getOverpaid($ePass, $eSale), 'le trop-perçu reste entier');

		\payment\PaymentTransactionLib::replaceCollection(\selling\InvoiceLib::getById($eInvoiceCredit['id']), new \Collection([$this->getRefundOf(-$amount)]));

		$this->assertEquals([-$amount, \selling\Sale::PAID], $this->getRefunded($eSaleCredit), 'son montant passe, et l\'avoir est payé');
		$this->assertEquals(0.0, PaymentLib::getOverpaid($ePass, \selling\SaleLib::getById($eSale['id'])), 'plus de trop-perçu');

	}

	public function testRefused(): void {

		// Sans règlement, la souscription n'a pas de facture finale à corriger
		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL]);
		$eDelivery = $this->reload($this->getDeliveries($ePass)->first());

		$this->assertFalse($eDelivery->acceptCancel(), 'sans facture finale');
		$this->assertFalse(DeliveryLib::cancel($eDelivery));

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()), $this->getCustomerOther());
		$eDelivery = $this->getDeliveries($ePass)->first();

		$this->assertTrue(DeliveryLib::done($eDelivery));
		$eDelivery = $this->reload($eDelivery);

		$this->assertFalse($eDelivery->acceptCancel(), 'faite');
		$this->assertFalse(DeliveryLib::cancel($eDelivery));
		$this->assertEquals(0, \selling\Sale::model()->whereDuplicateOf($ePass['sale'])->count(), 'aucun avoir');

	}

	/**
	 * La dernière livraison à faire annulée sans livraison faite résilie l'abonnement, comme la résiliation, et non
	 * « Terminé ». L'argent suit la résiliation d'une souscription facturée : un avoir par livraison, la vente gardée,
	 * plus rien de dû. La fiche ne compte plus aucune livraison.
	 */
	public function testCancelLastWithoutDeliveryCancelsPass(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 2]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$this->assertTrue($this->cancelAt($ePass, 1));
		$this->assertEquals([Pass::ACTIVE, NULL], $this->getCanceled($ePass), 'une livraison reste à faire');

		$this->assertTrue($this->cancelAt($ePass, 2));

		$ePassAfter = PassLib::getById($ePass['id'], ['status', 'canceledAt', 'canceledBy']);
		$this->assertEquals(Pass::CANCELED, $ePassAfter['status'], 'résilié, et non terminé');
		$this->assertTrue($ePassAfter['canceledAt'] !== NULL, 'avec sa date de résiliation');
		$this->assertTrue($ePassAfter['canceledBy']->notEmpty() and $ePassAfter['canceledBy']->is(\user\ConnectionLib::getOnline()), 'et qui l\'a résilié');

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$this->assertTrue($eSale['preparationStatus'] !== \selling\Sale::CANCELED, 'la vente facturée reste, comme à la résiliation');
		$this->assertEquals(2, \selling\Sale::model()->whereDuplicateOf($ePass['sale'])->count(), 'un avoir par livraison annulée');
		$this->assertEquals(0.0, PaymentLib::getDue(PassLib::getById($ePass['id']), $eSale), 'plus rien de dû');

		$this->assertEquals(0, $this->getRecordData($ePass)['deliveriesKept'], 'la fiche ne compte plus aucune livraison');

	}

	// Témoin : une livraison faite, la dernière annulée termine l'abonnement, sans résiliation
	public function testCancelLastAfterDeliveryCloses(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 2]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first()));
		$this->assertTrue($this->cancelAt($ePass, 2));

		$this->assertEquals([Pass::CLOSED, NULL], $this->getCanceled($ePass));
		$this->assertEquals(1, $this->getRecordData($ePass)['deliveriesKept'], 'la livraison faite reste comptée');

	}

	// Résilié à une livraison laissée à faire, puis celle-ci annulée : l'abonnement garde la date de sa résiliation
	public function testCancelLastKeepsCanceledAt(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 3]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$cDelivery = $this->getDeliveries($ePass);

		$this->assertTrue($this->runOpen(fn() => PassLib::cancel(new Pass([
			'id' => $ePass['id'],
			'canceledReason' => NULL,
			'cancelEnd' => $cDelivery->find(fn(Delivery $e) => $e['position'] === 1)->first()['id'],
		]))));

		$canceledAt = '2000-01-01 00:00:00';

		// Une date reconnaissable, que la base ne pose jamais : la réécrire se verrait. Écrite en direct, aucun geste ne
		// choisit la date d'une résiliation
		Pass::model()->update($ePass, ['canceledAt' => $canceledAt]);

		$this->assertEquals([Pass::ACTIVE, $canceledAt], $this->getCanceled($ePass), 'résilié, la livraison prise reste à faire');

		$this->assertTrue($this->cancelAt($ePass, 1));
		$this->assertEquals([Pass::CANCELED, $canceledAt], $this->getCanceled($ePass), 'résilié, sa date gardée');

	}

	// La route refuse une livraison qui ne s'annule pas, et annule l'autre
	public function testRoute(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$eDelivery = $this->getDeliveries($ePass)->first();

		$this->runOpen(function() use($eDelivery) {

			$this->assertTrue($this->runPage('pass/delivery', 'doCancel', 'POST', ['id' => $eDelivery['id']]) instanceof \ReloadAction);
			$action = $this->runPage('pass/delivery', 'doCancel', 'POST', ['id' => $eDelivery['id']]);
			$this->assertTrue($action instanceof \FailAction, 'annulée, la livraison ne s\'annule plus, et le second envoi le dit : '.get_class($action));

		});

	}

	private function getRefund(): \payment\Payment {

		return new \payment\Payment([
			'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
			'paidAt' => \Clock::date(),
		]);

	}

	// Un remboursement noté par le panneau de la facture d'un avoir
	private function getRefundOf(float $amount): \payment\Payment {

		return new \payment\Payment([
			'amountIncludingVat' => $amount,
			'status' => \payment\Payment::PAID,
		] + $this->getRefund()->getArrayCopy());

	}

	// Ce qui est noté sur la facture d'un avoir, et son état de paiement
	private function getRefunded(\selling\Sale $eSaleCredit): array {

		$eInvoice = \selling\InvoiceLib::getById(\selling\SaleLib::getById($eSaleCredit['id'])['invoice']['id']);

		return [$this->getPaidOn($eSaleCredit), $eInvoice['paymentStatus']];

	}

	// Les règlements payés d'une seule vente, sans ceux de ses avoirs
	private function getPaidOn(\selling\Sale $eSale): float {

		return round(\payment\Payment::model()
			->whereSale($eSale)
			->whereStatus(\payment\Payment::PAID)
			->getValue(new \Sql('SUM(amountIncludingVat)', 'float')) ?? 0.0, 2);

	}

	private function cancelAt(Pass $ePass, int $position): bool {
		return $this->runOpen(fn() => DeliveryLib::cancel($this->reload($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first())));
	}

	private function getCanceled(Pass $ePass): array {

		$ePassRead = PassLib::getById($ePass['id'], ['status', 'canceledAt']);

		return [$ePassRead['status'], $ePassRead['canceledAt']];

	}

	private function reload(Delivery $eDelivery): Delivery {

		return Delivery::model()
			->select(Delivery::getSelection() + ['pass' => Pass::getSelection()])
			->whereId($eDelivery)
			->get();

	}

}
?>
