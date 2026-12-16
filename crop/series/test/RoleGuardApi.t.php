<?php
namespace series;

/**
 * Une route d'écriture de la production refuse ce que sa page refuse au rôle de la personne. `ModuleApi` juge sur
 * l'élément le `can*` de chaque geste, ou celui que la route nomme (`validate:`, `addValidate:`) : le test vérifie que
 * ce droit est celui de la page, `Structure::canManage()` pour ce que la page réserve à qui gère la structure,
 * `Structure::canPlanning()` pour ce qu'elle ouvre au rôle de planification entier.
 *
 * Aucun appel de bout en bout n'atteint ces refus aujourd'hui : `authorized()` ne sert une clé ou un jeton tiers qu'à
 * un administrateur, et le jeton de la caisse ne porte de la production que la bibliothèque. Le test lit donc la
 * route lui-même, comme `ApiRoute::run()` avant le callback, sous un jeton qui n'est pas une clé et que bornent les scopes de la production, pour deux personnes de F1 qui ne
 * gèrent pas : celle du décor, au planning limité, et la même passée dans la transaction au rôle « Fantôme » de F1,
 * au planning entier. Une route à identifiant lit un élément de F1, et une création le parent que son corps nomme.
 *
 * Les routes du temps de travail et des commentaires d'intervention mêlent le rôle et la personne : la route juge
 * le `can*` de l'élément pour la personne du jeton, et le test les joue sur le temps
 * et le commentaire de cette personne, puis sur ceux d'un autre membre.
 *
 * Toute route d'écriture de la production est déclarée dans l'une des trois listes, qui ne valent que pour les
 * routes que le test trouve : une route neuve sans déclaration rougit, comme une déclaration sans route.
 *
 * Lancement : dev/test package=series file=RoleGuardApi
 */
class RoleGuardApiTest extends SeriesFixtureTest {

	const EMAIL_PLANNING = 'decor.f1.planning@example.org';

	/** Les routes que la page réserve à qui gère la structure (`Structure::canManage()`). */
	const ROUTES_MANAGE = [
		'POST action', 'PUT action/{id}', 'DELETE action/{id}',
		'POST actionCategory', 'PUT actionCategory/{id}', 'DELETE actionCategory/{id}',
		'POST actionMethod', 'PUT actionMethod/{id}', 'DELETE actionMethod/{id}',
		'POST tool', 'PUT tool/{id}', 'DELETE tool/{id}', 'PUT tool/{id}/vignette', 'DELETE tool/{id}/vignette',
		'POST supplier', 'PUT supplier/{id}', 'DELETE supplier/{id}',
		'POST forecast', 'PUT forecast/{id}', 'DELETE forecast/{id}',
		'POST plant', 'PUT plant/{id}', 'DELETE plant/{id}', 'PUT plant/{id}/vignette', 'DELETE plant/{id}/vignette',
		'POST plantSize', 'PUT plantSize/{id}', 'DELETE plantSize/{id}',
		'POST plantVariety', 'PUT plantVariety/{id}', 'DELETE plantVariety/{id}',
		'POST zone', 'PUT zone/{id}', 'DELETE zone/{id}',
		'POST plot', 'PUT plot/{id}', 'DELETE plot/{id}',
		'POST bed', 'PUT bed/{id}', 'DELETE bed/{id}',
		'POST sequence', 'PUT sequence/{id}', 'DELETE sequence/{id}',
		'POST sequenceCrop', 'PUT sequenceCrop/{id}', 'DELETE sequenceCrop/{id}',
		'POST sequenceFlow', 'PUT sequenceFlow/{id}', 'DELETE sequenceFlow/{id}',
		'DELETE series/{id}', 'PATCH series/{id}/bedSize', 'PATCH series/{id}/close', 'PATCH series/{id}/open', 'PATCH series/{id}/continue', 'PATCH series/{id}/finish',
	];

	/** Les routes que la page ouvre au rôle de planification entier (`Structure::canPlanning()`). */
	const ROUTES_PLANNING = [
		'POST series', 'PUT series/{id}',
		'PATCH series/{id}/addBeds', 'PATCH series/{id}/removeBeds', 'PATCH series/{id}/clearBeds',
		'POST seriesCultivation', 'PUT seriesCultivation/{id}', 'DELETE seriesCultivation/{id}',
		'POST task', 'PUT task/{id}', 'DELETE task/{id}', 'PATCH task/{id}/harvest', 'PATCH task/{id}/done', 'PATCH task/{id}/todo', 'POST task/plannedIncrement', 'POST task/plannedUsers',
		'POST reminder', 'PUT reminder/{id}', 'DELETE reminder/{id}', 'PATCH reminder/{id}/check', 'PATCH reminder/{id}/uncheck',
		'POST equipment', 'PUT equipment/{id}',
		'POST equipmentReading', 'PUT equipmentReading/{id}', 'DELETE equipmentReading/{id}',
		'POST gauge', 'PUT gauge/{id}',
		'POST maintenance', 'PUT maintenance/{id}',
		'POST maintenanceDone', 'PUT maintenanceDone/{id}', 'DELETE maintenanceDone/{id}',
		'POST rain', 'PUT rain/{id}', 'DELETE rain/{id}',
		'POST waterMeter', 'PUT waterMeter/{id}',
		'POST waterReading', 'PUT waterReading/{id}', 'DELETE waterReading/{id}',
	];

	/** Les routes dont la page juge l'élément lui-même, et le `can*` qu'elles posent. */
	const ROUTES_ELEMENT = [
		'POST seriesComment' => 'Comment::canCreate(), le planning limité',
		'PUT seriesComment/{id}' => 'Comment::canUpdate(), l\'auteur au planning limité',
		'DELETE seriesComment/{id}' => 'Comment::canDelete(), l\'auteur ou qui gère',
		'POST timesheet' => 'Timesheet::canWrite(), qui gère, ou son propre temps au planning limité',
		'POST timesheet/distribution' => 'Timesheet::canWrite(), qui gère, ou son propre temps au planning limité',
		'PUT timesheet/{id}' => 'Timesheet::canWrite(), qui gère, ou son propre temps au planning limité',
		'DELETE timesheet/{id}' => 'Timesheet::canWrite(), qui gère, ou son propre temps au planning limité',
	];

	public function tearDown(): void {

		\user\ConnectionLib::unrestrict();
		\structure\MemberLib::clearCache();

		parent::tearDown();

	}

	/** Les routes d'écriture des ressources de production, rangées dans production/ et crop/, `<méthode> <route>` vers leur description. */
	private function getRoutes(): array {

		// Une première demande charge les routes de toutes les ressources
		$this->callApi('GET', 'series/{id}', get: ['id' => $this->createSeries()['id']]);

		$routes = [];

		foreach(new \ReflectionProperty(\Api::class, 'routes')->getValue() as $method => $routesByMethod) {

			if($method === 'GET') {
				continue;
			}

			foreach($routesByMethod as $route => $routeInfo) {

				if(preg_match('#/(production|crop)/#', new \ReflectionClass($routeInfo['class'])->getFileName()) === 1) {
					$routes[$method.' '.$route] = $routeInfo;
				}

			}

		}

		return $routes;

	}

	private function getUserPlanning(): \user\User {

		return \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_PLANNING)
			->get();

	}

	/** La personne en ligne sous un jeton que bornent F1 et les scopes de la production, comme le pose `connect()`. */
	private function connectByToken(\user\User $eUser): void {

		$scopes = [];

		foreach(\structure\RoleLib::ROLE_USAGES_PRODUCTION as $usage) {
			$scopes[] = $usage.':read';
			$scopes[] = $usage.':write';
		}

		\user\ConnectionLib::setOnline($eUser, byToken: TRUE);
		\user\ConnectionLib::restrictToken([$this->eStructure['id']], $scopes);
		\structure\MemberLib::clearCache();

	}

	/**
	 * La lecture de la route, comme `ApiRoute::run()` la fait avant le callback : le `load()` de la ressource, où
	 * `ModuleApi` juge le geste d'une route à identifiant, puis le jugement d'une route sans identifiant.
	 */
	private function loadInput(\ApiData $data, array $routeInfo): void {
		new \ReflectionMethod(\ApiRoute::class, 'loadInput')->invoke(NULL, $data, $routeInfo);
	}

	/**
	 * Un élément de F1 par ressource qui a une route à identifiant dans ROUTES_MANAGE ou ROUTES_PLANNING, son identifiant rangé sous la classe de
	 * la ressource : la route lit l'élément avant de juger le geste, et un identifiant absent rend 404 avant tout
	 * refus (« 404 avant 403 », décidé le 2026-12-09). L'élément se crée par la clé de l'API quand F1 n'en a pas.
	 */
	private function getElements(Series $eSeries): array {

		$elements = [Series_0_1betaApi::class => $eSeries['id']];

		$routes = $this->getRoutes();

		foreach(array_merge(self::ROUTES_MANAGE, self::ROUTES_PLANNING) as $key) {

			$routeInfo = $routes[$key];

			if(
				$routeInfo['id'] === FALSE or
				array_key_exists($routeInfo['class'], $elements)
			) {
				continue;
			}

			$data = new \ApiData($routeInfo, new \api\AccessToken());
			$data->eStructure = $this->eStructure;

			$e = $data->api->getNewModel($data)
				->select('id')
				->sort(['id' => SORT_DESC])
				->get();

			$elements[$routeInfo['class']] = $e->notEmpty() ? $e['id'] : $this->createElement($routeInfo['class']);

		}

		return $elements;

	}

	/** L'identifiant d'un élément neuf de F1 pour la ressource `$class`. */
	private function createElement(string $class): int {

		$eSequence = new \sequence\Sequence();

		if(in_array($class, [\sequence\Sequence_0_1betaApi::class, \sequence\Crop_0_1betaApi::class, \sequence\Flow_0_1betaApi::class], TRUE)) {
			$eSequence = $this->createSequence();
		}

		return match($class) {
			Task_0_1betaApi::class => $this->createTask($this->createCultivation($this->createSeries('Série des interventions'), $this->createPlant()))['id'],
			Cultivation_0_1betaApi::class => $this->createCultivation($this->createSeries('Série des cultures'), $this->createPlant())['id'],
			\sequence\Sequence_0_1betaApi::class => $eSequence['id'],
			\sequence\Crop_0_1betaApi::class => $this->getCrops($eSequence)->first()['id'],
			\sequence\Flow_0_1betaApi::class => $this->createFlow($eSequence, $this->getCrops($eSequence)->first())['id'],
			\plant\Variety_0_1betaApi::class => $this->createVariety()['id'],
			\plant\Size_0_1betaApi::class => $this->createSize($this->getPlant())['id'],
			\plant\Forecast_0_1betaApi::class => $this->createByApi('forecast', ['season' => $this->getSeason(), 'plant' => $this->getPlant()['id'], 'unit' => 'kg', 'quantity' => 100, 'privatePrice' => 2.5, 'privatePart' => 70, 'proPrice' => 3.5, 'proPart' => 30]),
			\planning\Reminder_0_1betaApi::class => $this->createByApi('reminder', ['week' => toWeek(\Clock::date()), 'date' => NULL, 'text' => 'Rappel du décor']),
			\work\Tool_0_1betaApi::class => $this->createTool(),
			\work\Supplier_0_1betaApi::class => $this->createByApi('supplier', ['name' => 'Fournisseur du décor '.uniqid()]),
			\work\Method_0_1betaApi::class => $this->createByApi('actionMethod', ['name' => 'Méthode du décor '.uniqid(), 'action' => $this->getAction(ACTION_PLANTATION)['id']]),
			\toolbox\Equipment_0_1betaApi::class => $this->createEquipment(),
			\toolbox\EquipmentReading_0_1betaApi::class => $this->createByApi('equipmentReading', ['equipment' => $this->createEquipment(), 'date' => \Clock::date(), 'value' => 10]),
			\toolbox\Maintenance_0_1betaApi::class => $this->createByApi('maintenance', ['equipment' => $this->createEquipment(), 'name' => 'Vidange', 'everyValue' => NULL, 'everyMonths' => NULL, 'plannedValue' => NULL, 'plannedDate' => \Clock::date()]),
			\toolbox\MaintenanceDone_0_1betaApi::class => $this->createByApi('maintenanceDone', ['equipment' => $this->createEquipment(), 'maintenance' => NULL, 'name' => 'Courroie', 'date' => \Clock::date(), 'value' => NULL, 'cost' => NULL, 'comment' => NULL]),
			\toolbox\Gauge_0_1betaApi::class => $this->createGauge(),
			\toolbox\Rain_0_1betaApi::class => $this->createByApi('rain', ['gauge' => $this->createGauge(), 'date' => \Clock::date(), 'rain' => 5]),
			\toolbox\WaterMeter_0_1betaApi::class => $this->createWaterMeter(),
			\toolbox\WaterReading_0_1betaApi::class => $this->createByApi('waterReading', ['meter' => $this->createWaterMeter(), 'date' => \Clock::date(), 'value' => 10]),
		};

	}

	/** L'identifiant de ce que la clé de l'API crée sur F1, comme un intégrateur le crée. */
	private function createByApi(string $route, array $body): int {

		$response = $this->callApi('POST', $route, $body);

		$this->assertEquals(TRUE, in_array($response['status'], [200, 201], TRUE), 'prémisse : POST '.$route.' crée l\'élément du cas : '.json_encode($response['body']));

		return $response['body']['id'] ?? 0;

	}

	private function createTool(): int {
		return $this->createByApi('tool', ['name' => 'Outil du décor '.uniqid(), 'action' => NULL, 'stock' => NULL, 'comment' => NULL, 'routineName' => NULL, 'routineValue' => NULL]);
	}

	private function createEquipment(): int {
		return $this->createByApi('equipment', ['tool' => $this->createTool(), 'meter' => \toolbox\Equipment::HOURS, 'registration' => NULL]);
	}

	private function createGauge(): int {
		return $this->createByApi('gauge', ['zone' => $this->createZone()['id']]);
	}

	private function createWaterMeter(): int {
		return $this->createByApi('waterMeter', ['name' => 'Compteur du décor '.uniqid(), 'digits' => 5]);
	}

	/** Le refus que la route lève pour la personne en ligne, ou `NULL` si elle passe sa garde. */
	private function getRefusal(string $key, array $routeInfo, Series $eSeries, array $elements): ?string {

		$data = new \ApiData($routeInfo, new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE])
		]));
		$data->eStructure = $this->eStructure;

		if($routeInfo['id']) {
			$data->query = ['id' => $elements[$routeInfo['class']]];
		}

		// Une création lit le parent que nomme son corps avant de juger le geste, comme l'écran : sans lui, elle
		// refuserait le corps avant le droit
		\dev\ApiTestInput::set(json_encode(match($key) {
			'POST sequenceCrop', 'POST sequenceFlow' => ['sequence' => $elements[\sequence\Sequence_0_1betaApi::class]],
			'POST seriesCultivation' => ['series' => $eSeries['id']],
			'POST task' => ['status' => Task::TODO, 'category' => $this->getCategoryCulture()['id']],
			default => []
		}));

		try {

			$this->loadInput($data, $routeInfo);

		} catch(\ApiException $e) {

			if($e->getCode() === 'user_not_allowed') {
				return $e->getCode();
			}

		} catch(\Throwable) {
			// Tout autre refus vient après la garde : la route l'a passée
		} finally {
			\dev\ApiTestInput::restore();
		}

		return NULL;

	}

	/** Chaque route d'écriture de la production est déclarée, et chaque déclaration est une route. */
	public function testDeclared(): void {

		$found = array_keys($this->getRoutes());
		$declared = array_merge(self::ROUTES_MANAGE, self::ROUTES_PLANNING, array_keys(self::ROUTES_ELEMENT));

		$this->assertEquals([], array_values(array_diff($found, $declared)), 'routes d\'écriture de la production à déclarer dans ROUTES_MANAGE, ROUTES_PLANNING ou ROUTES_ELEMENT selon la garde de leur page');
		$this->assertEquals([], array_values(array_diff($declared, $found)), 'déclarations sans route, à retirer');

	}

	/** Au planning limité, la personne ne passe aucune route réservée à la planification ou à qui gère. */
	public function testLimitedPlanningIsRefused(): void {

		$eUser = $this->getUserPlanning();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$eSeries = $this->createSeries();
		$routes = $this->getRoutes();
		$elements = $this->getElements($eSeries);

		$this->connectByToken($eUser);

		$this->assertEquals(FALSE, $this->eStructure->canPlanning(), 'prémisse : le planning de F1 est limité');
		$this->assertEquals(FALSE, $this->eStructure->canManage(), 'prémisse : la personne ne gère pas F1');

		foreach(array_merge(self::ROUTES_MANAGE, self::ROUTES_PLANNING) as $key) {
			$this->assertEquals('user_not_allowed', $this->getRefusal($key, $routes[$key], $eSeries, $elements), $key.' : refusée au planning limité');
		}

	}

	/** Au planning entier, la personne passe les routes de la planification, et aucune de celles de qui gère. */
	public function testFullPlanningIsRefusedManage(): void {

		$eUser = $this->getUserPlanning();

		$eRoleFull = \structure\Role::model()
			->select('id')
			->whereStructure($this->eStructure)
			->whereFqn('ghost')
			->whereAdmin(FALSE)
			->wherePlanning(\structure\Role::FULL)
			->get();

		if($this->assertDecorPresent($eUser->notEmpty() and $eRoleFull->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' et le rôle « Fantôme » de F1, au planning entier') === FALSE) {
			return;
		}

		$eSeries = $this->createSeries();
		$routes = $this->getRoutes();
		$elements = $this->getElements($eSeries);

		// Sans build() : le cas ne veut que le rôle, que la page de l'équipe change après avoir vérifié qui le pose,
		// et la transaction du cas l'annule
		\structure\Member::model()
			->whereStructure($this->eStructure)
			->whereUser($eUser)
			->update(['role' => $eRoleFull]);

		$this->connectByToken($eUser);

		$this->assertEquals(TRUE, $this->eStructure->canPlanning(), 'prémisse : le rôle « Fantôme » planifie en entier');
		$this->assertEquals(FALSE, $this->eStructure->canManage(), 'prémisse : la personne ne gère pas F1');

		foreach(self::ROUTES_MANAGE as $key) {
			$this->assertEquals('user_not_allowed', $this->getRefusal($key, $routes[$key], $eSeries, $elements), $key.' : refusée à qui ne gère pas');
		}

		foreach(self::ROUTES_PLANNING as $key) {
			$this->assertEquals(NULL, $this->getRefusal($key, $routes[$key], $eSeries, $elements), $key.' : ouverte au planning entier');
		}

	}

	/** Qui gère passe toutes les gardes, sous le même jeton. */
	public function testAdministratorPasses(): void {

		$eSeries = $this->createSeries();
		$routes = $this->getRoutes();
		$elements = $this->getElements($eSeries);

		$this->connectByToken($this->getAdmin());

		$this->assertEquals(TRUE, $this->eStructure->canManage(), 'prémisse : l\'administrateur gère F1');

		foreach(array_merge(self::ROUTES_MANAGE, self::ROUTES_PLANNING) as $key) {
			$this->assertEquals(NULL, $this->getRefusal($key, $routes[$key], $eSeries, $elements), $key.' : ouverte à qui gère');
		}

	}


	/**
	 * Le code du refus que la route lève pour la personne en ligne, `NULL` si elle passe jusqu'au bout de `load()` et,
	 * pour la répartition, de son callback, dont la garde suit le contrôle du membre.
	 */
	private function getElementRefusal(array $routeInfo, array $body = [], array $query = []): ?string {

		$data = new \ApiData($routeInfo, new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE])
		]));
		$data->eStructure = $this->eStructure;
		$data->query = $query;

		\dev\ApiTestInput::set(json_encode($body));

		try {

			$this->loadInput($data, $routeInfo);

			if($routeInfo['requestRoute'] === 'timesheet/distribution') {
				($routeInfo['callback'])($data);
			}

		} catch(\ApiException $e) {
			return $e->getCode();
		} finally {
			\dev\ApiTestInput::restore();
		}

		return NULL;

	}

	/** Le temps de `$eUser` sur l'intervention, posé par le Lib comme le pose l'écran de saisie. */
	private function createTimesheetOf(Task $eTask, \user\User $eUser): Timesheet {

		$eTimesheet = new Timesheet([
			'structure' => $this->eStructure,
			'user' => $eUser,
			'series' => $eTask['series'],
			'cultivation' => $eTask['cultivation'],
			'plant' => $eTask['plant'],
			'task' => $eTask,
			'time' => 1.0,
			'date' => \Clock::date(),
			'week' => toWeek(\Clock::date()),
		]);

		TimesheetLib::create($eTimesheet);

		return $eTimesheet;

	}

	/** Le commentaire de `$eUser` sur l'intervention. */
	private function createCommentOf(Task $eTask, \user\User $eUser): Comment {

		$eComment = new Comment([
			'task' => $eTask,
			'text' => 'Commentaire du décor'
		]);

		CommentLib::create($eComment);

		// Sans build() : `createdBy` est une colonne SPECIAL(user) qu'il ne construit pas, et le cas signe le commentaire
		// de la personne qui l'aurait posé à l'écran
		Comment::model()->update($eComment, ['createdBy' => $eUser]);

		return $eComment;

	}

	/**
	 * Les gardes des routes de `ROUTES_ELEMENT` pour la personne du jeton : le résultat attendu de chaque route, sur
	 * l'élément de cette personne puis sur celui de l'autre membre, `NULL` pour une route qui passe.
	 */
	private function getElementRefusals(\user\User $eUserToken, \user\User $eUserOther): array {

		$eTask = $this->createTask();
		$routes = $this->getRoutes();

		$eTimesheetOwn = $this->createTimesheetOf($eTask, $eUserToken);
		$eTimesheetOther = $this->createTimesheetOf($eTask, $eUserOther);
		$eCommentOwn = $this->createCommentOf($eTask, $eUserToken);
		$eCommentOther = $this->createCommentOf($eTask, $eUserOther);

		$this->connectByToken($eUserToken);

		$refusals = [];

		foreach(['own' => [$eUserToken, $eTimesheetOwn, $eCommentOwn], 'other' => [$eUserOther, $eTimesheetOther, $eCommentOther]] as $whose => [$eUser, $eTimesheet, $eComment]) {

			$refusals['POST timesheet'][$whose] = $this->getElementRefusal($routes['POST timesheet'], ['task' => $eTask['id'], 'user' => $eUser['id'], 'date' => \Clock::date(), 'time' => 1]);
			$refusals['POST timesheet/distribution'][$whose] = $this->getElementRefusal($routes['POST timesheet/distribution'], ['tasks' => [$eTask['id']], 'user' => $eUser['id'], 'date' => \Clock::date(), 'time' => 1]);
			$refusals['PUT timesheet/{id}'][$whose] = $this->getElementRefusal($routes['PUT timesheet/{id}'], ['time' => 2], ['id' => $eTimesheet['id']]);
			$refusals['DELETE timesheet/{id}'][$whose] = $this->getElementRefusal($routes['DELETE timesheet/{id}'], query: ['id' => $eTimesheet['id']]);
			$refusals['PUT seriesComment/{id}'][$whose] = $this->getElementRefusal($routes['PUT seriesComment/{id}'], ['text' => 'Réécrit'], ['id' => $eComment['id']]);
			$refusals['DELETE seriesComment/{id}'][$whose] = $this->getElementRefusal($routes['DELETE seriesComment/{id}'], query: ['id' => $eComment['id']]);

		}

		$refusals['POST seriesComment'] = $this->getElementRefusal($routes['POST seriesComment'], ['task' => $eTask['id'], 'text' => 'Posé par le jeton']);

		return $refusals;

	}

	/** Au planning limité, la personne écrit son temps et retire son commentaire, jamais ceux d'un autre membre. */
	public function testElementLimitedPlanning(): void {

		$eUser = $this->getUserPlanning();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$refusals = $this->getElementRefusals($eUser, $this->getAdmin());

		$this->assertEquals(TRUE, $this->eStructure->canPlanningLimited(), 'prémisse : la personne planifie au planning limité');
		$this->assertEquals(FALSE, $this->eStructure->canManage(), 'prémisse : la personne ne gère pas F1');

		$this->assertEquals([
			'POST timesheet' => ['own' => NULL, 'other' => 'user_not_allowed'],
			'POST timesheet/distribution' => ['own' => NULL, 'other' => 'user_not_allowed'],
			'PUT timesheet/{id}' => ['own' => NULL, 'other' => 'user_not_allowed'],
			'DELETE timesheet/{id}' => ['own' => NULL, 'other' => 'user_not_allowed'],
			'PUT seriesComment/{id}' => ['own' => NULL, 'other' => 'accept_update'],
			'DELETE seriesComment/{id}' => ['own' => NULL, 'other' => 'user_not_allowed'],
			'POST seriesComment' => NULL,
		], $refusals);

	}

	/**
	 * Qui gère écrit le temps de tout membre et retire tout commentaire. Il ne réécrit pas celui d'un autre, que l'écran
	 * réserve à son auteur (`Comment::canUpdate()`).
	 */
	public function testElementAdministrator(): void {

		$eUser = $this->getUserPlanning();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$refusals = $this->getElementRefusals($this->getAdmin(), $eUser);

		$this->assertEquals(TRUE, $this->eStructure->canManage(), 'prémisse : l\'administrateur gère F1');

		$this->assertEquals([
			'POST timesheet' => ['own' => NULL, 'other' => NULL],
			'POST timesheet/distribution' => ['own' => NULL, 'other' => NULL],
			'PUT timesheet/{id}' => ['own' => NULL, 'other' => NULL],
			'DELETE timesheet/{id}' => ['own' => NULL, 'other' => NULL],
			'PUT seriesComment/{id}' => ['own' => NULL, 'other' => 'accept_update'],
			'DELETE seriesComment/{id}' => ['own' => NULL, 'other' => NULL],
			'POST seriesComment' => NULL,
		], $refusals);

	}


	/**
	 * Sans droit de planning, la personne ne commente pas une intervention (`Comment::canCreate()`), et ne réécrit ni ne
	 * retire le commentaire qu'elle y a posé avant (`canUpdate()`, `canDelete()`). Son rôle lui ouvre l'observation de
	 * la production, pour qu'elle reste membre sous les scopes du jeton : le refus tient au planning, pas à l'adhésion.
	 */
	public function testCommentWithoutPlanningIsRefused(): void {

		$eUser = $this->getUserPlanning();

		$eRoleObserve = \structure\Role::model()
			->select('id')
			->whereStructure($this->eStructure)
			->whereAdmin(FALSE)
			->wherePlanning(\structure\Role::DENIED)
			->whereProductionObserve(TRUE)
			->get();

		if($this->assertDecorPresent($eUser->notEmpty() and $eRoleObserve->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' et un rôle de F1 qui observe la production sans planifier') === FALSE) {
			return;
		}

		$eTask = $this->createTask();
		$eComment = $this->createCommentOf($eTask, $eUser);
		$routes = $this->getRoutes();

		// Sans build() : le cas ne veut que le rôle, que la page de l'équipe change après avoir vérifié qui le pose,
		// et la transaction du cas l'annule
		\structure\Member::model()
			->whereStructure($this->eStructure)
			->whereUser($eUser)
			->update(['role' => $eRoleObserve]);

		$this->connectByToken($eUser);

		$this->assertEquals(TRUE, $this->eStructure->getMember()->notEmpty(), 'prémisse : la personne reste membre de F1 sous le jeton');
		$this->assertEquals(FALSE, $this->eStructure->canPlanningLimited(), 'prémisse : la personne ne planifie pas');

		$this->assertEquals('user_not_allowed', $this->getElementRefusal($routes['POST seriesComment'], ['task' => $eTask['id'], 'text' => 'Posé sans planning']), 'POST seriesComment : refusée sans planning');
		$this->assertEquals('user_not_allowed', $this->getElementRefusal($routes['PUT seriesComment/{id}'], ['text' => 'Réécrit sans planning'], ['id' => $eComment['id']]), 'PUT seriesComment/{id} : son propre commentaire, refusée sans planning');
		$this->assertEquals('user_not_allowed', $this->getElementRefusal($routes['DELETE seriesComment/{id}'], query: ['id' => $eComment['id']]), 'DELETE seriesComment/{id} : son propre commentaire, refusée sans planning');

	}


	/**
	 * Une structure qui ne suit pas le temps de travail n'en a aucun écran (`validate('hasTime')`, `taskDetail.p.php`) :
	 * sous un jeton, même qui gère n'y retire pas un temps saisi avant (`Timesheet::acceptDelete()`). Le réglage se pose
	 * sur la configuration mémorisée que `hasTime()` lit, puis se remet, comme dans `TimesheetApi`.
	 */
	public function testDeleteTimesheetUntrackedIsRefused(): void {

		$eTimesheet = $this->createTimesheetOf($this->createTask(), $this->getAdmin());

		$eFeature = \structure\StructureLib::getById($this->eStructure['id'])->conf(\structure\Feature::class);
		$timeBefore = $eFeature['time'];

		try {

			$eFeature['time'] = FALSE;

			$untracked = $this->callAsThirdParty('DELETE', 'timesheet/{id}', get: ['id' => $eTimesheet['id']]);

		} finally {
			$eFeature['time'] = $timeBefore;
		}

		$this->assertEquals(412, $untracked['status'], 'DELETE timesheet/{id} : refusée sans suivi du temps');
		$this->assertEquals('accept_delete', $untracked['body'][0]['code'] ?? NULL);
		$this->assertEquals(TRUE, Timesheet::model()->whereId($eTimesheet['id'])->exists(), 'le temps reste en base');

		$tracked = $this->callAsThirdParty('DELETE', 'timesheet/{id}', get: ['id' => $eTimesheet['id']]);

		$this->assertEquals(200, $tracked['status'], 'DELETE timesheet/{id} : ouverte avec le suivi du temps');

	}

}
?>
