<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * L'encadrement des dates (chantier rôles des encadrants, lot 4) : un rôle du réseau en encadrement
 * (`Role::LIMITED`) lit les inscrits d'une date, les exporte, pointe les présents, pose et envoie le
 * lien de la visio, sur les seules formations qu'une fiche active de son compte encadre
 * (`Course::canRunDates()`). Il ne modifie ni le contenu ni les dates. Seule l'équipe l'ajoute aux
 * encadrants d'une formation ; il rejoint la fiche que le réseau a saisie à son adresse.
 *
 * Décor : le réseau G3, où le compte `USER_ADMIN` est conseiller (`LearningNetworkFixtureTest`), une
 * formation en visio ouverte aux membres, et des comptes fictifs dont le conseiller saisit les fiches
 * à leur adresse vérifiée, qui les lie aux comptes. Tout s'écrit dans la transaction du test.
 *
 * Lancement : dev/test package=learning file=CourseRunDates
 */
class CourseRunDatesTest extends LearningDateFixtureTest {

	const EMAIL_RUNNER = 'zztest.encadrant-l4@example.org';
	const EMAIL_OTHER = 'zztest.encadrant-autre-l4@example.org';
	const EMAIL_JOIN = 'zztest.rejoint-g201@example.org';
	const EMAIL_JOIN_MEMBER = 'zztest.rejoint-membre-g201@example.org';

	private \user\User $eUserRunner;
	private \user\User $eUserOther;
	private \user\User $eUserFull;
	private \user\User $eUserMember;
	private \structure\Role $eRoleLimited;
	private Supervisor $eSupervisorRunner;
	private Supervisor $eSupervisorOther;
	private ?int $structureSubscriptionInitial;

	/**
	 * G3 tient le temps du test la place du réseau dont les rôles règlent les formations
	 * (`Structure::acceptLearningRoles()`) : en dev, ce réseau n'est pas celui du décor, et
	 * `createRole()` n'y construirait pas le droit `learning`.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->structureSubscriptionInitial = LearningSetting::$structureSubscription;
		LearningSetting::$structureSubscription = self::COMMUNITY_NETWORK;

	}

	public function tearDown(): void {

		LearningSetting::$structureSubscription = $this->structureSubscriptionInitial;

		parent::tearDown();

		// Le cache des rôles vit dans redis, hors de la transaction : un rôle créé par le test y resterait.
		\structure\RoleLib::deleteCache(new \structure\Structure(['id' => self::COMMUNITY_NETWORK]));

	}

	/**
	 * Chaque geste de l'encadrement, pour chaque personne : le conseiller et le rôle au droit entier
	 * font tout, l'encadrant de la formation lit, exporte, pose et envoie le lien sans écrire la date,
	 * l'encadrant d'une autre formation, le membre et le non-membre ne font rien.
	 */
	public function testMatrix(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedRun();

		foreach([
			'conseiller' => [$this->eUserAdmin, TRUE, TRUE],
			'rôle au droit entier' => [$this->eUserFull, TRUE, TRUE],
			'encadrant de la formation' => [$this->eUserRunner, TRUE, FALSE],
			'encadrant d\'une autre formation' => [$this->eUserOther, FALSE, FALSE],
			'membre' => [$this->eUserMember, FALSE, FALSE],
			'non-membre' => [$this->eUserReader, FALSE, FALSE],
		] as $who => [$eUser, $run, $write]) {

			$this->actAs($eUser);

			$this->assertEquals($run, $this->getCourse($eCourse['id'])->canRunDates(), $who.' : encadre les dates');
			$this->assertEquals($write, $this->getCourse($eCourse['id'])->canWrite(), $who.' : écrit la formation');

			$data = $this->executeView('formation/date/'.$eDate['id'], ['id' => (string)$eDate['id']]);
			$this->assertEquals($run, $data instanceof \stdClass, $who.' : lit les inscrits ('.(is_string($data) ? $data : 'vue').')');

			if($data instanceof \stdClass) {
				$this->assertEquals($write, $data->eDate['canWrite'], $who.' : la liste montre les gestes d\'écriture');
			}

			// L'export porte les adresses et les téléphones des inscrits : il reste à l'équipe (décidé le 2026-12-10).
			$this->assertEquals($write ? \CsvAction::class : \NotAllowedAction::class, $this->executePage('learning/dateEnrollment:export', ['id' => (string)$eDate['id']], 'GET')[0], $who.' : exporte les inscrits');
			$this->assertEquals($run ? \ViewAction::class : \NotAllowedAction::class, $this->executePage('learning/date:sendLink', ['id' => (string)$eDate['id']], 'GET')[0], $who.' : ouvre l\'envoi du lien');
			$this->assertEquals($run ? \ViewAction::class : \NotAllowedAction::class, $this->executePage('learning/date:updateLink', ['id' => (string)$eDate['id']], 'GET')[0], $who.' : ouvre le lien de la visio');
			$this->assertEquals($write ? \ViewAction::class : \NotAllowedAction::class, $this->executePage('learning/date:update', ['id' => (string)$eDate['id']], 'GET')[0], $who.' : ouvre la modification de la date');

			$link = 'https://visio.example.org/zztest-'.$eUser['id'];

			$this->assertEquals($run ? \ReloadAction::class : \NotAllowedAction::class, $this->executePage('learning/date:doUpdateLink', [
				'id' => (string)$eDate['id'],
				'link' => $link,
				'sharedFolderUrl' => 'https://dossier.example.org/zztest',
				'seats' => '2'
			])[0], $who.' : change le lien de la visio');

			$eDateWritten = DateLib::getById($eDate['id']);

			if($run) {
				$this->assertEquals($link, $eDateWritten['link'], $who.' : le lien est écrit');
			} else {
				$this->assertTrue($eDateWritten['link'] !== $link, $who.' : rien d\'écrit');
			}

			$this->assertEquals(NULL, $eDateWritten['seats'], $who.' : le reste de la date ne se lit pas dans l\'envoi');

		}

	}

	/**
	 * L'encadrant de la formation, sans l'écrire, envoie le questionnaire de chaque date et n'en lit
	 * les réponses que lorsqu'il anime la date (`Date::canSupervise()`), que chaque page charge avec
	 * la date. Il pointe et s'envoie l'e-mail de test du questionnaire.
	 */
	public function testSupervisedDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDate] = $this->seedRun();

		// Les réponses libres se bornent aux dates que la personne anime, l'envoi reste à tout encadrant
		// (décidé le 2026-12-10).
		$this->actAs($this->eUserRunner);

		$eDateRead = $this->prepareDate($eDate);
		$this->assertTrue($eDateRead->canSendSurvey(), 'avant d\'animer la date, l\'encadrant envoie le questionnaire');
		$this->assertFalse($eDateRead->canReadSurvey(), 'sans en lire les réponses');

		$data = $this->executeView('formation/date/'.$eDate['id'], ['id' => (string)$eDate['id']]);

		if($this->assertTrue($data instanceof \stdClass, 'il lit les inscrits de la date') !== FALSE) {
			$this->assertEquals(FALSE, $data->eDate['canReadSurvey'], 'la liste ne montre pas les réponses');
		}

		$this->actAs($this->eUserAdmin);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doUpdateSupervisor', [
			'id' => (string)$eDate['id'],
			'supervisor' => (string)$this->eSupervisorRunner['id']
		]), 'le conseiller confie la date à l\'encadrant');

		$eDateEnrollment = $this->enrollConfirmed($eDate, $this->createPerson());

		$this->actAs($this->eUserRunner);

		$data = $this->executeView('formation/date/'.$eDate['id'], ['id' => (string)$eDate['id']]);
		$this->assertTrue($data instanceof \stdClass, 'il lit les inscrits de la date qu\'il anime ('.(is_string($data) ? $data : 'vue').')');

		if($data instanceof \stdClass) {
			$this->assertEquals(FALSE, $data->eDate['canWrite'], 'sans les gestes d\'écriture');
			$this->assertEquals(TRUE, $data->eDate['canReadSurvey'], 'avec les réponses au questionnaire, puisqu\'il l\'anime');
		}

		$this->assertTrue($this->prepareDate($eDate)->canReadSurvey(), 'il lit les réponses de la date qu\'il anime');

		$this->assertEquals(\ViewAction::class, $this->executePage('learning/date:doTestMail', ['id' => (string)$eDate['id'], 'type' => DateEnrollment::CUSTOMIZE_SURVEY])[0], 'il s\'envoie l\'e-mail de test du questionnaire');

		$this->moveDate($eDate, -2);
		$this->setClock(\Clock::date().' 14:30:00');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('learning/dateEnrollment:doAttend', ['id' => (string)$eDateEnrollment['id']]), 'il pointe');

	}

	/**
	 * La grille du suivi d'une formation en ligne s'ouvre, en lecture seule, à son encadrant au rôle
	 * d'encadrement (décidé le 2026-12-10), sans les demandes à confirmer, qui portent l'adresse
	 * e-mail. Ni l'encadrant sans ce rôle, ni celui d'une autre formation ne la lisent, et la vue d'une
	 * leçon, le journal et l'export restent à qui écrit la formation.
	 */
	public function testTrackOnline(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->seedRun();

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE);
		$this->addStaff($eCourse, $this->eSupervisorRunner);
		$this->addStaff($eCourse, $this->createSupervisor('zzTest Membre', 'zztest.encadrant-membre-l4@example.org'));

		// Une demande écrite telle que la pose l'inscription d'un réseau qui confirme, hors build() : il
		// n'y jugerait que la structure du compte, que le test laisse vide, et `EnrollmentLib::create()`
		// n'écrit qu'une inscription confirmée.
		$eEnrollmentRequested = new Enrollment([
			'user' => $this->createPerson(),
			'course' => $eCourse,
			'structure' => new \structure\Structure(),
			'status' => Enrollment::REQUESTED,
			'fundingRequested' => FALSE,
			'confirmedAt' => NULL
		]);

		Enrollment::model()->insert($eEnrollmentRequested);

		$track = fn() => $this->executeView('formation/'.$eCourse['id'].'/suivi', ['id' => (string)$eCourse['id']]);

		$data = $track();

		if($this->assertTrue($data instanceof \stdClass, 'le conseiller lit la grille ('.(is_string($data) ? $data : 'vue').')') !== FALSE) {
			$this->assertFalse($data->readOnly, 'et l\'écrit');
			$this->assertEquals(1, $data->cEnrollmentRequest->count(), 'avec la demande à confirmer');
		}

		$this->actAs($this->eUserRunner);

		$data = $track();

		if($this->assertTrue($data instanceof \stdClass, 'l\'encadrant de la formation lit la grille ('.(is_string($data) ? $data : 'vue').')') !== FALSE) {
			$this->assertTrue($data->readOnly, 'en lecture seule');
			$this->assertTrue($data->cEnrollmentRequest->empty(), 'sans les demandes à confirmer');
		}

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('learning/progress:export', ['id' => (string)$eCourse['id']], 'GET')[0], 'il n\'exporte pas le suivi');

		foreach([
			'encadrant sans le rôle d\'encadrement' => $this->eUserMember,
			'encadrant d\'une autre formation' => $this->eUserOther,
		] as $who => $eUser) {

			$this->actAs($eUser);
			$this->assertFalse($track() instanceof \stdClass, $who.' : la grille ne s\'ouvre pas');

		}

	}

	/**
	 * Le suivi d'une formation en ligne est l'onglet Stagiaires de l'éditeur, et la roue n'y mène plus
	 * (décidé le 2026-12-11). Le conseiller le lit sous la tête de l'éditeur, avec la prise en charge
	 * qu'un stagiaire confirmé a demandée. L'encadrant le lit en lecture seule : son écran, tel que la
	 * vue l'assemble, ne porte ni onglet, ni roue, ni adresse e-mail, ni téléphone, ni prise en charge,
	 * ni geste, et chaque geste qu'il posterait est refusé.
	 */
	public function testTrackTab(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourseDated] = $this->seedRun();

		$this->actAs($this->eUserAdmin);

		// Une formation à dates garde ses inscrits sous l'onglet Dates : pas d'onglet Stagiaires,
		// alors que le conseiller ouvrirait son suivi.
		$eCourseDatedEdition = $this->getEditionCourse($eCourseDated);
		$this->assertTrue($eCourseDatedEdition->assertTrack(), 'le conseiller ouvrirait le suivi de la formation à dates');
		$this->assertFalse(str_contains(new CourseUi()->getEditionLinks($eCourseDatedEdition, TRUE, 'details'), ProgressUi::urlTrack($eCourseDated)), 'une formation à dates n\'a pas d\'onglet Stagiaires');

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE);
		$this->addStaff($eCourse, $this->eSupervisorRunner);
		$eLesson = $this->createLessonWritten($this->createChapter($eCourse, 'zzTest module du suivi'), 'zzTest leçon du suivi', 10);

		$eUserFunded = $this->createPerson();

		// Le téléphone posé hors build() : le test veut une valeur à chercher dans l'écran, sans
		// passer par le formulaire du compte, que le suivi ne concerne pas.
		\user\User::model()->update($eUserFunded, ['phone' => '0611223344']);

		// Une inscription confirmée qui a demandé une prise en charge, et une demande qui attend,
		// écrites telles que les posent l'inscription puis la confirmation, hors build() : il n'y
		// jugerait que la structure du compte, et `EnrollmentLib::create()` ne choisit pas le statut.
		$eEnrollmentFunded = new Enrollment([
			'user' => $eUserFunded,
			'course' => $eCourse,
			'structure' => $this->eStructureFarm,
			'status' => Enrollment::CONFIRMED,
			'fundingRequested' => TRUE,
			'confirmedAt' => \Clock::datetime()
		]);

		Enrollment::model()->insert($eEnrollmentFunded);

		$eUserRequested = $this->createPerson();

		$eEnrollmentRequested = new Enrollment([
			'user' => $eUserRequested,
			'course' => $eCourse,
			'structure' => new \structure\Structure(),
			'status' => Enrollment::REQUESTED,
			'fundingRequested' => TRUE,
			'confirmedAt' => NULL
		]);

		Enrollment::model()->insert($eEnrollmentRequested);

		$url = ProgressUi::urlTrack($eCourse);
		$track = fn() => $this->executeView('formation/'.$eCourse['id'].'/suivi', ['id' => (string)$eCourse['id']]);

		// La roue, celle de l'éditeur et des listes, ne mène plus au suivi.
		$this->assertFalse(str_contains(new CourseUi()->getActions($this->getEditionCourse($eCourse)), $url), 'la roue ne mène plus au suivi');

		$data = $track();

		if($this->assertTrue($data instanceof \stdClass, 'le conseiller lit le suivi ('.(is_string($data) ? $data : 'vue').')') === FALSE) {
			return;
		}

		[$title, $tabs] = new ProgressUi()->getTrackHead($data->eCourse, $data->readOnly, $data->withDiffusion);

		$this->assertTrue(str_contains($tabs, 'href="'.$url.'"'), 'le suivi est un onglet de la rangée de l\'éditeur : '.$tabs);
		$this->assertTrue(str_contains($title, encode($eCourse['name'])), 'sous la tête de l\'éditeur');
		$this->assertTrue(str_contains(new CourseUi()->getEditionLinks($this->getEditionCourse($eCourse), TRUE, 'details'), 'href="'.$url.'"'), 'l\'onglet est aussi dans la rangée de l\'éditeur');

		$this->assertTrue($data->cUser[$eUserFunded['id']]['eEnrollment']['fundingRequested'], 'la prise en charge demandée voyage avec l\'inscription confirmée');
		$this->assertTrue(str_contains($this->renderTrack($data), s("{structure}, prise en charge demandée", ['structure' => encode($this->eStructureFarm['name'])])), 'et se dit sous le nom, à l\'équipe');

		$this->actAs($this->eUserRunner);

		$data = $track();

		if($this->assertTrue($data instanceof \stdClass, 'l\'encadrant lit le suivi ('.(is_string($data) ? $data : 'vue').')') === FALSE) {
			return;
		}

		[$title, $tabs] = new ProgressUi()->getTrackHead($data->eCourse, $data->readOnly, $data->withDiffusion);

		$this->assertEquals([ProgressUi::getTrackTitle($data->eCourse), ''], [$title, $tabs], 'l\'encadrant garde son titre, sans roue ni onglets');

		$screen = str_replace('<wbr>', '', $title.$tabs.$this->renderTrack($data));

		$this->assertTrue(str_contains($screen, encode($eUserFunded['firstName'])), 'l\'encadrant voit le stagiaire');

		foreach([
			'l\'adresse e-mail du stagiaire' => $eUserFunded['email'],
			'celle de la demande' => $eUserRequested['email'],
			'le téléphone' => '0611223344',
			'la prise en charge' => s("prise en charge demandée"),
			'un lien vers le journal' => '/learning/progress:journal',
			'un geste' => 'data-ajax',
			'une roue' => 'dropdown',
		] as $what => $search) {
			$this->assertFalse(str_contains(mb_strtolower($screen), mb_strtolower($search)), 'l\'écran de l\'encadrant ne porte pas '.$what);
		}

		foreach([
			'confirmer la demande' => ['learning/enrollment:doConfirm', ['id' => (string)$eEnrollmentRequested['id']], 'POST'],
			'ouvrir l\'annulation' => ['learning/enrollment:cancelByCommunity', ['id' => (string)$eEnrollmentRequested['id']], 'GET'],
			'annuler la demande' => ['learning/enrollment:doCancelByCommunity', ['id' => (string)$eEnrollmentRequested['id']], 'POST'],
			'constater une leçon' => ['learning/progress:doCheck', ['id' => (string)$eCourse['id'], 'lesson' => (string)$eLesson['id'], 'user' => (string)$eUserFunded['id']], 'POST'],
			'lire le journal' => ['learning/progress:journal', ['id' => (string)$eCourse['id'], 'user' => (string)$eUserFunded['id']], 'GET'],
		] as $what => [$path, $input, $method]) {
			$this->assertEquals(\NotAllowedAction::class, $this->executePage($path, $input, $method)[0], 'l\'encadrant ne peut pas '.$what);
		}

		$this->assertEquals(Enrollment::REQUESTED, Enrollment::model()->select(['status'])->whereId($eEnrollmentRequested['id'])->getValue('status'), 'la demande attend toujours');

	}

	/**
	 * La formation telle que l'éditeur la prépare pour sa tête, sous le compte en ligne.
	 */
	private function getEditionCourse(Course $eCourse): Course {

		$eCourseEdition = $this->getCourse($eCourse['id']);

		CourseLib::fillEditionHead($eCourseEdition);

		return $eCourseEdition;

	}

	/**
	 * Le corps du suivi, tel que la vue l'assemble (`progress.v.php`).
	 */
	private function renderTrack(\stdClass $data): string {

		return new EnrollmentUi()->getRequests($data->eCourse, $data->cEnrollmentRequest)
			.new ProgressUi()->getTrack($data->eStructure, $data->eCourse, $data->cChapter, $data->cSectionTrack, $data->eSectionTrack, $data->cUser, $data->eLesson, $data->eStructureTrack, $data->readOnly);

	}

	/**
	 * Le pointage d'une date finie suit le droit d'encadrer, la durée de la date reste à qui écrit la
	 * formation.
	 */
	public function testAttendance(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDate] = $this->seedRun();

		$eDateEnrollment = $this->enrollConfirmed($eDate, $this->createPerson());

		$this->moveDate($eDate, -2);
		$this->setClock(\Clock::date().' 14:30:00');

		$this->actAs($this->eUserOther);
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('learning/dateEnrollment:doAttend', ['id' => (string)$eDateEnrollment['id']]), 'l\'encadrant d\'une autre formation ne pointe pas');
		$this->assertEquals(NULL, $this->getLine($eDateEnrollment['id'])['attendedAt'], 'rien d\'écrit');

		$this->actAs($this->eUserRunner);
		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('learning/dateEnrollment:doAttend', ['id' => (string)$eDateEnrollment['id']]), 'l\'encadrant de la formation pointe');
		$this->assertTrue($this->getLine($eDateEnrollment['id'])['attendedAt'] !== NULL, 'la personne est présente');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('@module/learning/DateEnrollment/doQuick', ['id' => (string)$eDateEnrollment['id'], 'property' => 'attendedMinutes', 'attendedMinutes' => '2']), 'il corrige ses heures');
		$this->assertEquals(120, $this->getLine($eDateEnrollment['id'])['attendedMinutes'], 'deux heures');

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('@module/learning/Date/doQuick', ['id' => (string)$eDate['id'], 'property' => 'minutes', 'minutes' => '7'])[0], 'il ne change pas la durée de la date');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('learning/dateEnrollment:doUnattend', ['id' => (string)$eDateEnrollment['id']]), 'il dépointe');

	}

	/**
	 * L'e-mail de test du lien de la visio part du panneau d'envoi de l'encadrant ; les autres e-mails
	 * aux inscrits accompagnent des gestes qui écrivent la date, et lui restent fermés.
	 */
	public function testTestMail(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDate] = $this->seedRun();

		$this->actAs($this->eUserRunner);

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('learning/date:doTestMail', ['id' => (string)$eDate['id'], 'type' => DateEnrollment::CUSTOMIZE_DATE_CANCELED])[0], 'l\'e-mail d\'annulation reste fermé');

	}

	/**
	 * « Rejoindre les encadrants » (`supervisor:doJoin`) : le compte connecté après la saisie de sa
	 * fiche la prend dans le réseau posté, et dans lui seul. Le geste se refuse sans adresse vérifiée,
	 * sans le rôle d'encadrement, hors du réseau, sous une connexion « en tant que », et quand aucune
	 * fiche active du réseau, placée sur une formation, ne l'attend : rien ne s'écrit alors.
	 */
	public function testJoin(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedRun();

		$this->actAs($this->eUserAdmin);

		// La fiche se saisit avant que le compte existe : elle reste sans compte jusqu'à la connexion.
		$eSupervisorJoin = $this->createSupervisor('zzTest Rejoint', self::EMAIL_JOIN);
		$this->assertTrue($eSupervisorJoin['user']->empty(), 'décor : la fiche n\'a pas de compte');
		$this->addStaff($eCourse, $eSupervisorJoin);

		// Une fiche d'un autre réseau à la même adresse, écrite hors build() : le test veut une ligne
		// qu'aucun écran de ce réseau ne saisit.
		$eSupervisorElsewhere = new Supervisor([
			'community' => new \structure\Structure(['id' => \structure\FixtureLib::G2]),
			'name' => 'zzTest Ailleurs',
			'email' => self::EMAIL_JOIN,
			'user' => new \user\User(),
			'status' => Supervisor::ACTIVE
		]);
		Supervisor::model()->insert($eSupervisorElsewhere);

		$eUserJoin = $this->createUser(self::EMAIL_JOIN);

		$join = fn() => $this->executePage('learning/supervisor:doJoin', ['structure' => (string)$this->eStructureNetwork['id']]);
		$attached = fn(Supervisor $e) => Supervisor::model()->whereId($e['id'])->whereUser('!=', NULL)->exists();

		$this->actAs($eUserJoin);
		$this->assertEquals(\NotAllowedAction::class, $join()[0], 'hors du réseau, le geste se refuse');

		// Un simple membre du réseau, dont la fiche attend aussi : le rôle manque.
		$this->actAs($this->eUserAdmin);

		$eSupervisorMember = $this->createSupervisor('zzTest Membre', self::EMAIL_JOIN_MEMBER);
		$this->addStaff($eCourse, $eSupervisorMember);

		$eUserJoinMember = $this->createUser(self::EMAIL_JOIN_MEMBER);
		$this->join($eUserJoinMember, $this->eStructureNetwork, 'member');

		$this->actAs($eUserJoinMember);
		$this->assertEquals(\NotAllowedAction::class, $join()[0], 'sans le rôle d\'encadrement, le geste se refuse');
		$this->assertFalse($attached($eSupervisorMember), 'sa fiche reste sans compte');

		$this->actAs($this->eUserAdmin);
		$this->joinRole($eUserJoin, $this->eRoleLimited);

		// Le compte en ligne sans adresse vérifiée : la route lit le compte que la connexion tient.
		$eUserUnverified = clone $eUserJoin;
		$eUserUnverified['verified'] = FALSE;

		$this->actAs($eUserUnverified);
		$this->assertEquals(\NotAllowedAction::class, $join()[0], 'sans adresse vérifiée, le geste se refuse');

		$this->actAs($eUserJoin);
		\session\SessionLib::set('userOld', $this->eUserAdmin['id']);

		try {
			$this->assertEquals(\NotAllowedAction::class, $join()[0], 'sous une connexion « en tant que », le geste se refuse');
		} finally {
			\session\SessionLib::delete('userOld');
		}

		$this->assertFalse($attached($eSupervisorJoin), 'aucun refus n\'a écrit');

		$this->actAs($this->eUserRunner);
		$this->assertEquals(\NotAllowedAction::class, $join()[0], 'un encadrant sans fiche qui l\'attende n\'a rien à rejoindre');

		$this->actAs($eUserJoin);
		$this->assertFalse($this->getCourse($eCourse['id'])->canRunDates(), 'avant, il n\'encadre pas la formation');

		$this->assertEquals(\RedirectAction::class, $join()[0], 'il rejoint les encadrants');
		$this->assertTrue($attached($eSupervisorJoin), 'la fiche du réseau prend son compte');
		$this->assertFalse($attached($eSupervisorElsewhere), 'celle de l\'autre réseau reste sans compte');
		$this->assertTrue($this->getCourse($eCourse['id'])->canRunDates(), 'après, il encadre la formation');

		$this->assertEquals(\NotAllowedAction::class, $join()[0], 'une seconde fois, il n\'a plus rien à rejoindre');

	}

	/**
	 * Une fiche désactivée ne fait plus encadrer, et ne se rejoint pas.
	 */
	public function testJoinInactive(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedRun();

		$this->actAs($this->eUserAdmin);

		$eSupervisorJoin = $this->createSupervisor('zzTest Rejoint', self::EMAIL_JOIN);
		$this->addStaff($eCourse, $eSupervisorJoin);

		$eSupervisorJoin['status'] = Supervisor::INACTIVE;
		SupervisorLib::update($eSupervisorJoin, ['status']);

		$eUserJoin = $this->createUser(self::EMAIL_JOIN);
		$this->joinRole($eUserJoin, $this->eRoleLimited);

		$this->actAs($eUserJoin);
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('learning/supervisor:doJoin', ['structure' => (string)$this->eStructureNetwork['id']])[0], 'la fiche désactivée ne se rejoint pas');
		$this->assertFalse(Supervisor::model()->whereId($eSupervisorJoin['id'])->whereUser('!=', NULL)->exists(), 'rien d\'écrit');

	}

	/**
	 * Une fiche désactivée ne fait plus encadrer.
	 */
	public function testInactive(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedRun();

		$this->eSupervisorRunner['status'] = Supervisor::INACTIVE;
		SupervisorLib::update($this->eSupervisorRunner, ['status']);

		$this->actAs($this->eUserRunner);
		$this->assertFalse($this->getCourse($eCourse['id'])->canRunDates(), 'la fiche désactivée n\'encadre plus');

		// L'entrée « Formations » du réseau reste au rôle : sans fiche, les prochaines dates s'ouvrent,
		// sans inscrits.
		$data = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations/dates', ['id' => (string)$this->eStructureNetwork['id']]);

		if($data instanceof \stdClass === FALSE) {
			$this->assertTrue(FALSE, 'les prochaines dates s\'ouvrent sans fiche ('.$data.')');
			return;
		}

		$this->assertTrue($data->isRun, 'sans fiche, la vue d\'encadrement');

		$eDateRun = $this->findDate($data->ccDateRun, $eDate);

		$this->assertTrue($eDateRun->notEmpty(), 'sans fiche, la date reste listée');
		$this->assertFalse($eDateRun->notEmpty() and $eDateRun['course']['canRunDates'], 'sans fiche, pas d\'inscrits');

	}

	/**
	 * La tête des prochaines dates ne ramène à la liste des formations que si le réseau en montre une au
	 * compte (G197, bug 5) : sans formation publiée, cette liste renvoie l'encadrant aux prochaines
	 * dates, et le retour le ramènerait sur la même page.
	 */
	public function testBackToCourses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedRun();

		// Dépubliée sans `build()`, qui jugerait le passage au brouillon que la visibilité ne lit pas :
		// une formation publiée se montre aux membres sans partage (lot G202), et seule sa dépublication
		// la leur retire.
		$eCourse['status'] = Course::DRAFT;
		CourseLib::update($eCourse, ['status']);
		ShareLib::forgetNetworkCourses();

		$this->actAs($this->eUserRunner);

		$path = 'groupe/'.$this->eStructureNetwork['id'].'/formations';
		$input = ['id' => (string)$this->eStructureNetwork['id']];

		$this->assertEquals(\RedirectAction::class, $this->executeView($path, $input), 'rien de publié, la liste des formations renvoie l\'encadrant aux dates');

		$data = $this->executeView($path.'/dates', $input);
		$this->assertTrue($data instanceof \stdClass and $data->hasLearningShared === FALSE, 'rien de publié, les dates n\'ont pas de retour');

		$this->actAs($this->eUserAdmin);

		// Republiée de même.
		$eCourse['status'] = Course::PUBLISHED;
		CourseLib::update($eCourse, ['status']);
		ShareLib::forgetNetworkCourses();

		$this->actAs($this->eUserRunner);

		$this->assertTrue($this->executeView($path, $input) instanceof \stdClass, 'publiée, la liste des formations s\'ouvre');

		$data = $this->executeView($path.'/dates', $input);
		$this->assertTrue($data instanceof \stdClass and $data->hasLearningShared, 'publiée, les dates y ramènent');

		$this->actAs($this->eUserAdmin);

	}

	/**
	 * Les prochaines dates de l'encadrant : celles qu'il encadre mènent à leurs inscrits, celles des
	 * autres formations publiées proposent de s'ajouter. Le membre garde sa vue.
	 */
	public function testCalendar(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedRun();

		$this->actAs($this->eUserRunner);

		$data = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations/dates', ['id' => (string)$this->eStructureNetwork['id']]);

		if($data instanceof \stdClass === FALSE) {
			$this->assertTrue(FALSE, 'le calendrier de l\'encadrant s\'ouvre ('.$data.')');
			return;
		}

		$this->assertFalse($data->isTeam, 'pas en vue d\'équipe');
		$this->assertTrue($data->isRun, 'en vue d\'encadrement');

		$eDateRun = $this->findDate($data->ccDateRun, $eDate);
		$this->assertTrue($eDateRun->notEmpty(), 'la date encadrée est listée');
		$this->assertTrue($eDateRun->notEmpty() and $eDateRun['course']['canRunDates'], 'elle mène aux inscrits');

		$this->actAs($this->eUserOther);

		$data = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations/dates', ['id' => (string)$this->eStructureNetwork['id']]);
		$eDateRun = ($data instanceof \stdClass) ? $this->findDate($data->ccDateRun, $eDate) : new Date();

		$this->assertTrue($eDateRun->notEmpty() and $eDateRun['course']['canRunDates'] === FALSE, 'l\'autre encadrant ne lit pas ses inscrits');
		$this->assertTrue($eDateRun->notEmpty() and $eDateRun['course']['readable'] === FALSE, 'sans lecture de la formation, sa rangée ne mène pas à sa fiche');

		$this->actAs($this->eUserMember);

		$data = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations/dates', ['id' => (string)$this->eStructureNetwork['id']]);
		$this->assertTrue($data instanceof \stdClass and $data->isRun === FALSE, 'le membre garde sa vue');

	}

	/**
	 * Les dates passées de l'encadrant, où il retrouve les inscrits des dates qu'il a encadrées : celles
	 * des formations dont il lit les inscrits, sans les dates annulées ni celles des autres encadrants.
	 */
	public function testPastDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedRun();

		$eDatePast = $this->createDate($eCourse, -3);

		$eDateCanceled = $this->createDate($eCourse, -6);

		// Sans la Lib ni build(), rien n'est posté : une annulation par la Lib préviendrait en plus les
		// inscrits d'une date que la transaction du test rend telle quelle.
		Date::model()->update($eDateCanceled, ['status' => Date::CANCELED]);

		$this->actAs($this->eUserRunner);

		$data = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations/dates', ['id' => (string)$this->eStructureNetwork['id']]);

		if($data instanceof \stdClass === FALSE) {
			$this->assertTrue(FALSE, 'le calendrier de l\'encadrant s\'ouvre ('.$data.')');
			return;
		}

		$this->assertTrue($this->findDate($data->ccDateRunPast, $eDatePast)->notEmpty(), 'la date passée qu\'il encadre est listée');
		$this->assertTrue($this->findDate($data->ccDateRunPast, $eDateCanceled)->empty(), 'la date annulée ne l\'est pas');
		$this->assertTrue($this->findDate($data->ccDateRun, $eDatePast)->empty(), 'la date passée ne reste pas dans les prochaines');

		$this->actAs($this->eUserOther);

		$data = $this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations/dates', ['id' => (string)$this->eStructureNetwork['id']]);
		$this->assertTrue($data instanceof \stdClass and $this->findDate($data->ccDateRunPast, $eDatePast)->empty(), 'l\'autre encadrant ne la voit pas');

	}

	/**
	 * L'accueil du réseau de l'encadrant : la prochaine date qu'il anime, et ses dernières inscriptions
	 * bornées aux formations qu'il encadre. L'autre encadrant n'y voit pas la date, le membre garde son
	 * accueil.
	 */
	public function testHome(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedRun();

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doUpdateSupervisor', [
			'id' => (string)$eDate['id'],
			'supervisor' => (string)$this->eSupervisorRunner['id']
		]), 'le conseiller confie la date à l\'encadrant');

		$data = $this->executeHome($this->eUserRunner);

		if($data instanceof \stdClass === FALSE) {
			$this->assertTrue(FALSE, 'l\'accueil de l\'encadrant s\'ouvre ('.$data.')');
			return;
		}

		$this->assertTrue($data->supervision !== NULL, 'en accueil d\'encadrement');
		$this->assertTrue($data->supervision['eDateNext']->is($eDate), 'la date qu\'il anime vient en premier');
		$this->assertTrue($data->cEnrollmentLast->find(fn(DateEnrollment|Enrollment $e) => (($e instanceof Enrollment) ? $e['course'] : $e['date']['course'])->is($eCourse) === FALSE)->empty(), 'ses dernières inscriptions viennent de ses formations');

		// Une formation en ligne qu'il encadre aussi, avec une demande d'inscription : seule l'équipe lit les
		// inscriptions en ligne, tant que leur ouverture à l'encadrant n'est pas décidée.
		$this->actAs($this->eUserAdmin);
		$eCourseOnline = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE);
		$this->addStaff($eCourseOnline, $this->eSupervisorRunner);

		$eEnrollment = new Enrollment([
			'user' => $this->createPerson(),
			'course' => $eCourseOnline,
			'structure' => new \structure\Structure(),
			'status' => Enrollment::REQUESTED,
			'fundingRequested' => FALSE,
			'createdAt' => \Clock::datetime(),
		]);

		// Sans `EnrollmentLib::create()`, qui lit le réglage d'inscription du réseau et met en file l'annonce à l'équipe :
		// le décor veut une demande en attente, un état que le produit atteint, et la page ne lit que son état et sa formation.
		Enrollment::model()->insert($eEnrollment);

		$isOnline = fn(DateEnrollment|Enrollment $e) => $e instanceof Enrollment and $e['course']->is($eCourseOnline);

		$data = $this->executeHome($this->eUserRunner);

		if($this->assertDecorPresent($data instanceof \stdClass and $data->supervision !== NULL, 'l\'accueil d\'encadrement, formation en ligne ajoutée') === FALSE) {
			return;
		}

		$this->assertTrue($data->cEnrollmentLast->find($isOnline)->empty(), 'l\'encadrant ne lit pas l\'inscription en ligne de la formation qu\'il encadre');
		$this->assertTrue($data->todo === NULL, 'ni ne compte sa demande, son accueil n\'ayant pas de « À faire »');

		$data = $this->executeHome($this->eUserAdmin);

		$this->assertTrue($data instanceof \stdClass and $data->cEnrollmentLast->find($isOnline)->count() === 1, 'l\'équipe lit l\'inscription en ligne');
		$this->assertTrue($data instanceof \stdClass and $data->todo !== NULL and $data->todo['requested'] !== NULL and $data->todo['requested']['cCourse']->offsetExists($eCourseOnline['id']), 'et compte sa demande dans « À faire »');

		$data = $this->executeHome($this->eUserOther);
		$this->assertTrue($data instanceof \stdClass and ($data->supervision === NULL or $data->supervision['eDateNext']->is($eDate) === FALSE), 'l\'autre encadrant n\'y voit pas la date');

		$data = $this->executeHome($this->eUserMember);
		$this->assertTrue($data instanceof \stdClass and $data->supervision === NULL, 'le membre garde son accueil');

	}

	/**
	 * Le rôle fixe Encadrant (`RoleLib::createSupervisor()`, décidé le 2026-12-05) donne ce que donnait le
	 * rôle sur mesure en encadrement, et rien de plus : il encadre les dates des seules formations où une
	 * fiche de son compte est encadrante, n'écrit ni la formation ni ses dates, n'administre pas le réseau,
	 * et reçoit l'accueil de l'encadrant et non celui de l'équipe.
	 */
	public function testSupervisorRole(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDate] = $this->seedRun();

		// Le rôle fixe n'existe que dans les réseaux créés après lui, ou repris par la migration : le test le
		// pose s'il manque, comme elle.
		\structure\RoleLib::createSupervisor($this->eStructureNetwork);

		$eUserSupervisor = $this->createUser('zztest.encadrant-fixe-l1@example.org');
		$this->join($eUserSupervisor, $this->eStructureNetwork, 'supervisor');

		$eSupervisor = $this->createSupervisor('zzTest Encadrant fixe', 'zztest.encadrant-fixe-l1@example.org');

		$this->actAs($eUserSupervisor);

		$eStructure = $this->getCommunity(self::COMMUNITY_NETWORK);

		$this->assertEquals('supervisor', $eStructure->getMember()['role']['fqn'], 'le compte porte le rôle fixe');
		$this->assertFalse($eStructure->getMember()->isStaff(), 'qui n\'est pas de l\'équipe du réseau');
		$this->assertFalse($this->getCourse($eCourse['id'])->canRunDates(), 'sans fiche encadrante sur la formation, il n\'en encadre pas les dates');

		$this->actAs($this->eUserAdmin);
		$this->addStaff($eCourse, $eSupervisor);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doUpdateSupervisor', [
			'id' => (string)$eDate['id'],
			'supervisor' => (string)$eSupervisor['id']
		]), 'le conseiller confie la date à l\'encadrant');

		$this->actAs($eUserSupervisor);

		$this->assertTrue($this->getCourse($eCourse['id'])->canRunDates(), 'sa fiche encadrante sur la formation lui en ouvre les dates');
		$this->assertFalse($this->getCourse($eCourse['id'])->canWrite(), 'il n\'écrit pas la formation');

		$data = $this->executeView('formation/date/'.$eDate['id'], ['id' => (string)$eDate['id']]);
		$this->assertTrue($data instanceof \stdClass, 'il lit les inscrits ('.(is_string($data) ? $data : 'vue').')');

		if($data instanceof \stdClass) {
			$this->assertEquals(FALSE, $data->eDate['canWrite'], 'sans les gestes d\'écriture');
		}

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('learning/date:update', ['id' => (string)$eDate['id']], 'GET')[0], 'il n\'ouvre pas la modification de la date');

		$eStructure = $this->getCommunity(self::COMMUNITY_NETWORK);

		$this->assertFalse($eStructure->canManage(), 'il n\'administre pas le réseau');
		$this->assertFalse(\structure\RoleLib::getCreateElement($eStructure)->canCreate(), 'ne crée pas de rôle');
		$this->assertFalse(new \structure\Invite(['structure' => $eStructure])->canCreate(), 'n\'invite pas');
		$this->assertFalse(CourseLib::getCreateElement($eStructure, Course::ONLINE)->canCreate(), 'ne crée pas de formation');

		$data = $this->executeHome($eUserSupervisor);

		if($data instanceof \stdClass === FALSE) {
			$this->assertTrue(FALSE, 'l\'accueil de l\'encadrant s\'ouvre ('.$data.')');
			return;
		}

		$this->assertTrue($data->supervision !== NULL, 'en accueil d\'encadrement');
		$this->assertTrue($data->supervision['eDateNext']->is($eDate), 'la date qu\'il anime vient en premier');
		$this->assertFalse($data->courseCreate, 'sans la création de formation de l\'équipe');

	}

	/**
	 * Un réseau dont les formations sont éteintes n'ouvre plus les inscrits à son encadrement.
	 */
	public function testLearningOff(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDate] = $this->seedRun();

		$this->setLearning(FALSE);

		$this->actAs($this->eUserRunner);

		$data = $this->executeView('formation/date/'.$eDate['id'], ['id' => (string)$eDate['id']]);
		$this->assertTrue($data instanceof \stdClass === FALSE, 'les inscrits ne s\'ouvrent pas');

		$this->setLearning(TRUE);

	}

	/**
	 * La formation en visio du décor, sa date et une personne confirmée, puis les comptes : un rôle au
	 * droit entier, deux en encadrement dont seul le premier encadre la formation, et un membre.
	 *
	 * @return array{0: Course, 1: Date}
	 */
	private function seedRun(): array {

		$eCourse = $this->seed(Course::REMOTE);
		$this->assertEquals([], $this->shareNetwork($eCourse), 'formation ouverte aux membres du réseau');
		$eCourse = $this->getCourse($eCourse['id']);

		$eDate = $this->createDate($eCourse, 5);
		$this->enrollConfirmed($eDate, $this->createPerson());

		$this->actAs($this->eUserAdmin);

		// Un rôle par décor : le cache des rôles du réseau ne connait que le premier créé dans le test.
		$this->eRoleLimited = $this->createRole(\structure\Role::LIMITED);

		$this->eUserRunner = $this->createUser(self::EMAIL_RUNNER);
		$this->joinRole($this->eUserRunner, $this->eRoleLimited);

		$this->eUserOther = $this->createUser(self::EMAIL_OTHER);
		$this->joinRole($this->eUserOther, $this->eRoleLimited);

		$this->eUserFull = $this->createUser('zztest.encadrant-complet-l4@example.org');
		$this->joinRole($this->eUserFull, $this->createRole(\structure\Role::FULL));

		$this->eUserMember = $this->createUser('zztest.encadrant-membre-l4@example.org');
		$this->join($this->eUserMember, $this->eStructureNetwork, 'member');

		$this->eSupervisorRunner = $this->createSupervisor('zzTest Encadrant', self::EMAIL_RUNNER);
		$this->assertEquals($this->eUserRunner['id'], $this->eSupervisorRunner['user']['id'], 'la fiche est liée au compte par son adresse vérifiée');

		$this->eSupervisorOther = $this->createSupervisor('zzTest Autre', self::EMAIL_OTHER);

		$this->addStaff($eCourse, $this->eSupervisorRunner);

		return [$eCourse, $eDate];

	}

	/**
	 * L'accueil du réseau joué pour `$eUser`, comme `executeView()`, avec le compte en ligne que la page
	 * de l'accueil lit sur `$data` et qu'aucune autre route du package ne demande.
	 */
	private function executeHome(\user\User $eUser): \stdClass|string {

		$this->actAs($eUser);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		$input = ['id' => (string)$this->eStructureNetwork['id']];
		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$input, [], $input];

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		try {
			\Page::execute(\Route::getCompatiblePages('groupe/'.$this->eStructureNetwork['id']), $data);
			return 'aucune action';
		} catch(\ViewAction) {
			return $data;
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	private function findDate(\Collection $ccDate, Date $eDate): Date {

		foreach($ccDate as $cDate) {

			$cDateFound = $cDate->find(fn(Date $eDateListed) => $eDateListed->is($eDate));

			if($cDateFound->notEmpty()) {
				return $cDateFound->first();
			}

		}

		return new Date();

	}

	private function createSupervisor(string $name, string $email): Supervisor {

		$result = $this->executePage('learning/supervisor:doCreate', [
			'community' => (string)$this->eStructureNetwork['id'],
			'name' => $name,
			'role' => 'formateur',
			'description' => '',
			'email' => $email,
			'handicap' => '0',
			'contact' => '0'
		]);
		$this->assertEquals([\ReloadAction::class, NULL], $result, 'la fiche '.$name.' est saisie');

		return Supervisor::model()
			->select(Supervisor::getSelection())
			->whereCommunity($this->eStructureNetwork)
			->whereEmail($email)
			->sort(['id' => SORT_ASC])
			->get();

	}

	private function addStaff(Course $eCourse, Supervisor $eSupervisor): void {

		$result = $this->executePage('learning/staff:doCreate', [
			'course' => (string)$eCourse['id'],
			'source' => 'pick',
			'supervisor' => (string)$eSupervisor['id'],
			'role' => 'formateur',
			'contact' => '0'
		]);
		$this->assertEquals([\ReloadAction::class, NULL], $result, 'la fiche '.$eSupervisor['id'].' est rattachée à la formation');

	}

	/**
	 * Un rôle de réseau sans `fqn`, au droit donné, comme l'écran des rôles le crée.
	 */
	private function createRole(string $learning): \structure\Role {

		$eRole = \structure\RoleLib::getCreateElement($this->eStructureNetwork);

		$fw = new \FailWatch();

		$eRole->build(\structure\RoleLib::getPropertiesCreate()($eRole), ['name' => 'zzTest '.$learning, 'learning' => $learning], new \PropertyList('create'));

		$fw->validate();

		\structure\RoleLib::create($eRole);

		return $eRole;

	}

	private function joinRole(\user\User $eUser, \structure\Role $eRole): void {

		// Hors build(), comme le pose InviteLib::accept() : un membre entre par une invitation, aucun
		// formulaire ne le construit.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $this->eStructureNetwork,
			'role' => $eRole,
			'status' => \structure\Member::IN
		]));

	}

	/**
	 * Le décor bascule la fonctionnalité du réseau par le Lib, sans `build()` : la valeur est celle que
	 * le test veut, le refus d'éteindre se juge dans `CommunityFeature.t.php`.
	 */
	private function setLearning(bool $value): void {

		$eFeature = \structure\FeatureLib::readByStructure($this->eStructureNetwork);
		$eFeature['hasCommunityLearning'] = $value;

		\structure\FeatureLib::update($eFeature, ['hasCommunityLearning']);

		\structure\FeatureLib::forgetAll();

	}

}
?>
