<?php
namespace learning;

/**
 * L'inscription d'un compte à une formation, et la ferme au nom de laquelle il la suit.
 *
 * La ferme ne sert qu'à être notée. Elle se choisit une fois, à l'inscription, et seulement par un
 * compte qui a plusieurs fermes ; les autres n'ont rien à choisir.
 */
class EnrollmentLib extends EnrollmentCrud {

	/**
	 * L'e-mail d'une demande annulée par l'équipe : le réseau écrit le titre et un texte qui passe
	 * sous le haut de l'e-mail, le code garde le reste.
	 */
	public static function getCustomizeTypes(): array {

		return [
			Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY => [
				'variables' => ['formation', 'reseau'],
				'blocks' => [],
				'accept' => fn(\structure\Structure $eStructure): bool => \structure\StructureLib::getById($eStructure, ['type'])->isCommunity(),
				'example' => fn(\structure\Structure $eStructure, \Element $eShop, int $example): Enrollment => self::getCustomizeExample($eStructure, $example),
				'ui' => EnrollmentUi::class,
				'mail' => fn(\Element $eElement, ?string $subject, string $template): array => new EnrollmentUi()->getCustomizePreview(Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY, $eElement, $subject, $template),
				'label' => fn(): string => EnrollmentUi::getCustomizeLabel(Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY)
			]
		];

	}

	/**
	 * Une demande fabriquée, jamais écrite et sans inscrit réel, sur la formation du réseau d'où l'on
	 * vient (`$courseId`), à défaut sur une formation d'exemple.
	 */
	public static function getCustomizeExample(\structure\Structure $eStructure, int $courseId = 0): Enrollment {

		$eStructure = \structure\StructureLib::getById($eStructure, ['id', 'name', 'legalEmail']);

		$eCourse = ($courseId > 0)
			? Course::model()
				->select(['id', 'name', 'community' => ['name', 'legalEmail']])
				->whereId($courseId)
				->whereCommunity($eStructure)
				->get()
			: new Course();

		if($eCourse->empty()) {
			$eCourse = new Course(['id' => NULL, 'name' => NULL, 'community' => $eStructure]);
		}

		return new Enrollment([
			'course' => $eCourse,
			'status' => Enrollment::REQUESTED,
			'user' => new \user\User(['email' => 'exemple@example.org']),
			'eSupervisorContact' => $eCourse->exists() ? SupervisorLib::getContactByCourse($eCourse) : new Supervisor()
		]);

	}

	/**
	 * L'e-mail de test du panneau, à qui le demande : la demande d'exemple, jamais celle de la personne.
	 */
	public static function getTestMail(Enrollment $e): array {

		$eStructure = $e['course']['community'];

		[$subject, $template] = CommunityLib::getMailTemplate($eStructure, Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY);

		[$title, $text, $html] = new EnrollmentUi()->getCustomizePreview(Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY, self::getCustomizeExample($eStructure, $e['course']['id']), $subject, $template);

		return ['[test] '.$title, $text, $html];

	}

	public static function sendTest(Enrollment $e, string $email): void {

		\main\MailLib::getInstance()
			->setTo($email)
			->setContent(...self::getTestMail($e))
			->send();

	}

	/**
	 * La réponse à la prise en charge ne se construit que là où la question se pose : ailleurs, elle
	 * reste `NULL`, et une valeur postée à la main ne s'écrit pas. Le statut VIVEA passe avant les
	 * champs personnels, dont il dit ce qui se demande (`Enrollment::getPersonalAsked()`). Le prénom
	 * ne se construit que pour un compte qui n'en a pas.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): \Closure {

		return fn(Enrollment $e) => array_merge(
			$e->isFirstNameMissing() ? ['firstName'] : [],
			['structure'],
			$e->hasFundingQuestion() ? ['fundingRequested'] : [],
			$e->hasViveaQuestion() ? ['vivea'] : [],
			$e->hasPersonalFields() ? array_merge(DateEnrollmentLib::getPropertiesPersonal(), ['deliveryAddress', 'answers']) : [],
			$e->hasConditions() ? ['conditions'] : []
		);

	}

	/**
	 * Ce que le panneau d'inscription à une formation en ligne de réseau demande
	 * (`Course::isEnrollmentPersonal()`), comme une date (`DateEnrollmentLib::preparePersonal()`) : le
	 * réseau et ses conditions (`eStructureCommunity`), les questions, la copie du compte. Ailleurs,
	 * `eStructureCommunity` reste vide et rien ne se demande (`Enrollment::hasPersonalFields()`).
	 */
	public static function preparePersonal(Enrollment $e): void {

		$e->expects(['user', 'course']);

		$e->merge(array_fill_keys(DateEnrollmentLib::getPropertiesPersonal(), NULL) + [
			'conditionsAcceptedAt' => NULL,
		]);

		if($e['course']->isEnrollmentPersonal() === FALSE) {
			$e['eStructureCommunity'] = new \structure\Structure();
			$e['vivea'] = NULL;
			$e['cEnrollmentQuestion'] = new \Collection();
			$e['cEnrollmentAnswer'] = new \Collection();
			$e['eUserPersonal'] = new \user\User();
			$e['eStructureAddress'] = new \structure\Structure();
			$e['structureAddressFollows'] = FALSE;
			$e['firstNameMissing'] = FALSE;
			return;
		}

		$eStructureCommunity = \structure\StructureLib::getById($e['course']['community']);
		// Lu ici plutôt que par `community()`, pour la même raison que dans
		// `DateEnrollmentLib::getCreateElement()` : des conditions changées se lisent à la demande suivante.
		$eStructureCommunity['community'] = \structure\CommunityLib::getByStructure($eStructureCommunity);

		$e['eStructureCommunity'] = $eStructureCommunity;

		DateEnrollmentLib::preparePersonal($e);

		$e['firstNameMissing'] = (
			$e['eUserPersonal']->notEmpty() and
			$e['eUserPersonal']['firstName'] === NULL
		);

	}

	/**
	 * Pose sur la formation si « S'inscrire » ouvre le panneau d'inscription (`enrollmentPanel`), que
	 * lisent le bouton et le compte créé sur place (`Course::hasEnrollmentPanel()`), par la seule règle
	 * `Enrollment::hasPanel()`, sur l'inscription que le panneau ouvrirait. `onlineConfirm` est posé
	 * sur la formation avant.
	 */
	public static function fillPanel(Course $eCourse, \user\User $eUser): void {

		$eEnrollment = new Enrollment([
			'user' => $eUser,
			'course' => $eCourse,
		]);

		self::preparePersonal($eEnrollment);

		$eCourse['enrollmentPanel'] = $eEnrollment->hasPanel();

	}

	/**
	 * Le réglage d'inscription du réseau auteur d'une formation en ligne
	 * (`structure\Community::learningOnlineConfirm`), que les pages posent sur la formation
	 * (`onlineConfirm`) pour le bouton, le panneau et la question. Une formation de l'équipe, d'un
	 * groupe ou à dates n'en a pas : son inscription est toujours acquise. L'équipe du réseau qui
	 * l'écrit n'en a pas non plus, elle n'a rien à se demander à elle-même : la règle tient ici, et
	 * non dans chacun de ses lecteurs, pour que le bouton, le panneau et l'état écrit par `create()`
	 * ne puissent pas se contredire. Lu par
	 * `CommunityLib::getByStructure()` et non par `community()`, dont le cache statique tient tout le
	 * processus : un réglage changé vaut dès la demande suivante.
	 */
	public static function getOnlineConfirm(Course $eCourse): ?string {

		if($eCourse->isNetwork() === FALSE) {
			return NULL;
		}

		return self::getOnlineConfirmByCommunity($eCourse, \structure\CommunityLib::getByStructure($eCourse['community']));

	}

	/**
	 * Le même réglage, lu sur le réseau que la page a déjà lu, la fiche s'en servant aussi pour
	 * l'adresse publique d'une date : `$eCommunity` est celui de la formation, vide pour une
	 * formation qui n'est pas de réseau.
	 */
	public static function getOnlineConfirmByCommunity(Course $eCourse, \structure\Community $eCommunity): ?string {

		if(
			$eCourse->isNetwork() === FALSE or
			$eCourse->isDated() or
			$eCourse->canWrite()
		) {
			return NULL;
		}

		return $eCommunity['learningOnlineConfirm'];

	}

	/**
	 * L'état que prend une inscription envoyée maintenant, sur le modèle de
	 * `DateEnrollmentLib::getStatusForNew()` : à confirmer par le réseau toujours sous `ALWAYS`, sous
	 * `FUNDING` quand la personne demande une prise en charge, sinon acquise. Une réponse absente
	 * sous `FUNDING` est celle d'une inscription écrite sans la question, qui n'a rien demandé.
	 */
	public static function getStatusForNew(?string $onlineConfirm, ?bool $fundingRequested): string {

		return match($onlineConfirm) {
			NULL, \structure\Community::IMMEDIATE => Enrollment::CONFIRMED,
			\structure\Community::ALWAYS => Enrollment::REQUESTED,
			\structure\Community::FUNDING => ($fundingRequested === TRUE) ? Enrollment::REQUESTED : Enrollment::CONFIRMED,
		};

	}

	/**
	 * Les fermes du compte connecté, parmi lesquelles il choisit celle de l'inscription. Une ferme
	 * école ou une ferme projet n'en est pas une : c'est le filtre de
	 * `StructureLib::hasProducerByUser()`.
	 *
	 * Pour une formation de groupe, les fermes rattachées à ce groupe passent en tête : c'est parmi
	 * elles que se trouve celle que `getPreselected()` coche, et un compte qui a quarante fermes la
	 * verrait sinon au milieu de la liste, hors de l'écran. La condition sur le groupe est dans le
	 * `ON` : dans le `WHERE`, elle écarterait les fermes non rattachées au lieu de les ranger après.
	 * Une ferme rattachée au nom de deux comptes y figure deux fois, et l'index par id n'en garde
	 * qu'une.
	 */
	public static function getStructures(Course $eCourse = new Course()): \Collection {

		$eUser = \user\ConnectionLib::getOnline();

		if($eUser->empty()) {
			return new \Collection();
		}

		// L'adresse du siège préremplit celle d'un compte qui n'en a pas (`DateEnrollmentLib::prepareStructureAddress()`).
		// `version` pour la lecture des critères d'une formation à la comptabilité dans Ouvretaferme, qui
		// ouvre la base de chaque structure et la migre à la version qu'elle lit (`company\LearningLib::getChecksMet()`).
		$mStructure = \structure\Structure::model()
			->join(\structure\Member::model(), 'm1.id = m2.structure')
			->select(['id', 'name', 'version', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity'])
			->where('m1.type', \structure\Structure::PRODUCER)
			->where('m1.producerType', 'NOT IN', \structure\StructureSetting::PRODUCER_TYPES_COLLECTIVE)
			->where('m1.status', \structure\Structure::ACTIVE)
			->where('m2.user', $eUser)
			->where('m2.status', \structure\Member::IN);

		if(
			$eCourse->empty() or
			$eCourse->isTeam()
		) {
			$mStructure->sort(new \Sql('m1.id ASC'));
		} else {
			$mStructure
				->join(\structure\Affiliation::model(), 'm1.id = m3.structureProducer AND m3.structureCommunity = '.$eCourse['community']['id'], 'LEFT')
				->sort(new \Sql('m3.id IS NULL ASC, m1.id ASC'));
		}

		return $mStructure->getCollection(index: 'id');

	}

	/**
	 * La ferme proposée d'office : celle du compte qui est rattachée au groupe auteur de la
	 * formation. Une formation de l'équipe n'en propose aucune.
	 */
	public static function getPreselected(Course $eCourse, \Collection $cStructure): \structure\Structure {

		if(
			$eCourse->isTeam() or
			$cStructure->empty()
		) {
			return new \structure\Structure();
		}

		$eAffiliation = \structure\Affiliation::model()
			->select('structureProducer')
			->whereStructureCommunity($eCourse['community'])
			->whereStructureProducer('IN', $cStructure)
			->get();

		if($eAffiliation->empty()) {
			return new \structure\Structure();
		}

		return $cStructure[$eAffiliation['structureProducer']['id']];

	}

	/**
	 * L'inscription confirmée du compte, la seule qui ouvre la lecture : une demande se lit par
	 * `getRequestByUserAndCourse()`. Tous les accesseurs de ce Lib sont bornés aux confirmées, sauf
	 * ceux qui le disent par leur nom.
	 */
	public static function getByUserAndCourse(\user\User $eUser, Course $eCourse): Enrollment {

		if($eUser->empty()) {
			return new Enrollment();
		}

		$eEnrollment = Enrollment::model()
			->select(Enrollment::getSelectionWithoutCourse())
			->whereUser($eUser)
			->whereCourse($eCourse)
			->whereStatus(Enrollment::CONFIRMED)
			->get();

		if($eEnrollment->notEmpty()) {
			$eEnrollment['course'] = $eCourse;
		}

		return $eEnrollment;

	}

	/**
	 * La demande du compte, encore à confirmer, que la fiche montre « Demande envoyée ».
	 */
	public static function getRequestByUserAndCourse(\user\User $eUser, Course $eCourse): Enrollment {

		if($eUser->empty()) {
			return new Enrollment();
		}

		$eEnrollment = Enrollment::model()
			->select(Enrollment::getSelectionWithoutCourse())
			->whereUser($eUser)
			->whereCourse($eCourse)
			->whereStatus(Enrollment::REQUESTED)
			->get();

		if($eEnrollment->notEmpty()) {
			$eEnrollment['course'] = $eCourse;
		}

		return $eEnrollment;

	}

	/**
	 * Le compte est-il inscrit à la formation ? La question de `Course::canRead()` pour la formation
	 * en ligne d'un réseau, posée sans charger l'inscription. Un visiteur n'est inscrit à rien.
	 */
	public static function isEnrolled(\user\User $eUser, Course $eCourse): bool {

		if($eUser->empty()) {
			return FALSE;
		}

		return Enrollment::model()
			->whereUser($eUser)
			->whereCourse($eCourse)
			->whereStatus(Enrollment::CONFIRMED)
			->exists();

	}

	/**
	 * Les inscriptions du compte à des formations qui lui restent ouvertes. Une formation repassée en
	 * brouillon y reste : rien n'empêche de dépublier une formation qui a des inscrits (`doUpdateStatus`,
	 * `page/course.p.php`), et l'inscrit doit la retrouver, même si sa fiche ne s'ouvre plus
	 * (`isReadable`, posé par la page). Elle en sort quand elle ne lui est plus ouverte du tout
	 * (`canRead()`, une promotion retirée par exemple) ou que sa structure ferme les formations.
	 */
	public static function getByUser(\user\User $eUser): \Collection {

		// La formation entière, et non celle des autres lectures d'une inscription : les cartes de
		// « Mes formations » lisent sa thématique, sa sous-thématique et son niveau.
		return Enrollment::model()
			->select(Enrollment::getSelectionWithoutCourse() + [
				'course' => Course::getSelection(),
			])
			->whereUser($eUser)
			->whereStatus(Enrollment::CONFIRMED)
			->sort(['createdAt' => SORT_DESC])
			->getCollection()
			->find(fn(Enrollment $eEnrollment) => $eEnrollment['course']->canRead() and $eEnrollment['course']->acceptLearning());

	}

	/**
	 * Les inscriptions des stagiaires à la formation, indexées par compte, avec la ferme au nom de
	 * laquelle chacun la suit et sa date, que l'export détaillé donne, et la prise en charge demandée,
	 * que le suivi de l'équipe dit sous le nom. Un stagiaire jamais inscrit n'y figure pas.
	 */
	public static function getByCourseAndUsers(Course $eCourse, \Collection $cUser): \Collection {

		if($cUser->empty()) {
			return new \Collection();
		}

		return Enrollment::model()
			->select(['id', 'user', 'fundingRequested', 'createdAt', 'structure' => ['name']])
			->whereCourse($eCourse)
			->whereUser('IN', $cUser)
			->whereStatus(Enrollment::CONFIRMED)
			->getCollection(index: 'user');

	}

	/**
	 * Les lignes encore ouvertes des comptes, demandes comprises, indexées par compte : ceux que
	 * l'ouverture d'une formation ne prévient plus, une personne qui attend sa confirmation n'ayant
	 * rien à apprendre de l'e-mail qui l'invite à s'inscrire.
	 */
	public static function getOpenByCourseAndUsers(Course $eCourse, \Collection $cUser): \Collection {

		if($cUser->empty()) {
			return new \Collection();
		}

		return Enrollment::model()
			->select(['id', 'user'])
			->whereCourse($eCourse)
			->whereUser('IN', $cUser)
			->whereStatus('IN', [Enrollment::REQUESTED, Enrollment::CONFIRMED])
			->getCollection(index: 'user');

	}

	/**
	 * Les lignes encore ouvertes du compte sur ces formations, demandes comprises, indexées par
	 * formation : celles qu'un réseau ne lui propose plus, et celles où sa demande attend.
	 */
	public static function getOpenByUserAndCourses(\user\User $eUser, \Collection $cCourse): \Collection {

		if($cCourse->empty()) {
			return new \Collection();
		}

		return Enrollment::model()
			->select(['id', 'course', 'status'])
			->whereUser($eUser)
			->whereCourse('IN', $cCourse)
			->whereStatus('IN', [Enrollment::REQUESTED, Enrollment::CONFIRMED])
			->getCollection(index: 'course');

	}

	/**
	 * Toutes les lignes de la formation, quel que soit leur état : celles que sa suppression efface.
	 */
	public static function getByCourse(Course $eCourse): \Collection {

		return Enrollment::model()
			->select(['id', 'user', 'course'])
			->whereCourse($eCourse)
			->getCollection();

	}

	/**
	 * Ce que l'export du suivi d'une formation de réseau en ligne ajoute à chaque stagiaire : son
	 * inscription relue avec ce qu'il a donné en s'inscrivant et ses réponses (`eEnrollment`), et sur
	 * la formation ses colonnes de questions (`cEnrollmentQuestion`) et `withVivea`, comme l'export
	 * d'une date (`DateEnrollmentLib::fillExport()`). Un stagiaire est un compte inscrit
	 * (`getLearners()`) : chacun a sa ligne.
	 */
	public static function fillExport(Course $eCourse, \Collection $cUser): void {

		$cEnrollment = $cUser->empty() ? new \Collection() : Enrollment::model()
			->select([
				'id', 'user', 'vivea', 'conditionsAcceptedAt',
				'structure' => ['name', 'organic'],
				...DateEnrollmentLib::getPropertiesPersonal()
			])
			->whereCourse($eCourse)
			->whereUser('IN', $cUser)
			->whereStatus(Enrollment::CONFIRMED)
			->getCollection(index: 'user');

		EnrollmentAnswerLib::fillByEnrollments($cEnrollment);

		foreach($cUser as $eUser) {
			$eUser['eEnrollment'] = $cEnrollment[$eUser['id']];
		}

		$eCourse['cEnrollmentQuestion'] = EnrollmentQuestionLib::getForExport($eCourse, EnrollmentAnswerLib::getQuestionsAnswered($cEnrollment));
		$eCourse['withVivea'] = (
			($eCourse['funding'] !== NULL and $eCourse['funding']->value(Course::VIVEA)) or
			array_filter($cEnrollment->getColumn('vivea')) !== []
		);

	}

	/**
	 * Les stagiaires que le suivi d'une formation de réseau montre, indexés par id de compte : les
	 * comptes inscrits, tous ou ceux inscrits au nom de `$eStructure`. Même forme que
	 * `ShareLib::getLearners()`, pour que la grille, l'export et la case cochée lisent l'un ou l'autre
	 * sans le savoir. Un inscrit dont la ferme a quitté le réseau, ou qui a quitté sa ferme, reste là
	 * avec ce qu'il a suivi : l'inscription est le fait, le rattachement n'entre pas dans le suivi.
	 */
	public static function getLearners(Course $eCourse, \structure\Structure $eStructure = new \structure\Structure()): \Collection {

		return Enrollment::model()
			->select(['user' => ['firstName', 'lastName']])
			->whereCourse($eCourse)
			->whereStatus(Enrollment::CONFIRMED)
			->whereStructure($eStructure, if: $eStructure->notEmpty())
			->getCollection()
			->getColumnCollection('user', 'user')
			->sort([
				'firstName' => SORT_ASC,
				'lastName' => SORT_ASC
			]);

	}

	/**
	 * Les comptes qui ont quitté la formation, sous la même portée que `getLearners()`, indexés par id
	 * de compte avec le jour du départ (`leftAt`). Une inscription confirmée puis annulée est un départ :
	 * une demande annulée n'a jamais été confirmée. Un départ que rien n'a daté garde `leftAt` vide.
	 */
	public static function getLeftLearners(Course $eCourse, \structure\Structure $eStructure = new \structure\Structure()): \Collection {

		$cUser = new \Collection();

		$cEnrollment = Enrollment::model()
			->select(['canceledAt', 'user' => ['firstName', 'lastName']])
			->whereCourse($eCourse)
			->whereStatus(Enrollment::CANCELED)
			->whereConfirmedAt('!=', NULL)
			->whereStructure($eStructure, if: $eStructure->notEmpty())
			->getCollection();

		foreach($cEnrollment as $eEnrollment) {

			$eUser = $eEnrollment['user'];
			$eUser['leftAt'] = $eEnrollment['canceledAt'];

			$cUser[$eUser['id']] = $eUser;

		}

		return $cUser->sort([
			'firstName' => SORT_ASC,
			'lastName' => SORT_ASC
		]);

	}

	/**
	 * L'inscription que le compte a quittée (confirmée puis annulée), qui garde l'attestation de suivi
	 * d'une formation finie (décidé le 2026-12-11), vide sinon.
	 */
	public static function getLeftByUserAndCourse(\user\User $eUser, Course $eCourse): Enrollment {

		if($eUser->empty()) {
			return new Enrollment();
		}

		$eEnrollment = Enrollment::model()
			->select(Enrollment::getSelectionWithoutCourse())
			->whereUser($eUser)
			->whereCourse($eCourse)
			->whereStatus(Enrollment::CANCELED)
			->whereConfirmedAt('!=', NULL)
			->get();

		if($eEnrollment->notEmpty()) {
			$eEnrollment['course'] = $eCourse;
		}

		return $eEnrollment;

	}

	/**
	 * Le nombre d'inscriptions confirmées un jour, quittées ou rouvertes en demande depuis comprises,
	 * comme `countBySteps()` les compte : le dénominateur du Bilan (`UsageLib::get()`).
	 */
	public static function countConfirmedEver(Course $eCourse): int {

		return Enrollment::model()
			->whereCourse($eCourse)
			->whereConfirmedAt('!=', NULL)
			->count();

	}

	/**
	 * Parmi ces comptes, ceux qui ont quitté la formation, sur la définition de `getLeftLearners()` :
	 * l'annonce d'une ouverture ne leur part plus (décidé le 2026-12-11). Une demande annulée qui n'a
	 * jamais été confirmée n'en est pas ; celle qui suit un départ garde le jour de la confirmation
	 * (`create()`) et reste un départ.
	 *
	 * @return int[]
	 */
	public static function getUsersLeft(Course $eCourse, \Collection $cUser): array {

		if($cUser->empty()) {
			return [];
		}

		return Enrollment::model()
			->whereCourse($eCourse)
			->whereUser('IN', $cUser)
			->whereStatus(Enrollment::CANCELED)
			->whereConfirmedAt('!=', NULL)
			->getColumn('user')
			->getIds();

	}

	/**
	 * Les fermes au nom desquelles des comptes sont inscrits à la formation, indexées par id et
	 * rangées par nom, chacune avec le nombre de ses inscrits (`learners`) : une ferme sans inscrit
	 * n'a rien à montrer au suivi. Les inscriptions sans ferme n'en font pas une.
	 */
	public static function getStructuresByCourse(Course $eCourse): \Collection {

		return Enrollment::model()
			->select([
				'structure' => ['name'],
				'learners' => new \Sql('COUNT(*)', 'int')
			])
			->whereCourse($eCourse)
			->whereStatus(Enrollment::CONFIRMED)
			->where('m1.structure IS NOT NULL')
			->group('m1.structure')
			->getCollection(index: 'structure')
			->sort(['structure' => ['name' => SORT_ASC]]);

	}

	/**
	 * Pose sur chaque formation le nombre de ses lecteurs inscrits (`readers`).
	 */
	public static function fillReaders(\Collection $cCourse): void {

		if($cCourse->empty()) {
			return;
		}

		$cEnrollmentCount = Enrollment::model()
			->select([
				'course',
				'readers' => new \Sql('COUNT(*)', 'int')
			])
			->whereCourse('IN', $cCourse)
			->whereStatus(Enrollment::CONFIRMED)
			->group('course')
			->getCollection(index: 'course');

		foreach($cCourse as $eCourse) {
			$eCourse['readers'] = $cEnrollmentCount[$eCourse['id']]['readers'] ?? 0;
		}

	}

	/**
	 * Pose sur chaque formation en ligne d'une liste le nombre de ses demandes à confirmer
	 * (`requested`), en une requête groupée par formation : la colonne « À confirmer » de la liste du
	 * réseau, que `DateEnrollmentLib::fillRequested()` remplit pour les formations datées.
	 */
	public static function fillRequests(\Collection $cCourse): void {

		// Sans clone : les compteurs se posent sur les éléments de la liste, pas sur des copies.
		$cCourseOnline = $cCourse->find(fn(Course $eCourse) => $eCourse->isDated() === FALSE, clone: FALSE);

		if($cCourseOnline->empty()) {
			return;
		}

		$cEnrollmentCount = Enrollment::model()
			->select([
				'course',
				'requested' => new \Sql('COUNT(*)', 'int')
			])
			->whereCourse('IN', $cCourseOnline)
			->whereStatus(Enrollment::REQUESTED)
			->group('course')
			->getCollection(index: 'course');

		foreach($cCourseOnline as $eCourse) {
			$eCourse['requested'] = $cEnrollmentCount[$eCourse['id']]['requested'] ?? 0;
		}

	}

	/**
	 * Les demandes à confirmer d'une formation, les plus anciennes d'abord.
	 */
	public static function getRequestsByCourse(Course $eCourse): \Collection {

		$cEnrollment = Enrollment::model()
			->select([
				'id', 'course', 'status', 'fundingRequested', 'createdAt',
				'user' => ['firstName', 'lastName', 'email'],
				'structure' => ['name']
			])
			->whereCourse($eCourse)
			->whereStatus(Enrollment::REQUESTED)
			->sort(['createdAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		return $cEnrollment;

	}

	/**
	 * Les dernières inscriptions reçues sur les formations en ligne d'un réseau, demandes à confirmer
	 * comprises, la plus récente en tête : la part en ligne de l'onglet des inscriptions, que
	 * `DateEnrollmentLib::getLastByCommunity()` tient pour les dates. Chaque ligne se range au moment
	 * où elle a été reçue (`createdAt`), qu'une confirmation ne déplace pas, comme une inscription à une
	 * date se range à sa demande. Une demande annulée n'y entre pas : rien ne date son annulation, et
	 * la ligne se rouvre à la demande suivante. `$number` borne la liste.
	 *
	 * Les formations sont citées et non jointes : les deux tables vivent dans la base commune.
	 */
	public static function getLastByCommunity(\structure\Structure $eStructureCommunity, int $number): \Collection {

		$mCourse = new CourseModel()
			->select('id')
			->whereCommunity($eStructureCommunity)
			->whereType(Course::ONLINE);

		return Enrollment::model()
			->select([
				'id', 'status', 'fundingRequested', 'createdAt',
				'user' => ['firstName', 'lastName'],
				'structure' => ['name'],
				'course' => ['name']
			])
			->whereCourse('IN', $mCourse->getSql())
			->whereStatus('IN', [Enrollment::REQUESTED, Enrollment::CONFIRMED])
			->sort(['createdAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(0, $number);

	}

	/**
	 * Les inscriptions confirmées d'une formation entre deux jours compris, comptées au jour de leur
	 * confirmation et non de la demande, indexées par le premier jour de leur pas
	 * (`UsageLib::getStepSql()`). Un pas sans inscription n'y figure pas. Une inscription quittée
	 * reste comptée au jour de sa confirmation (décidé le 2026-12-11) : un départ ne réécrit pas les
	 * mois passés, et la ligne rouverte garde ce jour (`create()`), sans compter deux fois.
	 */
	public static function countBySteps(Course $eCourse, string $from, string $to, string $step): array {

		$cEnrollment = Enrollment::model()
			->select([
				'step' => UsageLib::getStepSql('confirmedAt', $step),
				'enrollments' => new \Sql('COUNT(*)', 'int')
			])
			->whereCourse($eCourse)
			->whereConfirmedAt('>=', $from.' 00:00:00')
			->whereConfirmedAt('<=', $to.' 23:59:59')
			->group(UsageLib::getStepSql('confirmedAt', $step))
			->getCollection();

		$steps = [];

		foreach($cEnrollment as $eEnrollment) {
			$steps[$eEnrollment['step']] = $eEnrollment['enrollments'];
		}

		return $steps;

	}

	/**
	 * Le jour de la première inscription confirmée d'une formation, d'où part le Bilan sur toute sa
	 * durée (`UsageLib::getRange()`), quittée depuis comprise, comme `countBySteps()`. NULL tant que
	 * personne n'est inscrit.
	 */
	public static function getFirstConfirmedAt(Course $eCourse): ?string {

		return Enrollment::model()
			->select([
				'first' => new \Sql('DATE(MIN(confirmedAt))')
			])
			->whereCourse($eCourse)
			->get()['first'];

	}

	/**
	 * La formation relue avec ce que lisent la pause et l'état qu'une inscription prend en entrant.
	 * Elle se relit par son id parce que `create()` n'exige de l'appelant que son identifiant : une
	 * formation construite par son seul id s'inscrit, contrat que tient
	 * `NotificationTest::testEnrollment()`. La lecture verrouille la ligne et doit se faire dans la
	 * transaction de l'écriture : la page a jugé la pause sur la formation chargée avant l'envoi, et
	 * une bascule validée entre-temps doit refuser l'inscription, pas la laisser passer.
	 */
	private static function getCourseForRules(Course $eCourse): Course {

		return Course::model()
			->select(['id', 'community' => ['type', 'communityType'], 'type', 'enrollmentPaused'])
			->whereId($eCourse)
			->getForUpdate();

	}

	/**
	 * S'inscrire deux fois revient à s'être inscrit : le second clic, d'un autre onglet, ne lève rien.
	 * Une ligne déjà ouverte, demande ou inscription, reste telle qu'elle est ; une demande annulée se
	 * rouvre, et l'écriture la réclame par son état, qu'un autre onglet aurait déjà changé. Seule la
	 * ligne qui entre ou se rouvre est annoncée aux formateurs : `insert()` rend le nombre de lignes
	 * écrites, zéro pour un doublon ignoré, `update()` zéro pour une ligne qui n'est plus annulée.
	 *
	 * La ligne rouverte reprend la date du jour : c'est une demande neuve, et le suivi la date ainsi.
	 * Celle d'une personne qui avait quitté la formation perd son jour de départ et garde sa
	 * progression, qui vit dans d'autres tables (`leave()`).
	 *
	 * L'état se juge ici sur le réglage relu (`getStatusForNew()`), et non sur celui que la page a lu
	 * pour poser la question. Une inscription écrite sans elle (compte créé sur place, formation à
	 * dates) n'a pas de réponse, d'où le défaut.
	 */
	public static function create(Enrollment $e): void {

		$e->expects(['user', 'course', 'structure']);

		// Une inscription sans le panneau, celle qui suit une date ou celle de l'API, ne pose ni
		// question, ni champ personnel, ni compte à écrire (`DateEnrollmentLib::preparePersonal()`).
		$e->add([
			'fundingRequested' => NULL,
			'vivea' => NULL,
			'conditionsAcceptedAt' => NULL,
			'cEnrollmentAnswer' => new \Collection(),
			'eUserPersonal' => new \user\User(),
			'eStructureCommunity' => new \structure\Structure(),
			'firstNameMissing' => FALSE,
		] + array_fill_keys(DateEnrollmentLib::getPropertiesPersonal(), NULL));

		DateEnrollmentLib::preparePersonalAsked($e);

		Enrollment::model()->beginTransaction();

			$eCourseLocked = self::getCourseForRules($e['course']);

			if(new Enrollment(['course' => $eCourseLocked])->acceptPause() === FALSE) {
				Enrollment::model()->commit();
				Enrollment::fail('paused');
				return;
			}

			$e['status'] = self::getStatusForNew(self::getOnlineConfirm($eCourseLocked), $e['fundingRequested']);
			$e['confirmedAt'] = ($e['status'] === Enrollment::CONFIRMED) ? new \Sql('NOW()') : NULL;

			$eEnrollmentCanceled = new EnrollmentModel()
				->select(['id'])
				->whereUser($e['user'])
				->whereCourse($e['course'])
				->whereStatus(Enrollment::CANCELED)
				->get();

			if($eEnrollmentCanceled->empty()) {

				$written = Enrollment::model()
					->option('add-ignore')
					->insert($e);

			} else {

				$e['id'] = $eEnrollmentCanceled['id'];
				$e['createdAt'] = new \Sql('NOW()');
				$e['canceledAt'] = NULL;

				// La ligne quittée garde le jour de sa confirmation, que le Bilan compte (`countBySteps()`).
				$e['confirmedAt'] = ($e['status'] === Enrollment::CONFIRMED) ? new \Sql('IFNULL(confirmedAt, NOW())') : new \Sql('confirmedAt');

				$written = Enrollment::model()
					->select(array_merge(['structure', 'status', 'fundingRequested', 'vivea', 'conditionsAcceptedAt', 'confirmedAt', 'canceledAt', 'createdAt'], DateEnrollmentLib::getPropertiesPersonal()))
					->whereStatus(Enrollment::CANCELED)
					->update($e);

			}

			// Rien d'écrit : une inscription concurrente a pris la place, et ce qu'elle a reçu reste.
			if($written === 1) {
				EnrollmentAnswerLib::createByEnrollment($e, $e['cEnrollmentAnswer']);
				DateEnrollmentLib::updateUser($e);
			}

		Enrollment::model()->commit();

		if($written === 1) {
			NotificationLib::enrolled($e);
		}

	}

	/**
	 * Le réseau confirme une demande. L'état se lit dans la condition de l'écriture, qui ne touche
	 * rien si la ligne a changé entre-temps : deux onglets qui confirment ensemble n'écrivent qu'une
	 * fois.
	 */
	public static function confirm(Enrollment $e): void {

		$e->expects(['user', 'course']);

		$e['status'] = Enrollment::CONFIRMED;
		// Une demande née de la réouverture d'une ligne quittée garde le jour de sa première confirmation (`countBySteps()`).
		$e['confirmedAt'] = new \Sql('IFNULL(confirmedAt, NOW())');

		Enrollment::model()->beginTransaction();

			$affected = Enrollment::model()
				->select(['status', 'confirmedAt'])
				->whereStatus(Enrollment::REQUESTED)
				->update($e);

			// Rien d'écrit : la ligne a changé d'état depuis que l'écran l'a montrée.
			if($affected === 0) {
				Enrollment::model()->commit();
				Enrollment::fail('changed');
				return;
			}

		Enrollment::model()->commit();

		NotificationLib::enrolled($e);

		self::sendMail($e, 'confirmed');

	}

	/**
	 * La personne retire sa demande. Rien ne part : le réseau n'a rien à faire d'une demande qui
	 * n'attend plus.
	 */
	public static function cancel(Enrollment $e): void {
		self::cancelRequest($e);
	}

	/**
	 * Le réseau annule une demande, et la personne le lit dans un e-mail. Elle peut s'inscrire de
	 * nouveau depuis la fiche, qui revient à « S'inscrire ».
	 */
	public static function cancelByCommunity(Enrollment $e): void {

		if(self::cancelRequest($e)) {
			self::sendMail($e, 'canceledByCommunity');
		}

	}

	/**
	 * La personne quitte la formation en ligne qu'elle suit. Seule la ligne change : la progression,
	 * les lectures et les réponses restent, au contraire de `delete()`, et l'inscription suivante les
	 * lui rend (`create()`). Rien ne part au réseau, qui lit le départ dans le suivi
	 * (`getLeftLearners()`). L'état se lit dans la condition de l'écriture : deux onglets qui quittent
	 * ensemble n'écrivent qu'une fois, et le second n'a rien à dire.
	 */
	public static function leave(Enrollment $e): void {

		$e['status'] = Enrollment::CANCELED;
		$e['canceledAt'] = new \Sql('NOW()');

		Enrollment::model()
			->select(['status', 'canceledAt'])
			->whereStatus(Enrollment::CONFIRMED)
			->update($e);

	}

	/**
	 * Une demande passe à l'état annulé, sous la condition de son état : rend vrai si la ligne a été
	 * écrite, faux si elle avait changé entre-temps, confirmée ou déjà annulée par l'autre côté.
	 */
	private static function cancelRequest(Enrollment $e): bool {

		$e['status'] = Enrollment::CANCELED;

		$affected = Enrollment::model()
			->select(['status'])
			->whereStatus(Enrollment::REQUESTED)
			->update($e);

		return ($affected === 1);

	}

	/**
	 * L'e-mail à la personne, rendu sur la ligne relue : il lit le nom et le contact du réseau, que
	 * `Enrollment::getSelection()` ne porte pas, et `confirm()` comme `cancelByCommunity()` acceptent
	 * tout élément qui a son id. Un compte fermé n'a plus d'adresse, et rien ne part.
	 */
	private static function sendMail(Enrollment $e, string $event): void {

		$mail = self::getMail($e, $event);

		if($mail === []) {
			return;
		}

		\main\MailLib::getInstance()
			->setTo($mail['to'])
			->setContent(...$mail['content'])
			->send();

	}

	/**
	 * Publique pour que le panneau d'annulation montre l'e-mail que l'envoi rendra.
	 *
	 * @return array{to?: string, content?: array}
	 */
	public static function getMail(Enrollment $e, string $event): array {

		$eEnrollment = new EnrollmentModel()
			->select([
				'id',
				'user' => ['email'],
				'course' => ['name', 'community' => ['name', 'legalEmail']]
			])
			->whereId($e['id'])
			->get();

		if($eEnrollment['user']['email'] === NULL) {
			return [];
		}

		// Lu ici plutôt que par `community()`, comme dans `DateEnrollmentLib::getStructureCommunity()` : un
		// réseau qui retire son adresse de contact ne la voit plus dans l'e-mail suivant.
		$eEnrollment['course']['community']['community'] = \structure\CommunityLib::getByStructure($eEnrollment['course']['community']);

		$ui = new EnrollmentUi();

		$content = match($event) {
			'confirmed' => $ui->getConfirmedMail($eEnrollment),
			'canceledByCommunity' => $ui->getCanceledByCommunityMail($eEnrollment, SupervisorLib::getContactByCourse($eEnrollment['course']), ...CommunityLib::getMailTemplate($eEnrollment['course']['community'], Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY))
		};

		return ['to' => $eEnrollment['user']['email'], 'content' => $content];

	}

	public static function delete(Enrollment $e): void {

		Enrollment::model()->beginTransaction();

			foreach(ProgressLib::getByEnrollment($e) as $eProgress) {
				ProgressLib::delete($eProgress);
			}

			ReadingLib::deleteByEnrollment($e);
			EnrollmentAnswerLib::deleteByEnrollment($e);

			parent::delete($e);

		Enrollment::model()->commit();

	}

	/**
	 * Comme `DateEnrollmentLib::dropPersonalByUser()`, sur les inscriptions aux formations en ligne.
	 */
	public static function dropPersonalByUser(\user\User $eUser): void {

		$cEnrollment = Enrollment::model()
			->select('id')
			->whereUser($eUser)
			->getCollection();

		foreach($cEnrollment as $eEnrollment) {

			$eEnrollment->merge(array_fill_keys(DateEnrollmentLib::getPropertiesPersonal(), NULL));

			self::update($eEnrollment, DateEnrollmentLib::getPropertiesPersonal());

		}

	}

}
?>
