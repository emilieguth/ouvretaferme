<?php
namespace pass;

require_once __DIR__.'/CardProviderFixture.php';

/**
 * L'échéancier d'un abonnement réglé en plusieurs fois sur la commande de sa souscription (`selling/page/order.p.php`,
 * /commande/{id}), lu par le client : les échéances que la page a déjà préparées (`PassLib::fillCard()`), réglée, à
 * régler, en retard, ou que sa carte débitera (`Payment::isCardDebitPlanned()`), et ce qui lui reste à régler. Les
 * gestes de la structure, « Noter le règlement » et les relances, restent sur la fiche de l'abonnement. Un autre client
 * n'ouvre pas la commande, et un abonnement réglé en une fois n'a pas d'échéancier. La commande porte le nom de l'offre,
 * et celle d'un abonnement résilié à une livraison à venir lit sa dernière livraison.
 *
 * Le rendu de la vraie vue n'est lu que pour ce que l'œil ne voit pas : l'adresse des gestes, absente chez le client et
 * présente chez la structure sur la même échéance. L'état de chaque rang, ses teintes, le gras et la phrase du reste
 * se jugent dans Chrome.
 *
 * Lancement : dev/test package=pass file=OrderPayments
 */
class OrderPaymentsTest extends PassFixtureTest {

	public function setUp(): void {

		parent::setUp();

		CardProviderFixture::install();

	}

	public function tearDown(): void {

		CardProviderFixture::uninstall();

		parent::tearDown();

	}

	public function testPaymentsWithoutCard(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));

		[$ePassOrder] = $this->renderOrder($ePass);

		$cPayment = $ePassOrder['cPayment'];

		$this->assertEquals([1, 2, 3], array_values($cPayment->getColumn('position')), 'les trois échéances');
		$this->assertEquals([TRUE, FALSE, FALSE], array_values($cPayment->getColumn('paid')), 'la 1re réglée, les deux autres à régler');
		$this->assertEquals(20.0, $ePassOrder['paymentLeft'], 'il reste deux échéances de 10 €');

		$this->assertTrue($cPayment[2]['cardDebitAt'] !== NULL, 'témoin : la date d\'un débit se calcule sans carte');
		$this->assertFalse($cPayment[2]->isCardDebitPlanned(), 'sans carte, aucune échéance n\'est débitée');
		$this->assertFalse($cPayment[3]->isCardDebitPlanned());

	}

	public function testPaymentsWithCard(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));

		$this->runOpen(fn() => PassLib::saveCard(PassLib::getById($ePass['id'], Pass::getSelection()), 'seti_carte'.$ePass['id']));

		[$ePassOrder] = $this->renderOrder($ePass);

		$cPayment = $ePassOrder['cPayment'];

		$this->assertTrue($ePassOrder->hasCard(), 'témoin : la carte est enregistrée');
		$this->assertFalse($cPayment[1]->isCardDebitPlanned(), 'la réglée n\'attend aucun débit');
		$this->assertTrue($cPayment[2]->isCardDebitPlanned(), 'la carte débitera la 2e');
		$this->assertTrue($cPayment[3]->isCardDebitPlanned(), 'et la 3e');

	}

	// La même échéance en retard porte sa relance chez la structure, et rien chez le client
	public function testLateWithoutGestures(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));
		$cPayment = PaymentLib::getByPass($ePass);

		$this->setClock(date('Y-m-d', strtotime($cPayment[2]['dueAt'].' + 1 day')));

		[$ePassOrder, $html] = $this->renderOrder($ePass);

		$this->assertTrue($ePassOrder['cPayment'][2]['late'], 'témoin : la 2e est en retard');
		$this->assertFalse($ePassOrder['cPayment'][2]->isCardDebitPlanned(), 'sans carte, le retard reste à régler');

		[, $htmlRecord] = $this->runAs($this->getAdmin(), fn() => $this->renderView('pass/pass', '/abonnement/{id}', ['id' => (string)$ePass['id']]));

		$this->assertTrue(str_contains($htmlRecord, 'pass/payment:doRemind'), 'témoin : la fiche de la structure relance la 2e');
		$this->assertTrue(str_contains($htmlRecord, ':updatePayment?id='), 'témoin : et y note le règlement');

		$this->assertFalse(str_contains($html, 'pass/payment:doRemind'), 'le client ne relance rien');
		$this->assertFalse(str_contains($html, ':updatePayment'), 'et ne note aucun règlement');

	}

	// Résilié après trois livraisons sur six, l'abonnement doit 15 € et en a reçu 10 : les échéances, ramenées au dû par
	// la résiliation, demandent ce que dit la fiche de la structure, et non le prix moins le réglé
	public function testCanceledLeft(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));

		$cDelivery = DeliveryLib::getByPass($ePass);

		foreach([1, 2, 3] as $position) {
			$this->assertTrue(DeliveryLib::done($cDelivery->find(fn(Delivery $e) => $e['position'] === $position)->first()), 'décor : la livraison '.$position.' faite');
		}

		$this->assertTrue(PassLib::cancel(new Pass([
			'id' => $ePass['id'],
			'canceledReason' => 'Motif du producteur',
			'cancelEnd' => $cDelivery->find(fn(Delivery $e) => $e['position'] === 3)->first()['id'],
		])), 'décor : résilié après la 3e');

		[$ePassOrder] = $this->renderOrder($ePass);
		$ePassRecord = $this->runAs($this->getAdmin(), fn() => $this->getRecordData($ePass));

		$this->assertEquals(5.0, round($ePassRecord['due'] - $ePassRecord['paid'], 2), 'témoin : la fiche dit 5 € à régler');
		$this->assertEquals(20.0, $ePassOrder['paymentRemaining'], 'témoin : le prix moins le réglé dirait 20 €');
		$this->assertEquals(5.0, $ePassOrder['paymentLeft'], 'la commande dit ce que dit la fiche');

	}

	// La commande d'une souscription se nomme par son offre, celle d'une vente ordinaire garde son numéro
	public function testNamedByOffer(): void {

		$ePass = $this->subscribe($this->createOffer(['name' => 'Panier <b>du jeudi</b>']), $this->getPaid(\Clock::date()));

		$data = $this->runAs($this->getUser(), fn() => $this->renderView('selling/order', '/commande/{id}', ['id' => (string)$ePass['sale']['id']])[0]);

		$this->assertEquals(s("Abonnement {value}", 'Panier <b>du jeudi</b>'), \selling\OrderUi::getName($data->e, $data->ePass), 'le nom de l\'offre, en texte');
		$this->assertEquals(s("Commande #{value}", $data->e['document']), \selling\OrderUi::getName($data->e), 'témoin : sans abonnement, le numéro de la commande');

		$html = new \selling\OrderUi()->displaySale($data->e, TRUE, $data->ePass);

		$this->assertFalse(str_contains($html, '<b>du jeudi</b>'), 'le titre encode le nom de l\'offre');

	}

	// Résilié à une livraison à venir, l'abonnement reste en cours jusqu'à elle : la commande lit où il finit
	public function testCanceledLater(): void {

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));

		[$ePassOrder] = $this->renderOrder($ePass);

		$this->assertEquals('', PassUi::getCustomerCanceled($ePassOrder, TRUE), 'témoin : en cours, rien à dire');

		$eDeliveryEnd = DeliveryLib::getByPass($ePass)->find(fn(Delivery $e) => $e['position'] === 2)->first();

		$this->assertTrue(PassLib::cancel(new Pass([
			'id' => $ePass['id'],
			'canceledReason' => 'Motif du producteur',
			'cancelEnd' => $eDeliveryEnd['id'],
		])), 'décor : résilié après la 2e, à venir');

		[$ePassOrder] = $this->renderOrder($ePass);

		$this->assertEquals([Pass::ACTIVE, TRUE], [$ePassOrder['status'], $ePassOrder['canceledAt'] !== NULL], 'témoin : résilié, et encore en cours');
		$this->assertEquals([$eDeliveryEnd['id'], $eDeliveryEnd['date']], [$ePassOrder['eDeliveryLast']['id'], $ePassOrder['eDeliveryLast']['date']], 'la dernière livraison à faire est celle où il finit');
		$this->assertTrue(PassUi::getCustomerCanceled($ePassOrder, TRUE) !== '', 'la commande le dit sous l\'état');

	}

	// Un carnet résilié dit ce qui reste à livrer : au client qui lit, ou sur le client, à un membre de la structure
	public function testCanceledReadByMember(): void {

		$ePass = new Pass([
			'status' => Pass::ACTIVE,
			'canceledAt' => '2026-12-09 10:00:00',
			'eDeliveryLast' => new Delivery(['id' => 1, 'date' => NULL]),
			'cDeliveryPlanned' => new \Collection([new Delivery(['id' => 1]), new Delivery(['id' => 2])]),
		]);

		$own = p("Résilié le {date}, il vous reste {value} livraison", "Résilié le {date}, il vous reste {value} livraisons", 2, ['date' => \util\DateUi::numeric('2026-12-09', \util\DateUi::DATE)]);

		$this->assertTrue(str_contains(PassUi::getCustomerCanceled($ePass, TRUE), $own), 'témoin : le client lit ce qui lui reste');
		$this->assertFalse(str_contains(PassUi::getCustomerCanceled($ePass, FALSE), $own), 'un membre ne lit pas « il vous reste »');
		$this->assertTrue(str_contains(PassUi::getCustomerCanceled($ePass, FALSE), s("Résilié le {date}, il reste {value} livraisons au client", ['date' => \util\DateUi::numeric('2026-12-09', \util\DateUi::DATE), 'value' => 2])), 'il lit ce qui reste au client');

	}

	public function testPaidAtOnce(): void {

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));

		[$ePassOrder] = $this->renderOrder($ePass);

		$this->assertTrue($ePassOrder['cPayment']->empty(), 'un abonnement réglé en une fois n\'a pas d\'échéancier');

	}

	public function testOtherCustomer(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3]);

		$eUserOther = new \user\User([
			'type' => \user\User::PRIVATE,
			'firstName' => 'Autre',
			'lastName' => 'Cliente',
			'email' => 'order-payments-other-'.uniqid().'@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
		]);

		\user\UserLib::create($eUserOther);

		$action = $this->runAs(\user\UserLib::getById($eUserOther['id']), fn() => $this->runOpen(fn() => $this->runPage('selling/order', '/commande/{id}', 'GET', ['id' => (string)$ePass['sale']['id']])));

		$this->assertTrue($action instanceof \NotAllowedAction, 'une autre cliente n\'ouvre pas la commande : '.get_class($action));

	}

	/**
	 * La commande de la souscription, rendue par sa vue pour le client du décor.
	 *
	 * @return array{0: Pass, 1: string}
	 */
	private function renderOrder(Pass $ePass): array {

		return $this->runAs($this->getUser(), function() use($ePass) {
			[$data, $html] = $this->renderView('selling/order', '/commande/{id}', ['id' => (string)$ePass['sale']['id']]);
			return [$data->ePass, $html];
		});

	}

	private function runAs(\user\User $eUser, \Closure $run): mixed {

		$eUserOnline = \user\ConnectionLib::getOnline();

		try {
			\user\ConnectionLib::setOnline($eUser);
			return $run();
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

}
