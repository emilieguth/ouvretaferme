<?php
namespace learning;

/**
 * Le catalogue des formations et « Mes formations ».
 *
 * Les filtres passent par l'adresse : un niveau se choisit par un lien, une thématique par une
 * liste qui renvoie le formulaire dès qu'elle change.
 *
 * Le catalogue public suit la planche catalogue-attractif v3 : la tête (`getHead()`), la barre
 * d'onglets quand l'agenda a des dates (`getTabs()`), les filtres (`getSearch()`), puis l'onglet
 * ouvert (`getFormations()` ou `getAgenda()`), assemblés par la vue.
 */
class CatalogUi {

	public function __construct() {
		\Asset::css('learning', 'learning.css');
		\Asset::js('learning', 'learning.js');
	}

	/**
	 * La tête du catalogue, pour tous, visiteur ou compte : le titre dans `util-welcome` avec trois
	 * amis. La loupe ne s'y pose que sans barre d'onglets (`$withSearch`), un onglet seul ne
	 * choisissant rien ; sinon elle est à droite de la barre (`getTabs()`).
	 */
	public function getHead(bool $isLogged, bool $withSearch): string {

		$buttons = '';

		if($withSearch) {
			$buttons .= self::getSearchButton();
		}

		if($isLogged) {
			$buttons .= '<a href="/mes-formations" class="btn btn-outline-primary">'.\Asset::icon('mortarboard').' '.s("Mes formations").'</a>';
		}

		return \main\DesignUi::getWelcome(
			s("Se former à Ouvretaferme et à l'agriculture"),
			'',
			array_map(fn(string $friend) => \Asset::svg('main', 'friends/'.$friend.'.svg'), ['escargot', 'abeille', 'coccinelle-rouge']),
			$buttons,
			heading: 'h1'
		);

	}

	public function getEmpty(): string {

		$text = s("Les formations de l'équipe Ouvretaferme paraitront ici dès leur publication.");

		// La page de ces formations appartient au site de présentation, qu'une installation peut ne pas avoir.
		$urlTrainings = \main\SiteUi::getSitePage('trainings');

		if($urlTrainings !== NULL) {

			return \main\DesignUi::getBlockEmpty(
				s("Aucune formation publiée pour le moment"),
				$text.' '.s("La FRAB AuRA du réseau bio propose déjà des formations à {siteName}, en visio."),
				'<a href="'.$urlTrainings.'" class="btn btn-terracota">'.s("Voir les formations de la FRAB AuRA").'</a>'
			);

		}

		return \main\DesignUi::getBlockEmpty(s("Aucune formation publiée pour le moment"), $text);

	}

	protected static function getSearchButton(): string {
		return '<a '.attr('onclick', 'Lime.Search.toggle("#learning-catalog-search")').' class="btn btn-only-icon btn-outline-primary">'.\Asset::icon('search').'</a>';
	}

	/**
	 * Les deux onglets et leurs compteurs, chacun comptant ce qu'il montre : des formations d'un côté,
	 * des dates de l'autre. Les liens gardent les filtres posés, et la loupe se pose à droite de la
	 * barre, sur la même ligne jusqu'à 360 px (`learning-tabs`).
	 */
	public function getTabs(Theme $eThemeSelected, Subtheme $eSubthemeSelected, Level $eLevelSelected, string $tab, int $courses, int $dates): string {

		$h = '<div class="tabs learning-tabs">';
			$h .= '<div class="tabs-item-wrapper">';
				$h .= '<div class="tabs-item">';
					foreach([
						'formations' => [s("Formations"), $courses],
						'dates' => [s("Prochaines dates"), $dates],
					] as $key => [$label, $count]) {
						$h .= '<a href="'.self::urlFilter($eThemeSelected, $eSubthemeSelected, $eLevelSelected, $key).'" class="tab-item'.($key === $tab ? ' selected' : '').'">'.$label.' '.\main\DesignUi::getCounter($count, 'solid').'</a>';
					}
				$h .= '</div>';
				$h .= '<div class="tabs-item-label">'.self::getSearchButton().'</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les filtres, repliés derrière la loupe et ouverts dès qu'un filtre est posé. Ils valent pour les
	 * deux onglets : celui des dates se garde en champ caché.
	 */
	public function getSearch(\Collection $cTheme, \Collection $cSubtheme, \Collection $cLevel, Theme $eThemeSelected, Subtheme $eSubthemeSelected, Level $eLevelSelected, string $tab, bool $isFiltered): string {

		$h = '<div id="learning-catalog-search" class="util-block-search'.($isFiltered ? '' : ' hide').'">';
			$h .= $this->getFilters($cTheme, $cSubtheme, $cLevel, $eThemeSelected, $eSubthemeSelected, $eLevelSelected, $tab);
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'onglet Formations. Sans filtre, « Premiers pas », choisis par l'équipe, puis une rangée par
	 * thématique sans eux, tronquée par la page, que « Voir les N formations » ouvre sur la
	 * thématique filtrée. Une carte sans vignette porte l'ami de sa thématique, alterné dans la rangée.
	 */
	public function getFormations(\Collection $cCourseFeatured, \Collection $cThemeCatalog, int $courses, bool $isLogged): string {

		if($courses === 0) {

			return \main\DesignUi::getBlockEmpty(
				s("Aucune formation ne répond à ces filtres"),
				s("Élargissez la thématique, la sous-thématique ou le niveau pour retrouver le catalogue.")
			);

		}

		$courseUi = new CourseUi();

		$h = '';

		if($cCourseFeatured->notEmpty()) {

			$h .= \main\DesignUi::getTitle('h2', s("Premiers pas"), class: 'mt-2');

			$h .= '<div class="util-cards util-cards-3">';
				$position = 0;
				foreach($cCourseFeatured as $eCourse) {
					$h .= $courseUi->getCard($eCourse, $isLogged, FALSE, position: $position++);
				}
			$h .= '</div>';

		}

		foreach($cThemeCatalog as $eTheme) {

			$h .= \main\DesignUi::getTitle(NULL, '<h2 class="learning-theme-title">'.ThemeUi::getIcon($eTheme).' '.encode($eTheme['name']).'</h2>', class: 'mt-2');

			$h .= '<div class="util-cards util-cards-3">';
				$position = 0;
				foreach($eTheme['cCourse'] as $eCourse) {
					$h .= $courseUi->getCard($eCourse, $isLogged, FALSE, position: $position++);
				}
			$h .= '</div>';

			if($eTheme['more']) {
				$h .= '<a href="'.self::urlFilter($eTheme, new Subtheme(), new Level()).'" class="btn btn-outline-primary mt-1">'.p("Voir la formation", "Voir les {value} formations", $eTheme['courses']).'</a>';
			}

		}

		return $h;

	}

	/**
	 * L'onglet Prochaines dates : une ligne par date à venir, rangée sous son mois, jusqu'à la borne
	 * que la page pose, puis « Voir les N autres dates ». Une formation à plusieurs dates paraît une
	 * fois par date.
	 */
	public function getAgenda(\Collection $ccDateMonth, int $dates, int $datesRemaining, Theme $eThemeSelected, Subtheme $eSubthemeSelected, Level $eLevelSelected): string {

		if($dates === 0) {

			return \main\DesignUi::getBlockEmpty(
				s("Aucune date à venir ne répond à ces filtres"),
				s("Élargissez la thématique, la sous-thématique ou le niveau pour retrouver les prochaines dates.")
			);

		}

		$h = '';
		$first = TRUE;

		foreach($ccDateMonth as $month => $cDate) {

			$h .= '<h3'.($first ? '' : ' class="mt-2"').'>'.ucfirst(\util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR)).'</h3>';
			$h .= '<div class="util-cards util-cards-2 mb-1">';
				foreach($cDate as $eDate) {
					$h .= $this->getAgendaDate($eDate);
				}
			$h .= '</div>';

			$first = FALSE;

		}

		if($datesRemaining > 0) {
			$h .= '<a href="'.self::urlFilter($eThemeSelected, $eSubthemeSelected, $eLevelSelected, 'dates', TRUE).'" class="btn btn-outline-primary">'.p("Voir l'autre date", "Voir les {value} autres dates", $datesRemaining).'</a>';
		}

		return $h;

	}

	/**
	 * Une date de l'agenda, dans la forme des dates de la fiche publique : la pastille pleine à la
	 * teinte de la section, le titre et la marque du type, les jours et les heures, puis le lieu et
	 * l'auteur, le visuel à droite. La ligne ne redit ni l'année, portée par le titre du mois, ni
	 * « En visio », porté par la marque.
	 */
	protected function getAgendaDate(Date $eDate): string {

		$eCourse = $eDate['course'];

		$section = $eCourse['theme']->getSection();
		$sequences = DateUi::getDistinctSequences($eDate);

		if(count($sequences) === 1) {

			$eDateSequence = $sequences[0];

			$line = DateUi::getDays($eDate, withYear: FALSE).' · '.\util\TextUi::nonBreaking(DateUi::getHours($eDateSequence));
			$where = match($eDateSequence['mode']) {
				DateSequence::ONSITE => DateUi::getSequenceWhere($eDateSequence),
				DateSequence::REMOTE => NULL
			};

		} else {
			$line = DateUi::getDays($eDate, withYear: FALSE).'<br/>'.DateUi::getLine($eDate);
			$where = NULL;
		}

		$annotation = ($where === NULL) ? CourseUi::getAuthor($eCourse) : $where.' · '.CourseUi::getAuthor($eCourse);

		$h = '<a href="'.CourseUi::url($eCourse).'" class="util-deck learning-date'.($section === NULL ? '' : ' learning-date-'.$section).'">';
			$h .= \main\DesignUi::getDeckHeadVisual(
				\util\DateUi::calendar($eDate['startAt'], selected: TRUE),
				encode($eCourse['name']).' '.CourseUi::getTypeMark($eCourse['type']),
				[$line, '<span class="util-annotation">'.$annotation.'</span>'],
				aside: CourseUi::getCover($eCourse, 'learning-cover-md', friend: 0)
			);
		$h .= '</a>';

		return $h;

	}

	protected function getFilters(\Collection $cTheme, \Collection $cSubtheme, \Collection $cLevel, Theme $eThemeSelected, Subtheme $eSubthemeSelected, Level $eLevelSelected, string $tab): string {

		$form = new \util\FormUi();

		$h = '';

		if($tab === 'dates') {
			$h .= $form->hidden('tab', $tab);
		}

		if($eLevelSelected->notEmpty()) {
			$h .= $form->hidden('level', $eLevelSelected);
		}

		$h .= \main\DesignUi::getFilter(s("Thématique"), $form->select('theme', $cTheme, $eThemeSelected, [
			'placeholder' => s("Toutes les thématiques"),
			'onchange' => 'this.form.requestSubmit()'
		]));

		if($cSubtheme->notEmpty()) {

			$h .= \main\DesignUi::getFilter(s("Sous-thématique"), $form->select('subtheme', $cSubtheme, $eSubthemeSelected, [
				'placeholder' => s("Toutes les sous-thématiques"),
				'onchange' => 'this.form.requestSubmit()'
			]));

		}

		$levels = \main\DesignUi::getFilterOption(s("Tous"), ['href' => self::urlFilter($eThemeSelected, $eSubthemeSelected, new Level(), $tab)], $eLevelSelected->empty());

		foreach($cLevel as $eLevel) {
			$selected = ($eLevelSelected->notEmpty() and $eLevelSelected['id'] === $eLevel['id']);
			$levels .= \main\DesignUi::getFilterOption(encode($eLevel['name']), ['href' => self::urlFilter($eThemeSelected, $eSubthemeSelected, $eLevel, $tab)], $selected);
		}

		$h .= \main\DesignUi::getFilter(s("Niveau"), \main\DesignUi::getFilterOptions($levels));

		// La bande est le formulaire de ses listes : les attributs de FormUi::openAjax()
		return \main\DesignUi::getFilters($h, 'learning-filters', ['method' => 'get', 'data-ajax-form' => '/formations', 'action' => 'javascript:;'], tag: 'form');

	}

	/** L'adresse du catalogue filtré, sur l'onglet `$tab` ; `$all` ouvre l'agenda au-delà de sa borne. */
	public static function urlFilter(Theme $eTheme, Subtheme $eSubtheme, Level $eLevel, string $tab = 'formations', bool $all = FALSE): string {

		$arguments = [];

		if($tab === 'dates') {
			$arguments['tab'] = $tab;
		}

		if($eTheme->notEmpty()) {
			$arguments['theme'] = $eTheme['id'];
		}

		if($eSubtheme->notEmpty()) {
			$arguments['subtheme'] = $eSubtheme['id'];
		}

		if($eLevel->notEmpty()) {
			$arguments['level'] = $eLevel['id'];
		}

		if($all) {
			$arguments['all'] = 1;
		}

		return '/formations'.($arguments ? '?'.http_build_query($arguments) : '');

	}

	/**
	 * La tête de cet onglet pour le membre : le titre de la rubrique et le seul geste qu'il partage
	 * avec l'équipe, les prochaines dates des formations qui lui sont ouvertes.
	 */
	public function getCommunityMemberTitle(\structure\Structure $eStructure, int $datesUpcoming): string {

		return \main\DesignUi::getPageHeader(
			s("Formations"),
			tools: DateUpcomingUi::getButton($eStructure, $datesUpcoming)
		);

	}

	/**
	 * L'onglet « Formations » d'un membre du réseau qui n'est pas de l'équipe : toutes les
	 * formations que le réseau lui montre (`ShareLib::getNetworkCoursesByUser()`), sans le nom du
	 * réseau, que le bandeau du groupe porte déjà. Celles où il est inscrit portent son avancement,
	 * les autres « S'inscrire » (`proposed`, `ShareLib::fillProposed()`). Le filtre « Type » est
	 * celui de la liste de l'équipe (`CourseUi::getCommunityTypeFilter()`).
	 */
	public function getCommunityMember(\structure\Structure $eStructure, \Collection $cCourseShown, array $types, ?string $type): string {

		$h = CourseUi::getCommunityTypeFilter($eStructure, $types, $type);

		$h .= '<div class="util-cards util-cards-3">';
			foreach($cCourseShown as $eCourse) {
				$h .= new CourseUi()->getCard($eCourse, TRUE, FALSE, withAuthor: FALSE, proposed: $eCourse['proposed'], eDateEnrollment: $eCourse['eDateEnrollment']);
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * La section d'une promotion dans « Mes formations », sans filtre : un compte n'y reçoit jamais
	 * assez de formations pour avoir à les trier.
	 */
	private function getMineSection(\Collection $cShare): string {

		$eSection = $cShare->first()['section'];

		$h = \main\DesignUi::getTitle('h2', encode($eSection['name']), '<div><span class="util-annotation">'.encode($eSection['structure']['name']).'</span></div>', 'mt-2');

		$h .= '<div class="util-cards util-cards-3">';
			foreach($cShare as $eShare) {
				$h .= new CourseUi()->getCard($eShare['course'], TRUE, FALSE, eShare: $eShare['course']['eShare']);
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * La section d'un réseau dans « Mes formations » : les formations qu'il montre à ses membres et
	 * où le compte ne s'est pas inscrit (`ShareLib::getNetworkCoursesByUser()`), chacune avec
	 * « S'inscrire » ou « Demande envoyée ». Le titre nomme le réseau, et la carte ne le redit pas,
	 * comme dans l'onglet du réseau (`getCommunityMember()`).
	 */
	private function getMineProposed(\Collection $cCourse): string {

		$h = \main\DesignUi::getTitle('h2', s("Proposées par {value}", encode($cCourse->first()['community']['name'])), class: 'mt-2');

		$h .= '<div class="util-cards util-cards-3">';
			foreach($cCourse as $eCourse) {
				$h .= new CourseUi()->getCard($eCourse, TRUE, FALSE, withAuthor: FALSE, proposed: TRUE, eDateEnrollment: $eCourse['eDateEnrollment']);
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * La tête de « Mes formations », que le gabarit pose au-dessus de la page (`$t->header`) : il
	 * l'écarte de la barre comme le titre de toute autre page.
	 */
	public function getMineHead(bool $hasCatalog): string {

		$catalog = $hasCatalog
			? '<div><a href="/formations" class="btn btn-outline-primary">'.s("Tout le catalogue").'</a></div>'
			: '';

		return \main\DesignUi::getActionBar('<h1>'.s("Mes formations").'</h1>', $catalog);

	}

	/**
	 * « Mes formations ».
	 *
	 * Les formations que les promotions du compte lui ouvrent viennent d'abord, une section par
	 * promotion : c'est le parcours qu'on attend de lui, et chaque carte porte la fenêtre de lecture
	 * de la formation, la plus large de ses promotions. Puis celles qu'il suit et n'a pas finies, où
	 * qu'il s'y soit inscrit, puis celles que ses réseaux lui montrent et où il ne s'est pas inscrit,
	 * une section par réseau, et celles qu'il a suivies en entier pour finir.
	 *
	 * En tête, un rappel par questionnaire de satisfaction reçu et encore ouvert : une personne
	 * connectée qui a perdu l'e-mail y retrouve le lien.
	 *
	 * La page s'ouvre dès qu'une structure est ouverte, le catalogue public seulement avec
	 * l'ouverture à tous : son bouton, dans la tête (`getMineHead()`), ne paraît qu'avec
	 * `$hasCatalog`, que la page pose.
	 */
	public function getMine(\Collection $cDateSupervised, \Collection $cDateAnimable, \Collection $cDateEnrollment, \Collection $ccShareSection, \Collection $ccCourseProposed, \Collection $cCourseRunning, \Collection $cCourseDone, int $started, \Collection $cDateEnrollmentSurvey = new \Collection()): string {

		$h = new DateEnrollmentUi()->getMineSurveys($cDateEnrollmentSurvey);

		if(
			$cDateEnrollmentSurvey->empty() and
			$cDateSupervised->empty() and
			$cDateAnimable->empty() and
			$cDateEnrollment->empty() and
			$ccShareSection->empty() and
			$ccCourseProposed->empty() and
			$cCourseRunning->empty() and
			$cCourseDone->empty()
		) {

			$h .= \main\DesignUi::getBlockEmpty(s("Aucune formation"), s("Les formations où vous vous inscrivez et celles de vos réseaux paraitront ici."));

			return $h;

		}

		$courseUi = new CourseUi();

		$h .= new DateUi()->getSuperviseList($cDateSupervised);
		$h .= new DateUi()->getAnimateList($cDateAnimable);
		$h .= new DateEnrollmentUi()->getMineList($cDateEnrollment);

		foreach($ccShareSection as $cShare) {
			$h .= $this->getMineSection($cShare);
		}

		if($cCourseRunning->notEmpty()) {

			$h .= \main\DesignUi::getTitle('h2', s("À suivre"), ($started > 0) ? '<div><span class="util-annotation">'.p("{value} formation commencée", "{value} formations commencées", $started).'</span></div>' : '', 'mt-2');

			$h .= '<div class="util-cards util-cards-3">';

				foreach($cCourseRunning as $eCourse) {

					if($eCourse['remaining'] === 0) {
						$annotation = '';
					} else if($eCourse['remainingMinutes'] === NULL) {
						$annotation = p("Il reste {value} leçon", "Il reste {value} leçons", $eCourse['remaining']);
					} else {
						$annotation = p("Il reste {value} leçon, {duration}", "Il reste {value} leçons, {duration}", $eCourse['remaining'], ['duration' => CourseUi::getDuration($eCourse['remainingMinutes'])]);
					}

					$h .= $courseUi->getCard($eCourse, TRUE, FALSE, $annotation, linked: $eCourse['isReadable']);

				}

			$h .= '</div>';

		}

		foreach($ccCourseProposed as $cCourse) {
			$h .= $this->getMineProposed($cCourse);
		}

		if($cCourseDone->notEmpty()) {

			$h .= \main\DesignUi::getTitle('h2', s("Suivies en entier"), class: 'mt-2');

			$h .= '<div class="util-cards util-cards-3">';
				foreach($cCourseDone as $eCourse) {
					$h .= $courseUi->getCard($eCourse, TRUE, FALSE, linked: $eCourse['isReadable']);
				}
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * La diffusion dans l'éditeur, qui a pris la place de la page Mode de diffusion et catalogue :
	 * son onglet pour une formation en ligne, l'onglet Organisation pour une formation à dates.
	 */
	public static function urlCourse(Course $eCourse, string $origin = ''): string {
		return CourseUi::urlEdition($eCourse).'?tab='.($eCourse->isDated() ? 'organisation' : 'diffusion').($origin === '' ? '' : '&origin='.$origin);
	}

	public static function urlAdmin(): string {
		return '/learning/admin/catalogue';
	}

	/**
	 * La marque du catalogue dans la colonne Diffusion de la liste du réseau, à la suite des publics
	 * atteints, pour ce qui attend une réponse ou une correction : demandée, refusée, retirée par
	 * l'équipe. Acceptée, la formation compte « Catalogue » parmi ses publics, sans marque
	 * (`CourseUi::getNetworkDiffusion()`). `catalogBadge` est posé par `CourseLib::fillCatalogBadge()` ;
	 * `private` y veut dire « retirée par l'équipe », la seule formation privée qui se signale, parce
	 * que sa page porte le motif. La marque garde la taille des autres marques de la ligne.
	 */
	public static function getBadge(Course $eCourse): string {

		if(
			$eCourse['catalogBadge'] === NULL or
			$eCourse['catalogBadge'] === Course::ACCEPTED
		) {
			return '';
		}

		[$class, $label] = self::getCatalogState($eCourse['catalogBadge']);

		return '<a href="'.self::urlCourse($eCourse).'" class="btn btn-badge badge '.$class.'">'.$label.'</a>';

	}

	/**
	 * La teinte et le mot de la place au catalogue, que la liste du réseau (`getBadge()`) et la
	 * Diffusion (`getCatalogDeck()`) partagent.
	 *
	 * @return array{0: string, 1: string}
	 */
	protected static function getCatalogState(string $catalog): array {

		return match($catalog) {
			Course::PROPOSED => ['badge-info', s("Demandée")],
			Course::ACCEPTED => ['badge-success', s("Au catalogue")],
			Course::REFUSED => ['badge-danger', s("Refusée")],
			Course::PRIVATE => ['badge-danger', s("Retirée")],
		};

	}

	/**
	 * L'onglet Diffusion de l'éditeur d'une formation de réseau, qui répond à « qui voit cette
	 * formation » (lot G9 du chantier groupe) : un deck par public, dans l'ordre où ils s'ajoutent,
	 * la page publique du réseau, ses membres, puis le catalogue public, chacun avec son état et son
	 * geste, puis le paiement du stagiaire d'une formation en ligne, qui ne change pas qui la voit
	 * (une date porte le sien dans sa roue, `DateUi::getGear()`), et la carte de la formation telle
	 * qu'un visiteur la lira au catalogue. Le classement et la présentation se corrigent dans le
	 * panneau de la formation, que l'aperçu ouvre. L'onglet n'a qu'un geste plein, l'e-mail tant
	 * qu'elle reste à faire (`Course::isAnnouncePending()`), puis la demande au catalogue, qui passe
	 * en contour d'ici là.
	 *
	 * Le catalogue, le paiement et l'aperçu ne paraissent que sous `acceptCatalog()` (`withCatalog`,
	 * posé par la page) : la production ne connait que les deux premiers publics. L'aperçu reste
	 * alors quelle que soit la place au catalogue, parce que la carte se lit aussi ailleurs (« Mes
	 * formations » des stagiaires d'une promotion) et que son panneau corrige la présentation.
	 */
	public function getCourse(Course $eCourse): string {

		$eCourse->expects(['withCatalog']);

		// Elle ouvre l'onglet Diffusion d'une formation en ligne, et suit son titre dans l'organisation
		// d'une formation à dates : sans marge haute (`CourseUi::getEditionTabs()`).
		$h = '<div>';
			$h .= $this->getPublicDeck($eCourse);
			$h .= $this->getMembersDeck($eCourse);
			if($eCourse['withCatalog']) {
				$h .= $this->getCatalogDeck($eCourse);

				if($eCourse->isDated() === FALSE) {
					$h .= $this->getPaymentDeck($eCourse);
				}

			}
		$h .= '</div>';

		if($eCourse['withCatalog'] === FALSE) {
			return $h;
		}

		$h .= \main\DesignUi::getTitle('h3', s("Aperçu au catalogue"), '<div><a href="/learning/course:updateSettings?id='.$eCourse['id'].'" class="btn btn-outline-primary">'.\Asset::icon('pencil').' '.s("Modifier la présentation").'</a></div>', 'mt-2');

		$h .= '<div class="util-cards util-cards-2 util-cards-start">';
			$h .= new CourseUi()->getCard($eCourse, FALSE, TRUE);
		$h .= '</div>';

		return $h;

	}

	/**
	 * La page publique du réseau, où toute formation publiée paraît et prend ses inscriptions. Le
	 * geste qui l'y met est « Publier », dans la tête de l'éditeur : le deck n'en a pas d'autre que
	 * d'aller voir la page. Sa date est celle de la première publication, qu'une republication ne
	 * déplace pas (`CourseLib::update()`). La page ne montre une formation datée que par ses dates à
	 * venir : sans date, la bande le dit.
	 */
	protected function getPublicDeck(Course $eCourse): string {

		$eCourse->expects(['eCommunity', 'publishedAt']);

		if($eCourse['status'] === Course::DRAFT) {
			return $this->getDeck(s("Page publique du réseau"), NULL, '', [], '', state: self::getState(s("Pas publiée")));
		}

		$door = '<a href="'.DatePublicUi::urlList($eCourse['eCommunity']).'" target="_blank" class="btn btn-outline-primary">'.\Asset::icon('box-arrow-up-right').' '.s("Voir la page publique").'</a>';

		$isHidden = (
			$eCourse->isDated() and
			$eCourse['hasDateUpcoming'] === FALSE
		);

		$bands = $isHidden ? [s("La page montrera la formation dès qu'elle aura une date à venir.")] : [];

		return $this->getDeck(s("Page publique du réseau"), NULL, s("Depuis le {value}", \util\DateUi::textual($eCourse['publishedAt'], \util\DateUi::DATE)), $bands, $door, state: self::getState(s("Publiée"), 'badge-success'));

	}

	/**
	 * Les membres du réseau, hors de son équipe : ils voient la formation dès qu'elle est publiée,
	 * sur leur accueil et dans Mes formations, et le deck le dit avec leur nombre. Une formation
	 * datée ne s'y montre qu'avec une date à venir (`hasDateUpcoming`). Son geste est l'e-mail
	 * d'annonce, qui ne cache ni ne montre rien (décision du 10/12, maquette G202), daté de son
	 * premier envoi (`announcedAt`, posé par `ShareLib::fillShares()`).
	 *
	 * Ses deux gestes ouvrent le panneau d'envoi, sous `acceptShareAudience()` : « Envoyer l'e-mail »
	 * tant qu'il n'est pas parti, puis « Leur envoyer l'e-mail » quand des membres ne l'ont pas reçu
	 * (`unannounced`, posé par la page). Sans cette condition, formation en brouillon, sans date à
	 * venir ou réseau sans membre hors de l'équipe, le deck n'a pas de porte, le POST étant refusé.
	 * Dépubliée après l'envoi, la formation le garde, et ne le renvoie pas à sa republication.
	 */
	protected function getMembersDeck(Course $eCourse): string {

		$eCourse->expects(['cShare', 'members']);

		$title = s("Membres du réseau");

		if($eCourse['status'] === Course::DRAFT) {
			return $this->getDeck($title, NULL, s("Les membres la verront quand vous la publierez."), [], '');
		}

		if($eCourse['members'] === 0) {
			return $this->getDeck($title, NULL, s("Aucun membre"), [s("Le réseau n'a encore aucun membre hors de son équipe.")], '');
		}

		$sent = (
			$eCourse['cShare']->notEmpty() and
			$eCourse['cShare']->first()['announcedAt'] !== NULL
		);

		$more = $sent ? '<p class="mt-1"><span class="badge badge-success badge-dot">'.s("E-mail envoyé le {value}", \util\DateUi::textual($eCourse['cShare']->first()['announcedAt'], \util\DateUi::DATE)).'</span></p>' : '';

		$isWaiting = (
			$eCourse->isDated() and
			$eCourse['hasDateUpcoming'] === FALSE
		);

		if($isWaiting) {
			return $this->getDeck($title, NULL, s("Visible dès qu'une date est à venir"), [], '', $more);
		}

		$value = p("Visible par {value} membre", "Visible par {value} membres", $eCourse['members']);

		if($sent === FALSE) {
			$door = '<a href="/learning/course:share?id='.$eCourse['id'].'" class="btn btn-primary">'.\Asset::icon('envelope').' '.s("Envoyer l'e-mail").'</a>';
		} else if($eCourse['unannounced'] > 0) {
			$more .= '<p class="util-annotation">'.p("<b>{value} membre</b> pas encore prévenu", "<b>{value} membres</b> pas encore prévenus", $eCourse['unannounced']).'</p>';
			$door = '<a href="/learning/course:share?id='.$eCourse['id'].'" class="btn btn-outline-primary">'.\Asset::icon('envelope').' '.s("Leur envoyer l'e-mail").'</a>';
		} else {
			$door = '';
		}

		return $this->getDeck($title, NULL, $value, [], $door, $more);

	}

	/**
	 * La place au catalogue public, avec son geste : l'état en pastille à droite de la tête, sa date
	 * sous le titre, et dans la bande d'état ce que l'équipe en a dit, que la teinte du deck colore.
	 * Les mots et les teintes sont ceux de la colonne Diffusion de la liste (`getCatalogState()`).
	 *
	 * Une formation en brouillon ne se propose pas au catalogue (`Course::catalog.published`) : le deck
	 * n'a pas de geste, et la pastille « Brouillon » de la tête de l'éditeur dit pourquoi, à côté de
	 * « Publier ». Retenue puis dépubliée, elle garde sa place au catalogue. Une formation datée sans
	 * date à venir n'a rien à proposer (`offered`, posé par la page, étape `Course::catalog.offer`) :
	 * la demande reste en vue, éteinte, et la ligne sous le titre dit ce qui l'ouvre.
	 *
	 * Une formation privée qui porte un motif en a été retirée par l'équipe : le deck le dit, avec le
	 * motif, jusqu'à la demande suivante, qui l'efface.
	 */
	protected function getCatalogDeck(Course $eCourse): string {

		$eCourse->expects(['offered']);

		$title = s("Catalogue public");
		$isPublished = ($eCourse['status'] === Course::PUBLISHED);

		$again = $isPublished ? $this->getRequestButton($eCourse, s("Demander à nouveau")) : '';
		$withdraw = '<a data-ajax="/learning/course:doCatalogWithdraw" post-id="'.$eCourse['id'].'" class="btn btn-outline-primary" data-confirm="'.s("Retirer la formation du catalogue ? Pour l'y remettre, il faudra une nouvelle demande.").'" data-waiter>'.s("Retirer du catalogue").'</a>';

		switch($eCourse['catalog']) {

			case Course::PRIVATE :

				if($eCourse['catalogReason'] !== NULL) {
					return $this->getDeck($title, 'danger', s("Depuis le {value}", $this->getDate($eCourse)), [$this->getReason($eCourse)], $again, state: self::getCatalogPill(Course::PRIVATE));
				}

				$state = self::getState(s("Hors catalogue"));

				if($isPublished === FALSE) {
					return $this->getDeck($title, NULL, '', [], '', state: $state);
				}

				if($eCourse['offered'] === FALSE) {
					return $this->getDeck($title, NULL, s("Ajoutez d'abord une date à venir"), [], '<a class="btn btn-outline-primary disabled">'.s("Demander la mise au catalogue").'</a>', state: $state);
				}

				return $this->getDeck($title, NULL, '', [], $this->getRequestButton($eCourse, s("Demander la mise au catalogue")), state: $state);

			case Course::PROPOSED :

				$withdrawRequest = '<a data-ajax="/learning/course:doCatalogWithdraw" post-id="'.$eCourse['id'].'" class="btn btn-outline-primary" data-confirm="'.s("Retirer la demande de mise au catalogue ?").'" data-waiter>'.s("Retirer la demande").'</a>';

				return $this->getDeck($title, 'info', s("Envoyée le {value}", $this->getDate($eCourse)), [s("L'équipe de Ouvretaferme relit la formation avant de la mettre au catalogue.")], $withdrawRequest, state: self::getCatalogPill(Course::PROPOSED));

			case Course::ACCEPTED :

				$doors = $isPublished
					? '<a href="'.CourseUi::url($eCourse).'" target="_blank" class="btn btn-outline-primary">'.\Asset::icon('box-arrow-up-right').' '.s("Voir la fiche publique").'</a>'.$withdraw
					: $withdraw;

				// En brouillon, la fiche ne parait pas au catalogue qui la retient : la pastille perd son vert
				[, $label] = self::getCatalogState(Course::ACCEPTED);

				$state = $isPublished
					? self::getCatalogPill(Course::ACCEPTED)
					: self::getState($label);

				return $this->getDeck($title, NULL, s("Depuis le {value}", $this->getDate($eCourse)), [], $doors, state: $state);

			case Course::REFUSED :

				return $this->getDeck($title, 'danger', s("Depuis le {value}", $this->getDate($eCourse)), [$this->getReason($eCourse)], $again, state: self::getCatalogPill(Course::REFUSED));

		}

	}

	/**
	 * Un deck de l'onglet : son titre, la valeur dessous, ce qui la complète (`$more`, des chiffres ou
	 * une adresse), une bande d'état par chose à dire, et ses portes à droite de la tête. `$state`
	 * est la pastille d'un public, à droite de la tête, avant les portes (`getState()`). La teinte ne
	 * colore que la bande d'état (`util-deck-accent-*`) : un état sans bande n'en prend pas.
	 */
	protected function getDeck(string $title, ?string $color, string $value, array $bands, string $doors, string $more = '', string $state = ''): string {

		$h = '<div class="util-deck mb-1'.($color === NULL ? '' : ' util-deck-accent-'.$color).'">';
			$h .= \main\DesignUi::getDeckHeadVisual('', $title, $value, aside: $state, more: $more, after: ($doors === '') ? '' : '<div class="util-deck-doors">'.$doors.'</div>');
			foreach($bands as $band) {
				$h .= '<div class="util-deck-band util-deck-band-state">'.$band.'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * La pastille d'un public. Sans teinte, l'état n'est pas encore atteint (« Pas publiée », « Hors
	 * catalogue ») et se lit à contour, comme ce qui reste à faire (`ProgressUi`).
	 */
	protected static function getState(string $label, string $class = 'badge-draft badge-outline'): string {
		return '<span class="badge '.$class.' badge-dot">'.$label.'</span>';
	}

	protected static function getCatalogPill(string $catalog): string {

		[$class, $label] = self::getCatalogState($catalog);

		return self::getState($label, $class);

	}

	/**
	 * Le paiement du stagiaire d'une formation en ligne, avec le montant que le paiement en ligne
	 * encaisse quand c'est le sien, et le geste qui le change.
	 */
	protected function getPaymentDeck(Course $eCourse): string {

		$figures = '';

		if(
			$eCourse['offer'] === Course::TRAINEE and
			$eCourse['price'] !== NULL
		) {
			$figures = '<div class="util-deck-figures">'.\main\DesignUi::getDeckFigure(s("Montant payé en ligne"), CourseUi::getAmount($eCourse['price'])).'</div>';
		}

		$door = '<a href="/learning/course:updateOffer?id='.$eCourse['id'].'" class="btn btn-outline-primary">'.\Asset::icon('pencil').' '.s("Modifier le paiement").'</a>';

		return $this->getDeck(s("Paiement du stagiaire"), NULL, CourseUi::getPayment($eCourse), [], $door, $figures);

	}

	/**
	 * La demande au catalogue est le geste plein de l'onglet, sauf tant que l'annonce aux membres
	 * reste à faire : le premier public qui manque, dans l'ordre des decks, porte le plein.
	 */
	protected function getRequestButton(Course $eCourse, string $label): string {

		$class = $eCourse->isAnnouncePending() ? 'btn-outline-primary' : 'btn-primary';

		return '<a data-ajax="/learning/course:doCatalogRequest" post-id="'.$eCourse['id'].'" class="btn '.$class.'" data-waiter>'.$label.'</a>';

	}

	protected function getReason(Course $eCourse): string {
		return \util\TextUi::multiline($eCourse['catalogReason']);
	}

	protected function getDate(Course $eCourse): string {
		return \util\DateUi::textual($eCourse['catalogAt'], \util\DateUi::DATE);
	}

	/**
	 * L'onglet Catalogue public de l'administration : les demandes à juger d'abord, puis les
	 * formations de réseau retenues, puis « Premiers pas » (lot catalogue-attractif), que l'équipe
	 * choisit parmi tout le catalogue, puis les refus en cours, que le réseau n'a pas encore corrigés.
	 */
	public function getAdmin(\Collection $cCourseProposed, \Collection $cCourseAccepted, \Collection $cCourseFeatured, \Collection $cCourseRefused): string {

		$h = \main\DesignUi::getActionBar('<h1>'.s("Formations").'</h1>');

		$h .= CourseUi::getAdminTabs('catalog');

		$h .= $this->getAdminList($cCourseProposed, s("Demandes"), s("Envoyée le"), s("Aucune demande en attente."), '');
		$h .= $this->getAdminList($cCourseAccepted, s("Au catalogue"), s("Depuis le"), s("Aucune formation de réseau au catalogue."), 'mt-2');
		$h .= $this->getAdminList($cCourseFeatured, s("Premiers pas"), s("Depuis le"), s("Aucune formation choisie pour ouvrir le catalogue."), 'mt-2', featured: TRUE);
		$h .= $this->getAdminList($cCourseRefused, s("Refus"), s("Refusée le"), s("Aucun refus en cours."), 'mt-2');

		return $h;

	}

	/**
	 * Un tableau par état, aux mêmes colonnes : l'auteur et la date passent sous le nom sous 575 px.
	 * Les gestes suivent l'état de la ligne, que les trois listes ne mêlent pas. « Premiers pas »
	 * (`$featured`) mêle l'équipe et les réseaux : la colonne dit l'auteur et non plus le réseau, la
	 * date est celle du choix, et le titre porte « Ajouter ».
	 */
	protected function getAdminList(\Collection $cCourse, string $title, string $dateLabel, string $empty, string $class, bool $featured = FALSE): string {

		$h = \main\DesignUi::getTitle('h3', $title.' '.\main\DesignUi::getCounter($cCourse->count()), $featured ? '<div><a href="/learning/admin/catalog:feature" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter").'</a></div>' : '', $class);

		if($cCourse->empty()) {
			return $h.'<div class="util-empty">'.$empty.'</div>';
		}

		$h .= '<div class="util-table util-table-hover learning-table-catalog">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Formation").'</div>';
				$h .= '<div class="hide-xs-down">'.($featured ? s("Auteur") : s("Réseau")).'</div>';
				$h .= '<div class="hide-xs-down">'.$dateLabel.'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($cCourse as $eCourse) {

				$context = array_filter([
					$eCourse['theme']->empty() ? NULL : encode($eCourse['theme']['name']),
					CourseUi::getLevel($eCourse)
				]);

				$date = \util\DateUi::numeric($featured ? $eCourse['featuredAt'] : $eCourse['catalogAt'], \util\DateUi::DATE);
				$author = CourseUi::getAuthor($eCourse);

				$h .= '<div class="util-table-row">';
					$h .= '<div>';
						$h .= '<a href="'.CourseUi::url($eCourse).'"><b>'.encode($eCourse['name']).'</b></a>';
						$h .= '<div>'.CourseUi::getTypeBadge($eCourse, picto: TRUE).'<span class="util-annotation">'.implode(' · ', $context).'</span></div>';
						$h .= '<div class="util-annotation hide-sm-up">'.$author.' · '.$date.'</div>';
						if($eCourse['catalog'] === Course::REFUSED) {
							$h .= '<div class="mt-1">'.\util\TextUi::multiline($eCourse['catalogReason']).'</div>';
						}
					$h .= '</div>';
					$h .= '<div class="hide-xs-down">'.$author.'</div>';
					$h .= '<div class="hide-xs-down">'.$date.'</div>';
					$h .= '<div class="learning-row-actions">'.($featured ? $this->getFeaturedActions($eCourse) : $this->getAdminActions($eCourse)).'</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/** « Accepter » passe sans panneau ; refuser et retirer demandent un motif. */
	protected function getAdminActions(Course $eCourse): string {

		$h = '<a href="'.CourseUi::url($eCourse).'" class="btn btn-only-icon btn-outline-primary">'.\Asset::icon('eye').'</a>';

		switch($eCourse['catalog']) {

			case Course::PROPOSED :
				$h .= '<a data-ajax="/learning/admin/catalog:doAccept" post-id="'.$eCourse['id'].'" class="btn btn-outline-primary" data-waiter>'.s("Accepter").'</a>';
				$h .= '<a href="/learning/admin/catalog:refuse?id='.$eCourse['id'].'" class="btn btn-outline-primary">'.s("Refuser").'</a>';
				break;

			case Course::ACCEPTED :
				$items = '<a href="/learning/admin/catalog:remove?id='.$eCourse['id'].'" class="dropdown-item">'.s("Retirer du catalogue").'</a>';
				$h .= \main\DesignUi::getGear($items, encode($eCourse['name']));
				break;

		}

		return $h;

	}

	/** Retirer des premiers pas se défait par « Ajouter » : sans motif ni confirmation. */
	protected function getFeaturedActions(Course $eCourse): string {

		$h = '<a href="'.CourseUi::url($eCourse).'" class="btn btn-only-icon btn-outline-primary">'.\Asset::icon('eye').'</a>';
		$items = '<a data-ajax="/learning/admin/catalog:doUnfeature" post-id="'.$eCourse['id'].'" class="dropdown-item" data-waiter>'.s("Retirer des premiers pas").'</a>';
		$h .= \main\DesignUi::getGear($items, encode($eCourse['name']));

		return $h;

	}

	/**
	 * Le panneau « Ajouter » de « Premiers pas » : une formation du catalogue à choisir, qui prend la
	 * dernière place de la rangée.
	 */
	public function feature(\Collection $cCourse): \Panel {

		if($cCourse->empty()) {
			$h = '<div class="util-empty">'.s("Toutes les formations du catalogue sont déjà dans les premiers pas.").'</div>';
		} else {

			$form = new \util\FormUi();

			$h = $form->openAjax('/learning/admin/catalog:doFeature');

				$h .= $form->group(
					s("Formation"),
					$form->select('id', $cCourse->makeArray(fn(Course $eCourse) => [
						'value' => $eCourse['id'],
						'label' => $eCourse['name']
					]), NULL, ['required' => TRUE])
				);

				$h .= $form->group(
					content: $form->submit(s("Ajouter aux premiers pas"))
				);

			$h .= $form->close();

		}

		return new \Panel(
			id: 'panel-learning-catalog-feature',
			title: s("Ajouter aux premiers pas"),
			body: $h
		);

	}

	/**
	 * Le panneau du motif, pour refuser une demande (`refuse`) ou retirer une formation du catalogue
	 * (`remove`). Le bouton porte le même libellé que le titre : c'est le geste, et non un
	 * enregistrement.
	 */
	public function decide(Course $eCourse, string $gesture): \Panel {

		[$title, $action] = match($gesture) {
			'refuse' => [s("Refuser la demande"), '/learning/admin/catalog:doRefuse'],
			'remove' => [s("Retirer du catalogue"), '/learning/admin/catalog:doRemove'],
		};

		$form = new \util\FormUi();

		$h = $form->openAjax($action);

			$h .= $form->hidden('id', $eCourse);

			$h .= $form->dynamicGroup($eCourse, 'catalogReason*');

			$h .= $form->group(
				content: $form->submit($title)
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-catalog-'.$gesture,
			title: $title,
			subTitle: CourseUi::getTypeBadge($eCourse, picto: TRUE).encode($eCourse['name']).' · '.encode($eCourse['community']['name']),
			body: $h
		);

	}

}
?>
