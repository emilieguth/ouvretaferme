<?php
namespace pass;

/**
 * « Annuler un règlement » d'acompte déjà noté sur un abonnement (`PassLib::cancelPayment()`), chèque revenu impayé ou
 * saisie fausse : l'avoir de sa facture d'acompte, daté du jour, porte un règlement négatif du même montant au mode
 * d'origine, et le motif en commentaire. L'abonnement continue, l'échéance couverte redevient à régler
 * (`PaymentLib::fill()`, sur le cumul final), et le geste n'est proposé ni sur une souscription qui a sa finale, ni sur
 * un abonnement résilié, ni sur un acompte qui attend sa génération ou que le prestataire atteste, ni quand le reste
 * réglé ne serait plus une somme d'échéances (`PassLib::fillDepositsToCancel()`).
 *
 * L'offre : 30 € pour six livraisons à la demande, en deux échéances de 15 € ou trois de 10 €.
 *
 * Lancement : dev/test package=pass file=CancelPayment
 */
class CancelPaymentTest extends PassFixtureTest {

	/**
	 * Un acompte de 15 € annulé : l'avoir miroir, son règlement négatif Payé au mode d'origine, déjà clos, la vente
	 * revenue à Non payé, la 1re échéance de nouveau à régler.
	 */
	public function testCancel(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 2] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$ePass = $this->getPass($ePass);

		if($this->assertDecorPresent($ePass['cInvoiceDepositCancel']->count() === 1, 'l\'acompte de la 1re échéance, proposé') === FALSE) {
			return;
		}

		$eInvoiceDeposit = $ePass['cInvoiceDepositCancel']->first();
		$ePaymentDeposit = $eInvoiceDeposit['depositPayment'];

		$this->assertEquals([1], array_values($eInvoiceDeposit['cPaymentDue']->getColumn('position')), 'le panneau annonce la 1re échéance de nouveau à régler');
		$this->assertTrue($ePass->acceptCancelPayment());

		$this->assertTrue(PassLib::cancelPayment($ePass, $ePaymentDeposit, 'Chèque impayé'), 'annulé');

		$eInvoiceCredit = \selling\Invoice::model()
			->select(\selling\Invoice::getSelection() + ['depositPayment' => ['amountIncludingVat', 'status', 'method', 'paidAt', 'updatable', 'locked', 'closed', 'externalId', 'onlineRefunded']])
			->whereCreditNoteOf($eInvoiceDeposit)
			->get();

		$this->assertTrue($eInvoiceCredit->notEmpty(), 'l\'avoir de l\'acompte');

		// La fiche ne charge de l'acompte que ce qu'elle montre
		$eInvoiceDeposit = \selling\InvoiceLib::getById($eInvoiceDeposit['id']);
		$this->assertEquals(
			[-$eInvoiceDeposit['priceIncludingVat'], -$eInvoiceDeposit['priceExcludingVat'], -$eInvoiceDeposit['vat']],
			[$eInvoiceCredit['priceIncludingVat'], $eInvoiceCredit['priceExcludingVat'], $eInvoiceCredit['vat']],
			'miroir de son acompte, HT et TVA compris'
		);
		$this->assertEquals([\Clock::date(), 'Chèque impayé'], [$eInvoiceCredit['date'], $eInvoiceCredit['comment']], 'daté du jour, le motif en commentaire');

		$ePaymentCredit = $eInvoiceCredit['depositPayment'];

		$this->assertEquals(
			[-15.0, \payment\Payment::PAID, $ePaymentDeposit['method']['id'], \Clock::date()],
			[$ePaymentCredit['amountIncludingVat'], $ePaymentCredit['status'], $ePaymentCredit['method']['id'], $ePaymentCredit['paidAt']],
			'un règlement négatif Payé, au mode d\'origine, du jour'
		);

		// Le règlement négatif est clos dès l'avoir créé (`associateDepositInvoice()` dans `InvoiceLib::create()`) : il ne
		// se modifie ni ne se supprime depuis la vente, même avant la génération de l'avoir
		$this->assertFalse($ePaymentCredit->acceptUpdate() or $ePaymentCredit->acceptDelete(), 'le règlement négatif ne se change pas depuis la vente');

		$this->assertEquals(\selling\Sale::NOT_PAID, \selling\SaleLib::getById($eSale['id'])['paymentStatus'], 'la vente n\'est plus payée');
		$this->assertEquals(Pass::ACTIVE, PassLib::getById($ePass['id'])['status'], 'l\'abonnement continue');

		$ePass = $this->getPass($ePass);

		$this->assertFalse($ePass['cPayment'][1]['paid'], 'la 1re échéance est de nouveau à régler');
		$this->assertTrue($ePass['cInvoiceDepositCancel']->empty(), 'l\'avoir en attente de génération, plus rien à annuler');

		$this->generateDeposits($eSale);

		$this->assertTrue($this->getPass($ePass)['cInvoiceDepositCancel']->empty(), 'l\'acompte a son avoir');
		$this->assertTrue($this->fails(fn() => PassLib::cancelPayment($ePass, $ePaymentDeposit, NULL)), 'une seconde annulation est refusée');
		$this->assertEquals(1, \selling\Invoice::model()->whereCreditNoteOf($eInvoiceDeposit)->count(), 'un seul avoir');

	}

	/**
	 * Le PDF de l'avoir, remis au client, ne dit pas qu'il a été remboursé : il désigne l'acompte annulé, « Acompte annulé,
	 * reçu le <date> (<moyen>) », par le règlement de l'acompte (`InvoiceUi::getContentDeposit()`).
	 */
	public function testCreditNotePdf(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 2] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$ePass = $this->getPass($ePass);

		if($this->assertDecorPresent($ePass['cInvoiceDepositCancel']->count() === 1, 'l\'acompte de la 1re échéance, proposé') === FALSE) {
			return;
		}

		$eInvoiceDeposit = $ePass['cInvoiceDepositCancel']->first();

		$this->assertTrue(PassLib::cancelPayment($ePass, $eInvoiceDeposit['depositPayment'], NULL), 'annulé');
		$this->generateDeposits($eSale);

		$eInvoiceCredit = \selling\Invoice::model()
			->select(\selling\Invoice::getSelection())
			->whereCreditNoteOf($eInvoiceDeposit)
			->get();

		\selling\SaleLib::fillForInvoice($eInvoiceCredit);

		$html = new \selling\PdfUi()->getInvoice($eInvoiceCredit, \structure\StructureLib::getById($this->eStructure['id']));
		$ePaymentDeposit = $eInvoiceCredit['creditNoteOf']['depositPayment'];

		$expected = s("Acompte annulé, reçu le {date} ({method})", ['method' => encode($ePaymentDeposit['methodName']), 'date' => \util\DateUi::numeric(\Clock::date())]);

		$this->assertTrue(str_contains($html, $expected), 'l\'acompte annulé, par son règlement');
		$this->assertFalse(str_contains($html, 'Réglé '), 'plus le règlement négatif');
		$this->assertFalse(str_contains($html, 'Rembours'), 'rien ne dit qu\'il a été remboursé');

	}

	/**
	 * Trois échéances de 10 €, deux acomptes de 10 € : annuler le premier laisse 10 € réglés, une seule échéance réglée,
	 * la 1re. La première somme cumulée qui couvrait la 2e (20 €) ne la dit plus réglée. Puis un nouveau règlement
	 * reçoit sa facture d'acompte, et le règlement négatif aucune.
	 */
	public function testFillOnFinalTotal(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->addPayment($eSale, 10.0);

		$ePass = $this->getPass($ePass);

		if($this->assertDecorPresent($ePass['cInvoiceDepositCancel']->count() === 2, 'deux acomptes de 10 €, proposés') === FALSE) {
			return;
		}

		foreach($ePass['cInvoiceDepositCancel'] as $eInvoiceDeposit) {
			$this->assertEquals([2], array_values($eInvoiceDeposit['cPaymentDue']->getColumn('position')), 'chacun rend la 2e échéance à régler');
		}

		$ePaymentFirst = $ePass['cInvoiceDepositCancel']->first()['depositPayment'];

		$this->assertTrue(PassLib::cancelPayment($ePass, $ePaymentFirst, NULL));
		$this->generateDeposits($eSale);

		$ePass = $this->getPass($ePass);

		$this->assertEquals([TRUE, FALSE, FALSE], array_values($ePass['cPayment']->getColumn('paid')), '+10, +10, -10 : la 1re seule réglée');
		$this->assertEquals(10.0, $ePass['paymentPaid']);
		$this->assertEquals(1, $ePass['cInvoiceDepositCancel']->count(), 'l\'autre acompte reste proposé');

		$deposits = \selling\Invoice::model()->whereDepositSale($eSale)->count();

		$this->addPayment($eSale, 10.0);

		$cInvoice = \selling\Invoice::model()
			->select(['id', 'creditNoteOf', 'depositPayment' => ['amountIncludingVat']])
			->whereDepositSale($eSale)
			->getCollection();

		$this->assertEquals($deposits + 1, $cInvoice->count(), 'le nouveau règlement reçoit sa facture d\'acompte');
		$this->assertEquals(1, $cInvoice->find(fn(\selling\Invoice $e) => $e['depositPayment']['amountIncludingVat'] < 0.0)->count(), 'le règlement négatif n\'a que son avoir');
		$this->assertTrue($cInvoice->find(fn(\selling\Invoice $e) => $e['depositPayment']['amountIncludingVat'] < 0.0 and $e['creditNoteOf']->empty())->empty(), 'aucune facture d\'acompte pour lui');

		$this->assertEquals([TRUE, TRUE, FALSE], array_values($this->getPass($ePass)['cPayment']->getColumn('paid')), 'la 2e de nouveau réglée');

	}

	// La finale émise après l'annulation et un nouveau règlement reprend l'acompte et son avoir, et le client doit tout
	public function testFinalAfterCancel(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 2] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$ePass = $this->getPass($ePass);
		$eInvoiceDeposit = $ePass['cInvoiceDepositCancel']->first();

		$this->assertTrue(PassLib::cancelPayment($ePass, $eInvoiceDeposit['depositPayment'], NULL));
		$this->generateDeposits($eSale);

		$eInvoiceCredit = \selling\Invoice::model()
			->select(['id', 'number'])
			->whereCreditNoteOf($eInvoiceDeposit)
			->get();

		$this->addPayment($eSale, 30.0);

		$eSale = \selling\SaleLib::getById($eSale['id']);

		if($this->assertDecorPresent($eSale['invoice']->notEmpty(), 'la finale émise au règlement des 30 €') === FALSE) {
			return;
		}

		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id'], \selling\Invoice::getSelection());

		$this->assertEquals([$eInvoiceDeposit['id'], $eInvoiceCredit['id']], $eInvoice['deposits'], 'l\'acompte et son avoir repris');
		$this->assertEquals(0.0, $eInvoice['paymentDepositAmount'], 'ils s\'annulent');
		$this->assertEquals(30.0, $eInvoice['netPriceIncludingVat'], 'le client doit tout');

		\selling\SaleLib::fillForInvoice($eInvoice);

		$html = new \selling\PdfUi()->getInvoice($eInvoice, \structure\StructureLib::getById($this->eStructure['id']));

		$this->assertTrue(str_contains($html, $eInvoiceDeposit['number']) and str_contains($html, $eInvoiceCredit['number']), 'le PDF nomme l\'acompte et son avoir');

	}

	// La résiliation après une annulation ne rend que l'autre acompte
	public function testCancelAfterCancelPayment(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->addPayment($eSale, 10.0);

		$ePass = $this->getPass($ePass);

		$eInvoiceFirst = $ePass['cInvoiceDepositCancel']->first();
		$eInvoiceSecond = $ePass['cInvoiceDepositCancel']->last();

		$this->assertTrue(PassLib::cancelPayment($ePass, $eInvoiceFirst['depositPayment'], NULL));
		$this->generateDeposits($eSale);

		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => NULL, 'cancelEnd' => 0]), $this->getRefund()), 'résilié');

		$cInvoiceCredit = \selling\Invoice::model()
			->select(['creditNoteOf'])
			->whereDepositSale($eSale)
			->whereCreditNoteOf('!=', NULL)
			->getCollection();

		$this->assertEquals([$eInvoiceFirst['id'], $eInvoiceSecond['id']], array_values($cInvoiceCredit->getColumnCollection('creditNoteOf')->getIds()), 'un avoir par acompte, celui de la résiliation pour le second seul');

		$this->assertTrue($this->getPass($ePass)['cInvoiceDepositCancel']->empty(), 'résilié, plus rien à annuler');

	}

	// Les cas sans geste : finale, acompte en attente, résilié, règlement attesté par le prestataire, reste réglé hors des marches
	public function testNotProposed(): void {

		// La finale émise
		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 2] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$ePaymentDeposit = $this->getPass($ePass)['cInvoiceDepositCancel']->first()['depositPayment'];

		$this->addPayment($eSale, 15.0);

		if($this->assertDecorPresent(\selling\SaleLib::getById($eSale['id'])['invoice']->notEmpty(), 'la finale émise au second règlement') === FALSE) {
			return;
		}

		$this->assertTrue($this->getPass($ePass)['cInvoiceDepositCancel']->empty(), 'la finale émise, rien n\'est proposé');
		$this->assertTrue($this->fails(fn() => PassLib::cancelPayment($ePass, $ePaymentDeposit, NULL)), 'et le geste est refusé');

		// Un acompte qui attend sa génération
		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 2] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$ePaymentDeposit = $this->getPass($ePass)['cInvoiceDepositCancel']->first()['depositPayment'];

		// La passe des factures qui ne l'a pas encore pris, remise en attente comme dans `CancelTest::testDeposits()`.
		// Écrit sans `build()`, qui ne vérifierait que l'enum : `status` et `generation` ne sont posés que par la passe
		\selling\Invoice::model()
			->whereDepositSale($eSale)
			->update(['status' => \selling\Invoice::CONFIRMED, 'generation' => \selling\Invoice::WAITING]);

		$this->assertTrue($this->getPass($ePass)['cInvoiceDepositCancel']->empty(), 'acompte en attente, rien n\'est proposé');
		$this->assertTrue($this->fails(fn() => PassLib::cancelPayment($ePass, $ePaymentDeposit, NULL)), 'et le geste est refusé');

		$this->generateDeposits($eSale);

		// Un règlement que le prestataire atteste : l'identifiant de Stripe posé à la main, que le panneau de la vente
		// ne pose jamais sur un règlement manuel. Sans `build()` : aucun formulaire ne construit `externalId`, que seul
		// le webhook du prestataire écrit
		\payment\Payment::model()->update($ePaymentDeposit, ['externalId' => 'pi_test_cancel_payment']);

		$this->assertTrue($this->getPass($ePass)['cInvoiceDepositCancel']->empty(), 'Stripe ou SumUp, rien n\'est proposé');

		// Retiré de même, sans `build()`, pour rendre le règlement manuel
		\payment\Payment::model()->update($ePaymentDeposit, ['externalId' => NULL]);

		$this->assertEquals(1, $this->getPass($ePass)['cInvoiceDepositCancel']->count(), 'prémisse : sans l\'identifiant, l\'acompte est proposé');

		// Résilié
		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => NULL, 'cancelEnd' => 0]), $this->getRefund()));

		$this->assertTrue($this->getPass($ePass)['cInvoiceDepositCancel']->empty(), 'résilié, rien n\'est proposé');
		$this->assertTrue($this->fails(fn() => PassLib::cancelPayment($ePass, $ePaymentDeposit, NULL)), 'et le geste est refusé');

	}

	/**
	 * Échéances de 10, 5 et 15 € : 10 puis 5 réglés. Retirer l'acompte de 10 laisserait 5 €, qui n'est pas une somme
	 * d'échéances, refusé par la garde d'`addCollection()` : seul l'acompte de 5 € est proposé. Les montants sont posés
	 * à la main : avant la finale, le produit ne fait que des échéances égales, la dernière prenant le reste.
	 */
	public function testNotProposedOffSteps(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		// Sans `build()`, qui n'en dirait rien : aucun formulaire ne construit `amount`, que le produit calcule à la
		// souscription en parts égales
		foreach([1 => 10.0, 2 => 5.0, 3 => 15.0] as $position => $amount) {
			Payment::model()
				->wherePass($ePass)
				->wherePosition($position)
				->update(['amount' => $amount]);
		}

		$this->addPayment($eSale, 5.0);

		$ePass = $this->getPass($ePass);

		$this->assertEquals([5.0], array_values($ePass['cInvoiceDepositCancel']->getColumn('priceIncludingVat')), 'seul l\'acompte de 5 € est proposé');

		$ePaymentFirst = \selling\Invoice::model()
			->select(['depositPayment'])
			->whereDepositSale($eSale)
			->wherePriceIncludingVat(10.0)
			->get()['depositPayment'];

		$this->assertTrue($this->fails(fn() => PassLib::cancelPayment($ePass, $ePaymentFirst, NULL)), 'l\'acompte de 10 € est refusé');
		$this->assertEquals(0, \selling\Invoice::model()->whereDepositSale($eSale)->whereCreditNoteOf('!=', NULL)->count(), 'aucun avoir');

	}

	// Les routes : le panneau, un second envoi avec un et avec deux acomptes, le règlement d'un autre abonnement
	public function testRoutes(): void {

		$ePassOne = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 2] + $this->getPaid(\Clock::date()));
		$ePassTwo = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));

		$eSaleOne = \selling\SaleLib::getById($ePassOne['sale']['id']);
		$eSaleTwo = \selling\SaleLib::getById($ePassTwo['sale']['id']);

		$this->addPayment($eSaleTwo, 10.0);

		$ePaymentOne = $this->getPass($ePassOne)['cInvoiceDepositCancel']->first()['depositPayment'];
		$cInvoiceTwo = $this->getPass($ePassTwo)['cInvoiceDepositCancel'];

		$this->runOpen(function() use($ePassOne, $ePassTwo, $eSaleOne, $eSaleTwo, $ePaymentOne, $cInvoiceTwo) {

			// Le panneau propose l'acompte de chaque abonnement, un et deux
			$this->assertEquals(1, $this->getViewData($this->runPage('pass/pass', 'cancelPayment', 'GET', ['id' => $ePassOne['id']]))->e['cInvoiceDepositCancel']->count());
			$this->assertEquals(2, $this->getViewData($this->runPage('pass/pass', 'cancelPayment', 'GET', ['id' => $ePassTwo['id']]))->e['cInvoiceDepositCancel']->count());

			// Le règlement d'un autre abonnement
			$action = $this->runPage('pass/pass', 'doCancelPayment', 'POST', ['id' => $ePassTwo['id'], 'payment' => $ePaymentOne['id'], 'comment' => '']);
			$this->assertTrue($action instanceof \FailAction, 'le règlement d\'un autre abonnement est refusé : '.get_class($action));

			// Un acompte : l'annulation, puis le second envoi
			$action = $this->runPage('pass/pass', 'doCancelPayment', 'POST', ['id' => $ePassOne['id'], 'payment' => $ePaymentOne['id'], 'comment' => '']);
			$this->assertTrue($action instanceof \ReloadAction, get_class($action));

			$this->generateDeposits($eSaleOne);

			$action = $this->runPage('pass/pass', 'doCancelPayment', 'POST', ['id' => $ePassOne['id'], 'payment' => $ePaymentOne['id'], 'comment' => '']);
			$this->assertTrue($action instanceof \FailAction, 'un second envoi, plus rien à annuler, le dit : '.get_class($action));

			// Deux acomptes : le second envoi trouve l'autre acompte proposé, et refuse celui qui a son avoir
			$ePaymentTwo = $cInvoiceTwo->first()['depositPayment'];

			$action = $this->runPage('pass/pass', 'doCancelPayment', 'POST', ['id' => $ePassTwo['id'], 'payment' => $ePaymentTwo['id'], 'comment' => 'Saisie fausse']);
			$this->assertTrue($action instanceof \ReloadAction, get_class($action));

			$this->generateDeposits($eSaleTwo);

			$action = $this->runPage('pass/pass', 'doCancelPayment', 'POST', ['id' => $ePassTwo['id'], 'payment' => $ePaymentTwo['id'], 'comment' => '']);
			$this->assertTrue($action instanceof \FailAction, 'deux acomptes, le second envoi au même est refusé : '.get_class($action));

		});

		$this->assertEquals(1, \selling\Invoice::model()->whereDepositSale($eSaleOne)->whereCreditNoteOf('!=', NULL)->count(), 'un avoir sur le premier abonnement');
		$this->assertEquals(1, \selling\Invoice::model()->whereDepositSale($eSaleTwo)->whereCreditNoteOf('!=', NULL)->count(), 'un avoir sur le second');
		$this->assertEquals('Saisie fausse', \selling\Invoice::model()->select('comment')->whereDepositSale($eSaleTwo)->whereCreditNoteOf('!=', NULL)->get()['comment'], 'le motif posté');
		$this->assertEquals(NULL, \selling\Invoice::model()->select('comment')->whereDepositSale($eSaleOne)->whereCreditNoteOf('!=', NULL)->get()['comment'], 'sans motif, aucun commentaire');

	}

	private function createCountOffer(): Offer {
		return $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]);
	}

	// L'abonnement comme la fiche le lit : ses échéances, puis les acomptes qui s'annulent
	private function getPass(Pass $ePass): Pass {

		$ePass = PassLib::getById($ePass['id']);

		PaymentLib::fill($ePass);
		PassLib::fillDepositsToCancel($ePass);

		return $ePass;

	}

	private function getRefund(): \payment\Payment {

		return new \payment\Payment([
			'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
			'paidAt' => \Clock::date(),
		]);

	}

	// Un règlement noté au panneau de la vente, son acompte généré
	private function addPayment(\selling\Sale $eSale, float $amount): void {

		self::runDepositsWithoutPdf($this->eStructure, fn() => \payment\PaymentTransactionLib::addCollection(\selling\SaleLib::getById($eSale['id']), new \Collection([new \payment\Payment([
			'structure' => $this->eStructure,
			'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
			'amountIncludingVat' => $amount,
			'status' => \payment\Payment::PAID,
			'paidAt' => \Clock::date(),
		])])));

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

}
?>
