<?php
namespace main;

/**
 * Sous quel compte un appel de l'API agit (`ApiData::getUserActing()`, main/Lime.s.php) : un jeton obtenu par OAuth,
 * d'une application officielle ou tierce, connecte la personne du jeton ; une clé personnelle connecte le compte
 * d'API, même si elle porte la personne qui l'a créée. La règle vaut pour toute l'écriture, construction, Lib et
 * hook `after*` compris, sur une création, une modification et une suppression par `ModuleApi`.
 *
 * La ressource éprouvée est une sonde déclarée ici, sous l'usage des clients, que le jeton officiel ouvre : chaque
 * étape relève qui est connecté, et rien ne s'écrit en base.
 *
 * Lancement : dev/test package=main file=ApiUserActing
 */
class ApiUserActingTest extends \dev\ApiTest {

	const ROUTE = 'apiUserActingProbe';

	private ?array $devScopes = NULL;

	protected function getTransactionModel(): \ModuleModel {
		return new \user\UserModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->devScopes = \api\ApiSetting::$devScopes;
		\api\ApiSetting::$devScopes = ['commercialisation.customers:read', 'commercialisation.customers:write'];

		new ApiUserActingProbeApi();

		ApiUserActingProbeLib::$steps = [];

	}

	public function tearDown(): void {

		\api\ApiSetting::$devScopes = $this->devScopes;
		\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($this->eStructure['id']);

		unset($_SERVER['HTTP_X_STRUCTURE']);

		$routes = new \ReflectionProperty(\Api::class, 'routes');
		$value = $routes->getValue();
		unset($value['POST'][self::ROUTE], $value['PUT'][self::ROUTE.'/{id}'], $value['DELETE'][self::ROUTE.'/{id}']);
		$routes->setValue(NULL, $value);

		// `Api::element()` ne déclare que pour la première instance d'une classe : son propriétaire part avec l'élément
		$elements = new \ReflectionProperty(\Api::class, 'elements');
		$value = $elements->getValue();
		unset($value[ApiUserActingProbe::class]);
		$elements->setValue(NULL, $value);

		$elementOwners = new \ReflectionProperty(\Api::class, 'elementOwners');
		$value = $elementOwners->getValue();
		unset($value[ApiUserActingProbeApi::class]);
		$elementOwners->setValue(NULL, $value);

		\user\ConnectionLib::setOnline($this->getAdmin(), byToken: FALSE);

		parent::tearDown();

	}

	public function testPersonalKeyActsAsTheApiAccount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->assertTrue($this->getDevAccessTokenUser()->is($this->getAdmin()), 'la clé du décor porte l\'administrateur, que l\'appel ne doit pas connecter');

		$this->assertWritesActAs($this->getUserApi(), 'clé personnelle');

	}

	public function testOfficialTokenActsAsItsPerson(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eUser = $this->getAdmin();

		\api\ApiSetting::$devAccessToken = fn() => $this->getDevOfficialAccessToken($eUser);
		$_SERVER['HTTP_X_STRUCTURE'] = (string)$this->eStructure['id'];

		$this->assertWritesActAs($eUser, 'jeton officiel');

	}

	public function testThirdPartyTokenActsAsItsPerson(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eUser = $this->getAdmin();

		\api\ApiSetting::$devAccessToken = fn() => $this->getThirdPartyAccessToken($eUser);

		$this->assertWritesActAs($eUser, 'jeton tiers');

	}

	/**
	 * Un compte fermé ou suspendu garde son adhésion, que relit `authorized()` : c'est le compte qui refuse, avant
	 * toute écriture, sous un jeton tiers comme sous le jeton officiel.
	 */
	public function testTokenOfAnAccountNoLongerActiveIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eUser = $this->getAdmin();

		foreach([\user\User::CLOSED, \user\User::SUSPENDED] as $status) {

			// Sans UserLib : la fermeture du produit (`DropLib`) efface aussi l'adhésion, alors que le cas éprouvé est le
			// compte dont l'adhésion reste, que seul le statut du compte refuse. Annulé avec la transaction.
			\user\User::model()->update($eUser, ['status' => $status]);

			foreach($this->getPersonTokens($eUser) as $token => $accessToken) {

				\api\ApiSetting::$devAccessToken = $accessToken;
				ApiUserActingProbeLib::$steps = [];

				$response = $this->callApi('POST', self::ROUTE);

				$this->assertEquals([403, 'user_not_allowed'], [$response['status'], $response['body'][0]['code'] ?? NULL], $token.' d\'un compte '.$status.' : refusé, '.json_encode($response['body']));
				$this->assertEquals([], ApiUserActingProbeLib::$steps, $token.' d\'un compte '.$status.' : rien ne s\'est construit ni écrit');

			}

		}

	}

	/**
	 * Une personne de l'équipe du site qui autorise une application garde par le jeton les droits de son rôle dans la
	 * structure, jamais son rôle de plateforme (`ConnectionLib::isSuper()`, et par lui `User::isSuper()` et `MemberLib::getVisitor()`) : l'application
	 * agirait sinon en administrateur du site, au-delà de ce que la personne a autorisé. Une clé ne le porte pas
	 * davantage, même si le compte d'API figurait dans l'équipe, ni un détour par `StructureLib::keepConnection()`,
	 * qui remet le compte en ligne.
	 */
	public function testTokenOfASiteAdministratorDropsThePlatformRole(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eUser = $this->getAdmin();
		$eUserTeam = \user\User::model()->select(\user\User::getSelection())->whereEmail('decor.f1.comptable@example.org')->get();

		ApiUserActingProbeLib::$eUserTeam = $eUserTeam;

		$this->asTeamMembers([$eUser['id'], $eUserTeam['id'], \user\UserSetting::$apiUserId], function() use($eUser) {

			foreach($this->getPersonTokens($eUser) + ['clé personnelle' => fn() => $this->getDevAccessToken($this->eStructure['id'])] as $token => $accessToken) {

				\api\ApiSetting::$devAccessToken = $accessToken;

				ApiUserActingProbeLib::$platformSuper = NULL;
				ApiUserActingProbeLib::$onlineSuper = NULL;

				$response = $this->callApi('POST', self::ROUTE);

				$this->assertEquals(201, $response['status'], $token.' : '.json_encode($response['body']));
				$this->assertEquals(FALSE, ApiUserActingProbeLib::$platformSuper, $token.' : le compte en ligne n\'est pas administrateur du site sous l\'API');
				$this->assertEquals(FALSE, ApiUserActingProbeLib::$onlineSuper, $token.' : User::isSuper() du compte en ligne rend la réponse de ConnectionLib::isSuper()');
				$this->assertEquals(TRUE, ApiUserActingProbeLib::$teamSuper, $token.' : un autre compte de l\'équipe le reste : seul le compte en ligne perd le rôle sous un jeton');

			}

			\user\ConnectionLib::setOnline($eUser, byToken: FALSE);

			$this->assertTrue(\user\ConnectionLib::isSuper(), 'à l\'écran, la même personne retrouve son rôle de plateforme');

		});

	}

	/**
	 * Sous le jeton d'une personne de l'équipe, les pages d'administration du site restent fermées, celle qui
	 * connecte un administrateur sous le compte d'un autre comprise (`ConnectionLib::validateSuper()`). Aucune route de l'API ne
	 * porte sur un compte : un jeton ne modifie ni ne désactive le compte d'une personne, de l'équipe ou non.
	 */
	public function testTokenOfASiteAdministratorOpensNoAdministration(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eUser = $this->getAdmin();

		$this->asTeamMembers([$eUser['id']], function() use($eUser) {

			foreach($this->getPersonTokens($eUser) as $token => $accessToken) {

				\api\ApiSetting::$devAccessToken = $accessToken;

				ApiUserActingProbeLib::$validateSuper = NULL;

				$response = $this->callApi('POST', self::ROUTE);

				$this->assertEquals(201, $response['status'], $token.' : '.json_encode($response['body']));
				$this->assertEquals('admin is disabled', ApiUserActingProbeLib::$validateSuper, $token.' : validateSuper() ferme la page d\'administration');

			}

		});

		$routes = array_filter(
			\ApiRoute::getDeclaredRoutes(\api\ApiSetting::VERSIONS[0]),
			fn(string $route) => preg_match('/^users?(\/|List|$)/i', $route) === 1
		);

		$this->assertEquals([], array_values($routes), 'aucune route de l\'API ne lit ni n\'écrit un compte');

	}

	/** Le jeton officiel et celui d'une application tierce, au nom de la même personne. */
	private function getPersonTokens(\user\User $eUser): array {

		$_SERVER['HTTP_X_STRUCTURE'] = (string)$this->eStructure['id'];

		return [
			'jeton tiers' => fn() => $this->getThirdPartyAccessToken($eUser),
			'jeton officiel' => fn() => $this->getDevOfficialAccessToken($eUser),
		];

	}

	/** Les comptes passés font partie de l'équipe du site le temps de `$run`. */
	private function asTeamMembers(array $ids, \Closure $run): void {

		$admin = \user\UserSetting::$admin;

		\user\UserSetting::$admin = array_merge($admin, $ids);

		try {
			$run();
		} finally {
			\user\UserSetting::$admin = $admin;
		}

	}

	private function assertWritesActAs(\user\User $eUser, string $token): void {

		foreach([
			['POST', self::ROUTE, [], 201, ['build', 'create', 'afterCreate']],
			['PUT', self::ROUTE.'/{id}', ['id' => 1], 200, ['build', 'update', 'afterUpdate']],
			['DELETE', self::ROUTE.'/{id}', ['id' => 1], 200, ['delete', 'afterDelete']],
		] as [$method, $route, $get, $status, $steps]) {

			ApiUserActingProbeLib::$steps = [];

			$response = $this->callApi($method, $route, get: $get);

			$this->assertEquals($status, $response['status'], $token.', '.$method.' : '.json_encode($response['body']));
			$this->assertEquals(array_fill_keys($steps, $eUser['id']), ApiUserActingProbeLib::$steps, $token.', '.$method.' : chaque étape agit sous le compte #'.$eUser['id']);

		}

	}

	private function requireDecor(): bool {

		return $this->assertDecorPresent(
			$this->getUserApi()->notEmpty() and $this->getUserApi()->is($this->getAdmin()) === FALSE,
			'un compte d\'API posé par l\'installation, distinct de l\'administrateur du décor'
		);

	}

	/** Le jeton d'une application tierce : il porte la structure choisie au consentement, sous un client qui n'est ni officiel ni celui des clés. */
	private function getThirdPartyAccessToken(\user\User $eUser): \api\AccessToken {

		return new \api\AccessToken([
			'client' => new \api\Client(['isOfficial' => FALSE, 'isPersonal' => FALSE]),
			'reference' => $this->eStructure['id'],
			'user' => $eUser,
		]);

	}

	private function getDevAccessTokenUser(): \user\User {
		return $this->getDevAccessToken($this->eStructure['id'])['user'];
	}

	private function getUserApi(): \user\User {
		return \user\UserLib::getById(\user\UserSetting::$apiUserId);
	}

}

/** Un abonnement pour ses colonnes, servi par son propre Lib, que la sonde déclare. */
class ApiUserActingProbe extends \api\Webhook {

	#[\Override]
	public function acceptUpdate(): bool {
		return TRUE;
	}

	#[\Override]
	public function acceptDelete(): bool {
		return TRUE;
	}

}

class ApiUserActingProbeLib {

	/** Le compte connecté à chaque étape, par son nom. */
	public static array $steps = [];

	/** Ce que `ConnectionLib::isSuper()` et `User::isSuper()` rendent pour le compte connecté au moment de la création. */
	public static ?bool $platformSuper = NULL;
	public static ?bool $onlineSuper = NULL;

	/** Un autre compte de l'équipe, lu sous le jeton, et ce que `User::isSuper()` rend pour lui. */
	public static \user\User $eUserTeam;
	public static ?bool $teamSuper = NULL;

	/** Ce que `ConnectionLib::validateSuper()` rend pour le compte connecté au moment de la création : TRUE, ou la page fermée. */
	public static bool|string|null $validateSuper = NULL;

	public static function record(string $step): void {
		self::$steps[$step] = \user\ConnectionLib::getOnline()['id'];
	}

	public static function create(ApiUserActingProbe $e): void {

		self::record('create');
		// Après un détour qui remet le compte en ligne, comme `runByStructures()` : le rôle ne revient pas
		\structure\StructureLib::keepConnection(fn() => NULL);

		self::$platformSuper = \user\ConnectionLib::isSuper();
		self::$onlineSuper = \user\ConnectionLib::getOnline()->isSuper();
		self::$teamSuper = isset(self::$eUserTeam) ? self::$eUserTeam->isSuper() : NULL;

		try {
			self::$validateSuper = \user\ConnectionLib::validateSuper();
		} catch(\DisabledPage $exception) {
			self::$validateSuper = $exception->getMessage();
		}

		$e['id'] = 1;

	}

	public static function update(ApiUserActingProbe $e, array $properties): void {
		self::record('update');
	}

	public static function delete(ApiUserActingProbe $e): void {
		self::record('delete');
	}

}

class ApiUserActingProbeApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'customers';

	public function __construct() {

		$build = fn(\ApiData $data, array $properties) => ApiUserActingProbeLib::record('build');

		// La sonde relève le compte qui agit, elle ne juge aucun droit
		$this->create(ApiUserActingTest::ROUTE, $build, validate: []);
		$this->update(ApiUserActingTest::ROUTE.'/{id}', $build, validate: []);
		$this->delete(ApiUserActingTest::ROUTE.'/{id}', validate: []);

		$this->element(ApiUserActingProbe::class, fn() => ['id']);

	}

	public function afterCreate(\ApiData $data): void {
		ApiUserActingProbeLib::record('afterCreate');
	}

	public function afterUpdate(\ApiData $data, array $properties): void {
		ApiUserActingProbeLib::record('afterUpdate');
	}

	public function afterDelete(\ApiData $data): void {
		ApiUserActingProbeLib::record('afterDelete');
	}

	public function getNewModel(\ApiData $data): \ModuleModel {
		return new \api\WebhookModel();
	}

	public function getNewElement(\ApiData $data): \Element {
		return new ApiUserActingProbe();
	}

	/** Rien n'est écrit en base : l'élément se rend construit, sous l'identifiant de l'appel ou celui que la création pose. */
	public function getById(\ApiData $data): \Element {
		return new ApiUserActingProbe(['id' => (int)$data->get('id')]);
	}

	public function getPropertiesCreate(\ApiData $data): array {
		return [];
	}

	/** Une propriété au moins, sans quoi `ModuleApi::update()` refuse le PUT (`properties_empty`) ; la sonde ne la lit pas. */
	public function getPropertiesUpdate(\ApiData $data): array {
		return ['url'];
	}

	/** La sonde n'a aucun champ à lire du corps. */
	protected function validateBodyProperties(\ApiData $data, array $properties, ?\Element $eElement = NULL, array $propertiesReadOnly = []): void {
	}

}
?>
