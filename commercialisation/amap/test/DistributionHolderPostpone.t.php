<?php
namespace amap;

/**
 * Le producteur, ou le bureau, reporte la livraison d'un producteur sur une autre distribution de
 * l'AMAP (planche « Reporter une livraison », validée le 25/11 ; Q1 à Q6).
 *
 * Ce qui s'y prouve :
 * 1. le panneau propose les distributions actives d'après le jour quitté, celles que le producteur
 *    tient en tête, puis celles où il n'a aucune désignation, et jamais une date où sa désignation
 *    a une histoire ; un producteur retiré ne voit que les dates qu'il tient ;
 * 2. le report garde la date au contrat et le montant, et chaque panier part à la date d'accueil ;
 * 3. une date que le producteur ne tient pas reçoit sa désignation ;
 * 4. la vente du jour quitté est annulée, et le panier entre dans la vente du jour d'accueil, ou,
 *    faute de vente, la passe des ventes le sert ;
 * 5. une date absente, hors de la liste ou retirée depuis le panneau se refuse sans rien écrire, et
 *    un second geste lu avant le premier aussi ;
 * 6. le producteur prévient les adhérents et le bureau, le bureau les adhérents et le producteur, et
 *    seule la livraison du producteur choisi bouge ;
 * 7. une date annulée après le report de ses paniers, dans les onglets de l'écran des distributions,
 *    sait où ils sont partis.
 *
 * Aucun courriel ne part : `MailSetting::$devSendOnly` est vidé, et `SendLib::send()` rend la main
 * en dev pour toute adresse qui n'y est pas.
 *
 * Décor : `SubscriptionFixtureTest`, une saison réglée par la cagnotte en déduction.
 *
 * Lancement : dev/test package=amap file=DistributionHolderPostpone
 */
class DistributionHolderPostponeTest extends SubscriptionFixtureTest {

	private \structure\Structure $sceneAmap;

	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

		\mail\MailSetting::$devSendOnly = [];

	}

	public function testThePanelProposesTheLaterDatesHeldFirst(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->postponeScene('Camille', free: 6, canceled: 7);

		$eDistributionHolder = $this->read($eContract, $this->nth($cDistribution, 3));

		$expected = [];

		foreach([4, 5, 8, 9, 10, 11, 6] as $position) {
			$expected[] = $this->nth($cDistribution, $position)['id'];
		}

		$this->assertEquals($expected, array_keys($eDistributionHolder['cDistributionHost']->getArrayCopy()), 'le panneau ne propose pas les dates d\'après, tenues en tête, sans la date annulée');
		$this->assertFalse($eDistributionHolder['cDistributionHost'][$this->nth($cDistribution, 6)['id']]['held'], 'la date sans désignation passe pour tenue');

		// Un retiré ne reçoit plus de désignation neuve (`Contract::acceptCreate()`).
		Producer::model()->update($eContract['producer'], ['status' => Producer::ARCHIVED]);
		// La page lit les producteurs de la structure par une mémoïsation du processus.
		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$eDistributionHolderRetired = $this->read($eContract, $this->nth($cDistribution, 3));

		$this->assertFalse($eDistributionHolderRetired['cDistributionHost']->offsetExists($this->nth($cDistribution, 6)['id']), 'un producteur retiré se voit proposer une date qu\'il ne tient pas');

	}

	public function testThePostponeKeepsTheAmountAndMovesTheBaskets(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution, $eCustomer] = $this->postponeScene('Lea');

		$eDistribution = $this->nth($cDistribution, 3);
		$eDistributionHost = $this->nth($cDistribution, 5);

		$due = $this->due($eSubscription);

		$eDistributionHolder = $this->read($eContract, $eDistribution, $eDistributionHost);

		$this->assertEquals([$eSubscription['id'] => 2.0], array_map(fn(array $received) => $received['number'], $eDistributionHolder['received']), 'le panneau ne dit pas les deux paniers du jour choisi');

		$sent = DistributionHolderLib::postponeDelivery($eDistributionHolder, ['postponedTo' => $eDistributionHost['id'], 'message' => 'Grêle sur les serres.'], 'producer');

		$eDistributionHolderWritten = $this->holder($eContract, $eDistribution);

		$this->assertEquals([DistributionHolder::POSTPONED, 'Grêle sur les serres.'], [$eDistributionHolderWritten['status'], $eDistributionHolderWritten['message']], 'la livraison n\'est pas reportée avec son mot');
		$this->assertEquals($eDistributionHost['id'], $this->lineOf($eSubscription, $eDistribution)['postponedTo']['id'] ?? NULL, 'le panier ne part pas à la date choisie');
		$this->assertEquals($due, $this->due($eSubscription), 'le report change ce que la souscription doit');

		$this->assertEquals(2, $sent, 'un e-mail ne part pas à l\'adhérent et un au bureau');
		$this->assertEquals([$eCustomer['email'], $this->sceneAmap['legalEmail']], array_column($eDistributionHolder['mailsNotified'], 0), 'les e-mails ne vont pas à l\'adhérent puis au bureau');
		$this->assertTrue(str_contains($eDistributionHolder['mailsNotified'][0][1][1], 'Grêle sur les serres.'), 'l\'e-mail ne porte pas le mot du producteur');

	}

	public function testADateNotHeldReceivesTheDesignation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->postponeScene('Malo', free: 6);

		$eDistributionHost = $this->nth($cDistribution, 6);

		$this->assertTrue($this->holder($eContract, $eDistributionHost)->empty(), 'témoin : le producteur tient déjà la date');

		$due = $this->due($eSubscription);

		DistributionHolderLib::postponeDelivery($this->read($eContract, $this->nth($cDistribution, 3)), ['postponedTo' => $eDistributionHost['id']], 'producer');

		$this->assertEquals(DistributionHolder::ACTIVE, $this->holder($eContract, $eDistributionHost)['status'] ?? NULL, 'la date d\'accueil ne reçoit pas la désignation qui sert le panier');
		$this->assertEquals($due, $this->due($eSubscription), 'le report sur une date non tenue change ce que la souscription doit');

		// Effet assumé au plan, celui de la date d'après du report retiré : la date entre au contrat
		// pour qui souscrit ensuite, la souscription signée garde ses dates.
		$this->assertTrue(ContractLib::getDistributionsByContract($eContract)->offsetExists($eDistributionHost['id']), 'la date d\'accueil n\'entre pas au contrat pour qui souscrit ensuite');
		$this->assertTrue(SubscriptionDistribution::model()->whereSubscription($eSubscription)->whereDistribution($eDistributionHost)->get()->empty(), 'le report a ajouté une date à la souscription signée');

	}

	/**
	 * La vente du 17 pour un panier déjà vendu (recommandation du plan) : la vente du jour quitté est
	 * annulée, et le panier entre dans celle que l'adhérent a déjà le jour d'accueil, sur sa ligne.
	 */
	public function testTheBasketJoinsTheSaleOfTheHostDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->postponeScene('Ines');

		$eDistribution = DistributionLib::getById($this->nth($cDistribution, 3)['id']);
		$eDistributionHost = DistributionLib::getById($this->nth($cDistribution, 5)['id']);
		$eProducer = $this->producer($eContract);

		SaleLib::createByDistribution($eProducer, $eDistribution);
		SaleLib::createByDistribution($eProducer, $eDistributionHost);

		$this->assertEquals(1.0, $this->itemNumber($eSubscription, $eDistributionHost), 'témoin : la vente du jour d\'accueil ne porte pas un panier');

		$due = $this->due($eSubscription);

		DistributionHolderLib::postponeDelivery($this->read($eContract, $eDistribution), ['postponedTo' => $eDistributionHost['id']], 'producer');

		$this->assertEquals(\selling\Sale::CANCELED, $this->saleOf($eSubscription, $eDistribution)['preparationStatus'], 'la vente du jour quitté n\'est pas annulée');
		$this->assertEquals(2.0, $this->itemNumber($eSubscription, $eDistributionHost), 'le panier n\'entre pas dans la vente du jour d\'accueil');
		$this->assertTrue($this->missing($eProducer, $eDistributionHost)->empty(), 'la passe des ventes servirait une seconde fois le panier déjà vendu');
		$this->assertEquals($due, $this->due($eSubscription), 'le panier vendu le jour d\'accueil sort du montant');

	}

	public function testWithoutASaleThePassServesTheBasket(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->postponeScene('Hugo');

		$eDistribution = DistributionLib::getById($this->nth($cDistribution, 3)['id']);
		$eDistributionHost = $this->nth($cDistribution, 5);
		$eProducer = $this->producer($eContract);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$due = $this->due($eSubscription);

		DistributionHolderLib::postponeDelivery($this->read($eContract, $eDistribution), ['postponedTo' => $eDistributionHost['id']], 'producer');

		$moved = $this->lineOf($eSubscription, $eDistribution)['id'];

		$this->assertTrue($this->missing($eProducer, $eDistributionHost)->contains(fn(SubscriptionDistribution $e) => $e['id'] === $moved), 'la passe des ventes du jour d\'accueil ne sert pas le panier reporté');
		$this->assertEquals($due, $this->due($eSubscription), 'le panier reporté sans vente sort du montant');

	}

	public function testAPostedDateIsReadInTheList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->postponeScene('Rose');

		$eDistribution = $this->nth($cDistribution, 3);

		$this->assertEquals('DistributionHolder::postponedTo.missing', $this->failOf(fn() => DistributionHolderLib::postponeDelivery($this->read($eContract, $eDistribution), ['postponedTo' => ''], 'producer')), 'une date absente n\'est pas refusée');
		$this->assertEquals('DistributionHolder::postponedTo.check', $this->failOf(fn() => DistributionHolderLib::postponeDelivery($this->read($eContract, $eDistribution), ['postponedTo' => $this->nth($cDistribution, 2)['id']], 'producer')), 'une date d\'avant est acceptée');
		$this->assertEquals('DistributionHolder::postponedTo.check', $this->failOf(fn() => DistributionHolderLib::postponeDelivery($this->read($eContract, $eDistribution), ['postponedTo' => $eDistribution['id']], 'producer')), 'le jour quitté est accepté');

		// Une date où la désignation du producteur a une histoire, ici annulée, n'est pas proposée.
		$eDistributionCanceled = $this->nth($cDistribution, 6);
		$action = $this->executePageAction('amap/index:cancelDelivery', ['id' => $eContract['producer']['producer']['id'], 'producer' => $eContract['producer']['id'], 'distribution' => $eDistributionCanceled['id']], 'GET');
		DistributionHolderLib::cancelDelivery(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eDistributionHolder, ['message' => '']);

		$this->assertEquals('DistributionHolder::postponedTo.check', $this->failOf(fn() => DistributionHolderLib::postponeDelivery($this->read($eContract, $eDistribution), ['postponedTo' => $eDistributionCanceled['id']], 'producer')), 'une date où la livraison est annulée est acceptée');

		$this->assertEquals(DistributionHolder::ACTIVE, $this->holder($eContract, $eDistribution)['status'], 'un refus a écrit la livraison');
		$this->assertTrue($this->lineOf($eSubscription, $eDistribution)['postponedTo']->empty(), 'un refus a déplacé le panier');

	}

	/** Le bureau annule la date d'accueil entre le panneau et l'envoi : rien ne part vers elle. */
	public function testAHostCanceledSinceThePanelIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->postponeScene('Anatole', free: 6);

		$eDistribution = $this->nth($cDistribution, 3);
		$eDistributionHost = $this->nth($cDistribution, 6);

		$eDistributionHolder = $this->read($eContract, $eDistribution);

		Distribution::model()->update($eDistributionHost, ['status' => Distribution::CANCELED]);

		$this->assertEquals('DistributionHolder::postponedTo.check', $this->failOf(fn() => DistributionHolderLib::postponeDelivery($eDistributionHolder, ['postponedTo' => $eDistributionHost['id']], 'producer')), 'le report part vers une distribution annulée');
		$this->assertTrue($this->holder($eContract, $eDistributionHost)->empty(), 'le refus a créé la désignation sur la date annulée');
		$this->assertEquals(DistributionHolder::ACTIVE, $this->holder($eContract, $eDistribution)['status'], 'le refus a écrit la livraison');

		// Le second geste lu avant le premier : la livraison est déjà reportée.
		$eDistributionHolderFirst = $this->read($eContract, $eDistribution);
		$eDistributionHolderSecond = $this->read($eContract, $eDistribution);

		DistributionHolderLib::postponeDelivery($eDistributionHolderFirst, ['postponedTo' => $this->nth($cDistribution, 4)['id']], 'producer');

		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals('DistributionHolder::postpone.changed', $this->failOf(fn() => DistributionHolderLib::postponeDelivery($eDistributionHolderSecond, ['postponedTo' => $this->nth($cDistribution, 5)['id']], 'producer')), 'un second report lu avant le premier n\'est pas refusé');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus du second report laisse une transaction ouverte');
		$this->assertEquals($this->nth($cDistribution, 4)['id'], $this->lineOf($eSubscription, $eDistribution)['postponedTo']['id'] ?? NULL, 'le second report a déplacé le panier une seconde fois');

	}

	/** Le bureau reporte la livraison d'un producteur : seule celle-ci bouge, et le producteur est prévenu. */
	public function testTheBureauPostponesAndTheProducerIsNotified(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution, $eCustomer] = $this->postponeScene('Suzanne');

		$eDistribution = $this->nth($cDistribution, 3);
		$eDistributionHost = $this->nth($cDistribution, 5);

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/distribution:postpone', ['id' => $eDistribution['id'], 'postponedTo' => $eDistributionHost['id']], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'le panneau du bureau ne s\'ouvre pas');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals($eContract['producer']['id'], $data->eDistributionHolder['producer']['id'], 'le panneau ne lit pas la livraison du producteur de la date');

		// Un producteur posté hors des livraisons de la date ne se lit pas, la livraison encore ouverte au report.
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/distribution:postpone', ['id' => $eDistribution['id'], 'producer' => $this->producer + 1000000], 'GET')[0], 'un producteur sans livraison sur la date ouvre le panneau');

		// La structure qui livre la date, rattachée aussi à une autre AMAP : `ProducerLib::getById()` lit ce
		// rattachement, et seule la livraison, cherchée par producteur et par date, le borne. Rattachée
		// ici, sous la transaction du test, pour ne dépendre d'aucune donnée de dev.
		$eProducerElsewhere = new Producer([
			'amap' => $this->getStructure($this->amapBlank),
			'producer' => $this->getStructure($eContract['producer']['producer']['id']),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducerElsewhere, $this->getUser($this->userProducer));

		$input = ['id' => $eDistribution['id'], 'producer' => $eProducerElsewhere['id'], 'postponedTo' => $eDistributionHost['id']];

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/distribution:postpone', $input, 'GET')[0], 'le producteur d\'une autre AMAP ouvre le panneau du report');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/distribution:doPostpone', $input)[0], 'le producteur d\'une autre AMAP voit sa livraison reportée');
		$this->assertEquals(DistributionHolder::ACTIVE, $this->holder($eContract, $eDistribution)['status'], 'le report posté pour une autre AMAP a touché la livraison de la date');

		$sent = DistributionHolderLib::postponeDelivery($data->eDistributionHolder, ['postponedTo' => $eDistributionHost['id']], 'amap');

		$eStructureProducer = $this->getStructure($eContract['producer']['producer']['id']);
		$recipients = array_column($data->eDistributionHolder['mailsNotified'], 0);

		$this->assertEquals(DistributionHolder::POSTPONED, $this->holder($eContract, $eDistribution)['status'], 'la livraison n\'est pas reportée par le bureau');
		$this->assertEquals(Distribution::ACTIVE, DistributionLib::getById($eDistribution['id'])['status'], 'le report du bureau a touché la distribution');
		$this->assertEquals($eDistributionHost['id'], $this->lineOf($eSubscription, $eDistribution)['postponedTo']['id'] ?? NULL, 'le panier ne part pas à la date choisie par le bureau');
		$this->assertEquals($eCustomer['email'], $recipients[0] ?? NULL, 'l\'adhérent n\'est pas prévenu du report du bureau');
		$this->assertFalse(in_array($this->sceneAmap['legalEmail'], $recipients, TRUE), 'le bureau se prévient de son propre report');
		$this->assertEquals([$eCustomer['email'], $eStructureProducer['legalEmail']], $recipients, 'le producteur n\'est pas prévenu du report du bureau, seul après l\'adhérent');
		$this->assertEquals(2, $sent, 'le report du bureau ne compte pas ses deux e-mails');

		// Le panneau resté ouvert sur la livraison qui vient d'être reportée : le producteur posté se lit
		// hors de la liste des livraisons tenues, et le refus d'état revient en alerte, à l'ouverture
		// comme au geste.
		$input = ['id' => $eDistribution['id'], 'producer' => $eContract['producer']['id'], 'postponedTo' => $eDistributionHost['id']];
		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals([\FailAction::class, 'amap\\DistributionHolder::postpone.changed'], $this->executePage('amap/distribution:postpone', $input, 'GET'), 'le panneau du bureau s\'ouvre sur une livraison déjà reportée');
		$this->assertEquals([\FailAction::class, 'amap\\DistributionHolder::postpone.changed'], $this->executePage('amap/distribution:doPostpone', $input), 'le bureau reporte deux fois la même livraison');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus d\'un second report laisse une transaction ouverte');
		$this->assertEquals(DistributionHolder::POSTPONED, $this->holder($eContract, $eDistribution)['status'], 'le refus a changé la livraison reportée');

		// La distribution annulée depuis l'ouverture du panneau : la page ne juge plus l'état de la date,
		// et l'alerte dit que le bureau l'a annulée. Écrit hors de `cancelCollection()`, seul le statut
		// compte ici.
		Distribution::model()->update($eDistribution, ['status' => Distribution::CANCELED]);

		$this->assertEquals([\FailAction::class, 'amap\\DistributionHolder::status.distributionCanceled'], $this->executePage('amap/distribution:postpone', $input, 'GET'), 'le panneau du bureau s\'ouvre sur une distribution annulée');
		$this->assertEquals([\FailAction::class, 'amap\\DistributionHolder::status.distributionCanceled'], $this->executePage('amap/distribution:doPostpone', $input), 'le bureau reporte une livraison d\'une distribution annulée');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus sur une distribution annulée laisse une transaction ouverte');
		$this->assertEquals(DistributionHolder::POSTPONED, $this->holder($eContract, $eDistribution)['status'], 'le refus sur une distribution annulée a changé la livraison');

	}

	/**
	 * La date qui suit la fiche, dont les paniers sont partis ailleurs avant son annulation : son onglet
	 * lit où ils sont partis (`DistributionHolderLib::fillDistributions()`), seule chose qu'une date
	 * annulée dit encore.
	 */
	public function testACanceledTabKnowsWhereItsBasketsWent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->postponeScene('Odile');

		$eDistribution = $this->nth($cDistribution, 1);
		$eDistributionHost = $this->nth($cDistribution, 5);

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/distribution:postpone', ['id' => $eDistribution['id'], 'postponedTo' => $eDistributionHost['id']], 'GET');
		$eDistributionHolder = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eDistributionHolder;

		DistributionHolderLib::postponeDelivery($eDistributionHolder, ['postponedTo' => $eDistributionHost['id']], 'amap');
		DistributionLib::updateStatusCollection(new \Collection([$eDistribution]), Distribution::CANCELED);

		$action = $this->executePageAction('ferme/'.$this->sceneAmap['id'].'/distributions', [], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		if($this->assertDecorPresent($data->eDistributionUnfolded->is($this->nth($cDistribution, 0)), 'la première date de la saison en fiche') === FALSE) {
			return;
		}

		$this->assertTrue($data->cDistributionComing->offsetExists($eDistribution['id']), 'la date annulée qui suit la fiche n\'a pas son onglet');
		$this->assertEquals([$eDistributionHost['id']], $data->cDistributionComing[$eDistribution['id']]['cDistributionPostponedTo']->getIds(), 'l\'onglet de la date annulée ne sait pas où ses paniers sont partis');

	}

	/**
	 * Le jour quitté reste au contrat de qui l'avait (G9-21, H1), mais ne se vend plus : une souscription
	 * signée après le report ne le retient pas, même posté, et ne le paie donc pas, puisqu'aucune passe
	 * ne la servirait ce jour-là.
	 */
	public function testASubscriptionAfterThePostponeLeavesTheDayLeft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->postponeScene('Yanis');

		$eDistribution = $this->nth($cDistribution, 3);

		DistributionHolderLib::postponeDelivery($this->read($eContract, $eDistribution), ['postponedTo' => $this->nth($cDistribution, 5)['id']], 'producer');

		$this->connect(self::USER);

		$eSubscriptionPosted = Subscription::model()
			->select(['product', 'shopPoint'])
			->whereId($eSubscription['id'])
			->get();

		$eCustomer = $this->customer($this->sceneAmap, 'Yanis-Suite', email: 'zztest.report.yanis-suite@example.org');

		$eSubscriptionAfter = $this->engage($this->sceneAmap, $eContract, $eCustomer, $eSubscriptionPosted['product'], $eSubscriptionPosted['shopPoint'], $cDistribution);

		$lines = SubscriptionDistribution::model()->whereSubscription($eSubscription)->count();
		$linesAfter = SubscriptionDistribution::model()->whereSubscription($eSubscriptionAfter)->count();

		$this->assertTrue($this->lineOf($eSubscriptionAfter, $this->nth($cDistribution, 4))->notEmpty(), 'témoin : la souscription d\'après ne retient pas la date qui suit le jour quitté');
		$this->assertTrue($this->lineOf($eSubscriptionAfter, $eDistribution)->empty(), 'la souscription d\'après retient le jour quitté, servi nulle part');
		$this->assertEquals($lines - 1, $linesAfter, 'la souscription d\'après ne retient pas toutes les autres dates');
		$this->assertEquals(round($this->due($eSubscription) / $lines * $linesAfter, 2), $this->due($eSubscriptionAfter), 'la souscription d\'après paie le jour quitté');

	}

	/**
	 * Le brouillon d'une invitation à re-souscrire que la place libre décale (`SubscriptionLib::getRenewalShift()`)
	 * se complète sur les dates qu'une souscription neuve peut prendre, sans le jour quitté.
	 */
	public function testAShiftedDraftLeavesTheDayLeft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->postponeScene('Rose');

		$eDistribution = $this->nth($cDistribution, 3);

		DistributionHolderLib::postponeDelivery($this->read($eContract, $eDistribution), ['postponedTo' => $this->nth($cDistribution, 5)['id']], 'producer');

		// Un contrat qui ne permet aucune absence demande toutes les dates qui restent
		// (`getDistributionsKeptMin()`) : le brouillon est complété de toutes celles qu'une souscription
		// neuve peut prendre.
		$eContract['absencesMax'] = 0;

		$shift = SubscriptionLib::getRenewalShift(new Subscription(['endAt' => $eContract['endAt']]), $eContract, new \Collection(), \Clock::date());

		$this->assertTrue($shift !== NULL and $shift[1]->offsetExists($this->nth($cDistribution, 4)['id']), 'témoin : le brouillon décalé ne prend pas la date qui suit le jour quitté');
		$this->assertFalse($shift[1]->offsetExists($eDistribution['id']), 'le brouillon décalé prend le jour quitté');

	}

	/**
	 * Le sachet d'un contrat ouvert annonce les dates qu'une souscription neuve peut prendre
	 * (`ContractLib::fillDistributionsUpcoming()`), celles du formulaire : sans le jour quitté.
	 */
	public function testTheOpenContractCountsTheDaysOffered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->postponeScene('Pablo');

		$eDistribution = $this->nth($cDistribution, 3);

		DistributionHolderLib::postponeDelivery($this->read($eContract, $eDistribution), ['postponedTo' => $this->nth($cDistribution, 5)['id']], 'producer');

		$today = \Clock::date();
		$offered = SubscriptionLib::getDistributionsOffered($eContract)->find(fn(Distribution $eDistributionOffered) => $eDistributionOffered['shopDate']['deliveryDate'] >= $today);

		$this->assertFalse($offered->offsetExists($eDistribution['id']), 'témoin : le formulaire propose le jour quitté');

		$eContract['placeFreeFrom'] = NULL;
		ContractLib::fillDistributionsUpcoming(new \Collection([$eContract['id'] => $eContract]));

		$this->assertEquals($offered->count(), $eContract['distributionsUpcoming'], 'le sachet ne compte pas les dates que le formulaire propose');
		$this->assertEquals($offered->first()['shopDate']['deliveryDate'], $eContract['distributionsFirst'], 'le sachet ne part pas de la première date que le formulaire propose');

	}

	/**
	 * Une saison réglée par la cagnotte, sans la désignation du producteur sur la date `$free`, et la
	 * distribution `$canceled` annulée, puis une souscription signée par un adhérent qui a une adresse,
	 * sur les dates que le producteur livre.
	 */
	private function postponeScene(string $firstName, ?int $free = NULL, ?int $canceled = NULL): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 12, privatePrice: 12.5);

		$eContract['paymentMode'] = Contract::WALLET;
		$eContract['paymentDates'] = array_map(fn(int $days) => $this->day($days), [10, 40]);
		ContractLib::update($eContract, ['paymentMode', 'paymentDates']);

		$excluded = [];

		// Sans désignation, la date n'est pas au contrat : un état que le bureau produit en retirant le
		// producteur d'une date, écrit ici avant toute souscription.
		if($free !== NULL) {
			$excluded[] = $this->nth($cDistribution, $free)['id'];
			DistributionHolder::model()
				->whereProducer($eContract['producer'])
				->whereDistribution($this->nth($cDistribution, $free))
				->delete();
		}

		// Écrit en direct : le test veut la date annulée sans le report des paniers que l'annulation du
		// bureau ferait, puisqu'aucune souscription n'existe encore.
		if($canceled !== NULL) {
			$excluded[] = $this->nth($cDistribution, $canceled)['id'];
			Distribution::model()->update($this->nth($cDistribution, $canceled), ['status' => Distribution::CANCELED]);
		}

		$cDistributionKept = $cDistribution->find(fn(Distribution $eDistribution) => in_array($eDistribution['id'], $excluded, TRUE) === FALSE);

		$eCustomer = $this->customer($eStructureAmap, $firstName, email: 'zztest.report.'.strtolower($firstName).'@example.org');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistributionKept);

		$this->sceneAmap = \structure\StructureLib::getById($eStructureAmap['id']);

		return [ContractLib::getById($eContract['id'], Contract::getSelection()), $eSubscription, $cDistribution, $eCustomer];

	}

	/** La livraison telle que le panneau du producteur la lit, par sa page, pour la date choisie. */
	private function read(Contract $eContract, Distribution $eDistribution, Distribution $eDistributionHost = new Distribution()): DistributionHolder {

		$this->connect($this->userProducer);

		$input = [
			'id' => $eContract['producer']['producer']['id'],
			'producer' => $eContract['producer']['id'],
			'distribution' => $eDistribution['id']
		];

		if($eDistributionHost->notEmpty()) {
			$input['postponedTo'] = $eDistributionHost['id'];
		}

		$action = $this->executePageAction('amap/index:postponeDelivery', $input, 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('le panneau ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eDistributionHolder;

	}

	private function holder(Contract $eContract, Distribution $eDistribution): DistributionHolder {

		return DistributionHolder::model()
			->select(['status', 'message'])
			->whereProducer($eContract['producer'])
			->whereDistribution($eDistribution)
			->get();

	}

	private function lineOf(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return SubscriptionDistribution::model()
			->select(['id', 'status', 'postponedTo', 'saleCreatedAt'])
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

	}

	private function saleOf(Subscription $eSubscription, Distribution $eDistribution): \selling\Sale {

		return \selling\Item::model()
			->select(['sale' => ['preparationStatus']])
			->whereSubscription($eSubscription)
			->whereShopDate(DistributionLib::getById($eDistribution['id'])['shopDate'])
			->get()['sale'] ?? new \selling\Sale();

	}

	/** La quantité de la ligne de vente de la souscription sur cette date, celle que l'adhérent paie. */
	private function itemNumber(Subscription $eSubscription, Distribution $eDistribution): ?float {

		return \selling\Item::model()
			->select(['number'])
			->whereSubscription($eSubscription)
			->whereShopDate(DistributionLib::getById($eDistribution['id'])['shopDate'])
			->where('status', '!=', \selling\Sale::CANCELED)
			->get()['number'] ?? NULL;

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

	/** Le nom du refus qu'un appel lève, ou NULL quand il passe. */
	private function failOf(\Closure $callback): ?string {

		try {
			$callback();
		} catch(\FailAction $e) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($e);
			return is_string($fail) ? substr($fail, strpos($fail, '\\') + 1) : implode(', ', array_column($fail->format(), 0));
		}

		return NULL;

	}

}
?>
