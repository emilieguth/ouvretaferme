<?php
namespace learning;

/**
 * Les prochaines dates d'un réseau, toutes formations confondues, en page sœur de sa liste de
 * formations. L'équipe y lit chaque date avec ses comptes, son prix et ce qui lui reste à faire ; le
 * membre qui n'est pas de l'équipe n'y lit que les dates des formations que le réseau lui ouvre,
 * avec le geste de la fiche, et jamais les comptes des autres inscrits.
 *
 * Les lignes se groupent par mois, dont le titre porte l'année : un jour ne la redit pas. Les
 * horaires se lisent sous le jour, le lieu sous le nom de la formation, et le type par son seul
 * pictogramme, que le nom et le filtre de la liste voisine ont appris à lire.
 */
class DateUpcomingUi {

	/**
	 * La page qui pose la carte d'une formation (`getHighlightCourse()`) : l'accueil des producteurs, le
	 * catalogue de /presentation/formations, la page publique des formations d'un réseau.
	 */
	const FOR_HOME = 'home';
	const FOR_CATALOG = 'catalog';
	const FOR_NETWORK = 'network';

	public function __construct() {
		\Asset::css('learning', 'learning.css');
		\Asset::js('learning', 'learning.js');
	}

	public static function url(\structure\Structure $eStructure): string {
		return '/groupe/'.$eStructure['id'].'/formations/dates';
	}

	/**
	 * Le bouton des prochaines dates dans la tête de la page Formations du membre, avec le nombre de
	 * dates que la page qu'il ouvre listera ; l'équipe les a en onglet (`CourseUi::getCommunityTabs()`).
	 * Un groupe de formation ne date pas ses formations et n'a pas le bouton. Sous 576 px, il ne garde
	 * que son pictogramme et son compteur.
	 */
	public static function getButton(\structure\Structure $eStructure, int $dates): string {

		if($eStructure->isNetwork() === FALSE) {
			return '';
		}

		return '<a href="'.self::url($eStructure).'" class="btn btn-outline-primary">'.\main\DesignUi::getGestureLabel('calendar3', s("Dates")).self::getCounter($dates).'</a>';

	}

	/**
	 * La tête du membre qui n'est pas de l'équipe. `$back` dit qu'une liste de formations l'attend sur
	 * `/groupe/{id}/formations` : sans formation ouverte, cette page renvoie l'encadrant ici, et le
	 * retour le ramènerait sur la même page.
	 */
	public function getTitle(\structure\Structure $eStructure, int $dates, bool $back): string {

		return \main\DesignUi::getPageHeader(
			s("Dates").self::getCounter($dates),
			back: $back ? '/groupe/'.$eStructure['id'].'/formations' : '',
			backLabel: $back ? s("Formations") : ''
		);

	}

	/**
	 * La tuile du tableau de bord de l'équipe : les prochaines dates du réseau en un graphique, puis
	 * les premières en liste, chacune avec ses inscrits, et les demandes qui attendent une
	 * confirmation, que la liste des inscriptions montre (`DateEnrollmentLastUi::url()`). `$cDate` ne
	 * porte que les premières dates, `$cDateChart` toutes, avec l'échelle de
	 * `NetworkHomeLib::getChart()`. Sans date à venir, pas de tuile : une demande ne vise qu'une date
	 * à venir. Planche « formations-compta-tableau-de-bord-reseau-piste-1 »
	 * (« Plus visuel », piste B, retenue le 2026-12-02).
	 *
	 * `$wide` pose la tuile seule sur la largeur, sur l'accueil d'un encadrant : le chiffre et le
	 * graphique à gauche, la liste à droite, l'un sous l'autre sous 768 px (`util-split`). Le graphique
	 * n'y paraît qu'à partir de trois dates : en deçà, ses barres ne disent rien que la liste ne dise,
	 * et la tuile garde la forme des autres, le chiffre en tête et la liste dessous (décidé le 2026-12-06).
	 */
	public function getDashboard(\structure\Structure $eStructure, \Collection $cDate, int $dates, int $requested, \Collection $cDateChart, array $chart, bool $wide = FALSE): string {

		if($dates === 0) {
			return '';
		}

		$chartVisible = ($wide === FALSE or $dates >= 3);
		$split = ($wide and $chartVisible);

		$h = '';

		if($split) {
			$h .= '<div class="util-split util-split-equal">';
				$h .= '<div>';
		}

		$h .= \structure\StructureCommunityUi::getDashboardFigure($dates, p("date à venir", "dates à venir", $dates));

		if($chartVisible) {
			$h .= $this->getChart($cDateChart, $chart);
		}

		if($split) {
				$h .= '</div>';
				$h .= '<div>';
		}

		$rows = '';

		if($requested > 0) {
			$rows .= \main\DesignUi::getRow('div', '<a href="'.DateEnrollmentLastUi::url($eStructure).'"><b>'.p("{value} demande d'inscription à confirmer", "{value} demandes d'inscription à confirmer", $requested).'</b></a>');
		}

		foreach($cDate as $eDate) {

			$cells = '<div>';
				// Le jour sur la ligne de la formation (décidé le 2026-12-10).
				$cells .= self::getDay($eDate, '<a href="'.DateEnrollmentUi::urlList($eDate).'">'.encode($eDate['course']['name']).'</a>');
				$cells .= self::getGauge($eDate);
			$cells .= '</div>';

			$rows .= \main\DesignUi::getRow('div', $cells);

		}

		$h .= \main\DesignUi::getRows($rows);

		$h .= \structure\StructureCommunityUi::getDashboardMore(self::url($eStructure), s("Toutes les dates"));

		if($split) {
				$h .= '</div>';
			$h .= '</div>';
		}

		return \structure\StructureCommunityUi::getDashboardTile('learning', s("Formations"), $h, $wide);

	}

	/**
	 * La prochaine date que l'encadrant anime, en feuille de calendrier sur son accueil du réseau :
	 * « Aujourd'hui » ou « Demain » au-dessus du jour quand elle est si proche, le nom du jour sinon,
	 * puis la formation, ses horaires, son lieu et ses inscrits, et le bouton de la liste des inscrits.
	 * Planche « formations-compta-accueil-encadrant » (piste C).
	 */
	public function getSupervisedCard(Date $eDate): string {

		$day = substr($eDate['startAt'], 0, 10);

		$banner = match($day) {
			\Clock::date() => s("Aujourd'hui"),
			date('Y-m-d', strtotime(\Clock::date().' + 1 DAY')) => s("Demain"),
			default => DateUi::getDayName($day)
		};

		$place = $eDate->getPlace();

		// La feuille dit déjà le jour d'une date qui tient en un : seules ses heures la suivent.
		$when = ($day === substr($eDate['endAt'], 0, 10)) ? self::getHours($eDate) : self::getWhenLine($eDate);

		$h = '<h3 class="util-tile-title"><span class="util-icon util-icon-sm util-icon-round util-icon-muted">'.\Asset::icon(CourseUi::getType($eDate['course']['type'])[0][0]).'</span><a href="'.DateEnrollmentUi::urlList($eDate).'">'.encode($eDate['course']['name']).'</a></h3>';
		$h .= '<p class="mb-1">'.$when.'</p>';
		$h .= '<p class="util-annotation mb-1">'.implode(' · ', array_filter([($place === NULL) ? '' : encode($place), self::getTaken($eDate), ...self::getMarks($eDate)])).'</p>';
		$h .= '<a href="'.DateEnrollmentUi::urlList($eDate).'" class="btn btn-primary">'.\Asset::icon('people').' '.s("Voir les inscrits").'</a>';

		return \main\DesignUi::getTileCalendar($banner, $day, $h);

	}

	/**
	 * Une barre par date, par la règle de `getFill()` : les inscrits en part des places, le pointillé
	 * aux places, la part au-dessus en orange (`util-bars-limit`, comme la pépinière,
	 * `production/series/ui/Nursery.u.php`). Chaque barre mène aux inscrits de sa date, l'axe nomme
	 * les jours, ceux d'un même jour sous un seul libellé, chacun avec son mois (décidé le 2026-12-05).
	 * Au survol, la bulle d'une barre dit sa formation, son jour, ses inscrits et ses places ; la liste
	 * sous le graphique ne dit les places que des `DateLib::DASHBOARD_MAX` premières dates, les autres
	 * se lisent dans Toutes les dates. Sans aucun plafond, pas de graphique.
	 */
	protected function getChart(\Collection $cDateChart, array $chart): string {

		if($chart['seats'] === NULL) {
			return '';
		}

		$bars = array_sum($chart['days']);

		$h = '<div class="util-bars util-bars-limit color-success mt-1" style="--bars: '.$bars.'; --bars-height: 4rem; --bars-limit: '.round(1 / $chart['max'], 4).'" data-dates-tip-taken="'.s("Inscrits").'" data-dates-tip-seats="'.s("Places").'">';

			foreach($cDateChart as $eDate) {

				if($eDate['seats'] === NULL) {
					continue;
				}

				$part = $eDate['taken'] / $eDate['seats'];
				$style = '--bar: '.round($part / $chart['max'], 4);

				if($part > 1) {
					$style .= '; --short: '.round(($part - 1) / $part, 4);
				}

				$h .= '<a href="'.DateEnrollmentUi::urlList($eDate).'" style="'.$style.'" data-dates-tip="'.encode($eDate['course']['name']).'" data-dates-tip-day="'.\util\DateUi::textual($eDate['startAt'], \util\DateUi::DAY_MONTH).'" data-dates-tip-values="'.$eDate['taken'].' '.$eDate['seats'].'"></a>';

			}

		$h .= '</div>';

		$h .= '<div class="util-bars-axis" style="--bars: '.$bars.'">';

			foreach($chart['days'] as $day => $count) {

				$h .= '<span'.($count > 1 ? ' style="grid-column: span '.$count.'"' : '').'>'.\util\DateUi::dayMonthShort($day).'</span>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La barre d'une date dans la tuile, suivie de sa formule à toutes les largeurs : les barres ont
	 * une même largeur, donc la formule commence au même bord d'une date à l'autre.
	 */
	protected static function getGauge(Date $eDate): string {

		if($eDate['seats'] === NULL) {
			return '';
		}

		return '<div class="flex-align-center"><div class="learning-dates-gauge">'.self::getFill($eDate).'</div><span class="util-annotation">'.self::getTaken($eDate).'</span></div>';

	}

	/**
	 * La barre d'une date, la même dans la tuile des dates et dans les dernières inscriptions : les
	 * inscrits en vert jusqu'aux places, au-delà en orange, et un trait aux places quand la barre les
	 * dépasse (`util-progress-marked`). La piste vaut le plus grand des deux. Au survol, chaque part dit
	 * ses nombres dans sa bulle. L'attente n'est pas dessinée, le texte voisin la dit. Une date sans
	 * plafond n'a pas de barre.
	 */
	public static function getFill(Date $eDate): string {

		if($eDate['seats'] === NULL) {
			return '';
		}

		$taken = min($eDate['taken'], $eDate['seats']);
		$over = ($eDate['taken'] > $eDate['seats']);

		$parts = [
			[$taken, 'success', ['data-dates-tip' => p("{value} place prise sur {seats}", "{value} places prises sur {seats}", $taken, ['seats' => $eDate['seats']])]],
		];

		if($over) {
			$parts[] = [$eDate['taken'] - $eDate['seats'], 'warning', ['data-dates-tip' => p("{value} inscrit au-delà des {seats} places", "{value} inscrits au-delà des {seats} places", $eDate['over'], ['seats' => $eDate['seats']])]];
		}

		return \main\DesignUi::getProgress($parts, max($eDate['seats'], $eDate['taken']), $over ? $eDate['seats'] : NULL, TRUE);

	}

	/**
	 * La marque d'une date (`over`, posé par `DateEnrollmentLib::fillCounts()`) : sur une date au-delà
	 * de ses places, le nombre d'inscrits en trop, dans l'encre d'état orange du socle, plus foncée que
	 * `color-warning`, qui n'atteint pas 4,5:1 sur la tuile ; « Complet » sur une date pile pleine ;
	 * rien sinon (décidé le 2026-12-02, encre le 2026-12-03).
	 */
	private static function getMark(Date $eDate): string {

		if($eDate['over'] === NULL or $eDate['over'] < 0) {
			return '';
		}

		if($eDate['over'] === 0) {
			return '<span class="badge badge-success badge-dot">'.s("Complet").'</span>';
		}

		return '<b class="util-text-state util-deck-accent-warning">'.s("+{value}", $eDate['over']).'</b>';

	}

	/** La marque d'une date, puis ceux qui attendent une place. */
	private static function getMarks(Date $eDate): array {
		return array_filter([
			self::getMark($eDate),
			($eDate['waiting'] > 0) ? s("{value} en attente", $eDate['waiting']) : ''
		]);
	}

	/**
	 * La ligne du jour d'une date : la marque et l'attente se lisent en face du jour, à toutes les
	 * largeurs (décidé le 2026-12-03, le téléphone aligné sur le bureau le 2026-12-06). La formule des
	 * inscrits suit la barre de la tuile (`getGauge()`), et la barre seule les dit dans les dernières
	 * inscriptions (décidé le 2026-12-05). Une date sans plafond n'a pas de barre : sa formule reste
	 * sur la ligne du jour. `$course`, la formation, ouvre la ligne, le jour à sa suite.
	 */
	public static function getDay(Date $eDate, string $course = ''): string {

		$marks = self::getMarks($eDate);

		$day = '<span class="util-annotation">'.\util\DateUi::textual($eDate['startAt'], \util\DateUi::DAY_MONTH).'</span>';

		$h = '<div class="learning-dates-day">';
			$h .= ($course === '') ? $day : '<span>'.$course.' '.$day.'</span>';
			if($eDate['seats'] === NULL) {
				$h .= '<span class="util-annotation">'.self::getTaken($eDate).'</span>';
			}
			if($marks !== []) {
				$h .= '<span class="util-annotation">'.implode(' · ', $marks).'</span>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les inscrits d'une date, demandes comprises, comme les places qu'elles tiennent (`taken`), en
	 * une seule formule partout où la date se lit sur le tableau de bord.
	 */
	public static function getTaken(Date $eDate): string {

		if($eDate['seats'] === NULL) {
			return p("{value} inscrit", "{value} inscrits", $eDate['taken']);
		}

		return p("{value} inscrit sur {seats} places", "{value} inscrits sur {seats} places", $eDate['taken'], ['seats' => $eDate['seats']]);

	}

	private static function getCounter(int $number): string {
		return ($number > 0) ? ' '.\main\DesignUi::getCounter($number) : '';
	}

	/** Le sous-titre du bloc des formations à la comptabilité dans Ouvretaferme, au Bureau. */
	public static function getHighlightSubtitle(): string {
		return s("Formations de 3 h en visio, en petit groupe, avec l'équipe de {siteName} et ses partenaires");
	}

	/**
	 * Les formations mises en avant au Bureau, une carte par formation et une ligne par date, chacune
	 * menant à la fiche, où l'inscription se fait.
	 *
	 * @param array $courses [id => ['name' => string, 'dates' => [['startAt' => string, 'endAt' => string]]]]
	 */
	public function getHighlightCards(array $courses): string {

		$h = '<div class="util-cards util-cards-3">';

			foreach($courses as $id => $course) {

				$url = CourseUi::url(new Course(['id' => $id]));

				$h .= '<div class="util-card learning-highlight-course">';
					$h .= '<h4>'.encode($course['name']).'</h4>';

					foreach($course['dates'] as $date) {

						$day = substr($date['startAt'], 0, 10);

						$h .= '<div class="learning-highlight-date">';
							$h .= \util\DateUi::calendar($day);
							$h .= '<span>'.s("{day}, {hours}", [
								'day' => DateUi::getDayName($day),
								'hours' => \main\TrainingUi::getHours(substr($date['startAt'], 11, 5), substr($date['endAt'], 11, 5)),
							]).'</span>';
							$h .= '<a href="'.$url.'" class="btn btn-sm btn-outline-primary">'.s("S'inscrire").'</a>';
						$h .= '</div>';

					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La carte d'une formation du réseau sur l'accueil des producteurs, au catalogue de
	 * /presentation/formations et sur la page publique des formations du réseau : son visuel, son titre,
	 * ses objectifs, puis ses dates au pied, alignées sur celles des cartes voisines, chacune avec son
	 * geste. Les dates proposées que la carte ne montre pas (`datesMore`) s'annoncent dessous, par un
	 * lien vers la page publique de la première, qui les liste toutes. Planches :
	 * « groupe-g123-accueil-formations » (piste B1, retenue le 12/11/2026) et
	 * « groupe-g124-formations-publiques » (piste A, retenue le 12/11/2026).
	 *
	 * `$for` dit la page qui la pose. Sur l'accueil, le visuel se pose à côté du titre, comme en tête de
	 * la page publique d'une date ; au catalogue, bord à bord au-dessus. Sur la page d'un réseau, il est
	 * bord à bord à partir de 768 px et à côté du titre en dessous, comme sur l'accueil ; l'un et l'autre
	 * portent la marque du type, seul endroit de la carte qui dit visio ou présentiel. Ce que VIVEA
	 * prend en charge se lit sous le titre
	 * (`viveaFree`, `viveaFunded`, `CourseLib::getDatedByCommunity()`), sauf sans `$withVivea`, quand
	 * le prix de `$summary` le dit déjà (`DatePublicUi::isListPricesVivea()`).
	 *
	 * `$dateAction` rend le geste d'une date, à droite de son jour ; à défaut, le lien d'inscription de
	 * l'accueil (`\main\TrainingUi::getEnroll()`). `$summary` se pose sous le titre, avant les
	 * objectifs : le prix et la réservation de la page d'un réseau (`DatePublicUi::getListSummary()`).
	 *
	 * Le titre mène à la page publique de la première date montrée, comme le lien des autres dates,
	 * sauf pour une formation externe, dont cette page renvoie chez l'organisme et que le geste de
	 * chaque date y mène déjà. `$dateUrl` rend cette adresse quand la page qui pose la carte la garde
	 * dans son cadre : la page d'un réseau intégrée à son site (`DatePublicUi::url()`).
	 */
	public function getHighlightCourse(\structure\Community $eCommunity, Course $eCourse, string $for = self::FOR_HOME, ?\Closure $dateAction = NULL, string $summary = '', ?\Closure $dateUrl = NULL, bool $withVivea = TRUE): string {

		$dateUrl ??= fn(Date $eDate): string => DatePublicUi::urlDate($eCommunity, $eDate);

		$name = encode($eCourse['name']);

		if($eCourse->isExternal() === FALSE) {
			$name = '<a href="'.$dateUrl($eCourse['cDate']->first()).'">'.$name.'</a>';
		}

		$title = '<h3 class="learning-highlight-title">'.$name.'</h3>';

		$h = '<div class="util-card util-card-gap learning-highlight-course">';

			$h .= match($for) {
				self::FOR_HOME => '<div class="learning-fiche-head">'.CourseUi::getCover($eCourse, 'learning-cover-lg').'<div>'.$title.'</div></div>',
				self::FOR_CATALOG => '<div class="util-card-bleed">'.CourseUi::getCover($eCourse, 'learning-cover-lg').'</div>'.$title,
				self::FOR_NETWORK => '<div class="learning-highlight-head">'.CourseUi::getCover($eCourse, 'learning-cover-lg', CourseUi::getCardBadges($eCourse, withAuthor: FALSE)).'<div>'.$title.($withVivea ? self::getHighlightVivea($eCourse) : '').'</div></div>'
			};

			$h .= $summary;

			$h .= \main\DesignUi::getCheckList(array_map(encode(...), $eCourse['goals']));

			$h .= '<div class="util-card-foot">';

				$h .= '<div class="learning-highlight-dates">';

					foreach($eCourse['cDate'] as $eDate) {

						$date = substr($eDate['startAt'], 0, 10);

						$h .= '<div class="learning-highlight-date">';
							$h .= \util\DateUi::calendar($date);
							$h .= '<span class="learning-highlight-schedule">';
								$h .= '<span>'.self::getHighlightDays($eDate).'</span>';
								$h .= '<span>'.\main\TrainingUi::getHours(substr($eDate['startAt'], 11, 5), substr($eDate['endAt'], 11, 5)).'</span>';
							$h .= '</span>';
							$h .= ($dateAction === NULL) ? \main\TrainingUi::getEnroll($eCommunity, $eDate, 'btn btn-sm btn-outline-terracota') : $dateAction($eDate);
						$h .= '</div>';

					}

				$h .= '</div>';

				if($eCourse['datesMore'] > 0) {
					$h .= '<div class="util-mores learning-highlight-more">';
						$h .= '<a href="'.$dateUrl($eCourse['cDate']->first()).'" class="util-more">'.p("+ {value} autre date", "+ {value} autres dates", $eCourse['datesMore']).'</a>';
					$h .= '</div>';
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * « Lundi », « Lundi et mardi » ou « Du lundi au jeudi » : les jours d'une date sur sa carte, à
	 * côté du calendrier qui ne montre que le premier, comme `DateUi::getCommitmentLine()` les écrit.
	 */
	private static function getHighlightDays(Date $eDate): string {

		$days = $eDate->getDays();

		$from = DateUi::getDayName($days[0]);
		$to = mb_strtolower(DateUi::getDayName($days[count($days) - 1]));

		return match(count($days)) {
			1 => $from,
			2 => s("{from} et {to}", ['from' => $from, 'to' => $to]),
			default => s("Du {from} au {to}", ['from' => mb_strtolower($from), 'to' => $to]),
		};

	}

	/**
	 * Ce que VIVEA prend en charge sur les dates proposées d'une formation, sous son titre. Rien sans
	 * VIVEA.
	 */
	private static function getHighlightVivea(Course $eCourse): string {

		if($eCourse['viveaFree']) {
			return '<div class="util-annotation">'.s("Gratuit avec VIVEA").'</div>';
		}

		if($eCourse['viveaFunded']) {
			return '<div class="util-annotation">'.s("Prise en charge VIVEA").'</div>';
		}

		return '';

	}

	/**
	 * Le tableau de l'équipe : une colonne par compte, que les inscriptions sur le site de l'organisme
	 * laissent en tiret, n'en sachant rien. Il se replie par palier : sous 1200 px la date passe sous
	 * le nom.
	 *
	 * Sous 768 px, chaque date est un rang qui ouvre la date dans l'édition de sa formation, comme le
	 * nom au bureau. La date en est le titre, avec ses places prises sur ses places, une demande à
	 * confirmer occupant une place (`Date::isFull()`) ; dessous, la formation, le prix et le seul état
	 * qui fait agir. En tête, les chiffres des états (`DateLib::countByState()`, `$states`), dont
	 * `$state` dit celui qui réduit la liste, et `$datesByMonth` ce qu'il en garde chaque mois. Le
	 * bureau ne montre pas les chiffres : l'état n'y réduit rien, et une date ou un mois qu'il écarte
	 * ne quitte que le téléphone.
	 */
	public function getTeamList(\structure\Structure $eStructure, \Collection $ccDate, array $datesByMonth, array $states, ?string $state): string {

		$urlList = '/groupe/'.$eStructure['id'].'/formations/dates';

		$h = CourseUi::getStateFigures([
			DateLib::STATE_REQUESTED => [$states[DateLib::STATE_REQUESTED], p("inscription à confirmer", "inscriptions à confirmer", $states[DateLib::STATE_REQUESTED])],
			DateLib::STATE_WAITING => [$states[DateLib::STATE_WAITING], s("avec liste d'attente")],
			DateLib::STATE_FULL => [$states[DateLib::STATE_FULL], p("complète", "complètes", $states[DateLib::STATE_FULL])],
		], $state, fn(?string $option) => $urlList.($option === NULL ? '' : '?state='.$option));

		if($ccDate->empty()) {
			return $h.self::getEmpty(s("Les dates se posent sur une formation en présentiel ou en visio."));
		}

		$none = \util\TextUi::none();

		$h .= '<div class="util-table util-table-even util-table-hover util-table-stack util-table-stack-compact util-list-cards learning-table-dates">';

			$h .= '<div class="util-table-head util-table-groups hide-xs-down">';
				$h .= '<div class="hide-lg-down"></div>';
				$h .= '<div></div>';
				$h .= '<div class="hide-sm-down"></div>';
				$h .= '<div class="learning-table-dates-enrollments util-table-veil">'.s("Inscriptions").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			$h .= '<div class="util-table-head">';
				$h .= '<div class="hide-lg-down">'.s("Date").'</div>';
				$h .= '<div>'.s("Formation").'</div>';
				$h .= '<div class="text-end hide-sm-down">'.s("Places").'</div>';
				$h .= '<div class="text-end util-table-veil hide-xs-down">'.s("Confirmées").'</div>';
				$h .= '<div class="text-end util-table-veil hide-xs-down">'.s("À confirmer").'</div>';
				$h .= '<div class="text-end util-table-veil hide-sm-down">'.s("En attente").'</div>';
				$h .= '<div class="text-end hide-xs-down">'.s("Prix (€)").'</div>';
			$h .= '</div>';

			foreach($ccDate as $month => $cDate) {

				$h .= self::getMonth($month, $datesByMonth[$month]);

				foreach($cDate as $eDate) {

					$eCourse = $eDate['course'];
					$external = $eCourse->isExternal();
					$url = CourseUi::urlEdition($eCourse).'?tab=dates&origin=dates#learning-date-deck-'.$eDate['id'];
					$hidden = ($state !== NULL and $eDate->isInState($state) === FALSE);

					$h .= '<div class="util-table-row util-table-row-open'.($hidden ? ' hide-sm-down' : '').'">';

						$h .= '<div class="learning-dates-when">'.self::getWhen($eDate, numeric: TRUE, inline: TRUE).'</div>';

						$h .= '<div class="learning-dates-course">';
							$marks = '<span class="learning-dates-course-type">'.CourseUi::getDraftBadge($eCourse).self::getTypePicto($eDate).'</span>';
							$h .= '<a href="'.$url.'" class="learning-dates-course-name">'.CourseUi::getNameWithMarks($eCourse, $marks).'</a>';
							$place = self::getPlace($eDate);
							if($place !== '') {
								$h .= '<div class="learning-dates-course-place">'.$place.'</div>';
							}
							// La date sous le nom de 768 à 1199 px, jumelle de sa colonne : la grille du bureau ne
							// fait pas passer une cellule sous sa voisine, et le rang du téléphone la reprend en titre.
							$h .= '<div class="util-annotation hide-xl-up hide-sm-down">'.self::getWhenLine($eDate, numeric: TRUE).'</div>';
						$h .= '</div>';

						$h .= '<div class="text-end hide-sm-down">'.$eDate['seats'].'</div>';
						$h .= '<div class="text-end util-table-veil hide-sm-down">'.($external ? $none : $eDate['confirmed']).'</div>';
						$h .= '<div class="text-end util-table-veil hide-sm-down">'.($external ? $none : $eDate['requested']).'</div>';
						$h .= '<div class="text-end util-table-veil hide-sm-down">'.($external ? $none : $eDate['waiting']).'</div>';
						// L'état et le chevron, que le bureau masque, passent avant le prix : la dernière cellule
						// visible du rang reçoit seule le retrait de bord de reboot.css (:last-child).
						$h .= self::getTeamState($eDate, $external);
						// Les places prises sur les places et le chevron du rang, sans jumeau : au bureau, les
						// comptes ont leurs colonnes et le nom ouvre la même date, et le CSS ne compose pas une
						// fraction de deux cellules ni ne tire d'un lien de cellule celui qui couvre le rang.
						$h .= '<div class="util-table-stack-action hide-md-up"><a href="'.$url.'">'.self::getTeamFill($eDate, $external).\Asset::icon('chevron-right').'</a></div>';
						$h .= '<div class="text-end learning-dates-price">'.self::getPrice($eDate).'</div>';

					$h .= '</div>';

				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La tête de la page de l'encadrement du réseau : les formations qu'il encadre, chacune vers sa
	 * fiche, puis le titre des dates du réseau. Sans formation encore, la fiche que le réseau a saisie
	 * à son adresse l'attend : il la rejoint, ou vérifie d'abord son adresse.
	 */
	public function getSupervised(\structure\Structure $eStructure, \Collection $cCourse, bool $joinable, bool $joinableUnverified, \user\User $eUser): string {

		$h = '';

		if($joinableUnverified) {

			$h .= '<div class="util-block-info">';
				$h .= '<p>'.s("Vérifiez votre adresse e-mail {email} pour rejoindre les encadrants de {network}.", ['email' => '<b>'.encode($eUser['email']).'</b>', 'network' => encode($eStructure['name'])]).'</p>';
				$h .= '<a data-ajax="/user/verify:doSend" class="btn btn-outline-primary">'.s("Recevoir le mail de confirmation").'</a>';
			$h .= '</div>';

		} else if($joinable) {

			$h .= '<div class="util-block-info">';
				$h .= '<p>'.s("Votre adresse e-mail est vérifiée.").'</p>';
				$h .= '<a data-ajax="/learning/supervisor:doJoin" post-structure="'.$eStructure['id'].'" class="btn btn-primary" data-waiter>'.s("Rejoindre les encadrants de {value}", encode($eStructure['name'])).'</a>';
			$h .= '</div>';

		}

		if($cCourse->notEmpty()) {

			$h .= \main\DesignUi::getTitle('h3', s("Les formations que vous encadrez").' '.\main\DesignUi::getCounter($cCourse->count()));

			foreach($cCourse as $eCourse) {

				$text = CourseUi::p('type')->values[$eCourse['type']];

				if($eCourse->isDated() and $eCourse['eDateNext']->notEmpty()) {
					$text .= ' · '.s("prochaine date le {value}", \util\DateUi::textual($eCourse['eDateNext']['startAt'], \util\DateUi::DAY_MONTH));
				}

				$h .= '<a href="'.CourseUi::url($eCourse).'" class="util-deck mb-1">';
					$h .= \main\DesignUi::getDeckHeadVisual(
						'<div class="util-icon util-icon-round '.ThemeUi::getIconClass($eCourse['theme']).'">'.\Asset::icon(CourseUi::getType($eCourse['type'])[0][0]).'</div>',
						encode($eCourse['name']),
						$text,
						'chevron-right',
						($eCourse['status'] === Course::DRAFT) ? CourseUi::getStatus($eCourse) : NULL
					);
				$h .= '</a>';

			}

		}

		if($h !== '') {
			$h .= \main\DesignUi::getTitle('h3', s("Dates du réseau"), class: 'mt-2');
		}

		return $h;

	}

	/**
	 * Le tableau de l'encadrement du réseau, sur la forme de celui du membre : les dates des
	 * formations qu'il encadre mènent à leurs inscrits, celles des autres formations publiées du
	 * réseau à leur fiche quand il la lit (`readable`). Ses dates passées, qui ne sont que celles des
	 * formations qu'il encadre, se lisent dans le même tableau. « Vous encadrez » ne paraît que dans un
	 * tableau où d'autres dates ne le sont pas : là où il les encadre toutes, il ne distinguerait rien.
	 */
	public function getRunList(\Collection $ccDate): string {

		if($ccDate->empty()) {
			return self::getEmpty(s("Les formations du réseau n'ont pas de date à venir."));
		}

		$mixed = FALSE;

		foreach($ccDate as $cDate) {
			foreach($cDate as $eDate) {
				if($eDate['course']['canRunDates'] === FALSE) {
					$mixed = TRUE;
				}
			}
		}

		$h = '<div class="util-table util-table-even util-table-hover learning-table-dates-member">';

			// Sous 576 px, les lignes se lisent en cartes, la date sous le nom : le tableau n'a plus de colonnes à intituler.
			$h .= '<div class="util-table-head hide-xs-down">';
				$h .= '<div>'.s("Date").'</div>';
				$h .= '<div>'.s("Formation").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($ccDate as $month => $cDate) {

				$h .= self::getMonth($month);

				foreach($cDate as $eDate) {

					$eCourse = $eDate['course'];

					$h .= '<div class="util-table-row">';

						$h .= '<div class="hide-xs-down">'.self::getWhen($eDate).'</div>';

						$h .= '<div>';
							if($eCourse['canRunDates']) {
								$h .= '<a href="'.DateEnrollmentUi::urlList($eDate).'"><b>'.CourseUi::getDraftBadge($eCourse).encode($eCourse['name']).'</b></a>';
								if($mixed) {
									$h .= ' <span class="badge badge-neutral">'.s("Vous encadrez").'</span>';
								}
							} else if($eCourse['readable']) {
								$h .= '<a href="'.CourseUi::url($eCourse).'"><b>'.encode($eCourse['name']).'</b></a>';
							} else {
								$h .= '<b>'.encode($eCourse['name']).'</b>';
							}
							$h .= '<div>';
								$h .= self::getTypePicto($eDate).' ';
								$h .= self::getPlace($eDate);
							$h .= '</div>';
							$h .= '<div class="util-annotation hide-sm-up">'.self::getWhenLine($eDate).'</div>';
						$h .= '</div>';

						$h .= '<div class="learning-dates-actions">';
							if($eCourse['canRunDates']) {
								$h .= '<a href="'.DateEnrollmentUi::urlList($eDate).'" class="btn btn-outline-primary">'.\Asset::icon('people').' '.s("Inscrits").'</a>';
							}
						$h .= '</div>';

					$h .= '</div>';

				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La tête de la liste des dates qui attendent leurs certificats VIVEA, sans les onglets : elle ne
	 * filtre pas les dates à venir, et son retour y ramène.
	 */
	public function getClosingTitle(\structure\Structure $eStructure, int $dates): string {

		return \main\DesignUi::getPageHeader(
			s("Formations qui attendent leurs certificats VIVEA").self::getCounter($dates),
			back: self::url($eStructure),
			backLabel: s("Dates")
		);

	}

	/**
	 * Les dates qui attendent leurs certificats VIVEA (`NetworkHomeLib::getClosing()`), où mène la ligne
	 * unique de « À faire » : la forme du tableau de l'encadrement (`getRunList()`), avec les présents
	 * pointés sur les inscrits, que le téléphone écrit sur la ligne du jour, et le geste de la ligne de
	 * l'accueil à la place des inscrits. Celles dont le PDF de VIVEA est déposé d'abord (`$cDateReady`),
	 * sous « Prêtes à envoyer », puis les autres par mois (`$ccDateMonth`, de `DateLib::groupByMonth()`).
	 */
	public function getClosingList(\Collection $cDateReady, \Collection $ccDateMonth): string {

		if($cDateReady->empty() and $ccDateMonth->empty()) {
			return \main\DesignUi::getBlockEmpty(s("Aucune formation n'attend ses certificats VIVEA"));
		}

		$h = '<div class="util-table util-table-even util-table-hover learning-table-dates-member learning-table-dates-closing">';

			$h .= '<div class="util-table-head hide-xs-down">';
				$h .= '<div>'.s("Date").'</div>';
				$h .= '<div>'.s("Formation").'</div>';
				$h .= '<div>'.s("Présents").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			if($cDateReady->notEmpty()) {

				$h .= '<div class="util-table-title">'.s("Prêtes à envoyer").'</div>';

				foreach($cDateReady as $eDate) {
					$h .= $this->getClosingRow($eDate);
				}

			}

			foreach($ccDateMonth as $month => $cDateMonth) {

				$h .= self::getMonth($month);

				foreach($cDateMonth as $eDate) {
					$h .= $this->getClosingRow($eDate);
				}

			}

		$h .= '</div>';

		return $h;

	}

	private function getClosingRow(Date $eDate): string {

		$eCourse = $eDate['course'];

		$h = '<div class="util-table-row">';

			$h .= '<div class="hide-xs-down">'.self::getWhen($eDate).'</div>';

			$h .= '<div>';
				$h .= '<a href="'.DateEnrollmentUi::urlList($eDate).'"><b>'.encode($eCourse['name']).'</b></a>';
				$h .= '<div>'.self::getTypePicto($eDate).' '.self::getPlace($eDate).'</div>';
				// La date et les présents sous le nom au téléphone, jumeaux de leurs colonnes : la grille ne fait pas
				// passer une cellule sous sa voisine.
				$h .= '<div class="util-annotation hide-sm-up">'.self::getWhenLine($eDate).' · '.self::getAttended($eDate).'</div>';
			$h .= '</div>';

			$h .= '<div class="hide-xs-down">'.p("{value} pointé sur {total}", "{value} pointés sur {total}", $eDate['attended'], ['total' => $eDate['confirmed']]).'</div>';

			$h .= '<div class="learning-dates-actions">';
				$h .= '<a href="'.DateCertificateUi::urlPanel($eDate).'" class="btn btn-outline-primary">'.(($eDate['certificateHash'] === NULL) ? s("Déposer le PDF de VIVEA") : s("Envoyer les documents")).'</a>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les présents pointés d'une date sur ses inscrits confirmés (`DateEnrollmentLib::fillClosingCounts()`),
	 * chaque nombre lié à son mot : un pointage commencé se voit.
	 */
	public static function getAttended(Date $eDate): string {

		return s("{attended} sur {confirmed}", [
			'attended' => p("{value}&nbsp;présent pointé", "{value}&nbsp;présents pointés", $eDate['attended']),
			'confirmed' => p("{value}&nbsp;inscrit", "{value}&nbsp;inscrits", $eDate['confirmed'])
		]);

	}

	/**
	 * Le tableau du membre : la date, la formation, et son geste sur la date (`getMemberAction()`).
	 * Une date en pause reste listée, et le dit à la place du geste.
	 */
	public function getMemberList(\structure\Community $eCommunity, \Collection $ccDate): string {

		if($ccDate->empty()) {
			return self::getEmpty(s("Les formations que le réseau vous ouvre n'ont pas de date à venir."));
		}

		$ui = new DateEnrollmentUi();

		$h = '<div class="util-table util-table-even util-table-hover learning-table-dates-member">';

			// Sous 576 px, les lignes se lisent en cartes, la date sous le nom : le tableau n'a plus de colonnes à intituler.
			$h .= '<div class="util-table-head hide-xs-down">';
				$h .= '<div>'.s("Date").'</div>';
				$h .= '<div>'.s("Formation").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($ccDate as $month => $cDate) {

				$h .= self::getMonth($month);

				foreach($cDate as $eDate) {

					$eCourse = $eDate['course'];
					$readable = $eCourse['readable'];

					$h .= '<div class="util-table-row">';

						$h .= '<div class="hide-xs-down">'.self::getWhen($eDate).'</div>';

						$h .= '<div>';
							$h .= '<a href="'.($readable ? CourseUi::url($eCourse) : DatePublicUi::urlDate($eCommunity, $eDate)).'"><b>'.encode($eCourse['name']).'</b></a>';
							$h .= '<div>';
								$h .= self::getTypePicto($eDate).' ';
								$h .= self::getPlace($eDate);
							$h .= '</div>';
							$h .= '<div class="util-annotation hide-sm-up">'.self::getWhenLine($eDate).'</div>';
						$h .= '</div>';

						$h .= '<div class="learning-dates-actions">'.self::getMemberAction($ui, $eCommunity, $eDate, $readable).'</div>';

					$h .= '</div>';

				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le geste de la fiche (`DateEnrollmentUi::getFicheAction()`) quand le membre a déjà sa ligne,
	 * dont l'état prime sur une pause posée depuis. Une date close ou en pause le dit à la place du
	 * geste : la fiche le dit par ses chiffres (`DateUi::getPublicFigures()`), une ligne de cette page n'en a
	 * pas. Puis le geste de la fiche quand le membre la lit ou que l'inscription se fait chez
	 * l'organisme. Sinon, comme la carte de sa page Formations, la page publique de la date, où il
	 * s'inscrit : la fiche d'une formation datée ne se lit qu'une fois confirmé (`Course::canRead()`).
	 */
	private static function getMemberAction(DateEnrollmentUi $ui, \structure\Community $eCommunity, Date $eDate, bool $readable): string {

		if($eDate['eDateEnrollment']->isOpen()) {
			return $ui->getFicheAction($eDate);
		}

		if($eDate->isEnrollmentEnded()) {
			return '<span class="color-muted">'.s("Inscriptions closes").'</span>';
		}

		if($eDate->isEnrollmentPaused()) {
			return '<span class="color-muted">'.s("Inscriptions en pause").'</span>';
		}

		if(
			$eDate['course']->isExternal() or
			$readable
		) {
			return $ui->getFicheAction($eDate);
		}

		if($eDate->isComplete()) {
			return '';
		}

		$url = DatePublicUi::urlDate($eCommunity, $eDate);

		if($eDate->isWaitingForNew()) {
			return '<a href="'.$url.'" class="btn btn-outline-primary">'.\Asset::icon('hourglass-split').' '.s("Liste d'attente").'</a>';
		}

		return '<a href="'.$url.'" class="btn btn-outline-primary">'.\Asset::icon('person-plus').' '.s("S'inscrire").'</a>';

	}

	private static function getEmpty(string $text): string {
		return \main\DesignUi::getBlockEmpty(s("Aucune date à venir"), $text);
	}

	/**
	 * L'intitulé du mois, et chez l'équipe, au téléphone, le nombre de ses dates : le tableau du
	 * bureau les montre d'un coup d'œil. Un mois dont l'état choisi n'en garde aucune quitte le téléphone.
	 */
	private static function getMonth(string $month, ?int $count = NULL): string {

		$h = '<div class="util-table-title'.($count === 0 ? ' hide-sm-down' : '').'">';
			$h .= ucfirst(\util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR));
			if($count !== NULL) {
				// Sans jumeau : au bureau, les rangs du mois se comptent d'un coup d'œil, et le CSS ne compte pas.
				$h .= ' '.\main\DesignUi::getCounter($count, class: 'hide-md-up');
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'état qui fait agir sur une date de l'équipe, au téléphone, où ses colonnes sont parties : les
	 * demandes à confirmer, puis la liste d'attente, en badge quand rien n'est à confirmer, écrite à
	 * côté sinon.
	 */
	private static function getTeamState(Date $eDate, bool $external): string {

		if($external or ($eDate['requested'] === 0 and $eDate['waiting'] === 0)) {
			return '';
		}

		$waiting = s("{value} en liste d'attente", $eDate['waiting']);

		// Sans jumeau : au bureau, les colonnes portent ces comptes, et le CSS n'en compose pas une phrase.
		$h = '<div class="learning-dates-state hide-md-up">';

			if($eDate['requested'] > 0) {
				$h .= '<span class="badge badge-info">'.s("{value} à confirmer", $eDate['requested']).'</span>';
				if($eDate['waiting'] > 0) {
					$h .= ' · '.$waiting;
				}
			} else {
				$h .= '<span class="badge badge-info badge-outline">'.$waiting.'</span>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les places prises sur les places d'une date de l'équipe, au bout de son rang au téléphone, ou
	 * le nombre d'inscrits d'une date sans limite qui en a.
	 */
	private static function getTeamFill(Date $eDate, bool $external): string {

		if($external) {
			return '';
		}

		if($eDate['seats'] !== NULL) {
			return '<strong>'.p("{taken}/{value} place", "{taken}/{value} places", $eDate['seats'], ['taken' => $eDate['taken']]).'</strong> ';
		}

		if($eDate['taken'] > 0) {
			return '<strong>'.p("{value} inscrit", "{value} inscrits", $eDate['taken']).'</strong> ';
		}

		return '';

	}

	/**
	 * Le jour, et dessous les horaires de l'unique séance, ou le nombre de séances quand elles
	 * n'ont pas toutes les mêmes heures : la fiche les détaille. `$inline` les fait suivre le jour
	 * sur sa ligne au téléphone.
	 */
	private static function getWhen(Date $eDate, bool $numeric = FALSE, bool $inline = FALSE): string {
		return self::getDays($eDate, $numeric).'<div class="util-annotation'.($inline ? ' util-annotation-inline-sm-down' : '').' learning-dates-hours">'.self::getHours($eDate).'</div>';
	}

	private static function getWhenLine(Date $eDate, bool $numeric = FALSE): string {
		return self::getDays($eDate, $numeric).' · '.self::getHours($eDate);
	}

	/**
	 * Le tableau de l'équipe écrit le jour en chiffres (« mardi 17/11 », décidé le 2026-11-05) sous
	 * l'intitulé du mois, qui le dit déjà en toutes lettres. L'année ne paraît que pour une date à
	 * cheval sur deux années.
	 */
	private static function getDays(Date $eDate, bool $numeric): string {

		if($numeric === FALSE) {
			return DateUi::getDays($eDate, withYear: FALSE);
		}

		$start = substr($eDate['startAt'], 0, 10);
		$end = substr($eDate['endAt'], 0, 10);

		$format = (substr($start, 0, 4) === substr($end, 0, 4)) ? \util\DateUi::DAY_MONTH : \util\DateUi::DATE;

		$from = mb_strtolower(DateUi::getDayName($start)).' '.\util\DateUi::numeric($start, $format);

		if($start === $end) {
			return $from;
		}

		return s("Du {from} au {to}", [
			'from' => $from,
			'to' => mb_strtolower(DateUi::getDayName($end)).' '.\util\DateUi::numeric($end, $format)
		]);

	}

	private static function getHours(Date $eDate): string {

		$sequences = DateUi::getDistinctSequences($eDate);

		return (count($sequences) === 1)
			? DateUi::getHours($sequences[0])
			: p("{value} séance", "{value} séances", count($sequences));

	}

	/**
	 * Le type que dessinent les séances de la date, et à défaut de séance celui de sa formation :
	 * une ligne de date dit comment cette date se tient, une formation mixte tenant aussi des dates
	 * toutes en présentiel ou toutes en visio.
	 */
	private static function getTypePicto(Date $eDate): string {
		return CourseUi::getTypePicto(Course::getTypeByModes($eDate->getModes()) ?? $eDate['course']['type']);
	}

	/**
	 * Le lieu des séances en présentiel quand il est le même pour toutes. La visio n'a pas de lieu,
	 * le pictogramme la dit déjà.
	 */
	private static function getPlace(Date $eDate): string {

		$place = $eDate->getPlace();

		return ($place === NULL) ? '' : '<span class="util-annotation">'.encode($place).'</span>';

	}

	/**
	 * Le prix pour les autres publics, et dessous celui du public financé quand la date ou sa
	 * formation en porte un. L'unité est dans le titre de la colonne, et suit le montant au téléphone (learning.css).
	 * Une formation soumise à abonnement le dit sur la même ligne, gratuite ou non. Sous 576 px,
	 * la mention part, la page de la date la disant, et le point qui la sépare du prix financé part avec elle.
	 */
	private static function getPrice(Date $eDate): string {

		$funded = NULL;

		if($eDate->isFree()) {

			$h = CourseUi::getFreeLabel($eDate);

		} else {

			$price = $eDate->getPrice();
			$priceFunded = $eDate->getPriceFunded();

			$h = ($price === NULL) ? \util\TextUi::none() : self::getAmount($price);

			if($priceFunded !== NULL) {
				$funded = s("{value} si financé", self::getAmount($priceFunded));
			}

		}

		$reserved = $eDate['course']->hasSubscriptionCheck();

		if($funded !== NULL and $reserved) {
			$h .= '<div class="util-annotation util-annotation-inline-sm-down">'.$funded.'<span class="hide-xs-down"> · '.\util\TextUi::nonBreaking(CourseUi::getReservedLabel($eDate['course'])).'</span></div>';
		} else if($funded !== NULL) {
			$h .= '<div class="util-annotation util-annotation-inline-sm-down">'.$funded.'</div>';
		} else if($reserved) {
			$h .= '<div class="util-annotation util-annotation-inline-sm-down hide-xs-down">'.CourseUi::getReservedLabel($eDate['course']).'</div>';
		}

		return $h;

	}

	private static function getAmount(float $amount): string {

		if($amount === 0.0) {
			return s("Gratuit");
		}

		return '<span class="learning-dates-amount">'.\util\TextUi::number($amount).'</span>';

	}

}
?>
