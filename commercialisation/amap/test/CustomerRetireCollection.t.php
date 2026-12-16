<?php
namespace amap;

/**
 * La sortie de plusieurs adhérents depuis la barre de sélection de la liste (« Sortir de l'AMAP »,
 * lot F de la simplification des adhérents).
 *
 * Ce qui s'y prouve :
 * 1. le panneau partage la sélection sur la règle de la colonne Contrats : l'adhérent sans contrat en
 *    cours sort, celui qui en a un reste, second adhérent compris ; il nomme le compte sortant qui suit
 *    un producteur, et n'écrit rien ;
 * 2. l'écriture sort ceux qui n'ont aucun contrat, comme un seul : fiche retirée, adhésion terminée ce
 *    jour, permanence libérée, désignation de référent retirée, un e-mail à qui a une adresse ; celui
 *    qui a un contrat reste, sans demande d'annulation ;
 * 3. un sortant qui prend un contrat entre le panneau et l'envoi reste, sans demande ;
 * 4. un e-mail par sortant qui a une adresse, aucun sans « Prévenir » ; un second envoi est refusé, et un adhérent
 *    sorti entre-temps par un autre geste n'est pas compté ;
 * 5. deux AMAP, plus d'une page, un ancien adhérent, une fiche fusionnée, un producteur hors du bureau et
 *    une sélection vide refusent le lot entier.
 *
 * Décor : `SubscriptionFixtureTest`, la sortie se joue au nom du propriétaire de l'AMAP.
 *
 * Lancement : dev/test package=amap file=CustomerRetireCollection
 */
class CustomerRetireCollectionTest extends SubscriptionFixtureTest {

	private array $devSendOnly = [];

	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

	}

	public function setUp(): void {

		parent::setUp();

		// Aucun courriel réel : une adresse du décor peut figurer dans la liste du poste.
		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testThePanelSplitsTheSelectionAndWritesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		['agathe' => $eCustomerAgathe, 'basile' => $eCustomerBasile, 'camille' => $eCustomerCamille, 'denise' => $eCustomerDenise, 'membership' => $eMembership, 'volunteer' => $eVolunteer] = $this->retireScene();

		$before = $this->snapshot([$eCustomerAgathe, $eCustomerBasile, $eCustomerCamille, $eCustomerDenise]);

		$data = $this->panel([$eCustomerAgathe, $eCustomerBasile, $eCustomerCamille, $eCustomerDenise]);

		$this->assertEquals([$eCustomerAgathe['id'], $eCustomerBasile['id']], $data->cCustomerRetire->getIds(), 'le panneau ne fait pas sortir les deux adhérents sans contrat');
		$this->assertEquals([$eCustomerCamille['id'], $eCustomerDenise['id']], $data->cCustomerStay->getIds(), 'le panneau fait sortir le porteur ou le second adhérent d\'un contrat en cours');
		$this->assertEquals([$eCustomerAgathe['user']['id']], $data->referents, 'le panneau ne nomme pas le seul sortant qui suit un producteur');
		$this->assertEquals($eMembership['id'], $data->cCustomerRetire->first()['eMembershipCurrent']['id'], 'le sortant n\'est pas préparé comme pour un seul (adhésion)');
		$this->assertEquals([$eVolunteer['id']], $data->cCustomerRetire->first()['cVolunteerUpcoming']->getIds(), 'le sortant n\'est pas préparé comme pour un seul (permanence)');

		$this->assertEquals($before, $this->snapshot([$eCustomerAgathe, $eCustomerBasile, $eCustomerCamille, $eCustomerDenise]), 'l\'ouverture du panneau a écrit');

	}

	/**
	 * Le panneau dit quelles permanences libérées partent en annonce aux adhérents : celles dont les
	 * inscriptions sont closes, quand l'AMAP tient ses permanences, comme `notifyWithdrawal()`.
	 */
	public function testThePanelMarksTheAnnouncedDuties(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		['agathe' => $eCustomerAgathe, 'basile' => $eCustomerBasile, 'volunteer' => $eVolunteerLater, 'scene' => [$eStructureAmap, , , , $cDistribution]] = $this->retireScene();

		$eDuty = new Duty([
			'distribution' => $this->nth($cDistribution, 3),
			'name' => 'Accueil',
			'places' => 2
		]);

		DutyLib::create($eDuty);

		$eVolunteerNext = VolunteerLib::getNew(DutyLib::getById($eDuty['id']));
		$eVolunteerNext['customer'] = $eCustomerBasile;
		VolunteerLib::create($eVolunteerNext);

		// Les inscriptions à la troisième date ferment la veille du jour du panneau, celles de la sixième
		// restent ouvertes.
		$days = (int)new \DateTimeImmutable(\Clock::date())->diff(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 3))))->days + 1;

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['dutySignupDays'] = $days;
		ConfigurationLib::update($eConfiguration, ['dutySignupDays']);

		$announced = function() use($eCustomerAgathe, $eCustomerBasile): array {

			$announced = [];

			foreach($this->panel([$eCustomerAgathe, $eCustomerBasile])->cCustomerRetire as $eCustomer) {
				foreach($eCustomer['cVolunteerUpcoming'] as $eVolunteer) {
					$announced[$eVolunteer['id']] = $eVolunteer['announced'];
				}
			}

			return $announced;

		};

		$this->features($eStructureAmap, []);
		$this->assertEquals([$eVolunteerLater['id'] => FALSE, $eVolunteerNext['id'] => FALSE], $announced(), 'une permanence est annoncée dans une AMAP qui ne tient pas ses permanences');

		$this->features($eStructureAmap, ['duties']);
		$this->assertEquals([$eVolunteerLater['id'] => FALSE, $eVolunteerNext['id'] => TRUE], $announced(), 'le panneau n\'annonce pas la seule permanence aux inscriptions closes');

	}

	/** Les fonctionnalités de l'AMAP, posées sans repasser par l'interrupteur. */
	private function features(\structure\Structure $eStructure, array $features): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

		// `ConfigurationLib::getByStructure()` mémoïse par structure : sans purge, la page lirait la liste d'avant.
		$this->forgetSeed();

	}

	public function testRetireCollectionRetiresThoseWithoutContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		['agathe' => $eCustomerAgathe, 'basile' => $eCustomerBasile, 'camille' => $eCustomerCamille, 'denise' => $eCustomerDenise, 'subscription' => $eSubscription, 'membership' => $eMembership, 'volunteer' => $eVolunteer] = $this->retireScene();

		$this->assertEquals([\ReloadAction::class, NULL], $this->retirePost([$eCustomerAgathe, $eCustomerBasile, $eCustomerCamille, $eCustomerDenise], TRUE), 'la sortie est refusée');

		$this->assertEquals(
			[\selling\Customer::INACTIVE, \selling\Customer::INACTIVE, \selling\Customer::ACTIVE, \selling\Customer::ACTIVE],
			[$this->status($eCustomerAgathe), $this->status($eCustomerBasile), $this->status($eCustomerCamille), $this->status($eCustomerDenise)],
			'la sortie ne retire pas les seuls adhérents sans contrat'
		);
		$this->assertEquals(\Clock::date(), MembershipLib::getById($eMembership['id'])['endAt'], 'l\'adhésion du sortant ne se termine pas ce jour');
		$this->assertTrue(VolunteerLib::getById($eVolunteer['id'])->empty(), 'la permanence du sortant n\'est pas libérée');
		$this->assertEquals([], ReferentLib::getProducerIdsByAmapAndUser($this->getStructure($this->amap), $eCustomerAgathe['user']), 'le sortant suit encore un producteur');
		$this->assertEquals(0, SubscriptionRequest::model()->whereSubscription($eSubscription)->count(), 'la sortie demande l\'annulation du contrat de l\'adhérent qui reste');

	}

	public function testASubscriptionTakenAfterThePanelKeepsTheMember(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		['basile' => $eCustomerBasile, 'scene' => [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution]] = $this->retireScene();

		$this->assertEquals([$eCustomerBasile['id']], $this->panel([$eCustomerBasile])->cCustomerRetire->getIds(), 'le panneau ne fait pas sortir l\'adhérent sans contrat');

		// La souscription se prend avant la première livraison, que le contrat exige (`subscriptionLate`),
		// trente jours avant l'heure du panneau, qui est celle de la troisième ; l'envoi part ensuite à
		// l'heure du panneau.
		$clock = \Clock::now()->format('Y-m-d H:i:s');
		$this->setClock($this->day(-30).' 08:00:00');
		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomerBasile, $eProduct, $ePoint, $cDistribution);
		$this->setClock($clock);

		$this->assertEquals([\ViewAction::class, NULL], $this->retirePost([$eCustomerBasile], TRUE), 'personne n\'est sorti et le panneau ne reste pas ouvert');

		$this->assertEquals(\selling\Customer::ACTIVE, $this->status($eCustomerBasile), 'l\'adhérent qui a pris un contrat depuis le panneau est sorti');
		$this->assertEquals(0, SubscriptionRequest::model()->whereSubscription($eSubscription)->count(), 'la sortie demande l\'annulation du contrat pris depuis le panneau');

		[$cCustomerRetire, $cCustomerStay] = CustomerLib::prepareRetireCollection($eStructureAmap, new \Collection([\selling\CustomerLib::getById($eCustomerBasile['id'])]));

		$this->assertEquals([[], [$eCustomerBasile['id']]], [$cCustomerRetire->getIds(), $cCustomerStay->getIds()], 'le partage relu fait sortir l\'adhérent qui a pris un contrat');

	}

	public function testNotifyAndReplays(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		['agathe' => $eCustomerAgathe, 'basile' => $eCustomerBasile, 'camille' => $eCustomerCamille] = $this->retireScene();

		$eStructureAmap = $this->getStructure($this->amap);

		// Les courriels se lisent sur les fiches (`notified`) : en dev, `SendLib` n'en écrit aucun.
		[$cCustomerRetire] = CustomerLib::prepareRetireCollection($eStructureAmap, new \Collection([$eCustomerAgathe, $eCustomerBasile, $eCustomerCamille]));

		$this->assertEquals(2, CustomerLib::retireCollection($eStructureAmap, $cCustomerRetire, TRUE), 'la sortie ne compte pas les deux sortants');
		$this->assertEquals([[$eCustomerAgathe['id'], 1], [$eCustomerBasile['id'], 0]], $cCustomerRetire->makeArray(fn(\selling\Customer $eCustomer) => [$eCustomer['id'], $eCustomer['notified']]), 'la sortie ne prévient pas le seul sortant qui a une adresse, une fois');

		$this->assertEquals([\NotExpectedAction::class, 'acceptAmapRetire'], $this->retirePost([$eCustomerAgathe], TRUE), 'un second envoi sort de nouveau un ancien adhérent');

		$eCustomerHugo = $this->customer($eStructureAmap, 'Hugo', email: 'zzhugo-sortie@example.org');

		[$cCustomerRetire] = CustomerLib::prepareRetireCollection($eStructureAmap, new \Collection([\selling\CustomerLib::getById($eCustomerHugo['id'])]));

		$this->assertEquals(1, CustomerLib::retireCollection($eStructureAmap, $cCustomerRetire, FALSE), 'la sortie sans « Prévenir » ne sort pas');
		$this->assertEquals(0, $cCustomerRetire->first()['notified'], 'la sortie sans « Prévenir » envoie un e-mail');

		// Un adhérent sorti par un autre geste entre la préparation et l'écriture : la fiche relue sous
		// verrou arrête son retrait, qui n'est pas compté.
		$eCustomerIris = $this->customer($eStructureAmap, 'Iris');

		[$cCustomerRetire] = CustomerLib::prepareRetireCollection($eStructureAmap, new \Collection([\selling\CustomerLib::getById($eCustomerIris['id'])]));

		// Sans `build()` : le décor veut l'état d'une fiche sortie par un autre geste, pas ce geste.
		$eCustomerOther = \selling\CustomerLib::getById($eCustomerIris['id']);
		$eCustomerOther['status'] = \selling\Customer::INACTIVE;
		\selling\CustomerLib::update($eCustomerOther, ['status']);

		$this->assertEquals(0, CustomerLib::retireCollection($eStructureAmap, $cCustomerRetire, TRUE), 'un adhérent sorti entre-temps est compté');

	}

	public function testRefusals(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		['agathe' => $eCustomerAgathe, 'basile' => $eCustomerBasile] = $this->retireScene();

		$eCustomerBlank = $this->customer($this->getStructure($this->amapBlank), 'Elise');

		$this->assertRefusedWithoutWrite([$eCustomerAgathe, $eCustomerBlank], \NotExpectedAction::class, 'deux AMAP');

		$cCustomerMany = [$eCustomerAgathe];

		for($i = 0; $i < \selling\CustomerLib::NUMBER; $i++) {
			$cCustomerMany[] = $this->customer($this->getStructure($this->amap), 'Lot '.$i);
		}

		$this->assertRefusedWithoutWrite($cCustomerMany, \NotExpectedAction::class, (\selling\CustomerLib::NUMBER + 1).' adhérents');

		// Sans `build()` : le décor veut un ancien adhérent, pas la sortie qui le fait.
		$eCustomerRetired = $this->customer($this->getStructure($this->amap), 'Fanny');
		$eCustomerRetired['status'] = \selling\Customer::INACTIVE;
		\selling\CustomerLib::update($eCustomerRetired, ['status']);

		$this->assertRefusedWithoutWrite([$eCustomerAgathe, $eCustomerRetired], \NotExpectedAction::class, 'un ancien adhérent');

		$eCustomerMerged = $this->customer($this->getStructure($this->amap), 'Gaston');
		// En direct : la fusion n'a pas d'écriture du Lib qui ne pose que la marque, et le décor ne veut qu'elle.
		\selling\Customer::model()->update($eCustomerMerged, ['mergedTo' => $eCustomerBasile]);

		$this->assertRefusedWithoutWrite([$eCustomerAgathe, $eCustomerMerged], \NotExpectedAction::class, 'une fiche fusionnée');

		$this->connect($this->userProducer);

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('amap/customer:retireCollection', ['ids' => [$eCustomerAgathe['id']]], 'GET')[0], 'un producteur hors du bureau ouvre le panneau');
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('amap/customer:doRetireCollection', ['ids' => [$eCustomerAgathe['id']], 'notify' => 1])[0], 'un producteur hors du bureau sort un adhérent');
		$this->assertEquals(\selling\Customer::ACTIVE, $this->status($eCustomerAgathe), 'un refus a sorti l\'adhérent');

		$this->connect(self::USER);

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/customer:retireCollection', ['ids' => []], 'GET')[0], 'une sélection vide ouvre le panneau');

	}

	/**
	 * Quatre adhérents de l'AMAP du décor, à mi-saison :
	 * - Agathe, sans contrat, avec une adresse, un compte qui suit le producteur, une adhésion et une
	 *   permanence à venir ;
	 * - Basile, sans contrat ni adresse ;
	 * - Camille, porteuse d'un contrat en cours ;
	 * - Denise, second adhérent du contrat de Camille.
	 */
	private function retireScene(): array {

		$this->connect(self::USER);

		$scene = $this->scene(weeks: 20);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $scene;

		$eCustomerAgathe = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee), 'zzagathe-sortie@example.org');
		$eCustomerBasile = $this->customer($eStructureAmap, 'Basile');
		$eCustomerCamille = $this->customer($eStructureAmap, 'Camille', email: 'zzcamille-reste@example.org');
		$eCustomerDenise = $this->customer($eStructureAmap, 'Denise');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomerCamille, $eProduct, $ePoint, $cDistribution);

		// En direct, sans `build()` : le décor veut un second adhérent en base, pas le formulaire qui le pose.
		Subscription::model()->update($eSubscription, ['customerSecond' => $eCustomerDenise]);

		$this->connect(self::USER);

		$eMembership = MembershipLib::getNew($eStructureAmap, $eCustomerAgathe);
		$eMembership['amount'] = NULL;
		$eMembership['startAt'] = $this->day(-10);
		$eMembership['endAt'] = $this->day(300);
		MembershipLib::create($eMembership);

		$eDuty = new Duty([
			'distribution' => $this->nth($cDistribution, 6),
			'name' => 'Accueil',
			'places' => 2
		]);

		DutyLib::create($eDuty);

		$eVolunteer = VolunteerLib::getNew(DutyLib::getById($eDuty['id']));
		$eVolunteer['customer'] = $eCustomerAgathe;
		VolunteerLib::create($eVolunteer);

		// Sans `build()`, qui vérifierait que ce compte est désignable chez ce producteur : le décor veut
		// une désignation en base.
		ReferentLib::create(new Referent(['producer' => $this->producer($eContract), 'user' => $eCustomerAgathe['user']]));

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 08:00:00');

		return [
			'scene' => $scene,
			'agathe' => \selling\CustomerLib::getById($eCustomerAgathe['id']),
			'basile' => \selling\CustomerLib::getById($eCustomerBasile['id']),
			'camille' => \selling\CustomerLib::getById($eCustomerCamille['id']),
			'denise' => \selling\CustomerLib::getById($eCustomerDenise['id']),
			'subscription' => $eSubscription,
			'membership' => $eMembership,
			'volunteer' => $eVolunteer
		];

	}

	private function panel(array $customers): \stdClass {

		$this->connect(self::USER);

		return $this->viewData('amap/customer:retireCollection', ['ids' => array_map(fn(\selling\Customer $eCustomer) => $eCustomer['id'], $customers)]);

	}

	private function retirePost(array $customers, bool $notify): array {

		$this->connect(self::USER);

		return $this->executePage('amap/customer:doRetireCollection', [
			'ids' => array_map(fn(\selling\Customer $eCustomer) => $eCustomer['id'], $customers),
			'notify' => $notify ? 1 : 0
		]);

	}

	/** Le panneau et l'écriture refusent la sélection entière, et rien n'est sorti. */
	private function assertRefusedWithoutWrite(array $customers, string $class, string $case): void {

		$ids = array_map(fn(\selling\Customer $eCustomer) => $eCustomer['id'], $customers);

		$this->connect(self::USER);

		$this->assertEquals($class, $this->executePage('amap/customer:retireCollection', ['ids' => $ids], 'GET')[0], 'le panneau s\'ouvre sur '.$case);
		$this->assertEquals($class, $this->executePage('amap/customer:doRetireCollection', ['ids' => $ids, 'notify' => 1])[0], 'la sortie passe sur '.$case);

		$this->assertEquals(\selling\Customer::ACTIVE, $this->status($customers[0]), 'un refus sur '.$case.' a sorti un adhérent');

	}

	private function status(\selling\Customer $eCustomer): string {
		return \selling\CustomerLib::getById($eCustomer['id'])['status'];
	}

	/** Ce que la sortie écrirait : le statut des fiches, les adhésions, permanences et désignations. */
	private function snapshot(array $customers): array {

		$ids = array_map(fn(\selling\Customer $eCustomer) => $eCustomer['id'], $customers);

		return [
			array_map(fn(\selling\Customer $eCustomer) => $this->status($eCustomer), $customers),
			Membership::model()->select('endAt')->whereCustomer('IN', $ids)->getColumn('endAt'),
			Volunteer::model()->whereCustomer('IN', $ids)->count(),
			Referent::model()->count(),
			SubscriptionRequest::model()->count()
		];

	}

}
?>
