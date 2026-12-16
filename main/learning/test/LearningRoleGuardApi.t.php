<?php
namespace learning;

/**
 * Une route d'écriture des formations refuse ce que sa page refuse au rôle de la personne. `ModuleApi` juge
 * sur l'élément le `can*` du geste de chaque route, et chacun renvoie au rôle des formations entier :
 * `Course::canWrite()` pour une formation, ses modules, ses leçons, ses questions et ses blocs,
 * `Phase::canWrite()` et `Faq::canWrite()` pour les phases et la FAQ, qu'aucune page n'écrit.
 *
 * Aucun appel de bout en bout n'atteint ces refus aujourd'hui : `authorized()` ne sert une clé ou un jeton
 * tiers qu'à un administrateur, et le jeton de la caisse ne porte rien des formations. Le test lit donc la
 * route lui-même, comme `ApiRoute::run()` avant le callback, sous un jeton qui n'est pas une clé et que borne
 * le scope des formations. Une route à identifiant lit un élément du réseau, écrit par la clé, et une
 * création le parent que son corps nomme.
 * Dans le réseau du décor, le membre n'a aucun droit sur les formations, l'encadrant les encadre
 * (`Role::LIMITED`) sans les écrire, et le conseiller les écrit sans administrer le réseau.
 *
 * Les deux listes classent les routes d'écriture du scope `learning.course` : une route qui y entre se
 * classe ici, ou le test rougit.
 *
 * Lancement : dev/test package=learning file=LearningRoleGuardApi
 */
class LearningRoleGuardApiTest extends \dev\ApiTest {

	/** Réseau du décor commun, dans `LearningSetting::STRUCTURE_BETA` en dev */
	const STRUCTURE = \structure\FixtureLib::G3;

	/** École du décor commun, où le test sème la formation d'un autre groupe */
	const STRUCTURE_OTHER = \structure\FixtureLib::G2;

	/** Compte du décor commun sans structure, qui administre le réseau le temps du test (cf `ApiTest`) */
	const EMAIL_KEY = 'decor.sans.structure@example.org';

	const SCOPES = ['learning.course:read', 'learning.course:write'];

	/** Les routes que la page réserve au rôle des formations entier (`Course::canWrite()`). */
	const ROUTES_WRITE = [
		'POST course', 'PUT course/{id}', 'DELETE course/{id}', 'PUT course/{id}/chaptersOrder', 'PUT course/{id}/objectiveList',
		'POST chapter', 'PUT chapter/{id}', 'DELETE chapter/{id}', 'PUT chapter/{id}/lessonsOrder',
		'POST lesson', 'PUT lesson/{id}', 'DELETE lesson/{id}', 'PUT lesson/{id}/blocksOrder', 'PUT lesson/{id}/questionsOrder',
		'POST question', 'PUT question/{id}', 'DELETE question/{id}',
		'POST block', 'PUT block/{id}', 'DELETE block/{id}', 'PUT block/{id}/media', 'DELETE block/{id}/media', 'POST block/image',
	];

	/**
	 * Les routes qu'aucune page n'écrit : les phases et la FAQ ne s'écrivent que par l'API, gardées par le
	 * droit de l'élément, `Phase::canWrite()`, qui renvoie à `Course::canWrite()`, et `Faq::canWrite()`, le
	 * même rôle.
	 */
	const ROUTES_WITHOUT_PAGE = [
		'POST phase', 'PUT phase/{id}', 'DELETE phase/{id}',
		'POST faq', 'PUT faq/{id}', 'DELETE faq/{id}',
	];

	protected function getTransactionModel(): \ModuleModel {
		return Course::model();
	}

	public function tearDown(): void {

		\user\ConnectionLib::unrestrict();
		\structure\MemberLib::clearCache();

		parent::tearDown();

	}

	/**
	 * Une structure du décor absente ou sans les formations rendrait les refus verts sans avoir refusé ce
	 * qu'ils nomment. Le réseau n'a pas d'administrateur, et une clé ne s'obtient qu'au nom d'un
	 * administrateur : le compte du décor sans structure l'administre le temps du test.
	 */
	private function assertFixtures(): bool {

		$eUserKey = \user\UserLib::getByEmail(self::EMAIL_KEY);
		$eRoleAdvisor = \structure\RoleLib::getOne($this->eStructure, 'advisor');
		$eRoleSupervisor = \structure\RoleLib::getOne($this->eStructure, 'supervisor');

		if($this->assertDecorPresent(
			$this->eStructure->isNetwork() and $this->eStructure->acceptLearning() and
			$eUserKey->notEmpty() and
			$eRoleAdvisor->notEmpty() and $eRoleAdvisor['learning'] === \structure\Role::FULL and
			$eRoleSupervisor->notEmpty() and $eRoleSupervisor['learning'] === \structure\Role::LIMITED,
			'le réseau '.self::STRUCTURE.' avec les formations, son conseiller au droit entier et son encadrant au droit limité, le compte '.self::EMAIL_KEY
		) === FALSE) {
			return FALSE;
		}

		$this->join($eUserKey, 'admin');

		return TRUE;

	}

	private function createUser(string $email, string $role): \user\User {

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Formation',
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		// Hors build() : le compte n'a que les champs que l'inscription poserait, et la transaction du cas l'annule
		\user\UserLib::create($eUser);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création du compte '.$email.' refusée : '.json_encode($fw->get())));

		$eUser = \user\UserLib::getById($eUser['id']);

		$this->join($eUser, $role);

		return $eUser;

	}

	private function join(\user\User $eUser, string $role): void {

		if(\structure\MemberLib::getByUserAndStructure($eUser, $this->eStructure)->notEmpty()) {
			return;
		}

		// Les rôles d'une structure se lisent dans un cache redis, qu'un rechargement de la base depuis la
		// production ne vide pas : vidé, le cache se relit sur la base courante.
		\structure\RoleLib::deleteCache($this->eStructure);

		$fw = new \FailWatch();

		// Hors build(), comme le pose InviteLib::accept() : un membre entre par une invitation, aucun
		// formulaire ne le construit.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $this->eStructure,
			'role' => \structure\RoleLib::getOne($this->eStructure, $role),
			'status' => \structure\Member::IN
		]));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adhésion du compte '.$eUser['id'].' au réseau refusée : '.json_encode($fw->get())));

	}

	/** La description de la route `<méthode> <route>`. */
	private function getRouteInfo(string $key): array {

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());

		[$method, $route] = explode(' ', $key, 2);

		return new \ReflectionProperty(\Api::class, 'routes')->getValue()[$method][$route];

	}

	/** La personne en ligne sous un jeton que bornent le réseau et le scope des formations, comme le pose `connect()`. */
	private function connectByToken(\user\User $eUser, \structure\Structure $eStructure = new \structure\Structure()): void {

		\user\ConnectionLib::setOnline($eUser, byToken: TRUE);
		\user\ConnectionLib::restrictToken([($eStructure->empty() ? $this->eStructure : $eStructure)['id']], self::SCOPES);
		\structure\MemberLib::clearCache();

	}

	private function getData(array $routeInfo, array $query = [], \structure\Structure $eStructure = new \structure\Structure()): \ApiData {

		$data = new \ApiData($routeInfo, new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE]),
			'user' => \user\ConnectionLib::getOnline()
		]));
		$data->eStructure = $eStructure->empty() ? $this->eStructure : $eStructure;
		$data->query = $query;

		return $data;

	}

	/**
	 * Le code du refus que lève la lecture de la route, comme `ApiRoute::run()` la fait avant le callback : le
	 * `load()` de la ressource, où `ModuleApi` juge le geste d'une route à identifiant, puis le jugement d'une
	 * route sans identifiant. `NULL` quand la route arrive jusqu'à son callback.
	 */
	private function getLoadRefusal(array $routeInfo, array $query = [], \structure\Structure $eStructure = new \structure\Structure(), array $body = []): ?string {

		$data = $this->getData($routeInfo, $query, $eStructure);

		\dev\ApiTestInput::set(json_encode($body));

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
	 * Une formation, une phase, un module, une leçon, une question, un bloc et une question de FAQ du réseau,
	 * écrits par la clé, qui passe la garde, chacun rangé sous la classe de sa ressource : une route à
	 * identifiant lit son élément avant de juger le geste, et un identifiant absent rend 404 avant tout refus
	 * (« 404 avant 403 », décidé le 2026-12-09).
	 */
	private function createElements(): array {

		$eTheme = ThemeLib::getAll()->first() ?? new Theme();
		$eLevel = LevelLib::getAll()->first() ?? new Level();

		if($this->assertDecorPresent($eTheme->notEmpty() and $eLevel->notEmpty(), 'une thématique et un niveau') === FALSE) {
			return [];
		}

		$course = $this->createByApi('course', [
			'name' => 'zzTest formation des droits',
			'summary' => 'Une formation écrite par l\'API.',
			'theme' => $eTheme['id'],
			'subtheme' => NULL,
			'level' => $eLevel['id'],
		]);

		$phase = $this->createByApi('phase', [
			'course' => $course,
			'name' => 'Phase API',
			'summary' => NULL,
		]);

		$chapter = $this->createByApi('chapter', [
			'course' => $course,
			'name' => 'Module API',
			'summary' => NULL,
			'phase' => NULL,
		]);

		$lesson = $this->createByApi('lesson', [
			'chapter' => $chapter,
			'name' => 'Leçon API',
			'minutes' => 12,
			'content' => '<p>Introduction de la leçon.</p>',
			'validation' => Lesson::DECLARED,
			'quizThreshold' => NULL,
		]);

		$question = $this->createByApi('question', [
			'lesson' => $lesson,
			'statement' => 'Quand sème-t-on la carotte ?',
			'type' => Question::SINGLE,
			'explanation' => NULL,
			'choices' => [
				['label' => 'En hiver', 'correct' => FALSE],
				['label' => 'Au printemps', 'correct' => TRUE],
			],
		]);

		$block = $this->createByApi('block', [
			'lesson' => $lesson,
			'parent' => NULL,
			'type' => \block\BlockTypeLib::TEXT,
			'content' => '<p>Un texte.</p>',
		]);

		$faq = $this->createByApi('faq', [
			'question' => 'Pourquoi la surface inclut-elle les passe-pieds ?',
			'answer' => '<p>La surface d\'une série compte le passe-pied.</p>',
			'symptoms' => NULL,
			'steps' => NULL,
			'notes' => NULL,
			'demoPage' => NULL,
			'demoPath' => NULL,
			'keywords' => 'passe-pied surface',
			'screen' => Faq::SERIES,
			'verdict' => Faq::INTENDED,
			'status' => Faq::DRAFT,
			'chapter' => NULL,
			'discordUrl' => NULL,
		]);

		return [
			Course_0_1betaApi::class => $course,
			Phase_0_1betaApi::class => $phase,
			Chapter_0_1betaApi::class => $chapter,
			Lesson_0_1betaApi::class => $lesson,
			Question_0_1betaApi::class => $question,
			Block_0_1betaApi::class => $block,
			Faq_0_1betaApi::class => $faq,
		];

	}

	/** L'identifiant de ce que la clé de l'API crée dans le réseau, comme un intégrateur le crée. */
	private function createByApi(string $route, array $body): int {

		$response = $this->callApi('POST', $route, body: $body);

		$this->assertEquals(201, $response['status'], 'prémisse : POST '.$route.' crée l\'élément du cas : '.json_encode($response['body']));

		return $response['body']['id'] ?? 0;

	}

	/**
	 * Ce que lève chaque route déclarée pour la personne en ligne, `NULL` si elle arrive jusqu'à son callback. Une
	 * création nomme dans son corps le parent qu'elle lit avant de juger le geste, comme l'écran.
	 */
	private function getRouteRefusals(array $elements): array {

		$refusals = [];

		foreach([...self::ROUTES_WRITE, ...self::ROUTES_WITHOUT_PAGE] as $key) {

			$routeInfo = $this->getRouteInfo($key);

			$body = match($key) {
				'POST chapter', 'POST phase' => ['course' => $elements[Course_0_1betaApi::class]],
				'POST lesson' => ['chapter' => $elements[Chapter_0_1betaApi::class]],
				'POST question', 'POST block/image' => ['lesson' => $elements[Lesson_0_1betaApi::class]],
				'POST block' => ['lesson' => $elements[Lesson_0_1betaApi::class], 'parent' => NULL],
				default => []
			};

			$query = $routeInfo['id'] ? ['id' => $elements[$routeInfo['class']]] : [];

			try {
				$refusals[$key] = $this->getLoadRefusal($routeInfo, $query, body: $body);
			} catch(\Throwable $e) {
				$refusals[$key] = get_class($e).' : '.$e->getMessage();
			}

		}

		return $refusals;

	}

	/** `$refused` refusées, toutes les autres routes déclarées ouvertes. */
	private function getExpected(array $refused): array {

		$expected = [];

		foreach([...self::ROUTES_WRITE, ...self::ROUTES_WITHOUT_PAGE] as $key) {
			$expected[$key] = in_array($key, $refused, TRUE) ? 'user_not_allowed' : NULL;
		}

		return $expected;

	}

	/** Chaque route d'écriture du scope des formations est classée, une seule fois, et rien d'autre. */
	public function testDeclared(): void {

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());

		$inventory = [];

		foreach(new \ReflectionProperty(\Api::class, 'routes')->getValue() as $method => $routesByMethod) {

			if(in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], TRUE) === FALSE) {
				continue;
			}

			foreach($routesByMethod as $route => $routeInfo) {
				if(str_starts_with($routeInfo['scope'], 'learning.course:')) {
					$inventory[] = $method.' '.$route;
				}
			}

		}

		$declared = [...self::ROUTES_WRITE, ...self::ROUTES_WITHOUT_PAGE];

		sort($declared);
		sort($inventory);

		$this->assertEquals($inventory, $declared, 'les routes d\'écriture du scope learning.course, chacune dans ROUTES_WRITE ou ROUTES_WITHOUT_PAGE');

	}

	/**
	 * Sans le droit d'écrire, un élément existant rend le refus du droit, et un identifiant qu'aucun ne porte
	 * rend 404 avant tout refus, comme à l'écran (`ModulePage::write()`, « 404 avant 403 », décidé le
	 * 2026-12-09) : l'identifiant se cherche dans le réseau de la clé ou du jeton, et un élément d'un autre
	 * groupe reste introuvable pour tous.
	 */
	public function testAbsentIsNotFound(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$elements = $this->createElements();

		if($elements === []) {
			return;
		}

		$this->connectByToken($this->createUser('zztest.formation-api-membre@example.org', 'member'));

		foreach(['PUT course/{id}', 'DELETE chapter/{id}', 'PUT lesson/{id}', 'PUT question/{id}', 'PUT faq/{id}', 'DELETE phase/{id}', 'PUT block/{id}'] as $key) {

			$routeInfo = $this->getRouteInfo($key);
			$id = $elements[$routeInfo['class']];

			$this->assertEquals('user_not_allowed', $this->getLoadRefusal($routeInfo, ['id' => $id]), $key.', un identifiant du réseau');
			$this->assertEquals('not_found', $this->getLoadRefusal($routeInfo, ['id' => $id + 1000000]), $key.', un identifiant qu\'aucun élément ne porte');

		}

	}

	/**
	 * Une création lit le parent que nomme son corps avant de juger le geste, comme l'écran, qui pose la formation
	 * ou le module d'abord (`chapter.p.php`, `lesson.p.php`) : un parent absent du corps, d'un autre groupe ou
	 * qu'aucun élément ne porte rend les erreurs que rend la construction du corps, et rien d'autre, avant tout
	 * refus du droit ; celui d'un autre groupe, la même que l'identifiant absent.
	 */
	public function testParentBeforeRight(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Une formation et un module d'un autre groupe, que la clé du réseau ne voit pas, semés dans la transaction
		$eStructureOther = \structure\StructureLib::getById(self::STRUCTURE_OTHER);

		if($this->assertDecorPresent($eStructureOther->notEmpty() and $eStructureOther->acceptLearning(), 'le groupe '.self::STRUCTURE_OTHER.' du décor, avec les formations') === FALSE) {
			return;
		}

		[$eCourseOther, $eChapterOther] = $this->createCourseOther($eStructureOther);

		$this->connectByToken($this->createUser('zztest.formation-api-membre@example.org', 'member'));

		foreach([
			['POST chapter', ['course' => $eCourseOther['id']], ['Chapter::course.owned']],
			['POST phase', ['course' => $eCourseOther['id']], ['Phase::course.owned']],
			['POST lesson', ['chapter' => $eChapterOther['id']], ['Lesson::chapter.owned']],
			['POST chapter', [], ['Chapter::course.missing']],
			['POST chapter', ['course' => 999999999], ['Chapter::course.owned']],
			['POST phase', [], ['Phase::course.missing']],
			['POST phase', ['course' => 999999999], ['Phase::course.owned']],
			['POST lesson', [], ['Lesson::chapter.missing']],
			['POST lesson', ['chapter' => 999999999], ['Lesson::chapter.owned']],
		] as [$key, $body, $fails]) {
			$this->assertEquals($fails, $this->getLoadFails($this->getRouteInfo($key), $body), $key.' '.json_encode($body));
		}

	}

	/** Une formation et son module dans le groupe nommé, par les Lib, comme l'écran les crée. */
	private function createCourseOther(\structure\Structure $eStructureOther): array {

		$fw = new \FailWatch();

		$eCourse = CourseLib::getCreateElement($eStructureOther);
		$eCourse->build(CourseLib::getPropertiesCreate(), ['name' => 'zzTest formation d\'un autre groupe', 'type' => Course::ONLINE], new \PropertyList('create'));

		$eChapter = new Chapter(['course' => $eCourse]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('formation d\'un autre groupe refusée : '.json_encode($fw->get())));

		CourseLib::create($eCourse);

		$eChapter->build(['name'], ['name' => 'zzTest module d\'un autre groupe'], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('module d\'un autre groupe refusé : '.json_encode($fw->get())));

		ChapterLib::create($eChapter);

		return [$eCourse, $eChapter];

	}

	/** Les erreurs de construction que lève la lecture de la route, ou le code de tout autre refus. */
	private function getLoadFails(array $routeInfo, array $body): array {

		$data = $this->getData($routeInfo);

		\dev\ApiTestInput::set(json_encode($body));

		try {
			new \ReflectionMethod(\ApiRoute::class, 'loadInput')->invoke(NULL, $data, $routeInfo);
		} catch(\ResourceApiException $e) {
			return array_map(fn(array $fail) => $fail[1], $e->fw->get());
		} catch(\ApiException $e) {
			return [$e->getCode()];
		} finally {
			\dev\ApiTestInput::restore();
		}

		return [];

	}

	/**
	 * Une ferme n'écrit pas de formation : sous un jeton, elle reçoit la réponse d'une ressource qui n'existe
	 * pas, et non le refus d'un droit, sur une formation comme sur la FAQ, dont la garde s'écrit à part. La
	 * structure se juge donc avant le droit.
	 */
	public function testFarmIsNotFound(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureFarm = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(\structure\FixtureLib::F1)
			->get();

		if($this->assertDecorPresent($eStructureFarm->notEmpty() and $eStructureFarm->isCommunity() === FALSE, 'la ferme '.\structure\FixtureLib::F1.' du décor') === FALSE) {
			return;
		}

		$this->connectByToken($this->createUser('zztest.formation-api-membre@example.org', 'member'), $eStructureFarm);

		$this->assertEquals(FALSE, new Course(['community' => $eStructureFarm])->canWrite(), 'prémisse : la personne n\'écrit pas de formation dans la ferme');

		foreach(['POST course', 'PUT course/{id}', 'PUT faq/{id}', 'POST phase'] as $key) {
			$this->assertEquals('not_found', $this->getLoadRefusal($this->getRouteInfo($key), ['id' => 1], $eStructureFarm), $key);
		}

	}

	/** Le membre, sans droit sur les formations, ne passe aucune route d'écriture qu'une page garde. */
	public function testMemberIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$elements = $this->createElements();

		if($elements === []) {
			return;
		}

		$this->connectByToken($this->createUser('zztest.formation-api-membre@example.org', 'member'));

		$this->assertEquals(FALSE, new Course(['community' => $this->eStructure])->canWrite(), 'prémisse : le membre n\'écrit pas les formations');

		$this->assertEquals($this->getExpected([...self::ROUTES_WRITE, ...self::ROUTES_WITHOUT_PAGE]), $this->getRouteRefusals($elements));

	}

	/** L'encadrant encadre les dates des formations, il ne les écrit pas, et ne passe aucune route d'écriture qu'une page garde. */
	public function testSupervisorIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$elements = $this->createElements();

		if($elements === []) {
			return;
		}

		$this->connectByToken($this->createUser('zztest.formation-api-encadrant@example.org', 'supervisor'));

		$this->assertEquals(FALSE, new Course(['community' => $this->eStructure])->canWrite(), 'prémisse : l\'encadrant n\'écrit pas les formations');

		$this->assertEquals($this->getExpected([...self::ROUTES_WRITE, ...self::ROUTES_WITHOUT_PAGE]), $this->getRouteRefusals($elements));

	}

	/** Le conseiller, qui écrit les formations sans administrer le réseau, passe toutes les gardes. */
	public function testAdvisorPasses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$elements = $this->createElements();

		if($elements === []) {
			return;
		}

		$this->connectByToken($this->createUser('zztest.formation-api-conseiller@example.org', 'advisor'));

		$this->assertEquals(FALSE, $this->eStructure->canManage(), 'prémisse : le conseiller ne gère pas le réseau');
		$this->assertEquals(TRUE, new Course(['community' => $this->eStructure])->canWrite(), 'prémisse : le conseiller écrit les formations');

		$this->assertEquals($this->getExpected([]), $this->getRouteRefusals($elements));

	}

	/** L'administrateur passe toutes les gardes, sous le même jeton. */
	public function testAdministratorPasses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$elements = $this->createElements();

		if($elements === []) {
			return;
		}

		$this->connectByToken($this->getAdmin());

		$this->assertEquals(TRUE, new Course(['community' => $this->eStructure])->canWrite(), 'prémisse : l\'administrateur écrit les formations');

		$this->assertEquals($this->getExpected([]), $this->getRouteRefusals($elements));

	}

}
?>
