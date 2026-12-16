<?php
namespace pass;

/**
 * Les livraisons d'un abonnement sur la commande de son client (`selling/page/order.p.php`, /commande/{id}) : la
 * souscription lit l'abonnement qu'elle porte, ses livraisons comptées comme sur la carte de l'espace client, sans les
 * annulées, et celles qu'une résiliation annule réunies (`PassLib::getCanceledWithPass()`). La vente d'une livraison
 * et l'avoir d'un abonnement mènent à la souscription (`DeliveryLib::getForCustomerSale()`,
 * `PassLib::getForCustomerCreditNote()`), la livraison avec son rang compté sans les annulées, et rien pour un
 * abonnement qui n'est pas celui du client. Une commande ordinaire et une structure fermée au package ne lisent rien ;
 * le motif d'une résiliation reste au producteur.
 *
 * Le test juge ce que la page prépare. La vraie vue (`selling/view/order.v.php`) se rend pour ce qu'elle doit écrire
 * ou taire et que l'œil ne voit pas : l'adresse de chaque commande liée, une seule fois, et l'absence du motif. Ce
 * qu'elle écrit d'autre, l'état de l'abonnement à la place de celui de la vente, les rangées et leur teinte, le
 * calendrier sans retard, se juge dans Chrome.
 *
 * Lancement : dev/test package=pass file=OrderDeliveries
 */
class OrderDeliveriesTest extends WalletFixtureTest {

	public function testDatesOffer(): void {

		$ePass = $this->subscribe($this->createOffer());

		$data = $this->getOrderData($ePass['sale']);

		$this->assertTrue($data->ePass->is($ePass), 'la souscription lit son abonnement');
		$this->assertEquals(6, $data->ePass['cDelivery']->count(), 'ses six livraisons');
		$this->assertEquals([1, 6], [$data->ePass['nextRank'], $data->ePass['total']], 'la prochaine, 1re sur 6');
		$this->assertTrue($data->ePass['cDeliveryCanceledWithPass']->empty(), 'un abonnement en cours n\'a rien d\'annulé avec lui');
		$this->assertTrue($data->calendar !== [], 'le calendrier d\'une offre à rythme');

	}

	public function testListOffer(): void {

		$ePass = $this->subscribe($this->createOffer([
			'deliveries' => 2,
			'frequency' => '',
			'weekday' => NULL,
			'dates' => [
				date('Y-m-d', strtotime(\Clock::date().' + 7 days')),
				date('Y-m-d', strtotime(\Clock::date().' + 14 days')),
			],
		]));

		$data = $this->getOrderData($ePass['sale']);

		$this->assertEquals([1, 2], [$data->ePass['nextRank'], $data->ePass['total']], 'la liste de dates, 1re sur 2');
		$this->assertTrue($data->calendar !== [], 'son calendrier');

	}

	public function testCountOffer(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL]);

		$data = $this->getOrderData($ePass['sale']);

		$this->assertEquals(6, $data->ePass['cDeliveryPlanned']->count());
		$this->assertEquals([1, 6, NULL], [$data->ePass['nextRank'], $data->ePass['total'], $data->ePass['nextDate']], 'la prochaine sans date, 1re sur 6');
		$this->assertEquals([], $data->calendar, 'un carnet n\'a pas de dates');

		// La prochaine se lit parmi les livraisons de la page : la 1re remise à livrer revient la première
		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first()));
		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 2)->first()));
		$this->assertTrue(DeliveryLib::undo($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first()), 'témoin : la 1re remise à livrer');

		$eDeliveryNext = $this->getOrderData($ePass['sale'])->ePass['eDeliveryNext'];

		$this->assertEquals(1, $eDeliveryNext['position']);

	}

	// Une annulée au milieu ne compte pas : la livraison qui la suit est la 2e sur 5
	public function testCanceledInTheMiddle(): void {

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));

		$cDelivery = $this->getDeliveries($ePass);

		$this->assertTrue(DeliveryLib::done($cDelivery->find(fn(Delivery $e) => $e['position'] === 1)->first()));
		$this->assertTrue(DeliveryLib::cancel(DeliveryLib::getById($cDelivery->find(fn(Delivery $e) => $e['position'] === 2)->first()['id'])), 'témoin : la 2e annulée');

		[$data, $h] = $this->getOrder($ePass['sale']);

		$this->assertEquals([2, 5], [$data->ePass['nextRank'], $data->ePass['total']], '2e sur 5');

		$eDeliveryCanceled = $data->ePass['cDelivery']->find(fn(Delivery $e) => $e['position'] === 2)->first();
		$eDeliveryThird = $data->ePass['cDelivery']->find(fn(Delivery $e) => $e['position'] === 3)->first();

		$this->assertEquals(NULL, $eDeliveryCanceled['rank'], 'l\'annulée n\'a pas de rang');
		$this->assertEquals(2, $eDeliveryThird['rank'], 'la suivante prend le 2e');
		$this->assertTrue($data->ePass['cDeliveryCanceledWithPass']->empty(), 'une annulée à l\'unité reste une rangée à part');
		$this->assertEquals(1, substr_count($h, '/commande/'.$eDeliveryCanceled['creditNote']['id'].'"'), 'l\'avoir de l\'annulée mène à sa commande');

		// La fiche du producteur compte comme le client, depuis le 07/12 (S4-a2)
		$cDeliveryRecord = $this->getRecordData($ePass)['cDelivery'];
		$this->assertEquals(NULL, $cDeliveryRecord->find(fn(Delivery $e) => $e['position'] === 2)->first()['rank'], 'chez le producteur, l\'annulée n\'a pas de rang');
		$this->assertEquals(2, $cDeliveryRecord->find(fn(Delivery $e) => $e['position'] === 3)->first()['rank'], 'chez le producteur, la suivante prend le 2e');

	}

	// Résilié avec un avoir, après une annulée à l'unité qui a le sien : les annulées de la résiliation partagent le leur
	public function testCanceledPass(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$cDelivery = $this->getDeliveries($ePass);

		$this->assertTrue(DeliveryLib::done($cDelivery->find(fn(Delivery $e) => $e['position'] === 1)->first()));
		$this->assertTrue(DeliveryLib::cancel(DeliveryLib::getById($cDelivery->find(fn(Delivery $e) => $e['position'] === 2)->first()['id'])), 'témoin : la 2e annulée à l\'unité');
		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 3)->first()));

		$this->cancelPass($ePass, 'Motif du producteur');

		$eDeliveryAlone = DeliveryLib::getById($cDelivery->find(fn(Delivery $e) => $e['position'] === 2)->first()['id']);
		$cSaleCredit = PaymentLib::getCreditNotes(\selling\SaleLib::getById($ePass['sale']['id']));
		$eSaleCredit = $cSaleCredit->find(fn(\selling\Sale $e) => $e->is($eDeliveryAlone['creditNote']) === FALSE)->first();

		$this->assertEquals(2, $cSaleCredit->count(), 'témoin : l\'avoir de l\'annulée à l\'unité et celui de la résiliation');

		[$data, $h] = $this->getOrder($ePass['sale']);

		$this->assertEquals(Pass::CANCELED, $data->ePass['status']);
		$this->assertEquals([4, 5, 6], array_values($data->ePass['cDeliveryCanceledWithPass']->getColumn('position')), 'les trois annulées de la résiliation réunies, sans l\'annulée à l\'unité');
		$this->assertEquals([2, 2], [$data->ePass['done'], $data->ePass['total']], 'les livraisons faites, comptées sans les annulées');
		$this->assertEquals(1, substr_count($h, '/commande/'.$eSaleCredit['id'].'"'), 'l\'avoir de la résiliation, une fois');
		$this->assertEquals(1, substr_count($h, '/commande/'.$eDeliveryAlone['creditNote']['id'].'"'), 'celui de l\'annulée à l\'unité, sur sa rangée');
		$this->assertFalse(str_contains($h, 'Motif du producteur'), 'le motif de la résiliation reste au producteur');

		$this->assertTrue($this->getOrderData($eSaleCredit)->ePass->empty(), 'l\'avoir est une commande sans livraisons');

	}

	// Réglé par la cagnotte, résilié sans avoir (l'abonnement 10683 de la dev) : les annulées de la résiliation se
	// réunissent quand même, et l'annulée à l'unité d'avant la dernière prise reste à part
	public function testCanceledPassWithoutCreditNote(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(30.0);

		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->runOpen(fn() => DeliveryLib::cancel(DeliveryLib::getById($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 2)->first()['id']))), 'témoin : la 2e annulée à l\'unité');
		$this->assertTrue($this->done($ePass, 3));

		$this->runOpen(fn() => $this->cancelPass($ePass, 'Motif du producteur'));

		[$data, $h] = $this->getOrder($ePass['sale']);

		$this->assertEquals(0, $data->ePass['cDelivery']->find(fn(Delivery $e) => $e['creditNote']->notEmpty())->count(), 'témoin : aucun avoir');
		$this->assertEquals([4, 5, 6], array_values($data->ePass['cDeliveryCanceledWithPass']->getColumn('position')), 'les trois annulées de la résiliation réunies, sans l\'annulée à l\'unité');
		$this->assertEquals([2, 2], [$data->ePass['done'], $data->ePass['total']]);
		$this->assertFalse(str_contains($h, 'Motif du producteur'), 'le motif de la résiliation reste au producteur');

	}

	// Résilié avec une livraison laissée à faire : l'abonnement court jusqu'à elle, et les annulées de la résiliation se
	// réunissent dès la résiliation, avec leur avoir
	public function testCanceledPassWithDeliveryLeft(): void {

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first()));

		$this->cancelPass($ePass, 'Motif du producteur', $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 3)->first());

		[$data, $h] = $this->getOrder($ePass['sale']);

		$this->assertEquals(Pass::ACTIVE, $data->ePass['status'], 'témoin : en cours jusqu\'à la 3e');

		$cDeliveryCanceled = $data->ePass['cDeliveryCanceledWithPass'];

		$this->assertEquals([4, 5, 6], array_values($cDeliveryCanceled->getColumn('position')), 'les trois annulées de la résiliation réunies');
		$this->assertEquals(1, substr_count($h, '/commande/'.$cDeliveryCanceled->first()['creditNote']['id'].'"'), 'leur avoir, une fois');

	}

	// La même, réglée par la cagnotte, sans avoir
	public function testCanceledPassWithDeliveryLeftWithoutCreditNote(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(30.0);

		$this->assertTrue($this->done($ePass, 1));

		$this->runOpen(fn() => $this->cancelPass($ePass, 'Motif du producteur', $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 2)->first()));

		$data = $this->getOrderData($ePass['sale']);

		$this->assertEquals(Pass::ACTIVE, $data->ePass['status'], 'témoin : en cours jusqu\'à la 2e');
		$this->assertEquals([3, 4, 5, 6], array_values($data->ePass['cDeliveryCanceledWithPass']->getColumn('position')), 'les quatre annulées de la résiliation réunies');

	}

	// Une livraison décalée après la dernière prise est annulée par la résiliation, qui compte par date
	// (`PassLib::cancel()`) : elle rejoint la rangée des autres
	public function testCanceledPassAfterMove(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->runOpen(fn() => $this->subscribe($this->createOffer(['paymentMode' => Offer::WALLET])));
		$this->credit(30.0);

		$eDeliveryMoved = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 2)->first();
		$eDeliveryMoved['date'] = max(DeliveryLib::getMoveDates($eDeliveryMoved));

		$this->assertTrue($this->runOpen(fn() => DeliveryLib::move($eDeliveryMoved)), 'témoin : la 2e décalée');
		$this->assertTrue($eDeliveryMoved['date'] > $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 3)->first()['date'], 'témoin : après la 3e');

		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->done($ePass, 3));

		$this->runOpen(fn() => $this->cancelPass($ePass, 'Motif du producteur'));

		$data = $this->getOrderData($ePass['sale']);

		$positions = $data->ePass['cDeliveryCanceledWithPass']->getColumn('position');
		sort($positions);

		$this->assertEquals([2, 4, 5, 6], $positions, 'la décalée réunie aux annulées de la résiliation');

	}

	// Résilié avant toute livraison : plus aucune livraison comptée, la figure « Livraisons » disparaît
	public function testCanceledPassWithoutDelivery(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());

		$this->runOpen(fn() => $this->cancelPass($ePass, 'Motif du producteur'));

		$data = $this->getOrderData($ePass['sale']);

		$this->assertEquals(6, $data->ePass['cDeliveryCanceledWithPass']->count(), 'les six annulées réunies');
		$this->assertEquals([0, 0], [$data->ePass['done'], $data->ePass['total']], 'plus aucune livraison comptée');
		$this->assertEquals([], SubscribeUi::getFigures($data->ePass), 'ni « 0 sur 0 », ni dernière livraison');

	}

	// Deux abonnements du même client : chaque commande lit le sien
	public function testTwoPasses(): void {

		$ePassFirst = $this->subscribe($this->createOffer());
		$ePassSecond = $this->subscribe($this->createOffer(['name' => 'Second panier', 'type' => Offer::COUNT, 'deliveries' => 3]), ['startAt' => NULL]);

		$this->assertTrue($this->getOrderData($ePassFirst['sale'])->ePass->is($ePassFirst));
		$this->assertTrue($this->getOrderData($ePassSecond['sale'])->ePass->is($ePassSecond));

	}

	public function testOrdinarySale(): void {

		$this->assertTrue($this->getOrderData($this->createSale())->ePass->empty(), 'une commande ordinaire ne lit aucun abonnement');

	}

	public function testClosedStructure(): void {

		$ePass = $this->subscribe($this->createOffer());

		$data = $this->getViewData($this->runAsCustomer(fn() => $this->runPage('selling/order', '/commande/{id}', 'GET', ['id' => (string)$ePass['sale']['id']])));

		$this->assertTrue($data->ePass->empty(), 'une structure fermée au package ne montre pas les livraisons');

	}

	public function testOtherCustomer(): void {

		$ePass = $this->subscribe($this->createOffer());

		$eUserOther = new \user\User([
			'type' => \user\User::PRIVATE,
			'firstName' => 'Autre',
			'lastName' => 'Client',
			'email' => 'order-deliveries-other-'.uniqid().'@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
		]);

		\user\UserLib::create($eUserOther);

		$action = $this->runAs(\user\UserLib::getById($eUserOther['id']), fn() => $this->runOpen(fn() => $this->runPage('selling/order', '/commande/{id}', 'GET', ['id' => (string)$ePass['sale']['id']])));

		$this->assertTrue($action instanceof \NotAllowedAction, 'un autre client n\'ouvre pas la commande : '.get_class($action));

	}

	// La vente d'une livraison mène à la souscription, avec son rang compté sans les annulées, comme la carte
	public function testDeliverySale(): void {

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first()));
		$this->assertTrue(DeliveryLib::cancel(DeliveryLib::getById($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 2)->first()['id'])), 'témoin : la 2e annulée');
		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 3)->first()));

		$eDeliveryThird = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 3)->first();

		if($this->assertDecorPresent($eDeliveryThird['sale']->notEmpty(), 'la 3e livraison faite porte sa vente') === FALSE) {
			return;
		}

		[$data, $h] = $this->getOrder($eDeliveryThird['sale']);

		$this->assertTrue($data->ePassDelivery['pass']->is($ePass), 'la livraison lit son abonnement');
		$this->assertEquals([2, 5], [$data->ePassDelivery['rank'], $data->ePassDelivery['ranksTotal']], '2e sur 5, sans l\'annulée');

		// Le reste et le total de la commande d'une livraison sont ceux de la souscription
		$ePassSubscription = $this->getOrderData($ePass['sale'])->ePass;
		$this->assertEquals([$ePassSubscription['total'], $ePassSubscription['left']], [$data->ePassDelivery['ranksTotal'], $data->ePassDelivery['pass']['left']], 'le même reste que la souscription');
		$this->assertEquals(3, $data->ePassDelivery['pass']['left'], 'cinq livraisons, deux faites, trois à faire');
		$this->assertTrue($data->ePassCredited->empty(), 'une livraison n\'est pas un avoir');
		$this->assertEquals(1, substr_count($h, '<a href="/commande/'.$ePass['sale']['id'].'">'), 'le nom de l\'offre mène à la souscription');

		// Le producteur compte comme le client, sur la page de la vente et dans la liste de préparation, depuis le 07/12
		$eDeliverySale = $this->getViewData($this->runOpen(fn() => $this->runPage('selling/sale', '/vente/{id}', 'GET', ['id' => (string)$eDeliveryThird['sale']['id']])))->e['ePassDelivery'];
		$this->assertEquals([2, 5], [$eDeliverySale['rank'], $eDeliverySale['ranksTotal']], 'la vente de la 3e chez le producteur, 2e sur 5');

		$eDeliveryDate = DeliveryLib::getByDate($this->eStructure, $eDeliveryThird['date'])->find(fn(Delivery $e) => $e->is($eDeliveryThird))->first();
		$this->assertEquals([2, 5], [$eDeliveryDate['rank'], $eDeliveryDate['ranksTotal']], 'la liste de préparation ne compte pas l\'annulée');

	}

	// Une livraison annulée après la création de sa vente : la vente reste ouverte au client, sans rang
	public function testCanceledDeliverySale(): void {

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 2)->first();

		DeliveryLib::createSales($this->eStructure, $eDelivery['date']);

		$this->assertTrue(DeliveryLib::cancel(DeliveryLib::getById($eDelivery['id'])), 'témoin : la 2e annulée');

		$eDelivery = DeliveryLib::getById($eDelivery['id']);

		if($this->assertDecorPresent($eDelivery['sale']->notEmpty(), 'la 2e livraison annulée porte sa vente') === FALSE) {
			return;
		}

		$eSale = \selling\SaleLib::getById($eDelivery['sale']['id']);

		if($this->assertDecorPresent($eSale->acceptAccess(), 'la vente de la livraison annulée reste ouverte au client') === FALSE) {
			return;
		}

		[$data, $h] = $this->getOrder($eSale);

		$this->assertTrue($data->ePassDelivery['pass']->is($ePass), 'l\'annulée lit son abonnement');
		$this->assertEquals(NULL, $data->ePassDelivery['rank'], 'sans rang');
		$this->assertEquals(5, $data->ePassDelivery['pass']['left'], 'l\'abonnement dit ce qui lui reste à livrer, sans l\'annulée');
		$this->assertTrue(str_ends_with(strip_tags(DeliveryUi::getCustomerPresentation($data->ePassDelivery)), 'Panier du décorIl vous reste 5 livraisons'), 'sans rang, le reste seul');

		// Les autres livraisons faites, il ne reste rien à dire
		foreach([1, 3, 4, 5, 6] as $position) {
			$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first()), 'décor : la livraison '.$position.' faite');
		}

		$this->assertTrue(str_ends_with(strip_tags(DeliveryUi::getCustomerPresentation($this->getOrderData($eSale)->ePassDelivery)), 'Panier du décor'), 'ni rang ni reste');
		$this->assertEquals(1, substr_count($h, '<a href="/commande/'.$ePass['sale']['id'].'">'), 'elle mène à la souscription');

	}

	// La commande de la dernière livraison faite ne dit rien du reste, il n'y en a plus
	public function testLastDeliverySale(): void {

		$ePass = $this->subscribe($this->createOffer(['deliveries' => 2]), $this->getPaid(\Clock::date()));

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first()));
		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 2)->first()));

		$eDeliveryLast = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 2)->first();

		if($this->assertDecorPresent($eDeliveryLast['sale']->notEmpty(), 'la 2e livraison faite porte sa vente') === FALSE) {
			return;
		}

		$data = $this->getOrderData($eDeliveryLast['sale']);
		$presentation = strip_tags(DeliveryUi::getCustomerPresentation($data->ePassDelivery));

		$this->assertTrue(str_contains($presentation, '2e livraison sur 2'), 'son rang');
		$this->assertFalse(str_contains($presentation, 'reste'), 'et rien d\'autre');

		// Avant la dernière, le reste suit le rang
		$this->assertTrue(DeliveryLib::undo($eDeliveryLast), 'décor : la 2e remise à livrer');

		$data = $this->getOrderData($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first()['sale']);

		$this->assertTrue(str_contains(strip_tags(DeliveryUi::getCustomerPresentation($data->ePassDelivery)), '1re livraison sur 2 · il vous en reste 1'), 'la 1re, et la 2e encore à faire');

	}

	// L'avoir d'une résiliation mène à la souscription, sans rang : il couvre plusieurs livraisons
	public function testCreditNote(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first()));

		$this->cancelPass($ePass, 'Motif du producteur');

		$eSaleCredit = PaymentLib::getCreditNotes(\selling\SaleLib::getById($ePass['sale']['id']))->first();

		if($this->assertDecorPresent($eSaleCredit->notEmpty(), 'la résiliation a son avoir') === FALSE) {
			return;
		}

		$eSaleCredit = \selling\SaleLib::getById($eSaleCredit['id']);

		[$data, $h] = $this->getOrder($eSaleCredit);

		$this->assertTrue($data->ePassCredited->is($ePass), 'l\'avoir lit l\'abonnement qu\'il porte');
		$this->assertTrue($data->ePassDelivery->empty(), 'un avoir n\'a pas de livraison');
		$this->assertEquals(1, substr_count($h, '<a href="/commande/'.$ePass['sale']['id'].'">'), 'l\'offre mène à la souscription');

		// Le producteur lit la même ligne sur la page de l'avoir, qui mène à la fiche de l'abonnement
		$eSaleProducer = $this->getViewData($this->runOpen(fn() => $this->runPage('selling/sale', '/vente/{id}', 'GET', ['id' => (string)$eSaleCredit['id']])))->e;
		$this->assertTrue($eSaleProducer['ePassCredited']->is($ePass), 'la page de l\'avoir chez le producteur');
		$this->assertTrue(str_contains(\pass\PassUi::getCreditNotePresentation($eSaleProducer['ePassCredited']), 'href="'.PassUi::url($ePass).'"'), 'vers la fiche de l\'abonnement');

		$eSaleClosed = $this->getViewData($this->runPage('selling/sale', '/vente/{id}', 'GET', ['id' => (string)$eSaleCredit['id']]))->e;
		$this->assertTrue($eSaleClosed['ePassCredited']->empty(), 'une structure fermée au package ne lit pas l\'abonnement de l\'avoir');

	}

	// Un abonnement qui n'est pas celui du client de la vente ne se montre pas, ni sur une livraison, ni sur un avoir
	public function testPassOfAnotherCustomer(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first()));
		$this->cancelPass($ePass, 'Motif du producteur');

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first();
		$eSaleCredit = PaymentLib::getCreditNotes(\selling\SaleLib::getById($ePass['sale']['id']))->first();

		if($this->assertDecorPresent($eDelivery['sale']->notEmpty() and $eSaleCredit->notEmpty(), 'une livraison faite et l\'avoir de la résiliation') === FALSE) {
			return;
		}

		$eCustomerOther = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'firstName' => 'Autre',
			'lastName' => 'Client',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\CustomerLib::create($eCustomerOther);

		// L'état que le produit ne fabrique pas : l'abonnement passé à un autre client que ses ventes
		Pass::model()->update(new Pass(['id' => $ePass['id']]), ['customer' => $eCustomerOther['id']]);

		$this->assertTrue($this->getOrderData($eDelivery['sale'])->ePassDelivery->empty(), 'la livraison tait l\'abonnement d\'un autre client');
		$this->assertTrue($this->getOrderData($eSaleCredit)->ePassCredited->empty(), 'l\'avoir aussi');

	}

	// Une structure fermée au package ne lit pas l'abonnement d'une livraison
	public function testDeliverySaleClosedStructure(): void {

		$ePass = $this->subscribe($this->createOffer());

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first()));

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first();

		if($this->assertDecorPresent($eDelivery['sale']->notEmpty(), 'la 1re livraison faite porte sa vente') === FALSE) {
			return;
		}

		$data = $this->getViewData($this->runAsCustomer(fn() => $this->runPage('selling/order', '/commande/{id}', 'GET', ['id' => (string)$eDelivery['sale']['id']])));

		$this->assertTrue($data->ePassDelivery->empty(), 'une structure fermée au package ne lit pas l\'abonnement');

		$eSaleProducer = $this->getViewData($this->runPage('selling/sale', '/vente/{id}', 'GET', ['id' => (string)$eDelivery['sale']['id']]))->e;
		$this->assertTrue($eSaleProducer['ePassDelivery']->empty(), 'ni chez le producteur');

	}

	// « Résilier » après `$eDeliveryEnd`, à défaut après la dernière livraison faite, ou avant toute livraison
	private function cancelPass(Pass $ePass, string $reason, Delivery $eDeliveryEnd = new Delivery()): void {

		$cDeliveryDone = DeliveryLib::getByPass($ePass)->find(fn(Delivery $e) => $e['status'] === Delivery::DONE);

		if($eDeliveryEnd->empty() and $cDeliveryDone->notEmpty()) {
			$eDeliveryEnd = $cDeliveryDone->last();
		}

		$this->assertTrue(PassLib::cancel(new Pass([
			'id' => $ePass['id'],
			'canceledReason' => $reason,
			'cancelEnd' => $eDeliveryEnd->empty() ? 0 : $eDeliveryEnd['id'],
		])), 'témoin : résilié');

	}

	// Ce que la page de la commande prépare, ouverte par le client du décor sur la structure ouverte au package
	private function getOrderData(\selling\Sale $eSale): \stdClass {
		return $this->getViewData($this->runAsCustomer(fn() => $this->runOpen(fn() => $this->runPage('selling/order', '/commande/{id}', 'GET', ['id' => (string)$eSale['id']]))));
	}

	// La commande préparée par la page, et rendue par sa vraie vue sans le gabarit qui l'entoure
	private function getOrder(\selling\Sale $eSale): array {

		$data = $this->getOrderData($eSale);

		// Lue par `getView()`, qu'un autre test de la passe a pu charger avant celui-ci (`renderView()`)
		$view = $this->getView('selling/order', '/commande/{id}');
		$callback = new \ReflectionProperty(\View::class, 'callback')->getValue($view);

		ob_start();
		$callback->call($view, $data, new \BaseTemplate());

		return [$data, ob_get_clean()];

	}

	private function runAsCustomer(\Closure $run): mixed {
		return $this->runAs($this->getUser(), $run);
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
?>
