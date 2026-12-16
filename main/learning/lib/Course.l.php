<?php
namespace learning;

/**
 * Les formations : celles de l'équipe Ouvretaferme (`community` nul), toutes au catalogue dès leur
 * publication, et celles d'un groupe, lues par son équipe, et au catalogue une fois que l'équipe les
 * y a acceptées. `catalog` dit la place au catalogue, `open` la lecture sans compte, que seule
 * l'équipe accorde.
 *
 * Les compteurs (modules, leçons, durée, lecteurs) ne sont pas stockés : ils se lisent par une
 * requête groupée pour toute la liste, jamais par formation.
 */
class CourseLib extends CourseCrud {

	/**
	 * Les formations d'une rangée de thématique au catalogue sans filtre, une ligne de
	 * `util-cards-3` : au-delà, « Voir les N formations » mène à la thématique filtrée.
	 */
	const CATALOG_ROW = 3;

	/**
	 * Les états qui filtrent les formations d'un réseau dans son onglet « Formations », chacun
	 * derrière un chiffre en tête de la liste au téléphone : une formation qui attend une
	 * confirmation, un brouillon, ou une formation à dates sans date à venir.
	 */
	const STATE_REQUESTED = 'requested';
	const STATE_DRAFT = 'draft';
	const STATE_UNDATED = 'undated';

	const STATES = [self::STATE_REQUESTED, self::STATE_DRAFT, self::STATE_UNDATED];

	/**
	 * Les conditions de `checks` que la base commune sait lire, sans ouvrir la comptabilité de la
	 * structure : ce sont les seules qu'une page qui n'en connecte aucune peut juger.
	 */
	const CHECKS_COMMON = Course::HAS_ACCOUNTING | Course::ACCOUNTANT | Course::HAS_SALE | Course::HAS_SUBSCRIPTION | Course::HAS_SUBSCRIPTION_MANAGEMENT;

	/**
	 * Ce qu'une copie ne reprend pas de l'original, par module : ce que la base pose à l'écriture,
	 * ce qui rattache la ligne à son parent (reposé sur la copie), le rang (recalculé par `create()`),
	 * la vignette (dupliquée à part, sous un hash neuf) et ce que la copie pose elle-même.
	 * `CourseCopySentinel` compare cet inventaire aux propriétés des modules.
	 */
	const PROPERTIES_NOT_COPIED = [
		Course::class => ['id', 'community', 'name', 'vignette', 'status', 'catalog', 'catalogReason', 'catalogAt', 'featured', 'featuredAt', 'help', 'open', 'offer', 'priceFunded', 'price', 'priceSubscribed', 'funding', 'fundingNote', 'externalOnly', 'externalUrl', 'enrollmentPaused', 'courseOnline', 'diagnostic', 'copiedFrom', 'publishedAt', 'createdAt', 'createdBy', 'updatedAt'],
		Chapter::class => ['id', 'course', 'phase', 'position', 'token', 'createdAt'],
		Phase::class => ['id', 'course', 'position', 'createdAt'],
		Lesson::class => ['id', 'course', 'chapter', 'position', 'createdAt', 'updatedAt'],
		Staff::class => ['id', 'course', 'supervisor', 'position'],
		Objective::class => ['id', 'course', 'createdAt'],
		EnrollmentQuestion::class => ['id', 'community', 'course', 'position', 'createdAt', 'createdBy'],
		EnrollmentChoice::class => ['id', 'question'],
		Attachment::class => ['id', 'lesson', 'course', 'position', 'createdAt', 'createdBy'],
		Question::class => ['id', 'lesson', 'position'],
		Choice::class => ['id', 'question'],
	];

	/**
	 * Une formation se crée avec son titre, et peut déjà se présenter et se classer : l'étape « La
	 * formation » du parcours de création pose les quatre, comme l'API. Seul le titre est exigé ;
	 * la publication réclame le reste par l'étape `Course::status.classified`, et une formation
	 * créée est toujours un brouillon (`getCreateElement()`), que les étapes `classified` de la
	 * présentation et de la thématique laissent donc passer vides.
	 *
	 * La sous-thématique suit la thématique, qu'elle juge (`Course::subtheme.consistency`). Elle est
	 * exigée de chaque corps complet de l'API comme toute propriété de la liste
	 * (`Course::subtheme.missing`), `null` compris, l'API étant en bêta (décidé le 2026-11-06).
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {

		return ['name', 'type', 'summary', 'theme', 'subtheme', 'level'];

	}

	/**
	 * La lecture sans compte (`open`) n'existe que pour l'équipe : une formation de groupe se lit par
	 * ses stagiaires, qui ont un compte. `catalog` n'est construit par aucun formulaire : `create()` le
	 * pose d'après l'auteur, et chaque geste du circuit du catalogue public le construit ensuite avec
	 * l'état qu'il vise (lot L14, `updateCatalog()`).
	 *
	 * `status` n'est construit que par l'API, qui n'a qu'une route d'écriture. Côté produit, publier
	 * et dépublier passent par `doUpdateStatus` : un formulaire qui construirait `status` écrirait
	 * l'état qu'il a lu en s'ouvrant, et dépublierait une formation publiée entre-temps.
	 *
	 * Le détail de la formation (enjeux, objectifs, public, prérequis et les trois mentions) ne fait
	 * plus partie des réglages de l'écran : il s'écrit par son propre panneau, `doUpdateDetails`, sur
	 * `getPropertiesDetails()`. Les réglages ne le postant pas, le construire ici le viderait
	 * (`framework/core/Data.php`, une valeur non postée vaut NULL).
	 *
	 * Les trois mentions de l'indicateur 1 de Qualiopi (`access`, `accessibility`, `recognition`)
	 * restent hors de la liste `api` : l'API les rend, mais une propriété de cette liste devient
	 * exigible à chaque PUT (`Course::access.missing`, `framework/core/Api.php`), ce qui casserait
	 * les clients qui écrivent déjà une formation sans les connaître.
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {

		return function(Course $e) use($origin) {

			// `build()` construit dans l'ordre de la liste (`framework/core/Data.php`) : là où
			// `status` est construit, il passe après `summary` et `theme`, que les deux sens de
			// `status.classified` lisent sur l'élément, et après le prix d'une formation de réseau,
			// que `status.priced` lit.
			if($origin === 'api') {

				$properties = ['name', 'summary', 'theme', 'subtheme', 'level'];

				// Le prix d'une formation de réseau s'écrit par la même `build()` que son panneau
				// (`doUpdatePrice`), étapes comprises : `paid` est construit avant les montants, que
				// ses étapes `free` ramènent à 0 sur une formation gratuite.
				if($e->isNetwork()) {
					$properties = [...$properties, 'paid', 'priceFunded', 'price'];
				}

				$properties = [...$properties, 'status', 'description', 'objectives', 'audience', 'prerequisites'];

				// La formation qui tient l'aide se désigne par l'API seulement, aucun écran ne la règle. Un
				// PUT qui ne nomme que `help` le pose seul, et un PUT qui l'ignore le garde
				// (`Course_0_1betaApi::convertProperties()`).
				$properties[] = 'help';

			} else {
				$properties = ['name', 'summary', 'theme', 'subtheme', 'level'];
			}

			if($e->isTeam()) {
				$properties[] = 'open';
			}

			// `type` est construit même quand la formation a des dates, pour que `Course::type.dated`
			// refuse avec son message un type posté par un panneau ouvert avant la première date.
			// L'offre n'en fait pas partie, elle s'écrit dans l'onglet Diffusion (`doUpdateOffer`,
			// lot L15a). Le prix non plus à l'écran, il s'écrit par son panneau (`doUpdatePrice`).
			if(
				$origin !== 'api' and
				$e->isNetwork()
			) {
				$properties[] = 'type';
			}

			return $properties;

		};

	}

	/**
	 * La formation en détail, que l'éditeur montre dans son onglet et que son panneau écrit d'un seul
	 * envoi : les huit champs sont postés ensemble, un champ vidé repasse donc à NULL.
	 */
	public static function getPropertiesDetails(): array {
		return ['description', 'objectives', 'audience', 'prerequisites', 'access', 'accessibility', 'recognition', 'preparation'];
	}

	/**
	 * Le panneau de la fiche technique, qui porte aussi « Qui peut s'inscrire » là où la formation
	 * le règle (`Course::acceptChecks()`). Les objectifs s'y écrivent en liste, à la place du texte
	 * (`Course::objectiveList`) : chaque enregistrement pose la liste, même ouvert pour un autre champ.
	 */
	public static function getPropertiesSheet(Course $e): array {

		$properties = array_map(fn(string $property) => ($property === 'objectives') ? 'objectiveList' : $property, self::getPropertiesDetails());

		return $e->acceptChecks() ? [...$properties, 'checks'] : $properties;

	}

	/**
	 * Le prix et le financement d'une formation de réseau, écrits d'un seul envoi par leur panneau :
	 * un champ vidé repasse à NULL. L'offre n'en fait pas partie et s'écrit sur la page Offre et
	 * catalogue, les deux se croisant par les étapes `offer.priced` et `price.trainee`.
	 */
	public static function getPropertiesPrice(): array {
		return ['priceFunded', 'price', 'funding', 'fundingNote'];
	}

	/**
	 * La formation a-t-elle de quoi être proposée au catalogue public (lot L15a) ? Chaque formation a
	 * un paiement, en direct à défaut d'un autre (`Course::getOfferDirect()`) : en ligne, elle se
	 * propose toujours ; datée, avec une date à venir où s'inscrire, ou avec l'inscription sur le
	 * site de l'organisme (lot annuaire), qui n'a pas de date à proposer ici.
	 */
	public static function isOffered(Course $eCourse): bool {

		$eCourse->expects(['type', 'externalOnly']);

		if($eCourse['type'] === Course::ONLINE) {
			return TRUE;
		}

		if($eCourse->isExternal()) {
			return TRUE;
		}

		return DateLib::existsUpcomingByCourse($eCourse);

	}

	/**
	 * Le catalogue : les formations publiées qui y sont retenues, celles de l'équipe d'office et celles
	 * d'un groupe que l'équipe a acceptées. Celles qui demandent un compte y restent pour le visiteur,
	 * avec leur cadenas : il voit ce que l'inscription lui ouvrira. Un groupe qui a éteint ses
	 * formations en retire les siennes sans perdre leur place, qu'elles retrouvent au rallumage.
	 */
	public static function getCatalog(): \Collection {

		return self::applyCatalog(Course::model())
			->select(Course::getSelection())
			->getCollection()
			->sort(['name' => SORT_ASC], natural: TRUE);

	}

	/**
	 * La règle de `getCatalog()` sur un modèle que l'appelant termine : « Premiers pas » la cite
	 * (`getFeatured()`), une formation à la une n'ayant de lien que tant qu'elle se lit au catalogue.
	 */
	public static function applyCatalog(CourseModel $mCourse): CourseModel {

		return self::applyCommunityLearning($mCourse, 'm', 's')
			->whereCatalog(Course::ACCEPTED)
			->whereStatus(Course::PUBLISHED);

	}

	/**
	 * Garde les formations de l'équipe et celles des groupes qui acceptent les formations, la même
	 * règle que `Structure::acceptLearning()` posée en SQL : un groupe d'un type qui les permet
	 * (`CommunityFeatureLib::getCommunityTypes()`) et qui les a allumées. Une formation de l'équipe
	 * n'a pas de groupe, d'où le `IS NULL`. `$alias` est le préfixe des tables de la requête des
	 * formations, `$prefix` celui de la citation, qui change avec la profondeur d'imbrication. Les
	 * trois tables sont dans la base commune, la ligne se lit par l'index unique
	 * `structureFeature.structure` puis par la clé de `structure`.
	 */
	public static function applyCommunityLearning(CourseModel $mCourse, string $alias, string $prefix): CourseModel {

		$exists = new \structure\FeatureModel()
			->join(new \structure\StructureModel(), $prefix.'2.id = '.$prefix.'1.structure')
			->whereStructure(new \Sql($alias.'1.community'))
			->whereHasCommunityLearning(TRUE)
			->where($prefix.'2.type', \structure\Structure::COMMUNITY)
			->where($prefix.'2.communityType', 'IN', \structure\CommunityFeatureLib::getCommunityTypes('hasCommunityLearning'))
			->existsSql($prefix);

		return $mCourse->where('('.$alias.'1.community IS NULL OR '.$exists.')');

	}

	/**
	 * Les formations de réseau à un état du catalogue public, pour l'onglet de l'administration (lot
	 * L14) : les plus récentes d'abord, la demande qui attend depuis le moins longtemps en tête comme
	 * le refus le plus récent. Celles de l'équipe, toutes `accepted`, n'y sont pas : elles n'ont pas
	 * de circuit. Une requête par état, chacune sur l'index `(catalog, status)`.
	 */
	public static function getByCatalog(string $catalog): \Collection {

		return Course::model()
			->select(Course::getSelection())
			->whereCatalog($catalog)
			->whereCommunity('!=', NULL)
			->sort(['catalogAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(index: 'id');

	}

	/**
	 * « Premiers pas », dans l'ordre où le catalogue les montre : l'ordre où l'équipe les a choisies.
	 * Seulement celles qui se lisent au catalogue (`applyCatalog()`) : une formation d'un groupe qui a
	 * éteint ses formations garde sa place à la une et la retrouve au rallumage. Par l'index
	 * `featured`.
	 */
	public static function getFeatured(): \Collection {

		return self::applyCatalog(Course::model())
			->select(Course::getSelection())
			->whereFeatured(TRUE)
			->sort(['featuredAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	public static function getForTeam(): \Collection {

		return Course::model()
			->select(Course::getSelection())
			->whereCommunity(NULL)
			->getCollection()
			->sort(['name' => SORT_ASC], natural: TRUE);

	}

	/**
	 * Le catalogue de l'équipe dans son administration : ses formations avec leurs compteurs, rangées
	 * par thématique, puis celles qui n'en ont pas, que `CourseUi::getTeamList()` rend.
	 *
	 * @return array{0: \Collection, 1: \Collection} Les thématiques et leurs formations, les formations non classées
	 */
	public static function getTeamCatalog(\Collection $cTheme): array {

		$cCourse = self::getForTeam();

		self::fillCounts($cCourse);
		EnrollmentLib::fillReaders($cCourse);
		DateSheetLib::fillCountByCourse($cCourse);
		DateEnrollmentLib::fillCountByCourse($cCourse);

		return [
			self::groupByTheme($cCourse, $cTheme),
			$cCourse->find(fn(Course $eCourse) => $eCourse['theme']->empty())
		];

	}

	/**
	 * Les formations d'un groupe, ou de l'équipe pour un groupe vide : le parcours de création ne
	 * propose de revenir à la liste que si elle a quelque chose à montrer.
	 */
	public static function countByCommunity(\structure\Structure $eStructure): int {

		return Course::model()
			->whereCommunity($eStructure->empty() ? NULL : $eStructure)
			->count();

	}

	public static function getByCommunity(\structure\Structure $eStructure): \Collection {

		return Course::model()
			->select(Course::getSelection())
			->whereCommunity($eStructure)
			->getCollection(index: 'id')
			->sort(['name' => SORT_ASC], natural: TRUE);

	}

	/**
	 * Les formations qu'un réseau propose au public : publiées, en visio ou sur place, dans l'ordre
	 * où il les a créées. Lue sans `Course::canRead()`, qui suppose un membre. `$courses` la borne à
	 * ces formations.
	 */
	public static function getPublicByCommunity(\structure\Structure $eStructureCommunity, ?array $courses = NULL): \Collection {

		return self::applyPublicByCommunity(Course::model(), $eStructureCommunity)
			->whereId('IN', $courses, if: $courses !== NULL)
			->select(Course::getSelection())
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les formations publiques d'un réseau qui ont une date à venir à partir de `$from`, chacune avec ses
	 * `$dates` prochaines dates dans `cDate`. Une formation sans date n'a rien à proposer. Une date close
	 * ou en pause, par elle-même ou par sa formation, ou qui n'a plus de place ni de liste d'attente,
	 * n'est pas proposée : chaque date mène à une inscription. Les comptes de places
	 * restent posés sur chaque date, pour le libellé de son lien (`\main\TrainingUi::getEnroll()`).
	 * `datesMore` compte les dates proposées au-delà des `$dates` premières, que la carte annonce sans
	 * les montrer (`DateUpcomingUi::getHighlightCourse()`), et reste à zéro pour une formation externe.
	 * Avec `$preferViveaFundable`, seules les dates qui ont une place que VIVEA finance restent tant
	 * qu'une formation en a une (`preferViveaFundable()`), avant la découpe, pour que `datesMore` les
	 * compte seules. Les formations viennent dans l'ordre de leur prochaine date (`sortByDateNext()`).
	 * `$courses` borne la lecture à ces formations, avant la règle de VIVEA, qui se juge alors sur elles seules.
	 */
	public static function getUpcomingByCommunity(\structure\Structure $eStructureCommunity, string $from, int $dates, bool $preferViveaFundable = FALSE, ?array $courses = NULL): \Collection {

		$cCourse = self::getPublicByCommunity($eStructureCommunity, $courses);

		self::fillDatesEnrollable($cCourse, $from);

		$cCourse = $cCourse->find(fn(Course $eCourse) => $eCourse['cDate']->notEmpty());

		if($preferViveaFundable) {
			$cCourse = self::preferViveaFundable($cCourse);
		}

		foreach($cCourse as $eCourse) {

			$cDateEnrollable = $eCourse['cDate'];

			$eCourse['cDate'] = $cDateEnrollable->slice(0, min($cDateEnrollable->count(), $dates), preserveKeys: TRUE);

			// Une formation externe s'inscrit chez l'organisme, vers qui la page publique d'une date renvoie
			// (`Date::getExternalUrl()`) : un lien vers ses autres dates n'arriverait jamais sur une page
			// qui les montre.
			$eCourse['datesMore'] = $eCourse->isExternal() ? 0 : $cDateEnrollable->count() - $eCourse['cDate']->count();

		}

		self::sortByDateNext($cCourse);

		return $cCourse;

	}

	/**
	 * Pose sur chaque formation datée de la liste ses dates à venir où l'on peut encore s'inscrire
	 * (`cDate`, dans l'ordre du calendrier, avec leurs comptes de places), à partir de `$from` : ni
	 * closes, ni en pause par elles-mêmes ou par leur formation, ni complètes sans liste d'attente.
	 * La règle des cartes de la page publique et de l'accueil, écrite une fois.
	 */
	public static function fillDatesEnrollable(\Collection $cCourse, string $from): void {

		$cDate = DateLib::getUpcomingByCourses($cCourse);

		DateEnrollmentLib::fillCounts($cDate);

		self::fillDates($cCourse, $cDate);

		$fromDay = date('Y-m-d', \Clock::shift($from));

		foreach($cCourse as $eCourse) {

			$eCourse['cDate'] = $eCourse['cDate']->find(fn(Date $eDate) => (
				substr($eDate['startAt'], 0, 10) >= $fromDay and
				$eDate->isEnrollmentEnded() === FALSE and
				$eDate->isEnrollmentPaused() === FALSE and
				$eDate->isComplete() === FALSE
			));

		}

	}

	/**
	 * Les formations de `$cCourse` réduites aux dates qui ont encore une place que VIVEA finance
	 * (`DateLib::filterViveaFundable()`), tant qu'une formation au moins en a une : celles qui n'en ont
	 * aucune sortent alors de la liste. Sans aucune place finançable dans toute la liste, toutes les
	 * formations restent avec toutes leurs dates (décidé le 2026-11-17). Le `cDate` des formations
	 * reçues porte les dates proposées avec leurs comptes (`DateEnrollmentLib::fillCounts()`). Une
	 * liste réduite porte des copies des formations (`find()`), le repli rend la liste reçue
	 * elle-même : la liste reçue ne change dans aucun des deux cas.
	 */
	public static function preferViveaFundable(\Collection $cCourse): \Collection {

		$fundable = [];

		foreach($cCourse as $eCourse) {

			$cDateFundable = DateLib::filterViveaFundable($eCourse['cDate']);

			if($cDateFundable->notEmpty()) {
				$fundable[$eCourse['id']] = $cDateFundable;
			}

		}

		if($fundable === []) {
			return $cCourse;
		}

		$cCourseFundable = $cCourse->find(fn(Course $eCourse) => array_key_exists($eCourse['id'], $fundable));

		foreach($cCourseFundable as $eCourse) {
			$eCourse['cDate'] = $fundable[$eCourse['id']];
		}

		return $cCourseFundable;

	}

	/**
	 * Les formations publiques d'un réseau qui ont une date à venir, chacune avec toutes ses dates à
	 * venir dans `cDate`, les closes, celles en pause et les complètes comprises : la page publique du
	 * réseau les garde sur la carte, en gris (décidé le 2026-11-12). Chaque date porte
	 * ses comptes et la ligne de `$eUser` (`DateEnrollmentLib::fillForCourse()`). Toutes les dates sont
	 * sur la carte, `datesMore` reste à zéro.
	 *
	 * `viveaFree` et `viveaFunded` disent ce que VIVEA prend en charge sur les dates proposées de la
	 * formation, celles qui mènent à une inscription : toutes gratuites avec VIVEA, ou une au moins
	 * financée. C'est la règle de l'accueil (`\main\TrainingLib::isViveaFree()`), carte par carte.
	 */
	public static function getDatedByCommunity(\structure\Structure $eStructureCommunity, \user\User $eUser): \Collection {

		$cCourse = self::getPublicByCommunity($eStructureCommunity);
		$cDate = DateLib::getUpcomingByCourses($cCourse);

		DateEnrollmentLib::fillForCourse($cDate, $eUser);

		self::fillDates($cCourse, $cDate);

		$cCourse = $cCourse->find(fn(Course $eCourse) => $eCourse['cDate']->notEmpty());

		foreach($cCourse as $eCourse) {

			$cDateProposed = $eCourse['cDate']->find(fn(Date $eDate) => (
				$eDate->isEnrollmentEnded() === FALSE and
				$eDate->isEnrollmentPaused() === FALSE and
				$eDate->isComplete() === FALSE
			));

			$eCourse['datesMore'] = 0;
			$eCourse['viveaFree'] = (
				$cDateProposed->notEmpty() and
				$cDateProposed->find(fn(Date $eDate) => $eDate->isViveaFree() === FALSE)->empty()
			);
			$eCourse['viveaFunded'] = DateLib::filterViveaFundable($cDateProposed)->notEmpty();

		}

		self::sortByDateNext($cCourse);
		self::fillGoals($cCourse, 4);

		return $cCourse;

	}

	/**
	 * Pose sur chaque formation ses dates de `$cDate` dans `cDate`, dans l'ordre de la liste.
	 */
	public static function fillDates(\Collection $cCourse, \Collection $cDate): void {

		foreach($cCourse as $eCourse) {
			$eCourse['cDate'] = $cDate->find(fn(Date $eDate) => $eDate['course']->is($eCourse));
		}

	}

	/**
	 * Les cartes de formations dans l'ordre où l'on peut s'y inscrire : la première date de chacune
	 * d'abord, son jour et son heure, puis l'id, pour que deux formations au même moment gardent leur
	 * place d'un affichage à l'autre. Une carte montre plusieurs dates, et sa seconde peut venir après
	 * la première de la carte suivante.
	 *
	 * Demande des formations qui portent chacune au moins une date dans `cDate`, rangée par `startAt`
	 * (`DateLib::getUpcomingByCourses()`).
	 */
	public static function sortByDateNext(\Collection $cCourse): void {

		$cCourse->sort(fn(Course $eCourseFirst, Course $eCourseSecond) => (
			[$eCourseFirst['cDate']->first()['startAt'], $eCourseFirst['id']] <=> [$eCourseSecond['cDate']->first()['startAt'], $eCourseSecond['id']]
		));

	}

	/**
	 * Les formations à la comptabilité que le Bureau d'une structure met en avant : celles du réseau des
	 * tutoriels qui ont une date à venir, auxquelles l'une des structures peut s'inscrire d'après
	 * toutes ses conditions, comptabilité comprise.
	 *
	 * @return array [id => ['name' => string, 'dates' => [['startAt' => string, 'endAt' => string]]]]
	 */
	public static function getForStructures(\Collection $cStructure, \user\User $eUser): array {

		$cCourse = self::getHighlighted();

		self::fillChecksMissing($cCourse, $cStructure);

		return self::exportHighlighted($cCourse, $cStructure, $eUser);

	}

	/**
	 * Le réseau des tutoriels porte les formations à la comptabilité. Aucun réseau, ou un réseau fermé
	 * aux formations, ne met rien en avant. La lecture ne filtre pas sur la thématique : ce réseau ne
	 * publie de formations datées que sur la comptabilité (décidé le 2026-10-31). Seules celles que
	 * l'équipe a retenues au catalogue se proposent : « S'inscrire » mène à la fiche, et la fiche
	 * d'une formation datée ne s'ouvre à qui n'y est pas inscrit que par le catalogue
	 * (`Course::canRead()`).
	 */
	private static function getHighlighted(): \Collection {

		if(LearningSetting::$structureTutorial === NULL) {
			return new \Collection();
		}

		// Le réseau des tutoriels se lit par l'identifiant du réglage, jamais par celui de la requête
		$eStructureCommunity = \structure\StructureLib::getById(LearningSetting::$structureTutorial);

		if(
			$eStructureCommunity->empty() or
			$eStructureCommunity->acceptLearning() === FALSE
		) {
			return new \Collection();
		}

		return self::getUpcomingByCommunity($eStructureCommunity, LearningSetting::HIGHLIGHT_FROM, LearningSetting::HIGHLIGHT_DATES)
			->find(fn(Course $eCourse) => $eCourse['catalog'] === Course::ACCEPTED);

	}

	/**
	 * Une formation se propose quand la personne ne l'a pas déjà suivie et qu'au moins une de ses
	 * structures remplit ses conditions. Qu'un autre membre de la structure l'ait suivie ne la retire
	 * pas : chacun s'inscrit pour lui-même (décidé le 2026-11-01). Les conditions se lisent sans
	 * `Course::acceptChecks()` : une formation publique et datée du réseau des tutoriels est par
	 * définition une formation qui les accepte, et une formation passée en ligne, qui garde en base
	 * celles qu'elle avait, n'est pas mise en avant. Le résultat est fait de scalaires, que le cache du
	 * Bureau sérialise.
	 */
	private static function exportHighlighted(\Collection $cCourse, \Collection $cStructure, \user\User $eUser): array {

		if($cCourse->empty()) {
			return [];
		}

		$followedByUser = DateEnrollmentLib::getCoursesFollowedByUser($eUser);

		$courses = [];

		foreach($cCourse as $eCourse) {

			if(in_array($eCourse['id'], $followedByUser, TRUE)) {
				continue;
			}

			$isOpen = $cStructure->contains(fn(\structure\Structure $eStructure) => $eCourse['checksMissing'][$eStructure['id']]->get() === 0);

			if($isOpen === FALSE) {
				continue;
			}

			$courses[$eCourse['id']] = [
				'name' => $eCourse['name'],
				'dates' => $eCourse['cDate']->makeArray(fn(Date $eDate) => [
					'startAt' => $eDate['startAt'],
					'endAt' => $eDate['endAt']
				])
			];

		}

		return $courses;

	}

	/**
	 * Les formations en ligne qu'un réseau propose au public, sous ses dates sur sa page publique :
	 * publiées, dans l'ordre où il les a créées. C'est `Course::acceptPublic()` en requête pour un
	 * réseau que l'appelant a reconnu ouvert aux formations (`Structure::acceptLearning()`), lue
	 * comme `getPublicByCommunity()` sans `Course::canRead()` : chacun s'y inscrit, membre ou non. Une
	 * lecture à part et non un élargissement de `applyPublicByCommunity()`, dont les deux lecteurs
	 * attendent des formations à dates.
	 */
	public static function getPublicOnlineByCommunity(\structure\Structure $eStructureCommunity): \Collection {

		return self::applyPublicOnlineByCommunity(Course::model(), $eStructureCommunity)
			->select(Course::getSelection())
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les formations en ligne d'un réseau qu'une de ses formations datées peut désigner, brouillons
	 * compris : un réseau lie souvent sa formation en ligne avant de la publier.
	 */
	public static function getOnlineByCommunity(\structure\Structure $eStructureCommunity): \Collection {

		return Course::model()
			->select(['id', 'name', 'status'])
			->whereCommunity($eStructureCommunity)
			->whereType(Course::ONLINE)
			->getCollection(index: 'id')
			->sort(['name' => SORT_ASC], natural: TRUE);

	}

	/**
	 * Le sommaire des tutoriels : les formations en ligne publiées du réseau, sauf celle qui tient
	 * l'aide (`help`), que `/aide` montre à part, chacune préparée par `fillTutorial()`.
	 *
	 * La page `/tutoriels` le montre et sa recherche le parcourt : une seule lecture, pour que la
	 * recherche ne propose jamais une leçon que le sommaire ne montre pas.
	 */
	public static function getTutorial(\structure\Structure $eStructureTutorial): \Collection {

		$cCourse = self::applyPublicOnlineByCommunity(Course::model(), $eStructureTutorial)
			->select(Course::getSelection())
			->whereHelp(FALSE)
			->sort(['id' => SORT_ASC])
			->getCollection();

		self::fillTutorial($cCourse);

		return $cCourse;

	}

	/**
	 * L'aide de Ouvretaferme, préparée comme le sommaire des tutoriels : la formation en ligne publiée
	 * du réseau des tutoriels qui porte `help`, ou une collection vide. Le réseau n'en tient qu'une
	 * (`Course::help.unique`). `/aide` la montre et sa recherche la parcourt, comme `getTutorial()`
	 * pour `/tutoriels`.
	 */
	public static function getHelp(\structure\Structure $eStructureTutorial): \Collection {

		$cCourse = self::applyHelp(Course::model(), $eStructureTutorial)
			->select(Course::getSelection())
			->getCollection();

		self::fillTutorial($cCourse);

		return $cCourse;

	}

	/**
	 * Le réseau des tutoriels, quand il est ouvert aux formations, ou une structure vide. Les pages qui
	 * montrent ses formations sans compte partent de lui (`/aide`, `/articles`).
	 */
	public static function getTutorialCommunity(): \structure\Structure {

		if(LearningSetting::$structureTutorial === NULL) {
			return new \structure\Structure();
		}

		$eStructureTutorial = \structure\StructureLib::getById(LearningSetting::$structureTutorial);

		if(
			$eStructureTutorial->empty() or
			$eStructureTutorial->acceptLearning() === FALSE
		) {
			return new \structure\Structure();
		}

		return $eStructureTutorial;

	}

	/**
	 * Une formation que le produit montre sous la mise en page de l'aide, par son réglage
	 * (`LearningSetting::$courseAccounting` pour `/aide/formations-comptabilite`,
	 * `LearningSetting::$courseArticles` pour `/articles`), préparée comme l'aide, ou une collection vide
	 * sans réseau, sans réglage, ou quand elle n'est pas un tutoriel publié du réseau. La page la montre
	 * et sa recherche la parcourt.
	 */
	public static function getTutorialById(\structure\Structure $eStructureTutorial, ?int $courseId): \Collection {

		if(
			$eStructureTutorial->empty() or
			$courseId === NULL
		) {
			return new \Collection();
		}

		$cCourse = self::applyPublicOnlineByCommunity(Course::model(), $eStructureTutorial)
			->select(Course::getSelection())
			->whereId($courseId)
			->whereHelp(FALSE)
			->getCollection();

		self::fillTutorial($cCourse);

		return $cCourse;

	}

	/**
	 * Le module de la formation `$eCourse`, préparée par `getTutorialById()`, qui reprend l'article de
	 * l'ancienne adresse `$path` (`<category>/<fqn>`, `LearningSetting::$articles`), ou un module vide
	 * quand la table ne la nomme pas ou que son module n'est pas de cette formation.
	 */
	public static function getArticleChapter(Course $eCourse, string $path): Chapter {

		$eCourse->expects(['cChapter']);

		if(array_key_exists($path, LearningSetting::$articles) === FALSE) {
			return new Chapter();
		}

		$chapterId = LearningSetting::$articles[$path][0];

		return $eCourse['cChapter']->offsetExists($chapterId) ? $eCourse['cChapter'][$chapterId] : new Chapter();

	}

	/**
	 * `/aide` a-t-elle une formation à montrer : la question de la carte qui l'annonce sur `/tutoriels`.
	 */
	public static function existsHelp(\structure\Structure $eStructureTutorial): bool {

		return self::applyHelp(Course::model(), $eStructureTutorial)->exists();

	}

	/**
	 * La règle de l'aide sur un modèle que l'appelant termine : la formation en ligne publiée du réseau
	 * des tutoriels qui porte `help`. `/aide` la lit (`getHelp()`), et les anciennes adresses de la
	 * documentation la citent pour vérifier que la leçon visée en fait partie (`LessonLib::getHelpIds()`).
	 */
	public static function applyHelp(CourseModel $m, \structure\Structure $eStructureTutorial): CourseModel {

		return self::applyPublicOnlineByCommunity($m, $eStructureTutorial)->whereHelp(TRUE);

	}

	/**
	 * Une autre formation du même réseau tient-elle déjà l'aide, brouillon compris : publiée plus tard,
	 * elle en ferait deux. La question de `Course::help.unique`.
	 */
	public static function existsHelpOther(Course $e): bool {

		return Course::model()
			->whereCommunity($e['community'])
			->whereHelp(TRUE)
			->whereId('!=', $e['id'], if: $e->exists())
			->exists();

	}

	/**
	 * `Course::help.unique` rejugé dans la transaction qui écrit : les formations du réseau relues en
	 * `for-update`, que deux désignations concurrentes ne lisent ainsi que l'une après l'autre. La
	 * seconde voit la première validée et se refuse. Rend FALSE quand une autre formation tient l'aide.
	 */
	private static function lockHelp(Course $e): bool {

		$cCourse = Course::model()
			->select(['id', 'help'])
			->whereCommunity($e['community'])
			->option('for-update')
			->getCollection();

		return $cCourse->find(fn(Course $eCourse) => (
			$eCourse['help'] and
			$eCourse->is($e) === FALSE
		))->empty();

	}

	/**
	 * Chaque formation avec ses modules rangés par phase (`cChapter`, `cPhase`), ses chiffres
	 * (`chapters`, `lessons`, `minutes`, vides comprises comme sur la fiche), et la première leçon écrite
	 * de chaque module (`eLessonFirst`), où il mène. Les liens suivent ce qu'un visiteur sans compte peut
	 * cocher (`Lesson::isLinked()`), et l'état d'une leçon quiz est celui de ce visiteur. Seul
	 * `featureStatus` dépend du lecteur, qui lit une bêta d'après ses structures
	 * (`LessonLib::fillFeature()`).
	 */
	private static function fillTutorial(\Collection $cCourse): void {

		$cLesson = new \Collection();

		foreach($cCourse as $eCourse) {

			$cChapter = ChapterLib::getByCourse($eCourse, byPhase: TRUE);

			$eCourse['chapters'] = $cChapter->count();
			$eCourse['lessons'] = ChapterLib::countLessons($cChapter);
			$eCourse['minutes'] = ChapterLib::sumMinutes($cChapter);

			ResponseLib::fillCourseQuiz(new \user\User(), $eCourse, $cChapter);
			$eCourse['canFollow'] = FALSE;

			PhaseLib::fillChapters($eCourse, $cChapter);

			foreach($cChapter as $eChapter) {

				$eChapter['eLessonFirst'] = $eChapter['cLesson']->find(fn(Lesson $eLesson) => $eLesson['written'], limit: 1, default: new Lesson());

				foreach($eChapter['cLesson'] as $eLesson) {
					$cLesson[$eLesson['id']] = $eLesson;
				}

			}

		}

		LessonLib::fillFeature($cLesson);

	}

	/**
	 * Le réseau propose-t-il au public une formation en ligne : la question du code d'intégration,
	 * qui n'a rien à montrer sans elle ni date publique.
	 */
	public static function existsPublicOnlineByCommunity(\structure\Structure $eStructureCommunity): bool {

		return self::applyPublicOnlineByCommunity(Course::model(), $eStructureCommunity)->exists();

	}

	private static function applyPublicOnlineByCommunity(CourseModel $m, \structure\Structure $eStructureCommunity): CourseModel {

		return $m
			->whereCommunity($eStructureCommunity)
			->whereStatus(Course::PUBLISHED)
			->whereType(Course::ONLINE);

	}

	/**
	 * La règle de `getPublicByCommunity()` sur un modèle que l'appelant termine : les dates publiques
	 * d'un réseau la citent (`DateLib::applyPublicByCommunity()`).
	 */
	public static function applyPublicByCommunity(CourseModel $m, \structure\Structure $eStructureCommunity): CourseModel {

		return $m
			->whereCommunity($eStructureCommunity)
			->whereStatus(Course::PUBLISHED)
			->whereType('!=', Course::ONLINE);

	}

	/**
	 * Range les formations par thématique, dans l'ordre des thématiques : chaque thématique porte
	 * ses formations dans `cCourse`, et celles qui n'en ont aucune sont écartées.
	 *
	 * Une formation non classée n'entre dans aucun groupe, et c'est l'appelant qui en décide le
	 * sort (`getTeamCatalog()` les rend à part, que l'administration rassemble sous « Sans thématique »). Le délégué vide se
	 * reconnaît par `empty()` : sa clé `id` n'existe pas, et la lire lève une notice par thématique
	 * et par formation non classée.
	 */
	public static function groupByTheme(\Collection $cCourse, \Collection $cTheme): \Collection {

		$cThemeFilled = new \Collection();

		foreach($cTheme as $eTheme) {

			$cCourseTheme = $cCourse->find(fn(Course $eCourse) => (
				$eCourse['theme']->notEmpty() and
				$eCourse['theme']['id'] === $eTheme['id']
			));

			if($cCourseTheme->notEmpty()) {
				$cThemeFilled[$eTheme['id']] = $eTheme->merge(['cCourse' => $cCourseTheme]);
			}

		}

		return $cThemeFilled;

	}

	/**
	 * Le nombre de formations de chaque type dans une liste, les quatre types toujours présents, un
	 * type absent comptant zéro : le filtre « Type » en tire ses jetons.
	 *
	 * @return array<string, int>
	 */
	public static function countByType(\Collection $cCourse): array {

		$types = [Course::ONSITE => 0, Course::REMOTE => 0, Course::MIXED => 0, Course::ONLINE => 0];

		foreach($cCourse as $eCourse) {
			$types[$eCourse['type']]++;
		}

		return $types;

	}

	/**
	 * Le nom du niveau, de la thématique et de la sous-thématique d'une formation lue à travers un
	 * fils, qui ne montre pas son classement (`Course::getSelectionWithCommunity()`) : la page qui le
	 * montre le charge, comme la fiche publique d'une date (`CourseUi::getFicheContext()`).
	 */
	public static function fillClassification(Course $eCourse): void {

		Course::model()
			->select([
				'theme' => ['name'],
				'subtheme' => ['name'],
				'level' => ['name']
			])
			->get($eCourse);

	}

	/**
	 * Pose sur chaque formation ses compteurs : `chapters`, `lessons` et `minutes`, et le résumé de ses
	 * avis que lit la carte (`reviews`, `rating`). Les leçons se comptent toutes, et seules les leçons
	 * écrites comptent leur durée (`ChapterLib::getByCourse()`).
	 */
	public static function fillCounts(\Collection $cCourse): void {

		if($cCourse->empty()) {
			return;
		}

		$cLessonCount = Lesson::model()
			->select([
				'course',
				'lessons' => new \Sql('COUNT(*)', 'int'),
				'minutes' => new \Sql('SUM(IF(written, minutes, NULL))', 'int')
			])
			->whereCourse('IN', $cCourse)
			->group('course')
			->getCollection(index: 'course');

		$cChapterCount = Chapter::model()
			->select([
				'course',
				'chapters' => new \Sql('COUNT(*)', 'int')
			])
			->whereCourse('IN', $cCourse)
			->group('course')
			->getCollection(index: 'course');

		foreach($cCourse as $eCourse) {

			// Deux chemins mènent à une durée non estimée, et tous deux la rendent `NULL` : une
			// formation sans leçon n'a pas de ligne dans le groupement, une formation dont aucune leçon
			// écrite n'est estimée en a une dont la somme vaut `NULL`. Zéro dirait « cette formation ne
			// dure rien » (`CourseUi::getDuration()`).
			if($cLessonCount->offsetExists($eCourse['id'])) {
				$eCourse['lessons'] = $cLessonCount[$eCourse['id']]['lessons'];
				$eCourse['minutes'] = $cLessonCount[$eCourse['id']]['minutes'];
			} else {
				$eCourse['lessons'] = 0;
				$eCourse['minutes'] = NULL;
			}

			$eCourse['chapters'] = $cChapterCount->offsetExists($eCourse['id']) ? $cChapterCount[$eCourse['id']]['chapters'] : 0;

		}

		DateLib::fillUpcoming($cCourse);
		ReviewLib::fillSummary($cCourse);

	}

	/**
	 * Le chiffre de chaque état sur les formations d'un réseau dont `fillRequested()`,
	 * `EnrollmentLib::fillRequests()` et `fillCounts()` ont posé les comptes : les inscriptions à
	 * confirmer, qui se comptent une à une parce que c'est à elles qu'on répond, puis les brouillons
	 * et les formations sans date à venir.
	 */
	public static function countByState(\Collection $cCourse): array {

		$counts = array_fill_keys(self::STATES, 0);

		foreach($cCourse as $eCourse) {

			$counts[self::STATE_REQUESTED] += $eCourse['requested'];

			foreach([self::STATE_DRAFT, self::STATE_UNDATED] as $state) {
				if($eCourse->isInState($state)) {
					$counts[$state]++;
				}
			}

		}

		return $counts;

	}

	/**
	 * Ce qui manque à une formation pour pouvoir être publiée, dans l'ordre où le panneau l'énumère :
	 * les noms des propriétés du classement encore vides et du prix (`price`, que le panneau met en
	 * dernier), les leçons incomplètes, puis si une formation en ligne n'a encore aucune leçon.
	 * Chaque leçon incomplète porte ce qui lui manque (`missing`) : une première question
	 * (`questions`), seul manque d'une leçon à quiz. La durée d'une leçon n'en est pas un (décision du
	 * 11/12). Rend des noms et des éléments, que l'UI traduit ; l'inventaire est le même que celui des
	 * étapes `Course::status.classified`, `Course::status.program` et `Course::status.priced`, seules à
	 * refuser.
	 */
	public static function getMissingForPublication(Course $eCourse, \Collection $cChapter): array {

		$properties = [];

		if($eCourse['summary'] === NULL) {
			$properties[] = 'summary';
		}

		if($eCourse['theme']->empty()) {
			$properties[] = 'theme';
		}

		$cLessonMissing = new \Collection();
		$lessons = [];

		foreach($cChapter as $eChapter) {
			foreach($eChapter['cLesson'] as $eLesson) {
				$lessons[] = $eLesson['id'];
			}
		}

		$questions = QuestionLib::countByLessons($lessons);

		foreach($cChapter as $eChapter) {

			foreach($eChapter['cLesson'] as $eLesson) {

				$missing = [];

				if(
					$eLesson['validation'] === Lesson::QUIZ and
					$questions[$eLesson['id']] === 0
				) {
					$missing[] = 'questions';
				}

				if($missing !== []) {
					$eLesson['missing'] = $missing;
					$cLessonMissing[$eLesson['id']] = $eLesson;
				}

			}

		}

		$programEmpty = (
			$eCourse['type'] === Course::ONLINE and
			$lessons === []
		);

		if(self::isPriceMissing($eCourse)) {
			$properties[] = 'price';
		}

		return [$properties, $cLessonMissing, $programEmpty];

	}

	/**
	 * Ce qui est recommandé avant de publier sans rien bloquer, dans l'ordre où le panneau
	 * l'énumère : la fiche technique quand aucune de ses rubriques n'est écrite (`details`). Le prix,
	 * recommandé jusqu'au lot glacons-parcours, est exigé (`isPriceMissing()`). Aucune étape de
	 * `build()` ne lit cet inventaire : la publication passe sans lui.
	 */
	public static function getRecommendedForPublication(Course $eCourse): array {

		$eCourse->expects(self::getPropertiesDetails());

		$recommended = [];

		// `preparation` ne parait pas sur la fiche : elle n'en remplit aucune rubrique. Les objectifs se
		// lisent dans leur liste une fois posée (`hasObjectives()`).
		$detailsEmpty = (
			array_filter($eCourse->extracts(array_diff(self::getPropertiesDetails(), ['preparation', 'objectives'])), fn($value) => $value !== NULL) === [] and
			$eCourse->hasObjectives() === FALSE
		);

		if($detailsEmpty) {
			$recommended[] = 'details';
		}

		return $recommended;

	}

	/**
	 * Une formation de réseau sans aucun montant : un montant nul est un prix, un financeur sans
	 * montant n'en est pas un. Même inventaire que l'étape `Course::status.priced`.
	 */
	public static function isPriceMissing(Course $eCourse): bool {

		$eCourse->expects(['priceFunded', 'price']);

		return (
			$eCourse->isNetwork() and
			$eCourse['priceFunded'] === NULL and
			$eCourse['price'] === NULL
		);

	}

	/**
	 * Les `$limit` premiers objectifs de chaque formation, en texte, pour les cartes du catalogue et de
	 * l'accueil : ceux de sa liste une fois posée, sinon les puces de son texte. La liste entière se lit
	 * sur la fiche.
	 */
	public static function fillGoals(\Collection $cCourse, int $limit = 2): void {

		$cObjectiveByCourse = ObjectiveLib::getByCourses($cCourse->find(fn(Course $eCourse) => $eCourse->isObjectivesListed()));

		foreach($cCourse as $eCourse) {

			$goals = [];

			if($eCourse->isObjectivesListed()) {

				if($cObjectiveByCourse->offsetExists($eCourse['id'])) {
					$goals = array_slice($cObjectiveByCourse[$eCourse['id']]->getColumn('label'), 0, $limit);
				}

			} else if($eCourse['objectives'] !== NULL) {

				$document = new \DOMDocument();

				if(@$document->loadXML($eCourse['objectives'])) {

					foreach($document->getElementsByTagName('li') as $node) {

						$goals[] = trim($node->textContent);

						if(count($goals) === $limit) {
							break;
						}

					}

				}

			}

			$eCourse['goals'] = $goals;

		}

	}

	/**
	 * La leçon où reprendre : la première qui n'est pas suivie, dans l'ordre du programme, choisie
	 * comme `getFirstLinked()` choisit la première. Sans leçon à suivre, l'élément est vide.
	 */
	public static function getResume(\Collection $cChapter, \Collection $cProgress, Course $eCourse): Lesson {
		return self::findLinked($cChapter, $eCourse, fn(Lesson $eLesson): bool => $cProgress->offsetExists($eLesson['id']) === FALSE);
	}

	public static function getFirst(\Collection $cChapter): Lesson {

		foreach($cChapter as $eChapter) {

			if($eChapter['cLesson']->notEmpty()) {
				return $eChapter['cLesson']->first();
			}

		}

		return new Lesson();

	}

	/**
	 * La leçon où mènent les boutons de tête de la fiche. Sans leçon, l'élément est vide.
	 */
	public static function getFirstLinked(\Collection $cChapter, Course $eCourse): Lesson {
		return self::findLinked($cChapter, $eCourse, fn(Lesson $eLesson): bool => TRUE);
	}

	/**
	 * La première leçon retenue par `$filter` que le lecteur peut ouvrir, en préférant une leçon
	 * écrite (`written`) : un bouton de tête ne mène à une page
	 * vide que s'il n'y a rien d'autre, et seulement pour le stagiaire qui peut la cocher
	 * (`Lesson::isLinked()`), faute de quoi il ne terminerait jamais la formation.
	 */
	private static function findLinked(\Collection $cChapter, Course $eCourse, \Closure $filter): Lesson {

		$eLessonLinked = new Lesson();

		foreach($cChapter as $eChapter) {

			foreach($eChapter['cLesson'] as $eLesson) {

				if($filter($eLesson) === FALSE) {
					continue;
				}

				if($eLesson['written']) {
					return $eLesson;
				}

				if(
					$eLessonLinked->empty() and
					$eLesson->isLinked($eCourse)
				) {
					$eLessonLinked = $eLesson;
				}

			}

		}

		return $eLessonLinked;

	}

	/**
	 * Qui délivre l'attestation de suivi (F69, porte L8 question 6) : le groupe auteur dès qu'il a un
	 * lien avec la personne, une promotion qui lui ouvre la formation, une inscription confirmée à
	 * l'une de ses dates ou, pour un réseau, l'inscription à sa formation en ligne. Sans aucun des
	 * trois, Ouvretaferme la délivre seule, un élément vide : la formation de l'équipe, ou celle d'un
	 * groupe suivie sans promotion ni date.
	 *
	 * L'attestation ne se délivre qu'à un inscrit (`Course::acceptAttestation()`) : celle d'une
	 * formation en ligne de réseau est donc toujours au nom du réseau, qui compte la personne parmi
	 * ses stagiaires, qu'elle soit venue par l'onglet du réseau, par sa page publique ou par le
	 * catalogue public (décision du 10/10). Ni le catalogue seul ni l'ouverture aux membres ne sont un
	 * lien : ils ne décident rien ici.
	 *
	 * Le compte est passé et non lu en session : le PDF se rend par une adresse signée, sans compte
	 * connecté.
	 */
	public static function getIssuer(Course $eCourse, \user\User $eUser): \structure\Structure {

		if($eCourse->isTeam()) {
			return new \structure\Structure();
		}

		$linked = (
			ShareLib::getWindowByUserAndCourse($eUser, $eCourse)->notEmpty() or
			(
				$eCourse->isDated() and
				DateEnrollmentLib::hasConfirmed($eUser, $eCourse)
			) or
			(
				$eCourse->isNetwork() and
				$eCourse->isDated() === FALSE and
				EnrollmentLib::isEnrolled($eUser, $eCourse)
			)
		);

		if($linked === FALSE) {
			return new \structure\Structure();
		}

		return \structure\StructureLib::getById($eCourse['community']);

	}

	/**
	 * Une formation naît chez son auteur : l'équipe quand aucun groupe n'est donné, le groupe sinon.
	 * Qui peut l'y créer, `Course::canCreate()` le dit ; que le groupe existe, l'appelant le vérifie,
	 * sans quoi un id inconnu se lirait comme l'équipe.
	 */
	public static function getCreateElement(\structure\Structure $eStructure = new \structure\Structure(), string $type = Course::ONLINE): Course {

		// `status` est posé ici, et non lu par un défaut au point d'usage : les deux sens de
		// `classified` interrogent l'état de la formation pendant `build()`, y compris à la création,
		// où l'API passe aussi par cette méthode (`Course_0_1betaApi::getNewElement()`). `type` est
		// celui que l'étape du type a retenu dans le parcours de création, et que `build()` reprend du
		// formulaire de la formation. `theme` est vide tant que l'étape de la formation ne l'a pas
		// choisi : les listes du formulaire en déduisent les sous-thématiques (`fillChoices()`). Une
		// formation neuve n'a pas de liste d'objectifs : l'API y écrit encore le texte
		// (`Course::objectives.listed`).
		return new Course([
			'community' => $eStructure,
			'type' => $type,
			'status' => Course::DRAFT,
			'theme' => new Theme(),
			'objectivesListedAt' => NULL
		]);

	}

	/**
	 * Ce que la tête de l'éditeur lit (`CourseUi::getEditionHead()`), ses boutons, sa roue et la
	 * rangée des onglets, sur les pages qui la partagent : l'éditeur, le Bilan et le suivi des
	 * stagiaires. Ce que lisent les onglets se charge sur la page qui les rend.
	 */
	public static function fillEditionHead(Course $eCourse): void {

		$cCourse = new \Collection([$eCourse['id'] => $eCourse]);

		// Le compteur du groupe, pas un COUNT() : l'ouverture ne s'offre qu'à un groupe qui a des
		// promotions, ou à un réseau qui a des membres hors de son équipe
		// (`Course::acceptShareAudience()`), et une formation de l'équipe n'a ni les uns ni les
		// autres. Les partages, que le bouton de la tête lit, donnent aussi leur nombre, qui ouvre
		// l'onglet Stagiaires d'un groupe (`Course::assertTrack()`) : `fillShares()` écarte les mêmes
		// partages orphelins que `countByCourse()`.
		if($eCourse->isTeam()) {
			$eCourse['sections'] = 0;
			$eCourse['shares'] = 0;
		} else {

			if($eCourse->isNetwork()) {
				$eCourse['members'] = ShareLib::countMembers($eCourse);
			} else {
				$eCourse['sections'] = $eCourse['community']->getCommunity('sections');
			}

			ShareLib::fillShares($cCourse);

		}

		self::fillHasDateUpcoming($eCourse);

		// La roue de la tête grise « Supprimer » quand une date porte une feuille signée ou une place
		// confirmée, et sa confirmation compte les demandes et les attentes qui partiraient.
		DateSheetLib::fillCountByCourse($cCourse);
		DateEnrollmentLib::fillCountByCourse($cCourse);

	}

	/**
	 * Pose sur la formation si elle a une date planifiée à venir, que la pause de ses inscriptions
	 * demande à une formation datée (`Course::acceptUpdateEnrollmentPaused()`). Une formation en
	 * ligne n'en a jamais : elle ne paie pas la requête.
	 */
	public static function fillHasDateUpcoming(Course $eCourse): void {

		$eCourse['hasDateUpcoming'] = (
			$eCourse->isDated() and
			DateLib::countUpcomingByCourse($eCourse) > 0
		);

	}

	/**
	 * Pose sur chaque formation les conditions de `checks` que chaque structure ne remplit pas,
	 * dans `checksMissing`, par identifiant de structure : un `\Set` vide ouvre l'inscription. Chaque
	 * condition se lit une fois par structure pour toutes les formations, et seulement si l'une
	 * d'elles la demande.
	 */
	public static function fillChecksMissing(\Collection $cCourse, \Collection $cStructure): void {

		$checks = new \Set();

		foreach($cCourse as $eCourse) {
			$eCourse->expects(['checks']);
			$checks = new \Set($checks->get() | $eCourse['checks']->get());
		}

		$checksMet = self::getChecksMet($cStructure, $checks);

		foreach($cCourse as $eCourse) {

			$checksMissing = [];

			foreach($cStructure as $eStructure) {
				$checksMissing[$eStructure['id']] = new \Set($eCourse['checks']->get() & ~$checksMet[$eStructure['id']]->get());
			}

			$eCourse['checksMissing'] = $checksMissing;

		}

	}

	/**
	 * Pose sur chaque formation, dans `checksMissingCommon`, ce que la base commune dit des conditions
	 * que chaque structure ne remplit pas, sans ouvrir aucune comptabilité : la page qui l'appelle ne
	 * connecte pas de base de structure. Une structure sans comptabilité n'a aucune des conditions
	 * de sa comptabilité ; une structure qui en a une est réputée les remplir, ce que seule la lecture
	 * complète (`fillChecksMissing()`) tranche.
	 */
	public static function fillChecksMissingCommon(\Collection $cCourse, \Collection $cStructure): void {

		$checks = new \Set();

		foreach($cCourse as $eCourse) {
			$eCourse->expects(['checks']);
			$checks = new \Set($checks->get() | $eCourse['checks']->get());
		}

		$checksMet = self::getChecksMetCommon($cStructure, $checks);

		foreach($cStructure as $eStructure) {
			if($eStructure->hasAccounting()) {
				$checksMet[$eStructure['id']] = new \Set($checksMet[$eStructure['id']]->get() | ~self::CHECKS_COMMON);
			}
		}

		foreach($cCourse as $eCourse) {

			$checksMissing = [];

			foreach($cStructure as $eStructure) {
				$checksMissing[$eStructure['id']] = new \Set($eCourse['checks']->get() & ~$checksMet[$eStructure['id']]->get());
			}

			$eCourse['checksMissingCommon'] = $checksMissing;

		}

	}

	/**
	 * Les autres conditions se lisent dans la comptabilité de la structure
	 * (`company\LearningLib::getChecksMet()`). Une structure sans comptabilité n'a donc aucune des
	 * autres, sans qu'on la lui demande.
	 */
	private static function getChecksMet(\Collection $cStructure, \Set $checks): array {

		$checksAccounting = new \Set($checks->get() & ~self::CHECKS_COMMON);

		$checksMet = self::getChecksMetCommon($cStructure, $checks);

		$cStructureAccounting = $cStructure->find(fn(\structure\Structure $eStructure) => $eStructure->hasAccounting(), indexByKey: 'id', clone: FALSE);

		if($checksAccounting->get() === 0 or $cStructureAccounting->empty()) {
			return $checksMet;
		}

		$checksMetAccounting = \company\LearningLib::getChecksMet($cStructureAccounting, $checksAccounting);

		foreach($checksMetAccounting as $structureId => $checksMetStructureAccounting) {
			$checksMet[$structureId] = new \Set($checksMet[$structureId]->get() | $checksMetStructureAccounting->get());
		}

		return $checksMet;

	}

	/**
	 * Les conditions de `CHECKS_COMMON` remplies par chaque structure, par identifiant. Les réglages de
	 * toutes se lisent d'une requête ; l'abonnement, une par structure pour les deux bits, et seulement
	 * si une formation le demande (`$checks`).
	 */
	private static function getChecksMetCommon(\Collection $cStructure, \Set $checks): array {

		\structure\FeatureLib::memorizeByStructures($cStructure);

		$checksMet = [];

		foreach($cStructure as $eStructure) {

			$eFeature = $eStructure->conf(\structure\Feature::class);

			$checksMetStructure = new \Set();
			$checksMetStructure->value(Course::HAS_ACCOUNTING, $eStructure->hasAccounting());
			$checksMetStructure->value(Course::ACCOUNTANT, $eStructure->canManageAccounting());
			$checksMetStructure->value(Course::HAS_SALE, ($eFeature['hasSales'] or $eFeature['hasInvoices']));

			if($checks->value(Course::HAS_SUBSCRIPTION)) {
				$checksMetStructure->value(Course::HAS_SUBSCRIPTION, \structure\StructureLib::hasSubscribedFeature($eStructure, \structure\Structure::FEATURE_LEARNING_RESERVED));
			}

			if($checks->value(Course::HAS_SUBSCRIPTION_MANAGEMENT)) {
				$checksMetStructure->value(Course::HAS_SUBSCRIPTION_MANAGEMENT, \structure\StructureLib::hasSubscribedFeature($eStructure, \structure\Structure::FEATURE_LEARNING_SUBSCRIBED));
			}

			$checksMet[$eStructure['id']] = $checksMetStructure;

		}

		return $checksMet;

	}

	/**
	 * Pose sur la formation les listes de ses champs thématique, sous-thématique et niveau, que tout
	 * formulaire de la formation lit au rendu. Elles se posent ici et nulle part ailleurs : une liste
	 * ajoutée au formulaire se pose ainsi pour chacun d'eux. Les sous-thématiques sont celles de la
	 * thématique retenue, aucune tant qu'elle n'est pas choisie ; un autre choix les recharge par
	 * `LearningCourse.changeTheme()`.
	 */
	public static function fillChoices(Course $eCourse): void {

		$eCourse['cTheme'] = ThemeLib::getAll();
		$eCourse['cSubtheme'] = SubthemeLib::getByTheme($eCourse['theme']);
		$eCourse['cLevel'] = LevelLib::getAll();

	}

	/**
	 * La copie d'une formation dans son groupe : son programme, ses encadrants et ses fichiers, en
	 * brouillon. Ni partage, ni lecteur, ni progression : la copie ne suit plus l'original.
	 *
	 * `copiedFrom` désigne une formation de l'équipe, ou rien : la copie d'une formation de l'équipe
	 * la désigne, la copie d'une formation de groupe reprend ce que celle-ci désignait. L'origine se
	 * lit donc en un saut, sans chaîne de copies à remonter.
	 *
	 * La formation en ligne que l'original désigne suit une copie dans le même groupe, et tombe pour
	 * une copie dans un autre : elle doit être du réseau de la formation qui la désigne, comme le veut
	 * l'étape `Course::courseOnline.network`, que la copie ne joue pas.
	 *
	 * `$eCourseNew` porte le groupe et le titre construits par la page. Les fichiers gardent leur
	 * hash : le média reste actif tant qu'une ligne le porte (`LearningAttachmentLib::clean()`), et
	 * retirer un fichier de l'une ne touche que sa ligne. La vignette, elle, est une image que chaque
	 * formation remplace ou retire pour son compte : elle prend un hash neuf, en dernière écriture,
	 * parce que ses fichiers copiés sur le disque survivent à un rollback.
	 */
	public static function duplicate(Course $eCourse, Course $eCourseNew): Course {

		$eCourse->expects(['community', 'copiedFrom', 'courseOnline']);
		$eCourseNew->expects(['community', 'name']);

		$eCourseCopy = self::getClone($eCourse)->merge([
			'community' => $eCourseNew['community'],
			'name' => $eCourseNew['name'],
			'status' => Course::DRAFT,
			'copiedFrom' => $eCourse->isTeam() ? $eCourse : $eCourse['copiedFrom'],
			'courseOnline' => $eCourseNew['community']->is($eCourse['community']) ? $eCourse['courseOnline'] : new Course(),
		]);

		Course::model()->beginTransaction();

			self::create($eCourseCopy);

			// Les phases d'abord, que les modules copiés désignent ; `create()` les range dans l'ordre de
			// l'original.
			$cPhaseCopy = new \Collection();

			foreach(PhaseLib::getByCourse($eCourse) as $ePhase) {

				$ePhaseCopy = self::getClone($ePhase)->merge(['course' => $eCourseCopy]);

				PhaseLib::create($ePhaseCopy);

				$cPhaseCopy[$ePhase['id']] = $ePhaseCopy;

			}

			$cChapterCopy = new \Collection();

			foreach(ChapterLib::getByCourse($eCourse) as $eChapter) {

				$eChapterCopy = self::getClone($eChapter)->merge([
					'course' => $eCourseCopy,
					'phase' => $eChapter['phase']->empty() ? new Phase() : $cPhaseCopy[$eChapter['phase']['id']]
				]);

				ChapterLib::create($eChapterCopy);

				$cChapterCopy[$eChapter['id']] = $eChapterCopy;

			}

			$cLesson = LessonLib::getByCourse($eCourse);
			$cLessonCopy = new \Collection();

			foreach($cLesson as $eLesson) {

				$eLessonCopy = self::getClone($eLesson)->merge([
					'course' => $eCourseCopy,
					'chapter' => $cChapterCopy[$eLesson['chapter']['id']]
				]);

				LessonLib::create($eLessonCopy);
				\block\BlockLib::duplicateByOwnerAndReference(BlockOwnerLib::LESSON, $eLesson['id'], $eLessonCopy['id']);

				// La copie des blocs ne passe pas par `touch()`, qui daterait la leçon : l'état écrit se
				// recalcule ici, sur les blocs que la copie porte désormais.
				LessonLib::synchronizeWritten($eLessonCopy);

				$cLessonCopy[$eLesson['id']] = $eLessonCopy;

			}

			foreach(ObjectiveLib::getByCourse($eCourse) as $eObjective) {
				ObjectiveLib::create(self::getClone($eObjective)->merge(['course' => $eCourseCopy]));
			}

			foreach(StaffLib::getByCourse($eCourse) as $eStaff) {

				StaffLib::create(self::getClone($eStaff)->merge([
					'course' => $eCourseCopy,
					'supervisor' => $eStaff['supervisor']
				]));

			}

			// Les questions propres à la formation, à l'inscription, cases à cocher comprises (décidé le
			// 2026-11-06), et au questionnaire, remplaçantes comprises, qui gardent la question du réseau
			// qu'elles remplacent. Une copie dans un autre réseau laisse les remplaçantes : la question
			// qu'elles remplacent n'y est pas posée. La copie naît en posant toutes celles du réseau, ses
			// exclusions ne sont pas reprises.
			foreach(EnrollmentQuestionLib::getByCourseForCopy($eCourse) as $eEnrollmentQuestion) {

				if(
					$eEnrollmentQuestion->isReplacement() and
					$eCourseCopy['community']->is($eCourse['community']) === FALSE
				) {
					continue;
				}

				$cEnrollmentChoiceCopy = new \Collection();

				foreach($eEnrollmentQuestion['cEnrollmentChoice'] as $eEnrollmentChoice) {
					$cEnrollmentChoiceCopy[] = self::getClone($eEnrollmentChoice);
				}

				EnrollmentQuestionLib::create(self::getClone($eEnrollmentQuestion)->merge([
					'community' => $eCourseCopy['community'],
					'course' => $eCourseCopy
				]), $cEnrollmentChoiceCopy);

			}

			foreach(AttachmentLib::getByCourse($eCourse) as $eAttachment) {

				AttachmentLib::create(self::getClone($eAttachment)->merge([
					'course' => $eCourseCopy,
					'lesson' => $cLessonCopy[$eAttachment['lesson']['id']]
				]));

			}

			// Les questions d'une leçon rendue à la déclaration partent aussi : elles sont gardées,
			// donc copiées (arbitrage de la porte de L5). Les images gardent leur hash, comme les
			// fichiers. `create()` range chaque question en dernier, dans l'ordre de lecture.
			foreach(QuestionLib::getByLessons($cLesson) as $eQuestion) {

				$cChoiceCopy = new \Collection();

				foreach($eQuestion['cChoice'] as $eChoice) {
					$cChoiceCopy[] = self::getClone($eChoice);
				}

				QuestionLib::create(self::getClone($eQuestion)->merge([
					'lesson' => $cLessonCopy[$eQuestion['lesson']['id']]
				]), $cChoiceCopy);

			}

			if($eCourse['vignette'] !== NULL) {

				$eCourseCopy['vignette'] = $eCourse['vignette'];

				new \media\LearningCourseLib()->duplicate($eCourseCopy);

				self::update($eCourseCopy, ['vignette']);

			}

		Course::model()->commit();

		return $eCourseCopy;

	}

	/**
	 * Les propriétés de l'élément moins celles que la copie ne reprend pas, sur le modèle de
	 * `catalog\OfferLib::getClone()` : sans `build()`, ce sont des valeurs que l'original a déjà
	 * passées.
	 */
	private static function getClone(\Element $e): \Element {

		$class = $e->getModule();

		$propertiesKeep = array_diff(
			$class::model()->getProperties(),
			self::PROPERTIES_NOT_COPIED[$class]
		);

		$e->expects($propertiesKeep);

		return new $class($e->extracts($propertiesKeep));

	}

	/**
	 * La place au catalogue se décide à la naissance et d'après l'auteur : une formation de l'équipe y
	 * est d'office, une formation de réseau n'y entre que retenue par l'équipe (`updateCatalog()`).
	 */
	public static function create(Course $e): void {

		$e->expects(['community']);

		$e['catalog'] = $e->isTeam() ? Course::ACCEPTED : Course::PRIVATE;

		parent::create($e);

	}

	/**
	 * La marque de chaque formation dans la liste du réseau (`catalogBadge`, lot L14) : l'état du
	 * catalogue qu'elle signale, ou NULL. Une formation privée ne se signale pas, c'est l'état de
	 * toutes les autres, sauf retirée par l'équipe : le motif de la décision est sur sa page, et une
	 * décision de l'équipe ne doit pas rester invisible depuis la liste. Il tombe à la demande
	 * suivante, qui efface le motif (`updateCatalog()`). Seule une formation de réseau a un circuit :
	 * celles de l'équipe sont au catalogue d'office et n'ont pas de page.
	 *
	 * Un brouillon ne porte aucune marque : le catalogue ne montre pas une formation dépubliée, et
	 * l'acceptation qu'elle garde ne revaut qu'à sa republication.
	 */
	public static function fillCatalogBadge(\Collection $cCourse): void {

		foreach($cCourse as $eCourse) {

			$eCourse->expects(['status', 'catalog', 'catalogReason']);

			if(
				$eCourse['status'] === Course::DRAFT or
				$eCourse->acceptCatalog() === FALSE or
				($eCourse['catalog'] === Course::PRIVATE and $eCourse['catalogReason'] === NULL)
			) {
				$eCourse['catalogBadge'] = NULL;
			} else {
				$eCourse['catalogBadge'] = $eCourse['catalog'];
			}

		}

	}

	/**
	 * Un passage du circuit du catalogue public (lot L14), `catalog` construit par le geste. Il date
	 * le passage, que la page du réseau et l'onglet de l'administration disent (« Demande envoyée
	 * le », « Refusée le »…). Le motif n'accompagne qu'un refus ou un retrait par l'équipe
	 * (`$withReason`), qui l'ont construit ; tout autre passage efface celui d'avant, que le réseau
	 * ne doit plus lire une fois qu'il a redemandé ou que l'équipe a accepté.
	 *
	 * `updatedAt` ne bouge pas : la fiche date de là sa dernière mise à jour, et une décision sur le
	 * catalogue ne change rien de ce que la formation enseigne.
	 *
	 * Le paiement en direct suit la place au catalogue (`Course::getOfferDirect()`), sur la formation
	 * quel que soit son type, son type pouvant changer après coup, et sur chaque date d'une formation
	 * datée. Le paiement en ligne ne bouge pas : sa garde est dans la requête, pour qu'un panneau du
	 * paiement enregistré entre la lecture de la formation et cette écriture ne soit pas défait.
	 */
	public static function updateCatalog(Course $e, bool $withReason = FALSE): void {

		$e->expects(['catalog']);

		if($withReason === FALSE) {
			$e['catalogReason'] = NULL;
		}

		$e['catalogAt'] = new \Sql('NOW()');

		$properties = ['catalog', 'catalogReason', 'catalogAt'];

		// Une formation qui quitte le catalogue quitte aussi « Premiers pas » : y revenir est une
		// nouvelle demande, et un nouveau choix de l'équipe.
		if($e['catalog'] !== Course::ACCEPTED) {
			$e['featured'] = FALSE;
			$e['featuredAt'] = NULL;
			$properties[] = 'featured';
			$properties[] = 'featuredAt';
		}

		Course::model()->beginTransaction();

			Course::model()
				->select($properties)
				->update($e);

			Course::model()
				->whereOffer('!=', Course::TRAINEE)
				->update($e, ['offer' => $e->getOfferDirect()]);

			if($e->isDated()) {
				DateLib::synchronizeOfferByCourse($e);
			}

		Course::model()->commit();

	}

	/**
	 * L'entrée ou la sortie de « Premiers pas », `featured` construit par le geste. `featuredAt` date
	 * l'entrée, qui fait l'ordre de la rangée au catalogue : la dernière choisie passe en dernier.
	 * `updatedAt` ne bouge pas, pour la même raison que dans `updateCatalog()`.
	 */
	public static function updateFeatured(Course $e): void {

		$e->expects(['featured']);

		$e['featuredAt'] = $e['featured'] ? new \Sql('NOW()') : NULL;

		Course::model()
			->select(['featured', 'featuredAt'])
			->update($e);

	}

	public static function update(Course $e, array $properties): void {

		// La liste des objectifs s'écrit avec la formation, et sa première pose la date : la fiche et
		// l'attestation la lisent dès lors, même vide, et plus le texte, qui reste en base. Une première
		// liste vide ne se pose pas sur un texte : le panneau n'a rien su en tirer (un texte sans puce ni
		// ligne lisible), et la poser tairait des objectifs que la formation a écrits.
		if(array_delete($properties, 'objectiveList')) {

			$e->expects(['objectives', 'objectivesListedAt', 'cObjective']);

			$properties = array_values($properties);

			if(
				$e['objectivesListedAt'] === NULL and
				$e['cObjective']->empty() and
				$e['objectives'] !== NULL
			) {
				self::update($e, $properties);
				return;
			}

			if($e['objectivesListedAt'] === NULL) {
				$e['objectivesListedAt'] = new \Sql('NOW()');
				$properties[] = 'objectivesListedAt';
			}

			Course::model()->beginTransaction();

				self::update($e, $properties);
				ObjectiveLib::saveForCourse($e, $e['cObjective']);

			Course::model()->commit();

			return;

		}

		// Le texte des objectifs ne s'écrit plus une fois la liste posée (`Course::objectives.listed`).
		if(
			in_array('objectives', $properties) and
			$e->isObjectivesListed()
		) {
			array_delete($properties, 'objectives');
			$properties = array_values($properties);
		}

		// « Formation payante » n'est pas une colonne : elle a déjà posé les quatre champs du prix et le
		// prix abonné, et à non les écrit tous, même ceux que l'appelant n'a pas nommés.
		if(
			in_array('paid', $properties) and
			$e['paid'] === FALSE
		) {
			$properties = array_values(array_unique([...$properties, ...self::getPropertiesPrice(), 'priceSubscribed']));
		}

		array_delete($properties, 'paid');

		// « Inscription soumise à abonnement » n'est pas une colonne : elle a posé ses bits de `checks`.
		if(array_delete($properties, 'reserved')) {
			$properties = array_values(array_unique([...$properties, 'checks']));
		}

		// La date de publication est celle de la première : repasser en brouillon puis republier
		// ne la déplace pas.
		if(
			in_array('status', $properties) and
			$e['status'] === Course::PUBLISHED
		) {

			$e['publishedAt'] = new \Sql('IFNULL(publishedAt, NOW())');
			$properties[] = 'publishedAt';

		}

		// Une formation dépubliée quitte « Premiers pas », comme celle qui sort du catalogue
		// (`updateCatalog()`) : republiée, elle n'y revient que par un nouveau choix de l'équipe.
		if(
			in_array('status', $properties) and
			$e['status'] === Course::DRAFT
		) {

			$e['featured'] = FALSE;
			$e['featuredAt'] = NULL;
			$properties[] = 'featured';
			$properties[] = 'featuredAt';

		}

		// Une formation en ligne ne se ferme pas à l'inscription (`Course::isExternal()`) : passée en
		// ligne avant sa première date, elle perd le réglage, qu'un retour en présentiel ne doit pas
		// retrouver fermé à son insu.
		if(
			in_array('type', $properties) and
			$e['type'] === Course::ONLINE
		) {

			$e['externalOnly'] = FALSE;
			$properties[] = 'externalOnly';

		}

		// L'adresse de l'organisme n'a de sens que sur son chemin (retour du 30/09) : une
		// inscription qui revient sur Ouvretaferme l'efface, qu'elle ait été postée ou non, pour que
		// la formation ne garde pas une page que personne ne voit plus.
		if(
			in_array('externalOnly', $properties) and
			$e['externalOnly'] === FALSE
		) {

			$e['externalUrl'] = NULL;
			$properties = array_unique([...$properties, 'externalUrl']);

		}

		// Une formation ne porte qu'une sous-thématique de sa thématique : une thématique changée sans
		// sous-thématique construite (l'API, la fusion des thématiques) vide celle qui ne lui
		// appartient plus. Elle se lit en base, la fusion ne passant qu'un élément réduit à son id.
		if(
			in_array('theme', $properties) and
			in_array('subtheme', $properties) === FALSE
		) {

			$eSubtheme = Course::model()
				->select(['subtheme' => ['theme']])
				->whereId($e)
				->get()['subtheme'];

			if(
				$eSubtheme->notEmpty() and
				$eSubtheme['theme']->is($e['theme']) === FALSE
			) {

				$e['subtheme'] = new Subtheme();
				$properties[] = 'subtheme';

			}

		}

		$e['updatedAt'] = new \Sql('NOW()');
		$properties[] = 'updatedAt';

		$lockOffer = in_array('offer', $properties);
		$lockHelp = (in_array('help', $properties) and $e['help']);

		if(
			$lockOffer === FALSE and
			$lockHelp === FALSE
		) {
			parent::update($e, $properties);
			return;
		}

		Course::model()->beginTransaction();

			// Une formation effacée entre le chargement et le verrou ne se recrée pas, et la
			// modification se refuse au lieu de s'annoncer enregistrée.
			if(
				$lockOffer and
				self::lockOfferDirect($e) === FALSE
			) {
				Course::model()->commit();
				Course::fail('updateDeleted');
				return;
			}

			if(
				$lockHelp and
				self::lockHelp($e) === FALSE
			) {
				Course::model()->commit();
				Course::fail('help.unique');
				return;
			}

			parent::update($e, $properties);

		Course::model()->commit();

	}

	/**
	 * Le paiement en direct d'une formation ou d'une date, recalculé d'après la place au catalogue
	 * relue sous verrou (`lockCatalog()`), dans la transaction qui l'écrit. L'étape `offer.circuit`
	 * l'a calculé d'après la place lue au chargement, qu'un geste du circuit validé entre-temps
	 * (`updateCatalog()`) a pu changer. Le paiement en ligne ne dépend pas de la place. Rend FALSE
	 * quand la formation n'existe plus, comme `lockCatalog()`.
	 */
	public static function lockOfferDirect(Course|Date $e): bool {

		$eCourse = ($e instanceof Date) ? $e['course'] : $e;

		if(self::lockCatalog($eCourse) === FALSE) {
			return FALSE;
		}

		if($e['offer'] !== $e::TRAINEE) {
			$e['offer'] = $eCourse->getOfferDirect();
		}

		return TRUE;

	}

	/**
	 * La place au catalogue relue sous verrou jusqu'à la fin de la transaction, pour qu'aucun geste
	 * du circuit ne la change entre la relecture et l'écriture qui en dépend. Le verrou de la
	 * formation se prend en tête de toute transaction qui verrouille ou écrit une de ses dates,
	 * inscriptions comprises (`DateLib::lock()`) : le circuit (`updateCatalog()`) écrit la formation
	 * puis ses dates, et une transaction qui prendrait la date d'abord prendrait les deux verrous
	 * dans l'ordre inverse, au risque d'un interblocage.
	 *
	 * Rend FALSE quand la formation n'existe plus : une suppression concurrente l'a effacée entre
	 * le chargement et le verrou, avec ses dates et leurs séances. L'appelant qui écrit s'arrête
	 * alors sans rien écrire, et rien de ce qu'il écrirait n'aurait plus de formation : une date,
	 * ses séances, ou la formation elle-même.
	 */
	public static function lockCatalog(Course $eCourse): bool {

		$eCourseLocked = Course::model()
			->select(['catalog'])
			->whereId($eCourse)
			->getForUpdate();

		if($eCourseLocked->empty()) {
			return FALSE;
		}

		$eCourse['catalog'] = $eCourseLocked['catalog'];

		return TRUE;

	}

	/**
	 * La marque d'une formation datée suit les modes des séances de ses dates (lot date-mixte,
	 * décision B du 03/10) : ceux des dates planifiées à venir, sinon ceux de la dernière
	 * date planifiée, celle qu'on relit une fois tout passé ; sans date planifiée, la marque ne bouge
	 * pas, la formation se présentant encore comme elle s'est présentée. Les deux modes font
	 * `MIXED`, un seul fait son type. Appelée à chaque écriture d'une date, et chaque heure par le
	 * cron pour les dates qui viennent de finir (`synchronizeTypeOfEnded()`).
	 *
	 * L'écriture passe par le modèle et non par `update()` : `updatedAt` dit quand la formation a
	 * changé ce qu'elle enseigne, et une marque recalculée n'en change rien. Rien n'est écrit quand
	 * la marque est déjà la bonne.
	 */
	public static function synchronizeType(Course $e): void {

		$e->expects(['id', 'type']);

		if($e->isDated() === FALSE) {
			return;
		}

		$mDateUpcoming = DateLib::applyUpcoming(new DateModel())
			->select('id')
			->whereCourse($e);

		$modes = self::getSequenceModes($mDateUpcoming);

		if($modes === []) {

			// Lue d'abord : MySQL refuse un `LIMIT` dans une sous-requête `IN`.
			$eDateLast = new DateModel()
				->select('id')
				->whereCourse($e)
				->whereStatus(Date::PLANNED)
				->sort(['startAt' => SORT_DESC, 'id' => SORT_DESC])
				->get();

			if($eDateLast->empty()) {
				return;
			}

			$modes = self::getSequenceModes($eDateLast);

		}

		$type = Course::getTypeByModes($modes);

		if($type === NULL or $type === $e['type']) {
			return;
		}

		$e['type'] = $type;

		Course::model()
			->select(['type'])
			->update($e);

	}

	/**
	 * Les modes des séances d'une date, ou des dates que la requête désigne, sans doublon, dans
	 * l'ordre de `DateSequence::mode`. La requête des dates est citée (`getSql()`), dans la même base.
	 *
	 * @return string[]
	 */
	private static function getSequenceModes(DateModel|Date $date): array {

		$mDateSequence = new DateSequenceModel()
			->select('mode')
			->group('mode');

		if($date instanceof DateModel) {
			$mDateSequence->whereDate('IN', $date->getSql());
		} else {
			$mDateSequence->whereDate($date);
		}

		$cDateSequence = $mDateSequence->getCollection();

		$modes = [];

		foreach($cDateSequence as $eDateSequence) {
			$modes[] = $eDateSequence['mode'];
		}

		return array_values(array_intersect([DateSequence::ONSITE, DateSequence::REMOTE], $modes));

	}

	/**
	 * Le temps qui passe change la marque sans que personne écrive : une date qui finit sort des
	 * dates à venir. Recalcule les formations dont une date planifiée a fini dans les deux dernières
	 * heures, pour le cron horaire : le second passage rattrape un passage manqué. Les dates se
	 * lisent sur l'index `startAt`, borné des deux côtés pour que la plage n'emporte pas toutes les
	 * dates à venir : une date finie a commencé, et ne dure jamais 60 jours.
	 */
	public static function synchronizeTypeOfEnded(): void {

		$cCourse = Course::model()
			->select(Course::getSelection())
			->whereId('IN', new DateModel()
				->select('course')
				->whereStatus(Date::PLANNED)
				->where('startAt BETWEEN NOW() - INTERVAL 60 DAY AND NOW()')
				->where('endAt BETWEEN NOW() - INTERVAL 2 HOUR AND NOW()')
				->getSql())
			->getCollection();

		foreach($cCourse as $eCourse) {
			self::synchronizeType($eCourse);
		}

	}

	/**
	 * Une leçon écrite ou retirée change la formation : la fiche date sa dernière mise à jour de là.
	 */
	public static function touch(Course $e): void {

		self::update($e, []);

	}

	/**
	 * Une formation dont une date porte une feuille signée ne s'efface pas : les signatures sont la
	 * preuve des présences, elle se dépublie. Le refus vient en tête, avant tout effacement, pour ne
	 * pas laisser une formation à moitié retirée ; il se juge ici et non dans un `acceptDelete()`,
	 * que l'API et la page valident sur une formation qui ne porte pas le compte des feuilles.
	 */
	public static function delete(Course $e): void {

		Course::model()->beginTransaction();

			// Les dates partent avant la formation : son verrou vient d'abord, dans l'ordre de
			// `updateCatalog()`.
			if(self::lockCatalog($e) === FALSE) {
				Course::model()->commit();
				return;
			}

			if(DateSheet::model()->whereCourse($e)->exists()) {
				Course::model()->commit();
				Course::fail('deleteSheets');
				return;
			}

			// Une date questionnée garde ses réponses, anonymes, que rien ne rendrait à personne et que
			// la restitution du réseau compte : une date qui a des inscrits ne s'efface déjà pas
			// (`DateLib::delete()`), la formation non plus.
			if(
				Date::model()
					->whereCourse($e)
					->whereSurveyMailedAt('!=', NULL)
					->exists()
			) {
				Course::model()->commit();
				Course::fail('deleteSurveyed');
				return;
			}

			// Un paiement reçu ou qui peut encore arriver retient la formation, comme sa date
			// (`DateLib::delete()`) : effacée, la vente garderait un règlement sans personne.
			foreach(DateLib::getByCourse($e) as $eDate) {

				if(
					DateEnrollmentLib::existsPaidByDate($eDate) or
					DateEnrollmentLib::existsPayingByDate($eDate)
				) {
					Course::model()->commit();
					Course::fail('deletePaying');
					return;
				}

			}

			foreach(ChapterLib::getByCourse($e) as $eChapter) {
				ChapterLib::deleteWithCourse($eChapter);
			}

			PhaseLib::deleteByCourse($e);

			// Les demandes et les attentes apprennent que la formation n'aura pas lieu : leurs e-mails
			// se rendent avant l'effacement, qui emporte ce qu'ils lisent, et partent après le commit,
			// pour qu'aucun ne parle d'une formation qui resterait.
			$mails = DateEnrollmentLib::getCourseDeletedMails($e);

			// Les dates avant les liaisons : une personne qui anime une date à venir ne se retire pas de
			// la formation (`StaffLib::delete()`).
			$cDateEnrollmentPayment = DateLib::deleteByCourse($e);

			VisioLib::deleteZoomGuests($e);

			// Les liaisons partent, les personnes restent à leur réseau : elles encadrent ou encadreront
			// d'autres formations.
			foreach(StaffLib::getByCourse($e) as $eStaff) {
				StaffLib::delete($eStaff);
			}

			foreach(EnrollmentLib::getByCourse($e) as $eEnrollment) {
				EnrollmentLib::delete($eEnrollment);
			}

			ShareLib::deleteByCourse($e);
			AnnouncementLib::deleteByCourse($e);
			ReviewLib::deleteByCourse($e);
			EnrollmentQuestionLib::deleteByCourse($e);
			ObjectiveLib::deleteByCourse($e);

			// Écriture de masse, donc un tableau de valeurs : un élément porteur d'un id la bornerait
			// à une ligne. Les copies survivent à leur original et cessent de le désigner.
			Course::model()
				->whereCopiedFrom($e)
				->update(['copiedFrom' => NULL]);

			// De même, les formations datées qui désignaient cette formation en ligne cessent de le faire.
			Course::model()
				->whereCourseOnline($e)
				->update(['courseOnline' => NULL]);

			parent::delete($e);

		Course::model()->commit();

		// Les certificats des dates quittent le disque une fois leur effacement validé.
		\media\MediaLib::deleteFiles();

		// Après le commit : retirer un lien appelle Stripe.
		DateEnrollmentLib::cancelPaymentByLines($cDateEnrollmentPayment);

		DateEnrollmentLib::send($mails);

	}

	/**
	 * Le menu du compte propose « Mes formations » quand les formations sont ouvertes à tous, ou quand
	 * le compte appartient à une structure de `LearningSetting::STRUCTURE_BETA` qui accepte les
	 * formations (`acceptLearning()` : le type du groupe et son interrupteur), ou à une ferme
	 * validement rattachée à une telle structure : c'est par ces structures que les formations lui
	 * parviennent (`ShareLib::getByUser()`). `$ccStructure` est la liste des structures du compte par
	 * type (`StructureLib::getOnline()`), déjà chargée pour le menu. La liste d'OTF est croisée
	 * d'abord : seules les structures qu'elle retient lisent leur fonctionnalité, et les groupes
	 * atteints par un rattachement ne se chargent que s'ils y figurent.
	 */
	public static function isOpenByStructures(\Collection $ccStructure): bool {

		if(LearningSetting::$active) {
			return TRUE;
		}

		if(LearningSetting::STRUCTURE_BETA === []) {
			return FALSE;
		}

		$cStructure = new \Collection();

		foreach($ccStructure as $cStructureType) {
			foreach($cStructureType as $eStructure) {
				$cStructure[$eStructure['id']] = $eStructure;
			}
		}

		foreach($cStructure as $eStructure) {

			if(
				in_array($eStructure['id'], LearningSetting::STRUCTURE_BETA) and
				$eStructure->acceptLearning()
			) {
				return TRUE;
			}

		}

		$communities = [];

		foreach(\structure\AffiliationLib::getValidByStructureProducers($cStructure) as $cAffiliation) {
			$communities = array_merge($communities, array_intersect($cAffiliation->getKeys(), LearningSetting::STRUCTURE_BETA));
		}

		foreach(\structure\StructureLib::getByIds(array_unique($communities)) as $eStructureCommunity) {

			if($eStructureCommunity->acceptLearning()) {
				return TRUE;
			}

		}

		return FALSE;

	}

}
?>
