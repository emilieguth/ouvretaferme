<?php
namespace amap;

/**
 * Le retrait d'un producteur de l'AMAP par le bureau, souscription par souscription (G10-02), sur le
 * motif du retrait d'un adhérent (`CustomerRetire.t.php`).
 *
 * Ce qui s'y prouve :
 * 1. le panneau liste chaque souscription signée qui court, « Garder » coché par défaut avec les
 *    paniers encore livrés ; sans souscription, il ne liste rien ;
 * 2. garder : la souscription reste signée, visible chez l'adhérent (« Mes contrats » et son accueil)
 *    comme sur la feuille de distribution, et la ferme garde son espace AMAP ;
 * 3. annuler : une demande d'annulation attend le producteur ;
 * 4. un brouillon chez le producteur retiré ne se montre plus à l'adhérent ;
 * 5. la réactivation remet le producteur parmi les actifs, sans rien changer à la souscription ;
 * 6. contre-épreuve : la souscription terminée, le producteur retiré ne livre plus rien, ni chez
 *    l'adhérent ni sur la feuille, et la ferme n'a plus cette AMAP ;
 * 7. ce qui est dû se lit sur le dernier panier et non sur la fin de la souscription : livrée sur six
 *    dates d'un contrat qui en compte huit, la souscription ne retient plus le producteur au
 *    lendemain de la sixième ;
 * 8. un panier reporté chez le producteur retiré le garde sur la feuille de sa date d'accueil, et
 *    le retient jusqu'à elle ; déduit, il ne retient plus rien ;
 * 8 bis. un dernier panier sur une date annulée, par le producteur ou par le bureau, ne retient plus
 *    le producteur : la ligne reste `KEPT`, c'est la date qui sort du contrat ;
 * 8 ter. un dernier panier reporté dont la ligne d'origine sort du contrat, date annulée, livraison
 *    annulée ou date hors de la période, ne retient plus le producteur, comme la feuille ne le sert
 *    plus ; retiré alors, il quitte la boutique et la ferme perd son espace AMAP ;
 * 9. chez le producteur retiré, la souscription gardée ne change plus de formule (arbitrage),
 *    ni par une demande, ni sur sa fiche avant le premier panier ;
 * 10. un changement de formule qui attendait au moment du retrait ne s'accepte plus, il se refuse ;
 * 11. le titulaire d'une souscription gardée n'invite plus de second adhérent ;
 * 12. l'annulation s'offre sur une souscription signée sans demande, et ne s'offre plus quand un
 *    changement de formule attend déjà le producteur ;
 * 13. la liste « En activité » du bureau garde le producteur retiré tant qu'il livre, et le filtre
 *    le compte ; les panneaux de retrait et de départ le savent avant le geste, sur les souscriptions
 *    en cours qu'ils comptent.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de huit dates, la souscription signée de Gisèle sur
 * toutes (ou sur les premières, `retireScene()`), et l'horloge posée sur la troisième. Le retrait se
 * joue au nom du propriétaire de l'AMAP.
 *
 * Lancement : dev/test package=amap file=ProducerRetire
 */
class ProducerRetireTest extends SubscriptionFixtureTest {

	private array $devSendOnly = [];

	public function setUp(): void {

		parent::setUp();

		// Aucun courriel réel : la demande d'annulation au producteur passe par `SendLib`.
		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testThePanelListsTheRunningSubscriptions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , $eSubscription] = $this->retireScene();

		$data = $this->archivePanel($eContract);

		$this->assertEquals([$eSubscription['id']], $data->e['cSubscriptionRunning']->getIds(), 'le panneau ne porte pas la souscription signée de Gisèle');
		$this->assertEquals(1, SubscriptionLib::countRunningByProducer($data->e), 'le panneau de sortie de la ferme ne compte pas les souscriptions que le panneau du bureau liste');
		$this->assertEquals(CustomerLib::LEAVE_KEEP, $data->e['cSubscriptionRunning']->first()['leave'], '« Garder » n\'est pas le choix par défaut');
		$this->assertEquals(0, $data->holds, 'une date où Gisèle attend son panier est comptée parmi celles que le producteur ne tiendra plus');
		$this->assertEquals(6, $data->e['cSubscriptionRunning']->first()['upcoming'], 'garder ne compte pas les paniers encore livrés');
		$this->assertTrue($data->e['cSubscriptionRunning']->first()['eSubscriptionRequestCancel']->acceptCancel(), 'l\'annulation est refusée sur une souscription signée sans demande');

		$panel = new ProducerUi()->archive($data->e, $data->eMember, $data->referents, $data->holds)->body;

		$this->assertTrue(preg_match('/<input(?=[^>]*name="leave\['.$eSubscription['id'].'\]")(?=[^>]*value="keep")(?=[^>]*\schecked[\s=>])[^>]*>/', $panel) === 1, '« Garder » n\'est pas coché');

		// Contre-épreuve : un producteur sans souscription n'a rien à lister.
		$eProducerSecond = $this->link($this->structureSecond);

		$this->connect(self::USER);

		$dataSecond = $this->viewData('amap/producer:archive', ['id' => $eProducerSecond['id']]);

		$panelSecond = new ProducerUi()->archive($dataSecond->e)->body;

		$this->assertTrue($dataSecond->e['cSubscriptionRunning']->empty(), 'un producteur sans souscription en porte une');
		$this->assertFalse(str_contains($panelSecond, 'name="leave['), 'le panneau d\'un producteur sans souscription propose un choix');

	}

	public function testACancelThatCannotBeIsNotOffered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , $eSubscription] = $this->retireScene();

		$eProductOther = $this->formula($eContract, 10.0);
		$this->tune($eContract, ['changeDelay' => 8]);

		$this->assertTrue($this->archivePanel($eContract)->e['cSubscriptionRunning']->first()['eSubscriptionRequestCancel']->acceptCancel(), 'témoin : sans demande en attente, l\'annulation n\'est pas offerte');

		$this->connect($this->userEmployee);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', ['subscription' => $eSubscription['id'], 'product' => $eProductOther['id']]), 'témoin : la demande de changement est refusée');

		$data = $this->archivePanel($eContract);

		$this->assertFalse($data->e['cSubscriptionRunning']->first()['eSubscriptionRequestCancel']->acceptCancel(), 'l\'annulation est offerte sur une souscription où une demande attend');

	}

	public function testAKeptSubscriptionIsStillServed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomer, $eSubscription, $cDistribution] = $this->retireScene();

		$eDistributionNext = $this->nth($cDistribution, 3);

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$eProducer = $this->producer($eContract);

		$this->assertEquals(Producer::ARCHIVED, $eProducer['status'], 'le producteur n\'est pas retiré');
		$this->assertEquals(Subscription::SIGNED, SubscriptionLib::getById($eSubscription['id'])['status'], 'garder change la souscription');
		$this->assertTrue(SubscriptionRequestLib::getWaitingBySubscription($eSubscription)->empty(), 'garder demande quelque chose au producteur');

		$this->assertTrue(SubscriptionLib::getByAmapAndCustomer($eStructureAmap, $eCustomer)->offsetExists($eSubscription['id']), 'la souscription gardée disparaît de « Mes contrats »');
		$this->assertTrue(SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer)->offsetExists($eSubscription['id']), 'la souscription gardée disparaît de l\'accueil de l\'adhérente');
		$this->assertTrue(SheetLib::getProducers($eStructureAmap, $eDistributionNext)->offsetExists($eProducer['id']), 'le producteur retiré disparaît de la feuille d\'une date où il livre encore');
		$this->assertTrue(in_array($eDistributionNext['id'], DistributionHolderLib::getDistributionIdsByProducer($eProducer, DistributionHolder::getStatusesDesignated()), TRUE), 'la date due disparaît du calendrier du producteur');
		$this->assertTrue(ProducerLib::getByProducer($this->getStructure($this->structureFirst))->offsetExists($eProducer['id']), 'la ferme perd l\'AMAP où elle livre encore');
		$this->assertTrue($this->hasAmap(), 'la ferme perd son espace AMAP');
		$this->assertFalse(in_array($eProducer['id'], ProducerLib::getByAmap($eStructureAmap)->getIds(), TRUE), 'le producteur retiré se propose encore parmi les actifs');

	}

	public function testCancellingAsksTheProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , $eSubscription] = $this->retireScene();

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_CANCEL]);

		$eSubscriptionRequest = SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

		$this->assertTrue($eSubscriptionRequest->notEmpty(), 'l\'annulation n\'attend pas le producteur');
		$this->assertEquals(SubscriptionRequest::CANCEL, $eSubscriptionRequest['type'], 'la demande n\'est pas une annulation');
		$this->assertEquals(Producer::ARCHIVED, $this->producer($eContract)['status'], 'le producteur n\'est pas retiré');

	}

	public function testADraftAtARetiredProducerIsHidden(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , $eSubscription, , $eCustomerDraft, $eSubscriptionDraft] = $this->retireScene();

		$this->assertTrue(SubscriptionLib::getByAmapAndCustomer($eStructureAmap, $eCustomerDraft)->offsetExists($eSubscriptionDraft['id']), 'témoin : le brouillon ne se lit pas chez un producteur actif');

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$this->assertFalse(SubscriptionLib::getByAmapAndCustomer($eStructureAmap, $eCustomerDraft)->offsetExists($eSubscriptionDraft['id']), 'le brouillon chez un producteur retiré se montre encore à l\'adhérent');

	}

	public function testRestoringChangesNothingToTheSubscription(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomer, $eSubscription] = $this->retireScene();

		$endAt = SubscriptionLib::getById($eSubscription['id'])['endAt'];

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		ProducerLib::restore($this->producer($eContract));

		$eProducer = $this->producer($eContract);
		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		$this->assertEquals(Producer::ACTIVE, $eProducer['status'], 'le producteur n\'est pas réactivé');
		$this->assertTrue(in_array($eProducer['id'], ProducerLib::getByAmap($eStructureAmap)->getIds(), TRUE), 'le producteur réactivé ne se propose pas parmi les actifs');
		$this->assertEquals([Subscription::SIGNED, $endAt], [$eSubscriptionRead['status'], $eSubscriptionRead['endAt']], 'la réactivation change la souscription');
		$this->assertTrue(SubscriptionLib::getByAmapAndCustomer($eStructureAmap, $eCustomer)->offsetExists($eSubscription['id']), 'la souscription disparaît de « Mes contrats » après la réactivation');

	}

	public function testOnceNothingIsOwedTheRetiredProducerIsGone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomer, $eSubscription, $cDistribution] = $this->retireScene();

		$eDistributionLast = $cDistribution->last();

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$eProducer = $this->producer($eContract);

		$this->assertTrue(SheetLib::getProducers($eStructureAmap, $eDistributionLast)->offsetExists($eProducer['id']), 'témoin : la dernière date due n\'est pas sur la feuille');

		// La saison finie, plus rien n'est dû.
		$this->setClock(date('Y-m-d', strtotime($this->getDeliveryDate($eDistributionLast).' +1 day')).' 08:00:00');

		$this->assertFalse(ProducerLib::getDeliveringByAmap($eStructureAmap)->offsetExists($eProducer['id']), 'un producteur retiré qui ne doit plus rien livre encore');
		$this->assertFalse(SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer)->offsetExists($eSubscription['id']), 'la souscription terminée court encore chez l\'adhérente');
		$this->assertFalse(ProducerLib::getByProducer($this->getStructure($this->structureFirst))->offsetExists($eProducer['id']), 'la ferme garde l\'AMAP où elle ne doit plus rien');

		// Contre-épreuve sur le retrait lui-même : sans souscription, la ferme perd son espace AMAP.
		$eProducerSecond = $this->link($this->structureSecond);

		$this->connect(self::USER);

		ProducerLib::archive($eProducerSecond);

		$this->assertFalse(SheetLib::getProducers($eStructureAmap, $eDistributionLast)->offsetExists($eProducerSecond['id']), 'un producteur retiré sans rien devoir paraît sur la feuille');

	}

	public function testTheDebtEndsWithTheLastBasket(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , $eSubscription, $cDistribution] = $this->retireScene(dates: 6);

		$eDistributionSixth = $this->nth($cDistribution, 5);
		$dateSixth = $this->getDeliveryDate($eDistributionSixth);

		if($this->assertDecorPresent(SubscriptionLib::getById($eSubscription['id'])['endAt'] > $dateSixth, 'une souscription qui court au-delà de son dernier panier') === FALSE) {
			return;
		}

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$eProducer = $this->producer($eContract);

		$this->setClock($dateSixth.' 08:00:00');

		$this->assertTrue(ProducerLib::getDeliveringByAmap($eStructureAmap)->offsetExists($eProducer['id']), 'témoin : le jour du dernier panier, le producteur retiré ne livre plus');
		$this->assertEquals($dateSixth, $this->deliveringUntil($eProducer), 'témoin : « Livre encore jusqu\'au » ne dit pas le dernier panier');

		$this->setClock(date('Y-m-d', strtotime($dateSixth.' +1 day')).' 08:00:00');

		$this->assertFalse(ProducerLib::getDeliveringByAmap($eStructureAmap)->offsetExists($eProducer['id']), 'le lendemain du dernier panier, la fin de la souscription retient encore le producteur');
		$this->assertEquals(NULL, $this->deliveringUntil($eProducer), 'l\'onglet des retirés dit encore une livraison');
		$this->assertFalse(ProducerLib::getByProducer($this->getStructure($this->structureFirst))->offsetExists($eProducer['id']), 'la ferme garde l\'AMAP où elle ne livre plus rien');

	}

	/**
	 * La liste « En activité » du bureau, telle que la page la prépare : le producteur retiré qui livre
	 * encore sa souscription gardée y reste, avec son dernier panier, et le filtre le compte. La saison
	 * finie, la liste est vide, et l'écran vide sait que l'AMAP a déjà eu un producteur.
	 */
	public function testTheBureauListKeepsTheRetiredProducerWhileHeDelivers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , $eSubscription, $cDistribution] = $this->retireScene();

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$eProducer = $this->producer($eContract);
		$dateLast = $this->getDeliveryDate($cDistribution->last());
		$path = 'ferme/'.$eStructureAmap['id'].'/producteurs';

		$data = $this->viewData($path);

		$this->assertEquals(
			[[$eProducer['id']], $dateLast, [Producer::ACTIVE => 1, Producer::ARCHIVED => 1], TRUE],
			[$data->cProducer->getIds(), $data->cProducer[$eProducer['id']]['deliveringUntil'], $data->counts, $data->eStructure['producersFormer']],
			'le producteur retiré qui livre encore quitte la liste du bureau, ou sa ligne ne dit pas son dernier panier'
		);

		$this->setClock(date('Y-m-d', strtotime($dateLast.' +1 day')).' 08:00:00');

		$data = $this->viewData($path);

		$this->assertEquals(
			[[], [Producer::ACTIVE => 0, Producer::ARCHIVED => 1], TRUE],
			[$data->cProducer->getIds(), $data->counts, $data->eStructure['producersFormer']],
			'le producteur retiré qui ne livre plus rien reste dans la liste du bureau'
		);

	}

	/**
	 * Les panneaux de retrait et de départ disent qu'un producteur reste dans la liste du bureau
	 * jusqu'à la fin de ses souscriptions en cours, sur ce qu'ils comptent avant le geste
	 * (`cSubscriptionRunning`, `SubscriptionLib::countRunningByProducer()`) : ce compte et la liste
	 * que la page prépare après le retrait répondent pareil, avec et sans souscription.
	 */
	public function testThePanelsCountWhatKeepsTheProducerInTheList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , $eSubscription] = $this->retireScene();

		$eProducer = $this->producer($eContract);
		$eProducerEmpty = $this->link($this->structureSecond);

		$this->connect(self::USER);

		$this->assertEquals(
			[TRUE, 1, TRUE, 0],
			[
				$this->archivePanel($eContract)->e['cSubscriptionRunning']->notEmpty(),
				SubscriptionLib::countRunningByProducer($eProducer),
				$this->viewData('amap/producer:archive', ['id' => $eProducerEmpty['id']])->e['cSubscriptionRunning']->empty(),
				SubscriptionLib::countRunningByProducer($eProducerEmpty)
			],
			'témoin : les panneaux ne comptent pas une souscription en cours chez l\'un et aucune chez l\'autre'
		);

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$this->connect(self::USER);

		ProducerLib::archive($eProducerEmpty);

		$this->assertEquals(
			[$eProducer['id']],
			$this->viewData('ferme/'.$eStructureAmap['id'].'/producteurs')->cProducer->getIds(),
			'la liste du bureau ne garde pas le seul producteur retiré qui a une souscription en cours'
		);

	}

	/**
	 * Les panneaux de retrait et de départ datent le passage parmi les anciens par le dernier panier
	 * encore dû (`deliveringUntil`), le jour que la liste du bureau lit : celui de la souscription
	 * seule, le plus tardif de plusieurs, aucun sans souscription.
	 */
	public function testThePanelsDateTheLoss(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$dateFourth = $this->getDeliveryDate($this->nth($cDistribution, 3));
		$dateSixth = $this->getDeliveryDate($this->nth($cDistribution, 5));

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Gisèle'), $eProduct, $ePoint, $cDistribution, array_slice($cDistribution->getIds(), 0, 4));

		$this->assertEquals([$dateFourth, 1, $dateFourth, 1], $this->lossDates($eContract, $eProducer), 'une souscription : les panneaux ne datent pas la perte de son dernier panier');

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Hugo'), $eProduct, $ePoint, $cDistribution, array_slice($cDistribution->getIds(), 0, 6));

		$this->assertEquals([$dateSixth, 2, $dateSixth, 2], $this->lossDates($eContract, $eProducer), 'deux souscriptions : les panneaux ne datent pas la perte du dernier panier de la plus tardive');

		$eProducerEmpty = $this->link($this->structureSecond);

		$this->connect(self::USER);

		$dataEmpty = $this->viewData('amap/producer:archive', ['id' => $eProducerEmpty['id']]);

		$this->connect($this->userProducer);

		$dataEmptyLeave = $this->readLeave($eProducerEmpty);

		$this->assertEquals([NULL, 0, NULL, 0], [$dataEmpty->e['deliveringUntil'], $dataEmpty->e['cSubscriptionRunning']->count(), $dataEmptyLeave->e['deliveringUntil'], $dataEmptyLeave->subscriptions], 'sans souscription, un panneau date la perte');

	}

	public function testACanceledDeliveryOwesNothing(): void {

		$this->assertCanceledLastBasketOwesNothing(function(Distribution $eDistribution, Producer $eProducer) {

			// Écriture directe de l'état que `DistributionHolderLib::cancelDelivery()` pose, sans son
			// panneau ni ses ventes : `build()` n'y jugerait que le mot aux adhérents, que ce cas
			// n'éprouve pas, et l'annulation laisse la ligne du panier en `KEPT`, comme ici.
			DistributionHolder::model()
				->whereDistribution($eDistribution)
				->whereProducer($eProducer)
				->update(['status' => DistributionHolder::CANCELED]);

		}, 'livraison annulée par le producteur');

	}

	public function testACanceledDistributionOwesNothing(): void {

		$this->assertCanceledLastBasketOwesNothing(function(Distribution $eDistribution, Producer $eProducer) {

			// Écriture directe de l'état que `DistributionLib::cancelCollection()` pose sur la date, sans
			// ses ventes : aucune propriété postée n'y passe par `build()`, et la ligne du panier reste
			// `KEPT`, comme après le geste du bureau.
			Distribution::model()
				->whereId($eDistribution['id'])
				->update(['status' => Distribution::CANCELED]);

		}, 'distribution annulée par le bureau');

	}

	/**
	 * Le dernier panier d'une souscription gardée tombe sur une date annulée : le producteur retiré ne
	 * livre plus rien dès le lendemain de l'avant-dernier.
	 */
	private function assertCanceledLastBasketOwesNothing(\Closure $cancel, string $case): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , $eSubscription, $cDistribution] = $this->retireScene(dates: 6);

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$eProducer = $this->producer($eContract);

		$dateFifth = $this->getDeliveryDate($this->nth($cDistribution, 4));
		$dateSixth = $this->getDeliveryDate($this->nth($cDistribution, 5));

		$this->setClock(date('Y-m-d', strtotime($dateFifth.' +1 day')).' 08:00:00');

		$this->assertTrue(ProducerLib::getDeliveringByAmap($eStructureAmap)->offsetExists($eProducer['id']), 'témoin ('.$case.') : avant l\'annulation, le sixième panier ne retient pas le producteur');
		$this->assertEquals($dateSixth, $this->deliveringUntil($eProducer), 'témoin ('.$case.') : « Livre encore jusqu\'au » ne dit pas le sixième panier');

		$cancel($this->nth($cDistribution, 5), $eProducer);

		$this->assertFalse(ProducerLib::getDeliveringByAmap($eStructureAmap)->offsetExists($eProducer['id']), $case.' : le producteur retiré livre encore un panier qui ne part plus');
		$this->assertEquals(NULL, $this->deliveringUntil($eProducer), $case.' : l\'onglet des retirés dit encore une livraison');
		$this->assertFalse(ProducerLib::getByProducer($this->getStructure($this->structureFirst))->offsetExists($eProducer['id']), $case.' : la ferme garde l\'AMAP où elle ne livre plus rien');

	}

	public function testAPostponedBasketStaysOnTheHostSheet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , $eSubscription, $cDistribution] = $this->retireScene(dates: 7);

		$eDistributionAbsent = $this->nth($cDistribution, 3);
		$eDistributionSeventh = $this->nth($cDistribution, 6);
		$eDistributionHost = $cDistribution->last();

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistributionAbsent)
			->get();

		// Écriture directe de l'absence et de son report, comme `DistributionPreparationTest` : le geste
		// `absent()` exige une date d'accueil choisie dans un formulaire, contrôle que `build()` aurait
		// fait et que ce décor n'éprouve pas, la date d'accueil appartenant au contrat par construction.
		$eSubscriptionDistribution['status'] = SubscriptionDistribution::ABSENT;
		$eSubscriptionDistribution['postponedTo'] = $eDistributionHost;

		SubscriptionDistributionLib::update($eSubscriptionDistribution, ['status', 'postponedTo']);

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$eProducer = $this->producer($eContract);

		$this->assertTrue(SheetLib::getProducers($eStructureAmap, $eDistributionHost)->offsetExists($eProducer['id']), 'le panier reporté chez le producteur retiré disparaît de la feuille de sa date d\'accueil');
		$this->assertEquals($this->getDeliveryDate($eDistributionHost), $this->deliveringUntil($eProducer), '« Livre encore jusqu\'au » ne dit pas la date d\'accueil du panier reporté');

		$this->setClock(date('Y-m-d', strtotime($this->getDeliveryDate($eDistributionSeventh).' +1 day')).' 08:00:00');

		$this->assertTrue(ProducerLib::getDeliveringByAmap($eStructureAmap)->offsetExists($eProducer['id']), 'après la dernière date engagée, le panier reporté ne retient plus le producteur');

		// Contre-épreuve : déduit, le panier n'est plus reporté nulle part et garde sa date pour la trace.
		$eSubscriptionDistribution['status'] = SubscriptionDistribution::DEDUCTED;

		SubscriptionDistributionLib::update($eSubscriptionDistribution, ['status']);

		$this->assertFalse(SheetLib::getProducers($eStructureAmap, $eDistributionHost)->offsetExists($eProducer['id']), 'un panier déduit garde le producteur retiré sur la feuille de sa date d\'accueil');
		$this->assertFalse(ProducerLib::getDeliveringByAmap($eStructureAmap)->offsetExists($eProducer['id']), 'un panier déduit retient encore le producteur');

	}

	public function testAPostponedBasketOutOfContractOwesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eSubscription, $eDistributionOrigin, $eDistributionHost] = $this->postponedScene();

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$eProducer = $this->producer($eContract);

		$this->assertOwing($eStructureAmap, $eProducer, $eDistributionHost, 'témoin');

		// Écriture directe de l'état que `DistributionLib::cancelCollection()` pose sur la date, sans ses
		// ventes, comme `testACanceledDistributionOwesNothing()` : aucune propriété postée n'y passe par
		// `build()`, et la ligne reportée garde sa date d'accueil, comme après le geste du bureau.
		Distribution::model()
			->whereId($eDistributionOrigin['id'])
			->update(['status' => Distribution::CANCELED]);

		$this->assertNotOwing($eStructureAmap, $eProducer, 'date d\'origine annulée par le bureau');

		// La date rétablie rend le panier à la date d'accueil, et la dette avec lui. Même écriture directe,
		// pour la même raison : le rétablissement ne poste rien que `build()` jugerait.
		Distribution::model()
			->whereId($eDistributionOrigin['id'])
			->update(['status' => Distribution::ACTIVE]);

		$this->assertOwing($eStructureAmap, $eProducer, $eDistributionHost, 'date d\'origine rétablie');

		// Écriture directe de l'état que `DistributionHolderLib::cancelDelivery()` pose, comme
		// `testACanceledDeliveryOwesNothing()` : `build()` n'y jugerait que le mot aux adhérents.
		DistributionHolder::model()
			->whereDistribution($eDistributionOrigin)
			->whereProducer($eProducer)
			->update(['status' => DistributionHolder::CANCELED]);

		$this->assertNotOwing($eStructureAmap, $eProducer, 'livraison d\'origine annulée par le producteur');

		// Une livraison reportée par le producteur reste au contrat (`DistributionHolder::getInContractSql()`) :
		// ses paniers sont servis ailleurs sans rien changer à ce qui est dû. Écriture directe de l'état,
		// le report du producteur déplaçant les paniers retenus et non l'absence que ce cas éprouve.
		DistributionHolder::model()
			->whereDistribution($eDistributionOrigin)
			->whereProducer($eProducer)
			->update(['status' => DistributionHolder::POSTPONED]);

		$this->assertOwing($eStructureAmap, $eProducer, $eDistributionHost, 'livraison d\'origine reportée par le producteur');

	}

	public function testAPostponedBasketOutOfPeriodOwesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eSubscription, $eDistributionOrigin, $eDistributionHost] = $this->postponedScene();

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$eProducer = $this->producer($eContract);

		$this->assertOwing($eStructureAmap, $eProducer, $eDistributionHost, 'témoin (période)');

		// Écriture directe d'un début de contrat posé après la date d'origine, qu'aucune page du produit
		// ne fabrique sur un contrat souscrit : `build()` le refuserait, et c'est la borne que la feuille
		// applique (`SubscriptionDistributionLib::applyInContract()`) que ce cas éprouve.
		Contract::model()
			->whereId($eContract['id'])
			->update(['startAt' => date('Y-m-d', strtotime($this->getDeliveryDate($eDistributionOrigin).' +1 day'))]);

		$this->assertNotOwing($eStructureAmap, $eProducer, 'date d\'origine hors de la période du contrat');

	}

	/**
	 * La borne haute de la période, que `testAPostponedBasketOutOfPeriodOwesNothing()` ne pose pas :
	 * une fin de contrat placée avant la date d'origine sort la ligne reportée du contrat.
	 */
	public function testAPostponedBasketAfterThePeriodOwesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eSubscription, $eDistributionOrigin, $eDistributionHost] = $this->postponedScene();

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$eProducer = $this->producer($eContract);

		$this->assertOwing($eStructureAmap, $eProducer, $eDistributionHost, 'témoin (fin de période)');

		// Une fin de contrat posée la veille de la date d'origine, par écriture directe : aucune page
		// n'écrit la période d'un contrat qui n'est plus un brouillon (`Contract::acceptUpdatePeriod()`).
		// `build()` n'y vérifierait que l'ordre des deux bornes, que cette fin garde, et ne refuserait
		// donc rien. Le Lib n'est pas pris pour la même raison : `ContractLib::update()` ne reçoit
		// `endAt` que de cette page fermée, et les échéances qu'il y recalcule ne répondraient à aucun
		// geste du produit.
		Contract::model()
			->whereId($eContract['id'])
			->update(['endAt' => date('Y-m-d', strtotime($this->getDeliveryDate($eDistributionOrigin).' -1 day'))]);

		$this->assertNotOwing($eStructureAmap, $eProducer, 'date d\'origine après la fin du contrat');

	}

	public function testAPostponedBasketOutOfContractLetsTheFarmLeave(): void {
		$this->assertLeavesWithPostponedBasket(TRUE);
	}

	public function testAPostponedBasketInContractKeepsTheFarm(): void {
		$this->assertLeavesWithPostponedBasket(FALSE);
	}

	/**
	 * Le retrait d'un producteur dont il ne reste qu'un panier reporté : la ferme garde son espace AMAP
	 * et son partage de boutique si la ligne d'origine est au contrat, les perd sinon (`archive()`).
	 */
	private function assertLeavesWithPostponedBasket(bool $withdrawn): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eSubscription, $eDistributionOrigin] = $this->postponedScene();

		$eShop = $this->shop($eStructureAmap);

		if($this->assertDecorPresent($this->countShares($eShop) === 1 and $this->hasAmap(), 'une ferme dans le partage de la boutique, son espace AMAP ouvert') === FALSE) {
			return;
		}

		if($withdrawn) {

			// Même écriture directe que `testAPostponedBasketOutOfContractOwesNothing()`.
			Distribution::model()
				->whereId($eDistributionOrigin['id'])
				->update(['status' => Distribution::CANCELED]);

		}

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$case = $withdrawn ? 'date d\'origine annulée' : 'témoin, date d\'origine au contrat';

		$this->assertEquals($withdrawn === FALSE, $this->hasAmap(), $case.' : l\'espace AMAP de la ferme ne suit pas ce qu\'elle doit');
		$this->assertEquals($withdrawn ? 0 : 1, $this->countShares($eShop), $case.' : le partage de la boutique ne suit pas ce que la ferme doit');

	}

	public function testAHostDateWithoutBasketInContractLeavesTheRetiredProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertHostDateAfterCancel(TRUE);

	}

	public function testAHostDateWithABasketInContractKeepsTheRetiredProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertHostDateAfterCancel(FALSE);

	}

	/**
	 * Le bureau annule le 4e sans report, ou le laisse (témoin), puis retire Anatole : la date d'accueil
	 * n'a plus que le report pour la retenir, et ne retient Anatole que si la ligne d'origine est au
	 * contrat, comme la feuille ne sert le panier qu'alors.
	 */
	private function assertHostDateAfterCancel(bool $withdrawn): void {

		[$eStructureAmap, $eContract, $eSubscription, , $eDistributionOrigin, $eDistributionHost] = $this->hostDateScene(cancel: TRUE);

		if($withdrawn) {
			$this->cancelOrigin($eSubscription, $eDistributionOrigin, $eDistributionHost);
		}

		$this->archive($eContract, []);

		$this->assertHostDate($withdrawn === FALSE, $eStructureAmap, $this->producer($eContract), $eDistributionHost, $withdrawn ? 'date d\'origine annulée' : 'témoin, date d\'origine au contrat');

	}

	public function testAHostDateWithoutBasketInContractIsNoLongerHeld(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eSubscription, , $eDistributionOrigin, $eDistributionHost] = $this->hostDateScene(cancel: TRUE);

		$this->assertEquals(0, $this->archivePanel($eContract)->holds, 'témoin : le panneau de retrait compte une date que le panier reporté au contrat retient');

		$this->cancelOrigin($eSubscription, $eDistributionOrigin, $eDistributionHost);

		$this->assertEquals(1, $this->archivePanel($eContract)->holds, 'le panneau de retrait ne compte pas la date d\'accueil d\'un panier hors contrat parmi celles que Anatole ne tiendra plus');

	}

	public function testTheLostDateIsDatedInBothPanels(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eSubscription, , $eDistributionOrigin, $eDistributionHost] = $this->hostDateScene(cancel: TRUE);

		$this->cancelOrigin($eSubscription, $eDistributionOrigin, $eDistributionHost);

		$data = $this->archivePanel($eContract);

		$this->assertEquals([1, $this->getDeliveryDate($eDistributionHost)], [$data->holds, $data->holdsFrom], 'le panneau de retrait ne date pas la perte par la date d\'accueil, seule date sans souscription');

		$eProducer = $this->producer($eContract);

		$this->connect($this->userProducer);

		$dataLeave = $this->readLeave($eProducer);

		$this->connect(self::USER);

		$this->assertEquals([1, $this->getDeliveryDate($eDistributionHost)], [$dataLeave->holds, $dataLeave->holdsFrom], 'le panneau de départ ne date pas la perte par la date d\'accueil');

	}

	public function testAHostDateOfAPostponedDeliveryKeepsTheRetiredProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , $eDistributionOrigin, $eDistributionHost] = $this->hostDateScene(cancel: TRUE);

		$this->archive($eContract, []);

		$eProducer = $this->producer($eContract);

		// Même écriture directe que `testAPostponedBasketOutOfContractOwesNothing()`, pour la même raison :
		// une livraison reportée par le producteur reste au contrat, et l'absence reportée de Gisèle avec.
		DistributionHolder::model()
			->whereDistribution($eDistributionOrigin)
			->whereProducer($eProducer)
			->update(['status' => DistributionHolder::POSTPONED]);

		$this->assertHostDate(TRUE, $eStructureAmap, $eProducer, $eDistributionHost, 'livraison d\'origine reportée par le producteur');

	}

	public function testAHostDateOutOfPeriodLeavesTheRetiredProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , $eDistributionOrigin, $eDistributionHost] = $this->hostDateScene(cancel: TRUE);

		$this->archive($eContract, []);

		// Même écriture directe que `testAPostponedBasketOutOfPeriodOwesNothing()`, pour la même raison.
		Contract::model()
			->whereId($eContract['id'])
			->update(['startAt' => date('Y-m-d', strtotime($this->getDeliveryDate($eDistributionOrigin).' +1 day'))]);

		$this->assertHostDate(FALSE, $eStructureAmap, $this->producer($eContract), $eDistributionHost, 'date d\'origine hors de la période du contrat');

	}

	public function testAHostDateWithItsOwnBasketKeepsTheRetiredProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eSubscription, , $eDistributionOrigin, $eDistributionHost] = $this->hostDateScene(cancel: FALSE);

		$this->cancelOrigin($eSubscription, $eDistributionOrigin, $eDistributionHost);

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$this->assertHostDate(TRUE, $eStructureAmap, $this->producer($eContract), $eDistributionHost, 'date d\'accueil où Gisèle a son propre panier');

	}

	public function testACanceledDateWithAKeptBasketStaysWithTheRetiredProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , $eSubscription, $cDistribution] = $this->retireScene();

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$eDistribution = $this->nth($cDistribution, 4);

		// Même écriture directe que `testACanceledDistributionOwesNothing()`, pour la même raison.
		Distribution::model()
			->whereId($eDistribution['id'])
			->update(['status' => Distribution::CANCELED]);

		$this->assertTrue(in_array($eDistribution['id'], DistributionHolderLib::getDistributionIdsByProducer($this->producer($eContract), [DistributionHolder::ACTIVE]), TRUE), 'une date annulée où Gisèle garde sa ligne sort du calendrier du producteur retiré : la borne du report vise aussi la ligne de la date');

	}

	public function testAHostDateStaysLockedForTheActiveProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eSubscription, $cDistribution, $eDistributionOrigin, $eDistributionHost] = $this->hostDateScene(cancel: TRUE);

		$this->cancelOrigin($eSubscription, $eDistributionOrigin, $eDistributionHost);

		$eProducer = $this->producer($eContract);

		$this->assertEquals([$eDistributionHost['id'] => DistributionHolder::ACTIVE], array_intersect_key(DistributionHolderLib::getLockedByProducer($eProducer), [$eDistributionHost['id'] => TRUE]), 'la date d\'accueil d\'une date d\'origine annulée ne se verrouille plus dans « Choisir les dates »');

		$this->hold($eProducer, $cDistribution, ...iterator_to_array($cDistribution->find(fn(Distribution $eDistribution) => $eDistribution->is($eDistributionHost) === FALSE), FALSE));

		$this->assertTrue(in_array($eDistributionHost['id'], DistributionHolderLib::getDistributionIdsByProducer($this->producer($eContract), [DistributionHolder::ACTIVE]), TRUE), 'les dates choisies sans elle retirent à Anatole la date d\'accueil');

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doRestoreCollection', ['ids' => [$eDistributionOrigin['id']]]), 'le rétablissement de la date d\'origine est refusé');

		$this->assertTrue(SheetLib::getRow(DistributionLib::getById($eDistributionHost['id']), $this->producer($eContract), $eSubscription['id'])->notEmpty(), 'la date d\'origine rétablie, la feuille de la date d\'accueil ne sert pas le panier reporté');

	}

	/**
	 * Gisèle sur les huit dates, absente le 4e et reportée au 8e, et avec `$cancel` résiliée au 7e, ce
	 * qui retire sa ligne du 8e. Par les gestes du produit, le bureau connecté à la fin.
	 */
	private function hostDateScene(bool $cancel): array {

		[$eStructureAmap, $eContract, , $eSubscription, $cDistribution] = $this->retireScene();

		$this->tune($eContract, ['absence' => Contract::POSTPONE]);

		$eDistributionOrigin = $this->nth($cDistribution, 3);
		$eDistributionHost = $cDistribution->last();

		$this->connect($this->userProducer);

		SubscriptionDistributionLib::absent($this->lineAt($eSubscription, $eDistributionOrigin), ['postponedTo' => (string)$eDistributionHost['id']]);

		$this->connect(self::USER);

		if($cancel) {

			SubscriptionLib::cancel(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()), [
				'endAt' => $this->getDeliveryDate($this->nth($cDistribution, 6)),
				'canceledReason' => 'zzTest report hors contrat',
				'canceledBy' => Subscription::AMAP
			]);

		}

		$this->assertOriginPostponed($eSubscription, $eDistributionOrigin, $eDistributionHost);
		$this->assertEquals($cancel, $this->lineAt($eSubscription, $eDistributionHost)->empty(), 'la ligne du 8e ne suit pas la résiliation : la scène ne fabrique pas le cas');

		return [$eStructureAmap, $eContract, $eSubscription, $cDistribution, $eDistributionOrigin, $eDistributionHost];

	}

	/** Le bureau annule la date d'origine sans report, par la page : l'absence garde sa date d'accueil. */
	private function cancelOrigin(Subscription $eSubscription, Distribution $eDistributionOrigin, Distribution $eDistributionHost): void {

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doCancelCollection', ['ids' => [$eDistributionOrigin['id']]]), 'l\'annulation de la date d\'origine est refusée');

		$this->assertOriginPostponed($eSubscription, $eDistributionOrigin, $eDistributionHost);

	}

	private function assertOriginPostponed(Subscription $eSubscription, Distribution $eDistributionOrigin, Distribution $eDistributionHost): void {

		$eSubscriptionDistribution = $this->lineAt($eSubscription, $eDistributionOrigin);

		$this->assertEquals([SubscriptionDistribution::ABSENT, $eDistributionHost['id']], [$eSubscriptionDistribution['status'], $eSubscriptionDistribution['postponedTo']['id']], 'l\'absence du 4e ne pointe plus le 8e : la scène ne fabrique pas le cas');

	}

	/** La date d'accueil chez le producteur retiré, dans son calendrier et sur la feuille. */
	private function assertHostDate(bool $held, \structure\Structure $eStructureAmap, Producer $eProducer, Distribution $eDistributionHost, string $case): void {

		$this->assertEquals($held, in_array($eDistributionHost['id'], DistributionHolderLib::getDistributionIdsByProducer($eProducer, [DistributionHolder::ACTIVE]), TRUE), $case.' : la date d\'accueil ne suit pas la ligne d\'origine chez le producteur retiré');
		$this->assertEquals($held, SheetLib::getProducers($eStructureAmap, $eDistributionHost)->offsetExists($eProducer['id']), $case.' : la feuille de la date d\'accueil ne suit pas la ligne d\'origine');

	}

	private function lineAt(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

	}

	/**
	 * La souscription de Gisèle sur les quatre premières dates, l'absence de la quatrième reportée à la
	 * huitième, et l'horloge au lendemain de la quatrième : il ne reste dû que le panier reporté.
	 */
	private function postponedScene(): array {

		[$eStructureAmap, $eContract, , $eSubscription, $cDistribution] = $this->retireScene(dates: 4);

		$eDistributionOrigin = $this->nth($cDistribution, 3);
		$eDistributionHost = $cDistribution->last();

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistributionOrigin)
			->get();

		// Même écriture directe que `testAPostponedBasketStaysOnTheHostSheet()`, pour la même raison.
		$eSubscriptionDistribution['status'] = SubscriptionDistribution::ABSENT;
		$eSubscriptionDistribution['postponedTo'] = $eDistributionHost;

		SubscriptionDistributionLib::update($eSubscriptionDistribution, ['status', 'postponedTo']);

		$this->setClock(date('Y-m-d', strtotime($this->getDeliveryDate($eDistributionOrigin).' +1 day')).' 08:00:00');

		return [$eStructureAmap, $eContract, $eSubscription, $eDistributionOrigin, $eDistributionHost];

	}

	private function assertOwing(\structure\Structure $eStructureAmap, Producer $eProducer, Distribution $eDistributionHost, string $case): void {

		$this->assertTrue(ProducerLib::getDeliveringByAmap($eStructureAmap)->offsetExists($eProducer['id']), $case.' : le panier reporté au contrat ne retient pas le producteur retiré');
		$this->assertEquals($this->getDeliveryDate($eDistributionHost), $this->deliveringUntil($eProducer), $case.' : « Livre encore jusqu\'au » ne dit pas la date d\'accueil');
		$this->assertTrue(ProducerLib::getByProducer($this->getStructure($this->structureFirst))->offsetExists($eProducer['id']), $case.' : la ferme perd l\'AMAP où elle livre encore');

	}

	private function assertNotOwing(\structure\Structure $eStructureAmap, Producer $eProducer, string $case): void {

		$this->assertFalse(ProducerLib::getDeliveringByAmap($eStructureAmap)->offsetExists($eProducer['id']), $case.' : le producteur retiré livre encore un panier que la feuille ne sert plus');
		$this->assertEquals(NULL, $this->deliveringUntil($eProducer), $case.' : l\'onglet des retirés dit encore une livraison');
		$this->assertFalse(ProducerLib::getByProducer($this->getStructure($this->structureFirst))->offsetExists($eProducer['id']), $case.' : la ferme garde l\'AMAP où elle ne livre plus rien');

	}

	private function countShares(\shop\Shop $eShop): int {

		return \shop\Share::model()
			->whereShop($eShop)
			->whereStructure($this->structureFirst)
			->count();

	}

	public function testAKeptSubscriptionNoLongerChangesFormula(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , $eSubscription] = $this->retireScene();

		$eProductOther = $this->formula($eContract, 10.0);
		$this->tune($eContract, ['changeDelay' => 8]);

		$this->assertTrue($this->changeRequest($eSubscription)->acceptCreate(), 'témoin : chez un producteur actif, la souscription ne change pas de formule');

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$this->assertFalse($this->changeRequest($eSubscription)->acceptCreate(), 'chez le producteur retiré, la souscription gardée change encore de formule');

		$this->connect($this->userEmployee);

		$this->assertEquals([\NotExpectedAction::class, 'acceptCreate'], $this->executePage('amap/subscriptionRequest:doCreate', ['subscription' => $eSubscription['id'], 'product' => $eProductOther['id']]), 'l\'adhérente demande un changement de formule au producteur retiré');
		$this->assertTrue(SubscriptionRequestLib::getWaitingBySubscription($eSubscription)->empty(), 'une demande attend le producteur retiré');

	}

	public function testAKeptSubscriptionKeepsItsProduct(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , $eSubscription, $cDistribution] = $this->retireScene();

		// La veille du premier panier : rien n'est livré, la formule se change encore sur la fiche
		// chez un producteur actif.
		$this->setClock(date('Y-m-d', strtotime($this->getDeliveryDate($this->nth($cDistribution, 0)).' -1 day')).' 08:00:00');

		$eProductOther = $this->formula($eContract, 10.0);

		$this->assertTrue($this->subscription($eSubscription)->acceptUpdateProduct(), 'témoin : chez un producteur actif, la formule ne se change pas avant le premier panier');

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$this->assertFalse($this->subscription($eSubscription)->acceptUpdateProduct(), 'chez le producteur retiré, la formule de la souscription gardée se change encore');

		// Le producteur, seul à changer une formule (`Subscription::canUpdate()`) : c'est l'état qui
		// doit refuser, et non le droit.
		$this->connect($this->userProducer);

		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdateProduct'], $this->executePage('amap/subscription:doUpdateProduct', ['id' => $eSubscription['id'], 'product' => $eProductOther['id'], 'number' => '1']), 'le producteur retiré change la formule de la souscription gardée');
		$this->assertEquals($eSubscription['product']['id'], $this->subscription($eSubscription)['product']['id'], 'la formule de la souscription gardée a changé');

	}

	public function testAWaitingChangeIsNoLongerAccepted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , $eSubscription] = $this->retireScene();

		$eProductOther = $this->formula($eContract, 10.0);
		$this->tune($eContract, ['changeDelay' => 8]);

		$this->connect($this->userEmployee);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', ['subscription' => $eSubscription['id'], 'product' => $eProductOther['id']]), 'témoin : la demande de changement est refusée');

		$eSubscriptionRequest = SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

		$this->assertTrue($this->request($eSubscriptionRequest)->acceptAccept(), 'témoin : chez un producteur actif, le changement ne s\'accepte pas');
		$this->assertEquals([TRUE, TRUE], $this->producerCard($eContract), 'témoin : chez un producteur actif, la carte de la demande n\'offre pas l\'accord et le refus');

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$this->assertFalse($this->request($eSubscriptionRequest)->acceptAccept(), 'chez le producteur retiré, le changement qui attendait s\'accepte encore');
		$this->assertEquals([FALSE, TRUE], $this->producerCard($eContract), 'chez le producteur retiré, la carte de la demande n\'offre pas le refus seul');

		$this->connect($this->userProducer);

		$this->assertEquals([\NotExpectedAction::class, 'acceptAccept'], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'le producteur retiré accepte le changement');
		$this->assertEquals(SubscriptionRequest::WAITING, $this->request($eSubscriptionRequest)['status'], 'le changement refusé à l\'accord n\'attend plus');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doRefuse', ['id' => $eSubscriptionRequest['id'], 'refusedReason' => 'Retiré de l\'AMAP']), 'le producteur retiré ne peut plus refuser le changement');
		$this->assertEquals(SubscriptionRequest::REFUSED, $this->request($eSubscriptionRequest)['status'], 'le changement n\'est pas refusé');

	}

	public function testAKeptSubscriptionNoLongerInvites(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , $eSubscription] = $this->retireScene();

		$this->assertTrue(SubscriptionInvitationLib::getNew($this->subscription($eSubscription))->acceptCreate(), 'témoin : chez un producteur actif, le titulaire n\'invite pas de second adhérent');

		$this->archive($eContract, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$this->assertFalse(SubscriptionInvitationLib::getNew($this->subscription($eSubscription))->acceptCreate(), 'chez le producteur retiré, le titulaire invite encore un second adhérent');

		$this->connect($this->userEmployee);

		$this->assertEquals([\NotExpectedAction::class, 'acceptCreate'], $this->executePage('amap/subscriptionInvitation:doCreate', ['subscription' => $eSubscription['id'], 'email' => 'zzinvite-retrait@example.org', 'pickup' => SubscriptionInvitation::ALTERNATE]), 'le titulaire invite un second adhérent chez le producteur retiré');
		$this->assertTrue(SubscriptionInvitationLib::getRunningBySubscription($eSubscription)->empty(), 'une invitation part chez le producteur retiré');

	}

	/**
	 * Le départ voulu par la ferme prévient le bureau, une fois, à l'adresse de l'AMAP, sur une scène
	 * où elle livre encore une souscription, où deux dates ne l'attendent plus et où un référent n'a
	 * plus de producteur à suivre. Le bureau qui répond écrit à la ferme. `archive()` seul, appelé
	 * par le retrait du bureau et la fermeture (`CloseLib`), ne prévient personne : tout envoi du départ
	 * passe par `notifyLeave()`, qui pose `mailsNotified`.
	 */
	public function testTheLeaveNotifiesTheBureau(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomer] = $this->retireScene(6);

		$eProducer = $this->producer($eContract);
		$eUserReferent = $this->getUser($eCustomer['user']['id']);

		// Sans `build()` : l'étape `designable` relit les adhérents qui ont un compte, et la scène vient de
		// poser Gisèle avec le sien.
		ReferentLib::create(new Referent(['producer' => $eProducer, 'user' => $eUserReferent]));

		$eProducerSecond = $this->link($this->structureSecond);

		ProducerLib::archive($eProducerSecond);

		$this->assertFalse($eProducerSecond->offsetExists('mailsNotified'), 'un retrait sans départ de la ferme prévient le bureau');

		$this->assertEquals(
			[1, 2, [$eUserReferent['id']]],
			[SubscriptionLib::countRunningByProducer($eProducer), DistributionHolderLib::countUpcomingUnservedByProducer($eProducer), ReferentLib::getLastByProducer($eProducer)->getIds()],
			'témoin : la scène ne porte pas une souscription en cours, deux dates où personne n\'attend le producteur et un référent qui le suit seul'
		);

		$this->connect($this->userProducer);

		$data = $this->leave($eProducer, 'amap');

		$this->assertEquals([$eStructureAmap['legalEmail']], array_column($data->e['mailsNotified'] ?? [], 0), 'le départ de la ferme ne prévient pas le bureau, une fois, à l\'adresse de l\'AMAP');

		$replyTo = \structure\StructureLib::getById($eProducer['producer']['id'])['legalEmail'];

		$this->assertTrue($replyTo !== $eStructureAmap['legalEmail'], 'témoin : la ferme et l\'AMAP de la scène ont la même adresse');
		$this->assertEquals($replyTo, $data->e['mailsNotified'][0][2], 'le bureau qui répond au départ n\'écrit pas à la ferme');

	}

	/**
	 * Les noms de la ferme, de l'AMAP et d'un référent passent dans le HTML de l'e-mail échappés, une
	 * seule fois, et la version texte les rend tels qu'ils ont été saisis.
	 */
	public function testTheLeaveMailEscapesTheNames(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract] = $this->retireScene();

		$eStructureProducer = \structure\StructureLib::getById($this->producer($eContract)['producer']['id']);
		$eStructureProducer['name'] = '<i>y</i> zzFerme';
		$eStructureAmap['name'] = '<u>z</u> zzAmap';

		$cUserReferent = new \Collection();
		$cUserReferent[] = new \user\User(['firstName' => '<b>x</b>', 'lastName' => 'zzRéférent']);

		[, $text, $html] = MailUi::getProducerLeftMail($eStructureAmap, $eStructureProducer, 0, 0, NULL, $cUserReferent);

		$this->assertEquals(
			[FALSE, FALSE, FALSE, TRUE, TRUE, TRUE, TRUE, TRUE, TRUE],
			[
				str_contains($html, '<b>x</b>'),
				str_contains($html, '<i>y</i>'),
				str_contains($html, '<u>z</u>'),
				str_contains($html, '&lt;b&gt;x&lt;/b&gt; zzRéférent'),
				str_contains($html, '&lt;i&gt;y&lt;/i&gt; zzFerme'),
				str_contains($html, '&lt;u&gt;z&lt;/u&gt; zzAmap'),
				str_contains($text, '<b>x</b> zzRéférent'),
				str_contains($text, '<i>y</i> zzFerme'),
				str_contains($text, '<u>z</u> zzAmap')
			],
			'un nom entre brut dans le HTML de l\'e-mail de départ, ou échappé dans sa version texte'
		);

	}

	/**
	 * Le panneau de départ n'annonce l'e-mail que là où `doArchive` l'envoie : à qui administre la ferme,
	 * pas à un membre du bureau qui l'ouvre sans l'administrer.
	 */
	public function testThePanelAnnouncesTheMailOnlyToTheFarm(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract] = $this->retireScene();

		$eProducer = $this->producer($eContract);

		$this->assertFalse($eProducer['producer']->canManage(), 'témoin : le propriétaire de l\'AMAP administre la ferme de la scène');

		$notifiesBureau = $this->readLeave($eProducer)->notifies;

		$this->connect($this->userProducer);

		$this->assertEquals([FALSE, TRUE], [$notifiesBureau, $this->readLeave($eProducer)->notifies], 'le panneau annonce l\'e-mail à qui ne le fera pas partir, ou le tait à la ferme');

	}

	/**
	 * Le retrait par le bureau ne prévient pas le bureau, et un membre du bureau qui n'administre pas la
	 * ferme ne la fait pas partir en postant l'origine de la ferme : le geste retire, sans e-mail.
	 */
	public function testOnlyTheFarmLeavingNotifiesTheBureau(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract] = $this->retireScene();

		$eProducer = $this->producer($eContract);
		$eProducerSecond = $this->link($this->structureSecond);

		$this->connect(self::USER);

		$this->assertFalse($eProducer['producer']->canManage(), 'témoin : le propriétaire de l\'AMAP administre la ferme de la scène');

		$dataAmap = $this->leave($eProducer, 'amap');
		$dataBureau = $this->leave($eProducerSecond, 'producer');

		$this->assertEquals(
			[Producer::ARCHIVED, Producer::ARCHIVED, FALSE, FALSE],
			[$this->producer($eContract)['status'], ProducerLib::getById($eProducerSecond['id'])['status'], $dataAmap->e->offsetExists('mailsNotified'), $dataBureau->e->offsetExists('mailsNotified')],
			'un retrait par le bureau, origine de la ferme postée ou non, prévient le bureau d\'un départ de la ferme'
		);

	}

	/**
	 * La saison de la scène, la souscription signée de Gisèle sur ses `$dates` premières dates, toutes
	 * par défaut, le brouillon de Hugo, et l'horloge sur la troisième : deux paniers livrés, les
	 * autres encore dus.
	 */
	private function retireScene(int $dates = 8): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Gisèle', $this->getUser($this->userEmployee), 'zzgisele-retrait@example.org');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution, array_slice($cDistribution->getIds(), 0, $dates));

		// Le brouillon de Hugo, posé tant que le contrat se souscrit encore.
		$eCustomerDraft = $this->customer($eStructureAmap, 'Hugo');
		$eSubscriptionDraft = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomerDraft, $eProduct, $ePoint, $cDistribution->getIds()));

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 08:00:00');

		$this->connect(self::USER);

		return [$eStructureAmap, $eContract, \selling\CustomerLib::getById($eCustomer['id']), $eSubscription, $cDistribution, $eCustomerDraft, $eSubscriptionDraft];

	}

	private function archivePanel(Contract $eContract): \stdClass {

		$this->connect(self::USER);

		return $this->viewData('amap/producer:archive', ['id' => $eContract['producer']['id']]);

	}

	/** Le retrait par la page, au nom du bureau. */
	private function archive(Contract $eContract, array $leave): void {

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/producer:doArchive', ['id' => $eContract['producer']['id'], 'origin' => 'producer', 'leave' => $leave]);

		$this->assertEquals(\RedirectAction::class, $action === NULL ? NULL : get_class($action), 'le retrait est refusé');

	}

	/**
	 * La date et le nombre de souscriptions que les panneaux de retrait puis de départ préparent :
	 * `[retrait, souscriptions, départ, souscriptions]`.
	 */
	private function lossDates(Contract $eContract, Producer $eProducer): array {

		$data = $this->archivePanel($eContract);

		$this->connect($this->userProducer);

		$dataLeave = $this->readLeave($eProducer);

		$this->connect(self::USER);

		return [$data->e['deliveringUntil'], $data->e['cSubscriptionRunning']->count(), $dataLeave->e['deliveringUntil'], $dataLeave->subscriptions];

	}

	/** Ce que le panneau de départ prépare au connecté. */
	private function readLeave(Producer $eProducer): \stdClass {
		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/producer:leave', ['id' => $eProducer['id']], 'GET'));
	}

	/** `doArchive` au nom du connecté, depuis l'écran que `$origin` nomme, et ce que la page a posé. */
	private function leave(Producer $eProducer, string $origin): \stdClass {

		$data = new \stdClass();

		$action = $this->executePageAction('amap/producer:doArchive', ['id' => $eProducer['id'], 'origin' => $origin], data: $data);

		$this->assertEquals(\RedirectAction::class, $action === NULL ? NULL : get_class($action), 'le geste depuis l\'écran '.$origin.' est refusé');

		return $data;

	}

	/** Ce que l'onglet des retirés dit après « Livre encore jusqu'au », `NULL` quand il se tait. */
	private function deliveringUntil(Producer $eProducer): ?string {

		$cProducer = new \Collection([$eProducer['id'] => $eProducer]);

		ProducerLib::fillDeliveringUntil($cProducer);

		return $eProducer['deliveringUntil'];

	}

	/** La demande de changement que la fiche de l'adhérente prépare, sur la souscription relue. */
	private function changeRequest(Subscription $eSubscription): SubscriptionRequest {
		return SubscriptionRequestLib::getNewChange($this->subscription($eSubscription));
	}

	private function subscription(Subscription $eSubscription): Subscription {
		return SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
	}

	private function request(SubscriptionRequest $eSubscriptionRequest): SubscriptionRequest {
		return SubscriptionRequestLib::getById($eSubscriptionRequest['id'], SubscriptionRequest::getSelection());
	}

	/** Ce que la carte de la demande offre au producteur sur son accueil AMAP : l'accord, le refus. */
	private function producerCard(Contract $eContract): array {

		$this->connect($this->userProducer);

		$h = new SubscriptionRequestUi()->getProducerDecks(SubscriptionRequestLib::getWaitingByProducer($eContract['producer']));

		return [
			str_contains($h, 'subscriptionRequest:doAccept'),
			str_contains($h, 'subscriptionRequest:refuse')
		];

	}

	private function hasAmap(): bool {
		return \structure\Feature::model()->select('hasAmap')->whereStructure($this->structureFirst)->getValue('hasAmap');
	}

}
?>
