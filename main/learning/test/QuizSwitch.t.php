<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * L'interrupteur et le seuil de la section du quiz d'une leçon (G198e), sur une formation publiée
 * d'un réseau : le retrait du quiz (`lesson:doUnposeQuiz`), le seuil modifié sur place
 * (`@module/learning/Lesson/doQuick`, propriété `quizThreshold`) et la pose (`lesson:doPoseQuiz`).
 * Seule l'équipe qui écrit la formation s'en sert : un compte hors du réseau, un simple membre, un
 * encadrant de la formation et le conseiller d'un autre réseau sont refusés, sans rien écrire.
 *
 * Décor : le réseau G3, où `USER_ADMIN` est conseiller (`LearningNetworkFixtureTest`), le réseau G7
 * du décor commun pour l'autre réseau, et la formation de `seedCourse()`, quiz de deux questions au
 * seuil de 50 %. Le reste s'écrit dans la transaction du test.
 *
 * Lancement : dev/test package=learning file=QuizSwitch
 */
class QuizSwitchTest extends LearningDateFixtureTest {

	/**
	 * L'équipe retire le quiz, le repose, et règle son seuil sur place ; chaque refus de `build()` a
	 * son message.
	 */
	public function testTeam(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eLesson] = $this->seedCourse();

		$this->actAs($this->eUserAdmin);

		$data = $this->executeView('learning/lesson:doUnposeQuiz', ['id' => (string)$eLesson['id']], 'POST');

		$this->assertTrue($data instanceof \stdClass, 'retrait : une vue ('.(is_string($data) ? $data : 'vue').')');
		$this->assertEquals([Lesson::DECLARED, 50], $this->read($eLesson), 'la leçon se déclare suivie et garde son seuil');
		$this->assertEquals(2, QuestionLib::countByLesson($eLesson), 'et ses questions');

		$this->assertTrue($this->executeView('learning/lesson:doPoseQuiz', ['id' => (string)$eLesson['id']], 'POST') instanceof \stdClass, 'reposé');
		$this->assertEquals([Lesson::QUIZ, 50], $this->read($eLesson), 'au seuil gardé');

		$data = $this->executeView('@module/learning/Lesson/doQuick', $this->quick($eLesson, '100'), 'POST');

		$this->assertTrue($data instanceof \stdClass, 'seuil modifié : une vue ('.(is_string($data) ? $data : 'vue').')');
		$this->assertEquals([Lesson::QUIZ, 100], $this->read($eLesson), 'le seuil est écrit');
		$this->assertEquals(2, $data->e['needed'], 'la rangée recompte les bonnes réponses demandées');

		$this->assertEquals([\FailAction::class, 'Lesson::quizThreshold.required'], $this->executePage('@module/learning/Lesson/doQuick', $this->quick($eLesson, '')), 'un seuil vidé est refusé');
		$this->assertEquals([\FailAction::class, 'Lesson::quizThreshold.check'], $this->executePage('@module/learning/Lesson/doQuick', $this->quick($eLesson, '101')), 'au-delà de 100 aussi');
		$this->assertEquals([Lesson::QUIZ, 100], $this->read($eLesson), 'rien d\'écrit');

		$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('@module/learning/Lesson/doQuick', ['id' => (string)$eLesson['id'], 'property' => 'validation', 'validation' => Lesson::DECLARED]), 'la validation ne se modifie pas sur place');
		$this->assertEquals([Lesson::QUIZ, 100], $this->read($eLesson), 'toujours posé');

	}

	/**
	 * Retirer puis reposer le quiz ne touche à la progression d'aucun stagiaire : la réussite reste
	 * réussie, l'essai raté reste à refaire, avec leur score et leurs tentatives, au suivi comme au
	 * compte de la formation. Seule bouge la durée de l'attestation : une leçon sans autre contenu
	 * que son quiz n'est plus écrite une fois le quiz retiré (`Lesson::isWritten()`), et sa durée
	 * sort de la formation et de ce que le stagiaire a validé, jusqu'à la repose.
	 */
	public function testProgressKept(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eLesson] = $this->seedCourse();

		$eUserPassed = $this->createUser('zztest.quiz-reussi@example.org');
		$eUserFailed = $this->createUser('zztest.quiz-rate@example.org');

		$eEnrollmentPassed = $this->enrollReader($eCourse, $eUserPassed);
		$eEnrollmentFailed = $this->enrollReader($eCourse, $eUserFailed);

		// Comme ResponseLib::answer() : la tentative, puis la réussite quand le score atteint le seuil.
		ProgressLib::attempt($eEnrollmentPassed, $eLesson, 100);
		ProgressLib::done($eEnrollmentPassed, $eLesson, Progress::QUIZ);
		ProgressLib::attempt($eEnrollmentFailed, $eLesson, 0);

		$cUser = new \Collection([$eUserPassed['id'] => $eUserPassed, $eUserFailed['id'] => $eUserFailed]);

		$before = $this->readProgress($eLesson, $cUser);

		$this->assertEquals([
			[ProgressLib::TRACK_PASSED, ProgressLib::TRACK_FAILED],
			[1, 0],
			[5, NULL],
			[15, 15],
			[1, 0],
		], $this->readFollow($eCourse, $cUser), 'décor : une réussite et un essai raté, sur 15 minutes dont 5 de quiz');

		$this->actAs($this->eUserAdmin);

		$this->assertTrue($this->executeView('learning/lesson:doUnposeQuiz', ['id' => (string)$eLesson['id']], 'POST') instanceof \stdClass, 'quiz retiré');

		$this->assertEquals($before, $this->readProgress($eLesson, $cUser), 'retiré : aucune ligne de progression ne change');
		$this->assertEquals([
			[ProgressLib::TRACK_PASSED, ProgressLib::TRACK_FAILED],
			[1, 0],
			[NULL, NULL],
			[10, 10],
			[1, 0],
		], $this->readFollow($eCourse, $cUser), 'retiré : mêmes pastilles et mêmes leçons suivies, la durée du quiz seule sort de l\'attestation');

		$this->assertTrue($this->executeView('learning/lesson:doPoseQuiz', ['id' => (string)$eLesson['id']], 'POST') instanceof \stdClass, 'quiz reposé');

		$this->assertEquals($before, $this->readProgress($eLesson, $cUser), 'reposé : aucune ligne de progression ne change');
		$this->assertEquals([
			[ProgressLib::TRACK_PASSED, ProgressLib::TRACK_FAILED],
			[1, 0],
			[5, NULL],
			[15, 15],
			[1, 0],
		], $this->readFollow($eCourse, $cUser), 'reposé : tout revient');

	}

	/**
	 * Les lignes de progression de la leçon, telles qu'en base.
	 */
	private function readProgress(Lesson $eLesson, \Collection $cUser): array {

		$cProgress = Progress::model()
			->select(['user', 'status', 'source', 'score', 'attempts', 'doneAt', 'checkedAt'])
			->whereLesson($eLesson)
			->whereUser('IN', $cUser)
			->sort('user')
			->getCollection();

		$progress = [];

		foreach($cProgress as $eProgress) {
			$progress[] = [$eProgress['user']['id'], $eProgress['status'], $eProgress['source'], $eProgress['score'], $eProgress['attempts'], $eProgress['doneAt'], $eProgress['checkedAt']];
		}

		return $progress;

	}

	/**
	 * Ce que voient le suivi (la pastille de la leçon quiz), l'attestation (leçons validées, leur
	 * durée, celle de la formation) et le compte de la formation (`done`), stagiaire par stagiaire.
	 */
	private function readFollow(Course $eCourse, \Collection $cUser): array {

		$cChapter = ChapterLib::getByCourse($eCourse);
		$eLessonQuiz = $cChapter->first()['cLesson']->last();

		$cUserRead = new \Collection();

		foreach($cUser as $eUser) {
			$cUserRead[$eUser['id']] = $this->getUser($eUser['id']);
		}

		ProgressLib::fillTrack($eCourse, $cChapter, $cUserRead);
		ProgressLib::fillDetail($eCourse, $cChapter, $cUserRead);
		ProgressLib::fillSummary($cChapter, $cUserRead);

		$follow = [[], [], [], [], []];

		foreach($cUserRead as $eUser) {

			$cCourse = new \Collection([$eCourse['id'] => $this->getCourse($eCourse['id'])]);
			ProgressLib::fillDone($eUser, $cCourse);

			$follow[0][] = $eUser['track'][$eLessonQuiz['id']]['state'];
			$follow[1][] = $eUser['validated'];
			$follow[2][] = $eUser['minutesValidated'];
			$follow[3][] = $eUser['minutesAll'];
			$follow[4][] = $cCourse->first()['done'];

		}

		return $follow;

	}

	/**
	 * Hors du réseau, simple membre, encadrant de la formation, conseiller d'un autre réseau : aucune
	 * des trois routes n'écrit.
	 */
	public function testRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eLesson] = $this->seedCourse();

		$eStructureOther = $this->getCommunity(\structure\FixtureLib::G7);

		if($this->assertDecorPresent($eStructureOther->notEmpty() and $eStructureOther->isNetwork(), 'le réseau '.\structure\FixtureLib::G7.' du décor commun') === FALSE) {
			return;
		}

		$eUserOutside = $this->createUser('zztest.quiz-hors-reseau@example.org');

		$eUserMember = $this->createUser('zztest.quiz-membre@example.org');
		$this->join($eUserMember, $this->eStructureNetwork, 'member');

		$eUserRunner = $this->createRunner($eCourse);

		$eUserAdvisor = $this->createUser('zztest.quiz-autre-reseau@example.org');
		$this->join($eUserAdvisor, $eStructureOther, 'advisor');

		$this->actAs($eUserAdvisor);
		$this->assertTrue($eStructureOther->getMember()->isRole('learning', \structure\Role::FULL), 'décor : le conseiller écrit les formations de son réseau');

		$eLessonDeclared = $this->getLesson($eLesson['id']);
		$eLessonDeclared['validation'] = Lesson::DECLARED;

		foreach([
			'hors du réseau' => $eUserOutside,
			'simple membre' => $eUserMember,
			'encadrant de la formation' => $eUserRunner,
			'conseiller d\'un autre réseau' => $eUserAdvisor,
		] as $who => $eUser) {

			$this->actAs($eUser);

			$this->assertFalse($this->getLesson($eLesson['id'])->canUpdate(), $who.' : n\'écrit pas la leçon');

			$this->assertDiffer(\stdClass::class, $this->getType($this->executeView('learning/lesson:doUnposeQuiz', ['id' => (string)$eLesson['id']], 'POST')), $who.' : ne retire pas le quiz');
			$this->assertDiffer(\stdClass::class, $this->getType($this->executeView('@module/learning/Lesson/quick', ['id' => (string)$eLesson['id'], 'property' => 'quizThreshold'], 'POST')), $who.' : n\'ouvre pas le seuil');
			$this->assertDiffer(\stdClass::class, $this->getType($this->executeView('@module/learning/Lesson/doQuick', $this->quick($eLesson, '90'), 'POST')), $who.' : n\'écrit pas le seuil');

			$this->actAs($this->eUserAdmin);
			$this->assertEquals([Lesson::QUIZ, 50], $this->read($eLesson), $who.' : rien d\'écrit');

			// Le quiz retiré par l'équipe, pour éprouver la pose.
			LessonLib::update($eLessonDeclared, ['validation']);

			$this->actAs($eUser);
			$this->assertDiffer(\stdClass::class, $this->getType($this->executeView('learning/lesson:doPoseQuiz', ['id' => (string)$eLesson['id']], 'POST')), $who.' : ne pose pas le quiz');

			$this->actAs($this->eUserAdmin);
			$this->assertEquals([Lesson::DECLARED, 50], $this->read($eLesson), $who.' : toujours déclarée');

			// Remis en quiz pour le compte suivant, hors build() : le décor rétablit l'état qu'il a posé.
			$eLessonQuiz = $this->getLesson($eLesson['id']);
			$eLessonQuiz['validation'] = Lesson::QUIZ;
			LessonLib::update($eLessonQuiz, ['validation']);

		}

	}

	/**
	 * Un encadrant de la formation : un rôle d'encadrement du réseau (`Role::LIMITED`), avec sa fiche
	 * posée sur la formation par l'équipe, comme `DateEnrollmentPersonalTest::testUpdateRoles()`.
	 */
	private function createRunner(Course $eCourse): \user\User {

		$this->actAs($this->eUserAdmin);

		$eUserRunner = $this->createUser('zztest.quiz-encadrant@example.org');

		$eRole = \structure\RoleLib::getCreateElement($this->eStructureNetwork);

		$fw = new \FailWatch();
		$eRole->build(\structure\RoleLib::getPropertiesCreate()($eRole), ['name' => 'zzTest quiz', 'learning' => \structure\Role::LIMITED], new \PropertyList('create'));
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('rôle refusé : '.json_encode($this->getFails($fw))));

		\structure\RoleLib::create($eRole);

		// Hors build() : le formulaire des rôles ne pose le droit sur les formations que là où le réseau
		// l'ouvre, et le décor veut ce droit précis.
		$eRole['learning'] = \structure\Role::LIMITED;
		\structure\RoleLib::update($eRole, ['learning']);

		// Hors build(), comme le pose InviteLib::accept() : un membre entre par une invitation, aucun
		// formulaire ne le construit.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUserRunner,
			'structure' => $this->eStructureNetwork,
			'role' => $eRole,
			'status' => \structure\Member::IN
		]));

		// Les rôles du réseau se lisent dans un cache que le rôle créé ici ne contient pas encore.
		\structure\RoleLib::deleteCache($this->eStructureNetwork);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/supervisor:doCreate', [
			'community' => (string)$this->eStructureNetwork['id'],
			'name' => 'zzTest Encadrant du quiz',
			'role' => 'formateur',
			'description' => '',
			'email' => $eUserRunner['email'],
			'handicap' => '0',
			'contact' => '0'
		]), 'décor : la fiche de l\'encadrant');

		$eSupervisor = Supervisor::model()
			->select(Supervisor::getSelection())
			->whereCommunity($this->eStructureNetwork)
			->whereEmail($eUserRunner['email'])
			->get();

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/staff:doCreate', [
			'course' => (string)$eCourse['id'],
			'source' => 'pick',
			'supervisor' => (string)$eSupervisor['id'],
			'role' => 'formateur',
			'contact' => '0'
		]), 'décor : l\'encadrant de la formation');

		return $eUserRunner;

	}

	private function quick(Lesson $eLesson, string $threshold): array {
		return ['id' => (string)$eLesson['id'], 'property' => 'quizThreshold', 'quizThreshold' => $threshold];
	}

	private function read(Lesson $eLesson): array {

		$eLesson = $this->getLesson($eLesson['id']);

		return [$eLesson['validation'], $eLesson['quizThreshold']];

	}

	private function getType(\stdClass|string $result): string {
		return is_string($result) ? $result : \stdClass::class;
	}

}
?>
