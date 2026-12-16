<?php
namespace learning;

require_once __DIR__.'/LearningTutorialFixture.t.php';

/**
 * L'écriture des tutoriels par l'API en production (lot T0-portes) : les routes se déclarent même
 * quand les formations ne sont pas ouvertes à tous (`LearningSetting::$active` à faux), et c'est la
 * structure de la clé qui décide (`Course_0_1betaApi::validateStructure()`). Le réseau des tutoriels
 * du décor tient le rôle de celui de production, comme dans `Tutorial.t.php`, et la clé est au nom de
 * son administrateur (`ApiSetting::$devAccessTokenUser`).
 *
 * L'appel passe par `\ApiRoute::run()` (cf `\dev\ApiTest`), donc par `ApiData::authorized()` et
 * `acceptFeature(FEATURE_API)`. L'écriture y est ouverte par `Structure::acceptApiScope()`, qui
 * ouvre `learning:write` au réseau qui a les formations : en production, celui des tutoriels l'a
 * par `LearningSetting::STRUCTURE_BETA`, au second push du lot.
 *
 * Lancement : dev/test package=learning file=TutorialApi
 */
class TutorialApiTest extends \dev\ApiTest {

	/** Réseau des tutoriels du décor commun, dans `LearningSetting::STRUCTURE_BETA` en dev */
	const STRUCTURE = LearningTutorialFixtureTest::COMMUNITY_TUTORIAL;

	/** Groupe de formation du décor commun, absent de `LearningSetting::STRUCTURE_BETA` */
	const COMMUNITY_EDUCATION = \structure\FixtureLib::G2;

	private bool $activeInitial;
	private ?int $structureTutorialInitial;

	protected function getTransactionModel(): \ModuleModel {
		return Course::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->activeInitial = LearningSetting::$active;
		$this->structureTutorialInitial = LearningSetting::$structureTutorial;

	}

	public function tearDown(): void {

		LearningSetting::$active = $this->activeInitial;
		LearningSetting::$structureTutorial = $this->structureTutorialInitial;

		parent::tearDown();

	}

	/**
	 * En production simulée, les routes déclarées à vide puis rendues : le réseau des tutoriels crée
	 * une formation, le groupe absent de la liste est refusé au scope (`Structure::acceptApiScope()`).
	 */
	public function testWriteInProduction(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);
		$eTheme = ThemeLib::getAll()->first() ?? new Theme();
		$eLevel = LevelLib::getAll()->first() ?? new Level();

		if($this->assertDecorPresent(
			$eStructure->notEmpty() and $eStructure->isNetwork() and \structure\MemberLib::getAdminsByStructure($eStructure)->notEmpty() and $eTheme->notEmpty() and $eLevel->notEmpty(),
			'le réseau des tutoriels '.self::STRUCTURE.' du décor avec son administrateur, une thématique et un niveau'
		) === FALSE) {
			return;
		}

		LearningSetting::$active = FALSE;
		LearningSetting::$structureTutorial = self::STRUCTURE;

		$property = new \ReflectionProperty(\Api::class, 'routes');
		$routes = $property->getValue();

		$property->setValue(NULL, []);

		try {

			foreach(['Chapter', 'Course', 'Date', 'DateEnrollment', 'Lesson'] as $module) {
				$class = __NAMESPACE__.'\\'.$module.'_0_1betaApi';
				new $class();
			}

			$response = $this->callApi('POST', 'course', body: [
				'name' => 'zzTest tutoriel API',
				'summary' => 'Un tutoriel écrit par l\'API.',
				'theme' => $eTheme['id'],
				'subtheme' => NULL,
				'level' => $eLevel['id'],
			]);

			$this->assertEquals(201, $response['status'], 'le réseau des tutoriels crée une formation : '.json_encode($response['body']));

			$eCourse = CourseLib::getById($response['body']['id'] ?? NULL);

			$this->assertTrue($eCourse->notEmpty() and $eCourse->acceptTutorial(), 'la formation créée est un tutoriel');

			$tokenInitial = \api\ApiSetting::$devAccessToken;
			\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken(self::COMMUNITY_EDUCATION);

			try {

				foreach([['GET', 'courseList'], ['POST', 'course']] as [$method, $route]) {

					$response = $this->callApi($method, $route, body: ['name' => 'zzTest formation refusée']);

					$this->assertEquals(403, $response['status'], 'groupe absent de la liste : '.$method.' '.$route);
					$this->assertEquals('scope_not_open', $response['body'][0]['code'] ?? NULL, 'groupe absent de la liste : '.$method.' '.$route.' ('.json_encode($response['body']).')');

				}

			} finally {
				\api\ApiSetting::$devAccessToken = $tokenInitial;
			}

		} finally {
			$property->setValue(NULL, $routes);
		}

	}

	/**
	 * Le bloc écritures de la comptabilité (`training-entries`, lot G63a) s'écrit par l'API dans une
	 * leçon de tutoriel, comme à l'écran. Il n'est déclaré que par le package training de l'application
	 * comptable : sans lui, comme dans la copie publique du dépôt, le type est refusé comme tout type inconnu.
	 */
	public function testEntriesBlock(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);
		$eTheme = ThemeLib::getAll()->first() ?? new Theme();
		$eLevel = LevelLib::getAll()->first() ?? new Level();

		if($this->assertDecorPresent(
			$eStructure->notEmpty() and $eStructure->isNetwork() and \structure\MemberLib::getAdminsByStructure($eStructure)->notEmpty() and $eTheme->notEmpty() and $eLevel->notEmpty(),
			'le réseau des tutoriels '.self::STRUCTURE.' du décor avec son administrateur, une thématique et un niveau'
		) === FALSE) {
			return;
		}

		LearningSetting::$structureTutorial = self::STRUCTURE;

		// Les routes se déclarent ici, comme dans `testWriteInProduction()` : le lanceur ne les déclare pas
		$property = new \ReflectionProperty(\Api::class, 'routes');
		$routes = $property->getValue();

		try {

			foreach(['Block', 'Chapter', 'Course', 'Lesson'] as $module) {
				$class = __NAMESPACE__.'\\'.$module.'_0_1betaApi';
				new $class();
			}

			$course = $this->callApi('POST', 'course', body: [
				'name' => 'zzTest tutoriel API',
				'summary' => 'Un tutoriel écrit par l\'API.',
				'theme' => $eTheme['id'],
				'level' => $eLevel['id'],
				'subtheme' => NULL,
			])['body']['id'] ?? NULL;

			$chapter = $this->callApi('POST', 'chapter', body: ['course' => $course, 'name' => 'zzTest module API', 'summary' => NULL, 'phase' => NULL])['body']['id'] ?? NULL;

			$lesson = $this->callApi('POST', 'lesson', body: [
				'chapter' => $chapter,
				'name' => 'zzTest leçon API',
				'minutes' => 3,
				'content' => '<p>Une leçon.</p>',
				'validation' => Lesson::DECLARED,
				'quizThreshold' => NULL,
			])['body']['id'] ?? NULL;

			$this->assertTrue($lesson !== NULL, 'la leçon est créée');

			$response = $this->callApi('POST', 'block', body: [
				'lesson' => $lesson,
				'parent' => NULL,
				'type' => 'training-entries',
				'variant' => 'double',
				'title' => 'Écritures du mois',
				'settings' => ['entries' => [['date' => '2026-03-12', 'lines' => [
					['account' => '606', 'accountLabel' => 'Achats', 'debit' => '10', 'credit' => ''],
					['account' => '512', 'accountLabel' => 'Banque', 'debit' => '', 'credit' => '10'],
				]]]],
			]);

			if(\Package::exists('training') === FALSE) {
				$this->assertEquals(400, $response['status'], 'sans le package training, le type est inconnu : '.json_encode($response['body']));
				return;
			}

			$this->assertEquals(201, $response['status'], 'le bloc écritures est créé : '.json_encode($response['body']));

			$eBlock = \block\Block::model()
				->select(['type', 'variant', 'title', 'settings'])
				->whereOwner(BlockOwnerLib::LESSON)
				->whereReference($lesson)
				->whereType('training-entries')
				->get();

			$this->assertEquals(['training-entries', 'double', 'Écritures du mois', 10.0], [$eBlock['type'], $eBlock['variant'], $eBlock['title'], $eBlock['settings']['entries'][0]['debit']], 'relu en base, avec sa forme, son titre et son écriture');

		} finally {
			$property->setValue(NULL, $routes);
		}

	}

	/**
	 * Les balises déclarées pour les tutoriels (lot G63b) se jugent par l'API comme à l'écran : un bloc
	 * qui en porte une juste est créé, une fausse est refusée sous sa raison, et le contenu d'une leçon,
	 * écrit dans un bloc texte, passe par le même contrôle. Ces balises sont celles du package training :
	 * sans lui, comme dans la copie publique du dépôt, le tutoriel garde son texte tel qu'écrit.
	 */
	public function testPlaceholders(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);
		$eTheme = ThemeLib::getAll()->first() ?? new Theme();
		$eLevel = LevelLib::getAll()->first() ?? new Level();

		if($this->assertDecorPresent(
			$eStructure->notEmpty() and $eStructure->isNetwork() and \structure\MemberLib::getAdminsByStructure($eStructure)->notEmpty() and $eTheme->notEmpty() and $eLevel->notEmpty(),
			'le réseau des tutoriels '.self::STRUCTURE.' du décor avec son administrateur, une thématique et un niveau'
		) === FALSE) {
			return;
		}

		if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
			$this->assertEquals([], PlaceholderLib::getDeclarations(), 'sans l\'application comptable, aucune balise n\'est déclarée');
			return;
		}

		LearningSetting::$structureTutorial = self::STRUCTURE;

		// Les routes se déclarent ici, comme dans `testWriteInProduction()` : le lanceur ne les déclare pas
		$property = new \ReflectionProperty(\Api::class, 'routes');
		$routes = $property->getValue();

		try {

			foreach(['Block', 'Chapter', 'Course', 'Lesson'] as $module) {
				$class = __NAMESPACE__.'\\'.$module.'_0_1betaApi';
				new $class();
			}

			$course = $this->callApi('POST', 'course', body: [
				'name' => 'zzTest tutoriel API',
				'summary' => 'Un tutoriel écrit par l\'API.',
				'theme' => $eTheme['id'],
				'level' => $eLevel['id'],
				'subtheme' => NULL,
			])['body']['id'] ?? NULL;

			$chapter = $this->callApi('POST', 'chapter', body: ['course' => $course, 'name' => 'zzTest module API', 'summary' => NULL, 'phase' => NULL])['body']['id'] ?? NULL;

			$lesson = $this->callApi('POST', 'lesson', body: [
				'chapter' => $chapter,
				'name' => 'zzTest leçon API',
				'minutes' => 3,
				'content' => '<p>Une leçon.</p>',
				'validation' => Lesson::DECLARED,
				'quizThreshold' => NULL,
			])['body']['id'] ?? NULL;

			$this->assertTrue($lesson !== NULL, 'la leçon est créée');

			$put = $this->callApi('PUT', 'lesson/{id}', body: [
				'properties' => ['content'],
				'content' => '<p>Voir {{inconnu}}.</p>',
			], get: ['id' => $lesson]);

			if(\Package::exists('training') === FALSE) {
				$this->assertEquals(200, $put['status'], 'sans le package training, le tutoriel garde son texte : '.json_encode($put['body']));
				return;
			}

			$this->assertEquals([400, 'Placeholder::unknown'], [$put['status'], $put['body'][0]['code'] ?? NULL], 'le contenu d\'une leçon, tant qu\'il tient dans un seul bloc texte, est jugé comme un bloc : '.json_encode($put['body']));

			$block = fn(string $content) => $this->callApi('POST', 'block', body: [
				'lesson' => $lesson,
				'parent' => NULL,
				'type' => \block\BlockTypeLib::TEXT,
				'variant' => NULL,
				'title' => NULL,
				'content' => $content,
			]);

			$wrong = $block('<p>Ouvrez {{lien:inconnu|le livre-journal}}.</p>');

			$this->assertEquals([400, 'Placeholder::link'], [$wrong['status'], $wrong['body'][0]['code'] ?? NULL], 'une balise fausse est refusée sous sa raison : '.json_encode($wrong['body']));

			$right = $block('<p>Ouvrez {{lien:journal|le livre-journal}}.</p>');

			$this->assertEquals(201, $right['status'], 'une balise juste s\'écrit : '.json_encode($right['body']));

		} finally {
			$property->setValue(NULL, $routes);
		}

	}

	/**
	 * La fonctionnalité d'une leçon (lot G62) s'écrit par un PUT qui ne nomme qu'elle, et un PUT complet
	 * la porte, `null` compris. Les fonctionnalités sont celles de `base/structure/test/FeatureFixture.php`,
	 * inscrites seules à l'événement le temps du cas.
	 */
	public function testLessonFeature(): void {

		require_once __DIR__.'/../../../base/structure/test/FeatureFixture.php';

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);
		$eTheme = ThemeLib::getAll()->first() ?? new Theme();
		$eLevel = LevelLib::getAll()->first() ?? new Level();

		if($this->assertDecorPresent(
			$eStructure->notEmpty() and $eStructure->isNetwork() and \structure\MemberLib::getAdminsByStructure($eStructure)->notEmpty() and $eTheme->notEmpty() and $eLevel->notEmpty(),
			'le réseau des tutoriels '.self::STRUCTURE.' du décor avec son administrateur, une thématique et un niveau'
		) === FALSE) {
			return;
		}

		LearningSetting::$structureTutorial = self::STRUCTURE;

		$observersInitial = \Package::getObservers();

		$observers = $observersInitial;
		$observers['lib']['structure']['getFeatures'] = ['featureFixture'];

		\Package::setObservers($observers);

		// Les routes de la leçon se déclarent ici, comme dans `testWriteInProduction()` : le lanceur ne les déclare pas
		$property = new \ReflectionProperty(\Api::class, 'routes');
		$routes = $property->getValue();

		try {

			foreach(['Chapter', 'Course', 'Lesson'] as $module) {
				$class = __NAMESPACE__.'\\'.$module.'_0_1betaApi';
				new $class();
			}

			$course = $this->callApi('POST', 'course', body: [
				'name' => 'zzTest tutoriel API',
				'summary' => 'Un tutoriel écrit par l\'API.',
				'theme' => $eTheme['id'],
				'subtheme' => NULL,
				'level' => $eLevel['id'],
			])['body']['id'] ?? NULL;

			$chapter = $this->callApi('POST', 'chapter', body: ['course' => $course, 'name' => 'zzTest module API', 'summary' => NULL, 'phase' => NULL])['body']['id'] ?? NULL;

			$body = [
				'chapter' => $chapter,
				'name' => 'zzTest leçon API',
				'minutes' => 3,
				'content' => '<p>Une leçon.</p>',
				'validation' => Lesson::DECLARED,
				'quizThreshold' => NULL,
			];

			$lesson = $this->callApi('POST', 'lesson', body: $body)['body']['id'] ?? NULL;

			$this->assertTrue($lesson !== NULL, 'la leçon est créée');

			$alone = $this->callApi('PUT', 'lesson/{id}', body: [
				'properties' => ['feature'],
				'feature' => \featureFixture\StructureObserverLib::BETA,
			], get: ['id' => $lesson]);

			$this->assertEquals(200, $alone['status'], json_encode($alone['body']));
			$this->assertEquals(\featureFixture\StructureObserverLib::BETA, $this->callApi('GET', 'lesson/{id}', get: ['id' => $lesson])['body']['feature'] ?? NULL, 'un PUT qui ne nomme qu\'elle la pose, et la lecture la rend');

			$unknown = $this->callApi('PUT', 'lesson/{id}', body: [
				'properties' => ['feature'],
				'feature' => 'featureFixture-unknown',
			], get: ['id' => $lesson]);

			$this->assertEquals('Lesson::feature.declared', $unknown['body'][0]['code'] ?? NULL, 'une clé que rien ne déclare : '.json_encode($unknown['body']));

			$without = $this->callApi('PUT', 'lesson/{id}', body: $body, get: ['id' => $lesson]);

			$this->assertEquals('Lesson::feature.missing', $without['body'][0]['code'] ?? NULL, 'un PUT complet sans elle : '.json_encode($without['body']));

			$full = $this->callApi('PUT', 'lesson/{id}', body: $body + ['feature' => NULL], get: ['id' => $lesson]);

			$this->assertEquals(200, $full['status'], json_encode($full['body']));
			$this->assertEquals(NULL, Lesson::model()->select('feature')->whereId($lesson)->get()['feature'], 'un PUT complet qui la porte à null la retire');

		} finally {
			$property->setValue(NULL, $routes);
			\Package::setObservers($observersInitial);
		}

	}

}
?>
