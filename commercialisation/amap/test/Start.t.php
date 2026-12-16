<?php
namespace amap;

/**
 * La mise en route d'une AMAP (planche C7, puis accueil-mise-en-route) : les six étapes lues sur la
 * donnée, et le bloc du tableau de bord qui les porte.
 *
 * Ce qui s'y prouve :
 * 1. chaque règle, vraie et fausse, sur des comptes posés à la main, et la fin de la mise en route :
 *    chaque étape faite ou remise à plus tard, l'administration et le site seuls remis ;
 * 2. « Plus tard » : l'étape remise, l'autre gardée, ce qui ne se remet pas refusé, le retour par
 *    Paramètres, les deux routes fermées sur une AMAP fermée, et le bloc qui revient quand le site
 *    repasse hors ligne ou que le second administrateur part ;
 * 3. les comptes lus sur l'AMAP semée, avant et après ce qu'un administrateur ajoute : un point de
 *    retrait (supprimé, il ne compte plus), un producteur, une invitation, le site ;
 * 4. l'étape Administration ne se fait ni par un membre producteur ni par une invitation de
 *    producteur, seulement par un second administrateur ou une invitation à l'être ;
 * 5. les rangées : le fond vert d'une rangée faite, ce que chaque rangée attend, ses liens,
 *    l'invitation d'un producteur qui attend, les distributions à poser, et celles d'une AMAP créée
 *    sans jour, qui disent ce qui manque et ouvrent le réglage ;
 * 6. ce que Paramètres lit des réglages qui suivent la mise en route, et ce que sa carte « La mise
 *    en route » lit des étapes ;
 * 7. le tableau de bord, rendu avec le bloc de mise en route, et son pied ;
 * 8. l'ancienne page de démarrage refusée à une AMAP, et l'arrivée dans l'AMAP par le tableau de bord.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 * Lancement : dev/test package=amap file=Start
 */
class StartTest extends AmapFixtureTest {

	const DONE = ['place' => TRUE, 'distributions' => TRUE, 'admin' => TRUE, 'website' => TRUE, 'producer' => TRUE, 'customer' => TRUE];

	private \Closure $enabledInitial;

	// L'arrivée s'éprouve drapeau d'accueil fermé : ouvert, l'accueil passe devant l'AMAP (épinglé par AccessSection).
	public function setUp(): void {

		parent::setUp();

		$this->enabledInitial = \dashboard\DashboardSetting::$enabled;

		\dashboard\DashboardSetting::$enabled = fn(\structure\Structure $eStructure): bool => FALSE;

	}

	public function tearDown(): void {

		\dashboard\DashboardSetting::$enabled = $this->enabledInitial;

		parent::tearDown();

	}

	protected function getTransactionModel(): \ModuleModel {
		return Configuration::model();
	}

	public function testRules(): void {

		$counts = $this->counts(['points' => 1, 'seasonMissing' => NULL, 'distributions' => 7, 'producers' => 1, 'admins' => 2, 'adminInvites' => 0, 'customers' => 1, 'website' => \reference\WebsiteDomain::ACTIVE]);

		$this->assertEquals(self::DONE, StartLib::getDone($counts), 'tout est fait');
		$this->assertTrue(StartLib::isDone(StartLib::getDone($counts), []));

		// Chaque étape se juge sur ce qu'elle pose : le lieu sur ses points, les distributions sur les
		// dates posées, qui le restent après le retrait du dernier point.
		$this->assertFalse(StartLib::getDone(['points' => 0] + $counts)['place'], 'Lieu : aucun point de retrait actif');
		$this->assertTrue(StartLib::getDone(['distributions' => 0] + $counts)['place'], 'Lieu : les points suffisent, les dates n\'y sont pour rien');
		$this->assertFalse(StartLib::getDone(['distributions' => 0] + $counts)['distributions'], 'Distributions : aucune date posée');
		$this->assertTrue(StartLib::getDone(['points' => 0] + $counts)['distributions'], 'Distributions : des dates posées suffisent, même après le retrait du dernier point');
		$this->assertFalse(StartLib::getDone(['producers' => 0] + $counts)['producer'], 'Producteurs : aucun actif');
		$this->assertFalse(StartLib::getDone(['admins' => 1] + $counts)['admin'], 'Administration : un seul administrateur');
		$this->assertTrue(StartLib::getDone(['admins' => 1, 'adminInvites' => 1] + $counts)['admin'], 'Administration : une invitation à administrer suffit');
		$this->assertFalse(StartLib::getDone(['customers' => 0] + $counts)['customer'], 'Adhérents : aucun actif');
		$this->assertFalse(StartLib::getDone(['website' => NULL] + $counts)['website'], 'Site : aucun site');
		$this->assertFalse(StartLib::getDone(['website' => \reference\WebsiteDomain::INACTIVE] + $counts)['website'], 'Site : un site hors ligne ne montre rien aux adhérents');
		$this->assertFalse(StartLib::getDone(['producers' => 0, 'invitesProducer' => [$this->invite('zztest.poules@example.org')]] + $counts)['producer'], 'Producteurs : une invitation qui attend ne livre encore rien');

		$this->assertFalse(StartLib::isDone(StartLib::getDone(['customers' => 0] + $counts), []), 'une étape qui manque suffit');
		$this->assertEquals(['place', 'distributions', 'admin', 'website', 'producer', 'customer'], array_keys(StartLib::getDone($counts)), 'l\'ordre du parcours : le lieu, les distributions, l\'administration et le site, puis les producteurs et les adhérents');

		// Le site et l'administration décident de la fin comme les autres étapes, sauf remis à plus tard.
		$this->assertFalse(StartLib::isDone(StartLib::getDone(['website' => NULL] + $counts), []), 'sans site et sans « Plus tard », la mise en route n\'est pas finie');
		$this->assertFalse(StartLib::isDone(StartLib::getDone(['website' => \reference\WebsiteDomain::INACTIVE] + $counts), []), 'de même avec un site hors ligne');
		$this->assertTrue(StartLib::isDone(StartLib::getDone(['website' => NULL] + $counts), ['website']), 'le site remis à plus tard : la mise en route est finie');
		$this->assertFalse(StartLib::isDone(StartLib::getDone(['admins' => 1] + $counts), []), 'un seul administrateur, sans « Plus tard » : l\'étape reste à faire');
		$this->assertTrue(StartLib::isDone(StartLib::getDone(['admins' => 1] + $counts), ['admin']), 'l\'administration remise : la mise en route est finie');
		$this->assertFalse(StartLib::isDone(StartLib::getDone(['admins' => 1, 'website' => NULL] + $counts), ['admin']), 'une étape remise ne remet pas l\'autre');
		$this->assertTrue(StartLib::isDone(StartLib::getDone(['admins' => 1, 'website' => NULL] + $counts), ['admin', 'website']), 'les deux remises : finie');
		$this->assertFalse(StartLib::isDone(StartLib::getDone(['customers' => 0, 'website' => NULL] + $counts), ['website']), 'une étape de base qui manque garde le bloc, le site remis ou non');
		$this->assertFalse(StartLib::isDone(StartLib::getDone(['customers' => 0] + $counts), ['customer']), 'une étape de base ne se remet pas, même inscrite dans la liste');

		// Le site se coche comme les autres étapes.
		$this->assertTrue(StartLib::getDone(['customers' => 0] + $counts)['website'], 'site en ligne, adhérents manquants : le site est coché');
		$this->assertTrue(StartLib::isDone(StartLib::getDone($counts), ['admin', 'website']), 'tout fait : une remise qui reste inscrite ne change rien');

	}

	/**
	 * Ce que le bloc reçoit, lu sur l'AMAP semée : les comptes, l'état des étapes, celle qui s'ouvre,
	 * les ids des rôles que les invitations proposent et le nom proposé au site tant qu'il n'existe pas.
	 * Le formulaire des dates se lit sur un décor de dates (`DistributionCreateTest`), la disparition
	 * du bloc, une fois la base faite, se monte en vrai dans `DashboardStartTest`.
	 */
	public function testByAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$this->forgetSeed();
		$start = StartLib::getByAmap($eStructure);

		$this->assertEquals(['counts', 'done', 'distributionsReady', 'postponed', 'open', 'roleAdmin', 'roleProducer', 'collection', 'websiteName'], array_keys($start), 'les clés du bloc');
		$this->assertEquals([], $start['postponed'], 'aucune étape remise sur l\'AMAP semée');
		$this->assertEquals(StartLib::getDone($start['counts']), $start['done'], 'l\'état lu sur les comptes');
		$this->assertEquals(StartLib::isDistributionsReady($start['counts']), $start['distributionsReady'], 'la rangée des distributions lue sur les mêmes comptes');
		$this->assertEquals(StartLib::getOpen($start['done'], [], $start['counts']), $start['open'], 'l\'étape ouverte lue sur le même état');
		$this->assertEquals(\structure\RoleLib::getOne($eStructure, 'admin')['id'], $start['roleAdmin'], 'le rôle que l\'invitation du bureau propose, par son id');
		$this->assertEquals(\structure\RoleLib::getOne($eStructure, 'producer')['id'], $start['roleProducer'], 'le rôle que l\'invitation des producteurs propose, par son id');
		$this->assertTrue(is_array($start['counts']['invitesProducer']), 'ni collection ni élément : le tableau de bord sérialise ce que rend un bloc');

		$this->assertEquals(NULL, $start['counts']['website'], 'l\'AMAP semée n\'a pas de site');
		$this->assertEquals(\website\WebsiteLib::getNameProposed($eStructure), $start['websiteName'], 'sans site, le formulaire propose le nom de l\'AMAP');

		$this->website($eStructure);

		$this->forgetSeed();
		$start = StartLib::getByAmap($eStructure);

		$this->assertEquals(NULL, $start['websiteName'], 'le site démarré, plus aucun nom à proposer');

	}

	/**
	 * « Plus tard » (`amap/dashboard:doPostponeStart`) et la carte de Paramètres qui ramène les étapes
	 * (`amap/configuration:doResumeStart`), joués par leurs routes. Le retour du bloc sur une AMAP en
	 * route se monte en vrai dans `DashboardStartTest`.
	 */
	public function testPostpone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$postpone = fn(mixed $step): array => $this->executePage('amap/dashboard:doPostponeStart', ['amap' => $this->amap, 'step' => $step]);
		$read = fn(): array => ConfigurationLib::readByStructure($eStructure)['startPostponed'];

		$this->assertEquals([], $read(), 'témoin : aucune étape remise sur l\'AMAP semée');

		// La réponse rend le bloc lu après l'écriture : la route d'un bloc est fermée à une AMAP.
		$action = $this->executePageAction('amap/dashboard:doPostponeStart', ['amap' => $this->amap, 'step' => 'website']);
		$start = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->start;

		$this->assertEquals(['website'], $read(), 'le site se remet à plus tard, seul');
		$this->assertEquals(['website'], $start['postponed'], 'la réponse porte le bloc avec la remise');

		$this->assertEquals([\ViewAction::class, NULL], $postpone('website'), 'la même remise rejouée passe');
		$this->assertEquals(['website'], $read(), 'et n\'ajoute rien');

		$this->assertEquals([\ViewAction::class, NULL], $postpone('admin'), 'l\'administration se remet à son tour');
		$this->assertEquals(['admin', 'website'], $read(), 'le site reste remis, et la liste suit l\'ordre du parcours');

		$this->assertEquals(\structure\StructureUi::urlAmapDashboard($eStructure), $this->redirection('amap/configuration:doResumeStart', ['amap' => $this->amap]), 'la carte de Paramètres mène au tableau de bord');
		$this->assertEquals([], $read(), 'après avoir ramené les deux étapes');

		foreach([
			'customer' => 'une étape de base',
			'place' => 'le lieu',
			'' => 'une chaîne vide',
		] as $step => $case) {
			$this->assertEquals([\FailAction::class, 'Configuration::startPostponed.postpone'], $postpone((string)$step), $case.' ne se remet pas');
		}

		$this->assertEquals([\FailAction::class, 'Configuration::startPostponed.postpone'], $postpone(['admin']), 'une liste postée ne se remet pas');
		$this->assertEquals([\FailAction::class, 'Configuration::startPostponed.postpone'], $this->executePage('amap/dashboard:doPostponeStart', ['amap' => $this->amap]), 'sans étape, rien ne se remet');
		$this->assertEquals([], $read(), 'aucun refus n\'écrit');

		// Un compte sans rôle dans l'AMAP : ni le bloc ni la carte ne lui sont servis.
		$this->connect($this->userEmployee);

		$this->assertEquals(\NotExistsAction::class, $postpone('admin')[0], 'qui n\'administre pas l\'AMAP ne remet rien');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/configuration:doResumeStart', ['amap' => $this->amap])[0], 'ni ne ramène rien');

		$this->connect(self::USER);

		$this->assertEquals([\ViewAction::class, NULL], $postpone('admin'), 'témoin : l\'AMAP ouverte remet l\'administration');

		// En direct, comme `DashboardStartTest` : fermer l'AMAP est le geste d'un écran qui ne se joue pas
		// dans la transaction d'un test, et `build()` n'aurait rien à vérifier sur un statut voulu
		// exactement.
		\structure\Structure::model()->update($eStructure, ['status' => \structure\Structure::CLOSED]);
		$this->forgetSeed();

		$this->assertEquals([\NotExpectedAction::class, 'acceptStart'], $postpone('website'), 'une AMAP fermée ne remet plus rien');
		$this->assertEquals([\NotExpectedAction::class, 'acceptStart'], $this->executePage('amap/configuration:doResumeStart', ['amap' => $this->amap]), 'ni ne ramène rien');
		$this->assertEquals(['admin'], $read(), 'la remise d\'avant la fermeture reste');

		[, $data] = $this->readView('ferme/'.$this->amap.'/configuration/fonctionnalites', []);

		$this->assertFalse($data->eConfiguration->assertStart(), 'Paramètres d\'une AMAP fermée n\'a pas la carte de la mise en route');

	}

	/**
	 * Ce que Paramètres prépare pour la carte « La mise en route » : l'état de chaque étape, sur les
	 * comptes que lit aussi la carte du bureau, et une ligne qui sait juger l'AMAP.
	 */
	public function testSettingsStartCard(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		[, $data] = $this->readView('ferme/'.$this->amap.'/configuration/fonctionnalites', []);

		$counts = $this->getCounts($eStructure);

		$this->assertEquals(StartLib::getDone($counts), $data->startDone, 'les étapes, lues sur les comptes de la mise en route');
		$this->assertEquals([$counts['admins'], $counts['adminInvites']], [$data->admins, $data->adminInvites], 'la carte du bureau lit les mêmes comptes');
		$this->assertTrue($data->eConfiguration->assertStart(), 'le bureau d\'une AMAP ouverte a la carte');

	}

	public function testCountsFollowTheData(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$before = $this->getCounts($eStructure);

		$ePoint = new \shop\Point([
			'structure' => $eStructure,
			'type' => \shop\Point::PLACE,
			'name' => 'zzTest halle du marché',
		]);
		\shop\PointLib::create($ePoint);

		$this->assertEquals($before['points'] + 1, $this->getCounts($eStructure)['points'], 'un point de retrait actif compte');

		$ePoint['status'] = \shop\Point::DELETED;
		\shop\PointLib::update($ePoint, ['status']);

		$this->assertEquals($before['points'], $this->getCounts($eStructure)['points'], 'un point supprimé ne compte plus');

		// Un point qui n'est pas un lieu de retrait. L'étape du lieu compte les points sur la même liste
		// que celle des distributions, sans quoi la première se dirait faite pendant que la seconde
		// réclame un point.
		// Sans `build()`, comme le point du dessus : il vérifierait le nom et la zone d'une tournée, et
		// le cas éprouvé ne dépend que du type.
		$ePointHome = new \shop\Point([
			'structure' => $eStructure,
			'type' => \shop\Point::HOME,
			'mode' => \shop\Point::TOUR,
			'name' => 'zzTest tournée du jeudi',
		]);
		\shop\PointLib::create($ePointHome);

		$counts = $this->getCounts($eStructure);

		$this->assertEquals($before['points'], $counts['points'], 'une tournée n\'est pas un point de retrait et ne compte pas');
		$this->assertEquals($before['seasonMissing'], $counts['seasonMissing'], 'et ce qui manque aux distributions ne bouge pas non plus : les deux étapes lisent le même fait');

		$this->createProducer(new Producer([
			'amap' => $eStructure,
			'producer' => $this->getStructure($this->structureFirst),
			'user' => $this->getUser($this->userProducer)
		]), $this->getUser($this->userProducer));

		$this->assertEquals($before['producers'] + 1, $this->getCounts($eStructure)['producers'], 'un producteur actif compte');

		$this->assertEquals(NULL, $before['website'], 'l\'AMAP semée n\'a pas de site');

		$eWebsite = $this->website($eStructure);

		$this->assertEquals(\reference\WebsiteDomain::ACTIVE, $this->getCounts($eStructure)['website'], 'le site créé, en ligne');

		$eWebsite['eWebsiteDomain']['status'] = \reference\WebsiteDomain::INACTIVE;
		\website\WebsiteLib::update($eWebsite, ['status']);

		$this->assertEquals(\reference\WebsiteDomain::INACTIVE, $this->getCounts($eStructure)['website'], 'puis hors ligne');

	}

	public function testAdministrationIgnoresProducers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$before = $this->getCounts($eStructure);

		$this->assertEquals(1, $before['admins'], 'l\'AMAP semée n\'a qu\'un administrateur');
		$this->assertEquals(0, $before['adminInvites'], 'et aucune invitation à administrer');
		$this->assertFalse(StartLib::getDone($before)['admin'], 'l\'étape Administration manque');

		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userProducer),
			'structure' => $eStructure,
			'role' => \structure\RoleLib::getOne($eStructure, 'producer'),
			'status' => \structure\Member::IN
		]));

		$this->assertEquals(0, count($before['invitesProducer']), 'aucune invitation de producteur qui attend');

		$this->seedInviteLink($eStructure, 'producer');

		$counts = $this->getCounts($eStructure);

		$this->assertEquals(1, count($counts['invitesProducer']), 'l\'invitation du producteur attend, et la rangée Producteurs la dit');
		$this->assertEquals(1, $counts['admins'], 'un membre producteur n\'est pas administrateur');
		$this->assertEquals(0, $counts['adminInvites'], 'une invitation de producteur n\'invite pas à administrer');
		$this->assertFalse(StartLib::getDone($counts)['admin'], 'l\'étape Administration manque toujours');

		$this->seedInviteLink($eStructure, 'admin');

		$counts = $this->getCounts($eStructure);

		$this->assertEquals(1, $counts['adminInvites'], 'l\'invitation à administrer compte');
		$this->assertEquals(1, count($counts['invitesProducer']), 'et ne passe pas pour celle d\'un producteur');
		$this->assertTrue(StartLib::getDone($counts)['admin'], 'l\'étape Administration est faite');

	}

	/**
	 * Une invitation qui a déjà servi n'attend plus personne : quelqu'un est déjà arrivé par elle. Elle
	 * reste listée, parmi les invitations en cours tant qu'elle n'est pas épuisée, puis parmi les
	 * terminées jusqu'à son nettoyage (`InviteLib::splitFinished()`).
	 */
	public function testUsedInvitesDoNotCount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$this->seedInviteLink($eStructure, 'producer', 10, 10);
		$this->seedInviteLink($eStructure, 'producer', 7, 7);
		$this->seedInviteLink($eStructure, 'admin', 1, 1);

		$counts = $this->getCounts($eStructure);

		$this->assertEquals(0, count($counts['invitesProducer']), 'deux invitations de producteur épuisées n\'attendent personne');
		$this->assertEquals(0, $counts['adminInvites'], 'une invitation à administrer épuisée ne compte pas');
		$this->assertFalse(StartLib::getDone($counts)['admin'], 'et ne fait pas l\'étape Administration');
		$this->assertEquals(0, \structure\InviteLib::countMembersByRoleFqn($eStructure, 'producer'), 'ni l\'équipe du bandeau d\'arrivée');

		$this->seedInviteLink($eStructure, 'producer', 10, 3);
		$this->seedInviteLink($eStructure, 'admin', 5, 1);

		$counts = $this->getCounts($eStructure);

		$this->assertEquals(0, count($counts['invitesProducer']), 'l\'invitation qui a servi n\'attend plus personne, même avec des utilisations devant elle');
		$this->assertEquals(0, $counts['adminInvites'], 'comme celle à administrer');
		$this->assertEquals(0, \structure\InviteLib::countMembersByRoleFqn($eStructure, 'producer'), 'ni l\'équipe du bandeau d\'arrivée');

	}

	public function testAdministrationWithSecondAdmin(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userEmployee),
			'structure' => $eStructure,
			'role' => \structure\RoleLib::getOne($eStructure, 'admin'),
			'status' => \structure\Member::IN
		]));

		$counts = $this->getCounts($eStructure);

		$this->assertEquals(2, $counts['admins'], 'le second administrateur compte');
		$this->assertTrue(StartLib::getDone($counts)['admin'], 'l\'étape Administration est faite');

	}

	/**
	 * L'étape qui s'ouvre (décidé le 2026-11-23) : la première ni faite, ni remise, ni en attente de
	 * producteurs invités ; aucune quand il ne reste que celles-là.
	 */
	public function testOpen(): void {

		$counts = $this->counts(['points' => 1, 'seasonMissing' => NULL, 'distributions' => 7, 'producers' => 1, 'admins' => 2, 'adminInvites' => 0, 'customers' => 1, 'website' => \reference\WebsiteDomain::ACTIVE]);

		$this->assertEquals(NULL, StartLib::getOpen(StartLib::getDone($counts), [], $counts), 'tout fait : rien ne s\'ouvre');
		$this->assertEquals('place', StartLib::getOpen(StartLib::getDone(['points' => 0, 'distributions' => 0] + $counts), [], $counts), 'la première étape à faire s\'ouvre, pas la suivante');
		$this->assertEquals('admin', StartLib::getOpen(StartLib::getDone(['admins' => 1, 'website' => NULL] + $counts), [], $counts), 'l\'administration avant le site');
		$this->assertEquals('website', StartLib::getOpen(StartLib::getDone(['admins' => 1, 'website' => NULL] + $counts), ['admin'], $counts), 'l\'administration remise : le site s\'ouvre');
		$this->assertEquals('customer', StartLib::getOpen(StartLib::getDone(['admins' => 1, 'customers' => 0] + $counts), ['admin', 'customer'], $counts), 'une étape de base ne se remet pas, même inscrite dans la liste : les adhérents s\'ouvrent');
		$this->assertEquals(NULL, StartLib::getOpen(StartLib::getDone(['admins' => 1, 'website' => NULL] + $counts), ['admin', 'website'], $counts), 'ne restent que des étapes remises : rien ne s\'ouvre');

		$waiting = ['producers' => 0, 'invitesProducer' => [$this->invite('zztest.poules@example.org')]] + $counts;

		$this->assertEquals(NULL, StartLib::getOpen(StartLib::getDone($waiting), [], $waiting), 'les producteurs invités attendent : l\'étape ne s\'ouvre pas');
		$this->assertEquals('customer', StartLib::getOpen(StartLib::getDone(['customers' => 0] + $waiting), [], ['customers' => 0] + $waiting), 'et la suivante s\'ouvre à sa place');
		$this->assertEquals('producer', StartLib::getOpen(StartLib::getDone(['producers' => 0] + $counts), [], ['producers' => 0] + $counts), 'sans invitation, l\'étape des producteurs s\'ouvre');

	}

	/**
	 * Une étape faite se replie sur ses rangées, une étape à faire porte le formulaire de la route qui
	 * la fait : la cible de chaque formulaire est son contrat (`data-ajax-form`), le rendu se juge dans
	 * Chrome.
	 */
	public function testSteps(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$counts = $this->counts(['points' => 0, 'seasonMissing' => Distribution::MISSING_POINT, 'distributions' => 0, 'producers' => 0, 'admins' => 1, 'adminInvites' => 0, 'customers' => 1]);
		$done = StartLib::getDone($counts);

		$html = html_entity_decode($this->steps($eStructure, $counts), ENT_QUOTES);

		$this->assertEquals(['place' => FALSE, 'distributions' => FALSE, 'admin' => FALSE, 'website' => FALSE, 'producer' => FALSE, 'customer' => TRUE], $done, 'seuls les adhérents sont une étape faite');
		$this->assertEquals(['/shop/point:doCreate', '/structure/invite:doCreateCollection', '/website/manage:doCreate', '/structure/invite:doCreateCollection'], $this->getForms($html), 'le lieu, le bureau, le site et les producteurs portent leur formulaire, dans l\'ordre du parcours');
		$this->assertEquals(['admin', 'producer'], $this->getAudiences($html), 'chaque invitation dit son public');
		$this->assertTrue(str_contains($html, 'href="'.\structure\InviteUi::urlCreateMember($eStructure, \structure\RoleLib::getOne($eStructure, 'producer')).'&origin=producer"'), 'un producteur sans adresse s\'invite par le lien, qui ramène aux producteurs');
		$this->assertFalse(str_contains($html, 'href=""'), 'aucune ancre sans destination');

		// Le lieu posé, aucune date, des producteurs invités dont aucun n'a accepté : les dates se posent
		// dans l'étape, les producteurs attendent sur leurs rangées.
		$counts = $this->counts(['points' => 2, 'seasonMissing' => NULL, 'distributions' => 0, 'producers' => 0, 'admins' => 2, 'adminInvites' => 1, 'customers' => 0, 'website' => \reference\WebsiteDomain::ACTIVE, 'invitesProducer' => [
			$this->invite(NULL),
			$this->invite('zztest.poules@example.org'),
			$this->invite('zztest.miel@example.org'),
		]]);

		$html = html_entity_decode($this->steps($eStructure, $counts, $this->collection()), ENT_QUOTES);

		$this->assertEquals(['/amap/distribution:doCreateCollection'], $this->getForms($html), 'seules les dates se posent dans l\'étape');
		$this->assertTrue((preg_match('/name="origin"[^>]* value="dashboard"/', $html) === 1), 'et la pose ramène au tableau de bord');
		$this->assertEquals(['place' => TRUE, 'distributions' => FALSE, 'admin' => TRUE, 'website' => TRUE, 'producer' => FALSE, 'customer' => FALSE], StartLib::getDone($counts), 'les producteurs qui attendent ne font pas leur étape');

		// Le point posé, le jour non, sur une AMAP créée avant que sa création le demande : la rangée
		// nomme le jour, sans formulaire.
		$counts = $this->counts(['points' => 1, 'seasonMissing' => Distribution::MISSING_DAY, 'distributions' => 0, 'producers' => 0, 'admins' => 1, 'adminInvites' => 0, 'customers' => 0]);

		$html = html_entity_decode($this->steps($eStructure, $counts), ENT_QUOTES);

		$this->assertFalse(in_array('/amap/distribution:doCreateCollection', $this->getForms($html), TRUE), 'sans jour, la pose des dates ne se propose pas');
		$this->assertTrue(str_contains($html, 'href="'.ConfigurationUi::urlUpdate($eStructure).'"'), 'la rangée ouvre le réglage du jour');

		// Des dates déjà posées, puis le jour vidé dans Paramètres : l'étape reste faite, mais les
		// distributions ne tournent plus et leur rangée n'est pas cochée.
		$counts = $this->counts(['points' => 1, 'seasonMissing' => Distribution::MISSING_DAY, 'distributions' => 7]);

		$this->assertTrue(StartLib::getDone($counts)['distributions'], 'des dates posées font l\'étape, même sans jour');
		$this->assertFalse(StartLib::isDistributionsReady($counts), 'le jour manque sur une AMAP qui a des dates, et les distributions ne tournent pas');
		$this->assertTrue(StartLib::isDistributionsReady($this->counts(['points' => 1, 'seasonMissing' => NULL, 'distributions' => 7])), 'le jour remis, les distributions tournent');
		$this->assertFalse(StartLib::isDistributionsReady($this->counts(['points' => 1, 'seasonMissing' => NULL, 'distributions' => 0])), 'sans date posée, rien ne tourne');

		// Un site hors ligne existe : son étape mène à l'écran qui le remet en ligne, sans formulaire.
		$html = html_entity_decode($this->steps($eStructure, $this->counts(['website' => \reference\WebsiteDomain::INACTIVE])), ENT_QUOTES);

		$this->assertFalse(in_array('/website/manage:doCreate', $this->getForms($html), TRUE), 'un site hors ligne ne se démarre pas une seconde fois');
		$this->assertTrue(str_contains($html, 'href="'.\structure\StructureUi::urlCommunicationsWebsite($eStructure).'"'), 'sa rangée mène à Communication > Site internet');

		// Remis à plus tard, le bureau et le site gardent leur formulaire, sans second « Plus tard ».
		$counts = $this->counts([]);
		$html = $this->steps($eStructure, $counts, postponed: ['admin', 'website']);

		$this->assertEquals(['/shop/point:doCreate', '/structure/invite:doCreateCollection', '/website/manage:doCreate', '/structure/invite:doCreateCollection'], $this->getForms($html), 'une étape remise se fait encore depuis son pli');
		$this->assertEquals(0, substr_count($html, 'doPostponeStart'), 'une étape remise ne se remet pas une seconde fois');
		$this->assertEquals(2, substr_count($this->steps($eStructure, $counts), 'doPostponeStart'), 'le bureau et le site, seuls, se remettent');

	}

	/**
	 * Ce que Paramètres dit des réglages qui suivent la mise en route (`configuration.p.php`).
	 */
	public function testSettings(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$settings = StartLib::getSettings(new Configuration([
			'amap' => $eStructure,
			'features' => ['duties', 'membership'],
			'duties' => [['name' => 'Accueil', 'places' => 2], ['name' => 'Caisse', 'places' => 1]],
			'membershipPriceFrom' => 15.0,
			'membershipPriceTo' => 15.0,
			'formFields' => [],
			'formCapacity' => NULL,
			'charter' => NULL,
		]));

		$this->assertEquals([
			'duties' => ['active' => TRUE, 'posts' => 2, 'places' => 3],
			'membership' => ['active' => TRUE, 'priceFrom' => 15.0, 'priceTo' => 15.0],
			'form' => ['active' => FALSE, 'capacity' => NULL, 'charterMissing' => FALSE],
		], $settings, 'les postes et leurs places additionnées, le montant, le formulaire éteint');

	}

	public function testDashboardHasNoReminder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->assertFalse(StartLib::isDone(StartLib::getDone($this->getCounts($this->getStructure($this->amap))), []), 'l\'AMAP semée n\'a pas fait son démarrage de base');

		$action = $this->executePageAction('ferme/'.$this->amap.'/tableau-de-bord', [], 'GET');

		$this->assertTrue(array_key_exists('amap-start', new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->blocks), 'le tableau de bord ne prépare pas la carte de mise en route');

	}

	/**
	 * Le pied du bloc mène à la documentation de l'AMAP, servie sous drapeau, et aux fonctionnalités
	 * sinon.
	 */
	public function testDocLink(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$enabledInitial = AmapSetting::getEnabled();

		AmapSetting::setEnabled(fn(\user\User $eUser): bool => TRUE);

		$this->assertEquals(\user\PassageUi::urlRelative(\learning\HelpUi::url('amap-demarrer')), DashboardLib::getUrl('amap-start', $eStructure, NULL), 'sous le drapeau, l\'aide');

		AmapSetting::setEnabled(fn(\user\User $eUser): bool => FALSE);

		$this->assertEquals(ConfigurationUi::urlFeatures($eStructure), DashboardLib::getUrl('amap-start', $eStructure, NULL), 'hors du drapeau, les fonctionnalités');

		AmapSetting::setEnabled($enabledInitial);

	}

	/**
	 * La page de démarrage est celle d'une ferme : une AMAP n'y va plus, sa mise en route est le
	 * premier bloc de son tableau de bord.
	 */
	public function testRoute(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->assertFalse($eStructure->acceptStartPage(), 'une AMAP n\'a pas de page de démarrage');
		$this->assertEquals([\NotExpectedAction::class, 'acceptStartPage'], $this->executePage('structure/structure:start', ['id' => $this->amap], 'GET'), 'la route la refuse');

	}

	/** On entre dans une AMAP par son tableau de bord, qui porte la mise en route tant qu'elle n'est pas faite. */
	public function testArrival(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$dashboard = \structure\StructureUi::urlAmapDashboard($eStructure);

		foreach($this->getArrivals($eStructure) as $arrival => $url) {
			$this->assertEquals($dashboard, $url, 'on arrive sur le tableau de bord : '.$arrival);
		}

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$this->assertEquals('/ferme/'.$this->structureFirst, \structure\StructureUi::url($eStructureProducer), 'une ferme garde son adresse');

	}

	/** Chaque point d'où l'on entre dans une AMAP : l'adresse de la structure, le sélecteur, les structures d'un groupe, l'icône de l'accueil. */
	private function getArrivals(\structure\Structure $eStructure): array {

		return [
			'url()' => \structure\StructureUi::url($eStructure),
			'getUrl(amap)' => $eStructure->getUrl('amap'),
			'getAccessUrl()' => $eStructure->getAccessUrl(),
			'getAppUrl()' => \main\HomeUi::getAppUrl($eStructure),
		];

	}

	/** Les comptes d'un écran posé à la main : sans site ni invitation de producteur, sauf à les donner. */
	private function counts(array $counts): array {

		return $counts + [
			'points' => 0,
			'seasonMissing' => Distribution::MISSING_POINT,
			'distributions' => 0,
			'producers' => 0,
			'admins' => 1,
			'adminInvites' => 0,
			'customers' => 0,
			'website' => NULL,
			'invitesProducer' => [],
		];

	}

	/** Le bloc rendu sur des comptes posés à la main, comme `StartLib::getByAmap()` le prépare. */
	private function steps(\structure\Structure $eStructure, array $counts, ?array $collection = NULL, array $postponed = []): string {

		$done = StartLib::getDone($counts);

		return new StartUi()->getProcedure($eStructure, [
			'counts' => $counts,
			'done' => $done,
			'distributionsReady' => StartLib::isDistributionsReady($counts),
			'postponed' => $postponed,
			'open' => StartLib::getOpen($done, $postponed, $counts),
			'roleAdmin' => \structure\RoleLib::getOne($eStructure, 'admin')['id'],
			'roleProducer' => \structure\RoleLib::getOne($eStructure, 'producer')['id'],
			'collection' => $collection,
			'websiteName' => 'zzTest AMAP',
		]);

	}

	/**
	 * Ce que la pose des dates reçoit dans l'étape, sur une période sans jour où tomber : le calendrier
	 * lui-même se lit sur un décor de dates (`DistributionCreateTest`).
	 */
	private function collection(): array {

		return [
			'calendar' => [
				'periodStart' => '2026-10-01',
				'periodEnd' => '2026-10-22',
				'periodEndMax' => NULL,
				'periodFailure' => NULL,
				'days' => [4],
				'dates' => [],
				'datesChecked' => [],
				'datesOpen' => [],
				'datesClosed' => [],
				'datesOccupied' => [],
				'frequency' => Producer::W1,
			],
			'weekday' => 4,
			'point' => 'zzTest halle du marché',
			'orderEndWeekday' => 3,
			'orderEndDays' => 1,
			'orderEndTime' => '12:00:00',
			'window' => TRUE,
			'producers' => 0,
		];

	}

	/** Une invitation de producteur telle que la rangée la lit : son adresse, nulle pour un lien. */
	private function invite(?string $email): array {

		return [
			'email' => $email,
		];

	}

	/**
	 * Un site par le chemin du produit. `build()` en vérifie le nom et le domaine interne, que le décor
	 * pose valables.
	 */
	private function website(\structure\Structure $eStructure): \website\Website {

		$eWebsite = new \website\Website([
			'structure' => $eStructure,
			'eWebsiteDomain' => new \reference\WebsiteDomain(['structure' => $eStructure])
		]);

		$fw = new \FailWatch();

		$eWebsite['eWebsiteDomain']->build(\reference\WebsiteDomainLib::getPropertiesCreate(), ['internalDomain' => 'zztest'.uniqid()]);
		$eWebsite->build(\website\WebsiteLib::getPropertiesCreate(), [
			'name' => 'zzTest site'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('site refusé : '.json_encode($fw->get())));

		\website\WebsiteLib::create($eWebsite);

		return \website\WebsiteLib::getByStructure($eStructure);

	}

	private function getCounts(\structure\Structure $eStructure): array {

		$this->forgetSeed();

		return StartLib::getCounts($eStructure, ConfigurationLib::readByStructure($eStructure));

	}

	/** La cible de chaque formulaire du rendu, dans l'ordre. */
	private function getForms(string $html): array {

		preg_match_all('/data-ajax-form="([^"]+)"/', $html, $matches);

		return $matches[1];

	}

	/** Le public posté par chaque formulaire d'invitation. */
	private function getAudiences(string $html): array {

		preg_match_all('/name="audience"[^>]* value="([^"]+)"/', $html, $matches);

		return $matches[1];

	}

	/**
	 * La page lue en GET, rendue par sa vue désignée et ce qu'elle a préparé. La vue n'est pas
	 * rendue : ce qu'elle affiche se contrôle sur les méthodes d'UI.
	 *
	 * @return array{0: ?string, 1: \stdClass}
	 */
	private function readView(string $path, array $input): array {

		$action = $this->executePageAction($path, $input, 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			$this->assertTrue(FALSE, $path.' : '.($action === NULL ? 'aucune action' : get_class($action)));
			return [NULL, (object)['startDone' => [], 'startIsDone' => NULL, 'startProgress' => NULL]];
		}

		return [
			new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action),
			new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action),
		];

	}

	/** Les adhésions du connecté sont mémoïsées par processus : elles se relisent à chaque changement. */
	private function connect(int $user): void {

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser($user));

	}

}
?>
