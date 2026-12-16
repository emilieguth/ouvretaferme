<?php
namespace learning;

/**
 * Les dates d'une formation de réseau : des sessions en visio ou sur place, à venir, tenues ou
 * annulées. Une date passée ou annulée reste écrite, l'éditeur la relit ; seules les planifiées à
 * venir comptent pour les cartes et pour la publication.
 */
class DateLib extends DateCrud {

	const MORNING = 'morning';
	const AFTERNOON = 'afternoon';

	// Les prochaines dates que montre la tuile du tableau de bord d'un réseau.
	const DASHBOARD_MAX = 3;

	// « À faire » rappelle un questionnaire de satisfaction à envoyer du dernier jour de la date
	// jusqu'à ce nombre de jours après (décidé le 2026-12-03, ouverture au dernier jour le 2026-12-04).
	const SURVEY_TODO_DAYS = 5;

	// « À faire » rappelle une date VIVEA passée à clôturer : ses présences à pointer jusqu'à
	// `ATTENDANCE_TODO_DAYS` jours après sa fin, ses certificats jusqu'à `CLOSING_TODO_DAYS` jours,
	// le PDF de VIVEA pouvant arriver plusieurs semaines après la date (décidé le 2026-12-10).
	const ATTENDANCE_TODO_DAYS = 15;
	const CLOSING_TODO_DAYS = 90;

	/**
	 * Les états qui filtrent les prochaines dates de l'équipe d'un réseau, chacun derrière un chiffre
	 * en tête de la liste au téléphone : une date qui attend une confirmation, qui a une liste
	 * d'attente, ou dont toutes les places sont prises.
	 */
	const STATE_REQUESTED = 'requested';
	const STATE_WAITING = 'waiting';
	const STATE_FULL = 'full';

	const STATES = [self::STATE_REQUESTED, self::STATE_WAITING, self::STATE_FULL];

	// Hors de `STATES` : les dates passées qui attendent leurs certificats VIVEA, une liste à elle, réservée
	// à qui écrit les formations, où mène la ligne de « À faire » au-delà de trois dates. Ses dates ne sont
	// pas à venir, elles n'entrent ni dans les chiffres de tête ni dans `countByState()`.
	const STATE_CLOSING = 'closing';

	/**
	 * `sequences` avant `minutes`, dont l'étape `attended` compare la durée à celle des séances
	 * postées, et `priceCustom` avant les quatre valeurs du prix, qu'il remet à vide sur non.
	 * `startAt` et `endAt` ne se postent plus : ils bornent les séances (`Date::properties()`).
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['sequences', 'minutes', 'link', 'sharedFolderUrl', 'seats', 'seatsVivea', 'waitingList', 'externalUrl', 'priceCustom', 'priceFunded', 'price', 'funding', 'fundingNote'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['sequences', 'minutes', 'link', 'sharedFolderUrl', 'seats', 'seatsVivea', 'waitingList', 'externalUrl', 'priceCustom', 'priceFunded', 'price', 'funding', 'fundingNote'];
	}

	/**
	 * Le paiement du stagiaire, que le panneau de la date poste avec ses prix, et qui se construit après
	 * eux : son étape `Date::offer.priced` juge le montant posté. Il ne se construit que posté, quand la
	 * date le laisse choisir : un choix fermé, dont aucune option ne se poste, ne doit pas bloquer
	 * l'enregistrement du reste de la date, et une formation qui inscrit sur le site de l'organisme ne
	 * le change pas (`acceptUpdateOffer()`).
	 */
	public static function getPropertiesOffer(Date $e, bool $posted): array {

		return (
			$posted and
			$e->acceptUpdateOffer() and
			$e->hasOfferChoice()
		) ? ['offer'] : [];

	}

	public static function getByCourse(Course $eCourse): \Collection {

		return Date::model()
			->select(Date::getSelectionWithoutCourse())
			->whereCourse($eCourse)
			->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection()
			->setColumn('course', $eCourse);

	}

	/**
	 * Les demi-journées que la feuille d'émargement fait signer, par jour, sur les seules séances en
	 * présentiel : une séance en visio ne s'émarge pas. Une séance signe le matin quand elle commence
	 * avant midi, l'après-midi quand elle finit après 13:00 ; deux séances du même jour réunissent
	 * leurs demi-journées.
	 *
	 * Une séance posée entre midi et 13:00 n'est ni l'un ni l'autre : elle garde une colonne, celle
	 * de l'après-midi, pour qu'aucune feuille ne se rende sans case à signer.
	 *
	 * @return array<string, string[]> les demi-journées (`MORNING`, `AFTERNOON`) de chaque jour
	 */
	public static function getHalfDays(Date $e): array {

		$e->expects(['cDateSequence']);

		$days = [];

		foreach($e['cDateSequence'] as $eDateSequence) {

			if($eDateSequence['mode'] !== DateSequence::ONSITE) {
				continue;
			}

			$halves = $days[$eDateSequence->getDay()] ?? [];

			if(substr($eDateSequence['startAt'], 11, 5) < '12:00') {
				$halves[] = self::MORNING;
			}

			if(
				substr($eDateSequence['endAt'], 11, 5) > '13:00' or
				substr($eDateSequence['startAt'], 11, 5) >= '12:00'
			) {
				$halves[] = self::AFTERNOON;
			}

			$days[$eDateSequence->getDay()] = array_values(array_intersect([self::MORNING, self::AFTERNOON], $halves));

		}

		return $days;

	}

	/**
	 * Ce que la fiche montre : les dates qui ne sont pas encore passées, annulées comprises, pour
	 * qu'un lecteur qui comptait sur l'une d'elles voie qu'elle ne se tient plus.
	 */
	public static function getUpcomingByCourse(Course $eCourse): \Collection {

		return Date::model()
			->select(Date::getSelectionWithoutCourse())
			->whereCourse($eCourse)
			->where('endAt >= NOW()')
			->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection()
			->setColumn('course', $eCourse);

	}

	/**
	 * La date de la formation où la personne est confirmée, celle que l'écran du quiz lui annonce :
	 * la prochaine qui n'est pas finie, sinon la dernière tenue. Vide sans inscription confirmée.
	 * Les lignes se citent par `getSql()`, même base.
	 */
	public static function getConfirmedByUser(\user\User $eUser, Course $eCourse): Date {

		if($eUser->empty()) {
			return new Date();
		}

		$cDate = Date::model()
			->select(Date::getSelectionWithoutCourse())
			->whereCourse($eCourse)
			->whereId('IN', new DateEnrollmentModel()
				->select('date')
				->whereUser($eUser)
				->whereStatus(DateEnrollment::CONFIRMED)
				->getSql())
			->sort(['startAt' => SORT_ASC])
			->getCollection()
			->setColumn('course', $eCourse);

		$eDateLast = new Date();

		foreach($cDate as $eDate) {

			if($eDate->isPast() === FALSE) {
				return $eDate;
			}

			$eDateLast = $eDate;

		}

		return $eDateLast;

	}

	/**
	 * La seule condition « à venir » des compteurs et de la bande des cartes, écrite une fois : une
	 * date planifiée qui n'est pas encore finie. Une date annulée n'y entre pas.
	 */
	public static function applyUpcoming(DateModel $m): DateModel {

		return $m
			->whereStatus(Date::PLANNED)
			->where('endAt >= NOW()');

	}

	/**
	 * Le début de la prochaine date à venir de chaque formation de la liste qui en a une, indexé par
	 * id de formation, en une requête groupée sur l'index `(course, startAt)`.
	 *
	 * @return array<int, string>
	 */
	public static function getNextByCourses(\Collection $cCourse): array {

		if($cCourse->empty()) {
			return [];
		}

		return self::applyUpcoming(Date::model())
			->select([
				'course',
				'dateNext' => new \Sql('MIN(startAt)')
			])
			->whereCourse('IN', $cCourse)
			->group('course')
			->getCollection(index: 'course')
			->makeArray(fn(Date $eDate) => $eDate['dateNext'], preserveKeys: TRUE);

	}

	/**
	 * Les dates que la page publique d'un réseau propose, dans l'ordre du calendrier : à venir,
	 * planifiées, de ses formations publiées et datées. Lue sans `Course::canRead()`, qui suppose un
	 * membre ; `Date::acceptPublicEnroll()` dit la même règle sur un élément chargé.
	 */
	public static function getPublicByCommunity(\structure\Structure $eStructureCommunity): \Collection {

		return self::applyPublicByCommunity(Date::model(), $eStructureCommunity)
			->select(Date::getSelection())
			->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les dates à venir d'une formation que la page publique lit déjà, dans l'ordre du calendrier,
	 * chacune avec cette formation reposée, pour la raison de `getUpcomingByCourses()`.
	 */
	public static function getPublicByCourse(Course $eCourse): \Collection {

		return self::getUpcomingByCourses(new \Collection([$eCourse['id'] => $eCourse]));

	}

	/**
	 * Les dates à venir des formations d'une liste, dans l'ordre du calendrier, chacune avec sa
	 * formation reposée : l'appelant qui tient déjà les formations ne les fait pas relire, groupe
	 * compris, par la sélection de chaque date. Sur les formations de
	 * `CourseLib::getPublicByCommunity()`, ce sont les dates de `getPublicByCommunity()`.
	 * `$number` borne la liste aux premières, en SQL.
	 */
	public static function getUpcomingByCourses(\Collection $cCourse, ?int $number = NULL): \Collection {

		if($cCourse->empty()) {
			return new \Collection();
		}

		$cDate = self::applyUpcoming(Date::model())
			->select(Date::getSelectionWithoutCourse())
			->whereCourse('IN', $cCourse)
			->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(0, $number);

		$cCourseIndexed = $cCourse->find(indexByKey: 'id', clone: FALSE);

		foreach($cDate as $eDate) {
			$eDate['course'] = $cCourseIndexed[$eDate['course']['id']];
		}

		return $cDate;

	}

	/**
	 * Les dates passées et tenues des formations d'une liste, la plus récente d'abord, chacune avec sa
	 * formation reposée comme dans `getUpcomingByCourses()` : l'encadrant y retrouve les inscrits et le
	 * questionnaire des dates qu'il a encadrées. Une date annulée ne s'est pas tenue et n'y entre pas.
	 */
	public static function getPastByCourses(\Collection $cCourse): \Collection {

		if($cCourse->empty()) {
			return new \Collection();
		}

		$cDate = Date::model()
			->select(Date::getSelectionWithoutCourse())
			->whereCourse('IN', $cCourse)
			->whereStatus(Date::PLANNED)
			->where('endAt < NOW()')
			->sort(['startAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection();

		$cCourseIndexed = $cCourse->find(indexByKey: 'id', clone: FALSE);

		foreach($cDate as $eDate) {
			$eDate['course'] = $cCourseIndexed[$eDate['course']['id']];
		}

		return $cDate;

	}

	/**
	 * Les dates planifiées des formations d'une liste finies depuis `CLOSING_TODO_DAYS` jours au plus, la
	 * première finie d'abord, chacune avec sa formation reposée comme dans `getUpcomingByCourses()` et
	 * les comptes de sa clôture (`DateEnrollmentLib::fillClosingCounts()`). Ce n'est qu'un préfiltre : la
	 * date à clôturer se juge ensuite (`NetworkHomeLib::getClosing()`). Sans formation, aucune requête.
	 */
	public static function getClosingByCourses(\Collection $cCourse): \Collection {

		if($cCourse->empty()) {
			return new \Collection();
		}

		$cDate = Date::model()
			->select(Date::getSelectionWithoutCourse())
			->whereCourse('IN', $cCourse)
			->whereStatus(Date::PLANNED)
			->whereEndAt('<', \Clock::datetime())
			->whereEndAt('>=', date('Y-m-d', strtotime(\Clock::date().' - '.self::CLOSING_TODO_DAYS.' DAY')))
			->sort(['endAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		$cCourseIndexed = $cCourse->find(indexByKey: 'id', clone: FALSE);

		foreach($cDate as $eDate) {
			$eDate['course'] = $cCourseIndexed[$eDate['course']['id']];
		}

		DateEnrollmentLib::fillClosingCounts($cDate);

		return $cDate;

	}

	/**
	 * Les formations en brouillon d'une liste qui ont déjà une date à venir, en une requête groupée
	 * par formation : leur nombre de dates (`dates`) et le début de la plus proche (`firstStartAt`),
	 * la plus proche d'abord.
	 */
	public static function getDraftByCourses(\Collection $cCourse): \Collection {

		$cCourseDraft = $cCourse->find(fn(Course $eCourse) => $eCourse['status'] === Course::DRAFT);

		if($cCourseDraft->empty()) {
			return new \Collection();
		}

		return self::applyUpcoming(Date::model())
			->select([
				'courseId' => new \Sql('course', 'int'),
				'dates' => new \Sql('COUNT(*)', 'int'),
				'firstStartAt' => new \Sql('MIN(startAt)')
			])
			->whereCourse('IN', $cCourseDraft)
			->group('course')
			->sort(new \Sql('MIN(startAt) ASC, course ASC'))
			->getCollection();

	}

	/**
	 * Les dates à venir que le compte connecté anime, dans l'ordre du calendrier, tous réseaux
	 * mêlés : celles des fiches actives liées au compte, dans les réseaux dont il est membre. Ce
	 * n'est qu'un préfiltre, chaque date se juge ensuite par `Date::assertSupervise()`. Sans
	 * adhésion, aucune requête : un `IN` vide ne doit pas partir.
	 */
	public static function getSupervisedOnline(): \Collection {

		$cMember = \structure\MemberLib::getOnline();

		if($cMember->empty()) {
			return new \Collection();
		}

		return self::applyUpcoming(Date::model())
			->select(Date::getSelection())
			->whereSupervisor('IN', new SupervisorModel()
				->select('id')
				->whereUser(\user\ConnectionLib::getOnline())
				->whereStatus(Supervisor::ACTIVE)
				->whereCommunity('IN', $cMember->getColumnCollection('structure'))
				->getSql())
			->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les dates à venir sans formateur que le compte connecté peut prendre, dans l'ordre du calendrier,
	 * chacune avec sa fiche (`fillSupervisorOnline()`). La requête, bornée aux formations qu'encadre
	 * une fiche active du compte dans les réseaux dont il est membre, n'est qu'un préfiltre : chaque
	 * date repasse par `Date::assertAnimate()`. Sans adhésion, aucune requête, pour la raison de
	 * `getSupervisedOnline()`.
	 *
	 * Le compte n'anime aucune de ces dates : la fiche de leur formation ne lui est ouverte que comme à
	 * tout lecteur (`isReadable`), et une formation dépubliée garde un titre sans lien.
	 */
	public static function getAnimableOnline(): \Collection {

		$cMember = \structure\MemberLib::getOnline();

		if($cMember->empty()) {
			return new \Collection();
		}

		$cDate = self::applyUpcoming(Date::model())
			->select(Date::getSelection())
			->whereSupervisor(NULL)
			->whereCourse('IN', new StaffModel()
				->select('course')
				->whereSupervisor('IN', new SupervisorModel()
					->select('id')
					->whereUser(\user\ConnectionLib::getOnline())
					->whereStatus(Supervisor::ACTIVE)
					->whereCommunity('IN', $cMember->getColumnCollection('structure'))
					->getSql('t'))
				->getSql())
			->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		self::fillSupervisorOnline($cDate);

		$cDate = $cDate->find(fn(Date $eDate) => $eDate->assertAnimate());

		foreach($cDate as $eDate) {
			$eDate['course']['isReadable'] = (
				$eDate['course']['status'] === Course::PUBLISHED and
				$eDate['course']->assertPublicRead()
			);
		}

		return $cDate;

	}

	/**
	 * Pose sur chaque date la fiche par laquelle le compte connecté se propose de l'animer
	 * (`eSupervisorOnline`) : une fiche active liée au compte, d'un réseau dont il est membre, qui
	 * encadre la formation de la date. Rien n'empêche un compte de porter deux fiches d'un même réseau,
	 * la plus ancienne est alors retenue, pour qu'un même geste écrive toujours la même. Sans fiche,
	 * une fiche vide, que `Date::canAnimate()` refuse. Deux requêtes, quel que soit le nombre de dates.
	 */
	public static function fillSupervisorOnline(\Collection $cDate): void {

		$cMember = \structure\MemberLib::getOnline();

		$cSupervisor = ($cMember->empty() or $cDate->empty())
			? new \Collection()
			: Supervisor::model()
				->select(['id', 'user', 'status', 'community'])
				->whereUser(\user\ConnectionLib::getOnline())
				->whereStatus(Supervisor::ACTIVE)
				->whereCommunity('IN', $cMember->getColumnCollection('structure'))
				->getCollection(index: 'id');

		$supervisorByCourse = [];

		if($cSupervisor->notEmpty()) {

			$cStaff = Staff::model()
				->select(['course', 'supervisor'])
				->whereSupervisor('IN', $cSupervisor)
				->whereCourse('IN', $cDate->getColumnCollection('course'))
				->getCollection();

			foreach($cStaff as $eStaff) {

				$course = $eStaff['course']['id'];
				$supervisor = $eStaff['supervisor']['id'];

				if(
					isset($supervisorByCourse[$course]) === FALSE or
					$supervisor < $supervisorByCourse[$course]
				) {
					$supervisorByCourse[$course] = $supervisor;
				}

			}

		}

		foreach($cDate as $eDate) {

			$course = $eDate['course']['id'];

			$eDate['eSupervisorOnline'] = isset($supervisorByCourse[$course])
				? $cSupervisor[$supervisorByCourse[$course]]
				: new Supervisor();

		}

	}

	/**
	 * Le compte connecté prend la date sans formateur avec sa fiche (`eSupervisorOnline`), que l'action
	 * a construite dans `supervisor`. Les verrous suivent l'ordre de `update()` : la formation, puis la
	 * date, relue sous verrou, car un autre formateur, ou l'équipe par son panneau, a pu la prendre
	 * depuis que l'écran l'a montrée. Prise par la même fiche, d'un second clic, rien ne change et le
	 * geste réussit. `update()` reprend les mêmes verrous et refuse encore une fiche retirée de la
	 * formation entre-temps (`supervisor.owned`), sans lever : l'appelant lit son `FailWatch`.
	 */
	public static function animate(Date $e): void {

		$e->expects(['course', 'supervisor']);

		Date::model()->beginTransaction();

			$eDateLocked = CourseLib::lockCatalog($e['course'])
				? Date::model()
					->select(['supervisor', 'status', 'endAt'])
					->whereId($e['id'])
					->getForUpdate()
				: new Date();

			if($eDateLocked->empty()) {
				Date::model()->commit();
				Date::fail('updateDeleted');
				return;
			}

			if($eDateLocked['supervisor']->notEmpty()) {

				Date::model()->commit();

				if($eDateLocked['supervisor']->is($e['supervisor']) === FALSE) {
					Date::fail('supervisor.taken');
				}

				return;

			}

			if($eDateLocked->isUpcoming() === FALSE) {
				Date::model()->commit();
				Date::fail('supervisor.closed');
				return;
			}

			self::update($e, ['supervisor']);

		Date::model()->commit();

	}

	/**
	 * La page publique a-t-elle une date à proposer : la racine du réseau n'est une page qu'à cette
	 * condition, et le panneau des réglages ne donne l'adresse et le code qu'à elle.
	 */
	public static function existsPublicByCommunity(\structure\Structure $eStructureCommunity): bool {

		return self::applyPublicByCommunity(Date::model(), $eStructureCommunity)->exists();

	}

	/**
	 * La règle de `getPublicByCommunity()` sur un modèle que l'appelant termine : la liste la lit, et
	 * `DateEnrollmentLib::createPublic()` la cite pour borner le plafond par adresse aux dates du
	 * réseau. Les formations se citent par `getSql()`, même base : un `IN` sur l'index
	 * `learningCourse.community`.
	 */
	public static function applyPublicByCommunity(DateModel $m, \structure\Structure $eStructureCommunity): DateModel {

		return self::applyUpcoming($m)
			->whereCourse('IN', CourseLib::applyPublicByCommunity(new CourseModel(), $eStructureCommunity)
				->select('id')
				->getSql());

	}

	/**
	 * Les dates à venir d'un groupe qui portent une inscription non annulée, confirmée, demandée ou
	 * en liste d'attente : tant qu'il en reste une, le groupe ne peut pas éteindre ses formations
	 * (`Feature::hasCommunityLearning.enrolled`). Formations et inscriptions sont citées dans la même
	 * base, sur les index `learningCourse.community` et `learningDateEnrollment.date`.
	 */
	public static function getEnrolledByCommunity(\structure\Structure $eStructureCommunity): \Collection {

		return self::applyUpcoming(Date::model())
			->select([
				'id', 'startAt',
				'course' => ['name']
			])
			->whereCourse('IN', new CourseModel()
				->select('id')
				->whereCommunity($eStructureCommunity)
				->getSql())
			->where(new DateEnrollmentModel()
				->whereDate(new \Sql('m1.id'))
				->whereStatus('NOT IN', [DateEnrollment::CANCELED, DateEnrollment::PAYING])
				->existsSql())
			->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	public static function countUpcomingByCourse(Course $eCourse): int {

		return self::applyUpcoming(Date::model())
			->whereCourse($eCourse)
			->count();

	}

	/**
	 * Le compteur du bouton « Dates » de l'équipe : les dates à venir de toutes les
	 * formations du réseau, brouillons compris, comme la page qu'il ouvre. Les formations sont citées
	 * dans la même base, sur l'index `learningCourse.community`, puis `learningDate (course, startAt)`.
	 */
	public static function countUpcomingByCommunity(\structure\Structure $eStructureCommunity): int {

		return self::applyUpcoming(Date::model())
			->whereCourse('IN', new CourseModel()
				->select('id')
				->whereCommunity($eStructureCommunity)
				->getSql())
			->count();

	}

	/**
	 * Le nombre de dates à venir et la prochaine, sur les formations de réseau d'une liste, par une
	 * requête groupée comme les compteurs de `CourseLib::fillCounts()`. La prochaine date se pose
	 * aussi en élément (`eDateNext`, vide sans date à venir), dont l'e-mail d'annonce dit le jour et
	 * le prix. Les autres formations n'ont pas de date, et n'en portent pas non plus le compte : leurs
	 * écrans ne le lisent pas.
	 *
	 * Les dates à venir se posent aussi en entier (`cDateUpcoming`, dans l'ordre du calendrier),
	 * chacune avec `course` reposé sur la formation de la liste, dont la date reprend les montants
	 * qu'elle n'a pas : la carte et la tête de la fiche y comparent les montants, les financeurs et le
	 * paiement de chaque date (`CourseUi::getAccessSource()`), et l'onglet Prochaines dates du
	 * catalogue les liste (`getAgenda()`). Elles sont déjà lues pour trouver la prochaine.
	 *
	 * Le compte dit aussi si la formation a une date à venir (`hasDateUpcoming`), comme
	 * `CourseLib::fillHasDateUpcoming()` le dit d'une seule : la pause des inscriptions ne s'affiche
	 * qu'à cette condition (`Course::isEnrollmentPauseShown()`).
	 */
	public static function fillUpcoming(\Collection $cCourse): void {

		// Sans clone : les compteurs se posent sur les éléments de la liste, pas sur des copies.
		$cCourseNetwork = $cCourse->find(fn(Course $eCourse) => $eCourse->isDated(), clone: FALSE);

		if($cCourseNetwork->empty()) {
			return;
		}

		$cDateCount = self::applyUpcoming(Date::model())
			->select([
				'course',
				'dates' => new \Sql('COUNT(*)', 'int'),
				'dateNext' => new \Sql('MIN(startAt)')
			])
			->whereCourse('IN', $cCourseNetwork)
			->group('course')
			->getCollection(index: 'course');

		$cDateUpcoming = self::applyUpcoming(Date::model())
			->select(['id', 'course', 'startAt', 'endAt', 'minutes', 'offer', 'priceCustom', 'priceFunded', 'price', 'funding', 'fundingNote', 'cDateSequence' => Date::getSelection()['cDateSequence']])
			->whereCourse('IN', $cCourseNetwork)
			->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$eDateNextByCourse = [];
		$datesByCourse = [];

		foreach($cDateUpcoming as $eDate) {
			$eDateNextByCourse[$eDate['course']['id']] ??= $eDate;
			$datesByCourse[$eDate['course']['id']][] = $eDate;
		}

		foreach($cCourseNetwork as $eCourse) {

			$eCourse['cDateUpcoming'] = new \Collection($datesByCourse[$eCourse['id']] ?? []);

			foreach($eCourse['cDateUpcoming'] as $eDate) {
				$eDate['course'] = $eCourse;
			}

			if($cDateCount->offsetExists($eCourse['id'])) {
				$eCourse['dates'] = $cDateCount[$eCourse['id']]['dates'];
				$eCourse['dateNext'] = $cDateCount[$eCourse['id']]['dateNext'];
			} else {
				$eCourse['dates'] = 0;
				$eCourse['dateNext'] = NULL;
			}

			$eCourse['hasDateUpcoming'] = ($eCourse['dates'] > 0);

			$eCourse['eDateNext'] = $eDateNextByCourse[$eCourse['id']] ?? new Date();

		}

	}

	/**
	 * L'onglet Prochaines dates du catalogue : les dates à venir des formations d'une liste passée par
	 * `fillUpcoming()`, une ligne par date, dans l'ordre du calendrier. Une formation en ligne n'a pas
	 * de date et n'y paraît pas.
	 */
	public static function getAgenda(\Collection $cCourse): \Collection {

		$cDate = new \Collection();

		foreach($cCourse as $eCourse) {

			if($eCourse->isDated() === FALSE) {
				continue;
			}

			$cDate->mergeCollection($eCourse['cDateUpcoming']);

		}

		return $cDate->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC]);

	}

	/**
	 * Les dates de l'agenda rangées par mois de leur début, une collection par mois, sous sa clé
	 * `AAAA-MM`. Les dates arrivent triées, les mois aussi.
	 */
	public static function groupByMonth(\Collection $cDate): \Collection {

		$ccDate = new \Collection();

		foreach($cDate as $eDate) {

			$month = substr($eDate['startAt'], 0, 7);

			if($ccDate->offsetExists($month) === FALSE) {
				$ccDate[$month] = new \Collection();
			}

			$ccDate[$month][] = $eDate;

		}

		return $ccDate;

	}

	/**
	 * Les dates de `$cDate` qui ont encore une place que VIVEA finance : VIVEA finance la date, et ses
	 * places finançables (`seatsVivea`), quand elle en fixe un nombre, ne sont pas toutes prises
	 * (`Date::isViveaFull()`, sur les comptes de `DateEnrollmentLib::fillCounts()`). La règle ne lit
	 * que ces places : une date dont toutes les places sont prises, ou sur laquelle quelqu'un attend
	 * déjà, en est quand même, alors que la personne suivante y part en liste d'attente
	 * (`Date::isWaitingForNew()`).
	 */
	public static function filterViveaFundable(\Collection $cDate): \Collection {

		return $cDate->find(fn(Date $eDate) => (
			$eDate->hasViveaFunding() and
			$eDate->isViveaFull() === FALSE
		));

	}

	/**
	 * Le chiffre de chaque état sur les dates de `fillCounts()` : les inscriptions à confirmer, qui
	 * se comptent une à une parce que c'est à elles qu'on répond, puis les dates en liste d'attente et
	 * les dates complètes. Une date inscrite chez l'organisme n'a pas de compte (`Course::isExternal()`).
	 */
	public static function countByState(\Collection $cDate): array {

		$counts = array_fill_keys(self::STATES, 0);

		foreach($cDate as $eDate) {

			if($eDate['course']->isExternal()) {
				continue;
			}

			$counts[self::STATE_REQUESTED] += $eDate['requested'];

			foreach([self::STATE_WAITING, self::STATE_FULL] as $state) {
				if($eDate->isInState($state)) {
					$counts[$state]++;
				}
			}

		}

		return $counts;

	}

	/**
	 * Le nombre de dates de chaque mois de `groupByMonth()` que retient l'état d'un chiffre, toutes
	 * sans état, sous la clé du mois.
	 */
	public static function countByMonth(\Collection $ccDate, ?string $state): array {

		$counts = [];

		foreach($ccDate as $month => $cDate) {
			$counts[$month] = ($state === NULL) ? $cDate->count() : $cDate->find(fn(Date $eDate) => $eDate->isInState($state))->count();
		}

		return $counts;

	}

	/**
	 * La formation a-t-elle une date à venir ? Une date annulée ou passée ne compte pas : le visiteur
	 * du catalogue ne pourrait pas s'y inscrire. `new DateModel()` et non `Date::model()` : les étapes
	 * `Course::catalog.offer` et `Course::externalOnly.catalog` la citent depuis une closure du modèle.
	 */
	public static function existsUpcomingByCourse(Course $eCourse): bool {

		return self::applyUpcoming(new DateModel())
			->whereCourse($eCourse)
			->exists();

	}

	/**
	 * Le paiement en direct des dates suit la place de leur formation au catalogue
	 * (`Course::getOfferDirect()`, appelé par `CourseLib::updateCatalog()`). Une écriture de masse, en
	 * tableau : une seule valeur vaut pour toutes les dates, aucune règle propre à une date n'est à
	 * jouer, et la garde du paiement en ligne est dans la requête pour qu'un panneau enregistré entre
	 * temps ne soit pas défait. Elle touche aussi les dates passées, annulées ou fermées, que le
	 * réseau ne modifie plus (`Date::acceptUpdateOffer()`) : `NETWORK` et `NONE` y disent tous deux
	 * le paiement en direct, rien de ce qu'elles montrent ne change.
	 */
	public static function synchronizeOfferByCourse(Course $eCourse): void {

		Date::model()
			->whereCourse($eCourse)
			->whereOffer('!=', Date::TRAINEE)
			->update(['offer' => $eCourse->getOfferDirect()]);

	}

	/**
	 * Chaque date à venir de la formation a-t-elle sa page sur le site de l'organisme, et y en a-t-il
	 * au moins une ? C'est alors que la page de la formation devient facultative
	 * (`Course::externalUrl.uncovered`). `new DateModel()` et non `Date::model()` : l'étape la cite
	 * depuis `build()`.
	 */
	public static function hasExternalUrlOnEachUpcoming(Course $eCourse): bool {

		return (
			self::applyUpcoming(new DateModel())
				->whereCourse($eCourse)
				->exists() and
			self::applyUpcoming(new DateModel())
				->whereCourse($eCourse)
				->where('externalUrl IS NULL')
				->exists() === FALSE
		);

	}

	/**
	 * Une date planifiée à venir de la formation est-elle payée par le stagiaire sur le montant
	 * « Autre public » de la formation, qu'elle suit faute d'être personnalisée ? C'est alors que la
	 * formation ne peut plus vider ce montant ni le passer à 0 (`Course::price.trainee`).
	 * `new DateModel()` et non `Date::model()` : l'étape la cite depuis `build()`.
	 */
	public static function existsTraineeInheriting(Course $eCourse): bool {

		if($eCourse->isDated() === FALSE) {
			return FALSE;
		}

		return self::applyUpcoming(new DateModel())
			->whereCourse($eCourse)
			->whereOffer(Date::TRAINEE)
			->wherePriceCustom(FALSE)
			->exists();

	}

	/**
	 * La formation a-t-elle une date, quel que soit son état ? Une date annulée compte : elle reste
	 * lisible telle qu'elle a été retirée, sur place ou en visio, et le type de sa formation ne peut
	 * plus basculer sous elle (`Course::type.dated`). `new DateModel()` et non `Date::model()` :
	 * l'étape la cite depuis `build()`.
	 */
	public static function existsByCourse(Course $eCourse): bool {

		return new DateModel()
			->whereCourse($eCourse)
			->exists();

	}

	/**
	 * La date de la formation qui commence le plus tard, bornée à un statut quand il est donné.
	 */
	private static function getLastByCourse(Course $eCourse, ?string $status = NULL): Date {

		return new DateModel()
			->select(['offer'])
			->whereCourse($eCourse)
			->whereStatus($status, if: $status !== NULL)
			->sort(['startAt' => SORT_DESC, 'id' => SORT_DESC])
			->get();

	}

	/**
	 * Les personnes de la formation de la date (`cStaff`), que l'étape `Date::supervisor.owned` juge,
	 * et celles que le panneau propose (`cStaffChoice`) : une personne désactivée ne l'est plus, sauf
	 * à la date qu'elle anime déjà. Chacune porte son état dans le réseau, que le choix montre.
	 */
	public static function fillStaff(Date $e): void {

		$e->expects(['course' => ['community'], 'supervisor']);

		$e['cStaff'] = StaffLib::getByCourse($e['course']);
		$e['cStaffChoice'] = $e['cStaff']->find(fn(Staff $eStaff) => (
			$eStaff['supervisor']['status'] === Supervisor::ACTIVE or
			($e['supervisor']->notEmpty() and $eStaff['supervisor']->is($e['supervisor']))
		));

		SupervisorLib::fillStates($e['course']['community'], $e['cStaffChoice']->getColumnCollection('supervisor'));

	}

	/**
	 * La date neuve préremplie d'après une autre date de sa formation : ses réglages, sans ses jours,
	 * ses liens, ses inscrits ni ce qui a été fait sur elle (pause, quiz, lien envoyé). Le paiement
	 * reste décidé par `create()`, d'après la dernière date de la formation.
	 *
	 * Les liens sont ceux de la session copiée : la visio, le dossier et la page de l'organisme qu'ils
	 * désignent ne valent pas pour une autre session, et ne se reprennent que par la case du panneau.
	 * La copie d'une séance reprend ses horaires, jamais son jour, que l'écran laisse à saisir
	 * (`DateSequenceUi::getRow()`). Le formateur se reprend s'il est encore proposé à une date neuve.
	 */
	public static function prepareDuplicate(Date $e, Date $eDateSource): void {

		$e->expects(['cStaffChoice']);
		$eDateSource->expects(['supervisor', 'cDateSequence']);

		$properties = array_diff(self::getPropertiesCreate(), ['sequences', 'link', 'sharedFolderUrl', 'externalUrl']);

		$e->merge($eDateSource->extracts($properties));

		$cDateSequence = new \Collection();

		foreach($eDateSource['cDateSequence'] as $eDateSequenceSource) {
			$cDateSequence[] = new DateSequence($eDateSequenceSource->extracts(['startAt', 'endAt', 'mode', 'place']));
		}

		$e['cDateSequence'] = $cDateSequence;

		if(
			$eDateSource['supervisor']->notEmpty() and
			$e['cStaffChoice']->find(fn(Staff $eStaff) => $eStaff['supervisor']->is($eDateSource['supervisor']))->notEmpty()
		) {
			$e['supervisor'] = $eDateSource['supervisor'];
		}

		$e['eDateSource'] = $eDateSource;

	}

	public static function create(Date $e): void {

		$e->expects(['course', 'cDateSequence']);

		self::clearOtherFormat($e);

		Date::model()->beginTransaction();

			// Une formation effacée entre le chargement et le verrou a emporté ses dates : la date
			// neuve n'aurait plus de formation, et l'ajout se refuse au lieu de s'annoncer.
			if(CourseLib::lockCatalog($e['course']) === FALSE) {
				Date::model()->commit();
				Date::fail('courseDeleted');
				return;
			}

			// Une date neuve reprend le paiement de la dernière date de sa formation : un réseau qui
			// ajoute une session la vend comme les précédentes, et la change ensuite dans l'onglet
			// Diffusion. Une date annulée ne se vend plus et peut garder un paiement dépassé : elle ne
			// sert de modèle qu'à défaut d'une date maintenue. La première date d'une formation se paie
			// en direct. Ses montants, eux, sont ceux qu'elle lit, les siens ou ceux de sa formation :
			// sans montant « Autre public » non nul à encaisser, le paiement en ligne ne se reprend pas,
			// comme `Date::offer.priced` le refuserait à l'écran. Le paiement en direct suit la place de
			// la formation au catalogue (`Course::getOfferDirect()`), et non la date reprise, qui l'a
			// peut-être pris sous une autre.
			$eDateLast = self::getLastByCourse($e['course'], Date::PLANNED);

			if($eDateLast->empty()) {
				$eDateLast = self::getLastByCourse($e['course']);
			}

			$e['offer'] = (
				$eDateLast->notEmpty() and
				$eDateLast['offer'] === Date::TRAINEE and
				$e->acceptTraineeOffer()
			) ? Date::TRAINEE : $e['course']->getOfferDirect();

			parent::create($e);

			DateSequenceLib::replaceForDate($e, $e['cDateSequence']);

			CourseLib::synchronizeType($e['course']);
			CourseLib::touch($e['course']);

		Date::model()->commit();

	}

	/**
	 * Quand les séances sont écrites, les bornes de la date le sont avec elles (`Date::properties()`
	 * les a posées), et la marque de la formation se recalcule.
	 */
	public static function update(Date $e, array $properties): void {

		$e->expects(['course']);

		$withSequences = in_array('sequences', $properties);

		if($withSequences) {
			$properties = array_values(array_unique([...array_diff($properties, ['sequences']), 'startAt', 'endAt']));
		}

		if(
			$withSequences or
			in_array('link', $properties)
		) {
			$e->expects(['cDateSequence']);
			self::clearOtherFormat($e);
			$properties = array_values(array_unique([...$properties, 'link', 'sharedFolderUrl']));
		}

		Date::model()->beginTransaction();

			// Les verrous dans l'ordre de `CourseLib::updateCatalog()` : la formation, puis la date. Une
			// suppression de la formation ou de la date seule, validée entre le chargement et le verrou,
			// a effacé la date et ses séances : rien ne se réécrit sur elle, et la modification se refuse
			// au lieu de s'annoncer enregistrée.
			$courseLocked = in_array('offer', $properties)
				? CourseLib::lockOfferDirect($e)
				: CourseLib::lockCatalog($e['course']);

			// L'élément posté porte déjà le nouveau jour et le nouveau lien : les anciens se lisent ici,
			// avant l'écriture.
			$eDateBefore = $courseLocked
				? Date::model()
					->select(['startAt', 'endAt', 'link'])
					->whereId($e['id'])
					->getForUpdate()
				: new Date();

			if($eDateBefore->empty()) {
				Date::model()->commit();
				Date::fail('updateDeleted');
				return;
			}

			// La personne choisie encadre encore la formation : `StaffLib::delete()` la retire sous le
			// même verrou de la formation, et la relecture verrouillante voit un retrait validé pendant
			// l'attente. Retirer le formateur de la date ne relit rien.
			if(
				in_array('supervisor', $properties) and
				$e['supervisor']->notEmpty() and
				Staff::model()
					->whereCourse($e['course'])
					->whereSupervisor($e['supervisor'])
					->getForUpdate()
					->empty()
			) {
				Date::model()->commit();
				Date::fail('supervisor.owned');
				return;
			}

			// Un lien changé ou effacé n'est plus celui que les personnes confirmées ont reçu : la
			// trace de l'envoi repart à vide dans la même écriture, et rien ne part de lui-même. La
			// carte de la date redemande l'envoi, l'inscrit relit que le lien lui sera envoyé.
			if(
				in_array('link', $properties) and
				$eDateBefore['link'] !== $e['link']
			) {
				$e['linkMailedAt'] = NULL;
				$properties[] = 'linkMailedAt';
				DateEnrollmentLib::clearLinkMailed($e);
			}

			parent::update($e, $properties);

			if($withSequences) {
				DateSequenceLib::replaceForDate($e, $e['cDateSequence']);
				CourseLib::synchronizeType($e['course']);
			}

			// Le rappel est parti pour l'ancien jour : il repart pour le nouveau. Une autre heure le
			// même jour ne relance rien, le rappel en était juste.
			if(
				in_array('startAt', $properties) and
				substr($eDateBefore['startAt'], 0, 10) !== substr($e['startAt'], 0, 10)
			) {
				DateEnrollmentLib::resetRemindedByDate($e);
			}

			// La réunion Zoom de la date suit son horaire, une fois la modification validée.
			if(
				(in_array('startAt', $properties) and $eDateBefore['startAt'] !== $e['startAt']) or
				(in_array('endAt', $properties) and $eDateBefore['endAt'] !== $e['endAt'])
			) {
				VisioLib::updateZoomMeeting($e);
			}

			CourseLib::touch($e['course']);

		Date::model()->commit();

	}

	/**
	 * Ouvre le quiz de la formation aux personnes confirmées de la date, une fois : la date se pose
	 * dans la condition de l'écriture, et un second geste, même simultané, ne touche rien. Les
	 * e-mails partent dans la même transaction, mis en file par `SendLib` : une chute annule
	 * l'ouverture et les e-mails ensemble, et le geste se refait. Rien ne remet l'ouverture à vide.
	 * Rend le nombre d'e-mails partis, aucun quand le quiz était déjà ouvert.
	 */
	public static function openQuiz(Date $e): int {

		LessonLib::fillQuizCounts($e['eLessonQuiz']);

		$e['quizOpenedAt'] = new \Sql('NOW()');

		Date::model()->beginTransaction();

			$affected = Date::model()
				->select(['quizOpenedAt'])
				->whereQuizOpenedAt(NULL)
				->update($e);

			if($affected === 0) {
				Date::model()->commit();
				Date::fail('quizAlreadyOpened');
				return 0;
			}

			$mails = DateEnrollmentLib::sendQuizOpened($e);

		Date::model()->commit();

		return $mails;

	}

	/**
	 * Les dates d'une liste de formations dont le questionnaire de satisfaction reste à envoyer, pour
	 * « À faire » de l'accueil du réseau, celles qui finissent le plus tôt d'abord : non annulées, sans
	 * envoi, de leur dernier jour jusqu'à `SURVEY_TODO_DAYS` jours après. L'envoi est permis dès le
	 * premier jour (`Date::acceptSendSurvey()`), mais la ligne attend la fin de la formation, que les
	 * stagiaires jugent entière (décidé le 2026-12-04). Ce n'est qu'un préfiltre, chaque date se juge
	 * ensuite par `Date::assertSendSurvey()`. Sans formation, aucune requête : un `IN` vide ne doit pas partir.
	 */
	public static function getSurveyToSendByCourses(\Collection $cCourse): \Collection {

		if($cCourse->empty()) {
			return new \Collection();
		}

		return Date::model()
			->select(Date::getSelection())
			->whereCourse('IN', $cCourse)
			->whereStatus(Date::PLANNED)
			->whereSurveyMailedAt(NULL)
			->whereEndAt('<', date('Y-m-d', strtotime(\Clock::date().' + 1 DAY')))
			->whereEndAt('>=', date('Y-m-d', strtotime(\Clock::date().' - '.self::SURVEY_TODO_DAYS.' DAY')))
			->sort(['endAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Envoie le questionnaire de satisfaction aux personnes confirmées de la date, une fois, dans la
	 * forme de `openQuiz()` : l'envoi se pose dans la condition de l'écriture, et un second geste,
	 * même simultané, ne touche rien. Dans la même transaction, la date garde l'introduction du réseau
	 * et ses questions telles qu'elles sont à l'envoi (`SurveyQuestionLib::createByDate()`), et les
	 * e-mails sont mis en file : une chute annule le tout, et le geste se refait. Rien ne remet
	 * l'envoi à vide. Rend le nombre d'e-mails partis.
	 */
	public static function sendSurvey(Date $e): int {

		$e->expects(['startAt', 'course' => ['name', 'community']]);

		$eCommunity = \structure\CommunityLib::getByStructure($e['course']['community']);

		$e['surveyMailedAt'] = \Clock::datetime();
		$e['surveyIntro'] = self::getSurveyIntro($e, $eCommunity['learningSurveyIntro']);

		Date::model()->beginTransaction();

			// Les questions se lisent dans la transaction, au plus près de leur copie.
			$cEnrollmentQuestion = EnrollmentQuestionLib::getSurveyByCourse($e['course']);

			if($cEnrollmentQuestion->empty()) {
				Date::model()->commit();
				Date::fail('surveyEmpty');
				return 0;
			}

			$affected = Date::model()
				->select(['surveyMailedAt', 'surveyIntro'])
				->whereSurveyMailedAt(NULL)
				->update($e);

			if($affected === 0) {
				Date::model()->commit();
				Date::fail('surveyAlreadyMailed');
				return 0;
			}

			SurveyQuestionLib::createByDate($e, $cEnrollmentQuestion);

			$e['surveyQuestions'] = $cEnrollmentQuestion->count();

			$mails = DateEnrollmentLib::sendSurvey($e);

		Date::model()->commit();

		return $mails;

	}

	/**
	 * L'introduction du réseau telle que la date la garde : ses repères remplacés par le nom de la
	 * formation, encodé puisque le texte est riche, et par le premier jour de la date en JJ/MM/AAAA.
	 */
	public static function getSurveyIntro(Date $e, ?string $intro): ?string {

		if($intro === NULL) {
			return NULL;
		}

		$day = implode('/', array_reverse(explode('-', substr($e['startAt'], 0, 10))));

		return str_replace(
			[Date::SURVEY_INTRO_COURSE, Date::SURVEY_INTRO_DAY],
			[encode($e['course']['name']), $day],
			$intro
		);

	}

	/**
	 * Envoie le lien de la visio aux personnes qui l'attendent : les personnes cochées sur une date que
	 * VIVEA finance, toutes les autres ailleurs. La décision se prend ici, sous le verrou, sur la
	 * date relue, jamais d'après une liste vide : un POST sans case servirait toute une date VIVEA.
	 * Le verrou est celui que prend une confirmation (`DateEnrollmentLib::confirm()`). Les e-mails
	 * partent dans la même transaction, mis en file par `SendLib` : une chute annule les traces et
	 * les e-mails ensemble, et le geste se refait. Rend le nombre d'e-mails partis.
	 *
	 * Sur une date qui a une réunion Zoom, chaque personne reçoit son lien personnel, créé chez Zoom
	 * avant la transaction (`VisioLib::createZoomRegistrants()`) : ni ses appels réseau ni son verrou
	 * ne tiennent les verrous de la date. Une personne confirmée entre ces appels et la transaction n'a
	 * pas encore de lien, et l'attend comme celles dont le lien a échoué : rien ne lui part, sa trace
	 * reste vide, et le même geste la sert ensuite. Les échecs se lèvent après la transaction, une
	 * fois les autres e-mails partis, un par cause, précédés de `linkMailedOthers` quand d'autres
	 * l'ont reçu.
	 *
	 * Les liens personnels créés chez Zoom avant la transaction le sont d'après la liste lue sans
	 * verrou : une personne de cette liste dont la ligne change ensuite (annulée, déplacée, lien de la
	 * date changé) garde un lien que rien ne lui envoie. Une ligne annulée ou déplacée retire le sien
	 * (`VisioLib::deleteZoomRegistrants()`), mais seulement s'il était déjà gardé à ce moment-là.
	 *
	 * Les invités de la formation qui attendent leur lien Zoom le reçoivent au même geste, dans le
	 * même ordre : lien créé avant la transaction (`VisioLib::createZoomGuestRegistrants()`), e-mail
	 * dans la transaction (`VisioLib::sendZoomGuestLinks()`), échecs levés après. Ils ne sont pas
	 * cochés sur une date VIVEA, et le geste les sert sans personne confirmée. Leurs e-mails comptent
	 * dans le nombre rendu, mais ne tracent pas l'envoi sur la date, qui dit ce que les inscrits ont reçu.
	 */
	public static function sendLink(Date $e, array $dateEnrollmentIds = []): int {

		$e->expects(['link', 'course']);

		$cDateEnrollmentByFailure = VisioLib::createZoomRegistrants($e, self::getLinkChosen($e, DateEnrollmentLib::getLinkRecipients(new \Collection([$e])), $dateEnrollmentIds));

		$guestFailures = VisioLib::createZoomGuestRegistrants($e);

		Date::model()->beginTransaction();

			self::lock($e);

			$eDate = self::getById($e['id']);

			// La date relue dit l'état que le verrou garde : lien changé, effacé, date annulée.
			if(
				$eDate->empty() or
				$eDate['link'] === NULL or
				$eDate['link'] !== $e['link'] or
				$eDate->isLinkOpen() === FALSE
			) {
				Date::model()->commit();
				Date::fail('linkChanged');
				return 0;
			}

			$cDateEnrollmentRecipient = DateEnrollmentLib::getLinkRecipients(new \Collection([$eDate]));

			$cDateEnrollment = self::getLinkChosen($eDate, $cDateEnrollmentRecipient, $dateEnrollmentIds);

			$guestMails = VisioLib::sendZoomGuestLinks($eDate);

			// Un invité dont le lien a échoué attend encore : sa cause se lit seule, sans refus de l'envoi.
			if(
				$cDateEnrollment->empty() and
				$guestMails === 0 and
				$guestFailures === []
			) {
				Date::model()->commit();
				if($cDateEnrollmentRecipient->empty()) {
					Date::fail('linkAlreadyMailed');
				} else {
					Date::fail('linkNoRecipient', wrapper: 'dateEnrollments');
				}
				return 0;
			}

			$mails = DateEnrollmentLib::sendLinked($cDateEnrollment);

			// L'envoi n'est tracé sur la date que si un e-mail est parti à une personne confirmée : une
			// personne confirmée ensuite ne reçoit le lien avec sa confirmation qu'une fois l'envoi fait
			// (`prepareLinkMailed()`).
			if($mails > 0) {

				$eDate['linkMailedAt'] = \Clock::datetime();

				Date::model()
					->select(['linkMailedAt'])
					->update($eDate);

				$e['linkMailedAt'] = $eDate['linkMailedAt'];

			}

		Date::model()->commit();

		$mails += $guestMails;

		// Le succès de l'envoi aux autres se dit avant les échecs : sans lui, le message laisserait
		// croire que rien n'est parti.
		if(
			$mails > 0 and
			($cDateEnrollmentByFailure !== [] or $guestFailures !== [])
		) {
			Date::fail('linkMailedOthers');
		}

		foreach($cDateEnrollmentByFailure as $fail => $cDateEnrollmentFail) {
			Date::fail($fail, ['cDateEnrollment' => $cDateEnrollmentFail]);
		}

		VisioLib::failZoomGuests($guestFailures);

		return $mails;

	}

	/**
	 * Les personnes cochées sur une date que VIVEA finance, toutes les autres ailleurs. Des clés
	 * comparées en PHP : les identifiants postés n'entrent dans aucune requête.
	 */
	private static function getLinkChosen(Date $eDate, \Collection $cDateEnrollment, array $dateEnrollmentIds): \Collection {

		if($eDate->hasViveaFunding() === FALSE) {
			return $cDateEnrollment;
		}

		$dateEnrollmentIds = array_map(intval(...), $dateEnrollmentIds);

		return $cDateEnrollment->find(fn(DateEnrollment $eDateEnrollment) => in_array($eDateEnrollment['id'], $dateEnrollmentIds, TRUE));

	}

	/**
	 * Le lien d'une date sans séance en visio ne veut rien dire : il ne s'écrit pas, quoi qu'on lui
	 * poste, et la trace de son envoi repart à vide avec lui (`update()`). Le dossier partagé part avec
	 * ce lien et n'a de sens qu'avec lui. Le lieu d'une séance en visio s'efface de même, séance par
	 * séance (`DateSequenceLib::create()`).
	 */
	private static function clearOtherFormat(Date $e): void {

		if($e->hasMode(DateSequence::REMOTE) === FALSE) {
			$e['link'] = NULL;
			$e['sharedFolderUrl'] = NULL;
		}

	}

	/**
	 * Pose les verrous exclusifs d'InnoDB sur la formation puis sur la date, tenus jusqu'au COMMIT
	 * de la transaction ouverte : une seconde inscription sur la même date attend là. Un `UPDATE`
	 * qui ne change rien verrouille quand même la ligne qu'il trouve. L'écriture de `status` sur
	 * lui-même ne dépend pas de ce que l'élément a chargé, qu'une annulation concurrente a pu
	 * périmer. Le nombre de lignes touchées vaut toujours 0, la connexion ne comptant que les lignes
	 * changées : rien ne le lit.
	 *
	 * Pris avant toute lecture qu'il garde. La formation passe d'abord, dans l'ordre de toute
	 * transaction qui écrit une formation et ses dates (`CourseLib::updateCatalog()`, `create()`,
	 * `update()` et `delete()` d'ici) : dans l'ordre inverse, deux transactions croisées
	 * s'interbloquent (1213), InnoDB en défait une et l'utilisateur reçoit une erreur. Le retour de
	 * `lockCatalog()` ne se lit pas : une date peut partir seule, sa formation restant, et c'est donc
	 * la date que l'appelant relit sous ce verrou avant d'écrire sur elle, comme
	 * `DateEnrollmentLib::getClosedReason()`. Un appelant qui n'écrit pas la date mais une ligne
	 * qu'elle porte s'en passe, quand son écriture conditionnée ne trouve plus cette ligne une fois
	 * la date partie, comme `DateEnrollmentLib::giveSeat()`.
	 */
	public static function lock(Date $e): void {

		$e->expects(['course']);

		CourseLib::lockCatalog($e['course']);

		Date::model()->update($e, ['status' => new \Sql('status')]);

	}

	/**
	 * L'écriture de la date précède celle des inscriptions et tient son verrou, comme `lock()` à
	 * l'inscription : une inscription concurrente attend, puis trouve la date annulée.
	 */
	public static function cancel(Date $e): void {

		$e['status'] = Date::CANCELED;

		Date::model()->beginTransaction();

			self::update($e, ['status']);

			DateEnrollmentLib::cancelByDate($e);

			VisioLib::deleteZoomMeeting($e);

			CourseLib::synchronizeType($e['course']);

		Date::model()->commit();

	}

	public static function delete(Date $e): void {

		$e->expects(['course']);

		// Les lignes parties payer sans paiement depuis `PAYING_KEEP_DAYS` partent d'abord, comme à
		// la purge de la nuit, hors de la transaction : leur lien se retire chez Stripe. Les plus
		// récentes retiennent la date (`deletePaying`).
		DateEnrollmentLib::purgePaying($e);

		Date::model()->beginTransaction();

			// La formation est écrite à la fin : son verrou vient avant celui de la date, dans l'ordre
			// de `CourseLib::updateCatalog()`. Une formation effacée entre-temps a emporté ses dates.
			if(CourseLib::lockCatalog($e['course']) === FALSE) {
				Date::model()->commit();
				return;
			}

			// Le verrou avant de compter les inscrits, comme à l'inscription : une inscription
			// validée pendant l'attente est vue, et aucune ne se pose après le compte.
			self::lock($e);

			// Une date qui a eu des inscrits, même tous annulés, garde leur liste : c'est la trace
			// de qui s'est inscrit, de qui a annulé et quand. Elle s'annule, elle ne s'efface pas.
			if(DateEnrollmentLib::existsByDate($e)) {
				Date::model()->commit();
				Date::fail('deleteEnrolled');
				return;
			}

			// Une ligne qui peut encore recevoir un paiement retient la date : effacée, l'argent
			// arriverait sans personne à qui le rattacher.
			if(DateEnrollmentLib::existsPayingByDate($e)) {
				Date::model()->commit();
				Date::fail('deletePaying');
				return;
			}

			// Une date passée sans inscrit peut porter une feuille signée, déposée sans personne
			// confirmée : elle partirait orpheline avec la date.
			if(DateSheet::model()->whereDate($e)->exists()) {
				Date::model()->commit();
				Date::fail('deleteSheets');
				return;
			}

			DateSequenceLib::deleteByDate($e);

			VisioLib::deleteZoomMeeting($e);

			parent::delete($e);

			CourseLib::synchronizeType($e['course']);
			CourseLib::touch($e['course']);

		Date::model()->commit();

	}

	/**
	 * Avec la formation, sans la dater : c'est elle qui disparaît, avec les inscrits de ses dates.
	 * Appelée sous la transaction de `CourseLib::delete()`, à qui elle rend les lignes dont le
	 * paiement se retire après le commit (`DateEnrollmentLib::deleteByDate()`).
	 */
	public static function deleteByCourse(Course $eCourse): \Collection {

		$cDate = Date::model()
			->select(['id', 'course'])
			->whereCourse($eCourse)
			->getCollection();

		$cDateEnrollmentPayment = new \Collection();

		foreach($cDate as $eDate) {
			$cDateEnrollmentPayment->mergeCollection(DateEnrollmentLib::deleteByDate($eDate));
			DateSequenceLib::deleteByDate($eDate);
			DateCertificateLib::deleteByDate($eDate);
			VisioLib::deleteZoomMeeting($eDate);
			parent::delete($eDate);
		}

		return $cDateEnrollmentPayment;

	}

}
?>
