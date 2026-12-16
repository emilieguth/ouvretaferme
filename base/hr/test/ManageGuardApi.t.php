<?php
namespace hr;

/**
 * Les ressources de l'équipe, des présences et des contrats ne s'ouvrent dans l'API qu'à qui gère la structure, comme
 * leurs écrans (`Teammate::canRead()`, `Presence::canRead()`, `Contract::canRead()`). `ModuleApi` ne juge aucun `can*`
 * en lecture : ce refus est posé dans leur `load()`, par `ApiData::validateManage()`. Il juge en revanche l'écriture
 * des présences et de l'équipe sur l'élément (`Presence::canWrite()`, `Teammate::canWrite()`), après la lecture d'une
 * route à identifiant : un identifiant absent rend 404 avant tout refus.
 *
 * Un appel de bout en bout ne l'atteint pas : un jeton tiers ne sert qu'un administrateur, que `authorized()` relit à
 * chaque appel, et le jeton de la caisse ne porte aucun scope de `general`. Le test lit donc la route lui-même, sous
 * un jeton qui n'est pas une clé et pour la personne de F1 qui ne gère pas, celle d'un jeton délivré avant que son
 * administration lui soit retirée si `authorized()` venait à ne plus la relire.
 *
 * Lancement : dev/test package=hr file=ManageGuardApi
 */
class ManageGuardApiTest extends \dev\ApiTest {

	const EMAIL_ADMIN = 'decor.f1.admin@example.org';
	const EMAIL_EMPLOYEE = 'decor.f1.planning@example.org';

	const RESOURCES = [Teammate_0_1betaApi::class, Presence_0_1betaApi::class, Contract_0_1betaApi::class];

	protected ?string $decorFailure = NULL;
	protected \Collection $cUser;
	protected \structure\Structure $eStructureDecor;

	protected function getTransactionModel(): \ModuleModel {
		return new TeammateModel();
	}

	public function init(): void {

		parent::init();

		try {

			$this->cUser = \user\User::model()
				->select(\user\User::getSelection())
				->whereEmail('IN', [self::EMAIL_ADMIN, self::EMAIL_EMPLOYEE])
				->getCollection(index: 'email');

			$this->eStructureDecor = \structure\StructureLib::getById(\structure\FixtureLib::F1);

			if(
				$this->cUser->count() !== 2 or
				$this->eStructureDecor->empty()
			) {
				throw new \Exception('F1 et les comptes '.self::EMAIL_ADMIN.' et '.self::EMAIL_EMPLOYEE.' sont attendus : monte le décor par dev/test package=structure file=Fixture');
			}

		} catch(\Throwable $e) {
			$this->decorFailure = $e->getMessage();
		}

	}

	public function tearDown(): void {

		\user\ConnectionLib::unrestrict();
		\user\ConnectionLib::setOnline($this->getAdmin(), byToken: FALSE);
		\structure\MemberLib::clearCache();

		parent::tearDown();

	}

	public function testEmployeeIsRefused(): void {

		$this->assertEquals(NULL, $this->decorFailure, 'décor attendu');

		if($this->decorFailure !== NULL) {
			return;
		}

		$this->connect(self::EMAIL_EMPLOYEE);

		$this->assertEquals(FALSE, $this->eStructureDecor->canManage(), 'prémisse : la personne du planning ne gère pas F1');

		foreach(self::RESOURCES as $class) {
			$this->assertEquals('user_not_allowed', $this->load($class), $class.' : refusé à qui ne gère pas');
		}

		$presenceId = $this->getPresenceId();
		$writes = $this->getWriteRefusals($presenceId);

		$this->assertEquals([
			'DELETE presence/{id}' => ['existing' => 'user_not_allowed', 'absent' => 'not_found'],
			'POST presence' => 'user_not_allowed',
			'POST teammate' => 'user_not_allowed',
			'PUT presence/{id}' => ['existing' => 'user_not_allowed', 'absent' => 'not_found'],
		], $writes, 'écritures refusées à qui ne gère pas, un identifiant absent en 404');

	}

	public function testAdministratorPasses(): void {

		$this->assertEquals(NULL, $this->decorFailure, 'décor attendu');

		if($this->decorFailure !== NULL) {
			return;
		}

		$this->connect(self::EMAIL_ADMIN);

		$this->assertEquals(TRUE, $this->eStructureDecor->canManage(), 'prémisse : l\'administrateur gère F1');

		$refused = NULL;

		try {
			$this->getData(Teammate_0_1betaApi::class)->validateManage();
		} catch(\ApiException $e) {
			$refused = $e->getCode();
		}

		$this->assertEquals(NULL, $refused, 'la garde laisse passer qui gère');

		$writes = $this->getWriteRefusals($this->getPresenceId());

		$this->assertEquals([
			'DELETE presence/{id}' => ['existing' => NULL, 'absent' => 'not_found'],
			'POST presence' => NULL,
			'POST teammate' => NULL,
			'PUT presence/{id}' => ['existing' => NULL, 'absent' => 'not_found'],
		], $writes, 'écritures ouvertes à qui gère');

	}

	/** Une présence de F1, posée à l'administrateur dans la transaction du cas quand F1 n'en a aucune. */
	protected function getPresenceId(): int {

		$ePresence = Presence::model()
			->select(['id'])
			->whereStructure($this->eStructureDecor)
			->sort(['id' => SORT_DESC])
			->get();

		if($ePresence->notEmpty()) {
			return $ePresence['id'];
		}

		// Hors build() : F1 n'a aucune période, celle-ci ne chevauche donc rien, et la transaction du cas l'annule
		$ePresence = new Presence([
			'structure' => $this->eStructureDecor,
			'user' => $this->cUser[self::EMAIL_ADMIN],
			'from' => \Clock::date(),
			'to' => NULL
		]);

		PresenceLib::create($ePresence);

		return $ePresence['id'];

	}

	/**
	 * Ce que rend la lecture de chaque écriture des présences et de l'équipe pour la personne en ligne, comme
	 * `ApiRoute::run()` la fait avant le callback, sur la présence `$presenceId` et sur un identifiant absent.
	 */
	protected function getWriteRefusals(int $presenceId): array {

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());

		$refusals = [];

		foreach(new \ReflectionProperty(\Api::class, 'routes')->getValue() as $method => $routesByMethod) {

			if(in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], TRUE) === FALSE) {
				continue;
			}

			foreach($routesByMethod as $route => $routeInfo) {

				if(in_array($routeInfo['class'], [Teammate_0_1betaApi::class, Presence_0_1betaApi::class], TRUE) === FALSE) {
					continue;
				}

				if($routeInfo['id'] === FALSE) {
					$refusals[$method.' '.$route] = $this->loadInput($routeInfo);
				} else {
					$refusals[$method.' '.$route] = [
						'existing' => $this->loadInput($routeInfo, ['id' => $presenceId]),
						'absent' => $this->loadInput($routeInfo, ['id' => $presenceId + 1000000])
					];
				}

			}

		}

		ksort($refusals);

		return $refusals;

	}

	/** Le code du refus que lève la lecture de la route, ou `NULL` si elle la laisse passer. */
	protected function loadInput(array $routeInfo, array $query = []): ?string {

		$data = new \ApiData($routeInfo, new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE])
		]));
		$data->eStructure = $this->eStructureDecor;
		$data->query = $query;

		\dev\ApiTestInput::set('{}');

		try {
			new \ReflectionMethod(\ApiRoute::class, 'loadInput')->invoke(NULL, $data, $routeInfo);
		} catch(\ApiException $e) {
			return $e->getCode();
		} finally {
			\dev\ApiTestInput::restore();
		}

		return NULL;

	}

	protected function connect(string $email): void {

		\user\ConnectionLib::setOnline($this->cUser[$email], byToken: TRUE);
		\structure\MemberLib::clearCache();

	}

	protected function getData(string $class): \ApiData {

		$eAccessToken = new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE])
		]);

		$data = new \ApiData(['class' => $class], $eAccessToken);
		$data->eStructure = $this->eStructureDecor;

		return $data;

	}

	/** Le code du refus que `load()` lève sur une lecture, ou `NULL` s'il n'en lève aucun avant de lire la route. */
	protected function load(string $class): ?string {

		try {
			new $class()->load($this->getData($class), ['requestMethod' => 'GET', 'arguments' => []]);
		} catch(\ApiException $e) {
			return $e->getCode();
		} catch(\Throwable) {
			return NULL;
		}

		return NULL;

	}

}
?>
