<?php
namespace structure;

/**
 * Les quatre usages de general (`general.structure`, `general.team`, `general.hr` et `general.notes`) :
 * chacun lit ses ressources et rien d'autre de general, et le scope du domaine continue de les ouvrir
 * toutes. `general.webhooks`, que seule une clé personnelle porte, n'entre que dans l'inventaire.
 *
 * La clé de dev porte d'ordinaire tous les scopes personnels : `ApiSetting::$devScopes` la limite le
 * temps d'une méthode, et `tearDown()` la rend. Chaque refus est précédé d'un cas accepté sur la même
 * clé, pour qu'un 403 ne dise pas seulement que tout est refusé.
 *
 * La RH s'allume dans la transaction, sans quoi les absences et les contrats refusent la structure
 * avant que le scope ne soit jugé.
 *
 * Lancement : dev/test package=structure file=GeneralUsageScopeApi
 */
class GeneralUsageScopeApiTest extends \dev\ApiTest {

	const STRUCTURE = FixtureLib::F2;

	/**
	 * Par usage, ses classes d'API, ses lectures, et une route de création, appelée au corps vide : un
	 * 400 dit que le contrôle du scope est passé, sans rien écrire.
	 */
	const USAGES = [
		'structure' => [
			'classes' => [
				'structure\Structure_0_1betaApi', 'structure\System_0_1betaApi', 'structure\Configuration_0_1betaApi', 'structure\Production_0_1betaApi',
			],
			'reads' => ['me', 'system', 'configuration', 'productionList'],
			'create' => 'production',
		],
		'team' => [
			'classes' => [
				'structure\Member_0_1betaApi', 'structure\Role_0_1betaApi', 'structure\Invite_0_1betaApi',
				'user\User_0_1betaApi',
			],
			'reads' => ['memberList', 'roleList', 'inviteList'],
			'create' => 'role',
		],
		'hr' => [
			'classes' => [
				'hr\Teammate_0_1betaApi', 'hr\Presence_0_1betaApi', 'hr\Contract_0_1betaApi', 'hr\Absence_0_1betaApi', 'hr\WorkingTime_0_1betaApi',
			],
			'reads' => ['teammateList', 'presenceList', 'absenceList', 'contractList', 'workingTimeList'],
			'create' => 'presence',
		],
		'notes' => [
			'classes' => ['note\Note_0_1betaApi', 'note\Notebook_0_1betaApi'],
			'reads' => ['noteList', 'notebookList'],
			'create' => 'notebook',
		],
	];

	/**
	 * Les usages de general que seule une clé personnelle porte, avec leurs classes : l'inventaire les connaît, et
	 * les autres méthodes les laissent à leur test, la clé de dev n'étant pas une clé personnelle
	 * (`WebhookApiTest::testScope()`).
	 */
	const USAGES_PERSONAL = [
		'webhooks' => ['api\Webhook_0_1betaApi', 'api\WebhookDelivery_0_1betaApi'],
	];

	/**
	 * Les routes d'une ressource de general qui demandent le scope d'un autre domaine, avec ce scope et sa raison : le
	 * test rougit sur une route qu'il ne porte pas comme sur une entrée qu'il ne voit plus.
	 */
	const SCOPE_ELSEWHERE = [
		'PATCH configuration/seasonFirst' => ['production.crops:write', 'ouvrir une saison est un geste du plan de culture (décidé le 2026-11-30)'],
		'PATCH configuration/seasonLast' => ['production.crops:write', 'ouvrir une saison est un geste du plan de culture (décidé le 2026-11-30)'],
	];

	protected function getTransactionModel(): \ModuleModel {
		return new ProductionModel();
	}

	public function setUp(): void {

		parent::setUp();

		FeatureLib::updateFeature($this->eStructure, 'hasHr', TRUE);
		FeatureLib::forget($this->eStructure);

	}

	/**
	 * Le cache de ProductionLib vit dans redis, hors de la transaction : l'atelier créé par
	 * `testDomainScopeStillOpensEveryUsage()` y survivrait au retour arrière.
	 */
	public function tearDown(): void {

		\api\ApiSetting::$devScopes = NULL;

		parent::tearDown();

		FeatureLib::forget($this->eStructure);
		ProductionLib::deleteCache($this->eStructure);

	}

	private function assertRefused(array $response, string $case): void {

		$this->assertEquals(403, $response['status'], $case);
		$this->assertEquals('scope_not_allowed', $response['body'][0]['code'] ?? NULL, $case.' ('.json_encode($response['body']).')');

	}

	/**
	 * `general.<usage>:read` lit chacune de ses routes, et reçoit 403 `scope_not_allowed` sur une lecture
	 * de chacun des autres usages.
	 */
	public function testUsageReadReadsOnlyItsUsage(): void {

		foreach(self::USAGES as $usage => $definition) {

			\api\ApiSetting::$devScopes = ['general.'.$usage.':read'];

			foreach($definition['reads'] as $route) {
				$response = $this->callApi('GET', $route);
				$this->assertEquals(200, $response['status'], 'general.'.$usage.':read, '.$route.' : '.json_encode($response['body']));
			}

			foreach(self::USAGES as $usageOther => $definitionOther) {

				if($usageOther === $usage) {
					continue;
				}

				$this->assertRefused($this->callApi('GET', $definitionOther['reads'][0]), 'general.'.$usage.':read, GET '.$definitionOther['reads'][0]);

			}

		}

	}

	/**
	 * `general.<usage>:read` et `:write` passent le contrôle d'une création de l'usage, et reçoivent 403
	 * sur la création de chacun des autres.
	 */
	public function testUsageWriteWritesOnlyItsUsage(): void {

		foreach(self::USAGES as $usage => $definition) {

			\api\ApiSetting::$devScopes = ['general.'.$usage.':read', 'general.'.$usage.':write'];

			$response = $this->callApi('POST', $definition['create'], body: []);
			$this->assertEquals(400, $response['status'], 'general.'.$usage.':write passe le contrôle de POST '.$definition['create'].' : '.json_encode($response['body']));

			foreach(self::USAGES as $usageOther => $definitionOther) {

				if($usageOther === $usage) {
					continue;
				}

				$this->assertRefused($this->callApi('POST', $definitionOther['create'], body: []), 'general.'.$usage.':write, POST '.$definitionOther['create']);

			}

		}

	}

	/**
	 * Le scope du domaine rend sur chaque lecture le même corps que le scope d'usage, et passe le
	 * contrôle des créations : une clé personnelle et un jeton émis avant les usages n'y perdent rien.
	 * Une ligne par liste est exigée, pour que la comparaison ne porte pas sur des listes vides : le
	 * décor porte un membre, ses rôles, un salarié et sa présence, et l'atelier est créé ici.
	 */
	public function testDomainScopeStillOpensEveryUsage(): void {

		\api\ApiSetting::$devScopes = ['general:read', 'general:write'];

		$used = Production::model()
			->select(['fqn'])
			->whereStructure($this->eStructure)
			->getCollection()
			->getColumn('fqn');

		$fqns = array_values(array_diff(Production::getOptions('systemFarming'), $used));

		if($this->assertDecorPresent($fqns !== [], 'un type d\'atelier que la structure n\'a pas encore') === FALSE) {
			return;
		}

		$create = $this->callApi('POST', 'production', body: [
			'fqn' => $fqns[0],
			'area' => NULL,
			'areaGreenhouse' => NULL,
			'organic' => 'no',
			'startedAt' => NULL,
			'description' => NULL,
			'mechanisation' => NULL
		]);
		$this->assertEquals(201, $create['status'], 'general:write crée un atelier : '.json_encode($create['body']));

		$filled = ['productionList', 'memberList', 'roleList', 'teammateList', 'presenceList'];

		foreach(self::USAGES as $usage => $definition) {

			foreach($definition['reads'] as $route) {

				\api\ApiSetting::$devScopes = ['general:read'];
				$domain = $this->callApi('GET', $route);

				\api\ApiSetting::$devScopes = ['general.'.$usage.':read'];
				$scoped = $this->callApi('GET', $route);

				$this->assertEquals(200, $domain['status'], 'general:read, '.$route.' : '.json_encode($domain['body']));
				// Comparés sérialisés, comme le client les reçoit : `me` rend un \Set, que deux appels construisent chacun
				$this->assertEquals(json_encode($scoped['body']), json_encode($domain['body']), 'general:read et general.'.$usage.':read rendent le même corps sur '.$route);

				if(in_array($route, $filled, TRUE)) {
					$this->assertTrue(($domain['body']['count'] ?? 0) > 0, 'la liste comparée '.$route.' n\'est pas vide');
				}

			}

			\api\ApiSetting::$devScopes = ['general:read', 'general:write'];

			$response = $this->callApi('POST', $definition['create'], body: []);
			$this->assertEquals(400, $response['status'], 'general:write passe le contrôle de POST '.$definition['create'].' : '.json_encode($response['body']));

		}

	}

	/**
	 * Le lien d'une invitation ne sort qu'à qui peut inviter, `general.team:write` ou `general:write` : une
	 * invitation sans adresse s'ouvre à tout compte, et son lien ferait entrer dans l'équipe l'application
	 * qui n'a que la lecture. L'invitation éprouvée est donc celle sans adresse.
	 */
	public function testInviteLinkNeedsTeamWrite(): void {

		$eRole = RoleLib::getByStructure($this->eStructure, withAdmin: FALSE)->first();

		if($this->assertDecorPresent($eRole !== NULL, 'un rôle non administrateur à donner par l\'invitation') === FALSE) {
			return;
		}

		\api\ApiSetting::$devScopes = ['general.team:read', 'general.team:write'];

		$create = $this->callApi('POST', 'invite', body: [
			'memberRole' => $eRole['id'],
			'email' => NULL,
			'limit' => NULL,
			'expiresAt' => NULL
		]);
		$this->assertEquals(201, $create['status'], 'general.team:write crée une invitation sans adresse : '.json_encode($create['body']));
		$this->assertTrue(str_contains($create['body']['link'] ?? '', '/invitation?key='), 'la création rend le lien à qui peut inviter');

		$id = $create['body']['id'] ?? 0;

		$cases = [
			'general.team:read' => [['general.team:read'], FALSE],
			'general:read' => [['general:read'], FALSE],
			'general.team:write' => [['general.team:read', 'general.team:write'], TRUE],
			'general:write' => [['general:read', 'general:write'], TRUE],
		];

		foreach($cases as $case => [$scopes, $withLink]) {

			\api\ApiSetting::$devScopes = $scopes;

			$read = $this->callApi('GET', 'invite/{id}', get: ['id' => $id]);
			$this->assertEquals(200, $read['status'], $case.', invite/{id} : '.json_encode($read['body']));
			$this->assertEquals($withLink, ($read['body']['link'] ?? NULL) !== NULL, $case.', le lien de invite/{id}');

			$list = $this->callApi('GET', 'inviteList');
			$listed = array_values(array_filter($list['body']['list'] ?? [], fn(array $invite) => $invite['id'] === $id));
			$this->assertEquals(1, count($listed), $case.', inviteList rend l\'invitation créée');
			$this->assertEquals($withLink, ($listed[0]['link'] ?? NULL) !== NULL, $case.', le lien de inviteList');

		}

	}

	/**
	 * Toute route d'une ressource de general demande `general.<scopeUsage de sa classe>:<mode>`, et ce
	 * scope est proposé (`ApiSetting::OAUTH_SCOPE_NAMES`, ou `PERSONAL_SCOPE_NAMES` pour les webhooks). Lu
	 * sur les classes exposées et sur les routes déclarées, pour qu'une ressource ou une route ajoutée sans
	 * usage se voie.
	 */
	public function testRoutesInventory(): void {

		$classesByUsage = [];
		$withoutUsage = [];

		foreach(\dev\ApiDocLib::getExposedModules() as $module) {

			$class = $module.'_0_1betaApi';
			$properties = new \ReflectionClass($class)->getDefaultProperties();

			if($properties['scopeName'] !== 'general') {
				continue;
			}

			if($properties['scopeUsage'] === '') {
				$withoutUsage[] = $class;
			} else {
				$classesByUsage[$properties['scopeUsage']][] = $class;
			}

		}

		$this->assertEquals([], $withoutUsage, 'ressource de general sans usage');

		$classesExpected = array_merge(array_map(fn(array $definition) => $definition['classes'], self::USAGES), self::USAGES_PERSONAL);

		foreach($classesExpected as $usage => $classes) {

			sort($classes);

			$found = $classesByUsage[$usage] ?? [];
			sort($found);

			$this->assertEquals($classes, $found, 'les ressources de general.'.$usage);

		}

		$this->assertEquals([], array_diff(array_keys($classesByUsage), array_keys($classesExpected)), 'usage de general que ce test ne connaît pas');

		$property = new \ReflectionProperty(\Api::class, 'routes');
		$routes = $property->getValue();

		try {

			foreach(\dev\ApiDocLib::getExposedModules() as $module) {
				\ApiRoute::expose($module);
			}

			$declared = $property->getValue();

		} finally {
			$property->setValue(NULL, $routes);
		}

		$names = [...\api\ApiSetting::PERSONAL_SCOPE_NAMES, ...\api\ApiSetting::OAUTH_SCOPE_NAMES];

		$wrong = [];
		$missing = [];
		$elsewhere = [];
		$count = 0;

		foreach($declared as $requestMethod => $routesForMethod) {

			foreach($routesForMethod as $route => $routeInfo) {

				$properties = new \ReflectionClass($routeInfo['class'])->getDefaultProperties();

				if($properties['scopeName'] !== 'general') {
					continue;
				}

				$count++;

				if(array_key_exists($requestMethod.' '.$route, self::SCOPE_ELSEWHERE)) {

					$elsewhere[$requestMethod.' '.$route] = $routeInfo['scope'];

					if(in_array($routeInfo['scope'], $names, TRUE) === FALSE) {
						$missing[] = $requestMethod.' '.$route.' '.$routeInfo['scope'];
					}

					continue;

				}

				$mode = match($requestMethod) {
					'GET' => 'read',
					'POST', 'PUT', 'PATCH', 'DELETE' => 'write',
				};

				$scope = 'general.'.$properties['scopeUsage'].':'.$mode;

				if($routeInfo['scope'] !== $scope) {
					$wrong[] = $requestMethod.' '.$route.' '.$routeInfo['scope'].', attendu '.$scope;
				}

				if(in_array($scope, $names, TRUE) === FALSE) {
					$missing[] = $requestMethod.' '.$route.' '.$scope;
				}

			}

		}

		$this->assertTrue($count > 0, 'l\'inventaire trouve les routes de general');
		$this->assertEquals([], $wrong, 'route de general dont le scope ne suit pas l\'usage de sa classe');
		$this->assertEquals([], $missing, 'route de general dont le scope n\'est pas proposé');
		$this->assertEquals(array_map(fn(array $declaration) => $declaration[0], self::SCOPE_ELSEWHERE), $elsewhere, 'route de SCOPE_ELSEWHERE absente ou sous un autre scope que celui déclaré');

	}

}
?>
