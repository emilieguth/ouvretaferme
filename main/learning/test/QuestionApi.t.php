<?php
namespace learning;

/**
 * Les questions des quiz par l'API (lot G64c), de bout en bout par `\ApiRoute::run()`, avec la clé du
 * réseau du décor en production simulée (`LearningSetting::$active` à faux), comme `BlockApiTest`.
 *
 * Une question s'écrit avec tous ses choix : chaque cas relit la question et ses choix en base, ou par
 * la route, et chaque refus vérifie que rien n'a été écrit. Chaque refus est précédé du cas accepté
 * qui lui correspond.
 *
 * Tout s'écrit dans la base commune : la transaction ouverte sur `Course::model()` par
 * `\dev\ApiTest` couvre formations, questions, choix et réponses.
 *
 * Lancement : dev/test package=learning file=QuestionApi
 */
class QuestionApiTest extends \dev\ApiTest {

	/** Réseau du décor commun, dans `LearningSetting::STRUCTURE_BETA` en dev */
	const STRUCTURE = \structure\FixtureLib::G3;

	/** Groupe de formation du décor commun, qui a un administrateur : l'autre structure des ids croisés */
	const COMMUNITY_EDUCATION = \structure\FixtureLib::G2;

	/** Compte du décor commun sans structure, qui administre le réseau le temps du test (cf `ApiTest`) */
	const EMAIL_KEY = 'decor.sans.structure@example.org';

	private Theme $eTheme;
	private Level $eLevel;

	private bool $activeInitial;

	public function init(): void {

		parent::init();

		$this->eTheme = ThemeLib::getAll()->first() ?? new Theme();
		$this->eLevel = LevelLib::getAll()->first() ?? new Level();

	}

	protected function getTransactionModel(): \ModuleModel {
		return Course::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->activeInitial = LearningSetting::$active;
		LearningSetting::$active = FALSE;

	}

	public function tearDown(): void {

		LearningSetting::$active = $this->activeInitial;

		parent::tearDown();

	}

	/**
	 * Le réseau n'a pas d'administrateur, et une clé ne s'obtient qu'au nom d'un administrateur : le
	 * compte du décor sans structure l'administre le temps du test.
	 */
	private function assertFixtures(): bool {

		$eStructureNetwork = \structure\StructureLib::getById(self::STRUCTURE);
		$eStructureEducation = \structure\StructureLib::getById(self::COMMUNITY_EDUCATION);
		$eUserKey = $this->getUserKey();

		if($this->assertDecorPresent(
			$eStructureNetwork->notEmpty() and $eStructureNetwork->isNetwork() and
			$eStructureEducation->notEmpty() and $eStructureEducation->isEducation() and
			$eUserKey->notEmpty() and
			$this->eTheme->notEmpty() and $this->eLevel->notEmpty(),
			'le réseau '.self::STRUCTURE.' et le groupe de formation '.self::COMMUNITY_EDUCATION.' du décor, le compte '.self::EMAIL_KEY.', une thématique et un niveau'
		) === FALSE) {
			return FALSE;
		}

		if(\structure\MemberLib::isAdmin($eUserKey, $eStructureNetwork) === FALSE) {

			// Le cache redis des rôles peut porter l'id d'un rôle qu'une base rechargée n'a plus (cf `BlockApiTest`).
			\structure\RoleLib::deleteCache($eStructureNetwork);

			// Hors build(), comme le pose InviteLib::accept() : un membre entre par une invitation, aucun
			// formulaire ne le construit.
			\structure\MemberLib::create(new \structure\Member([
				'user' => $eUserKey,
				'structure' => $eStructureNetwork,
				'role' => \structure\RoleLib::getOne($eStructureNetwork, 'admin'),
				'status' => \structure\Member::IN
			]));

		}

		return TRUE;

	}

	private function getUserKey(): \user\User {
		return \user\UserLib::getByEmail(self::EMAIL_KEY);
	}

	private function asStructure(int $structure, \Closure $callback): void {

		$tokenInitial = \api\ApiSetting::$devAccessToken;

		\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($structure);

		try {
			$callback();
		} finally {
			\api\ApiSetting::$devAccessToken = $tokenInitial;
		}

	}

	/** Une formation, un module et une leçon de la structure de la clé, écrits par l'API ; rend `[formation, leçon]`. */
	private function createLesson(): array {

		$course = $this->callApi('POST', 'course', body: [
			'name' => 'zzTest formation des quiz',
			'summary' => 'Une formation écrite par l\'API.',
			'theme' => $this->eTheme['id'],
			'subtheme' => NULL,
			'level' => $this->eLevel['id'],
		]);

		$chapter = $this->callApi('POST', 'chapter', body: [
			'course' => $course['body']['id'] ?? NULL,
			'name' => 'Module API',
			'summary' => NULL,
			'phase' => NULL,
		]);

		$lesson = $this->callApi('POST', 'lesson', body: [
			'chapter' => $chapter['body']['id'] ?? NULL,
			'name' => 'Leçon API',
			'minutes' => 12,
			'content' => '<p>Introduction de la leçon.</p>',
			'validation' => Lesson::DECLARED,
			'quizThreshold' => NULL,
		]);

		if([$course['status'], $chapter['status'], $lesson['status']] !== [201, 201, 201]) {
			throw new \Exception('formation, module ou leçon refusés : '.json_encode([$course['body'], $chapter['body'], $lesson['body']]));
		}

		return [$course['body']['id'], $lesson['body']['id']];

	}

	private function questionBody(int $lesson, array $choices = []): array {

		return [
			'lesson' => $lesson,
			'statement' => 'Quand sème-t-on la carotte ?',
			'type' => Question::SINGLE,
			'explanation' => 'Au printemps, en sol réchauffé.',
			'choices' => $choices ?: [
				['label' => 'En hiver', 'correct' => FALSE],
				['label' => 'Au printemps', 'correct' => TRUE],
				['label' => 'En été', 'correct' => FALSE],
			],
		];

	}

	private function createQuestion(int $lesson, array $choices = []): array {

		$response = $this->callApi('POST', 'question', body: $this->questionBody($lesson, $choices));

		if($response['status'] !== 201) {
			throw new \Exception('création de la question refusée : '.json_encode($response['body']));
		}

		return $response['body'];

	}

	/** Les questions d'une leçon et leurs choix, relus en base : `[question => [libellé => juste]]`. */
	private function getQuiz(int $lesson): array {

		$quiz = [];

		foreach(QuestionLib::getByLesson(new Lesson(['id' => $lesson])) as $eQuestion) {

			$quiz[$eQuestion['id']] = [];

			foreach($eQuestion['cChoice'] as $eChoice) {
				$quiz[$eQuestion['id']][$eChoice['label']] = $eChoice['correct'];
			}

		}

		return $quiz;

	}

	private function assertErrorCode(string $code, array $response, string $message): void {
		$this->assertEquals($code, $response['body'][0]['code'] ?? NULL, $message.' ('.json_encode($response['body']).')');
	}

	/**
	 * Une question naît avec ses choix dans l'ordre posté, se relit seule et dans la liste de sa leçon,
	 * et la suivante se range après elle.
	 */
	public function testCreate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $lesson] = $this->createLesson();

		$create = $this->callApi('POST', 'question', body: $this->questionBody($lesson));

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		$question = $create['body']['id'] ?? 0;

		$this->assertEquals([
			'lesson' => $lesson,
			'statement' => 'Quand sème-t-on la carotte ?',
			'type' => Question::SINGLE,
			'explanation' => 'Au printemps, en sol réchauffé.',
			'position' => 0,
		], array_intersect_key($create['body'], array_flip(['lesson', 'statement', 'type', 'explanation', 'position'])), 'la question rendue');

		$choices = $create['body']['choices'] ?? [];

		$this->assertEquals([['En hiver', FALSE, 0], ['Au printemps', TRUE, 1], ['En été', FALSE, 2]], array_map(fn(array $choice) => [$choice['label'], $choice['correct'], $choice['position']], $choices), 'les choix rendus dans l\'ordre posté');
		$this->assertEquals(3, count(array_filter(array_column($choices, 'id'), is_int(...))), 'chaque choix rendu porte son id');
		$this->assertEquals([$question => ['En hiver' => FALSE, 'Au printemps' => TRUE, 'En été' => FALSE]], $this->getQuiz($lesson), 'la question et ses choix en base');

		$read = $this->callApi('GET', 'question/{id}', get: ['id' => $question]);

		$this->assertEquals(200, $read['status'], json_encode($read['body']));
		$this->assertEquals($create['body'], $read['body'], 'la question se relit telle qu\'elle a été rendue');

		$second = $this->createQuestion($lesson, [
			['label' => 'Oui', 'correct' => TRUE],
			['label' => 'Non', 'correct' => FALSE],
		]);

		$this->assertEquals(1, $second['position'] ?? NULL, 'la question suivante se range après');

		$list = $this->callApi('GET', 'lesson/{id}/questionsList', get: ['id' => $lesson]);

		$this->assertEquals(200, $list['status'], json_encode($list['body']));
		$this->assertEquals(2, $list['body']['count'] ?? NULL, 'deux questions dans la leçon');
		$this->assertEquals([$read['body'], $second], $list['body']['list'] ?? NULL, 'la liste rend chaque question avec ses choix');

		$multiple = $this->callApi('POST', 'question', body: ['type' => Question::MULTIPLE] + $this->questionBody($lesson, [
			['label' => 'Carotte', 'correct' => TRUE],
			['label' => 'Panais', 'correct' => TRUE],
			['label' => 'Tomate', 'correct' => FALSE],
		]));

		$this->assertEquals(201, $multiple['status'], 'une question à plusieurs réponses, deux justes : '.json_encode($multiple['body']));

	}

	/**
	 * Chaque règle de l'écran refuse par l'API, et rien ne s'écrit : le nombre de choix, les choix
	 * justes selon le type, un choix vide, une liste mal formée, une propriété absente.
	 */
	public function testCreateRefusals(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $lesson] = $this->createLesson();

		$this->createQuestion($lesson);

		$quiz = $this->getQuiz($lesson);

		$this->assertEquals(1, count($quiz), 'le cas accepté');

		$six = array_fill(0, Question::CHOICES_MAX, ['label' => 'Faux', 'correct' => FALSE]);
		$six[0]['correct'] = TRUE;

		$sixAccepted = $this->callApi('POST', 'question', body: $this->questionBody($lesson, $six));
		$this->assertEquals(201, $sixAccepted['status'], 'six choix : '.json_encode($sixAccepted['body']));

		$quiz = $this->getQuiz($lesson);

		$base = $this->questionBody($lesson);

		foreach([
			'un seul choix' => [['choices' => [['label' => 'Seul', 'correct' => TRUE]]] + $base, 'Question::choices.count'],
			'sept choix' => [['choices' => [...$six, ['label' => 'Septième', 'correct' => FALSE]]] + $base, 'Question::choices.count'],
			'deux justes pour une réponse' => [['choices' => [['label' => 'A', 'correct' => TRUE], ['label' => 'B', 'correct' => TRUE]]] + $base, 'Question::choices.correct'],
			'aucun juste pour plusieurs réponses' => [['type' => Question::MULTIPLE, 'choices' => [['label' => 'A', 'correct' => FALSE], ['label' => 'B', 'correct' => FALSE]]] + $base, 'Question::choices.correct'],
			'un choix sans libellé' => [['choices' => [['label' => NULL, 'correct' => TRUE], ['label' => 'B', 'correct' => FALSE]]] + $base, 'Choice::image.filled'],
			'un choix sans correct' => [['choices' => [['label' => 'A'], ['label' => 'B', 'correct' => TRUE]]] + $base, 'Question::choices.check'],
			'un correct qui n\'est pas un booléen' => [['choices' => [['label' => 'A', 'correct' => 'non'], ['label' => 'B', 'correct' => TRUE]]] + $base, 'Question::choices.check'],
			'un choix qui n\'est pas un objet' => [['choices' => ['A', 'B']] + $base, 'Question::choices.check'],
			'des choix en objet' => [['choices' => ['a' => ['label' => 'A', 'correct' => TRUE], 'b' => ['label' => 'B', 'correct' => FALSE]]] + $base, 'Question::choices.check'],
			'un id qui n\'est pas un entier' => [['choices' => [['id' => 'premier', 'label' => 'A', 'correct' => TRUE], ['label' => 'B', 'correct' => FALSE]]] + $base, 'Question::choices.check'],
			'un id nul' => [['choices' => [['id' => 0, 'label' => 'A', 'correct' => TRUE], ['id' => 0, 'label' => 'B', 'correct' => FALSE]]] + $base, 'Question::choices.check'],
			'un id négatif' => [['choices' => [['id' => -1, 'label' => 'A', 'correct' => TRUE], ['label' => 'B', 'correct' => FALSE]]] + $base, 'Question::choices.check'],
			'un type inconnu' => [['type' => 'open'] + $base, 'Question::type.check'],
			'sans choix' => [array_diff_key($base, ['choices' => TRUE]), 'Question::choices.missing'],
			'sans explication' => [array_diff_key($base, ['explanation' => TRUE]), 'Question::explanation.missing'],
			'sans énoncé' => [array_diff_key($base, ['statement' => TRUE]), 'Question::statement.missing'],
			'sans leçon' => [array_diff_key($base, ['lesson' => TRUE]), 'lesson.check'],
		] as $case => [$body, $code]) {

			$refused = $this->callApi('POST', 'question', body: $body);

			$this->assertEquals(400, $refused['status'], $case.' : '.json_encode($refused['body']));
			$this->assertErrorCode($code, $refused, $case);

		}

		$this->assertEquals($quiz, $this->getQuiz($lesson), 'rien n\'a été écrit');

	}

	/**
	 * La modification est complète : un choix repris par son id se met à jour et garde les réponses
	 * qui le cochaient, un choix neuf naît, et celui que la liste ne reprend pas part avec ses
	 * réponses. Une liste de propriétés est refusée.
	 */
	public function testUpdate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $lesson] = $this->createLesson();

		$question = $this->createQuestion($lesson);
		[$winter, $spring, $summer] = array_column($question['choices'], 'id');

		foreach([$spring, $summer] as $choice) {

			// Hors build(), comme les écrit ResponseLib::answer() : une réponse naît d'une tentative du
			// lecteur, aucun formulaire ne la construit. Le test ne juge que son sort.
			ResponseLib::create(new Response([
				'question' => new Question(['id' => $question['id']]),
				'user' => $this->getUserKey(),
				'attempt' => 1,
				'choice' => new Choice(['id' => $choice]),
			]));

		}

		$update = $this->callApi('PUT', 'question/{id}', get: ['id' => $question['id']], body: [
			'statement' => 'Quand sème-t-on la carotte en pleine terre ?',
			'type' => Question::SINGLE,
			'explanation' => NULL,
			'choices' => [
				['id' => $spring, 'label' => 'Au printemps, de mars à juin', 'correct' => TRUE],
				['label' => 'En automne', 'correct' => FALSE],
				['id' => $winter, 'label' => 'En hiver', 'correct' => FALSE],
			],
		]);

		$this->assertEquals(200, $update['status'], json_encode($update['body']));
		$this->assertEquals('Quand sème-t-on la carotte en pleine terre ?', $update['body']['statement'] ?? NULL, 'l\'énoncé modifié');
		$this->assertTrue(array_key_exists('explanation', $update['body']) and $update['body']['explanation'] === NULL, 'l\'explication retirée');
		$this->assertEquals([[$spring, 0], [$winter, 2]], array_values(array_map(fn(array $choice) => [$choice['id'], $choice['position']], array_filter($update['body']['choices'] ?? [], fn(array $choice) => in_array($choice['id'], [$spring, $winter], TRUE)))), 'les choix repris gardent leur id, à leur nouveau rang');
		$this->assertEquals([$question['id'] => ['Au printemps, de mars à juin' => TRUE, 'En automne' => FALSE, 'En hiver' => FALSE]], $this->getQuiz($lesson), 'les choix en base');

		$responses = Response::model()
			->select('choice')
			->whereQuestion($question['id'])
			->getCollection()
			->getColumnCollection('choice')
			->getIds();

		$this->assertEquals([$spring], $responses, 'la réponse du choix retiré est partie, celle du choix repris reste');

		$quiz = $this->getQuiz($lesson);

		$standalone = $this->callApi('PUT', 'question/{id}', get: ['id' => $question['id']], body: ['properties' => ['statement'], 'statement' => 'Autre']);

		$this->assertEquals(400, $standalone['status'], 'une liste de propriétés : '.json_encode($standalone['body']));
		$this->assertErrorCode('property_not_allowed', $standalone, 'une liste de propriétés');

		$partial = $this->callApi('PUT', 'question/{id}', get: ['id' => $question['id']], body: ['statement' => 'Autre']);

		$this->assertEquals(400, $partial['status'], 'un corps partiel : '.json_encode($partial['body']));
		$this->assertErrorCode('Question::type.missing', $partial, 'un corps partiel');
		$this->assertEquals($quiz, $this->getQuiz($lesson), 'rien n\'a changé après les refus');

		$single = $this->callApi('PUT', 'question/{id}', get: ['id' => $question['id']], body: [
			'statement' => 'Autre',
			'type' => Question::SINGLE,
			'explanation' => NULL,
			'choices' => [
				['id' => $spring, 'label' => 'Au printemps', 'correct' => TRUE],
				['id' => $winter, 'label' => 'En hiver', 'correct' => TRUE],
			],
		]);

		$this->assertEquals(400, $single['status'], 'deux justes pour une réponse : '.json_encode($single['body']));
		$this->assertErrorCode('Question::choices.correct', $single, 'deux justes pour une réponse');
		$this->assertEquals($quiz, $this->getQuiz($lesson), 'rien n\'a changé après le refus');

	}

	/**
	 * L'id d'un choix d'une autre question, même de la même leçon, est refusé comme à l'écran, et rien
	 * ne s'écrit : sans ce refus, la modification écrirait le choix de l'autre question.
	 */
	public function testForeignChoice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $lesson] = $this->createLesson();

		$question = $this->createQuestion($lesson);
		$other = $this->createQuestion($lesson);

		$quiz = $this->getQuiz($lesson);

		$foreign = $this->callApi('PUT', 'question/{id}', get: ['id' => $question['id']], body: [
			'statement' => 'Autre',
			'type' => Question::SINGLE,
			'explanation' => NULL,
			'choices' => [
				['id' => $question['choices'][0]['id'], 'label' => 'Repris', 'correct' => TRUE],
				['id' => $other['choices'][0]['id'], 'label' => 'Pris à l\'autre question', 'correct' => FALSE],
			],
		]);

		$this->assertEquals(404, $foreign['status'], json_encode($foreign['body']));

		$repeated = $this->callApi('PUT', 'question/{id}', get: ['id' => $question['id']], body: [
			'statement' => 'Autre',
			'type' => Question::MULTIPLE,
			'explanation' => NULL,
			'choices' => [
				['id' => $question['choices'][0]['id'], 'label' => 'Repris', 'correct' => TRUE],
				['id' => $question['choices'][0]['id'], 'label' => 'Repris deux fois', 'correct' => TRUE],
			],
		]);

		$this->assertEquals(400, $repeated['status'], 'un choix repris deux fois : '.json_encode($repeated['body']));
		$this->assertErrorCode('Question::choices.repeated', $repeated, 'un choix repris deux fois');
		$this->assertEquals($quiz, $this->getQuiz($lesson), 'rien n\'a été écrit, ni sur la question ni sur l\'autre');

	}

	/**
	 * Les images se déposent à l'écran : une modification par l'API garde celle de la question et celle
	 * d'un choix repris par son id, sans que le compte de la clé les ait déposées. Un choix que la liste
	 * remplace naît sans image.
	 */
	public function testImageKept(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $lesson] = $this->createLesson();

		$question = $this->createQuestion($lesson);
		[$winter, $spring] = array_column($question['choices'], 'id');

		$eQuestion = QuestionLib::getById($question['id']);
		$eQuestion['image'] = 'zzTestImageQuestion0';

		$cChoice = ChoiceLib::getByQuestion($eQuestion);

		foreach($cChoice as $eChoice) {
			$eChoice['image'] = 'zzChoice'.str_pad($eChoice['id'], 12, '0', STR_PAD_LEFT);
		}

		// Hors build(), dont les étapes `image.owned` demanderaient des médias déposés par le compte
		// connecté : le décor pose les images qu'un autre membre de l'équipe aurait déposées à l'écran.
		QuestionLib::update($eQuestion, ['image'], $cChoice);

		$update = $this->callApi('PUT', 'question/{id}', get: ['id' => $question['id']], body: [
			'statement' => 'Quand sème-t-on la carotte ?',
			'type' => Question::SINGLE,
			'explanation' => NULL,
			'choices' => [
				['id' => $spring, 'label' => 'Au printemps', 'correct' => TRUE],
				['label' => 'En hiver', 'correct' => FALSE],
			],
		]);

		$this->assertEquals(200, $update['status'], json_encode($update['body']));
		$this->assertFalse(array_key_exists('image', $update['body']), 'l\'image ne se rend pas');

		$images = [];

		foreach(ChoiceLib::getByQuestion(new Question(['id' => $question['id']])) as $eChoice) {
			$images[$eChoice['id']] = $eChoice['image'];
		}

		$this->assertEquals('zzTestImageQuestion0', Question::model()->whereId($question['id'])->getValue('image'), 'l\'image de la question est gardée');
		$this->assertEquals('zzChoice'.str_pad($spring, 12, '0', STR_PAD_LEFT), $images[$spring] ?? NULL, 'l\'image du choix repris est gardée');
		$this->assertEquals([NULL], array_values(array_diff_key($images, [$spring => TRUE])), 'le choix neuf naît sans image');
		$this->assertFalse(array_key_exists($winter, $images), 'le choix remplacé est parti');

	}

	/**
	 * Une question ne s'atteint que dans le groupe de la clé : la leçon, la question et la liste d'un
	 * autre groupe sont introuvables, alors que ce groupe les atteint lui-même.
	 */
	public function testForeignStructure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		LearningSetting::$active = TRUE;

		[, $lesson] = $this->createLesson();
		$question = $this->createQuestion($lesson);

		$lessonOther = 0;
		$questionOther = [];

		$this->asStructure(self::COMMUNITY_EDUCATION, function() use(&$lessonOther, &$questionOther) {
			[, $lessonOther] = $this->createLesson();
			$questionOther = $this->createQuestion($lessonOther);
		});

		foreach([
			[self::STRUCTURE, $lesson, $question, $lessonOther, $questionOther],
			[self::COMMUNITY_EDUCATION, $lessonOther, $questionOther, $lesson, $question],
		] as [$structure, $lessonOwn, $questionOwn, $lessonForeign, $questionForeign]) {

			$this->asStructure($structure, function() use($structure, $lessonOwn, $questionOwn, $lessonForeign, $questionForeign) {

				$body = $this->questionBody($lessonOwn);
				unset($body['lesson']);

				foreach([
					['GET', 'question/{id}', $questionOwn['id'], [], 200],
					['GET', 'lesson/{id}/questionsList', $lessonOwn, [], 200],
					['PUT', 'question/{id}', $questionOwn['id'], $body, 200],
				] as [$method, $route, $id, $routeBody, $status]) {

					$own = $this->callApi($method, $route, body: $routeBody, get: ['id' => $id]);
					$this->assertEquals($status, $own['status'], $structure.' '.$method.' '.$route.' sur la sienne : '.json_encode($own['body']));

				}

				$quiz = $this->getQuiz($lessonForeign);

				foreach([
					['POST', 'question', NULL, ['lesson' => $lessonForeign] + $body],
					['GET', 'question/{id}', $questionForeign['id'], []],
					['GET', 'lesson/{id}/questionsList', $lessonForeign, []],
					['PUT', 'question/{id}', $questionForeign['id'], $body],
					['PUT', 'lesson/{id}/questionsOrder', $lessonForeign, ['ids' => [$questionForeign['id']]]],
					['DELETE', 'question/{id}', $questionForeign['id'], []],
				] as [$method, $route, $id, $routeBody]) {

					$foreign = $this->callApi($method, $route, body: $routeBody, get: ($id === NULL) ? [] : ['id' => $id]);
					$this->assertEquals(404, $foreign['status'], $structure.' '.$method.' '.$route.' sur celle d\'un autre groupe : '.json_encode($foreign['body']));

				}

				$this->assertEquals($quiz, $this->getQuiz($lessonForeign), $structure.' : rien n\'a été écrit chez l\'autre groupe');

			});

		}

	}

	/**
	 * Une leçon passe en quiz par sa validation une fois qu'elle a une question, et la dernière question
	 * d'un quiz posé sous une formation publiée ne se supprime pas. Les autres se suppriment, et les
	 * suivantes remontent d'un rang.
	 */
	public function testDelete(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$course, $lesson] = $this->createLesson();

		$quiz = ['properties' => ['validation', 'quizThreshold'], 'validation' => Lesson::QUIZ, 'quizThreshold' => 50];

		$eCourse = CourseLib::getById($course);
		$eCourse['status'] = Course::PUBLISHED;

		// Hors build(), dont les étapes de publication demandent le prix, le classement et la
		// description : le décor ne juge que le quiz d'une formation publiée.
		CourseLib::update($eCourse, ['status']);

		$early = $this->callApi('PUT', 'lesson/{id}', get: ['id' => $lesson], body: $quiz);

		$this->assertEquals(400, $early['status'], 'un quiz sans question : '.json_encode($early['body']));
		$this->assertErrorCode('Lesson::validation.questioned', $early, 'un quiz sans question');

		$first = $this->createQuestion($lesson);

		$questioned = $this->callApi('PUT', 'lesson/{id}', get: ['id' => $lesson], body: $quiz);

		$this->assertEquals(200, $questioned['status'], 'un quiz avec sa question : '.json_encode($questioned['body']));

		$last = $this->callApi('DELETE', 'question/{id}', get: ['id' => $first['id']]);

		$this->assertEquals(400, $last['status'], 'la dernière question : '.json_encode($last['body']));
		$this->assertErrorCode('Question::deleteLastPublished', $last, 'la dernière question');
		$this->assertEquals([$first['id']], array_keys($this->getQuiz($lesson)), 'la question est restée');

		$second = $this->createQuestion($lesson);

		$delete = $this->callApi('DELETE', 'question/{id}', get: ['id' => $first['id']]);

		$this->assertEquals(200, $delete['status'], 'une question qui n\'est pas la dernière : '.json_encode($delete['body']));
		$this->assertEquals([$second['id']], array_keys($this->getQuiz($lesson)), 'la question et ses choix sont partis');
		$this->assertEquals(0, Choice::model()->whereQuestion($first['id'])->count(), 'ses choix sont partis');
		$this->assertEquals(0, Question::model()->whereId($second['id'])->getValue('position'), 'la suivante remonte d\'un rang');

	}

}
?>
