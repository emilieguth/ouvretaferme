<?php
namespace note;

/**
 * Une écriture des notes et des carnets refuse ce que sa page refuse à la personne du jeton. L'écran réserve chaque
 * geste sur une note ou un carnet à qui gère la structure (`Note::canWrite()`, `Notebook::canWrite()`), quels que
 * soient l'auteur de la note et ses lecteurs, et `ModuleApi` juge ce droit sur l'élément de chaque geste, après la
 * lecture d'une route à identifiant : un identifiant absent rend 404 avant tout refus.
 *
 * Aucun appel de bout en bout n'atteint ces refus aujourd'hui : `authorized()` ne sert une clé ou un jeton tiers qu'à
 * un administrateur, et le jeton de la caisse ne porte aucun scope de `general`. Le test lit donc la route lui-même,
 * comme `ApiRoute::run()` avant le callback, sous un jeton qui n'est pas une clé, sur chaque écriture du scope des
 * notes. La personne du
 * planning de F1 y porte aussi un scope de production, qui lui garde le planning et donc la lecture des notes de
 * l'équipe (`Member::isNoteReader()`) : elle lit la note de l'équipe, pas celle réservée aux administrateurs, et
 * n'écrit ni l'une ni l'autre.
 *
 * Lancement : dev/test package=note file=RoleGuardApi
 */
class RoleGuardApiTest extends \dev\ApiTest {

	const EMAIL_PLANNING = 'decor.f1.planning@example.org';

	const SCOPE = 'general.notes';

	private \Closure $enabledInitial;

	protected function getTransactionModel(): \ModuleModel {
		return new NoteModel();
	}

	public function init(): void {

		parent::init();

		$this->enabledInitial = \dashboard\DashboardSetting::$enabled;

		// La ressource se garde par `NoteLib::isOpen()`, qui suit ce drapeau, comme dans `NoteApi`
		\dashboard\DashboardSetting::$enabled = fn(\structure\Structure $eStructure): bool => TRUE;

	}

	public function setUp(): void {

		parent::setUp();

		// Avant l'ouverture des offres, que le décor ne tient pas, comme dans `NoteApi`
		$this->setClock('2026-11-12 10:00:00');

	}

	public function tearDown(): void {

		\user\ConnectionLib::unrestrict();
		\structure\MemberLib::clearCache();

		parent::tearDown();

	}

	public function finalize(): void {

		\dashboard\DashboardSetting::$enabled = $this->enabledInitial;

	}

	private function getUserPlanning(): \user\User {

		return \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_PLANNING)
			->get();

	}

	/** Les écritures du scope des notes, `<méthode> <route>` vers leur description. */
	private function getRoutes(): array {

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());

		$routes = [];

		foreach(new \ReflectionProperty(\Api::class, 'routes')->getValue() as $method => $routesByMethod) {

			if(in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], TRUE) === FALSE) {
				continue;
			}

			foreach($routesByMethod as $route => $routeInfo) {

				if(str_starts_with($routeInfo['scope'], self::SCOPE.':')) {
					$routes[$method.' '.$route] = $routeInfo;
				}

			}

		}

		return $routes;

	}

	/** La description de la route `<méthode> <route>`. */
	private function getRouteInfo(string $key): array {

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());

		[$method, $route] = explode(' ', $key, 2);

		return new \ReflectionProperty(\Api::class, 'routes')->getValue()[$method][$route];

	}

	/** La personne en ligne sous un jeton que bornent F1 et `$scopes`, comme le pose `connect()`. */
	private function connectByToken(\user\User $eUser, array $scopes): void {

		\user\ConnectionLib::setOnline($eUser, byToken: TRUE);
		\user\ConnectionLib::restrictToken([$this->eStructure['id']], $scopes);
		\structure\MemberLib::clearCache();

	}

	/**
	 * Le code du refus que lève la lecture de la route, comme `ApiRoute::run()` la fait avant le callback, ou `NULL`
	 * si elle la laisse passer : le `load()` de la ressource, où `ModuleApi` juge le geste d'une route à identifiant,
	 * puis le jugement d'une route sans identifiant.
	 */
	private function getLoadRefusal(array $routeInfo, array $query = []): ?string {

		$data = new \ApiData($routeInfo, new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE])
		]));
		$data->eStructure = $this->eStructure;
		$data->query = $query;

		try {
			new \ReflectionMethod(\ApiRoute::class, 'loadInput')->invoke(NULL, $data, $routeInfo);
		} catch(\ApiException $e) {
			return $e->getCode();
		}

		return NULL;

	}

	/**
	 * Une note de l'équipe, une note réservée aux administrateurs et un carnet, écrits par la clé, donc signés du compte
	 * de l'API et d'aucune des personnes du test.
	 *
	 * @return array{team: int, admin: int, notebook: int}
	 */
	private function createElements(): array {

		$notes = [];

		foreach(['team' => Note::TEAM, 'admin' => Note::ADMIN] as $key => $readers) {

			$create = $this->callApi('POST', 'note', body: [
				'title' => 'Chambre froide',
				'notebook' => NULL,
				'content' => '<p>Porte fermée avant 8 h</p>',
				'readers' => $readers
			]);

			$this->assertEquals(201, $create['status'], 'contrôle : la clé écrit la note '.$readers);

			$notes[$key] = $create['body']['id'];

		}

		$create = $this->callApi('POST', 'notebook', body: ['name' => 'zzTest carnet des droits']);

		$this->assertEquals(201, $create['status'], 'contrôle : la clé écrit un carnet');

		return $notes + ['notebook' => $create['body']['id']];

	}

	/**
	 * Ce que rend la lecture de chaque écriture du scope pour la personne en ligne : une création une fois, une
	 * route d'une note sur la note de l'équipe, celle des administrateurs et, avec `$withAbsent`, un identifiant
	 * qu'aucune ne porte ; une route d'un carnet sur le carnet et, de même, un identifiant absent.
	 */
	private function getWriteRefusals(array $routes, array $elements, bool $withAbsent): array {

		$refusals = [];

		foreach($routes as $key => $routeInfo) {

			if($routeInfo['id'] === FALSE) {
				$refusals[$key] = $this->getLoadRefusal($routeInfo);
				continue;
			}

			$ids = ($routeInfo['class'] === Notebook_0_1betaApi::class) ?
				['notebook' => $elements['notebook']] :
				['team' => $elements['team'], 'admin' => $elements['admin']];

			if($withAbsent) {
				$ids['absent'] = max($elements) + 1000000;
			}

			foreach($ids as $whose => $id) {
				$refusals[$key][$whose] = $this->getLoadRefusal($routeInfo, ['id' => $id]);
			}

		}

		return $refusals;

	}

	/**
	 * Chaque réponse de `$refusals` remplacée par `$value`, pour dire ce qu'on attend de chacune, et par `not_found`
	 * pour un identifiant absent, que la route lit avant de juger le geste.
	 */
	private function getExpected(array $refusals, ?string $value): array {
		return array_map(fn($refusal) => is_array($refusal) ? array_merge(array_fill_keys(array_keys($refusal), $value), array_intersect_key(['absent' => 'not_found'], $refusal)) : $value, $refusals);
	}

	/**
	 * La personne du planning lit la note de l'équipe et pas celle des administrateurs ; elle n'écrit aucune des
	 * deux, ni un carnet, et un identifiant absent rend 404 avant tout refus (« 404 avant 403 », décidé le
	 * 2026-12-09). Ses lectures restent ouvertes.
	 */
	public function testPlanningIsRefused(): void {

		$eUser = $this->getUserPlanning();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$elements = $this->createElements();
		$routes = $this->getRoutes();

		$classes = array_values(array_unique(array_column($routes, 'class')));
		sort($classes);

		$this->assertEquals([Note_0_1betaApi::class, Notebook_0_1betaApi::class], $classes, 'contrôle : les écritures du scope '.self::SCOPE.' sont celles des notes et des carnets');

		$this->connectByToken($eUser, [self::SCOPE.':read', self::SCOPE.':write', 'production.tasks:read', 'production.tasks:write']);

		$this->assertEquals(FALSE, $this->eStructure->canManage(), 'prémisse : la personne ne gère pas F1');
		$this->assertEquals([TRUE, FALSE], [NoteLib::getById($elements['team'])->canRead(), NoteLib::getById($elements['admin'])->canRead()], 'prémisse : la personne lit la note de l\'équipe, pas celle des administrateurs');

		$refusals = $this->getWriteRefusals($routes, $elements, withAbsent: TRUE);

		$this->assertEquals($this->getExpected($refusals, 'user_not_allowed'), $refusals);

		// Les lectures que l'écran lui ouvre restent ouvertes : la garde ne vaut que pour les écritures
		$this->assertEquals([NULL, NULL], [
			$this->getLoadRefusal($this->getRouteInfo('GET note/{id}'), ['id' => $elements['team']]),
			$this->getLoadRefusal($this->getRouteInfo('GET noteList'))
		], 'GET note/{id} sur la note de l\'équipe, GET noteList : ouvertes à la personne du planning');

	}

	/** Qui gère écrit toute note, celle des administrateurs comprise, qu'un autre a écrite, et tout carnet. */
	public function testAdministratorPasses(): void {

		$elements = $this->createElements();
		$routes = $this->getRoutes();

		$this->connectByToken($this->getAdmin(), [self::SCOPE.':read', self::SCOPE.':write']);

		$this->assertEquals(TRUE, $this->eStructure->canManage(), 'prémisse : l\'administrateur gère F1');

		$refusals = $this->getWriteRefusals($routes, $elements, withAbsent: FALSE);

		$this->assertEquals($this->getExpected($refusals, NULL), $refusals);

	}

}
?>
