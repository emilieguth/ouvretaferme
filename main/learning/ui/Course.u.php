<?php
namespace learning;

/**
 * Une formation, du côté du lecteur (sa carte, sa fiche, son programme) et du côté de son auteur
 * (la liste de ses formations, l'éditeur).
 *
 * L'auteur est l'équipe Ouvretaferme ou l'équipe d'un groupe : les mêmes méthodes servent les deux,
 * seul le gabarit qui les entoure change, et les adresses de retour suivent `urlList()`.
 */
class CourseUi {

	use \Notifiable;

	/**
	 * Les onglets de l'éditeur, dans leur ordre. Un onglet ajouté ici sans son contenu dans
	 * `getEditionTabs()` lève sur le `match`.
	 */
	const EDITION_TABS = ['dates', 'organisation', 'lessons', 'details', 'staff', 'diffusion'];

	/**
	 * Les listes d'où l'on arrive dans l'éditeur d'une formation de groupe et où sa flèche ramène
	 * (`urlList()`), autres que Toutes, qui l'est sans origine. L'origine voyage par l'adresse,
	 * d'un onglet de l'éditeur à l'autre et jusqu'aux inscrits d'une date.
	 */
	const ORIGINS = ['dates'];

	/**
	 * L'origine d'un panneau ouvert depuis « Avant de publier » (`publish()`), qui y ramène une fois
	 * la correction enregistrée (`getOriginClose()`).
	 */
	const ORIGIN_PUBLISH = 'publish';

	public function __construct() {
		\Asset::css('learning', 'learning.css');
		\Asset::js('learning', 'learning.js');
	}

	public static function url(Course $eCourse, array $query = []): string {
		return '/formation/'.$eCourse['id'].($query === [] ? '' : '?'.http_build_query($query));
	}

	public static function urlEdition(Course $eCourse): string {
		return self::url($eCourse).'/edition';
	}

	public static function urlUsage(Course $eCourse, array $arguments = []): string {
		return self::url($eCourse).'/bilan'.($arguments === [] ? '' : '?'.http_build_query($arguments));
	}

	public static function urlAttestation(Course $eCourse): string {
		return self::url($eCourse).'/attestation';
	}

	public static function urlStart(Course $eCourse): string {
		return self::url($eCourse).'/demarrer';
	}

	public static function urlDuplicate(Course $eCourse): string {
		return '/learning/course:duplicate?id='.$eCourse['id'];
	}

	/**
	 * La liste où ramène la flèche de l'éditeur. Une origine inconnue ramène à Toutes, comme un lien
	 * sans origine : le `match` borne les adresses à des listes du groupe, et une origine forgée ne
	 * mène pas hors de lui.
	 */
	public static function urlList(Course $eCourse, string $origin = ''): string {

		if($eCourse->isTeam()) {
			return '/learning/admin/course';
		}

		return match($origin) {
			'dates' => DateUpcomingUi::url($eCourse['community']),
			default => '/groupe/'.$eCourse['community']['id'].'/formations'
		};

	}

	/**
	 * Une durée non estimée ne se rend pas : ni tiret ni « 0 min », la cellule ou le morceau reste
	 * vide (décision du 11/12). Les lignes de texte qui composent plusieurs informations écartent le
	 * morceau.
	 */
	public static function getDuration(?int $minutes): string {

		if($minutes === NULL) {
			return '';
		}

		$hours = intdiv($minutes, 60);
		$rest = $minutes % 60;

		if($hours === 0) {
			return s("{value}&nbsp;min", $rest);
		}

		if($rest === 0) {
			return s("{value}&nbsp;h", $hours);
		}

		return s("{hours}&nbsp;h&nbsp;{minutes}", ['hours' => $hours, 'minutes' => sprintf('%02d', $rest)]);

	}

	/**
	 * Le visuel d'une formation : l'image déposée, recadrée au centre dans la boîte, ou à défaut
	 * l'aplat de sa thématique. Seules les marques de `getCardBadges()` s'y posent, en haut à gauche
	 * (retour du 03/10) : aucun autre texte ne se lit sur une image. La carte lit le grand
	 * format : sa bande s'étire sur la largeur de la page sous 991 px, bien au-delà des 480 px du petit.
	 */
	public static function getCover(Course $eCourse, string $class = '', string $badges = '', ?int $friend = NULL): string {

		$eCourse->expects(['vignette', 'theme']);

		// Sous des marques, l'icône et le nom de la thématique descendent (learning.css).
		$classCover = ($badges === '') ? $class : ltrim($class.' learning-cover-badges');

		if($eCourse['vignette'] === NULL) {
			return ThemeUi::getCover($eCourse['theme'], $classCover, $badges, $friend);
		}

		$format = match($class) {
			'learning-cover-xs', 'learning-cover-md' => 's',
			'', 'learning-cover-lg' => 'l'
		};

		return '<div class="learning-cover media-banner-view '.$classCover.'" style="background-image: url('.new \media\LearningCourseUi()->getUrlByElement($eCourse, $format).')">'.$badges.'</div>';

	}

	/**
	 * Ce qui se pose sur la couverture d'une carte ou d'une fiche (retour du 03/10, sur la
	 * carte « Stage sans leçon ») : le type, que seul un réseau distingue, puis l'auteur, la marque
	 * grise du socle, qui qualifie sans rivaliser avec le type. Les deux sont diluées comme toute
	 * marque (décidé le 2026-11-27) : sur l'aplat clair d'une section de même famille, ou sur l'aplat
	 * neutre d'une formation sans thématique, elles se lisent par leur encre. Rien sans type ni auteur.
	 *
	 * Sur une carte, un nom de réseau qui ne tient pas à côté du type se coupe. `$wrap` est pour la
	 * tête de la fiche, seul endroit où ce nom se lit en entier.
	 */
	public static function getCardBadges(Course $eCourse, bool $withAuthor = TRUE, bool $wrap = FALSE): string {

		$badges = '';

		if($eCourse->isNetwork()) {
			$badges .= self::getTypeMark($eCourse['type']);
		}

		if($withAuthor) {
			$badges .= '<span class="badge badge-neutral">'.self::getAuthor($eCourse).'</span>';
		}

		return ($badges === '') ? '' : '<div class="util-card-badges'.($wrap ? ' util-card-badges-wrap' : '').'">'.$badges.'</div>';

	}

	/**
	 * Le visuel d'une ligne des trois listes de formations (l'équipe, un groupe, un réseau), qui
	 * mène à la fiche telle qu'un stagiaire la lit (retour 15 du 01/10, forme A de la
	 * planche) : le bouton de lecture se pose en son centre, sur l'image comme sur l'aplat. « Voir
	 * la fiche » reste dans la roue.
	 */
	public static function getCoverPlay(Course $eCourse): string {

		$h = '<a href="'.self::url($eCourse).'" class="learning-cover-play">';
			$h .= self::getCover($eCourse, 'learning-cover-xs');
			$h .= '<span class="btn btn-xs btn-white">'.\Asset::icon('play-fill').'</span>';
		$h .= '</a>';

		return $h;

	}

	public static function getAuthor(Course $eCourse): string {

		if($eCourse->isTeam()) {
			return s("Ouvretaferme");
		}

		return encode($eCourse['community']['name']);

	}

	/**
	 * Une formation de groupe qui descend d'une formation de l'équipe le dit ; une formation de
	 * l'équipe, une formation née dans le groupe, ou une copie dont l'original a été supprimé, ne
	 * disent rien.
	 */
	public static function getOrigin(Course $eCourse): ?string {

		$eCourse->expects(['copiedFrom']);

		if($eCourse->isTeam() or $eCourse['copiedFrom']->empty()) {
			return NULL;
		}

		return s("D'après une formation de Ouvretaferme");

	}

	public static function getStatus(Course $eCourse): string {

		$statusClass = match($eCourse['status']) {
			Course::PUBLISHED => 'badge-success',
			Course::DRAFT => 'badge-draft',
		};

		return '<span class="badge '.$statusClass.'">'.self::p('status')->values[$eCourse['status']].'</span>';

	}

	/**
	 * Les comptes d'une carte : ce que la formation fait lire. Les dates à venir ne s'y comptent pas,
	 * le pied de la carte dit déjà la prochaine (retour du 03/10, sur « 1 date à venir »).
	 * Aucun compte ne se dit à zéro : une formation sans rien encore à suivre le dit par ce qui la
	 * fait vivre, ses dates si elle en porte, ses leçons sinon. Une formation à des dates qui en a une
	 * à venir et pas encore de leçon n'a rien à compter, son pied parle pour elle.
	 * `dates` est posée par `DateLib::fillUpcoming()`, planifiées seulement.
	 */
	public static function getCounts(Course $eCourse): ?string {

		$volume = self::getVolume($eCourse);

		if($volume !== NULL) {
			return $volume;
		}

		if($eCourse->isDated()) {
			return ($eCourse['dates'] === 0) ? s("Aucune date à venir") : NULL;
		}

		return s("Aucune leçon");

	}

	/**
	 * Ce que la formation fait lire : ses leçons, écrites ou non, et leur durée quand elle est
	 * estimée. Rien sans leçon. À des dates, les leçons sont les points abordés le jour même
	 * (`getProgram()`), et la séance est déjà le nom d'un créneau d'une date (`DateSequence`) : le
	 * compte dit donc des points au programme.
	 */
	public static function getVolume(Course $eCourse): ?string {

		$eCourse->expects(['type', 'lessons', 'minutes']);

		if($eCourse['lessons'] === 0) {
			return NULL;
		}

		$volume = match($eCourse['type']) {
			Course::ONLINE => p("{value} leçon", "{value} leçons", $eCourse['lessons']),
			Course::REMOTE, Course::ONSITE, Course::MIXED => p("{value} point au programme", "{value} points au programme", $eCourse['lessons'])
		};

		if($eCourse['minutes'] !== NULL) {
			$volume .= ' · '.self::getDuration($eCourse['minutes']);
		}

		return $volume;

	}

	/**
	 * Les icônes, la teinte et la définition d'un type : le seul endroit où elles s'écrivent, que la
	 * marque, le menu de création, le filtre et l'état vide reprennent. La définition est une phrase
	 * (retour du 03/10, point 3, « une phrase simple est claire plutôt qu'une suite de
	 * mot ») ; celle de la visio dit « à distance » et non « en ligne », qui est le nom d'un autre type. Une formation mixte, dont les
	 * séances se tiennent en présentiel et en visio (lot date-mixte), porte les icônes des deux.
	 *
	 * @return array{0: string[], 1: string, 2: string}
	 */
	public static function getType(string $type): array {

		return match($type) {
			Course::ONSITE => [['geo-alt-fill'], 'badge-greenhouse', s("Elle se tient à des dates, dans une salle.")],
			Course::REMOTE => [['camera-video-fill'], 'badge-harvest', s("Elle se tient à des dates, à distance, par un lien de visio.")],
			Course::MIXED => [['geo-alt-fill', 'camera-video-fill'], 'badge-info', s("Elle se tient à des dates, dans une salle et par un lien de visio.")],
			Course::ONLINE => [['globe-europe-africa-fill'], 'badge-selling', s("Elle se lit à son rythme, leçon par leçon, sans date.")],
		};

	}

	public static function getTypeIcons(string $type): string {

		return implode('', array_map(fn(string $icon) => \Asset::icon($icon), self::getType($type)[0]));

	}

	/**
	 * La marque du type, suivie de son espace comme celle du niveau : entière pour le stagiaire,
	 * réduite à son pictogramme sur les pages de gestion (`$picto`). Seul un réseau tient des
	 * formations en présentiel ou en visio : ailleurs, toutes sont en ligne et la marque ne
	 * distinguerait rien.
	 */
	public static function getTypeBadge(Course $eCourse, bool $picto = FALSE): string {

		$eCourse->expects(['community', 'type']);

		if($eCourse->isNetwork() === FALSE) {
			return '';
		}

		return ($picto ? self::getTypePicto($eCourse['type']) : self::getTypeMark($eCourse['type'])).' ';

	}

	public static function getTypeMark(string $type): string {

		return '<span class="badge '.self::getType($type)[1].'">'.self::getTypeIcons($type).' '.self::p('type')->values[$type].'</span>';

	}

	/**
	 * Le type d'une formation sur les pages de gestion d'un réseau : l'icône et la teinte, sans le
	 * nom, pour alléger la ligne (décidé le 2026-10-26, étendu à toutes les pages de gestion le
	 * 2026-10-27). Le stagiaire et le visiteur lisent toujours la marque entière
	 * (`getTypeMark()`).
	 */
	public static function getTypePicto(string $type): string {
		return '<span class="badge '.self::getType($type)[1].'">'.self::getTypeIcons($type).'</span>';
	}

	/**
	 * Le niveau, en texte : la marque du type est la seule couleur de la ligne qui situe une
	 * formation, et une pastille grise la concurrençait. Absent tant que la formation n'est pas
	 * classée. Ses mots ne se séparent pas en fin de ligne : « Porteur de / projet » se lirait
	 * comme deux données.
	 */
	public static function getLevel(Course $eCourse): ?string {

		if($eCourse['level']->empty()) {
			return NULL;
		}

		return \util\TextUi::nonBreaking(encode($eCourse['level']['name']));

	}

	/**
	 * La sous-thématique, qui suit le niveau dans la ligne d'annotation de la carte et de la fiche
	 * (planche T1, A1). Absente tant que la formation n'en porte pas. Lue seule, sans sa thématique :
	 * au catalogue, la thématique est déjà le titre de la rangée.
	 */
	public static function getSubtheme(Course $eCourse): ?string {

		if($eCourse['subtheme']->empty()) {
			return NULL;
		}

		return encode($eCourse['subtheme']['name']);

	}

	/**
	 * La ligne d'une carte sous la ligne forte, au catalogue et dans « Mes formations » : le niveau
	 * et, sur une formation à des dates, les comptes, en annotation. Le type est passé sur la
	 * couverture (`getCardBadges()`). Ceux d'une formation en ligne passent dans la ligne forte
	 * (`getCardWhen()`), qui la mesure. Chaque élément garde ses mots ensemble, la ligne ne se coupe
	 * qu'entre deux éléments : « 15 min » seul à la ligne se lisait sans la leçon qu'il mesure
	 * (retour du 03/10, point 2).
	 */
	protected static function getCardContext(Course $eCourse): string {

		$parts = [self::getLevel($eCourse), self::getSubtheme($eCourse)];

		if($eCourse->isDated()) {
			$parts[] = self::getCounts($eCourse);
		}

		$parts = array_filter($parts, fn(?string $part) => $part !== NULL);

		if($parts === []) {
			return '';
		}

		return '<p class="util-annotation">'.implode(' · ', array_map(\util\TextUi::nonBreaking(...), $parts)).'</p>';

	}

	/**
	 * La ligne forte sous le titre de la carte (planche carte-hierarchie du 02/10, piste B) : le jour
	 * de la prochaine date d'une formation à des dates, que la pastille de tête annonce, ou ce que
	 * mesure une formation en ligne, ses leçons et leur durée. Une formation à des dates sans date à
	 * venir n'a rien à y dire, sa ligne de type le porte.
	 */
	protected static function getCardWhen(Course $eCourse): string {

		if($eCourse->isDated()) {
			return DateUi::getCardWhen($eCourse);
		}

		return '<p class="learning-card-when">'.\util\TextUi::nonBreaking(self::getCounts($eCourse)).'</p>';

	}

	/**
	 * Au visiteur, la condition pour lire la formation, en annotation : un renseignement, pas un
	 * geste (retour du 03/10, point 2, sur une condition en pastille bordée qui se lisait
	 * comme un bouton). Elle ne se coupe pas. Rien quand la ligne d'accès de la carte dit quelque
	 * chose (`getCardAccess()`) : elle n'a pas à rappeler sa condition. Une formation de réseau s'ouvre
	 * par l'inscription, et non par un compte : elle n'en a pas.
	 */
	protected static function getCardCondition(Course $eCourse, bool $isLogged, string $access): string {

		if($isLogged or $access !== '' or $eCourse->isNetwork()) {
			return '';
		}

		return '<p class="util-annotation">'.self::getAccess($eCourse).'</p>';

	}

	/**
	 * La carte d'une formation, au catalogue et dans « Mes formations » (planche carte-hierarchie du
	 * 02/10 : piste B, bandes C). La prochaine date se lit en tête, par sa pastille à côté du titre et
	 * son jour dessous, et non plus dans une bande de pied. Le pied ne dit plus que la situation du
	 * lecteur, en une seule bande : la fenêtre de sa promotion tant qu'elle n'est pas ouverte, sinon
	 * sa progression et l'échéance à sa suite. Le visiteur y lit à la place la condition pour la lire.
	 * Le type et l'auteur se posent sur la couverture, en haut à gauche (`getCardBadges()`).
	 *
	 * Une formation que la promotion du stagiaire lui ouvre porte sa fenêtre de lecture (`$eShare`).
	 * Tant qu'elle n'est pas ouverte, la carte n'est pas un lien et ne dit pas de progression : la
	 * fiche lui serait refusée.
	 *
	 * Sans vignette, l'aplat de la thématique porte son ami (`ThemeUi::getFriend()`), et `$position`,
	 * le rang de la carte dans sa rangée, l'alterne avec le second.
	 *
	 * La page publique d'un réseau vit sur un autre domaine que la fiche : elle passe l'adresse
	 * entière du site (`$host`), et `$blank` quand elle est intégrée au site du réseau, d'où la fiche
	 * ne doit pas s'ouvrir dans l'iframe. Sur les pages du réseau, son bandeau le nomme déjà, et la
	 * carte ne porte pas sa marque (`$withAuthor`).
	 *
	 * Une formation que le réseau propose au membre qui n'y est pas inscrit (`$proposed`) porte à la
	 * place de la progression la bande « S'inscrire », ou « Demande envoyée » quand sa demande en
	 * ligne attend (`eEnrollmentRequest`, posée par la page).
	 * Elle mène à la fiche d'une formation en ligne, le panneau d'inscription ouvert (`?enroll=1`)
	 * tant qu'aucune demande n'attend, et à la page publique du réseau pour une formation datée
	 * (`eCommunity`, posé par la page), d'où l'on s'inscrit à une date : sa fiche ne se lit qu'une
	 * fois confirmé.
	 *
	 * Une carte sans lien (`$linked`) est celle d'une formation à laquelle on reste inscrit mais dont
	 * la fiche ne s'ouvre plus, repassée en brouillon : elle le dit à la place de la progression.
	 *
	 * La place du compte à une date d'une formation datée (`$eDateEnrollment`, posée par
	 * `ShareLib::fillProposed()`) se dit par son état et le jour de sa date, à la place de « Demande
	 * envoyée », et à la place de la progression d'une formation sans leçon, qui ne dirait rien.
	 */
	public function getCard(Course $eCourse, bool $isLogged, bool $withGoals, string $annotation = '', Share $eShare = new Share(), int $position = 0, string $host = '', bool $blank = FALSE, bool $withAuthor = TRUE, bool $proposed = FALSE, bool $linked = TRUE, DateEnrollment $eDateEnrollment = new DateEnrollment()): string {

		$isAnnounced = (
			$eShare->notEmpty() and
			$eShare->isOpen() === FALSE
		);

		$access = self::getCardAccess($eCourse);

		$class = 'util-deck util-deck-top learning-card'.($eCourse->isDone() ? ' util-deck-accent-success' : '');

		$isLinked = ($isAnnounced === FALSE and $linked);

		if($isLinked === FALSE) {
			$h = '<div class="'.$class.'">';
		} else {

			$url = $proposed ? self::urlProposed($eCourse, $host) : $host.self::url($eCourse);

			$h = '<a href="'.$url.'" class="'.$class.'"'.($blank ? ' target="_blank"' : '').'>';

		}

			$h .= self::getCover($eCourse, badges: self::getCardBadges($eCourse, $withAuthor), friend: $position);

			$calendar = (
				$eCourse->isDated() and
				$eCourse['dateNext'] !== NULL
			) ? \util\DateUi::calendar($eCourse['dateNext']) : '';

			$more = self::getCardWhen($eCourse);
			$more .= ReviewUi::getCardRating($eCourse);
			$more .= self::getCardContext($eCourse);
			$more .= self::getCardCondition($eCourse, $isLogged, $access);

			if($withGoals and $eCourse['goals']) {

				$more .= '<ul class="learning-card-goals">';
					foreach($eCourse['goals'] as $goal) {
						$more .= '<li>'.encode($goal).'</li>';
					}
				$more .= '</ul>';

			}

			if($annotation !== '') {
				$more .= '<p class="util-annotation">'.$annotation.'</p>';
			}

			$more .= $access;

			// La condition suit le prix, comme sur la fiche, et se lit de tous les membres : la carte ne
			// juge pas les structures du lecteur (décision du 10/12, question 3 de la maquette G202).
			if($proposed) {

				$condition = self::getEnrollCondition($eCourse);

				if($condition !== NULL) {
					$more .= '<p class="util-annotation">'.$condition.'</p>';
				}

			}

			$h .= \main\DesignUi::getDeckHeadVisual($calendar, encode($eCourse['name']), more: $more);

			if($isAnnounced) {
				$h .= ShareUi::getOpensBand($eShare);
			} else if($linked === FALSE) {
				$h .= '<div class="util-deck-band util-deck-band-state">'.s("Retirée pour le moment").'</div>';
			} else if($proposed) {
				$h .= self::getProposedBand($eCourse, $eDateEnrollment);
			} else if(
				$eDateEnrollment->notEmpty() and
				$eCourse['lessons'] === 0
			) {
				$h .= self::getPlaceBand($eDateEnrollment);
			} else if($isLogged) {

				$due = ShareUi::getCardDue($eCourse, $eShare);

				$h .= new ProgressUi()->getBand($eCourse, $due, duePast: ($due !== NULL and $eShare->acceptProgress() === FALSE));

			}

		$h .= $isLinked ? '</a>' : '</div>';

		return $h;

	}

	/**
	 * Une formation à condition dit « Voir la formation » et non « S'inscrire » : le membre ne sait
	 * qu'à la page de la date, ou au formulaire, si ses structures la remplissent.
	 */
	protected static function getProposedBand(Course $eCourse, DateEnrollment $eDateEnrollment): string {

		$eCourse->expects(['eEnrollmentRequest']);

		if($eCourse['eEnrollmentRequest']->notEmpty()) {
			return '<div class="util-deck-band"><span>'.s("Demande envoyée").'</span></div>';
		}

		if($eDateEnrollment->notEmpty()) {
			return self::getPlaceBand($eDateEnrollment);
		}

		if($eCourse->isEnrollmentPauseShown()) {
			return '<div class="util-deck-band util-deck-band-state">'.s("Fermé pour le moment").'</div>';
		}

		$label = (self::getEnrollCondition($eCourse) === NULL) ? s("S'inscrire") : s("Voir la formation");

		return '<div class="util-deck-band"><span>'.$label.'</span>'.\Asset::icon('arrow-right').'</div>';

	}

	/**
	 * La place à une date, avec les mots et les teintes de « Mes inscriptions »
	 * (`DateEnrollmentUi::getMineTexts()`) et le jour de sa date, qui dit quelle séance quand la
	 * formation en a plusieurs.
	 */
	protected static function getPlaceBand(DateEnrollment $eDateEnrollment): string {

		[$label, $class] = DateEnrollmentUi::getMineTexts($eDateEnrollment['status']);

		return '<div class="util-deck-band"><span><span class="badge '.$class.' badge-dot">'.$label.'</span> '.s("le {value}", \util\DateUi::textual($eDateEnrollment['date']['startAt'], \util\DateUi::DAY_MONTH)).'</span></div>';

	}

	/**
	 * Où mène une formation de réseau proposée au membre qui n'y est pas inscrit : à la fiche d'une
	 * formation en ligne, le panneau d'inscription ouvert (`?enroll=1`) tant qu'aucune demande
	 * n'attend, et à la page publique du réseau pour une formation datée (`eCommunity`, posé par
	 * `ShareLib::fillProposed()`), d'où l'on s'inscrit à une date : sa fiche ne se lit qu'une fois la
	 * place confirmée (`Course::assertTraineeRead()`).
	 */
	public static function urlProposed(Course $eCourse, string $host = ''): string {

		if($eCourse->isDated()) {
			return DatePublicUi::urlList($eCourse['eCommunity']);
		}

		if($eCourse['eEnrollmentRequest']->notEmpty()) {
			return $host.self::url($eCourse);
		}

		return $host.self::url($eCourse, ['enroll' => 1]);

	}

	/**
	 * Ce qu'il faut à une structure pour s'inscrire à une formation de réseau, en une phrase courte
	 * pour une carte ou un rang de l'accueil, `NULL` sans condition. La réservation aux abonnés seule
	 * reprend la phrase de la fiche (`getReservedText()`) ; une ou deux conditions se disent
	 * (`getChecksConditions()`) ; à partir de trois, la phrase serait un pavé, et la page de la date
	 * ou le formulaire d'inscription les détaillent.
	 */
	public static function getEnrollCondition(Course $eCourse): ?string {

		if($eCourse->hasChecks() === FALSE) {
			return NULL;
		}

		$checks = $eCourse['checks'];

		$conditions = count(array_filter(array_keys(self::getChecksValues()), fn(int $check) => $checks->value($check)));
		$subscription = ($checks->value(Course::HAS_SUBSCRIPTION) or $checks->value(Course::HAS_SUBSCRIPTION_MANAGEMENT));

		if($subscription and $conditions === 0) {
			return self::getReservedText($eCourse);
		}

		if($conditions + ($subscription ? 1 : 0) >= 3) {
			return s("Inscription sous conditions");
		}

		return s("Il faut {value}.", self::getChecksConditions($checks));

	}

	/**
	 * Ce que la carte et la fiche disent du prix : celui de la formation en ligne, ou pour une
	 * formation datée la première de ses dates à venir (`cDateUpcoming`, `DateLib::fillUpcoming()`)
	 * quand toutes disent la même chose sous `$say` (`DateUi::getUniform()`), aucune sinon. Une date
	 * reprend les valeurs de sa formation qu'elle n'a pas. Seule une formation de réseau a une
	 * tarification.
	 */
	protected static function getAccessSource(Course $eCourse, \Closure $say): Course|Date {

		if($eCourse->isNetwork() === FALSE) {
			return new Date();
		}

		if($eCourse->isDated()) {

			$eCourse->expects(['cDateUpcoming']);

			return DateUi::getUniform($eCourse['cDateUpcoming'], $say);

		}

		return $eCourse;

	}

	/**
	 * La ligne d'accès de la carte (banc carte-acces du 03/10, variante D). Rien quand les dates à
	 * venir d'une formation datée ne disent pas toutes la même ligne, financeurs et paiement compris.
	 *
	 * Sans aucune date à venir, la carte dit le prix que la formation porte, celui que sa prochaine
	 * date reprendra, et rien si elle n'en porte pas (décidé le 2026-12-10). Le paiement n'y est pas :
	 * une formation datée le règle sur chaque date.
	 */
	public static function getCardAccess(Course $eCourse): string {

		if($eCourse->isDated()) {

			$eCourse->expects(['cDateUpcoming']);

			if($eCourse['cDateUpcoming']->empty()) {
				return ($eCourse->isPaid() === NULL) ? '' : self::getCardFigures($eCourse, '');
			}

		}

		$say = fn(Course|Date $e) => self::getCardFigures($e, self::getPaymentFigure($eCourse, $e));

		$e = self::getAccessSource($eCourse, $say);

		return $e->empty() ? '' : $say($e);

	}

	/**
	 * Les chiffres de la pile d'une date sur la carte, chaque montant sous l'intitulé de son public,
	 * le paiement (`$payment`) en dernier chiffre, puis les financeurs en annotation, pour que la
	 * carte ne prenne pas un rang de plus. Un montant seul n'a pas d'autre public, il s'intitule
	 * « Prix ». Rien quand rien n'est saisi : un montant vide ne s'affiche pas, jamais en « Gratuit ».
	 */
	protected static function getCardFigures(Course|Date $e, string $payment): string {

		$figures = '';

		$free = $e->isFree();

		if($free) {
			$figures .= \main\DesignUi::getDeckFigure(s("Prix"), self::getFreeLabel($e));
		} else if($e->getPriceFunded() !== NULL) {
			$figures .= \main\DesignUi::getDeckFigure(s("Public financé"), self::getAmount($e->getPriceFunded()));
		}

		if(
			$free === FALSE and
			$e->getPrice() !== NULL
		) {
			$figures .= \main\DesignUi::getDeckFigure(($e->getPriceFunded() === NULL) ? s("Prix") : s("Autre public"), self::getAmount($e->getPrice()));
		}

		$figures .= $payment;

		$h = ($figures === '') ? '' : '<div class="util-deck-figures">'.$figures.'</div>';

		if($e->getFunding() !== NULL) {
			$h .= '<p class="util-annotation">'.s("Finançable par {value}", implode(', ', self::getFundingLabels($e->getFunding()))).'</p>';
		}

		return $h;

	}

	/**
	 * La ligne d'accès dans la tête de la fiche : la pile d'une date telle quelle
	 * (`getPriceFigures()`), financeurs compris, et le paiement en dernier chiffre. Une formation
	 * datée ne dit un prix que si toutes ses dates à venir disent ces mêmes chiffres, comme sur la
	 * carte (décidé le 2026-11-20) : sinon chaque carte de date dit le sien.
	 *
	 * Inscriptions en pause, le dernier chiffre le dit à la place du paiement, sur toute formation qui
	 * s'y prête, tarifée ou non : la fiche n'a plus de geste pour s'inscrire, ni sur ses dates. Comme
	 * sur une date, la pause ne se dit pas à qui a déjà sa ligne (`hasEnrollmentLine`, posé par la
	 * page). Les dates ne se comparent alors que sur les chiffres du prix, les seuls que la tête montre.
	 *
	 * Une formation soumise à abonnement le dit sous les chiffres, à tout lecteur : un prix ne dit pas
	 * à qui il s'adresse. Elle le dit aussi sans chiffres, quand une formation
	 * datée n'a aucune date à venir pour porter un prix, ou que ses dates en disent plusieurs : la
	 * réservation est celle de la formation.
	 */
	public static function getFicheAccess(Course $eCourse): string {

		$eCourse->expects(['hasEnrollmentLine']);

		$paused = (
			$eCourse->isEnrollmentPauseShown() and
			$eCourse['hasEnrollmentLine'] === FALSE
		);

		$say = $paused
			? self::getPriceFigures(...)
			: fn(Course|Date $e) => self::getPriceFigures($e).self::getPaymentFigure($eCourse, $e);

		$e = self::getAccessSource($eCourse, $say);

		$figures = ($e->empty() ? '' : $say($e)).($paused ? self::getPausedFigure() : '');

		$h = ($figures === '') ? '' : '<div class="util-deck-figures">'.$figures.'</div>';

		if($eCourse->hasSubscriptionCheck()) {
			$h .= '<p class="util-annotation">'.self::getReservedText($eCourse).'</p>';
		}

		return $h;

	}

	/**
	 * L'inscription soumise à abonnement (`Course::getSubscriptionCheck()`) en phrase, là où la
	 * formation se présente : sa fiche, les cartes de ses dates, la page publique du réseau et la page
	 * d'une date. L'équipe la lit sur les mêmes pages que tout lecteur.
	 */
	public static function getReservedText(Course $eCourse): string {

		return match($eCourse->getSubscriptionCheck()) {
			Course::HAS_SUBSCRIPTION_MANAGEMENT => s("Réservée aux structures qui ont un abonnement."),
			Course::HAS_SUBSCRIPTION => s("Réservée aux structures qui ont un abonnement Pilotage.")
		};

	}

	/**
	 * La même réservation en libellé court, pour l'équipe du réseau : la fiche de la formation et ses
	 * prochaines dates.
	 */
	public static function getReservedLabel(Course $eCourse): string {

		return match($eCourse->getSubscriptionCheck()) {
			Course::HAS_SUBSCRIPTION_MANAGEMENT => s("Abonnés seulement"),
			Course::HAS_SUBSCRIPTION => s("Abonnés Pilotage seulement")
		};

	}

	/**
	 * Le prix d'une formation que personne ne paie : une formation soumise à abonnement n'est pas
	 * gratuite pour qui n'en a pas, l'abonnement la comprend (`isSubscriptionIncluded()`).
	 */
	public static function getFreeLabel(Course|Date $e): string {
		return $e->isSubscriptionIncluded() ? s("Inclus dans l'abonnement") : s("Gratuit");
	}

	/**
	 * La pause des inscriptions en chiffre, dans la tête de la fiche et sur une date
	 * (`DateUi::getPublicFigures()`).
	 */
	public static function getPausedFigure(): string {
		return \main\DesignUi::getDeckFigure(s("Inscription"), s("Fermé pour le moment"));
	}

	/**
	 * La clôture des inscriptions d'une date en chiffre, à la place de la pause
	 * (`DateUi::getPublicFigures()`).
	 */
	public static function getEndedFigure(): string {
		return \main\DesignUi::getDeckFigure(s("Inscriptions"), s("Closes"));
	}

	/**
	 * Le délai de clôture des inscriptions en mots, dans la liste qui le règle et dans l'onglet
	 * Organisation qui le dit.
	 */
	public static function getEnrollmentEndDaysLabel(int $days): string {

		return match($days) {
			0 => s("Le jour de la formation"),
			1 => s("La veille"),
			default => s("{value} jours avant", $days)
		};

	}

	/**
	 * L'instant où la prochaine date ferme ses inscriptions sous un délai
	 * (`Date::getEnrollmentLastInstant()`), au passé quand ce délai la ferme déjà
	 * (`Date::isEnrollmentEnded()`). Une date à venir n'est pas finie, donc l'instant d'une date qui
	 * ferme à sa fin n'est jamais dépassé. L'instant est en gras : c'est la valeur que l'aide du champ
	 * donne avant sa règle.
	 */
	public static function getEnrollmentEndInstant(Date $eDate, int $days): string {

		$instant = $eDate->getEnrollmentLastInstant($days);
		$lastDay = substr($instant, 0, 10);

		$values = [
			'date' => mb_strtolower(DateUi::getDayName($eDate['startAt'])).' '.\util\DateUi::textual($eDate['startAt'], \util\DateUi::DAY_MONTH),
			'instant' => '<b>'.s("{day} à {time}", [
				'day' => mb_strtolower(DateUi::getDayName($lastDay)).' '.\util\DateUi::textual($lastDay, \util\DateUi::DATE),
				'time' => \util\DateUi::textual($instant, \util\DateUi::TIME_HOUR_MINUTE)
			]).'</b>'
		];

		if($eDate->isEnrollmentEnded($days)) {
			return s("Pour la date du {date}, les inscriptions ont fermé le {instant}.", $values);
		} else {
			return s("Pour la date du {date}, les inscriptions ferment le {instant}.", $values);
		}

	}

	/**
	 * Les montants et les financeurs en chiffres, sous leurs intitulés : la pile d'une date
	 * (`DateUi::getPublicFigures()`) et la tête de la fiche.
	 */
	public static function getPriceFigures(Course|Date $e): string {

		$h = '';

		foreach(self::getPriceRows($e) as $label => $value) {
			$h .= \main\DesignUi::getDeckFigure($label, $value);
		}

		return $h;

	}

	/**
	 * Comment le stagiaire paie, en chiffre, sur la carte, dans la tête de la fiche et sur chaque date
	 * de la fiche (`DateUi::getPublicFigures()`) : en ligne, en direct avec l'organisme, ou sur le site
	 * de l'organisme quand l'inscription s'y fait. Rien hors catalogue public, ni quand chaque montant
	 * affiché est gratuit : « Gratuit » suivi d'un mode de paiement se contredirait. Le paiement en
	 * ligne n'encaisse que « Autre public » (`learning.yml`), le public financé réglant toujours avec
	 * l'organisme : avec deux montants, le chiffre le dit.
	 */
	public static function getPaymentFigure(Course $eCourse, Course|Date $e): string {

		if($e['offer'] === $e::NONE) {
			return '';
		}

		$amounts = array_filter([$e->getPriceFunded(), $e->getPrice()], fn(?float $amount) => $amount !== NULL);

		if(
			$amounts !== [] and
			array_filter($amounts, fn(float $amount) => $amount !== 0.0) === []
		) {
			return '';
		}

		if($eCourse->isExternal()) {
			return \main\DesignUi::getDeckFigure(s("Inscription"), s("Sur le site de l'organisme"));
		}

		if(self::isPaidOnline($eCourse, $e)) {

			return ($e->getPriceFunded() === NULL)
				? \main\DesignUi::getDeckFigure(s("Paiement"), s("En ligne"))
				: \main\DesignUi::getDeckFigure(s("Paiement en ligne"), s("Autre public"));

		}

		return \main\DesignUi::getDeckFigure(s("Paiement"), s("Avec l'organisme"));

	}

	/**
	 * Le stagiaire paie en ligne la formation en ligne ou la date dont c'est le paiement, tant
	 * que l'inscription se fait sur Ouvretaferme. La formation et la date partagent les valeurs de
	 * leur `offer`, comme `getOfferValues()` les lit pour l'une et l'autre.
	 */
	public static function isPaidOnline(Course $eCourse, Course|Date $eCourseOrDate): bool {

		return (
			$eCourse->isExternal() === FALSE and
			$eCourseOrDate['offer'] === Course::TRAINEE
		);

	}

	/**
	 * « 42,00 € pour le public financé · 210,00 € pour les autres publics », dans les e-mails. Un
	 * montant seul garde son libellé, et 0 s'écrit « Gratuit », ou « Inclus dans l'abonnement » sur
	 * une formation soumise à abonnement (`getFreeLabel()`).
	 */
	public static function getPriceAmounts(Course|Date $e): string {

		if($e->isFree()) {
			return self::getFreeLabel($e);
		}

		$amounts = [];

		if($e->getPriceFunded() !== NULL) {
			$amounts[] = s("{value} pour le public financé", self::getAmount($e->getPriceFunded()));
		}

		if($e->getPrice() !== NULL) {
			$amounts[] = s("{value} pour les autres publics", self::getAmount($e->getPrice()));
		}

		return implode(' · ', $amounts);

	}

	/**
	 * Les lignes du prix, sous leur libellé, sur une pile de date comme dans le détail d'une
	 * formation en ligne. Seules les valeurs saisies s'affichent, et le prix d'une formation que
	 * personne ne paie seul (`getFreeLabel()`).
	 *
	 * @return array<string, string>
	 */
	public static function getPriceRows(Course|Date $e): array {

		if($e->isFree()) {
			return [s("Prix") => self::getFreeLabel($e)];
		}

		$rows = [];

		if($e->getPriceFunded() !== NULL) {
			$rows[s("Public financé")] = self::getAmount($e->getPriceFunded());
		}

		if($e->getPrice() !== NULL) {
			$rows[s("Autre public")] = self::getAmount($e->getPrice());
		}

		if($e->getFunding() !== NULL) {
			$rows[s("Finançable par")] = implode(', ', self::getFundingLabels($e->getFunding()));
		}

		return $rows;

	}

	public static function getAmount(float $value): string {
		return ($value === 0.0) ? s("Gratuit") : \util\TextUi::money($value);
	}

	/**
	 * Le prix choisi par une inscription (`DateEnrollment::getPriceChosen()`), à 0 sous le libellé
	 * d'une date que personne ne paie (`getFreeLabel()`).
	 */
	public static function getChosenAmount(Date $eDate, float $value): string {
		return ($value === 0.0) ? self::getFreeLabel($eDate) : \util\TextUi::money($value);
	}

	/**
	 * Les six financeurs, dans l'ordre du schéma. Une date porte les mêmes valeurs que sa formation.
	 */
	public static function getFundingValues(): array {

		return [
			Course::VIVEA => s("VIVEA"),
			Course::OCAPIAT => s("OCAPIAT"),
			Course::FRANCE_TRAVAIL => s("France Travail"),
			Course::CPF => s("CPF"),
			Course::REGION => s("Région"),
			Course::OTHER => s("Autre fonds"),
		];

	}

	/** @return string[] les libellés des financeurs cochés, dans l'ordre du schéma */
	public static function getFundingLabels(\Set $funding): array {

		$labels = [];

		foreach(self::getFundingValues() as $bit => $label) {

			if($funding->value($bit)) {
				$labels[] = $label;
			}

		}

		return $labels;

	}

	/**
	 * Ce que « Qui peut s'inscrire » vérifie sur la structure qui s'inscrit, les critères de
	 * comptabilité dans l'ordre du schéma. L'inscription soumise à abonnement, autre critère de
	 * `checks`, se règle et se lit dans « Prix et financement » (`Course::reserved`).
	 */
	public static function getChecksValues(): array {

		return [
			Course::HAS_ACCOUNTING => s("Comptabilité activée"),
			Course::ACCOUNTANT => s("Rôle administrateur ou Comptable de la personne qui s'inscrit"),
			Course::HAS_FINANCIAL_YEAR => s("Un exercice ouvert"),
			Course::NO_OPERATION => s("Aucune écriture sur l'exercice"),
			Course::HAS_CASHFLOW => s("Des opérations bancaires importées"),
			Course::HAS_OPERATION => s("Des écritures enregistrées"),
			Course::HAS_SALE => s("Des ventes enregistrées dans Ouvretaferme"),
			Course::HAS_REGISTER => s("Un cahier de caisse ouvert"),
			Course::HAS_VAT => s("Redevable de la TVA"),
			Course::FULL_ACCOUNTING => s("Comptabilité complète"),
			Course::CLOSING_DUE => s("Fin d'exercice passée ou dans les deux mois"),
		];

	}

	/** @return string[] les libellés des critères cochés, dans l'ordre de `getChecksValues()` */
	public static function getChecksLabels(\Set $checks): array {

		$labels = [];

		foreach(self::getChecksValues() as $bit => $label) {

			if($checks->value($bit)) {
				$labels[] = $label;
			}

		}

		return $labels;

	}

	/**
	 * Ce que lit la personne dont aucune structure ne remplit les critères de la formation : tous
	 * ses critères, pas seulement ceux qui manquent, une seule phrase valant pour toutes ses
	 * structures (décidé le 2026-11-01).
	 */
	public static function getChecksRefusal(Course $eCourse): string {
		return s("Vous ne pouvez pas vous inscrire car vous ne remplissez pas les critères d'éligibilité à cette formation. Pour pouvoir y participer, il faut avoir rempli ces critères : {value}.", self::getChecksConditions($eCourse['checks']));
	}

	/**
	 * Le refus quand une partie seulement de ses structures ne remplit pas les critères, les autres
	 * restant proposées sous « Au nom de ».
	 */
	public static function getChecksRefusalPartial(Course $eCourse): string {
		return s("Certaines de vos structures ne s'affichent pas car elles ne remplissent pas tous les critères d'éligibilité à cette formation : {value}.", self::getChecksConditions($eCourse['checks']));
	}

	/**
	 * Les critères, l'abonnement en tête puis dans l'ordre de `getChecksValues()`, joints par des
	 * virgules puis « et ». Les deux bits de l'abonnement posés ensemble valent Pilotage, le plus
	 * strict, comme dans `Course::getSubscriptionCheck()`.
	 */
	public static function getChecksConditions(\Set $checks): string {

		$conditions = [];

		if($checks->value(Course::HAS_SUBSCRIPTION)) {
			$conditions[] = self::getCheckCondition(Course::HAS_SUBSCRIPTION);
		} else if($checks->value(Course::HAS_SUBSCRIPTION_MANAGEMENT)) {
			$conditions[] = self::getCheckCondition(Course::HAS_SUBSCRIPTION_MANAGEMENT);
		}

		foreach(array_keys(self::getChecksValues()) as $check) {

			if($checks->value($check)) {
				$conditions[] = self::getCheckCondition($check);
			}

		}

		$last = array_pop($conditions);

		if($conditions === []) {
			return $last;
		}

		return s("{list} et {last}", ['list' => implode(', ', $conditions), 'last' => $last]);

	}

	private static function getCheckCondition(int $check): string {

		return match($check) {
			Course::HAS_SUBSCRIPTION_MANAGEMENT => s("avoir un abonnement"),
			Course::HAS_SUBSCRIPTION => s("avoir un abonnement Pilotage"),
			Course::HAS_ACCOUNTING => s("avoir activé la comptabilité"),
			Course::ACCOUNTANT => s("être administrateur ou comptable de la structure"),
			Course::HAS_FINANCIAL_YEAR => s("avoir un exercice comptable ouvert"),
			Course::NO_OPERATION => s("n'avoir encore aucune écriture sur l'exercice"),
			Course::HAS_CASHFLOW => s("avoir importé des opérations bancaires"),
			Course::HAS_OPERATION => s("avoir enregistré des écritures"),
			Course::HAS_SALE => s("enregistrer ses ventes dans Ouvretaferme"),
			Course::HAS_REGISTER => s("avoir ouvert un cahier de caisse"),
			Course::HAS_VAT => s("être redevable de la TVA"),
			Course::FULL_ACCOUNTING => s("tenir une comptabilité complète"),
			Course::CLOSING_DUE => s("avoir passé la fin de son exercice ou l'avoir dans les deux mois"),
		};

	}

	/**
	 * Les deux paiements du stagiaire, que la formation en ligne et chaque date partagent (lot
	 * L15a). Le paiement en direct se pose `NETWORK` et s'écrit selon la place au catalogue
	 * (`Course::getOfferDirect()`), qui se règle à part dans l'onglet Diffusion.
	 */
	public static function getOfferValues(): array {

		return [
			Course::NETWORK => s("Paiement en direct avec l'organisme"),
			Course::TRAINEE => s("Paiement en ligne par le stagiaire"),
		];

	}

	public static function getOfferText(string $offer): string {

		return match($offer) {
			Course::NETWORK => s("Le stagiaire paie l'organisme directement, hors de Ouvretaferme."),
			Course::TRAINEE => s("Le stagiaire paie en ligne à l'organisme le prix que vous fixez."),
		};

	}

	/** Le paiement de la formation en ligne ou de la date, `NONE` et `NETWORK` disant tous deux le paiement en direct. */
	public static function getPayment(Course|Date $eCourseOrDate): string {

		return self::getOfferValues()[self::getPaymentOffer($eCourseOrDate['offer'])];

	}

	private static function getPaymentOffer(string $offer): string {

		return match($offer) {
			Course::NETWORK, Course::NONE => Course::NETWORK,
			Course::TRAINEE => Course::TRAINEE,
		};

	}

	/**
	 * Le choix du paiement du stagiaire, une option par valeur avec son texte. « Paiement en ligne
	 * par le stagiaire », tant que le réseau ne peut pas encore le choisir, reste à sa place, fermé,
	 * son texte suivi de sa raison (`Course::offer.account` tient le POST) ; déjà choisi, il reste
	 * ouvert, comme l'étape le laisse passer. Tant que le paiement en ligne est fermé
	 * (`acceptPaidOffer()`, étape `offer.paid`), il se ferme avec cette seule raison, y compris déjà
	 * choisi, que l'étape refuse aussi. `onlinePayment`, la connexion Stripe du réseau qui encaisse,
	 * et `onlinePaymentLinked`, la connexion reliée, sont posés par la page sur la formation
	 * (`CommunityLib::fillOnlinePayment()`) : la raison dit lequel manque.
	 *
	 * Il se ferme aussi, choisi ou non, tant que la formation en ligne ou la date (`$eCourseOrDate`)
	 * n'a pas de montant « Autre public » non nul à encaisser (étape `offer.priced`). Pour une
	 * formation en ligne, la raison mène au panneau qui le saisit ; la date le saisit dans le même
	 * panneau que son paiement, et la raison dit quoi y faire selon le oui / non de ses prix : une
	 * date qui suit sa formation se personnalise d'abord. Elle s'écrit sous celle de la
	 * connexion plutôt qu'à sa place, les deux manques se réparant à deux endroits différents.
	 *
	 * `$lockedReason` ferme tout le choix, sa raison sous lui : le paiement d'une date dont la formation
	 * inscrit sur le site de l'organisme se lit sans se changer (`Date::acceptUpdateOffer()`).
	 */
	public static function getOfferField(\util\FormUi $form, Course $eCourse, Course|Date $eCourseOrDate, ?string $lockedReason = NULL): string {

		$eCourse->expects(['community']);

		$values = self::getOfferValues();
		$offer = self::getPaymentOffer($eCourseOrDate['offer']);

		if($lockedReason !== NULL) {

			return $form->radios('offer', array_map(fn(string $value) => [
				'value' => $value,
				'label' => \util\FormUi::radioOption($values[$value], self::getOfferText($value)),
				'attributes' => ['disabled' => 'disabled']
			], array_keys($values)), $offer).\util\FormUi::info($lockedReason);

		}

		$option = function(string $value, ?string $reason, bool $closed) use($values, $offer): array {

			$locked = ($reason !== NULL and ($closed or $value !== $offer));

			return [
				'value' => $value,
				'label' => \util\FormUi::radioOption($values[$value], self::getOfferText($value)).($locked ? '<div class="field-radio-group-reason">'.$reason.'</div>' : ''),
				'attributes' => $locked ? ['disabled' => 'disabled'] : []
			];

		};

		// La règle de l'élément choisi, celle que son étape `offer.paid` applique : une date s'ouvre
		// avant sa formation pour les réseaux de `LearningSetting::STRUCTURE_BETA`.
		$paid = $eCourseOrDate->acceptPaidOffer() ? NULL : s("Pas encore disponible.");
		$account = self::getOfferAccountReason($eCourse);

		if($eCourseOrDate->acceptTraineeOffer()) {
			$priced = NULL;
		} else if($eCourseOrDate instanceof Date) {
			// Sur non, le champ du prix est masqué : la raison dit de personnaliser la date
			// (`LearningDate.changePriceCustom()` bascule la phrase avec le oui / non).
			$priced = '<span data-price-custom="0" class="'.($eCourseOrDate['priceCustom'] ? 'hide' : '').'">'.s("Personnalisez la date pour fixer un prix supérieur à 0 au stagiaire qui paie lui-même.").'</span>';
			$priced .= '<span data-price-custom="1" class="'.($eCourseOrDate['priceCustom'] ? '' : 'hide').'">'.s("Indiquez un prix supérieur à 0 pour le stagiaire qui paie lui-même.").'</span>';
		} else {
			$priced = s("Il manque le prix « Autre public ». <link>Le renseigner</link>", ['link' => '<a href="/learning/course:updatePrice?id='.$eCourseOrDate['id'].'">']);
		}

		// Tous les manques s'affichent ensemble, chacun se réparant ailleurs. Seul celui du prix ferme
		// l'option déjà choisie, l'étape `offer.priced` la refusant même inchangée.
		$traineeMissing = array_filter([$account, $priced]);
		$traineeReason = $paid ?? (($traineeMissing === []) ? NULL : implode('<br/>', $traineeMissing));
		$traineeClosed = ($paid !== NULL or $priced !== NULL);

		return $form->radios('offer', [
			$option(Course::NETWORK, NULL, FALSE),
			$option(Course::TRAINEE, $traineeReason, $traineeClosed),
		], $offer, [
			'required' => TRUE
		]);

	}

	/**
	 * Ce qui manque au réseau pour que le stagiaire paie en ligne, rien quand sa connexion Stripe
	 * encaisse : un compte à relier, ou un compte relié que Stripe n'autorise pas encore à encaisser,
	 * dont le réseau doit finir le dossier (décidé le 2026-12-03). La raison mène à l'écran du paiement
	 * par carte pour qui peut relier le compte, un administrateur du réseau, et seulement là où l'écran
	 * existe : il vit dans `payment`, que l'export public retire.
	 */
	private static function getOfferAccountReason(Course $eCourse): ?string {

		$eCourse->expects(['onlinePayment', 'onlinePaymentLinked']);

		if($eCourse['onlinePayment']) {
			return NULL;
		}

		$link = (
			\structure\StructureSetting::hasCommercialisationApp() and
			$eCourse['community']->canManage()
		) ? '<a href="'.\structure\StructureUi::urlPaymentStripe($eCourse['community']).'">' : NULL;

		if($eCourse['onlinePaymentLinked']) {
			return ($link === NULL)
				? s("Le réseau doit finir son dossier chez Stripe.")
				: s("Le réseau doit finir son dossier chez Stripe. <link>Voir le compte Stripe</link>", ['link' => $link]);
		}

		return ($link === NULL)
			? s("Le compte Stripe du réseau n'est pas relié.")
			: s("Le compte Stripe du réseau n'est pas relié. <link>Le relier</link>", ['link' => $link]);

	}

	/** Le panneau du paiement du stagiaire d'une formation en ligne, ouvert depuis l'onglet Diffusion de son éditeur. */
	public function updateOffer(Course $eCourse): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/course:doUpdateOffer');

			$h .= $form->hidden('id', $eCourse);

			$h .= $form->dynamicGroup($eCourse, 'offer*');

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-course-offer',
			title: s("Paiement du stagiaire"),
			subTitle: self::getTypeBadge($eCourse, picto: TRUE).encode($eCourse['name']),
			body: $h
		);

	}

	public static function getAccess(Course $eCourse): string {

		return match($eCourse['open']) {
			TRUE => \Asset::icon('unlock').'&nbsp;'.\util\TextUi::nonBreaking(s("Lecture libre")),
			FALSE => \Asset::icon('lock-fill').'&nbsp;'.\util\TextUi::nonBreaking(s("Avec un compte gratuit")),
		};

	}

	/**
	 * Le menu de gauche de la fiche : le catalogue, puis le programme de la formation, les leçons
	 * suivies cochées, les leçons vides « À venir », liées selon la règle du programme
	 * (`Lesson::isLinked()`). Chaque module s'y nomme comme sur la fiche (`getChapterName()`).
	 *
	 * Le catalogue public ne s'ouvre qu'avec l'ouverture à tous, alors que la fiche d'une structure
	 * listée se lit sans elle : `$hasCatalog` vient de la page, et son lien ne paraît qu'avec lui. La
	 * section « Formations » ne garde son titre que si une entrée le suit.
	 */
	public function getMenu(Course $eCourse, \Collection $cChapter, \Collection $cProgress, bool $isLogged, bool $hasCatalog): string {

		$options = '';

		if(
			$hasCatalog or
			$isLogged
		) {
			$options .= \main\DesignUi::getFilterNavTitle(s("Formations"), class: 'learning-menu-section');
		}

		if($hasCatalog) {
			$options .= \main\DesignUi::getFilterOption(s("Tout le catalogue"), ['href' => '/formations']);
		}

		if($isLogged) {
			$options .= \main\DesignUi::getFilterOption(s("Mes formations"), ['href' => '/mes-formations']);
		}

		$options .= \main\DesignUi::getFilterNavTitle(encode($eCourse['name']), 'subject');
		$options .= \main\DesignUi::getFilterOption(s("Fiche de la formation"), ['href' => self::url($eCourse)], TRUE);

		// Un module sans leçon n'a rien à ouvrir dans le menu (planche fiche-publique) : une visio dont
		// le programme n'est fait que de points n'y garde que la fiche.
		foreach($cChapter as $eChapter) {

			if($eChapter['cLesson']->empty()) {
				continue;
			}

			$options .= \main\DesignUi::getFilterNavTitle(self::getChapterName($eCourse, $eChapter), 'group');

			foreach($eChapter['cLesson'] as $eLesson) {

				$label = match($eCourse['type']) {
					Course::ONLINE => self::getLessonNumber($eCourse, $eLesson).' ',
					Course::REMOTE, Course::ONSITE, Course::MIXED => self::getLessonNumber($eCourse, $eLesson).'. '
				};
				$label .= encode($eLesson['name']);
				if($cProgress->offsetExists($eLesson['id'])) {
					$label .= ' '.\Asset::icon('check-circle-fill', ['class' => 'color-success']);
				} else if(LessonUi::hasSoon($eCourse, $eLesson)) {
					$label .= ' '.LessonUi::getSoon();
				}

				if($eLesson->isLinked($eCourse)) {
					$options .= \main\DesignUi::getFilterOption($label, ['href' => LessonUi::url($eLesson)]);
				} else {
					$options .= \main\DesignUi::getFilterOption($label, disabled: TRUE);
				}

			}

		}

		return \main\DesignUi::getFilterNav($options, 'menu');

	}

	/**
	 * La fiche de la formation : ce qu'elle est, où en est le lecteur, son programme et son
	 * détail. Son auteur y trouve « Gérer la formation » à droite du titre, ou dessous quand ses gestes prennent plus de la moitié de la rangée (`util-action-fold`), en contour : le geste
	 * plein de la fiche reste celui du lecteur. Le bouton mène à l'éditeur, pas au panneau : il ne
	 * s'appelle donc pas « Modifier », qui dans le package ne désigne que le panneau. C'est aussi le seul chemin vers l'éditeur sur un brouillon, dont
	 * le bandeau ne fait plus que dire l'état.
	 *
	 * Sous le résumé, ce que coûte la formation et comment on la paie, sous la forme de la pile d'une
	 * date (`getFicheAccess()`, banc carte-acces du 03/10), puis au visiteur la condition que pose le
	 * bouton de tête (`getFicheAccount()`).
	 */
	public function getFiche(Course $eCourse, \Collection $cChapter, \Collection $cStaff, Enrollment $eEnrollment, \Collection $cProgress, \Collection $cStructure, bool $isLogged, \Collection $cDate = new \Collection()): string {

		$h = '';

		// Un inscrit lit aussi la fiche d'une formation dépubliée (`Course::assertTraineeRead()`) : le
		// bandeau parle aux auteurs, seuls à pouvoir la republier.
		if(
			$eCourse['status'] === Course::DRAFT and
			$eCourse->assertWrite()
		) {

			$h .= '<div class="util-block-info mb-2">';
				$h .= \Asset::icon('info-circle', ['class' => 'util-block-icon']);
				$h .= '<div class="util-block-info-text">';
					$h .= '<div class="util-block-info-title">'.s("Cette formation est un brouillon").'</div>';
					$h .= '<div class="util-block-info-help">'.s("Seuls ses auteurs la voient, jusqu'à ce qu'elle soit publiée.").'</div>';
				$h .= '</div>';
			$h .= '</div>';

		}

		$h .= self::getFicheEnrolled($eCourse, $eEnrollment, $cProgress);

		$h .= '<div class="learning-fiche-head">';

			$h .= self::getCover($eCourse, 'learning-cover-lg', self::getCardBadges($eCourse, wrap: TRUE));

			$h .= '<div>';

				if($eCourse->assertUpdate()) {

					$h .= \main\DesignUi::getActionBar(
						'<h1>'.encode($eCourse['name']).'</h1>',
						'<a href="'.self::urlEdition($eCourse).'" class="btn btn-outline-primary">'.s("Gérer la formation").'</a>',
						fold: TRUE
					);

				} else {
					$h .= '<h1>'.encode($eCourse['name']).'</h1>';
				}

				$h .= ReviewUi::getFicheRating($eCourse);

				$h .= self::getFicheContext($eCourse);

				if($eCourse['summary'] !== NULL) {
					$h .= '<p>'.encode($eCourse['summary']).'</p>';
				}

				$h .= self::getFicheAccess($eCourse);

				$h .= self::getFicheAccount($eCourse, $isLogged);

				// Le lien de tête ne paraît que sans date à venir, là où la pause ne se dit pas : la
				// condition l'écrit pour que la règle se lise ici, elle ne coupe rien de plus.
				$h .= $this->getStart($eCourse, $eEnrollment, $cProgress, $cStructure, $isLogged, ($eCourse->isExternal() and $eCourse->isEnrollmentPauseShown() === FALSE and $eCourse['hasDatePlanned'] === FALSE and $eCourse['externalUrl'] !== NULL));

				// L'encadrant d'une formation en ligne en lit les stagiaires, en lecture seule (`Course::canReadTrack()`).
				if($eCourse['withTrack']) {
					$h .= '<div class="flex-buttons mt-1"><a href="'.ProgressUi::urlTrack($eCourse).'" class="btn btn-outline-primary btn-lg">'.\Asset::icon('people').' '.s("Inscrits").'</a></div>';
				}

			$h .= '</div>';

		$h .= '</div>';

		$h .= self::getFicheBand($eCourse, $eEnrollment);

		$h .= new DateUi()->getFicheSection($cDate, $cDate->notEmpty() and $eCourse['canRunDates']);

		// Un programme qui reste à écrire ne dit rien à qui lit la fiche, seulement à qui l'écrit.
		if(
			self::hasProgram($eCourse, $cChapter) or
			$eCourse->assertUpdate()
		) {

			$h .= \main\DesignUi::getTitle('h2', s("Programme"), class: 'mt-2');

			$h .= $this->getProgram($eCourse, $cChapter, $cProgress, $eCourse['withEnroll'] === FALSE);

		}

		$h .= \main\DesignUi::getTitle('h2', s("La formation en détail"), class: 'mt-2');

		$h .= $this->getDetails($eCourse, $cStaff);

		$h .= new ReviewUi()->getSection($eCourse);

		return $h;

	}

	/**
	 * L'inscrit d'une formation qui s'offre à l'inscription n'a encore rien suivi : c'est l'état où
	 * la fiche revient après « S'inscrire », et il tient jusqu'à la première leçon suivie. La fiche le
	 * dit en tête et son bouton devient « Commencer la formation » (planche personnes, banc q2-a).
	 * Une formation commencée sans leçon suivie (`started`, un quiz tenté ou une lecture) n'est plus
	 * à commencer : son bouton est celui de la reprise (décidé le 2026-12-10).
	 */
	protected static function isEnrolledOnly(Course $eCourse, Enrollment $eEnrollment, \Collection $cProgress): bool {

		return (
			$eEnrollment->notEmpty() and
			$cProgress->empty() and
			$eCourse['started'] === FALSE and
			$eCourse->acceptPublic()
		);

	}

	protected static function getFicheEnrolled(Course $eCourse, Enrollment $eEnrollment, \Collection $cProgress): string {

		if(self::isEnrolledOnly($eCourse, $eEnrollment, $cProgress) === FALSE) {
			return '';
		}

		$firstName = $eEnrollment['user']['firstName'];

		$h = '<div class="util-block-success mb-2">';
			$h .= '<h3>'.($firstName === NULL ? s("Votre inscription est faite") : s("Votre inscription est faite, {value}", encode($firstName))).'</h3>';
			$h .= '<p>'.s("Vous pouvez commencer quand vous voulez.").'</p>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Au visiteur, sous la ligne d'accès, la condition que pose le bouton de tête « Lire la première
	 * leçon » (lot L4e) : sur une formation qui demande un compte, il mène à la connexion. La mention
	 * suit ce bouton et non `open` seul, qu'une formation datée sans leçon, où le visiteur s'inscrit
	 * sans compte, porte aussi.
	 */
	protected static function getFicheAccount(Course $eCourse, bool $isLogged): string {

		if(
			self::hasVisitorStart($eCourse, $isLogged) === FALSE or
			$eCourse['open']
		) {
			return '';
		}

		return '<p class="util-annotation">'.self::getAccess($eCourse).'</p>';

	}

	/**
	 * Le visiteur a pour bouton de tête « Lire la première leçon » (`getStart()`).
	 */
	protected static function hasVisitorStart(Course $eCourse, bool $isLogged): bool {

		return (
			$isLogged === FALSE and
			$eCourse['eLessonFirst']->notEmpty()
		);

	}

	/**
	 * La ligne qui situe la formation sous le titre de la fiche, en annotation : le niveau, le
	 * domaine, le volume et l'origine d'une copie. Le type et l'auteur sont sur la couverture, comme
	 * sur la carte (`getCardBadges()`). Le domaine n'y est que sous une vignette : sans elle, la
	 * couverture l'écrit déjà (`getCover()`). Les dates à venir n'y sont pas, leur section les montre
	 * juste dessous, ni la forme des leçons, que le programme donne ligne à ligne. `$class` pose la
	 * marge que prennent ses voisines, sous le titre de la fiche publique d'une date
	 * (`DatePublicUi::getCourseTitle()`).
	 */
	public static function getFicheContext(Course $eCourse, string $class = ''): string {

		$context = [
			self::getLevel($eCourse),
			self::getSubtheme($eCourse),
			($eCourse['vignette'] === NULL or $eCourse['theme']->empty()) ? NULL : encode($eCourse['theme']['name']),
			self::getVolume($eCourse),
			self::getOrigin($eCourse),
		];

		$context = array_filter($context);

		if($context === []) {
			return '';
		}

		return '<p class="util-annotation'.($class === '' ? '' : ' '.$class).'">'.implode(' · ', $context).'</p>';

	}

	/**
	 * La bande sous la tête de la fiche : la progression de l'inscrit, et l'échéance de sa promotion
	 * à la suite. Figée sans avoir été commencée, la formation n'a plus de progression à montrer :
	 * l'échéance passée se lit seule, sur le fond d'un état. L'inscrit d'une formation qui tient le
	 * journal de lecture y trouve « Mon suivi ».
	 */
	public static function getFicheBand(Course $eCourse, Enrollment $eEnrollment): string {

		$due = self::getFicheDue($eCourse);

		if(
			$eEnrollment->empty() and
			$eCourse['canProgress'] === FALSE
		) {
			return '<div class="util-deck-band util-deck-band-state">'.$due.'</div>';
		}

		if(
			$eEnrollment->notEmpty() or
			$due !== NULL
		) {
			return new ProgressUi()->getBand($eCourse, $due, ($eEnrollment->notEmpty() and $eCourse->acceptReading()));
		}

		return '';

	}

	/**
	 * L'échéance de la promotion, que la bande de progression porte à la suite. L'échéance passée
	 * se lit sur `canProgress` et non sur la fenêtre, qui n'engage pas celui qui écrit la formation.
	 * L'échéance à venir suit la règle de la carte (`ShareUi::getCardDue()`) : rien sans échéance ni
	 * une fois la formation suivie en entier.
	 */
	protected static function getFicheDue(Course $eCourse): ?string {

		if($eCourse['canProgress'] === FALSE) {
			return ShareUi::getDuePast($eCourse['eShare']);
		}

		if(
			$eCourse['eShare']->notEmpty() and
			$eCourse['eShare']['dueAt'] !== NULL and
			$eCourse['eShare']->acceptProgress() and
			$eCourse->isDone() === FALSE
		) {
			return ShareUi::getDue($eCourse['eShare']);
		}

		return NULL;

	}

	/**
	 * Une attestation de présence par place pointée d'une formation sans leçon (lot L8f), sous le
	 * nom de son jour dès que la personne en a deux, pour les distinguer. Les places sont posées par
	 * la page, déjà réduites à celles qui l'acceptent (`DateEnrollment::acceptPresenceAttestation()`).
	 */
	protected function getPresenceButtons(\Collection $cDateEnrollment): string {

		$h = '';

		foreach($cDateEnrollment as $eDateEnrollment) {

			$label = ($cDateEnrollment->count() === 1)
				? s("Attestation de présence")
				: s("Attestation du {value}", \util\DateUi::textual($eDateEnrollment['date']['startAt'], \util\DateUi::DAY_MONTH));

			$h .= '<a href="'.DateEnrollmentUi::urlPresence($eDateEnrollment).'" class="btn btn-outline-primary btn-lg" data-ajax-download data-waiter>'.\Asset::icon('download').' '.$label.'</a>';

		}

		return $h;

	}

	/**
	 * Le téléchargement de l'attestation de suivi, sur la fiche et à la fin d'une leçon
	 * (`LessonUi::getEnd()`), chacun à la taille de ses boutons.
	 */
	public static function getAttestationButton(Course $eCourse, string $class): string {
		return '<a href="'.self::urlAttestation($eCourse).'" class="'.$class.'" data-ajax-download data-waiter>'.\Asset::icon('download').' '.s("Attestation de suivi").'</a>';
	}

	/**
	 * Le bouton de tête de la fiche. Il commence la formation, la reprend où le lecteur l'a
	 * laissée, ou mène le visiteur à la première leçon d'une formation ouverte sans compte. À côté,
	 * le compte inscrit qui a suivi toutes les leçons télécharge son attestation de suivi (F69),
	 * échéance passée comprise.
	 *
	 * Une formation datée sans inscription confirmée à l'une de ses dates n'a pas de bouton de tête :
	 * le geste de la fiche est « S'inscrire » sur une date, et « Commencer » n'arrive qu'avec
	 * l'inscription confirmée (`Enrollment::acceptCreate()`). La garde lit la confirmation et non
	 * `acceptEnrollment`, qui refuse aussi pour une échéance passée : une personne confirmée dont le
	 * partage est échu garde « Voir la formation », comme sur toute formation.
	 *
	 * Une formation datée dont le programme n'est que le quiz n'a rien à lire avant que le réseau
	 * l'ouvre : pas de bouton, puis « Passer le quiz » (`ResponseLib::fillCourseQuiz()`).
	 *
	 * Une formation qui inscrit sur le site de l'organisme et n'a aucune date à venir (lot annuaire)
	 * n'a pas de pile de date où poser le lien sortant : il prend la tête de la rangée, en bouton
	 * principal, et « Lire la première leçon » passe en contour à côté de lui. Sans page de la
	 * formation, permise tant que chaque date à venir avait la sienne, il n'y a pas de lien à poser.
	 *
	 * Sur une formation où l'on s'inscrit avant de lire (`withEnroll`, posé par la page depuis
	 * `Course::isEnrollFirst()`), le geste est « S'inscrire » : le compte s'inscrit d'un clic, ou choisit sa
	 * structure dans le panneau ; le visiteur crée son compte sur place, ou se connecte quand la
	 * page qui le crée est fermée, et revient à la fiche. Inscrit, il la retrouve avec « Commencer
	 * la formation » tant qu'il n'a rien suivi.
	 */
	protected function getStart(Course $eCourse, Enrollment $eEnrollment, \Collection $cProgress, \Collection $cStructure, bool $isLogged, bool $withExternal = FALSE): string {

		// L'avis suit chaque sortie : une formation datée sans leçon se note comme les autres.
		$review = ReviewUi::getStartButton($eCourse, 'btn btn-outline-primary btn-lg');

		$external = $withExternal
			? self::getExternalLink($eCourse['externalUrl'], 'btn btn-primary btn-lg')
			: '';

		if($eCourse['lessons'] === 0) {
			$presence = $this->getPresenceButtons($eCourse['cDateEnrollmentAttended']);
			return ($external.$presence.$review === '') ? '' : '<div class="flex-buttons mt-1">'.$external.$presence.$review.'</div>';
		}

		$attestation = $eCourse->acceptAttestation($eEnrollment->notEmpty() ? $eEnrollment : $eCourse['eEnrollmentLeft'])
			? self::getAttestationButton($eCourse, 'btn btn-outline-primary btn-lg')
			: '';

		$quizOnly = ($eCourse->isDated() and $eCourse['quizOnly']);

		// Sans bouton de tête, l'attestation reste : une inscription à la date annulée après le quiz
		// réussi n'efface pas les leçons suivies, et la route la délivre toujours. De même quand
		// aucune leçon ne s'ouvre au lecteur (`CourseLib::getFirstLinked()`), hors « S'inscrire », qui
		// ne mène à aucune leçon et après quoi le stagiaire peut les cocher.
		if(
			(
				$eCourse['eLessonFirst']->empty() and
				$eCourse['withEnroll'] === FALSE
			) or
			(
				$isLogged and
				(
					(
						$eCourse->isDated() and
						$eEnrollment->empty() and
						$eCourse['isDateConfirmed'] === FALSE
					) or
					(
						$quizOnly and
						$eCourse['quiz'] !== ResponseLib::QUIZ_OPEN
					)
				)
			)
		) {
			return ($external.$attestation.$review === '') ? '' : '<div class="flex-buttons mt-1">'.$external.$attestation.$review.'</div>';
		}

		$h = '<div class="flex-buttons mt-1">';

			if($eCourse['withEnroll']) {

				// En pause, aucun geste : la tête de la fiche le dit (`getFicheAccess()`). La demande déjà
				// envoyée reste montrée.
				if($eCourse['eEnrollmentRequest']->notEmpty()) {
					$h .= new EnrollmentUi()->getRequest($eCourse['eEnrollmentRequest']);
				} else if($eCourse->isEnrollmentPaused() === FALSE) {

					if($isLogged) {

						$h .= new EnrollmentUi()->getEnroll($eCourse, $cStructure);

						if($eCourse['withEnrollPanel']) {
							$h .= new EnrollmentUi()->getPanelOnArrival($eCourse);
						}

					} else {

						$url = $eCourse['withAccountCreate']
							? '/learning/account:create?course='.$eCourse['id']
							: \Lime::getUrl().'/user/log:form?redirect='.urlencode(\Lime::getUrl().self::url($eCourse));

						$h .= '<a href="'.$url.'" class="btn btn-primary btn-lg">'.s("S'inscrire").'</a>';

					}

				}

			} else if(self::hasVisitorStart($eCourse, $isLogged)) {

				$h .= $external;

				// Une pause montrée laisse sans geste une formation sans lecture libre : sa première leçon
				// demande une inscription que la pause refuse, et la tête de la fiche dit la pause
				// (`getFicheAccess()`). Une pause qui ne se montre pas ne coupe rien.
				if($eCourse['open'] or $eCourse->isEnrollmentPauseShown() === FALSE) {

					// Sans lecture libre, la première leçon demande un compte : le panneau le crée sur place,
					// quand la page qui crée le compte est ouverte.
					$url = ($eCourse['open'] or $eCourse['withAccountCreate'] === FALSE)
						? LessonUi::url($eCourse['eLessonFirst'])
						: '/learning/account:create?course='.$eCourse['id'];

					$h .= '<a href="'.$url.'" class="btn '.($external === '' ? 'btn-primary' : 'btn-outline-primary').' btn-lg">'.s("Lire la première leçon").'</a>';

				}

			} else if(
				$eCourse['canProgress'] === FALSE or
				(
					$eEnrollment->empty() and
					$eCourse['acceptEnrollment'] === FALSE
				)
			) {

				// L'échéance passée se lit dans la bande : la rangée ne porte que le geste, qui mène à
				// la première leçon. La leçon de reprise est la première non suivie, qu'on ne relit pas.
				// Celui qui écrit la formation progresse sans fenêtre, mais ne s'y inscrit plus après
				// l'échéance de sa promotion : `acceptEnrollment` lui retire aussi « Commencer ».
				$h .= '<a href="'.LessonUi::url($eCourse['eLessonFirst']).'" class="btn btn-outline-primary btn-lg">'.($eEnrollment->empty() ? s("Voir la formation") : s("Relire la formation")).'</a>';

			} else if(
				$quizOnly and
				$cProgress->empty()
			) {

				$h .= '<a href="'.QuizUi::url($eCourse['eLessonFirst']).'" class="btn btn-primary btn-lg">'.s("Passer le quiz").'</a>';

			} else if($eCourse['eEnrollmentRequest']->notEmpty()) {

				// Une formation que la personne lit déjà (Q-C1, le catalogue public) : la demande attend
				// le réseau comme sur une formation où l'on s'inscrit avant de lire.
				$h .= new EnrollmentUi()->getRequest($eCourse['eEnrollmentRequest']);

			} else if($eEnrollment->empty()) {

				$h .= new EnrollmentUi()->getStart($eCourse, $cStructure);

				if($eCourse['withEnrollPanel']) {
					$h .= new EnrollmentUi()->getPanelOnArrival($eCourse);
				}

			} else if($eCourse['eLessonResume']->empty()) {

				$h .= '<a href="'.LessonUi::url($eCourse['eLessonFirst']).'" class="btn btn-outline-primary btn-lg">'.s("Relire la formation").'</a>';

			} else if(self::isEnrolledOnly($eCourse, $eEnrollment, $cProgress)) {

				$h .= '<a href="'.LessonUi::url($eCourse['eLessonResume']).'" class="btn btn-primary btn-lg">'.s("Commencer la formation").'</a>';

			} else if(
				$cProgress->empty() and
				$eCourse['started'] === FALSE
			) {

				$h .= '<a href="'.LessonUi::url($eCourse['eLessonResume']).'" class="btn btn-primary btn-lg">'.s("Lire la leçon {value}", self::getLessonNumber($eCourse, $eCourse['eLessonResume'])).'</a>';

			} else {

				$h .= '<a href="'.LessonUi::url($eCourse['eLessonResume']).'" class="btn btn-primary btn-lg">'.s("Reprendre à la leçon {value}", self::getLessonNumber($eCourse, $eCourse['eLessonResume'])).'</a>';

			}

			$h .= $attestation;

			$h .= $review;

			if(
				$eEnrollment->notEmpty() and
				$eEnrollment->assertLeave()
			) {
				$h .= new EnrollmentUi()->getLeave($eEnrollment);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le lien vers le site de l'organisme qui prend la place de « S'inscrire » quand la formation y
	 * envoie ses inscriptions (lot annuaire). Un nouvel onglet, pour que la fiche reste ouverte.
	 */
	public static function getExternalLink(string $url, string $class = 'btn btn-outline-primary'): string {
		return '<a href="'.encode($url).'" target="_blank" class="'.$class.'">'.\Asset::icon('box-arrow-up-right').' '.s("S'inscrire sur le site de l'organisme").'</a>';
	}

	/**
	 * Le programme est écrit dès qu'il a un module, et en ligne dès qu'il a une leçon à lire.
	 */
	public static function hasProgram(Course $eCourse, \Collection $cChapter): bool {

		$eCourse->expects(['type', 'lessons']);

		return (
			$cChapter->notEmpty() and
			($eCourse['type'] !== Course::ONLINE or $eCourse['lessons'] > 0)
		);

	}

	/**
	 * Une leçon quiz qui n'est pas encore ouverte à la personne confirmée le dit à la place de sa
	 * durée, comme à la personne inscrite dont l'inscription attend encore ; qui n'est inscrit à
	 * aucune date garde la durée, le quiz lui dit à quoi il est réservé. En ligne, des modules sans
	 * leçon n'ont encore rien à lire : le programme n'est pas écrit. À des dates, ils sont les points
	 * abordés le jour même et se montrent.
	 *
	 * Les leçons ne s'ouvrent qu'à qui les lit : sans `$withLinks`, le programme les montre sans y
	 * mener, pour que la fiche d'une formation où l'on s'inscrit d'abord n'envoie pas à un refus. Une
	 * leçon vide ne mène nulle part, sauf pour qui peut la cocher (`Lesson::isLinked()`), et se lit
	 * « À venir » en ligne seulement (`LessonUi::hasSoon()`).
	 *
	 * Chaque module porte l'ancre `module-{id}`, où mène le module lié d'une question de la FAQ.
	 */
	public function getProgram(Course $eCourse, \Collection $cChapter, \Collection $cProgress, bool $withLinks = TRUE): string {

		$eCourse->expects(['quiz']);

		if(self::hasProgram($eCourse, $cChapter) === FALSE) {
			return \main\DesignUi::getBlockEmpty(s("Le programme n'est pas encore écrit"));
		}

		$h = '';

		foreach($cChapter as $eChapter) {

			$h .= '<div class="util-deck util-deck-open learning-program-chapter mb-1'.($eChapter['isDone'] ? ' util-deck-accent-success' : '').'" id="module-'.$eChapter['id'].'">';

				$h .= \main\DesignUi::getDeckHeadVisual('', self::getChapterName($eCourse, $eChapter), more: '<p class="util-annotation">'.implode(' · ', array_filter([
					encode($eChapter['summary']),
					$eChapter['minutes'] === NULL ? NULL : self::getDuration($eChapter['minutes'])
				])).'</p>');

				if($eChapter['cLesson']->notEmpty()) {

					$h .= '<div class="util-deck-fold">';

						foreach($eChapter['cLesson'] as $eLesson) {

							[$class, $index, $prefix] = self::getLessonRowNumber($eCourse, $eLesson);

							$linked = ($withLinks and $eLesson->isLinked($eCourse));

							$h .= $linked
								? '<a href="'.LessonUi::url($eLesson).'" class="'.$class.'">'
								: '<div class="'.$class.'">';
								$h .= $index;
								$h .= '<span class="util-deck-row-name">';
									$h .= $prefix.encode($eLesson['name']);
									// Une leçon vide n'a pas de forme à dire, seulement son état.
									if($eLesson['format'] !== Lesson::EMPTY) {
										$h .= '<span class="learning-row-meta">'.LessonUi::getFormat($eLesson['format']).'</span>';
									}
									if($eLesson['objective'] !== NULL) {
										$h .= '<span class="learning-row-meta"><span class="util-annotation">'.encode($eLesson['objective']).'</span></span>';
									}
								$h .= '</span>';
								$h .= self::getLessonState($eCourse, $eLesson, $cProgress);
								// Une leçon sans lien garde la place du chevron, pour que l'état de chaque ligne s'aligne sur le même bord droit
								if($linked) {
									$h .= '<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span>';
								} else if($withLinks) {
									$h .= '<span class="util-deck-arrow not-visible">'.\Asset::icon('chevron-right').'</span>';
								}
							$h .= $linked ? '</a>' : '</div>';

						}

					$h .= '</div>';

				}

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Le numéro d'une leçon, qui suit le type de la formation comme le nom d'un module
	 * (`getChapterName()`) : en ligne, « 1.2 » se lit avec « Module 1 », ailleurs le module n'a pas
	 * de numéro et la leçon garde son rang dans la formation, « 2 ».
	 */
	public static function getLessonNumber(Course $eCourse, Lesson $eLesson): string {

		return match($eCourse['type']) {
			Course::ONLINE => $eLesson['chapterNumber'].'.'.$eLesson['numberInChapter'],
			Course::REMOTE, Course::ONSITE, Course::MIXED => (string)$eLesson['number'],
		};

	}

	/**
	 * Le numéro d'une leçon dans une ligne du programme, rendu en classe de la ligne, colonne du numéro
	 * et préfixe du nom. En ligne, le numéro « 1.2 » prend sa colonne ; ailleurs, « 2. » reste devant
	 * le nom.
	 */
	private static function getLessonRowNumber(Course $eCourse, Lesson $eLesson): array {

		$number = self::getLessonNumber($eCourse, $eLesson);

		return match($eCourse['type']) {
			Course::ONLINE => ['util-deck-row util-deck-row-numbered', '<span class="util-deck-row-index">'.$number.'</span>', ''],
			Course::REMOTE, Course::ONSITE, Course::MIXED => ['util-deck-row', '', $number.'. ']
		};

	}

	/**
	 * Ce qui se lit à droite d'une leçon du programme, sur la fiche comme sur le sommaire des
	 * tutoriels : suivie, pas encore écrite (en ligne), quiz fermé, inscription à confirmer, ou sa
	 * durée.
	 */
	public static function getLessonState(Course $eCourse, Lesson $eLesson, \Collection $cProgress): string {

		if($cProgress->offsetExists($eLesson['id'])) {
			return '<span class="color-success">'.\Asset::icon('check-circle-fill').' '.s("Suivie").'</span>';
		}

		if($eLesson['written'] === FALSE) {
			return LessonUi::hasSoon($eCourse, $eLesson) ? LessonUi::getSoon() : '';
		}

		if($eLesson['validation'] === Lesson::QUIZ) {

			if($eCourse['quiz'] === ResponseLib::QUIZ_NOT_OPENED) {
				return '<span class="color-muted">'.\Asset::icon('lock-fill').' '.s("Pas encore ouvert").'</span>';
			}

			if($eCourse['quiz'] === ResponseLib::QUIZ_UNCONFIRMED) {
				return '<span class="color-muted">'.\Asset::icon('lock-fill').' '.s("Inscription non confirmée").'</span>';
			}

		}

		if($eLesson['minutes'] === NULL) {
			return '';
		}

		return '<span class="color-muted">'.self::getDuration($eLesson['minutes']).'</span>';

	}

	/**
	 * Un module tel qu'il se lit, sur la fiche, à l'inscription, dans le menu, au-dessus du titre d'une
	 * leçon, sur l'attestation et sur le bilan. Le mot Module et son numéro sont réservés aux
	 * formations en ligne (décision du 01/10/2026) : en visio ou en présentiel, le module ne se lit que
	 * par son nom. C'est le type de la formation qui décide, jamais l'écran. L'espace insécable lie
	 * le point médian au numéro, pour qu'aucune ligne ne commence par lui.
	 */
	public static function getChapterName(Course $eCourse, Chapter $eChapter): string {

		return match($eCourse['type']) {
			Course::ONLINE => s("Module {number}&nbsp;· {name}", ['number' => $eChapter['number'], 'name' => encode($eChapter['name'])]),
			Course::REMOTE, Course::ONSITE, Course::MIXED => encode($eChapter['name']),
		};

	}

	public function getDetails(Course $eCourse, \Collection $cStaff): string {

		$rows = $this->getFicheRows($eCourse, $cStaff, TRUE);
		$rows[s("Dernière mise à jour")] = \util\DateUi::numeric($eCourse['updatedAt'], \util\DateUi::DATE);

		return self::getFicheTable($rows);

	}

	/**
	 * « Pour qui » sur la fiche publique d'une date : ce que la fiche de la formation dit du public,
	 * sans les objectifs, que la fiche de la date montre sous leur propre titre. Les prérequis s'y
	 * lisent toujours, « Sans prérequis » quand la formation n'en a pas écrit : le tableau n'est donc
	 * jamais vide.
	 */
	public function getAudience(Course $eCourse, \Collection $cStaff): string {
		return self::getFicheTable($this->getFicheRows($eCourse, $cStaff, FALSE));
	}

	/**
	 * Les lignes communes à la fiche de la formation et à la fiche publique d'une date, dans l'ordre de
	 * la planche L8. La fiche de la formation ouvre sur les Enjeux et les Objectifs, les deux textes
	 * d'éditeur côte à côte, dans l'ordre de la fiche d'une date (planche fiche-publique, variante A) ;
	 * celle-ci les porte sous ses propres titres (`DateEnrollmentUi::getReading()`) et ne les reprend
	 * pas ici. Ensuite, les mentions de l'indicateur 1 de Qualiopi (accès, accessibilité, reconnaissance) ne
	 * s'affichent que remplies, le référent handicap se dit après le rôle de l'encadrant, sa
	 * présentation sous son nom (lot contact-mails). Le contact de la formation n'y figure pas (décidé
	 * le 2026-11-06) : le stagiaire le reçoit par les e-mails de son inscription
	 * (`DateEnrollmentUi::getContact()`).
	 */
	protected function getFicheRows(Course $eCourse, \Collection $cStaff, bool $withObjectives): array {

		$rows = [];

		if($withObjectives) {

			if($eCourse['description'] !== NULL) {
				$rows[s("Enjeux")] = [new \editor\EditorUi()->value($eCourse['description']), 'util-record-item-wide'];
			}

			$objectives = self::getObjectives($eCourse);

			if($objectives !== NULL) {
				$rows[s("Objectifs")] = [$objectives, 'util-record-item-wide'];
			}

		}

		if($eCourse['audience'] !== NULL) {
			$rows[s("Public visé")] = [\util\TextUi::multiline($eCourse['audience']), 'util-record-item-wide'];
		}

		if($eCourse['prerequisites'] !== NULL) {
			$rows[s("Prérequis")] = [\util\TextUi::multiline($eCourse['prerequisites']), 'util-record-item-wide'];
		} else {
			$rows[s("Prérequis")] = s("Sans prérequis");
		}

		if($eCourse['access'] !== NULL) {
			$rows[self::p('access')->label] = [\util\TextUi::multiline($eCourse['access']), 'util-record-item-wide'];
		}

		if($eCourse['accessibility'] !== NULL) {
			$rows[self::p('accessibility')->label] = [\util\TextUi::multiline($eCourse['accessibility']), 'util-record-item-wide'];
		}

		if($eCourse['recognition'] !== NULL) {
			$rows[self::p('recognition')->label] = [\util\TextUi::multiline($eCourse['recognition']), 'util-record-item-wide'];
		}

		// Une formation datée dit son prix sur chaque date, qui peut s'écarter de celui de la formation.
		if($eCourse->isDated() === FALSE) {

			$rows += self::getPriceRows($eCourse);

			if(
				$withObjectives and
				$eCourse['fundingNote'] !== NULL
			) {
				$rows[self::p('fundingNote')->label] = [encode($eCourse['fundingNote']), 'util-record-item-wide'];
			}

		}

		if($cStaff->notEmpty()) {

			// Le rôle ne se dit que s'il dit autre chose qu'encadrant, la ligne s'appelant déjà ainsi.
			$staff = fn(Staff $eStaff) => '<b>'.encode($eStaff['supervisor']['name']).'</b>'.(StaffUi::getRoleShown($eStaff['role']) === NULL ? '' : ', '.encode($eStaff['role'])).($eStaff['supervisor']['handicap'] ? ', '.s("référent handicap") : '');

			// Une présentation ne tient pas dans une ligne séparée par « · » : dès qu'un encadrant en a une,
			// chacun prend son bloc, la présentation sous son nom comme le résumé d'un module du programme.
			if($cStaff->contains(fn(Staff $eStaff) => $eStaff['supervisor']['description'] !== NULL)) {
				$rows[s("Encadrants")] = implode('', $cStaff->makeArray(fn(Staff $eStaff) => '<div class="learning-fiche-staff"><div>'.$staff($eStaff).'</div>'.($eStaff['supervisor']['description'] === NULL ? '' : '<p class="util-annotation util-annotation-long mb-0">'.encode($eStaff['supervisor']['description']).'</p>').'</div>'));
			} else {
				$rows[s("Encadrants")] = implode(' · ', $cStaff->makeArray($staff));
			}

		}

		// Sur la fiche seule : « Pour qui » ne parle que du public.
		if($withObjectives) {

			$eCourseOnline = $eCourse->getCourseOnline();

			if($eCourseOnline->notEmpty()) {
				$rows[self::p('courseOnline')->label] = '<a href="'.self::url($eCourseOnline).'">'.encode($eCourseOnline['name']).'</a>';
			}

		}

		return $rows;

	}

	/**
	 * Les objectifs de la formation sous la forme du texte que l'éditeur rendait, en puces : ceux de
	 * sa liste une fois posée, même vide, sinon son texte. NULL quand elle n'en a pas.
	 */
	public static function getObjectives(Course $eCourse): ?string {

		$eCourse->expects(['objectives', 'objectivesListedAt', 'cObjective']);

		if($eCourse->isObjectivesListed() === FALSE) {
			return ($eCourse['objectives'] === NULL) ? NULL : new \editor\EditorUi()->value($eCourse['objectives']);
		}

		if($eCourse['cObjective']->empty()) {
			return NULL;
		}

		// La valeur que l'éditeur enregistre pour une liste à puces, pour que la liste se lise comme le texte.
		$value = '<main><ul>';

		foreach($eCourse['cObjective'] as $eObjective) {
			$value .= '<li><p>'.htmlspecialchars($eObjective['label'], ENT_XML1).'</p></li>';
		}

		$value .= '</ul></main>';

		return new \editor\EditorUi()->value($value);

	}

	/**
	 * Une valeur est une chaîne, ou la paire de la chaîne et de la classe de sa rangée : un texte saisi y
	 * prend util-record-item-wide, qui le garde au poids du texte.
	 */
	public static function getFicheTable(array $rows, string $class = ''): string {

		$items = '';

		foreach($rows as $label => $value) {
			[$value, $itemClass] = is_array($value) ? $value : [$value, ''];
			$items .= \main\DesignUi::getRecordItem($label, $value, class: $itemClass);
		}

		return self::getFicheRecord($items, $class);

	}

	/**
	 * Le cadre des rangées d'une fiche, pour qui les pose lui-même parce que deux libellés peuvent s'y répéter.
	 */
	public static function getFicheRecord(string $items, string $class = ''): string {
		return \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', 'plain', class: 'learning-fiche'.($class === '' ? '' : ' '.$class));
	}

	/**
	 * Les modules, sur la fiche publique d'une date (`DateEnrollmentUi::getReading()`), nommés comme
	 * sur la fiche de la formation : le nom et la durée quand elle est connue. Chaque module montre
	 * ses leçons dessous, toujours visibles, sans rien à replier (décidé le 2026-12-13), nommées et
	 * numérotées comme sur la fiche (`getProgram()`) mais sans lien : la fiche d'une formation à
	 * inscription n'en pose pas non plus. Un module sans leçon garde sa seule tête.
	 */
	public function getProgramHeads(Course $eCourse, \Collection $cChapter): string {

		$h = '';

		foreach($cChapter as $eChapter) {

			$h .= '<div class="util-deck mb-1'.($eChapter['cLesson']->empty() ? '' : ' util-deck-open').'">';

				$h .= \main\DesignUi::getDeckHeadVisual(
					'',
					self::getChapterName($eCourse, $eChapter),
					more: ($eChapter['minutes'] === NULL) ? '' : '<p class="util-annotation">'.self::getDuration($eChapter['minutes']).'</p>'
				);

				if($eChapter['cLesson']->notEmpty()) {

					$h .= '<div class="util-deck-fold">';
						foreach($eChapter['cLesson'] as $eLesson) {
							[$class, $index, $prefix] = self::getLessonRowNumber($eCourse, $eLesson);
							$h .= '<div class="'.$class.'">'.$index.'<span class="util-deck-row-name">'.$prefix.encode($eLesson['name']).'</span></div>';
						}
					$h .= '</div>';

				}

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Les formations de l'équipe, dans l'administration, rangées par thématique. Celles qui n'en ont
	 * pas encore ouvrent la liste : rangées par thématique, elles en sortiraient, et une formation
	 * qui n'est plus nulle part n'a plus d'éditeur à qui revenir.
	 */
	public function getTeamList(\Collection $cThemeCourse, \Collection $cCourseUnclassified): string {

		$h = \main\DesignUi::getActionBar(
			'<h1>'.s("Formations").'</h1>',
			'<div><a href="/learning/course:create" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Nouvelle formation").'</a></div>'
		);

		$h .= self::getAdminTabs('courses');

		if($cThemeCourse->empty() and $cCourseUnclassified->empty()) {

			return $h.\main\DesignUi::getBlockEmpty(
				s("Aucune formation pour le moment"),
				s("Une formation créée ici reste un brouillon jusqu'à ce que vous la publiiez au catalogue."),
				'<a href="/learning/course:create" class="btn btn-primary">'.s("Créer une formation").'</a>'
			);

		}

		$groups = [];

		if($cCourseUnclassified->notEmpty()) {
			$groups[] = [s("Sans thématique"), $cCourseUnclassified];
		}

		foreach($cThemeCourse as $eTheme) {
			$groups[] = [encode($eTheme['name']), $eTheme['cCourse']];
		}

		$h .= '<div class="util-table util-table-hover learning-table-courses">';

			$h .= '<div class="util-table-head">';
				$h .= '<div></div>';
				$h .= '<div>'.s("Formation").'</div>';
				$h .= '<div class="text-end hide-xs-down">'.s("Modules").'</div>';
				$h .= '<div class="text-end hide-xs-down">'.s("Leçons").'</div>';
				$h .= '<div class="text-end hide-xs-down">'.s("Durée").'</div>';
				$h .= '<div class="text-end hide-xs-down">'.s("Lecteurs").'</div>';
				$h .= '<div>'.s("État").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($groups as [$title, $cCourseGroup]) {

				$h .= '<div class="util-table-title">'.$title.'</div>';

				foreach($cCourseGroup as $eCourse) {

					$h .= '<div class="util-table-row">';
						$h .= '<div>'.self::getCoverPlay($eCourse).'</div>';
						$h .= '<div>';
							$h .= '<a href="'.self::urlEdition($eCourse).'"><b>'.encode($eCourse['name']).'</b></a>';
							if($eCourse['level']->notEmpty()) {
								$h .= '<div class="util-annotation">'.encode($eCourse['level']['name']).'</div>';
							}
						$h .= '</div>';
						$h .= '<div class="text-end hide-xs-down">'.$eCourse['chapters'].'</div>';
						$h .= '<div class="text-end hide-xs-down">'.$eCourse['lessons'].'</div>';
						$h .= '<div class="text-end hide-xs-down">'.self::getDuration($eCourse['minutes']).'</div>';
						$h .= '<div class="text-end hide-xs-down">'.$eCourse['readers'].'</div>';
						$h .= '<div>'.self::getStatus($eCourse).'</div>';
						$h .= '<div>'.$this->getActions($eCourse).'</div>';
					$h .= '</div>';

				}

			}

		$h .= '</div>';

		return $h;

	}

	public static function getAdminTabs(string $selected): string {

		$tabs = [
			'courses' => ['/learning/admin/course', s("Formations de l'équipe")],
			'themes' => ['/learning/admin/theme', s("Thématiques et niveaux")],
			'supervisors' => [SupervisorUi::urlAdmin(), s("Encadrants")],
			'catalog' => [CatalogUi::urlAdmin(), s("Catalogue public")],
			'reviews' => [ReviewUi::urlAdmin(), s("Avis")],
		];

		$h = '<div class="tabs">';
			$h .= '<div class="tabs-item">';
				foreach($tabs as $key => [$url, $label]) {
					$h .= '<a href="'.$url.'" class="tab-item'.($key === $selected ? ' selected' : '').'">'.$label.'</a>';
				}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La roue d'une formation, la seule : les tableaux de l'équipe, d'un réseau et d'un groupe, et
	 * l'éditeur, l'appellent tous, pour qu'une même formation montre partout le même menu (retour
	 * du 29/09 sur trois menus qui divergeaient). « Voir la fiche » d'abord. Les panneaux qui
	 * modifient la formation n'y sont plus (décidé le 2026-12-10) : sa présentation et sa fiche
	 * technique s'ouvrent par le « Modifier » de leur bloc, dans l'onglet Fiche technique, et ses
	 * paramètres section par section, dans l'onglet Organisation ou sous la fiche technique d'une
	 * formation en ligne. L'éditeur s'ouvre par le nom, dans les listes comme au retour du titre. Les gestes qui portent sur la formation la
	 * nomment, comme les roues du dépôt. La dépublication ne paraît que sur une formation publiée.
	 * Le suivi des stagiaires n'y est plus (décidé le 2026-12-11) : c'est l'onglet Stagiaires de
	 * l'éditeur (`getEditionTrackTab()`). Dupliquer, qui crée une autre formation au lieu de régler celle-ci, a sa propre section
	 * (retour du 03/10, point 4). Supprimer, séparé, énumère ce qui part avec la
	 * formation : c'est le seul moyen de le rendre lisible avant le clic.
	 * La diffusion n'a pas d'entrée (décidé le 2026-11-26) : elle a son onglet, ou sa section dans
	 * l'onglet Organisation, où chaque public a sa seule porte.
	 */
	public function getActions(Course $eCourse): string {

		$eCourse->expects(['sheets', 'enrollmentsConfirmed', 'enrollmentsRequested', 'enrollmentsWaiting']);

		$items = '<a href="'.self::url($eCourse).'" class="dropdown-item">'.s("Voir la fiche").'</a>';
		if($eCourse['status'] === Course::PUBLISHED) {
			$items .= '<a href="/learning/course:unpublish?id='.$eCourse['id'].'" class="dropdown-item">'.s("Dépublier la formation").'</a>';
		}
		$items .= '<div class="dropdown-divider"></div>';
		$items .= '<a href="'.self::urlDuplicate($eCourse).'" class="dropdown-item">'.s("Dupliquer la formation").'</a>';
		$items .= '<div class="dropdown-divider"></div>';
		$items .= '<div class="dropdown-subtitle">'.\Asset::icon('exclamation-circle').'  '.s("Zone de danger").'  '.\Asset::icon('exclamation-circle').'</div>';
		// Une feuille signée (`CourseLib::delete()`) ou une place confirmée (`Course::acceptDelete()`)
		// garde la formation : le geste se montre fermé, avec ce qui le ferme. Les comptes sont posés
		// par la page (`DateSheetLib::fillCountByCourse()`, `DateEnrollmentLib::fillCountByCourse()`).
		if($eCourse['sheets'] > 0) {
			$items .= self::getDeleteClosed(p("{value} feuille signée sur ses dates. Dépubliez-la plutôt.", "{value} feuilles signées sur ses dates. Dépubliez-la plutôt.", $eCourse['sheets']));
		} else if($eCourse->assertDelete()) {
			$items .= '<a href="/learning/course:delete?id='.$eCourse['id'].'" class="dropdown-item">'.s("Supprimer la formation").'</a>';
		} else if($eCourse['enrollmentsConfirmed'] > 0) {
			$items .= self::getDeleteClosed(p("{value} inscription confirmée sur ses dates. Dépubliez-la plutôt.", "{value} inscriptions confirmées sur ses dates. Dépubliez-la plutôt.", $eCourse['enrollmentsConfirmed']));
		}

		return \main\DesignUi::getGear($items, encode($eCourse['name']));

	}

	private static function getDeleteClosed(string $reason): string {

		$h = '<a class="dropdown-item disabled">';
			$h .= '<div class="util-item-label">'.s("Supprimer la formation").'</div>';
			$h .= '<div class="util-item-more">'.$reason.'</div>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * La suppression pèse ce qui part avec la formation, chiffré par la page (`enrollmentsRequested`,
	 * `enrollmentsWaiting`, `$dates`), et dit combien de personnes reçoivent l'e-mail (`$mails`, celui
	 * de chacune, rendu avant la suppression). Le bouton suit la pesée dans le corps (`fields`), sans
	 * formulaire, pour rester au-dessus de l'e-mail comme sur les autres panneaux qui écrivent aux
	 * inscrits ; le test part par une date à venir de la formation (`$eDate`).
	 */
	public function delete(Course $eCourse, int $dates, Date $eDate, array $mails): \Panel {

		$eCourse->expects(['enrollmentsRequested', 'enrollmentsWaiting']);

		$goes = [s("La formation, ses modules et ses leçons.")];

		if($eCourse->isDated()) {

			if($dates > 0) {
				$goes[] = p("Sa date et ses inscriptions.", "Ses {value} dates et leurs inscriptions.", $dates);
			}

			if($eCourse['enrollmentsWaiting'] > 0) {
				$goes[] = p("<b>{value} personne</b> en liste d'attente.", "<b>{value} personnes</b> en liste d'attente.", $eCourse['enrollmentsWaiting']);
			}

			if($eCourse['enrollmentsRequested'] > 0) {
				$goes[] = p("<b>{value} demande</b> à confirmer.", "<b>{value} demandes</b> à confirmer.", $eCourse['enrollmentsRequested']);
			}

		} else {
			$goes[] = s("La progression de ses lecteurs.");
		}

		$recipients = count($mails);

		if($eCourse->isDated() === FALSE) {
			$note = '';
		} else if($recipients > 0) {
			$note = p("<b>Une personne</b> recevra un e-mail qui annonce que la formation n'aura pas lieu.", "<b>{value} personnes</b> recevront un e-mail qui annonce que la formation n'aura pas lieu.", $recipients);
		} else {
			$note = s("<b>Aucun e-mail</b> ne partira, aucune demande n'est en cours sur une date à venir.");
		}

		$mail = ($mails === []) ? [] : $mails[0]['content'];

		[$customize, $test] = DateUi::getSendButtons($eDate, DateEnrollment::CUSTOMIZE_COURSE_DELETED, $mail);

		$fields = '<div class="flex-buttons mt-1">';
			$fields .= '<a data-ajax="/learning/course:doDelete" post-id="'.$eCourse['id'].'" class="btn btn-danger" data-waiter>'.s("Supprimer la formation").'</a>';
			$fields .= MailTemplateUi::hasPreview($mail) ? '' : $test;
		$fields .= '</div>';
		$fields .= MailTemplateUi::getSend($customize, $test, $mail);

		return \main\DesignUi::getDeletePanel(
			'panel-learning-course-delete',
			s("Supprimer la formation"),
			encode($eCourse['name']),
			$goes,
			[s("Les autres formations du réseau ne changent pas.")],
			$note,
			'',
			fields: $fields
		);

	}

	/**
	 * Les formations d'un groupe, dans son onglet « Formations », en tableau. La liste d'un réseau
	 * reçoit le compte de ses formations par type (`types`, posé sur toute la liste) et le type
	 * retenu par le filtre qui la coiffe (`type`, `getTypeFilter()`), `$cCourse` étant déjà réduite
	 * à ce type. Le filtre reste au-dessus du bloc vide d'un type, pour revenir aux autres.
	 * `$withRequested` dit si le tableau d'un réseau porte la colonne « À confirmer ». Au téléphone, ses
	 * chiffres (`$states`, comptés sur la liste du type retenu) précèdent le filtre, et `$state` dit
	 * celui qui réduit la liste (`getNetworkTable()`).
	 *
	 * Un groupe sans aucune formation ne passe pas par ici : son onglet est le parcours de création
	 * (`CourseStartUi`).
	 */
	public function getCommunityList(\structure\Structure $eStructure, \Collection $cCourse, array $types, ?string $type, bool $withRequested, array $states, ?string $state): string {

		if($eStructure->isNetwork()) {

			$h = self::getCommunityStateFigures($eStructure, $states, $state, $type);
			$h .= self::getCommunityTypeFilter($eStructure, $types, $type);

			if($cCourse->empty()) {

				$definition = self::getType($type)[2];

				$buttons = '';
				// Une formation devient mixte par ses séances, elle ne se crée pas ainsi.
				if($type !== Course::MIXED) {
					$buttons = '<a href="'.self::urlCreate($eStructure, $type).'" class="btn btn-primary">'.\Asset::icon('plus-circle').' '.self::getCreateTitle($type).'</a>';
				}

				return $h.\main\DesignUi::getBlockEmpty(self::getTypeIcons($type).' '.self::p('type')->values[$type], $definition, $buttons);

			}

			return $h.$this->getNetworkTable($cCourse, $withRequested, $types[Course::ONLINE] > 0, $types[Course::ONLINE] < array_sum($types), $state);

		}

		$h = '<div class="util-table util-table-hover learning-table-community">';

			$h .= '<div class="util-table-head">';
				$h .= '<div></div>';
				$h .= '<div>'.s("Formation").'</div>';
				$h .= '<div class="hide-xs-down">'.s("Ouverte à").'</div>';
				$h .= '<div class="text-end hide-xs-down">'.s("Lecteurs").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($cCourse as $eCourse) {

				$h .= '<div class="util-table-row">';
					$h .= '<div>'.self::getCoverPlay($eCourse).'</div>';
					$h .= '<div>';
						$h .= '<a href="'.self::urlEdition($eCourse).'"><b>'.encode($eCourse['name']).'</b></a>';

						// Ce que la formation n'a pas encore ne laisse pas de trace : une ligne à trous
						// se lirait comme une ligne mal rendue.
						$context = array_filter([
							$eCourse['theme']->empty() ? NULL : encode($eCourse['theme']['name']),
							$eCourse['level']->empty() ? NULL : encode($eCourse['level']['name']),
							p("{value} module", "{value} modules", $eCourse['chapters'])
						]);

						$h .= '<div>';
							$h .= self::getDraftBadge($eCourse);
							$h .= '<span class="util-annotation">'.implode(' · ', $context).'</span>';
						$h .= '</div>';
					$h .= '</div>';
					$h .= '<div class="hide-xs-down">'.self::getSharedTo($eCourse['cShare']).'</div>';
					$h .= '<div class="text-end hide-xs-down">'.$eCourse['readers'].'</div>';
					$h .= '<div>'.$this->getActions($eCourse).'</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le tableau des formations d'un réseau. Le type se lit sur la ligne du nom, à toutes les largeurs,
	 * et non en colonne : la colonne ne disait rien que la marque et le filtre au-dessus de la liste
	 * ne disent déjà, et elle prenait sa place au nom (contre-recette du 28/09, 158 px au lieu de 281
	 * à 1400 px).
	 * Le visuel ouvre chaque ligne, comme dans les listes de l'équipe et d'un groupe, et reste jusqu'au
	 * téléphone. Une formation en ligne n'a pas de date, et laisse la cellule de la prochaine
	 * date vide.
	 *
	 * Sur la ligne du nom, « Brouillon » s'il y a lieu puis le type ; la thématique, que le visuel porte
	 * déjà, n'y est plus redite (décidé le 2026-10-27). La colonne Diffusion, juste après le nom, dit
	 * qui voit la formation, dans l'ordre des decks de son onglet, et y mène (`getNetworkDiffusion()`).
	 * Sous 992 px, elle passe sous le nom, sa piste prenant sinon presque toute la largeur du nom.
	 *
	 * Cette liste ne dit pas le niveau, retiré sur demande le 02/10. Le retrait ne s'étend
	 * ni à la liste d'un groupe de formation ni à l'administration du catalogue, qui le disent encore.
	 *
	 * « À confirmer » ajoute une piste à la grille, que porte `learning-table-network-requested`.
	 *
	 * Sous 768 px, chaque formation est un rang qui ouvre son édition, comme une date de l'onglet
	 * voisin : le visuel, le nom et le chevron, puis la prochaine date, les demandes et les lecteurs
	 * quand ils ne sont pas nuls, chacun sous le nom de sa colonne. La roue part avec le bureau : ses
	 * gestes sont ceux de la roue de l'édition (`getEditionHead()`). L'état d'un chiffre (`$state`)
	 * réduit la liste au téléphone seulement : le bureau ne montre pas les chiffres, et une liste
	 * réduite sans rien qui le dise s'y lirait comme la liste entière.
	 *
	 * Les leçons et les lecteurs ne concernent qu'une formation en ligne : leurs colonnes n'existent
	 * que dans un réseau qui en a une (`$withOnline`, compté avant le filtre comme les demandes, pour
	 * qu'elles ne paraissent ni ne disparaissent d'un onglet à l'autre), et une formation à dates y
	 * laisse ses cellules vides. Sans elles, la grille est `-dated`, ou `-dated-requested`. La prochaine date, de
	 * même, n'existe que dans un réseau qui a une formation à dates (`$withDated`) : sans elle, la
	 * grille est `-online`, ou celle de base avec « À confirmer », qui a autant de pistes.
	 */
	protected function getNetworkTable(\Collection $cCourse, bool $withRequested, bool $withOnline, bool $withDated, ?string $state): string {

		if($withOnline === FALSE) {
			$grid = $withRequested ? ' learning-table-network-dated-requested' : ' learning-table-network-dated';
		} else if($withDated) {
			$grid = $withRequested ? ' learning-table-network-requested' : '';
		} else {
			$grid = $withRequested ? '' : ' learning-table-network-online';
		}

		$h = '<div class="util-table util-table-even util-table-hover util-table-stack util-table-stack-compact util-list-cards learning-table-network'.$grid.'">';

			$h .= '<div class="util-table-head">';
				$h .= '<div></div>';
				$h .= '<div>'.s("Formation").'</div>';
				$h .= '<div class="hide-md-down">'.s("Diffusion").'</div>';
				if($withDated) {
					$h .= '<div class="hide-xs-down">'.s("Prochaine date").'</div>';
				}
				if($withRequested) {
					$h .= '<div class="text-end hide-xs-down">'.s("À confirmer").'</div>';
				}
				if($withOnline) {
					$h .= '<div class="text-end hide-lg-down">'.s("Leçons").'</div>';
					$h .= '<div class="text-end hide-xs-down">'.s("Lecteurs").'</div>';
				}
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($cCourse as $eCourse) {

				if($eCourse->isDated() and $eCourse['dateNext'] !== NULL) {
					$dateNext = \util\DateUi::textual($eCourse['dateNext'], \util\DateUi::DAY_MONTH);
					$dates = p("{value} date à venir", "{value} dates à venir", $eCourse['dates']);
				} else {
					$dateNext = NULL;
					$dates = NULL;
				}

				$diffusion = self::getNetworkDiffusion($eCourse);
				$hidden = ($state !== NULL and $eCourse->isInState($state) === FALSE);

				$h .= '<div class="util-table-row util-table-row-open'.($hidden ? ' hide-sm-down' : '').'">';

					$h .= '<div class="util-table-stack-lead-cell">'.self::getCoverPlay($eCourse).'</div>';

					$h .= '<div>';
						$marks = '<span class="learning-table-network-type">'.self::getDraftBadge($eCourse).self::getTypePicto($eCourse['type']).'</span>';
						$h .= '<a href="'.self::urlEdition($eCourse).'" class="learning-table-network-name"><b>'.self::getNameWithMarks($eCourse, $marks).'</b></a>';
						if($eCourse['status'] === Course::PUBLISHED) {
							$h .= '<div class="util-annotation hide-lg-up">'.$diffusion.'</div>';
						}
					$h .= '</div>';

					$h .= '<div class="hide-md-down">'.$diffusion.'</div>';

					// Une formation en ligne n'a pas de date, sa cellule reste vide.
					if($withDated) {
						$h .= '<div'.($eCourse->isDated() ? '' : ' class="hide-sm-down"').'>';
							if($dateNext !== NULL) {
								$h .= $dateNext;
								$h .= '<div class="util-annotation util-annotation-inline-sm-down">'.$dates.'</div>';
							} else if($eCourse->isDated()) {
								$h .= '<span class="util-empty">'.s("Aucune date à venir").'</span>';
							}
						$h .= '</div>';
					}

					if($withRequested) {
						$h .= '<div class="text-end'.($eCourse['requested'] === 0 ? ' hide-sm-down' : '').'" data-label="'.s("À confirmer").'">';
							if($eCourse->isDated() or $eCourse['requested'] === 0) {
								$h .= $eCourse['requested'];
							} else {
								$h .= self::getRequestedTrack($eCourse, (string)$eCourse['requested']);
							}
						$h .= '</div>';
					}
					if($withOnline) {
						$h .= '<div class="text-end hide-lg-down">'.($eCourse->isDated() ? '' : $eCourse['lessons']).'</div>';
						$h .= '<div class="text-end'.(($eCourse->isDated() or $eCourse['readers'] === 0) ? ' hide-sm-down' : '').'" data-label="'.s("Lecteurs").'">'.($eCourse->isDated() ? '' : $eCourse['readers']).'</div>';
					}
					// Le chevron du rang, sans jumeau : au bureau, le nom ouvre la même édition, et le CSS ne tire
					// pas d'un lien de cellule celui qui couvre le rang (`util-table-row-open`).
					$h .= '<div class="util-table-stack-action hide-md-up"><a href="'.self::urlEdition($eCourse).'">'.\Asset::icon('chevron-right').'</a></div>';
					$h .= '<div class="hide-sm-down">'.$this->getActions($eCourse).'</div>';

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le nom d'une formation suivi de ses marques sur sa ligne, dans les tableaux d'un groupe. CSS
	 * ménage une coupure devant un bloc en ligne, comme une pastille, même derrière une espace
	 * insécable : seul un conteneur insécable garde les marques avec le dernier mot du nom, le reste
	 * du nom restant sécable.
	 */
	public static function getNameWithMarks(Course $eCourse, string $marks): string {

		$words = explode(' ', $eCourse['name']);
		$last = array_pop($words);

		$h = ($words === []) ? '' : encode(implode(' ', $words)).' ';
		$h .= '<span class="util-unit">'.encode($last).$marks.'</span>';

		return $h;

	}

	/**
	 * « Brouillon » en tête des marques d'une formation, dans les tableaux d'un groupe, suivi de
	 * l'espace qui l'en sépare. Une formation publiée ne le dit pas : c'est l'état attendu.
	 */
	public static function getDraftBadge(Course $eCourse): string {

		if($eCourse['status'] !== Course::DRAFT) {
			return '';
		}

		return self::getStatus($eCourse).' ';

	}

	/**
	 * La colonne Diffusion d'une formation de réseau : les publics qu'elle atteint, « Page
	 * publique » une fois publiée, puis « Membres » quand ils la voient, en ligne ou avec une date à
	 * venir (`ShareLib::getNetworkCoursesByUser()`), et « Catalogue » une fois acceptée, en lien vers son onglet Diffusion, puis la marque du catalogue pour ce qui attend une
	 * réponse ou une correction (`CatalogUi::getBadge()`). Un brouillon ne touche personne : la cellule
	 * reste vide, sa marque « Brouillon » suivant le nom.
	 */
	private static function getNetworkDiffusion(Course $eCourse): string {

		$eCourse->expects(['catalogBadge']);

		if($eCourse['status'] === Course::DRAFT) {
			return '';
		}

		$publics = [s("Page publique")];

		if($eCourse->isDated() === FALSE or $eCourse['hasDateUpcoming']) {
			$publics[] = s("Membres");
		}

		if($eCourse['catalogBadge'] === Course::ACCEPTED) {
			$publics[] = s("Catalogue");
		}

		return '<a href="'.CatalogUi::urlCourse($eCourse).'">'.implode(' · ', $publics).'</a> '.CatalogUi::getBadge($eCourse);

	}

	/**
	 * À qui une formation d'un groupe de formation est ouverte, dans son tableau : le nom de la
	 * promotion quand il n'y en a qu'une, le nombre au-delà, pour que la colonne garde la largeur
	 * d'un nom. Un groupe de formation ne partage qu'à ses promotions (`Share::SECTION`).
	 */
	private static function getSharedTo(\Collection $cShare): string {

		if($cShare->empty()) {
			return \util\TextUi::none();
		}

		if($cShare->count() === 1) {
			return encode($cShare->first()['section']['name']);
		}

		return p("{value} promotion", "{value} promotions", $cShare->count());

	}

	/**
	 * La tête de l'onglet « Formations », dans la bande de l'écran : les avis du groupe en barre avec
	 * la roue, puis la création d'une formation. Les prochaines dates d'un réseau sont un onglet
	 * (`getCommunityTabs()`), sous cette tête commune à ses trois onglets. La roue porte
	 * les encadrants du groupe, que toute son équipe ouvre, et pour qui gère un réseau les réglages de
	 * ses inscriptions et l'intégration de sa page publique.
	 * Le type d'une formation de réseau se choisit dans le parcours de création, à sa première étape.
	 * Ces gestes ne s'affichent qu'au-dessus d'une liste : un groupe sans formation a pour onglet le
	 * parcours lui-même.
	 */
	public static function getCommunityTitle(\structure\Structure $eStructure, int $reviewsNew): string {

		$items = '<a href="'.SupervisorUi::urlCommunity($eStructure).'" class="dropdown-item">'.s("Encadrants").'</a>';
		if($eStructure->isNetwork()) {
			$items .= '<a href="'.EnrollmentQuestionUi::urlCommunity($eStructure, EnrollmentQuestion::ENROLLMENT).'" class="dropdown-item">'.s("Questions d'inscription").'</a>';
			$items .= '<a href="'.EnrollmentQuestionUi::urlCommunity($eStructure, EnrollmentQuestion::SURVEY).'" class="dropdown-item">'.s("Questionnaire de satisfaction").'</a>';
			$items .= '<a href="'.SurveyResponseUi::urlCommunity($eStructure).'" class="dropdown-item">'.s("Réponses aux questionnaires").'</a>';
		}
		if(
			$eStructure->isNetwork() and
			$eStructure->canManage()
		) {
			$items .= '<a href="/learning/community:updateEnrollment?id='.$eStructure['id'].'" class="dropdown-item">'.s("Réglages des inscriptions").'</a>';
			$items .= '<a href="'.DateEnrollmentUi::urlIntegration($eStructure).'" class="dropdown-item">'.s("Intégrer sur votre site").'</a>';
		}

		$settings = \main\DesignUi::getGear($items);

		return \main\DesignUi::getPageHeader(
			s("Formations"),
			tools: ReviewUi::getInboxButton($eStructure, $reviewsNew),
			create: \main\DesignUi::getCreateButton('/learning/course:create?community='.$eStructure['id'], s("Nouvelle formation")),
			settings: $settings
		);

	}

	/**
	 * Les onglets de la bande des formations d'un réseau, chez l'équipe : toutes ses formations, ses
	 * prochaines dates avec leur nombre, et les dernières inscriptions reçues. Chaque onglet est une
	 * page, que l'adresse retient. Toutes n'a pas de compteur : le filtre des types, juste dessous,
	 * porte celui de chaque type. Un groupe qui n'est pas un réseau ne date pas ses formations, et
	 * n'a pas d'onglets.
	 */
	public static function getCommunityTabs(\structure\Structure $eStructure, string $tab, int $datesUpcoming): string {

		if($eStructure->isNetwork() === FALSE) {
			return '';
		}

		$item = fn(string $option, string $url, string $label): string => '<a href="'.$url.'" class="tab-item'.($option === $tab ? ' selected' : '').'"><span class="tab-item-name">'.$label.'</span></a>';

		$h = $item('all', '/groupe/'.$eStructure['id'].'/formations', s("Toutes"));
		$h .= $item('dates', DateUpcomingUi::url($eStructure), s("Dates").($datesUpcoming > 0 ? ' '.\main\DesignUi::getCounter($datesUpcoming) : ''));
		$h .= $item('last', DateEnrollmentLastUi::url($eStructure), s("Dernières inscriptions"));

		return $h;

	}

	/**
	 * Les types que le filtre d'une liste de réseau propose, chez l'équipe comme chez le membre :
	 * ceux qui ont des formations, et celui que l'adresse retient même s'il n'en a pas.
	 */
	protected static function getTypesShown(array $types, ?string $type): array {

		return array_values(array_filter(
			[Course::ONSITE, Course::REMOTE, Course::MIXED, Course::ONLINE],
			fn(string $typeOption) => ($types[$typeOption] > 0 or $typeOption === $type)
		));

	}

	public static function urlCreate(\structure\Structure $eStructure, string $type): string {
		return '/learning/course:create?community='.$eStructure['id'].'&type='.$type;
	}

	protected static function getCreateTitle(string $type): string {

		return match($type) {
			Course::ONSITE => s("Nouvelle formation en présentiel"),
			Course::REMOTE => s("Nouvelle formation en visio"),
			Course::ONLINE => s("Nouvelle formation en ligne"),
		};

	}

	/**
	 * Le filtre « Type » des formations d'un réseau, à l'adresse de la liste, chez l'équipe comme
	 * chez le membre. Il se montre quand la liste a plusieurs types, et dès que l'adresse en retient
	 * un, même seul : c'est par lui qu'on revient à « Toutes ».
	 */
	public static function getCommunityTypeFilter(\structure\Structure $eStructure, array $types, ?string $type): string {

		if(count(array_filter($types)) <= 1 and $type === NULL) {
			return '';
		}

		$url = '/groupe/'.$eStructure['id'].'/formations';

		return self::getTypeFilter($types, $type, fn(?string $option) => ['href' => $url.($option === NULL ? '' : '?type='.$option)], afterTabAll: TRUE);

	}

	/**
	 * Les chiffres en tête d'une liste de l'équipe d'un réseau au téléphone, l'état le plus urgent
	 * d'abord : `$figures` les donne dans cet ordre, chacun sous son état, avec sa valeur et son
	 * libellé. Chacun filtre la liste par son état (`$link`), et le chiffre choisi la rend entière.
	 * Un chiffre nul ne s'écrit pas. Au bureau, les colonnes de la liste disent les mêmes comptes.
	 */
	public static function getStateFigures(array $figures, ?string $state, \Closure $link): string {

		$items = [];

		foreach($figures as $figureState => [$value, $label]) {

			if($value === 0) {
				continue;
			}

			$selected = ($figureState === $state);

			$items[] = \main\DesignUi::getFiguresLineItem((string)$value, $label, $link($selected ? NULL : $figureState), $selected ? 'selected' : '');

		}

		if($items === []) {
			return '';
		}

		// Sans jumeau : au bureau, les colonnes disent les mêmes comptes, et le CSS ne fait pas d'une colonne un total.
		return \main\DesignUi::getFiguresLine($items, 'hide-md-up mb-1');

	}

	/**
	 * Les chiffres des formations d'un réseau (`CourseLib::countByState()`), dont les liens gardent
	 * le type retenu par le filtre.
	 */
	public static function getCommunityStateFigures(\structure\Structure $eStructure, array $states, ?string $state, ?string $type): string {

		$url = '/groupe/'.$eStructure['id'].'/formations';

		return self::getStateFigures([
			CourseLib::STATE_REQUESTED => [$states[CourseLib::STATE_REQUESTED], p("inscription à confirmer", "inscriptions à confirmer", $states[CourseLib::STATE_REQUESTED])],
			CourseLib::STATE_DRAFT => [$states[CourseLib::STATE_DRAFT], p("brouillon", "brouillons", $states[CourseLib::STATE_DRAFT])],
			CourseLib::STATE_UNDATED => [$states[CourseLib::STATE_UNDATED], s("sans date à venir")],
		], $state, function(?string $option) use($url, $type): string {
			$query = http_build_query(array_filter(['type' => $type, 'state' => $option]));
			return $url.($query === '' ? '' : '?'.$query);
		});

	}

	/**
	 * Le filtre « Type » d'une liste de formations de réseau : « Toutes », puis un jeton par type de
	 * `getTypesShown()`, chacun avec son compte. `$types` compte toute la liste, quel que soit le
	 * type retenu. `$link` rend les attributs qui mènent à une option, `NULL` pour « Toutes ».
	 *
	 * Sous l'onglet « Toutes » de la console d'un réseau (`$afterTabAll`), l'option « Toutes » choisie
	 * ne paraît pas au téléphone, où le même mot se lirait deux fois de suite pour deux choses
	 * différentes ; elle revient dès qu'un type est choisi, pour en sortir.
	 */
	public static function getTypeFilter(array $types, ?string $type, \Closure $link, bool $afterTabAll = FALSE): string {

		$option = function(?string $option, string $label, int $count) use($type, $link, $afterTabAll): string {

			$selected = ($option === $type);
			$hidden = ($afterTabAll and $selected and $option === NULL);

			return \main\DesignUi::getFilterOption($label, $link($option), $selected, $count > 0 ? (string)$count : NULL, $selected ? 'solid' : '', $hidden ? 'hide-sm-down' : '');

		};

		$h = $option(NULL, s("Toutes"), array_sum($types));

		foreach(self::getTypesShown($types, $type) as $typeOption) {
			$h .= $option($typeOption, self::getTypeIcons($typeOption).'&nbsp;'.self::p('type')->values[$typeOption], $types[$typeOption]);
		}

		return \main\DesignUi::getFilters(\main\DesignUi::getFilter(self::p('type')->label, \main\DesignUi::getFilterOptions($h)), 'learning-filters mb-2');

	}

	/**
	 * La tête de l'éditeur, la même sous les deux gabarits : l'en-tête d'écran du socle, avec le
	 * visuel de la formation en logo, ou l'aplat de sa thématique, comme dans les listes. Le
	 * disque de retour précède le titre et ramène à la liste d'où la formation s'édite, celle du groupe
	 * ou celle de l'équipe (retour du 01/10, remarque 24). L'état ne passe pas par `state`
	 * mais ouvre la ligne de contexte (avis ui du 30/09), qu'il partage avec la seule marque du type
	 * (`getEditionContext()`) : les deux pastilles tiennent sur un rang quelle que soit la longueur du
	 * titre, là où `state` les aurait séparées sur deux rangs. Le Bilan y pose sa période, à côté du
	 * titre (`$season`), parce qu'elle gouverne tout l'écran (décision du 23/10).
	 */
	public function getEditionHead(Course $eCourse, string $season = '', string $origin = ''): string {

		return \main\DesignUi::getPageHeader(
			encode($eCourse['name']),
			context: $this->getEditionContext($eCourse),
			logo: self::getCover($eCourse, 'learning-cover-md'),
			back: self::urlList($eCourse, $origin),
			create: $this->getEditionCreate($eCourse),
			settings: $this->getActions($eCourse),
			season: $season,
			// Le surtitre ne paraît que sous la tête du groupe : une formation d'équipe s'édite sous
			// l'administration, où le retour reste le disque posé devant la couverture.
			backLabel: $eCourse->isTeam() ? '' : s("Formations")
		);

	}

	/**
	 * Sous le titre, les deux marques seules : l'état et, pour un réseau, le pictogramme du type
	 * (décidé le 2026-10-23, « Ne garde que les deux badges »). La tête est celle de tous les onglets et du Bilan :
	 * ce qui décrit la formation est rappelé par la Fiche technique (`getEditionPresentation()`).
	 */
	public function getEditionContext(Course $eCourse): string {

		return '<span class="learning-course-edition-marks">'.self::getStatus($eCourse).' '.self::getTypeBadge($eCourse, picto: TRUE).'</span>';

	}

	/**
	 * Ce qui situe la formation, en tête de la Fiche technique : sa présentation, son niveau, sa
	 * thématique et sa sous-thématique, son origine, à quelles promotions elle est ouverte et, en ligne, combien de lecteurs l'ont commencée et combien
	 * attendent d'être confirmés. Une formation à dates se suit à ses dates, sous l'onglet
	 * Dates, pas à son rythme. Le bloc a son titre et son « Modifier », comme les sections qui le
	 * suivent : le panneau de la présentation, où se règlent le nom, le résumé, le niveau et la
	 * thématique, n'a pas d'autre porte depuis que la roue ne le propose plus (décidé le 2026-12-10).
	 * L'ouverture garde son propre panneau. Le titre ouvre l'onglet, sans marge haute
	 * (`getEditionTabs()`). Un réseau n'a pas de ligne Ouverture : son annonce aux membres vit dans l'onglet Diffusion.
	 * Comme la table qui suit, le bloc dit la présentation et le classement manquants, ce qui reste à
	 * écrire ; l'origine, l'ouverture et le suivi n'ont pas de ligne quand ils n'ont rien à dire.
	 * Le suivi n'existe pas pour une formation de l'équipe (`Course::acceptTrack()`) : ses lecteurs
	 * ne se comptent pas ici.
	 */
	public function getEditionPresentation(Course $eCourse): string {

		$empty = '<span class="util-empty">'.s("Non renseigné").'</span>';

		$h = \main\DesignUi::getTitle('h3', s("Présentation"), '<div><a href="/learning/course:updateSettings?id='.$eCourse['id'].'" class="btn btn-outline-primary">'.\Asset::icon('pencil').' '.s("Modifier").'</a></div>');

		$h .= '<div class="util-block">';
			$h .= '<dl class="util-presentation util-presentation-2">';

				// La présentation prend tout le rang, en premier : une rangée large ne s'ouvre qu'en début
				// de rang, et les lignes qui la suivent ne paraissent pas toutes.
				$h .= '<dt>'.self::p('summary')->label.'</dt>';
				$h .= '<dd class="util-presentation-fill">'.($eCourse['summary'] === NULL ? $empty : encode($eCourse['summary'])).'</dd>';

				$h .= '<dt>'.self::p('level')->label.'</dt>';
				$h .= '<dd>'.(self::getLevel($eCourse) ?? $empty).'</dd>';

				$h .= '<dt>'.self::p('theme')->label.'</dt>';
				$h .= '<dd>'.($eCourse['theme']->empty() ? $empty : encode($eCourse['theme']['name'])).'</dd>';

				$h .= '<dt>'.self::p('subtheme')->label.'</dt>';
				$h .= '<dd>'.(self::getSubtheme($eCourse) ?? $empty).'</dd>';

				$origin = self::getOrigin($eCourse);

				if($origin !== NULL) {
					$h .= '<dt>'.s("Origine").'</dt>';
					$h .= '<dd>'.$origin.'</dd>';
				}

				$shared = self::getSharedSummary($eCourse);

				if($shared !== NULL) {
					$h .= '<dt>'.s("Ouverture").'</dt>';
					$h .= '<dd>'.$shared.'</dd>';
				}

				if(
					$eCourse->isDated() === FALSE and
					$eCourse->acceptTrack()
				) {

					$eCourse->expects(['readers', 'requested']);

					$h .= '<dt>'.s("Suivi").'</dt>';
					$h .= '<dd>'.implode(' · ', array_filter([self::getEditionReaders($eCourse), self::getEditionRequested($eCourse)])).'</dd>';

				}

			$h .= '</dl>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les demandes d'inscription qui attendent l'équipe, que rien ne signale tant qu'il n'y en a
	 * pas. Une formation à dates les compte à chacune de ses dates, sous l'onglet Dates.
	 */
	private static function getEditionRequested(Course $eCourse): ?string {

		$requested = $eCourse['requested'];

		if($requested === 0) {
			return NULL;
		}

		return self::getRequestedTrack($eCourse, s("{value}&nbsp;à confirmer", $requested));

	}

	/**
	 * Les demandes d'une formation en ligne se confirment en tête de son suivi : leur compte y mène
	 * sous la même condition que le nombre de lecteurs, et reste du texte sinon.
	 */
	private static function getRequestedTrack(Course $eCourse, string $label): string {

		if($eCourse->assertTrack()) {
			return '<a href="'.ProgressUi::urlTrack($eCourse).'">'.$label.'</a>';
		}

		return $label;

	}

	private static function getEditionReaders(Course $eCourse): string {

		$readers = p("{value}&nbsp;lecteur", "{value}&nbsp;lecteurs", $eCourse['readers']);

		if($eCourse->assertTrack()) {
			return '<a href="'.ProgressUi::urlTrack($eCourse).'">'.$readers.'</a>';
		}

		return $readers;

	}

	/**
	 * À quelles promotions une formation de groupe de formation est ouverte, dit en tête de la Fiche
	 * technique (`getEditionPresentation()`), le bouton « Ouvrir à une promotion » de l'en-tête étant
	 * le geste qui le change. L'ouverture est rangée derrière ce bouton : sans la ligne, l'auteur ne
	 * sait pas qu'une formation publiée n'est encore ouverte à personne.
	 *
	 * Une formation de l'équipe n'a pas de partage, c'est un catalogue : rien, et `cShare` n'est pas
	 * lu. Une formation de réseau non plus : son partage ne lui ouvre aucune lecture, il l'annonce aux
	 * membres, ce que dit l'onglet Diffusion. Un brouillon non plus : il garde les partages d'avant sa
	 * dépublication, mais seuls ses auteurs le voient, et la marque « Brouillon » le dit juste avant.
	 * « Pas encore ouverte » suit la condition du bouton (`Course::acceptShareAudience()`) et ouvre le
	 * même panneau. Sans elle, un groupe sans promotion ne lit rien, un état qu'il ne peut pas
	 * défaire. L'ouverture d'un groupe n'est dite que si tous ses partages ont la même période, un
	 * groupe réglant la sienne par promotion.
	 */
	private static function getSharedSummary(Course $eCourse): ?string {

		if(
			$eCourse->isTeam() or
			$eCourse->isNetwork() or
			$eCourse['status'] === Course::DRAFT
		) {
			return NULL;
		}

		$cShare = $eCourse['cShare'];

		if($cShare->empty()) {

			if($eCourse->acceptShareAudience()) {
				return '<a href="/learning/course:share?id='.$eCourse['id'].'">'.s("Pas encore ouverte").'</a>';
			}

			return NULL;

		}

		$eShareFirst = $cShare->first();
		$periods = [];

		foreach($cShare as $eShare) {
			$periods[$eShare['opensAt'].'|'.$eShare['dueAt']] = TRUE;
		}

		$audience = ($cShare->count() === 1)
			? encode($eShareFirst['section']['name'])
			: p("{value} promotion", "{value} promotions", $cShare->count());

		if(count($periods) > 1) {
			return s("Ouverte à {audience}", ['audience' => $audience]);
		}

		$opensAt = \util\DateUi::numeric($eShareFirst['opensAt'], \util\DateUi::DATE);
		$dueAt = ($eShareFirst['dueAt'] === NULL) ? NULL : \util\DateUi::numeric($eShareFirst['dueAt'], \util\DateUi::DATE);

		if($eShareFirst->isOpen() === FALSE) {

			return ($dueAt === NULL)
				? s("Ouverte à {audience} à partir du&nbsp;{opensAt}", ['audience' => $audience, 'opensAt' => $opensAt])
				: s("Ouverte à {audience} du&nbsp;{opensAt} au&nbsp;{dueAt}", ['audience' => $audience, 'opensAt' => $opensAt, 'dueAt' => $dueAt]);

		}

		if($dueAt === NULL) {
			return s("Ouverte à {audience}", ['audience' => $audience]);
		}

		return $eShareFirst->acceptProgress()
			? s("Ouverte à {audience} jusqu'au&nbsp;{dueAt}", ['audience' => $audience, 'dueAt' => $dueAt])
			: s("Ouverte à {audience}, échéance passée le&nbsp;{dueAt}", ['audience' => $audience, 'dueAt' => $dueAt]);

	}

	/**
	 * Les gestes qui font avancer la formation, à gauche de la roue dans l'en-tête de l'éditeur. Un
	 * seul geste plein : « Publier » en brouillon, « Ouvrir à une promotion » quand il est proposé,
	 * les deux ne coexistant jamais (l'ouverture demande une formation publiée). Un groupe ouvre
	 * encore à une promotion de plus. Un réseau n'a pas ce bouton : son annonce aux membres a pour
	 * seule porte l'onglet Diffusion, où elle est le geste plein tant qu'elle reste à faire
	 * (`Course::isAnnouncePending()`). La roue, à côté, est celle des listes
	 * (`getActions()`), un réglage et jamais ce qui fait avancer l'écran : elle reste en contour,
	 * même seule. Ce qui ne se fait pas tous les jours, dont la dépublication, vit sous elle. Le
	 * suivi des stagiaires a deux accès : le nombre de lecteurs de la ligne Suivi de la Fiche
	 * technique, et l'entrée de la roue, seul libellé qui se lit au doigt. L'interrupteur des
	 * inscriptions, un réglage lui aussi, se montre tant que la formation en prend
	 * (`getEnrollmentSwitch()`).
	 */
	private function getEditionCreate(Course $eCourse): string {

		$h = '';

		if($eCourse['status'] === Course::DRAFT) {
			$h .= '<a href="/learning/course:publish?id='.$eCourse['id'].'" class="btn btn-secondary">'.s("Publier").'</a>';
		}

		if(
			$eCourse->isNetwork() === FALSE and
			$eCourse->acceptShareAudience()
		) {
			$h .= '<a href="/learning/course:share?id='.$eCourse['id'].'" class="btn btn-secondary">'.\Asset::icon('people-fill').' '.s("Ouvrir à une promotion").'</a>';
		}

		if($eCourse->assertUpdateEnrollmentPaused()) {
			$h .= self::getEnrollmentSwitch($eCourse);
		}

		return $h;

	}

	/**
	 * Mettre en pause les nouvelles inscriptions de la formation et de toutes ses dates, puis les
	 * rouvrir, d'un geste appliqué tout de suite : celles déjà reçues continuent, rien ne s'efface.
	 */
	public static function getEnrollmentSwitch(Course $eCourse): string {

		$paused = $eCourse->isEnrollmentPaused();

		return \util\TextUi::switch([
			'id' => 'learning-course-enrollment-'.$eCourse['id'],
			'data-ajax' => '/learning/course:doUpdateEnrollmentPaused',
			'post-id' => $eCourse['id'],
			'post-enrollment-paused' => $paused ? 0 : 1
		], $paused === FALSE, s("Inscriptions ouvertes"), s("Inscriptions en pause"));

	}

	/**
	 * Le corps de l'éditeur, en onglets : les dates et l'organisation d'une formation à dates, les
	 * leçons, la fiche technique et les encadrants, venus de la roue en dernier (retour du
	 * 30/09, point 5), puis la diffusion d'une formation en ligne, qui était une page à part (retour
	 * du 03/10, point 5) ; celle d'une formation à dates est une section de l'organisation
	 * (05/11).
	 * Chaque onglet est une page, à son adresse (`?tab=`), pour que le navigateur garde l'historique
	 * de l'un à l'autre (retour du 05/11) : la page ne prépare que l'onglet demandé
	 * (`$tab`), et l'écran ne rend que son panneau. Sans onglet demandé, l'éditeur s'ouvre sur le
	 * premier, les dates pour une formation à dates, les leçons sinon. La diffusion n'existe que
	 * pour une formation de réseau, quel que soit son type : la page en décide (`$withDiffusion`, par
	 * `acceptDiffusion()`).
	 */
	public function getEdition(Course $eCourse, \Collection $cChapter, \Collection $cDate = new \Collection(), \Collection $cStaff = new \Collection(), string $tab = '', bool $withDiffusion = FALSE): string {

		$edition = $this->getEditionTabs($eCourse, $cChapter, $cDate, $cStaff, $tab, $withDiffusion);

		$h = '<div class="tabs tabs-h tabs-h-fold">';
			$h .= '<div class="tabs-item">'.$edition['items'].'</div>';
			$h .= $edition['panel'];
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les onglets de l'éditeur en deux morceaux : la rangée et le panneau de l'onglet demandé. Sous un
	 * groupe, la rangée est dans la bande de l'écran (`MastheadTemplate::$mainTabs`) ; `getEdition()`
	 * les assemble pour l'équipe.
	 * La section qui ouvre un onglet ne porte pas de `mt-2`, que portent les suivantes : elle se pose
	 * sous la rangée à la même distance qu'une page d'un groupe sous la sienne (05/11, alignée sur les
	 * relevés de prix). Ce sont `DateUi::getEditionSection()`, `getEditionExternal()`,
	 * `getEditionLessons()`, `getEditionPresentation()`, `StaffUi::getEditionSection()` et
	 * `CatalogUi::getCourse()`.
	 */
	public function getEditionTabs(Course $eCourse, \Collection $cChapter, \Collection $cDate = new \Collection(), \Collection $cStaff = new \Collection(), string $tab = '', bool $withDiffusion = FALSE, string $origin = ''): array {

		$names = self::getEditionNames($eCourse, $withDiffusion);

		if($tab === '') {
			$tab = $names[0];
		}

		$panel = match($tab) {
			'dates' => new DateUi()->getEditionSection($eCourse, $cDate, $origin),
			'organisation' => $this->getEditionExternal($eCourse).$this->getEditionPrice($eCourse).$this->getEditionCourseOnline($eCourse).($withDiffusion ? $this->getEditionDiffusion($eCourse) : '').$this->getEditionQuestions($eCourse),
			'lessons' => $this->getEditionLessons($eCourse, $cChapter),
			'details' => $this->getEditionPresentation($eCourse).$this->getEditionDetails($eCourse).$this->getEditionChecks($eCourse).($tab === self::getEditionEnrollmentTab($eCourse) ? $this->getEditionPrice($eCourse).$this->getEditionQuestions($eCourse) : ''),
			'staff' => new StaffUi()->getEditionSection($eCourse, $cStaff),
			'diffusion' => new CatalogUi()->getCourse($eCourse),
		};

		return [
			'items' => $this->getEditionItems($eCourse, $withDiffusion, $tab, $origin),
			'panel' => '<div class="tab-panel selected">'.$panel.'</div>'
		];

	}

	/**
	 * La rangée des onglets vue du Bilan (`usage`) ou du suivi des stagiaires (`track`), pages à part
	 * comme chacun d'eux, où leur onglet est le choisi. `$selected` peut aussi nommer un onglet de
	 * l'éditeur (`getEditionLabels()`), qui paraît alors choisi.
	 */
	public function getEditionLinks(Course $eCourse, bool $withDiffusion, string $selected): string {
		return $this->getEditionItems($eCourse, $withDiffusion, $selected);
	}

	/**
	 * La rangée des onglets, chacun un lien vers sa page, que la navigation pousse dans l'historique :
	 * `Lime.Tab` ne touche pas à une rangée sans `data-tab`. `$selected` est l'onglet de la page,
	 * `track` pour le suivi, `usage` pour le Bilan. Chaque onglet garde l'origine de l'éditeur (`ORIGINS`), qui ne paraît
	 * pas sur le Bilan : une formation venue de Dates est à dates, et n'en a pas.
	 */
	protected function getEditionItems(Course $eCourse, bool $withDiffusion, string $selected, string $origin = ''): string {

		$items = '';

		foreach($this->getEditionLabels($eCourse, $withDiffusion) as $name => $label) {
			$items .= '<a href="'.self::urlEdition($eCourse).'?tab='.$name.($origin === '' ? '' : '&origin='.$origin).'" class="tab-item'.($name === $selected ? ' selected' : '').'">'.$label.'</a>';
		}

		$items .= $this->getEditionTrackTab($eCourse, $selected === 'track');
		$items .= $this->getEditionUsageTab($eCourse, $selected === 'usage');

		return $items;

	}

	/**
	 * L'onglet de l'éditeur qui porte le prix et les questions d'inscription : l'organisation d'une
	 * formation à dates, la fiche technique des autres.
	 */
	public static function getEditionEnrollmentTab(Course $eCourse): string {
		return $eCourse->isDated() ? 'organisation' : 'details';
	}

	/**
	 * Les onglets qui existent pour la formation, dans l'ordre de `EDITION_TABS`. Les dates et
	 * l'organisation n'existent que pour une formation à dates, la diffusion que pour une formation
	 * de réseau, ce que la page décide (`$withDiffusion`, par `acceptDiffusion()`), et en onglet que
	 * pour une formation en ligne : celle d'une formation à dates est une section de l'organisation. La page y lit l'onglet qu'elle
	 * prépare, le premier quand l'adresse n'en demande aucun qui existe.
	 *
	 * @return list<string>
	 */
	public static function getEditionNames(Course $eCourse, bool $withDiffusion): array {

		return array_values(array_filter(self::EDITION_TABS, fn(string $name) => match($name) {
			'dates', 'organisation' => $eCourse->isDated(),
			'diffusion' => ($withDiffusion and $eCourse->isDated() === FALSE),
			'lessons', 'details', 'staff' => TRUE
		}));

	}

	/**
	 * Les onglets qui existent pour la formation, sous leur libellé.
	 */
	protected function getEditionLabels(Course $eCourse, bool $withDiffusion): array {

		$tabs = [];

		foreach(self::getEditionNames($eCourse, $withDiffusion) as $name) {

			$tabs[$name] = match($name) {
				'dates' => s("Dates"),
				'organisation' => s("Organisation"),
				'lessons' => s("Leçons"),
				'details' => self::getDetailsWording()['title'],
				'staff' => s("Encadrants"),
				'diffusion' => s("Diffusion"),
			};

		}

		return $tabs;

	}

	/**
	 * Les stagiaires, juste avant le Bilan, en lien vers la page du suivi, où se confirment aussi les
	 * demandes : les deux onglets qui lisent les stagiaires se suivent, après ceux qui écrivent la
	 * formation (décidé le 2026-12-11). Il paraît sous la condition des autres accès au suivi
	 * (`Course::assertTrack()`), et pas sur une formation à dates, dont les inscrits se lisent sous
	 * l'onglet Dates et que la ligne Suivi de la Fiche technique écarte aussi.
	 */
	protected function getEditionTrackTab(Course $eCourse, bool $selected): string {

		if($eCourse->isDated() or $eCourse->assertTrack() === FALSE) {
			return '';
		}

		return '<a href="'.ProgressUi::urlTrack($eCourse).'" class="tab-item'.($selected ? ' selected' : '').'">'.s("Stagiaires").'</a>';

	}

	/**
	 * Le Bilan, en dernier, en lien vers sa page : sa période ne peut régner que sur une page à elle.
	 * Une formation à dates n'en a pas (`acceptUsage()`).
	 */
	protected function getEditionUsageTab(Course $eCourse, bool $selected): string {

		if($eCourse->acceptUsage() === FALSE) {
			return '';
		}

		return '<a href="'.self::urlUsage($eCourse).'" class="tab-item'.($selected ? ' selected' : '').'">'.s("Bilan").'</a>';

	}

	/**
	 * Les libellés de la fiche technique, en un seul endroit : l'onglet, qui est aussi le titre de sa
	 * section, et le titre de son panneau (retour du 30/09, point 6). Le message de succès
	 * `Course::detailsUpdated` y est écrit en dur, dans `Alert.u.php` : il se change à la main avec eux. La fiche
	 * publique garde « La formation en détail », qui s'adresse au lecteur et non à l'auteur.
	 */
	protected static function getDetailsWording(): array {

		return [
			'title' => s("Fiche technique"),
			'panel' => s("Modifier la fiche technique"),
		];

	}

	/**
	 * Les leçons, sous leur titre qui porte leur nombre et leur durée. Sans module, « Ajouter un
	 * module » n'est que dans le bloc vide (05/11), comme ailleurs dans le logiciel.
	 */
	protected function getEditionLessons(Course $eCourse, \Collection $cChapter): string {

		$title = s("Leçons");
		if($eCourse['lessons'] > 0) {
			$title .= ' '.\main\DesignUi::getCounter($eCourse['lessons']);
			if($eCourse['minutes'] !== NULL) {
				$title .= ' <span class="util-annotation">'.self::getDuration($eCourse['minutes']).'</span>';
			}
		}

		// Elle ouvre l'onglet Leçons, sans marge haute (`getEditionTabs()`).
		$h = \main\DesignUi::getTitle('h3', $title, $cChapter->notEmpty() ? '<div><a href="/learning/chapter:create?course='.$eCourse['id'].'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter un module").'</a></div>' : '');

		$h .= $this->getEditionProgram($eCourse, $cChapter);

		return $h;

	}

	/**
	 * Le détail en lecture, champ par champ, dans l'ordre du panneau qui le modifie. Contrairement à la
	 * fiche, qui tait un champ vide, l'éditeur le dit : c'est ce qui reste à écrire.
	 */
	protected function getEditionDetails(Course $eCourse): string {

		$properties = ['description', 'objectives', 'audience', 'prerequisites', 'access', 'accessibility', 'recognition', 'preparation'];

		$eCourse->expects($properties);

		$objectives = self::getObjectives($eCourse);

		$h = \main\DesignUi::getTitle('h3', self::getDetailsWording()['title'], '<div><a href="/learning/course:updateDetails?id='.$eCourse['id'].'" class="btn btn-outline-primary">'.\Asset::icon('pencil').' '.s("Modifier").'</a></div>', 'mt-2');

		$rows = [];

		foreach($properties as $property) {

			if($property === 'objectives') {
				$value = ($objectives === NULL) ? '<span class="util-empty">'.s("Non renseigné").'</span>' : [$objectives, 'util-record-item-wide'];
			} else if($eCourse[$property] === NULL) {
				$value = '<span class="util-empty">'.s("Non renseigné").'</span>';
			} else {
				$value = match($property) {
					'description' => [new \editor\EditorUi()->value($eCourse[$property]), 'util-record-item-wide'],
					'audience', 'prerequisites', 'access', 'accessibility', 'recognition', 'preparation' => [\util\TextUi::multiline($eCourse[$property]), 'util-record-item-wide']
				};
			}

			$rows[self::p($property)->label] = $value;

		}

		$h .= self::getFicheTable($rows);

		return $h;

	}

	/**
	 * La formation en ligne que prolonge une formation datée, dans l'onglet Organisation, sous le prix :
	 * même forme que les sections voisines. Un brouillon se dit ici, où le réseau peut le lier avant de
	 * le publier, alors que le stagiaire ne le lit pas (`Course::getCourseOnline()`).
	 */
	protected function getEditionCourseOnline(Course $eCourse): string {

		$h = \main\DesignUi::getTitle('h3', s("Formation en ligne"), '<div><a href="/learning/course:updateCourseOnline?id='.$eCourse['id'].'" class="btn btn-outline-primary">'.\Asset::icon('pencil').' '.s("Modifier").'</a></div>', 'mt-2');

		$eCourse->expects(['courseOnline']);

		if($eCourse['courseOnline']->empty()) {
			$value = '<span class="color-muted">'.s("Aucune").'</span>';
		} else {

			$eCourse->expects(['courseOnline' => ['name', 'type', 'status']]);

			// Une formation en ligne d'un réseau change de type tant qu'elle n'a pas de date (étape
			// `Course::type.dated`) : passée à dates, la fiche et les e-mails la taisent, et l'éditeur
			// dit pourquoi.
			if($eCourse['courseOnline']['type'] === Course::ONLINE) {
				$value = encode($eCourse['courseOnline']['name']).' '.self::getStatus($eCourse['courseOnline']);
			} else {
				$value = s("{value} n'est plus une formation en ligne et ne s'affiche plus.", encode($eCourse['courseOnline']['name']));
			}

		}

		$h .= self::getFicheTable([
			s("Prolongée par") => $value,
		]);

		return $h;

	}

	/**
	 * La diffusion d'une formation à dates, sous le prix et le financement de l'onglet Organisation :
	 * le contenu de l'onglet Diffusion d'une formation en ligne, sous son titre.
	 */
	protected function getEditionDiffusion(Course $eCourse): string {

		$h = \main\DesignUi::getTitle('h3', s("Diffusion"), class: 'mt-2');

		$h .= new CatalogUi()->getCourse($eCourse);

		return $h;

	}

	/**
	 * Où se font les nouvelles inscriptions (lot annuaire), en tête de l'onglet Organisation : sur
	 * Ouvretaferme, ou sur le site de l'organisme suivi de la page de la formation (retour du 30/09,
	 * point 1). Même forme que le détail, une table et « Modifier » à droite du titre. Le lien
	 * ne suit que s'il y a une page : une formation fermée peut n'en avoir aucune, quand chacune de ses
	 * dates à venir porte la sienne (`externalUrl.uncovered`). Sur Ouvretaferme, une seconde ligne dit
	 * quand les inscriptions d'une date ferment ; le site de l'organisme tient ses propres délais
	 * (`Date::isEnrollmentEnded()`).
	 */
	protected function getEditionExternal(Course $eCourse): string {

		$eCourse->expects(['externalOnly', 'externalUrl', 'enrollmentEndDays', 'eDateNext']);

		// Elle ouvre l'onglet Organisation, sans marge haute (`getEditionTabs()`).
		$h = \main\DesignUi::getTitle('h3', s("Inscription"), '<div><a href="/learning/course:updateExternal?id='.$eCourse['id'].'" class="btn btn-outline-primary">'.\Asset::icon('pencil').' '.s("Modifier").'</a></div>');

		$value = self::p('externalOnly')->values[$eCourse['externalOnly']];

		if(
			$eCourse['externalOnly'] and
			$eCourse['externalUrl'] !== NULL
		) {
			$value .= '<br/><a href="'.encode($eCourse['externalUrl']).'" target="_blank">'.encode($eCourse['externalUrl']).'</a>';
		}

		$rows = [
			s("Nouvelles inscriptions") => $value,
		];

		if($eCourse['externalOnly'] === FALSE) {

			$enrollmentEnd = self::getEnrollmentEndDaysLabel($eCourse['enrollmentEndDays']);

			if($eCourse['eDateNext']->notEmpty()) {
				$enrollmentEnd .= '<div class="util-annotation">'.self::getEnrollmentEndInstant($eCourse['eDateNext'], $eCourse['enrollmentEndDays']).'</div>';
			}

			$rows[s("Clôture des inscriptions")] = $enrollmentEnd;

		}

		$h .= self::getFicheTable($rows);

		return $h;

	}

	/**
	 * Le prix et le financement d'une formation de réseau, sous l'inscription dans l'onglet
	 * Organisation d'une formation datée, après la fiche technique d'une formation en ligne : même
	 * forme que ces deux sections, une table et « Modifier » à droite du titre. Comme la fiche
	 * technique, l'éditeur dit ce qui reste à écrire. Les conditions ne s'y lisent que saisies : elles
	 * précisent les financeurs, qui disent déjà « Non renseigné ». L'éditeur ne s'ouvre qu'à qui
	 * écrit la formation, comme ses autres sections : seul le réseau se vérifie ici, la page de
	 * `updatePrice` vérifiant le reste de `acceptUpdatePrice()`.
	 */
	protected function getEditionPrice(Course $eCourse): string {

		if($eCourse->isNetwork() === FALSE) {
			return '';
		}

		$eCourse->expects(['priceFunded', 'price', 'funding', 'fundingNote', 'checks']);

		$h = \main\DesignUi::getTitle('h3', s("Prix et financement"), '<div><a href="/learning/course:updatePrice?id='.$eCourse['id'].'" class="btn btn-outline-primary">'.\Asset::icon('pencil').' '.s("Modifier").'</a></div>', 'mt-2');

		$empty = '<span class="util-empty">'.s("Non renseigné").'</span>';

		$rows = [];

		if($eCourse->hasSubscriptionCheck()) {
			$rows[self::p('reserved')->label] = self::getReservedLabel($eCourse);
		}

		// Une formation que personne ne paie se dit gratuite d'une ligne, et le financement ne s'y
		// demande pas : le panneau ne propose les financeurs que sur une formation payante. Soumise à
		// abonnement, elle n'est pas gratuite pour qui n'en a pas : la ligne reprend la réponse du
		// panneau.
		if($eCourse->isSubscriptionIncluded()) {
			$rows[self::p('paid')->label] = s("Non");
		} else if($eCourse->isFree()) {
			$rows[s("Prix")] = s("Gratuit");
		} else {
			$rows[self::p('priceFunded')->label] = ($eCourse['priceFunded'] === NULL) ? $empty : self::getAmount($eCourse['priceFunded']);
			$rows[self::p('price')->label] = ($eCourse['price'] === NULL) ? $empty : self::getAmount($eCourse['price']);
			$rows[s("Finançable par")] = ($eCourse['funding'] === NULL) ? $empty : implode(', ', self::getFundingLabels($eCourse['funding']));
		}

		if($eCourse['fundingNote'] !== NULL) {
			$rows[self::p('fundingNote')->label] = [encode($eCourse['fundingNote']), 'util-record-item-wide'];
		}

		$h .= self::getFicheTable($rows);

		return $h;

	}

	/**
	 * Les questions posées à l'inscription, sous le prix et le financement, puis celles du questionnaire
	 * de satisfaction, préparées par la page (`EnrollmentQuestionLib::fillByCourse()` et
	 * `fillSurveyByCourse()`).
	 */
	protected function getEditionQuestions(Course $eCourse): string {

		$h = '';

		if($eCourse->acceptEnrollmentQuestions()) {
			$h .= new EnrollmentQuestionUi()->getCourseSection($eCourse);
		}

		if($eCourse->acceptSurveyQuestions()) {
			$h .= new EnrollmentQuestionUi()->getCourseSurveySection($eCourse);
		}

		return $h;

	}

	/**
	 * « Formation payante » oui / non en tête (choix 3 A du lot glacons-parcours) : les quatre champs
	 * ne paraissent que sur oui, par `field-toggle` du socle, et sur non `Course::paid` les écrit
	 * gratuits quoi qu'ils postent. Sous le paiement en ligne par le stagiaire, la question ne se pose
	 * pas : « Autre public » est ce que le paiement encaisse, et il est exigé (`price.trainee`).
	 *
	 * L'inscription soumise à abonnement vient avant tout, en liste seule : un oui / non à non
	 * masquerait par `field-toggle` les champs d'une formation payante. Sur oui, elle masque le prix
	 * abonné (learning.css), que `Course::priceSubscribed` écrit alors vide.
	 */
	public function updatePrice(Course $eCourse, string $origin = ''): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/course:doUpdatePrice', self::hasPriceToggle($eCourse) ? ['class' => 'field-toggle-wrapper'] : []);

			$h .= $form->hidden('id', $eCourse);

			if($origin !== '') {
				$h .= $form->hidden('origin', $origin);
			}

			$h .= $this->getPriceFields($form, $eCourse);

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-course-price',
			title: s("Prix et financement"),
			subTitle: self::getTypeBadge($eCourse, picto: TRUE).encode($eCourse['name']),
			body: $h,
			close: self::getOriginClose($origin)
		);

	}

	/**
	 * Sous le paiement en ligne par le stagiaire, « Formation payante » ne se pose pas : les champs
	 * du prix se montrent sans bascule.
	 */
	protected static function hasPriceToggle(Course $eCourse): bool {

		$eCourse->expects(['offer']);

		return ($eCourse['offer'] !== Course::TRAINEE);

	}

	/**
	 * Les champs du prix, dans le formulaire du panneau, qui porte `field-toggle-wrapper` quand
	 * `hasPriceToggle()` le demande : la bascule du socle se lit sur le premier oui / non de son
	 * conteneur (`component.css`).
	 */
	protected function getPriceFields(\util\FormUi $form, Course $eCourse): string {

		$eCourse->expects(['offer', 'paid', 'acceptPriceSubscribed', 'acceptSubscriptionCheck']);

		$h = $eCourse['acceptSubscriptionCheck'] ? $form->dynamicGroup($eCourse, 'reserved') : '';

		if(self::hasPriceToggle($eCourse) === FALSE) {

			$h .= $form->dynamicGroups($eCourse, ['priceFunded', 'price*']);

			if($eCourse['acceptPriceSubscribed']) {
				$h .= $form->dynamicGroup($eCourse, 'priceSubscribed');
			}

			$h .= $form->dynamicGroups($eCourse, ['funding', 'fundingNote']);

		} else {

			$toggle = function(\PropertyDescriber $d) {
				$d->group = ['class' => 'field-toggle'];
			};

			$h .= $form->dynamicGroup($eCourse, 'paid');

			// Le prix abonné suit « Autre public », le prix qu'il remplace, et se masque avec lui sur une
			// formation gratuite.
			$properties = $eCourse['acceptPriceSubscribed'] ? ['priceFunded', 'price', 'priceSubscribed', 'funding', 'fundingNote'] : ['priceFunded', 'price', 'funding', 'fundingNote'];

			$h .= $form->dynamicGroups($eCourse, $properties, array_fill_keys($properties, $toggle));

		}

		return $h;

	}

	/**
	 * Qui peut s'inscrire à une formation datée d'un réseau, sous la fiche technique : ce que
	 * Ouvretaferme vérifie sur la structure. Même forme que les sections voisines, une table et
	 * « Modifier » à droite du titre. Une section vide ne se montre qu'avec ce geste, qui la remplit
	 * (décidé le 2026-11-06) : hors de `Course::acceptChecks()`, elle reste cachée. Les cases que la
	 * personne coche elle-même sont des questions d'inscription, dans leur section.
	 */
	protected function getEditionChecks(Course $eCourse): string {

		if($eCourse->acceptChecks() === FALSE) {
			return '';
		}

		$eCourse->expects(['checks']);

		$h = \main\DesignUi::getTitle('h3', s("Qui peut s'inscrire"), '<div><a href="/learning/course:updateChecks?id='.$eCourse['id'].'" class="btn btn-outline-primary">'.\Asset::icon('pencil').' '.s("Modifier").'</a></div>', 'mt-2');

		$labels = self::getChecksLabels($eCourse['checks']);

		$h .= self::getFicheTable([
			self::p('checks')->label => ($labels === []) ? '<span class="util-empty">'.s("Aucun critère").'</span>' : implode('<br/>', $labels),
		]);

		return $h;

	}

	public function updateChecks(Course $eCourse): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/course:doUpdateChecks');

			$h .= $form->hidden('id', $eCourse);

			$h .= $form->dynamicGroup($eCourse, 'checks');

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-course-checks',
			title: s("Qui peut s'inscrire"),
			subTitle: self::getTypeBadge($eCourse, picto: TRUE).encode($eCourse['name']),
			body: $h
		);

	}

	/**
	 * Le réglage de l'inscription, en une ligne oui / non à l'infinitif, « Envoyer les nouvelles
	 * inscriptions sur le site de l'organisme » (retours du 01/10). La page de la
	 * formation ne paraît que sur oui, par `field-toggle` du socle (`component.css`), sans script.
	 * Masquée, elle est postée quand même : `externalUrl.unlinked` la met à NULL avant le contrôle du
	 * schéma, et c'est ce NULL qui s'écrit. L'effacement que porte `CourseLib::update()` tient un
	 * autre chemin, le passage en ligne (`doUpdateStartType`), qui rouvre l'inscription sans
	 * construire l'adresse. `novalidate` pour la même raison que `unlinked` : le navigateur
	 * refuserait l'envoi sur une adresse mal formée restée dans le champ masqué, sans pouvoir montrer
	 * où (`shop/ui/Start.u.php`). Le schéma juge l'adresse à sa place. La clôture des inscriptions
	 * suit, une liste sans option vide : sur le site de l'organisme, elle reste en base sans effet,
	 * pour un retour sur Ouvretaferme.
	 */
	public function updateExternal(Course $eCourse): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/course:doUpdateExternal', ['class' => 'field-toggle-wrapper', 'novalidate']);

			$h .= $form->hidden('id', $eCourse);

			$h .= $this->getExternalFields($form, $eCourse);

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-course-external',
			title: s("Modifier l'inscription"),
			body: $h
		);

	}

	/**
	 * Les champs de l'inscription, dans le formulaire `field-toggle-wrapper` et `novalidate` de
	 * `updateExternal()`, pour les raisons qu'il donne.
	 */
	protected function getExternalFields(\util\FormUi $form, Course $eCourse): string {

		$eCourse->expects(['externalOnly', 'externalUrl', 'externalUrlRequired', 'enrollmentEndDays']);

		$h = $form->dynamicGroup($eCourse, 'externalOnly');

		$h .= $form->dynamicGroup($eCourse, $eCourse['externalUrlRequired'] ? 'externalUrl*' : 'externalUrl', function(\PropertyDescriber $d) {
			$d->group = ['class' => 'field-toggle'];
		});

		// Chez l'organisme, la clôture se masque sur oui (learning.css), par cette classe.
		$h .= $form->dynamicGroup($eCourse, 'enrollmentEndDays', function(\PropertyDescriber $d) {
			$d->group = ['class' => 'learning-course-enrollment-end'];
		});

		return $h;

	}

	public function updateCourseOnline(Course $eCourse): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/course:doUpdateCourseOnline');

			$h .= $form->hidden('id', $eCourse);
			$h .= $form->dynamicGroup($eCourse, 'courseOnline');
			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-course-online',
			title: s("Modifier la formation en ligne"),
			body: $h
		);

	}

	/**
	 * La fiche technique en cartes, et « Qui peut s'inscrire » en dernière là où la formation le règle
	 * (`CourseLib::getPropertiesSheet()`), que `doUpdateDetails` construit sous la même garde. Les
	 * objectifs s'y écrivent en liste (`ObjectiveUi::getGroup()`), le texte d'avant ne s'écrivant plus.
	 */
	public function updateDetails(Course $eCourse, string $origin = ''): \Panel {

		$form = new \util\FormUi();

		$sections = [
			[
				'title' => s("Contenu"),
				'content' => $form->dynamicGroup($eCourse, 'description').new ObjectiveUi()->getGroup($form, $eCourse).$form->dynamicGroups($eCourse, ['audience', 'prerequisites'])
			],
			[
				'title' => s("Accès et accessibilité"),
				'content' => $form->dynamicGroups($eCourse, ['access', 'accessibility', 'recognition'])
			],
			[
				'title' => s("Avant la formation"),
				'content' => $form->dynamicGroup($eCourse, 'preparation')
			]
		];

		if($eCourse->acceptChecks()) {
			$sections[] = [
				'title' => s("Qui peut s'inscrire"),
				'content' => $form->dynamicGroup($eCourse, 'checks')
			];
		}

		$h = $form->hidden('id', $eCourse);

		if($origin !== '') {
			$h .= $form->hidden('origin', $origin);
		}

		$h .= $form->cards($sections);

		return new \Panel(
			id: 'panel-learning-course-details',
			title: self::getDetailsWording()['panel'],
			dialogOpen: $form->openAjax('/learning/course:doUpdateDetails', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit(s("Enregistrer")),
			close: self::getOriginClose($origin)
		);

	}

	public function updateSettings(Course $eCourse, string $origin = ''): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/course:doUpdateSettings');

			$h .= $form->hidden('id', $eCourse);

			if($origin !== '') {
				$h .= $form->hidden('origin', $origin);
			}

			$h .= $form->dynamicGroups($eCourse, $eCourse->isTeam() ? ['name*', 'summary', 'open*'] : ['name*', 'summary']);

			// Le type se change tant que la formation n'a aucune date (`dated`, posé par la page) ; au
			// delà, l'étape `Course::type.dated` refuse un autre type posté. Chaque choix porte la marque
			// du type, celle des listes, comme au parcours de création (`CourseStart.u.php`). Le réglage
			// se fait ici et non dans le describer : `radios()` passe au rendu de l'option sa valeur, le
			// libellé, et non sa clé (`framework/util/ui/Form.u.php`), d'où les clés prises pour valeurs.
			if(
				$eCourse->isNetwork() and
				$eCourse['dated'] === FALSE
			) {
				$h .= $form->dynamicGroup($eCourse, 'type*', function(\PropertyDescriber $d) {
					// Une formation devient mixte par ses séances (`CourseLib::synchronizeType()`) : le
					// type ne se choisit pas, `Course::type.chosen` le refuse.
					$types = array_values(array_diff(array_keys($d->values), [Course::MIXED]));
					$d->values = array_combine($types, $types);
					$d->attributes['callbackRadioContent'] = fn(string $type) => CourseUi::getTypeMark($type);
				});
			}

			// Thématique, niveau et visuel classent la formation partout où elle se liste, catalogue ou
			// non : l'intertitre ne promet rien du catalogue public, que la page du même nom décide (L14).
			$h .= '<h4 class="mt-1">'.s("Classement").'</h4>';

			$h .= $form->dynamicGroup($eCourse, 'theme');
			$h .= self::getSubthemeField($form, $eCourse);
			$h .= $form->dynamicGroup($eCourse, 'level');

			$h .= $form->group(
				CourseUi::p('vignette')->label,
				new \media\LearningCourseUi()->getCamera($eCourse, width: '16rem', height: 'auto')
			);

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-course-settings',
			title: s("Modifier la présentation de la formation"),
			body: $h,
			close: self::getOriginClose($origin)
		);

	}

	/**
	 * Le groupe de la sous-thématique, que `LearningCourse.changeTheme()` recharge quand la
	 * thématique change (`/learning/course:getSubthemeField`). Le conteneur reste dans la page même
	 * vide, sans thématique ou sous une thématique qui n'a pas de sous-thématique : la réponse a
	 * besoin d'un nœud à remplacer.
	 */
	public static function getSubthemeField(\util\FormUi $form, Course $eCourse): string {

		$eCourse->expects(['cSubtheme']);

		$h = '<div id="learning-course-subtheme-field">';

			if($eCourse['cSubtheme']->notEmpty()) {
				$h .= $form->dynamicGroup($eCourse, 'subtheme');
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que la formation pèse, sous les deux titres de publication. Le nombre de leçons est posé sur
	 * l'élément par la page, `lessons` étant déjà la clé que la fiche et la liste lisent. Une
	 * formation de réseau compte ses dates à la place de ses modules.
	 */
	public static function getPublicationSubTitle(Course $eCourse, \Collection $cChapter): string {

		$counts = [];

		if($eCourse->isDated()) {
			$counts[] = p("{value} date", "{value} dates", $eCourse['dates']);
		} else {
			$counts[] = p("{value} module", "{value} modules", $cChapter->count());
		}

		$counts[] = p("{value} leçon", "{value} leçons", $eCourse['lessons']);

		return implode(' · ', $counts);

	}

	/**
	 * Le panneau de publication, dans ses deux états. Ce qui manque est nommé et cliquable : chaque
	 * ligne mène au panneau où on le répare (`getPublishMissing()`).
	 *
	 * Ce qui bloque vit dans la carte « Pour publier », ce qui est seulement recommandé (`$recommended`,
	 * `CourseLib::getRecommendedForPublication()`) dans l'encadré en pointillé qui la suit, ou, quand
	 * rien ne bloque, entre le texte et les boutons de la confirmation (planche B du lot « publier »,
	 * P1). `DesignUi::getConfirmPanel()` enveloppe son texte dans un paragraphe, où l'encadré ne peut
	 * pas se loger : avec un encadré, la confirmation s'écrit ici, au même balisage.
	 *
	 * Chaque lien porte l'origine du panneau (`ORIGIN_PUBLISH`) : la correction enregistrée ramène à
	 * cette liste, redessinée (`getOriginClose()`), et la page dessous se recharge quand on ferme le
	 * panneau. Une confirmation sans lien n'a rien à recharger.
	 */
	public function publish(Course $eCourse, \Collection $cChapter, array $propertiesMissing, \Collection $cLessonMissing, bool $programEmpty, array $recommended): \Panel {

		$subTitle = self::getPublicationSubTitle($eCourse, $cChapter);

		$button = '<a data-ajax="/learning/course:doUpdateStatus" post-id="'.$eCourse['id'].'" post-status="'.Course::PUBLISHED.'" class="btn btn-primary" data-waiter>'.\Asset::icon('unlock').' '.s("Publier").'</a>';

		$optional = self::getPublishRecommended($eCourse, $recommended);

		if($propertiesMissing === [] and $cLessonMissing->empty() and $programEmpty === FALSE) {

			if($optional === '') {
				return \main\DesignUi::getConfirmPanel('panel-learning-course-publish', s("Publier la formation ?"), $subTitle, self::getPublishText($eCourse), $button);
			}

			$h = '<p>'.self::getPublishText($eCourse).'</p>';
			$h .= $optional;
			$h .= '<div class="flex-buttons">';
				$h .= $button;
				$h .= '<a onclick="Lime.Panel.closeLast()" class="btn btn-outline-primary">'.s("Annuler").'</a>';
			$h .= '</div>';

			return new \Panel(
				id: 'panel-learning-course-publish',
				title: s("Publier la formation ?"),
				subTitle: $subTitle,
				body: $h,
				close: 'reloadOnCascade'
			);

		}

		$items = '';

		foreach(self::getPublishMissing($eCourse, $cChapter, $propertiesMissing, $cLessonMissing, $programEmpty, linked: TRUE) as $item) {
			$items .= '<li>'.$item.'</li>';
		}

		$body = \main\DesignUi::getAccentCard('todo', NULL, s("Pour publier"), '<ul>'.$items.'</ul>');
		$body .= $optional;

		return new \Panel(
			id: 'panel-learning-course-publish',
			title: s("Avant de publier"),
			subTitle: $subTitle,
			body: $body,
			close: 'reloadOnCascade'
		);

	}

	/**
	 * Ce qui manque pour publier, une ligne par manque, dans l'ordre de
	 * `CourseLib::getMissingForPublication()`. Avec `$linked`, chaque ligne mène où on le répare : le
	 * classement dans le panneau de la formation, la première question d'un quiz dans l'écran de la
	 * leçon, où la section du quiz l'appelle, la première leçon d'une formation en ligne dans le
	 * panneau qui la crée, le prix dans le sien. Chaque panneau ramène à la liste (`ORIGIN_PUBLISH`) ;
	 * l'écran de la leçon, une page entière où les questions s'ajoutent une à une, ne la quitte pas
	 * sur un enregistrement et n'y ramène pas. Le panneau « Avant de publier » pose les liens, le
	 * conseil du parcours de création reprend les mêmes phrases sans eux (`CourseStartUi::getTip()`),
	 * sur une formation qui peut ne pas être écrite : l'adresse ne se calcule qu'avec le lien.
	 *
	 * @return string[]
	 */
	public static function getPublishMissing(Course $eCourse, \Collection $cChapter, array $propertiesMissing, \Collection $cLessonMissing, bool $programEmpty, bool $linked): array {

		$item = fn(string $label, \Closure $url): string => $linked ? '<a href="'.$url().'">'.\main\DesignUi::getLinkArrow($label).'</a>' : $label;

		$items = [];

		foreach(array_diff($propertiesMissing, ['price']) as $property) {

			$label = match($property) {
				'summary' => s("Écrire la présentation de la formation"),
				'theme' => s("Choisir la thématique de la formation"),
			};

			$items[] = $item($label, fn() => '/learning/course:updateSettings?id='.$eCourse['id'].'&origin='.self::ORIGIN_PUBLISH);

		}

		foreach($cLessonMissing as $eLesson) {

			foreach($eLesson['missing'] as $missing) {

				$items[] = match($missing) {
					'questions' => $item(s("Ajouter une question au quiz de la leçon « {value} »", encode($eLesson['name'])), fn() => LessonUi::urlEdition($eLesson).'?tab=quiz'),
				};

			}

		}

		// Sans module, il n'y a nulle part où poser une leçon : c'est un module qu'on va ajouter.
		if($programEmpty) {

			$items[] = $item(s("Ajouter une première leçon"), fn() => ($cChapter->empty()
				? '/learning/chapter:create?course='.$eCourse['id']
				: '/learning/lesson:create?chapter='.$cChapter->first()['id']).'&origin='.self::ORIGIN_PUBLISH);

		}

		if(in_array('price', $propertiesMissing)) {
			$items[] = $item(s("Indiquer le prix, ou que la formation est gratuite"), fn() => '/learning/course:updatePrice?id='.$eCourse['id'].'&origin='.self::ORIGIN_PUBLISH);
		}

		return $items;

	}

	/**
	 * Un panneau ouvert depuis « Avant de publier » s'y referme par l'historique : l'action enregistrée
	 * lève `BackAction`, et le panneau qui se ferme ainsi recharge l'adresse revenue, celle de la
	 * liste, qui se redessine sans ce qui vient d'être corrigé. La liste passe alors à son tour en
	 * rechargement (`reloadOnCascade` de `publish()`), pour que la page dessous suive quand on la
	 * ferme. Ailleurs, le panneau se ferme comme tout panneau.
	 */
	public static function getOriginClose(string $origin): string {

		return match($origin) {
			self::ORIGIN_PUBLISH => 'reloadOnHistory',
			'' => 'passthrough'
		};

	}

	/** L'encadré « Recommandé » du panneau de publication, vide quand rien n'est recommandé. */
	protected static function getPublishRecommended(Course $eCourse, array $recommended): string {

		if($recommended === []) {
			return '';
		}

		$items = '';

		foreach($recommended as $section) {

			$items .= match($section) {
				'details' => '<li><a href="/learning/course:updateDetails?id='.$eCourse['id'].'&origin='.self::ORIGIN_PUBLISH.'">'.\main\DesignUi::getLinkArrow(self::getDetailsWording()['title']).'</a></li>',
			};

		}

		$h = '<div class="util-block-optional">';
			$h .= '<div class="util-card-title"><span>'.s("Recommandé").'</span></div>';
			$h .= '<ul class="mb-0">'.$items.'</ul>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le titre de la copie part de celui de l'original, coupé à la longueur que le schéma accepte :
	 * un titre déjà long ne refuse pas la copie, il se reprend dans le champ.
	 */
	public function duplicate(Course $eCourse, Course $eCourseNew, \Collection $cChapter): \Panel {

		[, $max] = Course::model()->getPropertyRange('name');

		$eCourseNew['name'] = mb_substr(s("{value} (copie)", $eCourse['name']), 0, $max);

		$form = new \util\FormUi();

		if($eCourse->isTeam()) {
			$text = s("Une nouvelle formation en brouillon est créée, avec les modules, les leçons et les fichiers de celle-ci.");
		} else {
			$text = s("Une nouvelle formation en brouillon est créée dans le groupe, avec les modules, les leçons et les fichiers de celle-ci.");
		}

		$text .= ' '.($eCourse->isNetwork()
			? s("Elle ne suit pas les changements de l'original, et les membres la verront quand vous la publierez.")
			: s("Elle ne suit pas les changements de l'original, et elle n'est partagée avec personne."));

		$h = '<p>'.$text.'</p>';

		$h .= $form->hidden('id', $eCourse);

		$h .= $form->dynamicGroups($eCourseNew, ['name*'], [
			'name*' => function(\PropertyDescriber $d) {
				$d->label = s("Titre de la copie");
			}
		]);

		$h .= $form->group(
			content: $form->submit(\Asset::icon('copy').' '.s("Dupliquer"), ['data-waiter' => s("Copie en cours...")])
		);

		return new \Panel(
			id: 'panel-learning-course-duplicate',
			title: s("Dupliquer la formation ?"),
			subTitle: self::getPublicationSubTitle($eCourse, $cChapter),
			dialogOpen: $form->openAjax('/learning/course:doDuplicate', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h
		);

	}

	/**
	 * Une formation d'un groupe de formation ne s'ouvre à personne en paraissant : elle attend son
	 * partage, que la page compte (`shares`), avec ses promotions (`sections`), sans lesquelles
	 * l'ouverture ne s'offre pas. Republiée, elle garde ceux qu'elle avait. Une formation de réseau
	 * s'offre en paraissant à l'inscription depuis la page publique du réseau, et ses membres hors de
	 * l'équipe (`members`) la voient sur leur accueil et dans Mes formations ; un réseau qui ne leur a
	 * pas encore envoyé l'e-mail rouvre l'éditeur sur l'onglet Diffusion (`course:doUpdateStatus`).
	 * Une formation de l'équipe va au catalogue et ne lit aucun de ces comptes.
	 *
	 * La page publique ne montre une formation datée que par ses dates : sans date à venir, le texte
	 * dit qu'il en faut une pour s'inscrire.
	 */
	protected static function getPublishText(Course $eCourse): string {

		if($eCourse->isTeam()) {
			return s("La formation paraît au catalogue. Vous pourrez la dépublier à tout moment.");
		}

		$eCourse->expects(['shares']);

		if($eCourse->isNetwork()) {

			$eCourse->expects(['members']);

			if(
				$eCourse->isDated() and
				$eCourse['hasDateUpcoming'] === FALSE
			) {

				if($eCourse['members'] === 0) {
					return s("La formation a besoin d'une date à venir pour que chacun puisse s'inscrire depuis la page publique du réseau. Vous pourrez la dépublier à tout moment.");
				}

				return s("La formation a besoin d'une date à venir pour que chacun puisse s'inscrire depuis la page publique du réseau. Les membres du réseau la verront sur leur accueil et dans Mes formations dès qu'une date sera à venir.");

			}

			if($eCourse['members'] === 0) {
				return s("Chacun pourra s'inscrire depuis la page publique du réseau. Vous pourrez la dépublier à tout moment.");
			}

			if($eCourse['shares'] > 0) {
				return s("Les membres du réseau la verront de nouveau sur leur accueil et dans Mes formations, sans nouvel e-mail.");
			}

			return s("Chacun pourra s'inscrire depuis la page publique du réseau. Les membres du réseau la verront sur leur accueil et dans Mes formations.");

		}

		if($eCourse['shares'] > 0) {
			return s("La formation reste partagée avec les promotions que vous aviez choisies. Vous pourrez la dépublier à tout moment.");
		}

		$eCourse->expects(['sections']);

		if($eCourse['sections'] === 0) {
			return s("Le groupe n'a pas encore de promotion. La formation pourra être partagée dès que vous en aurez créé une, et dépubliée à tout moment.");
		}

		return s("Les stagiaires la trouveront dès que vous l'aurez partagée avec leur promotion. Vous pourrez la dépublier à tout moment.");

	}

	/**
	 * Dépublier est le seul geste qui cache une formation de réseau à ses membres (décision du 10/12,
	 * question 1 de la maquette G202) : son panneau pèse ce qu'il retire, une ligne par conséquence,
	 * les lecteurs touchés en tête.
	 */
	public function unpublish(Course $eCourse, \Collection $cChapter): \Panel {

		$action = '<a data-ajax="/learning/course:doUpdateStatus" post-id="'.$eCourse['id'].'" post-status="'.Course::DRAFT.'" class="btn btn-primary" data-waiter>'.\Asset::icon('lock-fill').' '.s("Dépublier").'</a>';

		if($eCourse->isNetwork()) {

			$consequences = [];

			if($eCourse['readers'] > 0) {
				$consequences[] = ['icon' => 'person-fill', 'text' => p("<b>{value} personne</b> l'a commencée et n'ouvrira plus ses leçons.", "<b>{value} personnes</b> l'ont commencée et n'ouvriront plus ses leçons.", $eCourse['readers'])];
			}

			$consequences[] = ['icon' => 'eye-slash', 'text' => s("Les membres ne la voient plus, et elle quitte la page publique.")];

			$buttons = '<div class="flex-buttons">'.$action.'<a onclick="Lime.Panel.closeLast()" class="btn btn-outline-primary">'.s("Annuler").'</a></div>';

			return new \Panel(
				id: 'panel-learning-course-unpublish',
				title: s("Dépublier la formation ?"),
				subTitle: self::getPublicationSubTitle($eCourse, $cChapter),
				body: \main\DesignUi::getWeigh('warning', 'lock-fill', NULL, NULL, $consequences, [s("Les inscriptions et la progression restent enregistrées.")], TRUE, $buttons)
			);

		}

		if($eCourse->isTeam()) {
			$text = s("La formation sort du catalogue. Les inscriptions et la progression déjà enregistrées sont conservées, et vous pouvez la republier à tout moment.");
		} else {
			$text = s("La formation sort de la vue des lecteurs du groupe. Les inscriptions et la progression déjà enregistrées sont conservées, et vous pouvez la republier à tout moment.");
		}

		if($eCourse['readers'] > 0) {
			$text .= ' '.p("{value} lecteur l'a commencée.", "{value} lecteurs l'ont commencée.", $eCourse['readers']);
		}

		return \main\DesignUi::getConfirmPanel(
			'panel-learning-course-unpublish',
			s("Dépublier la formation ?"),
			self::getPublicationSubTitle($eCourse, $cChapter),
			$text,
			$action
		);

	}

	/**
	 * Le programme dans l'éditeur. Un module se déplace par la poignée de sa ligne de titre, une
	 * leçon par la sienne, sans quitter son module. Sans module, l'écran vide porte seul le geste
	 * « Ajouter un module » (`getEditionLessons()`). Le crayon d'un module ouvre son panneau, le
	 * chevron d'une leçon son écran : leur suppression est au pied de leur panneau. Sur une formation
	 * en ligne, chaque module porte aussi le panneau de son lien de partage (`ChapterUi::link()`).
	 */
	protected function getEditionProgram(Course $eCourse, \Collection $cChapter): string {

		if($cChapter->empty()) {

			return \main\DesignUi::getBlockEmpty(
				s("Aucun module pour le moment"),
				s("Une formation se découpe en modules, et chaque module en leçons."),
				'<a href="/learning/chapter:create?course='.$eCourse['id'].'" class="btn btn-primary">'.s("Ajouter un module").'</a>'
			);

		}

		$h = '<div class="util-overflow">';
		$h .= '<table class="tr-even td-vertical-align-middle learning-table-program" '.\main\SortUi::getAttributes('/learning/course:doUpdatePositions').' data-sort-numbering data-sort-handle=".tr-title .util-drag-handle" post-id="'.$eCourse['id'].'">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="td-min-content"></th>';
					$h .= '<th class="td-min-content"></th>';
					$h .= '<th>'.s("Leçon").'</th>';
					$h .= '<th class="hide-xs-down">'.s("Forme").'</th>';
					$h .= '<th class="text-end td-min-content">'.s("Durée").'</th>';
					$h .= '<th class="td-min-content"></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($cChapter as $eChapter) {

				$h .= '<tbody data-sort-id="'.$eChapter['id'].'" '.\main\SortUi::getAttributes('/learning/lesson:doUpdatePositions').' data-sort-handle="tr[data-sort-id] .util-drag-handle" post-chapter="'.$eChapter['id'].'">';

					$h .= '<tr class="tr-title">';
						$h .= '<td class="td-min-content">'.\main\DesignUi::getDragHandle().'</td>';
						$h .= '<td class="td-min-content text-end learning-program-number"><span class="hide-xxs-down">'.s("Module").' </span><span data-sort-number="chapter">'.$eChapter['number'].'</span></td>';
						$h .= '<td colspan="4">';
							$h .= '<div class="flex-justify-space-between flex-align-center learning-program-chapter-line">';
								$h .= '<div>';
									$h .= encode($eChapter['name']);
									$h .= '<div class="util-annotation">'.implode(' · ', array_filter([encode($eChapter['summary']), $eChapter['minutes'] === NULL ? NULL : self::getDuration($eChapter['minutes'])])).'</div>';
								$h .= '</div>';
								$h .= '<div class="learning-row-actions">';
									$h .= '<a href="/learning/lesson:create?chapter='.$eChapter['id'].'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter une leçon").'</a>';
									if($eCourse['type'] === Course::ONLINE) {
										$h .= '<a href="/learning/chapter:link?id='.$eChapter['id'].'" class="btn btn-outline-primary">'.\Asset::icon('share').' <span class="hide-sm-down">'.s("Lien de partage").'</span></a>';
									}
									$h .= '<a href="'.ChapterUi::urlUpdate($eChapter).'" class="btn btn-only-icon btn-color-primary">'.\Asset::icon('pencil').'</a>';
								$h .= '</div>';
							$h .= '</div>';
						$h .= '</td>';
					$h .= '</tr>';

					foreach($eChapter['cLesson'] as $eLesson) {

						// L'ancre où « Enregistrer » ramène depuis l'écran de la leçon.
						$h .= '<tr id="lesson-'.$eLesson['id'].'" data-sort-id="'.$eLesson['id'].'">';
							$h .= '<td class="td-min-content">'.\main\DesignUi::getDragHandle().'</td>';
							$h .= '<td class="td-min-content text-end learning-program-number" data-sort-number="lesson">'.$eLesson['number'].'</td>';
							// L'état et la taille de la leçon sous son nom, comme le résumé sous celui du module : la
							// colonne de la forme se masque sur téléphone, pas eux.
							$h .= '<td>';
								$h .= '<a href="'.LessonUi::urlEdition($eLesson).'">'.encode($eLesson['name']).'</a>';
								if($eLesson['format'] === Lesson::EMPTY) {
									$h .= '<div class="util-annotation">'.LessonUi::p('format')->values[Lesson::EMPTY].'</div>';
								} else if($eLesson['steps'] > 0) {
									$h .= '<div class="util-annotation">'.LessonUi::getSteps($eLesson['steps']).'</div>';
								}
							$h .= '</td>';
							$h .= '<td class="hide-xs-down">';
								if($eLesson['format'] !== Lesson::EMPTY) {
									$h .= LessonUi::getFormat($eLesson['format']);
								}
							$h .= '</td>';
							// Une leçon vide ne compte pas dans la durée du module : elle tait la sienne.
							$h .= '<td class="text-end td-min-content">';
								if($eLesson['written']) {
									$h .= self::getDuration($eLesson['minutes']);
								}
							$h .= '</td>';
							$h .= '<td class="td-min-content"><a href="'.LessonUi::urlEdition($eLesson).'" class="learning-program-open">'.\Asset::icon('chevron-right').'</a></td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';

			}

		$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Course::model()->describer($property, [
			'name' => s("Titre"),
			'summary' => s("Présentation"),
			'theme' => s("Thématique"),
			'subtheme' => s("Sous-thématique"),
			'level' => s("Niveau"),
			'vignette' => s("Visuel"),
			'type' => s("Type"),
			'status' => s("État"),
			'open' => s("Lecture sans compte"),
			'offer' => s("Paiement du stagiaire"),
			'reserved' => s("Inscription soumise à abonnement"),
			'paid' => s("Formation payante"),
			'priceFunded' => s("Public financé"),
			'price' => s("Autre public"),
			'priceSubscribed' => s("Prix avec un abonnement Gestion ou Pilotage"),
			'funding' => s("Financements possibles"),
			'checks' => s("Vérifié en direct par Ouvretaferme"),
			'fundingNote' => s("Conditions"),
			'externalOnly' => s("Envoyer les nouvelles inscriptions sur le site de l'organisme"),
			'externalUrl' => s("Page de la formation"),
			'enrollmentEndDays' => s("Clôture des inscriptions"),
			'courseOnline' => s("Formation en ligne"),
			'description' => s("Enjeux"),
			'objectives' => s("Objectifs"),
			'audience' => s("Public visé"),
			'prerequisites' => s("Prérequis"),
			'access' => s("Modalités et délais d'accès"),
			'accessibility' => s("Accessibilité"),
			'recognition' => s("Reconnaissance"),
			'preparation' => s("À préparer"),
			'catalogReason' => s("Motif"),
		]);

		switch($property) {

			case 'name' :
				$d->placeholder = s("Ex. : Réussir sa certification bio");
				break;

			case 'summary' :
			case 'audience' :
			case 'prerequisites' :
			case 'accessibility' :
				$d->field = 'textarea';
				break;

			case 'recognition' :
				$d->placeholder = s("Ex. : attestation de suivi, sans certification");
				break;

			// Le champ vaut pour tous les types, ce qu'on prépare valant aussi en salle ; seul l'e-mail du
			// lien de la visio le reprend.
			case 'preparation' :
				$d->field = 'textarea';
				$d->after = fn(\util\FormUi $form, Course $e) => match($e['type']) {
					Course::REMOTE, Course::MIXED => \util\FormUi::info(s("Repris dans l'e-mail du lien de la visio.")),
					Course::ONSITE, Course::ONLINE => ''
				};
				break;

			case 'theme' :
				$d->field = 'select';
				$d->values = fn(Course $e) => $e['cTheme'] ?? $e->expects(['cTheme']);
				$d->attributes['onchange'] = 'LearningCourse.changeTheme(this)';
				break;

			case 'subtheme' :
				$d->field = 'select';
				$d->values = fn(Course $e) => $e['cSubtheme'] ?? $e->expects(['cSubtheme']);
				break;

			case 'level' :
				$d->field = 'select';
				$d->values = fn(Course $e) => $e['cLevel'] ?? $e->expects(['cLevel']);
				break;

			case 'type' :
				$d->field = 'radio';
				$d->values = [
					Course::ONSITE => s("Présentiel"),
					Course::REMOTE => s("Visio"),
					Course::MIXED => s("Présentiel et visio"),
					Course::ONLINE => s("En ligne"),
				];
				$d->required = TRUE;
				break;

			case 'status' :
				$d->field = 'radio';
				$d->values = [
					Course::DRAFT => s("Brouillon"),
					Course::PUBLISHED => s("Publiée"),
				];
				$d->required = TRUE;
				break;

			case 'open' :
				$d->field = 'radio';
				$d->values = [
					TRUE => s("Oui, la formation se lit sans être connecté"),
					FALSE => s("Non, réservé aux utilisateurs connectés"),
				];
				$d->required = TRUE;
				break;

			case 'externalOnly' :
				$d->field = 'yesNo';
				$d->values = [
					FALSE => s("Sur Ouvretaferme"),
					TRUE => s("Sur le site de l'organisme"),
				];
				break;

			case 'externalUrl' :
				$d->placeholder = 'https://';
				break;

			case 'enrollmentEndDays' :
				[$min, $max] = Course::model()->getPropertyRange('enrollmentEndDays');
				$d->field = 'select';
				$d->values = array_combine(range($min, $max), array_map(fn(int $days) => self::getEnrollmentEndDaysLabel($days), range($min, $max)));
				$d->attributes = ['required' => TRUE, 'onchange' => 'LearningCourse.changeEnrollmentEndDays(this)'];
				$d->after = function(\util\FormUi $form, Course $e) use($min, $max): string {

					$e->expects(['eDateNext']);

					// Sans date à venir, aucun instant à dire. Chez l'organisme, le champ se masque sur oui
					// (`getExternalFields()`), et l'instant dirait « ferment » même passé : une date d'une
					// formation tenue par l'organisme n'est jamais close (`Date::isEnrollmentEnded()`).
					if(
						$e['eDateNext']->empty() or
						$e->isExternal()
					) {
						return '';
					}

					// Une phrase par valeur de la liste, celle du choix seule visible (`LearningCourse.changeEnrollmentEndDays()`)
					$instants = '';

					foreach(range($min, $max) as $days) {
						$instants .= '<div data-enrollment-end-days="'.$days.'"'.($days === $e['enrollmentEndDays'] ? '' : ' class="hide"').'>'.self::getEnrollmentEndInstant($e['eDateNext'], $days).'</div>';
					}

					return \util\FormUi::info($instants);

				};
				break;

			case 'courseOnline' :
				$d->field = 'select';
				$d->values = function(Course $e): array {

					$e->expects(['cCourseOnline']);

					$values = [];

					foreach($e['cCourseOnline'] as $eCourseOnline) {
						$values[$eCourseOnline['id']] = match($eCourseOnline['status']) {
							Course::DRAFT => s("{value} (brouillon)", $eCourseOnline['name']),
							Course::PUBLISHED => $eCourseOnline['name'],
						};
					}

					return $values;

				};
				$d->placeholder = s("Aucune");
				$d->after = \util\FormUi::info(s("Elle se lit sur la fiche, sur la page publique des dates et dans les e-mails d'inscription, une fois publiée."));
				break;

			case 'catalogReason' :
				$d->field = 'textarea';
				$d->after = \util\FormUi::info(s("Le réseau le lit dans l'onglet Diffusion de sa formation."));
				break;

			case 'offer' :
				$d->values = self::getOfferValues();
				$d->field = fn(\util\FormUi $form, Course $e) => CourseUi::getOfferField($form, $e, $e);
				break;

			case 'reserved' :
				$d->field = 'select';
				$d->values = [
					0 => s("Non"),
					Course::HAS_SUBSCRIPTION_MANAGEMENT => s("Oui, Pilotage ou Gestion"),
					Course::HAS_SUBSCRIPTION => s("Oui, Pilotage"),
				];
				$d->attributes = ['required' => TRUE];
				break;

			case 'paid' :
				$d->field = 'yesNo';
				break;

			case 'priceFunded' :
				$d->unit = s("€");
				break;

			case 'price' :
				$d->unit = s("€");
				$d->labelAfter = \util\FormUi::info(s("Ce que le paiement en ligne encaisse."));
				break;

			case 'funding' :
				$d->values = self::getFundingValues();
				$d->field = fn(\util\FormUi $form, Course $e) => $form->checkboxes('funding[]', $d->values, $e['funding'] ?? [], ['all' => FALSE, 'columns' => 2]);
				break;

			case 'fundingNote' :
				$d->placeholder = s("Ex. : prise en charge totale pour les contributeurs VIVEA");
				break;

			case 'priceSubscribed' :
				$d->unit = s("€");
				$d->labelAfter = \util\FormUi::info(s("Vide, une structure abonnée paie le prix «&nbsp;Autre public&nbsp;»."));
				break;

			case 'checks' :
				$d->values = self::getChecksValues();
				$d->field = fn(\util\FormUi $form, Course $e) => $form->checkboxes('checks[]', $d->values, $e['checks'], ['all' => FALSE]);
				$d->after = \util\FormUi::info(s("Une structure qui ne remplit pas tous les critères ne peut pas s'inscrire."));
				break;

		}

		return $d;

	}

}
?>
