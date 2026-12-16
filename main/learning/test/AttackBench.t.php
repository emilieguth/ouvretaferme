<?php
namespace learning;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';

/**
 * Le banc d'attaque des formations (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : les
 * inscriptions aux dates d'une formation de réseau (`dateEnrollment.p.php`) et aux formations en ligne
 * (`enrollment.p.php`), lot G209, tranche 1 ; les réglages d'une formation (`course.p.php`), son encadrement
 * (`staff.p.php`) et celui du réseau (`supervisor.p.php`), tranche 2 ; ses dates (`date.p.php`), leurs feuilles signées
 * (`dateSheet.p.php`) et ses avis (`review.p.php`), tranche 3 ; son contenu, modules, leçons, pièces jointes, questions
 * du quiz et questions d'inscription, tranche 4 ; les gestes de l'apprenant, le suivi d'une formation et les réglages des
 * formations d'un réseau, tranche 5 ; les certificats d'une date et les réponses au questionnaire, tranche 6.
 *
 * Une formation appartient à son réseau et non à une ferme : A est ici le réseau G3 du décor, dont l'administrateur de
 * F1 devient administrateur le temps de la transaction, et qui s'ouvre aux formations. B, l'administrateur de F2, reste un
 * simple membre de G3 et devient conseiller de G4 : il tient un rôle de formation, dans un autre réseau. La structure
 * postée ne sert à aucune de ces pages, qui lisent tout de l'élément.
 *
 * Une inscription appartient aussi à une personne : les gestes de la personne se jouent sur une ligne du témoin, ceux
 * de l'équipe sur la ligne d'un tiers, un membre de F4 du décor, que le témoin ne gère que par son rôle dans G3.
 *
 * Les autres pages entrent au banc par tranches, chaque module de `UNCOVERED` et chaque route d'`OUTSIDE` nommant la
 * sienne. Les pages publiques du réseau (`public.p.php`) et le module ouvert par son lien lisent le réseau et un jeton
 * dans leur adresse : elles se rejouent par `getAddressRoutes()`, A sur une ligne ou un module de G3, B sur les siens
 * dans G4. L'administration du site (`page/admin/`) se rejoue par le témoin de l'équipe (`getTeamPages()`), la connexion
 * et la création d'un compte sans compte (`getGuestRoutes()`).
 *
 * Lancement : dev/test package=learning file=AttackBench
 */
class AttackBenchTest extends \dev\TransactionTest {

	use \structure\AttackBenchFixture;

	/** Le tiers dont l'équipe gère la ligne, ni A ni B : un membre de F4 du décor. */
	const TRAINEE = 'decor.f4.membre@example.org';

	const PAGES = ['main/learning/page'];

	const MODULES = [Attachment::class, Chapter::class, Course::class, Date::class, DateEnrollment::class, DateSheet::class, Enrollment::class, EnrollmentQuestion::class, Lesson::class, Level::class, Question::class, Review::class, Staff::class, Subtheme::class, Supervisor::class, Theme::class];

	const UNCOVERED = [];

	/**
	 * Chaque geste dans l'état qu'il accepte. La personne annule, quitte ou donne son niveau sur une ligne du témoin ;
	 * l'équipe confirme, déplace ou complète la demande du tiers, que `DateEnrollment::class` fabrique.
	 */
	const ELEMENTS = [
		'learning/dateEnrollment:doCancel' => 'dateEnrollmentOwn',
		'learning/dateEnrollment:updateLevel' => 'dateEnrollmentLevel',
		'learning/dateEnrollment:doLevel' => 'dateEnrollmentLevel',
		'learning/dateEnrollment:doGiveSeat' => 'dateEnrollmentWaiting',
		'learning/dateEnrollment:doAttend' => 'dateEnrollmentPast',
		'learning/dateEnrollment:doUnattend' => 'dateEnrollmentAttended',
		'learning/dateEnrollment:/@module/learning/DateEnrollment/quick' => 'dateEnrollmentAttended',
		'learning/dateEnrollment:/@module/learning/DateEnrollment/doQuick' => 'dateEnrollmentAttended',
		'learning/dateEnrollment:/formation/date/inscription/{id}/attestation' => 'dateEnrollmentPresence',
		'learning/dateEnrollment:doResendClosing' => 'dateEnrollmentClosing',
		'learning/dateEnrollment:updateVivea' => 'dateEnrollmentVivea',
		'learning/dateEnrollment:doUpdateVivea' => 'dateEnrollmentVivea',
		'learning/dateEnrollment:doMailAttestation' => 'dateEnrollmentAttestation',
		'learning/dateEnrollment:updatePrice' => 'dateEnrollmentTrainee',
		'learning/dateEnrollment:doUpdatePrice' => 'dateEnrollmentTrainee',
		'learning/dateEnrollment:doMailPayment' => 'dateEnrollmentDue',
		'learning/enrollment:doCancel' => 'enrollmentOwn',
		'learning/course:updateOffer' => 'courseOnline',
		'learning/course:doUpdateOffer' => 'courseOnline',
		'learning/course:doCatalogWithdraw' => 'courseProposed',
		'learning/course:doUpdateEnrollmentPaused' => 'courseUpcoming',
		'learning/course:doShare' => 'courseUpcoming',
		'learning/course:doSharePreview' => 'courseEducation',
		'learning/review:update' => 'reviewOwn',
		'learning/review:doUpdate' => 'reviewOwn',
		'learning/review:doDelete' => 'reviewOwn',
		'learning/review:report' => 'reviewCatalog',
		'learning/review:doReport' => 'reviewCatalog',
		'learning/date:doAnimate' => 'dateAnimate',
		'learning/date:openQuiz' => 'dateQuiz',
		'learning/date:doOpenQuiz' => 'dateQuiz',
		'learning/date:sendLink' => 'dateLink',
		'learning/date:doSendLink' => 'dateLink',
		'learning/date:updateLink' => 'dateRemote',
		'learning/date:doUpdateLink' => 'dateRemote',
		'learning/date:doCreateZoomMeeting' => 'dateRemote',
		'learning/date:sendAttestations' => 'datePresence',
		'learning/date:doSendAttestations' => 'datePresence',
		'learning/date:sendClosing' => 'dateClosing',
		'learning/date:doUploadCertificates' => 'dateClosing',
		'learning/date:doClosingPreview' => 'dateClosing',
		'learning/date:doSendClosing' => 'dateClosing',
		'learning/date:sendSurvey' => 'dateSurvey',
		'learning/date:doSendSurvey' => 'dateSurvey',
		'learning/date:/@module/learning/Date/quick' => 'datePast',
		'learning/date:/@module/learning/Date/doQuick' => 'datePast',
		'learning/enrollment:doLeave' => 'enrollmentOwnConfirmed',
		'learning/admin/catalog:doAccept' => 'courseProposed',
		'learning/admin/catalog:refuse' => 'courseProposed',
		'learning/admin/catalog:doRefuse' => 'courseProposed',
		'learning/admin/catalog:remove' => 'courseAccepted',
		'learning/admin/catalog:doRemove' => 'courseAccepted',
		'learning/admin/catalog:doFeature' => 'courseAccepted',
		'learning/admin/catalog:doUnfeature' => 'courseFeatured',
		'learning/admin/review:hide' => 'reviewReported',
		'learning/admin/review:doHide' => 'reviewReported',
		'learning/admin/review:doKeep' => 'reviewReported',
		'learning/admin/review:doShow' => 'reviewHidden',
	];

	/** Le déplacement poste la date d'arrivée, une autre date de la même formation : sans elle, la route s'arrête avant de lire la ligne. */
	const INPUTS = [
		'learning/course:doDuplicate' => ['name' => 'Copie du banc'],
		'learning/course:doUpdatePositions' => ['positions' => '[]'],
		'learning/course:doCreate' => ['type' => Course::ONLINE, 'name' => 'Formation créée par le banc'],
		'learning/supervisor:doCreate' => ['name' => 'Encadrant créé par le banc'],
		'learning/date:doTestMail' => ['type' => DateEnrollment::CUSTOMIZE_LINKED],
		'learning/attachment:doUpdatePositions' => ['positions' => '[]'],
		'learning/lesson:doUpdatePositions' => ['positions' => '[]'],
		'learning/lesson:leave' => ['destination' => 'course'],
		'learning/response:doAnswer' => ['token' => '', 'answer' => []],
		'learning/response:retry' => ['token' => ''],
		'learning/progress:doCheck' => ['lesson' => 'lessonTracked', 'user' => 'userTracked'],
		'learning/progress:doUncheck' => ['lesson' => 'lessonTracked', 'user' => 'userTracked'],
		'learning/progress:journal' => ['user' => 'userTracked'],
		// Une promotion ou une ferme que la barre du suivi ne propose pas vaut toutes : le suivi se rejoue sur une portée
		// quelconque, la formation seule portant le droit
		'learning/progress:/formation/{id}/suivi/lecon/{lesson@int}' => ['lesson' => 'lessonTracked'],
		'learning/progress:/formation/{id}/suivi/{section@int}' => ['section' => 1],
		'learning/progress:/formation/{id}/suivi/ferme/{structure@int}' => ['structure' => \structure\FixtureLib::F4],
		'learning/progress:/formation/{id}/suivi/lecon/{lesson@int}/{section@int}' => ['lesson' => 'lessonTracked', 'section' => 1],
		'learning/progress:/formation/{id}/suivi/lecon/{lesson@int}/ferme/{structure@int}' => ['lesson' => 'lessonTracked', 'structure' => \structure\FixtureLib::F4],
		'learning/progress:report' => ['user' => 'userTracked'],
		'learning/question:doUpdatePositions' => ['positions' => '[]'],
		'learning/enrollmentQuestion:doUpdatePositions' => ['positions' => '[]'],
		'learning/chapter:doCreate' => ['name' => 'Module créé par le banc'],
		'learning/lesson:doCreate' => ['name' => 'Leçon créée par le banc', 'minutes' => 10],
		'learning/date:/@module/learning/Date/doQuick' => ['minutes' => 7],
		'learning/dateEnrollment:doMovePreview' => ['date' => 'dateOther'],
		'learning/dateEnrollment:doMove' => ['date' => 'dateOther'],
		'learning/dateEnrollment:/@module/learning/DateEnrollment/quick' => ['attendedMinutes' => 90],
		'learning/dateEnrollment:/@module/learning/DateEnrollment/doQuick' => ['attendedMinutes' => 90],
		'learning/admin/catalog:doRefuse' => ['catalogReason' => 'Motif du banc'],
		'learning/admin/catalog:doRemove' => ['catalogReason' => 'Motif du banc'],
		'learning/admin/review:doHide' => ['hideReason' => 'Motif du banc'],
		// La fusion poste la thématique ou le niveau qui reçoit, l'ordre la liste entière de ce qu'il range
		'learning/admin/theme:doMerge' => ['target' => Theme::class],
		'learning/admin/theme:doMergeLevel' => ['target' => Level::class],
		'learning/admin/theme:doUpdatePositions' => ['positions' => 'themePositions'],
		'learning/admin/theme:doUpdateLevelPositions' => ['positions' => 'levelPositions'],
		'learning/admin/theme:doUpdateSubthemePositions' => ['positions' => '[]'],
		'learning/admin/theme:doCreate' => ['name' => 'Thématique créée par le banc', 'icon' => 'leaf', 'color' => Theme::COLORS['production']],
		'learning/admin/theme:doUpdate' => ['name' => 'Thématique du banc', 'icon' => 'leaf', 'color' => Theme::COLORS['production']],
		'learning/admin/theme:doCreateLevel' => ['name' => 'Niveau créé par le banc'],
		'learning/admin/theme:doUpdateLevel' => ['name' => 'Niveau du banc'],
		'learning/admin/theme:createSubtheme' => ['theme' => Theme::class],
		'learning/admin/theme:doCreateSubtheme' => ['theme' => Theme::class, 'name' => 'Sous-thématique créée par le banc'],
		'learning/admin/theme:doUpdateSubtheme' => ['name' => 'Sous-thématique du banc'],
	];

	/**
	 * Dupliquer, ranger les chapitres et recharger le champ de la sous-thématique désignent la formation par `id`,
	 * ajouter un encadrant par `course`. Rejoindre les encadrants désigne le réseau. Dans l'administration du site, la
	 * fusion désigne la thématique ou le niveau qui part, l'ordre des sous-thématiques leur thématique.
	 */
	const POSTS = [
		'learning/course:doDuplicate' => [Course::class, 'id'],
		'learning/course:doUpdatePositions' => [Course::class, 'id'],
		'learning/course:getSubthemeField' => [Course::class, 'id'],
		'learning/staff:doCreate' => [Course::class, 'course'],
		'learning/supervisor:doJoin' => ['networkJoinable', 'structure'],
		'learning/dateSheet:doUpload' => ['datePast', 'date'],
		'learning/attachment:doUpload' => [Lesson::class, 'lesson'],
		'learning/attachment:doUpdatePositions' => [Lesson::class, 'lesson'],
		'learning/lesson:doUpdatePositions' => [Chapter::class, 'chapter'],
		'learning/question:doCreate' => [Lesson::class, 'lesson'],
		'learning/question:doUpdate' => [Question::class, 'id'],
		'learning/question:doUpdatePositions' => [Lesson::class, 'lesson'],
		'learning/enrollmentQuestion:doCreate' => [Course::class, 'course'],
		'learning/enrollmentQuestion:doUpdate' => [EnrollmentQuestion::class, 'id'],
		'learning/enrollmentQuestion:doUpdatePositions' => ['network', 'community'],
		'learning/community:doUpdateSurveyIntro' => ['network', 'id'],
		'learning/community:doReadAllReviews' => ['network', 'id'],
		'learning/community:doUpdateEnrollment' => ['network', 'id'],
		'learning/lesson:doDone' => ['lessonFollowed', 'id'],
		'learning/lesson:doUndo' => ['lessonDone', 'id'],
		'learning/reading:doSee' => ['lessonFollowed', 'lesson'],
		'learning/response:doAnswer' => ['lessonQuiz', 'lesson'],
		'learning/progress:doCheck' => ['courseTracked', 'id'],
		'learning/progress:doUncheck' => ['courseTracked', 'id'],
		'learning/admin/theme:doMerge' => [Theme::class, 'id'],
		'learning/admin/theme:doMergeLevel' => [Level::class, 'id'],
		'learning/admin/theme:doUpdateSubthemePositions' => [Theme::class, 'id'],
	];

	const ATTACK_A_ONLY = [];

	const EXCEPTIONS = [
		'learning/public:/reseau/{fqn}/formations' => 'ne désigne aucun élément : les formations publiques du réseau ouvert par le fqn de son adresse (CourseLib::getDatedByCommunity(), getPublicOnlineByCommunity()), et le dernier diagnostic du seul compte connecté (DiagnosticLib::getLastByUser())',
		'learning/public:/reseau/{fqn}/faq' => 'ne désigne aucun élément : les questions publiées du réseau ouvert par le fqn de son adresse (FaqLib::getPublishedByCommunity())',
		'learning/public:/reseau/embed-learning.js' => 'ne désigne aucun élément : le script désigne le réseau par GET(\'id\'), ne rend que l\'adresse publique de sa liste, et borne target par toFqn()',
		'learning/diagnostic:/reseau/{fqn}/diagnostic' => 'ne désigne aucun élément : l\'accueil du diagnostic d\'un réseau, ouvert par le fqn de son adresse, et les réponses du dernier diagnostic du seul compte connecté (DiagnosticLib::getLastByUser())',
		'learning/diagnostic:/reseau/{fqn}/diagnostic/resultat' => 'ne désigne aucun élément : le dernier diagnostic du seul compte connecté pour le réseau de l\'adresse (DiagnosticLib::getLastByUser()), jugé par Diagnostic::canRead()',
		'learning/diagnostic:/reseau/{fqn}/diagnostic/echange' => 'ne désigne aucun élément : la demande d\'échange sur le dernier diagnostic du seul compte connecté pour le réseau de l\'adresse, jugé par Diagnostic::canRead()',
	];

	const OUTSIDE = [
		'ne désigne aucun élément de A : la route lit le réseau dans son adresse (/reseau/{fqn}/diagnostic) et n\'écrit que le diagnostic du compte connecté, jugé par Diagnostic::canCreate() et canRead(), où B écrit le sien à bon droit ; main/learning/test/DiagnosticWrite.t.php écrit et lit sous un compte, et un visiteur revient à l\'accueil' => [
			'learning/diagnostic:/reseau/{fqn}/diagnostic/:doStep',
			'learning/diagnostic:/reseau/{fqn}/diagnostic/echange/:doCall',
		],
	];

	const BREACHES = [];

	const UNJUDGED = [];

	private array $visitorUsersInitial;

	private ?int $structureZoomInitial;

	// La leçon de la dernière formation suivie fabriquée, que la case du suivi désigne avec la formation.
	private Lesson $eLessonTracked;

	// Les fichiers déposés dans le stockage, que l'annulation de la transaction laisse sur le disque.
	private array $filesStored = [];

	// Un PDF minimal, que le dépôt d'une feuille ou d'une pièce jointe reconnait à sa signature.
	private const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

	// Le réseau des tutoriels et les formations de l'aide, rendus à la fin de la méthode.
	private array $tutorialInitial;

	// La date de la dernière ligne fabriquée, dont le déplacement poste une voisine de la même formation.
	private Date $eDateLast;

	// Le réseau et le compte des lignes et des modules qu'une route lit par son adresse : ceux de A, ou ceux de B
	// (`setOwnElement()`).
	private array $addressOwner;

	/** Le banc rejoue aussi les lectures : la fiche d'une inscription et ses panneaux nomment ce que B ne doit pas lire. */
	/**
	 * Rejoindre les encadrants ouvre le réseau posté : l'attaque visée y met G4, où B tient un rôle de formation sans
	 * fiche qui l'attende, à la place de G7, où le témoin a la sienne.
	 */
	protected static function getStructureFields(): array {

		return [
			'learning/supervisor:doJoin' => 'structure',
		];

	}

	/**
	 * Sur G4, B n'a aucune fiche à son adresse : la page le refuse là où elle cherche les fiches qui attendent le compte
	 * connecté (`SupervisorLib::hasJoinable()`), en nommant le réseau de l'adresse, celui de B.
	 */
	protected function isRefusedAimedResponse(string $key, \Throwable $thrown): bool {

		return (
			$key === 'learning/supervisor:doJoin' and
			$thrown instanceof \NotAllowedAction and
			$this->isThrownAt($thrown, 'main/learning/page/supervisor.p.php', 'SupervisorLib::hasJoinable(', 1)
		);

	}

	protected static function getStructureAimed(int $structure): ?int {

		return match($structure) {
			\structure\FixtureLib::F1 => \structure\FixtureLib::F2,
			\structure\FixtureLib::G7 => \structure\FixtureLib::G4,
			\structure\FixtureLib::G3 => \structure\FixtureLib::G4,
			default => NULL
		};

	}

	/**
	 * Les pages publiques du réseau lisent le réseau par le fqn de leur adresse, et la ligne par son jeton, ou par la date
	 * et le compte connecté ; s'inscrire désigne la date, que la page publique ouvre à tout visiteur. Le module ouvert par
	 * son lien lit son jeton, puis la leçon ou le fichier par leur identifiant.
	 */
	protected static function getAddressRoutes(): array {

		return [
			'learning/public:/reseau/{fqn}/inscription/{token}' => ['enrollmentToken', 'token', 'fqn'],
			'learning/public:/reseau/{fqn}/inscription/{token}/attestation' => ['enrollmentTokenPresence', 'token', 'fqn'],
			'learning/public:/reseau/{fqn}/inscription/{token}/:doCancel' => ['enrollmentToken', 'token', 'fqn'],
			'learning/public:/reseau/{fqn}/inscription/{token}/:doCommit' => ['enrollmentTokenCommit', 'token', 'fqn'],
			'learning/public:/reseau/{fqn}/inscription/{token}/:doLevel' => ['enrollmentTokenLevel', 'token', 'fqn'],
			'learning/public:/reseau/{fqn}/inscription/{token}/:doPay' => ['enrollmentTokenDue', 'token', 'fqn'],
			'learning/public:/reseau/{fqn}/inscription/{token}/avis' => ['enrollmentTokenReview', 'token', 'fqn'],
			'learning/public:/reseau/{fqn}/inscription/{token}/avis/:doReview' => ['enrollmentTokenReview', 'token', 'fqn'],
			'learning/public:/reseau/{fqn}/inscription/{token}/avis/:doDelete' => ['enrollmentTokenReviewed', 'token', 'fqn'],
			'learning/public:/reseau/{fqn}/inscription/{token}/questionnaire' => ['enrollmentTokenSurvey', 'token', 'fqn'],
			'learning/public:/reseau/{fqn}/inscription/{token}/questionnaire/:doSurvey' => ['enrollmentTokenSurvey', 'token', 'fqn'],
			'learning/public:/reseau/{fqn}/formations/{date}/:doCancel' => ['enrollmentToken', NULL, 'fqn'],
			'learning/public:/reseau/{fqn}/formations/{date}/:doCreate' => ['datePublic', 'date', 'fqn'],
			'learning/lesson:/formation/module/{token}' => ['chapterLinked', 'token', NULL],
			'learning/lesson:/formation/module/{token}/lecon/{id}' => ['lessonLinked', 'token', NULL],
			'learning/attachment:/formation/module/{token}/fichier/{id}' => ['attachmentLinked', 'token', NULL],
		];

	}

	protected function getAddress(string $key, \Element $eElement): array {

		if($eElement instanceof DateEnrollment) {

			$community = CourseLib::getById($eElement['date']['course']['id'])['community']['id'];

			return str_contains($key, '{token}')
				? ['fqn' => $community, 'token' => $eElement['token']]
				: ['fqn' => $community, 'date' => $eElement['date']['id']];

		}

		if($eElement instanceof Date) {
			return ['fqn' => CourseLib::getById($eElement['course']['id'])['community']['id'], 'date' => $eElement['id']];
		}

		if($eElement instanceof Chapter) {
			$eChapter = $eElement;
		} else if($eElement instanceof Lesson) {
			$eChapter = ChapterLib::getById($eElement['chapter']['id']);
		} else {
			$eChapter = ChapterLib::getById(LessonLib::getById($eElement['lesson']['id'])['chapter']['id']);
		}

		ChapterLib::fillToken($eChapter);

		return ($eElement instanceof Chapter)
			? ['token' => $eChapter['token']]
			: ['token' => $eChapter['token'], 'id' => $eElement['id']];

	}

	/** Le fqn du réseau, que la page publique lit dans son adresse. */
	protected static function getStructureAddress(int $structure): string {
		return \structure\CommunityLib::getByStructure(new \structure\Structure(['id' => $structure]))['fqn'];
	}

	/** Les lignes et les modules de B, sur G4 où il est conseiller, ses lignes à son compte comme celles de A à celui du témoin. */
	protected function setOwnElement(bool $own): void {

		$this->addressOwner = $own
			? [\structure\FixtureLib::G4, $this->eUserAttacker]
			: [\structure\FixtureLib::G3, $this->eUserWitness];

	}

	/**
	 * La ligne de A, à son jeton, perd son compte et prend l'adresse du témoin : la page ne l'ouvre qu'à lui, connecté
	 * (`DateEnrollmentLib::getUserToAttach()`). En direct, sans `build()` : une ligne sans compte naît du formulaire
	 * public d'un visiteur, que le banc n'éprouve pas.
	 */
	protected function detachElement(string $key, \Element $eElement): \user\User {

		if(($eElement instanceof DateEnrollment) === FALSE or str_contains($key, '{token}') === FALSE) {
			return new \user\User();
		}

		DateEnrollment::model()->update($eElement, [
			'user' => new \user\User(),
			'email' => $this->eUserWitness['email'],
		]);

		return $this->eUserWitness;

	}

	protected static function replaysReads(): bool {
		return TRUE;
	}

	protected function getTransactionModel(): \ModuleModel {
		return new CourseModel();
	}

	/**
	 * S'inscrire désigne la date ou la formation postée, d'une formation privée de G3 que B ne lit pas. L'équipe ajoute
	 * une personne à une date qu'elle écrit.
	 */
	protected static function getCreateRoutes(): array {

		return [
			'learning/dateEnrollment:doCreate' => ['date', 'date'],
			'learning/dateEnrollment:queryMember' => ['date', 'date'],
			'learning/dateEnrollment:doCreateByCommunity' => ['date', 'date'],
			'learning/enrollment:doCreate' => ['courseOnline', 'course'],
			'learning/course:doCreate' => ['network', 'community'],
			'learning/supervisor:doCreate' => ['network', 'community'],
			'learning/date:doCreate' => [Course::class, 'course'],
			'learning/review:doCreate' => ['courseDoneTutorial', 'course'],
			'learning/chapter:doCreate' => ['courseOnline', 'course'],
			'learning/lesson:doCreate' => [Chapter::class, 'chapter'],
		];

	}

	/**
	 * Les recherches de l'aide et du sommaire des tutoriels, ouvertes à tout visiteur : elles ne lisent que le texte
	 * tapé, dans les leçons publiées du réseau des tutoriels.
	 */
	protected static function getTokenRoutes(): array {

		return [
			'learning/help:query' => [self::ANONYMOUS, NULL],
			'learning/help:accountingQuery' => [self::ANONYMOUS, NULL],
			'learning/help:articlesQuery' => [self::ANONYMOUS, NULL],
			'learning/tutorial:query' => [self::ANONYMOUS, NULL],
		];

	}

	/** Une recherche vide : la route lit `query` par `POST()`, que le corps brut ne remplit pas. */
	protected function getTokenBody(string $key, ?\Element $eElement): string {
		return '';
	}

	/**
	 * La recherche répond par la vue de ses résultats, une `ViewAction` que le cadriciel rend en 200, et refuse ce qui
	 * n'existe pas par `NotExistsAction`, rendue en 404. Le corps n'est pas rendu : la route ne désigne aucun élément
	 * que la réponse pourrait porter.
	 */
	protected function readTokenResponse(\Throwable $thrown): ?array {

		if($thrown instanceof \ViewAction) {
			return ['status' => 200, 'body' => ''];
		} else if($thrown instanceof \NotExistsAction) {
			return ['status' => 404, 'body' => ''];
		} else {
			return NULL;
		}

	}

	/** La liste des inscrits d'une date, son ancienne adresse, sa feuille d'émargement et son export, désignés par la date. */
	protected static function getGetRoutes(): array {

		return [
			'learning/dateEnrollment:/formation/date/{id}' => ['date', 'id'],
			'learning/dateEnrollment:/formation/date/{id}/inscrits' => ['date', 'id'],
			'learning/dateEnrollment:/formation/date/{id}/emargement' => ['dateConfirmed', 'id'],
			'learning/dateEnrollment:export' => ['date', 'id'],
			'learning/course:/formation/{id}' => [Course::class, 'id'],
			'learning/course:/formation/{id}/attestation' => ['courseDone', 'id'],
			'learning/course:/formation/{id}/edition' => [Course::class, 'id'],
			'learning/course:/formation/{id}/bilan' => ['courseOnline', 'id'],
			'learning/course:/formation/{id}/demarrer' => [Course::class, 'id'],
			'learning/course:/formation/{id}/catalogue' => [Course::class, 'id'],
			'learning/course:duplicate' => [Course::class, 'id'],
			'learning/dateSheet:/formation/date/feuille/{id}' => [DateSheet::class, 'id'],
			'learning/attachment:/formation/fichier/{id}' => [Attachment::class, 'id'],
			'learning/lesson:/formation/lecon/{id}' => [Lesson::class, 'id'],
			'learning/lesson:/formation/lecon/{id}/edition' => [Lesson::class, 'id'],
			'learning/community:/groupe/{id}/formations/avis' => ['network', 'id'],
			'learning/community:/groupe/{id}/formations/encadrants' => ['network', 'id'],
			'learning/community:/groupe/{id}/formations/questions' => ['network', 'id'],
			'learning/community:/groupe/{id}/formations/questionnaire' => ['network', 'id'],
			'learning/community:/groupe/{id}/formations/questionnaire/reponses' => ['network', 'id'],
			'learning/community:exportSurveys' => ['network', 'id'],
			'learning/community:updateSurveyIntro' => ['network', 'id'],
			'learning/community:updateEnrollment' => ['network', 'id'],
			'learning/community:/groupe/{id}/formations/integrer' => ['network', 'id'],
			'learning/community:/groupe/{id}/formations/inscriptions' => ['network', 'id'],
			'learning/community:/groupe/{id}/formations' => ['network', 'id'],
			'learning/community:/groupe/{id}/formations/dates' => ['network', 'id'],
			'learning/progress:/formation/{id}/suivi' => ['courseTracked', 'id'],
			'learning/response:retry' => ['lessonQuiz', 'lesson'],
			'learning/dateCertificate:/formation/date/certificat/{id}' => ['dateCertificate', 'id'],
			'learning/dateCertificate:/formation/date/certificats/{id}' => ['dateCertified', 'id'],
			'learning/survey:/formation/{id}/questionnaire' => ['courseSurveyed', 'id'],
			'learning/survey:export' => ['courseSurveyed', 'id'],
			'learning/progress:/formation/{id}/suivi/lecon/{lesson@int}' => ['courseTracked', 'id'],
			'learning/progress:/formation/{id}/suivi/{section@int}' => ['courseTracked', 'id'],
			'learning/progress:/formation/{id}/suivi/ferme/{structure@int}' => ['courseTracked', 'id'],
			'learning/progress:/formation/{id}/suivi/lecon/{lesson@int}/{section@int}' => ['courseTracked', 'id'],
			'learning/progress:/formation/{id}/suivi/lecon/{lesson@int}/ferme/{structure@int}' => ['courseTracked', 'id'],
			'learning/progress:journal' => ['courseTracked', 'id'],
			'learning/progress:report' => ['courseTracked', 'id'],
			'learning/progress:export' => ['courseTracked', 'id'],
			'learning/progress:exportDetail' => ['courseTracked', 'id'],
			'learning/progress:mine' => ['courseFollowed', 'id'],
			'learning/progress:reportMine' => ['courseFollowed', 'id'],
			'learning/admin/theme:merge' => [Theme::class, 'id'],
			'learning/admin/theme:mergeLevel' => [Level::class, 'id'],
			'learning/admin/theme:subthemes' => [Theme::class, 'id'],
		];

	}

	/** L'administration du site, que `validateSuper()` ferme à l'entrée de chaque page. */
	protected static function getTeamPages(): array {

		return [
			'main/learning/page/admin/catalog.p.php',
			'main/learning/page/admin/course.p.php',
			'main/learning/page/admin/review.p.php',
			'main/learning/page/admin/supervisor.p.php',
			'main/learning/page/admin/theme.p.php',
		];

	}

	/**
	 * Basculer le panneau du compte sur la connexion, et créer un compte, sans formation : la page mène alors au
	 * catalogue. Le pays se lit par son code (`getInput()`).
	 */
	protected static function getGuestRoutes(): array {

		return [
			'learning/account:logIn' => ['email' => 'banc.attaque.compte@example.org'],
			'learning/account:doCreate' => [
				'type' => \user\User::PRIVATE,
				'firstName' => 'Banc',
				'lastName' => 'Attaque',
				'email' => 'banc.attaque.compte@example.org',
				'deliveryCountry' => 'FR',
				'password' => 'banc-attaque-mot-de-passe',
				'tos' => '1',
			],
		];

	}

	public function setUp(): void {

		parent::setUp();

		$this->setUpAttackers();

		$this->addressOwner = [\structure\FixtureLib::G3, $this->eUserWitness];

		// Un compte visiteur reçoit une adhésion administratrice dans toute structure (`MemberLib::getVisitor()`), et la
		// liste change d'un poste à l'autre : les droits jugés ne dépendent ainsi que du décor.
		$this->visitorUsersInitial = \structure\StructureSetting::$visitorUsers;
		\structure\StructureSetting::$visitorUsers = [];

		// L'attestation et la feuille d'émargement se rendent par le navigateur sans tête, que le rejeu n'appelle pas
		\main\PdfLib::setBlank(TRUE);

		$this->setUpNetworks();
		$this->setUpTutorials();

		// G3 crée ses réunions Zoom depuis l'écran le temps de la méthode. Sans les identifiants du compte Zoom, que seul
		// le secret de la production porte, la création s'arrête avant tout appel (`ZoomSetting::isConfigured()`)
		$this->structureZoomInitial = LearningSetting::$structureZoom;
		LearningSetting::$structureZoom = \structure\FixtureLib::G3;

	}

	public function tearDown(): void {

		\structure\StructureSetting::$visitorUsers = $this->visitorUsersInitial;

		LearningSetting::$structureTutorial = $this->tutorialInitial[0];
		LearningSetting::$courseAccounting = $this->tutorialInitial[1];
		LearningSetting::$courseArticles = $this->tutorialInitial[2];
		LearningSetting::$structureZoom = $this->structureZoomInitial;

		\main\PdfLib::setBlank(FALSE);

		foreach($this->filesStored as $basename) {
			\media\MediaSetting::$mediaDriver->delete($basename);
		}

		$this->filesStored = [];

		$this->clearCaches();

		parent::tearDown();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testCourse(): void {
		$this->attackModule(Course::class);
	}

	public function testDate(): void {
		$this->attackModule(Date::class);
	}

	public function testDateSheet(): void {
		$this->attackModule(DateSheet::class);
	}

	public function testReview(): void {
		$this->attackModule(Review::class);
	}

	public function testAttachment(): void {
		$this->attackModule(Attachment::class);
	}

	public function testChapter(): void {
		$this->attackModule(Chapter::class);
	}

	public function testEnrollmentQuestion(): void {
		$this->attackModule(EnrollmentQuestion::class);
	}

	public function testLesson(): void {
		$this->attackModule(Lesson::class);
	}

	public function testQuestion(): void {
		$this->attackModule(Question::class);
	}

	public function testStaff(): void {
		$this->attackModule(Staff::class);
	}

	public function testSupervisor(): void {
		$this->attackModule(Supervisor::class);
	}

	public function testDateEnrollment(): void {
		$this->attackModule(DateEnrollment::class);
	}

	public function testEnrollment(): void {
		$this->attackModule(Enrollment::class);
	}

	public function testTheme(): void {

		if(self::isAdminRemovedByExport() === FALSE) {
			$this->attackModule(Theme::class);
		}

	}

	public function testLevel(): void {

		if(self::isAdminRemovedByExport() === FALSE) {
			$this->attackModule(Level::class);
		}

	}

	public function testSubtheme(): void {

		if(self::isAdminRemovedByExport() === FALSE) {
			$this->attackModule(Subtheme::class);
		}

	}

	/**
	 * Les thématiques, les niveaux et les sous-thématiques ne s'écrivent que par les pages de l'équipe
	 * (`learning/page/admin/`), que l'export retire de la copie publiée (`MainSetting::isExportPrivate()`) : là, aucune
	 * route ne les désigne, et le banc les juge dans le dépôt de l'équipe, d'où la copie se refait.
	 */
	private static function isAdminRemovedByExport(): bool {
		return \dev\SentinelLib::isRemovedByExport('main/learning/page/admin/theme.p.php');
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	/**
	 * La page publique répond à un réseau ou à un jeton qu'elle ne trouve pas dans son adresse par la page introuvable,
	 * une vue en 404 (`learningPublicNotFound()`), et à la ligne d'un autre compte par la vue qui demande de se connecter
	 * (`:accountRequired`), et non par un refus du cadriciel.
	 */
	protected function isRefusedResponse(\Throwable $thrown): bool {

		return (
			$thrown instanceof \ViewAction and
			(
				in_array('learningPublicNotFound', array_column($thrown->getTrace(), 'function'), TRUE) or
				new \ReflectionProperty(\ViewAction::class, 'path')->getValue($thrown) === ':accountRequired'
			)
		);

	}

	protected function getInput(string $name, mixed $value): mixed {

		// Une autre date de la formation de la ligne : seule la ligne sépare A de B.
		if($value === 'dateOther') {
			return $this->fabricate('dateOther')['id'];
		}

		// La leçon et le stagiaire suivis de la formation que la route désigne
		if($value === 'lessonTracked') {
			return $this->eLessonTracked['id'];
		}

		if($value === 'userTracked') {
			return $this->getTrainee()['id'];
		}

		// La cible d'une fusion, ou la thématique d'une sous-thématique neuve
		if($value === Theme::class or $value === Level::class) {
			return $this->fabricate($value)['id'];
		}

		// L'ordre doit nommer toutes les thématiques ou tous les niveaux (`ThemeLib::updatePositions()`)
		if($value === 'themePositions') {
			return json_encode(ThemeLib::getAll()->getIds());
		}

		if($value === 'levelPositions') {
			return json_encode(LevelLib::getAll()->getIds());
		}

		if($name === 'deliveryCountry') {
			return \user\CountryLib::getByCode($value)['id'];
		}

		return $value;

	}

	protected function createElement(string $element): \Element {

		return match($element) {
			DateEnrollment::class => $this->createDateEnrollment($this->getTrainee(), DateEnrollment::REQUESTED),
			'dateEnrollmentOwn' => $this->createDateEnrollment($this->eUserWitness, DateEnrollment::REQUESTED),
			'dateEnrollmentLevel' => $this->createDateEnrollment($this->eUserWitness, DateEnrollment::REQUESTED, objectives: TRUE),
			'dateEnrollmentWaiting' => $this->createDateEnrollment($this->getTrainee(), DateEnrollment::WAITING),
			'dateEnrollmentPast' => $this->createDateEnrollment($this->getTrainee(), DateEnrollment::CONFIRMED, past: TRUE),
			'dateEnrollmentAttended' => $this->createDateEnrollment($this->getTrainee(), DateEnrollment::CONFIRMED, past: TRUE, values: ['attendedAt' => \Clock::datetime()]),
			'dateEnrollmentPresence' => $this->createDateEnrollment($this->getTrainee(), DateEnrollment::CONFIRMED, past: TRUE, objectives: TRUE, values: ['attendedAt' => \Clock::datetime()]),
			'dateEnrollmentClosing' => $this->createDateEnrollment($this->getTrainee(), DateEnrollment::CONFIRMED, past: TRUE, vivea: TRUE, values: ['attendedAt' => \Clock::datetime(), 'closingMailedAt' => \Clock::datetime()]),
			'dateEnrollmentVivea' => $this->createDateEnrollment($this->getTrainee(), DateEnrollment::CONFIRMED, values: ['viveaBlock' => DateEnrollment::IDENTITY]),
			'dateEnrollmentAttestation' => $this->createDateEnrollment($this->getTrainee(), DateEnrollment::CONFIRMED, vivea: TRUE, values: ['vivea' => DateEnrollment::FARMER, 'viveaBlock' => DateEnrollment::ATTESTATION]),
			'dateEnrollmentTrainee' => $this->createDateEnrollment($this->getTrainee(), DateEnrollment::CONFIRMED, trainee: TRUE),
			'dateEnrollmentDue' => $this->createDateEnrollment($this->getTrainee(), DateEnrollment::CONFIRMED, trainee: TRUE, values: ['price' => 50.0]),
			'date' => $this->createDate($this->createCourse(Course::ONSITE)),
			'dateOther' => $this->createDate($this->eDateLast['course']),
			'dateConfirmed' => $this->createDateEnrollment($this->getTrainee(), DateEnrollment::CONFIRMED)['date'],
			Enrollment::class => $this->createEnrollment($this->getTrainee(), Enrollment::REQUESTED),
			'enrollmentOwn' => $this->createEnrollment($this->eUserWitness, Enrollment::REQUESTED),
			'enrollmentOwnConfirmed' => $this->createEnrollment($this->eUserWitness, Enrollment::CONFIRMED),
			'courseOnline' => $this->createCourse(Course::ONLINE),
			Course::class => $this->createCourse(Course::ONSITE),
			Staff::class => $this->createStaff($this->createCourse(Course::ONSITE)),
			Supervisor::class => $this->createSupervisor(),
			'network' => \structure\StructureLib::getById(\structure\FixtureLib::G3),
			'courseDone' => $this->createCourseDone(),
			'courseProposed' => $this->createCourse(Course::ONSITE, values: ['catalog' => Course::PROPOSED]),
			'courseAccepted' => $this->createCourse(Course::ONSITE, values: ['catalog' => Course::ACCEPTED]),
			'courseFeatured' => $this->createCourse(Course::ONSITE, values: ['catalog' => Course::ACCEPTED, 'featured' => TRUE]),
			'courseUpcoming' => $this->createDate($this->createCourse(Course::ONSITE))['course'],
			'courseEducation' => $this->createCourse(Course::ONLINE, values: ['status' => Course::PUBLISHED], community: \structure\FixtureLib::G2),
			'networkJoinable' => $this->createJoinable(),
			'lessonFollowed' => $this->createLessonFollowed($this->eUserWitness),
			'lessonDone' => $this->createLessonFollowed($this->eUserWitness, done: TRUE),
			'lessonQuiz' => $this->createLessonQuiz(),
			'courseTracked' => $this->createLessonFollowed($this->getTrainee())['course'],
			'courseFollowed' => $this->createLessonFollowed($this->eUserWitness)['course'],
			'dateCertificate' => $this->createDateCertificate(),
			'dateCertified' => $this->createDateCertificate()['date'],
			'courseSurveyed' => $this->createDateSurveyed()['course'],
			Chapter::class => $this->createChapter($this->createCourse(Course::ONLINE)),
			Lesson::class => $this->createLesson($this->fabricate(Chapter::class)),
			Attachment::class => $this->createAttachment($this->fabricate(Lesson::class)),
			Question::class => $this->createQuestion($this->fabricate(Lesson::class)),
			EnrollmentQuestion::class => $this->createEnrollmentQuestion(),
			Date::class => $this->createDate($this->createCourse(Course::ONSITE)),
			'datePast' => $this->createDateEnrollment($this->getTrainee(), DateEnrollment::CONFIRMED, past: TRUE)['date'],
			'dateAnimate' => $this->createDateAnimate(),
			'dateQuiz' => $this->createDateQuiz(),
			'dateLink' => $this->createDateEnrollment($this->getTrainee(), DateEnrollment::CONFIRMED, type: Course::REMOTE)['date'],
			'dateRemote' => $this->createDate($this->createCourse(Course::REMOTE)),
			'datePresence' => $this->fabricate('dateEnrollmentPresence')['date'],
			'dateClosing' => $this->createDateEnrollment($this->getTrainee(), DateEnrollment::CONFIRMED, past: TRUE, vivea: TRUE)['date'],
			'dateSurvey' => $this->createDateSurvey(),
			'reviewCatalog' => $this->createReview($this->getTrainee(), catalog: TRUE),
			'reviewReported' => $this->createReview($this->getTrainee(), catalog: TRUE, values: ['status' => Review::REPORTED, 'reportReason' => 'Signalement du banc', 'reportedAt' => \Clock::datetime(), 'reportedBy' => $this->eUserWitness]),
			'reviewHidden' => $this->createReview($this->getTrainee(), catalog: TRUE, values: ['status' => Review::HIDDEN, 'hideReason' => 'Motif du banc']),
			'courseDoneTutorial' => $this->createCourseDone(\structure\FixtureLib::G7),
			DateSheet::class => $this->createDateSheet(),
			Review::class => $this->createReview($this->getTrainee()),
			'reviewOwn' => $this->createReview($this->eUserWitness),
			'enrollmentToken' => $this->createEnrollmentToken(DateEnrollment::REQUESTED),
			'enrollmentTokenCommit' => $this->createEnrollmentToken(DateEnrollment::REQUESTED, values: ['committedAt' => NULL]),
			'enrollmentTokenLevel' => $this->createEnrollmentToken(DateEnrollment::REQUESTED, objectives: TRUE),
			'enrollmentTokenDue' => $this->createEnrollmentToken(DateEnrollment::CONFIRMED, trainee: TRUE, values: ['price' => 50.0]),
			'enrollmentTokenPresence' => $this->createEnrollmentToken(DateEnrollment::CONFIRMED, past: TRUE, objectives: TRUE, values: ['attendedAt' => \Clock::datetime()]),
			'enrollmentTokenReview' => $this->createEnrollmentToken(DateEnrollment::CONFIRMED, past: TRUE, holder: $this->getTrainee()),
			'enrollmentTokenReviewed' => $this->createEnrollmentTokenReviewed(),
			'enrollmentTokenSurvey' => $this->createEnrollmentTokenSurvey(),
			'datePublic' => $this->createDate($this->createCourse(Course::ONSITE, community: $this->addressOwner[0])),
			'chapterLinked' => ChapterLib::getById($this->createLessonLinked()['chapter']['id']),
			'lessonLinked' => $this->createLessonLinked(),
			'attachmentLinked' => $this->createAttachment($this->createLessonLinked()),
			Theme::class => $this->createTheme(),
			Level::class => $this->createLevel(),
			Subtheme::class => $this->createSubtheme($this->createTheme()),
		};

	}

	/**
	 * L'administrateur de F1 devient administrateur de G3, ouvert aux formations : il écrit les formations et gère le
	 * réseau, seul droit qui crée une réunion Zoom ou envoie le questionnaire d'une date. L'administrateur de F2, simple
	 * membre de G3, devient conseiller de G4, ouvert de même. En direct sur l'adhésion, sans `build()` : un rôle change
	 * par le panneau des membres du groupe, que le banc n'éprouve pas, et le `tearDown()` l'annule avec la transaction.
	 */
	private function setUpNetworks(): void {

		$eStructureNetwork = \structure\StructureLib::getById(\structure\FixtureLib::G3);

		\structure\RoleLib::deleteCache($eStructureNetwork);

		$eMember = \structure\MemberLib::getByUserAndStructure($this->eUserWitness, $eStructureNetwork);
		$eMember['role'] = \structure\RoleLib::getOne($eStructureNetwork, 'admin');
		\structure\MemberLib::update($eMember, ['role']);

		// Le banc veut la colonne allumée, quel que soit le défaut du réseau
		$eFeature = \structure\FeatureLib::readByStructure($eStructureNetwork);
		$eFeature['hasCommunityLearning'] = TRUE;
		\structure\FeatureLib::update($eFeature, ['hasCommunityLearning']);

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::G4);

		\structure\RoleLib::deleteCache($eStructureOther);

		$eFeature = \structure\FeatureLib::readByStructure($eStructureOther);
		$eFeature['hasCommunityLearning'] = TRUE;
		\structure\FeatureLib::update($eFeature, ['hasCommunityLearning']);

		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->eUserAttacker,
			'structure' => $eStructureOther,
			'role' => \structure\RoleLib::getOne($eStructureOther, 'advisor'),
			'status' => \structure\Member::IN
		]));

		// Le témoin administre le groupe de formation G2, seul à recalculer l'aperçu d'une annonce, et encadre dans le
		// réseau des tutoriels G7, seul rôle où l'on rejoint les encadrants
		foreach([\structure\FixtureLib::G2 => 'admin', \structure\FixtureLib::G7 => 'supervisor'] as $structure => $role) {

			$eStructure = \structure\StructureLib::getById($structure);

			\structure\RoleLib::deleteCache($eStructure);

			$eFeature = \structure\FeatureLib::readByStructure($eStructure);
			$eFeature['hasCommunityLearning'] = TRUE;
			\structure\FeatureLib::update($eFeature, ['hasCommunityLearning']);

			\structure\MemberLib::create(new \structure\Member([
				'user' => $this->eUserWitness,
				'structure' => $eStructure,
				'role' => \structure\RoleLib::getOne($eStructure, $role),
				'status' => \structure\Member::IN
			]));

		}

		$this->clearCaches();

	}

	/**
	 * Le réseau des tutoriels devient G7 du décor, avec l'aide, la formation à la comptabilité et celle des articles,
	 * publiées et en ligne, que les recherches parcourent : le réseau de production n'est dans la copie de dev qu'avec
	 * ce que l'équipe y publie.
	 */
	private function setUpTutorials(): void {

		$this->tutorialInitial = [LearningSetting::$structureTutorial, LearningSetting::$courseAccounting, LearningSetting::$courseArticles];

		$eStructureTutorial = \structure\StructureLib::getById(\structure\FixtureLib::G7);

		$eFeature = \structure\FeatureLib::readByStructure($eStructureTutorial);
		$eFeature['hasCommunityLearning'] = TRUE;
		\structure\FeatureLib::update($eFeature, ['hasCommunityLearning']);

		LearningSetting::$structureTutorial = $eStructureTutorial['id'];

		$this->createTutorial($eStructureTutorial, help: TRUE);
		LearningSetting::$courseAccounting = $this->createTutorial($eStructureTutorial)['id'];
		LearningSetting::$courseArticles = $this->createTutorial($eStructureTutorial)['id'];

	}

	/**
	 * Une formation en ligne publiée du réseau des tutoriels. Insertion directe : `CourseLib::create()` lit l'auteur sur
	 * la session, et publier demande une leçon, quand la recherche ne lit que l'état de la formation.
	 */
	private function createTutorial(\structure\Structure $eStructureTutorial, bool $help = FALSE): Course {

		$eCourse = new Course([
			'community' => $eStructureTutorial,
			'type' => Course::ONLINE,
			'name' => 'Tutoriel du banc '.uniqid(),
			'status' => Course::PUBLISHED,
			'help' => $help,
			'createdBy' => $this->eUserWitness,
		]);

		Course::model()->insert($eCourse);

		return $eCourse;

	}

	/**
	 * Une personne de l'encadrement de G3, écrite par le chemin du panneau au nom du témoin, sans adresse : elle ne se
	 * rattache à aucun compte.
	 */
	private function createSupervisor(): Supervisor {

		return $this->asWitness(function() {

			$eSupervisor = SupervisorLib::getCreateElement(\structure\StructureLib::getById(\structure\FixtureLib::G3));

			$fw = new \FailWatch();

			$eSupervisor->build(SupervisorLib::getPropertiesCreate(), ['name' => 'Encadrant du banc '.uniqid(), 'role' => '', 'description' => '', 'email' => ''], new \PropertyList('create'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \LogicException('l\'encadrant du banc est refusé : '.json_encode($fw->get())));

			SupervisorLib::create($eSupervisor);

			return SupervisorLib::getById($eSupervisor['id']);

		});

	}

	/** La ligne d'une personne de l'encadrement sur la formation, écrite par le chemin du panneau. */
	private function createStaff(Course $eCourse, Supervisor $eSupervisor = new Supervisor()): Staff {

		if($eSupervisor->empty()) {
			$eSupervisor = $this->createSupervisor();
		}

		$eStaff = new Staff([
			'course' => $eCourse,
			'cStaff' => StaffLib::getByCourse($eCourse),
			'cSupervisor' => SupervisorLib::getForCourse($eCourse)
		]);

		$fw = new \FailWatch();

		$eStaff->build(StaffLib::getPropertiesCreate(), ['supervisor' => (string)$eSupervisor['id'], 'role' => 'formatrice', 'contact' => '0'], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \LogicException('la ligne d\'encadrant du banc est refusée : '.json_encode($fw->get())));

		StaffLib::create($eStaff);

		return StaffLib::getById($eStaff['id']);

	}

	/**
	 * G7, où une fiche d'encadrement à l'adresse du témoin attend son compte sur une formation. Insertion directe : le
	 * panneau rattache la fiche au compte qui porte déjà cette adresse (`SupervisorLib::create()`), quand la route veut
	 * une fiche saisie avant le compte.
	 */
	private function createJoinable(): \structure\Structure {

		$eStructureTutorial = \structure\StructureLib::getById(\structure\FixtureLib::G7);

		$eSupervisor = new Supervisor([
			'community' => $eStructureTutorial,
			'name' => 'Fiche du témoin',
			'email' => $this->eUserWitness['email'],
			'user' => new \user\User(),
			'status' => Supervisor::ACTIVE
		]);

		Supervisor::model()->insert($eSupervisor);

		$this->createStaff($this->createCourse(Course::ONSITE, community: \structure\FixtureLib::G7), $eSupervisor);

		return $eStructureTutorial;

	}

	/**
	 * Une formation en ligne de G3, dont le témoin a suivi l'unique leçon : son attestation se délivre. L'inscription
	 * s'écrit par le Lib.
	 */
	private function createCourseDone(int $community = \structure\FixtureLib::G3): Course {

		// Dans le réseau des tutoriels, où le témoin n'écrit pas, la formation se publie : il la lit alors pour la noter
		$eCourse = $this->createCourse(Course::ONLINE, values: ($community === \structure\FixtureLib::G7) ? ['status' => Course::PUBLISHED] : [], community: $community);

		$eLesson = $this->createLesson($this->createChapter($eCourse));

		EnrollmentLib::create(new Enrollment(['user' => $this->eUserWitness, 'course' => $eCourse, 'structure' => new \structure\Structure()]));

		ProgressLib::done(EnrollmentLib::getByUserAndCourse($this->eUserWitness, $eCourse), $eLesson);

		return CourseLib::getById($eCourse['id']);

	}

	/** Exécute `$callback` sous la session du témoin, que lisent les Lib qui écrivent l'auteur d'une ligne. */
	private function asWitness(\Closure $callback): mixed {

		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($this->eUserWitness);

		try {
			return $callback();
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

	/**
	 * Une feuille signée sur une date passée, déposée par le Lib comme le fait `doUpload`. Le dépôt écrit sur le disque
	 * du stockage, que l'annulation de la transaction n'efface pas : `tearDown()` retire le fichier.
	 */
	private function createDateSheet(): DateSheet {

		$eDate = DateLib::getById($this->fabricate('datePast')['id']);

		$eDateSheet = new DateSheet([
			'date' => $eDate,
			'course' => $eDate['course'],
		]);

		$fw = new \FailWatch();

		$eDateSheet->build(DateSheetLib::getPropertiesCreate(), ['name' => 'Feuille du banc'], new \PropertyList('create'));

		$this->asWitness(fn() => DateSheetLib::upload($eDateSheet, self::PDF));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \LogicException('la feuille du banc est refusée : '.json_encode($fw->get())));

		$this->filesStored[] = new \media\LearningDateSheetUi()->getBasenameByHash($eDateSheet['hash']);

		return DateSheetLib::getById($eDateSheet['id']);

	}

	/**
	 * L'avis de `$eUser` sur une formation datée de G3, publié, ou dans l'état que posent `$values` (signalé, masqué)
	 * pour la modération. Insertion directe : l'avis se donne après une date suivie,
	 * que le banc n'a pas à mener jusqu'au bout pour éprouver la réponse, le signalement ou la modification.
	 */
	private function createReview(\user\User $eUser, bool $catalog = FALSE, array $values = []): Review {

		$eReview = new Review($values + [
			'course' => $this->createCourse(Course::ONSITE, values: $catalog ? ['catalog' => Course::ACCEPTED] : []),
			'user' => $eUser,
			'dateEnrollment' => new DateEnrollment(),
			'rating' => 4,
			'text' => 'Avis du banc',
			'experiencedAt' => \Clock::date(),
			'status' => Review::PUBLISHED,
		]);

		Review::model()->insert($eReview);

		return ReviewLib::getById($eReview['id']);

	}

	/**
	 * Une date à venir d'une formation que le témoin encadre par sa propre fiche : il peut se proposer pour l'animer.
	 * Insertion directe : le panneau rattache la fiche au compte par son adresse, que la route ne lit pas.
	 */
	private function createDateAnimate(): Date {

		$eCourse = $this->createCourse(Course::ONSITE);

		$eSupervisor = new Supervisor([
			'community' => $eCourse['community'],
			'name' => 'Fiche du témoin',
			'email' => $this->eUserWitness['email'],
			'user' => $this->eUserWitness,
			'status' => Supervisor::ACTIVE
		]);

		Supervisor::model()->insert($eSupervisor);

		$this->createStaff($eCourse, $eSupervisor);

		return $this->createDate($eCourse);

	}

	/**
	 * Une date commencée, avec une personne confirmée, d'une formation dont une leçon porte le quiz. La validation se
	 * pose en direct, sans l'étape `validation.questioned` de `build()` qui demande des questions : le banc n'ouvre que
	 * le quiz, il ne le fait pas passer.
	 */
	private function createDateQuiz(): Date {

		$eDate = $this->createDateEnrollment($this->getTrainee(), DateEnrollment::CONFIRMED, past: TRUE)['date'];

		$eCourse = CourseLib::getById($eDate['course']['id']);

		$eLesson = $this->createLesson($this->createChapter($eCourse));

		$eLesson['validation'] = Lesson::QUIZ;
		$eLesson['quizThreshold'] = 50;
		LessonLib::update($eLesson, ['validation', 'quizThreshold']);

		return DateLib::getById($eDate['id']);

	}

	/**
	 * Une date commencée, avec une personne confirmée et celles de `$emails`, d'une formation qui pose une question à son
	 * questionnaire de satisfaction. Insertion directe de la question : le banc éprouve l'envoi, pas le panneau des
	 * questions.
	 */
	private function createDateSurvey(array $emails = []): Date {

		$eDate = DateLib::getById($this->createDateEnrollment($this->getTrainee(), DateEnrollment::CONFIRMED)['date']['id']);

		// Les autres personnes confirmées s'inscrivent avant la fin de la date, qui ferme les inscriptions
		foreach($emails as $email) {

			$eDateEnrollment = DateEnrollmentLib::getCreateElement($eDate, \user\UserLib::getByEmail($email));
			$eDateEnrollment['structure'] = new \structure\Structure();
			$eDateEnrollment['trainee'] = DateEnrollment::FARMER;
			$eDateEnrollment['committedAt'] = \Clock::datetime();

			$fw = new \FailWatch();

			DateEnrollmentLib::create($eDateEnrollment);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \LogicException('l\'inscription du banc est refusée : '.json_encode($fw->get())));

			// En direct : la confirmation est un geste de l'équipe, que le banc éprouve à part
			DateEnrollment::model()->update($eDateEnrollment, ['status' => DateEnrollment::CONFIRMED]);

		}

		$this->setDatePast($eDate);

		$this->createSurveyQuestion(CourseLib::getById($eDate['course']['id']));

		return DateLib::getById($eDate['id']);

	}

	/** La question du questionnaire de satisfaction de la formation, posée au nom du témoin. */
	private function createSurveyQuestion(Course $eCourse): void {

		$eEnrollmentQuestion = new EnrollmentQuestion([
			'community' => $eCourse['community'],
			'course' => $eCourse,
			'kind' => EnrollmentQuestion::SURVEY,
			'replaces' => new EnrollmentQuestion(),
			'label' => 'Question du banc',
			'type' => EnrollmentQuestion::LONG,
			'position' => 0,
		]);

		$this->asWitness(fn() => EnrollmentQuestion::model()->insert($eEnrollmentQuestion));

	}

	/**
	 * Le certificat d'une page du PDF de VIVEA déposé sur une date finie de G3, et le PDF entier. Le dépôt par le Lib
	 * (`DateCertificateLib::upload()`) lit les noms des stagiaires dans les pages par Ghostscript, ce que
	 * main/learning/test/DateCertificate.t.php éprouve : le banc pose les deux fichiers par le stockage, et tearDown()
	 * les retire du disque.
	 */
	private function createDateCertificate(): DateCertificate {

		$eDate = DateLib::getById($this->fabricate('datePast')['id']);

		$libMedia = new \media\LearningDateCertificateLib();

		$hash = NULL;
		$libMedia->send(new DateCertificate(), $hash, self::PDF, 'pdf');

		$hashPage = NULL;
		$libMedia->send(new DateCertificate(), $hashPage, self::PDF, 'pdf');

		$eDate['certificateHash'] = $hash;
		$eDate['certificateName'] = 'Certificats du banc';
		$eDate['certificateUploadedAt'] = \Clock::datetime();

		DateLib::update($eDate, ['certificateHash', 'certificateName', 'certificateUploadedAt']);

		$eDateCertificate = new DateCertificate([
			'date' => $eDate,
			'page' => 2,
			'name' => 'STAGIAIRE du banc',
			'hash' => $hashPage,
		]);

		$this->asWitness(fn() => DateCertificateLib::create($eDateCertificate));

		$uiMedia = new \media\LearningDateCertificateUi();
		$this->filesStored[] = $uiMedia->getBasenameByHash($hash);
		$this->filesStored[] = $uiMedia->getBasenameByHash($hashPage);

		return DateCertificateLib::getById($eDateCertificate['id']);

	}

	/**
	 * Une date finie de G3 dont le questionnaire est parti par le Lib, puis rempli par trois personnes confirmées, autant
	 * que le seuil des résultats (`Date::SURVEY_RESULTS_MIN`) : la page lit les chiffres et les réponses.
	 */
	private function createDateSurveyed(): Date {

		$eDate = $this->createDateSurvey(['decor.f4.admin@example.org', 'decor.f5.admin@example.org']);

		$fw = new \FailWatch();

		DateLib::sendSurvey(DateLib::getById($eDate['id']));

		$cSurveyQuestion = SurveyQuestionLib::getByDate($eDate);
		$answers = array_fill_keys($cSurveyQuestion->getIds(), 'Réponse du banc');

		foreach(DateEnrollmentLib::getByDate($eDate) as $eDateEnrollment) {

			SurveyResponseLib::create(new SurveyResponse([
				'eDateEnrollment' => $eDateEnrollment,
				'cSurveyAnswer' => SurveyAnswerLib::buildByQuestions($cSurveyQuestion, ['survey' => $answers]),
			]));

		}

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \LogicException('le questionnaire du banc est refusé : '.json_encode($fw->get())));

		return DateLib::getById($eDate['id']);

	}

	/** Un module de la formation, écrit par le chemin de l'éditeur. */
	private function createChapter(Course $eCourse): Chapter {

		$eChapter = new Chapter(['course' => $eCourse]);

		$fw = new \FailWatch();

		$eChapter->build(['name'], ['name' => 'Module du banc'], new \PropertyList('create'));
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \LogicException('le module du banc est refusé : '.json_encode($fw->get())));

		ChapterLib::create($eChapter);

		return ChapterLib::getById($eChapter['id']);

	}

	/** Une leçon du module, écrite par le chemin de l'éditeur. */
	private function createLesson(Chapter $eChapter): Lesson {

		$eLesson = new Lesson(['course' => $eChapter['course'], 'chapter' => $eChapter]);

		$fw = new \FailWatch();

		$eLesson->build(['name', 'minutes'], ['name' => 'Leçon du banc', 'minutes' => 10], new \PropertyList('create'));
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \LogicException('la leçon du banc est refusée : '.json_encode($fw->get())));

		LessonLib::create($eLesson);

		return LessonLib::getById($eLesson['id']);

	}

	/**
	 * Une pièce jointe de la leçon, déposée par le Lib comme le fait `doUpload`. Le dépôt écrit sur le disque du
	 * stockage : `tearDown()` retire le fichier.
	 */
	private function createAttachment(Lesson $eLesson): Attachment {

		$eAttachment = new Attachment([
			'lesson' => $eLesson,
			'course' => $eLesson['course'],
		]);

		$fw = new \FailWatch();

		$eAttachment->build(['name'], ['name' => 'Fichier du banc'], new \PropertyList('create'));

		$this->asWitness(fn() => AttachmentLib::upload($eAttachment, self::PDF));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \LogicException('la pièce jointe du banc est refusée : '.json_encode($fw->get())));

		$this->filesStored[] = new \media\LearningAttachmentUi()->getBasenameByHash($eAttachment['hash']);

		return AttachmentLib::getById($eAttachment['id']);

	}

	/** Une question du quiz de la leçon, écrite par le chemin de l'éditeur, avec ses deux choix. */
	private function createQuestion(Lesson $eLesson): Question {

		$eQuestion = new Question(['lesson' => $eLesson]);

		$fw = new \FailWatch();

		$eQuestion->build(['statement', 'type'], ['statement' => 'Question du banc', 'type' => Question::SINGLE], new \PropertyList('create'));

		$cChoice = ChoiceLib::buildForQuestion($eQuestion, [
			'label' => ['Oui', 'Non'],
			'correct' => ['1', '0'],
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \LogicException('la question du banc est refusée : '.json_encode($fw->get())));

		QuestionLib::create($eQuestion, $cChoice);

		return QuestionLib::getById($eQuestion['id']);

	}

	/**
	 * Une question d'inscription propre à une formation de G3. Insertion directe : le banc éprouve le droit sur la
	 * question, pas le panneau qui la saisit.
	 */
	private function createEnrollmentQuestion(): EnrollmentQuestion {

		$eCourse = $this->createCourse(Course::ONSITE);

		$eEnrollmentQuestion = new EnrollmentQuestion([
			'community' => $eCourse['community'],
			'course' => $eCourse,
			'kind' => EnrollmentQuestion::ENROLLMENT,
			'replaces' => new EnrollmentQuestion(),
			'label' => 'Question d\'inscription du banc',
			'type' => EnrollmentQuestion::TEXT,
			'position' => 0,
		]);

		$this->asWitness(fn() => EnrollmentQuestion::model()->insert($eEnrollmentQuestion));

		return EnrollmentQuestionLib::getById($eEnrollmentQuestion['id']);

	}

	/**
	 * Une leçon d'une formation en ligne de G3 où `$eUser` est inscrit, faite quand `$done` le dit. La dernière fabriquée
	 * est celle que le suivi désigne.
	 */
	private function createLessonFollowed(\user\User $eUser, bool $done = FALSE): Lesson {

		$eLesson = $this->createLesson($this->createChapter($this->createCourse(Course::ONLINE)));

		EnrollmentLib::create(new Enrollment(['user' => $eUser, 'course' => $eLesson['course'], 'structure' => new \structure\Structure()]));

		if($done) {
			ProgressLib::done(EnrollmentLib::getByUserAndCourse($eUser, $eLesson['course']), $eLesson);
		}

		$this->eLessonTracked = $eLesson;

		return LessonLib::getById($eLesson['id']);

	}

	/**
	 * La leçon de quiz d'une formation en ligne de G3 où le témoin est inscrit, avec une question. La validation se pose
	 * en direct, sans l'étape `validation.questioned` de `build()` qui demande des questions écrites avant elle.
	 */
	private function createLessonQuiz(): Lesson {

		$eLesson = $this->createLessonFollowed($this->eUserWitness);

		$this->createQuestion($eLesson);

		$eLesson['validation'] = Lesson::QUIZ;
		$eLesson['quizThreshold'] = 50;
		LessonLib::update($eLesson, ['validation', 'quizThreshold']);

		return LessonLib::getById($eLesson['id']);

	}

	private function getTrainee(): \user\User {
		return \user\UserLib::getByEmail(self::TRAINEE);
	}

	/**
	 * Une formation privée de G3, écrite par le chemin de l'écran au nom du témoin. Une formation datée se publie : seule
	 * la date d'une formation publiée prend des inscriptions (`DateEnrollment::acceptOpen()`), et B doit y être refusé par
	 * son droit, non par une date fermée. Une formation en ligne reste en brouillon : publiée, elle s'offrirait à
	 * l'inscription de tous (`Course::acceptPublic()`), B compris.
	 */
	private function createCourse(string $type, bool $vivea = FALSE, array $values = [], int $community = \structure\FixtureLib::G3): Course {

		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($this->eUserWitness);

		try {

			$eCourse = CourseLib::getCreateElement(\structure\StructureLib::getById($community), $type);

			$fw = new \FailWatch();

			$eCourse->build(CourseLib::getPropertiesCreate(), [
				'name' => 'Formation du banc '.uniqid(),
				'type' => $type
			], new \PropertyList('create'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \LogicException('la formation du banc est refusée : '.json_encode($fw->get())));

			CourseLib::create($eCourse);

		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

		// En direct, sans `build()` : publier demande une leçon et un classement, et le financement passe par le panneau
		// des prix, que le banc n'éprouve pas
		Course::model()->update($eCourse, $values + [
			'status' => ($type === Course::ONLINE) ? Course::DRAFT : Course::PUBLISHED,
			'catalog' => Course::PRIVATE,
		] + ($vivea ? ['funding' => new \Set(Course::VIVEA)] : []));

		return CourseLib::getById($eCourse['id']);

	}

	/** Une thématique, un niveau ou une sous-thématique de plus, écrits par le chemin de leur `doCreate`. */
	private function createTheme(): Theme {

		$eTheme = new Theme();

		$this->buildForCreate($eTheme, ThemeLib::getPropertiesCreate(), ['name' => 'Thématique du banc '.uniqid(), 'icon' => 'leaf', 'color' => Theme::COLORS['production']]);

		ThemeLib::create($eTheme);

		return ThemeLib::getById($eTheme['id']);

	}

	private function createLevel(): Level {

		$eLevel = new Level();

		$this->buildForCreate($eLevel, LevelLib::getPropertiesCreate(), ['name' => 'Niveau du banc '.uniqid()]);

		LevelLib::create($eLevel);

		return LevelLib::getById($eLevel['id']);

	}

	private function createSubtheme(Theme $eTheme): Subtheme {

		$eSubtheme = new Subtheme();

		$this->buildForCreate($eSubtheme, SubthemeLib::getPropertiesCreate(), ['theme' => $eTheme['id'], 'name' => 'Sous-thématique du banc '.uniqid()]);

		SubthemeLib::create($eSubtheme);

		return SubthemeLib::getById($eSubtheme['id']);

	}

	/** Construit `$e` comme le formulaire de création, et s'arrête sur une saisie refusée. */
	private function buildForCreate(\Element $e, array $properties, array $input): void {

		$fw = new \FailWatch();

		$e->build($properties, $input, new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \LogicException('la valeur du catalogue du banc est refusée : '.json_encode($fw->get())));

	}

	/** Une date de la formation dans dix jours, écrite par le chemin de `doCreate`, sans plafond de places. */
	private function createDate(Course $eCourse): Date {

		$eDate = new Date(['course' => $eCourse]);

		$fw = new \FailWatch();

		$eDate->build(DateLib::getPropertiesCreate(), [
			'sequences' => ['0'],
			'startAt' => ['0' => ['date' => date('Y-m-d', \Clock::shift('+10 days')), 'time' => '09:00']],
			'endAt' => ['0' => ['time' => '17:00']],
			'mode' => ['0' => $eCourse->getDefaultSequence()['mode']],
			'place' => ['0' => 'Salle du banc'],
			'link' => 'https://visio.example.org/banc',
			'seats' => '',
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \LogicException('la date du banc est refusée : '.json_encode($fw->get())));

		DateLib::create($eDate);

		return DateLib::getById($eDate['id']);

	}

	/**
	 * Une ligne de `$eUser` sur une date neuve, écrite par le Lib comme le panneau de la personne la prépare, puis mise
	 * dans l'état que le geste accepte. `$past` porte la date à la veille, `$objectives` donne des objectifs à la
	 * formation, `$vivea` la fait financer par VIVEA, `$trainee` fait payer la place à la personne, `$community` est le
	 * réseau de la formation.
	 */
	private function createDateEnrollment(\user\User $eUser, string $status, bool $past = FALSE, bool $objectives = FALSE, bool $vivea = FALSE, bool $trainee = FALSE, array $values = [], string $type = Course::ONSITE, int $community = \structure\FixtureLib::G3): DateEnrollment {

		$eCourse = $this->createCourse($type, $vivea, community: $community);

		if($objectives) {

			// En direct, sans le panneau de la fiche technique : la liste des objectifs n'est pas ce que le banc éprouve
			$eObjective = new Objective([
				'course' => $eCourse,
				'label' => 'Régler une bineuse',
				'position' => 0,
			]);

			Objective::model()->insert($eObjective);

			Course::model()->update($eCourse, ['objectivesListedAt' => \Clock::datetime()]);

		}

		$eDate = $this->createDate($eCourse);

		if($trainee) {
			// En direct : l'offre se pose par le panneau de la date, que le banc n'éprouve pas
			Date::model()->update($eDate, ['offer' => Date::TRAINEE]);
		}

		if($vivea and $past) {
			// En direct : le replay se saisit au panneau de clôture, que le banc n'éprouve pas
			Date::model()->update($eDate, ['replayUrl' => 'https://replay.example.org/banc']);
		}

		$eDateEnrollment = DateEnrollmentLib::getCreateElement(DateLib::getById($eDate['id']), $eUser);
		$eDateEnrollment['structure'] = new \structure\Structure();
		$eDateEnrollment['trainee'] = DateEnrollment::FARMER;
		$eDateEnrollment['committedAt'] = \Clock::datetime();

		$fw = new \FailWatch();

		// Hors de `build()`, qui exigerait les engagements cochés et les champs personnels du formulaire : l'inscription
		// est le décor du geste, pas ce qui s'éprouve
		DateEnrollmentLib::create($eDateEnrollment);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \LogicException('l\'inscription du banc est refusée : '.json_encode($fw->get())));

		// En direct : chaque état se pose par un geste de l'équipe ou de la personne, que le banc éprouve à part
		DateEnrollment::model()->update($eDateEnrollment, ['status' => $status] + $values);

		if($past) {
			$this->setDatePast($eDate);
		}

		$this->eDateLast = DateLib::getById($eDate['id']);

		return DateEnrollmentLib::getById($eDateEnrollment['id'], DateEnrollment::getSelection());

	}

	/**
	 * Une ligne à son jeton, comme celles que la page publique pose, au compte et dans le réseau de `$addressOwner`, ou
	 * au compte de `$holder`. Le jeton en direct : seule l'inscription par la page publique le tire.
	 */
	private function createEnrollmentToken(string $status, bool $past = FALSE, bool $objectives = FALSE, bool $trainee = FALSE, array $values = [], \user\User $holder = new \user\User()): DateEnrollment {

		[$community, $eUser] = $this->addressOwner;

		return $this->createDateEnrollment($holder->empty() ? $eUser : $holder, $status, past: $past, objectives: $objectives, trainee: $trainee, values: $values + ['token' => new DateEnrollment()->getNewToken()], community: $community);

	}

	/**
	 * Une ligne finie du tiers, qui a donné son avis par le lien : l'avis par le lien s'écrit au compte de la place,
	 * que `Review::canCreateByLink()` refuse quand il écrit la formation, ce que fait le témoin. Insertion directe,
	 * comme `createReview()`.
	 */
	private function createEnrollmentTokenReviewed(): DateEnrollment {

		$eDateEnrollment = $this->createEnrollmentToken(DateEnrollment::CONFIRMED, past: TRUE, holder: $this->getTrainee());

		$eReview = new Review([
			'course' => $eDateEnrollment['date']['course'],
			'user' => $eDateEnrollment['user'],
			'dateEnrollment' => $eDateEnrollment,
			'rating' => 4,
			'text' => 'Avis du banc',
			'experiencedAt' => \Clock::date(),
			'status' => Review::PUBLISHED,
		]);

		Review::model()->insert($eReview);

		return $eDateEnrollment;

	}

	/** Une ligne finie du tiers, à qui le questionnaire de satisfaction est parti par le Lib, comme `createDateSurveyed()`. */
	private function createEnrollmentTokenSurvey(): DateEnrollment {

		$eDateEnrollment = $this->createEnrollmentToken(DateEnrollment::CONFIRMED, past: TRUE, holder: $this->getTrainee());

		$this->createSurveyQuestion(CourseLib::getById($eDateEnrollment['date']['course']['id']));

		$fw = new \FailWatch();

		DateLib::sendSurvey(DateLib::getById($eDateEnrollment['date']['id']));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \LogicException('le questionnaire du banc est refusé : '.json_encode($fw->get())));

		return DateEnrollmentLib::getById($eDateEnrollment['id'], DateEnrollment::getSelection());

	}

	/**
	 * Une leçon écrite d'un module dont le lien est ouvert, dans une formation en ligne publiée du réseau de
	 * `$addressOwner` : le lien ne s'ouvre que sur elle (`Chapter::acceptModule()`).
	 */
	private function createLessonLinked(): Lesson {

		$eChapter = $this->createChapter($this->createCourse(Course::ONLINE, values: ['status' => Course::PUBLISHED], community: $this->addressOwner[0]));

		ChapterLib::openLink($eChapter);

		$eLesson = $this->createLesson($eChapter);

		// En direct : une leçon est écrite quand l'éditeur enregistre son contenu, que le banc n'éprouve pas, et le lien
		// du module mène à la première leçon écrite (`CourseLib::getFirstLinked()`)
		Lesson::model()->update($eLesson, ['written' => TRUE]);

		return LessonLib::getById($eLesson['id']);

	}

	private function setDatePast(Date $eDate): void {

		// En direct, sans `build()`, qui refuse une date passée : le pointage ne s'ouvre qu'une fois la date finie
		Date::model()->update($eDate, [
			'startAt' => date('Y-m-d', \Clock::shift('-1 day')).' 09:00:00',
			'endAt' => date('Y-m-d', \Clock::shift('-1 day')).' 17:00:00',
		]);

	}

	/** Une inscription de `$eUser` à une formation en ligne neuve de G3, dans l'état que le geste accepte. */
	private function createEnrollment(\user\User $eUser, string $status): Enrollment {

		$eEnrollment = new Enrollment([
			'user' => $eUser,
			'course' => $this->createCourse(Course::ONLINE),
			'structure' => new \structure\Structure(),
			'status' => $status,
		]);

		// Insertion directe : une demande naît du réglage du réseau, que le banc n'éprouve pas
		Enrollment::model()->insert($eEnrollment);

		return EnrollmentLib::getById($eEnrollment['id']);

	}

	/**
	 * Les adhésions, les rôles et les fonctionnalités d'une structure sont gardés en statiques de processus : sans les
	 * vider, le rejeu lirait les droits que le décor vient de changer comme ils étaient. Chaque statique reprend sa valeur
	 * de départ, comme dans `LearningFixtureTest::forgetMemoization()`.
	 */
	private function clearCaches(): void {

		foreach([\structure\Structure::class, \structure\ConfigurationLib::class, \structure\FeatureLib::class, \structure\MemberLib::class, ShareLib::class] as $class) {

			foreach(new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {

				if($property->getDeclaringClass()->getName() === $class and $property->hasDefaultValue()) {
					$property->setValue(NULL, $property->getDefaultValue());
				}

			}

		}

	}

}
?>
