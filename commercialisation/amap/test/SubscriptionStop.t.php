<?php
namespace amap;

/**
 * L'arrêt que l'adhérent titulaire demande lui-même sur sa souscription signée, par la roue de sa
 * fiche, et la réponse du producteur (arbitrage sur G10-11, piste B).
 *
 * Ce qui s'y prouve :
 * 1. la roue du titulaire offre l'arrêt, le panneau propose les distributions à venir, la première
 *    choisie, et compte ce que la date choisie retire à la saison, depuis le montant que la fiche
 *    affiche ;
 * 2. la demande part de la date choisie, la fiche porte son retrait, la roue ne l'offre plus, l'état
 *    lit l'arrêt en attente, et le titulaire la retire ;
 * 3. une date passée ou d'une autre souscription est refusée par `build()`, sans rien écrire ;
 * 4. ni le bureau, ni le producteur, ni le second adhérent ne demandent ni ne retirent l'arrêt ;
 * 5. « À traiter » du producteur porte l'arrêt au nom de l'adhérent, avec ses deux gestes ;
 * 6. accepter résilie la souscription la veille de la date choisie, et les dates d'avant restent ;
 *    une date choisie qui se ferme avant l'accord fait partir l'arrêt de la première encore ouverte
 *    après elle, jamais d'une date antérieure : la fiche et la carte du producteur partent de la date
 *    que l'accord applique ; après l'accord, la souscription est résiliée et la fiche de l'adhérent
 *    comme celle du producteur se rendent ;
 * 7. refuser laisse la souscription courir, écrit à l'adhérent avec le mot du producteur, ne laisse
 *    rien à décider au bureau, et le titulaire peut redemander : l'état ne lit plus l'arrêt en
 *    attente et sa fiche ne porte plus la demande ;
 * 8. une commande par date s'arrête par la même roue, qui ne lui offre aucun changement de formule,
 *    et son panneau dit la saison d'avant et d'après comme sa fiche la compte ;
 * 9. un contrat archivé ne laisse plus demander l'arrêt, et le producteur que le bureau a retiré de
 *    l'AMAP accepte encore celui qui l'attendait ;
 * 10. un arrêt qui n'a plus aucune distribution à retirer reste sans effet (arbitrage du
 *    13/10) : la date choisie annulée sans date ouverte après elle, ou la demande restée sans réponse
 *    après la dernière distribution. La fiche le range parmi les arrêts sans effet, le titulaire la retire et le producteur n'a aucun
 *    geste, « À traiter » ne le porte plus, l'accord et le refus postés à la main sont refusés, la
 *    souscription reste signée, garde ses dates et reste source de renouvellement, et une nouvelle
 *    demande le retire en prenant sa place ;
 * 11. un arrêt accepté n'est pas un changement de formule signé : ni le recalcul des échéances ni le
 *    retrait d'un adhérent ne le lisent comme tel ;
 * 12. les listes jugent tous les arrêts en attente à la fois : l'état des souscriptions d'un contrat
 *    et le compteur du producteur coûtent le même nombre de requêtes pour un arrêt que pour huit,
 *    ouverts ou sans effet, sous un plafond ;
 * 13. les listes jugent un arrêt comme sa fiche quand un autre contrat du producteur fait naître
 *    les ventes plus tôt : l'arrêt glisse puis reste sans effet au délai du voisin ;
 * 14. une date où tous les adhérents du producteur sont absents n'a pas de terme de vente commun :
 *    les listes des arrêts et le panneau du retrait du producteur la jugent au délai du contrat de
 *    chaque souscription, sur la ligne de celle-ci.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de 20 semaines à 12,50 € le panier réglée par la
 * cagnotte, la souscription d'Agathe, reliée au compte salarié du décor.
 *
 * Lancement : dev/test package=amap file=SubscriptionStop
 */
class SubscriptionStopTest extends SubscriptionFixtureTest {

	private array $devSendOnly = [];

	public function setUp(): void {

		parent::setUp();

		// Aucun courriel réel : la demande, l'accord et le refus passent par `SendLib`, et une adresse
		// du décor peut figurer dans la liste du poste.
		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testTheGearOpensTheStopPanel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->stopScene();

		$this->connect($this->userEmployee);

		$header = $this->memberPageHeader($eSubscription);

		$this->assertTrue(str_contains($header, SubscriptionRequestUi::urlStop($eSubscription)), 'la roue du titulaire n\'offre pas l\'arrêt');
		$this->assertFalse(str_contains($header, 'doLeaveShare'), 'le titulaire quitte un partage qu\'il tient');

		$eSubscriptionRequest = $this->panelRequest($eSubscription);
		$cDistributionOpen = $eSubscriptionRequest['cDistributionOpen'];

		if($this->assertDecorPresent($cDistributionOpen->count() > 5, 'plus de cinq distributions encore ouvertes') === FALSE) {
			return;
		}

		$panel = new SubscriptionRequestUi()->stop($eSubscriptionRequest)->body;

		$this->assertEquals($cDistributionOpen->count(), substr_count($panel, '<option value="'), 'le panneau ne propose pas chaque distribution ouverte, ou en propose d\'autres');
		$this->assertTrue(str_contains($panel, '<option value="'.$cDistributionOpen->first()['id'].'" selected'), 'la première distribution ouverte n\'est pas celle que le panneau propose');
		$this->assertTrue(str_contains($panel, 'name="type" type="hidden" value="'.SubscriptionRequest::STOP.'"'), 'le panneau ne poste pas un arrêt');
		$this->assertEquals($cDistributionOpen->count(), $eSubscriptionRequest['basketsAfter'], 'la première date ne retire pas tous les paniers à venir');

		// La date choisie voyage par l'adresse, et le panneau redit ses chiffres pour elle.
		$eDistributionChosen = $this->nth($cDistributionOpen, 4);

		$eSubscriptionRequestChosen = $this->panelRequest($eSubscription, $eDistributionChosen['id']);
		$panelChosen = new SubscriptionRequestUi()->stop($eSubscriptionRequestChosen)->body;

		$this->assertTrue(str_contains($panelChosen, '<option value="'.$eDistributionChosen['id'].'" selected'), 'le panneau ne garde pas la date choisie');
		$this->assertEquals($cDistributionOpen->count() - 4, $eSubscriptionRequestChosen['basketsAfter'], 'la date choisie ne retire pas les seuls paniers qui la suivent');
		$this->assertEquals(
			$eSubscriptionRequest['amountSeasonCanceled'] + 4 * 12.5,
			$eSubscriptionRequestChosen['amountSeasonCanceled'],
			'quatre distributions de plus ne laissent pas quatre paniers de plus à la saison'
		);

		// La saison d'avant est celle que la fiche affiche.
		$amountRecord = $this->viewData('amap/'.$this->amap.'/souscriptions/'.$eSubscription['id'], ['id' => $this->amap, 'subscription' => $eSubscription['id']])->eSubscription['amount'];

		$this->assertTrue($amountRecord > 0, 'témoin : la souscription du décor ne vaut rien');
		$this->assertEquals($amountRecord, $eSubscriptionRequestChosen['amountSeasonCurrent'], 'le panneau d\'un panier de saison ne part pas du montant que sa fiche affiche');

		// Un identifiant sorti de la liste retombe sur la première date ouverte.
		$this->assertEquals($cDistributionOpen->first()['id'], $this->panelRequest($eSubscription, 0)['eDistributionFirst']['id'], 'une date inconnue ne retombe pas sur la première ouverte');

	}

	public function testTheHolderStopsAtTheChosenDateThenWithdraws(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->stopScene();

		$this->connect($this->userEmployee);

		$eDistributionChosen = $this->nth($this->panelRequest($eSubscription)['cDistributionOpen'], 4);

		$action = $this->executePageAction('amap/subscriptionRequest:doCreate', $this->input($eSubscription, $eDistributionChosen));

		$this->assertEquals(\RedirectAction::class, get_class($action), 'la demande d\'arrêt du titulaire est refusée');

		$eSubscriptionRequest = SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

		$this->assertEquals(
			[SubscriptionRequest::STOP, $eDistributionChosen['id'], TRUE, $this->userEmployee],
			[$eSubscriptionRequest['type'], $eSubscriptionRequest['distribution']['id'], $eSubscriptionRequest['product']->empty(), $eSubscriptionRequest['createdBy']['id']],
			'l\'arrêt ne part pas de la date choisie, porte une formule ou n\'est pas celui du titulaire'
		);
		$this->assertEquals(Subscription::SIGNED, $this->read($eSubscription)['status'], 'la souscription est résiliée sans la réponse du producteur');

		$this->assertTrue(str_contains($this->memberRequest($eSubscription), 'subscriptionRequest:doWithdraw'), 'le titulaire ne retire pas sa demande d\'arrêt');
		$this->assertFalse(str_contains($this->memberPageHeader($eSubscription), SubscriptionRequestUi::urlStop($eSubscription)), 'la roue offre un second arrêt');

		$this->assertEquals(SubscriptionRequest::STOP, $this->waiting($eSubscription), 'l\'état ne lit pas l\'arrêt demandé');

		$this->assertEquals([\NotExpectedAction::class, 'acceptCreate'], $this->executePage('amap/subscriptionRequest:doCreate', $this->input($eSubscription, $eDistributionChosen)), 'un second arrêt s\'ajoute à celui qui attend');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doWithdraw', ['id' => $eSubscriptionRequest['id']]), 'le titulaire ne retire pas son arrêt');

		$this->assertEquals(SubscriptionRequest::WITHDRAWN, SubscriptionRequestLib::getById($eSubscriptionRequest['id'])['status'], 'l\'arrêt retiré attend encore');
		$this->assertTrue(str_contains($this->memberPageHeader($eSubscription), SubscriptionRequestUi::urlStop($eSubscription)), 'la roue n\'offre plus l\'arrêt après le retrait');
		$this->assertEquals(NULL, $this->waiting($eSubscription), 'l\'état lit encore un arrêt retiré');

	}

	public function testADateOutOfTheListIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $cDistribution] = $this->stopScene();

		$this->connect($this->userEmployee);

		// La première distribution de la saison est passée au jour du décor.
		$eDistributionPast = $cDistribution->first();

		$this->assertFalse($this->panelRequest($eSubscription)['cDistributionOpen']->offsetExists($eDistributionPast['id']), 'témoin : la première distribution de la saison est encore ouverte');

		$this->assertEquals([\FailAction::class, 'SubscriptionRequest::distribution.open'], $this->executePage('amap/subscriptionRequest:doCreate', $this->input($eSubscription, $eDistributionPast)), 'l\'arrêt part d\'une distribution passée');
		$this->assertEquals([\FailAction::class, 'SubscriptionRequest::distribution.check'], $this->executePage('amap/subscriptionRequest:doCreate', ['subscription' => $eSubscription['id'], 'type' => SubscriptionRequest::STOP, 'distribution' => '']), 'l\'arrêt part sans date');

		$this->assertTrue(SubscriptionRequestLib::getWaitingBySubscription($eSubscription)->empty(), 'un arrêt refusé s\'est écrit');

	}

	public function testOnlyTheHolderStops(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->stopScene();

		// Le bureau de l'AMAP, aussi désigné second adhérent : il lit la souscription par deux chemins,
		// et aucun ne lui ouvre l'arrêt.
		$eSubscription['customerSecond'] = $this->customer($this->getStructure($this->amap), 'Bruno', $this->getUser(self::USER));
		SubscriptionLib::update($eSubscription, ['customerSecond']);

		$this->connect($this->userEmployee);

		$eDistributionChosen = $this->nth($this->panelRequest($eSubscription)['cDistributionOpen'], 2);
		$input = $this->input($eSubscription, $eDistributionChosen);

		foreach([self::USER => 'le bureau et second adhérent', $this->userProducer => 'le producteur'] as $user => $who) {

			$this->connect($user);

			$this->assertEquals([\NotAllowedAction::class, 'canCreate'], $this->executePage('amap/subscriptionRequest:doCreate', $input), $who.' demande l\'arrêt');

		}

		$this->connect(self::USER);

		$header = $this->memberPageHeader($eSubscription);

		$this->assertFalse(str_contains($header, SubscriptionRequestUi::urlStop($eSubscription)), 'la roue du second adhérent offre l\'arrêt');
		$this->assertTrue(str_contains($header, 'doLeaveShare'), 'la roue du second adhérent ne lui offre pas de quitter le partage');

		$this->connect($this->userEmployee);
		$this->executePage('amap/subscriptionRequest:doCreate', $input);

		$eSubscriptionRequest = SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

		foreach([self::USER => 'le bureau et second adhérent', $this->userProducer => 'le producteur'] as $user => $who) {

			$this->connect($user);

			$this->assertEquals([\NotAllowedAction::class, 'canWrite'], $this->executePage('amap/subscriptionRequest:doWithdraw', ['id' => $eSubscriptionRequest['id']]), $who.' retire l\'arrêt du titulaire');

		}

		$this->connect(self::USER);

		$card = $this->memberRequest($eSubscription);

		$this->assertEquals($eSubscriptionRequest['id'], $this->memberStop($eSubscription)['eSubscriptionRequestWaiting']['id'], 'la fiche du second adhérent ne porte pas l\'arrêt demandé');
		$this->assertFalse(str_contains($card, 'subscriptionRequest:doWithdraw'), 'le second adhérent retire l\'arrêt du titulaire');

	}

	public function testTheProducerReadsTheStop(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->stopScene();

		$eSubscriptionRequest = $this->requested($eSubscription, 4);

		$cSubscriptionRequest = SubscriptionRequestLib::getWaitingByProducer($this->producer($eContract));

		$this->assertEquals([$eSubscriptionRequest['id']], $cSubscriptionRequest->getIds(), '« À traiter » ne porte pas l\'arrêt');

		$this->connect($this->userProducer);

		$html = new SubscriptionRequestUi()->getProducer($cSubscriptionRequest);
		$eSubscriptionRequestPrepared = $cSubscriptionRequest->first();

		$this->assertTrue(str_contains($html, 'subscriptionRequest:doAccept') and str_contains($html, SubscriptionRequestUi::urlRefuse($eSubscriptionRequestPrepared, 'subscription')), 'la carte ne porte pas les deux gestes');
		$this->assertEquals($eSubscriptionRequest['distribution']['id'], $eSubscriptionRequestPrepared['eDistributionFirst']['id'], 'la carte ne compte pas depuis la date que l\'adhérent a choisie');
		$this->assertTrue($eSubscriptionRequestPrepared['amountDeducted'] > 0, 'la carte ne dit pas ce que l\'arrêt retire');
		$this->assertEquals(
			round($eSubscriptionRequestPrepared['amountDeducted'] + $eSubscriptionRequestPrepared['amountSeasonCanceled'], 2),
			$eSubscriptionRequestPrepared['amountSeasonCurrent'],
			'la carte ne part pas de la saison que l\'arrêt entame'
		);

		$mail = implode('', MailUi::getSubscriptionRequestStopMail(SubscriptionRequestLib::getForMail($eSubscriptionRequestPrepared)));

		$this->assertTrue(str_contains($mail, SubscriptionRequestUi::getDistributionDate($eSubscriptionRequest['distribution'])), 'le courriel au producteur ne dit pas la date choisie');

		$this->connect(self::USER);

		$this->assertFalse(str_contains(new SubscriptionRequestUi()->getProducer(SubscriptionRequestLib::getWaitingByProducer($this->producer($eContract))), 'subscriptionRequest:doAccept'), 'le bureau lit les gestes du producteur');

	}

	public function testAcceptingEndsTheSubscriptionBeforeTheChosenDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->stopScene();

		$eSubscriptionRequest = $this->requested($eSubscription, 4);
		$dateChosen = $eSubscriptionRequest['distribution']['shopDate']['deliveryDate'];

		$datesBefore = $this->dates($eSubscription);

		$this->connect($this->userProducer);

		$action = $this->executePageAction('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]);

		$this->assertEquals(\ReloadAction::class, get_class($action), 'l\'accord du producteur est refusé');
		$this->assertEquals('SubscriptionRequest::stopAccepted', new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action), 'l\'accord ne se dit pas comme un arrêt');

		$eSubscriptionRead = $this->read($eSubscription);

		$this->assertEquals(
			[Subscription::CANCELED, new \DateTimeImmutable($dateChosen)->modify('-1 day')->format('Y-m-d')],
			[$eSubscriptionRead['status'], $eSubscriptionRead['endAt']],
			'la souscription n\'est pas résiliée la veille de la date choisie'
		);
		$this->assertEquals(
			array_values(array_filter($datesBefore, fn(string $date) => $date < $dateChosen)),
			$this->dates($eSubscription),
			'la souscription ne garde pas les seules dates d\'avant celle que l\'adhérent a choisie'
		);

		$eSubscriptionRequestRead = SubscriptionRequestLib::getById($eSubscriptionRequest['id'], SubscriptionRequest::getSelection());

		$this->assertEquals(SubscriptionRequest::ACCEPTED, $eSubscriptionRequestRead['status'], 'l\'arrêt n\'est pas accepté');

		$mail = implode('', MailUi::getSubscriptionRequestStopAcceptedMail(SubscriptionRequestLib::getForMail($eSubscriptionRequestRead)));

		$this->assertTrue(str_contains($mail, SubscriptionRequestUi::getDistributionDate($eSubscriptionRequestRead['distribution'])), 'le courriel à l\'adhérent ne dit pas la date');
		$this->assertFalse(str_contains($mail, '€'), 'le courriel à l\'adhérent dit de l\'argent');

	}

	public function testAChosenDateThatClosedSlidesToTheFirstOpen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->stopScene();

		$eSubscriptionRequest = $this->requested($eSubscription, 1);
		$dateChosen = $eSubscriptionRequest['distribution']['shopDate']['deliveryDate'];

		// Trois semaines plus tard, la date choisie est passée sans réponse du producteur.
		$this->setClock(new \DateTimeImmutable($dateChosen)->modify('+21 days')->format('Y-m-d').' 08:00:00');

		$this->connect($this->userEmployee);

		$eDistributionFirst = $this->panelRequest($eSubscription)['eDistributionFirst'];
		$dateFirst = $eDistributionFirst['shopDate']['deliveryDate'];

		$this->assertTrue($dateFirst > $dateChosen, 'témoin : la date choisie est encore ouverte trois semaines après');
		$this->assertEquals($eDistributionFirst['id'], $this->memberStop($eSubscription)['eSubscriptionRequestWaiting']['eDistributionFirst']['id'], 'la fiche part encore d\'une date d\'arrêt qui est passée');

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'l\'accord d\'un arrêt dont la date est passée est refusé');

		$eSubscriptionRead = $this->read($eSubscription);

		$this->assertEquals(
			[Subscription::CANCELED, new \DateTimeImmutable($dateFirst)->modify('-1 day')->format('Y-m-d')],
			[$eSubscriptionRead['status'], $eSubscriptionRead['endAt']],
			'l\'arrêt dont la date est passée ne part pas de la première distribution encore ouverte'
		);
		$this->assertEquals($eDistributionFirst['id'], SubscriptionRequestLib::getById($eSubscriptionRequest['id'])['distribution']['id'], 'la demande acceptée ne porte pas la date d\'où l\'arrêt est parti');

	}

	public function testAChosenDateTheBureauCanceledNeverSlidesBack(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->stopScene();

		$cDistributionOpen = $this->panelRequest($eSubscription)['cDistributionOpen'];

		if($this->assertDecorPresent($cDistributionOpen->count() > 7, 'plus de sept distributions encore ouvertes') === FALSE) {
			return;
		}

		$eDistributionAfter = $this->nth($cDistributionOpen, 6);
		$dateAfter = $eDistributionAfter['shopDate']['deliveryDate'];

		$eSubscriptionRequest = $this->requested($eSubscription, 5);

		// Le bureau annule la date choisie : cinq distributions ouvertes la précèdent encore.
		$this->cancelDistribution($eSubscriptionRequest['distribution']);

		$this->connect($this->userEmployee);

		$this->assertEquals($eDistributionAfter['id'], $this->memberStop($eSubscription)['eSubscriptionRequestWaiting']['eDistributionFirst']['id'], 'la fiche ne part pas de la première distribution ouverte après la date annulée');

		$this->connect($this->userProducer);

		$cSubscriptionRequest = SubscriptionRequestLib::getWaitingByProducer($this->producer($eContract));

		$this->assertEquals($eDistributionAfter['id'], $cSubscriptionRequest->first()['eDistributionFirst']['id'], 'la carte du producteur ne compte pas depuis la distribution qui suit la date annulée');

		$datesBefore = $this->dates($eSubscription);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'l\'accord d\'un arrêt dont la date est annulée est refusé');

		$eSubscriptionRead = $this->read($eSubscription);

		$this->assertEquals(
			[Subscription::CANCELED, new \DateTimeImmutable($dateAfter)->modify('-1 day')->format('Y-m-d')],
			[$eSubscriptionRead['status'], $eSubscriptionRead['endAt']],
			'l\'arrêt ne résilie pas la veille de la date que la fiche a dite'
		);
		$this->assertEquals(
			array_values(array_filter($datesBefore, fn(string $date) => $date < $dateAfter)),
			$this->dates($eSubscription),
			'l\'arrêt retire des paniers d\'avant la date choisie, ou en garde après'
		);
		$this->assertEquals($eDistributionAfter['id'], SubscriptionRequestLib::getById($eSubscriptionRequest['id'])['distribution']['id'], 'la demande acceptée ne porte pas la date d\'où l\'arrêt est parti');

	}

	public function testAStopWhoseDateWasCanceledWithNoLaterOneStaysIdle(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->stopScene();

		$cDistributionOpen = $this->panelRequest($eSubscription)['cDistributionOpen'];

		if($this->assertDecorPresent($cDistributionOpen->count() > 3, 'plus de trois distributions encore ouvertes') === FALSE) {
			return;
		}

		$eSubscriptionRequest = $this->requested($eSubscription, $cDistributionOpen->count() - 1);

		// Le bureau annule la dernière date du contrat, celle que l'adhérent avait choisie.
		$this->cancelDistribution($eSubscriptionRequest['distribution']);

		$this->assertStopIdle($eContract, $eSubscription, $eSubscriptionRequest);

		// Des distributions restent ouvertes avant la date annulée : le titulaire demande un nouvel arrêt,
		// qui retire l'ancien en prenant sa place.
		$this->connect($this->userEmployee);

		$this->assertTrue(str_contains($this->memberPageHeader($eSubscription), SubscriptionRequestUi::urlStop($eSubscription)), 'la roue n\'offre plus l\'arrêt quand le précédent est sans effet');

		$eDistributionEarlier = $this->nth($this->panelRequest($eSubscription)['cDistributionOpen'], 2);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', $this->input($eSubscription, $eDistributionEarlier)), 'un arrêt sans effet empêche d\'en demander un autre');

		$eSubscriptionRequestNew = SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

		$this->assertEquals(SubscriptionRequest::WITHDRAWN, SubscriptionRequestLib::getById($eSubscriptionRequest['id'])['status'], 'l\'arrêt sans effet n\'est pas retiré par celui qui prend sa place');
		$this->assertEquals(
			[TRUE, $eDistributionEarlier['id']],
			[$eSubscriptionRequestNew->is($eSubscriptionRequest) === FALSE, $eSubscriptionRequestNew['distribution']['id']],
			'le nouvel arrêt ne s\'est pas écrit à sa date'
		);
		$this->assertEquals([$eSubscriptionRequestNew['id']], SubscriptionRequestLib::getWaitingByProducer($this->producer($eContract))->getIds(), '« À traiter » ne porte pas le nouvel arrêt');

	}

	public function testAStopLeftUnansweredAfterTheLastDistributionStaysIdle(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->stopScene();

		$cDistributionOpen = $this->panelRequest($eSubscription)['cDistributionOpen'];

		$eSubscriptionRequest = $this->requested($eSubscription, $cDistributionOpen->count() - 4);

		// Le producteur n'a pas répondu, et la saison s'est achevée.
		$this->setClock(new \DateTimeImmutable($eContract['endAt'])->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$this->assertTrue($this->panelRequest($eSubscription)['cDistributionOpen']->empty(), 'témoin : une distribution est encore ouverte après la fin du contrat');

		$this->assertStopIdle($eContract, $eSubscription, $eSubscriptionRequest);

		$this->connect($this->userEmployee);

		$this->assertFalse(str_contains($this->memberPageHeader($eSubscription), SubscriptionRequestUi::urlStop($eSubscription)), 'la roue offre un arrêt qui n\'aurait rien à retirer');

		// La liste des contrats du producteur compte la souscription parmi celles à reconduire.
		$this->connect($this->userProducer);

		$producerId = $eContract['producer']['id'];

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$data = $this->viewData('ferme/'.$this->structureFirst.'/amap/'.$producerId.'/contrats', ['id' => $this->structureFirst, 'amap' => $producerId]);

		$this->assertEquals(
			[TRUE, 1],
			[$data->cContractFinished[$eContract['id']]['renewable'], $data->cContractFinished[$eContract['id']]['subscriptionsRenewable']],
			'la saison achevée ne compte pas à reconduire la souscription dont l\'arrêt est sans effet'
		);

		// Le titulaire retire la demande restée posée : sa fiche ne la dit plus.
		$this->connect($this->userEmployee);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doWithdraw', ['id' => $eSubscriptionRequest['id']]), 'le titulaire ne retire pas son arrêt sans effet');
		$this->assertEquals(SubscriptionRequest::WITHDRAWN, SubscriptionRequestLib::getById($eSubscriptionRequest['id'])['status'], 'l\'arrêt sans effet retiré reste en attente');
		$this->assertTrue($this->memberStop($eSubscription)['eSubscriptionRequestStopIdle']->empty(), 'la fiche dit encore un arrêt que le titulaire a retiré');
		$this->assertEquals(Subscription::SIGNED, $this->read($eSubscription)['status'], 'retirer un arrêt sans effet touche à la souscription');

	}

	public function testAnAcceptedStopIsSaidOnBothRecords(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->stopScene();

		$eSubscriptionRequest = $this->requested($eSubscription, 4);

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'témoin : l\'accord du producteur est refusé');

		$eSubscriptionRead = $this->read($eSubscription);

		$this->assertEquals(Subscription::CANCELED, $eSubscriptionRead['status'], 'l\'arrêt accepté ne résilie pas la souscription');

		$this->assertTrue(SubscriptionRequestLib::getReplacedBySubscription($eSubscriptionRead)->empty(), 'un arrêt accepté se lit comme un changement de formule signé');

		$records = [];

		$records['du producteur'] = $this->producerPage($eSubscriptionRead);

		$this->connect($this->userEmployee);

		$records['de l\'adhérent'] = $this->memberPage($eSubscriptionRead);

		foreach($records as $who => $record) {

			$this->assertTrue($record !== '', 'la fiche '.$who.' d\'une souscription arrêtée ne se rend pas');

		}

		$this->assertFalse(str_contains($this->memberPageHeader($eSubscription), SubscriptionRequestUi::urlStop($eSubscription)), 'la roue offre d\'arrêter une souscription résiliée');

	}

	public function testAnArchivedContractStopsNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->stopScene();

		$this->connect($this->userEmployee);

		$input = $this->input($eSubscription, $this->nth($this->panelRequest($eSubscription)['cDistributionOpen'], 2));

		$this->tune($eContract, ['status' => Contract::ARCHIVED]);

		$this->assertTrue($this->panelRequest($eSubscription)['cDistributionOpen']->notEmpty(), 'témoin : le contrat archivé n\'a plus de distribution ouverte');
		$this->assertEquals([\NotExpectedAction::class, 'acceptCreate'], $this->executePage('amap/subscriptionRequest:doCreate', $input), 'l\'arrêt se demande sur un contrat archivé');
		$this->assertTrue(SubscriptionRequestLib::getWaitingBySubscription($eSubscription)->empty(), 'un arrêt refusé s\'est écrit');
		$this->assertFalse(str_contains($this->memberPageHeader($eSubscription), SubscriptionRequestUi::urlStop($eSubscription)), 'la roue offre l\'arrêt sur un contrat archivé');

	}

	public function testARetiredProducerStillAcceptsTheStop(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->stopScene();

		$eSubscriptionRequest = $this->requested($eSubscription, 4);

		// Le bureau retire le producteur de l'AMAP en gardant la souscription, qu'il livre jusqu'à sa fin.
		$this->connect(self::USER);

		$action = $this->executePageAction('amap/producer:doArchive', ['id' => $eContract['producer']['id'], 'origin' => 'producer', 'leave' => [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]]);

		$this->assertEquals(\RedirectAction::class, $action === NULL ? NULL : get_class($action), 'témoin : le retrait du producteur est refusé');
		$this->assertEquals(Producer::ARCHIVED, ProducerLib::getById($eContract['producer']['id'])['status'], 'témoin : le producteur est encore rattaché');
		$this->assertEquals(SubscriptionRequest::WAITING, SubscriptionRequestLib::getById($eSubscriptionRequest['id'])['status'], 'témoin : le retrait du producteur a répondu à l\'arrêt');

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'le producteur retiré n\'accepte plus l\'arrêt qui l\'attendait');
		$this->assertEquals(Subscription::CANCELED, $this->read($eSubscription)['status'], 'l\'arrêt accepté par le producteur retiré ne résilie pas');

	}

	/**
	 * Le refus d'une page restée ouverte sur un arrêt accepté depuis. L'accord a résilié la souscription et
	 * retiré ses dates d'après la borne : préparé de nouveau, l'arrêt ne retire plus rien, et l'alerte
	 * doit dire la réponse déjà donnée, et non un arrêt sans effet.
	 */
	public function testRefusingAnAcceptedStopSaysItWasAnswered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->stopScene();

		$eSubscriptionRequest = $this->requested($eSubscription, 4);

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'témoin : l\'accord du producteur est refusé');

		$this->assertEquals([\FailAction::class, 'SubscriptionRequest::answered'], $this->executePage('amap/subscriptionRequest:doRefuse', ['id' => $eSubscriptionRequest['id'], 'refusedReason' => 'Parlons-en samedi']), 'le refus d\'un arrêt accepté ne dit pas la réponse déjà donnée');
		$this->assertEquals(
			[SubscriptionRequest::ACCEPTED, NULL],
			array_values(SubscriptionRequestLib::getById($eSubscriptionRequest['id'], ['status', 'refusedReason'])->extracts(['status', 'refusedReason'])),
			'le refus d\'un arrêt accepté écrit la demande'
		);

	}

	public function testRefusingWritesToTheMember(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->stopScene();

		$eSubscriptionRequest = $this->requested($eSubscription, 4);

		$this->connect($this->userProducer);

		$this->assertEquals([\FailAction::class, 'SubscriptionRequest::refusedReason.missing'], $this->executePage('amap/subscriptionRequest:doRefuse', ['id' => $eSubscriptionRequest['id'], 'refusedReason' => '']), 'le producteur refuse l\'arrêt sans un mot');

		$action = $this->executePageAction('amap/subscriptionRequest:doRefuse', ['id' => $eSubscriptionRequest['id'], 'refusedReason' => 'Parlons-en samedi']);

		$this->assertEquals(\ReloadAction::class, get_class($action), 'le producteur ne refuse pas l\'arrêt');
		$this->assertEquals('SubscriptionRequest::stopRefused', new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action), 'le refus ne se dit pas comme celui d\'un arrêt');

		$eSubscriptionRequestRead = SubscriptionRequestLib::getById($eSubscriptionRequest['id'], SubscriptionRequest::getSelection());

		$this->assertEquals(SubscriptionRequest::REFUSED, $eSubscriptionRequestRead['status'], 'l\'arrêt n\'est pas refusé');
		$this->assertEquals(Subscription::SIGNED, $this->read($eSubscription)['status'], 'le refus résilie la souscription');
		$this->assertEquals(20, count($this->dates($eSubscription)), 'le refus retire des dates à la souscription');

		$mail = implode('', MailUi::getSubscriptionRequestStopRefusedMail(SubscriptionRequestLib::getForMail($eSubscriptionRequestRead)));

		$this->assertTrue(str_contains($mail, encode('Parlons-en samedi')), 'le courriel à l\'adhérent ne porte pas le mot du producteur');

		// Le refus d'un arrêt ne se lit pas comme celui d'une annulation, que le bureau a demandée.
		$this->assertTrue(SubscriptionRequestLib::getRefusedCancelBySubscription($this->read($eSubscription))->empty(), 'la fiche lit le refus d\'un arrêt comme celui d\'une annulation');

		$this->connect($this->userEmployee);

		$this->assertTrue(str_contains($this->memberPageHeader($eSubscription), SubscriptionRequestUi::urlStop($eSubscription)), 'la roue n\'offre plus l\'arrêt après un refus');
		$this->assertEquals(NULL, $this->waiting($eSubscription), 'l\'état lit encore un arrêt refusé');

		// La fiche du titulaire, en-tête et corps, ne dit plus rien de la demande : le refus lui est
		// arrivé par courriel (arbitrage du 13/10).
		$eSubscriptionRequestStop = $this->memberStop($eSubscription);

		$this->assertEquals([TRUE, TRUE], [$eSubscriptionRequestStop['eSubscriptionRequestWaiting']->empty(), $eSubscriptionRequestStop['eSubscriptionRequestStopIdle']->empty()], 'la fiche du titulaire dit encore la demande après le refus');
		$this->assertFalse(str_contains($this->memberPage($eSubscription), 'subscriptionRequest:doWithdraw'), 'la fiche du titulaire retire encore la demande après le refus');

	}

	public function testAnOrderByDateStopsByTheSameGear(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 8);

		[$eProductSecond] = $this->orderByDate($eStructureAmap, $eContract);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee), 'zzagathe-arret@example.org');

		$number = [];

		foreach($cDistribution as $eDistribution) {
			$number[$eDistribution['id'].'_'.$eProduct['id']] = 1;
			$number[$eDistribution['id'].'_'.$eProductSecond['id']] = 2;
		}

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, $number);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 08:00:00');

		$this->connect($this->userEmployee);

		$header = $this->memberPageHeader($eSubscription);

		$this->assertTrue(str_contains($header, SubscriptionRequestUi::urlStop($eSubscription)), 'la roue d\'une commande par date n\'offre pas l\'arrêt');
		$this->assertFalse(str_contains($header, SubscriptionRequestUi::urlCreate($eSubscription).'"'), 'la roue d\'une commande par date offre un changement de formule');

		// Le panneau dit la saison que la fiche affiche, puis ce qu'il en reste : une commande par date
		// n'a pas de prix de formule d'où la compter.
		$amountRecord = $this->viewData('amap/'.$this->amap.'/souscriptions/'.$eSubscription['id'], ['id' => $this->amap, 'subscription' => $eSubscription['id']])->eSubscription['amount'];

		$eSubscriptionRequestPanel = $this->panelRequest($eSubscription, $this->nth($this->panelRequest($eSubscription)['cDistributionOpen'], 1)['id']);

		$this->assertTrue($amountRecord > 0, 'témoin : la commande par date du décor ne vaut rien');
		$this->assertEquals($amountRecord, $eSubscriptionRequestPanel['amountSeasonCurrent'], 'le panneau d\'une commande par date ne part pas du montant que sa fiche affiche');
		$this->assertEquals(
			round($amountRecord - $eSubscriptionRequestPanel['amountDeducted'], 2),
			$eSubscriptionRequestPanel['amountSeasonCanceled'],
			'la saison arrêtée d\'une commande par date n\'est pas celle de la fiche moins les dates retirées'
		);
		$this->assertTrue(
			$eSubscriptionRequestPanel['amountSeasonCanceled'] > 0 and $eSubscriptionRequestPanel['amountSeasonCanceled'] < $amountRecord,
			'témoin : la date choisie retire tout ou ne retire rien à la commande par date'
		);

		$eSubscriptionRequest = $this->requested($eSubscription, 1);

		$this->assertEquals(SubscriptionRequest::STOP, $eSubscriptionRequest['type'], 'l\'arrêt d\'une commande par date ne s\'écrit pas');

		// La carte du producteur part du même montant.
		$this->assertEquals($amountRecord, SubscriptionRequestLib::getWaitingByProducer($this->producer(ContractLib::getById($eContract['id'], Contract::getSelection())))->first()['amountSeasonCurrent'], 'la carte du producteur ne part pas du montant de la commande par date');
		$this->assertEquals($eSubscriptionRequest['id'], $this->memberStop($eSubscription)['eSubscriptionRequestWaiting']['id'], 'la fiche d\'une commande par date ne dit pas l\'arrêt demandé');

	}

	public function testAnAcceptedStopIsNotASignedChange(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->stopScene();

		$eSubscriptionRequest = $this->requested($eSubscription, 4);

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'témoin : l\'accord du producteur est refusé');
		$this->assertEquals(SubscriptionRequest::ACCEPTED, SubscriptionRequestLib::getById($eSubscriptionRequest['id'])['status'], 'témoin : l\'arrêt n\'est pas accepté');

		$eSubscriptionRead = $this->read($eSubscription);

		// Le recalcul des échéances suit les changements de formule signés de proche en proche : un arrêt
		// accepté n'a pas de nouvelle souscription à suivre.
		$this->assertTrue(SubscriptionRequestLib::getSignedBySubscriptions(new \Collection([$eSubscriptionRead]))->empty(), 'un arrêt accepté se lit comme un changement de formule signé');

		$thrown = NULL;

		try {
			SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$eSubscriptionRead]));
		} catch(\Throwable $e) {
			$thrown = get_class($e);
		}

		$this->assertEquals(NULL, $thrown, 'le recalcul des échéances d\'une souscription arrêtée lève une erreur');

		// Le retrait de l'adhérent prépare l'annulation de chacune de ses souscriptions, et lit le dernier
		// changement accepté : l'arrêt n'en est pas un.
		$cSubscription = new \Collection([$eSubscriptionRead['id'] => $eSubscriptionRead]);

		$ccSubscriptionDistribution = SubscriptionDistributionLib::getBySubscriptions($cSubscription);
		SubscriptionDistributionLib::fillInContractBySubscriptions($cSubscription, $ccSubscriptionDistribution);

		// Les points des dates, que l'appelant du produit pose par la lecture des termes de vente (`SubscriptionLib::prepareLeave()`).
		SubscriptionDistributionLib::fillSlotPoints($ccSubscriptionDistribution[$eSubscriptionRead['id']]->getColumnCollection('distribution'));

		$thrown = NULL;
		$eSubscriptionRequestCancel = new SubscriptionRequest();

		try {
			$eSubscriptionRequestCancel = SubscriptionRequestLib::getNewCancelBySubscriptions($cSubscription, $ccSubscriptionDistribution, [])[$eSubscriptionRead['id']];
		} catch(\Throwable $e) {
			$thrown = get_class($e);
		}

		$this->assertEquals(NULL, $thrown, 'l\'annulation préparée sur une souscription arrêtée lève une erreur');
		$this->assertTrue(
			$eSubscriptionRequestCancel->notEmpty() and $eSubscriptionRequestCancel['eSubscriptionRequestAccepted']->empty() and $eSubscriptionRequestCancel['eSubscriptionRequestReplaced']->empty(),
			'l\'annulation préparée lit l\'arrêt accepté comme un changement de formule'
		);

	}

	public function testListsJudgeEveryStopAtOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 20, privatePrice: 12.5);

		$cSubscription = new \Collection();

		foreach(['Agathe', 'Basile', 'Colette', 'Denis', 'Edmée', 'Firmin', 'Gisèle', 'Honoré'] as $firstName) {
			$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstName), $eProduct, $ePoint, $cDistribution);
			$cSubscription[$eSubscription['id']] = $eSubscription;
		}

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 08:00:00');

		$eProducer = $this->producer(ContractLib::getById($eContract['id'], Contract::getSelection()));

		// L'arrêt s'écrit par le Lib sans passer par `build()` : celui-ci vérifierait que la date est
		// l'une des distributions ouvertes, et elle est prise ici dans cette liste même. Les adhérents
		// du décor n'ont pas de compte d'où poster.
		$stop = function(Subscription $eSubscription): void {

			$eSubscriptionRequest = $this->panelRequest($eSubscription);
			$eSubscriptionRequest['distribution'] = $this->nth($eSubscriptionRequest['cDistributionOpen'], 4);

			SubscriptionRequestLib::create($eSubscriptionRequest);

		};

		// L'état des souscriptions du contrat et le compteur du producteur, puis ce qu'ils ont trouvé.
		$measure = function() use($cSubscription, $eProducer): array {

			$cSubscriptionRead = new \Collection();

			foreach($cSubscription->getIds() as $subscriptionId) {
				$cSubscriptionRead[$subscriptionId] = SubscriptionLib::getById($subscriptionId);
			}

			$cProducer = new \Collection([$eProducer['id'] => $eProducer]);

			// Une lecture pour rien : la mesure ne compte pas ce qui ne se lit qu'une fois par requête.
			SubscriptionRequestLib::fillCancelWaitingBySubscriptions($cSubscriptionRead);
			SubscriptionRequestLib::fillWaitingByProducers($cProducer);

			$queries = [
				'state' => $this->countQueries(fn() => SubscriptionRequestLib::fillCancelWaitingBySubscriptions($cSubscriptionRead)),
				'counter' => $this->countQueries(fn() => SubscriptionRequestLib::fillWaitingByProducers($cProducer))
			];

			return [
				$queries,
				$cSubscriptionRead->find(fn(Subscription $eSubscription) => $eSubscription['eSubscriptionRequestCancelWaiting']->notEmpty())->count(),
				$cSubscriptionRead->find(fn(Subscription $eSubscription) => $eSubscription['eSubscriptionRequestStopIdle']->notEmpty())->count(),
				$eProducer['requestsWaiting']
			];

		};

		[$queriesNone] = $measure();

		$stop($cSubscription->first());

		[$queriesOne, $waitingOne, $idleOne, $counterOne] = $measure();

		$this->assertEquals([1, 0, 1], [$waitingOne, $idleOne, $counterOne], 'témoin : le premier arrêt n\'attend pas');
		$this->assertEquals(['state' => 1, 'counter' => 1], $queriesNone, 'sans arrêt en attente, les listes jouent plus d\'une requête');

		foreach($cSubscription as $eSubscription) {
			if(SubscriptionRequestLib::getWaitingBySubscription($eSubscription)->empty()) {
				$stop($eSubscription);
			}
		}

		[$queriesEight, $waitingEight, $idleEight, $counterEight] = $measure();

		$this->assertEquals([8, 0, 8], [$waitingEight, $idleEight, $counterEight], 'témoin : les huit arrêts n\'attendent pas tous');
		$this->assertEquals($queriesOne, $queriesEight, 'les listes jouent des requêtes de plus par arrêt en attente');

		// Le plafond est celui que le code permet : la liste et ses sous-sélections, les distributions des
		// souscriptions arrêtées, les termes de vente et leur seconde passe quand une date reçoit un report.
		$this->assertTrue(
			($queriesEight['state'] <= 22 and $queriesEight['counter'] <= 20),
			'les listes dépassent leur plafond de requêtes dès qu\'un arrêt attend ('.$queriesEight['state'].' pour l\'état, '.$queriesEight['counter'].' pour le compteur)'
		);

		// La saison achevée sans réponse, les huit restent sans effet et se relisent à chaque
		// affichage : ils ne coûtent pas plus qu'ouverts.
		$this->setClock(new \DateTimeImmutable($eContract['endAt'])->modify('+1 day')->format('Y-m-d').' 08:00:00');

		[$queriesIdle, $waitingIdle, $idleIdle, $counterIdle] = $measure();

		$this->assertEquals([0, 8, 0], [$waitingIdle, $idleIdle, $counterIdle], 'témoin : les huit arrêts ne sont pas tous sans effet');
		$this->assertTrue(
			($queriesIdle['state'] <= $queriesEight['state'] and $queriesIdle['counter'] <= $queriesEight['counter']),
			'huit arrêts sans effet coûtent plus de requêtes que huit arrêts qui attendent'
		);

	}

	public function testListsHoldTheSaleDelayOfANeighbourContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 20, privatePrice: 12.5);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer(ContractLib::getById($eContract['id'], Contract::getSelection()));

		// Un second contrat du producteur, engagé par un autre adhérent sur les mêmes dates.
		$eContractOther = $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->line($eContractOther, $eProduct, ContractProductLib::getByContract($eContract)->first()['catalog']);
		$this->open($eContractOther);

		$this->engage($eStructureAmap, $eContractOther, $this->customer($eStructureAmap, 'Basile'), $eProduct, $ePoint, $cDistribution);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 08:00:00');

		$eDistributionChosen = $this->nth($cDistribution, $cDistribution->count() - 2);
		$eDistributionLast = $this->nth($cDistribution, $cDistribution->count() - 1);

		// L'arrêt s'écrit par le Lib sans passer par `build()` : celui-ci vérifierait que la date est
		// l'une des distributions ouvertes, et elle est prise ici dans cette liste même. Agathe n'a pas
		// de compte d'où poster.
		$eSubscriptionRequest = $this->panelRequest($eSubscription);
		$eSubscriptionRequest['distribution'] = $eSubscriptionRequest['cDistributionOpen'][$eDistributionChosen['id']];

		SubscriptionRequestLib::create($eSubscriptionRequest);

		// Ce que la fiche et les listes disent de l'arrêt : la distribution d'où il partirait, ou
		// « sans effet », et le compteur du producteur.
		$fiche = function() use($eSubscription): int|string {

			$eSubscriptionRequestPanel = $this->panelRequest($eSubscription);

			if($eSubscriptionRequestPanel['eSubscriptionRequestStopIdle']->notEmpty()) {
				return 'sans effet';
			}

			return $eSubscriptionRequestPanel['eSubscriptionRequestWaiting']['eDistributionFirst']['id'];

		};

		$lists = function() use($eSubscription, $eProducer): array {

			$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
			$cProducer = new \Collection([$eProducer['id'] => $eProducer]);

			SubscriptionRequestLib::fillCancelWaitingBySubscriptions(new \Collection([$eSubscriptionRead['id'] => $eSubscriptionRead]));
			SubscriptionRequestLib::fillWaitingByProducers($cProducer);

			$state = $eSubscriptionRead['eSubscriptionRequestStopIdle']->notEmpty() ?
				'sans effet' :
				$eSubscriptionRead['eSubscriptionRequestCancelWaiting']['eDistributionFirst']['id'];

			return [$state, $eProducer['requestsWaiting']];

		};

		// Dix jours avant la date choisie : à 3 jours, délai des deux contrats, sa vente n'est pas née.
		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistributionChosen))->modify('-10 days')->format('Y-m-d').' 08:00:00');

		$this->assertEquals($eDistributionChosen['id'], $fiche(), 'témoin : la date choisie n\'est plus ouverte dix jours avant elle, au délai de 3 jours');
		$this->assertEquals([$eDistributionChosen['id'], 1], $lists(), 'les listes ne partent pas de la date choisie tant qu\'elle est ouverte');

		// Le voisin passe à 12 jours : la vente de la date choisie est née pour les deux contrats, et
		// l'arrêt glisse à la suivante, encore à 17 jours.
		$this->tune($eContractOther, ['saleDelay' => 12]);

		$this->assertEquals($eDistributionLast['id'], $fiche(), 'témoin : la fiche ne fait pas glisser l\'arrêt au délai du contrat voisin');
		$this->assertEquals([$eDistributionLast['id'], 1], $lists(), 'les listes ne font pas glisser l\'arrêt au délai de commande d\'un autre contrat du producteur');

		// Dix jours avant la dernière date, elle aussi est fermée par le délai du voisin : l'arrêt n'a
		// plus rien à retirer.
		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistributionLast))->modify('-10 days')->format('Y-m-d').' 08:00:00');

		$this->assertEquals('sans effet', $fiche(), 'témoin : la fiche tient encore en attente l\'arrêt au délai du contrat voisin');
		$this->assertEquals(['sans effet', 0], $lists(), 'les listes tiennent en attente un arrêt que le délai d\'un autre contrat du producteur laisse sans panier à retirer');
		$this->assertEquals(NULL, $this->waiting($eSubscription), 'l\'état lit encore en attente un arrêt que le délai du voisin laisse sans effet');

	}

	public function testListsJudgeADateWhereEveryMemberIsAbsent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cSubscription, $eProducer, $eDistributionAbsent] = $this->absentScene();

		foreach($cSubscription as $eSubscription) {

			// L'arrêt s'écrit par le Lib sans passer par `build()` : celui-ci vérifierait que la date est
			// l'une des distributions ouvertes, et elle est prise ici dans cette liste même. Les adhérents
			// du décor n'ont pas de compte d'où poster.
			$eSubscriptionRequest = $this->panelRequest($eSubscription);

			$proposed = $eSubscriptionRequest['cDistributionOpen']->offsetExists($eDistributionAbsent['id']);

			$this->assertTrue($proposed, 'le panneau de l\'arrêt ne propose pas la date où tous les adhérents sont absents');

			if($proposed === FALSE) {
				return;
			}

			$eSubscriptionRequest['distribution'] = $eSubscriptionRequest['cDistributionOpen'][$eDistributionAbsent['id']];

			SubscriptionRequestLib::create($eSubscriptionRequest);

		}

		$cProducer = new \Collection([$eProducer['id'] => $eProducer]);

		SubscriptionRequestLib::fillWaitingByProducers($cProducer);

		$cSubscriptionRead = new \Collection();

		foreach($cSubscription->getIds() as $subscriptionId) {
			$cSubscriptionRead[$subscriptionId] = SubscriptionLib::getById($subscriptionId);
		}

		SubscriptionRequestLib::fillCancelWaitingBySubscriptions($cSubscriptionRead);

		$distributionsFirst = [];

		foreach($cSubscriptionRead as $eSubscriptionRead) {
			$distributionsFirst[] = $eSubscriptionRead['eSubscriptionRequestCancelWaiting']['eDistributionFirst']['id'];
		}

		$this->assertEquals(2, $eProducer['requestsWaiting'], 'le compteur du producteur ne porte pas les deux arrêts qui partent de la date où tous les adhérents sont absents');
		$this->assertEquals([$eDistributionAbsent['id'], $eDistributionAbsent['id']], $distributionsFirst, 'l\'état des souscriptions ne fait pas partir chaque arrêt de la date où tous les adhérents sont absents');

	}

	public function testTheRetirePanelJudgesADateWhereEveryMemberIsAbsent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cSubscription, $eProducer, $eDistributionAbsent] = $this->absentScene();

		ProducerLib::prepareArchive($eProducer);

		$opens = [];

		foreach($eProducer['cSubscriptionRunning'] as $subscriptionId => $eSubscription) {
			$opens[$subscriptionId] = $eSubscription['eSubscriptionRequestCancel']['cDistributionOpen']->offsetExists($eDistributionAbsent['id']);
		}

		ksort($opens);

		$this->assertEquals(array_fill_keys($cSubscription->getIds(), TRUE), $opens, 'l\'annulation que le retrait du producteur prépare ne tient plus ouverte la date où tous les adhérents sont absents');

	}

	/**
	 * Ce qu'un arrêt sans effet laisse lire et refuse, quelle que soit la raison pour laquelle il n'a
	 * plus de panier à retirer : la préparation de la fiche, le retrait offert au seul titulaire, « À
	 * traiter » vide, l'accord et le refus refusés, la souscription intacte et source de renouvellement.
	 */
	private function assertStopIdle(Contract $eContract, Subscription $eSubscription, SubscriptionRequest $eSubscriptionRequest): void {

		$eSubscriptionBefore = $this->read($eSubscription);
		$datesBefore = $this->dates($eSubscription);

		// La préparation de la fiche range l'arrêt parmi ceux sans effet avant tout rendu : une fiche qui le
		// croirait en attente chercherait à écrire une date qu'il n'a plus.
		$eSubscriptionRequestPrepared = $this->panelRequest($eSubscription);

		$idleByPreparation = $this->assertEquals(
			[TRUE, $eSubscriptionRequest['id']],
			[$eSubscriptionRequestPrepared['eSubscriptionRequestWaiting']->empty(), $eSubscriptionRequestPrepared['eSubscriptionRequestStopIdle']->empty() ? NULL : $eSubscriptionRequestPrepared['eSubscriptionRequestStopIdle']['id']],
			'la préparation de la fiche tient encore en attente un arrêt qui n\'a plus rien à retirer'
		);

		if($idleByPreparation === FALSE) {
			return;
		}

		$records = [];

		$this->connect($this->userEmployee);

		$records['de l\'adhérent'] = $this->memberPageHeader($eSubscription).$this->memberPage($eSubscription);

		$this->assertEquals(NULL, $this->waiting($eSubscription), 'l\'état lit encore en attente un arrêt sans effet');

		$this->connect($this->userProducer);

		$records['du producteur'] = $this->producerPage($eSubscriptionBefore);

		foreach($records as $who => $record) {

			foreach(['subscriptionRequest:doAccept', 'subscriptionRequest:refuse'] as $text) {
				$this->assertFalse(str_contains($record, $text), 'la fiche '.$who.' d\'un arrêt sans effet porte « '.$text.' »');
			}

		}

		// Le titulaire retire la demande restée posée, le producteur n'a aucun geste.
		$this->assertTrue(str_contains($records['de l\'adhérent'], 'subscriptionRequest:doWithdraw'), 'la fiche de l\'adhérent n\'offre pas de retirer un arrêt sans effet');
		$this->assertFalse(str_contains($records['du producteur'], 'subscriptionRequest:doWithdraw'), 'la fiche du producteur offre de retirer l\'arrêt de l\'adhérent');

		$eProducer = $this->producer($eContract);
		$cProducer = new \Collection([$eProducer['id'] => $eProducer]);

		SubscriptionRequestLib::fillWaitingByProducers($cProducer);

		$this->assertTrue(SubscriptionRequestLib::getWaitingByProducer($eProducer)->empty(), '« À traiter » porte un arrêt qui n\'a plus rien à retirer');
		$this->assertEquals(0, $eProducer['requestsWaiting'], 'le compteur du producteur compte un arrêt sans effet');

		// Les trois routes de la réponse, appelées à la main.
		$this->assertEquals([\FailAction::class, 'SubscriptionRequest::idle'], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'un arrêt sans effet s\'accorde');
		$this->assertEquals([\FailAction::class, 'SubscriptionRequest::idle'], $this->executePage('amap/subscriptionRequest:doRefuse', ['id' => $eSubscriptionRequest['id'], 'refusedReason' => 'Trop tard']), 'un arrêt sans effet se refuse');
		$this->assertEquals([\NotExpectedAction::class, 'acceptWait'], $this->executePage('amap/subscriptionRequest:refuse', ['id' => $eSubscriptionRequest['id']], 'GET'), 'le panneau du refus s\'ouvre sur un arrêt sans effet');

		$this->assertTrue(AlertUi::getError('SubscriptionRequest::idle') !== NULL, 'le refus d\'un arrêt sans effet n\'a pas de message');

		$eSubscriptionRead = $this->read($eSubscription);
		$eSubscriptionRequestRead = SubscriptionRequestLib::getById($eSubscriptionRequest['id']);

		$this->assertEquals(
			[Subscription::SIGNED, $eSubscriptionBefore['endAt'], NULL],
			[$eSubscriptionRead['status'], $eSubscriptionRead['endAt'], $eSubscriptionRead['canceledAt']],
			'un arrêt sans effet résilie la souscription ou touche à son terme'
		);
		$this->assertEquals($datesBefore, $this->dates($eSubscription), 'un arrêt sans effet retire des dates à la souscription');

		// Aucune réponse ne s'est écrite : le courriel de l'accord et celui du refus ne partent qu'après
		// elle (`SubscriptionRequestLib::notifyAnswered()`).
		$this->assertEquals(
			[SubscriptionRequest::WAITING, NULL, NULL],
			[$eSubscriptionRequestRead['status'], $eSubscriptionRequestRead['answeredAt'], $eSubscriptionRequestRead['refusedReason']],
			'une réponse s\'est écrite sur un arrêt sans effet'
		);

		// La saison suivante du même producteur trouve cette souscription à reconduire.
		$eContractNext = new Contract([
			'id' => 0,
			'producer' => $eContract['producer'],
			'profile' => $eContract['profile'],
			'startAt' => new \DateTimeImmutable($eContract['endAt'])->modify('+30 days')->format('Y-m-d')
		]);

		$this->assertTrue(ContractLib::hasRenewSources($eContractNext), 'la souscription dont l\'arrêt est sans effet n\'est plus source de renouvellement');

	}

	/**
	 * La saison de 20 semaines réglée par la cagnotte et la souscription d'Agathe, lue au matin de la
	 * troisième distribution.
	 */
	private function stopScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 20, privatePrice: 12.5);

		$this->tune($eContract, ['paymentMode' => Contract::WALLET]);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee), 'zzagathe-arret@example.org');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 08:00:00');

		return [
			ContractLib::getById($eContract['id'], Contract::getSelection()),
			$this->read($eSubscription),
			$cDistribution
		];

	}

	/**
	 * Les souscriptions d'Agathe et de Basile, absents tous deux sans report de la septième
	 * distribution, lue au matin de la troisième : le producteur n'y sert personne, et la date n'a
	 * donc pas de terme de vente commun (`SubscriptionDistributionLib::getSaleTerms()`). Deux
	 * souscriptions et non une : chacune lit sa propre ligne de la date, et une seule passerait par
	 * l'objet que la lecture des termes a garni.
	 */
	private function absentScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 20, privatePrice: 12.5);

		// Une absence sans report ne se pose que sur un contrat qui déduit : celui qui reporte demande la
		// date d'accueil (`postponedTo.missing`).
		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$cSubscription = new \Collection();

		foreach(['Agathe', 'Basile'] as $firstName) {
			$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstName), $eProduct, $ePoint, $cDistribution);
			$cSubscription[$eSubscription['id']] = $eSubscription;
		}

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 08:00:00');

		$eDistributionAbsent = $this->nth($cDistribution, 6);

		$this->connect($this->userProducer);

		foreach($cSubscription as $eSubscription) {

			$eSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscription)->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['distribution']->is($eDistributionAbsent), limit: 1, default: new SubscriptionDistribution());

			$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionDistribution:doAbsent', ['id' => $eSubscriptionDistribution['id']]), 'témoin : l\'absence sans report est refusée');

		}

		$eProducer = $this->producer(ContractLib::getById($eContract['id'], Contract::getSelection()));

		$this->assertTrue($this->engaged($eProducer, $eDistributionAbsent)->empty(), 'témoin : le producteur sert encore un adhérent sur la date où tous sont absents');

		return [$cSubscription, $eProducer, $eDistributionAbsent];

	}

	/** L'arrêt que le panneau prépare, pour la date que l'adresse porte. */
	private function panelRequest(Subscription $eSubscription, ?int $distribution = NULL): SubscriptionRequest {
		return SubscriptionRequestLib::getNewStop($this->read($eSubscription), $distribution);
	}

	/** Ce que le panneau poste. */
	private function input(Subscription $eSubscription, Distribution $eDistribution): array {

		return [
			'subscription' => $eSubscription['id'],
			'type' => SubscriptionRequest::STOP,
			'distribution' => $eDistribution['id']
		];

	}

	/** L'arrêt demandé par le titulaire, à la distribution ouverte de ce rang. */
	private function requested(Subscription $eSubscription, int $position): SubscriptionRequest {

		$this->connect($this->userEmployee);

		$eDistribution = $this->nth($this->panelRequest($eSubscription)['cDistributionOpen'], $position);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', $this->input($eSubscription, $eDistribution)), 'témoin : l\'arrêt du titulaire est refusé');

		return SubscriptionRequestLib::getById(SubscriptionRequestLib::getWaitingBySubscription($eSubscription)['id'], SubscriptionRequest::getSelection());

	}

	/** L'annulation d'une distribution par la page du bureau, les paniers déduits, sans courriel. */
	private function cancelDistribution(Distribution $eDistribution): void {

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doCancelCollection', ['ids' => [$eDistribution['id']], 'notify' => '0']), 'témoin : l\'annulation de la distribution est refusée');
		$this->assertEquals(Distribution::CANCELED, DistributionLib::getById($eDistribution['id'])['status'], 'témoin : la distribution n\'est pas annulée');

	}

	/** Les jours de livraison que la souscription garde. */
	private function dates(Subscription $eSubscription): array {

		$dates = [];

		foreach(SubscriptionDistributionLib::getBySubscription($eSubscription) as $eSubscriptionDistribution) {
			$dates[] = $eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'];
		}

		sort($dates);

		return $dates;

	}

	/**
	 * Le type de la demande que l'état de la souscription lit en attente, comme les écrans le lisent
	 * (`SubscriptionUi::isCancelWaiting()`), `NULL` sans.
	 */
	private function waiting(Subscription $eSubscription): ?string {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		SubscriptionRequestLib::fillCancelWaitingBySubscriptions(new \Collection([$eSubscriptionRead['id'] => $eSubscriptionRead]));

		$eSubscriptionRequest = $eSubscriptionRead['eSubscriptionRequestCancelWaiting'];

		return ($eSubscriptionRead['status'] === Subscription::SIGNED and $eSubscriptionRequest->notEmpty()) ? $eSubscriptionRequest['type'] : NULL;

	}

	/** L'arrêt que la fiche de l'adhérent connecté prépare pour son bloc des demandes. */
	private function memberStop(Subscription $eSubscription): SubscriptionRequest {
		return $this->viewData('amap/'.$this->amap.'/souscriptions/'.$eSubscription['id'], ['id' => $this->amap, 'subscription' => $eSubscription['id']])->eSubscriptionRequestStop;
	}

	private function read(Subscription $eSubscription): Subscription {
		return SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
	}

}
?>
