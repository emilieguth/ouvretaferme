<?php
namespace pass;

/**
 * « Résilier » un abonnement (`PassLib::cancel()`), dans ses trois cas : rien de livré ni de facturé, la vente est
 * annulée ; rien de livré mais des acomptes encaissés, chacun reçoit son avoir d'acompte et son remboursement, le
 * même jour ; une livraison faite ou la finale émise, la finale corrigée par l'avoir des livraisons annulées. Puis
 * ce que l'abonnement résilié accepte encore : un règlement qui ramène au dû, jamais au-delà, un encaissement de
 * prestataire qui fait un trop-perçu sans facture d'acompte, et « Rembourser » ce trop-perçu (`refundOverpaid()`).
 *
 * L'offre : 30 € pour six livraisons à la demande, 5 € par livraison, faites le jour du geste.
 *
 * Lancement : dev/test package=pass file=Cancel
 */
class CancelTest extends PassFixtureTest {

	public function testNothingInvoiced(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL]);

		$this->assertTrue(PassLib::cancel($this->getReason($ePass)), 'résilié');

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertEquals(Pass::CANCELED, $ePass['status']);
		$this->assertEquals('Déménagement', $ePass['canceledReason']);
		$this->assertEquals(\selling\Sale::CANCELED, $eSale['preparationStatus'], 'la vente est annulée');
		$this->assertEquals([Delivery::CANCELED], array_values(array_unique($this->getDeliveries($ePass)->getColumn('status'))), 'toutes les livraisons sont annulées');
		$this->assertEquals(0, \selling\Invoice::model()->whereDepositSale($eSale)->count(), 'aucune facture');
		$this->assertTrue($this->getCreditNotes($eSale)->empty(), 'aucun avoir');

		$this->assertTrue($this->fails(fn() => PassLib::cancel($this->getReason($ePass))), 'une seconde résiliation est refusée');

	}

	/**
	 * Rien de livré, deux acomptes de 10 € : deux avoirs d'acompte, miroirs négatifs de leur acompte, qui le citent
	 * (`creditNoteOf`) et portent chacun le remboursement noté au geste. Plus rien n'est dû.
	 */
	public function testDeposits(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertFalse($this->addPayment($eSale, 10.0));

		// L'acompte du second règlement est généré à la validation de sa transaction : la passe des factures qui ne l'a
		// pas encore pris se joue en le remettant en attente, ce que le produit ne fait que sur une génération échouée
		$eInvoiceWaiting = \selling\Invoice::model()
			->select('id')
			->whereDepositSale($eSale)
			->sort(['id' => SORT_DESC])
			->get();

		\selling\Invoice::model()->update($eInvoiceWaiting, ['status' => \selling\Invoice::CONFIRMED, 'generation' => \selling\Invoice::WAITING]);

		$this->assertTrue($this->fails(fn() => PassLib::cancel($this->getReason($ePass), $this->getRefund())), 'un acompte qui attend sa génération refuse la résiliation');
		$this->assertEquals(Pass::ACTIVE, PassLib::getById($ePass['id'])['status'], 'rien n\'est écrit');

		$this->generateDeposits($eSale);

		$this->assertTrue($this->fails(fn() => PassLib::cancel($this->getReason($ePass))), 'sans le mode du remboursement, refusé');
		$this->assertEquals(Pass::ACTIVE, PassLib::getById($ePass['id'])['status'], 'rien n\'est écrit');

		$this->assertTrue(PassLib::cancel($this->getReason($ePass), $this->getRefund()), 'résilié');

		$cInvoice = \selling\Invoice::model()
			->select(['id', 'priceIncludingVat', 'priceExcludingVat', 'vat', 'creditNoteOf', 'depositPayment' => ['amountIncludingVat', 'status'], 'date'])
			->whereDepositSale($eSale)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

		$cInvoiceDeposit = $cInvoice->find(fn(\selling\Invoice $e) => $e['creditNoteOf']->empty());
		$cInvoiceCredit = $cInvoice->find(fn(\selling\Invoice $e) => $e['creditNoteOf']->notEmpty());

		$this->assertEquals(2, $cInvoiceCredit->count(), 'un avoir par acompte');

		foreach($cInvoiceCredit as $eInvoiceCredit) {

			$eInvoiceDeposit = $cInvoiceDeposit[$eInvoiceCredit['creditNoteOf']['id']];

			$this->assertEquals(
				[-$eInvoiceDeposit['priceIncludingVat'], -$eInvoiceDeposit['priceExcludingVat'], -$eInvoiceDeposit['vat']],
				[$eInvoiceCredit['priceIncludingVat'], $eInvoiceCredit['priceExcludingVat'], $eInvoiceCredit['vat']],
				'l\'avoir est le miroir de son acompte, HT et TVA compris'
			);
			$this->assertEquals([-10.0, \payment\Payment::PAID], [$eInvoiceCredit['depositPayment']['amountIncludingVat'], $eInvoiceCredit['depositPayment']['status']], 'il porte le remboursement');
			$this->assertEquals(\Clock::date(), $eInvoiceCredit['date'], 'daté du jour');

		}

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(\selling\Sale::CANCELED, $eSale['preparationStatus'], 'la vente est annulée');
		$this->assertEquals(\selling\Sale::NOT_PAID, $eSale['paymentStatus'], 'les acomptes rendus, la vente n\'est plus payée en partie');

		// Les acomptes rendus, aucune facture finale ne vient les reprendre : ni la passe des finales manquantes, ni un
		// règlement qui arrive ensuite (`invoiceOnPayment()`)
		PassLib::invoiceMissing();
		$this->assertTrue(\selling\SaleLib::getById($eSale['id'])['invoice']->empty(), 'aucune finale ne reprend les avoirs d\'acompte');
		$this->assertEquals(0.0, PaymentLib::getDue($ePass, $eSale), 'plus rien n\'est dû');
		$this->assertEquals(0.0, PaymentLib::getOverpaid($ePass, $eSale));
		$this->assertTrue(PaymentLib::getByPass($ePass)->empty(), 'les échéances sont retirées');

		$this->assertTrue($this->addPayment($eSale, 10.0), 'un règlement après le remboursement est refusé');

		// La finale reprendrait toute facture d'acompte non annulée, avoirs compris (`InvoiceLib::handleDepositsBeforeCreate()`) :
		// la vente annulée n'en reçoit plus, même au passage du règlement
		PassLib::invoiceOnPayment(\selling\SaleLib::getById($eSale['id']));
		$this->assertTrue(\selling\SaleLib::getById($eSale['id'])['invoice']->empty(), 'aucune finale ne reprend les avoirs d\'acompte');

		// Un acompte n'a qu'un avoir
		$this->assertTrue($this->throws(fn() => \selling\InvoiceLib::createDepositCreditNote(
			\selling\InvoiceLib::getById($cInvoiceDeposit->first()['id'], \selling\Invoice::getSelection()),
			$this->getRefund(),
			\Clock::date()
		)), 'un second avoir du même acompte est refusé');

		$eInvoiceCorrected = \selling\InvoiceLib::getCorrectedByCreditNote(\selling\InvoiceLib::getById($cInvoiceCredit->first()['id'], \selling\Invoice::getSelection()));
		$this->assertEquals([$cInvoiceCredit->first()['creditNoteOf']['id']], $eInvoiceCorrected->getIds(), 'l\'avoir cite son acompte (BT-25)');

	}

	/**
	 * Réglé en une fois, deux livraisons faites : la finale est corrigée par l'avoir des quatre livraisons annulées.
	 * Le client doit les deux livraisons faites, à leur part (`DeliveryLib::getShares()`, arrondie au centime
	 * inférieur sauf la dernière), et le reste des 30 € réglés est un trop-perçu, rendu par « Rembourser ».
	 */
	public function testDeliveredThenOverpaid(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$this->doneDeliveries($ePass, 2);
		$delivered = $this->getDelivered($ePass, 2);

		$this->assertTrue(PassLib::cancel($this->getReason($ePass)));

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$cSaleCredit = $this->getCreditNotes($eSale);

		$this->assertEquals(1, $cSaleCredit->count(), 'un avoir');
		$this->assertEquals(round($delivered - 30.0, 2), $cSaleCredit->first()['priceIncludingVat'], 'il rend quatre livraisons');
		$this->assertTrue($cSaleCredit->first()['invoice']->notEmpty(), 'il est facturé');
		$this->assertEquals(\selling\Sale::DELIVERED, $eSale['preparationStatus'], 'la souscription reste livrée');

		$cDelivery = $this->getDeliveries($ePass);
		$this->assertEquals(4, $cDelivery->find(fn(Delivery $e) => $e['status'] === Delivery::CANCELED and $e['creditNote']->is($cSaleCredit->first()))->count(), 'les livraisons annulées citent leur avoir');

		$this->assertEquals($delivered, PaymentLib::getDue($ePass, $eSale));
		$this->assertEquals(round(30.0 - $delivered, 2), PaymentLib::getOverpaid($ePass, $eSale));

		$ePass['overpaid'] = round(30.0 - $delivered, 2);
		$this->assertTrue($ePass->acceptRefund());

		$this->assertTrue(PassLib::refundOverpaid($ePass, $this->getRefund()), 'remboursé');
		$this->assertEquals(0.0, PaymentLib::getOverpaid($ePass, \selling\SaleLib::getById($eSale['id'])), 'plus de trop-perçu');
		$this->assertTrue($this->fails(fn() => PassLib::refundOverpaid($ePass, $this->getRefund())), 'un second remboursement est refusé');

	}

	/**
	 * En trois fois, la première réglée, une livraison faite : la finale est émise du jour et reprend l'acompte,
	 * l'avoir rend cinq livraisons. Le client doit la livraison faite, 5 €, et en a réglé 10 € : l'échéance réglée
	 * reste entière, les autres sont retirées, et les 5 € de plus sont un trop-perçu, plus petit que l'avoir.
	 */
	public function testDepositThenDelivered(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->generateDeposits($eSale);
		$this->doneDeliveries($ePass, 1);
		$delivered = $this->getDelivered($ePass, 1);

		$this->assertEquals(5.0, $delivered, 'témoin : 30 € en 6 livraisons, 5 € la livraison');

		$this->assertTrue(PassLib::cancel($this->getReason($ePass)));

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertTrue($eSale['invoice']->notEmpty(), 'la finale est émise');
		$this->assertEquals(\Clock::date(), \selling\InvoiceLib::getById($eSale['invoice']['id'])['date'], 'du jour');
		$this->assertEquals(round($delivered - 30.0, 2), $this->getCreditNotes($eSale)->first()['priceIncludingVat']);
		$this->assertEquals([$delivered, round(10.0 - $delivered, 2)], [PaymentLib::getDue($ePass, $eSale), PaymentLib::getOverpaid($ePass, $eSale)]);
		$this->assertEquals([10.0], array_values(PaymentLib::getByPass($ePass)->getColumn('amount')), 'l\'échéance réglée reste entière, les autres sont retirées');

		// Le trop-perçu, plus petit que l'avoir, y est rendu en partie : la fiche dit le compte soldé, sans rien à
		// régler ni à rendre (`PassUi::getRecordCreditedAmount()`), et l'avoir ce qui en est remboursé
		$overpaid = round(10.0 - $delivered, 2);

		$this->assertTrue(PassLib::refundOverpaid($ePass, $this->getRefund()));

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(0.0, PaymentLib::getOverpaid($ePass, $eSale), 'rien à rendre');
		$this->assertEquals(0.0, round(PaymentLib::getDue($ePass, $eSale) - PaymentLib::getPaid($eSale), 2), 'rien à régler');

		// La fiche lit les avoirs une fois et les passe : le réglé et le trop-perçu sont ceux qui les relisent
		$cSaleCredit = PaymentLib::getCreditNotes($eSale);
		$this->assertEquals(PaymentLib::getPaid($eSale), PaymentLib::getPaid($eSale, $cSaleCredit), 'le réglé avec les avoirs passés');
		$this->assertEquals(PaymentLib::getOverpaid($ePass, $eSale), PaymentLib::getOverpaid($ePass, $eSale, $cSaleCredit), 'le trop-perçu avec les avoirs passés');
		$this->assertEquals($overpaid, round(PaymentLib::getPaid($eSale, new \Collection()) - PaymentLib::getPaid($eSale, $cSaleCredit), 2), 'les avoirs passés sont lus, une collection vide ne relit rien');

		$cDelivery = DeliveryLib::getByPass($ePass, canceled: TRUE);
		PaymentLib::fillCreditNotes($ePass, $cSaleCredit, $cDelivery);

		$this->assertEquals(1, $ePass['creditNotes']);
		$this->assertEquals($overpaid, $ePass['creditNoteCanceled']['refunded'], 'l\'avoir de la résiliation dit ce qui en est remboursé');

		// La rangée Règlement dit les montants de la tête : le réglé net du remboursement sur le dû après la résiliation,
		// et non le réglé des échéances, acompte rendu compris, sur le prix
		PaymentLib::fill($ePass);
		$ePass['paid'] = PaymentLib::getPaid($eSale);
		$ePass['due'] = PaymentLib::getDue($ePass, $eSale);
		$ePass['overpaid'] = PaymentLib::getOverpaid($ePass, $eSale);
		PaymentLib::fillSettled($ePass, $eSale);

		$this->assertTrue($ePass['credited']);
		$this->assertEquals(10.0, $ePass['paymentPaid'], 'témoin : les échéances comptent l\'acompte entier');
		$this->assertEquals([$delivered, $delivered], [$ePass['settledPaid'], $ePass['settledDue']], 'réglé sur dû, après la résiliation');

	}

	/**
	 * 36 € en trois fois, deux échéances réglées, une livraison faite : la résiliation laisse 6 € dus, et 24 € sont
	 * reçus. Les deux échéances réglées restent entières et réglées, aucune n'est en retard, seule la troisième est
	 * retirée, comme le panneau l'annonçait, et les 18 € de plus sont un trop-perçu.
	 */
	public function testCancelKeepsPaidPayments(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6, 'price' => 36.0]), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertFalse($this->addPayment($eSale, 12.0), 'la 2e échéance est réglée');

		$this->generateDeposits($eSale);
		$this->doneDeliveries($ePass, 1);
		$delivered = $this->getDelivered($ePass, 1);

		$this->assertEquals(6.0, $delivered, 'témoin : 36 € en 6 livraisons, 6 € la livraison');

		$effects = $this->getEffects($ePass, $this->getReason($ePass));

		$this->assertEquals([12.0, 1, FALSE], [$effects['paymentsRemoved'], $effects['cPaymentRemoved']->count(), $effects['paymentsReduced']], 'le panneau annonce la 3e retirée, et elle seule');

		$this->assertTrue(PassLib::cancel($this->getReason($ePass)));

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		PaymentLib::fill($ePass);

		$this->assertEquals([12.0, 12.0], array_values($ePass['cPayment']->getColumn('amount')), 'les échéances réglées restent entières');
		$this->assertEquals([TRUE, TRUE], array_values($ePass['cPayment']->getColumn('paid')), 'et réglées');
		$this->assertEquals([FALSE, FALSE], array_values($ePass['cPayment']->getColumn('late')), 'aucune en retard');
		$this->assertEquals(round(24.0 - $delivered, 2), PaymentLib::getOverpaid($ePass, $eSale), 'le reçu au-delà du dû est un trop-perçu');

	}

	/**
	 * Réglé en entier en trois fois, résilié après la 4e : 10 € de trop-perçu, rendus par l'avoir de la résiliation
	 * (`PassLib::refundOverpaid()`), puis la 4e, gardée, est annulée. Le remboursement est noté sur l'avoir, pas sur la
	 * souscription : les deux troncatures gardent les trois échéances, toutes réglées.
	 */
	public function testRefundBetweenTruncations(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertFalse($this->addPayment($eSale, 10.0));
		$this->assertFalse($this->addPayment($eSale, 10.0));

		$this->generateDeposits($eSale);
		$this->doneDeliveries($ePass, 2);

		$this->assertTrue(PassLib::cancel($this->getReason($ePass, 4)), 'résilié après la 4e');

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(10.0, PaymentLib::getOverpaid($ePass, $eSale), 'témoin : les 5e et 6e sont réglées en trop');
		$this->assertTrue(PassLib::refundOverpaid($ePass, $this->getRefund()));

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 4)->first();
		$this->assertTrue(DeliveryLib::cancel($eDelivery), 'la 4e, gardée, est annulée');

		$ePass = PassLib::getById($ePass['id']);
		PaymentLib::fill($ePass);

		$this->assertEquals([10.0, 10.0, 10.0], array_values($ePass['cPayment']->getColumn('amount')), 'les échéances restent');
		$this->assertEquals([TRUE, TRUE, TRUE], array_values($ePass['cPayment']->getColumn('paid')), 'toutes réglées');

		// La rangée Règlement de la fiche dit le reçu sur les échéances, comme l'échéancier, puis le remboursé, et la tête
		// le réglé qui reste après lui
		$ePassFiche = $this->getFiche($ePass);

		$this->assertEquals([30.0, 30.0, 10.0], [$ePassFiche['paymentPaid'], $ePassFiche['paymentTotal'], $ePassFiche['creditNotesRefunded']], 'reçu sur échéances, puis remboursé');
		$this->assertEquals(round($ePassFiche['paymentPaid'] - $ePassFiche['creditNotesRefunded'], 2), $ePassFiche['paid'], 'le réglé de la tête est le reçu moins le remboursé');

	}

	/**
	 * La console, la feuille de distribution et son export disent ce que dit la fiche (`PaymentLib::fillSettled()`),
	 * lu pour toute la liste (`PaymentLib::fillSettledByPasses()`) : un abonnement résilié qui a réglé ce qu'il doit ne
	 * reste pas « À régler », même si sa vente reste « Payée partiellement », et n'a pas d'échéance en retard ; un
	 * trop-perçu se dit ; la feuille imprime ce qui reste dû, et non le prix.
	 */
	public function testConsoleSettled(): void {

		// Résilié après la 2e : 10 € dus, 10 € réglés
		$ePassCanceled = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$this->generateDeposits(\selling\SaleLib::getById($ePassCanceled['sale']['id']));
		$this->doneDeliveries($ePassCanceled, 1);
		$this->assertTrue(PassLib::cancel($this->getReason($ePassCanceled, 2)));

		$ePassPaid = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$ePassUnpaid = $this->subscribe($this->createCountOffer(), ['startAt' => NULL]);

		// Résilié après la 4e, réglé en entier : 10 € de trop-perçu
		$ePassOverpaid = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$this->doneDeliveries($ePassOverpaid, 2);
		$this->assertTrue(PassLib::cancel($this->getReason($ePassOverpaid, 4)));

		$data = $this->getConsoleData();

		$cPass = new \Collection();

		foreach($data->ccPass as $cPassOffer) {
			$cPass->mergeCollection($cPassOffer, reindex: FALSE);
		}

		$expected = [
			// Ses avoirs couvrent la finale : la fiche le dit payé (`PaymentLib::isFinalCovered()`)
			$ePassCanceled['id'] => [TRUE, \selling\Sale::PAID],
			$ePassPaid['id'] => [TRUE, NULL],
			$ePassUnpaid['id'] => [FALSE, NULL],
			$ePassOverpaid['id'] => [TRUE, \selling\Sale::OVERPAID],
		];

		foreach($expected as $id => [$settled, $status]) {

			$ePassConsole = $cPass[$id];

			// La règle de la fiche, lue abonnement par abonnement
			$ePassFiche = PassLib::getById($id, Pass::getSelection());
			$eSale = \selling\SaleLib::getById($ePassFiche['sale']['id']);
			$ePassFiche['paid'] = PaymentLib::getPaid($eSale);
			$ePassFiche['due'] = PaymentLib::getDue($ePassFiche, $eSale);
			$ePassFiche['overpaid'] = PaymentLib::getOverpaid($ePassFiche, $eSale);
			PaymentLib::fillSettled($ePassFiche, $eSale);

			$keys = ['isSettled', 'settledStatus', 'settledPaid', 'settledDue'];

			$this->assertEquals($ePassFiche->extracts($keys), $ePassConsole->extracts($keys), 'la console lit ce que lit la fiche, abonnement '.$id);
			$this->assertEquals([$settled, $status], [$ePassConsole['isSettled'], $ePassConsole['settledStatus']], 'abonnement '.$id);

		}

		$this->assertFalse($cPass[$ePassCanceled['id']]->isPaid(), 'témoin : la vente du résilié reste « Payée partiellement »');
		$this->assertEquals(NULL, $cPass[$ePassCanceled['id']]['paymentLate'], 'le résilié soldé n\'a pas d\'échéance en retard');

	}

	/**
	 * Réglé d'une échéance sur trois, l'abonné est sur la feuille de distribution « À régler » de ce qui reste, 20 €, et
	 * l'export écrit le même reste.
	 */
	public function testSheetRemaining(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));
		$date = $this->getDeliveries($ePass)->first()['date'];

		$cDelivery = DeliveryLib::getByDate($this->eStructure, $date);
		PaymentLib::fillSettledByPasses($cDelivery->getColumnCollection('pass'));

		$ccDelivery = DeliveryLib::groupByCustomer($cDelivery);

		$html = new DeliveryUi()->getPdf($this->eStructure, $date, $ccDelivery, $cDelivery->count(), 1, DeliveryLib::getSummary($cDelivery), new \Collection(), FALSE);

		// La feuille est un document imprimé remis aux livreurs : son texte est le contrat
		$this->assertTrue(str_contains($html, 'À régler '.\util\TextUi::money(20.0)), 'la feuille dit le reste');
		$this->assertFalse(str_contains($html, 'À régler '.\util\TextUi::money(30.0)), 'et non le prix');

		$export = new DeliveryUi()->getExport($ccDelivery, $date);

		$this->assertEquals([\util\TextUi::csvNumber(20.0)], array_values(array_filter(array_column(array_slice($export, 1), 11))), 'l\'export écrit le même reste');

	}

	/**
	 * Ce que le panneau « Résilier » annonce retirer des échéances non réglées est ce que la résiliation retire : avec
	 * une livraison prise, le reçu de la souscription reste, et un reçu qui tombe au milieu d'une échéance la réduit ;
	 * sans, l'avoir d'acompte le rend sur la souscription avant la troncature, et l'échéance réglée sort avec les autres.
	 * Le règlement de 5 € est écrit en base : le panneau de la vente refuse un montant qui n'est pas une échéance
	 * (`PaymentLib::acceptPaidAmount()`), un prestataire peut l'envoyer.
	 */
	public function testCancelEffectsMatchTruncate(): void {

		$cases = [
			'une livraison prise' => [1, 0.0, [10.0], 20.0],
			'aucune livraison prise' => [0, 0.0, [], 20.0],
			'un reçu au milieu d\'une échéance' => [1, 5.0, [10.0, 5.0], 15.0],
		];

		foreach($cases as $case => [$done, $extra, $kept, $unpaid]) {

			$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
			$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

			if($extra > 0.0) {

				$ePaymentProvider = new \payment\Payment([
					'source' => \payment\Payment::SALE,
					'sale' => $eSale,
					'customer' => $eSale['customer'],
					'structure' => $this->eStructure,
					'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
					'methodName' => 'Prestataire',
					'amountIncludingVat' => $extra,
					'status' => \payment\Payment::PAID,
					'paidAt' => \Clock::date(),
				]);

				\payment\Payment::model()->insert($ePaymentProvider);

			}

			$this->generateDeposits($eSale);
			$this->doneDeliveries($ePass, $done);

			$effects = $this->getEffects($ePass, $this->getReason($ePass));

			$ePassBefore = PassLib::getById($ePass['id']);
			PaymentLib::fill($ePassBefore);

			// Sans livraison prise, les acomptes sont rendus par le mode du remboursement
			$this->assertTrue(PassLib::cancel($this->getReason($ePass), $done ? new \payment\Payment() : $this->getRefund()), $case);

			$cPaymentAfter = PaymentLib::getByPass($ePass);

			$removed = 0.0;
			$touched = 0;

			foreach($ePassBefore['cPayment']->find(fn(Payment $e) => $e['paid'] === FALSE) as $position => $ePayment) {

				$after = $cPaymentAfter->offsetExists($position) ? $cPaymentAfter[$position]['amount'] : 0.0;

				if($after < $ePayment['amount']) {
					$removed = round($removed + $ePayment['amount'] - $after, 2);
					$touched++;
				}

			}

			$this->assertEquals($kept, array_values($cPaymentAfter->getColumn('amount')), $case.' : ce qui reste des échéances couvre le reçu');
			$this->assertEquals($unpaid, $removed, $case.' : ce qui est ôté des échéances non réglées');
			$this->assertEquals([$removed, $touched], [$effects['paymentsRemoved'], $effects['cPaymentRemoved']->count()], $case.' : le panneau l\'annonçait');

		}

	}

	/**
	 * En deux fois, la première réglée, deux livraisons faites puis résilié : la résiliation retire la seconde échéance
	 * et la vente reste « Payé partiellement ». La fiche garde les deux échéances de la souscription, et son état est
	 * celui de l'abonnement, en trop-perçu, puis payé une fois le trop-perçu rendu.
	 */
	public function testFicheAfterCancelKeepsTheSubscription(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 2] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->generateDeposits($eSale);
		$this->doneDeliveries($ePass, 2);

		$this->assertTrue(PassLib::cancel($this->getReason($ePass)));

		$this->assertEquals(\selling\Sale::PARTIAL_PAID, \selling\SaleLib::getById($eSale['id'])['paymentStatus'], 'témoin : la vente se dit réglée en partie');

		$ePassFiche = $this->getFiche($ePass);

		$this->assertEquals(1, $ePassFiche['cPayment']->count(), 'témoin : une échéance retirée');
		$this->assertEquals(2, $ePassFiche['payments'], 'les échéances de la souscription');
		$this->assertEquals(\selling\Sale::OVERPAID, $ePassFiche['settledStatus'], 'en trop-perçu, pas à régler');

		$this->assertTrue(PassLib::refundOverpaid(PassLib::getById($ePass['id']), $this->getRefund()));

		$ePassFiche = $this->getFiche($ePass);

		$this->assertEquals(\selling\Sale::PARTIAL_PAID, \selling\SaleLib::getById($eSale['id'])['paymentStatus'], 'témoin : la vente reste réglée en partie');
		$this->assertEquals([\selling\Sale::PAID, TRUE], [$ePassFiche['settledStatus'], $ePassFiche['isSettled']], 'remboursé, l\'abonnement ne doit plus rien et sa finale, que l\'avoir couvre, se dit payée');

	}

	/**
	 * En cours et sans finale, le réglé au-delà des acomptes n'est pas un trop-perçu : une vente reprise en comptabilité
	 * ne reçoit plus d'acompte (`invoiceOnPayment()`), et ce que règle le client reste dû sur la souscription.
	 */
	public function testNoOverpaidWithoutFinal(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->generateDeposits($eSale);

		// Sans le journal : l'empreinte que pose la reprise en comptabilité, qu'un décor de vente n'a pas à jouer
		\selling\Sale::model()->update($eSale, ['accountingHash' => 'zztest'.uniqid()]);

		$this->assertFalse($this->addPayment(\selling\SaleLib::getById($eSale['id']), 10.0));

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals([20.0, 10.0], [PaymentLib::getPaid($eSale), PaymentLib::getDue($ePass, $eSale)], 'témoin : un seul acompte pour deux règlements');
		$this->assertEquals(0.0, PaymentLib::getOverpaid($ePass, $eSale), 'aucun trop-perçu sans finale');
		$this->assertFalse(PassLib::refundOverpaid($ePass, $this->getRefund()), '« Noter le remboursement » refusé');
		$this->assertEquals(20.0, PaymentLib::getPaid(\selling\SaleLib::getById($eSale['id'])), 'rien n\'est rendu');

	}

	/**
	 * Le cas mixte : en trois fois de 10 €, deux réglées, trois livraisons faites, résilié sur la 3e. La finale reprend
	 * les acomptes, le reste dû est le prix des trois livraisons moins les 20 € réglés : ce solde se règle, un centime de
	 * plus se refuse.
	 */
	public function testMixedBalance(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertFalse($this->addPayment($eSale, 10.0));
		$this->generateDeposits($eSale);
		$this->doneDeliveries($ePass, 3);
		$delivered = $this->getDelivered($ePass, 3);

		$this->assertTrue(PassLib::cancel($this->getReason($ePass, 3)), 'résilié sur la 3e');

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($eSale['id']);
		$balance = round($delivered - 20.0, 2);

		$this->assertEquals(Pass::CANCELED, $ePass['status']);
		$this->assertTrue($eSale['invoice']->notEmpty(), 'la finale est émise');
		$this->assertEquals($delivered, PaymentLib::getDue($ePass, $eSale), 'le dû est le prix des livraisons faites');

		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

		$this->assertTrue($this->fails(fn() => \payment\PaymentTransactionLib::addCollection($eInvoice, new \Collection([$this->getPayment(round($balance + 0.01, 2))]))), 'un centime de plus que le solde est refusé');
		$this->assertFalse($this->fails(fn() => \payment\PaymentTransactionLib::addCollection($eInvoice, new \Collection([$this->getPayment($balance)]))), 'le solde est admis');
		$this->assertEquals([$delivered, 0.0], [PaymentLib::getPaid(\selling\SaleLib::getById($eSale['id'])), PaymentLib::getOverpaid($ePass, \selling\SaleLib::getById($eSale['id']))], 'soldé, sans trop-perçu');

	}

	/**
	 * Un encaissement de prestataire arrivé après la résiliation entre tel quel (`$collected`) : il ne reçoit pas de
	 * facture d'acompte, c'est une somme à rendre, que la fiche montre en trop-perçu.
	 */
	public function testCollectedAfterCancel(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->generateDeposits($eSale);

		$this->assertTrue(PassLib::cancel($this->getReason($ePass), $this->getRefund()));

		$deposits = \selling\Invoice::model()->whereDepositSale($eSale)->count();

		\payment\PaymentTransactionLib::addCollection(\selling\SaleLib::getById($eSale['id']), new \Collection([$this->getPayment(10.0)]), collected: TRUE);

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals($deposits, \selling\Invoice::model()->whereDepositSale($eSale)->count(), 'aucune facture d\'acompte');
		$this->assertEquals(10.0, PaymentLib::getOverpaid($ePass, $eSale), 'un trop-perçu');

		$this->assertTrue(PassLib::refundOverpaid($ePass, $this->getRefund()));
		$this->assertEquals(0.0, PaymentLib::getOverpaid($ePass, \selling\SaleLib::getById($eSale['id'])));

	}

	/**
	 * La fiche dit le trop-perçu de l'abonnement, et non l'état de la pièce qui porte les règlements : l'acompte rendu à
	 * la résiliation, les 10 € arrivés ensuite laissent la vente « Payé partiellement » sur son prix. Remboursé,
	 * la fiche reprend l'état de la pièce.
	 */
	public function testFicheCollectedAfterCancel(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->generateDeposits($eSale);

		$this->assertTrue(PassLib::cancel($this->getReason($ePass), $this->getRefund()));

		\payment\PaymentTransactionLib::addCollection(\selling\SaleLib::getById($eSale['id']), new \Collection([$this->getPayment(10.0)]), collected: TRUE);

		$this->assertEquals(\selling\Sale::PARTIAL_PAID, \selling\SaleLib::getById($eSale['id'])['paymentStatus'], 'témoin : la vente se dit réglée en partie');

		$ePassFiche = $this->getFiche($ePass);

		$this->assertEquals([10.0, \selling\Sale::OVERPAID], [$ePassFiche['overpaid'], $ePassFiche['settledStatus']], 'la fiche dit le trop-perçu');

		$this->assertTrue(PassLib::refundOverpaid(PassLib::getById($ePass['id']), $this->getRefund()));

		$this->assertEquals(NULL, $this->getFiche($ePass)['settledStatus'], 'remboursé, l\'état est celui de la pièce');

	}

	/**
	 * Avec finale réglée au-delà de son montant après l'avoir : la finale se dit en trop-perçu de 10 €, l'abonnement de
	 * l'avoir et des 10 €. La fiche dit l'état de l'abonnement, que sa tête chiffre une fois.
	 */
	public function testFicheCollectedAfterCancelWithFinal(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$this->doneDeliveries($ePass, 2);

		$this->assertTrue(PassLib::cancel($this->getReason($ePass)));

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);
		$credit = -$this->getCreditNotes($eSale)->first()['priceIncludingVat'];

		\payment\PaymentTransactionLib::addCollection($eInvoice, new \Collection([$this->getPayment(10.0)]), collected: TRUE);

		$this->assertEquals(\selling\Sale::OVERPAID, \selling\InvoiceLib::getById($eInvoice['id'])['paymentStatus'], 'témoin : la finale se dit en trop-perçu');

		$ePassFiche = $this->getFiche($ePass);

		$this->assertEquals([round($credit + 10.0, 2), \selling\Sale::OVERPAID], [$ePassFiche['overpaid'], $ePassFiche['settledStatus']], 'la fiche dit le trop-perçu de l\'abonnement');

	}

	/**
	 * Avec finale : réglé en une fois, deux livraisons faites, résilié, puis un encaissement de prestataire de 10 €
	 * arrivé sur la finale. Le remboursement rend l'avoir des quatre livraisons sur sa facture, à son montant, et les
	 * 10 € qu'aucun avoir ne fonde sur la finale, qui les a reçus : l'avoir et la finale sont payés.
	 */
	public function testCollectedAfterCancelWithFinal(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$this->doneDeliveries($ePass, 2);

		$this->assertTrue(PassLib::cancel($this->getReason($ePass)));

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);
		$eSaleCredit = $this->getCreditNotes($eSale)->first();
		$credit = -$eSaleCredit['priceIncludingVat'];

		\payment\PaymentTransactionLib::addCollection($eInvoice, new \Collection([$this->getPayment(10.0)]), collected: TRUE);

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(round($credit + 10.0, 2), PaymentLib::getOverpaid($ePass, $eSale), 'témoin : l\'avoir et l\'encaissement sont à rendre');

		$this->assertTrue(PassLib::refundOverpaid($ePass, $this->getRefund()));

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$eInvoiceCredit = \selling\InvoiceLib::getById(\selling\SaleLib::getById($eSaleCredit['id'])['invoice']['id']);

		$this->assertEquals([-$credit, \selling\Sale::PAID], [$this->getPaidOn($eSaleCredit), $eInvoiceCredit['paymentStatus']], 'l\'avoir reçoit son montant, payé');
		$this->assertEquals([30.0, \selling\Sale::PAID], [$this->getPaidOn($eSale), \selling\InvoiceLib::getById($eInvoice['id'])['paymentStatus']], 'la finale rend les 10 €, payée');
		$this->assertEquals(0.0, PaymentLib::getOverpaid($ePass, $eSale), 'plus de trop-perçu');

	}

	/**
	 * Réglé en une fois, deux livraisons faites, résilié après la 4e : les 3e et 4e restent à faire, les deux dernières
	 * sont annulées par un avoir de leur prix. L'abonnement court jusqu'à sa dernière livraison prise, ne se résilie
	 * plus, ne se renouvelle pas, et passe à résilié une fois elle faite. Cette livraison, marquée après la résiliation,
	 * se remet à livrer (`Delivery::acceptUndoCanceled()`).
	 */
	public function testFutureEnd(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$this->doneDeliveries($ePass, 2);

		// Proposées : la 2e, faite, puis les 3e, 4e et 5e ; ni la 1re, faite avant, ni la 6e, la dernière
		$this->assertTrue($this->fails(fn() => PassLib::cancel($this->getReason($ePass, 1))), 'une livraison faite avant la dernière est refusée');
		$this->assertTrue($this->fails(fn() => PassLib::cancel($this->getReason($ePass, 6))), 'la dernière livraison est refusée');

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$ePassFill = PassLib::getById($ePass['id']);
		PaymentLib::fill($ePassFill);
		PassLib::fillCancel($ePassFill);

		$this->assertEquals([2, 3, 4, 5], array_values($ePassFill['cCancelEnd']->getColumn('rank')), 'les dernières livraisons prises proposées');

		$eDeliveryEnd = $ePassFill['cCancelEnd']->find(fn(Delivery $e) => $e['rank'] === 4)->first();

		// Tout est réglé : aucune échéance ne tombe, et ce que l'avoir rend est réglé en trop
		$this->assertEquals(0.0, $eDeliveryEnd['effects']['paymentsRemoved'], 'une échéance payée n\'est pas annoncée comme retirée');
		$this->assertEquals($eDeliveryEnd['effects']['credit'], $eDeliveryEnd['effects']['overpaid'], 'le trop-perçu annoncé est le prix des livraisons annulées');

		// `acceptUndoCanceled()` compare `canceledAt` à `doneAt` à la seconde : à l'heure de la machine, la résiliation
		// et le marquage de la 4e tomberaient dans la même seconde ou non selon la passe, l'horloge les sépare.
		$this->setClock(\Clock::datetime());

		$this->assertTrue(PassLib::cancel($this->getReason($ePass, 4)), 'résilié après la 4e');

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($eSale['id']);
		$cSaleCredit = $this->getCreditNotes($eSale);

		$this->assertEquals(Pass::ACTIVE, $ePass['status'], 'il court jusqu\'à la 4e');
		$this->assertTrue($ePass['canceledAt'] !== NULL, 'la résiliation est notée');
		$this->assertEquals(2, $this->getFicheData($ePass)->cDeliveryPlanned->count(), 'la fiche compte les livraisons prises qui restent à faire');
		$this->assertTrue($eSale['invoice']->notEmpty(), 'la finale est émise');
		$this->assertEquals(round($this->getDelivered($ePass, 4) - 30.0, 2), $cSaleCredit->first()['priceIncludingVat'], 'l\'avoir rend les 5e et 6e');
		$this->assertEquals(-$eDeliveryEnd['effects']['credit'], $cSaleCredit->first()['priceIncludingVat'], 'le panneau l\'annonçait');
		$this->assertEquals([Delivery::DONE, Delivery::DONE, Delivery::PLANNED, Delivery::PLANNED, Delivery::CANCELED, Delivery::CANCELED], $this->getDeliveries($ePass)->getColumn('status'));

		PassLib::fillRenew($ePass);
		$this->assertFalse($ePass->acceptCancel(), 'il ne se résilie plus');

		$this->doneDeliveries($ePass, 3);
		PassLib::fillRenew($ePass);
		$this->assertFalse($ePass->acceptRenew(), 'il ne se renouvelle pas');

		// Une minute plus tard, comme le producteur marque une livraison après avoir résilié.
		$this->setClock(date('Y-m-d H:i:s', \Clock::shift('+1 minute')));

		$this->doneDeliveries($ePass, 4);

		$ePass = PassLib::getById($ePass['id']);
		$this->assertEquals(Pass::CANCELED, $ePass['status'], 'sa dernière livraison faite, il est résilié');

		PassLib::fillRenew($ePass);
		$eDeliveryLast = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 4)->first();
		$eDeliveryLast['pass'] = $ePass;
		$this->assertTrue($eDeliveryLast->acceptUndo(), 'sa dernière livraison, qui l\'a clos, se remet à livrer');

	}

	/**
	 * Résilié après la 4e, l'abonnement court encore jusqu'à elle. Ses livraisons à faire ne se décalent pas, la
	 * résiliation a réglé son compte à ses dates, mais chacune s'annule comme une autre : son avoir rend sa part, réglée
	 * d'avance un trop-perçu. La dernière annulée, l'abonnement est résilié.
	 */
	public function testFutureEndCancelsDeliveries(): void {

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));
		$this->doneDeliveries($ePass, 2);

		$getRank = fn(int $position) => $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first();

		$this->assertTrue($getRank(3)->acceptMove(), 'témoin : à faire, la 3e se décale');

		$this->assertTrue(PassLib::cancel($this->getReason($ePass, 4)), 'résilié après la 4e');

		$eDelivery = $getRank(3);

		$this->assertEquals(Pass::ACTIVE, $eDelivery['pass']['status'], 'témoin : il court jusqu\'à la 4e');
		$this->assertTrue($eDelivery['pass']['sale']['invoice']->notEmpty(), 'témoin : la finale est émise');
		$this->assertFalse($eDelivery->acceptMove(), 'la 3e ne se décale plus');
		$this->assertFalse(DeliveryLib::move($eDelivery), '« Décaler » refusé sous le verrou');
		$this->assertTrue($eDelivery->acceptCancel(), 'la 3e s\'annule');

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$amount = DeliveryLib::getAmount($eDelivery);
		$overpaid = PaymentLib::getOverpaid(PassLib::getById($ePass['id']), $eSale);

		$this->assertEquals(5.0, $amount, '30 € en 6 livraisons, 5 € la livraison');
		$this->assertTrue(DeliveryLib::cancel($eDelivery), 'annulée');

		$eDelivery = $getRank(3);
		$this->assertEquals(Delivery::CANCELED, $eDelivery['status']);
		$this->assertEquals(-$amount, \selling\SaleLib::getById($eDelivery['creditNote']['id'])['priceIncludingVat'], 'son avoir rend sa part');
		$this->assertEquals(Pass::ACTIVE, PassLib::getById($ePass['id'])['status'], 'il court jusqu\'à la 4e');
		$this->assertEquals(round($overpaid + $amount, 2), PaymentLib::getOverpaid(PassLib::getById($ePass['id']), \selling\SaleLib::getById($eSale['id'])), 'réglée d\'avance, sa part s\'ajoute au trop-perçu');

		$this->assertTrue(DeliveryLib::cancel($getRank(4)), 'la 4e s\'annule aussi');
		$this->assertEquals(Pass::CANCELED, PassLib::getById($ePass['id'])['status'], 'plus rien à faire, il est résilié');
		$this->assertFalse(DeliveryLib::cancel($getRank(4)), 'un second envoi est refusé');

	}

	/**
	 * Une livraison dont la vente est déjà créée rend à son annulation ce que porte cette vente, et non sa part
	 * recalculée (`DeliveryLib::getSharesSold()`). Sa vente est née avant que le prix d'une livraison soit arrondi une
	 * seule fois, à 2 centimes de moins que sa part d'aujourd'hui : l'avoir rend ce prix, et le partage déjà vendu ne
	 * change pas. La dernière livraison annulée rend les 2 centimes, et les avoirs soldent la souscription.
	 */
	public function testCancelRefundsTheSoldShare(): void {

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 3)->first();

		$this->assertEquals(5.0, DeliveryLib::getAmount($eDelivery), 'témoin : sa part, 30 € en 6 livraisons');

		// Sa vente, créée comme par « Créer les ventes », puis ramenée au prix de l'ancien partage
		$eSale = DeliveryLib::buildSale($eDelivery, \selling\Sale::CONFIRMED, \Clock::date());
		\selling\SaleLib::create($eSale);

		Delivery::model()->update($eDelivery, ['sale' => $eSale]);

		$eItem = \selling\Item::model()
			->select(['id', 'price', 'number'])
			->whereSale($eSale)
			->sort(['id' => SORT_ASC])
			->get();

		$old = round($eItem['price'] - 0.02, 2);

		\selling\Item::model()->update($eItem, ['price' => $old, 'unitPrice' => round($old / $eItem['number'], 4)]);

		$sold = round(\selling\Item::model()->whereSale($eSale)->getValue(new \Sql('SUM(price)', 'float')), 2);
		$this->assertEquals(4.98, $sold, 'témoin : la vente porte 4,98 €');

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 3)->first();
		$eSalePass = \selling\SaleLib::getById($ePass['sale']['id']);
		$overpaid = PaymentLib::getOverpaid(PassLib::getById($ePass['id']), $eSalePass);

		$this->assertEquals(4.98, DeliveryLib::getAmount($eDelivery), 'le panneau annonce ce que porte la vente');
		$this->assertTrue(DeliveryLib::cancel($eDelivery), 'annulée');

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 3)->first();
		$eSaleCredit = \selling\SaleLib::getById($eDelivery['creditNote']['id']);

		$this->assertEquals(-4.98, $eSaleCredit['priceIncludingVat'], 'l\'avoir rend ce que la vente a porté, pas 5 €');
		$this->assertEquals($eSalePass['id'], $eSaleCredit['duplicateOf']['id'], 'il corrige la vente de souscription');
		$this->assertEquals(round($overpaid + 4.98, 2), PaymentLib::getOverpaid(PassLib::getById($ePass['id']), \selling\SaleLib::getById($eSalePass['id'])), 'le trop-perçu monte du même montant');

		// Les 2 centimes que l'ancien partage n'a pas rendus le sont par la dernière livraison annulée
		$getRank = fn(int $position) => $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first();

		foreach([1, 2, 4, 5] as $position) {
			$this->assertTrue(DeliveryLib::cancel($getRank($position)), 'la livraison '.$position.' annulée');
		}

		$this->assertEquals(5.02, DeliveryLib::getAmount($getRank(6)), 'la dernière annonce sa part et l\'écart');
		$this->assertTrue(DeliveryLib::cancel($getRank(6)), 'la dernière annulée');
		$this->assertEquals(-30.0, round(array_sum($this->getCreditNotes(\selling\SaleLib::getById($eSalePass['id']))->getColumn('priceIncludingVat')), 2), 'les avoirs soldent la souscription, au centime');

	}

	/**
	 * Un avoir émis sous un autre partage a rendu 2 centimes de plus que la part d'aujourd'hui : l'avoir suivant les
	 * retient (`PassLib::getRefundRates()`), et les avoirs cumulés font la facture moins les livraisons faites, sans la
	 * dépasser ni que le dernier soit refusé.
	 */
	public function testCancelStopsAtTheInvoice(): void {

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));
		$this->doneDeliveries($ePass, 2);

		$getRank = fn(int $position) => $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first();

		// L'avoir de la 3e, ramené à ce qu'aurait rendu l'ancien partage
		$this->assertTrue(DeliveryLib::cancel($getRank(3)), 'la 3e annulée');

		$eSaleCredit = \selling\SaleLib::getById($getRank(3)['creditNote']['id']);
		$this->assertEquals(-5.0, $eSaleCredit['priceIncludingVat'], 'témoin : son avoir rend sa part');

		$eItem = \selling\Item::model()
			->select(['id', 'price', 'vatRate'])
			->whereSale($eSaleCredit)
			->sort(['id' => SORT_DESC])
			->get();

		\selling\Item::model()->update($eItem, ['price' => round($eItem['price'] - 0.02, 2)]);
		\selling\Sale::model()->update($eSaleCredit, ['priceIncludingVat' => -5.02]);

		$gap = array_filter(PassLib::getRefundGap(PassLib::getById($ePass['id']))['rates'], fn(float $amount) => $amount !== 0.0);
		$this->assertEquals([(string)(float)$eItem['vatRate'] => -0.02], $gap, 'témoin : la souscription a rendu 2 centimes de trop');

		$eDelivery = $getRank(4);
		$this->assertEquals(4.98, DeliveryLib::getAmount($eDelivery), 'le panneau annonce la part moins l\'écart');
		$this->assertTrue(DeliveryLib::cancel($eDelivery), 'la 4e annulée');
		$this->assertEquals(-4.98, \selling\SaleLib::getById($getRank(4)['creditNote']['id'])['priceIncludingVat'], 'son avoir retient l\'écart');

		$this->assertEquals(5.0, DeliveryLib::getAmount($getRank(5)), 'l\'écart retenu, la 5e rend sa part');
		$this->assertTrue(DeliveryLib::cancel($getRank(5)), 'la 5e annulée');
		$this->assertTrue(DeliveryLib::cancel($getRank(6)), 'la dernière s\'annule, son avoir n\'est pas refusé');

		$eSalePass = \selling\SaleLib::getById($ePass['sale']['id']);
		$credited = round(array_sum($this->getCreditNotes($eSalePass)->getColumn('priceIncludingVat')), 2);

		$this->assertEquals(round($this->getDelivered($ePass, 2) - 30.0, 2), $credited, 'les avoirs font la facture moins les livraisons faites');
		$this->assertEquals([], array_filter(PassLib::getRefundGap(PassLib::getById($ePass['id']))['rates'], fn(float $amount) => $amount !== 0.0), 'plus aucun écart à aucun taux');

	}

	/**
	 * « Fermer une date » et « Rouvrir » laissent en place la livraison à faire d'un abonnement résilié, comme
	 * « Décaler » (`Delivery::acceptMove()`), et déplacent celle d'un abonné témoin de la même offre.
	 */
	public function testFutureEndKeepsDeliveriesOnClosedDate(): void {

		$eOffer = $this->createOffer();

		$ePass = $this->subscribe($eOffer, $this->getPaid(\Clock::date()));
		$ePassWitness = $this->subscribe($eOffer, $this->getPaid(\Clock::date()), $this->getCustomerOther());

		$this->doneDeliveries($ePass, 2);
		$this->assertTrue(PassLib::cancel($this->getReason($ePass, 4)), 'résilié après la 4e');

		$getThird = fn(Pass $ePass) => $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 3)->first();
		$getFourth = fn(Pass $ePass) => $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 4)->first();

		$date = $getThird($ePass)['date'];
		$this->assertEquals($date, $getThird($ePassWitness)['date'], 'témoin : la 3e de chacun tombe le même jour');

		$cOffer = new \Collection([$eOffer['id'] => $this->loadOffer($eOffer)]);

		$this->assertEquals(1, OfferLib::getClosable($this->loadOffer($eOffer))[$date], 'le choix de la date ne compte que l\'abonné en cours');
		$cDeliveryReport = DeliveryLib::getCloseReport(DeliveryLib::getByDate($this->eStructure, $date), $cOffer, $date);

		$this->assertFalse($cDeliveryReport[$getThird($ePass)['id']]->offsetExists('dateTarget'), 'le panneau ne reporte pas la 3e de l\'abonnement résilié');
		$this->assertTrue($cDeliveryReport[$getThird($ePassWitness)['id']]['dateTarget'] > $date, 'témoin : le panneau reporte la 3e de l\'abonné en cours');

		$this->assertTrue(DeliveryLib::closeDate($cOffer, $date));

		$eDelivery = $getThird($ePass);
		$this->assertEquals($date, $eDelivery['date'], 'la 3e de l\'abonnement résilié reste à sa date');
		$this->assertEquals(NULL, $eDelivery['dateClosed']);
		$this->assertEquals(Delivery::PLANNED, $eDelivery['status']);
		$this->assertTrue($eDelivery->acceptCancel(), 'elle s\'annule, le producteur n\'a pas à livrer un jour fermé');

		$eDeliveryWitness = $getThird($ePassWitness);
		$this->assertTrue($eDeliveryWitness['date'] > $date, 'témoin : la 3e de l\'abonné en cours est reportée');
		$this->assertEquals($date, $eDeliveryWitness['dateClosed']);

		// La console signale la livraison restée sur la date fermée, et la prochaine livraison passe à la suivante
		$ccPassConsole = $this->getConsoleData()->ccPass;

		$this->assertEquals([$date, NULL], [$ccPassConsole[$eOffer['id']][$ePass['id']]['nextClosed'], $ccPassConsole[$eOffer['id']][$ePassWitness['id']]['nextClosed']], 'la page de la console signale la 3e de l\'abonnement résilié, pas celle du témoin');

		$cOfferClosed = new \Collection([$eOffer['id'] => $this->loadOffer($eOffer)]);
		$ccPass = PassLib::getByOffers($cOfferClosed);
		PassLib::fillNextClosed($cOfferClosed, $ccPass);

		$this->assertEquals([$date, $getFourth($ePass)['date']], [$ccPass[$eOffer['id']][$ePass['id']]['nextClosed'], $ccPass[$eOffer['id']][$ePass['id']]['next']], 'la date fermée n\'est plus la prochaine livraison');
		$this->assertEquals(NULL, $ccPass[$eOffer['id']][$ePassWitness['id']]['nextClosed'], 'témoin : rien à annuler');

		// La date fermée ne porte plus que la livraison à annuler, rien à faire : sa tuile reste et la compte à annuler,
		// quand elle serait à faire sans l'offre
		$nextDates = DeliveryLib::getNextDates($this->eStructure, $cOfferClosed, 100);
		$nextDatesWitness = DeliveryLib::getNextDates($this->eStructure, new \Collection(), 100);
		$this->assertEquals(['open' => 0, 'done' => 0, 'closed' => 1], $nextDates[$date] ?? [], 'la date fermée garde sa tuile, pour la livraison à annuler');
		$this->assertEquals(['open' => 1, 'done' => 0, 'closed' => 0], $nextDatesWitness[$date] ?? [], 'témoin : sans l\'offre, la livraison est à faire');

		$this->assertEquals([$eOffer['id'] => [$eDeliveryWitness['date']]], DeliveryLib::getReopenDates($this->eStructure, $cOffer, $date), '« Rouvrir » ne compte que la livraison du témoin');

		$this->assertTrue(DeliveryLib::reopenDate($this->loadOffer($eOffer), $date));

		$this->assertEquals($date, $getThird($ePass)['date'], 'rouverte, la date ne déplace pas non plus la livraison résiliée');
		$this->assertEquals($date, $getThird($ePassWitness)['date'], 'témoin : la livraison reportée revient');

	}

	/**
	 * La vente d'une livraison à faire, créée par « Créer les ventes », est annulée avec elle par la résiliation et la
	 * garde (`DeliveryLib::cancelPlanned()`). Depuis le 07/12 (S4-a2), le producteur compte comme le client, sans les
	 * annulées : la page de cette vente ne donne pas de rang à la livraison, comme la fiche de l'abonné, et la liste de
	 * préparation numérote les autres sans elle.
	 */
	public function testCanceledDeliverySaleWithoutRank(): void {

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));

		$getThird = fn() => DeliveryLib::getByPass($ePass)->find(fn(Delivery $e) => $e['rank'] === 3)->first();
		$date = $getThird()['date'];

		DeliveryLib::createSales($this->eStructure, $date);
		$eDelivery = DeliveryLib::getById($getThird()['id']);

		if($this->assertDecorPresent($eDelivery['sale']->notEmpty(), 'la 3e livraison a sa vente') === FALSE) {
			return;
		}

		$this->doneDeliveries($ePass, 1);
		$this->assertTrue(PassLib::cancel($this->getReason($ePass)), 'résilié après la 1re');

		$eSale = \selling\SaleLib::getById($eDelivery['sale']['id']);
		$this->assertEquals([Delivery::CANCELED, \selling\Sale::CANCELED], [DeliveryLib::getById($eDelivery['id'])['status'], $eSale['preparationStatus']], 'témoin : la livraison et sa vente sont annulées, la vente reste posée');

		$eDeliverySale = DeliveryLib::getForSale($eSale);
		$cDeliveryFiche = DeliveryLib::getByPass($ePass, canceled: TRUE, rankCanceled: FALSE);

		$this->assertEquals([NULL, NULL], [$cDeliveryFiche[$eDelivery['id']]['rank'], $eDeliverySale['rank']], 'la page de la vente annulée, comme la fiche, ne donne pas de rang à la livraison');

		// La liste de préparation numérote sans les annulées : la 2e annulée, la 6e devient la 5e sur 5, la dernière
		$ePassOther = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));
		$cDeliveryOther = DeliveryLib::getByPass($ePassOther);

		$this->assertTrue(DeliveryLib::cancel($cDeliveryOther->find(fn(Delivery $e) => $e['rank'] === 2)->first()), 'la 2e est annulée');

		$eDeliveryLast = $cDeliveryOther->last();
		$cDeliveryDate = DeliveryLib::getByDate($this->eStructure, $eDeliveryLast['date']);

		$this->assertEquals([5, 5, TRUE], [$cDeliveryDate[$eDeliveryLast['id']]['rank'], $cDeliveryDate[$eDeliveryLast['id']]['ranksTotal'], $cDeliveryDate[$eDeliveryLast['id']]['isLast']], 'la liste de préparation dit la 5e livraison sur 5, la dernière, comme la fiche');

	}

	/**
	 * Le réglé d'une souscription déduit les remboursements notés sur ses avoirs de livraisons (`PaymentLib::getPaid()`),
	 * lus dans la structure de l'abonnement comme ses règlements : la table `payment` est commune, et un règlement d'une
	 * autre structure posé sur l'avoir n'y est pas un remboursement au client.
	 */
	public function testCreditNoteRefundOtherStructureDoesNotCount(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->doneDeliveries($ePass, 1);
		$this->assertTrue(PassLib::cancel($this->getReason($ePass)), 'résilié après la 1re');

		$eSaleCredit = $this->getCreditNotes($eSale)->first();

		if($this->assertDecorPresent($eSaleCredit->notEmpty(), 'la résiliation a fait l\'avoir') === FALSE) {
			return;
		}

		$paid = PaymentLib::getPaid($eSale);

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		$this->asConnected($eStructureOther, function() use($eSaleCredit, $eStructureOther) {

			// Le décor d'une ligne qu'aucun geste du produit ne pose : un règlement d'une autre structure sur cet avoir
			$ePayment = new \payment\Payment([
				'source' => \payment\Payment::SALE,
				'sale' => $eSaleCredit,
				'structure' => $eStructureOther,
				'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
				'methodName' => 'Autre structure',
				'amountIncludingVat' => -5.0,
				'status' => \payment\Payment::PAID,
				'paidAt' => \Clock::date(),
			]);

			\payment\Payment::model()->insert($ePayment);

		});

		$this->assertEquals($paid, PaymentLib::getPaid($eSale), 'le règlement de l\'autre structure sur l\'avoir ne compte pas comme un remboursement');

	}

	// La route « Résilier » refuse un abonnement résilié, et « Rembourser » un abonnement sans trop-perçu
	public function testRoutes(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL]);

		$this->runOpen(function() use($ePass) {

			$action = $this->runPage('pass/pass', 'doCancel', 'POST', ['id' => $ePass['id'], 'end' => 0, 'canceledReason' => '']);
			$this->assertTrue($action instanceof \ReloadAction, get_class($action));

			$action = $this->runPage('pass/pass', 'doCancel', 'POST', ['id' => $ePass['id'], 'end' => 0, 'canceledReason' => '']);
			$this->assertTrue($action instanceof \FailAction, 'résilié, l\'abonnement ne se résilie plus, et le second envoi le dit : '.get_class($action));

			$action = $this->runPage('pass/pass', 'doRefund', 'POST', ['id' => $ePass['id']] + $this->getPaid(\Clock::date()));
			$this->assertTrue($action instanceof \FailAction, 'rien à rembourser : '.get_class($action));

		});

		$this->assertEquals(Pass::CANCELED, PassLib::getById($ePass['id'])['status']);

	}

	// Les deux gestes qui notent un remboursement, postés jusqu'au bout : « Résilier » qui rend les acomptes, puis « Rembourser » le trop-perçu
	public function testRoutesNoteTheRefund(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->generateDeposits($eSale);

		$action = $this->runOpen(fn() => $this->runPage('pass/pass', 'doCancel', 'POST', ['id' => $ePass['id'], 'end' => 0, 'canceledReason' => ''] + $this->getPaid(\Clock::date())));
		$this->assertTrue($action instanceof \ReloadAction, 'résilié, l\'acompte rendu : '.get_class($action));
		$this->assertEquals(Pass::CANCELED, PassLib::getById($ePass['id'])['status']);

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$this->doneDeliveries($ePass, 2);

		$this->assertTrue(PassLib::cancel($this->getReason($ePass)));

		$ePass = PassLib::getById($ePass['id']);
		$this->assertTrue(PaymentLib::getOverpaid($ePass, \selling\SaleLib::getById($ePass['sale']['id'])) > 0.0, 'témoin : un trop-perçu');

		$action = $this->runOpen(fn() => $this->runPage('pass/pass', 'doRefund', 'POST', ['id' => $ePass['id']] + $this->getPaid(\Clock::date())));
		$this->assertTrue($action instanceof \ReloadAction, 'remboursé : '.get_class($action));
		$this->assertEquals(0.0, PaymentLib::getOverpaid($ePass, \selling\SaleLib::getById($ePass['sale']['id'])), 'plus de trop-perçu');

	}

	private function createCountOffer(): Offer {
		return $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]);
	}

	// La « Dernière livraison prise » choisie d'avance, la dernière faite, sauf `$end`, une livraison par son rang
	private function getReason(Pass $ePass, ?int $end = NULL): Pass {

		$cDelivery = DeliveryLib::getByPass($ePass);

		if($end === NULL) {
			$cDeliveryDone = $cDelivery->find(fn(Delivery $e) => $e['status'] === Delivery::DONE);
			$cancelEnd = $cDeliveryDone->empty() ? 0 : $cDeliveryDone->last()['id'];
		} else {
			$cancelEnd = $cDelivery->find(fn(Delivery $e) => $e['rank'] === $end)->first()['id'];
		}

		return new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $cancelEnd]);

	}

	// L'abonnement que la page de sa fiche prépare pour la vue
	private function getFiche(Pass $ePass): Pass {
		return $this->getFicheData($ePass)->e;
	}

	// Ce que la page de la fiche prépare pour sa vue
	private function getFicheData(Pass $ePass): \stdClass {
		return $this->getViewData($this->runOpen(fn() => $this->runPage('pass/pass', '/abonnement/{id}', 'GET', ['id' => (string)$ePass['id']])));
	}

	// Ce que la page de la console des abonnements prépare pour sa vue
	private function getConsoleData(): \stdClass {
		return $this->getViewData($this->runOpen(fn() => $this->runPage('pass/index', '/ferme/{id}/abonnements', 'GET', ['id' => (string)$this->eStructure['id']])));
	}

	// Ce que le panneau « Résilier » annonce pour la « Dernière livraison prise » de `$ePassReason` (`getReason()`)
	private function getEffects(Pass $ePass, Pass $ePassReason): array {

		$ePassFill = PassLib::getById($ePass['id']);
		PaymentLib::fill($ePassFill);
		PassLib::fillCancel($ePassFill);

		return $ePassFill['cCancelEnd'][$ePassReason['cancelEnd']]['effects'];

	}

	private function getRefund(): \payment\Payment {

		return new \payment\Payment([
			'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
			'paidAt' => \Clock::date(),
		]);

	}

	private function getPayment(float $amount): \payment\Payment {

		return new \payment\Payment([
			'structure' => $this->eStructure,
			'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
			'amountIncludingVat' => $amount,
			'status' => \payment\Payment::PAID,
			'paidAt' => \Clock::date(),
		]);

	}

	// Les règlements payés d'une seule vente, sans ceux de ses avoirs
	private function getPaidOn(\selling\Sale $eSale): float {

		return round(\payment\Payment::model()
			->whereSale($eSale)
			->whereStatus(\payment\Payment::PAID)
			->getValue(new \Sql('SUM(amountIncludingVat)', 'float')) ?? 0.0, 2);

	}

	private function getCreditNotes(\selling\Sale $eSale): \Collection {

		return \selling\Sale::model()
			->select(['id', 'priceIncludingVat', 'invoice', 'pass'])
			->whereDuplicateOf($eSale)
			->getCollection();

	}

	// Ce que valent les premières livraisons, à leur part
	private function getDelivered(Pass $ePass, int $number): float {

		$delivered = 0.0;

		foreach($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] <= $number) as $eDelivery) {
			$delivered += DeliveryLib::getAmount($eDelivery);
		}

		return round($delivered, 2);

	}

	private function doneDeliveries(Pass $ePass, int $number): void {

		foreach($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] <= $number and $e['status'] === Delivery::PLANNED) as $eDelivery) {
			$this->assertTrue(DeliveryLib::done($eDelivery));
		}

	}

	// Un règlement noté au panneau de la vente ; rend TRUE s'il est refusé
	private function addPayment(\selling\Sale $eSale, float $amount): bool {
		return $this->fails(fn() => self::runDepositsWithoutPdf($this->eStructure, fn() => \payment\PaymentTransactionLib::addCollection($eSale, new \Collection([$this->getPayment($amount)]))));
	}

	private function fails(\Closure $callback): bool {

		$fw = new \FailWatch();

		try {
			$result = $callback();
		} catch(\FailAction) {
			return TRUE;
		}

		return ($result === FALSE or $fw->ko());

	}

	private function throws(\Closure $callback): bool {

		try {
			$callback();
		} catch(\Throwable) {
			return TRUE;
		}

		return FALSE;

	}

}
?>
