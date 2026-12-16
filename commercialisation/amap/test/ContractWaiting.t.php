<?php
namespace amap;

/**
 * La liste d'attente d'un contrat complet.
 *
 * Ce qui s'y prouve :
 * 1. la carte d'un contrat complet le lit complet et propose la liste d'attente à la place de
 *    « Souscrire », et seulement quand il est complet ;
 * 2. l'adhérent s'inscrit une fois, prend le rang qui suit le dernier inscrit, et sa carte d'attente
 *    remplace la carte ouverte du contrat dans « Mes contrats » ;
 * 3. quitter la liste fait avancer les suivants, et personne ne quitte la liste à la place d'un autre ;
 * 4. on ne s'inscrit pas sur un contrat qui a encore une place, ni sur un contrat sans plafond ;
 * 5. l'onglet du contrat range les inscrits dans l'ordre, pour le producteur comme pour le collectif ;
 * 6. la fusion de deux fiches qui attendent le même contrat garde la plus ancienne inscription ;
 * 7. deux inscriptions simultanées n'en écrivent qu'une ;
 * 8. on ne s'inscrit pas sur un contrat qu'on souscrit déjà, comme titulaire ou comme second
 *    adhérent, ni sans l'adhésion quand le collectif l'exige ; une souscription résiliée qui court
 *    encore sur ses dates gardées ne tient plus de place, et rend la carte et la liste à l'adhérent ;
 * 9. un adhérent qui ne prépare pas le contrat ne lit pas son onglet ;
 * 10. le producteur propose une place libre, qui reste retenue pour l'adhérent tant que l'offre court,
 *     et l'adhérent l'apprend sur sa carte et par e-mail ;
 * 11. l'adhérent prend la place en souscrivant, par le panneau de signature comme en un passage, même
 *     quand il inscrit aussi les autres, et sort alors de la liste ; celui qui inscrit les autres n'y
 *     inscrit personne d'autre que lui ;
 * 12. refuser la place la libère, et personne ne refuse à la place d'un autre ;
 * 13. sans réponse au soir du dernier jour, l'adhérent sort de la liste et la place est libérée ;
 * 14. seul celui qui prépare le contrat propose, une place libre à la fois, même à deux en même temps
 *     ou pendant qu'un autre souscrit, et jamais à qui a quitté la liste depuis ;
 * 15. la personne dont l'offre est échue ne retient plus la place, ne bloque pas une nouvelle offre
 *     et se réinscrit en queue ;
 * 16. proposer la place à un autre que le premier ne change ni l'ordre ni les rangs ;
 * 17. l'accueil du bureau dit la place libérée d'un contrat qui a une liste, la suit pendant l'offre,
 *     la redit à l'échéance, puis la dit seule quand personne d'autre n'attend, et se tait sans liste ;
 * 18. la place libérée dit les distributions qui restent au contrat, celle du jour comprise, sans les
 *     annulées ;
 * 19. le formulaire d'adhésion propose la liste des contrats complets, la demande n'en garde que ceux
 *     qu'il propose et ne crée aucune ligne, et l'acceptation inscrit le foyer à la date de l'accord,
 *     derrière ceux qui se sont inscrits pendant que la demande attendait ;
 * 20. un contrat qui a rouvert une place pendant que la demande attendait ne reçoit pas de ligne à
 *     l'acceptation, le foyer le souscrivant ;
 * 21. un foyer qui attend déjà sur le contrat est accepté sans seconde ligne, et sans que l'acceptation
 *     échoue ;
 * 22. la page des demandes du bureau nomme la liste qu'une demande a demandée ;
 * 23. une place libérée par un arrêt ne l'est qu'à partir de la première distribution après la date
 *     d'arrêt : l'onglet et l'e-mail le disent, la souscription qui la prend commence là, aucune
 *     distribution ne sert plus de paniers que de places, et un brouillon écrit avant l'arrêt ne se
 *     signe pas sur les distributions d'avant (G11-02).
 * 24. l'accueil de l'adhérent prépare ses listes avec leur rang, puis la place qu'on lui propose, et
 *     ne lui redonne pas parmi les contrats ouverts celui où il attend (G11-14) ;
 * 25. l'accueil d'AMAP du producteur et sa carte de la liste des AMAP comptent les places à proposer,
 *     jamais plus qu'il n'y a de personnes qui attendent sans offre, et plus rien une fois la place
 *     proposée (G11-14) ;
 * 26. la tâche du matin sort de la liste l'offre échue la veille, une seule fois, et laisse celle qui
 *     court encore ;
 * 27. une place libre sur un contrat qui a une liste fait écrire au producteur, jamais quand le
 *     contrat est complet, offres en cours comprises ;
 * 28. une place proposée ne revient qu'au client à qui elle est faite, et plus à personne après son
 *     échéance (`ContractWaitingLib::countOffersByCustomers()`).
 *
 * Lancement : dev/test package=amap file=ContractWaiting
 */
class ContractWaitingTest extends SubscriptionFixtureTest {

	/** Le produit, le point et les dates de la scène, pour engager une seconde personne sur le contrat. */
	private array $sceneParts = [];

	public function testAFullContractOffersTheWaitingListInsteadOfSubscribe(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst] = $this->fullScene();

		$cards = $this->contracts($eStructureAmap);

		$this->assertEquals(0, $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'))->cContractOpen[$eContract['id']]['placesLeft'], 'la carte d\'un contrat complet ne le lit pas complet');
		$this->assertTrue(str_contains($cards, 'data-ajax="/amap/contractWaiting:doCreate" post-contract="'.$eContract['id'].'"'), 'la carte d\'un contrat complet ne propose pas la liste d\'attente');
		$this->assertFalse(str_contains($cards, 'href="'.SubscriptionUi::urlSubscribe($eStructureAmap, $eContract).'"'), 'la carte d\'un contrat complet propose encore « Souscrire »');

		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => 2]);
		$this->connect($this->userEmployee);

		$cards = $this->contracts($eStructureAmap);

		$this->assertTrue(str_contains($cards, 'href="'.SubscriptionUi::urlSubscribe($eStructureAmap, $eContract).'"'), 'la carte d\'un contrat qui a une place ne propose pas « Souscrire »');
		$this->assertFalse(str_contains($cards, 'contractWaiting:doCreate'), 'la carte d\'un contrat qui a une place propose la liste d\'attente');

	}

	public function testTheAdherentJoinsOnceAndTakesTheNextRank(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond, $eUserSecond] = $this->fullScene();

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]), 'l\'inscription sur la liste d\'attente échoue');

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptCreate'],
			$this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]),
			'une seconde inscription du même adhérent n\'est pas refusée par l\'état'
		);

		$this->setClock('2026-06-03 09:00:00');
		$this->connect($eUserSecond['id']);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]), 'la seconde personne ne s\'inscrit pas');

		$cContractWaiting = ContractWaitingLib::getActiveByContract(ContractLib::getById($eContract['id']));

		$this->assertEquals([$eCustomerFirst['id'], $eCustomerSecond['id']], $cContractWaiting->getColumnCollection('customer')->getIds(), 'la liste n\'est pas dans l\'ordre des inscriptions');

		$data = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));

		$this->assertFalse($data->cContractOpen->offsetExists($eContract['id']), 'le contrat attendu paraît encore parmi les contrats ouverts');

		$eContractWaitingCard = $data->cContractWaiting->find(fn(ContractWaiting $eContractWaiting) => $eContractWaiting['contract']->is($eContract))->first();

		$this->assertEquals([2, '2026-06-03'], [$eContractWaitingCard['rank'], substr($eContractWaitingCard['listedAt'], 0, 10)], 'la carte d\'attente ne lit pas le second rang et sa date');

		$cards = $this->contracts($eStructureAmap);

		$this->assertTrue(str_contains($cards, 'contractWaiting:doLeave'), 'la carte d\'attente ne propose pas de quitter la liste');

	}

	public function testLeavingMovesTheNextOneUpAndOnlyTheAdherentLeaves(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond, $eUserSecond] = $this->fullScene();

		$this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]);
		$eContractWaitingFirst = ContractWaitingLib::getActiveByContractAndCustomer($eContract, $eCustomerFirst);

		$this->connect($eUserSecond['id']);
		$this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]);

		$this->assertEquals(
			[\NotAllowedAction::class, 'canWrite'],
			$this->executePage('amap/contractWaiting:doLeave', ['id' => $eContractWaitingFirst['id']]),
			'un adhérent fait sortir un autre de la liste'
		);

		$this->assertEquals(2, ContractWaitingLib::getActiveByCustomer($eCustomerSecond)->first()['rank'], 'la seconde personne n\'est pas au second rang');

		$this->connect($this->userEmployee);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contractWaiting:doLeave', ['id' => $eContractWaitingFirst['id']]), 'l\'adhérent ne quitte pas la liste');

		$eContractWaitingLeft = ContractWaitingLib::getById($eContractWaitingFirst['id']);

		$this->assertEquals(ContractWaiting::LEFT, $eContractWaitingLeft['status'], 'la ligne quittée n\'est pas sortie de la liste');
		$this->assertEquals(\Clock::datetime(), $eContractWaitingLeft['leftAt'], 'la sortie n\'est pas datée');
		$this->assertEquals(1, ContractWaitingLib::getActiveByCustomer($eCustomerSecond)->first()['rank'], 'la personne suivante n\'avance pas au premier rang');

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptLeave'],
			$this->executePage('amap/contractWaiting:doLeave', ['id' => $eContractWaitingFirst['id']]),
			'une ligne déjà sortie se quitte une seconde fois'
		);

	}

	public function testNoListOnAContractThatStillHasAPlaceOrHasNoLimit(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract] = $this->fullScene();

		foreach([2, NULL] as $places) {

			$this->connect($this->userProducer);
			$this->tune($eContract, ['places' => $places]);
			$this->connect($this->userEmployee);

			$this->assertEquals(
				[\NotExpectedAction::class, 'acceptCreate'],
				$this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]),
				'l\'inscription passe sur un contrat à '.var_export($places, TRUE).' places'
			);

		}

		$this->assertEquals(0, ContractWaiting::model()->whereContract($eContract)->count(), 'un refus a laissé une ligne derrière lui');

	}

	public function testTheContractTabListsTheWaitingInOrderOnBothSides(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond, $eUserSecond] = $this->fullScene();

		$this->connect($eUserSecond['id']);
		$this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]);

		$this->setClock('2026-06-04 09:00:00');
		$this->connect($this->userEmployee);
		$this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]);

		$this->connect($this->userProducer);

		$cContractWaiting = $this->viewData('ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/attente')->eContract['cContractWaiting'];

		$this->assertEquals([$eCustomerSecond['id'], $eCustomerFirst['id']], $cContractWaiting->getColumnCollection('customer')->getIds(), 'le producteur ne lit pas les inscrits dans l\'ordre d\'inscription');
		$this->assertEquals('2026-06-04', substr($cContractWaiting->last()['listedAt'], 0, 10), 'la date d\'inscription n\'est pas lue');

		$this->connect(self::USER);

		$cContractWaiting = $this->viewData('ferme/'.$this->amap.'/producteurs/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/attente')->eContract['cContractWaiting'];

		$this->assertTrue(in_array($eCustomerFirst['id'], $cContractWaiting->getColumnCollection('customer')->getIds()), 'le collectif ne lit pas la liste d\'attente');

	}

	public function testAMergeKeepsTheOlderRankOnTheKeptCustomer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst] = $this->fullScene();

		$this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]);

		// Le doublon de Lison n'a pas de compte : la fusion refuse deux fiches reliées chacune à un
		// compte. Sa ligne s'écrit donc par le Lib, que la porte de la page n'a pas à franchir ici.
		$this->setClock('2026-06-02 10:00:00');
		$this->connect($this->userProducer);

		$eCustomerDouble = $this->customer($eStructureAmap, 'Lison');
		ContractWaitingLib::create(ContractWaitingLib::getNew($eContract, $eCustomerDouble));

		// Le doublon est absorbé dans Lison par la fusion de fiches elle-même : sa ligne, la plus
		// récente, sort de la liste, et l'historique passe sur la fiche gardée.
		$fw = new \FailWatch();

		\selling\CustomerMergeLib::merge(
			\selling\CustomerLib::getById($eCustomerFirst['id'], \selling\CustomerMergeLib::getSelection()),
			\selling\CustomerLib::getById($eCustomerDouble['id'], \selling\CustomerMergeLib::getSelection())
		);

		$this->assertTrue($fw->ok(), 'la fusion est refusée : '.json_encode($fw->get()));

		$cContractWaiting = ContractWaitingLib::getActiveByContract($eContract);

		$this->assertEquals([$eCustomerFirst['id']], $cContractWaiting->getColumnCollection('customer')->getIds(), 'la fiche gardée n\'attend pas une seule fois');
		$this->assertEquals('2026-06-01 10:00:00', $cContractWaiting->first()['listedAt'], 'la fiche gardée ne garde pas la plus ancienne inscription');
		$this->assertEquals(0, ContractWaiting::model()->whereCustomer($eCustomerDouble)->count(), 'des lignes restent sur la fiche absorbée');

	}

	public function testTwoSimultaneousJoinsWriteOnlyOne(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst] = $this->fullScene();

		$eContractWaiting = ContractWaitingLib::getNew($eContract, $eCustomerFirst);

		$this->assertTrue($eContractWaiting->acceptCreate(), 'témoin : la porte refuse déjà l\'inscription');

		// Le second envoi écrit entre la porte du premier et son écriture.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]), 'l\'envoi concurrent échoue');

		$fw = new \FailWatch();

		ContractWaitingLib::create($eContractWaiting);

		$this->assertTrue($fw->has('ContractWaiting::customer.duplicate'), 'l\'inscription relue sous verrou n\'est pas refusée');
		$this->assertEquals(1, ContractWaiting::model()->whereContract($eContract)->whereCustomer($eCustomerFirst)->count(), 'deux inscriptions simultanées ont écrit deux lignes');

	}

	public function testASubscriberDoesNotJoin(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond, $eUserSecond] = $this->fullScene();

		[$eProduct, $ePoint, $cDistribution] = $this->sceneParts;

		// Lison prend la seconde place, et le contrat est de nouveau complet.
		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => 2]);
		$this->engage($eStructureAmap, $eContract, $eCustomerFirst, $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userEmployee);

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptCreate'],
			$this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]),
			'le titulaire d\'une souscription du contrat s\'inscrit sur sa liste'
		);

		$this->assertWitnessJoins($eContract, $eUserSecond);

	}

	public function testACanceledSubscriptionStillRunningTakesTheCardAndTheListOffTheHome(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst] = $this->fullScene();

		[$eProduct, $ePoint, $cDistribution] = $this->sceneParts;

		// Lison prend la seconde place, puis le producteur la résilie après la troisième date et ramène
		// le contrat à une place : celle d'Odile, qui le remplit.
		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => 2]);
		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomerFirst, $eProduct, $ePoint, $cDistribution);

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()), [
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, 2)),
			'canceledReason' => 'zzTest déménagement'
		]);

		$this->tune($eContract, ['places' => 1]);

		$this->connect($this->userEmployee);

		$data = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));

		$this->assertEquals([$eSubscription['id']], $data->cSubscriptionRunning->getIds(), 'témoin : la souscription résiliée ne court plus sur ses dates gardées');
		// L'accueil ne repropose pas le contrat que l'adhérent a quitté, ni sa liste d'attente (F6,
		// point 1) ; la route reste ouverte, elle ne pèse que la place.
		$this->assertFalse($data->cContractOpen->offsetExists($eContract['id']), 'l\'accueil propose de nouveau, avec sa liste d\'attente, le contrat que l\'adhérent a résilié');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]), 'l\'adhérent dont la résiliée court ne s\'inscrit plus sur la liste d\'attente par sa route');

	}

	public function testASecondAdherentDoesNotJoin(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond, $eUserSecond, $eSubscription] = $this->fullScene();

		$eSubscription['customerSecond'] = $eCustomerFirst;
		SubscriptionLib::update($eSubscription, ['customerSecond']);

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptCreate'],
			$this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]),
			'le second adhérent d\'une souscription du contrat s\'inscrit sur sa liste'
		);

		$this->assertWitnessJoins($eContract, $eUserSecond);

	}

	public function testAMembershipRequiredIsRequiredToJoin(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract] = $this->fullScene();

		$this->connect(self::USER);

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['membership'];
		ConfigurationLib::update($eConfiguration, ['features']);

		$this->setMembershipPrice($eStructureAmap, 25.0);
		$this->forgetSeed();

		$this->connect($this->userEmployee);

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptCreate'],
			$this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]),
			'un adhérent qui n\'a pas réglé l\'adhésion exigée s\'inscrit sur la liste'
		);

	}

	public function testTheTabIsClosedToAnAdherent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond, $eUserSecond] = $this->fullScene();

		$this->connect($eUserSecond['id']);

		$this->assertEquals(
			\NotAllowedAction::class,
			$this->executePage('ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/attente', [], 'GET')[0],
			'un adhérent lit l\'onglet du producteur'
		);

		$this->assertEquals(
			\NotAllowedAction::class,
			$this->executePage('ferme/'.$this->amap.'/producteurs/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/attente', [], 'GET')[0],
			'un adhérent lit l\'onglet du collectif'
		);

	}

	public function testTheProducerOffersAFreePlaceHeldForTheAdherent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond, $eUserSecond] = $this->offerScene();

		$html = $this->tab($eContract);

		$this->assertEquals(2, substr_count($html, 'contractWaiting:doOffer'), 'une place libre ne se propose pas à chacun des deux inscrits');

		$eContractWaiting = ContractWaitingLib::getActiveByContractAndCustomer($eContract, $eCustomerFirst);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contractWaiting:doOffer', ['id' => $eContractWaiting['id']]), 'le producteur ne propose pas la place');

		$eContractWaiting = ContractWaitingLib::getById($eContractWaiting['id']);

		$this->assertEquals([ContractWaiting::OFFERED, '2026-06-09'], [$eContractWaiting['status'], $eContractWaiting['offeredUntil']], 'la place n\'est pas proposée pour sept jours');

		$eContract = ContractLib::getById($eContract['id']);

		$this->assertEquals(0, SubscriptionLib::getPlacesLeft($eContract), 'la place proposée n\'est pas retenue pour les autres');
		$this->assertEquals(1, SubscriptionLib::getPlacesLeft($eContract, new \Collection([$eCustomerFirst])), 'la place proposée n\'est pas libre pour l\'adhérent à qui elle est faite');

		$html = $this->tab($eContract);

		$this->assertFalse(str_contains($html, 'contractWaiting:doOffer'), 'l\'onglet propose encore une place qui n\'est plus libre');

		[$subject, $text] = ContractWaitingUi::getOfferMail(ContractWaitingLib::getById($eContractWaiting['id']), NULL);

		$this->assertTrue(str_contains($subject, $eContract['name']), 'l\'e-mail ne nomme pas le contrat');
		$this->assertTrue(str_contains($text, 'mardi 09/06/2026'), 'l\'e-mail ne dit pas l\'échéance');

	}

	public function testTheAdherentTakesTheOfferedPlace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond, $eUserSecond] = $this->offerScene();

		$eContractWaiting = $this->offerTo($eContract, $eCustomerFirst);

		$this->connect($this->userEmployee);

		$eContractWaitingCard = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'))->cContractWaiting->find(fn(ContractWaiting $eContractWaiting) => $eContractWaiting['contract']->is($eContract))->first();

		$this->assertEquals([TRUE, '2026-06-09'], [$eContractWaitingCard->isOfferRunning(), $eContractWaitingCard['offeredUntil']], 'la carte de la place proposée manque, ou ne lit pas son échéance');

		$cards = $this->contracts($eStructureAmap);

		$this->assertTrue(str_contains($cards, 'href="'.SubscriptionUi::urlSubscribe($eStructureAmap, $eContract).'"') and str_contains($cards, 'contractWaiting:doDecline'), 'la carte ne porte pas les deux réponses');

		[$eProduct, $ePoint, $cDistribution] = $this->sceneParts;

		// Basile n'a pas la place : elle est retenue pour Lison.
		$this->connect($eUserSecond['id']);

		try {
			$this->engage($eStructureAmap, $eContract, $eCustomerSecond, $eProduct, $ePoint, $cDistribution);
			$refused = '';
		} catch(\Exception $e) {
			$refused = $e->getMessage();
		}

		$this->assertTrue(str_contains($refused, 'contract.full'), 'un autre adhérent souscrit la place proposée');

		$this->connect($this->userEmployee);

		$this->engage($eStructureAmap, $eContract, $eCustomerFirst, $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(ContractWaiting::TAKEN, ContractWaitingLib::getById($eContractWaiting['id'])['status'], 'la souscription signée ne sort pas l\'adhérent de la liste');
		$this->assertEquals([$eCustomerSecond['id']], ContractWaitingLib::getActiveByContract($eContract)->getColumnCollection('customer')->getIds(), 'la liste ne garde pas le seul Basile');

	}

	public function testDecliningFreesThePlace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond, $eUserSecond] = $this->offerScene();

		$eContractWaiting = $this->offerTo($eContract, $eCustomerFirst);

		$this->connect($eUserSecond['id']);

		$this->assertEquals([\NotAllowedAction::class, 'canWrite'], $this->executePage('amap/contractWaiting:doDecline', ['id' => $eContractWaiting['id']]), 'un autre adhérent refuse la place à la place de Lison');

		$this->connect($this->userEmployee);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contractWaiting:doDecline', ['id' => $eContractWaiting['id']]), 'l\'adhérent ne refuse pas la place');

		$this->assertEquals(ContractWaiting::DECLINED, ContractWaitingLib::getById($eContractWaiting['id'])['status'], 'le refus ne sort pas l\'adhérent de la liste');
		$this->assertEquals(1, SubscriptionLib::getPlacesLeft(ContractLib::getById($eContract['id'])), 'la place refusée n\'est pas libérée');

	}

	public function testAnOfferWithoutAnswerExpires(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst] = $this->offerScene();

		$eContractWaiting = $this->offerTo($eContract, $eCustomerFirst);

		$this->setClock('2026-06-09 23:00:00');

		$this->assertEquals(0, SubscriptionLib::getPlacesLeft(ContractLib::getById($eContract['id'])), 'la place n\'est plus retenue le dernier jour');

		$this->setClock('2026-06-10 08:00:00');

		$this->assertFalse(ContractWaitingLib::getActiveByContract($eContract)->offsetExists($eContractWaiting['id']), 'l\'adhérent reste sur la liste après l\'échéance');
		$this->assertEquals(1, SubscriptionLib::getPlacesLeft(ContractLib::getById($eContract['id'])), 'la place n\'est pas libérée après l\'échéance');

		$this->connect($this->userEmployee);

		$this->assertEquals([\NotExpectedAction::class, 'acceptDecline'], $this->executePage('amap/contractWaiting:doDecline', ['id' => $eContractWaiting['id']]), 'une place échue se refuse encore');
		$this->assertFalse(str_contains($this->contracts($eStructureAmap), 'contractWaiting:doDecline'), 'la carte de la place échue reste');

	}

	/**
	 * Les places proposées qui reviennent à chaque client d'une liste : l'offre au premier inscrit
	 * est la sienne et pas celle du second, une liste vide ne lit rien, et une offre échue ne compte
	 * plus.
	 */
	public function testTheOffersAreCountedForTheirOwnCustomerOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eCustomerFirst, $eCustomerSecond] = $this->offerScene();

		$this->offerTo($eContract, $eCustomerFirst);

		$this->assertEquals([$eCustomerFirst['id'] => 1], ContractWaitingLib::countOffersByCustomers($eContract, new \Collection([$eCustomerFirst, $eCustomerSecond])), 'l\'offre ne revient pas au seul client à qui elle est faite');
		$this->assertEquals([], ContractWaitingLib::countOffersByCustomers($eContract, new \Collection()), 'une liste vide de clients compte une offre');

		$this->setClock('2026-06-10 08:00:00');

		$this->assertEquals([], ContractWaitingLib::countOffersByCustomers($eContract, new \Collection([$eCustomerFirst, $eCustomerSecond])), 'une offre échue compte encore');

	}

	public function testTheMorningTaskWritesTheExpiredOffer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eCustomerFirst] = $this->offerScene();

		$eContractWaiting = $this->offerTo($eContract, $eCustomerFirst);

		$this->setClock('2026-06-09 23:00:00');

		ContractWaitingLib::expire();

		$this->assertEquals(ContractWaiting::OFFERED, ContractWaitingLib::getById($eContractWaiting['id'])['status'], 'la tâche sort l\'offre avant la fin de son dernier jour');

		$this->setClock('2026-06-10 08:00:00');

		$this->assertTrue(ContractWaitingLib::expire() >= 1, 'la tâche ne compte pas l\'offre échue');

		$eContractWaitingExpired = ContractWaitingLib::getById($eContractWaiting['id']);

		$this->assertEquals(ContractWaiting::EXPIRED, $eContractWaitingExpired['status'], 'la tâche ne sort pas l\'offre échue de la liste');
		$this->assertEquals('2026-06-10 08:00:00', $eContractWaitingExpired['leftAt'], 'la sortie ne porte pas l\'heure de la tâche');

		$this->setClock('2026-06-10 08:01:00');

		ContractWaitingLib::expire();

		$this->assertEquals('2026-06-10 08:00:00', ContractWaitingLib::getById($eContractWaiting['id'])['leftAt'], 'un second passage sort l\'offre une seconde fois');
		$this->assertEquals(1, SubscriptionLib::getPlacesLeft(ContractLib::getById($eContract['id'])), 'la place de l\'offre échue n\'est pas libre');

	}

	public function testAFreePlaceIsToldToThoseWhoOffer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eCustomerFirst] = $this->offerScene();

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$this->assertTrue($eStructureProducer['legalEmail'] !== NULL, 'témoin : la ferme du décor n\'a pas d\'adresse');
		$this->assertEquals(1, ContractWaitingLib::notifyPlace($eContract), 'la place libre d\'un contrat qui a une liste ne fait pas écrire au producteur');

		$eContractMail = ContractLib::getById($eContract['id'], ['id', 'name', 'producer' => ['amap' => \structure\StructureElement::getSelection(), 'producer' => \structure\StructureElement::getSelection()]]);

		[$title, $text] = ContractWaitingUi::getPlaceMail($eStructureProducer, $eContractMail, 2);

		$this->assertTrue(str_contains($title, $eContract['name']), 'le titre ne nomme pas le contrat : '.$title);
		$this->assertTrue(str_contains($text, \Lime::getUrl().ContractUi::urlContract($eStructureProducer, $eContractMail, 'attente')), 'l\'e-mail ne mène pas à la liste du contrat');

		$this->offerTo($eContract, $eCustomerFirst);

		$this->assertEquals(0, ContractWaitingLib::notifyPlace($eContract), 'une place retenue par une offre fait écrire au producteur');

	}

	public function testOnlyThosePreparingTheContractOfferAFreePlace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond, $eUserSecond] = $this->offerScene();

		$eContractWaitingFirst = ContractWaitingLib::getActiveByContractAndCustomer($eContract, $eCustomerFirst);
		$eContractWaitingSecond = ContractWaitingLib::getActiveByContractAndCustomer($eContract, $eCustomerSecond);

		$this->connect($eUserSecond['id']);

		$this->assertEquals([\NotAllowedAction::class, 'canOffer'], $this->executePage('amap/contractWaiting:doOffer', ['id' => $eContractWaitingSecond['id']]), 'un adhérent se propose la place');

		// Les deux offres passent la porte avant que l'une n'écrive : la seconde est refusée sous verrou.
		$this->connect($this->userProducer);

		ContractWaitingLib::prepareOffer($eContractWaitingSecond);

		$this->assertTrue($eContractWaitingSecond->acceptOffer(), 'témoin : la porte refuse déjà la seconde offre');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contractWaiting:doOffer', ['id' => $eContractWaitingFirst['id']]), 'la première offre échoue');

		$fw = new \FailWatch();

		ContractWaitingLib::offer($eContractWaitingSecond);

		$this->assertTrue($fw->has('ContractWaiting::contract.full'), 'deux offres simultanées proposent la même place');
		$this->assertEquals(ContractWaiting::LISTED, ContractWaitingLib::getById($eContractWaitingSecond['id'])['status'], 'la seconde offre a écrit');

		$this->assertEquals([\NotExpectedAction::class, 'acceptOffer'], $this->executePage('amap/contractWaiting:doOffer', ['id' => $eContractWaitingSecond['id']]), 'une place déjà proposée se propose encore');

	}

	public function testSubscribingInOnePassTakesTheOfferedPlace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond] = $this->offerScene();

		$eContractWaiting = $this->offerTo($eContract, $eCustomerFirst);

		[$eProduct, $ePoint, $cDistribution] = $this->sceneParts;

		// Le bouton « Souscrire » de la carte mène au formulaire en un passage, et non à un brouillon.
		$this->connect($this->userEmployee);

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomerFirst, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent()),
			'l\'adhérent ne souscrit pas la place proposée'
		);

		$this->assertEquals(ContractWaiting::TAKEN, ContractWaitingLib::getById($eContractWaiting['id'])['status'], 'la souscription en un passage ne sort pas l\'adhérent de la liste');
		$this->assertEquals([$eCustomerSecond['id']], ContractWaitingLib::getActiveByContract($eContract)->getColumnCollection('customer')->getIds(), 'la liste ne garde pas le seul Basile');
		$this->assertEquals(0, SubscriptionLib::getPlacesLeft(ContractLib::getById($eContract['id'])), 'la place est retenue deux fois, par la souscription et par l\'offre');

	}

	public function testAProducerWhoIsAnAdherentTakesTheOfferedPlace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract] = $this->offerScene();

		[$eProduct, $ePoint, $cDistribution] = $this->sceneParts;

		$eCustomerProducer = $this->customer($eStructureAmap, 'Paulin', $this->getUser($this->userProducer));

		// Posée sans la porte de l'inscription, qui refuse à celui qui prépare le contrat le formulaire de
		// l'adhérent : le test veut la ligne d'un adhérent qui inscrit aussi les autres, et rien n'est posté.
		ContractWaitingLib::create(new ContractWaiting([
			'contract' => $eContract,
			'customer' => $eCustomerProducer,
			'listedAt' => '2026-06-01 09:00:00'
		]));

		$eContractWaiting = $this->offerTo($eContract, $eCustomerProducer);

		$this->assertEquals(ContractWaiting::OFFERED, $eContractWaiting['status'], 'témoin : la place n\'est pas proposée au producteur');
		$this->assertTrue(ContractLib::getById($eContract['id'])->canEnroll(), 'témoin : le producteur n\'inscrit pas les autres');

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomerProducer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent()),
			'la place proposée ne revient pas au producteur qui est adhérent'
		);

		$this->assertEquals(ContractWaiting::TAKEN, ContractWaitingLib::getById($eContractWaiting['id'])['status'], 'le producteur reste sur la liste');

	}

	/**
	 * La souscription en un passage signe à la place de la personne engagée : celui qui inscrit les
	 * autres n'y engage que lui-même, et les autres passent par le brouillon de `doCreate`.
	 */
	public function testAProducerWhoIsAnAdherentDoesNotSubscribeAnotherInOnePass(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst] = $this->offerScene();

		[$eProduct, $ePoint, $cDistribution] = $this->sceneParts;

		$eCustomerProducer = $this->customer($eStructureAmap, 'Paulin', $this->getUser($this->userProducer));

		$this->assertTrue(ContractLib::getById($eContract['id'])->canEnroll(), 'témoin : le producteur n\'inscrit pas les autres');
		$this->assertTrue($eCustomerProducer->notEmpty(), 'témoin : le producteur n\'est pas adhérent');

		$this->assertEquals(
			[\FailAction::class, 'Subscription::customer.owned'],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomerFirst, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent()),
			'le producteur adhérent souscrit et signe pour Lison en un passage'
		);

		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->whereCustomer($eCustomerFirst)->count(), 'une souscription signée naît pour Lison sans elle');

	}

	public function testAProducerWhoHoldsAnOfferDoesNotEnrollAnotherOnIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst] = $this->offerScene();

		[$eProduct, $ePoint, $cDistribution] = $this->sceneParts;

		$eCustomerProducer = $this->customer($eStructureAmap, 'Paulin', $this->getUser($this->userProducer));

		// Posée sans la porte de l'inscription, pour la raison écrite sur le test précédent.
		ContractWaitingLib::create(new ContractWaiting([
			'contract' => $eContract,
			'customer' => $eCustomerProducer,
			'listedAt' => '2026-06-01 09:00:00'
		]));

		$this->offerTo($eContract, $eCustomerProducer);

		$this->assertEquals(0, SubscriptionLib::getPlacesLeft(ContractLib::getById($eContract['id'])), 'témoin : la place proposée au producteur ne se compte pas prise');

		$this->assertEquals(
			[\FailAction::class, 'Subscription::contract.full'],
			$this->executePage('amap/subscription:doCreate', $this->post($eContract, $eCustomerFirst, $eProduct, $ePoint, $cDistribution->getIds()) + ['origin' => 'contract']),
			'le producteur inscrit Lison sur la place qui lui est proposée'
		);

		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->whereCustomer($eCustomerFirst)->count(), 'un brouillon naît pour Lison sur une place que personne ne signera');

	}

	public function testAnOfferBetweenTheCountAndTheSubscriptionKeepsThePlace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond, $eUserSecond] = $this->offerScene();

		[$eProduct, $ePoint, $cDistribution] = $this->sceneParts;

		// Basile souscrit la place libre en un passage, et sa souscription est construite comme la page
		// la construit : la place se compte encore libre.
		$this->connect($eUserSecond['id']);

		$input = $this->post($eContract, $eCustomerSecond, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent();

		$fw = new \FailWatch();

		$eSubscription = SubscriptionLib::getNew($eContract);

		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);
		SubscriptionLib::prepareKept($eSubscription, $input);

		$eSubscription->build(SubscriptionLib::getPropertiesSubscribe($eSubscription), $input, new \PropertyList('create'));

		$this->assertTrue($fw->ok(), 'témoin : la souscription de Basile est déjà refusée');

		// Le producteur propose la place à Lison entre le compte et l'écriture.
		$this->offerTo($eContract, $eCustomerFirst);

		$this->connect($eUserSecond['id']);

		try {
			SubscriptionLib::subscribe($eSubscription, $input);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Subscription::contract.full'), 'la souscription prend la place proposée à Lison');
		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->whereCustomer($eCustomerSecond)->count(), 'la souscription refusée est écrite');
		$this->assertEquals(0, SubscriptionLib::getPlacesLeft(ContractLib::getById($eContract['id'])), 'le contrat donne plus de places qu\'il n\'en a');

	}

	public function testAnOfferReachesOnlyARowStillListed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond, $eUserSecond] = $this->offerScene();

		$this->tune($eContract, ['places' => 3]);

		$eContract = ContractLib::getById($eContract['id']);

		$eContractWaiting = ContractWaitingLib::getActiveByContractAndCustomer($eContract, $eCustomerFirst);

		ContractWaitingLib::prepareOffer($eContractWaiting);

		$this->assertTrue($eContractWaiting->acceptOffer(), 'témoin : la porte refuse déjà l\'offre');

		// Une première offre part entre la porte et l'écriture de la seconde, sur la même ligne.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contractWaiting:doOffer', ['id' => $eContractWaiting['id']]), 'la première offre échoue');

		$offeredUntil = ContractWaitingLib::getById($eContractWaiting['id'])['offeredUntil'];

		$this->setClock('2026-06-03 10:00:00');

		$fw = new \FailWatch();

		ContractWaitingLib::offer($eContractWaiting);

		$this->assertTrue($fw->has('ContractWaiting::status.listed'), 'une place déjà proposée se propose une seconde fois');
		$this->assertEquals($offeredUntil, ContractWaitingLib::getById($eContractWaiting['id'])['offeredUntil'], 'la seconde offre a repoussé l\'échéance de la première');

		// Basile quitte la liste entre la porte et l'écriture d'une offre.
		$eContractWaiting = ContractWaitingLib::getActiveByContractAndCustomer($eContract, $eCustomerSecond);

		ContractWaitingLib::prepareOffer($eContractWaiting);

		$this->assertTrue($eContractWaiting->acceptOffer(), 'témoin : la porte refuse déjà l\'offre à Basile');

		$this->connect($eUserSecond['id']);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contractWaiting:doLeave', ['id' => $eContractWaiting['id']]), 'Basile ne quitte pas la liste');

		$this->connect($this->userProducer);

		$fw = new \FailWatch();

		ContractWaitingLib::offer($eContractWaiting);

		$this->assertTrue($fw->has('ContractWaiting::status.listed'), 'la place se propose à qui a quitté la liste');
		$this->assertEquals(ContractWaiting::LEFT, ContractWaitingLib::getById($eContractWaiting['id'])['status'], 'l\'offre remet sur la liste qui l\'a quittée');

	}

	public function testAnExpiredOfferLeavesNoTrace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond] = $this->offerScene();

		$eContractWaitingFirst = $this->offerTo($eContract, $eCustomerFirst);

		$this->setClock('2026-06-10 08:00:00');

		$this->assertEquals(1, SubscriptionLib::getPlacesLeft(ContractLib::getById($eContract['id'])), 'l\'offre échue retient encore la place');

		$eContractWaitingSecond = $this->offerTo($eContract, $eCustomerSecond);

		$this->assertEquals(ContractWaiting::OFFERED, $eContractWaitingSecond['status'], 'l\'offre échue bloque une nouvelle offre');

		// La place proposée à Basile complète le contrat : Lison retrouve la porte de la liste.
		$this->connect($this->userEmployee);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]), 'la personne dont l\'offre est échue ne se réinscrit pas');

		$eContractWaitingAgain = ContractWaitingLib::getActiveByContractAndCustomer($eContract, $eCustomerFirst);

		$this->assertTrue($eContractWaitingAgain->is($eContractWaitingFirst) === FALSE, 'la réinscription reprend la ligne échue');
		$cContractWaiting = ContractWaitingLib::getActiveByContract($eContract);

		$this->assertEquals([$eContractWaitingSecond['id'] => 1, $eContractWaitingAgain['id'] => 2], array_combine($cContractWaiting->getIds(), $cContractWaiting->getColumn('rank')), 'la réinscription ne repart pas en queue');

	}

	public function testOfferingTheSecondKeepsTheOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond] = $this->offerScene();

		$eContractWaitingSecond = $this->offerTo($eContract, $eCustomerSecond);

		$cContractWaiting = ContractWaitingLib::getActiveByContract($eContract);

		$this->assertEquals([$eCustomerFirst['id'], $eCustomerSecond['id']], $cContractWaiting->getColumnCollection('customer')->getIds(), 'la place proposée au second change l\'ordre');
		$this->assertEquals(2, $cContractWaiting[$eContractWaitingSecond['id']]['rank'], 'la place proposée au second change son rang');

	}

	public function testTheBoardHomeFollowsAFreedPlace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$blocks = DashboardLib::getBlocks();

		$this->assertEquals(['amap-start', 'amap-places'], array_slice(array_keys($blocks), 0, 2), 'les places libérées ne suivent pas la mise en route');
		$this->assertEquals('canManage', $blocks['amap-places']['right'], 'les places libérées ne sont pas au seul bureau');

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond, $eUserSecond] = $this->fullScene();

		$this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]);
		$this->connect($eUserSecond['id']);
		$this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]);

		$this->assertEquals(NULL, DashboardLib::load('amap-places', $eStructureAmap), 'un contrat complet a une place libérée');

		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => 2]);

		$this->assertEquals(
			[['id' => $eContract['id'], 'name' => $eContract['name'], 'producer' => $eContract['producer']['id'], 'placesLeft' => 1, 'listed' => 2, 'offers' => [], 'placeFreeFrom' => NULL, 'distributions' => $this->sceneParts[2]->count()]],
			DashboardLib::load('amap-places', $eStructureAmap),
			'la place libérée n\'est pas sur l\'accueil, avec les deux inscrits'
		);

		$html = $this->board($eStructureAmap);

		$this->assertTrue(str_contains($html, 'href="'.ContractUi::urlContract($eStructureAmap, $eContract, 'attente').'"'), 'la carte ne mène pas à la liste du contrat');

		$eContractWaitingFirst = $this->offerTo($eContract, $eCustomerFirst);

		$values = DashboardLib::load('amap-places', $eStructureAmap);

		$this->assertEquals([0, 1, 1], [$values[0]['placesLeft'], $values[0]['listed'], count($values[0]['offers'])], 'la carte ne suit pas l\'offre');

		$html = $this->board($eStructureAmap);

		$this->assertFalse(str_contains($html, ContractUi::urlContract($eStructureAmap, $eContract, 'attente')), 'la carte propose une place déjà proposée');

		$this->setClock('2026-06-10 08:00:00');

		$values = DashboardLib::load('amap-places', $eStructureAmap);

		$this->assertEquals([1, 1, 0], [$values[0]['placesLeft'], $values[0]['listed'], count($values[0]['offers'])], 'l\'offre échue ne rend pas la place à l\'accueil');

		// Une troisième place : Basile reçoit l'une, l'autre reste libre et personne d'autre n'attend.
		$this->tune($eContract, ['places' => 3]);
		$eContractWaitingSecond = $this->offerTo($eContract, $eCustomerSecond);

		$values = DashboardLib::load('amap-places', $eStructureAmap);

		$this->assertEquals([1, 0, 1], [$values[0]['placesLeft'], $values[0]['listed'], count($values[0]['offers'])], 'la place libre sans liste ne se lit pas');

		$html = $this->board($eStructureAmap);

		$this->assertTrue(str_contains($html, 'href="'.ContractUi::urlContract($eStructureAmap, $eContract).'"'), 'la place libre sans liste ne mène pas au contrat');

		ContractWaitingLib::decline($eContractWaitingSecond);

		$this->assertEquals(NULL, DashboardLib::load('amap-places', $eStructureAmap), 'un contrat sans liste garde sa carte');

	}

	public function testTheMemberHomeSaysTheRankThenTheOfferedPlace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst] = $this->offerScene();

		$data = $this->home($eStructureAmap);

		$this->assertEquals(0, $data->cSubscriptionRunning->count(), 'témoin : Lison tient un contrat');
		$this->assertEquals(
			[[$eContract['id'], 1]],
			$data->cContractWaiting->makeArray(fn(ContractWaiting $eContractWaiting) => [$eContractWaiting['contract']['id'], $eContractWaiting['rank']]),
			'l\'accueil ne prépare pas la liste de Lison avec son rang'
		);
		$this->assertTrue($data->cContractWaiting->find(fn(ContractWaiting $eContractWaiting) => $eContractWaiting->isOfferRunning())->empty(), 'l\'accueil prépare une place proposée à Lison avant toute offre');
		$this->assertFalse($data->cContractOpen->offsetExists($eContract['id']), 'l\'accueil redonne parmi les contrats ouverts le contrat où Lison attend');

		$this->offerTo($eContract, $eCustomerFirst);

		$data = $this->home($eStructureAmap);

		$this->assertEquals(1, $data->cContractWaiting->count(), 'l\'accueil redit le rang de Lison à côté de la place qu\'on lui propose');

		$eContractWaiting = $data->cContractWaiting->first();

		$this->assertTrue($eContractWaiting->isOfferRunning(), 'l\'accueil ne prépare pas la place proposée à Lison');

		$this->assertEquals([$eContract['id'], date('Y-m-d', \Clock::shift('+'.ContractWaiting::OFFER_DAYS.' days'))], [$eContractWaiting['contract']['id'], $eContractWaiting['offeredUntil']], 'l\'accueil ne prépare pas la place proposée avec son échéance');

	}

	public function testTheProducerHomeCountsThePlacesToOffer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eCustomerFirst] = $this->offerScene();

		$eProducer = $eContract['producer'];

		$data = $this->producerHome($eContract);

		$this->assertEquals(
			[[$eContract['id'], 1, 2, 1]],
			array_map(fn(array $contract) => [$contract['id'], $contract['placesLeft'], $contract['listed'], $contract['offerable']], $data->placesToOffer),
			'l\'accueil du producteur ne compte pas la place libérée'
		);
		$this->assertEquals(1, $data->eProducer['todo'], '« À traiter » ne compte pas la place à proposer');
		$this->assertEquals(1, $this->listCount($eProducer), 'la carte de la liste des AMAP ne compte pas la place à proposer');

		// Trois places de plus pour deux personnes qui attendent : on n'en propose que deux.
		$this->tune($eContract, ['places' => 5]);

		$this->assertEquals(2, $this->producerHome($eContract)->placesToOffer[0]['offerable'], 'le producteur a plus de places à proposer que de personnes qui attendent');

		$this->tune($eContract, ['places' => 2]);

		$this->offerTo($eContract, $eCustomerFirst);

		$data = $this->producerHome($eContract);

		$this->assertEquals([[], 0], [$data->placesToOffer, $data->eProducer['todo']], 'la place proposée reste à proposer');
		$this->assertEquals(0, $this->listCount($eProducer), 'la carte de la liste des AMAP compte une place déjà proposée');

	}

	public function testTheFreedPlaceSaysTheDistributionsLeft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract] = $this->offerScene();

		[, , $cDistribution] = $this->sceneParts;

		$this->assertEquals($cDistribution->count(), DashboardLib::load('amap-places', $eStructureAmap)[0]['distributions'], 'avant la saison, la place ne vaut pas toute la saison');

		// Le jour de la troisième distribution, elle compte encore : il en reste toutes moins deux.
		$this->setClock($this->nth($cDistribution, 2)['shopDate']['deliveryDate'].' 08:00:00');

		$this->assertEquals($cDistribution->count() - 2, DashboardLib::load('amap-places', $eStructureAmap)[0]['distributions'], 'les distributions passées comptent, ou celle du jour ne compte pas');

		$cDistributionCanceled = new \Collection([$this->nth($cDistribution, 5)]);

		$fw = new \FailWatch();
		DistributionLib::prepareCancelCollection($cDistributionCanceled);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('annulation refusée : '.json_encode($fw->get())));

		DistributionLib::cancelCollection($cDistributionCanceled);

		$this->assertEquals($cDistribution->count() - 3, DashboardLib::load('amap-places', $eStructureAmap)[0]['distributions'], 'une distribution annulée compte');

	}

	public function testAPlaceFreedByAStopIsFreeFromTheStop(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond] = $this->stopScene();

		[$eProduct, $ePoint, $cDistribution] = $this->sceneParts;

		$freeFrom = $this->getDeliveryDate($this->nth($cDistribution, 3));

		$this->assertEquals(1, SubscriptionLib::getPlacesLeft($eContract), 'témoin : la place de la souscription arrêtée ne compte pas comme libre');
		$this->assertEquals($freeFrom, SubscriptionLib::getPlaceFreeFrom($eContract), 'la place libérée par l\'arrêt ne l\'est pas à la première distribution qui suit la date d\'arrêt');

		$this->assertEquals($freeFrom, $this->tabData($eContract)->eContract['placeFreeFrom'], 'l\'onglet ne dit pas avant de la proposer que la place n\'est libre qu\'à une date à venir');

		$eContractWaiting = $this->offerTo($eContract, $eCustomerFirst);

		$placeFreeFrom = SubscriptionLib::getPlaceFreeFrom(ContractLib::getById($eContract['id']), new \Collection([$eCustomerFirst]));

		$this->assertEquals($freeFrom, $placeFreeFrom, 'la place proposée ne se libère pas à la même date pour celle à qui elle revient');

		[, $text] = ContractWaitingUi::getOfferMail(ContractWaitingLib::getById($eContractWaiting['id']), $placeFreeFrom);

		$this->assertTrue(str_contains($text, ContractWaitingUi::getDay($freeFrom)), 'l\'e-mail ne dit pas à partir de quand la place est libre');

		$this->connect($this->userEmployee);

		$form = $this->renderView('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire', 'amap/subscription', '/amap/{id@int}/contrats/{contract@int}/souscrire');

		$this->assertFalse(str_contains($form, 'value="'.$this->nth($cDistribution, 0)['id'].'"'), 'le formulaire propose une distribution où la place est encore prise');

		// Un geste du formulaire rechiffre à partir de la même date que le premier rendu.
		$planned = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/subscription:planned', $this->post($eContract, $eCustomerFirst, $eProduct, $ePoint, $cDistribution->getIds())));

		$this->assertEquals($freeFrom, $planned->eSubscription['startAt'], 'un geste du formulaire chiffre à partir d\'une distribution où la place est encore prise');

		// Toutes les dates du contrat sont postées : celles d'avant ne doivent pas être retenues.
		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomerFirst, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent()),
			'l\'adhérent ne souscrit pas la place proposée'
		);

		$eSubscription = Subscription::model()
			->select(Subscription::getSelection())
			->whereContract($eContract)
			->whereCustomer($eCustomerFirst)
			->get();

		$this->assertEquals($freeFrom, $eSubscription['startAt'], 'la souscription ne commence pas là où la place se libère');
		$this->assertEquals($freeFrom, SubscriptionDistributionLib::getFirstDateFrom($eSubscription, $eContract['startAt']), 'la souscription retient une distribution où la place est encore prise');

		$eProducer = $this->producer($eContract);

		foreach($cDistribution as $eDistribution) {
			$this->assertTrue($this->engaged($eProducer, $eDistribution)->count() <= $eContract['places'], 'la distribution du '.$this->getDeliveryDate($eDistribution).' sert plus de paniers que de places');
		}

	}

	/**
	 * La place libérée par un arrêt ne l'est qu'à une date à venir : la carte du contrat ouvert,
	 * l'en-tête du contrat, la carte de l'accueil du bureau et celle de la place proposée la lisent, et
	 * l'accueil compte ce que vaut la place à partir d'elle.
	 */
	public function testAPlaceFreedByAStopSaysItsDateWhereverItIsRead(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst] = $this->stopScene();

		[, , $cDistribution] = $this->sceneParts;

		$freeFrom = $this->getDeliveryDate($this->nth($cDistribution, 3));

		// La carte du contrat ouvert, préparée comme l'accueil la prépare : Basile, qui l'a résilié, ne
		// se la voit plus proposer (F6, point 1), et Lison attend sur sa liste, donc la carte se lit pour
		// un adhérent qui n'y tient rien.
		$cContractOpen = SubscriptionLib::getSubscribableByAmap($eStructureAmap)->find(fn(Contract $eContractSubscribable) => $eContractSubscribable->is($eContract));

		SubscriptionLib::fillPlacesLeft($cContractOpen);
		SubscriptionLib::fillPlaceFreeFrom($cContractOpen);

		$eContractOpen = $cContractOpen->first();

		$this->assertEquals([1, $freeFrom], [$eContractOpen['placesLeft'], $eContractOpen['placeFreeFrom']], 'la carte du contrat ouvert ne dit pas à partir de quand la place est libre');

		$this->connect($this->userProducer);

		$eContractTab = $this->tabData($eContract)->eContract;

		$this->assertEquals([1, $freeFrom], [$eContractTab['placesLeft'], $eContractTab['placeFreeFrom']], 'l\'en-tête du contrat ne dit pas à partir de quand la place est libre');

		$values = DashboardLib::load('amap-places', $eStructureAmap);

		$this->assertEquals([$freeFrom, $cDistribution->count() - 3], [$values[0]['placeFreeFrom'], $values[0]['distributions']], 'l\'accueil compte la place depuis aujourd\'hui et non depuis la date où elle se libère');

		$eContractWaiting = $this->offerTo($eContract, $eCustomerFirst);

		$this->assertEquals($freeFrom, DashboardLib::load('amap-places', $eStructureAmap)[0]['placeFreeFrom'], 'la place proposée perd sa date sur l\'accueil');

		$this->assertEquals($freeFrom, $this->tabData($eContract)->eContract['cContractWaiting'][$eContractWaiting['id']]['placeFreeFrom'], 'la ligne de la place proposée ne dit pas à partir de quand elle est libre');

		$this->connect($this->userEmployee);

		$eContractWaitingCard = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'))->cContractWaiting->find(fn(ContractWaiting $eContractWaitingRead) => $eContractWaitingRead['contract']->is($eContract))->first();

		$this->assertEquals($freeFrom, $eContractWaitingCard['placeFreeFrom'], 'la carte de la place proposée ne dit pas à partir de quand la place est libre');

		// Odile, Basile jusqu'à son arrêt et l'offre à Lison tiennent trois places : la quatrième est
		// libre dès aujourd'hui, et l'en-tête ne date plus rien.
		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => 4]);

		$eContractTab = $this->tabData($eContract)->eContract;

		$this->assertEquals(2, $eContractTab['placesLeft'], 'témoin : l\'en-tête ne compte plus les places libres');
		$this->assertEquals(NULL, $eContractTab['placeFreeFrom'], 'l\'en-tête date une place libre dès aujourd\'hui');

	}

	public function testWhatWasPreparedBeforeTheStopDoesNotTakeTheDatesBefore(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond] = $this->stopScene(draftFirst: TRUE);

		[$eProduct, $ePoint, $cDistribution] = $this->sceneParts;

		// Une souscription en un passage préparée avant l'arrêt, sans `prepareStart()`, garde toute la
		// saison : la création la recompte sous le verrou.
		$input = $this->post($eContract, $eCustomerSecond, $eProduct, $ePoint, $cDistribution->getIds());

		$eSubscriptionLate = SubscriptionLib::getNew($eContract);

		$fw = new \FailWatch();

		SubscriptionLib::prepareCreate($eSubscriptionLate, $eStructureAmap);
		SubscriptionLib::prepareKept($eSubscriptionLate, $input);
		$eSubscriptionLate->build(SubscriptionLib::getPropertiesCreate(), $input);

		$this->assertEquals([], $fw->format(), 'témoin : la souscription préparée avant l\'arrêt est refusée avant la création');

		$eSubscriptionLate['status'] = Subscription::SIGNED;
		$eSubscriptionLate['signedAt'] = \Clock::datetime();

		SubscriptionLib::create($eSubscriptionLate);

		$this->assertTrue($fw->has('Subscription::contract.freeFrom'), 'une souscription qui garde les distributions d\'avant la place libre naît signée');
		$this->assertFalse($eSubscriptionLate->offsetExists('id'), 'la souscription refusée est écrite quand même');

		$eSubscription = Subscription::model()
			->select(['id'])
			->whereContract($eContract)
			->whereCustomer($eCustomerFirst)
			->get();

		$this->connect($this->userProducer);

		$this->assertEquals([\FailAction::class, 'Subscription::contract.signFreeFrom'], $this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()), 'un brouillon qui garde les distributions d\'avant la place libre se signe');
		$this->assertEquals(Subscription::DRAFT, SubscriptionLib::getById($eSubscription['id'])['status'], 'le brouillon refusé est signé quand même');

	}

	/**
	 * Deux places libres et deux arrêts qui courent à des bornes différentes : après la plus proche des
	 * deux bornes, chaque distribution garde déjà une place, celle de l'arrêt le plus court. C'est elle
	 * qui décide, et non la plus lointaine.
	 */
	public function testTwoStopsFreeThePlacesFromTheNearestBound(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , $eCustomerSecond] = $this->fullScene();

		[$eProduct, $ePoint, $cDistribution] = $this->sceneParts;

		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => 3]);

		$eContract = ContractLib::getById($eContract['id']);

		$eSubscriptionSecond = $this->engage($eStructureAmap, $eContract, $eCustomerSecond, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionThird = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Mathis'), $eProduct, $ePoint, $cDistribution);

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscriptionSecond['id'], Subscription::getSelection()), [
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, 2)),
			'canceledReason' => 'zzTest arrêt'
		]);

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscriptionThird['id'], Subscription::getSelection()), [
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, 5)),
			'canceledReason' => 'zzTest arrêt'
		]);

		$eContract = ContractLib::getById($eContract['id']);

		$this->assertEquals(2, SubscriptionLib::getPlacesLeft($eContract), 'témoin : les places des deux souscriptions arrêtées ne comptent pas comme libres');
		$this->assertEquals($this->getDeliveryDate($this->nth($cDistribution, 3)), SubscriptionLib::getPlaceFreeFrom($eContract), 'deux places libres ne le sont pas dès la plus proche des deux bornes');

	}

	/**
	 * Un arrêt borné à la dernière distribution du contrat ne libère la place pour aucune : la date
	 * rendue est le lendemain, après tout le calendrier, et rien ne reste à prendre.
	 */
	public function testAStopAtTheLastDistributionFreesNoDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond] = $this->fullScene();

		[$eProduct, $ePoint, $cDistribution] = $this->sceneParts;

		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => 2]);

		$eContract = ContractLib::getById($eContract['id']);

		$eSubscriptionSecond = $this->engage($eStructureAmap, $eContract, $eCustomerSecond, $eProduct, $ePoint, $cDistribution);

		$dateLast = $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1));

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscriptionSecond['id'], Subscription::getSelection()), [
			'endAt' => $dateLast,
			'canceledReason' => 'zzTest arrêt'
		]);

		$eContract = ContractLib::getById($eContract['id']);

		$this->assertEquals(new \DateTimeImmutable($dateLast)->modify('+1 day')->format('Y-m-d'), SubscriptionLib::getPlaceFreeFrom($eContract), 'la place gardée jusqu\'à la dernière distribution se libère avant la fin du calendrier');

		$eSubscription = SubscriptionLib::getNew($eContract);

		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);
		SubscriptionLib::prepareStart($eSubscription, $eCustomerFirst);

		[$cDistributionRemaining] = SubscriptionLib::getDistributionsNew($eSubscription);

		$this->assertEquals(0, $cDistributionRemaining->count(), 'une souscription sur la place gardée jusqu\'à la dernière distribution a encore une distribution à prendre');

	}

	/**
	 * Paulin, le producteur, est aussi adhérent et tient une place proposée sur la liste : la place
	 * est libre pour lui dès aujourd'hui, pour les autres seulement après l'arrêt de Basile. Quand il
	 * inscrit Lison, la date de début se compte pour elle, que `create()` et `sign()` compteront.
	 */
	public function testTheStartIsCountedForTheEnrolledMemberNotForTheOneWhoEnrolls(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond] = $this->fullScene();

		[$eProduct, $ePoint, $cDistribution] = $this->sceneParts;

		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => 3]);

		$eContract = ContractLib::getById($eContract['id']);

		$eSubscriptionSecond = $this->engage($eStructureAmap, $eContract, $eCustomerSecond, $eProduct, $ePoint, $cDistribution);

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscriptionSecond['id'], Subscription::getSelection()), [
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, 2)),
			'canceledReason' => 'zzTest arrêt'
		]);

		$eCustomerProducer = $this->customer($eStructureAmap, 'Paulin', $this->getUser($this->userProducer));

		// Posée sans la porte de l'inscription, pour la raison écrite sur `testAProducerWhoIsAnAdherentTakesTheOfferedPlace()`.
		ContractWaitingLib::create(new ContractWaiting([
			'contract' => $eContract,
			'customer' => $eCustomerProducer,
			'listedAt' => '2026-06-01 09:00:00'
		]));

		$this->offerTo($eContract, $eCustomerProducer);

		$eContract = ContractLib::getById($eContract['id']);

		$freeFrom = $this->getDeliveryDate($this->nth($cDistribution, 3));

		$this->assertEquals(NULL, SubscriptionLib::getPlaceFreeFrom($eContract, new \Collection([$eCustomerProducer])), 'témoin : la place proposée au producteur ne lui est pas libre dès aujourd\'hui');
		$this->assertEquals($freeFrom, SubscriptionLib::getPlaceFreeFrom($eContract, new \Collection([$eCustomerFirst])), 'témoin : la place libre pour Lison ne l\'est pas après l\'arrêt de Basile');

		// Toutes les dates du contrat sont postées : celles d'avant ne doivent pas être retenues.
		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doCreate', $this->post($eContract, $eCustomerFirst, $eProduct, $ePoint, $cDistribution->getIds()) + ['origin' => 'contract']),
			'le producteur qui tient une place proposée n\'inscrit pas Lison sur la place libre après l\'arrêt'
		);

		$eSubscription = Subscription::model()
			->select(Subscription::getSelection())
			->whereContract($eContract)
			->whereCustomer($eCustomerFirst)
			->get();

		$this->assertEquals($freeFrom, $eSubscription['startAt'], 'l\'inscription de Lison commence là où la place est libre pour le producteur');
		$this->assertEquals($freeFrom, SubscriptionDistributionLib::getFirstDateFrom($eSubscription, $eContract['startAt']), 'le brouillon de Lison garde une distribution d\'avant la place libre');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()), 'le brouillon de Lison ne se signe pas');

	}

	public function testADraftOvertakenByAnOfferIsNotOfferedForSignature(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond] = $this->fullScene();

		[$eProduct, $ePoint, $cDistribution] = $this->sceneParts;

		// Trois places : Odile et Basile engagés, et Lison qui laisse un brouillon sur toute la saison
		// quand la troisième est libre.
		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => 3]);

		$eContract = ContractLib::getById($eContract['id']);

		$eSubscriptionSecond = $this->engage($eStructureAmap, $eContract, $eCustomerSecond, $eProduct, $ePoint, $cDistribution);
		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomerFirst, $eProduct, $ePoint, $cDistribution->getIds()));

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscriptionSecond['id'], Subscription::getSelection()), [
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, 2)),
			'canceledReason' => 'zzTest arrêt'
		]);

		$this->assertEquals(NULL, SubscriptionLib::getPlaceFreeFromRefused(SubscriptionLib::getById($eSubscription['id']), ContractLib::getById($eContract['id'])), 'témoin : le brouillon de Lison ne se signe pas sur la place encore libre');

		// Mathis, sur la liste, reçoit la place libre : il ne reste à Lison que celle de Basile, libre
		// après son arrêt.
		$eCustomerMathis = $this->customer($eStructureAmap, 'Mathis');

		ContractWaitingLib::create(new ContractWaiting([
			'contract' => $eContract,
			'customer' => $eCustomerMathis,
			'listedAt' => '2026-06-01 09:00:00'
		]));

		$this->offerTo($eContract, $eCustomerMathis);

		$freeFrom = $this->getDeliveryDate($this->nth($cDistribution, 3));

		$this->assertEquals($freeFrom, SubscriptionLib::getPlaceFreeFromRefused(SubscriptionLib::getById($eSubscription['id']), ContractLib::getById($eContract['id'])), 'la signature du brouillon n\'est pas refusée faute de place libre avant la date de l\'offre');

		$panel = $this->signPanel($eSubscription);

		$this->assertFalse(str_contains($panel, '/amap/subscription:doSign'), 'le panneau du producteur propose une signature qu\'il sait refusée');
		$this->assertTrue(str_contains($panel, 'data-ajax="/amap/subscription:doDelete" post-id="'.$eSubscription['id'].'"'), 'le panneau du producteur ne propose pas de repartir du brouillon');

		$this->connect($this->userEmployee);

		$panel = $this->signPanel($eSubscription);

		$this->assertFalse(str_contains($panel, '/amap/subscription:doSign'), 'le panneau de Lison propose une signature qu\'il sait refusée');
		$this->assertFalse(str_contains($panel, 'subscription:doDelete'), 'le panneau de Lison propose une suppression dont l\'écran d\'arrivée lui est fermé');

		$this->assertEquals([\FailAction::class, 'Subscription::contract.signFreeFrom'], $this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()), 'un brouillon dépassé par une offre se signe');

		$eSubscription = SubscriptionLib::getById($eSubscription['id']);

		$this->assertEquals(Subscription::DRAFT, $eSubscription['status'], 'le brouillon refusé est signé quand même');
		$this->assertEquals($this->getDeliveryDate($this->nth($cDistribution, 0)), SubscriptionDistributionLib::getFirstDateFrom($eSubscription, $eContract['startAt']), 'le refus retire en silence des distributions du brouillon');

	}

	/** Le corps du panneau de signature d'un brouillon, préparé par la route `sign` et rendu comme la vue le rend. */
	private function signPanel(Subscription $eSubscription): string {

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/subscription:sign', ['id' => $eSubscription['id']], 'GET'));

		return new SubscriptionUi()->sign($data->e, $data->counts, $data->placeFreeFrom)->body;

	}

	/**
	 * Un contrat de deux places, Odile et Basile engagés sur toute la saison, et Basile qui s'arrête
	 * après la troisième distribution, sa souscription gardant ses trois premières. Lison attend sur la
	 * liste, ou a laissé avec `$draftFirst` un brouillon sur toute la saison quand le contrat avait
	 * encore trois places. Le producteur est connecté.
	 */
	private function stopScene(bool $draftFirst = FALSE): array {

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond] = $this->fullScene();

		[$eProduct, $ePoint, $cDistribution] = $this->sceneParts;

		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => $draftFirst ? 3 : 2]);

		$eContract = ContractLib::getById($eContract['id']);

		$eSubscriptionSecond = $this->engage($eStructureAmap, $eContract, $eCustomerSecond, $eProduct, $ePoint, $cDistribution);

		if($draftFirst) {
			$this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomerFirst, $eProduct, $ePoint, $cDistribution->getIds()));
			$this->tune($eContract, ['places' => 2]);
		} else {
			$this->connect($this->userEmployee);
			$this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]);
			$this->connect($this->userProducer);
		}

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscriptionSecond['id'], Subscription::getSelection()), [
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, 2)),
			'canceledReason' => 'zzTest arrêt'
		]);

		return [$eStructureAmap, ContractLib::getById($eContract['id']), $eCustomerFirst, $eCustomerSecond];

	}

	/** Le bloc des places libérées tel que l'accueil du bureau le rend. */
	public function testTheMembershipRequestAsksTheListAndTheRankComesWithTheAcceptance(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eCustomerFirst, $eCustomerSecond, $eUserSecond] = $this->fullScene();

		$this->openForm($eStructureAmap);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/adherer');
		$form = new MembershipRequestUi()->getForm($data->eStructure, $data->eConfiguration, $data->e);

		$this->assertTrue(str_contains($form, 'name="contracts[]" type="checkbox" value="'.$eContract['id'].'"'), 'le formulaire ne propose pas la liste du contrat complet');

		$eMembershipRequest = $this->request($eStructureAmap, [(string)$eContract['id'], '999999999']);

		$this->assertEquals([$eContract['id']], $eMembershipRequest['contracts'], 'la demande garde un contrat que le formulaire ne propose pas');
		$this->assertEquals(0, ContractWaiting::model()->whereContract($eContract)->count(), 'la demande en attente a créé une ligne de liste');

		$this->setClock('2026-06-03 09:00:00');
		$this->connect($eUserSecond['id']);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]), 'Basile ne s\'inscrit pas pendant que la demande attend');

		$this->setClock('2026-06-08 10:00:00');
		$this->connect(self::USER);

		$data = $this->acceptData($eMembershipRequest);

		$this->assertEquals([$eContract['id']], $data->cContractFull->getIds(), 'le panneau ne prépare pas le contrat encore complet');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'le bureau n\'accepte pas');

		$eMembershipRequest = MembershipRequestLib::getById($eMembershipRequest['id']);
		$cContractWaiting = ContractWaitingLib::getActiveByContract(ContractLib::getById($eContract['id']));

		$this->assertEquals([$eCustomerSecond['id'], $eMembershipRequest['customer']['id']], $cContractWaiting->getColumnCollection('customer')->getIds(), 'le foyer n\'est pas inscrit derrière Basile');

		$eContractWaiting = $cContractWaiting->last();

		$this->assertEquals('2026-06-08 10:00:00', $eContractWaiting['listedAt'], 'le rang ne se prend pas à l\'accord du bureau');
		$this->assertEquals($eMembershipRequest['id'], $eContractWaiting['membershipRequest']['id'], 'la ligne ne mène pas à la demande');

	}

	public function testTheRequestsPageNamesTheAskedList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract] = $this->fullScene();

		$this->openForm($eStructureAmap);
		$this->request($eStructureAmap, [(string)$eContract['id']]);

		$this->connect(self::USER);

		$data = $this->viewData('ferme/'.$eStructureAmap['id'].'/demandes', ['tab' => MembershipRequest::WAITING]);
		$cMembershipRequestAsked = $data->cMembershipRequest->find(fn(MembershipRequest $eMembershipRequest) => in_array($eContract['id'], $eMembershipRequest['cContract']->getIds()));

		$this->assertTrue($cMembershipRequestAsked->notEmpty(), 'la page des demandes ne nomme pas la liste demandée');

	}

	public function testAContractThatReopenedAPlaceGetsNoLineOnAcceptance(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract] = $this->fullScene();

		$this->openForm($eStructureAmap);

		$eMembershipRequest = $this->request($eStructureAmap, [(string)$eContract['id']]);

		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => 2]);

		$this->connect(self::USER);

		$this->assertTrue($this->acceptData($eMembershipRequest)->cContractFull->empty(), 'le panneau annonce un rang sur un contrat qui a une place');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'le bureau n\'accepte pas');

		$this->assertEquals(0, ContractWaiting::model()->whereContract($eContract)->count(), 'l\'acceptation inscrit le foyer sur un contrat qui a une place');

	}

	public function testAHouseholdAlreadyListedIsAcceptedWithoutASecondLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract] = $this->fullScene();

		$this->openForm($eStructureAmap);

		// Le foyer est déjà connu du collectif sous l'adresse de la demande, que la réception rattache à
		// sa fiche, et il attend déjà sur le contrat.
		$eCustomerLea = $this->customer($eStructureAmap, 'Léa');
		$eCustomerLea['oldEmail'] = NULL;
		$eCustomerLea['email'] = 'zztest.lea.attente@example.org';
		\selling\CustomerLib::update($eCustomerLea, ['email']);

		ContractWaitingLib::create(new ContractWaiting([
			'contract' => $eContract,
			'customer' => $eCustomerLea,
			'listedAt' => '2026-06-01 09:00:00'
		]));

		$eMembershipRequest = $this->request($eStructureAmap, [(string)$eContract['id']]);

		$this->assertEquals($eCustomerLea['id'], $eMembershipRequest['customer']['id'], 'témoin : la demande n\'est pas rattachée à la fiche de Léa');

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'la ligne déjà active fait échouer l\'acceptation');

		$eMembershipRequest = MembershipRequestLib::getById($eMembershipRequest['id']);

		$this->assertEquals(MembershipRequest::ACCEPTED, $eMembershipRequest['status'], 'la demande n\'est pas acceptée');
		$this->assertTrue($eMembershipRequest['membership']->notEmpty(), 'l\'adhésion est annulée avec la ligne en double');
		$this->assertEquals(1, ContractWaitingLib::getActiveByContract(ContractLib::getById($eContract['id']))->find(fn(ContractWaiting $e) => $e['customer']->is($eCustomerLea))->count(), 'Léa attend deux fois sur le même contrat');

	}

	/** Ce que la page du panneau d'acceptation prépare pour le bureau connecté. */
	private function acceptData(MembershipRequest $eMembershipRequest): \stdClass {

		$action = $this->executePageAction('amap/membershipRequest:accept', ['id' => $eMembershipRequest['id']], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'le panneau d\'acceptation ne s\'ouvre pas au bureau');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Le formulaire public ouvert sur le collectif de la scène, sans champ facultatif. */
	private function openForm(\structure\Structure $eStructureAmap): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['form'];
		$eConfiguration['formFields'] = [];
		ConfigurationLib::update($eConfiguration, ['features', 'formFields']);

		$this->forgetSeed();

	}

	/** Une demande d'adhésion envoyée par le formulaire public, confirmée par le lien de son e-mail. */
	private function request(\structure\Structure $eStructureAmap, array $contracts): MembershipRequest {

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/'.$eStructureAmap['id'].'/adherer/:doCreate', [
			'firstName' => 'Léa',
			'lastName' => 'zzTest Attente',
			'email' => 'zztest.lea.attente@example.org',
			'phone' => '0639980000',
			'contracts' => $contracts
		]), 'la demande d\'adhésion n\'est pas reçue');

		$eMembershipRequest = MembershipRequest::model()
			->select(MembershipRequest::getSelection())
			->whereAmap($eStructureAmap)
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals([\AmapBaseAction::class, NULL], $this->executePage('amap/'.$eStructureAmap['id'].'/adherer/confirmer', ['token' => $eMembershipRequest['token']], 'GET'), 'le lien de l\'e-mail ne se suit pas');

		return MembershipRequestLib::getById($eMembershipRequest['id']);

	}

	private function board(\structure\Structure $eStructureAmap): string {
		return new DashboardUi()->render('amap-places', $eStructureAmap, DashboardLib::load('amap-places', $eStructureAmap));
	}

	/**
	 * Lison puis Basile attendent, et le producteur ouvre une seconde place : une place libre, que le
	 * producteur est connecté pour proposer.
	 */
	private function offerScene(): array {

		$scene = $this->fullScene();

		[$eStructureAmap, $eContract, , , $eUserSecond] = $scene;

		$this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]);

		$this->setClock('2026-06-02 10:00:00');
		$this->connect($eUserSecond['id']);
		$this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]);

		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => 2]);

		$scene[1] = ContractLib::getById($eContract['id']);

		return $scene;

	}

	/** La place proposée par le producteur à cet inscrit. */
	private function offerTo(Contract $eContract, \selling\Customer $eCustomer): ContractWaiting {

		$this->connect($this->userProducer);

		$eContractWaiting = ContractWaitingLib::getActiveByContractAndCustomer($eContract, $eCustomer);

		$this->executePage('amap/contractWaiting:doOffer', ['id' => $eContractWaiting['id']]);

		return ContractWaitingLib::getById($eContractWaiting['id']);

	}

	/** Ce que l'accueil de l'AMAP prépare pour Lison. */
	private function home(\structure\Structure $eStructureAmap): \stdClass {

		$this->connect($this->userEmployee);
		$this->forgetSeed();

		return $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));

	}

	/** Ce que l'accueil d'AMAP du producteur prépare, connecté comme tel. */
	private function producerHome(Contract $eContract): \stdClass {

		$this->connect($this->userProducer);

		return $this->viewData('ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id']);

	}

	/** Le compte de la carte du producteur dans la liste de ses AMAP. */
	private function listCount(Producer $eProducer): int {

		$cProducer = new \Collection([$eProducer['id'] => new Producer(['id' => $eProducer['id']])]);

		ContractWaitingLib::fillPlacesToOfferByProducers($cProducer);

		return $cProducer[$eProducer['id']]['placesToOffer'];

	}

	/** L'onglet Liste d'attente du producteur, connecté comme tel. */
	private function tab(Contract $eContract): string {

		$this->connect($this->userProducer);

		return $this->renderView(
			'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/attente',
			'amap/contract',
			'/ferme/{id}/amap/{amap}/contrats/{contract@int}/attente'
		);

	}

	/** Ce que l'onglet Liste d'attente du producteur prépare. */
	private function tabData(Contract $eContract): \stdClass {

		$this->connect($this->userProducer);

		return $this->viewData('ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/attente');

	}

	/** Basile, que rien ne lie au contrat, est le témoin : la porte n'est pas fermée pour tous. */
	private function assertWitnessJoins(Contract $eContract, \user\User $eUserWitness): void {

		$this->connect($eUserWitness['id']);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]), 'témoin : un adhérent que rien ne lie au contrat ne s\'inscrit pas');

	}

	/**
	 * Un contrat d'une place, prise par Odile, que le producteur a engagée. Lison, reliée au compte de
	 * l'employé, et Basile, relié à un compte neuf, sont adhérents d'un collectif qui n'exige pas
	 * l'adhésion. La scène se joue au nom de Lison.
	 */
	private function fullScene(): array {

		$this->setClock('2026-06-01 10:00:00');

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = [];
		ConfigurationLib::update($eConfiguration, ['features']);
		$this->forgetSeed();

		$eCustomerFirst = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$eUserSecond = $this->createMember();
		$eCustomerSecond = $this->customer($eStructureAmap, 'Basile', $eUserSecond);

		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => 1]);
		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Odile'), $eProduct, $ePoint, $cDistribution);

		$this->sceneParts = [$eProduct, $ePoint, $cDistribution];

		$this->connect($this->userEmployee);

		return [$eStructureAmap, ContractLib::getById($eContract['id']), $eCustomerFirst, $eCustomerSecond, $eUserSecond, SubscriptionLib::getById($eSubscription['id'])];

	}

	/** « Mes contrats » de l'adhérent connecté, préparé par sa route et rendu comme la vue le rend. */
	private function contracts(\structure\Structure $eStructureAmap): string {

		$this->forgetSeed();

		$data = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));

		return new SubscriptionUi()->getSpace($data->eStructure, $data->cSubscriptionSubscribed, $data->subscribedFrom, $data->cSubscriptionContinued, $data->cSubscriptionRunning, $data->cSubscriptionOver, $data->cContractWaiting, $data->contractsRunning, $data->cContractOpen, $data->membershipMissing, $data->eConfiguration);

	}

	private function createMember(): \user\User {

		// Construit à la main comme dans `SubscriptionSubscribeTest::createMember()` : l'inscription
		// construit le compte avec son mot de passe et sa confirmation, que ce compte de décor n'a pas.
		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Attente',
			'email' => 'zztest.liste.attente@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		\user\UserLib::create($eUser);

		return $this->getUser($eUser['id']);

	}

}
?>
