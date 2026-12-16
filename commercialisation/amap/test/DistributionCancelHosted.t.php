<?php
namespace amap;

/**
 * Le bureau annule une distribution sur laquelle des paniers étaient reportés (G11-05). Depuis le
 * retrait du report de livraison, un panier n'arrive sur une autre date que par l'absence reportée
 * de son adhérent (`SubscriptionDistributionLib::absent()`), que le décor pose (`host()`), et
 * seulement sur une date que la souscription retient (`SubscriptionDistribution::acceptHost()`) : la
 * souscription dont le seul panier du jour est un panier reporté ne se fabrique plus.
 *
 * Ce qui s'y prouve :
 * 1. un panier reporté sur la date reste dû : il part à la distribution suivante de son
 *    contrat, qui le sert, et le montant de sa souscription ne bouge pas ;
 * 2. le panneau le dit avant le geste : le panier qui suit n'est pas parmi les déduits, il porte la
 *    date où il part, et le panneau est la seule confirmation, son bouton n'en redemandant pas ;
 * 3. l'absence reportée suit et reste une absence ;
 * 4. prévenus, l'adhérent et le producteur reçoivent chacun l'e-mail que l'annulation remet à
 *    `SendLib` ;
 * 5. le producteur voit, rangées à leur jour parmi ses dates, celles que le bureau a annulées, et
 *    celle qu'il a déplacée porte le jour qu'elle a quitté ; sans plus aucune date, il voit encore
 *    les annulées ;
 * 6. le producteur qui annule sa livraison fait suivre de même le panier reporté sur elle, son
 *    panneau le dit, et l'annulation écrit à l'adhérent puis au bureau ;
 * 7. une souscription résiliée qui court encore compte dans les deux panneaux d'annulation, celui du
 *    bureau et celui du producteur, comme la feuille la sert et comme l'annulation la déduit et
 *    prévient son adhérent ;
 * 8. l'absence qu'un contrat en déduction ne facture pas n'est ni comptée ni portée au tableau des
 *    déductions, l'annulation ne lui retirant rien ;
 * 9. une sélection d'une seule date ouvre le panneau de la date ;
 * 10. un report encore posté, par un panneau ouvert avant le retrait, ne reporte rien : la date est
 *     annulée, son panier déduit, et aucune livraison n'est reportée.
 *
 * `SendLib::send()` n'écrit aucune ligne pour une adresse hors de `MailSetting::$devSendOnly`, vidé
 * le temps de chaque méthode : ce qui s'observe est ce que l'annulation a remis, qu'elle laisse sur
 * chaque date (`mailsNotified`).
 *
 * Décor : `SubscriptionFixtureTest`, une saison de huit semaines réglée par la cagnotte en déduction.
 *
 * Lancement : dev/test package=amap file=DistributionCancelHosted
 */
class DistributionCancelHostedTest extends SubscriptionFixtureTest {

	private array $devSendOnly = [];

	private \structure\Structure $sceneAmap;

	public function setUp(): void {

		parent::setUp();

		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testThePostponedBasketFollowsToTheNextDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->walletScene('Ines');

		$eDistributionOrigin = $this->nth($cDistribution, 3);
		$eDistribution = $this->nth($cDistribution, 4);
		$eDistributionNext = $this->nth($cDistribution, 5);

		$this->host($eContract, [$eSubscription], $eDistributionOrigin, $eDistribution);

		$due = $this->due($eSubscription);

		$data = $this->panelData($eDistribution);

		$this->assertEquals([$this->lineOf($eSubscription, $eDistribution)['id']], array_values($data->cSubscriptionDistributionDeducted->getIds()), 'le panneau déduit le panier reporté, ou ne déduit pas celui de la date');
		$this->assertEquals([$eDistributionNext['id']], array_values($data->cSubscriptionDistributionFollowing->getColumnCollection('eDistributionNext')->getIds()), 'le panneau ne dit pas où part le panier reporté');
		$this->assertEquals([$this->lineOf($eSubscription, $eDistributionOrigin)['id']], array_values($data->cSubscriptionDistributionFollowing->getIds()), 'le panier qui suit n\'est pas celui de la date d\'où il vient');

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancel([$eDistribution], []), 'l\'annulation est refusée');

		$eSubscriptionDistribution = $this->lineOf($eSubscription, $eDistributionOrigin);

		$this->assertEquals([SubscriptionDistribution::ABSENT, $eDistributionNext['id']], [$eSubscriptionDistribution['status'], $eSubscriptionDistribution['postponedTo']['id']], 'le panier reporté sur la date annulée ne part pas à la distribution suivante');
		$this->assertEquals(round($due - 12.5, 2), $this->due($eSubscription), 'l\'annulation retire le panier reporté, ou ne retire pas celui de la date');
		$this->assertEquals(2, $this->sheetRow($eContract, $eDistributionNext, $eSubscription)['cSubscriptionDistributionServed']->count(), 'la feuille de la distribution suivante ne sert pas le panier reporté');

	}

	public function testTheConfirmationPromisesNoDeductionWhenNothingIsDeducted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->walletScene('Lou');

		$eDistributionOrigin = $this->nth($cDistribution, 3);
		$eDistribution = $this->nth($cDistribution, 4);

		$this->host($eContract, [$eSubscription], $eDistributionOrigin, $eDistribution);

		$data = $this->panelData($eDistribution);

		$panel = new DistributionUi()->cancel($data->e, new \Collection(), 0.0, $data->cSubscriptionDistributionFollowing);

		$this->assertFalse(str_contains($panel->body, 'data-confirm'), 'le bouton du panneau redemande une confirmation');

	}

	public function testAPostponedAbsenceFollowsAndStaysAnAbsence(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->walletScene('Rita');

		$this->tune($eContract, ['absence' => Contract::POSTPONE]);

		$eDistributionOrigin = $this->nth($cDistribution, 3);
		$eDistribution = $this->nth($cDistribution, 4);

		$this->connect($this->userProducer);

		// Rita manque le 4e jeudi, reporté au 5e.
		SubscriptionDistributionLib::absent($this->fullLineOf($eSubscription, $eDistributionOrigin), ['postponedTo' => (string)$eDistribution['id']]);

		$due = $this->due($eSubscription);

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancel([$eDistribution], []), 'l\'annulation est refusée');

		$eSubscriptionDistribution = $this->lineOf($eSubscription, $eDistributionOrigin);

		$this->assertEquals([SubscriptionDistribution::ABSENT, $this->nth($cDistribution, 5)['id']], [$eSubscriptionDistribution['status'], $eSubscriptionDistribution['postponedTo']['id']], 'l\'absence reportée sur la date annulée ne part pas à la distribution suivante, ou n\'est plus une absence');
		$this->assertEquals(round($due - 12.5, 2), $this->due($eSubscription), 'l\'annulation retire le panier de l\'absence reportée');

	}

	public function testTheCancelWritesToTheMemberAndTheProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->walletScene('Agathe');

		$eDistributionOrigin = $this->nth($cDistribution, 3);
		$eDistribution = $this->nth($cDistribution, 4);

		// Agathe a sur la date son panier et celui qu'elle y reporte.
		$this->host($eContract, [$eSubscription], $eDistributionOrigin, $eDistribution);

		$c = $this->cancelNotified([$eDistribution]);

		$eStructureProducer = \structure\StructureLib::getById($this->producer($eContract)['producer']['id']);

		$recipients = array_column($c->first()['mailsNotified'], 0);
		sort($recipients);

		$expected = ['zztest.agathe@example.org', $eStructureProducer['legalEmail']];
		sort($expected);

		$this->assertEquals($expected, $recipients, 'l\'annulation prévenue n\'écrit pas à l\'adhérente et au producteur');

	}

	public function testTheProducerSeesTheCanceledAndTheMovedDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->walletScene('Anatole');

		$eDistributionCanceled = $this->nth($cDistribution, 4);
		$eDistributionMoved = $this->nth($cDistribution, 5);
		$eDistributionLast = $this->nth($cDistribution, 7);

		// La dernière aussi : une date annulée après toutes celles qu'il livre se lit encore.
		$this->assertEquals([\ReloadAction::class, NULL], $this->cancel([$eDistributionCanceled, $eDistributionLast], []), 'témoin : l\'annulation est refusée');

		$movedFrom = $this->getDeliveryDate($eDistributionMoved);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doUpdate', ['id' => $eDistributionMoved['id'], 'deliveryDate' => date('Y-m-d', strtotime($movedFrom.' +2 days'))]), 'témoin : le déplacement est refusé');

		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);

		$action = $this->executePageAction('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'], [], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals([$eDistributionCanceled['id'], $eDistributionLast['id']], array_values($data->cDistributionCanceled->getIds()), 'les dates annulées du producteur ne sont pas celles que le bureau a annulées');
		$this->assertFalse($data->cDistributionHeld->offsetExists($eDistributionCanceled['id']), 'témoin : la date annulée est encore livrée');

		$this->assertEquals($movedFrom, $data->cDistributionHeld->find(fn(Distribution $eDistribution) => $eDistribution->is($eDistributionMoved))->first()['movedFrom'], 'la date déplacée ne porte pas le jour qu\'elle a quitté');

		// Les dates annulées arrivent à part : le calendrier, que la page et les
		// jetons du téléphone parcourent, les range à leur jour parmi les dates livrées.
		$ids = [];

		foreach($data->months as $sheet) {
			foreach($sheet['days'] as $eDistributionDay) {
				if($eDistributionDay->notEmpty()) {
					$ids[] = $eDistributionDay['id'];
				}
			}
		}

		$positions = [];

		foreach([$this->nth($cDistribution, 3), $eDistributionCanceled, $eDistributionMoved, $eDistributionLast] as $eDistributionCheck) {
			$positions[] = array_search($eDistributionCheck['id'], $ids, TRUE);
		}

		$this->assertEquals($positions, array_values(array_filter($positions, fn($position) => $position !== FALSE)), 'témoin : un jour manque au calendrier du producteur');

		$sorted = $positions;
		sort($sorted);

		$this->assertEquals($sorted, $positions, 'la date annulée ne se range pas à son jour parmi celles du producteur');

	}

	public function testTheProducerCancelingHisDeliveryLetsThePostponedBasketFollow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->walletScene('Romane');

		$eDistributionOrigin = $this->nth($cDistribution, 3);
		$eDistribution = $this->nth($cDistribution, 4);
		$eDistributionNext = $this->nth($cDistribution, 5);

		$this->host($eContract, [$eSubscription], $eDistributionOrigin, $eDistribution);

		$due = $this->due($eSubscription);

		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);
		$input = ['id' => $eProducer['producer']['id'], 'producer' => $eProducer['id'], 'distribution' => $eDistribution['id']];

		$action = $this->executePageAction('amap/index:cancelDelivery', $input, 'GET');
		$eDistributionHolder = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eDistributionHolder;

		$this->assertEquals([$this->lineOf($eSubscription, $eDistributionOrigin)['id']], array_values($eDistributionHolder['cSubscriptionDistributionFollowing']->getIds()), 'le panneau du producteur ne dit pas que le panier reporté suit');
		$this->assertFalse($eDistributionHolder['cSubscriptionDistributionDeducted']->offsetExists($this->lineOf($eSubscription, $eDistributionOrigin)['id']), 'le panneau du producteur déduit le panier reporté');

		$this->assertEquals([$eDistributionNext['id']], array_values($eDistributionHolder['cSubscriptionDistributionFollowing']->getColumnCollection('eDistributionNext')->getIds()), 'le panneau du producteur ne dit pas où part le panier reporté');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/index:doCancelDelivery', $input + ['message' => '']), 'l\'annulation de la livraison est refusée');

		$eSubscriptionDistribution = $this->lineOf($eSubscription, $eDistributionOrigin);

		$this->assertEquals([SubscriptionDistribution::ABSENT, $eDistributionNext['id']], [$eSubscriptionDistribution['status'], $eSubscriptionDistribution['postponedTo']['id']], 'le panier reporté sur la livraison annulée par le producteur ne part pas à la distribution suivante');
		$this->assertEquals(round($due - 12.5, 2), $this->due($eSubscription), 'l\'annulation du producteur retire le panier reporté, ou ne retire pas celui de la date');
		$this->assertEquals(2, $this->sheetRow($eContract, $eDistributionNext, $eSubscription)['cSubscriptionDistributionServed']->count(), 'la feuille de la distribution suivante ne sert pas le panier reporté');

	}

	public function testTheProducerWithoutDateStillSeesTheCanceledOnes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->walletScene('Lison');

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancel(iterator_to_array($cDistribution, FALSE), []), 'témoin : l\'annulation est refusée');

		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);

		$action = $this->executePageAction('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'], [], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue($data->cDistributionHeld->empty(), 'témoin : le producteur livre encore une date');
		$this->assertEquals($cDistribution->count(), $data->cDistributionCanceled->count(), 'le producteur sans date ne reçoit pas ses dates annulées');

		$held = new DistributionUi()->getHeld($data->eProducer, $data->eDistributionNext, $data->cDistributionCanceled, $data->months, $data->cDistributionDesignable, $data->cDistributionAdded);

		$this->assertTrue($held !== '', 'la liste du producteur sans date ne se rend pas');

	}

	public function testTheProducerCancelWritesToTheMemberAndTheBureau(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->walletScene('Basile');

		$eDistributionOrigin = $this->nth($cDistribution, 3);
		$eDistribution = $this->nth($cDistribution, 4);

		// Basile a sur la date son panier et celui qu'il y reporte.
		$this->host($eContract, [$eSubscription], $eDistributionOrigin, $eDistribution);

		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);
		$input = ['id' => $eProducer['producer']['id'], 'producer' => $eProducer['id'], 'distribution' => $eDistribution['id']];

		$action = $this->executePageAction('amap/index:cancelDelivery', $input, 'GET');
		$eDistributionHolder = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eDistributionHolder;

		DistributionHolderLib::cancelDelivery($eDistributionHolder, ['message' => '']);

		$this->assertEquals(['zztest.basile@example.org', $this->sceneAmap['legalEmail']], array_column($eDistributionHolder['mailsNotified'], 0), 'l\'annulation du producteur n\'écrit pas à l\'adhérent puis au bureau');

	}

	/**
	 * Résiliée au 6e jeudi, la souscription garde son panier du 5e, que la feuille sert : la date qui
	 * n'a que ce panier ouvre le panneau d'annulation, qui le compte et le chiffre, au bureau comme au
	 * producteur.
	 */
	public function testACanceledSubscriptionStillRunningCountsInTheCancelPanels(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->walletScene('Anne');

		$eDistribution = $this->nth($cDistribution, 4);

		$this->resiliate($eSubscription, $this->nth($cDistribution, 5));

		$eSubscriptionDistribution = $this->lineOf($eSubscription, $eDistribution);

		$this->assertEquals(SubscriptionDistribution::KEPT, $eSubscriptionDistribution['status'], 'témoin : la résiliation retire le panier du 5e jeudi');
		$this->assertTrue($this->sheetRows($eContract, $eDistribution)->offsetExists($eSubscription['id']), 'témoin : la feuille ne sert pas le panier de la souscription résiliée');

		$this->assertEquals(1, $this->calendarDate($eDistribution)['subscriptionsEngaged'], 'le calendrier ne compte pas la souscription résiliée, et sa roue annule la date par la confirmation seule');
		$this->assertEquals(1, $this->datePanelData($eDistribution)->e['subscriptionsEngaged'], 'le panneau de la date ne compte pas la souscription résiliée, et annule la date par la confirmation seule');

		$data = $this->panelData($eDistribution);

		$this->assertEquals(1, $data->e['customers'], 'le panneau d\'annulation ne compte pas l\'adhérent de la souscription résiliée qui a un panier ce jour-là');
		$this->assertEquals([$eSubscriptionDistribution['id']], array_values($data->cSubscriptionDistributionDeducted->getIds()), 'le tableau des déductions ne porte pas le panier de la souscription résiliée');

		$eDistributionHolder = $this->producerPanelData($eContract, $eDistribution);

		$this->assertEquals(1, $eDistributionHolder['customers'], 'témoin : le panneau du producteur ne compte pas l\'adhérent de la souscription résiliée');
		$this->assertEquals([$eSubscriptionDistribution['id']], array_values($eDistributionHolder['cSubscriptionDistributionDeducted']->getIds()), 'le tableau des déductions du producteur ne porte pas le panier de la souscription résiliée');

	}

	/**
	 * Témoin de ce que l'annulation fait déjà pour la souscription résiliée, seule de sa date, vert
	 * avant le lot : le panneau ouvert par son adresse propose de prévenir son adhérente, la déduction
	 * lui retire son panier, et l'e-mail du bureau lui écrit quand il est posté. Ce que le lot change
	 * est le chemin de la roue jusqu'à ce panneau, et ce que le panneau compte.
	 */
	public function testTheCancelAlreadyTreatsACanceledSubscriptionStillRunning(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $cDistribution] = $this->walletScene('Agnes');

		$eDistribution = $this->nth($cDistribution, 4);

		$this->resiliate($eSubscription, $this->nth($cDistribution, 5));

		$this->assertEquals(['zztest.agnes@example.org'], array_values($this->panelData($eDistribution)->e['cCustomerNotified']->getColumn('email')), 'le panneau ouvert par son adresse ne propose pas de prévenir l\'adhérente résiliée');

		$due = $this->due($eSubscription);

		$c = $this->cancelNotified([$eDistribution]);

		$recipients = array_map(fn(array $mail) => $mail[0], $c->first()['mailsNotified']);

		$this->assertTrue(in_array('zztest.agnes@example.org', $recipients, TRUE), 'l\'annulation prévenue n\'écrit pas à l\'adhérente résiliée');
		$this->assertEquals(round($due - 12.5, 2), $this->due($eSubscription), 'la déduction ne retire pas son panier à la souscription résiliée');

	}

	/**
	 * Absent le 5e jeudi d'un contrat en déduction, Bruno n'a plus de panier ce jour-là et ne le paie
	 * pas : les deux panneaux d'annulation ne le comptent pas et ne le portent pas à 0,00 €.
	 */
	public function testAnAbsenceTheDeductContractDoesNotBillIsLeftOutOfTheCancelPanels(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->walletScene('Bruno');

		$eDistribution = $this->nth($cDistribution, 4);

		$this->connect($this->userProducer);

		SubscriptionDistributionLib::absent($this->fullLineOf($eSubscription, $eDistribution), ['postponedTo' => '']);

		$eSubscriptionDistribution = $this->lineOf($eSubscription, $eDistribution);

		$this->assertEquals([SubscriptionDistribution::ABSENT, TRUE], [$eSubscriptionDistribution['status'], $eSubscriptionDistribution['postponedTo']->empty()], 'témoin : l\'absence sans report n\'est pas posée');

		$this->assertEquals(0, $this->calendarDate($eDistribution)['subscriptionsEngaged'], 'le calendrier compte l\'absence que le contrat ne facture pas, et sa roue ouvre le panneau au lieu de la confirmation seule');
		$this->assertEquals(0, $this->datePanelData($eDistribution)->e['subscriptionsEngaged'], 'le panneau de la date compte l\'absence que le contrat ne facture pas, et ouvre le panneau d\'annulation au lieu de la confirmation seule');

		$data = $this->panelData($eDistribution);

		$this->assertEquals([[], 0], [$data->e['contracts'], $data->e['customers']], 'le panneau d\'annulation compte l\'absence que le contrat ne facture pas');
		$this->assertFalse($data->cSubscriptionDistributionDeducted->offsetExists($eSubscriptionDistribution['id']), 'le tableau des déductions porte l\'absence que le contrat ne facture pas');

		$eDistributionHolder = $this->producerPanelData($eContract, $eDistribution);

		$this->assertEquals(0, $eDistributionHolder['customers'], 'témoin : le panneau du producteur compte l\'adhérent absent parmi ceux qu\'il sert');
		$this->assertFalse($eDistributionHolder['cSubscriptionDistributionDeducted']->offsetExists($eSubscriptionDistribution['id']), 'le tableau des déductions du producteur porte l\'absence que le contrat ne facture pas');

		$due = $this->due($eSubscription);

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancel([$eDistribution], []), 'témoin : l\'annulation est refusée');
		$this->assertEquals($due, $this->due($eSubscription), 'témoin : l\'annulation retire quelque chose à l\'absence que le contrat ne facture pas');

	}

	/**
	 * Une sélection d'une seule date ouvre le panneau de la date, qui dit ses permanences retirées ;
	 * deux dates gardent le panneau de la sélection.
	 */
	public function testASelectionOfOneDateOpensThePanelOfTheDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->walletScene('Joseph');

		$eDistribution = $this->nth($cDistribution, 3);

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/distribution:cancelCollection', ['ids' => [$eDistribution['id']]], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'la sélection d\'une date ne s\'ouvre pas');
		$this->assertEquals(':cancel', new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action), 'la sélection d\'une date ouvre le panneau de la sélection');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue($data->e->is($eDistribution), 'le panneau ouvert n\'est pas celui de la date choisie');

		// Le panneau se construit sur ce que la sélection a préparé, comme par l'adresse de la date.
		$this->assertEquals(\Panel::class, get_class(new DistributionUi()->cancel($data->e, $data->cSubscriptionDistributionDeducted, $data->amountDeducted, $data->cSubscriptionDistributionFollowing)), 'le panneau de la date ne se construit pas depuis la sélection');

		$action = $this->executePageAction('amap/distribution:cancelCollection', ['ids' => [$eDistribution['id'], $this->nth($cDistribution, 4)['id']]], 'GET');

		$this->assertEquals(NULL, new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action), 'témoin : deux dates n\'ouvrent plus le panneau de la sélection');

	}

	public function testAPostedPostponeIsIgnored(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->walletScene('Jade');

		$eDistribution = $this->nth($cDistribution, 3);

		$due = $this->due($eSubscription);

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancel([$eDistribution], ['mode' => 'postpone', 'postponedTo' => $this->nth($cDistribution, 4)['id']]), 'l\'annulation est refusée');

		$this->assertEquals(Distribution::CANCELED, DistributionLib::getById($eDistribution['id'])['status'], 'la date n\'est pas annulée');
		$this->assertTrue($this->lineOf($eSubscription, $eDistribution)['postponedTo']->empty(), 'le panier part à la date postée');
		$this->assertEquals(round($due - 12.5, 2), $this->due($eSubscription), 'le panier n\'est pas déduit');

		$this->assertEquals(
			[DistributionHolder::ACTIVE],
			DistributionHolder::model()
				->select(['status'])
				->whereProducer($eContract['producer'])
				->whereDistribution($eDistribution)
				->getColumn('status'),
			'la livraison du producteur est reportée'
		);

	}

	/** La résiliation de la souscription au jour de `$eDistributionLast`, relue comme la page la lit. */
	private function resiliate(Subscription $eSubscription, Distribution $eDistributionLast): void {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		SubscriptionLib::cancel($eSubscriptionRead, [
			'endAt' => $this->getDeliveryDate($eDistributionLast),
			'canceledReason' => 'zzTest déménagement'
		]);

	}

	/** La date telle que le calendrier du bureau la prépare. */
	private function calendarDate(Distribution $eDistribution): Distribution {

		$this->connect(self::USER);

		$action = $this->executePageAction('ferme/'.$this->sceneAmap['id'].'/distributions', [], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return $data->cDistribution->find(fn(Distribution $eDistributionRead) => $eDistributionRead->is($eDistribution))->first();

	}

	/** Ce que le panneau de la date prépare, dont le choix de « Annuler ». */
	private function datePanelData(Distribution $eDistribution): \stdClass {

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/distribution:update', ['id' => $eDistribution['id']], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Ce que le panneau d'annulation du producteur lit, par sa page. */
	private function producerPanelData(Contract $eContract, Distribution $eDistribution): DistributionHolder {

		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);

		$action = $this->executePageAction('amap/index:cancelDelivery', ['id' => $eProducer['producer']['id'], 'producer' => $eProducer['id'], 'distribution' => $eDistribution['id']], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eDistributionHolder;

	}

	/** Les rangs de la feuille du producteur ce jour-là, par souscription. */
	private function sheetRows(Contract $eContract, Distribution $eDistribution): \Collection {

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);
		$eProducer = $this->producer($eContract);

		SheetLib::fillProducer($eDistributionRead, $eProducer);

		return $eProducer['cSubscription'];

	}

	/** Une saison réglée par la cagnotte en déduction, et une souscription signée. */
	private function walletScene(string $firstName): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 8, privatePrice: 12.5);

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : le décor
		// veut un état du contrat, pas le formulaire des réglages, comme `DistributionCancelDeductedTest`.
		$eContract['paymentMode'] = Contract::WALLET;
		$eContract['paymentDates'] = array_map(fn(int $days) => $this->day($days), [10, 40]);
		ContractLib::update($eContract, ['paymentMode', 'paymentDates']);

		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$eCustomer = $this->customer($eStructureAmap, $firstName, email: 'zztest.'.strtolower($firstName).'@example.org');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->sceneAmap = $eStructureAmap;
		$this->sceneProduct = $eProduct;
		$this->scenePoint = $ePoint;

		return [ContractLib::getById($eContract['id'], Contract::getSelection()), $eSubscription, $cDistribution];

	}

	private \product\Product $sceneProduct;
	private \shop\Point $scenePoint;

	/**
	 * Le panier de chaque souscription à la date `$eDistribution` reporté sur `$eDistributionHost` par
	 * l'absence de son adhérent, sur un contrat qui reporte les absences.
	 */
	private function host(Contract $eContract, array $subscriptions, Distribution $eDistribution, Distribution $eDistributionHost): void {

		$this->tune($eContract, ['absence' => Contract::POSTPONE]);

		$this->connect($this->userProducer);

		foreach($subscriptions as $eSubscription) {
			SubscriptionDistributionLib::absent($this->fullLineOf($eSubscription, $eDistribution), ['postponedTo' => (string)$eDistributionHost['id']]);
		}

		foreach($subscriptions as $eSubscription) {
			$this->assertTrue($this->lineOf($eSubscription, $eDistribution)['postponedTo']->is($eDistributionHost), 'témoin : l\'absence n\'est pas reportée sur la date');
		}

	}

	private function cancel(array $distributions, array $post): array {

		$this->connect(self::USER);

		return $this->executePage('amap/distribution:doCancelCollection', ['ids' => array_map(fn(Distribution $eDistribution) => $eDistribution['id'], $distributions)] + $post);

	}

	/** L'annulation prévenue par le Lib, dans l'ordre de la page : les dates portent ce qui a été remis à `SendLib`. */
	private function cancelNotified(array $distributions): \Collection {

		$this->connect(self::USER);

		$c = DistributionLib::getByIds(array_map(fn(Distribution $eDistribution) => $eDistribution['id'], $distributions));

		DistributionLib::prepareCancelCollection($c);

		DistributionLib::cancelCollection($c, TRUE);

		return $c;

	}

	/** Ce que le panneau d'annulation du bureau lit, par sa page. */
	private function panelData(Distribution $eDistribution): \stdClass {

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/distribution:cancel', ['id' => $eDistribution['id']], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('le panneau ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function lineOf(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return SubscriptionDistribution::model()
			->select(['id', 'status', 'postponedTo'])
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

	}

	/** La ligne avec tout ce que la pose d'une absence lit. */
	private function fullLineOf(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

	}

	/** Le rang de la souscription sur la feuille du producteur. */
	private function sheetRow(Contract $eContract, Distribution $eDistribution, Subscription $eSubscription): Subscription {

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);
		$eProducer = $this->producer($eContract);

		SheetLib::fillProducer($eDistributionRead, $eProducer);

		return $eProducer['cSubscription'][$eSubscription['id']];

	}

	/** Ce que la souscription doit sur les dates encore au contrat, comme la cagnotte le lui débite. */
	private function due(Subscription $eSubscription): float {

		$cSubscription = Subscription::model()
			->select(['id', 'unitPrice', 'number', 'paymentMode', 'invoicing', 'contract' => ['profile', 'absence', 'paymentMode', 'invoicing']])
			->whereId($eSubscription['id'])
			->getCollection(index: 'id');

		SubscriptionDistributionLib::fillAmountsBySubscriptions($cSubscription);

		return round($cSubscription[$eSubscription['id']]['amount'], 2);

	}

}
?>
