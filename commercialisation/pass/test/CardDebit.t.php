<?php
namespace pass;

require_once __DIR__.'/CardProviderFixture.php';

/**
 * Le débit des échéances sur la carte de l'abonnement (`PaymentLib::debitCards()`), par le prestataire de test
 * (`CardProviderFixture`), qui tient les trois temps avec les verrous et les écrivains de `pass` :
 * - la sélection : une échéance due le jour de l'accord ou après, non réglée, les précédentes réglées, une seule fois ;
 *   ni avant l'accord, ni après un retrait, ni avec un lien de paiement actif sur la vente, ni sur un abonnement résilié ;
 * - le montant : ce qui manque pour couvrir l'échéance, jamais au-dessus ; une hausse d'échéance refusée tant que la
 *   carte est posée, une baisse admise ;
 * - un débit payé écrit le règlement de la vente et fait émettre la facture d'acompte ;
 * - un retrait de la carte entre le premier temps et le dernier libère la part, sans compter de refus ;
 * - une résiliation pendant un débit garde l'échéance en cours, ramenée à rien, puis la retire à la libération ; une
 *   livraison annulée ne touche aux échéances que par la même troncature (`DeliveryLib::cancel()`), éprouvée ici ;
 * - un refus : l'e-mail d'échec qui réserve celui du jour ; au second refus de suite, la carte est retirée, et la
 *   notification au producteur ne relit que l'échéance de sa structure ;
 * - une échéance en cours de débit ferme l'enregistrement d'une autre carte ;
 * - l'e-mail du jour d'une échéance débitée dit le montant débité ; celui d'une échéance que la carte débite encore, ou
 *   débitera le lendemain, attend l'issue : débitée, elle reçoit l'e-mail du montant, illisible, l'e-mail ordinaire ;
 * - une carte enregistrée le jour d'une échéance après le débit du matin la débite le lendemain, et le tableau le dit ;
 *   une échéance que la carte ne prend pas (réclamée par e-mail, après une précédente impayée, sous un lien actif)
 *   n'a pas de date de débit.
 *
 * Lancement : dev/test package=pass file=CardDebit
 */
class CardDebitTest extends PassFixtureTest {

	public function setUp(): void {

		parent::setUp();

		CardProviderFixture::install();

	}

	public function tearDown(): void {

		CardProviderFixture::uninstall();

		parent::tearDown();

	}

	public function testDebit(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		$this->setClock($dueAt.' 07:00:00');

		$this->assertEquals(1, $this->debit(), 'la 1re échéance se débite le matin de son jour');

		$ePayment = $this->getPayment($ePass, 1);

		$this->assertEquals(Payment::PAID, $ePayment['card']);
		$this->assertTrue($ePayment['cardPayment']->notEmpty(), 'le règlement du débit est noté sur l\'échéance');
		$this->assertEquals([10.0], CardProviderFixture::$amounts, 'le débit vaut l\'échéance');

		$ePaymentSale = \payment\Payment::model()
			->select(['status', 'amountIncludingVat', 'sale'])
			->whereId($ePayment['cardPayment'])
			->get();

		$this->assertEquals(\payment\Payment::PAID, $ePaymentSale['status']);
		$this->assertEquals(10.0, $ePaymentSale['amountIncludingVat']);
		$this->assertTrue($ePaymentSale['sale']->is($ePass['sale']));

		$this->assertTrue(\selling\Invoice::model()
			->whereDepositSale($ePass['sale'])
			->whereProfile(\selling\Invoice::DEPOSIT)
			->exists(), 'le débit payé fait émettre la facture d\'acompte');

		$this->assertEquals(0, $this->debit(), 'une échéance déjà débitée ne se débite pas deux fois');
		$this->assertEquals(1, count(CardProviderFixture::$amounts));

		// L'e-mail de 08:00 dit le montant débité
		$this->setClock($dueAt.' 08:00:00');

		$this->assertEquals(1, $this->runOpen(fn() => PaymentLib::emailDue()), 'l\'échéance débitée reçoit son e-mail');

		$ePassRead = PassLib::getById($ePass['id'], Pass::getSelection());
		PaymentLib::fill($ePassRead);
		PassLib::fillNext(new \Collection([$ePassRead['id'] => $ePassRead]));

		[, $text] = MailUi::getDueMail($ePassRead, $ePassRead['cPayment'][1], 10.0);
		$this->assertTrue(str_contains($text, 'Le débit de '.\util\TextUi::money(10.0).' sur la carte'));

		// L'échéance suivante, le mois d'après
		$this->setClock($this->getPayment($ePass, 2)['dueAt'].' 07:00:00');

		$this->assertEquals(1, $this->debit());
		$this->assertEquals(Payment::PAID, $this->getPayment($ePass, 2)['card']);

	}

	// Une échéance due avant l'accord n'est jamais débitée, et les suivantes attendent qu'elle soit réglée
	public function testBeforeConsent(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3]);

		$this->setClock($this->getPayment($ePass, 1)['dueAt'].' 09:00:00');
		$this->setClock(date('Y-m-d', strtotime(\Clock::date().' + 1 day')).' 09:00:00');

		$this->saveCard($ePass);

		$this->setClock($this->getPayment($ePass, 2)['dueAt'].' 07:00:00');

		$this->assertEquals(0, $this->debit(), 'une échéance précédente non réglée bloque le débit');
		$this->assertEquals(NULL, $this->getPayment($ePass, 1)['card'], 'l\'échéance d\'avant l\'accord n\'est pas tentée');
		$this->assertEquals(NULL, $this->getPayment($ePass, 2)['card']);

	}

	public function testStopped(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		$this->assertTrue(PassLib::stopCard(PassLib::getById($ePass['id'], Pass::getSelection())));

		$this->setClock($dueAt.' 07:00:00');

		$this->assertEquals(0, $this->debit(), 'aucun débit après le retrait de la carte');
		$this->assertEquals([], CardProviderFixture::$amounts);

	}

	// Une échéance lue avant un retrait ne passe pas en cours au premier temps (changement de carte)
	public function testSelectedThenStopped(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		$this->setClock($dueAt.' 07:00:00');

		$cPayment = PaymentLib::getCardDue($this->eStructure, \Clock::datetime())->find(fn(Payment $ePayment) => $ePayment['pass']->is($ePass));
		$this->assertEquals(1, $cPayment->count());

		PassLib::stopCard(PassLib::getById($ePass['id'], Pass::getSelection()));

		$this->assertTrue(PaymentLib::startCard($cPayment->first())->empty());
		$this->assertEquals(NULL, $this->getPayment($ePass, 1)['card'], 'aucun débit en cours, aucun refus compté');

	}

	// Un lien de paiement actif sur la vente : le client le paierait aussi
	public function testLinked(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		$this->setClock($dueAt.' 07:00:00');

		// Écrit sans build() : le lien n'est pas le sujet, seul compte qu'il soit actif sur la vente
		$eLink = new \payment\Link([
			'structure' => $this->eStructure,
			'source' => \payment\Link::SALE,
			'sale' => $ePass['sale'],
			'partner' => \payment\Link::STRIPE,
			'amountIncludingVat' => 10.0,
			'validUntil' => date('Y-m-d', strtotime($dueAt.' + 10 days')),
			'status' => \payment\Link::ACTIVE,
			'url' => 'https://example.org/lien',
			'createdBy' => $this->getUser(),
		]);

		\payment\Link::model()->insert($eLink);

		$this->assertEquals(0, $this->debit(), 'un lien de paiement actif empêche le débit');

		$ePassRead = PassLib::getById($ePass['id'], Pass::getSelection());
		PassLib::fillCard($ePassRead);

		$this->assertEquals(NULL, $ePassRead['cardNextAt'], 'et aucun débit n\'est annoncé');

	}

	public function testCanceled(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		// Écrit sans build() : la résiliation n'est pas le sujet du test, seul compte le statut qu'elle laisse
		Pass::model()->update($ePass, ['status' => Pass::CANCELED]);

		$this->setClock($dueAt.' 07:00:00');

		$this->assertEquals(0, $this->debit(), 'un abonnement résilié ne se débite pas');

	}

	// Un abonnement terminé dont une échéance reste due se débite encore
	public function testClosed(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		// Écrit sans build() : seul compte le statut que laisse la dernière livraison faite
		Pass::model()->update($ePass, ['status' => Pass::CLOSED]);

		$this->setClock($dueAt.' 07:00:00');

		$this->assertEquals(1, $this->debit());

		$ePassRead = PassLib::getById($ePass['id'], Pass::getSelection());
		$this->assertTrue($ePassRead->acceptStopCard(), 'le client retire sa carte d\'un abonnement terminé');

	}

	// Le client retire sa carte pendant le débit : la part se libère, sans refus compté
	public function testStoppedDuringDebit(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		$this->setClock($dueAt.' 07:00:00');

		CardProviderFixture::$between = function(Payment $ePayment) use($ePass) {

			$ePassRead = PassLib::getById($ePass['id'], Pass::getSelection());

			$this->assertTrue($ePassRead->acceptStopCard(), 'le retrait reste ouvert pendant un débit');
			PassLib::stopCard($ePassRead);

			// Le retrait chez le prestataire attend la fin du débit
			$this->assertFalse(PassLib::forgetCard($ePassRead));

		};

		$this->assertEquals(0, $this->debit());

		$ePayment = $this->getPayment($ePass, 1);

		$this->assertEquals(NULL, $ePayment['card'], 'la part libérée rend l\'échéance');
		$this->assertTrue($ePayment['cardPayment']->empty());
		$this->assertEquals([], CardProviderFixture::$forgets);

		// La passe de nuit retire la carte chez le prestataire, puis vide son identifiant
		$this->runOpen(fn() => PassLib::forgetCards());

		$ePassRead = PassLib::getById($ePass['id'], Pass::getSelection());

		$this->assertEquals(['seti_carte'.$ePass['id']], CardProviderFixture::$forgets);
		$this->assertEquals(NULL, $ePassRead['cardExternalId']);
		$this->assertDiffer(NULL, $ePassRead['cardStoppedAt']);

	}

	// Une résiliation pendant le débit : l'échéance en cours reste, ramenée à rien, puis se retire à la libération
	public function testCanceledDuringDebit(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		$this->setClock($dueAt.' 07:00:00');

		CardProviderFixture::$between = function(Payment $ePayment) use($ePass) {

			$ePassRead = PassLib::getById($ePass['id'], Pass::getSelection());
			PaymentLib::fill($ePassRead);

			PaymentLib::truncate($ePassRead, 0.0);

			$this->assertEquals(0.0, $this->getPayment($ePass, 1)['amount'], 'l\'échéance en cours est ramenée à rien, pas retirée');
			$this->assertTrue($this->getPayment($ePass, 2)->empty());

		};

		$this->assertEquals(0, $this->debit());
		$this->assertTrue($this->getPayment($ePass, 1)->empty(), 'la libération retire l\'échéance ramenée à rien');

	}

	public function testAmount(): void {

		[$ePass] = $this->subscribeWithCard();

		$ePayment = $this->getPayment($ePass, 2);

		$ePayment['amount'] = 12.0;

		$this->assertThrows(fn() => PaymentLib::update($ePayment, ['amount']), 'une échéance ne monte pas sur un abonnement à carte');

		$ePayment['amount'] = 8.0;
		PaymentLib::update($ePayment, ['amount']);

		$this->assertEquals(8.0, $this->getPayment($ePass, 2)['amount'], 'une baisse passe');

		$ePaymentNew = new Payment([
			'pass' => $ePass,
			'structure' => $this->eStructure,
			'position' => 4,
			'dueAt' => $this->getPayment($ePass, 3)['dueAt'],
			'amount' => 2.0,
		]);

		$this->assertThrows(fn() => PaymentLib::create($ePaymentNew), 'aucune échéance ne s\'ajoute sur un abonnement à carte');

		// Le débit couvre ce qui manque, jamais plus que l'échéance
		$this->setClock($this->getPayment($ePass, 1)['dueAt'].' 07:00:00');
		$this->debit();

		$this->setClock($this->getPayment($ePass, 2)['dueAt'].' 07:00:00');
		$this->debit();

		$this->assertEquals([10.0, 8.0], CardProviderFixture::$amounts);

	}

	public function testFailed(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		CardProviderFixture::$outcome = PassCardLib::FAILED;
		CardProviderFixture::$failure = Payment::INSUFFICIENT;

		$this->setClock($dueAt.' 07:00:00');

		$this->assertEquals(0, $this->debit());

		$ePayment = $this->getPayment($ePass, 1);

		$this->assertEquals(Payment::FAILED, $ePayment['card']);
		$this->assertEquals(Payment::INSUFFICIENT, $ePayment['cardFailure']);
		$this->assertDiffer(NULL, $ePayment['emailedAt'], 'l\'e-mail d\'échec réserve celui du jour');

		$this->assertEquals(0, $this->runOpen(fn() => PaymentLib::emailDue()), 'le client ne reçoit pas l\'e-mail du jour après celui du refus');

		$ePassRead = PassLib::getById($ePass['id'], Pass::getSelection());
		$this->assertTrue($ePassRead->hasCard(), 'un premier refus garde la carte');

		// L'échéance refusée ne se retente pas
		$this->assertEquals(0, $this->debit());
		$this->assertEquals(1, count(CardProviderFixture::$amounts));

		// Réglée à la main, l'échéance suivante se débite, et refusée de nouveau, la carte est retirée
		$this->payByHand($ePass, 10.0);

		$this->setClock($this->getPayment($ePass, 2)['dueAt'].' 07:00:00');

		$this->assertEquals(0, $this->debit());

		$ePassRead = PassLib::getById($ePass['id'], Pass::getSelection());

		$this->assertDiffer(NULL, $ePassRead['cardStoppedAt'], 'au second refus de suite, la carte est retirée');
		$this->assertEquals(NULL, $ePassRead['cardExternalId'], 'et retirée chez le prestataire');

		PassLib::fillCard($ePassRead);
		$this->assertTrue($ePassRead['cardStoppedFailed']);

	}

	// Un prestataire injoignable n'est pas un refus de la carte
	public function testUnreachable(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		CardProviderFixture::$outcome = PassCardLib::FAILED;
		CardProviderFixture::$failure = Payment::UNREACHABLE;

		$this->setClock($dueAt.' 07:00:00');
		$this->debit();

		$this->payByHand($ePass, 10.0);

		$this->setClock($this->getPayment($ePass, 2)['dueAt'].' 07:00:00');
		$this->debit();

		$this->assertTrue(PassLib::getById($ePass['id'], Pass::getSelection())->hasCard());

	}

	/**
	 * Un débit non abouti parce que le prestataire attend encore le dossier de la structure : la notification le retient
	 * à son émission et la fiche du producteur le lit, pour dire le geste à la place d'un prestataire injoignable. Les
	 * phrases se jugent dans Chrome.
	 */
	public function testUnreachableChargesPending(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		CardProviderFixture::$outcome = PassCardLib::FAILED;
		CardProviderFixture::$failure = Payment::UNREACHABLE;
		CardProviderFixture::$chargesPending = TRUE;

		$this->setClock($dueAt.' 07:00:00');
		$this->debit();

		$ePayment = $this->getPayment($ePass, 1);

		$this->assertEquals('Prestataire des tests', NotificationLib::describe(NotificationLib::CARD_FAILED, $this->eStructure, $ePayment['id'])['content']['chargesPending'], 'la notification retient le prestataire qui attend le dossier');
		$this->assertEquals('Prestataire des tests', $this->renderRecord($ePass)['cardChargesPending'], 'la fiche du producteur le lit');

		CardProviderFixture::$chargesPending = FALSE;

		$this->assertEquals(NULL, NotificationLib::describe(NotificationLib::CARD_FAILED, $this->eStructure, $ePayment['id'])['content']['chargesPending'], 'un prestataire injoignable n\'est pas un dossier en attente');
		$this->assertEquals(NULL, $this->renderRecord($ePass)['cardChargesPending']);

	}

	// Un refus de la carte n'est jamais un dossier en attente, même quand le prestataire en attend un
	public function testDeclinedChargesPending(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		CardProviderFixture::$outcome = PassCardLib::FAILED;
		CardProviderFixture::$chargesPending = TRUE;

		$this->setClock($dueAt.' 07:00:00');
		$this->debit();

		$this->assertEquals(NULL, NotificationLib::describe(NotificationLib::CARD_FAILED, $this->eStructure, $this->getPayment($ePass, 1)['id'])['content']['chargesPending']);

	}

	// Une échéance en cours de débit ferme l'enregistrement d'une autre carte
	public function testProcessing(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		$this->setClock($dueAt.' 07:00:00');

		CardProviderFixture::$between = function(Payment $ePayment) use($ePass) {

			$ePassRead = PassLib::getById($ePass['id'], Pass::getSelection());
			PassLib::fillCard($ePassRead);

			$this->assertTrue($ePassRead['cardProcessing']);
			$this->assertFalse($ePassRead->acceptCard());

			$fw = new \FailWatch();
			PassLib::saveCard($ePassRead, 'seti_autre');
			$this->assertTrue($fw->has('Pass::card.refused'), 'une autre carte est refusée pendant le débit : '.json_encode($fw->get()));

		};

		$this->assertEquals(1, $this->debit());
		$this->assertEquals('seti_carte'.$ePass['id'], PassLib::getById($ePass['id'], Pass::getSelection())['cardExternalId']);

	}

	// L'e-mail de 08:00 laisse au débit une échéance en cours, qui reçoit celui de son issue
	public function testDueEmailAfterDebit(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		CardProviderFixture::$outcome = PassCardLib::WAITING;

		$this->setClock($dueAt.' 07:00:00');
		$this->assertEquals(0, $this->debit());
		$this->assertEquals(Payment::PROCESSING, $this->getPayment($ePass, 1)['card']);

		$this->setClock($dueAt.' 08:00:00');
		$this->assertEquals(0, $this->runOpen(fn() => PaymentLib::emailDue()), 'aucun e-mail pendant le débit');
		$this->assertEquals(NULL, $this->getPayment($ePass, 1)['emailedAt']);

		CardProviderFixture::$outcome = PassCardLib::PAID;

		$this->setClock($dueAt.' 09:05:00');
		$this->resume(Payment::PROCESSING);

		$ePayment = $this->getPayment($ePass, 1);

		$this->assertEquals(Payment::PAID, $ePayment['card']);
		$this->assertTrue($ePayment['emailedAt'] !== NULL, 'le débit tranché envoie l\'e-mail de l\'échéance');

	}

	// Un débit devenu illisible attend la reprise de nuit : un refus y envoie le seul e-mail d'échec, et un débit encore
	// illisible l'e-mail ordinaire, avec son lien
	public function testDueEmailAfterUnknown(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		CardProviderFixture::$outcome = PassCardLib::WAITING;

		$this->setClock($dueAt.' 07:00:00');
		$this->debit();

		$this->setClock($dueAt.' 08:00:00');
		$this->runOpen(fn() => PaymentLib::emailDue());

		CardProviderFixture::$outcome = PassCardLib::UNKNOWN;

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 1 day')).' 06:05:00');
		$this->resume(Payment::PROCESSING);

		$ePayment = $this->getPayment($ePass, 1);

		$this->assertEquals(Payment::UNKNOWN, $ePayment['card']);
		$this->assertEquals(NULL, $ePayment['emailedAt'], 'un débit illisible attend la reprise de nuit');

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 2 days')).' 04:25:00');
		$this->resume(Payment::UNKNOWN);

		$emailedAt = $this->getPayment($ePass, 1)['emailedAt'];

		$this->assertTrue($emailedAt !== NULL, 'encore illisible, l\'e-mail ordinaire part');

		// Le refus tranché la nuit d'après n'envoie pas un second e-mail : la commande du client le dit, et le producteur
		// est prévenu
		CardProviderFixture::$outcome = PassCardLib::FAILED;

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 3 days')).' 04:25:00');

		foreach($this->getNotificationTasks($this->getPayment($ePass, 1)) as $eTask) {
			\queue\TaskLib::delete($eTask);
		}

		$this->runNotified(fn() => $this->resume(Payment::UNKNOWN));

		$ePayment = $this->getPayment($ePass, 1);

		$this->assertEquals(Payment::FAILED, $ePayment['card']);
		$this->assertEquals($emailedAt, $ePayment['emailedAt'], 'un seul e-mail pour l\'échéance');
		$this->assertEquals(1, $this->getNotificationTasks($ePayment)->count(), 'le producteur est prévenu du refus');

		$ePassOrder = $this->renderOrder($ePass);

		$this->assertTrue($ePassOrder['cardRefused']->is($ePayment), 'la commande du client dit le refus');
		$this->assertTrue($ePassOrder['cardLink']->empty(), 'sans lien de repli, faute de prestataire de lien dans le décor');

		CardProviderFixture::$outcome = PassCardLib::UNKNOWN;

		// Le refus tranché la nuit envoie l'e-mail d'échec, seul
		[$ePass, $dueAt] = $this->subscribeWithCard();

		CardProviderFixture::$outcome = PassCardLib::UNKNOWN;

		$this->setClock($dueAt.' 07:00:00');
		$this->debit();

		$this->setClock($dueAt.' 08:00:00');
		$this->assertEquals(0, $this->runOpen(fn() => PaymentLib::emailDue()), 'un débit illisible tient l\'e-mail du jour');

		CardProviderFixture::$outcome = PassCardLib::FAILED;

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 1 day')).' 04:25:00');
		$this->resume(Payment::UNKNOWN);

		$ePayment = $this->getPayment($ePass, 1);

		$this->assertEquals(Payment::FAILED, $ePayment['card']);
		$this->assertEquals($dueAt.' 08:00:00' < $ePayment['emailedAt'], TRUE, 'l\'e-mail d\'échec part à la reprise');

	}

	// Une carte enregistrée le jour de l'échéance après le débit du matin la débite le lendemain : le tableau le dit, et
	// l'e-mail de 08:00 attend ce débit
	public function testSavedAfterDebit(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3]);
		$dueAt = $this->getPayment($ePass, 1)['dueAt'];
		$tomorrow = date('Y-m-d', strtotime($dueAt.' + 1 day'));

		$this->setClock($dueAt.' 06:30:00');

		$ePassRead = PassLib::getById($ePass['id'], Pass::getSelection());
		PassLib::fillCard($ePassRead);

		$this->assertEquals($dueAt, $ePassRead['cPaymentCard']->first()['cardDebitAt'], 'avant le débit du matin, le jour même');

		$this->setClock($dueAt.' 07:30:00');

		$ePassRead = PassLib::getById($ePass['id'], Pass::getSelection());
		PassLib::fillCard($ePassRead);

		$this->assertEquals($tomorrow, $ePassRead['cPaymentCard']->first()['cardDebitAt'], 'après le débit du matin, le lendemain');
		$this->assertEquals($tomorrow, $ePassRead['cardNextAt']);

		$this->saveCard($ePass);

		$this->setClock($dueAt.' 08:00:00');
		$this->assertEquals(0, $this->runOpen(fn() => PaymentLib::emailDue()), 'l\'e-mail attend le débit du lendemain');

		$this->setClock($tomorrow.' 07:00:00');
		$this->assertEquals(1, $this->debit());

		$this->assertTrue($this->getPayment($ePass, 1)['emailedAt'] !== NULL, 'le débit du lendemain envoie l\'e-mail de l\'échéance');

	}

	// Un débit libéré le matin, carte toujours enregistrée : l'e-mail de 08:00 attend le débit du lendemain, qui l'envoie
	public function testReleasedThenDebited(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		CardProviderFixture::$outcome = PassCardLib::RELEASED;

		$this->setClock($dueAt.' 07:00:00');
		$this->assertEquals(0, $this->debit());
		$this->assertEquals(NULL, $this->getPayment($ePass, 1)['card']);

		$this->setClock($dueAt.' 08:00:00');
		$this->assertEquals(0, $this->runOpen(fn() => PaymentLib::emailDue()), 'pas de « à régler » pour une échéance que la carte retentera');

		CardProviderFixture::$outcome = PassCardLib::PAID;

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 1 day')).' 07:00:00');
		$this->assertEquals(1, $this->debit());

		$ePayment = $this->getPayment($ePass, 1);

		$this->assertEquals(Payment::PAID, $ePayment['card']);
		$this->assertTrue($ePayment['emailedAt'] !== NULL, 'le débit du lendemain envoie l\'e-mail du montant');

	}

	// Une échéance que la carte ne peut pas débiter, un lien de paiement actif sur la vente : l'e-mail part le lendemain
	public function testHeldThenRefused(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		// Écrit sans build(), comme dans testLinked()
		$eLink = new \payment\Link([
			'structure' => $this->eStructure,
			'source' => \payment\Link::SALE,
			'sale' => $ePass['sale'],
			'partner' => \payment\Link::STRIPE,
			'amountIncludingVat' => 10.0,
			'validUntil' => date('Y-m-d', strtotime($dueAt.' + 10 days')),
			'status' => \payment\Link::ACTIVE,
			'url' => 'https://example.org/lien',
			'createdBy' => $this->getUser(),
		]);

		\payment\Link::model()->insert($eLink);

		$this->setClock($dueAt.' 07:00:00');
		$this->assertEquals(0, $this->debit());

		$this->setClock($dueAt.' 08:00:00');
		$this->runOpen(fn() => PaymentLib::emailDue());

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 1 day')).' 07:00:00');
		$this->debit();

		$this->assertTrue($this->getPayment($ePass, 1)['emailedAt'] !== NULL, 'le débit refusé le lendemain envoie l\'e-mail ordinaire');

		// Le lien retiré, l'échéance annoncée « à régler » ne se débite plus
		\payment\Link::model()->delete($eLink);

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 2 days')).' 07:00:00');

		// Le jugement sous verrou, seul, la refuse aussi
		$this->assertTrue($this->runOpen(fn() => PaymentLib::startCard($this->getPayment($ePass, 1)))->empty(), 'le débit sous verrou refuse une échéance dont l\'e-mail est parti');

		$this->assertEquals(0, $this->debit(), 'une échéance dont l\'e-mail est parti ne se débite pas');
		$this->assertEquals(NULL, $this->getPayment($ePass, 1)['card']);

	}

	// Une carte enregistrée pendant la passe du matin n'est pas prise par elle : l'accord a promis le lendemain
	public function testSavedDuringDebit(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3]);
		$dueAt = $this->getPayment($ePass, 1)['dueAt'];

		$this->setClock($dueAt.' 07:00:05');
		$this->saveCard($ePass);

		$ePassRead = PassLib::getById($ePass['id'], Pass::getSelection());
		PassLib::fillCard($ePassRead);

		$this->assertEquals(date('Y-m-d', strtotime($dueAt.' + 1 day')), $ePassRead['cardNextAt'], 'l\'accord promet le lendemain');

		$ePayment = $this->getPayment($ePass, 1);

		$this->assertFalse(in_array($ePayment['id'], PaymentLib::getCardDue($this->eStructure, $dueAt.' 07:00:00')->getIds(), TRUE), 'la passe commencée avant l\'accord ne la prend pas');

		// Une passe partie quelques secondes après 07:00 ne la prend pas non plus : l'accord disait déjà le lendemain
		$this->setClock($dueAt.' 07:00:10');

		$this->assertEquals(0, $this->debit(), 'une passe partie en retard ne la prend pas');
		$this->assertEquals(NULL, $this->getPayment($ePass, 1)['card']);

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 1 day')).' 07:00:00');

		$this->assertTrue(in_array($ePayment['id'], PaymentLib::getCardDue($this->eStructure, \Clock::datetime())->getIds(), TRUE), 'la passe du lendemain la prend');

	}

	// La carte enregistrée après le débit du matin, puis retirée avant celui du lendemain : l'e-mail ordinaire part le
	// lendemain matin
	public function testSavedThenStopped(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3]);
		$dueAt = $this->getPayment($ePass, 1)['dueAt'];
		$tomorrow = date('Y-m-d', strtotime($dueAt.' + 1 day'));

		$this->setClock($dueAt.' 07:30:00');
		$this->saveCard($ePass);

		$this->setClock($dueAt.' 08:00:00');
		$this->assertEquals(0, $this->runOpen(fn() => PaymentLib::emailDue()));

		$this->setClock($dueAt.' 20:00:00');
		$this->assertTrue(PassLib::stopCard($ePass));

		$this->setClock($tomorrow.' 07:00:00');
		$this->assertEquals(0, $this->debit());

		$this->setClock($tomorrow.' 08:00:00');
		$this->assertEquals(1, $this->runOpen(fn() => PaymentLib::emailDue()), 'l\'e-mail tenu part le lendemain');

		$this->assertTrue($this->getPayment($ePass, 1)['emailedAt'] !== NULL);
		$this->assertEquals(0, $this->runOpen(fn() => PaymentLib::emailDue()), 'une seule fois');

	}

	/**
	 * Une échéance déjà réclamée par l'e-mail du jour, puis la carte enregistrée : le tableau de l'accord ne lui donne
	 * pas de date de débit et la dit à régler, la fiche du producteur ne l'annonce pas en débit, et la carte ne la
	 * débite pas, ni les suivantes, qui ne se prennent qu'après elle.
	 */
	public function testClaimedNotDebited(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3]);
		$dueAt = $this->getPayment($ePass, 1)['dueAt'];

		$this->setClock($dueAt.' 08:00:00');
		$this->assertEquals(1, $this->runOpen(fn() => PaymentLib::emailDue()));

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 1 day')).' 10:00:00');

		$ePassRead = PassLib::getById($ePass['id'], Pass::getSelection());
		PassLib::fillCard($ePassRead);

		$this->assertEquals(NULL, $ePassRead['cPayment'][1]['cardDebitAt'], 'aucune date de débit pour l\'échéance réclamée');
		$this->assertEquals(NULL, $ePassRead['cPayment'][2]['cardDebitAt'], 'ni pour la suivante, que le débit ne prend qu\'après elle');

		$this->assertEquals(NULL, $ePassRead['cardNextAt'], 'le tableau de l\'accord n\'annonce aucun débit');

		$this->saveCard($ePass);

		$ePassRead = PassLib::getById($ePass['id'], Pass::getSelection());
		PassLib::fillCard($ePassRead);

		$this->assertEquals('', new \ReflectionMethod(PassUi::class, 'getPaymentCard')->invoke(new PassUi(), $ePassRead, $ePassRead['cPayment'][1], FALSE), 'la fiche ne l\'annonce pas en débit');
		$this->assertEquals(NULL, $ePassRead['cardNextAt'], 'aucun débit annoncé tant que l\'échéance réclamée reste à régler');

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 2 days')).' 07:00:00');

		// Chaque garde seule : la sélection du matin ne la prend pas, et le jugement sous verrou la refuse
		$ePayment = $this->getPayment($ePass, 1);

		$this->assertFalse(in_array($ePayment['id'], PaymentLib::getCardDue($this->eStructure, \Clock::datetime())->getIds(), TRUE), 'la sélection écarte l\'échéance réclamée');
		$this->assertTrue($this->runOpen(fn() => PaymentLib::startCard($ePayment))->empty(), 'le débit sous verrou la refuse');

		$this->assertEquals(0, $this->debit(), 'la carte ne la débite pas');

	}

	// La notification relit l'échéance de sa structure seulement
	public function testNotification(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		CardProviderFixture::$outcome = PassCardLib::FAILED;

		$this->setClock($dueAt.' 07:00:00');
		$this->debit();

		$ePayment = $this->getPayment($ePass, 1);

		$eNotification = NotificationLib::describe(NotificationLib::CARD_FAILED, $this->eStructure, $ePayment['id']);

		$this->assertTrue($eNotification->notEmpty());
		$this->assertEquals(10.0, $eNotification['content']['amount']);
		$this->assertEquals(Payment::DECLINED, $eNotification['content']['failure']);

		$this->assertTrue(NotificationLib::describe(NotificationLib::CARD_FAILED, new \structure\Structure(['id' => 0]), $ePayment['id'])->empty(), 'une autre structure ne lit rien');

	}

	// La commande du client et la fiche du producteur, rendues par leur vue, à chaque état de la carte
	public function testPagesWithoutCard(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3]);

		$this->setClock(date('Y-m-d', strtotime($this->getPayment($ePass, 1)['dueAt'].' - 1 day')).' 18:00:00');

		$ePassOrder = $this->renderOrder($ePass);

		$this->assertTrue($this->runOpen(fn() => $ePassOrder->acceptCard()), 'sans débit refusé, la commande invite à enregistrer la carte');
		$this->assertTrue($ePassOrder['cardRefused']->empty(), 'et ne dit aucun refus');

		$ePassRecord = $this->renderRecord($ePass);

		$this->assertTrue($this->runOpen(fn() => $ePassRecord->acceptRequestCard()) and $ePassRecord['cardRequested'] === FALSE, 'le producteur peut demander la carte');

		$this->setAdminOnline();
		$this->assertTrue($this->runOpen(fn() => $this->runPage('pass/pass', 'doRequestCard', 'POST', ['id' => (string)$ePass['id']])) instanceof \ReloadAction);

		$this->assertTrue($this->renderRecord($ePass)['cardRequested'], 'le jour de la demande, la rangée la dit à la place du bouton');

		$this->setClock(date('Y-m-d', strtotime(\Clock::date().' + 1 day')).' 09:00:00');

		$this->assertFalse($this->renderRecord($ePass)['cardRequested'], 'le lendemain, le bouton revient');

	}

	public function testPagesSaved(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		$this->assertTrue($this->renderOrder($ePass)->hasCard());
		$this->assertTrue($this->renderRecord($ePass)->assertStopCard(), 'le producteur peut retirer la carte');

		CardProviderFixture::$outcome = PassCardLib::WAITING;

		$this->setClock($dueAt.' 07:00:00');
		$this->debit();

		$this->assertTrue($this->renderOrder($ePass)->hasCard(), 'pendant le débit');
		$this->assertTrue($this->renderRecord($ePass)['cardProcessing']);

		CardProviderFixture::$outcome = PassCardLib::PAID;

		$this->setClock($dueAt.' 08:05:00');
		$this->resume(Payment::PROCESSING);

		$this->assertEquals(Payment::PAID, $this->getPayment($ePass, 1)['card']);
		$this->assertTrue($this->renderOrder($ePass)->hasCard(), 'après le débit');
		$this->assertTrue($this->renderRecord($ePass)['cPayment'][1]['paid']);

	}

	public function testPagesRefused(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		CardProviderFixture::$outcome = PassCardLib::FAILED;

		$this->setClock($dueAt.' 07:00:00');
		$this->debit();

		$ePassOrder = $this->renderOrder($ePass);

		$this->assertEquals(1, $ePassOrder['cardRefused']['position'], 'la commande dit le refus de la 1re échéance');
		$this->assertTrue(PaymentLib::isCardRefused($ePassOrder['cardRefused']), 'un refus de la banque');
		$this->assertTrue($ePassOrder['cardLink']->empty());
		$this->assertEquals(Payment::FAILED, $this->renderRecord($ePass)['cPayment'][1]['card']);

		// Écrit sans build(), comme dans testLinked() : le lien de repli que le prestataire aurait créé
		$eLink = new \payment\Link([
			'structure' => $this->eStructure,
			'source' => \payment\Link::SALE,
			'sale' => $ePass['sale'],
			'partner' => \payment\Link::STRIPE,
			'amountIncludingVat' => 10.0,
			'validUntil' => date('Y-m-d', strtotime($dueAt.' + 10 days')),
			'status' => \payment\Link::ACTIVE,
			'url' => 'https://example.org/lien-de-repli',
			'createdBy' => $this->getUser(),
		]);

		\payment\Link::model()->insert($eLink);

		$ePassOrder = $this->renderOrder($ePass, $html);

		$this->assertEquals('https://example.org/lien-de-repli', $ePassOrder['cardLink']['url']);
		$this->assertTrue(str_contains($html, 'href="https://example.org/lien-de-repli"'), 'la commande mène au lien de repli');

		\payment\Link::model()->delete($eLink);

		// Le second refus de suite retire la carte
		$this->payByHand($ePass, 10.0);

		$this->setClock($this->getPayment($ePass, 2)['dueAt'].' 07:00:00');
		$this->debit();

		$this->assertTrue($this->renderOrder($ePass)['cardStoppedFailed'], 'la carte est retirée après deux refus');
		$this->assertTrue($this->renderRecord($ePass)['cardStoppedFailed']);

	}

	/**
	 * Ce que la commande ne dit pas à qui la lit, états que seul un prestataire produit : un membre de la structure qui
	 * ouvre la commande du client n'y lit pas « votre carte », le refus que le bandeau de la carte dit déjà n'est pas
	 * répété sous son échéance, et « à vérifier chez le prestataire » reste à la structure (`testOrderCardUnknown()`).
	 */
	public function testOrderCardTexts(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		$debitOwn = s("Débitée sur votre carte");

		$this->renderOrder($ePass, $html);
		$this->assertTrue(str_contains($html, $debitOwn), 'témoin : le client lit que sa carte débitera l\'échéance');

		$this->renderOrder($ePass, $htmlMember, $this->getAdmin());
		$this->assertFalse(str_contains($htmlMember, $debitOwn), 'un membre de la structure ne lit pas « votre carte »');

		CardProviderFixture::$outcome = PassCardLib::FAILED;
		CardProviderFixture::$failure = Payment::EXPIRED;

		$this->setClock($dueAt.' 07:00:00');
		$this->debit();

		$refused = s("Débit refusé, {value}", mb_strtolower(PaymentUi::p('cardFailure')->values[Payment::EXPIRED]));

		$this->renderRecord($ePass, html: $htmlRecord);
		$this->assertTrue(str_contains($htmlRecord, $refused), 'témoin : la fiche dit le refus sous l\'échéance');

		$ePassOrder = $this->renderOrder($ePass, $html);
		$this->assertEquals(1, $ePassOrder['cardRefused']['position'], 'témoin : le bandeau de la commande dit le refus');
		$this->assertFalse(str_contains($html, $refused), 'l\'échéancier du client ne le répète pas');

	}

	// Un membre de la structure qui ouvre la commande lit ce que la carte fait pour le client, sans les gestes du client
	public function testOrderCardMember(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		$cardOwn = s("La carte que vous avez enregistrée règle vos échéances, le matin de chacune.");
		$cardUrl = 'href="'.PassUi::urlCard($ePass).'"';
		$contact = s("Écrire à {value}", encode($this->eStructure['name']));

		$ePassOrder = $this->renderOrder($ePass, $html);
		$leftOwn = s("Il vous reste {value} à régler.", \util\TextUi::money($ePassOrder['paymentLeft']));

		$this->assertTrue($ePassOrder['paymentLeft'] > 0.0, 'décor : il reste à régler');
		$this->assertEquals([TRUE, TRUE, TRUE, TRUE], [str_contains($html, $cardOwn), str_contains($html, $cardUrl), str_contains($html, $leftOwn), str_contains($html, $contact)], 'témoin : le client lit sa carte, son reste, et peut écrire à la structure');

		$this->renderOrder($ePass, $htmlMember, $this->getAdmin());

		$this->assertEquals([FALSE, FALSE, FALSE, FALSE], [str_contains($htmlMember, $cardOwn), str_contains($htmlMember, $cardUrl), str_contains($htmlMember, $leftOwn), str_contains($htmlMember, $contact)], 'un membre ne lit ni « votre carte » ni « il vous reste », et n\'a ni le geste de la carte ni celui d\'écrire à sa structure');
		$this->assertTrue(str_contains($htmlMember, s("La carte que le client a enregistrée règle ses échéances, le matin de chacune.")), 'il lit la carte du client');

		CardProviderFixture::$outcome = PassCardLib::FAILED;
		CardProviderFixture::$failure = Payment::DECLINED;

		$this->setClock($dueAt.' 07:00:00');
		$this->debit();

		$refusedOwn = s("Aucune somme n'a quitté votre compte.");

		$this->renderOrder($ePass, $html);
		$this->assertTrue(str_contains($html, $refusedOwn), 'témoin : le client lit le refus de sa banque');

		$ePassMember = $this->renderOrder($ePass, $htmlMember, $this->getAdmin());
		$this->assertEquals(1, $ePassMember['cardRefused']['position'], 'témoin : le refus est sur la page du membre');
		$this->assertFalse(str_contains($htmlMember, $refusedOwn), 'le membre lit le refus sur le compte du client');

	}

	// L'e-mail du refus dit le montant de l'échéance comme le bandeau de la commande (« de 10,00 € »)
	public function testCardFailedMailAmount(): void {

		[$ePass] = $this->subscribeWithCard();

		$ePayment = $this->getPayment($ePass, 1);
		$amount = \util\TextUi::money($ePayment['amount']);

		foreach([Payment::DECLINED, Payment::UNREACHABLE] as $failure) {

			$ePayment['cardFailure'] = $failure;

			[, $text] = MailUi::getCardFailedMail($ePass, $ePayment, new \payment\Link(), FALSE);

			$this->assertTrue(str_contains($text, ', de '.$amount.', sur la carte'), $failure.' : le montant après « de »');
			$this->assertFalse(str_contains($text, 'montant de'), $failure.' : sans « d\'un montant de »');

		}

	}

	// Après deux refus de suite, la carte retirée se dit au client avec le geste d'en enregistrer une autre, et à un
	// membre de la structure sur la carte du client, sans le geste
	public function testCardStoppedAfterFailures(): void {

		$ePass = new Pass([
			'structure' => $this->eStructure,
			'status' => Pass::ACTIVE,
			'offer' => new Offer(['paymentMode' => Offer::SUBSCRIPTION]),
			'sale' => new \selling\Sale(['id' => 34]),
			'cPaymentCard' => new \Collection([new Payment(['id' => 1])]),
			'cardProcessing' => FALSE,
			'cardUnlinked' => FALSE,
			'cardExternalId' => NULL,
			'cardStoppedAt' => '2026-12-09 07:00:00',
			'cardStoppedFailed' => TRUE,
		]);

		$this->assertEquals([FALSE, TRUE], [$ePass->hasCard(), $this->runOpen(fn() => $ePass->acceptCard())], 'décor : la carte est retirée et une autre peut s\'enregistrer');

		$getCardLink = new \ReflectionMethod(SubscribeUi::class, 'getCardLink');

		$stoppedOwn = s("Après deux refus de suite, votre abonnement n'utilise plus votre carte. Vous pouvez en enregistrer une autre pour régler les échéances suivantes.");
		$stoppedMember = s("Après deux refus de suite, l'abonnement n'utilise plus la carte du client.");
		$cardUrl = 'href="'.PassUi::urlCard($ePass).'"';

		$html = $this->runOpen(fn() => $getCardLink->invoke(new SubscribeUi(), $ePass, TRUE));
		$this->assertEquals([TRUE, TRUE], [str_contains($html, $stoppedOwn), str_contains($html, $cardUrl)], 'témoin : le client lit sa carte retirée et peut en enregistrer une autre');

		$htmlMember = $this->runOpen(fn() => $getCardLink->invoke(new SubscribeUi(), $ePass, FALSE));
		$this->assertEquals([TRUE, FALSE, FALSE], [str_contains($htmlMember, $stoppedMember), str_contains($htmlMember, $stoppedOwn), str_contains($htmlMember, $cardUrl)], 'un membre lit la carte du client retirée, sans « votre carte » ni le geste du client');

	}

	// Le bandeau du refus dit chaque cas en une phrase : celle d'une validation manquée n'est pas celle d'un refus
	public function testCardRefusedByFailure(): void {

		$ePass = new Pass([
			'cardLink' => new \payment\Link(),
			'structure' => $this->eStructure,
		]);

		// Le client, puis un membre de la structure, qui lit le même refus sur le compte du client
		foreach([TRUE, FALSE] as $own) {

			$sentences = [];

			foreach([Payment::DECLINED, Payment::OTHER, Payment::EXPIRED, Payment::INSUFFICIENT, Payment::AUTHENTICATION, Payment::UNREACHABLE] as $failure) {

				$ePass['cardRefused'] = new Payment(['id' => 1, 'dueAt' => '2026-12-23', 'amount' => 10.0, 'cardFailure' => $failure]);

				$html = new \ReflectionMethod(SubscribeUi::class, 'getCardRefused')->invoke(new SubscribeUi(), $ePass, $own);

				$sentences[$failure] = substr($html, 0, strpos($html, '</p>'));

			}

			$this->assertEquals($sentences[Payment::DECLINED], $sentences[Payment::OTHER], 'témoin : un refus sans raison se dit comme un refus');
			$this->assertEquals(5, count(array_unique($sentences)), 'une phrase par cas : '.implode(' | ', array_map(strip_tags(...), $sentences)));

		}

	}

	public function testOrderCardUnknown(): void {

		[$ePass, $dueAt] = $this->subscribeWithCard();

		CardProviderFixture::$outcome = PassCardLib::WAITING;

		$this->setClock($dueAt.' 07:00:00');
		$this->debit();

		CardProviderFixture::$outcome = PassCardLib::UNKNOWN;

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 1 day')).' 06:05:00');
		$this->resume(Payment::PROCESSING);

		$unknown = s("Débit à vérifier chez le prestataire");

		$ePassRecord = $this->renderRecord($ePass, html: $htmlRecord);
		$this->assertEquals(Payment::UNKNOWN, $ePassRecord['cPayment'][1]['card'], 'décor : le débit est illisible');
		$this->assertTrue(str_contains($htmlRecord, $unknown), 'témoin : la fiche demande à la structure de le vérifier');

		$this->renderOrder($ePass, $html);
		$this->assertFalse(str_contains($html, $unknown), 'la commande ne le demande pas au client');
		$this->assertTrue(str_contains($html, s("Ce débit attend encore sa confirmation.")), 'elle lui dit que le débit attend');

	}

	// Une date de débit se calcule aussi sans carte (`PassLib::fillCard()`) : seule une carte enregistrée ferme la relance
	public function testRemindWithoutCard(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3]);
		$dueAt = $this->getPayment($ePass, 1)['dueAt'];

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 1 day')).' 10:00:00');

		$ePayment = $this->renderRecord($ePass)['cPayment'][1];

		$this->assertTrue($ePayment['late'], 'décor : la 1re échéance est en retard');

		// Posée à la main : `fillCard()` ne donne pas de date de débit à une échéance en retard sans carte, et la relance
		// ne doit pas en dépendre
		$ePayment['cardDebitAt'] = \Clock::date();

		$this->assertFalse($ePayment->isCardDebitPlanned(), 'sans carte, aucun débit n\'est prévu');
		$this->assertTrue($ePayment->acceptRemind(), 'et la relance reste ouverte');

	}

	// Entre minuit et le débit du matin, la relance d'une échéance que la carte va prendre est fermée
	public function testPagesClaimedByCard(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3]);
		$dueAt = $this->getPayment($ePass, 1)['dueAt'];

		$this->setClock($dueAt.' 10:00:00');
		$this->saveCard($ePass);

		$tomorrow = date('Y-m-d', strtotime($dueAt.' + 1 day'));

		$this->setClock($tomorrow.' 00:30:00');

		$ePassRecord = $this->renderRecord($ePass, html: $html);

		$this->assertEquals($tomorrow, $ePassRecord['cPayment'][1]['cardDebitAt'], 'la fiche dit le jour du débit');
		$this->assertFalse($ePassRecord['cPayment'][1]->acceptRemind(), 'à la place de la relance');
		$this->assertFalse(str_contains($html, '/pass/payment:doRemind'), 'aucun bouton n\'appelle la relance');

		$this->setAdminOnline();
		$this->assertFalse($this->runOpen(fn() => $this->runPage('pass/payment', 'doRemind', 'POST', ['id' => (string)$this->getPayment($ePass, 1)['id']])) instanceof \ReloadAction, 'la route la refuse');
		$this->assertEquals(NULL, $this->getPayment($ePass, 1)['remindedAt']);

		$this->setClock($tomorrow.' 07:00:00');

		$this->assertEquals(1, $this->debit(), 'la carte prend l\'échéance');

	}

	// Un membre qui vend sans administrer ne voit ni « Demander la carte » ni « Retirer », que les routes lui refusent
	public function testPagesSeller(): void {

		$eMember = \structure\Member::model()
			->select(['user' => \user\User::getSelection(), 'role' => ['admin']])
			->whereStructure($this->eStructure)
			->whereStatus(\structure\Member::IN)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->find(fn(\structure\Member $eMember) => ($eMember['role']->notEmpty() and $eMember['role']['admin'] === FALSE and $eMember['user']->notEmpty()))
			->first() ?? new \structure\Member();

		if($this->assertDecorPresent($eMember->notEmpty(), 'la structure '.static::STRUCTURE.' a un membre qui ne l\'administre pas') === FALSE) {
			return;
		}

		$eUser = $eMember['user'];

		$cacheDisabled = \Cache::isDisabled();
		\Cache::disable();

		try {

			// Par le modèle, dans la transaction : le rôle de vente que `RoleLib::update()` poserait par le formulaire de l'équipe
			\structure\Role::model()->update($eMember['role'], ['selling' => TRUE]);
			\structure\MemberLib::clearCache();

			$ePass = $this->subscribe($this->createOffer(), ['payments' => 3]);

			$this->setClock(date('Y-m-d', strtotime($this->getPayment($ePass, 1)['dueAt'].' - 1 day')).' 18:00:00');

			$this->renderRecord($ePass, $eUser, $html);

			$this->assertFalse(str_contains($html, '/pass/pass:doRequestCard'), 'le membre qui vend ouvre la fiche, sans « Demander la carte »');

			\user\ConnectionLib::setOnline($eUser);
			$this->assertFalse($this->runOpen(fn() => $this->runPage('pass/pass', 'doRequestCard', 'POST', ['id' => (string)$ePass['id']])) instanceof \ReloadAction, 'que la route lui refuse');

			$this->saveCard($ePass);

			$this->renderRecord($ePass, $eUser, $html);

			$this->assertFalse(str_contains($html, '/pass/pass:doStopCard'), 'ni « Retirer »');

		} finally {

			$this->setAdminOnline();

			if($cacheDisabled === FALSE) {
				\Cache::enable();
			}

			\structure\MemberLib::clearCache();

		}

	}

	// Le renouvellement naît sans carte : il demande un nouvel accord
	public function testRenewed(): void {

		[$ePass] = $this->subscribeWithCard();

		$ePassNew = $this->subscribe($this->createOffer(), ['payments' => 2]);

		$this->assertEquals(NULL, PassLib::getById($ePassNew['id'], Pass::getSelection())['cardExternalId']);
		$this->assertTrue(PassLib::getById($ePass['id'], Pass::getSelection())->hasCard());

	}

	/**
	 * Un abonnement en trois échéances de 10 €, dont le client enregistre la carte la veille de la première.
	 *
	 * @return array{0: Pass, 1: string} l'abonnement et la date de la première échéance
	 */
	private function subscribeWithCard(): array {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3]);
		$dueAt = $this->getPayment($ePass, 1)['dueAt'];

		$this->setClock(date('Y-m-d', strtotime($dueAt.' - 1 day')).' 18:00:00');

		$this->saveCard($ePass);

		return [PassLib::getById($ePass['id'], Pass::getSelection()), $dueAt];

	}

	private function saveCard(Pass $ePass): void {

		$fw = new \FailWatch();

		$this->runOpen(fn() => PassLib::saveCard(PassLib::getById($ePass['id'], Pass::getSelection()), 'seti_carte'.$ePass['id']));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

	}

	private function debit(): int {
		return self::runDepositsWithoutPdf($this->eStructure, fn() => $this->runOpen(fn() => PaymentLib::debitCards()));
	}

	private function resume(string $card): void {
		self::runDepositsWithoutPdf($this->eStructure, fn() => $this->runOpen(fn() => PaymentLib::resumeCards($card)));
	}

	/**
	 * La commande de la souscription, rendue par sa vue pour le client, ou pour le membre de la structure donné : rend
	 * l'abonnement que la page a préparé, et `$html` le rendu, dont se lisent les adresses des gestes et ce qu'il tait.
	 */
	private function renderOrder(Pass $ePass, ?string &$html = NULL, \user\User $eUser = new \user\User()): Pass {

		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eUser->empty() ? $this->getUser() : $eUser);

		try {
			[$data, $html] = $this->renderView('selling/order', '/commande/{id}', ['id' => (string)$ePass['sale']['id']]);
			return $data->ePass;
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

	// La fiche de l'abonnement, rendue de même pour le producteur, ou pour le membre donné
	private function renderRecord(Pass $ePass, \user\User $eUser = new \user\User(), ?string &$html = NULL): Pass {

		$eUserOnline = \user\ConnectionLib::getOnline();

		if($eUser->empty()) {
			$this->setAdminOnline();
		} else {
			\user\ConnectionLib::setOnline($eUser);
		}

		try {
			[$data, $html] = $this->renderView('pass/pass', '/abonnement/{id}', ['id' => (string)$ePass['id']]);
			return $data->e;
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

	// Les notifications de refus posées pour l'échéance (`NotificationLib::cardFailed()`)
	private function getNotificationTasks(Payment $ePayment): \Collection {

		return \queue\Task::model()
			->select(['id'])
			->whereReference($this->eStructure['id'])
			->whereAction(\notification\NotificationLib::getAction(NotificationLib::CARD_FAILED))
			->whereElement($ePayment['id'])
			->getCollection();

	}

	// Les notifications ouvertes à la structure, comme une structure qui a l'offre
	private function runNotified(\Closure $run): void {

		$enabled = \notification\NotificationSetting::$enabled;
		$pilotage = \notification\NotificationSetting::$pilotage;

		\notification\NotificationSetting::$enabled = fn() => TRUE;
		\notification\NotificationSetting::$pilotage = fn() => TRUE;

		try {
			$run();
		} finally {
			\notification\NotificationSetting::$enabled = $enabled;
			\notification\NotificationSetting::$pilotage = $pilotage;
		}

	}

	// Un règlement noté à la main sur la vente de souscription, par le premier mode que le panneau propose
	private function payByHand(Pass $ePass, float $amount): void {

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$ePayment = new \payment\Payment([
			'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => $amount,
			'paidAt' => \Clock::date(),
		]);

		self::runDepositsWithoutPdf($this->eStructure, fn() => \payment\PaymentTransactionLib::addCollection($eSale, new \Collection([$ePayment])));

	}

	private function assertThrows(\Closure $run, string $message): void {

		try {
			$run();
		} catch(\Exception) {
			$this->assertTrue(TRUE);
			return;
		}

		$this->assertTrue(FALSE, $message);

	}

	private function getPayment(Pass $ePass, int $position): Payment {

		return Payment::model()
			->select(Payment::getSelection())
			->wherePass($ePass)
			->wherePosition($position)
			->get();

	}

}
?>
