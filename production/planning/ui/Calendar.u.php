<?php
namespace planning;

/**
 * La tête de période des écrans du planning : la semaine ou l'année, entre ses deux flèches, et le menu
 * qui ouvre une autre semaine. Une flèche reste visible et inactive au-delà des saisons de la structure.
 */
class CalendarUi {

	public function __construct() {

		\Asset::css('planning', 'calendar.css');

	}

	/**
	 * Le titre d'une semaine entre ses deux flèches, avec le menu des semaines. $label remplace « Semaine NN, AAAA »
	 * pour une page qui dit ce qu'elle montre de la semaine.
	 */
	public function getWeek(\structure\Structure $eStructure, string $week, \Closure $link, ?\Closure $tools = NULL, int $level = 1, ?string $label = NULL): string {

		$weekAfter = date('o-\WW', strtotime($week.' + 1 WEEK'));
		$weekBefore = date('o-\WW', strtotime($week.' - 1 WEEK'));

		if($eStructure->conf(\map\Configuration::class)->isSeasonValid(week_year($weekBefore)) === FALSE) {
			$weekBefore = NULL;
		}

		if($eStructure->conf(\map\Configuration::class)->isSeasonValid(week_year($weekAfter)) === FALSE) {
			$weekAfter = NULL;
		}

		$title = $this->getBefore(($weekBefore === NULL) ? NULL : $link($weekBefore));
		$title .= '<a class="tasks-calendar-week" data-dropdown="bottom-start" data-dropdown-id="tasks-calendar-week">';
			$title .= $label ?? s("Semaine {week}, {year}", ['week' => week_number($week), 'year' => week_year($week)]);
			$title .= \Asset::icon('chevron-down');
		$title .= '</a>';

		$pages = $this->getStep(($weekAfter === NULL) ? NULL : $link($weekAfter), 'chevron-right');

		$pages .= '<div class="dropdown-list dropdown-list-minimalist" data-dropdown-id="tasks-calendar-week-list">';
			$pages .= \util\FormUi::weekSelector(week_year($week), $link('__CURRENT__'), defaultWeek: $week, minYear: $eStructure->conf(\map\Configuration::class)->getFirstValidSeason(), maxYear: $eStructure->conf(\map\Configuration::class)->getLastValidSeason());
		$pages .= '</div>';

		$h = '<div id="tasks-calendar-top">';
			$h .= \main\DesignUi::getPageHeader(
				$title,
				context: '<span class="tasks-calendar-days">'.\util\DateUi::weekToDays($week).'</span>',
				tools: ($tools === NULL) ? '' : $tools(),
				pages: $pages,
				level: $level
			);
		$h .= '</div>';

		return $h;

	}

	/**
	 * `$link` reçoit l'année et le mois à ouvrir : décembre pour l'année précédente, janvier pour la suivante.
	 */
	public function getYear(\structure\Structure $eStructure, int $year, \Closure $link, ?\Closure $tools = NULL): string {

		$yearBefore = $year - 1;
		$yearAfter = $year + 1;

		if($eStructure->conf(\map\Configuration::class)->isSeasonValid($yearBefore) === FALSE) {
			$yearBefore = NULL;
		}

		if($eStructure->conf(\map\Configuration::class)->isSeasonValid($yearAfter) === FALSE) {
			$yearAfter = NULL;
		}

		$title = $this->getBefore(($yearBefore === NULL) ? NULL : $link($yearBefore, 12));
		$title .= $year;

		$pages = $this->getStep(($yearAfter === NULL) ? NULL : $link($yearAfter, 1), 'chevron-right');

		$h = '<div id="tasks-calendar-top">';
			$h .= \main\DesignUi::getPageHeader(
				$title,
				tools: ($tools === NULL) ? '' : $tools(),
				pages: $pages
			);
		$h .= '</div>';

		return $h;

	}

	public function getExport(\structure\Structure $eStructure, string $week): string {

		$h = '<a href="/work/planning:downloadWeeklyPdf?id='.$eStructure['id'].'&week='.$week.'" data-ajax-download="'.s("Planning {value}", $week).'.pdf" data-waiter="'.s("Création en cours").'" data-waiter-timeout="8" class="btn btn-outline-secondary">';
			$h .= \main\DesignUi::getGestureLabel('file-pdf', s("PDF"));
		$h .= '</a> ';

		return $h;

	}

	public function getStep(?string $url, string $icon): string {

		if($url === NULL) {
			return '<a class="btn btn-only-icon btn-outline-primary disabled">'.\Asset::icon($icon).'</a>';
		}

		return '<a href="'.$url.'" class="btn btn-only-icon btn-outline-primary">'.\Asset::icon($icon).'</a>';

	}

	/**
	 * La flèche précédente, posée dans le `h1` : la suivante passe en `pages` de `DesignUi::getPageHeader()`,
	 * et les deux encadrent ainsi la période.
	 */
	protected function getBefore(?string $url): string {

		$h = '<span class="util-page-header-pages tasks-calendar-before">';
			$h .= $this->getStep($url, 'chevron-left');
		$h .= '</span>';

		return $h;

	}

}
?>
