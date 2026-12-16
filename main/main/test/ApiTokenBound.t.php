<?php
namespace main;

/**
 * La borne d'un appel de l'API (`\user\ConnectionLib::restrictToken()`, posée par `ApiData::connect()`, main/Lime.s.php) :
 * sous un jeton, la personne n'est membre que de la structure du jeton, son rôle est une copie sans administration
 * ramenée aux scopes du jeton (`\structure\RoleLib::restrictByScopes()`), et la borne tient après tout `setOnline()`.
 * Sous une clé, le compte d'API reste membre de rien. Décidé le 2026-11-30.
 *
 * Une sonde, déclarée ici sous l'usage des clients que la caisse ouvre aussi, relève les droits de la personne en ligne
 * au moment de la création, puis après `StructureLib::keepConnection()` et un `setOnline()` ; rien ne s'écrit en base.
 * Les routes d'administration sont éprouvées pour de vrai, dans la transaction.
 *
 * Lancement : dev/test package=main file=ApiTokenBound
 */
class ApiTokenBoundTest extends \dev\ApiTest {

	const ROUTE = 'apiBoundProbe';

	const EMAIL_ADMIN = 'decor.f1.admin@example.org';
	const EMAIL_EMPLOYEE = 'decor.f1.planning@example.org';
	const EMAIL_SELLER = 'decor.f1.observateur@example.org';
	const EMAIL_TEAM = 'decor.f1.comptable@example.org';
	const EMAIL_OUTSIDER = 'decor.sans.structure@example.org';

	/** Les droits relevés par la sonde, dans l'ordre où la matrice les montre. */
	const RIGHTS = [
		'canAdminister', 'canManage', 'canManageApi', 'canPersonalData', 'isRole selling', 'canWriteSelling', 'canManageBy', 'canWriteSellingBy',
		'canPlanning', 'canObserveProduction', 'canAccounting', 'canManageAccounting', 'autre structure', 'structures en ligne',
	];

	private ?array $devScopes = NULL;
	private array $adminInitial = [];
	private array $visitorUsersInitial = [];

	/** @var \user\User[] */
	private array $users = [];

	private ?string $decorFailure = NULL;

	protected function getTransactionModel(): \ModuleModel {
		return new \user\UserModel();
	}

	public function init(): void {

		parent::init();

		try {
			$this->readDecor();
		} catch(\Throwable $e) {
			$this->decorFailure = $e->getMessage();
		}

	}

	public function setUp(): void {

		parent::setUp();

		$this->devScopes = \api\ApiSetting::$devScopes;
		$this->adminInitial = \user\UserSetting::$admin;
		$this->visitorUsersInitial = \structure\StructureSetting::$visitorUsers;

		\api\ApiSetting::$devScopes = \api\ApiSetting::PERSONAL_SCOPE_NAMES;

		new ApiTokenBoundProbeApi();

		ApiTokenBoundProbeLib::$rights = [];

		if($this->decorFailure === NULL) {

			// La personne de l'équipe du site l'est aussi des visiteurs des groupes : à l'écran, elle administre G3
			\user\UserSetting::$admin = array_values(array_unique([...$this->adminInitial, $this->users[self::EMAIL_TEAM]['id']]));
			\structure\StructureSetting::$visitorUsers = [$this->users[self::EMAIL_TEAM]['id']];

			// Sans `build()` ni `MemberLib::update()` : le test donne au compte de l'observateur, dans sa transaction, le rôle
			// de F1 qui vend sans administrer, ce que l'étape `known` de `build()` aurait vérifié.
			\structure\Member::model()
				->whereStructure(\structure\FixtureLib::F1)
				->whereUser($this->users[self::EMAIL_SELLER])
				->update(['role' => $this->readRoleSeller()]);

		}

		\structure\MemberLib::clearCache();

	}

	public function tearDown(): void {

		\api\ApiSetting::$devScopes = $this->devScopes;
		\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($this->eStructure['id']);
		\user\UserSetting::$admin = $this->adminInitial;
		\structure\StructureSetting::$visitorUsers = $this->visitorUsersInitial;

		unset($_SERVER['HTTP_X_STRUCTURE']);

		$routes = new \ReflectionProperty(\Api::class, 'routes');
		$value = $routes->getValue();
		unset($value['POST'][self::ROUTE], $value['GET'][self::ROUTE]);
		$routes->setValue(NULL, $value);

		$elements = new \ReflectionProperty(\Api::class, 'elements');
		$value = $elements->getValue();
		unset($value[ApiTokenBoundProbe::class]);
		$elements->setValue(NULL, $value);

		$elementOwners = new \ReflectionProperty(\Api::class, 'elementOwners');
		$value = $elementOwners->getValue();
		unset($value[ApiTokenBoundProbeApi::class]);
		$elementOwners->setValue(NULL, $value);

		\user\ConnectionLib::unrestrict();
		\user\ConnectionLib::setOnline($this->getAdmin(), byToken: FALSE);
		\structure\MemberLib::clearCache();

		parent::tearDown();

	}

	/**
	 * 1. Au nom d'un administrateur, ni un jeton tiers ni celui de la caisse n'administrent la structure : l'équipe, les
	 * invitations, les rôles, les réglages et les productions les refusent, la page des clés est fermée et aucune route
	 * ne gère les clés. La clé du même administrateur garde ces gestes, et les deux jetons gardent la gestion du reste,
	 * comme une catégorie de produits (décidé le 2026-11-30).
	 */
	public function testTokenOfAnAdministratorDoesNotAdminister(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eUser = $this->users[self::EMAIL_ADMIN];
		$eRole = \structure\Role::model()->select(['id'])->whereStructure($this->eStructure)->whereAdmin(FALSE)->whereFqn(NULL)->get();
		$eMember = \structure\Member::model()->select(['id'])->whereStructure($this->eStructure)->whereUser($this->users[self::EMAIL_EMPLOYEE])->get();

		$calls = [
			'équipe' => ['PUT', 'member/{id}', ['role' => $eRole['id']], ['id' => $eMember['id']]],
			'invitation' => ['POST', 'invite', ['memberRole' => $eRole['id'], 'email' => NULL, 'limit' => NULL, 'expiresAt' => NULL], []],
			'rôle' => ['POST', 'role', [
				'name' => 'Borne du jeton', 'planning' => \structure\Role::DENIED, 'selling' => FALSE, 'productionObserve' => FALSE, 'productionAnalyze' => FALSE,
				'commercialisationAnalyze' => FALSE, 'accounting' => \structure\Role::DENIED, 'accountingAnalyze' => FALSE,
			], []],
			'réglages' => ['PUT', 'system', ['properties' => ['altitude'], 'altitude' => 321], []],
			'atelier' => ['POST', 'production', [
				'fqn' => \structure\Production::getOptions('systemFarming')[0], 'area' => NULL, 'areaGreenhouse' => NULL, 'organic' => 'no',
				'startedAt' => NULL, 'description' => NULL, 'mechanisation' => NULL,
			], []],
		];

		foreach(['jeton tiers' => $this->getThirdPartyAccessToken($eUser), 'caisse' => $this->getDevOfficialAccessToken($eUser)] as $token => $eAccessToken) {

			$this->useToken($eAccessToken);

			foreach($calls as $gesture => [$method, $route, $body, $get]) {

				$response = $this->callApi($method, $route, $body, $get);

				// La caisse ne porte aucun scope de `general` : son refus vient du scope, et la sonde éprouve le droit
				$this->assertEquals(
					[403, $eAccessToken->isOfficial() ? 'scope_not_allowed' : 'user_not_allowed'],
					[$response['status'], $response['body'][0]['code'] ?? NULL],
					$token.' d\'un administrateur, '.$gesture.' : '.json_encode($response['body'])
				);

			}

			$response = $this->callApi('POST', 'productCategory', ['name' => 'Borne du jeton', 'icon' => NULL]);

			$this->assertEquals(201, $response['status'], $token.' d\'un administrateur, catégorie de produits : la gestion reste ouverte ('.json_encode($response['body']).')');

			$rights = $this->probe($eAccessToken);

			$this->assertEquals(
				['canAdminister' => FALSE, 'canManage' => TRUE, 'canManageApi' => FALSE, 'canPersonalData' => TRUE],
				array_intersect_key($rights, array_flip(['canAdminister', 'canManageApi', 'canManage', 'canPersonalData'])),
				$token.' d\'un administrateur : ni l\'administration ni les clés, la gestion et les données des clients ('.json_encode($rights).')'
			);

		}

		unset($_SERVER['HTTP_X_STRUCTURE']);

		\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($this->eStructure['id']);

		foreach($calls as $gesture => [$method, $route, $body, $get]) {

			$response = $this->callApi($method, $route, $body, $get);

			$this->assertTrue($response['status'] < 400, 'clé d\'un administrateur, '.$gesture.' : le geste reste ouvert ('.$response['status'].', '.json_encode($response['body']).')');

			if($gesture === 'invitation') {
				$inviteId = $response['body']['id'] ?? NULL;
			}

		}

		// Le lien d'une invitation fait entrer dans l'équipe : il ne sort qu'à la clé, jamais au jeton tiers qui la lit
		foreach(['clé' => $this->getDevAccessToken($this->eStructure['id']), 'jeton tiers' => $this->getThirdPartyAccessToken($eUser)] as $token => $eAccessToken) {

			$this->useToken($eAccessToken);

			$read = $this->callApi('GET', 'invite/{id}', get: ['id' => $inviteId]);
			$list = $this->callApi('GET', 'inviteList');
			$listed = array_values(array_filter($list['body']['list'] ?? [], fn(array $invite) => $invite['id'] === $inviteId));

			$this->assertEquals(
				[200, $token === 'clé', $token === 'clé'],
				[$read['status'], ($read['body']['link'] ?? NULL) !== NULL, ($listed[0]['link'] ?? NULL) !== NULL],
				$token.' d\'un administrateur, lien de l\'invitation : '.json_encode($read['body'])
			);

		}

		$routes = array_filter(
			\ApiRoute::getDeclaredRoutes(\api\ApiSetting::VERSIONS[0]),
			fn(string $route) => preg_match('/(apiKey|accessToken|token|client)/i', $route) === 1
		);

		$this->assertEquals([], array_values($routes), 'aucune route de l\'API ne gère les clés ni les jetons');

	}

	/**
	 * 2. Sous un administrateur, un jeton qui ne porte que les clients n'ouvre ni la production ni la comptabilité, et
	 * un jeton en lecture n'ouvre pas l'écriture de la vente ; une route hors des scopes est refusée.
	 */
	public function testTokenStaysWithinItsScopes(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eUser = $this->users[self::EMAIL_ADMIN];

		\api\ApiSetting::$devScopes = ['commercialisation.customers:write'];

		$rights = $this->probe($this->getThirdPartyAccessToken($eUser));

		$this->assertEquals(
			['isRole selling' => TRUE, 'canPlanning' => FALSE, 'canObserveProduction' => FALSE, 'canAccounting' => FALSE, 'canManageAccounting' => FALSE],
			array_intersect_key($rights, array_flip(['isRole selling', 'canPlanning', 'canObserveProduction', 'canAccounting', 'canManageAccounting'])),
			'jeton tiers des clients d\'un administrateur : la vente, rien de la production ni de la comptabilité'
		);

		foreach([['GET', 'productionList', []], ['POST', 'productCategory', ['name' => 'Borne du jeton', 'icon' => NULL]]] as [$method, $route, $body]) {

			$response = $this->callApi($method, $route, $body);

			$this->assertEquals([403, 'scope_not_allowed'], [$response['status'], $response['body'][0]['code'] ?? NULL], 'route hors des scopes, '.$method.' '.$route.' : '.json_encode($response['body']));

		}

		// Un scope qu'aucune colonne du rôle ne porte, comme la bibliothèque : l'administrateur y garde la gestion
		\api\ApiSetting::$devScopes = ['production.library:write'];

		$this->useToken($this->getThirdPartyAccessToken($eUser));

		$response = $this->callApi('POST', 'supplier', ['name' => 'Borne du jeton']);

		$this->assertEquals(201, $response['status'], 'jeton tiers de la bibliothèque d\'un administrateur, fournisseur : la gestion reste ouverte ('.json_encode($response['body']).')');

		\api\ApiSetting::$devScopes = ['commercialisation.customers:read', 'production.crops:read'];

		$rights = $this->probe($this->getThirdPartyAccessToken($eUser), 'read');

		$this->assertEquals(
			['isRole selling' => FALSE, 'canWriteSelling' => FALSE, 'canPlanning' => FALSE, 'canObserveProduction' => TRUE],
			array_intersect_key($rights, array_flip(['isRole selling', 'canWriteSelling', 'canPlanning', 'canObserveProduction'])),
			'jeton tiers en lecture d\'un administrateur : il observe la production sans la planifier, et ne vend pas'
		);

	}

	/** 3. Sous le jeton de F1, la personne n'est membre d'aucune autre de ses structures, ni à l'écran de G3. */
	public function testTokenStaysWithinItsStructure(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach([self::EMAIL_ADMIN, self::EMAIL_TEAM] as $email) {

			foreach([
				'jeton tiers' => $this->getThirdPartyAccessToken($this->users[$email]),
				'caisse' => $this->getDevOfficialAccessToken($this->users[$email]),
			] as $token => $eAccessToken) {

				$rights = $this->probe($eAccessToken, response: $response);

				// La personne de l'équipe, prêtée à toute structure à l'écran, n'est rien de F1 sous un jeton
				if($email === self::EMAIL_TEAM) {
					$this->assertEquals([[], 'user_not_allowed'], [$rights, $response['body'][0]['code'] ?? NULL], $token.' de '.$email.' : refusé, sans prêt de l\'écran');
					continue;
				}

				$this->assertEquals(FALSE, $rights['autre structure'], $token.' de '.$email.' : rien dans G3');
				$this->assertEquals([\structure\FixtureLib::F1], $rights['structures en ligne'], $token.' de '.$email.' : F1 seule en ligne');

			}

		}

		// À l'écran, la même personne est bien membre de G3 : le cas éprouvé n'est pas vide
		$this->connectScreen($this->users[self::EMAIL_ADMIN]);
		$this->assertTrue(\structure\StructureLib::getById(\structure\FixtureLib::G3)->isMember(), 'à l\'écran, l\'administrateur de F1 est membre de G3');

	}

	/** 4. La borne survit à `keepConnection()` et à un `setOnline()` de la même personne pendant l'appel. */
	public function testBoundSurvivesReconnection(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach([
			'jeton tiers' => $this->getThirdPartyAccessToken($this->users[self::EMAIL_ADMIN]),
			'caisse' => $this->getDevOfficialAccessToken($this->users[self::EMAIL_ADMIN]),
		] as $token => $eAccessToken) {

			$this->probe($eAccessToken);

			$this->assertEquals(ApiTokenBoundProbeLib::$rights['avant'], ApiTokenBoundProbeLib::$rights['keepConnection'], $token.' : rien ne revient après keepConnection()');
			$this->assertEquals(ApiTokenBoundProbeLib::$rights['avant'], ApiTokenBoundProbeLib::$rights['setOnline'], $token.' : rien ne revient après setOnline()');
			$this->assertEquals(FALSE, ApiTokenBoundProbeLib::$rights['setOnline']['canAdminister'], $token.' : toujours sans l\'administration');

		}

	}

	/** 5. Sous une clé, le compte d'API n'est membre de rien, et la clé d'un compte suspendu n'agit plus. */
	public function testKeyIsMemberOfNothing(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$rights = $this->probe($this->getDevAccessToken($this->eStructure['id']));

		$this->assertEquals(array_fill_keys(array_diff(self::RIGHTS, ['structures en ligne']), FALSE) + ['structures en ligne' => []], $rights, 'clé : le compte d\'API n\'a aucun droit');

		// Sans UserLib : la fermeture du produit efface aussi l'adhésion, et le cas éprouvé est l'adhésion qui reste.
		// Annulé avec la transaction.
		\user\User::model()->update($this->getAdmin(), ['status' => \user\User::SUSPENDED]);

		\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($this->eStructure['id']);

		$response = $this->callApi('POST', self::ROUTE);

		$this->assertEquals([403, 'user_not_allowed'], [$response['status'], $response['body'][0]['code'] ?? NULL], 'clé d\'un compte suspendu : '.json_encode($response['body']));

	}

	/** 6. Sous la caisse, le vendeur garde exactement ce que l'écran lui ouvre dans la vente, et rien de plus. */
	public function testSellerKeepsWhatTheScreenOpens(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eUser = $this->users[self::EMAIL_SELLER];

		$rightsToken = $this->probe($this->getDevOfficialAccessToken($eUser));

		$this->connectScreen($eUser);
		$rightsScreen = ApiTokenBoundProbeLib::read($this->eStructure);

		$selling = ['canManage', 'isRole selling', 'canWriteSelling', 'canManageBy', 'canWriteSellingBy'];

		$this->assertEquals(array_intersect_key($rightsScreen, array_flip($selling)), array_intersect_key($rightsToken, array_flip($selling)), 'vendeur : la caisse ouvre la vente comme l\'écran');
		$this->assertEquals(TRUE, $rightsToken['isRole selling'], 'vendeur : la caisse vend');
		$this->assertEquals([FALSE, FALSE], [$rightsToken['canPlanning'], $rightsToken['canAccounting']], 'vendeur : la caisse ne porte ni la production ni la comptabilité');

	}

	/**
	 * La matrice : chaque rôle sous chaque voie, avec tous les scopes, pour qu'aucun droit ne manque par défaut de scope.
	 * Une case vaut le refus de l'appel, ou les droits relevés par la sonde.
	 */
	public function testMatrix(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$expected = [
			// rôle, voie => refus, ou [administration, gestion, vente, planning, comptabilité, autre structure]
			'administrateur, clé' => [FALSE, FALSE, FALSE, FALSE, FALSE, FALSE],
			'administrateur, jeton tiers' => [FALSE, TRUE, TRUE, TRUE, TRUE, FALSE],
			'administrateur, caisse' => [FALSE, TRUE, TRUE, FALSE, FALSE, FALSE],
			'salarié, clé' => 'user_not_allowed',
			'salarié, jeton tiers' => 'user_not_allowed',
			'salarié, caisse' => 'user_not_allowed',
			'vendeur, clé' => 'user_not_allowed',
			'vendeur, jeton tiers' => 'user_not_allowed',
			'vendeur, caisse' => [FALSE, FALSE, TRUE, FALSE, FALSE, FALSE],
			'non-membre, clé' => 'user_not_allowed',
			'non-membre, jeton tiers' => 'user_not_allowed',
			'non-membre, caisse' => 'user_not_allowed',
			'équipe Ouvretaferme, clé' => 'user_not_allowed',
			'équipe Ouvretaferme, jeton tiers' => 'user_not_allowed',
			'équipe Ouvretaferme, caisse' => 'user_not_allowed',
		];

		$profiles = [
			'administrateur' => self::EMAIL_ADMIN,
			'salarié' => self::EMAIL_EMPLOYEE,
			'vendeur' => self::EMAIL_SELLER,
			'non-membre' => self::EMAIL_OUTSIDER,
			'équipe Ouvretaferme' => self::EMAIL_TEAM,
		];

		$answers = [];

		foreach($profiles as $profile => $email) {

			$eUser = $this->users[$email];

			foreach([
				'clé' => new \api\AccessToken(['client' => new \api\Client(['isOfficial' => FALSE, 'isPersonal' => TRUE]), 'reference' => $this->eStructure['id'], 'user' => $eUser]),
				'jeton tiers' => $this->getThirdPartyAccessToken($eUser),
				'caisse' => $this->getDevOfficialAccessToken($eUser),
			] as $way => $eAccessToken) {

				$response = NULL;
				$rights = $this->probe($eAccessToken, response: $response);

				$answers[$profile.', '.$way] = ($rights === []) ?
					($response['body'][0]['code'] ?? 'statut '.$response['status']) :
					[$rights['canAdminister'], $rights['canManage'], $rights['isRole selling'], $rights['canPlanning'], $rights['canAccounting'], $rights['autre structure']];

			}

		}

		// Les lectures de l'API ne jugent aucun `can*` (`ModuleApi::validateGesture()` ne juge que les écritures) : seule
		// l'administration exigée d'une clé et d'un jeton tiers (`ApiData::authorized()`, main/Lime.s.php) les tient, et
		// ouvrir ces deux voies à un autre rôle lui ferait lire ce que l'écran lui cache.
		$ways = ['salarié, clé', 'salarié, jeton tiers', 'vendeur, clé', 'vendeur, jeton tiers'];

		$this->assertEquals(
			array_fill_keys($ways, 'user_not_allowed'),
			array_intersect_key($answers, array_flip($ways)),
			'une clé ou un jeton tiers ne s\'ouvre à un membre qui n\'administre pas tant que les lectures de l\'API ne jugent aucun droit : les faire juger d\'abord'
		);

		$this->assertEquals($expected, $answers, 'matrice des droits sous l\'API');

	}

	/**
	 * Un appel de la sonde sous ce jeton, et les droits relevés au moment de la création, ou un tableau vide si l'appel
	 * est refusé.
	 */
	private function probe(\api\AccessToken $eAccessToken, string $mode = 'write', ?array &$response = NULL): array {

		$this->useToken($eAccessToken);
		ApiTokenBoundProbeLib::$rights = [];

		$response = $this->callApi($mode === 'write' ? 'POST' : 'GET', self::ROUTE);

		return ApiTokenBoundProbeLib::$rights['avant'] ?? [];

	}

	/** Le jeton des appels suivants : celui de la caisse ne porte pas de structure, l'appel la nomme. */
	private function useToken(\api\AccessToken $eAccessToken): void {

		$_SERVER['HTTP_X_STRUCTURE'] = (string)$this->eStructure['id'];

		if($eAccessToken->isOfficial() === FALSE) {
			unset($_SERVER['HTTP_X_STRUCTURE']);
		}

		\api\ApiSetting::$devAccessToken = fn() => $eAccessToken;

	}

	/** La même personne à l'écran : hors de l'API, sans borne. */
	private function connectScreen(\user\User $eUser): void {

		\user\ConnectionLib::unrestrict();
		\user\ConnectionLib::setOnline($eUser, byToken: FALSE);
		\structure\MemberLib::clearCache();

	}

	private function requireDecor(): bool {
		return $this->assertDecorPresent($this->decorFailure === NULL, 'décor de F1, de G3 et du compte d\'API : '.$this->decorFailure);
	}

	private function readDecor(): void {

		$gaps = \structure\FixtureLib::check([\structure\FixtureLib::F1, \structure\FixtureLib::G3]);

		if($gaps !== []) {
			throw new \Exception(implode(' ; ', $gaps));
		}

		$emails = [self::EMAIL_ADMIN, self::EMAIL_EMPLOYEE, self::EMAIL_SELLER, self::EMAIL_TEAM, self::EMAIL_OUTSIDER];

		$cUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail('IN', $emails)
			->getCollection(index: 'email');

		foreach($emails as $email) {

			if($cUser->offsetExists($email) === FALSE) {
				throw new \Exception('le compte '.$email.' est absent');
			}

			$this->users[$email] = $cUser[$email];

		}

		if(\user\UserSetting::$apiUserId === NULL) {
			throw new \Exception('aucun compte d\'API');
		}

		if($this->readRoleSeller()->empty()) {
			throw new \Exception('F1 n\'a aucun rôle qui vend sans administrer');
		}

	}

	private function readRoleSeller(): \structure\Role {

		return \structure\Role::model()
			->select(['id'])
			->whereStructure(\structure\FixtureLib::F1)
			->whereAdmin(FALSE)
			->whereSelling(TRUE)
			->get();

	}

	/** Le jeton d'une application tierce : il porte la structure choisie au consentement, sous un client qui n'est ni officiel ni celui des clés. */
	private function getThirdPartyAccessToken(\user\User $eUser): \api\AccessToken {

		return new \api\AccessToken([
			'client' => new \api\Client(['isOfficial' => FALSE, 'isPersonal' => FALSE]),
			'reference' => $this->eStructure['id'],
			'user' => $eUser,
		]);

	}

}

/** Un abonnement pour ses colonnes, que la sonde déclare sans rien écrire. */
class ApiTokenBoundProbe extends \api\Webhook {
}

class ApiTokenBoundProbeLib {

	/** Les droits relevés, par moment de l'appel. */
	public static array $rights = [];

	/** Les droits de la personne en ligne, lus comme les écrans les lisent. */
	public static function read(\structure\Structure $eStructure): array {

		$eStructure = \structure\StructureLib::getById($eStructure['id']);
		$eUser = \user\ConnectionLib::getOnline();

		return [
			'canAdminister' => $eStructure->canAdminister(),
			'canManage' => $eStructure->canManage(),
			'canManageApi' => $eStructure->canManageApi(),
			'canPersonalData' => $eStructure->canPersonalData(),
			'isRole selling' => $eStructure->isRole('selling'),
			'canWriteSelling' => $eStructure->canWriteSelling(),
			// Comme la caisse les lit (`MarketLib::getRightsBy()`), sur la personne nommée et non sur le compte en ligne
			'canManageBy' => $eStructure->canManageBy($eUser),
			'canWriteSellingBy' => $eStructure->canWriteSellingBy($eUser),
			'canPlanning' => $eStructure->canPlanning(),
			'canObserveProduction' => $eStructure->canObserveProduction(),
			'canAccounting' => $eStructure->canAccounting(),
			'canManageAccounting' => $eStructure->canManageAccounting(),
			'autre structure' => \structure\StructureLib::getById(\structure\FixtureLib::G3)->isMember(),
			'structures en ligne' => array_values(array_map(intval(...), \structure\StructureLib::getOnline()->getIds())),
		];

	}

	public static function record(): void {

		$eStructure = \structure\Structure::getConnected();

		self::$rights['avant'] = self::read($eStructure);

		\structure\StructureLib::keepConnection(fn() => NULL);
		self::$rights['keepConnection'] = self::read($eStructure);

		\user\ConnectionLib::setOnline(\user\ConnectionLib::getOnline());
		self::$rights['setOnline'] = self::read($eStructure);

	}

	public static function create(ApiTokenBoundProbe $e): void {

		self::record();

		$e['id'] = 1;

	}

}

class ApiTokenBoundProbeApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'customers';

	public function __construct() {

		// La sonde relève les droits de la personne en ligne, elle n'en juge aucun
		$this->create(ApiTokenBoundTest::ROUTE, fn(\ApiData $data, array $properties) => NULL, validate: []);
		$this->requestGet(ApiTokenBoundTest::ROUTE, [], function(\ApiData $data) {
			ApiTokenBoundProbeLib::record();
			return [];
		});

		$this->element(ApiTokenBoundProbe::class, fn() => ['id']);

	}

	public function getNewModel(\ApiData $data): \ModuleModel {
		return new \api\WebhookModel();
	}

	public function getNewElement(\ApiData $data): \Element {
		return new ApiTokenBoundProbe();
	}

	public function getPropertiesCreate(\ApiData $data): array {
		return [];
	}

	/** La sonde n'a aucun champ à lire du corps. */
	protected function validateBodyProperties(\ApiData $data, array $properties, ?\Element $eElement = NULL, array $propertiesReadOnly = []): void {
	}

}
?>
