<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Le lien de partage d'un module (lot G154) : l'auteur le crée et le change depuis le panneau du
 * module, et qui le reçoit lit les leçons du module sans compte ni inscription, sans en sortir.
 *
 * Chaque cause qui ferme le lien rend la même `NotExistsAction`, jamais une demande de connexion :
 * jeton faux ou changé, leçon ou fichier d'un autre module, formation dépubliée, fermée aux
 * formations ou passée en visio. Le jeton ne sert qu'à borner ce que la page montre : la
 * progression, le quiz et la lecture restent jugés comme par la formation.
 *
 * Décor : le groupe G2 et le réseau G3 de `LearningNetworkFixtureTest`, les comptes fictifs de
 * `LearningDateFixtureTest`. Tout s'écrit dans la transaction du test.
 *
 * Lancement : dev/test package=learning file=ChapterLink
 */
class ChapterLinkTest extends LearningDateFixtureTest {

	private array $hashesStored = [];

	public function tearDown(): void {

		foreach($this->hashesStored as $hash) {
			\media\MediaSetting::$mediaDriver->delete(new \media\LearningAttachmentUi()->getBasenameByHash($hash));
		}

		$this->hashesStored = [];

		parent::tearDown();

	}

	/**
	 * L'auteur obtient un jeton de 30 caractères hexadécimaux, que la seconde ouverture garde. Un
	 * membre sans le droit d'écrire, le compte d'une autre structure et un visiteur n'ouvrent rien,
	 * pas plus qu'une formation à dates.
	 */
	public function testOpen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eChapter] = $this->seedGroup();

		$this->assertEquals(NULL, $this->getToken($eChapter), 'un module naît sans lien');

		$this->assertEquals(\ViewAction::class, $this->executePage('learning/chapter:link', ['id' => (string)$eChapter['id']], 'GET', data: $data)[0], 'l\'auteur ouvre le panneau');
		$this->assertEquals(NULL, $data->e['token'], 'qui propose de créer le lien');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('learning/chapter:doOpenLink', ['id' => (string)$eChapter['id']], data: $data), 'l\'auteur crée le lien');

		$token = $this->getToken($eChapter);

		$this->assertTrue(is_string($token) and strlen($token) === 30 and ctype_xdigit($token), 'un jeton de 30 caractères hexadécimaux');
		$this->assertEquals($token, $data->e['token'], 'le panneau redessiné montre le jeton écrit');

		$this->executePage('learning/chapter:doOpenLink', ['id' => (string)$eChapter['id']]);
		$this->assertEquals($token, $this->getToken($eChapter), 'une seconde ouverture garde le jeton');

		$eUserMember = $this->createUser('zztest.lien-membre@example.org');
		$this->join($eUserMember, $this->getCommunity(self::COMMUNITY_EDUCATION), 'student');

		$eUserOther = $this->createUser('zztest.lien-autre@example.org');
		$this->join($eUserOther, $this->eStructureNetwork, 'admin');

		$this->forgetMemoization();

		foreach([
			'stagiaire du groupe' => $eUserMember,
			'administrateur d\'une autre structure' => $eUserOther,
			'visiteur' => new \user\User(),
		] as $who => $eUser) {

			$this->actAs($eUser);

			$this->assertDiffer(\ViewAction::class, $this->executePage('learning/chapter:link', ['id' => (string)$eChapter['id']], 'GET')[0], $who.' : le panneau est refusé');
			$this->assertDiffer(\ViewAction::class, $this->executePage('learning/chapter:doOpenLink', ['id' => (string)$eChapter['id']])[0], $who.' : la création est refusée');
			$this->assertDiffer(\ViewAction::class, $this->executePage('learning/chapter:doRenewLink', ['id' => (string)$eChapter['id']])[0], $who.' : le changement est refusé');

		}

		$this->assertEquals($token, $this->getToken($eChapter), 'aucun refus n\'a touché le jeton');

		$this->actAs($this->eUserAdmin);

		$eCourseRemote = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::REMOTE);
		$eChapterRemote = $this->createChapter($eCourseRemote, 'Module en visio');

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('learning/chapter:link', ['id' => (string)$eChapterRemote['id']], 'GET')[0], 'formation en visio : le panneau est refusé');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('learning/chapter:doOpenLink', ['id' => (string)$eChapterRemote['id']])[0], 'formation en visio : la création est refusée');
		$this->assertEquals(NULL, $this->getToken($eChapterRemote), 'et le module reste sans lien');

	}

	/**
	 * Changer le lien pose un jeton neuf : l'ancien n'ouvre plus rien, le neuf ouvre le module. Une
	 * formation à dates refuse le changement comme la création.
	 */
	public function testRenew(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eChapter, $eLesson] = $this->seedGroup();

		$tokenOld = $this->openLink($eChapter);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('learning/chapter:doRenewLink', ['id' => (string)$eChapter['id']], data: $data), 'l\'auteur change le lien');

		$tokenNew = $this->getToken($eChapter);

		$this->assertTrue(is_string($tokenNew) and strlen($tokenNew) === 30, 'un jeton neuf de 30 caractères');
		$this->assertDiffer($tokenOld, $tokenNew, 'qui n\'est pas l\'ancien');
		$this->assertEquals($tokenNew, $data->e['token'], 'le panneau redessiné montre le jeton neuf');

		$this->actAs(new \user\User());

		$this->assertEquals(\NotExistsAction::class, $this->readModule($tokenOld, $eLesson), 'l\'ancien lien n\'ouvre plus la leçon');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('formation/module/'.$tokenOld, [], 'GET')[0], 'ni l\'adresse du module');
		$this->assertTrue($this->readModule($tokenNew, $eLesson) instanceof \stdClass, 'le neuf l\'ouvre');

		$this->actAs($this->eUserAdmin);

		$eCourseRemote = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::REMOTE);
		$eChapterRemote = $this->createChapter($eCourseRemote, 'Module en visio');

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('learning/chapter:doRenewLink', ['id' => (string)$eChapterRemote['id']])[0], 'formation en visio : le changement est refusé');
		$this->assertEquals(NULL, $this->getToken($eChapterRemote), 'et le module reste sans lien');

	}

	/**
	 * Un visiteur lit la leçon par le lien alors que la formation lui demande un compte, et l'adresse
	 * du module le mène à sa première leçon. La formation payante d'un réseau s'ouvre de même.
	 */
	public function testReadWithoutAccount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eChapter, $eLesson] = $this->seedGroup();

		$token = $this->openLink($eChapter);

		$this->actAs(new \user\User());

		$this->assertDiffer(\ViewAction::class, $this->executePage('formation/lecon/'.$eLesson['id'], [], 'GET')[0], 'sans le lien, la leçon demande un compte');

		$data = $this->readModule($token, $eLesson);

		if($this->assertDecorPresent($data instanceof \stdClass, 'la leçon s\'ouvre par le lien ('.(is_string($data) ? $data : 'vue').')') === FALSE) {
			return;
		}

		$this->assertEquals($eLesson['id'], $data->eLesson['id'], 'la leçon du lien');
		$this->assertTrue($data->eChapterModule->is($eChapter), 'lue dans son module');
		$this->assertFalse($data->isLogged, 'sans compte');
		$this->assertTrue($data->eEnrollment->empty(), 'sans inscription');

		$this->assertEquals(\RedirectAction::class, $this->executePage('formation/module/'.$token, [], 'GET', $redirect)[0], 'l\'adresse du module redirige');
		$this->assertEquals(LessonUi::urlModule(ChapterLib::getByToken($token), $eLesson), $redirect, 'vers sa première leçon, par le lien');

		$this->actAs($this->eUserAdmin);

		$eCoursePaid = $this->seed();
		$eChapterPaid = $this->createChapter($eCoursePaid, 'Module payant');
		$eLessonPaid = $this->createLessonWritten($eChapterPaid, 'Leçon payante', 10);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdatePrice', ['id' => (string)$eCoursePaid['id'], 'paid' => '1', 'priceFunded' => '', 'price' => '350', 'fundingNote' => '']), 'la formation du réseau prend un prix');

		if($this->assertDecorPresent($this->getCourse($eCoursePaid['id'])->isPaid() === TRUE, 'la formation du réseau est payante') === FALSE) {
			return;
		}

		$tokenPaid = $this->openLink($eChapterPaid);

		$this->actAs(new \user\User());

		$this->assertTrue($this->readModule($tokenPaid, $eLessonPaid) instanceof \stdClass, 'le module d\'une formation payante s\'ouvre aussi');

	}

	/**
	 * Le jeton n'ouvre que son module : la leçon et le fichier d'un autre module de la même formation
	 * sont introuvables par lui, le fichier du module se télécharge.
	 */
	public function testOutsideModule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eChapter, $eLesson] = $this->seedGroup();

		$eChapterOther = $this->createChapter($eCourse, 'Un autre module');
		$eLessonOther = $this->createLessonWritten($eChapterOther, 'Une leçon d\'un autre module', 10);

		$eAttachment = $this->upload($eLesson);
		$eAttachmentOther = $this->upload($eLessonOther);

		$token = $this->openLink($eChapter);

		$this->actAs(new \user\User());

		$this->assertEquals(\NotExistsAction::class, $this->readModule($token, $eLessonOther), 'la leçon d\'un autre module est introuvable');
		$this->assertEquals(\NotExistsAction::class, $this->readModule($token, new Lesson(['id' => 999999999])), 'une leçon qui n\'existe pas aussi');

		$this->assertEquals(\DataAction::class, $this->executePage('formation/module/'.$token.'/fichier/'.$eAttachment['id'], [], 'GET')[0], 'le fichier d\'une leçon du module se télécharge');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('formation/module/'.$token.'/fichier/'.$eAttachmentOther['id'], [], 'GET')[0], 'celui d\'un autre module est introuvable');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('formation/module/'.$token.'/fichier/999999999', [], 'GET')[0], 'un fichier qui n\'existe pas aussi');

	}

	/**
	 * Un jeton faux rend l'introuvable, au visiteur comme au compte connecté, jamais une demande de
	 * connexion. Un format faux ne lit pas la base.
	 */
	public function testWrongToken(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eChapter, $eLesson] = $this->seedGroup();

		$token = $this->openLink($eChapter);

		$this->assertEquals(0, $this->countQueries(fn() => ChapterLib::getByToken('')), 'un jeton vide ne lit pas la base');
		$this->assertEquals(0, $this->countQueries(fn() => ChapterLib::getByToken(substr($token, 0, 29))), 'un jeton trop court non plus');
		$this->assertEquals(0, $this->countQueries(fn() => ChapterLib::getByToken(str_repeat('z', 30))), 'ni un jeton de 30 caractères non hexadécimaux');

		$tokensWrong = [
			'inconnu' => str_repeat('0', 30),
			'trop court' => substr($token, 0, 29),
			'trop long' => $token.'0',
			'non hexadécimal' => substr($token, 0, 29).'z',
		];

		foreach([
			'visiteur' => new \user\User(),
			'compte connecté' => $this->eUserReader,
		] as $who => $eUser) {

			$this->actAs($eUser);

			foreach($tokensWrong as $cause => $tokenWrong) {
				$this->assertEquals(\NotExistsAction::class, $this->readModule($tokenWrong, $eLesson), $who.', jeton '.$cause.' : la leçon est introuvable');
				$this->assertEquals(\NotExistsAction::class, $this->executePage('formation/module/'.$tokenWrong, [], 'GET')[0], $who.', jeton '.$cause.' : le module est introuvable');
			}

		}

		$this->assertEquals(0, Reading::model()->whereCourse($eCourse)->count(), 'aucune lecture écrite');
		$this->assertEquals($token, $this->getToken($eChapter), 'le jeton du module reste');

	}

	/**
	 * Le lien suit l'état de sa formation, relu à chaque requête : dépubliée ou fermée aux formations,
	 * elle ferme le lien sans l'effacer, et le même jeton rouvre le module quand elle revient.
	 */
	public function testCourseClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eChapter, $eLesson] = $this->seedGroup();

		$eAttachment = $this->upload($eLesson);

		$token = $this->openLink($eChapter);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdateStatus', ['id' => (string)$eCourse['id'], 'status' => Course::DRAFT]), 'la formation est dépubliée');

		$this->actAs(new \user\User());
		$this->assertEquals(\NotExistsAction::class, $this->readModule($token, $eLesson), 'dépubliée, le lien est fermé');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('formation/module/'.$token, [], 'GET')[0], 'l\'adresse du module aussi');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('formation/module/'.$token.'/fichier/'.$eAttachment['id'], [], 'GET')[0], 'et le fichier de la leçon');

		$this->actAs($this->eUserAdmin);
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdateStatus', ['id' => (string)$eCourse['id'], 'status' => Course::PUBLISHED]), 'la formation est republiée');

		$this->actAs(new \user\User());
		$this->assertTrue($this->readModule($token, $eLesson) instanceof \stdClass, 'republiée, le même jeton rouvre le module');
		$this->assertEquals(\DataAction::class, $this->executePage('formation/module/'.$token.'/fichier/'.$eAttachment['id'], [], 'GET')[0], 'et le fichier de la leçon');

		// Une formation de l'équipe suit l'interrupteur des formations, sans structure à fermer.
		$this->actAs($this->eUserAdmin);

		$eCourseTeam = $this->createCourse(new \structure\Structure(), Course::PUBLISHED, Course::PRIVATE);
		$eChapterTeam = $this->createChapter($eCourseTeam, 'Module de l\'équipe');
		$eLessonTeam = $this->createLessonWritten($eChapterTeam, 'Leçon de l\'équipe', 10);

		$tokenTeam = $this->openLink($eChapterTeam);

		$this->actAs(new \user\User());

		$activeInitial = LearningSetting::$active;
		LearningSetting::$active = FALSE;

		try {
			$this->assertEquals(\NotExistsAction::class, $this->readModule($tokenTeam, $eLessonTeam), 'formations fermées, le lien est fermé');
		} finally {
			LearningSetting::$active = $activeInitial;
		}

		$this->assertTrue($this->readModule($tokenTeam, $eLessonTeam) instanceof \stdClass, 'rouvertes, le même jeton rouvre le module');

	}

	/**
	 * Une formation en ligne de réseau passée en visio ferme le lien, et le rouvre repassée en ligne.
	 */
	public function testTypeChanged(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed();
		$eChapter = $this->createChapter($eCourse, 'Module du réseau');
		$eLesson = $this->createLessonWritten($eChapter, 'Leçon du réseau', 10);

		$token = $this->openLink($eChapter);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdateSettings', $this->settings($eCourse, Course::REMOTE)), 'la formation passe en visio');

		$this->actAs(new \user\User());
		$this->assertEquals(\NotExistsAction::class, $this->readModule($token, $eLesson), 'en visio, le lien est fermé');

		$this->actAs($this->eUserAdmin);
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdateSettings', $this->settings($eCourse, Course::ONLINE)), 'la formation repasse en ligne');

		$this->actAs(new \user\User());
		$this->assertTrue($this->readModule($token, $eLesson) instanceof \stdClass, 'en ligne, le même jeton rouvre le module');

	}

	/**
	 * Par le lien, le programme et la paire du bas de page s'arrêtent aux bords du module, alors que
	 * les modules voisins ont des leçons écrites, et rien ne propose de s'inscrire.
	 */
	public function testBounds(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eChapterBefore, $eLessonBefore] = $this->seedGroup();

		$eChapter = $this->createChapter($eCourse, 'Module du lien');
		$eLessonFirst = $this->createLessonWritten($eChapter, 'Première leçon du module', 10);
		$eLessonLast = $this->createLessonWritten($eChapter, 'Dernière leçon du module', 10);

		$eChapterAfter = $this->createChapter($eCourse, 'Module d\'après');
		$this->createLessonWritten($eChapterAfter, 'Leçon d\'après', 10);

		$token = $this->openLink($eChapter);

		$this->actAs($this->eUserReader);

		$dataCourse = $this->executeView('formation/lecon/'.$eLessonFirst['id'], []);

		if($this->assertDecorPresent($dataCourse instanceof \stdClass, 'le lecteur lit la formation par la promotion') === FALSE) {
			return;
		}

		$this->assertTrue($dataCourse->eLesson['eLessonPreviousWritten']->notEmpty(), 'par la formation, la première leçon du module a une précédente');

		$dataFirst = $this->readModule($token, $eLessonFirst);
		$dataLast = $this->readModule($token, $eLessonLast);

		$this->assertEquals([$eChapter['id']], $dataFirst->cChapter->getIds(), 'le programme se borne au module');
		$this->assertEquals(2, $dataFirst->eCourse['lessons'], 'et compte ses deux leçons');
		$this->assertTrue($dataFirst->eLesson['eLessonPreviousWritten']->empty(), 'rien avant la première leçon du module');
		$this->assertEquals($eLessonLast['id'], $dataFirst->eLesson['eLessonNextWritten']['id'], 'la suivante est dans le module');
		$this->assertEquals($eLessonFirst['id'], $dataLast->eLesson['eLessonPreviousWritten']['id'], 'la précédente aussi');
		$this->assertTrue($dataLast->eLesson['eLessonNextWritten']->empty(), 'rien après la dernière');

		$this->assertTrue($dataCourse->eCourse['acceptEnrollment'], 'par la formation, le lecteur non inscrit peut s\'inscrire');
		$this->assertFalse($dataFirst->eCourse['acceptEnrollment'], 'par le lien, rien ne le lui propose');
		$this->assertTrue($dataFirst->eCourse['eEnrollmentRequest']->empty(), 'ni ne lit sa demande');

	}

	/**
	 * L'inscrit arrivé par le lien suit le module : sa leçon déclarée s'écrit, son quiz posté avec le
	 * jeton réussit et redessine la colonne du module. Un jeton d'un autre module est refusé, sans
	 * que la réponse s'écrive.
	 */
	public function testEnrolled(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed();
		$eChapter = $this->createChapter($eCourse, 'Module du réseau');
		$eLessonDeclared = $this->createLessonWritten($eChapter, 'Leçon déclarée', 10);
		[$eLessonQuiz, $eQuestion] = $this->createQuiz($eChapter);

		$eChapterOther = $this->createChapter($eCourse, 'Un autre module');
		$this->createLessonWritten($eChapterOther, 'Leçon d\'un autre module', 10);

		$token = $this->openLink($eChapter);
		$tokenOther = $this->openLink($eChapterOther);

		$this->actAs($this->eUserReader);
		$this->enrollReader($eCourse);

		$data = $this->readModule($token, $eLessonDeclared);

		$this->assertTrue($data->eEnrollment->notEmpty(), 'l\'inscrit lit avec son inscription');
		$this->assertTrue($data->eCourse['canFollow'], 'et peut suivre la leçon');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/lesson:doDone', ['id' => (string)$eLessonDeclared['id']]), 'la leçon déclarée se déclare');
		$this->assertEquals(1, Progress::model()->whereUser($this->eUserReader)->whereLesson($eLessonDeclared)->count(), 'sa progression s\'écrit');

		$answer = [(string)$eQuestion['id'] => [(string)$eQuestion['cChoice']->first()['id']]];

		$this->assertEquals(\NotExistsAction::class, $this->executeView('learning/response:doAnswer', ['lesson' => (string)$eLessonQuiz['id'], 'answer' => $answer, 'token' => $tokenOther], 'POST'), 'le jeton d\'un autre module est refusé');
		$this->assertEquals(0, $this->countResponses($this->eUserReader, $eQuestion), 'sans réponse écrite');

		$this->assertEquals(\NotExistsAction::class, $this->executeView('learning/response:retry', ['lesson' => (string)$eLessonQuiz['id'], 'token' => $tokenOther]), 'comme sur une nouvelle tentative');

		$data = $this->executeView('learning/response:doAnswer', ['lesson' => (string)$eLessonQuiz['id'], 'answer' => $answer, 'token' => $token], 'POST');

		if($this->assertDecorPresent($data instanceof \stdClass, 'le quiz posté avec le jeton répond ('.(is_string($data) ? $data : 'vue').')') === FALSE) {
			return;
		}

		$this->assertTrue($data->passed, 'le quiz est réussi');
		$this->assertTrue($data->eChapterModule->is($eChapter), 'dans son module');
		$this->assertEquals([$eChapter['id']], $data->cChapter->getIds(), 'la colonne redessinée se borne au module');
		$this->assertEquals(1, $this->countResponses($this->eUserReader, $eQuestion), 'la réponse s\'écrit');

	}

	/**
	 * Un compte connecté qui lit la formation sans y être inscrit ne répond pas au quiz par le lien.
	 */
	public function testAnswerWithoutEnrollment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eChapter] = $this->seedGroup();
		[$eLessonQuiz, $eQuestion] = $this->createQuiz($eChapter);

		$token = $this->openLink($eChapter);

		$this->actAs($this->eUserReader);

		if($this->assertDecorPresent($this->getLesson($eLessonQuiz['id'])->assertRead(), 'le lecteur lit la formation par sa promotion') === FALSE) {
			return;
		}

		$answer = [(string)$eQuestion['id'] => [(string)$eQuestion['cChoice']->first()['id']]];

		$this->assertEquals(\NotAllowedAction::class, $this->executeView('learning/response:doAnswer', ['lesson' => (string)$eLessonQuiz['id'], 'answer' => $answer, 'token' => $token], 'POST'), 'sans inscription, la réponse est refusée');
		$this->assertEquals(0, $this->countResponses($this->eUserReader, $eQuestion), 'et rien ne s\'écrit');

	}

	/**
	 * Un inscrit dont la promotion ne lit plus la formation l'ouvre par le lien comme un visiteur :
	 * sans inscription dans la donnée préparée, sans progression, et sans séance de lecture. Tant que
	 * la promotion la lit, la même ouverture tient le journal.
	 */
	public function testEnrolledWithoutReading(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eChapter, $eLesson, $eSection] = $this->seedGroup();

		$token = $this->openLink($eChapter);

		EnrollmentLib::create(new Enrollment(['user' => $this->eUserReader, 'course' => $eCourse, 'structure' => new \structure\Structure()]));

		$this->actAs($this->eUserReader);

		$data = $this->readModule($token, $eLesson);

		$this->assertTrue($data->eEnrollment->notEmpty(), 'lue par la promotion, l\'inscription compte');
		$this->assertEquals(1, Reading::model()->whereCourse($eCourse)->whereUser($this->eUserReader)->count(), 'et la lecture s\'ouvre');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/lesson:doDone', ['id' => (string)$eLesson['id']]), 'le lecteur déclare la leçon suivie');

		$this->actAs($this->eUserAdmin);
		$this->share($eCourse, []);

		$this->actAs($this->eUserReader);
		$this->forgetMemoization();

		if($this->assertDecorPresent($this->getLesson($eLesson['id'])->assertRead() === FALSE, 'le partage retiré, le lecteur ne lit plus la formation') === FALSE) {
			return;
		}

		$data = $this->readModule($token, $eLesson);

		$this->assertTrue($data->eEnrollment->empty(), 'par le lien, l\'inscription ne compte plus');
		$this->assertEquals(0, $data->cProgress->count(), 'ni sa progression');
		$this->assertFalse($data->eCourse['canFollow'], 'il ne suit rien');
		$this->assertFalse($data->eLesson['reading'], 'et le journal de lecture n\'est pas tenu');
		$this->assertEquals(1, Reading::model()->whereCourse($eCourse)->whereUser($this->eUserReader)->count(), 'aucune séance de plus');

	}

	/**
	 * La copie d'une formation ne reprend pas le lien : le module copié naît sans jeton, et
	 * l'original garde le sien.
	 */
	public function testCopy(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eChapter] = $this->seedGroup();

		$token = $this->openLink($eChapter);

		$this->assertEquals(\RedirectAction::class, $this->executePage('learning/course:doDuplicate', ['id' => (string)$eCourse['id'], 'community' => (string)self::COMMUNITY_EDUCATION, 'name' => 'zzTest copie du lien'])[0], 'la duplication aboutit');

		$eCourseCopy = Course::model()
			->select(['id'])
			->whereCommunity(self::COMMUNITY_EDUCATION)
			->whereName('zzTest copie du lien')
			->get();

		if($this->assertDecorPresent($eCourseCopy->notEmpty(), 'la copie de la formation') === FALSE) {
			return;
		}

		$cChapterCopy = Chapter::model()
			->select(['id', 'token'])
			->whereCourse($eCourseCopy)
			->getCollection();

		$this->assertEquals(1, $cChapterCopy->count(), 'le module est copié');
		$this->assertEquals(NULL, $cChapterCopy->first()['token'], 'sans jeton');
		$this->assertEquals($token, $this->getToken($eChapter), 'l\'original garde le sien');

	}

	/**
	 * Une formation publiée du groupe G2, privée : un lecteur ne la lit que par sa promotion, qui la
	 * reçoit en partage. Un module, une leçon écrite.
	 */
	private function seedGroup(): array {

		$this->actAs($this->eUserAdmin);

		$eCommunity = $this->getCommunity(self::COMMUNITY_EDUCATION);

		$eCourse = $this->createCourse($eCommunity, Course::PUBLISHED, Course::PRIVATE);
		$eChapter = $this->createChapter($eCourse, 'Module du lien');
		$eLesson = $this->createLessonWritten($eChapter, 'Leçon du lien', 10);

		$eSection = $this->createSection($eCommunity, 'zzTest promotion du lien', [$this->eUserReader]);
		$this->share($eCourse, [$eSection['id'] => [\Clock::date(), NULL]]);

		$this->forgetMemoization();

		return [$this->getCourse($eCourse['id']), $this->getChapter($eChapter['id']), $this->getLesson($eLesson['id']), $eSection];

	}

	/**
	 * Le lien créé par l'auteur, par le chemin du panneau. Rend le jeton.
	 */
	private function openLink(Chapter $eChapter): string {

		$this->actAs($this->eUserAdmin);

		[$action] = $this->executePage('learning/chapter:doOpenLink', ['id' => (string)$eChapter['id']]);

		if($action !== \ViewAction::class) {
			throw new \Exception('lien refusé : '.$action);
		}

		return $this->getToken($eChapter);

	}

	private function getToken(Chapter $eChapter): ?string {
		return Chapter::model()->whereId($eChapter)->getValue('token');
	}

	private function readModule(string $token, Lesson $eLesson): \stdClass|string {
		return $this->executeView('formation/module/'.$token.'/lecon/'.$eLesson['id'], []);
	}

	/**
	 * Une leçon à quiz d'une question, notée à 100 %. Posée sans `build()` après sa question, comme
	 * le décor de `Quiz.t.php` : l'étape `Lesson::validation.questioned` refuserait le quiz publié
	 * avant que sa question existe.
	 */
	private function createQuiz(Chapter $eChapter): array {

		$eLesson = $this->createLessonWritten($eChapter, 'Leçon à quiz', 10);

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

		LessonLib::update($eLesson, ['validation', 'quizThreshold']);

		return [$this->getLesson($eLesson['id']), QuestionLib::getByLesson($eLesson)->first()];

	}

	private function countResponses(\user\User $eUser, Question $eQuestion): int {
		return Response::model()->whereUser($eUser)->whereQuestion($eQuestion)->count();
	}

	/**
	 * Les réglages de la formation tels que le panneau les poste, avec le type à poser.
	 */
	private function settings(Course $eCourse, string $type): array {

		return [
			'id' => (string)$eCourse['id'],
			'name' => $eCourse['name'],
			'summary' => 'Une formation du décor de test.',
			'theme' => (string)$this->eTheme['id'],
			'level' => (string)$this->eLevel['id'],
			'type' => $type,
		];

	}

	/**
	 * Un PDF déposé sur la leçon par le chemin de `doUpload`, effacé du stockage en fin de test.
	 */
	private function upload(Lesson $eLesson): Attachment {

		$fw = new \FailWatch();

		$eAttachment = new Attachment([
			'lesson' => $eLesson,
			'course' => $eLesson['course'],
		]);

		$eAttachment->build(AttachmentLib::getPropertiesCreate(), [
			'name' => AttachmentLib::getNameByFilename('Plan.pdf')
		], new \PropertyList('create'));

		AttachmentLib::upload($eAttachment, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('dépôt refusé : '.json_encode($fw->get())));

		$this->hashesStored[] = $eAttachment['hash'];

		return $eAttachment;

	}

}
?>
