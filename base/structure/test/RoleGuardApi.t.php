<?php
namespace structure;

/**
 * Une écriture de l'équipe et des réglages de la structure refuse ce que sa page refuse à la personne du jeton.
 * `ModuleApi` juge sur l'élément le droit de chaque geste, après la lecture d'une route à identifiant : l'équipe, les
 * invitations, les rôles, les réglages et les productions demandent d'administrer la structure (`canAdminister()`
 * ajouté au geste), que qui gère n'a pas sous un jeton OAuth (décidé le 2026-11-30) ; l'ouverture d'une saison
 * demande de gérer (`Configuration::canWrite()`). Un identifiant absent rend 404 avant tout refus.
 *
 * `ApiTokenBound` joue de bout en bout le refus du jeton d'un administrateur sur une écriture par ressource. Le test
 * lit ici chaque route lui-même, comme `ApiRoute::run()` avant le callback, sous un jeton qui n'est pas une clé, pour
 * la personne du planning de F1, qui ne gère pas, puis pour l'administrateur, qui gère sans administrer.
 *
 * Lancement : dev/test package=structure file=RoleGuardApi
 */
class RoleGuardApiTest extends \dev\ApiTest {

	const EMAIL_PLANNING = 'decor.f1.planning@example.org';

	const RESOURCES = [
		Configuration_0_1betaApi::class, Invite_0_1betaApi::class, Member_0_1betaApi::class,
		Production_0_1betaApi::class, Role_0_1betaApi::class, System_0_1betaApi::class
	];

	/** Les écritures que la page ouvre à qui gère, toutes les autres demandant d'administrer. */
	const ROUTES_MANAGE = ['PATCH configuration/seasonFirst', 'PATCH configuration/seasonLast'];

	protected function getTransactionModel(): \ModuleModel {
		return new MemberModel();
	}

	public function tearDown(): void {

		\user\ConnectionLib::unrestrict();
		MemberLib::clearCache();

		parent::tearDown();

	}

	private function getUserPlanning(): \user\User {

		return \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_PLANNING)
			->get();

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

		ksort($routes);

		return $routes;

	}

	/** La personne en ligne sous un jeton que bornent F1 et les scopes de l'équipe, des réglages et des saisons. */
	private function connectByToken(\user\User $eUser): void {

		\user\ConnectionLib::setOnline($eUser, byToken: TRUE);
		\user\ConnectionLib::restrictToken([$this->eStructure['id']], ['general.team:read', 'general.team:write', 'general.structure:read', 'general.structure:write', 'production.crops:read', 'production.crops:write']);
		MemberLib::clearCache();

	}

	/**
	 * Le code du refus que lève la lecture de la route, comme `ApiRoute::run()` la fait avant le callback, ou `NULL`
	 * si elle la laisse passer.
	 */
	private function getRefusal(array $routeInfo, array $query = []): ?string {

		$data = new \ApiData($routeInfo, new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE])
		]));
		$data->eStructure = $this->eStructure;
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

	/**
	 * Un élément de F1 par ressource à identifiant, rangé sous la classe de la ressource : une invitation, un rôle et
	 * une production créés par la clé de l'API, et l'adhésion de la personne du planning.
	 */
	private function getElements(\user\User $eUserPlanning): array {

		$eRole = Role::model()->select(['id'])->whereStructure($this->eStructure)->whereAdmin(FALSE)->whereFqn(NULL)->whereVisibility(Role::PUBLIC)->get();

		$invite = $this->callApi('POST', 'invite', ['memberRole' => $eRole['id'], 'email' => NULL, 'limit' => NULL, 'expiresAt' => NULL]);
		$role = $this->callApi('POST', 'role', [
			'name' => 'Droits du test', 'planning' => Role::DENIED, 'selling' => FALSE, 'productionObserve' => FALSE, 'productionAnalyze' => FALSE,
			'commercialisationAnalyze' => FALSE, 'accounting' => Role::DENIED, 'accountingAnalyze' => FALSE,
		]);
		$production = $this->callApi('POST', 'production', [
			'fqn' => Production::getOptions('systemFarming')[0], 'area' => NULL, 'areaGreenhouse' => NULL, 'organic' => 'no',
			'startedAt' => NULL, 'description' => NULL, 'mechanisation' => NULL,
		]);

		$this->assertEquals([201, 201, 201], [$invite['status'], $role['status'], $production['status']], 'contrôle : la clé crée une invitation, un rôle et une production ('.json_encode([$invite['body'], $role['body'], $production['body']]).')');

		$eMember = Member::model()->select(['id'])->whereStructure($this->eStructure)->whereUser($eUserPlanning)->get();

		return [
			Invite_0_1betaApi::class => $invite['body']['id'] ?? 0,
			Role_0_1betaApi::class => $role['body']['id'] ?? 0,
			Production_0_1betaApi::class => $production['body']['id'] ?? 0,
			Member_0_1betaApi::class => $eMember['id']
		];

	}

	/**
	 * Ce que rend la lecture de chaque écriture pour la personne en ligne : une route sans identifiant une fois, une
	 * route à identifiant sur l'élément de sa ressource puis sur un identifiant qu'aucun ne porte.
	 */
	private function getWriteRefusals(array $elements): array {

		$refusals = [];

		foreach($this->getRoutes() as $key => $routeInfo) {

			if($routeInfo['id'] === FALSE) {
				$refusals[$key] = $this->getRefusal($routeInfo);
				continue;
			}

			$id = $elements[$routeInfo['class']];

			$refusals[$key] = [
				'existing' => $this->getRefusal($routeInfo, ['id' => $id]),
				'absent' => $this->getRefusal($routeInfo, ['id' => $id + 100000000])
			];

		}

		return $refusals;

	}

	/** Pour chaque écriture, `$manage` sur celles de `ROUTES_MANAGE` et `$administer` sur les autres, `not_found` sur un identifiant absent. */
	private function getExpected(array $refusals, ?string $administer, ?string $manage): array {

		$expected = [];

		foreach($refusals as $key => $refusal) {

			$value = in_array($key, self::ROUTES_MANAGE, TRUE) ? $manage : $administer;

			$expected[$key] = is_array($refusal) ? ['existing' => $value, 'absent' => 'not_found'] : $value;

		}

		return $expected;

	}

	/** La personne du planning, qui ne gère pas, n'écrit ni l'équipe, ni les réglages, ni les saisons. */
	public function testPlanningIsRefused(): void {

		$eUser = $this->getUserPlanning();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$elements = $this->getElements($eUser);

		$this->connectByToken($eUser);

		$this->assertEquals(FALSE, $this->eStructure->canManage(), 'prémisse : la personne ne gère pas F1');

		$refusals = $this->getWriteRefusals($elements);

		$this->assertEquals($this->getExpected($refusals, 'user_not_allowed', 'user_not_allowed'), $refusals);

	}

	/** Sous un jeton, l'administrateur gère et ouvre une saison, mais n'administre ni l'équipe ni les réglages. */
	public function testAdministratorTokenDoesNotAdminister(): void {

		$eUser = $this->getUserPlanning();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$elements = $this->getElements($eUser);

		$this->connectByToken($this->getAdmin());

		$this->assertEquals([TRUE, FALSE], [$this->eStructure->canManage(), $this->eStructure->canAdminister()], 'prémisse : sous un jeton, l\'administrateur gère F1 sans l\'administrer');

		$refusals = $this->getWriteRefusals($elements);

		$this->assertEquals($this->getExpected($refusals, 'user_not_allowed', NULL), $refusals);

	}

}
?>
