<?php
namespace learning;

/**
 * Les deux usages de learning (`learning.course` et `learning.session`) : chacun lit ses ressources et
 * rien d'autre des formations, `learning.session` n'écrit rien, et le scope du domaine continue de
 * les ouvrir toutes.
 *
 * La clé de dev porte d'ordinaire tous les scopes personnels : `ApiSetting::$devScopes` la limite le
 * temps d'une méthode, et `tearDown()` la rend. Chaque refus est précédé d'un cas accepté sur la même
 * clé, pour qu'un 403 ne dise pas seulement que tout est refusé.
 *
 * Le réseau du décor n'a aucun administrateur, et une clé ne s'obtient qu'au nom d'un administrateur
 * (`ApiSetting::$devAccessTokenUser`) : le compte du décor sans structure l'administre dans la
 * transaction, comme dans `ScopeApi`.
 *
 * Lancement : dev/test package=learning file=LearningUsageScopeApi
 */
class LearningUsageScopeApiTest extends \dev\ApiTest {

	/** Réseau du décor commun, dans `LearningSetting::STRUCTURE_BETA` en dev */
	const STRUCTURE = \structure\FixtureLib::G3;

	/** Ferme du décor commun, qui n'a pas les formations */
	const FARM = \structure\FixtureLib::F2;

	const EMAIL_KEY = 'decor.sans.structure@example.org';

	/**
	 * Par usage, ses classes d'API et ses lectures sans argument. Seul `course` a une création, appelée
	 * au corps vide : un 400 dit que le contrôle du scope est passé, sans rien écrire.
	 */
	const USAGES = [
		'course' => [
			'classes' => [
				'learning\Course_0_1betaApi', 'learning\Phase_0_1betaApi', 'learning\Chapter_0_1betaApi',
				'learning\Lesson_0_1betaApi', 'learning\Faq_0_1betaApi', 'learning\Block_0_1betaApi',
				'learning\Question_0_1betaApi',
			],
			'reads' => ['courseList', 'faqList', 'themeList', 'levelList'],
		],
		'session' => [
			'classes' => [
				'learning\Date_0_1betaApi', 'learning\DateEnrollment_0_1betaApi',
			],
			'reads' => ['courseDateList'],
		],
	];

	protected function getTransactionModel(): \ModuleModel {
		return Course::model();
	}

	public function setUp(): void {

		parent::setUp();

		$eUserKey = \user\UserLib::getByEmail(self::EMAIL_KEY);

		if($eUserKey->notEmpty()) {
			$this->joinAdmin($this->eStructure, $eUserKey);
		}

	}

	public function tearDown(): void {

		\api\ApiSetting::$devScopes = NULL;

		parent::tearDown();

	}

	private function assertDecor(): bool {

		return $this->assertDecorPresent(
			$this->eStructure->isNetwork() and $this->eStructure->acceptLearning() and \structure\MemberLib::getAdminsByStructure($this->eStructure)->notEmpty(),
			'le réseau '.self::STRUCTURE.' avec les formations, administré par '.self::EMAIL_KEY
		);

	}

	private function assertRefused(array $response, string $case): void {

		$this->assertEquals(403, $response['status'], $case);
		$this->assertEquals('scope_not_allowed', $response['body'][0]['code'] ?? NULL, $case.' ('.json_encode($response['body']).')');

	}

	/**
	 * `learning.<usage>:read` lit chacune de ses routes, et reçoit 403 `scope_not_allowed` sur une lecture
	 * de l'autre usage.
	 */
	public function testUsageReadReadsOnlyItsUsage(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		foreach(self::USAGES as $usage => $definition) {

			\api\ApiSetting::$devScopes = ['learning.'.$usage.':read'];

			foreach($definition['reads'] as $route) {
				$response = $this->callApi('GET', $route);
				$this->assertEquals(200, $response['status'], 'learning.'.$usage.':read, '.$route.' : '.json_encode($response['body']));
			}

			foreach(self::USAGES as $usageOther => $definitionOther) {

				if($usageOther === $usage) {
					continue;
				}

				$this->assertRefused($this->callApi('GET', $definitionOther['reads'][0]), 'learning.'.$usage.':read, GET '.$definitionOther['reads'][0]);

			}

		}

	}

	/**
	 * `learning.course:write` passe le contrôle d'une création de formation ; `learning.session:read`, seul
	 * scope de son usage, y reçoit 403.
	 */
	public function testCourseWriteWritesOnlyCourse(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		\api\ApiSetting::$devScopes = ['learning.course:read', 'learning.course:write'];

		$response = $this->callApi('POST', 'course', body: []);
		$this->assertEquals(400, $response['status'], 'learning.course:write passe le contrôle de POST course : '.json_encode($response['body']));

		\api\ApiSetting::$devScopes = ['learning.session:read'];

		$this->assertRefused($this->callApi('POST', 'course', body: []), 'learning.session:read, POST course');

	}

	/**
	 * Le scope du domaine rend sur chaque lecture le même corps que le scope d'usage, et passe le contrôle
	 * de la création : une clé personnelle et un jeton émis avant les usages n'y perdent rien. Une
	 * formation, une date et une question sont créées ici, pour qu'aucune comparaison ne porte sur une
	 * liste vide.
	 */
	public function testDomainScopeStillOpensEveryUsage(): void {

		$eTheme = ThemeLib::getAll()->first() ?? new Theme();
		$eLevel = LevelLib::getAll()->first() ?? new Level();

		if($this->assertDecor() === FALSE or $this->assertDecorPresent($eTheme->notEmpty() and $eLevel->notEmpty(), 'une thématique et un niveau') === FALSE) {
			return;
		}

		\api\ApiSetting::$devScopes = ['learning:read', 'learning:write'];

		$create = $this->callApi('POST', 'course', body: [
			'name' => 'zzTest formation des usages',
			'summary' => 'Une formation écrite avec la clé du domaine.',
			'type' => Course::ONSITE,
			'theme' => $eTheme['id'],
			'subtheme' => NULL,
			'level' => $eLevel['id'],
		]);
		$this->assertEquals(201, $create['status'], 'learning:write crée une formation : '.json_encode($create['body']));

		$faq = $this->callApi('POST', 'faq', body: [
			'question' => 'zzTest question des usages ?',
			'answer' => '<p>Une réponse écrite avec la clé du domaine.</p>',
			'symptoms' => NULL,
			'steps' => NULL,
			'notes' => NULL,
			'demoPage' => NULL,
			'demoPath' => NULL,
			'keywords' => 'usages',
			'screen' => Faq::SERIES,
			'verdict' => Faq::INTENDED,
			'status' => Faq::PUBLISHED,
			'chapter' => NULL,
			'discordUrl' => NULL,
		]);
		$this->assertEquals(201, $faq['status'], 'learning:write crée une question : '.json_encode($faq['body']));

		// L'API ne programme pas de date : elle se crée par le chemin du formulaire.
		$this->createDate(CourseLib::getById($create['body']['id']));

		foreach(self::USAGES as $usage => $definition) {

			foreach($definition['reads'] as $route) {

				\api\ApiSetting::$devScopes = ['learning:read'];
				$domain = $this->callApi('GET', $route);

				\api\ApiSetting::$devScopes = ['learning.'.$usage.':read'];
				$scoped = $this->callApi('GET', $route);

				$this->assertEquals(200, $domain['status'], 'learning:read, '.$route.' : '.json_encode($domain['body']));
				$this->assertEquals(json_encode($scoped['body']), json_encode($domain['body']), 'learning:read et learning.'.$usage.':read rendent le même corps sur '.$route);

				if(in_array($route, ['courseList', 'faqList', 'courseDateList'], TRUE)) {
					$this->assertTrue(($domain['body']['count'] ?? 0) > 0, 'la liste comparée '.$route.' n\'est pas vide');
				}

			}

		}

	}

	/** Une journée dans un mois, construite par le chemin de `doCreate`, comme dans `DateApi`. */
	private function createDate(Course $eCourse): void {

		$eDate = new Date(['course' => $eCourse]);

		$fw = new \FailWatch();

		// Une séance, sous les noms que le formulaire poste (`DateSequenceUi::getRow()`).
		$eDate->build(DateLib::getPropertiesCreate(), [
			'sequences' => ['0'],
			'startAt' => ['0' => ['date' => date('Y-m-d', \Clock::shift('+30 days')), 'time' => '09:00']],
			'endAt' => ['0' => ['time' => '17:00']],
			'mode' => ['0' => $eCourse->getDefaultSequence()['mode']],
			'place' => ['0' => 'Salle des fêtes, Crest'],
			'link' => NULL,
			'seats' => '12',
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('date refusée : '.json_encode($fw->get())));

		DateLib::create($eDate);

	}

	/**
	 * Un scope d'usage se juge sur son domaine (`Structure::acceptApiScope()`) : le réseau qui a les
	 * formations les reçoit écriture fermée, la ferme qui ne les a pas les refuse, lecture comprise.
	 */
	public function testAcceptApiScopeReadsDomain(): void {

		$eFarm = \structure\StructureLib::getById(self::FARM);

		if($this->assertDecorPresent(
			$this->eStructure->acceptLearning() and $eFarm->notEmpty() and $eFarm->acceptLearning() === FALSE,
			'le réseau '.self::STRUCTURE.' avec les formations et la ferme '.self::FARM.' sans'
		) === FALSE) {
			return;
		}

		foreach(['learning.course:read', 'learning.course:write', 'learning.session:read'] as $scope) {
			$this->assertEquals(TRUE, $this->eStructure->acceptApiScope($scope, FALSE), 'réseau, '.$scope);
			$this->assertEquals(FALSE, $eFarm->acceptApiScope($scope, TRUE), 'ferme, '.$scope);
		}

	}

	/**
	 * Toute route d'une ressource de learning demande `learning.<scopeUsage de sa classe>:<mode>`, présent
	 * dans `ApiSetting::OAUTH_SCOPE_NAMES`, et aucune route de `learning.session` n'écrit. Lu sur les
	 * classes exposées et sur les routes déclarées, pour qu'une ressource ou une route ajoutée sans usage
	 * se voie.
	 */
	public function testRoutesInventory(): void {

		$classesByUsage = [];
		$withoutUsage = [];

		foreach(\dev\ApiDocLib::getExposedModules() as $module) {

			$class = $module.'_0_1betaApi';
			$properties = new \ReflectionClass($class)->getDefaultProperties();

			if($properties['scopeName'] !== 'learning') {
				continue;
			}

			if($properties['scopeUsage'] === '') {
				$withoutUsage[] = $class;
			} else {
				$classesByUsage[$properties['scopeUsage']][] = $class;
			}

		}

		$this->assertEquals([], $withoutUsage, 'ressource de learning sans usage');

		foreach(self::USAGES as $usage => $definition) {

			$classes = $definition['classes'];
			sort($classes);

			$found = $classesByUsage[$usage] ?? [];
			sort($found);

			$this->assertEquals($classes, $found, 'les ressources de learning.'.$usage);

		}

		$this->assertEquals([], array_diff(array_keys($classesByUsage), array_keys(self::USAGES)), 'usage de learning que ce test ne connaît pas');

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

		$wrong = [];
		$missing = [];
		$sessionWrites = [];
		$count = 0;

		foreach($declared as $requestMethod => $routesForMethod) {

			foreach($routesForMethod as $route => $routeInfo) {

				$properties = new \ReflectionClass($routeInfo['class'])->getDefaultProperties();

				if($properties['scopeName'] !== 'learning') {
					continue;
				}

				$count++;

				$mode = match($requestMethod) {
					'GET' => 'read',
					'POST', 'PUT', 'PATCH', 'DELETE' => 'write',
				};

				$scope = 'learning.'.$properties['scopeUsage'].':'.$mode;

				if($routeInfo['scope'] !== $scope) {
					$wrong[] = $requestMethod.' '.$route.' '.$routeInfo['scope'].', attendu '.$scope;
				}

				if(in_array($scope, \api\ApiSetting::OAUTH_SCOPE_NAMES, TRUE) === FALSE) {
					$missing[] = $requestMethod.' '.$route.' '.$scope;
				}

				if(
					$properties['scopeUsage'] === 'session' and
					$mode === 'write'
				) {
					$sessionWrites[] = $requestMethod.' '.$route;
				}

			}

		}

		$this->assertTrue($count > 0, 'l\'inventaire trouve les routes de learning');
		$this->assertEquals([], $wrong, 'route de learning dont le scope ne suit pas l\'usage de sa classe');
		$this->assertEquals([], $missing, 'route de learning dont le scope manque à ApiSetting::OAUTH_SCOPE_NAMES');
		$this->assertEquals([], $sessionWrites, 'route d\'écriture sous learning.session, usage en lecture seule : lui écrire sa phrase et son learning.session:write, ou ranger la ressource ailleurs');

	}

	private function joinAdmin(\structure\Structure $eStructure, \user\User $eUser): void {

		if(\structure\MemberLib::isAdmin($eUser, $eStructure)) {
			return;
		}

		// Les rôles d'une structure se lisent dans un cache redis, qu'un rechargement de la base
		// depuis la production ne vide pas : vidé, il se relit sur la base courante.
		\structure\RoleLib::deleteCache($eStructure);

		$fw = new \FailWatch();

		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructure,
			'role' => \structure\RoleLib::getOne($eStructure, 'admin'),
			'status' => \structure\Member::IN
		]));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adhésion de '.self::EMAIL_KEY.' au réseau '.$eStructure['id'].' refusée : '.json_encode($fw->get())));

	}

}
?>
