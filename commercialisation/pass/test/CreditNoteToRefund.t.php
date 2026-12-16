<?php
namespace pass;

/**
 * L'avoir des livraisons annulées d'un abonnement n'est à rembourser que pour la part que le trop-perçu de l'abonnement
 * lui donne (`PaymentLib::getCreditNotesRefund()`), celle que « Noter le remboursement » y note. Sans trop-perçu, il
 * est déduit de ce que doit la souscription (`PaymentLib::getCreditNotesDeducted()`) : la recherche « À rembourser »
 * de la liste des ventes l'écarte, Remboursé le retient, et la colonne Règlement le dit déduit (`\selling\Sale::DEDUCTED`,
 * `\selling\SaleLib::fillPaymentStatusShown()`), sur l'avoir comme sur sa facture, ou remboursé en partie, chiffré de ce
 * qu'il a rendu, quand une part en est déjà rendue.
 *
 * L'offre : 30 € pour six livraisons à la demande, 5 € par livraison.
 *
 * Lancement : dev/test package=pass file=CreditNoteToRefund
 */
class CreditNoteToRefundTest extends PassFixtureTest {

	/**
	 * Réglé en une fois, deux livraisons faites, résilié : l'avoir des quatre autres rend 20 € que le client a réglés.
	 * Il est à rembourser jusqu'à ce que le remboursement soit noté, puis remboursé.
	 */
	public function testOverpaidCreditNoteIsToRefund(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$this->doneDeliveries($ePass, 2);

		$this->assertTrue($this->cancel($ePass), 'résilié');

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$eSaleCredit = $this->getCreditNote($eSale);

		if($this->assertDecorPresent(PaymentLib::getOverpaid($ePass, $eSale) > 0.0, 'l\'abonnement a un trop-perçu') === FALSE) {
			return;
		}

		$this->assertTrue(PaymentLib::getCreditNotesDeducted(new \Collection([$eSaleCredit]))->empty(), 'le trop-perçu rembourse l\'avoir');
		$this->assertFalse(PaymentLib::getCreditNotesDeductedByStructure($this->eStructure)->offsetExists($eSaleCredit['id']), 'la lecture par structure ne le déduit pas non plus');
		$this->assertEquals([$eSaleCredit['id']], $this->searchIds($eSaleCredit, \selling\SaleLib::SEARCH_TO_REFUND), 'À rembourser retient l\'avoir');
		$this->assertEquals(\selling\Sale::NOT_PAID, $this->getPaymentStatusShown($eSaleCredit), 'la colonne Règlement le dit à rembourser');

		$ePass['overpaid'] = PaymentLib::getOverpaid($ePass, $eSale);
		$this->assertTrue(PassLib::refundOverpaid($ePass, $this->getRefund()), 'remboursé');

		$this->assertEquals([], $this->searchIds($eSaleCredit, \selling\SaleLib::SEARCH_TO_REFUND), 'remboursé, l\'avoir sort de À rembourser');
		$this->assertEquals([$eSaleCredit['id']], $this->searchIds($eSaleCredit, \selling\SaleLib::SEARCH_REFUNDED), 'et entre dans Remboursé');
		$this->assertEquals(NULL, $this->getPaymentStatusShown($eSaleCredit), 'la colonne Règlement dit son état, remboursé');

	}

	/**
	 * La première de trois échéances réglée, deux livraisons faites, résilié : l'avoir des quatre autres ramène le dû aux
	 * 10 € réglés (`PaymentLib::isFinalCovered()`, lot S2-5a). Rien n'est à rendre au client : l'avoir est déduit.
	 */
	public function testCoveredCreditNoteIsDeducted(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$this->doneDeliveries($ePass, 2);

		$this->assertTrue($this->cancel($ePass), 'résilié');

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$eSaleCredit = $this->getCreditNote($eSale);

		if($this->assertDecorPresent([10.0, 10.0, 0.0] === [PaymentLib::getDue($ePass, $eSale), PaymentLib::getPaid($eSale), PaymentLib::getOverpaid($ePass, $eSale)], 'l\'avoir ramène le dû au réglé, sans trop-perçu') === FALSE) {
			return;
		}

		$this->assertTrue(PaymentLib::getCreditNotesDeducted(new \Collection([$eSaleCredit]))->offsetExists($eSaleCredit['id']), 'l\'avoir est déduit');
		$this->assertTrue(PaymentLib::getCreditNotesDeductedByStructure($this->eStructure)->offsetExists($eSaleCredit['id']), 'la lecture par structure le déduit aussi');
		$this->assertEquals([], $this->searchIds($eSaleCredit, \selling\SaleLib::SEARCH_TO_REFUND), 'À rembourser écarte l\'avoir déduit');
		$this->assertEquals([$eSaleCredit['id']], $this->searchIds($eSaleCredit, \selling\SaleLib::SEARCH_REFUNDED), 'Remboursé le retient');
		$this->assertEquals(\selling\Sale::DEDUCTED, $this->getPaymentStatusShown($eSaleCredit), 'la colonne Règlement le dit déduit, pas remboursé');

		$eInvoiceCredit = \selling\InvoiceLib::getById($eSaleCredit['invoice']['id']);

		$this->assertEquals([], $this->searchInvoiceIds($eInvoiceCredit, \selling\SaleLib::SEARCH_TO_REFUND), 'À rembourser écarte sa facture dans la liste des factures');
		$this->assertEquals([], $this->searchInvoiceIds($eInvoiceCredit, \selling\SaleLib::SEARCH_REFUNDED), 'Remboursé aussi : rien n\'y est rendu');
		$this->assertEquals([$eInvoiceCredit['id']], $this->searchInvoiceIds($eInvoiceCredit, \selling\SaleLib::SEARCH_DEDUCTED), 'Déduit la retient');

		$cInvoice = new \Collection([$eInvoiceCredit['id'] => $eInvoiceCredit]);
		\selling\InvoiceLib::fillPaymentStatusShown($cInvoice);

		$this->assertEquals([\selling\Sale::DEDUCTED, NULL], [$cInvoice->first()['paymentStatusShown'], $cInvoice->first()['refundedShown']], 'la colonne Règlement de la liste des factures et la fiche la disent déduite');

		// La commande de l'avoir parle au client qui la lit, et du client à un membre de la structure
		$deductedOwn = s("Déduit de votre abonnement");

		$this->assertTrue(str_contains($this->renderCreditNote($eSaleCredit, $this->getUser()), $deductedOwn), 'témoin : le client lit l\'avoir déduit de son abonnement');
		$this->assertFalse(str_contains($this->renderCreditNote($eSaleCredit, $this->getAdmin()), $deductedOwn), 'un membre ne lit pas « votre abonnement »');

	}

	// La commande de l'avoir `$eSaleCredit`, rendue par sa vue pour `$eUser`
	private function renderCreditNote(\selling\Sale $eSaleCredit, \user\User $eUser): string {

		$eUserOnline = \user\ConnectionLib::getOnline();

		try {
			\user\ConnectionLib::setOnline($eUser);
			return $this->renderView('selling/order', '/commande/{id}', ['id' => (string)$eSaleCredit['id']])[1];
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

	/**
	 * Le même avoir déduit, dont 5 € ont déjà été rendus au client par un règlement noté sur sa facture : la colonne
	 * Règlement le dit remboursé en partie, chiffré des 5 € rendus, sur l'avoir comme sur sa facture.
	 */
	public function testPartlyRefundedDeductedCreditNote(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$this->doneDeliveries($ePass, 2);

		$this->assertTrue($this->cancel($ePass), 'résilié');

		$eSale = \selling\SaleLib::getById(PassLib::getById($ePass['id'])['sale']['id']);
		$eSaleCredit = $this->getCreditNote($eSale);

		\payment\PaymentTransactionLib::addCollection(\selling\InvoiceLib::getById($eSaleCredit['invoice']['id']), new \Collection([$this->getManualPayment(-5.0)]));

		if($this->assertDecorPresent(PaymentLib::getCreditNotesDeducted(new \Collection([$eSaleCredit]))->offsetExists($eSaleCredit['id']), 'l\'avoir remboursé en partie reste déduit') === FALSE) {
			return;
		}

		$cSale = \selling\SaleLib::getByIds([$eSaleCredit['id']]);
		\selling\SaleLib::fillPaymentStatusShown($cSale);

		$this->assertEquals([\selling\Sale::PARTIAL_PAID, 5.0], [$cSale->first()['paymentStatusShown'], $cSale->first()['refundedShown']], 'la colonne Règlement de la vente dit les 5 € rendus');
		$this->assertEquals(5.0, $cSale->first()['invoice']['refundedShown'], 'sa facture, que la colonne lit, porte le chiffre');

		$cInvoice = new \Collection([$eSaleCredit['invoice']['id'] => \selling\InvoiceLib::getById($eSaleCredit['invoice']['id'])]);
		\selling\InvoiceLib::fillPaymentStatusShown($cInvoice);

		$this->assertEquals([\selling\Invoice::PARTIAL_PAID, 5.0], [$cInvoice->first()['paymentStatusShown'], $cInvoice->first()['refundedShown']], 'la liste des factures aussi');

	}

	/**
	 * Un avoir déjà remboursé en partie, par un règlement noté sur sa facture : la lecture par lots de la liste
	 * (`PaymentLib::getCreditNotesDeductedByStructure()`, `getCreditNotesDeducted()`) déduit ce que déduit la lecture
	 * d'un seul abonnement (`getOverpaid()`, `getCreditNotesRefund()`), avec trop-perçu comme sans. Les 5 € rendus
	 * comptent dans le réglé : 10 € réglés pour 5 € dus laissent un trop-perçu de 5 €, que les 5 € rendus soldent.
	 */
	public function testBatchReadingMatchesPassReading(): void {

		$cases = [
			// Réglé en une fois : 20 € de trop-perçu, dont 5 € rendus, l'avoir garde 15 € à rembourser
			['payments' => 1, 'done' => 2, 'deducted' => FALSE],
			// Première de trois échéances réglée : l'avoir est déduit, et les 5 € rendus le laissent déduit
			['payments' => 3, 'done' => 2, 'deducted' => TRUE],
			// Première de trois échéances réglée, une seule livraison faite : 5 € de trop-perçu que les 5 € rendus
			// soldent, l'avoir est déduit
			['payments' => 3, 'done' => 1, 'deducted' => TRUE],
		];

		foreach($cases as $case) {

			$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => $case['payments']] + $this->getPaid(\Clock::date()));

			$this->doneDeliveries($ePass, $case['done']);
			$this->assertTrue($this->cancel($ePass), 'résilié');

			$ePass = PassLib::getById($ePass['id']);
			$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
			$eSaleCredit = $this->getCreditNote($eSale);

			\payment\PaymentTransactionLib::addCollection(\selling\InvoiceLib::getById($eSaleCredit['invoice']['id']), new \Collection([$this->getManualPayment(-5.0)]));

			$ePass = PassLib::getById($ePass['id']);
			$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

			$deducted = PaymentLib::getCreditNotesRefund($eSale, PaymentLib::getOverpaid($ePass, $eSale))
				->find(fn(\selling\Sale $e) => ($e['refundable'] > 0.0 and $e['refund'] <= 0.0))
				->getIds();

			$this->assertEquals($case['deducted'] ? [$eSaleCredit['id']] : [], $deducted, 'l\'abonnement déduit l\'avoir, ou le laisse à rembourser, selon son trop-perçu');
			$this->assertEquals($deducted, PaymentLib::getCreditNotesDeducted(new \Collection([$eSaleCredit]))->getIds(), 'la lecture d\'une liste d\'avoirs déduit ce que déduit l\'abonnement');
			$this->assertEquals($deducted, PaymentLib::getCreditNotesDeductedByStructure($this->eStructure)->find(fn(\selling\Sale $e) => $e->is($eSaleCredit))->getIds(), 'la lecture par structure aussi');

		}

	}

	// Un remboursement noté à la main
	private function getManualPayment(float $amount): \payment\Payment {

		$ePayment = $this->getRefund();
		$ePayment['structure'] = $this->eStructure;
		$ePayment['amountIncludingVat'] = $amount;
		$ePayment['status'] = \payment\Payment::PAID;

		return $ePayment;

	}

	/**
	 * Un avoir annulé, non payé, ne rend plus rien au client : sa marque est celle d'une vente annulée non réglée, quand
	 * un avoir en cours garde celle d'un avoir à rembourser. Le libellé n'est pas ce qui s'éprouve ici : c'est que les
	 * deux marques soient les mêmes pour l'avoir annulé, et différentes pour l'avoir en cours.
	 */
	public function testCanceledCreditNoteIsNotToRefund(): void {

		$getBadge = fn(float $price, string $preparationStatus) => \payment\PaymentTransactionUi::getPaymentStatusBadge(new \selling\Sale([
			'priceIncludingVat' => $price,
			'paymentStatus' => \selling\Sale::NOT_PAID,
			'preparationStatus' => $preparationStatus,
			'paidAt' => NULL,
		]));

		$this->assertEquals($getBadge(10.0, \selling\Sale::CANCELED), $getBadge(-10.0, \selling\Sale::CANCELED), 'l\'avoir annulé a la marque d\'une vente annulée');
		$this->assertTrue($getBadge(-10.0, \selling\Sale::CONFIRMED) !== $getBadge(10.0, \selling\Sale::CONFIRMED), 'l\'avoir en cours garde la sienne');

	}

	private function createCountOffer(): Offer {
		return $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]);
	}

	private function cancel(Pass $ePass): bool {

		$cDeliveryDone = DeliveryLib::getByPass($ePass)->find(fn(Delivery $e) => $e['status'] === Delivery::DONE);

		return PassLib::cancel(new Pass([
			'id' => $ePass['id'],
			'canceledReason' => 'Déménagement',
			'cancelEnd' => $cDeliveryDone->last()['id']
		]));

	}

	private function doneDeliveries(Pass $ePass, int $number): void {

		foreach($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] <= $number and $e['status'] === Delivery::PLANNED) as $eDelivery) {
			$this->assertTrue(DeliveryLib::done($eDelivery));
		}

	}

	private function getCreditNote(\selling\Sale $eSale): \selling\Sale {

		return \selling\Sale::model()
			->select(['id', 'duplicateOf', 'pass', 'invoice'])
			->whereDuplicateOf($eSale)
			->get();

	}

	// La liste des ventes de la structure, bornée à l'avoir
	private function searchIds(\selling\Sale $eSaleCredit, string $paymentStatus): array {

		return \selling\SaleLib::getSalesByStructure($this->eStructure, search: new \Search([
			'ids' => (string)$eSaleCredit['id'],
			'paymentStatus' => $paymentStatus,
		]))->getIds();

	}

	// La liste des factures de la structure, bornée à une facture
	private function searchInvoiceIds(\selling\Invoice $eInvoice, string $paymentStatus): array {

		return \selling\InvoiceLib::getByStructure($this->eStructure, search: new \Search([
			'ids' => (string)$eInvoice['id'],
			'paymentStatus' => $paymentStatus,
		]))[0]->getIds();

	}

	// Ce que la page de la liste pose sur l'avoir pour sa colonne Règlement
	private function getPaymentStatusShown(\selling\Sale $eSaleCredit): ?string {

		$cSale = \selling\SaleLib::getByIds([$eSaleCredit['id']]);
		\selling\SaleLib::fillPaymentStatusShown($cSale);

		return $cSale->first()['paymentStatusShown'];

	}

	private function getRefund(): \payment\Payment {

		return new \payment\Payment([
			'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
			'paidAt' => \Clock::date(),
		]);

	}

}
