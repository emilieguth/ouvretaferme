<?php
namespace user;

/**
 * Le rôle de plateforme de l'équipe Ouvretaferme, et les comptes qui le portent, sont hors d'atteinte de l'API et d'un
 * compte ordinaire (décidé le 2026-11-30).
 *
 * Un seul point en juge pour le compte en ligne, `ConnectionLib::isSuper()`, faux sous tout jeton et toute clé par
 * deux marques qui tiennent l'une sans l'autre : le compte posé par un jeton (`setOnline(byToken: TRUE)`) et la borne
 * de la requête (`restrictToken()`). `User::isSuper()` lui délègue pour le compte en ligne, `ConnectionLib::validateSuper()`
 * ferme les pages de l'administration et la connexion en tant que, et le prêt des groupes (`MemberLib::getVisitor()`)
 * le lit. Ce qui protège un compte de l'équipe lit son appartenance à la liste, `User::isSuperAccount()`, qu'aucun jeton
 * ne lève : le numéro de téléphone qui reçoit son code de connexion en est l'exemple éprouvé ici.
 *
 * Le compte de l'équipe est l'administrateur de F1, ajouté à la liste dans la transaction, comme le compte d'API, pour
 * qu'une clé soit éprouvée au pire. Une sonde, déclarée sous l'usage des clients que la caisse ouvre aussi, relève ce
 * que voit l'appel au moment de la création, puis après `StructureLib::keepConnection()` et un `setOnline()`.
 *
 * Les cas 6 à 8 sont des témoins : aucune garde du lot ne les rend verts, ils fixent qu'aucune route, aucune
 * inscription ni aucune connexion en tant que n'écrit la liste ou ne porte le rôle.
 *
 * Ce qu'il n'éprouve pas :
 * - le prêt du groupe sous un jeton dans la matrice : la borne du jeton à F1 le ferme aussi, la colonne ne sépare donc
 *   pas la garde de la borne. La garde du prêt est éprouvée par le cas 1, borne levée ;
 * - qu'une garde empêche de modifier, fermer ou supprimer un compte de l'équipe sous un jeton : aucune route ne le
 *   permet (cas 6), et la garde du téléphone est éprouvée sur `build()` (cas 5) ;
 * - le refus de prendre l'identité d'un autre compte de l'équipe (`User::acceptAdminAccess()`), toujours ouvert en dev ;
 * - la fusion de deux comptes, qui n'existe pas (seules les fiches client se fusionnent) ;
 * - une écriture de `UserSetting::$admin` ailleurs que dans le secret de l'installation, relevée par
 *   `base/structure/test/OnlineRightSentinel.t.php` (règle `platformList`).
 *
 * Lancement : dev/test package=user file=SuperInviolable
 */
class SuperInviolableTest extends \dev\ApiTest {

	const ROUTE = 'superInviolableProbe';

	const SID = 'zzTestSessionSuperInviolable';

	const EMAIL_TEAM = 'decor.f1.admin@example.org';
	const EMAIL_ORDINARY = 'decor.f1.planning@example.org';

	/** Les gestes de la matrice, dans l'ordre où elle les montre. */
	const GESTURES = ['rôle de plateforme', 'compte en ligne', 'page de l\'administration', 'prêt du groupe', 'téléphone du compte'];

	private ?array $devScopes = NULL;
	private array $adminInitial = [];
	private array $visitorUsersInitial = [];
	private bool $challengeInitial = FALSE;

	private User $eUserTeam;
	private User $eUserOrdinary;

	private ?string $decorFailure = NULL;

	protected function getTransactionModel(): \ModuleModel {
		return new UserModel();
	}

	public function init(): void {

		parent::init();

		try {

			$cUser = User::model()
				->select(User::getSelection())
				->whereEmail('IN', [self::EMAIL_TEAM, self::EMAIL_ORDINARY])
				->getCollection(index: 'email');

			if($cUser->count() !== 2) {
				throw new \Exception('les comptes '.self::EMAIL_TEAM.' et '.self::EMAIL_ORDINARY.' sont attendus');
			}

			if(UserSetting::$apiUserId === NULL) {
				throw new \Exception('aucun compte d\'API');
			}

			$this->eUserTeam = $cUser[self::EMAIL_TEAM];
			$this->eUserOrdinary = $cUser[self::EMAIL_ORDINARY];

		} catch(\Throwable $e) {
			$this->decorFailure = $e->getMessage();
		}

	}

	public function setUp(): void {

		parent::setUp();

		$this->devScopes = \api\ApiSetting::$devScopes;
		$this->adminInitial = UserSetting::$admin;
		$this->visitorUsersInitial = \structure\StructureSetting::$visitorUsers;
		$this->challengeInitial = UserSetting::$challenge;

		\api\ApiSetting::$devScopes = \api\ApiSetting::PERSONAL_SCOPE_NAMES;
		UserSetting::$challenge = FALSE;

		new SuperInviolableProbeApi();

		SuperInviolableProbeLib::$seen = [];

		if($this->decorFailure === NULL) {
			UserSetting::$admin = array_values(array_unique([...$this->adminInitial, $this->eUserTeam['id'], UserSetting::$apiUserId]));
			\structure\StructureSetting::$visitorUsers = [$this->eUserTeam['id']];
		}

		\structure\MemberLib::clearCache();

	}

	public function tearDown(): void {

		session_id('');
		\session\SessionLib::clean();

		\api\ApiSetting::$devScopes = $this->devScopes;
		\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($this->eStructure['id']);
		UserSetting::$admin = $this->adminInitial;
		UserSetting::$challenge = $this->challengeInitial;
		\structure\StructureSetting::$visitorUsers = $this->visitorUsersInitial;

		unset($_SERVER['HTTP_X_STRUCTURE']);

		$routes = new \ReflectionProperty(\Api::class, 'routes');
		$value = $routes->getValue();
		unset($value['POST'][self::ROUTE]);
		$routes->setValue(NULL, $value);

		$elements = new \ReflectionProperty(\Api::class, 'elements');
		$value = $elements->getValue();
		unset($value[SuperInviolableProbe::class]);
		$elements->setValue(NULL, $value);

		$elementOwners = new \ReflectionProperty(\Api::class, 'elementOwners');
		$value = $elementOwners->getValue();
		unset($value[SuperInviolableProbeApi::class]);
		$elementOwners->setValue(NULL, $value);

		ConnectionLib::unrestrict();
		ConnectionLib::setOnline($this->getAdmin(), byToken: FALSE);
		\structure\MemberLib::clearCache();

		// `validateSuper()` inscrit la requête au journal une fois par processus : les tests qui suivent en attendent
		// une inscription neuve (`AdminLog.t.php`)
		new \ReflectionProperty(AdminLogLib::class, 'recorded')->setValue(NULL, FALSE);

		parent::tearDown();

	}

	/**
	 * 1. Le compte posé par un jeton n'a pas le rôle de plateforme, borne levée ou non, ni après `keepConnection()` ni
	 * après un `setOnline()` qui ne nomme pas le jeton. Sans ce rôle, ni page de l'administration ni prêt du groupe.
	 */
	public function testAccountSetByATokenIsNotSuper(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		ConnectionLib::unrestrict();
		ConnectionLib::setOnline($this->eUserTeam, byToken: TRUE);

		$seen = SuperInviolableProbeLib::readMoments();

		foreach($seen as $moment => $gestures) {
			$this->assertEquals(
				['rôle de plateforme' => FALSE, 'compte en ligne' => FALSE, 'page de l\'administration' => FALSE, 'prêt du groupe' => FALSE],
				array_intersect_key($gestures, array_flip(['rôle de plateforme', 'compte en ligne', 'page de l\'administration', 'prêt du groupe'])),
				'posé par un jeton, sans borne, '.$moment
			);
		}

	}

	/**
	 * 2. Sous la borne d'un jeton, un compte reposé en ligne comme à l'écran (`setOnline(byToken: FALSE)`) n'a pas
	 * davantage le rôle de plateforme : la borne tient seule.
	 */
	public function testBoundAloneRefusesSuper(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		ConnectionLib::restrictToken([\structure\FixtureLib::F1], \api\ApiSetting::PERSONAL_SCOPE_NAMES);
		ConnectionLib::setOnline($this->eUserTeam, byToken: FALSE);

		foreach(SuperInviolableProbeLib::readMoments() as $moment => $gestures) {
			$this->assertEquals(
				[FALSE, FALSE, FALSE],
				[$gestures['rôle de plateforme'], $gestures['compte en ligne'], $gestures['page de l\'administration']],
				'sous la borne, reposé en ligne sans jeton, '.$moment
			);
		}

	}

	/**
	 * 3. La personne de l'équipe garde à l'écran son rôle de plateforme, les pages de l'administration et le prêt des
	 * groupes : les refus des autres cas ne viennent pas d'un compte qui n'aurait rien.
	 */
	public function testTeamKeepsSuperOnTheWeb(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->connectScreen($this->eUserTeam);

		foreach(SuperInviolableProbeLib::readMoments() as $moment => $gestures) {
			$this->assertEquals(
				['rôle de plateforme' => TRUE, 'compte en ligne' => TRUE, 'page de l\'administration' => TRUE, 'prêt du groupe' => TRUE],
				array_intersect_key($gestures, array_flip(['rôle de plateforme', 'compte en ligne', 'page de l\'administration', 'prêt du groupe'])),
				'à l\'écran, '.$moment
			);
		}

		// Le prêt vient bien du rôle : son adhésion écrite à G3 n'administre pas
		$this->assertFalse(
			\structure\StructureLib::getById(\structure\FixtureLib::G3)->getMemberReal()->isAdmin(),
			'prémisse : l\'adhésion écrite de la personne de l\'équipe à G3 n\'administre pas'
		);

	}

	/**
	 * 4. La matrice : chaque voie de connexion, et ce que l'appel voit pour la personne de l'équipe. Une clé pose en ligne
	 * le compte d'API, lui aussi dans la liste ici.
	 */
	public function testMatrix(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$closed = array_fill_keys(self::GESTURES, FALSE);

		$expected = [
			'web' => ['rôle de plateforme' => TRUE, 'compte en ligne' => TRUE, 'page de l\'administration' => TRUE, 'prêt du groupe' => TRUE, 'téléphone du compte' => FALSE],
			'clé' => $closed,
			'caisse' => $closed,
			'tiers' => $closed,
		];

		$answers = [];

		$this->connectScreen($this->eUserTeam);
		$answers['web'] = SuperInviolableProbeLib::read();

		foreach([
			'clé' => $this->getDevAccessToken($this->eStructure['id']),
			'caisse' => $this->getDevOfficialAccessToken($this->eUserTeam),
			'tiers' => $this->getThirdPartyAccessToken($this->eUserTeam),
		] as $way => $eAccessToken) {

			$response = NULL;
			$seen = $this->probe($eAccessToken, $response);

			// La création relit ensuite un élément qu'elle n'a pas écrit : seul compte que la sonde ait relevé ses trois moments
			$this->assertEquals(['avant', 'keepConnection', 'setOnline'], array_keys($seen), $way.' : la sonde est appelée ('.json_encode($response['body']).')');

			$answers[$way] = $seen['avant'] ?? [];

			$this->assertEquals($seen['avant'] ?? NULL, $seen['keepConnection'] ?? NULL, $way.' : rien ne revient après keepConnection()');
			$this->assertEquals($seen['avant'] ?? NULL, $seen['setOnline'] ?? NULL, $way.' : rien ne revient après setOnline()');

		}

		$this->assertEquals($expected, $answers, 'matrice voie × geste pour la personne de l\'équipe');

	}

	/**
	 * 5. Le numéro qui reçoit le code de connexion d'un compte de l'équipe ne change pas depuis une session, ni sous un
	 * jeton pour son propre compte ; celui d'un compte ordinaire change.
	 */
	public function testTeamPhoneDoesNotChange(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		ConnectionLib::restrictToken([\structure\FixtureLib::F1], \api\ApiSetting::PERSONAL_SCOPE_NAMES);
		ConnectionLib::setOnline($this->eUserTeam, byToken: TRUE);

		$this->assertFalse(SuperInviolableProbeLib::acceptPhone($this->eUserTeam), 'sous un jeton, son propre compte');

		$this->connectScreen($this->eUserTeam);

		$this->assertFalse(SuperInviolableProbeLib::acceptPhone($this->eUserTeam), 'à l\'écran, son propre compte');

		$this->connectScreen($this->eUserOrdinary);

		$this->assertTrue(SuperInviolableProbeLib::acceptPhone($this->eUserOrdinary), 'prémisse : le numéro d\'un compte ordinaire change');

	}

	/**
	 * 6. Le package `user` ne déclare aucune route de l'API : un compte ne s'y lit ni ne s'y écrit, la liste de l'équipe
	 * non plus. Une route d'un autre package qui écrirait un compte ne serait pas vue ici.
	 */
	public function testNoRouteTouchesAnAccount(): void {

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::VERSIONS[0]);

		$routes = new \ReflectionProperty(\Api::class, 'routes');

		$found = [];

		foreach($routes->getValue() as $method => $routesByMethod) {
			foreach($routesByMethod as $route => $routeInfo) {
				if(str_starts_with($routeInfo['class'], 'user\\') and $routeInfo['class'] !== SuperInviolableProbeApi::class) {
					$found[] = $method.' '.$route;
				}
			}
		}

		$this->assertEquals([], $found, 'aucune route du package user');

	}

	/**
	 * 7. Un compte ordinaire n'obtient le rôle de plateforme ni à l'inscription, ni en modifiant son profil, ni en
	 * administrant une structure.
	 */
	public function testOrdinaryAccountNeverBecomesSuper(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eUser = $this->createUser();

		$this->connectScreen($eUser);
		$this->assertFalse(ConnectionLib::isSuper(), 'inscrit');

		$eUser['firstName'] = 'zzTestModifié';
		UserLib::update($eUser, ['firstName']);

		$this->connectScreen(UserLib::getById($eUser['id']));
		$this->assertFalse(ConnectionLib::isSuper(), 'profil modifié');

		// L'administrateur de F1 hors de la liste : administrer une structure ne donne rien de la plateforme
		UserSetting::$admin = $this->adminInitial;
		$this->connectScreen($this->eUserTeam);
		$this->assertTrue(\structure\StructureLib::getById(\structure\FixtureLib::F1)->canAdminister(), 'prémisse : il administre F1');
		$this->assertFalse(ConnectionLib::isSuper(), 'administrateur d\'une structure, hors de la liste');

		$this->assertFalse(SuperInviolableProbeLib::read()['page de l\'administration'], 'administrateur d\'une structure, page de l\'administration');

	}

	/**
	 * 8. La connexion en tant que : la personne de l'équipe qui prend un compte ordinaire n'a plus le rôle de plateforme,
	 * le compte pris ne l'obtient pas, et il revient au retour.
	 */
	public function testLoginExternalDoesNotCarrySuper(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		\session\SessionLib::clean();
		$eSession = new \session\Session(['sid' => self::SID, 'content' => '']);
		\session\Session::model()->insert($eSession);
		session_id(self::SID);

		$eUser = $this->createUser();

		ConnectionLib::unrestrict();

		$this->assertTrue(ConnectionLib::logInUser($this->eUserTeam));
		$this->assertTrue(ConnectionLib::isSuper(), 'prémisse : connectée, la personne de l\'équipe a le rôle');

		$this->assertTrue(ConnectionLib::logInExternal($eUser, $this->eUserTeam));

		$this->assertTrue($eUser->is(ConnectionLib::getOnline()), 'le compte pris est en ligne');
		$this->assertFalse(ConnectionLib::isSuper(), 'le compte pris n\'a pas le rôle de plateforme');
		$this->assertFalse(SuperInviolableProbeLib::read()['page de l\'administration'], 'le compte pris n\'ouvre pas l\'administration');

		$this->assertTrue(ConnectionLib::logOutExternal());

		$this->assertTrue($this->eUserTeam->is(ConnectionLib::getOnline()), 'la personne de l\'équipe revient');
		$this->assertTrue(ConnectionLib::isSuper(), 'et retrouve le rôle');

	}

	/** Un appel de la sonde sous ce jeton, et ce qu'elle a relevé par moment. */
	private function probe(\api\AccessToken $eAccessToken, ?array &$response = NULL): array {

		$_SERVER['HTTP_X_STRUCTURE'] = (string)$this->eStructure['id'];

		if($eAccessToken->isOfficial() === FALSE) {
			unset($_SERVER['HTTP_X_STRUCTURE']);
		}

		\api\ApiSetting::$devAccessToken = fn() => $eAccessToken;
		SuperInviolableProbeLib::$seen = [];

		$response = $this->callApi('POST', self::ROUTE);

		return SuperInviolableProbeLib::$seen;

	}

	private function connectScreen(User $eUser): void {

		ConnectionLib::unrestrict();
		ConnectionLib::setOnline($eUser, byToken: FALSE);
		\structure\MemberLib::clearCache();

	}

	private function createUser(): User {

		$eUser = new User([
			'firstName' => 'zzTest',
			'lastName' => 'Inviolable',
			'email' => 'zztest.super.'.uniqid().'@example.org',
			'visibility' => User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		UserLib::create($eUser);

		return UserLib::getById($eUser['id']);

	}

	/** Le jeton d'une application tierce, ni officiel ni celui des clés. */
	private function getThirdPartyAccessToken(User $eUser): \api\AccessToken {

		return new \api\AccessToken([
			'client' => new \api\Client(['isOfficial' => FALSE, 'isPersonal' => FALSE]),
			'reference' => $this->eStructure['id'],
			'user' => $eUser,
		]);

	}

	private function requireDecor(): bool {
		return $this->assertDecorPresent($this->decorFailure === NULL, 'décor de F1, de G3 et du compte d\'API : '.$this->decorFailure);
	}

}

/** Un abonnement pour ses colonnes, que la sonde déclare sans rien écrire. */
class SuperInviolableProbe extends \api\Webhook {
}

class SuperInviolableProbeLib {

	/** Ce que la sonde a relevé, par moment de l'appel. */
	public static array $seen = [];

	/** Ce que voit la requête pour le compte en ligne, geste par geste. */
	public static function read(): array {

		$eUser = ConnectionLib::getOnline();

		try {
			$page = ConnectionLib::validateSuper();
		} catch(\DisabledPage) {
			$page = FALSE;
		}

		\structure\MemberLib::clearCache();

		return [
			'rôle de plateforme' => ConnectionLib::isSuper(),
			'compte en ligne' => $eUser->isSuper(),
			'page de l\'administration' => $page,
			'prêt du groupe' => \structure\StructureLib::getById(\structure\FixtureLib::G3)->canAdminister(),
			'téléphone du compte' => self::acceptPhone($eUser),
		];

	}

	/** Les trois moments de l'appel : avant, après `keepConnection()`, après un `setOnline()` du même compte. */
	public static function readMoments(): array {

		$seen = ['avant' => self::read()];

		\structure\StructureLib::keepConnection(fn() => NULL);
		$seen['keepConnection'] = self::read();

		ConnectionLib::setOnline(ConnectionLib::getOnline());
		$seen['setOnline'] = self::read();

		return $seen;

	}

	/**
	 * Le numéro du compte se change-t-il vers un numéro neuf ? Rien ne s'écrit. Un refus compte aussi dans les
	 * observateurs ouverts autour, celui de l'appel de l'API compris, qui le rendrait en erreur : leur état se relève
	 * avant la construction et se repose après.
	 */
	public static function acceptPhone(User $eUser): bool {

		$eUserRead = UserLib::getById($eUser['id']);

		$state = new \ReflectionClass(\Fail::class);
		$saved = array_map(fn(string $property) => $state->getStaticPropertyValue($property), ['fails', 'watchers', 'maxWatcherCount']);

		$fw = new \FailWatch();

		$eUserRead->build(['phone'], ['phone' => '+33 6 12 34 56 '.str_pad((string)($eUser['id'] % 100), 2, '0', STR_PAD_LEFT)]);

		$ok = $fw->ok();

		unset($fw);

		foreach(['fails', 'watchers', 'maxWatcherCount'] as $position => $property) {
			$state->setStaticPropertyValue($property, $saved[$position]);
		}

		return $ok;

	}

	public static function create(SuperInviolableProbe $e): void {

		self::$seen = self::readMoments();

		$e['id'] = 1;

	}

}

class SuperInviolableProbeApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'customers';

	public function __construct() {

		// La sonde relève les droits de la personne en ligne, elle n'en juge aucun
		$this->create(SuperInviolableTest::ROUTE, fn(\ApiData $data, array $properties) => NULL, validate: []);

		$this->element(SuperInviolableProbe::class, fn() => ['id']);

	}

	public function getNewModel(\ApiData $data): \ModuleModel {
		return new \api\WebhookModel();
	}

	public function getNewElement(\ApiData $data): \Element {
		return new SuperInviolableProbe();
	}

	public function getPropertiesCreate(\ApiData $data): array {
		return [];
	}

	/** La sonde n'a aucun champ à lire du corps. */
	protected function validateBodyProperties(\ApiData $data, array $properties, ?\Element $eElement = NULL, array $propertiesReadOnly = []): void {
	}

}
?>
