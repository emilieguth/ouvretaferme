<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * La file « À faire » de l'accueil d'un réseau (`NetworkHomeLib::getTodo()`) : les demandes à
 * confirmer, la liste d'attente, les brouillons datés et les avis à lire des seules formations
 * du réseau, les questionnaires de satisfaction à envoyer, et les invitations sans réponse pour
 * l'administrateur seul. Que l'adhérent n'en reçoive aucune ligne est éprouvé par la page, dans
 * `base/structure/test/CommunityDashboard.t.php`.
 *
 * Le réseau est G3 du décor, l'autre réseau G4 : une ligne écrite chez l'un ne se lit jamais
 * chez l'autre. Chaque absence part d'une ligne que la lecture rend ailleurs, pour dire quelque chose.
 *
 * Lancement : dev/test package=learning file=NetworkHome
 */
class NetworkHomeTest extends LearningDateFixtureTest {

	public function testTodoLines(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$read = fn(): array => NetworkHomeLib::getTodo(CourseLib::getByCommunity($this->eStructureNetwork), new \Collection(), 0, FALSE);

		$todo = $read();

		if($this->assertDecorPresent(
			$todo['requested'] === NULL and $todo['waiting'] === NULL and $todo['cCourseDraft']->empty() and $todo['reviews'] === NULL,
			'le réseau '.self::COMMUNITY_NETWORK.' part sans rien à faire'
		) === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 5);
		$this->enrollRequested($eDate, $this->createPerson());
		$this->enrollRequested($eDate, $this->createPerson());

		$todo = $read();

		$this->assertEquals(2, $todo['requested']['count'], 'deux demandes à confirmer');
		$this->assertEquals([$eCourse['id']], $todo['requested']['cCourse']->getIds(), 'sur la formation du réseau');
		$this->assertTrue($todo['requested']['eDate']->is($eDate), 'et une seule date, que le geste ouvre');

		$eDateOther = $this->createDate($eCourse, 7);
		$this->enrollRequested($eDateOther, $this->createPerson());

		$todo = $read();

		$this->assertEquals(3, $todo['requested']['count'], 'trois demandes sur deux dates');
		$this->assertTrue($todo['requested']['eDate']->empty(), 'plus de date unique : le geste ouvre la liste des dates');

		// Posé sans `build()`, qui borne `seats` à un entier d'au moins 1 : la valeur est dans la borne,
		// et le décor veut une date pleine à la première ligne.
		$eDateFull = $this->createDate($eCourse, 9);
		$eDateFull['seats'] = 1;
		DateLib::update($eDateFull, ['seats']);

		$this->enrollConfirmed($eDateFull, $this->createPerson());
		$eDateEnrollmentWaiting = $this->enroll($eDateFull, $this->createPerson());

		if($this->assertDecorPresent($eDateEnrollmentWaiting['status'] === DateEnrollment::WAITING, 'une seconde ligne sur une date d\'une place part en liste d\'attente') === FALSE) {
			return;
		}

		$todo = $read();

		$this->assertEquals(1, $todo['waiting']['count'], 'une personne en liste d\'attente');
		$this->assertTrue($todo['waiting']['eDate']->is($eDateFull), 'sur la date pleine');
		$this->assertEquals(3, $todo['requested']['count'], 'la ligne confirmée n\'est pas une demande');

		$this->moveDate($eDate, -1);

		$this->assertEquals(1, $read()['requested']['count'], 'une date passée sort ses demandes');

		$eCourseDraft = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE, type: Course::ONSITE);

		$this->assertTrue($read()['cCourseDraft']->empty(), 'un brouillon sans date n\'est pas à publier');

		$this->createDate($eCourseDraft, 12);
		$this->createDate($eCourseDraft, 14);

		$cCourseDraft = $read()['cCourseDraft'];

		$this->assertEquals([$eCourseDraft['id']], $cCourseDraft->getIds(), 'un brouillon daté est à publier, la formation publiée non');
		$this->assertEquals([2, $this->day(12).' 09:00:00'], [$cCourseDraft->first()['dates'], $cCourseDraft->first()['firstStartAt']], 'avec ses dates et la plus proche');

		$eReview = $this->review($eCourse);

		$this->assertEquals([1, [$eCourse['id']]], [$read()['reviews']['count'], $read()['reviews']['cCourse']->getIds()], 'un avis à lire');

		// Posé sans `build()`, qui n'a rien à vérifier d'une date de lecture : la boite des avis la pose
		// à l'heure de l'horloge, comme ici.
		$eReview['readAt'] = \Clock::datetime();
		ReviewLib::update($eReview, ['readAt']);

		$this->assertTrue($read()['reviews'] === NULL, 'un avis lu n\'est plus à lire');

	}

	/**
	 * Les lignes d'un autre réseau ne se lisent pas : la file se borne aux formations que la page
	 * passe, celles du réseau affiché.
	 */
	public function testNetworkBound(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Les formations et les dates s'écrivent au nom du compte connecté (`createdBy`).
		$this->actAs($this->eUserAdmin);

		$eStructureOther = $this->getCommunity(\structure\FixtureLib::G4);

		if($this->assertDecorPresent($eStructureOther->notEmpty() and $eStructureOther->isNetwork(), 'le réseau G4 du décor') === FALSE) {
			return;
		}

		$readOwn = fn(): array => NetworkHomeLib::getTodo(CourseLib::getByCommunity($this->eStructureNetwork), new \Collection(), 0, TRUE);
		$requestedOwn = ($readOwn()['requested'] === NULL) ? 0 : $readOwn()['requested']['count'];
		$draftsOwn = $readOwn()['cCourseDraft']->getIds();

		$eCourseOther = $this->createCourse($eStructureOther, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$eDateOther = $this->createDate($eCourseOther, 5);
		$eDateEnrollmentOther = $this->enroll($eDateOther, $this->createPerson());

		$eCourseOtherDraft = $this->createCourse($eStructureOther, Course::DRAFT, Course::PRIVATE, type: Course::ONSITE);
		$this->createDate($eCourseOtherDraft, 6);

		$this->review($eCourseOther);

		$todoOther = NetworkHomeLib::getTodo(CourseLib::getByCommunity($eStructureOther), new \Collection(), 0, TRUE);

		if($this->assertDecorPresent(
			in_array($eDateEnrollmentOther['status'], [DateEnrollment::REQUESTED, DateEnrollment::WAITING]) and
			$todoOther['cCourseDraft']->offsetExists($eCourseOtherDraft['id']) and
			$todoOther['reviews'] !== NULL,
			'l\'autre réseau lit sa ligne en attente, son brouillon daté et son avis'
		) === FALSE) {
			return;
		}

		$todo = $readOwn();

		$this->assertEquals($requestedOwn, ($todo['requested'] === NULL) ? 0 : $todo['requested']['count'], 'aucune demande de l\'autre réseau');
		$this->assertTrue($todo['waiting'] === NULL or $todo['waiting']['cCourse']->offsetExists($eCourseOther['id']) === FALSE, 'ni sa liste d\'attente');
		$this->assertEquals($draftsOwn, $todo['cCourseDraft']->getIds(), 'ni son brouillon');
		$this->assertTrue($todo['reviews'] === NULL or $todo['reviews']['cCourse']->offsetExists($eCourseOther['id']) === FALSE, 'ni son avis');

	}

	/**
	 * La ligne des invitations est à l'administrateur, qui peut inviter et renvoyer : le conseiller
	 * ne la reçoit pas, même avec des invitations en cours.
	 */
	public function testInvitesByRole(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$cCourse = CourseLib::getByCommunity($this->eStructureNetwork);

		$eInviteOldest = new \structure\Invite(['id' => 1, 'createdAt' => \Clock::datetime()]);
		$cInvite = new \Collection([1 => $eInviteOldest, 2 => new \structure\Invite(['id' => 2, 'createdAt' => \Clock::datetime()])]);

		$invites = NetworkHomeLib::getTodo($cCourse, $cInvite, 2, TRUE)['invites'];

		$this->assertEquals(2, $invites['count'], 'l\'administrateur reçoit les deux invitations');
		$this->assertTrue($invites['eInvite'] === $eInviteOldest, 'avec la plus ancienne, la première de la tuile « Membres »');
		$this->assertFalse($invites['resend'], 'qui ne se renvoie pas d\'ici quand elles sont plusieurs');

		$this->assertTrue(NetworkHomeLib::getTodo($cCourse, $cInvite, 2, FALSE)['invites'] === NULL, 'le conseiller ne reçoit pas la ligne');
		$this->assertTrue(NetworkHomeLib::getTodo($cCourse, new \Collection(), 0, TRUE)['invites'] === NULL, 'l\'administrateur sans invitation non plus');

	}

	/**
	 * L'échelle du graphique des dates à venir (`NetworkHomeLib::getChart()`), sur des dates posées en
	 * mémoire : les places de la plupart des dates, la plus forte part d'inscrits, et les jours de
	 * l'axe. Une date sans plafond ne compte ni pour les places ni pour la part.
	 */
	public function testChart(): void {

		$date = fn(int $id, string $day, ?int $seats, int $taken): Date => new Date(['id' => $id, 'startAt' => $day.' 09:00:00', 'seats' => $seats, 'taken' => $taken]);

		$chart = NetworkHomeLib::getChart(new \Collection([
			1 => $date(1, '2026-12-02', 30, 33),
			2 => $date(2, '2026-12-10', 20, 7),
			3 => $date(3, '2026-12-10', 30, 24),
			4 => $date(4, '2026-12-14', NULL, 90),
			5 => $date(5, '2027-01-05', 30, 30),
		]));

		$this->assertEquals(30, $chart['seats'], 'les places de la plupart des dates');
		$this->assertEquals(1.1, round($chart['max'], 4), 'la plus forte part, 33 sur 30, la date sans plafond écartée');
		$this->assertEquals(['2026-12-02' => 1, '2026-12-10' => 2, '2027-01-05' => 1], $chart['days'], 'deux dates du même jour sous un seul libellé, dans l\'ordre du calendrier, et la date sans plafond hors de l\'axe');

		$chartUnder = NetworkHomeLib::getChart(new \Collection([1 => $date(1, '2026-12-03', 20, 18), 2 => $date(2, '2026-12-07', 30, 12)]));

		$this->assertEquals(1.0, $chartUnder['max'], 'sous les places, la hauteur reste celle des places');
		$this->assertEquals(20, $chartUnder['seats'], 'à égalité, les places de la date la plus proche');

		$this->assertTrue(NetworkHomeLib::getChart(new \Collection([1 => $date(1, '2026-12-03', NULL, 4)]))['seats'] === NULL, 'sans aucun plafond, pas de places, donc pas de graphique');

	}

	/**
	 * L'écart des places prises aux places, demandes comprises : le nombre en trop au-delà, zéro pile
	 * plein, négatif tant qu'il en reste, `NULL` sans plafond.
	 */
	public function testOver(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 5);

		$this->enrollConfirmed($eDate, $this->createPerson());
		$this->enrollConfirmed($eDate, $this->createPerson());
		$this->enrollRequested($eDate, $this->createPerson());

		$over = function(?int $seats) use($eDate): ?int {

			// Posé sans `build()`, qui borne `seats` à un entier d'au moins 1 ou à `NULL` : chaque valeur
			// est dans la borne, et le test fait varier les places d'une même date.
			$eDate['seats'] = $seats;
			DateLib::update($eDate, ['seats']);

			$cDate = new \Collection([$eDate['id'] => new Date(['id' => $eDate['id'], 'seats' => $seats])]);
			DateEnrollmentLib::fillCounts($cDate);

			return $cDate[$eDate['id']]['over'];

		};

		$this->assertEquals(1, $over(2), 'trois places prises, demande comprise, pour deux places');
		$this->assertEquals(0, $over(3), 'pile pleine');
		$this->assertEquals(-2, $over(5), 'deux places encore libres');
		$this->assertTrue($over(NULL) === NULL, 'sans plafond, pas d\'écart');

	}

	/**
	 * Le questionnaire de satisfaction à envoyer, une ligne par date (`cDateSurvey`) : du dernier jour
	 * de la date, l'envoi étant permis dès le premier (`Date::acceptSendSurvey()`), jusqu'au cinquième
	 * jour après sa fin (`DateLib::SURVEY_TODO_DAYS`), tant qu'il n'est pas parti, que la formation a
	 * des questions et que la date n'est pas annulée.
	 */
	public function testSurveyTodo(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 2);
		$this->enrollConfirmed($eDate, $this->createPerson());
		$this->enrollConfirmed($eDate, $this->createPerson());

		// Sur deux jours, pour que son premier jour, où l'envoi est déjà permis, n'ait pas encore de ligne.
		$eDate = $this->extendDate($eDate, 3);

		// Une seconde date sur le dernier jour de la première, écrite avant que le test ne déplace l'horloge, qu'une inscription
		// sur une date passée refuserait.
		$eDateSent = $this->createDate($eCourse, 3);
		$this->enrollConfirmed($eDateSent, $this->createPerson());

		$startedAt = $this->day(2);

		// L'envoi revient à l'administrateur du réseau ou à l'encadrant de la date
		// (`Date::canSendSurvey()`) : le compte du décor n'y est que conseiller.
		$eUserManager = $this->createPerson();
		$this->join($eUserManager, $this->eStructureNetwork);

		$survey = function(string $day, \user\User $eUser = new \user\User()) use($eUserManager): array {

			$eUserOnline = \user\ConnectionLib::getOnline();

			$this->setClock($day.' 12:00:00');
			$this->actAs($eUser->empty() ? $eUserManager : $eUser);

			$todo = NetworkHomeLib::getTodo(CourseLib::getByCommunity($this->eStructureNetwork), new \Collection(), 0, TRUE);

			$this->actAs($eUserOnline);

			return $todo['cDateSurvey']->getColumn('id');

		};

		if($this->assertDecorPresent(EnrollmentQuestionLib::getSurveyByCourse($eCourse)->empty(), 'le réseau '.self::COMMUNITY_NETWORK.' part sans question de satisfaction') === FALSE) {
			return;
		}

		$this->assertEquals([], $survey($startedAt), 'sans question, rien à envoyer');

		$this->postSurveyQuestion('zzTest satisfaction', EnrollmentQuestion::SCALE, extra: ['scaleLow' => 'Pas du tout', 'scaleHigh' => 'Tout à fait']);

		$shift = fn(int $days): string => date('Y-m-d', strtotime($startedAt.' '.sprintf('%+d', $days).' DAY'));

		$this->assertEquals([], $survey($shift(-1)), 'la veille de la date, l\'envoi n\'est pas encore permis');
		$this->assertEquals([], $survey($startedAt), 'le premier jour, l\'envoi est permis mais la formation n\'est pas finie');
		$this->assertEquals([$eDate['id'], $eDateSent['id']], $survey($shift(1)), 'le dernier jour, la ligne vient, la première date finie d\'abord');
		$this->assertEquals([$eDate['id'], $eDateSent['id']], $survey($shift(6)), 'le cinquième jour après la fin, la ligne reste');
		$this->assertEquals([], $survey($shift(7)), 'le sixième jour après la fin, elle part');
		$this->assertEquals([], $survey($shift(1), $this->eUserAdmin), 'un conseiller du réseau, qui ne peut pas l\'envoyer, n\'a pas de ligne');

		DateLib::sendSurvey($this->prepareDate($eDateSent));

		$this->assertEquals([$eDate['id']], $survey($shift(1)), 'un questionnaire envoyé sort sa ligne');

		// L'annulation par son statut seul, sans `build()` : `DateLib::cancel()`, le seul chemin du produit,
		// annulerait aussi les places, et c'est la condition sur la date qu'on éprouve ici.
		$eDate['status'] = Date::CANCELED;
		DateLib::update($eDate, ['status']);

		$this->assertEquals([], $survey($shift(1)), 'une date annulée n\'a pas de ligne');

	}

	/**
	 * Les dates VIVEA passées à clôturer (`NetworkHomeLib::getClosing()`) : à pointer tant que personne
	 * n'est pointé présent, `DateLib::ATTENDANCE_TODO_DAYS` jours au plus après la fin, puis à certifier
	 * dès le premier présent, `DateLib::CLOSING_TODO_DAYS` jours au plus, jusqu'au premier envoi. Une date
	 * a une seule de ces lignes. L'horloge part de la mise en production de l'envoi
	 * (`LearningSetting::CLOSING_TODO_FROM`), pour qu'une date finie la veille n'attende pas son certificat.
	 */
	public function testClosingTodo(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(date('Y-m-d', strtotime(LearningSetting::CLOSING_TODO_FROM.' + 5 DAY')).' 12:00:00');

		if($this->assertDecorPresent($this->readClosing()['cDateAttendance'] === [] and $this->readClosing()['cDateCertificate'] === [], 'le réseau '.self::COMMUNITY_NETWORK.' part sans date à clôturer') === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$this->fundByVivea($eCourse);

		$eDate = $this->createDate($eCourse, 2);
		$eDateEnrollmentFirst = $this->enrollConfirmed($eDate, $this->createPerson());
		$this->enrollConfirmed($eDate, $this->createPerson());
		$this->moveDate($eDate, -2);

		$this->assertEquals(['cDateAttendance' => [$eDate['id']], 'cDateCertificate' => [], 'certificateGrouped' => FALSE], $this->readClosing(), 'une date finie sans pointage attend ses présences');

		$end = $this->day(-2).' 23:00:00';
		$at = fn(int $days): string => date('Y-m-d H:i:s', strtotime($end.' + '.$days.' DAY'));
		$now = \Clock::datetime();

		$this->setClock($at(DateLib::ATTENDANCE_TODO_DAYS));
		$this->assertEquals([$eDate['id']], $this->readClosing()['cDateAttendance'], 'la ligne du pointage reste jusqu\'au quinzième jour après la fin');
		$this->setClock($at(DateLib::ATTENDANCE_TODO_DAYS + 1));
		$this->assertEquals([], $this->readClosing()['cDateAttendance'], 'puis elle part : personne n\'est peut-être venu');
		$this->setClock($now);

		$this->assertEquals(['cDateAttendance' => [], 'cDateCertificate' => [], 'certificateGrouped' => FALSE], $this->readClosing($this->createPerson()), 'un compte hors du réseau ne clôture rien');

		DateEnrollmentLib::attend($this->getLine($eDateEnrollmentFirst['id']));

		$closing = $this->getClosingDates();

		$this->assertEquals(['cDateAttendance' => [], 'cDateCertificate' => [$eDate['id']], 'certificateGrouped' => FALSE], $this->readClosing(), 'au premier présent, le certificat remplace le pointage');
		$this->assertEquals([1, 2], [$closing[$eDate['id']]['attended'], $closing[$eDate['id']]['confirmed']], 'un présent pointé sur deux inscrits');

		$this->setClock($at(DateLib::CLOSING_TODO_DAYS));
		$this->assertEquals([$eDate['id']], $this->readClosing()['cDateCertificate'], 'la ligne du certificat reste jusqu\'au quatre-vingt-dixième jour');
		$this->setClock($at(DateLib::CLOSING_TODO_DAYS + 1));
		$this->assertEquals([], $this->readClosing()['cDateCertificate'], 'puis elle part');
		$this->setClock($now);

		// Le mail de clôture posé sans l'envoyer : `DateCertificateLib::send()` écrit la même trace, et c'est
		// elle que la ligne lit. `build()` n'a rien à vérifier d'une heure que l'envoi pose.
		DateEnrollment::model()->update($this->getLine($eDateEnrollmentFirst['id']), ['closingMailedAt' => \Clock::datetime()]);

		$this->assertEquals([], $this->readClosing()['cDateCertificate'], 'le premier envoi efface la ligne');

	}

	/**
	 * La date finie avant la mise en production de l'envoi n'attend pas son certificat, mais attend son
	 * pointage. Une date sans adresse, une date sans confirmé et une date hors VIVEA n'ont pas de ligne, et
	 * le prix propre d'une date change son financement, donc sa ligne.
	 */
	public function testClosingScope(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(date('Y-m-d', strtotime(LearningSetting::CLOSING_TODO_FROM.' + 5 DAY')).' 12:00:00');

		if($this->assertDecorPresent($this->readClosing()['cDateCertificate'] === [], 'le réseau '.self::COMMUNITY_NETWORK.' part sans date à clôturer') === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		// La ligne sans compte s'écrit avant le financement de VIVEA, qui demanderait son statut VIVEA à l'inscription.
		$eDateWithout = $this->createDate($eCourse, 2);
		$eDateEnrollmentWithout = $this->enrollPublicConfirmed($eDateWithout, 'zztest.cloture-sans-adresse@example.org');

		$this->fundByVivea($eCourse);

		$eDateBefore = $this->createDate($eCourse, 2);
		$eDateEnrollmentBefore = $this->enrollConfirmed($eDateBefore, $this->createPerson());
		$this->moveDate($eDateBefore, -8);

		$this->assertEquals([$eDateBefore['id']], $this->readClosing()['cDateAttendance'], 'une date finie avant la mise en production attend son pointage');

		DateEnrollmentLib::attend($this->getLine($eDateEnrollmentBefore['id']));

		$this->assertEquals(['cDateAttendance' => [], 'cDateCertificate' => [], 'certificateGrouped' => FALSE], $this->readClosing(), 'pointée, elle n\'attend pas son certificat : le réseau l\'a clôturée sans l\'envoi');

		$this->moveDate($eDateWithout, -2);
		DateEnrollmentLib::attend($this->getLine($eDateEnrollmentWithout['id']));

		$this->assertEquals([$eDateWithout['id']], $this->readClosing()['cDateCertificate'], 'un présent avec une adresse attend son certificat');

		// L'adresse retirée sans `build()`, qui la refuserait vide sur une ligne sans compte : c'est le cas
		// d'une place que l'envoi ne peut pas atteindre, que le cas éprouve.
		DateEnrollment::model()->update($this->getLine($eDateEnrollmentWithout['id']), ['email' => NULL]);

		$this->assertEquals([], $this->readClosing()['cDateCertificate'], 'des présents sans adresse n\'ont pas de ligne');

		$eDateRequested = $this->createDate($eCourse, 2);
		$this->enrollRequested($eDateRequested, $this->createPerson());
		$this->moveDate($eDateRequested, -2);

		$this->assertEquals([], $this->readClosing()['cDateAttendance'], 'une date sans confirmé n\'a rien à pointer');

		[$eCourseOther] = $this->seedCourse(quiz: FALSE, first: FALSE);

		$eDateOther = $this->createDate($eCourseOther, 2);
		$this->enrollConfirmed($eDateOther, $this->createPerson());
		$this->moveDate($eDateOther, -2);

		$this->assertEquals([], $this->readClosing()['cDateAttendance'], 'une date hors VIVEA n\'a pas de ligne');

		$this->customizeDate($eDateOther, ['funding' => new \Set(Course::VIVEA)]);

		$this->assertEquals([$eDateOther['id']], $this->readClosing()['cDateAttendance'], 'son prix propre la fait financer par VIVEA : elle a sa ligne');

		$this->customizeDate($eDateRequested, ['funding' => NULL]);
		$this->enrollConfirmed($eDateRequested, $this->createPerson());

		$this->assertEquals([$eDateOther['id']], $this->readClosing()['cDateAttendance'], 'une date dont le prix propre retire VIVEA n\'a pas de ligne');

	}

	/**
	 * Les dates qui attendent leurs certificats, celles dont le PDF de VIVEA est déposé d'abord, puis la
	 * première finie : une ligne chacune jusqu'à trois, une seule ligne à partir de quatre. Le seuil ne
	 * compte pas les dates à pointer.
	 */
	public function testClosingCertificateLines(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(date('Y-m-d', strtotime(LearningSetting::CLOSING_TODO_FROM.' + 10 DAY')).' 12:00:00');

		if($this->assertDecorPresent($this->readClosing()['cDateCertificate'] === [], 'le réseau '.self::COMMUNITY_NETWORK.' part sans date à clôturer') === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$this->fundByVivea($eCourse);

		$eDateAttendance = $this->createDate($eCourse, 2);
		$this->enrollConfirmed($eDateAttendance, $this->createPerson());
		$this->moveDate($eDateAttendance, -1);

		$cCourse = CourseLib::getByCommunity($this->eStructureNetwork);
		$queries = [];
		$dates = [];

		foreach([-5, -4, -3, -2] as $offset) {

			$eDate = $this->createDate($eCourse, 2);
			$eDateEnrollment = $this->enrollConfirmed($eDate, $this->createPerson());
			$this->moveDate($eDate, $offset);
			DateEnrollmentLib::attend($this->getLine($eDateEnrollment['id']));

			$dates[] = $eDate['id'];

			$queries[] = $this->countQueries(fn() => NetworkHomeLib::getClosing($cCourse));

			if(count($dates) === 3) {
				$this->assertEquals(['cDateAttendance' => [$eDateAttendance['id']], 'cDateCertificate' => $dates, 'certificateGrouped' => FALSE], $this->readClosing(), 'trois dates à certifier, une ligne chacune, la première finie d\'abord, et la date à pointer à part');
			}

		}

		$this->assertEquals(['cDateAttendance' => [$eDateAttendance['id']], 'cDateCertificate' => $dates, 'certificateGrouped' => TRUE], $this->readClosing(), 'quatre dates à certifier tiennent en une ligne');
		$this->assertEquals(array_fill(0, 4, $queries[0]), $queries, 'le nombre de requêtes ne suit pas celui des dates');

		// Le dépôt posé sans fichier : `DateCertificateLib::upload()` écrit l'empreinte du PDF, et c'est
		// elle que la ligne lit. `build()` n'a rien à vérifier d'une empreinte que le dépôt calcule.
		Date::model()->update(DateLib::getById($dates[2]), ['certificateHash' => str_repeat('z', 20)]);

		$this->assertEquals([$dates[2], $dates[0], $dates[1], $dates[3]], $this->readClosing()['cDateCertificate'], 'le PDF déposé passe la date en tête');

	}

	/**
	 * Les identifiants des dates à clôturer, lues comme la page les lit, par `$eUser`, l'administrateur du
	 * décor par défaut.
	 */
	private function readClosing(\user\User $eUser = new \user\User()): array {

		$eUserOnline = \user\ConnectionLib::getOnline();

		if($eUser->notEmpty()) {
			$this->actAs($eUser);
		}

		$closing = NetworkHomeLib::getClosing(CourseLib::getByCommunity($this->eStructureNetwork));

		if($eUser->notEmpty()) {
			$this->actAs($eUserOnline);
		}

		return [
			'cDateAttendance' => array_values($closing['cDateAttendance']->getIds()),
			'cDateCertificate' => array_values($closing['cDateCertificate']->getIds()),
			'certificateGrouped' => $closing['certificateGrouped']
		];

	}

	/** Les dates à certifier avec leurs comptes. */
	private function getClosingDates(): \Collection {
		return NetworkHomeLib::getClosing(CourseLib::getByCommunity($this->eStructureNetwork))['cDateCertificate'];
	}

	/**
	 * La ligne de `$eUser` sur `$eDate`, au statut que la date lui donne (demande, ou liste d'attente
	 * sur une date pleine), sans le contrôle de `enrollRequested()`.
	 */
	private function enroll(Date $eDate, \user\User $eUser): DateEnrollment {

		// Posée sans `build()`, qui vérifierait le statut du stagiaire et son engagement postés : le
		// décor écrit une valeur de l'enum et l'heure de l'horloge, rien n'est posté ici.
		$eDateEnrollment = DateEnrollmentLib::getCreateElement($eDate, $eUser);
		$eDateEnrollment['structure'] = new \structure\Structure();
		$eDateEnrollment['trainee'] = DateEnrollment::FARMER;
		$eDateEnrollment['committedAt'] = \Clock::datetime();

		DateEnrollmentLib::create($eDateEnrollment);

		return DateEnrollmentLib::getByDateAndUser($eDate, $eUser);

	}

	/**
	 * Un avis non lu d'une personne de la ferme sur `$eCourse`.
	 */
	private function review(Course $eCourse): Review {

		// Posé sans `build()`, qui vérifierait la note et le texte postés : le décor écrit une note
		// dans la borne du schéma, rien n'est posté ici.
		$eReview = new Review([
			'course' => $eCourse,
			'user' => $this->createPerson(),
			'dateEnrollment' => new DateEnrollment(),
			'rating' => 4,
			'text' => NULL,
			'experiencedAt' => \Clock::date()
		]);

		ReviewLib::create($eReview);

		return $eReview;

	}

}
?>
