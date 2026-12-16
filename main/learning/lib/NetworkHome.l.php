<?php
namespace learning;

/**
 * L'accueil d'un réseau vu par son équipe (`/groupe/{id}`) : ce qui attend un geste de l'équipe,
 * lu par les Lib de chaque module et rendu en collections et en comptes, que
 * `NetworkHomeUi` met en mots. Il ne connaît aucun bloc du moteur de l'accueil d'une structure
 * (`base/dashboard`), dont il ne reprend que la présentation.
 *
 * Chaque ligne coûte au plus une requête groupée, quel que soit le nombre de formations ou de dates.
 * La liste des formations est celle du réseau entier, que la page a déjà lue : elle borne toutes les
 * lectures au réseau.
 */
class NetworkHomeLib {

	// Où mène le geste de la ligne des demandes : la liste des inscrits de la seule date qui en porte, le
	// suivi de la seule formation en ligne qui en porte, l'onglet des inscriptions quand des demandes en
	// ligne s'ajoutent à d'autres (la liste des dates ne les montre pas), sinon la liste des dates filtrée.
	const REQUESTED_DATE = 'date';
	const REQUESTED_COURSE = 'course';
	const REQUESTED_ENROLLMENTS = 'enrollments';
	const REQUESTED_DATES = 'dates';

	// Les dates qui attendent leurs certificats ont une ligne chacune jusqu'à ce nombre, une seule ligne
	// au-delà, qui mène à leur liste (décidé le 2026-12-10).
	const CERTIFICATE_LINES = 3;

	/**
	 * Les lignes de « À faire », chacune à `NULL` quand elle n'a rien à compter, une collection vide pour `cCourseDraft`,
	 * `cDateSurvey`, `cDateAttendance` et `cDateCertificate` :
	 * - `requested` et `waiting` : les demandes à confirmer et la liste d'attente des dates à venir,
	 *   avec leur nombre (`count`), leurs formations (`cCourse`, la plus proche d'abord) et leur date
	 *   quand il n'y en a qu'une (`eDate`, vide sinon). `requested` compte aussi les demandes des
	 *   formations en ligne (`Enrollment::REQUESTED`), après celles des dates, nomme la formation
	 *   quand une seule formation en ligne en porte et aucune date (`eCourse`, vide sinon), et dit
	 *   où mène son geste (`target`, une constante `REQUESTED_*`) ;
	 * - `cCourseDraft` : chaque formation en brouillon qui a une date à venir, avec `dates` et
	 *   `firstStartAt` ;
	 * - `reviews` : les avis à lire, avec leur nombre et leurs formations ;
	 * - `cDateSurvey` : chaque date dont le questionnaire de satisfaction attend son envoi, avec
	 *   `confirmed` ;
	 * - `cDateAttendance`, `cDateCertificate` et `certificateGrouped` : les dates VIVEA passées à
	 *   clôturer, les unes à pointer, les autres qui attendent leurs certificats (`getClosing()`) ;
	 * - `invites` : pour l'administrateur seul (`$manage`), les invitations sans réponse, avec leur
	 *   nombre, la plus ancienne (`eInvite`) et si elle peut être renvoyée (`resend`), lues des
	 *   invitations que la tuile « Membres » montre déjà.
	 */
	public static function getTodo(\Collection $cCourse, \Collection $cInvite, int $invites, bool $manage): array {

		$cDateEnrollmentPending = DateEnrollmentLib::getPendingByCourses($cCourse);

		$todo = [
			'requested' => self::addOnlineRequests($cCourse, self::getPending($cCourse, $cDateEnrollmentPending, 'requested')),
			'waiting' => self::getPending($cCourse, $cDateEnrollmentPending, 'waiting'),
			'cCourseDraft' => new \Collection(),
			'reviews' => NULL,
			'cDateSurvey' => self::getSurveyToSend($cCourse),
			...self::getClosing($cCourse),
			'invites' => NULL
		];

		foreach(DateLib::getDraftByCourses($cCourse) as $eDate) {

			$eCourse = $cCourse[$eDate['courseId']];
			$eCourse['dates'] = $eDate['dates'];
			$eCourse['firstStartAt'] = $eDate['firstStartAt'];

			$todo['cCourseDraft'][$eCourse['id']] = $eCourse;

		}

		$cReview = ReviewLib::countNewByCourses($cCourse);

		if($cReview->notEmpty()) {

			$cCourseReviewed = new \Collection();

			foreach($cReview as $eReview) {
				$cCourseReviewed[$eReview['courseId']] = $cCourse[$eReview['courseId']];
			}

			$todo['reviews'] = [
				'count' => $cReview->sum('reviews'),
				'cCourse' => $cCourseReviewed
			];

		}

		if($manage and $invites > 0) {

			$eInvite = $cInvite->first();

			$todo['invites'] = [
				'count' => $invites,
				'eInvite' => $eInvite,
				'resend' => ($invites === 1 and $eInvite->acceptResend())
			];

		}

		return $todo;

	}

	/**
	 * Les dates dont le questionnaire de satisfaction attend son envoi, une ligne chacune dans « À
	 * faire », tant que le compte connecté peut l'envoyer (`Date::assertSendSurvey()`). Les questions
	 * se comptent une fois par formation.
	 */
	private static function getSurveyToSend(\Collection $cCourse): \Collection {

		$cDate = DateLib::getSurveyToSendByCourses($cCourse);

		if($cDate->empty()) {
			return $cDate;
		}

		DateEnrollmentLib::fillCounts($cDate);

		$questions = [];

		foreach($cDate as $eDate) {
			$courseId = $eDate['course']['id'];
			$questions[$courseId] ??= EnrollmentQuestionLib::getSurveyByCourse($eDate['course'])->count();
			$eDate['surveyQuestions'] = $questions[$courseId];
		}

		return $cDate->find(fn(Date $eDate) => $eDate->assertSendSurvey());

	}

	/**
	 * Les dates passées que VIVEA finance et que le compte connecté peut clôturer (`Date::acceptClosing()`
	 * et `Course::canWrite()`), qui ont une place confirmée et dont le mail de clôture n'est pas parti.
	 * Une date a une seule de ces deux lignes à la fois (décidé le 2026-12-10) :
	 * - `cDateAttendance` : personne n'est pointé présent, jusqu'à `DateLib::ATTENDANCE_TODO_DAYS` jours
	 *   après la fin. `attendedAt` vide veut dire aussi absent : la borne ferme la date où personne n'est
	 *   venu. La première finie d'abord ;
	 * - `cDateCertificate` : un présent au moins, avec une adresse, attend son certificat
	 *   (`isCertificateAwaited()`), jusqu'à `DateLib::CLOSING_TODO_DAYS` jours après la fin. Celles dont
	 *   le PDF de VIVEA est déposé d'abord, puis la première finie ;
	 * - `certificateGrouped` : au-delà de `CERTIFICATE_LINES` dates, elles tiennent en une seule ligne.
	 * Le premier envoi efface la ligne, même si un second PDF est déposé ensuite : la page de la date dit
	 * ce qui reste. Une requête pour les dates et une pour leurs comptes, quel que soit leur nombre.
	 */
	public static function getClosing(\Collection $cCourse): array {

		$cDate = DateLib::getClosingByCourses($cCourse->find(fn(Course $eCourse) => $eCourse->canWrite()))
			->find(fn(Date $eDate) => (
				$eDate->acceptClosing() and
				$eDate['confirmed'] > 0 and
				$eDate['closingMailed'] === 0
			));

		$cDateCertificate = $cDate->find(fn(Date $eDate) => self::isCertificateAwaited($eDate));

		// `sort()` garde l'ordre des ex aequo, celui de la lecture : la première finie d'abord.
		$cDateCertificate->sort(fn(Date $eDateA, Date $eDateB) => (int)($eDateB['certificateHash'] !== NULL) - (int)($eDateA['certificateHash'] !== NULL));

		return [
			'cDateAttendance' => $cDate->find(fn(Date $eDate) => (
				$eDate['attended'] === 0 and
				$eDate['endAt'] >= date('Y-m-d', strtotime(\Clock::date().' - '.DateLib::ATTENDANCE_TODO_DAYS.' DAY'))
			)),
			'cDateCertificate' => $cDateCertificate,
			'certificateGrouped' => ($cDateCertificate->count() > self::CERTIFICATE_LINES)
		];

	}

	/**
	 * Une date pointée attend ses certificats quand un présent au moins a une adresse, sans quoi l'envoi
	 * n'atteint personne, et qu'elle a fini depuis la mise en production de l'envoi
	 * (`LearningSetting::CLOSING_TODO_FROM`), les dates d'avant ayant été clôturées sans lui.
	 */
	private static function isCertificateAwaited(Date $eDate): bool {

		return (
			$eDate['attendedWithEmail'] > 0 and
			$eDate['endAt'] >= LearningSetting::CLOSING_TODO_FROM
		);

	}

	/**
	 * L'échelle du graphique des dates à venir, une barre par date, ses inscrits en part de ses places
	 * (`taken` posé par `DateEnrollmentLib::fillCounts()`) :
	 * - `seats` : les places de la plupart des dates, que le graphique tient pour acquises et dont il
	 *   nomme les exceptions, `NULL` quand aucune date n'a de plafond ;
	 * - `max` : la plus forte part, au moins 1, qui donne la hauteur du graphique, le pointillé des
	 *   places tombant à `1 / max` ;
	 * - `days` : le nombre de barres de chaque jour, dans l'ordre du calendrier, pour l'axe.
	 * Une date sans plafond n'a pas de part : elle n'a pas de barre, et la phrase sous le graphique la
	 * nomme (décidé le 2026-12-02).
	 */
	public static function getChart(\Collection $cDate): array {

		$seats = [];
		$max = 1.0;
		$days = [];

		foreach($cDate as $eDate) {

			if($eDate['seats'] === NULL) {
				continue;
			}

			$day = substr($eDate['startAt'], 0, 10);
			$days[$day] = ($days[$day] ?? 0) + 1;

			$seats[$eDate['seats']] = ($seats[$eDate['seats']] ?? 0) + 1;
			$max = max($max, $eDate['taken'] / $eDate['seats']);

		}

		// À égalité, les places de la date la plus proche : `arsort()` garde l'ordre des ex aequo.
		arsort($seats);

		return [
			'seats' => ($seats === []) ? NULL : array_key_first($seats),
			'max' => $max,
			'days' => $days
		];

	}

	/**
	 * L'accueil du réseau vu par un encadrant de formations qui n'est pas de l'équipe, sur les
	 * formations qu'il encadre (`$cCourse`, indexées par identifiant) :
	 * - `eDateNext` : la prochaine date qu'il anime, en cours ou à venir, avec ses comptes, vide sans
	 *   date. Une date qu'il anime d'une formation qu'il n'encadre pas n'y entre pas : la liste de ses
	 *   inscrits ne lui est pas ouverte (`Course::canRunDates()`) ;
	 * - `cDateSurvey` : les dates qu'il a animées dont le questionnaire attend son envoi, lues comme
	 *   la ligne de « À faire » de l'équipe.
	 */
	public static function getSupervision(\Collection $cCourse): array {

		$eDateNext = DateLib::getSupervisedOnline()
			->find(fn(Date $eDate) => $cCourse->offsetExists($eDate['course']['id']) and $eDate->assertSupervise())
			->first() ?? new Date();

		if($eDateNext->notEmpty()) {
			DateEnrollmentLib::fillCounts(new \Collection([$eDateNext['id'] => $eDateNext]));
		}

		return [
			'eDateNext' => $eDateNext,
			'cDateSurvey' => self::getSurveyToSend($cCourse)
		];

	}

	/**
	 * Les dernières inscriptions d'un réseau, à ses dates à venir (`DateEnrollmentLib::getLastByCommunity()`)
	 * et à ses formations en ligne (`EnrollmentLib::getLastByCommunity()`), en une seule liste rangée au
	 * dernier événement de chaque ligne, la plus récente en tête, et bornée à `$number`. La liste mêle les
	 * deux modules, que `DateEnrollmentLastUi` rend chacun dans son rang ; ses clés ne sont que des rangs,
	 * les identifiants des deux tables se recoupant.
	 *
	 * `$cCourse` borne la liste aux formations qu'un encadrant suit, et elle ne lit alors que leurs dates :
	 * les inscriptions en ligne restent à l'équipe, seule à les lire jusqu'ici, tant que leur ouverture à
	 * l'encadrant n'est pas décidée.
	 */
	public static function getLastEnrollments(\structure\Structure $eStructure, int $number, ?\Collection $cCourse = NULL): \Collection {

		return self::mergeLast(
			DateEnrollmentLib::getLastByCommunity($eStructure, $number, $cCourse),
			($cCourse === NULL) ? EnrollmentLib::getLastByCommunity($eStructure, $number) : new \Collection(),
			$number
		);

	}

	/**
	 * Les deux listes, chacune déjà rangée la plus récente en tête, réunies dans le même ordre et
	 * bornées à `$number`. À moment égal, la ligne d'une date passe devant.
	 */
	public static function mergeLast(\Collection $cDateEnrollment, \Collection $cEnrollment, int $number): \Collection {

		$enrollments = [];

		foreach($cDateEnrollment as $eDateEnrollment) {
			$enrollments[] = $eDateEnrollment;
		}

		foreach($cEnrollment as $eEnrollment) {
			$enrollments[] = $eEnrollment;
		}

		usort($enrollments, fn(DateEnrollment|Enrollment $eEnrollmentA, DateEnrollment|Enrollment $eEnrollmentB) => strcmp(self::getLastAt($eEnrollmentB), self::getLastAt($eEnrollmentA)));

		return new \Collection(array_slice($enrollments, 0, $number));

	}

	/**
	 * Le moment qui range une ligne : l'annulation ou la demande d'une inscription à une date, celui que
	 * `DateEnrollmentLib::getLastByCommunity()` trie, la réception d'une inscription en ligne.
	 */
	private static function getLastAt(DateEnrollment|Enrollment $e): string {

		if($e instanceof Enrollment) {
			return $e['createdAt'];
		}

		return ($e['status'] === DateEnrollment::CANCELED) ? $e['canceledAt'] : $e['requestedAt'];

	}

	/**
	 * Une ligne de demandes (`requested`) ou d'attente (`waiting`) depuis les comptes par date, `NULL`
	 * quand aucune date n'en porte.
	 */
	private static function getPending(\Collection $cCourse, \Collection $cDateEnrollmentPending, string $state): ?array {

		$cDateEnrollmentState = $cDateEnrollmentPending->find(fn(DateEnrollment $eDateEnrollment) => $eDateEnrollment[$state] > 0);

		if($cDateEnrollmentState->empty()) {
			return NULL;
		}

		$cCourseState = new \Collection();

		foreach($cDateEnrollmentState as $eDateEnrollment) {
			$cCourseState[$eDateEnrollment['courseId']] = $cCourse[$eDateEnrollment['courseId']];
		}

		return [
			'count' => $cDateEnrollmentState->sum($state),
			'cCourse' => $cCourseState,
			'eDate' => ($cDateEnrollmentState->count() === 1) ? new Date(['id' => $cDateEnrollmentState->first()['dateId']]) : new Date()
		];

	}

	/**
	 * Les demandes à confirmer des formations en ligne (`EnrollmentLib::fillRequests()`, qui ne lit que
	 * `Enrollment::REQUESTED`) ajoutées à la ligne des demandes des dates : une demande en ligne attend
	 * le même geste du réseau. Une inscription en ligne confirmée d'office n'attend rien et n'y entre pas.
	 * La ligne qui en sort dit où mène son geste (`target`).
	 */
	private static function addOnlineRequests(\Collection $cCourse, ?array $requested): ?array {

		// Des copies : le compte se pose sur les formations de la ligne, pas sur celles que la page montre ailleurs.
		$cCourseOnline = $cCourse->find(fn(Course $eCourse) => $eCourse->isDated() === FALSE);

		EnrollmentLib::fillRequests($cCourseOnline);

		return self::mergeOnlineRequests($cCourse, $cCourseOnline->find(fn(Course $eCourse) => $eCourse['requested'] > 0, clone: FALSE), $requested);

	}

	/**
	 * La ligne des demandes des dates (`$requested`, `NULL` sans demande) et les formations en ligne qui
	 * portent des demandes (`$cCourseRequested`, chacune avec `requested`) en une seule ligne, avec la
	 * cible de son geste. Sans lecture : `addOnlineRequests()` lit, ceci réunit.
	 */
	public static function mergeOnlineRequests(\Collection $cCourse, \Collection $cCourseRequested, ?array $requested): ?array {

		if($cCourseRequested->empty()) {

			if($requested !== NULL) {
				$requested['eCourse'] = new Course();
				$requested['target'] = $requested['eDate']->notEmpty() ? self::REQUESTED_DATE : self::REQUESTED_DATES;
			}

			return $requested;

		}

		$requested ??= [
			'count' => 0,
			'cCourse' => new \Collection(),
			'eDate' => new Date()
		];

		$withDates = $requested['cCourse']->notEmpty();

		$requested['count'] += $cCourseRequested->sum('requested');

		foreach($cCourseRequested as $eCourse) {
			$requested['cCourse'][$eCourse['id']] = $cCourse[$eCourse['id']];
		}

		$requested['eDate'] = new Date();
		$requested['eCourse'] = ($withDates === FALSE and $cCourseRequested->count() === 1) ? $cCourseRequested->first() : new Course();
		$requested['target'] = $requested['eCourse']->notEmpty() ? self::REQUESTED_COURSE : self::REQUESTED_ENROLLMENTS;

		return $requested;

	}

}
?>
