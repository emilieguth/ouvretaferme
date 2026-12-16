<?php
namespace hr;

/**
 * Une écriture des absences et du temps de travail refuse ce que sa page refuse à la personne du jeton.
 * `ModuleApi` juge le droit de chaque geste sur l'élément : la création d'une absence, saisie validée que l'écran
 * réserve à qui gère, juge `Absence::canValidate()` ; sa modification et son retrait jugent `Absence::canUpdate()`
 * et `canDelete()` sur l'absence lue, qui ouvrent à qui gère et à sa propre demande en attente. Une journée de
 * travail juge dans sa closure `WorkingTime::canCreate()` sur la personne que le corps nomme, qui ouvre à qui gère et
 * à sa propre journée au planning limité (`ApiData::validateElement()`).
 *
 * Aucun appel de bout en bout n'atteint ces refus aujourd'hui : `authorized()` ne sert une clé ou un jeton tiers qu'à
 * un administrateur, et le jeton de la caisse ne porte aucun scope de `general`. Le test joue donc la route lui-même,
 * sa lecture comme `ApiRoute::run()` la fait puis le callback d'une création, sous un jeton qui n'est pas une clé. La personne du planning de F1 y
 * porte aussi un scope de production, sans lequel son rôle borné perd le planning (`RoleLib::restrictByScopes()`) et
 * ne lui laisse rien à écrire : le refus jugé est alors celui de la page, pas celui des scopes.
 *
 * Lancement : dev/test package=hr file=RoleGuardApi
 */
class RoleGuardApiTest extends \dev\ApiTest {

	const EMAIL_PLANNING = 'decor.f1.planning@example.org';

	/** Les ressources dont le droit lit l'élément ou la personne, jugé par `ModuleApi` ou par la closure de création. */
	const RESOURCES = [Absence_0_1betaApi::class, WorkingTime_0_1betaApi::class];

	protected function getTransactionModel(): \ModuleModel {
		return new AbsenceModel();
	}

	/**
	 * La RH allumée dans la transaction du test, comme `AbsenceApi`. Le rollback ne défait pas la mémoïsation de
	 * `conf()` : elle s'oublie à l'entrée et à la sortie.
	 */
	public function setUp(): void {

		parent::setUp();

		\structure\FeatureLib::updateFeature($this->eStructure, 'hasHr', TRUE);
		\structure\FeatureLib::forget($this->eStructure);

	}

	public function tearDown(): void {

		\user\ConnectionLib::unrestrict();
		\structure\MemberLib::clearCache();

		parent::tearDown();

		\structure\FeatureLib::forget($this->eStructure);

	}

	private function getUserPlanning(): \user\User {

		return \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_PLANNING)
			->get();

	}

	/** Une personne présente dans l'équipe, une période qui court aujourd'hui lui étant posée s'il n'en a pas depuis `Absence::PRESENCE_MONTHS` mois. */
	private function putPresent(\user\User $eUser): void {

		if(PresenceLib::isPresentBetween($this->eStructure, $eUser, Absence::getPresenceSince(), NULL)) {
			return;
		}

		// Hors build() : aucune période ne court depuis trois mois, celle-ci ne chevauche donc rien, et la transaction du cas l'annule
		PresenceLib::create(new Presence([
			'structure' => $this->eStructure,
			'user' => $eUser,
			'from' => \Clock::date(),
			'to' => NULL
		]));

	}

	/** Une absence de `$eUser`, saisie par la clé comme le gérant, puis rendue au statut `$status`. */
	private function createAbsenceOf(\user\User $eUser, string $status): int {

		$create = $this->callApi('POST', 'absence', body: [
			'user' => $eUser['id'],
			'type' => Absence::VACATION,
			'from' => '2030-07-01 09:00:00',
			'to' => '2030-07-05 18:00:00',
			'duration' => 4.5
		]);

		if($create['status'] !== 201) {
			throw new \Exception('absence de '.$eUser['id'].' refusée : '.json_encode($create['body']));
		}

		if($status !== Absence::VALIDATED) {

			// Hors build() : une demande en attente ne naît que de l'écran d'une personne au planning, que le cas
			// n'ouvre pas, et aucune liste ne construit le statut. La transaction du cas l'annule.
			AbsenceLib::update(new Absence(['id' => $create['body']['id'], 'status' => $status]), ['status']);

		}

		return $create['body']['id'];

	}

	/** Les écritures des ressources de `RESOURCES`, `<méthode> <route>` vers leur description. */
	private function getRoutes(): array {

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());

		$routes = [];

		foreach(new \ReflectionProperty(\Api::class, 'routes')->getValue() as $method => $routesByMethod) {

			if(in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], TRUE) === FALSE) {
				continue;
			}

			foreach($routesByMethod as $route => $routeInfo) {

				if(in_array($routeInfo['class'], self::RESOURCES, TRUE)) {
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
	 * Le code du refus que la route lève pour la personne en ligne, sa lecture puis le callback d'une création, les
	 * étapes refusées pour un refus de build(), ou `NULL` si l'écriture va jusqu'au bout.
	 */
	private function getRefusal(array $routeInfo, array $body = [], array $query = []): ?string {

		$data = new \ApiData($routeInfo, new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE])
		]));
		$data->eStructure = $this->eStructure;
		$data->query = $query;

		\dev\ApiTestInput::set(json_encode($body));

		try {

			// Le `load()` de la ressource, où `ModuleApi` juge le geste d'une route à identifiant, puis le jugement d'une
			// route sans identifiant
			new \ReflectionMethod(\ApiRoute::class, 'loadInput')->invoke(NULL, $data, $routeInfo);

			if($routeInfo['requestMethod'] === 'POST') {
				($routeInfo['callback'])($data);
			}

		} catch(\ResourceApiException $e) {
			// Un refus de build() ne porte pas de code : ses étapes le nomment
			return implode(' ', array_column($e->fw->get(), 1));
		} catch(\ApiException $e) {
			return $e->getCode();
		} finally {
			\dev\ApiTestInput::restore();
		}

		return NULL;

	}

	/** Le corps d'une journée de `$userId` aujourd'hui, dans la saisie de la structure, en durée ou en horaires. */
	private function getWorkingTimeBody(int $userId): array {

		$properties = WorkingTimeLib::getPropertiesCreate('api', $this->eStructure);

		return in_array('time', $properties, TRUE) ?
			['user' => $userId, 'date' => \Clock::date(), 'time' => 7.0] :
			['user' => $userId, 'date' => \Clock::date(), 'start' => '08:00', 'end' => '15:00', 'pause' => NULL];

	}

	/**
	 * Ce que chaque écriture rend sous le jeton de `$eUserToken`, sur ce qui est à lui puis sur ce qui est à
	 * `$eUserOther`, `NULL` pour une écriture qui passe.
	 */
	private function getWriteRefusals(\user\User $eUserToken, \user\User $eUserOther, array $scopes): array {

		$this->putPresent($eUserToken);
		$this->putPresent($eUserOther);

		$absences = [
			'own pending' => $this->createAbsenceOf($eUserToken, Absence::PENDING),
			'own validated' => $this->createAbsenceOf($eUserToken, Absence::VALIDATED),
			'other pending' => $this->createAbsenceOf($eUserOther, Absence::PENDING),
		];

		$routes = $this->getRoutes();

		$this->connectByToken($eUserToken, $scopes);

		$refusals = [
			'POST absence' => $this->getRefusal($routes['POST absence'], [
				'user' => $eUserToken['id'],
				'type' => Absence::VACATION,
				'from' => '2030-08-01 09:00:00',
				'to' => '2030-08-02 18:00:00',
				'duration' => 2.0
			])
		];

		foreach($absences as $whose => $id) {
			$refusals['PUT absence/{id}'][$whose] = $this->getRefusal($routes['PUT absence/{id}'], ['properties' => ['duration'], 'duration' => 4.0], ['id' => $id]);
			$refusals['DELETE absence/{id}'][$whose] = $this->getRefusal($routes['DELETE absence/{id}'], query: ['id' => $id]);
		}

		// Les lectures que l'écran lui ouvre restent ouvertes : la garde ne vaut que pour les écritures
		$refusals['GET absence/{id}'] = $this->getRefusal($this->getRouteInfo('GET absence/{id}'), query: ['id' => $absences['own pending']]);
		$refusals['GET absenceList'] = $this->getRefusal($this->getRouteInfo('GET absenceList'));
		$refusals['GET workingTimeList'] = $this->getRefusal($this->getRouteInfo('GET workingTimeList'));

		$refusals['POST workingTime'] = [
			'own' => $this->getRefusal($routes['POST workingTime'], $this->getWorkingTimeBody($eUserToken['id'])),
			'other' => $this->getRefusal($routes['POST workingTime'], $this->getWorkingTimeBody($eUserOther['id'])),
			'outsider' => $this->getRefusal($routes['POST workingTime'], $this->getWorkingTimeBody($this->getUserOutsider()['id'])),
		];

		return $refusals;

	}

	/** Ni membre, ni ancien membre : `WorkingTime::user.member` accepte aussi quiconque garde une présence dans la structure. */
	private function getUserOutsider(): \user\User {

		// Les identifiants sont lus avant la chaîne : getUsersByStructure() interroge lui-même le singleton user\User,
		// et l'appeler dans le whereId() effacerait le select() et le where().
		$users = array_merge(
			\structure\MemberLib::getUsersByStructure($this->eStructure)->getIds(),
			Presence::model()
				->select(['user'])
				->whereStructure($this->eStructure)
				->getCollection()
				->getColumnCollection('user', 'user')
				->getIds()
		);

		return \user\User::model()
			->select(['id'])
			->whereId('NOT IN', $users)
			->whereStatus(\user\User::ACTIVE)
			->get();

	}

	/** Chaque écriture des ressources gardées ici est jouée par `getWriteRefusals()`, et rien d'autre. */
	public function testDeclared(): void {

		$found = array_keys($this->getRoutes());
		sort($found);

		$this->assertEquals(['DELETE absence/{id}', 'POST absence', 'POST workingTime', 'PUT absence/{id}'], $found, 'les écritures d\'Absence et de WorkingTime, chacune jouée par getWriteRefusals()');

	}

	/**
	 * Au planning limité, la personne lit ses absences et les journées, retouche et retire sa demande en attente et
	 * saisit sa journée. Elle ne crée pas
	 * d'absence validée, ne touche ni son absence validée ni la demande d'un autre, et ne saisit pas la journée d'un
	 * autre, membre ou non.
	 */
	public function testLimitedPlanning(): void {

		$eUser = $this->getUserPlanning();

		if($this->assertDecorPresent($eUser->notEmpty() and $this->getUserOutsider()->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1 et une personne hors de F1') === FALSE) {
			return;
		}

		$refusals = $this->getWriteRefusals($eUser, $this->getAdmin(), ['general.hr:read', 'general.hr:write', 'production.tasks:read', 'production.tasks:write']);

		$this->assertEquals(TRUE, $this->eStructure->canPlanningLimited(), 'prémisse : la personne planifie au planning limité');
		$this->assertEquals(FALSE, $this->eStructure->canManage(), 'prémisse : la personne ne gère pas F1');

		$this->assertEquals([
			'POST absence' => 'user_not_allowed',
			'PUT absence/{id}' => ['own pending' => NULL, 'own validated' => 'user_not_allowed', 'other pending' => 'user_not_allowed'],
			'DELETE absence/{id}' => ['own pending' => NULL, 'own validated' => 'user_not_allowed', 'other pending' => 'user_not_allowed'],
			'GET absence/{id}' => NULL,
			'GET absenceList' => NULL,
			'GET workingTimeList' => NULL,
			'POST workingTime' => ['own' => NULL, 'other' => 'user_not_allowed', 'outsider' => 'user_not_allowed'],
		], $refusals);

	}

	/** Qui gère écrit tout, sous un jeton de la seule RH : une personne hors de l'équipe reçoit alors le refus de build(). */
	public function testAdministrator(): void {

		$eUser = $this->getUserPlanning();

		if($this->assertDecorPresent($eUser->notEmpty() and $this->getUserOutsider()->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1 et une personne hors de F1') === FALSE) {
			return;
		}

		$refusals = $this->getWriteRefusals($this->getAdmin(), $eUser, ['general.hr:read', 'general.hr:write']);

		$this->assertEquals(TRUE, $this->eStructure->canManage(), 'prémisse : l\'administrateur gère F1');

		$this->assertEquals([
			'POST absence' => NULL,
			'PUT absence/{id}' => ['own pending' => NULL, 'own validated' => NULL, 'other pending' => NULL],
			'DELETE absence/{id}' => ['own pending' => NULL, 'own validated' => NULL, 'other pending' => NULL],
			'GET absence/{id}' => NULL,
			'GET absenceList' => NULL,
			'GET workingTimeList' => NULL,
			'POST workingTime' => ['own' => NULL, 'other' => NULL, 'outsider' => 'WorkingTime::user.member'],
		], $refusals);

	}

}
?>
