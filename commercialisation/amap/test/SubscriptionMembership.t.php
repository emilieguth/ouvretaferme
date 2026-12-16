<?php
namespace amap;

/**
 * Q2-cotisation : quand le collectif exige l'adhésion et que l'adhérent n'en a pas de valide, ses
 * écrans remplacent « Souscrire » par la cotisation à régler auprès du bureau.
 *
 * Ce qui s'y prouve :
 * 1. la liste des contrats de l'adhérent, l'accueil de son AMAP et le formulaire de souscription
 *    voient la cotisation à régler, la liste et le formulaire retirent « Souscrire », et le rendent
 *    dès que l'adhésion est valide ou que le collectif ne l'exige plus ;
 * 2. l'étape `customer.membership` refuse toujours le POST forgé de l'adhérent sans adhésion ;
 * 3. l'adhésion exigée est celle qui couvre la saison souscrite, jusqu'à sa première distribution :
 *    l'adhérent dont l'adhésion court sans la couvrir la renouvelle en souscrivant, et lui seul ;
 *    qui inscrit un voisin dans ce cas est refusé, sans adhésion écrite, et la complétion le dit ;
 * 4. un brouillon dont l'adhésion a été annulée depuis sa création, ou s'est arrêtée avant le jour
 *    de la signature, ne se signe plus, et l'inscripteur qui s'inscrit lui-même n'a pas la porte
 *    du renouvellement, réservée à la souscription en un passage ;
 * 5. deux engagements simultanés ne renouvellent qu'une adhésion.
 *
 * L'invitation à re-souscrire d'un adhérent sans adhésion en cours, qui la renouvelle en signant,
 * est éprouvée par `ContractRenewInvitationTest::testSigningTheInvitationRenewsTheMembershipOnce()`.
 *
 * Lancement : dev/test package=amap file=SubscriptionMembership
 */
class SubscriptionMembershipTest extends SubscriptionFixtureTest {

	public function testTheAdherentScreensReplaceSubscribeUntilTheMembershipIsValid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$this->configureMembership($eStructureAmap, ['membership'], 25.0);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		$hrefSubscribe = 'href="'.SubscriptionUi::urlSubscribe($eStructureAmap, $eContract).'"';

		[$contracts, $form, $membershipMissing] = $this->screens($eStructureAmap, $eContract);

		$this->assertEquals([TRUE, TRUE, TRUE], $membershipMissing, 'la liste des contrats, l\'accueil de l\'AMAP ou le formulaire de souscription ne voient pas la cotisation à régler');
		$this->assertFalse(str_contains($contracts, $hrefSubscribe), 'la liste des contrats propose encore « Souscrire » sans adhésion valide');
		$this->assertFalse(str_contains($form, '<form'), 'l\'écran de souscription garde ses champs sans adhésion valide');

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		[$class, $reason] = $this->executePage('amap/subscription:doCreate', $input);

		$this->assertEquals(\FailAction::class, $class, 'le POST forgé de l\'adhérent sans adhésion n\'est pas refusé');
		$this->assertTrue(str_contains((string)$reason, 'Subscription::customer.membership'), 'le POST forgé n\'est pas refusé par l\'étape de l\'adhésion ('.var_export($reason, TRUE).')');

		// La souscription en un passage, seule à renouveler une adhésion, n'en invente pas une absente.
		$this->assertEquals([\FailAction::class, 'Subscription::customer.membership'], $this->executePage('amap/subscription:doSubscribe', $input + $this->consent()), 'la souscription en un passage de l\'adhérent sans adhésion n\'est pas refusée par l\'étape de l\'adhésion');

		$this->connect(self::USER);
		$this->configureMembership($eStructureAmap, ['membership'], NULL);
		$this->connect($this->userEmployee);

		[, $form, $membershipMissing] = $this->screens($eStructureAmap, $eContract);

		$this->assertEquals([TRUE, TRUE, TRUE], $membershipMissing, 'sans montant configuré, un écran de l\'adhérent ne voit plus la cotisation à régler');
		$this->assertFalse(str_contains($form, '<form'), 'sans montant configuré, l\'écran de souscription garde ses champs');

		$this->connect(self::USER);

		$eMembership = MembershipLib::getNew($eStructureAmap, $eCustomer);
		$eMembership['amount'] = NULL;
		$eMembership['startAt'] = \Clock::date();
		$eMembership['endAt'] = date('Y-m-d', \Clock::shift('+1 year -1 day'));

		// Sans `build()`, qui vérifierait la période et le montant d'un formulaire du bureau : le décor
		// veut une adhésion valide sans cotisation, donc sans vente.
		MembershipLib::create($eMembership);

		$this->connect($this->userEmployee);

		[$contracts, $form, $membershipMissing] = $this->screens($eStructureAmap, $eContract);

		$this->assertEquals([FALSE, FALSE, FALSE], $membershipMissing, 'un écran de l\'adhérent voit encore la cotisation à régler d\'un adhérent à jour');
		$this->assertTrue(str_contains($contracts, $hrefSubscribe), 'la liste des contrats ne rend pas « Souscrire » à un adhérent à jour');
		$this->assertTrue(str_contains($form, '<form'), 'l\'écran de souscription ne rend pas ses champs à un adhérent à jour');

	}

	public function testACollectiveThatDoesNotAskForMembershipKeepsSubscribe(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene();

		$this->connect(self::USER);

		$this->configureMembership($eStructureAmap, [], 25.0);

		$this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		[$contracts, $form, $membershipMissing] = $this->screens($eStructureAmap, $eContract);

		$this->assertEquals([FALSE, FALSE, FALSE], $membershipMissing, 'la cotisation est réclamée par un collectif qui n\'exige pas l\'adhésion');
		$this->assertTrue(str_contains($contracts, 'href="'.SubscriptionUi::urlSubscribe($eStructureAmap, $eContract).'"'), 'la liste des contrats ne propose pas « Souscrire »');
		$this->assertTrue(str_contains($form, 'type="submit"'), 'le formulaire de souscription n\'a pas de bouton');

	}

	/**
	 * Qui inscrit un tiers apprend l'adhésion à régler dans la liste, puis sous le champ dès
	 * qu'il choisit l'adhérent, par l'étape `customer.membership` que l'enregistrement repasse. Le
	 * message nomme le bureau et lui écrit, ou mène le bureau lui-même à l'adhésion à enregistrer.
	 */
	public function testTheEnrollerSeesTheMissingMembershipBeforeSaving(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene();

		$this->connect(self::USER);

		$this->configureMembership($eStructureAmap, ['membership'], 25.0);

		// Un prénom propre au lancement : la complétion rend vingt noms, et les lancements précédents
		// laissent les leurs dans le collectif.
		$eCustomer = $this->customer($eStructureAmap, 'Zzlison'.uniqid());

		$this->connect($this->userProducer);

		$eCustomerFound = $this->queryCustomer($eContract, $eCustomer);

		$this->assertTrue($eCustomerFound['membershipMissing'], 'la complétion ne voit pas l\'adhésion à régler');

		[$class, $reason] = $this->executePage('amap/subscription:checkCustomer', ['contract' => $eContract['id'], 'customer' => $eCustomer['id']]);

		$this->assertEquals(\FailAction::class, $class, 'le choix d\'un adhérent sans adhésion n\'est pas refusé ('.var_export($reason, TRUE).')');
		$this->assertEquals('Subscription::customer.membership', $reason, 'le refus n\'est pas celui de l\'étape du champ, que `[data-wrapper~="customer"]` rattache sous lui');

		$message = AlertUi::getError('Subscription::customer.membership')($eStructureAmap, $eCustomer);

		$this->assertTrue(str_contains($message, encode($eStructureAmap['name'])), 'le message ne nomme pas le bureau à qui s\'adresser');
		$this->assertTrue(str_contains($message, 'href="mailto:'.encode($eStructureAmap['legalEmail']).'"'), 'le message n\'écrit pas au bureau');

		$this->connect(self::USER);

		$message = AlertUi::getError('Subscription::customer.membership')($eStructureAmap, $eCustomer);

		$this->assertTrue(str_contains($message, 'href="'.MembershipUi::urlCreateForCustomer($eCustomer).'"'), 'le bureau qui inscrit n\'est pas mené à l\'adhésion de cet adhérent');
		$this->assertFalse(str_contains($message, 'mailto:'), 'le bureau est renvoyé à lui-même par courriel');

		$this->connect($this->userEmployee);

		[$class] = $this->executePage('amap/subscription:checkCustomer', ['contract' => $eContract['id'], 'customer' => $eCustomer['id']]);

		// Le contrat ne s'ouvre pas pour qui n'inscrit pas : la page est introuvable.
		$this->assertEquals(\NotExistsAction::class, $class, 'qui n\'inscrit pas lit l\'adhésion d\'un tiers');

		$this->connect(self::USER);

		$eMembership = MembershipLib::getNew($eStructureAmap, $eCustomer);
		$eMembership['amount'] = NULL;
		$eMembership['startAt'] = \Clock::date();
		$eMembership['endAt'] = date('Y-m-d', \Clock::shift('+1 year -1 day'));

		// Sans `build()`, qui vérifierait la période et le montant d'un formulaire du bureau : le décor
		// veut une adhésion valide sans cotisation, donc sans vente.
		MembershipLib::create($eMembership);

		$this->connect($this->userProducer);

		$this->assertFalse($this->queryCustomer($eContract, $eCustomer)['membershipMissing'], 'la complétion marque encore un adhérent à jour');

		[$class, $reason] = $this->executePage('amap/subscription:checkCustomer', ['contract' => $eContract['id'], 'customer' => $eCustomer['id']]);

		$this->assertEquals(\VoidAction::class, $class, 'le choix d\'un adhérent à jour est refusé ('.var_export($reason, TRUE).')');

	}

	/**
	 * Une adhésion qui court aujourd'hui et s'arrête avant le premier panier ne couvre pas la saison :
	 * l'adhérent la renouvelle en souscrivant, par la carte « Mon adhésion » de son formulaire, et
	 * l'adhésion née court jusqu'à la première distribution au moins.
	 */
	public function testTheAdherentRenewsARunningMembershipBySubscribing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$this->configureMembership($eStructureAmap, ['membership'], 25.0);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$dateFirst = $this->getDeliveryDate($this->nth($cDistribution, 0));

		$this->membership($eStructureAmap, $eCustomer, $this->day(10));

		$this->assertTrue($this->day(10) < $dateFirst, 'témoin : l\'adhésion couvre déjà la première distribution');

		$this->connect($this->userEmployee);

		$this->forgetSeed();

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire');

		$this->assertFalse($data->membershipMissing, 'l\'adhérent dont l\'adhésion court lit la cotisation à régler au lieu du formulaire');

		$eMembershipRenewal = $data->eSubscription['eMembershipRenewal'];

		$this->assertTrue($eMembershipRenewal->notEmpty(), 'le formulaire ne propose pas de renouveler l\'adhésion qui ne couvre pas la saison');

		$form = $this->renderAdherentView('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire', 'amap/subscription', '/amap/{id@int}/contrats/{contract@int}/souscrire');

		$this->assertTrue(str_contains($form, 'name="price"'), 'le formulaire ne poste pas le tarif de l\'adhésion renouvelée, que la souscription ne trouverait pas');

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent() + $this->renewalChoice($eMembershipRenewal);

		[$class, $reason] = $this->executePage('amap/subscription:doSubscribe', $input);

		$this->assertEquals(\RedirectAction::class, $class, 'la souscription de l\'adhérent dont l\'adhésion court est refusée ('.var_export($reason, TRUE).')');

		$cMembership = $this->memberships($eCustomer);

		$this->assertEquals(2, $cMembership->count(), 'la souscription ne renouvelle pas une seule adhésion');
		$this->assertTrue($cMembership->first()['endAt'] >= $dateFirst, 'l\'adhésion renouvelée ne couvre pas la première distribution');
		$this->assertEquals(25.0, $cMembership->first()['amount'], 'l\'adhésion renouvelée ne porte pas la cotisation choisie');

		$this->assertEquals(Subscription::SIGNED, $this->subscriptionOf($eContract, $eCustomer)['status'], 'la souscription n\'est pas née signée');

	}

	/**
	 * L'adhésion trop courte d'un voisin ne se renouvelle pas par celui qui l'inscrit, fût-il adhérent
	 * lui-même et inscrivant en un passage : refus de l'étape, ni adhésion ni souscription. La
	 * complétion le marque d'avance, comme l'étape.
	 */
	public function testTheEnrollerDoesNotRenewTheMembershipOfANeighbour(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$this->configureMembership($eStructureAmap, ['membership'], 25.0);

		// Le producteur est aussi adhérent du collectif : il passe la porte de `doSubscribe`, et sa
		// liste d'adhérents engageables est celle de qui inscrit.
		$eCustomerProducer = $this->customer($eStructureAmap, 'Prune', $this->getUser($this->userProducer));
		$this->membership($eStructureAmap, $eCustomerProducer, $this->day(365));

		$eCustomer = $this->customer($eStructureAmap, 'Zzmathis'.uniqid());
		$this->membership($eStructureAmap, $eCustomer, $this->day(10));

		$this->connect($this->userProducer);

		$this->assertTrue($this->queryCustomer($eContract, $eCustomer)['membershipMissing'], 'la complétion annonce à jour un voisin dont l\'adhésion ne couvre pas la saison');

		$eMembershipRenewal = MembershipLib::getNewRenewal($eStructureAmap, $eCustomer, $this->getDeliveryDate($this->nth($cDistribution, 0)));

		// `doSubscribe` n'engage que la fiche de qui est connecté : le voisin y est refusé avant que son
		// adhésion ne soit lue. `doCreate` l'engage, et c'est l'adhésion qui le refuse.
		$refusals = [
			'doSubscribe' => 'Subscription::customer.owned',
			'doCreate' => 'Subscription::customer.membership'
		];

		foreach($refusals as $action => $refusal) {

			$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent() + $this->renewalChoice($eMembershipRenewal);

			$this->assertEquals([\FailAction::class, $refusal], $this->executePage('amap/subscription:'.$action, $input), $action.' n\'est pas refusé pour un voisin dont l\'adhésion ne couvre pas la saison');

		}

		$this->assertEquals(1, $this->memberships($eCustomer)->count(), 'qui inscrit un voisin lui renouvelle son adhésion');
		$this->assertTrue($this->subscriptionOf($eContract, $eCustomer)->empty(), 'le voisin est engagé sans adhésion qui couvre la saison');

	}

	/**
	 * Le brouillon inscrit quand l'adhésion couvrait la saison se signe sur la couverture du jour : une
	 * adhésion annulée depuis ne laisse pas signer sans cotisation.
	 */
	public function testADraftWhoseMembershipWasCanceledIsNotSigned(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$this->configureMembership($eStructureAmap, ['membership'], 25.0);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));
		$eMembership = $this->membership($eStructureAmap, $eCustomer, $this->day(365));

		$this->connect($this->userProducer);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		$this->connect(self::USER);

		MembershipLib::delete(Membership::model()->select(Membership::getSelection())->whereId($eMembership)->get());

		$this->connect($this->userEmployee);

		$this->assertEquals([\FailAction::class, 'Subscription::customer.membership'], $this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()), 'le brouillon se signe sur une adhésion annulée');

		$this->assertEquals(Subscription::DRAFT, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'le brouillon refusé est signé');

	}

	/**
	 * Le brouillon d'une saison commencée se signe sur une adhésion qui court le jour de la signature :
	 * celle qui couvrait le premier panier et s'est arrêtée depuis ne laisse pas signer sans cotisation.
	 */
	public function testADraftOfAStartedSeasonIsNotSignedOnAnEndedMembership(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$this->configureMembership($eStructureAmap, ['membership'], 25.0);

		$dateFirst = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$dateSecond = $this->getDeliveryDate($this->nth($cDistribution, 1));

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));
		$this->membership($eStructureAmap, $eCustomer, $dateFirst);

		$this->connect($this->userProducer);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		// Le lendemain du premier panier, l'adhésion qui le couvrait est échue.
		$this->setClock(new \DateTimeImmutable($dateFirst)->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$this->assertTrue(\Clock::date() < $dateSecond, 'témoin : la saison n\'est pas finie le jour de la signature');

		$this->connect($this->userEmployee);

		$this->assertEquals([\FailAction::class, 'Subscription::customer.membership'], $this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()), 'le brouillon d\'une saison commencée se signe sur une adhésion échue');

		$this->assertEquals(Subscription::DRAFT, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'le brouillon refusé est signé');

	}

	/**
	 * Celui qui inscrit et s'inscrit lui-même laisse un brouillon, qui se signe dans un panneau sans la
	 * carte du tarif : son adhésion en cours qui ne couvre pas la saison ne passe que par la
	 * souscription en un passage, et `doCreate` la refuse.
	 */
	public function testTheEnrollerDoesNotEnrollHimselfOnARunningMembership(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$this->configureMembership($eStructureAmap, ['membership'], 25.0);

		$eCustomerProducer = $this->customer($eStructureAmap, 'Prune', $this->getUser($this->userProducer));
		$this->membership($eStructureAmap, $eCustomerProducer, $this->day(10));

		$this->connect($this->userProducer);

		$input = $this->post($eContract, $eCustomerProducer, $eProduct, $ePoint, $cDistribution->getIds());

		$this->assertEquals([\FailAction::class, 'Subscription::customer.membership'], $this->executePage('amap/subscription:doCreate', $input), 'le producteur s\'inscrit lui-même sur une adhésion qui ne couvre pas la saison');

		$this->assertTrue($this->subscriptionOf($eContract, $eCustomerProducer)->empty(), 'un brouillon naît sans adhésion qui couvre la saison');

	}

	/**
	 * Deux souscriptions qui se décident en même temps lisent toutes deux l'adhésion trop courte. La
	 * seconde écrit après la première : sous le verrou de la fiche, elle relit l'adhésion que la
	 * première vient de renouveler et n'en crée pas d'autre (`createMembershipRenewal()`). La seconde
	 * se rejoue ici par `create()`, avec l'adhésion décidée avant que la première n'écrive.
	 */
	public function testTwoSimultaneousSubscriptionsRenewOneMembership(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// Un second contrat du même producteur sur la même saison : l'adhérent souscrit les deux.
		$eContractOther = $this->contract($this->producer($eContract), $eContract['startAt'], $eContract['endAt']);

		$this->line($eContractOther, $eProduct, ContractProductLib::getByContract($eContract)->first()['catalog']);
		$this->open($eContractOther);

		$this->connect(self::USER);

		$this->configureMembership($eStructureAmap, ['membership'], 25.0);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));
		$this->membership($eStructureAmap, $eCustomer, $this->day(10));

		$this->connect($this->userEmployee);

		$cSubscription = new \Collection();

		foreach([$eContract, $eContractOther] as $eContractSubscribed) {

			$fw = new \FailWatch();

			$eSubscription = SubscriptionLib::getNew(ContractLib::getById($eContractSubscribed['id']));

			SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);
			SubscriptionLib::prepareStart($eSubscription, $eCustomer);

			$input = $this->post($eContractSubscribed, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent();

			SubscriptionLib::prepareKept($eSubscription, $input);

			// La souscription en un passage, comme `doSubscribe` la pose.
			$eSubscription['membershipRenewable'] = TRUE;

			$eSubscription->build(SubscriptionLib::getPropertiesSubscribe($eSubscription), $input, new \PropertyList('create'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('souscription refusée : '.json_encode($fw->get())));

			$eSubscription['eMembershipRenewal'] = SubscriptionLib::getMembershipRenewal($eSubscription, $eSubscription['cContractSubscribable'][$eContractSubscribed['id']], $eSubscription->getMembershipDate());

			$this->assertTrue($eSubscription['eMembershipRenewal']->notEmpty(), 'témoin : la souscription ne renouvelle pas l\'adhésion trop courte');

			MembershipLib::buildRenewal($eSubscription['eMembershipRenewal'], $this->renewalChoice($eSubscription['eMembershipRenewal']));

			$cSubscription[] = $eSubscription;

		}

		foreach($cSubscription as $eSubscription) {

			$eSubscription['status'] = Subscription::SIGNED;
			$eSubscription['signedAt'] = \Clock::datetime();

			SubscriptionLib::create($eSubscription, byMember: TRUE, eMembershipRenewal: $eSubscription['eMembershipRenewal']);

		}

		$this->assertEquals(2, $this->memberships($eCustomer)->count(), 'deux souscriptions simultanées renouvellent deux adhésions');

	}

	/** L'adhérent tel que la route de complétion le prépare pour la vue `query`. */
	private function queryCustomer(Contract $eContract, \selling\Customer $eCustomer): \selling\Customer {

		$action = $this->executePageAction('amap/subscription:query', ['contract' => $eContract['id'], 'query' => $eCustomer['firstName']]);

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue($data->withEmail, 'le producteur ne lit pas la complétion avec l\'adresse');

		$this->assertEquals([$eCustomer['id']], $data->cCustomer->getColumn('id'), 'la complétion ne rend pas le seul adhérent cherché');

		return $data->cCustomer->first();

	}

	/**
	 * Une adhésion valide d'aujourd'hui à `$endAt`, sans cotisation. Sans `build()`, qui vérifierait
	 * la période et le montant d'un formulaire du bureau : le décor veut exactement cette fin, sans vente.
	 */
	private function membership(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer, string $endAt): Membership {

		$eMembership = MembershipLib::getNew($eStructureAmap, $eCustomer);
		$eMembership['amount'] = NULL;
		$eMembership['startAt'] = \Clock::date();
		$eMembership['endAt'] = $endAt;

		MembershipLib::create($eMembership);

		return $eMembership;

	}

	/** Ce que la carte « Mon adhésion » poste quand l'adhérent garde ce qu'elle coche. */
	private function renewalChoice(Membership $eMembershipRenewal): array {

		return [
			'price' => (string)$eMembershipRenewal['eMembershipPriceChecked']['id'],
			'method' => $eMembershipRenewal['eMethodChecked']->empty() ? '' : (string)$eMembershipRenewal['eMethodChecked']['id']
		];

	}

	/** Les adhésions valides de la fiche, la dernière d'abord. */
	private function memberships(\selling\Customer $eCustomer): \Collection {

		return Membership::model()
			->select(['id', 'endAt', 'amount'])
			->whereCustomer($eCustomer)
			->whereStatus(Membership::VALID)
			->sort(['endAt' => SORT_DESC])
			->getCollection();

	}

	/** La souscription de cette fiche à ce contrat, vide quand il n'y en a pas. */
	private function subscriptionOf(Contract $eContract, \selling\Customer $eCustomer): Subscription {

		return Subscription::model()
			->select(['id', 'status'])
			->whereContract($eContract)
			->whereCustomer($eCustomer)
			->get();

	}

	/**
	 * Les fonctionnalités et le montant de la cotisation, sans toucher aux autres réglages du décor.
	 *
	 * Sans `build()`, qui ne vérifierait que l'appartenance des fonctionnalités à leur liste et le
	 * signe du montant : le décor veut un état des réglages, pas le formulaire du bureau.
	 */
	private function configureMembership(\structure\Structure $eStructureAmap, array $features, ?float $amount): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

		$this->setMembershipPrice($eStructureAmap, $amount);

		// `ConfigurationLib::getByStructure()` mémoïse la ligne par structure pour tout le processus.
		$this->forgetSeed();

	}

	/**
	 * La liste des contrats et le formulaire de l'adhérent, préparés par leur route, et ce que chacun
	 * des trois écrans sait de la cotisation à régler. Le formulaire passe par sa vue, qui choisit
	 * entre la phrase seule et le formulaire.
	 */
	private function screens(\structure\Structure $eStructureAmap, Contract $eContract): array {

		$this->forgetSeed();

		$data = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));

		$contracts = new SubscriptionUi()->getSpace($data->eStructure, $data->cSubscriptionSubscribed, $data->subscribedFrom, $data->cSubscriptionContinued, $data->cSubscriptionRunning, $data->cSubscriptionOver, $data->cContractWaiting, $data->contractsRunning, $data->cContractOpen, $data->membershipMissing, $data->eConfiguration);

		$membershipMissing = [
			$data->membershipMissing,
			$this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'))->membershipMissing,
			$this->viewData('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire')->membershipMissing
		];

		$form = $this->renderAdherentView('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire', 'amap/subscription', '/amap/{id@int}/contrats/{contract@int}/souscrire');

		return [$contracts, $form, $membershipMissing];

	}

}
?>
