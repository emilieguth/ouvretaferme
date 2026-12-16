<?php
namespace learning;

require_once __DIR__.'/LearningNetworkFixture.t.php';

/**
 * La fin d'une formation en ligne sur la page de ses leçons (lot G199f) : quand la personne a suivi
 * toutes les leçons, chaque leçon porte l'attestation et l'avis (`LessonLib::fillEnd()`). Le test
 * juge ce que la page prépare, `withEnd` et l'avis, pas le bloc, qui se juge à l'écran.
 *
 * Décor : le réseau G3 de `LearningNetworkFixtureTest` et son lecteur fictif, inscrit en son nom.
 * Tout s'écrit dans la transaction du test.
 *
 * Lancement : dev/test package=learning file=LessonEnd
 */
class LessonEndTest extends LearningNetworkFixtureTest {

	/**
	 * La fin vient sur chaque leçon dès que toutes sont suivies, dans n'importe quel ordre : ni avant,
	 * même sur la dernière leçon du programme, ni seulement sur elle. Elle porte l'avis à écrire.
	 */
	public function testEveryLesson(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed();
		$eChapter = $this->createChapter($eCourse, 'zzTest module');
		$eLessonFirst = $this->createLessonWritten($eChapter, 'zzTest première leçon', 10);
		$eLessonLast = $this->createLessonWritten($eChapter, 'zzTest dernière leçon', 10);

		$this->actAs($this->eUserReader);
		$eEnrollment = $this->enrollReader($eCourse);

		$this->assertEquals([FALSE, FALSE], [$this->readEnd($eLessonFirst), $this->readEnd($eLessonLast)], 'rien de suivi, pas de fin');

		ProgressLib::done($eEnrollment, $eLessonLast);

		$this->assertEquals([FALSE, FALSE], [$this->readEnd($eLessonFirst), $this->readEnd($eLessonLast)], 'la dernière leçon suivie avant la première, pas de fin');

		ProgressLib::done($eEnrollment, $eLessonFirst);

		$this->assertEquals([TRUE, TRUE], [$this->readEnd($eLessonFirst), $this->readEnd($eLessonLast)], 'toutes suivies, la fin vient sur chaque leçon');

		$data = $this->executeView('formation/lecon/'.$eLessonFirst['id'], []);
		$eReview = $data->eCourse['eReview'];

		$this->assertEquals([TRUE, FALSE], [$eReview->notEmpty(), $eReview->exists()], 'la fin porte l\'avis à écrire');
		$this->assertTrue($eReview->assertCreate(), 'que la personne peut donner');

	}

	/**
	 * Par le lien d'un module, la page ne compte que le module : la fin n'y vient pas, même quand la
	 * personne a suivi toute la formation.
	 */
	public function testModule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed();
		$eChapter = $this->createChapter($eCourse, 'zzTest module');
		$eLesson = $this->createLessonWritten($eChapter, 'zzTest leçon', 10);

		[$action] = $this->executePage('learning/chapter:doOpenLink', ['id' => (string)$eChapter['id']]);

		if($this->assertDecorPresent($action === \ViewAction::class, 'le lien du module s\'ouvre ('.$action.')') === FALSE) {
			return;
		}

		$token = Chapter::model()->whereId($eChapter)->getValue('token');

		$this->actAs($this->eUserReader);
		ProgressLib::done($this->enrollReader($eCourse), $eLesson);

		$this->assertTrue($this->readEnd($eLesson), 'par la formation, la fin vient');

		$data = $this->executeView('formation/module/'.$token.'/lecon/'.$eLesson['id'], []);

		if($this->assertDecorPresent($data instanceof \stdClass, 'la leçon s\'ouvre par le lien ('.(is_string($data) ? $data : 'vue').')') === FALSE) {
			return;
		}

		$this->assertFalse($data->eCourse['withEnd'], 'par le lien du module, pas de fin');

	}

	/**
	 * Une formation à dates et un tutoriel n'ont pas de fin, même toutes leçons suivies par un inscrit,
	 * là où l'attestation se délivre.
	 */
	public function testDatedAndTutorial(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourseOnline = $this->seed();
		$eCourseDated = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);

		$eEnrollment = new Enrollment(['id' => 1, 'user' => $this->eUserReader]);

		$end = function(Course $eCourse) use($eEnrollment): bool {

			$eCourse = $this->getCourse($eCourse['id']);
			$eCourse->merge(['lessons' => 2, 'done' => 2]);

			LessonLib::fillEnd($eCourse, $eEnrollment, new Chapter(), $this->eUserReader);

			return $eCourse['withEnd'];

		};

		$this->assertTrue($this->getCourse($eCourseDated['id'])->merge(['lessons' => 2, 'done' => 2])->acceptAttestation($eEnrollment), 'décor : à dates, l\'attestation se délivre');

		$this->assertEquals([TRUE, FALSE], [$end($eCourseOnline), $end($eCourseDated)], 'en ligne une fin, à dates aucune');

		$structureTutorialInitial = LearningSetting::$structureTutorial;
		LearningSetting::$structureTutorial = self::COMMUNITY_NETWORK;

		try {
			$this->assertFalse($end($eCourseOnline), 'la même formation dans le réseau des tutoriels, aucune');
		} finally {
			LearningSetting::$structureTutorial = $structureTutorialInitial;
		}

	}

	/**
	 * Réussir le quiz de la dernière leçon à suivre pose la fin dans la réponse du quiz, avec l'avis.
	 */
	public function testQuiz(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed();
		$eChapter = $this->createChapter($eCourse, 'zzTest module');
		$eLesson = $this->createLessonWritten($eChapter, 'zzTest leçon', 10);
		$quizFirst = $this->createQuiz($eChapter);
		$quizLast = $this->createQuiz($eChapter);

		$this->actAs($this->eUserReader);
		$eEnrollment = $this->enrollReader($eCourse);

		$answer = fn(array $quiz): \stdClass|string => $this->executeView('learning/response:doAnswer', ['lesson' => (string)$quiz[0]['id'], 'answer' => [(string)$quiz[1]['id'] => [(string)$quiz[1]['cChoice']->first()['id']]]], 'POST');

		$data = $answer($quizFirst);

		if($this->assertDecorPresent($data instanceof \stdClass, 'le quiz répond ('.(is_string($data) ? $data : 'vue').')') === FALSE) {
			return;
		}

		$this->assertEquals([TRUE, FALSE], [$data->passed, $data->eCourse['withEnd']], 'quiz réussi, des leçons restent, pas de fin');

		ProgressLib::done($eEnrollment, $eLesson);

		$data = $answer($quizLast);

		if($this->assertDecorPresent($data instanceof \stdClass, 'le second quiz répond ('.(is_string($data) ? $data : 'vue').')') === FALSE) {
			return;
		}

		$this->assertEquals([TRUE, TRUE], [$data->passed, $data->eCourse['withEnd']], 'quiz réussi en dernier, la fin vient dans la réponse');
		$this->assertTrue($data->eCourse['eReview']->notEmpty(), 'avec l\'avis');

	}

	private function readEnd(Lesson $eLesson): bool {

		$data = $this->executeView('formation/lecon/'.$eLesson['id'], []);

		if($data instanceof \stdClass === FALSE) {
			throw new \Exception('leçon fermée : '.$data);
		}

		return $data->eCourse['withEnd'];

	}

	/**
	 * Une leçon à quiz d'une question, notée à 100 %. Posée sans `build()` après sa question, comme
	 * le décor de `ChapterLink.t.php` : l'étape `Lesson::validation.questioned` refuserait le quiz
	 * publié avant que sa question existe.
	 *
	 * @return array{0: Lesson, 1: Question}
	 */
	private function createQuiz(Chapter $eChapter): array {

		$eLesson = $this->createLessonWritten($eChapter, 'zzTest leçon à quiz', 10);

		$eQuestion = new Question(['lesson' => $this->getLesson($eLesson['id']), 'type' => Question::SINGLE, 'image' => NULL]);

		$fw = new \FailWatch();

		$eQuestion->build(QuestionLib::getPropertiesCreate(), [
			'statement' => 'Une question ?',
			'image' => '',
			'type' => Question::SINGLE,
			'explanation' => '',
		], new \PropertyList('create'));

		$cChoice = ChoiceLib::buildForQuestion($eQuestion, [
			'label' => ['Juste', 'Faux'],
			'correct' => ['1', '0'],
			'image' => ['', ''],
			'id' => ['', '']
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('question refusée : '.json_encode($fw->get())));

		QuestionLib::create($eQuestion, $cChoice);

		$eLesson = $this->getLesson($eLesson['id']);
		$eLesson['validation'] = Lesson::QUIZ;
		$eLesson['quizThreshold'] = 100;

		// Hors `build()` : voir le docblock.
		LessonLib::update($eLesson, ['validation', 'quizThreshold']);

		return [$this->getLesson($eLesson['id']), QuestionLib::getByLesson($eLesson)->first()];

	}

}
?>
