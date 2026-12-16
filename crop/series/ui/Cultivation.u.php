<?php
namespace series;

class CultivationUi {

	// Les ids des espèces de référence que la bibliothèque décrit à la structure, lus une fois par la page : le nom d'une
	// variété de l'Approvisionnement y mène quand son espèce en est
	protected array $plantLibrary = [];

	public function __construct() {

		\Asset::css('series', 'series.css');
		\Asset::js('series', 'series.js');

		\Asset::css('series', 'seriesMarks.css');
		\Asset::js('series', 'seriesMarks.js');

		\Asset::js('series', 'cultivation.js');
		\Asset::css('series', 'cultivation.css');

		\Asset::js('sequence', 'crop.js');
		\Asset::css('sequence', 'crop.css');

	}

	/*
	 * $filterable : la graduation ouvre le filtre par semaine ou par mois. Réservé aux
	 * écrans qui portent l'omnibox, sinon les cellules prennent l'apparence d'une cible
	 * sans rien déclencher. Deux graduations affichent les semaines, une seule filtre.
	 *
	 * $sparse : l'appelant sait que sa piste est étroite et n'attend pas le seuil de
	 * largeur du composant. La barre ne peut pas le deviner, elle ignore ce qui l'entoure :
	 * mesuré, les mêmes 87 semaines font 12 px sur le plan de culture, qui prend la page
	 * entière, et 7,8 px sur la comparaison d'un groupe, dont le rail des membres mange
	 * 430 px. Un numéro à deux chiffres en demande 11.
	 *
	 * $weekMonths : l'axe d'une grille dont chaque semaine est une colonne de même largeur,
	 * semaine ISO => mois `Y-m`. Chaque mois y prend autant de colonnes que de semaines qui lui
	 * sont rattachées, et non ses jours : au jour près, la graduation se décalerait sur les
	 * colonnes dès que la première semaine commence dans le mois d'avant. L'appelant rattache
	 * la semaine à son mois par `\util\DateLib::convertWeeksToMonths()`, l'axe ne fait que compter.
	 *
	 * $soilYears : les années de l'assolement, une accolade et une pastille par année
	 * (PlaceUi::getSoilYear()), pour l'axe du PDF, qui suit ainsi celui de la page.
	 *
	 * $yearLabels : le nom de chaque année, année => texte, à la place de son nombre, pour un axe qui ne porte pas
	 * d'année réelle (les années n-1, n et n+1 d'un itinéraire technique).
	 */
	public function getListSeason(\map\Configuration $eConfiguration, int $season, bool $hasWeeks = FALSE, bool $filterable = FALSE, bool $sparse = FALSE, array $weekMonths = [], bool $soilYears = FALSE, array $yearLabels = []): string {

		if($weekMonths === []) {

			$sizes = $this->getListDays($eConfiguration, $season);

			$weeks = new PlaceUi()->getWeeksInBounds($eConfiguration, $season);
			[$startTs, $stopTs] = new PlaceUi()->getBounds($eConfiguration, $season);

			$left = (strtotime(week_date_starts($weeks[0])) - $startTs) / ($stopTs - $startTs) * 100;
			$width = 7 / array_sum($sizes) * 100;

		} else {

			$sizes = array_count_values($weekMonths);

			$weeks = array_keys($weekMonths);
			$startTs = strtotime(week_date_starts($weeks[0]));
			$stopTs = strtotime(week_date_ends(end($weeks)).' + 1 DAY');

			$left = 0;
			$width = 100 / count($weeks);

		}

		$total = array_sum($sizes);

		$widths = [];
		foreach($sizes as $size) {
			$widths[] = ($size / $total * 100).'%';
		}

		$h = '<div class="series-timeline-season series-season '.($filterable ? 'series-season-filterable' : '').'" style="grid-template-columns: '.implode(' ', $widths).';">';

			$years = array_count_values(array_map(fn($month) => (int)substr($month, 0, 4), array_keys($sizes)));

			foreach($years as $year => $count) {

				if($soilYears) {
					$h .= PlaceUi::getSoilYear($year, 'grid-column: span '.$count);
					continue;
				}

				if($year === $season) {
					$h .= '<div class="series-season-year series-season-year-current"'.(($count !== 12) ? ' style="grid-column: span '.$count.';"' : '').'>';
				} else {
					$h .= '<div class="series-season-year series-season-year-external" style="grid-column: span '.$count.';">';
				}
					$h .= $yearLabels[$year] ?? $year;
				$h .= '</div>';

			}

			// Le nom long quand la place le permet, l'initiale sinon : c'est le CSS qui
			// choisit selon la largeur, le markup porte les deux.
			$names = [s("janv"), s("fév"), s("mars"), s("avr"), s("mai"), s("juin"), s("juil"), s("août"), s("sept"), s("oct"), s("nov"), s("déc")];
			$months = array_map(fn($name) => '<span class="series-season-month-long">'.$name.'</span><span class="series-season-month-short">'.mb_strtoupper(mb_substr($name, 0, 1)).'</span>', $names);

			$position = 0;

			foreach(array_keys($sizes) as $month) {
				$external = ((int)substr($month, 0, 4) !== $season);
				$h .= '<div class="series-season-month series-season-month-'.($position++ % 2).' '.($hasWeeks ? 'series-season-month-with-weeks' : '').($external ? ' series-season-month-external' : '').'"'.($filterable ? ' data-month="'.$month.'"' : '').'>'.$months[(int)substr($month, 5, 2) - 1].'</div>';
			}

			if($hasWeeks) {

				$h .= '<div class="series-season-weeks util-graduation '.($sparse ? 'util-graduation-sparse' : '').'" style="grid-column: span '.count($sizes).'">';

					// Une semaine à cheval sur une borne de la saison ne garde que ses jours dans l'axe, et
					// perd son numéro quand la plupart tombent dehors : entière, sa boîte déborderait de l'axe.
					$marks = [];

					foreach($weeks as $week) {

						$markLeft = max($left, 0);
						$markRight = min($left + $width, 100);

						if($markRight - $markLeft > $width / 2) {
							$marks[$week] = [$markLeft, $markRight - $markLeft];
						}

						$left += $width;

					}

					$weekFirst = array_key_first($marks);
					$weekLast = array_key_last($marks);

					foreach($marks as $week => [$markLeft, $markWidth]) {

						$class = \main\DesignUi::getGraduationClass(week_number($week), ($week === $weekFirst or $week === $weekLast));

						$h .= '<div class="series-season-week util-graduation-mark'.$class.'"'.($filterable ? ' data-week="'.$week.'"' : '').' style="left: '.$markLeft.'%; width: '.$markWidth.'%">'.week_number($week).'</div>';

					}

					$h .= $this->getNowGrid($startTs, $stopTs);

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'axe de la Liste d'assolement sur trente-six mois (PlaceUi::setContinuous()) : les années, les mois et les
	 * semaines de getListSeason(), sans un nœud par semaine. Une grosse structure en compte soixante cartes de cent
	 * cinquante-sept semaines, qui alourdissaient le premier rendu d'un quart : les traits des semaines sont le fond
	 * d'une seule piste, leurs numéros trois textes d'un SVG (un par densité, que le CSS montre selon la place), et
	 * le nom des mois tient dans un attribut que le CSS affiche long, court ou par trimestre. L'année colle à gauche
	 * de la carte tant que ses mois défilent.
	 */
	public function getListSeasonContinuous(\map\Configuration $eConfiguration, int $season): string {

		$sizes = $this->getListDays($eConfiguration, $season);

		$weeks = new PlaceUi()->getWeeksInBounds($eConfiguration, $season);
		[$startTs, $stopTs] = new PlaceUi()->getBounds($eConfiguration, $season);

		$days = array_sum($sizes);
		$left = (strtotime(week_date_starts($weeks[0])) - $startTs) / ($stopTs - $startTs) * 100;
		$width = 7 / $days * 100;

		$widths = [];
		foreach($sizes as $size) {
			$widths[] = ($size / $days * 100).'%';
		}

		$h = '<div class="series-timeline-season series-season series-season-continuous" style="grid-template-columns: '.implode(' ', $widths).';">';

			foreach(array_count_values(array_map(fn($month) => (int)substr($month, 0, 4), array_keys($sizes))) as $year => $count) {
				$h .= PlaceUi::getSoilYear($year, 'grid-column: span '.$count);
			}

			$names = [s("janv"), s("fév"), s("mars"), s("avr"), s("mai"), s("juin"), s("juil"), s("août"), s("sept"), s("oct"), s("nov"), s("déc")];

			$position = 0;

			foreach(array_keys($sizes) as $month) {
				$name = $names[(int)substr($month, 5, 2) - 1];
				$external = ((int)substr($month, 0, 4) !== $season);
				$h .= '<div class="series-season-month series-season-month-'.($position++ % 2).' series-season-month-with-weeks'.($external ? ' series-season-month-external' : '').'" data-long="'.encode($name).'" data-short="'.encode(mb_strtoupper(mb_substr($name, 0, 1))).'"></div>';
			}

			$h .= '<div class="series-season-weeks series-season-ticks" style="grid-column: span '.count($sizes).'; --series-grid-left: '.$left.'; --series-grid-step: '.$width.'; --series-grid-count: '.count($weeks).'">';
				$h .= $this->getWeekNumbers($weeks, $left, $width);
				$h .= $this->getNowGrid($startTs, $stopTs);
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les numéros des semaines de l'axe continu, comme la graduation de getListSeason() : un <text> par densité, dont
	 * chaque chiffre est placé par sa propre abscisse, en pourcentage de l'axe. Un nombre à deux chiffres écarte les
	 * siens d'une demi-largeur de chaque côté du milieu de sa semaine.
	 */
	protected function getWeekNumbers(array $weeks, float $left, float $width): string {

		$marks = [];

		foreach($weeks as $week) {

			$markLeft = max($left, 0);
			$markRight = min($left + $width, 100);

			// Une semaine à cheval sur une borne de l'axe perd son numéro quand la plupart de ses jours tombent dehors
			if($markRight - $markLeft > $width / 2) {
				$marks[$week] = ($markLeft + $markRight) / 2;
			}

			$left += $width;

		}

		$weekFirst = array_key_first($marks);
		$weekLast = array_key_last($marks);

		$texts = ['decade' => [], 'five' => [], 'other' => []];

		foreach($marks as $week => $center) {

			$class = \main\DesignUi::getGraduationClass(week_number($week), ($week === $weekFirst or $week === $weekLast));
			$density = match($class) {
				' util-graduation-mark-decade' => 'decade',
				' util-graduation-mark-five', ' util-graduation-mark-bound' => 'five',
				default => 'other'
			};

			$digits = (string)week_number($week);
			$x = round($center, 3).'%';

			if(strlen($digits) === 1) {
				$texts[$density][] = [$digits, $x, '0'];
			} else {
				$texts[$density][] = [$digits[0], $x, '-0.29em'];
				$texts[$density][] = [$digits[1], $x, '0.29em'];
			}

		}

		$h = '<svg class="series-season-numbers">';

			foreach($texts as $density => $chars) {
				$h .= '<text class="series-season-numbers-'.$density.'" y="50%" x="'.implode(' ', array_column($chars, 1)).'" dx="'.implode(' ', array_column($chars, 2)).'">'.implode('', array_column($chars, 0)).'</text>';
			}

		$h .= '</svg>';

		return $h;

	}

	/**
	 * $weekMonths : l'axe d'une grille dont chaque semaine est une colonne de même largeur, comme dans getListSeason(). Le
	 * quadrillage y reste celui du plan de culture, les semaines puis les mois, qui portent le trait du jour.
	 */
	public function getListGrid(\map\Configuration $eConfiguration, int $season, bool $hasWeeks = FALSE, array $weekMonths = []): string {

		if($weekMonths !== []) {
			return ($hasWeeks ? $this->getWeeklyAxisGrid($weekMonths) : '').$this->getMonthlyListGrid($eConfiguration, $season, 0, $weekMonths);
		}

		$days = array_sum($this->getListDays($eConfiguration, $season));

		$h = '';
		if($hasWeeks) {
			$h .= $this->getWeeklyListGrid($eConfiguration, $season, $days);
		}
		$h .= $this->getMonthlyListGrid($eConfiguration, $season, $days);

		return $h;

	}

	protected function getListDays(\map\Configuration $eConfiguration, int $season): array {

		$days = [];

		if($eConfiguration['calendarMonthStart'] !== NULL) {
			for($month = $eConfiguration['calendarMonthStart']; $month <= 12; $month++) {
				$days[($season - 1).'-'.sprintf('%02d', $month)] = date('t', strtotime(($season - 1).'-'.sprintf('%02d', $month).'-01'));
			}
		}

		for($month = 1; $month <= 12; $month++) {
			$days[$season.'-'.sprintf('%02d', $month)] = date('t', strtotime($season.'-'.sprintf('%02d', $month).'-01'));
		}

		if($eConfiguration['calendarMonthStop'] !== NULL) {
			for($month = 1; $month <= $eConfiguration['calendarMonthStop']; $month++) {
				$days[($season + 1).'-'.sprintf('%02d', $month)] = date('t', strtotime(($season + 1).'-'.sprintf('%02d', $month).'-01'));
			}
		}

		return $days;

	}

	/**
	 * $weekMonths : l'axe d'une grille dont chaque semaine est une colonne de même largeur, comme dans getListSeason() ;
	 * le trait de chaque semaine tombe alors au début de sa colonne, et le trait du jour est posé avec lui.
	 */
	public function getWeeklyListGrid(\map\Configuration $eConfiguration, int $season, int $days, array $weekMonths = []): string {

		if($weekMonths !== []) {

			[$startTs, $stopTs] = $this->getAxisBounds($weekMonths);

			// Le trait du jour à côté du quadrillage, et non dedans : le masque qui met les traits en pointillé le couperait
			return $this->getWeeklyAxisGrid($weekMonths).$this->getNowGrid($startTs, $stopTs);

		}

		$weeks = new PlaceUi()->getWeeksInBounds($eConfiguration, $season);
		[$startTs, $stopTs] = new PlaceUi()->getBounds($eConfiguration, $season);
		$startWeekTs = strtotime(week_date_starts($weeks[0]));

		$left = ($startWeekTs - $startTs) / ($stopTs - $startTs) * 100;
		$width = 7 / $days * 100;

		return '<div class="series-grid series-grid-weeks" style="--series-grid-left: '.$left.'; --series-grid-step: '.$width.'; --series-grid-count: '.count($weeks).'"></div>';

	}

	protected function getWeeklyAxisGrid(array $weekMonths): string {
		return '<div class="series-grid series-grid-weeks" style="--series-grid-left: 0; --series-grid-step: '.(100 / count($weekMonths)).'; --series-grid-count: '.count($weekMonths).'"></div>';
	}

	/**
	 * Du lundi de la première semaine de l'axe au lendemain du dimanche de la dernière.
	 */
	public function getAxisBounds(array $weekMonths): array {

		$weeks = array_keys($weekMonths);

		return [
			strtotime(week_date_starts($weeks[0])),
			strtotime(week_date_ends(end($weeks)).' + 1 DAY')
		];

	}

	/**
	 * $weekMonths : comme dans getListSeason(), un mois prend autant de colonnes que de semaines qui lui sont rattachées.
	 */
	public function getMonthlyListGrid(\map\Configuration $eConfiguration, int $season, int $days, array $weekMonths = []): string {

		if($weekMonths !== []) {

			$h = '<div class="series-grid series-grid-months">';

				$left = 0;

				foreach(array_count_values($weekMonths) as $count) {
					$width = $count / count($weekMonths) * 100;
					$h .= '<div class="series-grid-line" style="left: '.$left.'%; width: '.$width.'%"></div>';
					$left += $width;
				}

				[$startTs, $stopTs] = $this->getAxisBounds($weekMonths);
				$h .= $this->getNowGrid($startTs, $stopTs);

			$h .= '</div>';

			return $h;

		}

		$h = '<div class="series-grid series-grid-months">';

			$left = 0;

			if($eConfiguration['calendarMonthStart'] !== NULL) {
				for($month = $eConfiguration['calendarMonthStart']; $month <= 12; $month++) {
					$width = date('t', strtotime(($season - 1).'-'.sprintf('%02d', $month).'-01')) / $days * 100;
					$h .= '<div class="series-grid-line" style="left: '.$left.'%; width: '.$width.'%"></div>';
					$left += $width;
				}
			}

			for($month = 1; $month <= 12; $month++) {
				$width = date('t', strtotime($season.'-'.sprintf('%02d', $month).'-01')) / $days * 100;
				$h .= '<div class="series-grid-line" style="left: '.$left.'%; width: '.$width.'%"></div>';
				$left += $width;
			}

			if($eConfiguration['calendarMonthStop'] !== NULL) {
				for($month = 1; $month <= $eConfiguration['calendarMonthStop']; $month++) {
					$width = date('t', strtotime(($season + 1).'-'.sprintf('%02d', $month).'-01')) / $days * 100;
					$h .= '<div class="series-grid-line" style="left: '.$left.'%; width: '.$width.'%"></div>';
					$left += $width;
				}
			}

			[$startTs, $stopTs] = new PlaceUi()->getBounds($eConfiguration, $season);
			$h .= $this->getNowGrid($startTs, $stopTs);

		$h .= '</div>';


		return $h;

	}

	protected function getNowGrid(int $startTs, int $stopTs): string {

		$currentTs = \Clock::timestamp();

		if($currentTs < $stopTs) {

			$left = ($currentTs - $startTs) / ($stopTs - $startTs) * 100;
			return '<div class="series-grid-now" style="right: '.(100 - $left).'%"></div>';

		} else {
			return '';
		}

	}

	/**
	 * Le plan de culture en PDF, avec les colonnes et le détail des séries que la console d'affichage de l'écran montre
	 * (`$columns`, `Member::SERIES_COLUMNS`) : le document reprend ce que son auteur voit. Ni l'axe des trente-six mois,
	 * ni les saisons voisines, ni les autres interventions : la page tient sur la saison.
	 */
	public function getPrinting(int $season, \structure\Structure $eStructure, \Collection $ccCultivation, array $columns) {

		$numbers = self::getPlanNumbers($columns);

		$labels = array_merge(...array_values(self::getPlanSections(\structure\Member::AREA)));

		$h = \main\PdfUi::getPage('0.75cm');

		$h .= '<style>';
			$h .= 'html { font-size: 9px !important; }';
		$h .= '</style>';

		$h .= '<table class="series-printing series-item-planning-wrapper" style="--series-printing-columns: '.count($numbers).'">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<td>';
						$h .= '<div class="series-item-header series-item-planning">';
							$h .= '<div class="util-table-header">';
								$h .= self::getPrintingColumnTitle($columns);
							$h .= '</div>';
							$h .= '<div class="util-table-header series-plan-cols">';
								foreach($numbers as $column) {
									$h .= '<div class="series-plan-col">'.$labels[$column].'</div>';
								}
							$h .= '</div>';
							$h .= '<div class="util-table-header series-item-planning-timeline">';
								$h .= $this->getListSeason(\map\Configuration::getCalendarSeason(), $season);
							$h .= '</div>';
						$h .= '</div>';
					$h .= '</td>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';
				$h .= '<tr>';
					$h .= '<td>';

						$hasTargeted = FALSE;

						$h .= '<div class="series-item-body">';

							$h .= $this->getListGrid(\map\Configuration::getCalendarSeason(), $season);

							foreach($ccCultivation as $cCultivation) {

								$ePlant = $cCultivation->first()['plant'];

								$cultivations = '';
								$totals = [];

								foreach($cCultivation as $eCultivation) {

									$eSeries = $eCultivation['series'];

									$eCultivation->expects(['cTask']);

									$cultivations .= '<div class="series-item series-item-planning">';

										$cultivations .= $this->getPrintingSeriesCell($eCultivation, $eSeries, $columns);

										$cultivations .= '<div class="series-item-planning-summary series-plan-cols">';
											foreach($numbers as $column) {
												$cultivations .= $this->getPlanColumn($column, $eSeries, $eCultivation, $totals, $hasTargeted, editable: FALSE);
											}
										$cultivations .= '</div>';

										$cultivations .= '<div class="series-item-planning-timeline">';
											$cultivations .= $this->getTimeline($eStructure, $season, $eSeries, $eCultivation, $eCultivation['cTask']);
										$cultivations .= '</div>';

									$cultivations .= '</div>';

								}

								$h .= '<div class="series-item series-item-planning series-item-planning-'.Series::ANNUAL.' series-item-title">';
									$h .= '<div class="series-item-title-plant">';
										$h .= \plant\PlantUi::getVignette($ePlant, '2rem');
										$h .= '<span class="series-item-title-plant-name">'.encode($ePlant['name']).'</span>';
									$h .= '</div>';

									$h .= '<div class="series-item-planning-summary series-plan-cols">';
										foreach($numbers as $column) {
											$h .= $this->getPlanColumnTotal($column, $totals);
										}
									$h .= '</div>';

								$h .= '</div>';
								$h .= $cultivations;

							}

						$h .= '</div>';

					$h .= '</td>';
				$h .= '</tr>';
			$h .= '</tbody>';
		$h .= '</table>';

		if($hasTargeted) {
			$h .= $this->getTargetedNote();
		}

		return $h;

	}

	/**
	 * Le titre de la colonne des séries, celui que seriesPlan.css choisit sur l'écran parmi `getPlanColumnTitle()`.
	 */
	protected static function getPrintingColumnTitle(array $columns): string {

		$variety = in_array(\structure\Member::VARIETY, $columns);
		$soil = in_array(\structure\Member::SOIL, $columns);

		if($variety and $soil) {
			return s("Série, variétés et assolement");
		} else if($variety) {
			return s("Série et variétés");
		} else if($soil) {
			return s("Série et assolement");
		} else {
			return s("Série");
		}

	}

	/**
	 * La cellule d'une série dans le PDF, qui fait sur le papier ce que seriesPlan.css fait de `getPlanSeriesCell()` à
	 * l'écran : le nom caché (`Member::NO_NAME`), la première ligne allumée prend sa place et quitte les lignes du dessous,
	 * et sans ligne allumée le nom reste. Le PDF suit le tri par espèce, où une production sans variété ne garde pas son
	 * nom (`isNameKept()`).
	 */
	protected function getPrintingSeriesCell(Cultivation $eCultivation, Series $eSeries, array $columns): string {

		$infos = array_intersect_key($this->getPlanInfos($eCultivation, $eSeries), array_flip($columns));

		$replacement = NULL;

		if(in_array(\structure\Member::NO_NAME, $columns) and $infos !== []) {

			$line = array_key_first($infos);
			$info = $infos[$line] ?: $this->getVarietyMissing($line, $eCultivation, $eSeries, replacesName: TRUE);

			if($info !== '') {
				$replacement = self::getNameReplacement($eSeries, $info);
			}

			unset($infos[$line]);

		}

		$h = '<a href="'.SeriesUi::url($eSeries).'" class="series-item-planning-details">';
			$h .= $this->getSeriesForDisplay($eSeries, $eCultivation, tag: 'span', replacement: $replacement).$this->getClosed($eSeries);

			foreach($infos as $line => $info) {

				$info = $info ?: $this->getVarietyMissing($line, $eCultivation, $eSeries, replacesName: FALSE);

				if($info !== '') {
					$h .= '<span class="series-item-planning-details-variety">'.$info.'</span>';
				}

			}

		$h .= '</a>';

		return $h;

	}

	/**
	 * Les semaines de $first à $last, bornes comprises. Une semaine ISO peut déborder sur l'année civile suivante : elles
	 * se suivent de lundi en lundi, jamais de 7 × 86 400 secondes, qu'un changement d'heure ferait tomber un dimanche.
	 */
	protected function getWeeksBetween(string $first, string $last): array {

		$weeks = [];

		for($week = $first; $week <= $last; $week = toWeek($week.' + 7 days')) {
			$weeks[] = $week;
		}

		return $weeks;

	}

	/**
	 * La récolte d'une culture semaine par semaine, dans son unité, de sa première semaine de récolte, prévue ou faite, à
	 * sa dernière : le premier lundi, puis l'attendu et le récolté de chaque semaine. Elle nourrit les barres de Récoltes
	 * (`getHarvestWeeks()`) et, posée sur la ligne de la culture, ce que seriesPlan.js en refait sur la ligne de l'espèce :
	 * l'échelle et le cumul de Récoltes, la récolte par semaine de Séries.
	 */
	protected function getHarvestByWeek(Cultivation $eCultivation): array {

		$expected = $eCultivation->getHarvestExpectedByWeek();
		// Des saisies qui s'annulent laissent une semaine à zéro, ou à un reste que l'arrondi efface : rien n'y est récolté
		$done = array_filter($eCultivation['harvestedByWeek'][$eCultivation['mainUnit']] ?? [], fn($value) => round($value, 2) > 0);

		$weeks = array_keys($expected + $done);

		// Une culture sans récolte, prévue ni faite, garde son unité : elle compte au choix de celle de l'espèce
		if($weeks === []) {
			return ['unit' => $eCultivation['mainUnit'], 'start' => NULL, 'weeks' => []];
		}

		sort($weeks);

		$weeks = $this->getWeeksBetween($weeks[0], end($weeks));

		return [
			'unit' => $eCultivation['mainUnit'],
			'start' => strtotime(week_date_starts($weeks[0])),
			'weeks' => array_map(fn(string $week) => [round($expected[$week] ?? 0, 2), round($done[$week] ?? 0, 2)], $weeks)
		];

	}

	// La donnée de `getHarvestByWeek()`, posée sur la ligne d'une culture
	protected function getHarvestAttribute(array $harvest): string {
		return ' data-series-plan-harvest="'.encode(json_encode($harvest)).'"';
	}

	/**
	 * Les barres de Récoltes d'une culture, une par semaine de `getHarvestByWeek()`, chacune avec l'objectif de sa semaine
	 * et ce qui y est récolté. seriesPlan.js les met à l'échelle de la plus haute semaine des séries de l'espèce que
	 * l'écran montre dans la même unité.
	 */
	protected function getHarvestWeeks(array $harvest, array $bounds): string {

		if($harvest['weeks'] === []) {
			return '';
		}

		[$startTs, $stopTs] = $bounds;

		$firstTs = $harvest['start'];
		$lastTs = strtotime(date('Y-m-d', $firstTs).' + '.(count($harvest['weeks']) * 7).' days');

		$left = ($firstTs - $startTs) / ($stopTs - $startTs) * 100;
		$right = ($lastTs - $startTs) / ($stopTs - $startTs) * 100;

		$bars = '';

		foreach($harvest['weeks'] as [$expected, $done]) {

			// Une semaine sans objectif ni récolte reste une colonne vide, que le composant dessine à zéro
			$style = [];

			if($expected > 0) {
				$style[] = '--series-plan-expected: '.$expected;
			}

			if($done > 0) {
				$style[] = '--series-plan-done: '.$done;
			}

			$bars .= '<div'.($style === [] ? '' : ' style="'.implode('; ', $style).'"').'></div>';

		}

		$h = '<div class="series-plan-weeks" style="left: '.round($left, 4).'%; width: '.round($right - $left, 4).'%">';
			$h .= '<div class="util-bars util-bars-before util-bars-before-full" style="--bars: '.count($harvest['weeks']).'">'.$bars.'</div>';
		$h .= '</div>';

		return $h;

	}

	public static function getAreaUnit(Series $eSeries, string $viewArea): string {

		return ($viewArea === \structure\Member::LENGTH and $eSeries['use'] === Series::BED) ? s("mL") : s("m²");

	}

	/**
	 * Ce que la série occupe, écrit comme dans la colonne Linéaire du plan de culture : son linéaire et son objectif
	 * quand elle est en planches, sa surface sinon, et si l'objectif manque (`[$area, $areaMissing]`).
	 */
	public function getAreaLength(Series $eSeries): array {

		$totalArea = ['length' => 0, 'lengthTarget' => 0, 'area' => 0, 'areaTarget' => 0];

		return $this->getAreaBySeries($eSeries, \structure\Member::LENGTH, $totalArea);

	}

	protected function getAreaBySeries(Series $eSeries, string $viewArea, array &$totalArea): array {

		$area = '';
		$areaMissing = FALSE;

		if($viewArea === \structure\Member::LENGTH and $eSeries['use'] === Series::BED) {

			if($eSeries['length'] !== NULL) {
				if($eSeries['lengthTarget'] !== NULL and $eSeries['lengthTarget'] > $eSeries['length']) {
					$area = s("{value} / {target} mL", ['value' => $eSeries['length'], 'target' => $eSeries['lengthTarget']]);
					$areaMissing = TRUE;
				} else if($eSeries['lengthTarget'] !== NULL and $eSeries['lengthTarget'] < $eSeries['length']) {
					$area = s("{value} / {target} mL", ['value' => $eSeries['length'], 'target' => $eSeries['lengthTarget']]);
				} else {
					$area = s("{value}\u{00A0}mL", $eSeries['length']);
				}
			} else if($eSeries['lengthTarget'] !== NULL) {
				$area = s("0 / {value} mL", $eSeries['lengthTarget']);
				$areaMissing = TRUE;
			}

			$totalArea['length'] += ($eSeries['length'] ?? 0);
			$totalArea['lengthTarget'] += ($eSeries['lengthTarget'] ?? $eSeries['length'] ?? 0);

		} else {

			if($eSeries['area'] !== NULL) {
				if($eSeries['areaTarget'] !== NULL and $eSeries['areaTarget'] > $eSeries['area']) {
					$area = s("{value} / {target} m²", ['value' => $eSeries['area'], 'target' => $eSeries['areaTarget']]);
					$areaMissing = TRUE;
				} else if($eSeries['areaTarget'] !== NULL and $eSeries['areaTarget'] < $eSeries['area']) {
					$area = s("{value} / {target} m²", ['value' => $eSeries['area'], 'target' => $eSeries['areaTarget']]);
				} else {
					$area = s("{value} m²", $eSeries['area']);
				}
			} else if($eSeries['areaTarget'] !== NULL) {
				$area = s("0 / {value} m²", $eSeries['areaTarget']);
				$areaMissing = TRUE;
			}

			$totalArea['area'] += ($eSeries['area'] ?? 0);
			$totalArea['areaTarget'] += ($eSeries['areaTarget'] ?? $eSeries['area'] ?? 0);

		}

		return [$area, $areaMissing];

	}

	/**
	 * La longueur et la surface placées des séries d'une espèce, suivies de leur objectif quand il diffère. La ligne d'une
	 * espèce du plan de culture n'en montre que la valeur placée, sans l'objectif (`$withTarget`, décidé le 2026-12-05).
	 */
	protected function getAreaSummary(array $totalArea, bool $withTarget = TRUE): string {

		$h = '';

		if($totalArea['lengthTarget'] > 0) {

			$h .= '<div>';
				$h .= $totalArea['length'];
				if($withTarget and $totalArea['length'] !== $totalArea['lengthTarget']) {
					$h .= ' / '.$totalArea['lengthTarget'];
				}
				$h .= ' '.s("mL");
			$h .= '</div>';

		}

		if($totalArea['areaTarget'] > 0) {

			$h .= '<div>';
				$h .= $totalArea['area'];
				if($withTarget and $totalArea['area'] !== $totalArea['areaTarget']) {
					$h .= ' / '.$totalArea['areaTarget'];
				}
				$h .= ' '.s("m²");
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Le titre d'une semaine, d'implantation ou de début de récolte, ne porte que son nom, dans le châssis
	 * du titre d'espèce : un total y additionnerait les récoltes d'espèces différentes.
	 */
	protected function getWeekTitle(string $sort, Cultivation $eCultivation, int $season, string $attributes, array $numbers): string {

		[$week, $none] = match($sort) {
			\structure\Member::START => [($eCultivation['startWeek'] === NULL) ? NULL : $eCultivation->getStartWeek($season), s("Sans date d'implantation")],
			\structure\Member::HARVEST => [$eCultivation['harvestStartWeek'], s("Sans date de récolte")],
		};

		$h = '<div class="series-item series-item-planning series-item-title" '.$attributes.'>';
			$h .= \main\DesignUi::getCheckbox('div', '');
			$h .= '<div class="series-item-title-plant">';
				$h .= '<span class="series-item-title-plant-name">';
					if($week === NULL) {
						$h .= $none;
					} else {
						$h .= s("Semaine {week}, {year}", ['week' => week_number($week), 'year' => week_year($week)]);
					}
				$h .= '</span>';
			$h .= '</div>';
			// Des cellules vides, que seriesPlan.css masque comme les autres : la colonne des chiffres prend la largeur de ce
			// qu'elle montre, la même sur chaque ligne
			$h .= '<div class="series-item-planning-summary series-plan-cols">';
				foreach($numbers as $column) {
					$h .= '<div class="series-plan-col" data-series-plan-setting="'.$column.'"></div>';
				}
			$h .= '</div>';
			$h .= '<div class="series-item-planning-timeline"></div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La fenêtre qui s'ouvre sur Séries, comptée en mois depuis le premier de l'axe ($eCalendar, PlaceUi::getCalendar()) :
	 * janvier de la saison, et le nombre de mois que le membre a choisi en dernier, les douze de la saison sans choix.
	 * Quand l'axe finit avant elle, elle commence plus tôt. Rend [premier mois, nombre de mois].
	 */
	protected function getPlanWindow(\structure\Structure $eStructure, \map\Configuration $eCalendar, int $season): array {

		$axis = array_keys($this->getListDays($eCalendar, $season));
		$months = array_keys($this->getListDays(\map\Configuration::getCalendarSeason(), $season));

		$from = array_search($months[0], $axis);
		$shown = min($eStructure->getView('viewSeriesMonths') ?? count($months), count($axis));

		return [($from === FALSE) ? 0 : min($from, count($axis) - $shown), $shown];

	}

	/**
	 * Les deux gestes d'une pérenne dans la fenêtre de sa reprise (`displayByArea()`, `$importCycle`), ceux de toujours,
	 * au bout de la cellule de la série comme les gestes du mode « Modifier ». `$season` est la saison qui la continuerait :
	 * la ligne montre déjà la série changée en sa suite (`SeriesLib::fillImportPerennialCopy()`), l'identifiant reste
	 * celui de la saison en culture.
	 */
	protected function getImportPerennialActions(\structure\Structure $eStructure, Series $eSeries, int $season): string {

		$h = '<span class="series-plan-actions">';
			$h .= '<a data-ajax="/series/series:perennialContinued" post-structure="'.$eStructure['id'].'" post-id="'.$eSeries['id'].'" class="btn btn-sm btn-outline-primary">'.s("Continuer cette saison").'</a>';
			$h .= '<a data-ajax="/series/series:perennialFinished" post-structure="'.$eStructure['id'].'" post-id="'.$eSeries['id'].'" class="btn btn-sm btn-outline-primary" data-confirm="'.s("Confirmez-vous que cette série ne sera pas cultivée pour la saison {value} ?", $season).'">'.s("Arrêter").'</a>';
		$h .= '</span>';

		return $h;

	}

	/**
	 * La fenêtre des reprises de la saison précédente (`displayByArea()`, `$importCycle`) : d'octobre de la saison qui précède
	 * à juin de celle qui suit. `$season` est celle où les séries seront copiées, dont la frise montre les copies
	 * (`SeriesLib::fillImportAnnualCopy()`), et une copie se lit ainsi de son semis à ses dernières récoltes (décidé sur
	 * la planche L97b, puis le 2026-12-12 : « montre la destination sur la frise temporelle, pas l'origine »).
	 */
	protected function getImportWindow(\map\Configuration $eCalendar, int $season): array {

		$axis = array_keys($this->getListDays($eCalendar, $season));

		// L'axe continu porte les trente-six mois (PlaceUi::getCalendarContinuous()) ; un axe plus court s'ouvre en entier
		$from = array_search(($season - 1).'-10', $axis);
		$to = array_search(($season + 1).'-06', $axis);

		if($from === FALSE or $to === FALSE) {
			return [0, count($axis)];
		}

		return [$from, $to - $from + 1];

	}

	/**
	 * La fenêtre de Récoltes : celle de Séries dès que le membre en a choisi la taille, les deux écrans partageant ce choix,
	 * ou quand aucune série ne récolte. Sinon du premier au dernier mois où une série de la saison récolte, sur douze mois
	 * au moins.
	 */
	protected function getPlanHarvestWindow(\structure\Structure $eStructure, \Collection $ccCultivation, \map\Configuration $eCalendar, int $season): array {

		if($eStructure->getView('viewSeriesMonths') !== NULL) {
			return $this->getPlanWindow($eStructure, $eCalendar, $season);
		}

		$firsts = [];
		$lasts = [];

		foreach($ccCultivation as $cCultivation) {
			foreach($cCultivation as $eCultivation) {
				[$minTs, $maxTs] = $this->getPlanHarvestBounds($eCultivation);
				if($minTs !== NULL and $maxTs !== NULL) {
					$firsts[] = $minTs;
					$lasts[] = $maxTs;
				}
			}
		}

		if($firsts === []) {
			return $this->getPlanWindow($eStructure, $eCalendar, $season);
		}

		$axis = array_keys($this->getListDays($eCalendar, $season));
		$last = count($axis) - 1;

		// Les mois de l'axe qui portent la première et la dernière semaine récoltées, ramenés au bout le plus proche
		// quand ils en sortent
		$rank = function(int $ts) use($axis, $last): int {
			$month = date('Y-m', $ts);
			$found = array_search($month, $axis);
			return ($found === FALSE) ? (($month < $axis[0]) ? 0 : $last) : $found;
		};

		// Aucune ligne n'est cachée à l'ouverture : la fenêtre va du premier au dernier mois de récolte des séries
		// affichées, sur douze mois au moins. La dernière semaine compte jusqu'à son dimanche, qui peut tomber le mois
		// suivant
		$from = $rank(min($firsts));
		$shown = max(12, $rank(max($lasts) + 6 * 86400) - $from + 1);

		return [min($from, count($axis) - $shown), $shown];

	}

	/**
	 * Ce que seriesPlan.js lit sur #series-wrapper : le début de chaque mois de l'axe et la fin du dernier, la fenêtre à
	 * l'ouverture, et la même fenêtre en fractions de l'axe dans --series-plan-start et --series-plan-span, que les frises
	 * des lignes, l'en-tête et le quadrillage lisent pour ne montrer qu'elle. Les mois n'ont pas tous le même nombre de
	 * jours : la fenêtre se compte en mois, sa place sur l'axe en jours.
	 *
	 * Séries et Récoltes portent aussi l'adhésion où seriesPlan.js écrit le nombre de mois choisi, et celui qu'elle garde.
	 * Un visiteur n'en a pas, la démo refuse d'y écrire, et la bibliothèque des itinéraires techniques rend la même frise
	 * sans l'adhésion : la taille n'y reste que dans l'onglet.
	 */
	public function getPlanAttributes(\structure\Structure $eStructure, \map\Configuration $eCalendar, int $season, array $window, string $view): string {

		[$from, $shown] = $window;

		$months = array_map(fn($month) => strtotime($month.'-01'), array_keys($this->getListDays($eCalendar, $season)));
		$months[] = strtotime(date('Y-m-01', end($months)).' + 1 MONTH');

		$total = end($months) - $months[0];
		$start = ($months[$from] - $months[0]) / $total;
		$span = ($months[$from + $shown] - $months[$from]) / $total;

		$eMember = in_array($view, [\structure\Member::AREA, \structure\Member::HARVESTING], TRUE) ? $eStructure->getMember() : new \structure\Member();

		return 'data-series-plan-key="'.$eStructure['id'].'-'.$view.'" '.(($eMember->exists() and OTF_DEMO === FALSE) ? 'data-series-plan-member="'.$eMember['id'].'" data-series-plan-stored="'.$eMember['viewSeriesMonths'].'" ' : '').'data-series-plan-months="'.encode(json_encode($months)).'" data-series-plan-from="'.$from.'" data-series-plan-shown="'.$shown.'" style="--series-plan-start: '.round($start, 6).'; --series-plan-span: '.round($span, 6).'"';

	}

	/**
	 * Le quadrillage de getListGrid() dans une bande à la place du sien, qui coupe ce qui sort de la fenêtre. Sur Séries, la
	 * bande part après les colonnes de chiffres allumées, dont elle porte le nombre dans --series-plan-columns, que
	 * `SeriesPlan.paintColumns()` recompte au rendu sur les colonnes que la feuille montre à la largeur de l'écran.
	 */
	public function getPlanGrid(\map\Configuration $eCalendar, int $season, ?int $columns = NULL): string {
		return '<div class="series-grid series-plan-grid"'.($columns === NULL ? '' : ' style="--series-plan-columns: '.$columns.'"').'>'.$this->getListGrid($eCalendar, $season, hasWeeks: TRUE).'</div>';
	}

	/**
	 * L'étendue d'une ligne, de sa première étape à la fin de sa dernière semaine : seriesPlan.js masque la ligne quand elle
	 * ne croise pas la fenêtre. Une ligne sans aucune date n'en porte pas, et reste toujours là. Seules les lignes des
	 * saisons voisines de Séries la portent : une série de la saison affichée ne se masque jamais, ni sur Séries ni sur
	 * Récoltes, et Temps de travail n'a pas de fenêtre.
	 */
	protected function getPlanExtent(array $bounds): string {

		[$minTs, $maxTs] = $bounds;

		if($minTs === NULL or $maxTs === NULL) {
			return '';
		}

		return ' data-series-plan-first="'.$minTs.'" data-series-plan-last="'.($maxTs + 7 * 86400).'"';

	}

	/**
	 * Les semaines de récolte d'une culture, prévues ou faites, de la première à la dernière : la fenêtre de Récoltes
	 * s'ouvre sur celles des séries de la saison (`getPlanHarvestWindow()`).
	 */
	protected function getPlanHarvestBounds(Cultivation $eCultivation): array {

		[$min, $max] = $eCultivation->getHarvestBounds();

		$minTs = ($min === NULL) ? NULL : strtotime($min);
		$maxTs = ($max === NULL) ? NULL : strtotime($max);

		if(($eCultivation['harvesting']['firstHarvest'] ?? NULL) !== NULL) {
			$minTs = min($minTs ?? PHP_INT_MAX, $eCultivation['harvesting']['firstHarvest']);
			$maxTs = max($maxTs ?? 0, $eCultivation['harvesting']['lastHarvest']);
		}

		return [$minTs, $maxTs];

	}

	/**
	 * Ce qu'une ligne ajoute aux totaux de son espèce, que seriesPlan.js refait sur les seules lignes de la fenêtre : la
	 * différence des totaux avant et après la ligne, posée sur la cellule de la colonne $column, celle que le titre de
	 * l'espèce porte aussi.
	 */
	protected function getPlanSum(string $column, array $before, array $after): string {

		$sum = [];

		foreach($after as $key => $value) {
			$difference = $value - ($before[$key] ?? 0);
			if($difference != 0) {
				$sum[$key] = $difference;
			}
		}

		// Une ligne qui n'ajoute rien n'en dit rien : Récoltes compte plus de lignes sans récolte que de lignes avec
		if($sum === []) {
			return '';
		}

		return ' data-series-plan-column="'.$column.'" data-series-plan-sum="'.encode(json_encode($sum)).'"';

	}

	/**
	 * Les réglages de la console d'affichage d'un tableau, par section : les colonnes de chiffres, les lignes sous le nom
	 * de la série, puis pour Séries ce que la frise montre de plus, les saisons voisines et les autres interventions.
	 * Chacun est une valeur de `Member::SERIES_COLUMNS`, et un tableau ne propose que ceux qu'il sait montrer
	 * (`Member::getSeriesTableColumns()`).
	 * L'axe des mois de Séries porte toujours la frise, sans réglage (décidé le 2026-12-04).
	 */
	protected static function getPlanSections(string $display): array {

		// Temps de travail range ses tâches dans une colonne, et chaque interrupteur y porte le mot de son en-tête
		if($display === \structure\Member::WORKING_TIME) {

			$sections = [
				s("Colonnes du tableau") => [
					\structure\Member::AREA => s("Surface"),
					\structure\Member::HARVESTED => s("Récolté"),
					\structure\Member::WORKED => s("Travaillé"),
				],
				s("Détail des séries") => [
					\structure\Member::NO_NAME => s("Nom de la série"),
					\structure\Member::VARIETY => s("Variétés"),
					\structure\Member::SOIL => s("Assolement"),
				],
			];

		} else {

			$sections = [
				s("Colonnes du tableau") => [
					\structure\Member::LENGTH => s("Linéaire"),
					\structure\Member::AREA => s("Surface"),
					\structure\Member::HARVESTED => s("Récolte obtenue"),
					\structure\Member::TOTAL => s("Objectif de récolte"),
					\structure\Member::YIELD => s("Rendement obtenu"),
					\structure\Member::YIELD_EXPECTED => s("Objectif de rendement"),
					\structure\Member::SALES => s("Chiffre d'affaires prévisionnel"),
					\structure\Member::WORKED => s("Temps travaillé"),
				],
				s("Détail des séries") => [
					\structure\Member::NO_NAME => s("Nom de la série"),
					\structure\Member::VARIETY => s("Variétés"),
					\structure\Member::SOIL => s("Assolement"),
				],
				s("Sur la frise") => [
					\structure\Member::OTHER_SEASONS => s("Saisons précédente et suivante"),
					\structure\Member::OTHER_TASKS => s("Autres interventions"),
				],
			];

		}

		$shown = ($display === \structure\Member::AREA) ? \structure\Member::SERIES_COLUMNS : array_merge(\structure\Member::SERIES_LINES, \structure\Member::getSeriesTableColumns($display));

		foreach($sections as $title => $settings) {

			$sections[$title] = array_intersect_key($settings, array_flip($shown));

			if($sections[$title] === []) {
				unset($sections[$title]);
			}

		}

		return $sections;

	}

	/**
	 * Les colonnes de chiffres de Séries parmi `$columns`, dans l'ordre de `Member::SERIES_COLUMNS`. La page ne rend que
	 * celles que la console d'affichage allume : une colonne éteinte pesait sur chaque ligne sans jamais se montrer.
	 */
	protected static function getPlanNumbers(array $columns = \structure\Member::SERIES_COLUMNS): array {
		return array_values(array_intersect(array_diff(\structure\Member::SERIES_COLUMNS, [\structure\Member::NO_NAME, \structure\Member::VARIETY, \structure\Member::SOIL, \structure\Member::OTHER_SEASONS, \structure\Member::OTHER_TASKS]), $columns));
	}

	/**
	 * Les colonnes de chiffres que l'en-tête de Séries réunit sous un intitulé, comme celui de Récoltes : chaque groupe
	 * suit `Member::SERIES_COLUMNS` d'un seul tenant, et ses colonnes y prennent un libellé court.
	 */
	protected static function getPlanGroups(): array {

		return [
			'harvest' => [s("Récolte"), [
				\structure\Member::HARVESTED => s("Obtenue"),
				\structure\Member::TOTAL => s("Objectif"),
			]],
			'yield' => [s("Rendement par m²"), [
				\structure\Member::YIELD => s("Obtenu"),
				\structure\Member::YIELD_EXPECTED => s("Objectif"),
			]],
		];

	}

	/**
	 * Le jeton Affichage, à côté du tri : il ouvre la console d'affichage à la place de la fiche d'une série
	 * (`SeriesPlanConsole`, seriesPlan.js).
	 */
	protected function getPlanDisplay(): string {

		return \main\DesignUi::getChip('button', \Asset::icon('layout-three-columns').' '.s("Affichage"), attributes: ['type' => 'button', 'data-series-plan-console']);

	}

	/**
	 * Le contenu de la console d'affichage d'un tableau, que seriesPlan.js recopie dans #place-sheet quand le jeton
	 * Affichage l'ouvre : une liste d'interrupteurs par section, comme le panneau « Choisir » du tableau de bord
	 * (`DashboardUi::getChoice()`), puis le retour à l'affichage par défaut. Chaque interrupteur enregistre tous les
	 * réglages allumés sur le membre (`/series/index:doUpdateColumns`). Séries bascule l'écran sans le recharger ; Récoltes
	 * et Temps de travail, qui ne rendent que leurs colonnes allumées, se rechargent (`data-display`).
	 *
	 * Sous l'interrupteur des autres interventions, allumé, les actions que la frise montre (`$cActionShown`), chacune
	 * retirable, puis le menu qui ajoute une des autres de `$cActionOther`. Un lecteur sans adhésion n'a pas cet
	 * interrupteur : les points se lisent au rechargement, sur les réglages enregistrés, et il n'en garde aucun.
	 */
	protected function getPlanConsole(\structure\Structure $eStructure, int $season, string $display, array $columns, string $sort, \Collection $cActionOther = new \Collection(), \Collection $cActionShown = new \Collection()): string {

		// La tête de la fiche d'une série, que la console reprend
		\Asset::css('series', 'seriesSheet.css');

		$attributes = [
			'id' => 'series-plan-console',
			'data-display' => ($display === \structure\Member::AREA) ? NULL : $display,
			'data-settings' => ($display === \structure\Member::AREA) ? NULL : implode(' ', $columns),
		];

		$h = '<template '.attrs(array_filter($attributes, fn($value) => $value !== NULL)).'>';

			$h .= '<div class="series-sheet-head">';
				$h .= '<h3 class="util-text-ellipsis">'.HeaderUi::getSeriesCategories($eStructure)[$display].'</h3>';
				$h .= self::getPlanGear($eStructure, $display, $season);
				$h .= '<button type="button" class="btn btn-only-icon" data-series-plan-console-close>'.\Asset::icon('x-lg').'</button>';
			$h .= '</div>';

			$sections = self::getPlanSections($display);

			if($eStructure->getMember()->exists() === FALSE) {
				$sections = array_filter(array_map(fn(array $settings) => array_diff_key($settings, [\structure\Member::OTHER_TASKS => TRUE]), $sections));
			}

			foreach($sections as $title => $settings) {

				$h .= '<div class="series-plan-console-section">';
					$h .= '<div class="util-label">'.$title.'</div>';

					$rows = '';

					foreach($settings as $column => $label) {

						$rows .= '<div class="util-deck-row">';
							$rows .= '<span class="util-deck-row-name">'.$label.'</span>';
							// Le nom se garde à l'envers (`Member::NO_NAME`) : son interrupteur est allumé quand le réglage manque
							$inverse = ($column === \structure\Member::NO_NAME);
							$rows .= '<div class="util-deck-aside">'.\util\TextUi::switch(['data-series-plan-column' => $column, 'data-series-plan-inverse' => $inverse ? '' : NULL], in_array($column, $columns) !== $inverse, textOn: s("Oui"), textOff: s("Non")).'</div>';
						$rows .= '</div>';

						if($column === \structure\Member::OTHER_TASKS and in_array($column, $columns)) {
							$rows .= $this->getPlanOtherActions($cActionOther, $cActionShown);
						}

					}

					$h .= \main\DesignUi::getDeckFold($rows, 'util-deck-sm');
				$h .= '</div>';

			}

			// Le retour à l'origine rend la vue que nous livrons, réglages et tri. Le tri de Séries se range côté serveur :
			// hors du tri par espèce, le retour recharge l'écran.
			// Un lien ne se désactive pas : il se cache quand la vue est déjà celle d'origine
			$label = s("Revenir à la vue d'origine");

			$defaults = ($display === \structure\Member::AREA) ?
				\structure\Member::getSeriesColumnsOrigin($eStructure->getView('viewSeriesColumns')) :
				\structure\Member::getSeriesTable($display, $eStructure->getSeriesColumns(), NULL);

			if($sort === \structure\Member::PLANT) {
				$h .= '<a class="series-plan-console-reset" data-series-plan-console-reset="'.implode(',', $defaults).'"'.(($columns === $defaults) ? ' hidden' : '').'>'.$label.'</a>';
			} else {
				$h .= '<a href="'.\structure\StructureUi::urlCultivationSeries($eStructure, \structure\Member::AREA, $season).'&sort='.\structure\Member::PLANT.'&columns='.implode(',', $defaults).'" class="series-plan-console-reset">'.$label.'</a>';
			}

		$h .= '</template>';

		return $h;

	}

	/**
	 * Les actions dont la frise montre les interventions, chacune avec le bouton qui la retire, puis le menu des autres
	 * actions, qui en ajoute une, désactivé à `Member::SERIES_ACTIONS_MAX`. Chaque geste enregistre la liste entière, puis
	 * l'écran se recharge (`SeriesPlanConsole.saveActions()`, seriesPlan.js) : les points se recomposent avec les seules
	 * actions gardées.
	 */
	protected function getPlanOtherActions(\Collection $cActionOther, \Collection $cActionShown): string {

		// Les rangées se posent dans le pli de l'interrupteur, sans enveloppe qui les sortirait du deck : chacune porte la
		// marque que seriesPlan.js cache quand l'interrupteur s'éteint
		$h = '';

		foreach($cActionShown as $eAction) {

			$h .= '<div class="util-deck-row" data-series-plan-kept-list data-series-plan-kept="'.$eAction['id'].'">';
				$h .= '<div class="util-deck-row-name">'.\work\ActionUi::getCircle($eAction).encode($eAction['name']).'</div>';
				$h .= '<div class="util-deck-aside">';
					$h .= '<button type="button" class="btn btn-sm btn-only-icon btn-outline-primary" data-series-plan-kept-remove="'.$eAction['id'].'">'.\Asset::icon('x-lg').'</button>';
				$h .= '</div>';
			$h .= '</div>';

		}

		$cActionAdd = $cActionOther->find(fn($eAction) => $cActionShown->offsetExists($eAction['id']) === FALSE);

		if($cActionShown->count() >= \structure\Member::SERIES_ACTIONS_MAX) {

			// Le geste éteint garde sa place, sans couleur ni menu, et ce qui manque pour le rendre possible s'écrit avant lui
			// (`#convention-geste-impossible` du design system)
			$h .= '<div class="util-deck-row" data-series-plan-kept-list>';
				$h .= '<span class="util-annotation">'.s("{value} au plus", \structure\Member::SERIES_ACTIONS_MAX).'</span>';
				$h .= '<button type="button" class="btn btn-sm" disabled>'.\Asset::icon('plus-lg').' '.s("Ajouter une intervention").'</button>';
			$h .= '</div>';

		} else if($cActionAdd->notEmpty()) {

			// Le menu s'ouvre vers le haut : sous le bas de la console, il passerait sous la mini-carte de la frise
			$h .= '<div class="util-deck-row" data-series-plan-kept-list>';
				$h .= '<a data-dropdown="top-start" class="btn btn-sm btn-outline-primary dropdown-toggle">'.\Asset::icon('plus-lg').' '.s("Ajouter une intervention").'</a>';
				$h .= '<div class="dropdown-list">';
					foreach($cActionAdd as $eAction) {
						$h .= '<a class="dropdown-item" data-series-plan-kept-add="'.$eAction['id'].'">'.\work\ActionUi::getCircle($eAction).encode($eAction['name']).'</a>';
					}
				$h .= '</div>';
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * La roue de la console : masquer Récoltes ou Temps de travail pour soi, puis afficher de nouveau celles qu'on a
	 * masquées. Séries ne se masque pas. Un lecteur sans adhésion ne retient rien et n'a pas de roue.
	 */
	protected static function getPlanGear(\structure\Structure $eStructure, string $display, int $season): string {

		if($eStructure->getMember()->exists() === FALSE) {
			return '';
		}

		$categories = HeaderUi::getSeriesCategories($eStructure);
		$hidden = \structure\Member::filterSeriesHidden($eStructure->getView('viewSeriesHidden'));
		$hide = fn(string $display, bool $hide, string $label) => '<a data-ajax="/series/view:doHide" post-structure="'.$eStructure['id'].'" post-display="'.$display.'" post-hide="'.($hide ? '1' : '0').'" post-season="'.$season.'" class="dropdown-item">'.$label.'</a>';

		$items = [];

		// Une vue masquée, ouverte par son adresse, ne se masque pas une seconde fois : elle se réaffiche plus bas
		if(
			$display !== \structure\Member::AREA and
			in_array($display, $hidden) === FALSE
		) {
			$items[] = $hide($display, TRUE, s("Masquer la vue"));
		}

		$shows = [];

		foreach($hidden as $displayHidden) {

			if(isset($categories[$displayHidden])) {
				$shows[] = $hide($displayHidden, FALSE, s("Afficher {value}", $categories[$displayHidden]));
			}

		}

		if($items !== [] and $shows !== []) {
			$items[] = '<div class="dropdown-divider"></div>';
		}

		$items = array_merge($items, $shows);

		if($items === []) {
			return '';
		}

		// Le titre du panneau nomme déjà la vue
		return \main\DesignUi::getGear(implode('', $items), title: '');

	}

	/**
	 * La cellule d'une colonne de chiffres sur la ligne d'une série. Le linéaire, la surface, la récolte obtenue et
	 * l'objectif de récolte total s'additionnent sur la ligne de l'espèce, que seriesPlan.js refait sur les séries que la
	 * fenêtre montre.
	 */
	protected function getPlanColumn(string $column, Series $eSeries, Cultivation $eCultivation, array &$totals, bool &$hasTargeted, bool $editable = TRUE): string {

		$before = $totals[$column] ?? [];
		$class = '';

		switch($column) {

			case \structure\Member::LENGTH :
			case \structure\Member::AREA :
				$totals[$column] ??= ['length' => 0, 'lengthTarget' => 0, 'area' => 0, 'areaTarget' => 0];
				[$value, $missing] = $this->getAreaBySeries($eSeries, $column, $totals[$column]);
				$value = ($value === '') ? \util\TextUi::none() : $value;
				$class = $missing ? ' color-todo' : '';
				break;

			// La récolte et le rendement se lisent comme sur Récoltes (`getHarvestingCells()`), dans l'unité principale de
			// la culture, et la récolte obtenue empile en plus chaque autre unité récoltée
			case \structure\Member::HARVESTED :
				$totals[$column] ??= [];
				$values = [];
				// `harvestedByUnit` peut être NULL (`?json` dans series.yml), comme le teste l'onglet Temps de travail
				foreach($eCultivation['harvestedByUnit'] ?? [] as $unit => $harvested) {
					[$values[], $sum] = $this->getHarvestingCells($eCultivation, $unit, $harvested, $hasTargeted)[$column];
					$this->addPlanTotal($totals[$column], $sum);
				}
				$value = match(count($values)) {
					0 => '-',
					1 => $values[0],
					default => implode('', array_map(fn(string $value) => '<div>'.$value.'</div>', $values)),
				};
				break;

			// Comme la colonne Ventes du plan de culture au prévisionnel financier (`ForecastUi::getSales()`), à l'euro près,
			// et le tiret cadratin d'une valeur absente du prévisionnel (`ForecastUi::getMissing()`). Le montant ouvre le
			// panneau de la ligne de son espèce au prévisionnel, où se règlent les prix et la répartition qui le calculent
			case \structure\Member::SALES :
				$totals[$column] ??= [];
				$value = (($eCultivation['sales'] ?? 0.0) > 0) ? \util\TextUi::money($eCultivation['sales'], precision: 0) : \util\TextUi::none();
				$eForecast = $eCultivation['eForecast'] ?? new \plant\Forecast();
				if($editable and $eForecast->notEmpty()) {
					$value = '<a href="'.\plant\ForecastUi::urlPlant($eSeries['structure'], $eCultivation['season'], $eForecast).'" class="util-quick">'.$value.'</a>';
				}
				$this->addPlanTotal($totals[$column], ['money' => $eCultivation['sales'] ?? 0.0]);
				break;

			case \structure\Member::WORKED :
				$totals[$column] ??= [];
				$value = $this->getWorkedTime($eCultivation);
				$this->addPlanTotal($totals[$column], ['time' => $eCultivation['totalTimeSoil'] + $eCultivation['totalTimePlant']]);
				break;

			case \structure\Member::TOTAL :
			case \structure\Member::YIELD :
			case \structure\Member::YIELD_EXPECTED :
				$totals[$column] ??= [];
				[$value, $sum] = $this->getHarvestingCells($eCultivation, $eCultivation['mainUnit'], NULL, $hasTargeted)[$column];
				$this->addPlanTotal($totals[$column], $sum);
				break;

		}

		// Une ligne d'une saison voisine (getOthers()) se lit sans s'ouvrir : sa réponse redessinerait une ligne de la saison
		$quick = $editable ? $this->getPlanQuick($column, $eSeries, $eCultivation) : '';

		// Le tiret d'une valeur vide s'ouvre comme une valeur, et laisse sa place au « + » dans le mode « Modifier »
		// (seriesPlan.css)
		if($quick !== '') {
			$value = in_array($value, ['', '-', \util\TextUi::none()], TRUE) ? '<a class="util-quick series-plan-quick-empty" data-series-plan-quick-open>'.\util\TextUi::none().'</a><a class="btn btn-dashed btn-xs btn-only-icon series-plan-quick-add" data-series-plan-quick-open>'.\Asset::icon('plus-lg').'</a>' : '<a class="util-quick" data-series-plan-quick-open>'.$value.'</a>';
		}

		return '<div class="series-plan-col'.$class.'" data-series-plan-setting="'.$column.'"'.$this->getPlanSum($column, $before, $totals[$column] ?? []).$quick.'>'.$value.'</div>';

	}

	/**
	 * Ajoute à la somme d'une colonne, par unité, ce qu'une ligne y apporte.
	 */
	protected function addPlanTotal(array &$total, array $sum): void {

		foreach($sum as $unit => $value) {
			$total[$unit] = ($total[$unit] ?? 0) + $value;
		}

	}

	/**
	 * Ce qu'une cellule de chiffres modifie sur place, en lecture comme dans le mode « Modifier » de Séries : l'objectif de linéaire d'une
	 * série en planches dans Linéaire, l'objectif de surface d'une série en surface libre dans Surface, et aussi dans
	 * Linéaire, qui y montre des m² quand Surface est masquée (`getAreaBySeries()`), l'objectif de rendement d'une culture
	 * dans sa colonne. La surface d'une série en planches se déduit de son linéaire (`SeriesLib::update()`) et ne se
	 * modifie pas. Les gardes sont celles de la route (`quick()`, canUpdate et acceptUpdate) : une série clôturée reste
	 * en lecture. La case elle-même est recopiée d'un gabarit par seriesPlan.js (`getPlanQuickTemplates()`).
	 */
	protected function getPlanQuick(string $column, Series $eSeries, Cultivation $eCultivation): string {

		switch($column) {

			case \structure\Member::LENGTH :
			case \structure\Member::AREA :

				if($eSeries->assertUpdate() === FALSE) {
					return '';
				}

				if($eSeries['use'] === Series::BED) {
					return ($column === \structure\Member::LENGTH) ? $this->getPlanQuickAttributes('lengthTarget', $eSeries['id'], $eSeries['lengthTarget']) : '';
				}

				return $this->getPlanQuickAttributes('areaTarget', $eSeries['id'], $eSeries['areaTarget']);

			case \structure\Member::YIELD_EXPECTED :

				if($eCultivation->assertUpdate() === FALSE) {
					return '';
				}

				return $this->getPlanQuickAttributes('yieldExpected-'.$eCultivation['mainUnit'], $eCultivation['id'], $eCultivation['yieldExpected']);

			default :
				return '';

		}

	}

	// La case à recopier se nomme d'après le champ, et pour le rendement d'après l'unité qu'il compte au m²
	protected function getPlanQuickAttributes(string $template, int $id, int|float|null $value): string {

		return ' data-series-plan-quick="'.$template.'" data-series-plan-quick-id="'.$id.'" data-series-plan-quick-value="'.($value ?? '').'"';

	}

	/**
	 * Les cases du mode « Modifier », une par objectif, rendues une fois : seriesPlan.js recopie la sienne dans la cellule
	 * qu'on ouvre, avec l'id et la valeur de la ligne. Elles enregistrent par les routes de saisie rapide de la série et de
	 * la culture, que `origin=plan` fait répondre par les cellules de la série (index.v.php, planQuick).
	 */
	protected function getPlanQuickTemplates(\structure\Structure $eStructure): string {

		$templates = [
			'lengthTarget' => ['/@module/series/Series/doQuick', 'lengthTarget', s("mL")],
			'areaTarget' => ['/@module/series/Series/doQuick', 'areaTarget', s("m²")],
		];

		foreach(self::p('mainUnit')->values as $unit => $label) {
			$templates['yieldExpected-'.$unit] = ['/@module/series/Cultivation/doQuick', 'yieldExpected', s("{value} / m²", $label)];
		}

		$form = new \util\FormUi();

		$h = '';

		// Ni borne ni pas sur le champ : le navigateur refuserait à la place du schéma, dans une bulle hors de la case, au
		// lieu du refus écrit sous le champ
		foreach($templates as $template => [$url, $property, $unit]) {

			// Le refus s'écrit sous le groupe, dans le data-wrapper qui le contient : posé sur le groupe, il s'écrirait dans sa rangée
			$field = '<div data-wrapper="'.$property.'">'.$form->inputGroup($form->number($property, NULL, ['step' => 'any']).$form->unit($unit)).'</div>';

			$h .= '<template id="series-plan-quick-'.$template.'">';
				$h .= \main\QuickInlineUi::get('', '', $url, [
					'id' => '',
					'structure' => $eStructure['id'],
					'property' => $property,
					'origin' => 'plan',
				], $field, submitOnBlur: TRUE, class: 'util-quick-inline-float util-quick-inline-float-end series-plan-quick');
			$h .= '</template>';

		}

		return $h;

	}

	/**
	 * Le jeton « Modifier », devant le tri dans la ligne de gestes : il fait entrer dans le mode où les
	 * objectifs se modifient sur place, où les cases à cocher paraissent et où chaque série porte ses gestes
	 * (`SeriesPlanEdit`, seriesPlan.js). Il devient « Terminer » le temps du mode.
	 */
	protected function getPlanEdit(): string {

		// Le libellé masqué porte `hidden`, que seriesPlan.js bascule, et non une règle de feuille : en navigation ajax, une
		// feuille déjà chargée n'est jamais redemandée (ajax.js), et une copie antérieure à la règle montrerait les deux
		$label = '<span data-series-plan-edit-label="off">'.\Asset::icon('pencil').' '.s("Modifier").'</span>';
		$label .= '<span data-series-plan-edit-label="on" hidden>'.\Asset::icon('check-lg').' '.s("Terminer").'</span>';

		return \main\DesignUi::getChip('button', $label, states: ['link'], attributes: ['type' => 'button', 'data-series-plan-edit-toggle']);

	}

	/**
	 * Les gestes d'une série dans le mode « Modifier », à la place de la loupe : modifier la série, la dupliquer, la
	 * supprimer. Rendus une fois, avec `{id}` à la place de la série : chaque ligne dit dans `data-series-plan-actions`
	 * ceux qui lui sont ouverts, et seriesPlan.js les recopie à l'entrée dans le mode.
	 */
	protected function getPlanActionsTemplate(\structure\Structure $eStructure): string {

		$h = '<template id="series-plan-actions">';
			$h .= '<a href="/series/series:update?structure='.$eStructure['id'].'&id={id}" class="btn btn-sm btn-only-icon btn-outline-primary" data-series-plan-action="update">'.\Asset::icon('pencil').'</a>';
			$h .= '<a href="/series/series:duplicate?structure='.$eStructure['id'].'&ids[]={id}" class="btn btn-sm btn-only-icon btn-outline-primary" data-series-plan-action="duplicate">'.\Asset::icon('copy').'</a>';
			$h .= '<a data-ajax="/series/series:doDelete" post-structure="'.$eStructure['id'].'" post-id="{id}" data-confirm="'.s("Souhaitez-vous réellement supprimer cette série de votre plan de culture ? Les interventions seront également supprimées dans le planning.").'" class="btn btn-sm btn-only-icon btn-outline-primary" data-series-plan-action="delete">'.\Asset::icon('trash').'</a>';
		$h .= '</template>';

		return $h;

	}

	// Les gestes du mode « Modifier » ouverts à une série, avec les gardes des gestes de sa page (SeriesUi::getActions())
	protected function getPlanActions(Series $eSeries): string {

		$actions = [];

		if($eSeries->assertPlan()) {
			$actions[] = 'update';
		}

		if($eSeries->canWrite() and $eSeries->acceptDuplicate()) {
			$actions[] = 'duplicate';
		}

		if($eSeries->assertDelete()) {
			$actions[] = 'delete';
		}

		return ($actions === []) ? '' : ' data-series-plan-actions="'.implode(' ', $actions).'"';

	}

	/**
	 * Les cellules de chiffres `$numbers` d'une ligne de série, à l'ouverture de Séries comme après une saisie du mode
	 * « Modifier » (index.v.php, planQuick).
	 */
	public function getPlanCols(Series $eSeries, Cultivation $eCultivation, array &$totals, bool &$hasTargeted, array $numbers): string {

		$h = '<div class="series-item-planning-summary series-plan-cols">';
			foreach($numbers as $column) {
				$h .= $this->getPlanColumn($column, $eSeries, $eCultivation, $totals, $hasTargeted);
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Après une saisie du mode « Modifier », ce que la ligne d'une culture redessine : ses cellules de chiffres, sa
	 * récolte par semaine, que seriesPlan.js reprend dans les totaux et la récolte de l'espèce, et ses barres, sur l'axe
	 * que `displayByArea()` prend à l'ouverture, continu quand la page l'a posé.
	 */
	public function getPlanRefresh(\structure\Structure $eStructure, Cultivation $eCultivation): array {

		$totals = [];
		$hasTargeted = FALSE;

		$harvest = $this->getHarvestByWeek($eCultivation);

		// Toutes les colonnes et non celles de l'adhésion : une colonne éteinte sur place reste dans la page, que la rallumer
		// montre sans recharger, et la ligne redessinée doit la porter comme ses voisines
		return [
			'cols' => $this->getPlanCols($eCultivation['series'], $eCultivation, $totals, $hasTargeted, self::getPlanNumbers()),
			'harvest' => json_encode($harvest),
			'weeks' => $this->getHarvestGraph($harvest, new PlaceUi()->getBounds(PlaceUi::getCalendar($eStructure), $eCultivation['season'])),
		];

	}

	/**
	 * Sur la ligne de l'espèce, le total d'une colonne qui s'additionne, et une cellule vide pour les autres.
	 */
	protected function getPlanColumnTotal(string $column, array $totals): string {

		return match($column) {
			\structure\Member::LENGTH, \structure\Member::AREA => '<div class="series-plan-col" data-series-plan-setting="'.$column.'" data-series-plan-column="'.$column.'" data-series-plan-total="area">'.$this->getAreaSummary($totals[$column] ?? ['length' => 0, 'lengthTarget' => 0, 'area' => 0, 'areaTarget' => 0], withTarget: FALSE).'</div>',
			\structure\Member::HARVESTED, \structure\Member::TOTAL => '<div class="series-plan-col" data-series-plan-setting="'.$column.'" data-series-plan-column="'.$column.'" data-series-plan-total="unit">'.implode('', array_map(fn(string $unit, float $value) => '<div>'.\product\UnitUi::getValue($value, $unit, short: TRUE).'</div>', array_keys($totals[$column] ?? []), $totals[$column] ?? [])).'</div>',
			// Le temps se lit comme sur chaque série (TaskUi::convertTime()), que seriesPlan.js refait de même
			\structure\Member::WORKED => '<div class="series-plan-col" data-series-plan-setting="'.$column.'" data-series-plan-column="'.$column.'" data-series-plan-total="time">'.((($totals[$column]['time'] ?? 0) > 0) ? '<div>'.TaskUi::convertTime($totals[$column]['time']).'</div>' : '').'</div>',
			// Le montant se lit comme sur chaque série, que seriesPlan.js refait de même
			\structure\Member::SALES => '<div class="series-plan-col" data-series-plan-setting="'.$column.'" data-series-plan-column="'.$column.'" data-series-plan-total="money">'.((($totals[$column]['money'] ?? 0) > 0) ? '<div>'.\util\TextUi::money($totals[$column]['money'], precision: 0).'</div>' : '').'</div>',
			\structure\Member::YIELD_EXPECTED, \structure\Member::YIELD => '<div class="series-plan-col" data-series-plan-setting="'.$column.'"></div>',
		};

	}

	/**
	 * Ce que la frise du plan de culture lit : sa fenêtre, ses points et ses barres (seriesPlan.css, seriesWrite.css),
	 * et le script que son `onrender` appelle. Le plan les demande lui-même : la fenêtre de la reprise des séries
	 * annuelles n'a pas de barre des années, et s'ouvre aussi sur une saison sans série, où rien d'autre ne les a
	 * chargés (L97c, 2026-12-12).
	 */
	protected function addPlanAssets(): void {

		// seriesPlan.js inscrit sa barre auprès de MainBrush dès son chargement
		\Asset::js('main', 'brush.js');
		\Asset::js('series', 'seriesPlan.js');
		\Asset::css('series', 'seriesPlan.css');
		// La frise des lignes reprend les points et la barre de la création d'une série
		\Asset::css('series', 'seriesWrite.css');

	}

	/**
	 * La barre des années, fixée au bas de l'écran comme celle de l'assolement (ZoneUi::getSoilBar()) : « Aujourd'hui »
	 * sur Récoltes, les chevrons de la saison voisine, la frise des trente-six mois dont la fenêtre se glisse et s'étire de
	 * trois à trente-six mois, et sur Séries le bouton qui étend la frise. Un chevron ouvre la saison voisine, où
	 * seriesPlan.js garde la fenêtre à la même place dans la saison.
	 *
	 * Avec `$yearLabels`, les années de la frise portent ces noms, et la barre n'a pas de chevron : un itinéraire
	 * technique se lit sur les années n-1, n et n+1, sans saison voisine, et chacune de ses lignes reste à l'écran.
	 */
	public function getPlanBar(\structure\Structure $eStructure, int $season, string $view, array $window, array $yearLabels = []): string {

		\Asset::js('main', 'basketBar.js');
		$this->addPlanAssets();

		[$from, $shown] = $window;

		$months = 36;

		$eConfiguration = $eStructure->conf(\map\Configuration::class);

		$chevron = function(int $direction) use($eStructure, $eConfiguration, $season, $view): string {

			$target = $season + $direction;
			$reachable = ($target >= $eConfiguration['seasonFirst'] and $target <= $eConfiguration['seasonLast']);

			return '<a '.($reachable ? 'href="'.\structure\StructureUi::urlCultivationSeries($eStructure, $view, season: $target).'"' : 'inert').' class="btn btn-only-icon btn-outline-primary">'.\Asset::icon($direction < 0 ? 'chevron-left' : 'chevron-right').'</a>';

		};

		$labels = json_encode([
			'length' => s("{value} mois", ['value' => '{value}']),
			'lengthUnit' => s("mL"),
			'areaUnit' => s("m²"),
			'perWeek' => s("{value} / sem.", ['value' => '{value}']),
			'share' => s("{value} %", ['value' => '{value}']),
			'units' => array_map(fn($unit) => \product\UnitUi::getValue(1, $unit, short: TRUE, callback: fn($value, $label) => '{value} '.$label), [Cultivation::KG => Cultivation::KG, Cultivation::UNIT => Cultivation::UNIT, Cultivation::BUNCH => Cultivation::BUNCH]),
		]);

		$h = '<div class="util-basket-bar util-basket-bar-fixed util-brush-bar util-print-invisible" id="series-plan-bar" data-series-plan-labels="'.encode($labels).'" onrender="MainBasketBar.fix(this)">';

			// Séries n'a plus « Aujourd'hui » (décidé le 2026-12-03) ; Récoltes le garde. Une saison dont les trente-six mois
			// ne comptent pas la date du jour mène à la saison en cours
			if($view === \structure\Member::HARVESTING) {
				if(abs(\Clock::year() - $season) <= 1) {
					$h .= '<button type="button" class="btn btn-outline-primary" data-series-plan-today>'.s("Aujourd'hui").'</button>';
				} else {
					$h .= '<a href="'.\structure\StructureUi::urlCultivationSeries($eStructure, $view, season: \Clock::year()).'" class="btn btn-outline-primary">'.s("Aujourd'hui").'</a>';
				}
			}

			if($yearLabels === []) {
				$h .= $chevron(-1);
			}

			$h .= '<div class="util-brush color-production" style="--util-brush-steps: '.$months.'; --util-brush-from: '.$from.'; --util-brush-shown: '.$shown.'">';
				$h .= '<div class="util-brush-track">';

					$h .= '<div class="util-brush-marks">';
						for($year = $season - 1; $year <= $season + 1; $year++) {
							$h .= '<span class="util-brush-mark">'.($yearLabels[$year] ?? $year).'</span>';
						}
					$h .= '</div>';

					// Le jour, compté en mois depuis janvier de la première année
					$now = (\Clock::year() - $season + 1) * 12 + (int)\Clock::format('n') - 1 + ((int)\Clock::format('j') - 1) / (int)\Clock::format('t');

					if($now >= 0 and $now < $months) {
						$h .= '<span class="util-brush-now" style="left: '.round($now / $months * 100, 3).'%"></span>';
					}

					$h .= '<div class="util-brush-window" tabindex="0">';
						$h .= '<span class="util-brush-edge util-brush-start" tabindex="0"></span>';
						$h .= '<span class="util-brush-edge util-brush-end" tabindex="0"></span>';
						$h .= '<span class="util-brush-length">'.s("{value} mois", ['value' => $shown]).'</span>';
					$h .= '</div>';

				$h .= '</div>';
			$h .= '</div>';

			if($yearLabels === []) {
				$h .= $chevron(1);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le plan de culture d'une saison.
	 *
	 * ⚠️ **Deux sélections, jamais ensemble, et le lecteur les départage tout seul.** Qui a le
	 * planning sur cette ferme coche pour agir dessus ; qui la lit par un partage de groupe coche
	 * pour emporter chez lui. Un même contrôle ne peut pas vouloir dire deux choses, et aucun
	 * réglage ne tranche à la place du droit : `$hasBatch` d'un côté, `$eStructureCommunityExport`
	 * de l'autre, et le premier gagne.
	 *
	 * `$sort` est l'ordre dans lequel `$ccCultivation` a été lue, et lui seul dit ce qu'est un groupe : une
	 * espèce, ou une semaine d'implantation ou de début de récolte, dont chaque ligne porte alors la vignette de son espèce.
	 *
	 * `$cccCultivationOther` porte, par espèce puis par saison, les séries de la saison d'avant et de celle d'après
	 * (`CultivationLib::getForAreaOthers()`), vide quand la console ne les allume pas ou hors du tri par espèce, qui seul
	 * les range. `data-series-plan-others` dit au script que la page n'a rien à aller chercher pour elles.
	 *
	 * Avec `$importCycle`, les lignes sont celles d'une fenêtre de reprise de la saison précédente, et rien d'autre ne s'y
	 * fait que ce qu'elle propose : ni lot, ni mode « Modifier », ni geste sur la frise, ni fiche, ni filtre, ni autre
	 * colonne que la série, quels que soient les réglages du lecteur. Les annuelles (`SeriesUi::importAnnual()`) se
	 * cochent par une case `ids[]`, dans un formulaire ; chaque pérenne (`SeriesUi::importPerennial()`) porte au bout de
	 * sa cellule ses deux gestes, continuer et arrêter (`getImportPerennialActions()`). `$season` est la saison où les
	 * séries arrivent, et chaque ligne ce qui y serait écrit (`SeriesLib::fillImportAnnualCopy()`,
	 * `SeriesLib::fillImportPerennialCopy()`). La fenêtre de la frise couvre les copies de
	 * bout en bout (`getImportWindow()`) et ne s'écrit pas sur l'adhésion. Le panneau ouvre un second
	 * #series-wrapper par-dessus le plan, comme celui d'une espèce dans la bibliothèque des itinéraires
	 * (`sequence\SequenceUi::getPlan()`).
	 */
	public function displayByArea(int $season, \structure\Structure $eStructure, \Collection $ccCultivation, \work\Action $eActionHarvest = new \work\Action(), \structure\Structure $eStructureCommunityExport = new \structure\Structure(), string $sort = \structure\Member::PLANT, \Collection $cActionOther = new \Collection(), \Collection $cActionShown = new \Collection(), \Collection $cccCultivationOther = new \Collection(), ?string $importCycle = NULL) {

		$import = ($importCycle !== NULL);
		$importAnnual = ($importCycle === Series::ANNUAL);


		// Les colonnes allumées dans la console d'affichage : les variétés et l'assolement sont des lignes sous le nom de la
		// série, toujours rendues, et seriesPlan.css masque celles que #series-wrapper ne porte pas dans
		// data-series-plan-settings. Les colonnes de chiffres ne sont rendues qu'allumées : en éteindre une la masque sur
		// place, en allumer une que la page n'a pas (data-series-plan-absent) recharge l'écran (seriesPlan.js).
		// La reprise ne montre que la série et sa frise, quels que soient les réglages du lecteur (décidé le
		// 2026-12-12) : ni chiffres, ni variétés, ni assolement, ni autres interventions
		$columns = $import ? [] : $eStructure->getSeriesColumns();
		$numbers = self::getPlanNumbers($columns);

		// Les autres interventions, que la page n'a lues que si l'Affichage les allume : les allumer recharge l'écran
		$hasTasks = in_array(\structure\Member::OTHER_TASKS, $columns);

		$this->addPlanAssets();

		// Les trente-six mois de l'axe continu, dont la fenêtre de la barre des années ne montre qu'une partie (seriesPlan.js)
		$eCalendar = PlaceUi::getCalendar($eStructure);

		[$startTs, $stopTs] = new PlaceUi()->getBounds($eCalendar, $season);

		// La grille hebdomadaire s'ancre sur le lundi de la première semaine ISO,
		// pas sur le début de saison : la règle doit partir du même point.
		$weeks = new PlaceUi()->getWeeksInBounds($eCalendar, $season);
		$startWeekTs = strtotime(week_date_starts($weeks[0]));

		// La grille se dessine sur le nombre de jours des mois affichés, qui ne vaut
		// pas toujours (stopTs - startTs) : la règle prend le même diviseur qu'elle,
		// sinon elle tombe entre deux traits en fin de saison.
		$gridDays = array_sum($this->getListDays($eCalendar, $season));

		$hasBatch = ($import === FALSE and $ccCultivation->contains(fn($eCultivation) => $eCultivation->assertWrite(), depth: 2));

		// L'emport n'existe que là où le lot n'est pas : c'est le lecteur qui les exclut.
		$hasExport = ($hasBatch === FALSE and $eStructureCommunityExport->notEmpty());

		// Le droit de « Nouvelle série » (HeaderUi::getSeries())
		$canCreate = ($import === FALSE and new Series(['structure' => $eStructure])->canCreate());

		// ⚠️ Les **deux** conditions du contrat, et `canExportProduction()` n'en porte qu'une et
		// demie : elle répond vrai dès que le rôle accorde l'emport, y compris sur une ferme dont
		// aucun groupe ne l'a ouvert — le rôle `admin` porte `productionExport`, donc elle est
		// vraie chez soi sans le moindre rattachement. Le groupe rendu par `getExportCommunity()`
		// est celui qui a ouvert la copie **quand il en existe un**, et le premier venu sinon,
		// parce que la phrase de refus a besoin de le nommer. C'est donc ici que l'autorisation se
		// vérifie, et pas à la présence du groupe.
		$canExport = (
			$hasExport and
			$eStructureCommunityExport->grantsCommunityRight('shareProductionExport') and
			$eStructure->canExportProduction()
		);

		$h = '<script type="text/javascript">Series.labels = '.json_encode([
			'week' => s("s"),
			'weeksShort' => s("sem."),
			'withFollowing' => s("avec les suivantes"),
			'alone' => s("seule"),
		]).';</script>';

		if($import === FALSE) {
			$h .= HeaderUi::getSeriesTools($eStructure, $season, sort: $sort, display: $this->getPlanDisplay(), after: HeaderUi::getCultivationPdf($eStructure, $season), start: ($canCreate ? HeaderUi::getSeriesCreate($eStructure, $season) : ''), before: ($hasBatch ? $this->getPlanEdit() : ''));
		}

		// ⚠️ Une fois par écran et non une fois par ligne : la fermeture appartient à la ferme, pas
		// à chacune de ses cultures, et le même mot répété soixante fois cesse d'être lu.
		if($hasExport and $canExport === FALSE) {
			// Pas util-annotation : à 360 la phrase court sur deux lignes, que son interligne resserrerait.
			$h .= '<p class="color-muted font-sm">'.s("Cette ferme n'a pas ouvert la copie de son plan de culture à {value}.", encode($eStructureCommunityExport['name'])).'</p>';
		}

		if($import) {
			$window = $this->getImportWindow($eCalendar, $season);
			$render = 'SeriesPlan.start(this)';
		} else {
			$window = $this->getPlanWindow($eStructure, $eCalendar, $season);
			$render = 'SeriesPlan.start(this); Series.plugRuler(); Series.settlePositions(this); Series.replayPlanFilter()';
		}

		$h .= '<div id="series-wrapper" class="series-item-wrapper series-item-planning-wrapper series-plan util-overflow-md stick-md" data-structure="'.$eStructure['id'].'"'.($import ? '' : ' data-batch="#batch-series"').' data-sort="'.$sort.'" data-start="'.$startWeekTs.'" data-duration="'.($stopTs - $startTs).'" data-offset="'.($startWeekTs - $startTs).'" data-days="'.$gridDays.'" '.$this->getPlanAttributes($eStructure, $eCalendar, $season, $window, $import ? 'import' : \structure\Member::AREA).' data-series-plan-settings="'.implode(' ', $columns).'" data-series-plan-absent="'.implode(' ', array_diff(self::getPlanNumbers(), $numbers)).'"'.($hasTasks ? ' data-series-plan-tasks' : '').(($sort !== \structure\Member::PLANT or $cccCultivationOther->notEmpty()) ? ' data-series-plan-others' : '').($hasBatch ? ' data-series-plan-edit="off"' : '').' onrender="'.$render.'">';

			$h .= '<div class="series-item-header series-item-planning">';

				$h .= \main\DesignUi::getCheckbox(
					'div',
					($importAnnual or $hasBatch or $canExport) ? '<label><input type="checkbox" class="series-item-planning-checkbox" oninput="'.($importAnnual ? 'Series.selectImport(this)' : 'Series.changeAllSelection(this)').'"/></label>' : '',
					'util-table-header'
				);

				$h .= '<div class="util-table-header series-item-planning-title">';
					$h .= self::getPlanColumnTitle($import);
					// Au téléphone, le linéaire et le chiffre d'affaires laissent leur place à la frise : ce bouton les montre
					// et les remasque pour la page seulement (seriesPlan.css)
					if($import === FALSE) {
						$h .= '<button type="button" class="btn btn-only-icon btn-xs btn-outline-secondary series-plan-numbers-toggle" data-series-plan-numbers-toggle>'.\Asset::icon('layout-three-columns').'</button>';
					}
				$h .= '</div>';

				$labels = array_merge(...array_values(self::getPlanSections(\structure\Member::AREA)));
				// L'en-tête abrège ce que la console dit en toutes lettres
				$labels[\structure\Member::SALES] = s("CA");

				$h .= '<div class="util-table-header series-plan-cols">';

					// Un groupe s'ouvre sur la première de ses colonnes que la page rend
					$groups = array_map(fn(array $group) => [$group[0], array_intersect_key($group[1], array_flip($numbers))], self::getPlanGroups());

					foreach($numbers as $column) {

						$group = array_find_key($groups, fn(array $group) => array_key_exists($column, $group[1]));

						if($group === NULL) {
							$h .= '<div class="series-plan-col" data-series-plan-setting="'.$column.'">'.$labels[$column].'</div>';
						} else if(array_key_first($groups[$group][1]) === $column) {

							[$title, $columnsGroup] = $groups[$group];

							$h .= '<div class="series-plan-group" data-series-plan-group="'.$group.'">';
								$h .= '<div class="series-item-header-highlight text-center">'.$title.'</div>';
								$h .= '<div class="series-plan-group-cols">';
									foreach($columnsGroup as $columnGroup => $label) {
										$h .= '<div class="series-plan-col" data-series-plan-setting="'.$columnGroup.'">'.$label.'</div>';
									}
								$h .= '</div>';
							$h .= '</div>';

						}

					}

				$h .= '</div>';

				$h .= '<div class="util-table-header series-item-planning-timeline">';
					$h .= $this->getListSeason($eCalendar, $season, hasWeeks: TRUE, filterable: ($import === FALSE));
				$h .= '</div>';

			$h .= '</div>';

			$hasTargeted = FALSE;
			$hasPerennialRefused = FALSE;

			// L'appui long sur une série, au téléphone, ouvre le mode « Modifier » puis coche sa case (listPress.js, seriesPlan.js)
			$h .= '<div class="series-item-body"'.($hasBatch ? ' '.\main\DesignUi::getListPress(mode: TRUE) : '').'>';

				$h .= $this->getPlanGrid($eCalendar, $season, count($numbers));

				foreach($ccCultivation as $cCultivation) {

					$eCultivationFirst = $cCultivation->first();

					// Ce qui rattache une ligne au titre de sa semaine, que la recherche masque avec sa dernière ligne :
					// la valeur qui fait le groupe. Par espèce, `data-plant` tient déjà ce rôle, et le titre attend
					// les totaux de ses lignes.
					if($sort === \structure\Member::PLANT) {
						$week = '';
					} else {
						$week = 'data-week-group="'.encode(match($sort) {
							\structure\Member::START => $eCultivationFirst['startWeek'],
							\structure\Member::HARVEST => $eCultivationFirst['harvestStartWeek'],
						}).'" ';
						$h .= $this->getWeekTitle($sort, $eCultivationFirst, $season, $week, $numbers);
					}

					$cultivations = '';
					$hasPlantBatch = FALSE;

					$totals = [];

					foreach($cCultivation as $eCultivation) {

						$eSeries = $eCultivation['series'];
						$ePlant = $eCultivation['plant'];

						$eCultivation->expects(['cTask']);

						// Une série de la saison ne porte pas d'étendue et reste à l'écran quand sa barre sort de la fenêtre de la barre
						// des années. Seules les séries des saisons voisines s'y masquent (décidé le 2026-12-06)
						$cultivations .= '<div class="series-item series-item-planning series-item-planning-'.$eSeries['cycle'].' series-item-status-'.$eSeries['status'].'" id="series-item-'.$eCultivation['id'].'" data-plant="'.$ePlant['id'].'" data-series="'.$eSeries['id'].'" '.$week.$this->getSearchAttributes($ePlant, $eSeries, $eCultivation).(($sort === \structure\Member::PLANT) ? $this->getHarvestAttribute($this->getHarvestByWeek($eCultivation)) : '').($hasBatch ? $this->getPlanActions($eSeries) : '').'>';

							$checkbox = '';

							if($importAnnual) {

								$checkbox .= new \util\FormUi()->inputCheckbox('ids[]', $eSeries['id'], ['class' => 'series-item-planning-checkbox', 'oninput' => 'Series.countImport(this)', 'data-plant' => $ePlant['id']]);

								$hasPlantBatch = TRUE;

							} else if($import === FALSE and $eCultivation->assertWrite()) {

								$batch = [];

								if($eSeries->acceptOpen() === FALSE) {
									$batch[] = 'not-open';
								}

								if($eSeries->acceptClose() === FALSE) {
									$batch[] = 'not-close';
								}

								if($eSeries->acceptDuplicateCollection() === FALSE) {
									$batch[] = 'not-duplicate';
								}

								if($eSeries->acceptSeason() === FALSE) {
									$batch[] = 'not-season';
								}

								// Ce que la ligne accepte : une action qui ne vaut pas pour toute la
								// sélection s'affiche avec son compteur (1 / 2), comme dans les ventes.
								$batch[] = 'accept-update';

								if($eSeries->assertPlan()) {
									$batch[] = 'accept-plan';
								}

								if($eSeries['status'] === Series::OPEN) {
									$batch[] = 'accept-task';
									if($eActionHarvest->notEmpty()) {
										$batch[] = 'accept-harvest';
									}
								}

								if($eSeries->acceptOpen()) {
									$batch[] = 'accept-open';
								}

								if($eSeries->acceptClose()) {
									$batch[] = 'accept-close';
								}

								if($eSeries->acceptDuplicateCollection()) {
									$batch[] = 'accept-duplicate';
								}

								if($eSeries->acceptSeason()) {
									$batch[] = 'accept-season';
								}

								$checkbox .= '<input type="checkbox" class="series-item-planning-checkbox" name="batch[]" value="'.$eSeries['id'].'" oninput="Series.changeSelection()" data-plant="'.$ePlant['id'].'" data-batch="'.implode(' ', $batch).'" data-series="'.$eSeries['id'].'" data-cultivation="'.$eCultivation['id'].'" data-plant-name="'.encode($ePlant['name']).'"/>';

								$hasPlantBatch = TRUE;

							} else if($hasExport) {

								// ⚠️ Désactivée et non absente : une case qui manque ne dit pas
								// qu'on ne peut pas prendre cette ligne, elle laisse croire
								// qu'il n'y a rien à prendre. La raison de la ferme se dit une
								// fois au-dessus du plan, celle des pérennes une fois en dessous :
								// répétée sur chaque ligne, elle cesserait d'être lue.
								$exportable = ($canExport and $eSeries['cycle'] !== Series::PERENNIAL);

								// ⚠️ La pérenne est refusée par la copie elle-même, qui l'écarte
								// de son export (`CsvLib::getExportCultivations()`) : une case
								// cochable rendrait une sélection dont cette ligne disparaîtrait
								// sans un mot.
								if($canExport and $eSeries['cycle'] === Series::PERENNIAL) {
									$hasPerennialRefused = TRUE;
								}

								$checkbox .= '<input type="checkbox" class="series-item-planning-checkbox" name="batch[]" value="'.$eSeries['id'].'" oninput="Series.changeSelection()" data-plant="'.$ePlant['id'].'" data-batch="accept-export" data-series="'.$eSeries['id'].'"'.($exportable ? '' : ' disabled').'/>';

								if($exportable) {
									$hasPlantBatch = TRUE;
								}

							}

							$cultivations .= \main\DesignUi::getCheckbox('label', $checkbox, 'batch-checkbox');

							$cultivations .= $this->getPlanSeriesCell($eCultivation, $eSeries, $sort, sheet: ($import === FALSE), lines: ($import === FALSE), newTab: $import, actions: ($importCycle === Series::PERENNIAL) ? $this->getImportPerennialActions($eStructure, $eSeries, $season) : '');

							$cultivations .= $this->getPlanCols($eSeries, $eCultivation, $totals, $hasTargeted, $numbers);

							$cultivations .= '<div class="series-item-planning-timeline">';
								$cultivations .= $this->getTimeline($eStructure, $season, $eSeries, $eCultivation, $eCultivation['cTask'], plan: TRUE, writable: ($import === FALSE), tasks: $hasTasks);
							$cultivations .= '</div>';

						$cultivations .= '</div>';

					}

					// Les séries de l'espèce dans la saison d'avant et celle d'après, rangées autour des siennes quand la console
					// les allume, dans le seul tri par espèce
					$cCultivationOther = new \Collection();

					if($sort === \structure\Member::PLANT) {

						$ePlantTitle = $eCultivationFirst['plant'];

						if($cccCultivationOther->offsetExists($ePlantTitle['id'])) {
							$cCultivationOther = $cccCultivationOther[$ePlantTitle['id']];
						}

						$h .= '<div class="series-item series-item-planning series-item-title series-plan-section" data-plant="'.$ePlantTitle['id'].'">';
							$h .= \main\DesignUi::getCheckbox(
								'div',
								$hasPlantBatch ? '<label><input type="checkbox" class="series-item-planning-checkbox" oninput="'.($importAnnual ? 'Series.selectImport(this, ' : 'Series.changePlantSelection(this, ').$ePlantTitle['id'].')"/></label>' : ''
							);
							// Le raccourci de « Nouvelle série » pour l'espèce, au survol de sa ligne (seriesPlan.css)
							$h .= $this->getPlanPlant($ePlantTitle, after: $canCreate ? '<a href="/series/series:createFromPlant?structure='.$eStructure['id'].'&season='.$season.'&plant='.$ePlantTitle['id'].'" class="btn btn-sm btn-only-icon btn-outline-primary series-plan-create" data-ajax-class="Ajax.Query">'.\Asset::icon('plus-lg').'</a>' : '');

							$h .= '<div class="series-item-planning-summary series-plan-cols">';
								foreach($numbers as $column) {
									$h .= $this->getPlanColumnTotal($column, $totals);
								}
							$h .= '</div>';

							// La récolte par semaine des séries de l'espèce que l'écran montre, refaite par seriesPlan.js
							$h .= '<div class="series-item-planning-timeline">';
								$h .= '<div class="series-plan-graph"><div class="series-plan-track" data-series-plan-weekly data-series-plan-now="'.strtotime(week_date_starts(\Clock::week())).'"></div></div>';
							$h .= '</div>';

						$h .= '</div>';

					}

					if($cCultivationOther->notEmpty()) {
						$h .= $this->getOthers($eStructure, $season, $cCultivationOther[$season - 1]);
					}

					$h .= $cultivations;

					if($cCultivationOther->notEmpty()) {
						$h .= $this->getOthers($eStructure, $season, $cCultivationOther[$season + 1]);
					}

				}

			$h .= '</div>';

		$h .= '</div>';

		if($hasPerennialRefused) {
			$h .= '<p class="util-annotation mt-1">'.s("Une culture pérenne ne se copie pas d'une ferme à l'autre.").'</p>';
		}

		if($hasTargeted) {
			$h .= $this->getTargetedNote();
		}

		if($hasBatch) {
			$h .= $this->getBatch($season, $eStructure, $eActionHarvest);
		} else if($canExport) {
			$h .= CopyUi::getBatchExport($eStructure, $eStructureCommunityExport, $season);
		}

		// La reprise n'a ni barre des années, ni fiche, ni console : celles du plan dessous gardent leur identifiant
		if($import) {
			return $h;
		}

		$h .= $this->getPlanBar($eStructure, $season, \structure\Member::AREA, $window);

		// La loupe d'une série ouvre la fiche du plan d'assolement, avec ses gestes (seriesPlan.js)
		$h .= new PlaceSheetUi()->getEmpty($eStructure);
		$h .= $this->getPlanConsole($eStructure, $season, \structure\Member::AREA, $columns, $sort, $cActionOther, $cActionShown);

		if($hasBatch) {
			$h .= $this->getPlanQuickTemplates($eStructure);
			$h .= $this->getPlanActionsTemplate($eStructure);
		}

		return $h;

	}

	/**
	 * Les séries d'une espèce dans la saison d'avant, rangées au-dessus des siennes, ou dans celle d'après, rangées
	 * au-dessous, sur la frise de la saison affichée. Elles se lisent sans geste et en petit : leur nom et leur saison sur
	 * une ligne, qui suit le réglage du nom comme sur les séries de la saison, sans les lignes du dessous, les chiffres
	 * cochés et leur frise, sans case ni fiche (décidé le 2026-12-05). Leurs chiffres et leur récolte restent
	 * hors de la ligne de l'espèce, qui est celle de la saison affichée, et le filtre de la page ne les cherche pas.
	 */
	public function getOthers(\structure\Structure $eStructure, int $season, \Collection $cCultivation): string {

		// Comme sur les séries de la saison, la page n'a lu leurs autres interventions que si l'Affichage les allume
		$hasTasks = in_array(\structure\Member::OTHER_TASKS, $eStructure->getSeriesColumns());

		$totals = [];
		$hasTargeted = FALSE;

		$h = '';

		foreach($cCultivation as $eCultivation) {

			$eSeries = $eCultivation['series'];
			$ePlant = $eCultivation['plant'];

			$h .= '<div class="series-item series-item-planning series-item-planning-'.$eSeries['cycle'].' series-item-status-'.$eSeries['status'].' series-plan-other" data-plant="'.$ePlant['id'].'" data-series-plan-other="'.$eCultivation['season'].'" '.$this->getPlanExtent($this->getTimestampBounds($eSeries, $eCultivation, $eCultivation['cTask'])).'>';

				$h .= \main\DesignUi::getCheckbox('div', '');

				$h .= $this->getPlanSeriesCell($eCultivation, $eSeries, \structure\Member::PLANT, other: TRUE);

				// Les colonnes de chiffres que la page rend sur les séries de la saison
				$h .= '<div class="series-item-planning-summary series-plan-cols">';
					foreach(self::getPlanNumbers($eStructure->getSeriesColumns()) as $column) {
						$h .= $this->getPlanColumn($column, $eSeries, $eCultivation, $totals, $hasTargeted, editable: FALSE);
					}
				$h .= '</div>';

				$h .= '<div class="series-item-planning-timeline">';
					$h .= $this->getTimeline($eStructure, $season, $eSeries, $eCultivation, $eCultivation['cTask'], plan: TRUE, writable: FALSE, tasks: $hasTasks);
				$h .= '</div>';

			$h .= '</div>';

		}

		return $h;

	}

	// La fiche d'implantation d'un semis ou d'une plantation : ce qui décide de la
	// quantité de graines et de la place prise, réuni sous la pastille.
	public function getImplantation(Cultivation $eCultivation, \work\Action $eAction, string $week): string {

		if(in_array($eAction['fqn'], [ACTION_SEMIS_DIRECT, ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION]) === FALSE) {
			return '';
		}

		$lines = [];

		if($eCultivation['seedling'] !== NULL) {
			$lines[s("Implantation")] = match($eCultivation['seedling']) {
				Cultivation::SOWING => s("Semis direct"),
				Cultivation::YOUNG_PLANT => s("Plant autoproduit"),
				Cultivation::YOUNG_PLANT_BOUGHT => s("Plant acheté")
			};
		}

		if($eCultivation['rows'] !== NULL) {
			$lines[s("Rangs par planche")] = $eCultivation['rows'];
		}

		if($eCultivation['plantSpacing'] !== NULL) {
			$lines[s("Espace sur le rang")] = s("{value} cm", $eCultivation['plantSpacing']);
		}

		if($eCultivation['rowSpacing'] !== NULL) {
			$lines[s("Espace inter-rangs")] = s("{value} cm", $eCultivation['rowSpacing']);
		}

		if($eCultivation['density'] !== NULL) {
			$lines[s("Densité")] = s("{value} / m²", $eCultivation['density']);
		}

		if($eCultivation['seedlingSeeds'] !== NULL and $eCultivation['seedling'] !== Cultivation::YOUNG_PLANT_BOUGHT) {
			$lines[($eCultivation['seedling'] === Cultivation::YOUNG_PLANT) ? s("Graines par plant") : s("Graines par trou")] = $eCultivation['seedlingSeeds'];
		}

		if($lines === []) {
			return '';
		}

		$h = '<div class="dropdown-list">';

			$h .= '<div class="dropdown-title">'.encode($eAction['name']).' <span>'.s("s{value}", week_number($week)).'</span></div>';

			$h .= '<div class="series-item-implantation">';
				foreach($lines as $label => $value) {
					$h .= '<span class="series-item-implantation-label">'.$label.'</span>';
					$h .= '<span class="series-item-implantation-value">'.$value.'</span>';
				}
			$h .= '</div>';

			if($eCultivation['series']->assertPlan()) {
				$h .= '<a href="'.SeriesUi::urlUpdate($eCultivation['series'], eCultivation: $eCultivation).'" class="dropdown-item">'.s("Modifier la culture").'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	public function getBatch(int $season, \structure\Structure $eStructure = new \structure\Structure(), \work\Action $eActionHarvest = new \work\Action()): string {

		// Chaque action porte son test : une sélection mixte l'affiche avec le
		// compte de ce à quoi elle s'appliquera (1 / 2), et ne poste que ceux-là.
		$count = fn(string $test) => ' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => $test, 'data-batch-contains' => 'count', 'data-batch-only' => 'hide', 'data-batch-not-contains' => 'hide']);

		$menu = '<a data-ajax="/series/series:doUpdateStatusCollection" post-structure="'.$eStructure['id'].'" post-status="'.Series::OPEN.'" class="batch-open batch-item" data-batch-test="accept-open" data-batch-contains="post" data-batch-not-contains="hide">';
			$menu .= \Asset::icon('unlock');
			$menu .= '<span>'.s("Réouvrir").$count('accept-open').'</span>';
		$menu .= '</a>';

		$menu .= '<a data-ajax="/series/series:closeCollection?structure='.$eStructure['id'].'" data-ajax-method="get" class="batch-close batch-item" data-batch-test="accept-close" data-batch-contains="get" data-batch-not-contains="hide">';
			$menu .= \Asset::icon('lock');
			$menu .= '<span>'.s("Clôturer").$count('accept-close').'</span>';
		$menu .= '</a>';

		$menu .= '<a data-ajax="/series/series:duplicate?origin=plan&structure='.$eStructure['id'].'" data-ajax-method="get" class="batch-duplicate batch-item" data-batch-test="accept-duplicate" data-batch-contains="get" data-batch-not-contains="hide">';
			$menu .= \Asset::icon('copy');
			$menu .= '<span>'.s("Dupliquer").$count('accept-duplicate').'</span>';
		$menu .= '</a>';

		$menu .= '<a data-ajax="/series/series:updateSeasonCollection?structure='.$eStructure['id'].'" data-ajax-method="get" class="batch-season batch-item" data-batch-test="accept-season" data-batch-contains="get" data-batch-not-contains="hide">';
			$menu .= \Asset::icon('calendar');
			$menu .= '<span>'.s("Changer de saison").$count('accept-season').'</span>';
		$menu .= '</a>';

		$menu .= '<a data-ajax="/series/series:numberCollection?structure='.$eStructure['id'].'" data-ajax-method="get" class="batch-number batch-item" data-batch-test="accept-update" data-batch-contains="get" data-batch-not-contains="hide">';
			$menu .= \Asset::icon('list-ol');
			$menu .= '<span>'.s("Numéroter").$count('accept-update').'</span>';
		$menu .= '</a>';

		$danger = '<a data-ajax-submit="/series/series:doDeleteCollection" post-structure="'.$eStructure['id'].'" data-confirm="'.s("Vous vous apprêtez à supprimer définitivement des séries de la saison {value}. Voulez-vous continuer ?", $season).'" class="batch-item batch-item-delete">';
			$danger .= \Asset::icon('trash');
			$danger .= '<span>'.s("Supprimer").'</span>';
		$danger .= '</a>';

		// Une seule culture cochée : un menu compact posé contre sa case, avec ses
		// actions à elle (les liens sont complétés par Series.changeSelection) puis
		// celles de la série. Au téléphone, ses gestes ne tiennent pas à côté de la
		// case : il se pose en bas de l'écran (`dock`).
		$one = '';

		if($eStructure->notEmpty()) {

			$one .= '<a class="batch-one-item batch-culture-update" data-batch-test="accept-plan" data-batch-not-contains="hide" data-url="/series/series:update?structure='.$eStructure['id'].'&id=">'.\Asset::icon('pencil-fill').'<span>'.s("Modifier").'</span></a>';
			$one .= '<a class="batch-one-item batch-culture-task" data-batch-test="accept-task" data-batch-not-contains="hide" data-url="'.encode(\planning\TaskCreateUi::url($eStructure, 'taskWeek', \Clock::week(), status: Task::TODO, origin: 'cultures')).'">'.\Asset::icon('calendar-plus-badge').'<span>'.s("Intervention").'</span></a>';

			// `menu` est l'origine d'une saisie qui n'a aucun écran des récoltes à redessiner : elle confirme par un message.
			if($eActionHarvest->notEmpty()) {
				$one .= '<a class="batch-one-item batch-culture-harvest" data-batch-test="accept-harvest" data-batch-not-contains="hide" data-ajax-method="get" data-url="'.encode(\planning\HarvestKeypadUi::urlOpener($eStructure, 'cultures')).'">'.\Asset::icon('basket3-plus').'<span>'.s("Récolte").'</span></a>';
			}

		}

		$one .= '<a data-ajax-submit="/series/series:doUpdateStatusCollection" post-structure="'.$eStructure['id'].'" post-status="'.Series::OPEN.'" class="batch-open batch-one-item" data-batch-test="accept-open" data-batch-not-contains="hide">'.\Asset::icon('unlock').'<span>'.s("Réouvrir").'</span></a>';
		$one .= '<a data-ajax-submit="/series/series:closeCollection" post-structure="'.$eStructure['id'].'" data-ajax-method="get" class="batch-close batch-one-item" data-batch-test="accept-close" data-batch-not-contains="hide">'.\Asset::icon('lock').'<span>'.s("Clôturer").'</span></a>';
		$one .= '<a data-ajax-submit="/series/series:duplicate?origin=plan" post-structure="'.$eStructure['id'].'" data-ajax-method="get" class="batch-duplicate batch-one-item" data-batch-test="accept-duplicate" data-batch-not-contains="hide">'.\Asset::icon('copy').'<span>'.s("Dupliquer").'</span></a>';
		$one .= '<a data-ajax-submit="/series/series:updateSeasonCollection" post-structure="'.$eStructure['id'].'" data-ajax-method="get" class="batch-season batch-one-item" data-batch-test="accept-season" data-batch-not-contains="hide">'.\Asset::icon('reply-fill', ['class' => 'asset-icon-flip-h']).'<span>'.s("Changer de saison").'</span></a>';
		$one .= '<a data-ajax-submit="/series/series:doDeleteCollection" post-structure="'.$eStructure['id'].'" data-confirm="'.s("Vous vous apprêtez à supprimer définitivement une série de la saison {value}. Voulez-vous continuer ?", $season).'" class="batch-one-item batch-item-delete">'.\Asset::icon('trash').'<span>'.s("Supprimer").'</span></a>';

		return \util\BatchUi::one('batch-series-one', $one, dock: TRUE).\util\BatchUi::group('batch-series', $menu, $danger, title: s("Pour les séries sélectionnées"), hide: 'Series.hideSelection()');

	}

	public function displayPlaces(string $use, \Collection $cccPlace, ?int $limit = NULL): string {

		$list = [];
		$names = 0;

		foreach($cccPlace as $ccPlace) {

			foreach($ccPlace as $cPlace) {

				$group = $cPlace->first()->getGroupName();

				$beds = [];

				if($use === Series::BED) {
					$beds = $cPlace
						->find(fn($ePlace) => $ePlace->hasBedName())
						->makeArray(fn($ePlace) => $ePlace['bed']['name']);
				}

				$remaining = ($limit === NULL) ? NULL : $limit - $names;
				$names += max(count($beds), 1);

				if($remaining !== NULL and $remaining <= 0) {
					continue;
				}

				$h = encode($group);

				if($beds) {
					$h .= ' '.\Asset::icon('chevron-right').' ';
					$h .= implode(', ', array_map(fn($bed) => '<span class="series-place-bed">'.encode($bed).'</span>', array_slice($beds, 0, $remaining)));
				}

				$list[] = $h;

			}

		}

		$h = implode('<span>&nbsp;+&nbsp;</span>', $list);

		if($limit !== NULL and $names > $limit) {
			return $h.'&nbsp;…';
		}

		return $h;

	}

	// Le PDF n'est pas une copie de l'écran mais un bon de commande : une ligne par
	// variété, une seule quantité, et la feuille se découpe fournisseur par
	// fournisseur puisque c'est ainsi qu'on commande.
	public function getSeedlingPrinting(array $sections, \Search $search): string {

		if(array_filter($sections) === []) {
			return \main\DesignUi::getEmpty(s("Il n'y a ni semence ni plant à commander pour cette recherche."));
		}

		$h = \main\PdfUi::getPage();

		$h .= '<style>';
			$h .= 'html { font-size: 10px !important; }';
		$h .= '</style>';

		$hasTargeted = FALSE;

		$getSeedsWeight = fn(\plant\Variety $eVariety, int $quantity) => \plant\VarietyUi::getSeedsWeight1000($eVariety, $quantity);
		$getPlantsWeight = fn(\plant\Variety $eVariety, int $quantity) => $eVariety['numberPlantKilogram'] === NULL ? NULL : \plant\VarietyUi::getPlantsWeight($eVariety, $quantity);

		$columnsSeeds = ['needed' => s("Nécessaires"), 'stock' => s("En stock"), 'quantity' => s("À acheter")];
		$columnsPlants = ['quantity' => s("Quantité")];

		// Le fournisseur est déjà rappelé sous le titre quand la recherche le fixe : ni
		// l'en-tête de groupe ni les lignes n'ont à le redire.
		$hasSupplier = $search->get('supplier')->empty();

		$h .= $this->getSeedlingOrder(s("Semences à acheter"), $sections['seeds'], TRUE, $hasSupplier, $columnsSeeds, $hasTargeted, $getSeedsWeight);
		$h .= $this->getSeedlingOrder(s("Plants à produire"), $sections['youngPlantsProduced'], FALSE, FALSE, $columnsPlants, $hasTargeted, $getPlantsWeight);
		$h .= $this->getSeedlingOrder(s("Plants à acheter"), $sections['youngPlantsBought'], TRUE, $hasSupplier, $columnsPlants, $hasTargeted, $getPlantsWeight);

		if($hasTargeted) {
			$h .= $this->getTargetedNote();
		}

		return $h;

	}

	// Le <thead> est là pour le moteur d'impression, qui le répète en haut de chaque
	// page quand un tableau déborde. Même procédé que getPrinting() pour le plan de
	// culture.
	protected function getSeedlingOrder(string $title, array $groups, bool $bySupplier, bool $withSupplier, array $columns, bool &$hasTargeted, \Closure $getWeight): string {

		if($groups === []) {
			return '';
		}

		$h = '<h3 class="series-order-title">'.$title.'</h3>';

		foreach($groups as ['supplier' => $eSupplier, 'week' => $week, 'lines' => $lines]) {

			// Le nom du groupe tient lieu d'en-tête de colonne : il se répète en haut de
			// page avec le reste du <thead> quand le tableau déborde.
			if($week !== NULL) {
				$label = s("Semaine {week}, {year}", ['week' => week_number($week), 'year' => week_year($week)]);
			} else if($bySupplier and $withSupplier) {
				$label = $eSupplier->notEmpty() ? encode($eSupplier['name']) : s("Fournisseur non renseigné");
			} else {
				$label = s("Variété");
			}

			$h .= '<table class="tr-even series-order-table">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="series-order-check"></th>';
						$h .= '<th class="series-order-group">'.$label.'</th>';

						foreach($columns as $column) {
							$h .= '<th class="text-end series-order-quantity">'.$column.'</th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					// L'astérisque des quantités déduites d'un objectif de surface ne se pose que
					// sur ce qu'on commande.
					$columnLast = array_key_last($columns);

					foreach($lines as $line) {

						$eVariety = $line['variety'];

						$h .= '<tr>';

							$h .= '<td class="series-order-check"><span class="series-order-box"></span></td>';

							$h .= '<td>';
								$h .= '<b>'.encode($line['plant']['name']).'</b>';
								$h .= ' '.($eVariety->notEmpty() ? encode($eVariety['name']) : s("variété non renseignée"));

								// Groupé par semaine, l'en-tête ne dit plus chez qui commander.
								if($week !== NULL and $withSupplier and $line['supplier']->notEmpty()) {
									$h .= '<div class="series-order-weight">'.encode($line['supplier']['name']).'</div>';
								}

							$h .= '</td>';

							foreach($columns as $column => $label) {

								$h .= '<td class="text-end series-order-quantity">';

									if($line[$column] === NULL) {
										$h .= '-';
									} else {
										$h .= number_format($line[$column], 0, NULL, ' ');
									}

									if($column === $columnLast and $line['targeted']) {
										$h .= '&nbsp;*';
										$hasTargeted = TRUE;
									}

									// Une quantité nulle n'a pas de masse à donner : le zéro se lit seul.
									if($eVariety->notEmpty() and $line[$column] > 0) {

										$weight = $getWeight($eVariety, $line[$column]);

										if($weight !== NULL) {
											$h .= '<div class="series-order-weight">('.$weight.')</div>';
										}

									}

								$h .= '</td>';

							}

						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';

		}

		return $h;

	}

	// Une quantité de l'Approvisionnement tirée de l'objectif de surface porte un astérisque, que la note sous le
	// tableau explique (`getTargetedNote()`). Les lignes se rendent sous trois regroupements, quatre méthodes plus bas :
	// l'état de l'instance, remis à zéro par `displaySeedling()`, leur évite de se passer un drapeau par référence
	protected bool $seedlingTargeted = FALSE;

	/**
	 * L'onglet Approvisionnement : la liste, une carte par variété au téléphone, rangée par espèce, par semaine
	 * (`$items` par semaine puis par espèce) ou par fournisseur (`$groups`, `CultivationLib::groupSeedlingBySupplier()`).
	 * Une ligne dit, par type, les graines, les plants à produire et les plants à acheter, avec le fournisseur de chaque
	 * achat, et le stock de semences ; le stock et les fournisseurs s'y changent.
	 */
	public function displaySeedling(\structure\Structure $eStructure, int $season, array $items, ?array $groups, \Collection $cSupplier, \Search $search, array $plantLibrary = []): string {

		$this->plantLibrary = $plantLibrary;
		$this->seedlingTargeted = FALSE;

		if($items === []) {
			return self::getSeedlingEmpty($eStructure, $season, $search);
		}

		\Asset::css('series', 'series.css');
		// La cellule Variété reprend celle de l'espèce au Prévisionnel, dont les règles vivent sous .forecast-list
		\Asset::css('plant', 'forecast.css');

		// Le champ rapide du fournisseur poste la structure, que la page de la variété charge
		\plant\Variety::setQuickAttribute('structure', $eStructure['id']);

		// Au bureau, le nom ne couvre pas le rang, comme au Prévisionnel. Au téléphone, le crayon de la dernière cellule le
		// couvre et ouvre la variété (getSeedlingRow()) ; le pavé du stock et le choix du fournisseur, liens sans adresse,
		// restent au-dessus (component.css, gestes d'un rang couvert)
		$h = '<table class="util-table-stack util-table-stack-equal util-table-stack-equal-head util-list-cards forecast-list">';

			// Les deux groupes, sur deux rangs, comme ceux du Prévisionnel (`plant\ForecastUi::getList()`)
			$h .= '<thead class="thead-sticky">';
				// Au téléphone, les noms des valeurs de chaque carte, une fois au-dessus de toutes (util-table-stack-equal-head)
				$withPlant = ($search->get('group') !== NULL);
				$h .= '<tr class="util-table-stack-head util-table-stack-card-only">';
					// Le mot du groupe cède la place à son icône, celle de la tête du groupe au bureau
					// L'icône au-dessus du mot dans chaque colonne, comme les intitulés sur deux lignes du panneau des séries ;
					// « Besoin » au lieu de « Nécessaires », qui ne tient pas à 360 px (décidé le 08/12)
					$h .= '<th>'.\plant\ForecastUi::getSeedIcon().'<br/>'.s("Besoin").'</th>';
					$h .= '<th>'.\plant\ForecastUi::getSeedIcon().'<br/>'.s("En&nbsp;stock").'</th>';
					$h .= '<th>'.\plant\ForecastUi::getSeedIcon().'<br/>'.s("À&nbsp;acheter").'</th>';
					$h .= '<th>'.\plant\ForecastUi::getCultivatedIcon().'<br/>'.s("À&nbsp;produire").'</th>';
					$h .= '<th>'.\plant\ForecastUi::getCultivatedIcon().'<br/>'.s("À&nbsp;acheter").'</th>';
				$h .= '</tr>';
				// Les groupes portent leur icône comme ceux du Prévisionnel (forecast.svg) : la graine pour les semences, la
				// plante pour les plants
				$h .= '<tr class="util-table-groups">';
					$h .= '<th colspan="'.($withPlant ? 3 : 2).'"></th>';
					$h .= \plant\ForecastUi::getGroupHead(3, '', \plant\ForecastUi::getSeedIcon('forecast-icon-head'), s("Semences"), '');
					$h .= \plant\ForecastUi::getGroupHead(2, '', \plant\ForecastUi::getCultivatedIcon('forecast-icon-head'), s("Plants"), '');
					$h .= '<th></th>';
				$h .= '</tr>';
				// Un intitulé tient sur une ligne : ses mots se lient d'une espace insécable
				$h .= '<tr>';
					if($withPlant) {
						$h .= '<th></th>';
					}
					$h .= '<th>'.s("Variété").'</th>';
					$h .= '<th class="util-table-stack-table-only">'.s("Séries").'</th>';
					$h .= '<th class="text-end util-table-group-rule">'.s("Nécessaires").'</th>';
					$h .= '<th class="text-center">'.s("En&nbsp;stock").'</th>';
					$h .= '<th class="text-end">'.s("À&nbsp;acheter").'</th>';
					$h .= '<th class="text-end util-table-group-rule">'.s("À&nbsp;produire").'</th>';
					$h .= '<th class="text-end">'.s("À&nbsp;acheter").'</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= match($search->get('group')) {
				NULL => $this->getSeedlingByPlant($eStructure, $season, $items, $cSupplier, $search),
				'week' => $this->getSeedlingByWeek($eStructure, $season, $items, $cSupplier, $search),
				'supplier' => $this->getSeedlingBySupplier($eStructure, $season, $groups, $cSupplier, $search),
			};

		$h .= '</table>';

		if($this->seedlingTargeted) {
			$h .= $this->getTargetedNote();
		}

		if($eStructure->canManage()) {
			$h .= new SeedlingKeypadUi()->getSheet($eStructure);
		}

		return $h;

	}

	protected function getSeedlingByPlant(\structure\Structure $eStructure, int $season, array $items, \Collection $cSupplier, \Search $search): string {

		$h = '';

		foreach($items as ['plant' => $ePlant, 'seeds' => $seeds]) {

			$h .= $this->getSeedlingGroup($search, $this->getPlanPlant($ePlant));

			$h .= '<tbody class="tbody-group-sub">';
				foreach($seeds as $line) {
					$h .= $this->getSeedlingRow($eStructure, $season, $search, $cSupplier, $ePlant, $line);
				}
			$h .= '</tbody>';

		}

		return $h;

	}

	/**
	 * Par semaine, la semaine du premier semis ou de la plantation titre son groupe, avec le planning de cette semaine,
	 * et chaque ligne nomme son espèce.
	 */
	protected function getSeedlingByWeek(\structure\Structure $eStructure, int $season, array $items, \Collection $cSupplier, \Search $search): string {

		$h = '';

		foreach($items as $week => $itemsWeek) {

			if($week === '') {
				$h .= $this->getSeedlingGroup($search, s("Semaine non renseignée"));
			} else {
				$h .= $this->getSeedlingGroup(
					$search,
					s("Semaine {week}, {year}", ['week' => (int)substr($week, 6), 'year' => substr($week, 0, 4)]),
					'<a href="'.\planning\TaskWeekUi::url($eStructure, $week).'" class="btn btn-sm btn-only-icon btn-outline-primary">'.\Asset::icon('calendar3').'</a>'
				);
			}

			$h .= '<tbody class="tbody-group-sub">';
				foreach($itemsWeek as ['plant' => $ePlant, 'seeds' => $seeds]) {
					foreach($seeds as $line) {
						$h .= $this->getSeedlingRow($eStructure, $season, $search, $cSupplier, $ePlant, $line, withPlant: TRUE, week: $week);
					}
				}
			$h .= '</tbody>';

		}

		return $h;

	}

	/**
	 * Par fournisseur, un groupe par commande à passer, avec son PDF : ce qui attend son fournisseur d'abord, puis chaque
	 * fournisseur, puis ce qui n'a rien à acheter, qui garde sa ligne pour son stock.
	 */
	protected function getSeedlingBySupplier(\structure\Structure $eStructure, int $season, array $groups, \Collection $cSupplier, \Search $search): string {

		$h = '';

		if($groups['missing'] !== []) {
			$h .= $this->getSeedlingGroup($search, '<span class="color-todo">'.s("Fournisseur à choisir").'</span> '.\main\DesignUi::getCounter(count($groups['missing'])));
			$h .= $this->getSeedlingEntries($eStructure, $season, $search, $cSupplier, $groups['missing']);
		}

		foreach($groups['suppliers'] as ['supplier' => $eSupplier, 'entries' => $entries]) {
			$h .= $this->getSeedlingGroup(
				$search,
				encode($eSupplier['name']).' '.\main\DesignUi::getCounter(count($entries)),
				HeaderUi::getSeedlingPdf($eStructure, $season, $search, ['supplier' => $eSupplier['id'], 'group' => NULL], 'btn btn-sm btn-outline-secondary')
			);
			$h .= $this->getSeedlingEntries($eStructure, $season, $search, $cSupplier, $entries);
		}

		if($groups['nothing'] !== []) {
			$h .= $this->getSeedlingGroup($search, s("Rien à acheter").' '.\main\DesignUi::getCounter(count($groups['nothing'])));
			$h .= $this->getSeedlingEntries($eStructure, $season, $search, $cSupplier, $groups['nothing']);
		}

		return $h;

	}

	protected function getSeedlingEntries(\structure\Structure $eStructure, int $season, \Search $search, \Collection $cSupplier, array $entries): string {

		$h = '<tbody class="tbody-group-sub">';
			foreach($entries as ['plant' => $ePlant, 'line' => $line]) {
				$h .= $this->getSeedlingRow($eStructure, $season, $search, $cSupplier, $ePlant, $line, withPlant: TRUE);
			}
		$h .= '</tbody>';

		return $h;

	}

	/**
	 * Le nom d'une variété mène à sa fiche de la bibliothèque, comme une variété d'une culture dans sa série
	 * (`sequence\CropUi::getVarieties()`, `SeriesLib`, `libraryOpened`) : quand la variété a sa référence et que la
	 * bibliothèque décrit son espèce à la structure. Les autres mènent à la liste des variétés de l'espèce.
	 */
	protected function getSeedlingVarietyUrl(\structure\Structure $eStructure, \plant\Plant $ePlant, \plant\Variety $eVariety): string {

		if(
			$eVariety['reference']->notEmpty() and
			$ePlant['reference']->notEmpty() and
			in_array($ePlant['reference']['id'], $this->plantLibrary, TRUE)
		) {
			return \plant\CommunityUi::urlVariety($eStructure, $eVariety['reference']['id'], []);
		}

		return '/plant/variety?id='.$eStructure['id'].'&plant='.$ePlant['id'];

	}

	// La tête d'un groupe, et son geste au bout de la ligne au téléphone
	protected function getSeedlingGroup(\Search $search, string $title, string $end = ''): string {

		// Variété, Séries, les cinq quantités et la roue, et la vignette de l'espèce hors du tri par espèce
		$columns = ($search->get('group') === NULL) ? 8 : 9;

		$h = '<tbody class="tbody-group-head">';
			$h .= '<tr class="tr-title'.($end === '' ? '' : ' util-table-stack-title-inline').'">';
				if($end === '') {
					$h .= '<td colspan="'.$columns.'">'.$title.'</td>';
				} else {
					$h .= '<td colspan="'.($columns - 1).'">'.$title.'</td>';
					$h .= '<td class="text-end">'.$end.'</td>';
				}
			$h .= '</tr>';
		$h .= '</tbody>';

		return $h;

	}

	/**
	 * Une variété : son nom et le nombre de ses séries, puis les semences nécessaires, en stock et à acheter, les plants
	 * à produire et les plants à acheter. Une case sans quantité porte un tiret. Les deux achats portent chacun leur
	 * fournisseur, `supplierSeed` et `supplierPlant` de la variété. `$week` est la semaine du groupe sous « Tri par
	 * semaine ».
	 */
	protected function getSeedlingRow(\structure\Structure $eStructure, int $season, \Search $search, \Collection $cSupplier, \plant\Plant $ePlant, array $line, bool $withPlant = FALSE, ?string $week = NULL): string {

		$eVariety = $line['variety'];

		// Le stock est une colonne de la variété : le référentiel partagé, que la structure ne possède pas, n'en porte
		// donc jamais. La question se pose avant la ligne suivante, qui substitue la structure connectée.
		$isOwnVariety = ($eVariety->notEmpty() and $eVariety['structure']->notEmpty());

		if($eVariety->notEmpty()) {
			$eVariety['structure'] = $eStructure;
		}

		// Les chiffres gardent la couleur du texte, décidé le 2026-12-14 : ce qui manque à leur calcul se lit sur la
		// pastille de la colonne Séries, et une quantité tirée de l'objectif de surface porte l'astérisque du PDF
		$targeted = $line['targeted'];

		if($targeted) {
			$this->seedlingTargeted = TRUE;
		}

		$series = $this->getSeedlingSeries($eStructure, $season, $search, $ePlant, $eVariety, $line['cultivations'], $week);

		$h = '<tr class="tr-sub'.($withPlant ? ' util-table-stack-lead' : '').'">';

			// Hors du tri par espèce, la vignette de l'espèce devant son nom, dans sa cellule, comme au Prévisionnel
			// (`plant\ForecastUi::getRowContent()`)
			if($withPlant) {
				$h .= '<td class="td-vertical-align-middle">'.\plant\PlantUi::getVignette($ePlant, '2rem').'</td>';
			}

			// Les séries ont leur colonne au bureau, demandée le 08/12. Au téléphone, la cellule de cette colonne
			// deviendrait une sixième valeur de la carte, sans intitulé dans la tête commune (util-table-stack-equal-head) :
			// la carte les garde donc sous le nom, et la colonne se masque
			$h .= '<td class="util-list-subject">';
				if($withPlant) {
					$h .= '<div class="util-annotation">'.encode($ePlant['name']).'</div>';
				}
				if($eVariety->notEmpty()) {
					$h .= '<a href="'.$this->getSeedlingVarietyUrl($eStructure, $ePlant, $eVariety).'" class="color-text"><b>'.encode($eVariety['name']).'</b></a>';
				} else {
					$h .= '<i>'.s("Variété non renseignée").'</i>';
				}
				$h .= '<div class="util-annotation forecast-second util-table-stack-card-only">'.$series.'</div>';
			$h .= '</td>';

			$h .= '<td class="util-table-stack-table-only"><div class="util-annotation forecast-second">'.$series.'</div></td>';

			$h .= '<td class="text-end util-table-group-rule" data-label="'.s("Semences nécessaires").'">';
				if($line['seeds'] > 0) {
					$h .= $this->getSeedlingQuantity($line['seeds'], $this->getSeedlingSeedsWeight($eVariety, $line['seeds']), 'color-muted', bold: FALSE);
				} else {
					// Atténué comme les besoins de la colonne
					$h .= \util\TextUi::none();
				}
			$h .= '</td>';

			$h .= '<td class="text-center" data-label="'.s("Semences en stock").'">';
				$h .= $this->getSeedlingStock($ePlant, $eVariety, $line, $isOwnVariety);
			$h .= '</td>';

			// Les semences à acheter sont l'achat que liste le PDF, besoin moins stock (`CultivationLib::getSeedlingPurchases()`).
			// Le choix du fournisseur reste sur « 0 », comme avant L82 : une ligne du tri par semaine retranche le stock
			// entier, et la variété peut rester à acheter sur une autre semaine.
			$h .= '<td class="text-end" data-label="'.s("Semences à acheter").'">';
				if($line['seeds'] > 0) {
					$toBuy = array_sum(array_column(array_filter($line['purchases'], fn(array $purchase) => $purchase['kind'] === 'seed'), 'quantity'));
					$h .= $this->getSeedlingPurchase($eStructure, $cSupplier, $eVariety, $isOwnVariety, 'supplierSeed', $toBuy, ($toBuy > 0) ? $this->getSeedlingSeedsWeight($eVariety, $toBuy) : NULL, $targeted);
				} else {
					$h .= '—';
				}
			$h .= '</td>';

			$h .= '<td class="text-end util-table-group-rule" data-label="'.s("Plants à produire").'">';
				if($line['youngPlantsProduced'] > 0) {
					$h .= $this->getSeedlingQuantity($line['youngPlantsProduced'], $this->getSeedlingPlantsWeight($eVariety, $line['youngPlantsProduced']), targeted: $targeted);
				} else {
					$h .= '—';
				}
			$h .= '</td>';

			$h .= '<td class="text-end" data-label="'.s("Plants à acheter").'">';
				if($line['youngPlantsBought'] > 0) {
					$h .= $this->getSeedlingPurchase($eStructure, $cSupplier, $eVariety, $isOwnVariety, 'supplierPlant', $line['youngPlantsBought'], $this->getSeedlingPlantsWeight($eVariety, $line['youngPlantsBought']), $targeted);
				} else {
					$h .= '—';
				}
			$h .= '</td>';

			// Au téléphone, la ligne entière ouvre la modification de la variété, comme une absence de l'équipe
			// (`hr\AbsenceUi::getOpen()`) : le crayon couvre le rang, et le « + » du stock, le menu des fournisseurs et
			// « N séries » restent au-dessus. La roue de la liste des variétés (`plant\VarietyUi`) reste au bureau. Une
			// variété du référentiel partagé n'a ni crayon ni roue.
			$canUpdate = ($isOwnVariety and $eStructure->canManage());
			$url = $canUpdate ? '/plant/variety:update?structure='.$eStructure['id'].'&id='.$eVariety['id'] : NULL;

			$h .= '<td class="td-min-content td-vertical-align-middle hide-md-up util-table-stack-action">'; // Sans jumeau : le CSS ne tire pas de la roue du bureau le lien qui couvre le rang
				if($canUpdate) {
					$h .= '<a href="'.$url.'" class="util-link-cover">'.\Asset::icon('pencil').'</a>';
				}
			$h .= '</td>';

			$h .= '<td class="td-min-content text-end td-vertical-align-middle hide-sm-down">';
				if($canUpdate) {
					$h .= '<a href="'.$url.'" class="btn btn-only-icon btn-color-primary">'.\Asset::icon('gear-fill').'</a>';
				}
			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	protected function getSeedlingSeedsWeight(\plant\Variety $eVariety, int $seeds): ?string {

		return $eVariety->notEmpty() ? \plant\VarietyUi::getSeedsWeight1000($eVariety, $seeds) : NULL;

	}

	protected function getSeedlingPlantsWeight(\plant\Variety $eVariety, int $plants): ?string {

		return ($eVariety->notEmpty() and $eVariety['numberPlantKilogram'] !== NULL) ? \plant\VarietyUi::getPlantsWeight($eVariety, $plants) : NULL;

	}

	// Une quantité, en gras pour ce qu'il reste à faire, acheter les semences et les plants ou produire les plants, et
	// son poids dessous quand la variété le connaît. `$gesture` reçoit le nombre et rend le geste qui le porte.
	// L'astérisque d'une quantité tirée de l'objectif suit le geste, hors du lien qui ouvre le menu.
	protected function getSeedlingQuantity(int $quantity, ?string $weight, string $color = '', bool $bold = TRUE, bool $targeted = FALSE, ?\Closure $gesture = NULL): string {

		$number = number_format($quantity, 0, NULL, ' ');
		$number = $bold ? '<b class="font-lg '.$color.'">'.$number.'</b>' : '<span class="'.$color.'">'.$number.'</span>';

		$h = '<div>';
			$h .= ($gesture === NULL) ? $number : $gesture($number);
			if($targeted) {
				$h .= '&nbsp;*';
			}
			if($weight !== NULL) {
				$h .= '<div class="util-annotation">('.$weight.')</div>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Un achat, semences ou plants, et son fournisseur (`supplierSeed` ou `supplierPlant` de la variété), placés comme
	 * avant L82, le nombre qui ouvre le choix et le nom du fournisseur dessous en annotation. Le choix est le menu de L82
	 * plutôt que le champ rapide d'avant. Chaque fournisseur de la structure s'y enregistre sur la variété par son champ
	 * rapide, « Aucun fournisseur » le retire, et « Nouveau fournisseur » ouvre le champ rapide, où il se crée. Sans fournisseur déclaré
	 * dans la structure, le menu ne porte que « Nouveau fournisseur » : le nombre reste un lien à menu, qui garde son clic
	 * dans la ligne que le téléphone couvre (component.css, gestes d'un rang couvert). Sans le droit d'écrire, le nombre et le nom seuls. Une variété
	 * du référentiel partagé, que la structure ne possède pas, ne porte pas de fournisseur, comme elle ne porte pas de
	 * stock.
	 */
	protected function getSeedlingPurchase(\structure\Structure $eStructure, \Collection $cSupplier, \plant\Variety $eVariety, bool $isOwnVariety, string $property, int $quantity, ?string $weight, bool $targeted): string {

		if($isOwnVariety === FALSE) {
			return $this->getSeedlingQuantity($quantity, $weight, targeted: $targeted);
		}

		$eSupplier = $eVariety[$property];

		if($eVariety->assertUpdate() === FALSE) {
			$gesture = NULL;
		} else {
			$gesture = fn(string $number) => '<a data-dropdown="bottom-end" class="util-quick">'.$number.'</a>'.$this->getSeedlingSupplierList($eStructure, $cSupplier, $eVariety, $property);
		}

		$h = $this->getSeedlingQuantity($quantity, $weight, targeted: $targeted, gesture: $gesture);

		if($eSupplier->notEmpty()) {
			$h .= '<div class="util-annotation">'.encode($eSupplier['name']).'</div>';
		}

		return $h;

	}

	protected function getSeedlingSupplierList(\structure\Structure $eStructure, \Collection $cSupplier, \plant\Variety $eVariety, string $property): string {

		$eSupplier = $eVariety[$property];

		$name = ($property === 'supplierSeed') ? 'supplier-seed' : 'supplier-plant';
		$post = fn(?int $supplier) => 'data-ajax="/@module/plant/Variety/doQuick" post-id="'.$eVariety['id'].'" post-structure="'.$eStructure['id'].'" post-property="'.$property.'" post-'.$name.'="'.($supplier ?? '').'"';

		$h = '<div class="dropdown-list">';
			foreach($cSupplier as $eSupplierChoice) {
				$h .= '<a '.$post($eSupplierChoice['id']).' class="dropdown-item'.($eSupplierChoice->is($eSupplier) ? ' selected' : '').'">'.encode($eSupplierChoice['name']).'</a>';
			}
			if($cSupplier->notEmpty()) {
				$h .= '<div class="dropdown-divider"></div>';
			}
			if($eSupplier->notEmpty()) {
				$h .= '<a '.$post(NULL).' class="dropdown-item">'.s("Aucun fournisseur").'</a>';
			}
			// Le champ rapide s'ouvre une fois le menu refermé : ouvert depuis le menu, il se refermerait avec lui. Le menu
			// ouvert quitte sa cellule, d'où l'ancre retrouvée par sa variété et sa propriété
			$anchor = $eVariety['id'].'-'.$property;
			$h .= '<a class="dropdown-item" onclick="const anchor = document.qs(\'[data-seedling-supplier-new=&quot;'.$anchor.'&quot;]\'); setTimeout(() => anchor.click(), 0)">'.s("Nouveau fournisseur").'</a>';
		$h .= '</div>';
		$h .= '<span data-seedling-supplier-new="'.$anchor.'" '.$eVariety->getQuickAttributes($property).'></span>';

		return $h;

	}

	/**
	 * Le stock de semences, qui ouvre le pavé à qui peut l'écrire : sa valeur, ou un « + » quand la variété en attend.
	 */
	protected function getSeedlingStock(\plant\Plant $ePlant, \plant\Variety $eVariety, array $line, bool $isOwnVariety): string {

		if($eVariety->empty()) {
			return \util\TextUi::none();
		}

		$stock = $eVariety['stock'];
		$canWrite = ($isOwnVariety and $eVariety->assertUpdate());

		if($stock === NULL) {

			if($canWrite and $line['seeds'] > 0) {
				return SeedlingKeypadUi::getOpener($eVariety, $ePlant['name'], \Asset::icon('plus-lg'), 'btn btn-dashed btn-xs');
			}

			return \util\TextUi::none();

		}

		$value = number_format($stock, 0, NULL, ' ');

		if($canWrite) {
			$value = SeedlingKeypadUi::getOpener($eVariety, $ePlant['name'], $value, 'util-quick');
		}

		if($eVariety['weightSeed1000'] !== NULL) {
			$value .= '<div class="util-annotation">('.\plant\VarietyUi::getSeedsWeight1000($eVariety, $stock).')</div>';
		}

		return $value;

	}

	/**
	 * Sous la variété, le nombre de ses séries en lien de texte, comme sous l'espèce du Prévisionnel
	 * (`plant\ForecastUi::getSubject()`) : il ouvre le panneau des séries (`getSeedlingSeriesPanel()`), qui reprend
	 * les filtres de la page pour lister les mêmes séries que la ligne, et la semaine de son groupe sous « Tri par
	 * semaine » (`$week`, vide pour les séries que nulle intervention ne date, `undated` dans l'adresse).
	 */
	protected function getSeedlingSeries(\structure\Structure $eStructure, int $season, \Search $search, \plant\Plant $ePlant, \plant\Variety $eVariety, array $cultivations, ?string $week): string {

		$changes = ['group' => NULL, 'plant' => NULL, 'variety' => NULL];

		if($week !== NULL) {
			$changes['week'] = ($week === '') ? NULL : $week;
		}

		$arguments = HeaderUi::getSeedlingArguments($search, $changes);

		$url = '/series/series:seedlingSeries?id='.$eStructure['id'].'&season='.$season.'&plant='.$ePlant['id'].($eVariety->empty() ? '' : '&variety='.$eVariety['id']).($arguments === '' ? '' : '&'.$arguments).(($week === '') ? '&undated=1' : '');

		// Le nombre de séries, puis ce qui manque à leur calcul en pastille qui ouvre le même panneau, comme le badge
		// « sans rendement » du Prévisionnel
		$alerts = [];

		foreach($cultivations as $cultivation) {

			if($cultivation['error'] !== NULL) {
				$alerts[$cultivation['error']] = '<a href="'.$url.'" class="btn btn-badge btn-sm badge badge-danger">'.self::getSeedlingError($cultivation['error']).'</a>';
			} else if($cultivation['targeted']) {
				$alerts['targeted'] = '<a href="'.$url.'" class="btn btn-badge btn-sm badge badge-danger">'.s("Assolement à définir").'</a>';
			}

		}

		$bits = ['<a href="'.$url.'" class="forecast-series-link">'.p("{value} série", "{value} séries", count($cultivations)).'</a>'];
		array_push($bits, ...array_values($alerts));

		// Les liens de la seconde ligne de la cellule d'une espèce au Prévisionnel (`plant\ForecastUi::getSubject()`)
		return implode(' ', $bits);

	}

	/**
	 * Le geste qui saisit ce qui manque au calcul d'une série, repris de l'écran qui le porte déjà : « Assoler » de la
	 * liste des interventions (`TaskUi`, cellule de la surface) pour une série sans emplacement, dont le panneau recharge
	 * la page à sa fermeture comme celui d'une intervention (`close=reloadIgnoreCascade`), « Configurer maintenant » de
	 * la fiche (`getSheet()`) pour une culture sans implantation ni densité, « Modifier la série » de la fiche
	 * (`SeriesUi`) pour une série sans surface ni longueur.
	 */
	protected function getSeedlingFix(Series $eSeries, Cultivation $eCultivation, string $missing): string {

		if($missing === 'targeted') {

			// Une série clôturée refuse son assolement (`place.p.php`)
			if($eSeries->canWrite() === FALSE or $eSeries->acceptUpdate() === FALSE) {
				return '';
			}

			return '<div><a href="/series/place:update?structure='.$eSeries['structure']['id'].'&series='.$eSeries['id'].($eSeries['mode'] === Series::GREENHOUSE ? '&mode='.Series::GREENHOUSE : '').'&close=reloadIgnoreCascade" class="btn btn-outline-primary">'.s("Assoler").'</a></div>';

		}

		if($eSeries->assertPlan() === FALSE) {
			return '';
		}

		return match($missing) {
			'seedling', 'density' => '<div><a href="'.SeriesUi::urlUpdate($eSeries, eCultivation: $eCultivation).'" class="btn btn-outline-primary">'.s("Configurer maintenant").'</a></div>',
			'area', 'length' => '<div><a href="'.SeriesUi::urlUpdate($eSeries).'" class="btn btn-outline-primary">'.s("Modifier la série").'</a></div>',
		};

	}

	protected static function getSeedlingError(string $error): string {

		return match($error) {
			'seedling' => s("Implantation à définir"),
			'area' => s("Surface à définir"),
			'length' => s("Longueur de planche à définir"),
			'density' => s("Densité à définir"),
		};

	}

	/**
	 * Le panneau des séries d'une variété, comme celui des séries d'une espèce du Prévisionnel
	 * (`plant\ForecastUi::getSeries()`) : une ligne par série, avec ce qu'elle demande par type, dans les colonnes de la
	 * liste. `$line` est la ligne de la variété (`CultivationLib::getSeedlingSeriesByVariety()`).
	 */
	public function getSeedlingSeriesPanel(\plant\Plant $ePlant, \plant\Variety $eVariety, array $line, \Collection $cActionMain): \Panel {

		$cultivations = $line['cultivations'];

		// Le stock et l'achat de semences sont ceux de la variété : une série n'a que ses besoins
		$types = [
			'seeds' => [s("Semences nécessaires"), s("Semences<br/>nécessaires")],
			'youngPlantsProduced' => [s("Plants à produire"), s("Plants<br/>à&nbsp;produire")],
			'youngPlantsBought' => [s("Plants à acheter"), s("Plants<br/>à&nbsp;acheter")],
		];

		$h = '<table class="util-table-stack util-list-cards">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Série").'</th>';
					foreach($types as [, $head]) {
						$h .= '<th class="text-end">'.$head.'</th>';
					}
					$h .= '<th>'.s("Assolement").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cultivations as $cultivation) {

					$eSeries = $cultivation['series'];
					$color = ($cultivation['error'] !== NULL) ? 'color-danger' : ($cultivation['targeted'] ? 'color-todo' : '');

					$h .= '<tr>';
						$h .= '<td class="util-list-subject">';
							$h .= SeriesUi::link($eSeries).$this->getClosed($eSeries).' '.\sequence\CropUi::start($cultivation['cultivation'], $cActionMain).self::getPerennialSeason($eSeries);
							if($cultivation['error'] !== NULL) {
								$h .= '<div class="util-annotation color-danger">'.\Asset::icon('exclamation-circle').' '.self::getSeedlingError($cultivation['error']).'</div>';
								$h .= $this->getSeedlingFix($eSeries, $cultivation['cultivation'], $cultivation['error']);
							}
						$h .= '</td>';
						foreach($types as $key => [$label]) {
							$quantity = (int)$cultivation[$key];
							$h .= '<td class="text-end" data-label="'.$label.'">'.(($quantity > 0) ? '<span class="'.$color.'">'.number_format($quantity, 0, NULL, ' ').'</span>' : '—').'</td>';
						}
						// La colonne de l'assolement de la liste des interventions (`TaskUi`, cellule `task-field-area`, Task.u.php:2896) : la
						// surface de la série, ou « Assoler » quand elle n'en a pas
						$h .= '<td data-label="'.s("Assolement").'">';
							if($cultivation['targeted']) {
								$fix = $this->getSeedlingFix($eSeries, $cultivation['cultivation'], 'targeted');
								$h .= ($fix === '') ? '<span class="color-danger">'.s("Assolement à définir").'</span>' : $fix;
							} else if($eSeries['area'] !== NULL) {
								$h .= s("{value} m²", \util\TextUi::number($eSeries['area'], 0));
							} else {
								$h .= '—';
							}
						$h .= '</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return new \Panel(
			id: 'panel-seedling-series',
			title: \plant\PlantUi::getVignette($ePlant, '2rem').' '.($eVariety->empty() ? encode($ePlant['name']) : encode($ePlant['name']).' '.encode($eVariety['name'])),
			documentTitle: encode($ePlant['name']),
			subTitle: p("{value} série", "{value} séries", count($cultivations)),
			body: $h,
			width: \Panel::SHORT
		);

	}

	// Un écran vide a deux causes opposées : aucune série n'existe, ou la recherche
	// n'en retient aucune. Dire la première quand c'est la seconde envoie créer des
	// séries qui sont déjà là.
	protected static function getSeedlingEmpty(\structure\Structure $eStructure, int $season, \Search $search): string {

		$isSearched = (
			$search->get('seedling') !== NULL or
			$search->get('supplier')->notEmpty() or
			$search->get('noSupplier') or
			$search->get('week') !== NULL or
			$search->get('plant') !== NULL or
			$search->get('variety') !== NULL
		);

		if($isSearched) {
			return \main\DesignUi::getBlockEmpty(s("Aucune semence ni aucun plant ne correspond à cette recherche"));
		}

		return self::getSeedlingWaiting($eStructure, $season);

	}

	/**
	 * L'affiche de « Semences et plants » tant que la saison n'a pas de série, sur l'approvisionnement comme sur la
	 * pépinière, qui n'ont rien à montrer l'un et l'autre.
	 */
	public static function getSeedlingWaiting(\structure\Structure $eStructure, int $season): string {

		$content = '<p>'.s("Cette page rassemble les semences et plants à acheter pour la saison, avec les quantités et les fournisseurs.").'</p>';
		$content .= '<p>'.s("Si vous avez une pépinière, Ouvretaferme vous dit ce qui s'y trouve et vérifie si vous avez toujours suffisamment de plateaux et d'espace disponible pour semer.").'</p>';

		// Le bouton mène au geste qui remplit la page, créer des séries (Series::canWrite()). Qui ne peut pas en créer
		// lit la même affiche sans lui.
		if($eStructure->canManage()) {
			$buttons = '<a href="'.\structure\StructureUi::urlCultivationSeries($eStructure, season: $season).'" class="btn btn-xl btn-outline-primary">'.s("Voir le plan de culture").'</a>';
		} else {
			$buttons = '';
		}

		return \main\DesignUi::getStartPoster(
			title: s("Les semences et plants de votre ferme"),
			word: s("semences et plants"),
			content: $content,
			buttons: $buttons,
			friend: 'sachet-godet',
			friendAbove: TRUE
		);

	}

	public function getTargetedNote(): string {

		$h = '<p class="util-annotation">';
			$h .= s("* Valeur basée sur l'objectif de surface car l'assolement n'a pas encore été défini.");
		$h .= '</p>';

		return $h;

	}

	/**
	 * La cellule d'une série, la même sur les trois onglets du plan de culture : son nom, ou la ligne qui le remplace
	 * (`getPlanNames()`), sa semaine de départ, puis ses variétés et son assolement (`getPlanInfoLines()`), que seriesPlan.css
	 * montre ou masque selon `data-series-plan-settings` de #series-wrapper, et le cadenas d'une série clôturée. Séries y
	 * ajoute la loupe de la fiche (`$sheet`). Une série d'une saison voisine (`$other`, `getOthers()`) ne garde que son nom
	 * et sa saison, sans ligne dessous ni cadenas. Sans `$lines`, la cellule s'en tient au nom, sans variétés ni
	 * assolement à sa place ni dessous : celle de la reprise des séries annuelles, dont le nom ouvre la fiche dans un
	 * nouvel onglet (`$newTab`) pour garder la fenêtre et ses cases cochées. `$actions` vient après la loupe : les gestes
	 * Continuer et Arrêter de la reprise des pérennes (`getImportPerennialActions()`).
	 */
	protected function getPlanSeriesCell(Cultivation $eCultivation, Series $eSeries, string $sort, bool $sheet = FALSE, bool $other = FALSE, bool $lines = TRUE, bool $newTab = FALSE, string $actions = ''): string {

		$infos = $lines ? $this->getPlanInfos($eCultivation, $eSeries) : [];

		$h = '<div class="series-item-planning-details">';
			$h .= '<a href="'.SeriesUi::url($eSeries).'" class="series-item-planning-details-link"'.($newTab ? ' target="_blank"' : '').'>';
				$h .= '<span class="series-item-planning-details-title" data-series-plan-names>';
					if($sort !== \structure\Member::PLANT) {
						$h .= '<span class="series-item-planning-details-plant">'.\plant\PlantUi::getVignette($eCultivation['plant'], '1.5rem').'</span>';
					}
					$h .= $this->getPlanNames($eCultivation, $eSeries, $infos, $sort);
					if($other) {
						$h .= '<span class="series-item-planning-details-name">'.SeriesUi::name($eSeries).'</span>';
						$h .= '<span>'.$eCultivation['season'].'</span>';
					} else {
						$h .= $this->getSeriesForDisplay($eSeries, $eCultivation, tag: 'span');
					}
				$h .= '</span>';
				if($other === FALSE) {
					$h .= $this->getPlanInfoLines($eCultivation, $eSeries, $infos, $sort);
				}
			$h .= '</a>';

			if($other === FALSE) {
				$h .= $this->getClosedCell($eSeries);
			}

			if($sheet) {
				$h .= '<button type="button" class="btn btn-sm btn-only-icon btn-outline-primary series-plan-open" data-series-plan-sheet>'.\Asset::icon('search').'</button>';
			}

			$h .= $actions;

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le nom d'une espèce en tête de ses séries, le même sur les trois onglets du plan de culture, suivi de ce qu'un onglet
	 * y ajoute. `$span` donne les colonnes de la grille qu'il couvre, sur Récoltes qui lui laisse celle de la surface.
	 */
	protected function getPlanPlant(\plant\Plant $ePlant, string $after = '', int $span = 0): string {

		$h = '<div class="series-item-title-plant"'.($span > 0 ? ' style="grid-column: span '.$span.'"' : '').'>';
			$h .= \plant\PlantUi::getVignette($ePlant, '1.5rem');
			$h .= '<span class="series-item-title-plant-name">'.encode($ePlant['name']).'</span>';
			$h .= $after;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le titre de la colonne des séries, qui suit les lignes allumées : ses quatre libellés sont là, seriesPlan.css montre le
	 * bon. Les reprises de la saison précédente (`$import`) n'en ont qu'un, leur cellule ne portant que le nom.
	 */
	protected static function getPlanColumnTitle(bool $import = FALSE): string {

		$titles = $import ? ['series' => s("Série")] : [
			'series' => s("Série"),
			\structure\Member::VARIETY => s("Série et variétés"),
			\structure\Member::SOIL => s("Série et assolement"),
			\structure\Member::VARIETY.'-'.\structure\Member::SOIL => s("Série, variétés et assolement"),
		];

		$h = '';

		foreach($titles as $key => $title) {
			$h .= '<span data-series-plan-title="'.$key.'">'.$title.'</span>';
		}

		return $h;

	}

	/**
	 * Les lignes que la console d'affichage peut allumer sous le nom d'une série du plan de culture, la variété et
	 * l'emplacement, vides quand la série n'en dit rien.
	 */
	protected function getPlanInfos(Cultivation $eCultivation, Series $eSeries): array {

		$infos = [];

		foreach([\structure\Member::VARIETY, \structure\Member::SOIL] as $line) {
			$infos[$line] = $this->getFieldInfo($line, $eCultivation, $eSeries);
		}

		return $infos;

	}

	/**
	 * La ligne qui prend la place du nom caché, sur les trois onglets du plan de culture, derrière l'icône de la serre ou
	 * du mélange, qui reste une information de la série.
	 */
	protected static function getNameReplacement(Series $eSeries, string $info): string {
		return SeriesUi::getModeIcon($eSeries, ['style' => 'margin-right: 0.5rem']).$info;
	}

	/**
	 * Ce qui remplace le nom d'une série du plan de culture, que le titre pose avant lui, une ligne pour chacune de
	 * `$infos` (`getPlanInfos()`) : le nom caché (`Member::NO_NAME`), la première ligne allumée prend sa place
	 * (seriesPlan.css) derrière l'icône de la serre ou du mélange, qui reste une information de la série, et le nom la
	 * remplace quand elle n'a rien à dire, pour que la ligne ne soit jamais vide. « Variété non renseignée » ne prend la
	 * place du nom que dans le tri par espèce, où l'en-tête du groupe donne déjà l'espèce : dans les autres tris, l'espèce
	 * ne se lirait plus que par la vignette (`isNameKept()`). Le titre qui les reçoit porte `data-series-plan-names`, par
	 * lequel seriesPlan.css y retire le nom ordinaire sans chercher les remplaçants par `:has()`, qui ferait payer chaque
	 * mutation de la page.
	 */
	protected function getPlanNames(Cultivation $eCultivation, Series $eSeries, array $infos, string $sort): string {

		$h = '';

		foreach($infos as $line => $info) {
			if($sort === \structure\Member::PLANT) {
				$info = $info ?: $this->getVarietyMissing($line, $eCultivation, $eSeries, replacesName: TRUE);
			}
			$replacement = $info ? self::getNameReplacement($eSeries, $info) : SeriesUi::name($eSeries);
			$h .= '<span class="series-item-planning-details-name" data-series-plan-name="'.$line.'">'.$replacement.'</span>';
		}

		return $h;

	}

	/**
	 * Les lignes de `$infos` sous le nom, que la console d'affichage allume. Sans ligne cochée, la ligne se resserre sur
	 * le seul nom : l'espace insécable ne sert qu'à aligner des sous-lignes entre elles. Quand le nom caché reste faute de
	 * variété (`isNameKept()`), la ligne des variétés reste sous lui, que seriesPlan.css ne retire pas
	 * (`data-series-plan-name-kept`).
	 */
	protected function getPlanInfoLines(Cultivation $eCultivation, Series $eSeries, array $infos, string $sort): string {

		$h = '';

		foreach($infos as $line => $info) {

			$kept = ($info === '' and $line === \structure\Member::VARIETY and $this->isNameKept($eCultivation, $eSeries, $sort));

			$info = $info ?: $this->getVarietyMissing($line, $eCultivation, $eSeries, replacesName: FALSE);
			$h .= '<span class="series-item-planning-details-info" data-series-plan-setting="'.$line.'"'.($kept ? ' data-series-plan-name-kept' : '').'>'.($info ?: '&nbsp;').'</span>';

		}

		return $h;

	}

	protected function getFieldInfo(string $viewField, Cultivation $eCultivation, Series $eSeries): string {

		return match($viewField) {
			// L'écran du plan de culture ne montre que les noms des variétés, sans leurs parts (décidé le 2026-12-05)
			\structure\Member::VARIETY => new \sequence\SliceUi()->getLine($eCultivation, $eCultivation['cSlice'], withParts: FALSE),
			\structure\Member::SOIL => $this->displayPlaces($eSeries['use'], $eSeries['cccPlace']),
			\structure\Member::SERIES => ''
		};

	}

	/**
	 * Hors du tri par espèce, le nom d'une production sans variété qui répète son espèce garde sa place quand le nom est
	 * caché, et « Variété non renseignée » se lit dessous (décidé le 2026-12-06).
	 */
	protected function isNameKept(Cultivation $eCultivation, Series $eSeries, string $sort): bool {
		return ($sort !== \structure\Member::PLANT and $eSeries->isNamedAfter($eCultivation['plant']));
	}

	/**
	 * Ce que dit la ligne des variétés d'une production qui n'en a pas : la ligne blanche se lirait comme un oubli de
	 * l'écran. À la place du nom caché, le texte ne prend que celle d'un nom qui répète l'espèce de la ligne, en doublon
	 * avec l'en-tête du groupe (`getPlanNames()` ne le demande que dans le tri par espèce) ; un nom choisi par
	 * l'utilisateur, ou celui d'une série à plusieurs productions, garde sa place (décidé le 2026-12-05). L'italique
	 * seul : le texte prend la couleur de ce qu'il remplace, grise sous le nom, celle du nom à sa place.
	 */
	protected function getVarietyMissing(string $line, Cultivation $eCultivation, Series $eSeries, bool $replacesName): string {

		if(
			$line !== \structure\Member::VARIETY or
			($replacesName and $eSeries->isNamedAfter($eCultivation['plant']) === FALSE)
		) {
			return '';
		}

		return '<i>'.s("Variété non renseignée").'</i>';

	}

	/**
	 * Temps de travail : la surface, le récolté et le temps travaillé de chaque culture, puis ses tâches chronophages, sa
	 * colonne clé, toujours dessinée. Le tableau ne rend que les colonnes que sa console d'affichage allume
	 * (`Member::getSeriesTableColumns()`), et sa grille ne compte que celles-là (`--series-working-time-tracks`, series.css).
	 */
	public function displayByWorkingTime(\structure\Structure $eStructure, \Collection $ccCultivation): string {

		$season = $ccCultivation->empty() ? NULL : $ccCultivation->first()->first()['season'];
		$columns = \structure\Member::getSeriesTable(\structure\Member::WORKING_TIME, $eStructure->getSeriesColumns(), $eStructure->getView('viewSeriesTables'));

		$numbers = [
			\structure\Member::AREA => [s("Surface"), 'text-end', '--series-area'],
			\structure\Member::HARVESTED => [s("Récolté"), 'series-item-working-time-harvested text-end', '--series-harvested'],
			\structure\Member::WORKED => [s("Travaillé"), 'text-center', '--series-worked'],
		];
		$numbers = array_intersect_key($numbers, array_flip($columns));

		// Une grille sans colonne de chiffres garde un nom de ligne, qui ne compte pas de piste : la valeur reste valide
		$tracks = ($numbers === []) ? '[numbers]' : implode(' ', array_map(fn($number) => 'var('.$number[2].')', $numbers));

		$h = ($season === NULL) ? '' : HeaderUi::getSeriesTools($eStructure, $season, display: $this->getPlanDisplay());

		// La colonne des séries est celle de Séries : seriesPlan.css y lit les réglages (`getPlanSeriesCell()`)
		$h .= '<div id="series-wrapper" class="series-item-wrapper series-item-working-time-wrapper series-item-working-time-plan series-plan util-overflow-md stick-md" style="--series-working-time-tracks: '.$tracks.'" data-series-plan-settings="'.implode(' ', $columns).'" onrender="Series.replayPlanFilter()">';

			$h .= '<div class="series-item-header series-item-working-time">';

				$h .= '<div class="util-table-header series-item-planning-title">';
					$h .= self::getPlanColumnTitle();
				$h .= '</div>';
				foreach($numbers as [$label, $class]) {
					$h .= '<div class="util-table-header '.$class.'">'.$label.'</div>';
				}
				$h .= '<div class="util-table-header series-item-working-time-tasks">';
					$h .= s("Tâches chronophages, dans l'ordre du calendrier");
				$h .= '</div>';
			$h .= '</div>';

			$h .= '<div class="series-item-body">';

				foreach($ccCultivation as $cCultivation) {

					$ePlant = $cCultivation->first()['plant'];

					$cultivations = '';

					foreach($cCultivation as $eCultivation) {

						$cultivations .= '<div class="series-item series-item-working-time series-item-status-'.$eCultivation['series']['status'].'" id="series-item-'.$eCultivation['id'].'" data-plant="'.$ePlant['id'].'" '.$this->getSearchAttributes($ePlant, $eCultivation['series'], $eCultivation).'>';
							$cultivations .= $this->getPlanSeriesCell($eCultivation, $eCultivation['series'], \structure\Member::PLANT);
							foreach($numbers as $column => [, $class]) {

								$cultivations .= '<div class="'.$class.'">';
									$cultivations .= match($column) {
										\structure\Member::AREA => ($eCultivation['area'] !== NULL) ? s("{value} m²", $eCultivation['area']) : '-',
										\structure\Member::HARVESTED => ($eCultivation['harvestedByUnit'] !== NULL) ? $this->getHarvestedByUnits($eCultivation) : '-',
										\structure\Member::WORKED => $this->getWorkedTime($eCultivation),
									};
								$cultivations .= '</div>';

							}

							$cultivations .= '<div class="series-item-working-time-tasks">';
								$cultivations .= $this->getWorkedTasks($eCultivation);
							$cultivations .= '</div>';

						$cultivations .= '</div>';

					}

					$hPlant = '<div class="series-item series-item-working-time series-item-title series-plan-section" id="series-item-'.$eCultivation['id'].'" data-ref="plant-'.$ePlant['id'].'" data-plant="'.$ePlant['id'].'">';
						$hPlant .= $this->getPlanPlant($ePlant);
					$hPlant .= '</div>';

					$h .= $hPlant;
					$h .= $cultivations;

				}

			$h .= '</div>';

		$h .= '</div>';

		if($season !== NULL) {
			$h .= $this->getTableConsole($eStructure, $season, \structure\Member::WORKING_TIME, $columns);
		}

		return $h;

	}

	/**
	 * La console d'affichage de Récoltes ou de Temps de travail, dans la fiche vide que le jeton Affichage remplit,
	 * avec le script qui la porte.
	 */
	protected function getTableConsole(\structure\Structure $eStructure, int $season, string $display, array $columns): string {

		// seriesPlan.js inscrit la barre des années auprès de brush.js, même sur Temps de travail, qui n'en a pas
		\Asset::js('main', 'brush.js');
		\Asset::js('series', 'seriesPlan.js');
		\Asset::css('series', 'seriesPlan.css');

		return new PlaceSheetUi()->getEmpty($eStructure).$this->getPlanConsole($eStructure, $season, $display, $columns, \structure\Member::PLANT);

	}

	/**
	 * Le temps passé sur une culture, avec sa part du temps passé sur le sol de sa série (`CultivationLib::fillWorkingTime()`),
	 * que Temps de travail et Séries rendent de même.
	 */
	protected function getWorkedTime(Cultivation $eCultivation): string {
		return '<b>'.TaskUi::convertTime($eCultivation['totalTimeSoil'] + $eCultivation['totalTimePlant']).'</b>';
	}

	/**
	 * Les tâches chronophages d'une culture dans l'ordre du calendrier, une pastille par action avec son temps et sa
	 * cadence, que Temps de travail et Séries rendent de même.
	 */
	protected function getWorkedTasks(Cultivation $eCultivation): string {

		$cTask = $eCultivation['cTaskWorked']->sort(fn($a, $b) => ($a['firstWeek'] ?? '9999') <=> ($b['firstWeek'] ?? '9999'), natural: TRUE);

		$h = '';

		foreach($cTask as $eTask) {

			if($eTask['totalTime'] > 0) {
				$h .= new SeriesUi()->getWorkingTimeBox($eCultivation['series'], $eCultivation, $eTask['action'], $eTask['totalTime'], $eCultivation['cTaskHarvested']);
			}

		}

		return $h;

	}

	/**
	 * Les barres de la récolte d'une culture par semaine, faite et attendue, sur l'axe du plan, que Récoltes et Séries
	 * rendent de même. seriesPlan.js les met à l'échelle de la plus haute semaine des séries de l'espèce.
	 */
	protected function getHarvestGraph(array $harvest, array $bounds): string {
		// Le maximum est posé sur le graphique et non sur les semaines, que la fenêtre coupe quand la récolte commence avant elle
		return '<div class="series-plan-graph"><div class="util-bars-max util-bars-max-plain"></div><div class="series-plan-track">'.$this->getHarvestWeeks($harvest, $bounds).'</div></div>';
	}

	/**
	 * Le cumul de la récolte d'une espèce sur la saison, que seriesPlan.js trace sur les séries que l'écran montre. Seul
	 * Récoltes le rend (décidé le 2026-12-04).
	 */
	protected function getHarvestCurve(): string {
		return '<div class="series-plan-track" data-series-plan-curve data-series-plan-now="'.strtotime(week_date_starts(\Clock::week())).'"></div>';
	}

	/**
	 * Les quatre cellules d'une culture dans une unité sous « Récolte » et « Rendement par m² », que Récoltes et Séries
	 * rendent de même, dans l'ordre de `Member::SERIES_COLUMNS` : la récolte obtenue et son objectif, le rendement obtenu,
	 * en gras avec son écart à l'objectif de récolte, et l'objectif de rendement. Une cellule sans valeur porte un tiret.
	 * Chacune rend aussi ce qu'elle ajoute au total de l'espèce, par unité : un rendement ne s'additionne pas. L'objectif
	 * et le rendement ne valent que dans l'unité principale de la culture.
	 */
	protected function getHarvestingCells(Cultivation $eCultivation, string $unit, ?float $harvested, bool &$hasTargeted): array {

		$main = ($eCultivation['mainUnit'] === $unit);

		if($harvested !== NULL) {
			$cellHarvested = ['<a href="/series/cultivation:harvest?structure='.$eCultivation['structure']['id'].'&id='.$eCultivation['id'].'" style="color: inherit">'.\product\UnitUi::getValue($harvested, $unit, TRUE).'</a>', [$unit => $harvested]];
		} else {
			$cellHarvested = ['-', []];
		}

		if($main and $eCultivation['harvestExpected'] !== NULL) {
			$cellExpected = [$eCultivation->format('harvestExpected', ['short' => TRUE]), [$unit => $eCultivation['harvestExpected']]];
		} else if($main and $eCultivation['harvestExpectedTarget'] !== NULL) {
			$cellExpected = ['<span class="color-todo">'.$eCultivation->format('harvestExpectedTarget', ['short' => TRUE]).' *</span>', [$unit => $eCultivation['harvestExpectedTarget']]];
			$hasTargeted = TRUE;
		} else {
			$cellExpected = ['-', []];
		}

		// `yieldByUnit` reprend les unités de `harvestedByUnit` (module/Cultivation.e.php:25) : une unité absente est une
		// unité dans laquelle rien n'a été récolté
		if($main and $eCultivation['series']['area'] > 0 and isset($eCultivation['yieldByUnit'][$unit])) {

			$yield = round($eCultivation['yieldByUnit'][$unit] / $eCultivation['series']['area'], 1);
			$cellYield = '<b>'.\product\UnitUi::getValue($yield, $unit, TRUE).'</b>';

			if($eCultivation['harvestExpected'] > 0) {

				$value = round(($eCultivation['yieldByUnit'][$unit] / $eCultivation['harvestExpected'] - 1) * 100);

				$cellYield .= '<div class="series-item-harvesting-evolution">';
				if($value < 0) {
					$cellYield .= '<span class="color-danger">'.$value.' %</span>';
				} else if($value > 0) {
					$cellYield .= '<span class="color-success">+'.$value.' %</span>';
				} else {
					$cellYield .= '=';
				}
				$cellYield .= '</div>';

			}

		} else {
			$cellYield = '-';
		}

		if($main and $eCultivation['yieldExpected'] !== NULL) {
			$cellYieldExpected = '<span class="color-muted">'.$eCultivation->format('yieldExpected', ['short' => TRUE]).'</span>';
		} else {
			$cellYieldExpected = '-';
		}

		return [
			\structure\Member::HARVESTED => $cellHarvested,
			\structure\Member::TOTAL => $cellExpected,
			\structure\Member::YIELD => [$cellYield, []],
			\structure\Member::YIELD_EXPECTED => [$cellYieldExpected, []],
		];

	}

	public function displayByHarvesting(\Collection $ccCultivation): string {

		$bounds = NULL;
		$eConfiguration = NULL;
		$season = NULL;

		$window = NULL;

		if($ccCultivation->notEmpty()) {
			$eCultivationFirst = $ccCultivation->first()->first();
			$eConfiguration = PlaceUi::getCalendar($eCultivationFirst['structure']);
			$season = $eCultivationFirst['season'];
			$bounds = new PlaceUi()->getBounds($eConfiguration, $season);
			$window = $this->getPlanHarvestWindow($eCultivationFirst['structure'], $ccCultivation, $eConfiguration, $season);
		}

		$eStructure = ($eConfiguration === NULL) ? new \structure\Structure() : $eCultivationFirst['structure'];

		$columns = $eStructure->empty() ?
			\structure\Member::getSeriesTable(\structure\Member::HARVESTING, \structure\Member::SERIES_COLUMNS_DEFAULT, NULL) :
			\structure\Member::getSeriesTable(\structure\Member::HARVESTING, $eStructure->getSeriesColumns(), $eStructure->getView('viewSeriesTables'));

		// Les colonnes de chiffres que la console d'affichage allume, et les groupes de l'en-tête qui les réunissent
		$numbers = array_values(array_intersect([\structure\Member::AREA, \structure\Member::HARVESTED, \structure\Member::TOTAL, \structure\Member::YIELD, \structure\Member::YIELD_EXPECTED], $columns));
		$hasArea = in_array(\structure\Member::AREA, $numbers);
		$groups = [
			[s("Récolte"), array_intersect_key([\structure\Member::HARVESTED => s("Obtenue"), \structure\Member::TOTAL => s("Objectif")], array_flip($numbers))],
			[s("Rendement par m²"), array_intersect_key([\structure\Member::YIELD => s("Obtenu"), \structure\Member::YIELD_EXPECTED => s("Objectif")], array_flip($numbers))],
		];
		$groups = array_filter($groups, fn($group) => $group[1] !== []);

		// Une grille sans colonne de chiffres garde un nom de ligne, qui ne compte pas de piste : la valeur reste valide
		$tracks = ($numbers === []) ? '[numbers]' : 'repeat('.count($numbers).', var(--series-yield))';

		// La structure des cultures n'est lue qu'en partie : la ligne de gestes se juge sur la structure ouverte
		$h = ($eConfiguration === NULL) ? '' : HeaderUi::getSeriesTools(\structure\Structure::getConnected(), $season, display: $this->getPlanDisplay());

		// La colonne des séries est celle de Séries : seriesPlan.css y lit les réglages (`getPlanSeriesCell()`)
		$h .= '<div id="series-wrapper" class="series-item-wrapper series-item-harvesting-wrapper util-overflow-md stick-md'.($window === NULL ? '' : ' series-plan').'" style="--series-harvesting-tracks: '.$tracks.'; --series-harvesting-count: '.count($numbers).'" data-series-plan-settings="'.implode(' ', $columns).'" '.($window === NULL ? '' : $this->getPlanAttributes($eStructure, $eConfiguration, $season, $window, \structure\Member::HARVESTING)).' onrender="'.($window === NULL ? '' : 'SeriesPlan.start(this); ').'Series.replayPlanFilter()">';

			$h .= '<div class="series-item-header series-item-harvesting">';

				$h .= '<div style="grid-row: span 2" class="util-table-header series-item-planning-title">';
					if($eStructure->notEmpty()) {
						$h .= self::getPlanColumnTitle();
					}
				$h .= '</div>';
				if($hasArea) {
					$h .= '<div style="grid-row: span 2" class="util-table-header text-end">';
						$h .= s("Surface");
					$h .= '</div>';
				}
				foreach($groups as [$title, $labels]) {
					// Seul au-dessus de sa colonne, l'intitulé du groupe s'aligne sur ses chiffres
					$h .= '<div style="grid-column: span '.count($labels).'" class="util-table-header series-item-header-highlight '.((count($labels) === 1) ? 'text-end' : 'text-center').'">';
						$h .= $title;
					$h .= '</div>';
				}
				$h .= '<div style="grid-row: span 2" class="util-table-header series-item-harvesting-weeks">';
					if($eConfiguration !== NULL) {
						$h .= $this->getListSeason($eConfiguration, $season);
					}
				$h .= '</div>';

				foreach($groups as [, $labels]) {
					foreach($labels as $label) {
						$h .= '<div class="util-table-header text-end">';
							$h .= $label;
						$h .= '</div>';
					}
				}

			$h .= '</div>';

			$hasTargeted = FALSE;

			$h .= '<div class="series-item-body">';

				if($eConfiguration !== NULL) {
					$h .= $this->getPlanGrid($eConfiguration, $season);
				}

				foreach($ccCultivation as $cCultivation) {

					$ePlant = $cCultivation->first()['plant'];
					$cCultivationTotal = new \Collection();

					$cultivations = '';

					$totalHarvest = [];
					$totalHarvestExpected = [];

					foreach($cCultivation as $eCultivation) {

						$unit = $eCultivation['mainUnit'];

						if($cCultivationTotal->offsetExists($unit) === FALSE) {

							$cCultivationTotal[$unit] = new Cultivation([
								'area' => NULL,
								'harvested' => NULL,
								'harvestExpected' => NULL,
								'mainUnit' => $unit
							]);

						}

						if($eCultivation['area'] !== NULL) {
							$cCultivationTotal[$unit]['area'] += $eCultivation['area'];
						}

						if($eCultivation['harvested'] !== NULL) {
							$cCultivationTotal[$unit]['harvested'] += $eCultivation['harvested'];
						}

						if($eCultivation['harvestExpected'] !== NULL) {
							$cCultivationTotal[$unit]['harvestExpected'] += $eCultivation['harvestExpected'];
						}

						if($eCultivation['harvestedByUnit'] === NULL) {
							$eCultivation['harvestedByUnit'][$eCultivation['mainUnit']] = NULL;
						}

						$harvest = $this->getHarvestByWeek($eCultivation);

						$position = 0;

						foreach($eCultivation['harvestedByUnit'] as $unit => $harvested) {

							$position++;

							// Comme sur Séries, une série de la saison ne porte pas d'étendue et reste à l'écran quand sa récolte sort de la
							// fenêtre de la barre des années (décidé le 2026-12-06)
							$cultivations .= '<div class="series-item series-item-harvesting series-item-status-'.$eCultivation['series']['status'].' '.($position > 1 ? 'series-item-group' : '').'" id="series-item-'.$eCultivation['id'].'" data-plant="'.$ePlant['id'].'" '.$this->getSearchAttributes($ePlant, $eCultivation['series'], $eCultivation).(($position === 1 and $bounds !== NULL) ? $this->getHarvestAttribute($harvest) : '').'>';
								// Une culture récoltée en plusieurs unités prend une ligne par unité, sous la cellule de sa série
								if($position === 1) {
									$cultivations .= $this->getPlanSeriesCell($eCultivation, $eCultivation['series'], \structure\Member::PLANT);
								} else {
									$cultivations .= '<div class="series-item-planning-details"></div>';
								}

								if($hasArea) {

									$cultivations .= '<div class="text-end">';

										if($position === 1) {
											if($eCultivation['area'] !== NULL) {
												$cultivations .= s("{value} m²", $eCultivation['area']);
											} else {
												$cultivations .= '-';
											}
										}

									$cultivations .= '</div>';

								}

								$cells = $this->getHarvestingCells($eCultivation, $unit, $harvested, $hasTargeted);

								foreach(array_intersect_key($cells, array_flip($numbers)) as $column => [$value, $sum]) {

									[$class, $name] = match($column) {
										\structure\Member::HARVESTED => ['series-item-harvesting-yield', 'harvested'],
										\structure\Member::TOTAL => ['series-item-harvesting-yield', 'expected'],
										\structure\Member::YIELD => ['series-item-harvesting-yield', NULL],
										\structure\Member::YIELD_EXPECTED => ['series-item-harvesting-yield-expected', NULL],
									};

									$cultivations .= '<div class="'.$class.' text-end"'.(($name === NULL) ? '' : $this->getPlanSum($name, [], $sum)).'>'.$value.'</div>';

								}

								foreach($cells[\structure\Member::HARVESTED][1] as $key => $value) {
									$totalHarvest[$key] = ($totalHarvest[$key] ?? 0) + $value;
								}

								foreach($cells[\structure\Member::TOTAL][1] as $key => $value) {
									$totalHarvestExpected[$key] = ($totalHarvestExpected[$key] ?? 0) + $value;
								}

								$cultivations .= '<div class="series-item-harvesting-weeks">';

									if($position === 1 and $bounds !== NULL) {
										$cultivations .= $this->getHarvestGraph($harvest, $bounds);
									}

								$cultivations .= '</div>';

							$cultivations .= '</div>';
						}

					}

					$cCultivationTotal->ksort();

					$hPlant = '<div class="series-item-harvesting series-item series-item-title'.($bounds === NULL ? '' : ' series-plan-section').'" id="series-item-'.$eCultivation['id'].'" data-ref="plant-'.$ePlant['id'].'" data-plant="'.$ePlant['id'].'">';
						$hPlant .= $this->getPlanPlant($ePlant, span: $hasArea ? 2 : 1);
						if($cCultivation->count() > 1) {
							if(in_array(\structure\Member::HARVESTED, $numbers)) {
								$hPlant .= '<div class="series-item-harvesting-yield text-end" data-series-plan-column="harvested" data-series-plan-total="unit">';
									foreach($totalHarvest as $unit => $value) {
										$hPlant .= '<div>'.\product\UnitUi::getValue($value, $unit, TRUE).'</div>';
									}
								$hPlant .= '</div>';
							}
							if(in_array(\structure\Member::TOTAL, $numbers)) {
								$hPlant .= '<div class="series-item-harvesting-yield text-end" data-series-plan-column="expected" data-series-plan-total="unit">';
									foreach($totalHarvestExpected as $unit => $value) {
										$hPlant .= '<div>'.\product\UnitUi::getValue($value, $unit, TRUE).'</div>';
									}
								$hPlant .= '</div>';
							}
						}
						if($bounds !== NULL) {
							$hPlant .= '<div class="series-item-harvesting-weeks series-plan-curve-cell">'.$this->getHarvestCurve().'</div>';
						}
					$hPlant .= '</div>';

					$h .= $hPlant;
					$h .= $cultivations;

				}

			$h .= '</div>';

		$h .= '</div>';

		if($hasTargeted) {
			$h .= $this->getTargetedNote();
		}

		if($window !== NULL) {
			$h .= $this->getPlanBar($eStructure, $season, \structure\Member::HARVESTING, $window);
		}

		if($eConfiguration !== NULL) {
			$h .= $this->getTableConsole(\structure\Structure::getConnected(), $season, \structure\Member::HARVESTING, $columns);
		}

		return $h;

	}

	// Ce sur quoi le filtre de la page cherche, groupe par groupe : le déroulant
	// propose les espèces, les variétés et le matériel séparément, la recherche
	// elle-même les concatène.
	protected function getSearchAttributes(\plant\Plant $ePlant, Series $eSeries, Cultivation $eCultivation): string {

		$varieties = [];

		foreach(($eCultivation['cSlice'] ?? []) as $eSlice) {
			$varieties[] = $eSlice['variety']['name'];
		}

		$groups = [
			'plant' => [$ePlant['name']],
			'series' => [$eSeries['name']],
			'variety' => $varieties,
			'tool' => ($eCultivation['toolNames'] ?? []),
			'idle' => $eCultivation['idle'] ? [s("Sans intervention à venir")] : []
		];

		$attributes = [];

		foreach($groups as $group => $values) {
			$attributes[] = 'data-search-'.$group.'="'.encode(implode('|', $values)).'"';
		}

		return implode(' ', $attributes);

	}

	public function getClosed(Series $eSeries): string {

		if($eSeries->isClosed() === FALSE) {
			return '';
		}

		return \Asset::icon('lock-fill', ['style' => 'margin-left: 0.25rem']);

	}

	// Sur le plan, le cadenas quitte le lien et gagne le bout de la cellule : une
	// série clôturée se repère alors sur toute la colonne.
	protected function getClosedCell(Series $eSeries): string {

		if($eSeries->isClosed() === FALSE) {
			return '';
		}

		if($eSeries['outcome'] !== NULL) {
			return '<span class="util-icon util-icon-sm util-icon-round util-icon-muted series-item-planning-closed">'.SeriesUi::getOutcomeIcon($eSeries['outcome']).'</span>';
		}

		return '<span class="util-icon util-icon-sm util-icon-round util-icon-muted series-item-planning-closed">'.\Asset::icon('lock-fill').'</span>';

	}

	protected function getSeriesForDisplay(Series $eSeries, Cultivation $eCultivation = new Cultivation(), string $tag = 'a', ?string $replacement = NULL): string {

		$h = '<'.$tag.' href="'.SeriesUi::url($eSeries).'" class="series-item-planning-details-name">'.($replacement ?? SeriesUi::name($eSeries)).'</'.$tag.'> ';

		if($eCultivation->notEmpty()) {
			$h .= \sequence\CropUi::start($eCultivation, \work\WorkSetting::getMainActions($eSeries['structure']));
		}

		$h .= self::getPerennialSeason($eSeries);

		return $h;

	}

	/**
	 * L'année d'une série pérenne, après la pastille de sa semaine de départ : sur le plan de culture et sur
	 * la ligne d'une culture des Récoltes (`\planning\HarvestWeekUi::getRow()`). Rien pour une annuelle.
	 */
	public static function getPerennialSeason(Series $eSeries): string {

		if($eSeries['cycle'] !== Series::PERENNIAL) {
			return '';
		}

		return '<span class="series-item-planning-details-cycle">'.s("Année {value}", $eSeries['perennialSeason']).'</span>';

	}

	public function harvest(Cultivation $eCultivation, \Collection $cTask): \Panel {

		$varieties = $cTask->reduce(fn(Task $eTask, int $n) => $n + $eTask['variety']->notEmpty(), 0);

		$h = '<table>';

			$h .= '<thead>';
				$h .= '<tr>';
					if($varieties) {
						$h .= '<th>'.s("Variété").'</th>';
					}
					$h .= '<th>'.s("Qualité").'</th>';
					$h .= '<th class="text-end">'.s("Récolte").'</th>';
						$h .= '<th class="text-end">'.s("Rendement").'</th>';
					$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';

				foreach($cTask as $eTask) {

					$area = NULL;

					if($eTask['variety']->notEmpty()) {
						foreach($eCultivation['cSlice'] as $eSlice) {
							if($eSlice['variety']->is($eTask['variety'])) {
								$area = $eSlice['area'];
							}
						}
					} else {
						$area = $eCultivation['series']['area'];
					}

					$h .= '<tr>';
						if($varieties) {
							$h .= '<td>'.($eTask['variety']->empty() ? '<i>'.s("Non spécifiée").'</u>' : encode($eTask['variety']['name'])).'</td>';
						}
						$h .= '<td>'.($eTask['harvestSize']->empty() ? '-' : encode($eTask['harvestSize']['name'])).'</td>';
						$h .= '<td class="text-end">'.\product\UnitUi::getValue(sprintf('%.1f', $eTask['totalHarvest']), $eTask['harvestUnit'], TRUE).'</td>';
						$h .= '<td class="text-end">';
							if($area > 0) {
								$h .= s("{value} / m²", \product\UnitUi::getValue(sprintf('%.2f', $eTask['totalHarvest'] / $area), $eTask['harvestUnit'], TRUE));
							} else {
								$h .= '-';
							}
							$h .= '</td>';
					$h .= '</tr>';

				}

			$h .= '<tbody>';

		$h .= '</table>';

		return new \Panel(
			id: 'panel-series-harvest',
			title: s("Récoltes"),
			subTitle: SeriesUi::getPanelHeader($eCultivation['series']),
			body: $h
		);

	}

	public static function urlDensity(Cultivation $eCultivation): string {
		return '/series/series:density?structure='.$eCultivation['structure']['id'].'&id='.$eCultivation['series']['id'].'&cultivation='.$eCultivation['id'];
	}

	/**
	 * Les plans d'une culture, un par format de planche, ouverts par sa densité sur la fiche de la série.
	 */
	public function density(Series $eSeries, Cultivation $eCultivation): \Panel {

		return new \Panel(
			id: 'panel-cultivation-density',
			title: match($eSeries['use']) {
				Series::BED => s("Densité par format de planche"),
				Series::BLOCK => s("Densité sur la surface"),
			},
			subTitle: SeriesUi::getPanelHeader($eSeries),
			body: new \sequence\DensityPlanUi()->getFigures($eCultivation['densityPlans']),
			width: \Panel::SHORT
		);

	}

	/**
	 * Sur le plan de culture ($plan), la frise prend la forme de celle de la création d'une série (seriesWrite.css) : un
	 * point par intervention, au milieu de sa semaine, relié par un pointillé à l'étape suivante, et la récolte en barre.
	 * Les cibles des gestes de series.js restent les mêmes éléments, avec les mêmes classes et les mêmes data-*. Sans
	 * `$writable`, la frise se lit sans geste ni fiche d'implantation sous ses pastilles, comme celle d'une série d'une
	 * autre saison rangée autour de celles de son espèce.
	 *
	 * La fiche d'une série (getSheetFrise()) y montre la même frise. Avec `$links`, chaque point mène à son intervention
	 * et la récolte faite à ses récoltes, là où mène le reste de la fiche. `$weekMonths`, rempli, remplace l'axe de la
	 * structure par ces semaines, comme dans getListSeason(). `$axis`, rempli, le remplace par ses deux bornes.
	 *
	 * Avec `$flows`, la frise est celle d'un itinéraire technique transposé en mémoire (`sequence\SequenceUi::getPlanFrise()`),
	 * sans série ni culture en base : `$writable` suffit à la rendre modifiable, un point glisse par le flux de son
	 * intervention (`eFlow`), une barre de récolte par le seul flux qui la couvre (`harvestFlows`), le ruban par
	 * l'itinéraire de la série, routes de sequence que series.js connaît déjà.
	 */
	public function getTimeline(\structure\Structure $eStructure, int $season, Series $eSeries, Cultivation $eCultivation, \Collection $cTask, bool $plan = FALSE, bool $writable = TRUE, bool $links = FALSE, array $weekMonths = [], bool $tasks = FALSE, bool $flows = FALSE, array $axis = []): string {

		$eCultivation->expects(['harvestWeeks', 'harvestWeeksExpected']);

		$uiPlace = new PlaceUi();

		$items = [];

		if($axis !== []) {
			[$startTs, $stopTs] = $axis;
		} else if($weekMonths === []) {
			[$startTs, $stopTs] = $uiPlace->getBounds(PlaceUi::getCalendar($eStructure), $season);
		} else {
			$startTs = strtotime(week_date_starts(array_key_first($weekMonths)));
			$stopTs = strtotime(week_date_ends(array_key_last($weekMonths)).' + 1 DAY');
		}

		[$minTs, $maxTs] = $this->getTimestampBounds($eSeries, $eCultivation, $cTask);

		// Une série clôturée ne se retouche pas : tout ce qu'elle prévoyait reste sur
		// le plan, interventions à faire comprises, mais rien ne s'y saisit plus (pas
		// de data-cultivation ni de data-task, donc pas de geste, et pas de bornes).
		// C'est le planning de la semaine qui sort ses interventions à faire.
		$editable = $flows ?
			$writable :
			($writable and $eSeries['status'] === Series::OPEN and $eSeries->canWrite());

		$showHarvest = function(bool $expected, int $first, int $last) use($uiPlace, $eCultivation, $startTs, $stopTs, $minTs, $maxTs, $editable, $plan, $links, $flows) {

			if($plan) {

				// Une barre d'itinéraire se glisse par son flux, quand un seul la couvre exactement : deux récoltes voisines
				// qui se fondent en une barre ne se déplacent pas ensemble. Ses bornes ne s'étirent que sur une période.
				$target = '';
				$bounds = FALSE;

				if($expected and $editable) {

					if($flows) {

						$harvestFlow = array_find($eCultivation['harvestFlows'], fn(array $harvestFlow) => ($harvestFlow['first'] === $first and $harvestFlow['last'] === $last));

						if($harvestFlow !== NULL) {
							$target = 'data-flow="'.$harvestFlow['flow'].'" ';
							$bounds = $harvestFlow['period'];
						}

					} else {
						$target = 'data-cultivation="'.$eCultivation['id'].'" ';
						$bounds = TRUE;
					}

				}

				$item = '<div class="series-item-timeline-event series-write-range series-write-range-bar series-plan-bar'.($expected ? ' series-item-timeline-event-period series-plan-todo' : ' series-item-timeline-event-harvest series-item-timeline-event-done').'" '.$target.'data-first="'.$first.'" data-last="'.$last.'" data-action="'.encode(s("Récolte")).'" style="'.$uiPlace->getPositionStyle($startTs, $stopTs, $first, $last + 7 * 86400).'">';
					$item .= $this->getPlanTip(($expected and $flows === FALSE) ? s("Récolte à faire") : s("Récolte"), $first, $last, ($expected === FALSE and $links) ? '/series/cultivation:harvest?structure='.$eCultivation['structure']['id'].'&id='.$eCultivation['id'] : NULL);
					if($bounds) {
						$item .= '<div class="series-item-timeline-bound series-item-timeline-bound-first"></div>';
						$item .= '<div class="series-item-timeline-bound series-item-timeline-bound-last"></div>';
					}
				$item .= '</div>';

				return [$first, $last, $item, TRUE];

			}

			if($expected) {
				$css = 'color: var(--harvest); border-color: var(--harvest);';
				$class = 'series-item-timeline-event-expected';
			} else {
				$css = 'background-color: var(--harvest);';
				$class = 'series-item-timeline-event-done';
			}

			// La barre couvre ses semaines du lundi au dimanche, calée sur la grille
			// hebdomadaire. Pas de largeur minimale ici : elle déplacerait le début
			// dessiné, et la campagne paraîtrait sauter au premier étirement. La
			// lisibilité du « R » est assurée par le min-width CSS.
			$css .= $uiPlace->getPositionStyle($startTs, $stopTs, $first, $last + 7 * 86400);

			$item = '<div class="util-timeline-event series-item-timeline-event '.$class.($expected ? ' series-item-timeline-event-period' : ' series-item-timeline-event-harvest').'" '.(($expected and $editable) ? 'data-cultivation="'.$eCultivation['id'].'" ' : '').'data-first="'.$first.'" data-last="'.$last.'" data-action="'.encode(s("Récolte")).'" style="'.$css.'">';
				if($expected and $editable) {
					$item .= '<div class="series-item-timeline-bound series-item-timeline-bound-first"></div>';
				}
				$item .= '<span>'.s("R").'</span>';
				if($expected and $editable) {
					$item .= '<div class="series-item-timeline-bound series-item-timeline-bound-last"></div>';
				}
			$item .= '</div>';

			return [$first, $last, $item];

		};

		// Récolte attendue
		if($eCultivation['harvestWeeksExpected'] !== NULL) {

			$first = NULL;
			$last = NULL;

			foreach($eCultivation['harvestWeeksExpected'] as $week) {

				$current = strtotime($week);

				if($first !== NULL) {

					$difference = ($current - $last) / 86400;

					if($difference > 45) {
						$items[] = $showHarvest(TRUE, $first, $last);
						$first = NULL;
					}

				}

				$first ??= $current;
				$last = $current;

			}

			if($first !== NULL and $last !== NULL) {
				$items[] = $showHarvest(TRUE, $first, $last);
			}

		}

		if($eCultivation['harvestWeeks'] !== NULL) {

			$first = NULL;
			$last = NULL;

			foreach($eCultivation['harvestWeeks'] as $week) {

				$current = strtotime($week);

				if($first !== NULL) {

					$difference = ($current - $last) / 86400;

					if($difference > 45) {
						$items[] = $showHarvest(FALSE, $first, $last);
						$first = NULL;
					}

				}

				$first ??= $current;
				$last = $current;


			}

			if($first !== NULL and $last !== NULL) {
				$items[] = $showHarvest(FALSE, $first, $last);
			}

		}

		// Ce qui est passé se lit sur le ruban : la portion jusqu'à la dernière
		// intervention faite ou la dernière semaine récoltée est teintée.
		$doneUntilTs = NULL;

		if(($eCultivation['harvestWeeks'] ?? []) !== []) {
			$doneUntilTs = strtotime(max($eCultivation['harvestWeeks']).' + 7 DAY');
		}

		// Le milieu de la semaine de chaque intervention, d'où part le pointillé du plan de culture
		$steps = [];

		// Interventions
		foreach($cTask as $eTask) {

			$eAction = $eTask['action'];

			$week = $eTask['doneWeek'] ?? $eTask['plannedWeek'];

			if($week === NULL) {
				continue;
			}

			$ts = strtotime($week);

			if($eTask['status'] === Task::DONE) {
				$color = 'background-color: '.$eAction['color'].';';
				$class = 'series-item-timeline-event-done';
				$doneUntilTs = max($doneUntilTs ?? $ts, $ts);
			} else {
				$color = 'color: '.$eAction['color'].'; border-color: '.$eAction['color'].';';
				$class = 'series-item-timeline-event-expected';
			}

			$movable = ($editable and $eTask['status'] === Task::TODO and $eTask['plannedWeek'] !== NULL and ($flows === FALSE or $eTask['eFlow']->notEmpty()));

			if($plan) {

				$middleTs = $this->getPlanMiddle($ts);

				$state = match($eTask['status']) {
					Task::DONE => ' series-item-timeline-event-done',
					Task::TODO => ' series-plan-todo'
				};

				// Le point n'ouvre aucun menu (décidé le 2026-12-04) : sur le plan de culture, le clic ne fait rien, la fiche de
				// la série s'ouvre par sa loupe et le point se glisse ; sur la frise d'une fiche (`$links`), il mène à son
				// intervention
				// Une étape d'itinéraire porte aussi sa semaine en instant, que lit le glissé « avec la suite » (series.js)
				if($movable === FALSE) {
					$target = '';
				} else if($flows) {
					$target = 'data-flow="'.$eTask['eFlow']['id'].'" data-first="'.$ts.'" data-last="'.$ts.'" ';
				} else {
					$target = 'data-task="'.$eTask['id'].'" ';
				}

				// Comme les points voisins, la bulle dit ce qui reste à faire, sauf sur un itinéraire, où tout l'est
				$tip = $this->getPlanTip($flows ? $eAction['name'] : $this->getPlanTaskName($eAction, $eTask['status']), $ts, $ts, $links ? \planning\TaskDetailUi::url($eTask) : NULL);

				$item = $this->getPlanStep($startTs, $stopTs, $week, $state.($movable ? ' series-item-timeline-event-movable' : ''), $target.'data-action="'.encode($eAction['name']).'" ', '--series-write-color: '.$eAction['color'].';', $tip);

				$items[] = [$ts, $ts, $item];
				$steps[] = $middleTs;

				continue;

			}

			// Semis et plantation ouvrent leur fiche au clic : l'espacement, la densité et les graines, qu'on relit sans quitter
			// la liste des séries
			$implantation = $writable ? $this->getImplantation($eCultivation, $eAction, $week) : '';

			$color .= $uiPlace->getPositionStyle($startTs, $stopTs, $ts, $ts, width: '1.2rem');

			$item = '<div class="util-timeline-event series-item-timeline-event '.$class.($movable ? ' series-item-timeline-event-movable' : '').($implantation === '' ? '' : ' series-item-timeline-event-detailed dropdown-toggle').'" '.($movable ? 'data-task="'.$eTask['id'].'" ' : '').($implantation === '' ? '' : 'data-dropdown="bottom-start" ').'data-week="'.$week.'" data-action="'.encode($eAction['name']).'" style="'.$color.'">';
				$item .= \work\ActionUi::getShort($eAction);
			$item .= '</div>';

			$item .= $implantation;

			$items[] = [$ts, $ts, $item];

		}

		if($eSeries['season'] !== $season) {
			$classMuted = 'bed-item-cultivation-muted';
		} else {
			$classMuted = '';
		}

		$full = ($minTs !== $maxTs);

		$h = '<div class="series-timeline-season series-item-timeline '.($full ? 'series-item-timeline-full' : '').' '.$classMuted.'">';

			if($full) {

				// Le ruban ne se saisit que si rien n'est encore fait : une intervention
				// faite ne bouge pas, le geste étirerait la série au lieu de la déplacer.
				$shiftable = ($editable and ($eSeries['tasksDone'] ?? 0) === 0);

				$done = ($doneUntilTs === NULL) ? 0 : min(100, max(0, ($doneUntilTs - $minTs) / ($maxTs - $minTs) * 100));

				// Chaque pastille occupe au moins 1.45rem à partir de sa semaine (min-width de
				// .util-timeline-event) : sans ce plancher, une récolte d'une semaine ou une
				// intervention en fin de série déborde du ruban. Une pérenne peut n'en porter aucune.
				if($items === []) {
					$minWidth = NULL;
				} else {
					$reachTs = max(array_column($items, 0));
					$minWidth = 'calc('.(($reachTs - $minTs) / ($stopTs - $startTs) * 100).'% + 1.45rem)';
				}

				// Le plan de culture ne teinte pas la partie passée du ruban, ses points faits la disent
				$style = (($done > 0 and $plan === FALSE) ? '--series-done: '.round($done, 2).'%;' : '').$uiPlace->getPositionStyle($startTs, $stopTs, $minTs, $maxTs, minWidth: $minWidth);

				// Le ruban du plan de culture ne se dessine pas, il reste la cible du glissé de la série
				$frame = $plan ? 'series-plan-frame' : 'util-timeline-event util-timeline-event-frame';

				$h .= '<div class="'.$frame.' series-item-timeline-event series-item-timeline-event-full'.($shiftable ? ' series-item-timeline-event-shiftable' : '').'" '.(($shiftable and $flows) ? 'data-sequence="'.$eSeries['sequence']['id'].'" ' : '').'data-first="'.$minTs.'" data-last="'.$maxTs.'" style="'.$style.'"></div>';

			}

			if($plan) {
				$h .= $this->getPlanLinks($startTs, $stopTs, $steps, $eCultivation);
			}

			if($tasks) {

				// Les semaines où un point tomberait sous le rond d'une étape ou sous la poignée d'un bout de récolte, qui
				// prend aussi un peu des semaines voisines : ses points se posent au bord bas du ruban
				$crowded = [];

				foreach($items as $entry) {

					[$first, $last] = $entry;

					$crowded[$first] = TRUE;
					$crowded[$last] = TRUE;

					if($entry[3] ?? FALSE) {
						$crowded[strtotime('-1 week', $first)] = TRUE;
						$crowded[strtotime('+1 week', $last)] = TRUE;
					}

				}

				$h .= $this->getPlanTasks($startTs, $stopTs, $eCultivation, $crowded);

			}

			foreach($items as [$first, $last, $item]) {
				$class = '';
				if($first === $minTs) {
					$class .= 'series-item-timeline-event-min ';
				}
				if($last === $maxTs) {
					$class .= 'series-item-timeline-event-max ';
				}
				if($class) {
					$h .= '<div class="'.$class.'">'.$item.'</div>';
				} else {
					$h .= $item;
				}
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les autres interventions d'une culture, en petits points sur sa frise, sur la ligne de ses étapes : les semaines que
	 * `CultivationLib::getOtherTasksWeeks()` a posées (`otherTasks`). Chaque semaine a sa boîte, de la largeur d'une
	 * semaine, où ses points se posent côte à côte à la couleur de leur action ; trop étroite pour tous, seriesPlan.css n'y
	 * laisse qu'un point neutre. Une intervention sur plusieurs semaines fait une suite de points, posée sur la barre d'une
	 * récolte. Les semaines de `$crowded` posent leurs points au bord bas du ruban, sous le rond d'une étape ou à côté de la
	 * poignée d'une récolte, qu'ils ne cachent pas (décidé le 2026-12-05). Rien ne s'y saisit ni ne s'y ouvre : la bulle
	 * les nomme.
	 */
	protected function getPlanTasks(int $startTs, int $stopTs, Cultivation $eCultivation, array $crowded): string {

		$h = '';

		foreach($eCultivation['otherTasks'] as $ts => $items) {

			$tooltip = encode($this->getPlanTasksTooltip(array_map(fn(array $item) => $this->getPlanTaskName($item['action'], $item['status']), $items), (int)date('W', $ts)));

			$h .= '<div class="series-plan-dots'.(isset($crowded[$ts]) ? ' series-plan-dots-aside' : '').'" data-series-plan-dots="'.count($items).'" style="'.new PlaceUi()->getPositionStyle($startTs, $stopTs, $ts, $ts + 7 * 86400).'">';

				foreach($items as ['action' => $eAction, 'status' => $status]) {
					$h .= '<span class="series-plan-dot util-tooltip'.($status === Task::TODO ? ' series-plan-todo' : '').'" data-tooltip="'.$tooltip.'" style="'.\util\ColorUi::getBadgeStyle($eAction['color']).'"></span>';
				}

				if(count($items) > 1) {
					$h .= '<span class="series-plan-dot series-plan-dot-many util-tooltip" data-tooltip="'.$tooltip.'"></span>';
				}

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * La bulle d'une étape ou d'une barre de récolte de la frise, qui la nomme avec sa semaine, ou ses semaines pour une
	 * récolte de plusieurs semaines. Elle se pose sur un enfant qui couvre la boîte, et non sur la boîte : `util-tooltip`
	 * la positionnerait en relatif, ce qui défait son placement sur l'axe, et le `::after` d'une barre la dessine. Le lien
	 * de la marque, sur la fiche d'une série, va dans cet enfant pour que son survol allume la bulle.
	 */
	protected function getPlanTip(string $name, int $firstTs, int $lastTs, ?string $url): string {

		$first = (int)date('W', $firstTs);
		$last = (int)date('W', $lastTs);

		$tooltip = ($first === $last) ?
			$this->getPlanTasksTooltip([$name], $first) :
			s("{value}, s{first} à s{last}", ['value' => $name, 'first' => $first, 'last' => $last]);

		$h = '<span class="series-plan-tip util-tooltip" data-tooltip="'.encode($tooltip).'">';
			if($url !== NULL) {
				$h .= '<a href="'.$url.'" class="series-plan-step-link"></a>';
			}
		$h .= '</span>';

		return $h;

	}

	/** La bulle des points d'une semaine : toutes leurs interventions, six au plus, et la semaine. */
	protected function getPlanTasksTooltip(array $names, int $week): string {

		$list = (count($names) > 1) ? s("{list} et {last}", ['list' => implode(', ', array_slice($names, 0, -1)), 'last' => end($names)]) : $names[0];

		return s("{list}, s{week}", ['list' => $list, 'week' => $week]);

	}

	/**
	 * Le nom d'une intervention dans la bulle : l'action, et « à faire » quand elle l'est. Une intervention faite garde le
	 * seul nom, son point plein le dit, et « faite » s'accorderait mal avec le nom que la structure donne à l'action.
	 */
	protected function getPlanTaskName(\work\Action $eAction, string $status): string {

		return match($status) {
			Task::DONE => $eAction['name'],
			Task::TODO => s("{value} à faire", $eAction['name'])
		};

	}

	/**
	 * Le point d'une semaine sur la frise du plan de culture, entre `$startTs` et `$stopTs` (`getAxisBounds()` pour un axe
	 * `$weekMonths`) : `$class` s'ajoute à `series-plan-step` (fait, à faire, glissable), `$attributes` et `$style`
	 * complètent la boîte, `$tip` est sa bulle (`getPlanTip()`), vide s'il n'en a pas. `$class` commence par une espace et
	 * `$attributes`, s'il n'est pas vide, finit par une. La boîte est la cible du glissé et du clic. La frise d'une série,
	 * celle d'un itinéraire et la saison d'un projet de la communauté (`\project\ProgressUi`) posent le même point.
	 */
	public function getPlanStep(int $startTs, int $stopTs, string $week, string $class, string $attributes, string $style, string $tip): string {

		$h = '<div class="series-item-timeline-event series-plan-step'.$class.'" '.$attributes.'data-week="'.$week.'" style="'.$style.' left: '.$this->getPlanPercent($startTs, $stopTs, $this->getPlanMiddle(strtotime($week))).'%">';
			$h .= $tip;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le point se pose au milieu de sa semaine, le jeudi à midi, 84 heures après le lundi. Le pointillé part du même
	 * instant.
	 */
	protected function getPlanMiddle(int $mondayTs): int {
		return $mondayTs + 84 * 3600;
	}

	/**
	 * Les libellés des numéros de semaine que le survol d'une ligne pose sous sa frise (`Series.renderMarks()`), pour une
	 * frise du plan de culture lue hors du plan : la fiche d'une série, un itinéraire, la saison d'un projet.
	 */
	public function getMarksLabels(): string {

		return '<script type="text/javascript">Series.labels = '.json_encode([
			'week' => s("s"),
			'weeksShort' => s("sem."),
		]).';</script>';

	}

	/**
	 * La position d'un instant sur la frise, en pourcentage. PlaceUi::getPositionStyle() rend un style complet d'une
	 * étendue ; le point et le pointillé n'ont besoin que d'un bord.
	 */
	protected function getPlanPercent(int $startTs, int $stopTs, int $ts): float {
		return round(($ts - $startTs) / ($stopTs - $startTs) * 100, 4);
	}

	/**
	 * Le pointillé du plan de culture, d'une intervention à l'étape qui la suit : l'intervention suivante, ou le début
	 * de la première récolte qui vient après elle. Il ne prend pas le pointeur, qui va au ruban de la série dessous.
	 */
	protected function getPlanLinks(int $startTs, int $stopTs, array $steps, Cultivation $eCultivation): string {

		$harvests = [];

		foreach([$eCultivation['harvestWeeksExpected'], $eCultivation['harvestWeeks']] as $weeks) {
			if($weeks !== NULL and $weeks !== []) {
				$harvests[] = strtotime(min($weeks));
			}
		}

		// Deux interventions de la même semaine font un seul point : le pointillé part de lui vers l'étape suivante
		$steps = array_values(array_unique($steps));
		sort($steps);

		$h = '';

		foreach($steps as $position => $ts) {

			$nexts = array_filter(array_merge(array_slice($steps, $position + 1, 1), $harvests), fn($next) => $next > $ts);

			if($nexts === []) {
				continue;
			}

			$left = $this->getPlanPercent($startTs, $stopTs, $ts);
			$width = $this->getPlanPercent($startTs, $stopTs, min($nexts)) - $left;

			$h .= '<i class="series-write-range series-write-range-dot series-plan-link" style="left: '.$left.'%; width: '.round($width, 4).'%"></i>';

		}

		return $h;

	}

	public function getTimestampBounds(Series $eSeries, Cultivation $eCultivation, \Collection $cTask): array {

		$minTs = NULL;
		$maxTs = NULL;

		if($eSeries['cycle'] === Series::PERENNIAL) {

			if($eSeries['perennialSeason'] > 1) {
				$minTs = mktime(0, 0, 0, 1, 0, $eSeries['season']);
			}

			if($eSeries['perennialLifetime'] === NULL or $eSeries['perennialSeason'] < $eSeries['perennialLifetime']) {

				$maxTs = mktime(0, 0, 0, 12, 31, $eSeries['season']);

			}

		}

		[$minHarvest, $maxHarvest] = $eCultivation->getHarvestBounds();

		$minHarvestTs = ($minHarvest !== NULL) ? strtotime($minHarvest) : NULL;
		$maxHarvestTs = ($maxHarvest !== NULL) ? strtotime($maxHarvest.' + 7 DAY') : NULL;

		$minTs = ($minTs === NULL) ? $minHarvestTs : min($minTs, $minHarvestTs);
		$maxTs = ($maxTs === NULL) ? $maxHarvestTs : max($maxTs, $maxHarvestTs);

		// Interventions
		foreach($cTask as $eTask) {

			$week = $eTask['doneWeek'] ?? $eTask['plannedWeek'];

			if($week === NULL) {
				continue;
			}

			$ts = strtotime($week);

			$minTs = ($minTs === NULL) ? $ts : min($minTs, $ts);
			$maxTs = ($maxTs === NULL) ? $ts : max($maxTs, $ts);

		}


		if(
			$eSeries['cycle'] === Series::PERENNIAL and
			$minTs === NULL
		) {
			$minTs = mktime(0, 0, 0, 1, 0, $eSeries['season']);
		}


		if(
			$eSeries['cycle'] === Series::PERENNIAL and
			$maxTs === NULL
		) {
			$maxTs = mktime(0, 0, 0, 12, 31, $eSeries['season']);
		}

		return [$minTs, $maxTs];

	}

	/**
	 * Le bandeau des années d'une culture pérenne. Une année sans série sous la plus haute de la chaîne est
	 * une année que la culture a passée sans série : 1re année supprimée, copie d'une année X qui commence sa
	 * culture sans les années d'avant, année du milieu supprimée. Chaque suite de ces années tient dans une
	 * seule case « … », pour ne pas se lire comme une année à venir, en pointillé (décidé le 2026-11-24).
	 * Il se pose en rangée « Année » de la fiche de la série (`SeriesUi::getRecord()`).
	 */
	public function getPerennialSeasons(Series $eSeries, \Collection $cSeriesPerennial): string {

		$seasonLast = $cSeriesPerennial->last()['perennialSeason'];

		// Des span : la valeur d'une rangée de fiche met ses div en ligne (`util-record-branches`, component.css)
		$h = '<span class="series-header-perennial-seasons">';

			for($i = 1; $i <= $seasonLast; $i++) {

				if($cSeriesPerennial->offsetExists($i)) {

					$eSeriesPerennial = $cSeriesPerennial[$i];

					$h .= '<a href="'.SeriesUi::url($eSeriesPerennial).'" class="series-header-perennial-seasons-one '.($eSeriesPerennial['perennialSeason'] === $eSeries['perennialSeason'] ? 'series-header-perennial-seasons-one-selected' : '').'">'.$eSeriesPerennial['perennialSeason'].'</a>';

				} else if($i === 1 or $cSeriesPerennial->offsetExists($i - 1)) {
					$h .= '<span class="series-header-perennial-seasons-one series-header-perennial-seasons-one-absent">…</span>';
				}

			}

			if($eSeries['perennialLifetime'] !== NULL) {

				for($i = $seasonLast + 1; $i <= $eSeries['perennialLifetime']; $i++) {

					$h .= '<span class="series-header-perennial-seasons-one series-header-perennial-seasons-one-future">'.$i.'</span>';

				}

			}

		$h .= '</span>';

		return $h;

	}

	public function getList(Series $eSeries, \Collection $cCultivation, \Collection $cTask, \Collection $cPlace, \Collection $cActionMain): string {

		$h = '';

		// La frise de chaque culture est celle du plan de culture (getSheetFrise())
		\Asset::css('series', 'seriesWrite.css');
		\Asset::css('series', 'seriesPlan.css');

		$h .= $this->getMarksLabels();

		$weekMonths = $this->getSheetWeeks($eSeries['season'], $cCultivation->makeArray(fn($eCultivation) => [$eSeries, $eCultivation, $eCultivation['cTaskFrise']]));

		$h .= '<div class="crop-items">';

		foreach($cCultivation as $eCultivation) {
			$h .= $this->getOne($eSeries, $eCultivation, $cTask, $cActionMain, $weekMonths);
		}

		$h .= '</div>';

		$h .= new SeriesUi()->updatePlace($eSeries, $cPlace);

		return $h;

	}

	public function getOne(Series $eSeries, Cultivation $eCultivation, \Collection $cTask, \Collection $cActionMain, array $weekMonths): string {

		$ePlant = $eCultivation['plant'];

		$h = '<div class="crop-item" id="cultivation-item-'.$eCultivation['id'].'">';
			$h .= '<div class="crop-item-header">';

				$h .= '<div class="crop-item-title">';
					$h .= \plant\PlantUi::getVignette($ePlant, '3rem').' ';
					$h .= '<h2>';
						$h .= \plant\PlantUi::link($ePlant);
						$h .= \sequence\CropUi::start($eCultivation, $cActionMain, fontSize: '0.7em');
					$h .= '</h2>';

					if(
						$eSeries->canWrite() and
						$eSeries['status'] === Series::OPEN
					) {

						$h .= '<div>';
							$h .= '<a data-dropdown="bottom-end" class="btn btn-color-primary dropdown-toggle">'.\Asset::icon('calendar-plus').'</a>';
							$h .= '<div class="dropdown-list">';
								$h .= '<div class="dropdown-title">'.encode($ePlant['name']).'</div>';
								$h .= '<a href="'.encode(\planning\TaskCreateUi::url($eSeries['structure'], 'taskWeek', \Clock::week(), status: Task::TODO, eSeries: $eSeries, origin: 'serie', eCultivation: $eCultivation)).'" class="dropdown-item">'.s("Planifier une future intervention").'</a>';
								$h .= '<a href="'.encode(\planning\TaskCreateUi::url($eSeries['structure'], 'taskWeek', \Clock::week(), status: Task::DONE, eSeries: $eSeries, origin: 'serie', eCultivation: $eCultivation)).'" class="dropdown-item">'.s("Ajouter une intervention déjà réalisée").'</a>';
								$h .= '<a href="'.encode(\planning\TaskCreateUi::url($eSeries['structure'], 'taskWeek', \Clock::week(), $cActionMain[ACTION_RECOLTE], status: Task::DONE, eSeries: $eSeries, origin: 'serie', eCultivation: $eCultivation)).'" class="dropdown-item">'.s("Saisir une récolte").'</a>';
							$h .= '</div>';
						$h .= '</div>';
					}

				$h .= '</div>';

				$h .= new \sequence\CropUi()->getVarieties($eCultivation, $eCultivation['cSlice'], $eCultivation['libraryOpened'] ? $eSeries['structure'] : new \structure\Structure());

			$h .= '</div>';

			$h .= '<div class="crop-item-presentation">';

				$filled = 0;
				$presentation = $this->getPresentation($eSeries, $eCultivation, $filled, urlDensity: ($eCultivation['densityPlans'] === []) ? '' : self::urlDensity($eCultivation), frise: $this->getSheetFrise($eSeries, $eCultivation, $weekMonths));

				if($filled > 0) {
					$h .= $presentation;
				} else if($eSeries->assertPlan()) {
					$h .= '<div class="text-center">';
						$h .= '<a href="'.SeriesUi::urlUpdate($eSeries, eCultivation: $eCultivation).'" class="btn btn-outline-primary">'.s("Configurer maintenant").'</a>';
					$h .= '</div>';
				}

			$h .= '</div>';

			$infos = $this->getVarietiesInfo($eCultivation, $cTask);

			if($infos) {
				$h .= '<div class="crop-item-info">';
					foreach($infos as $info) {
						$h .= '<div>'.$info.'</div>';
					}
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	protected function getVarietiesInfo(Cultivation $eCultivation, \Collection $cTask): array {

		$infos = [];

		switch($eCultivation['varietiesUnit']) {

			case Cultivation::PERCENT :

				if($eCultivation['cSlice']->notEmpty()) {

					$sum = $eCultivation['cSlice']->sum('partPercent');

					if($sum < 100) {
						$infos[] = s("La production couvre {value} % de l'assolement.", $sum);
					} else if($sum > 100) {
						$infos[] = \Asset::icon('exclamation-circle').'  '.s("La production couvre plus de 100 % de l'assolement.");
					}

				}

				break;

			case Cultivation::LENGTH :

				if($eCultivation['series']['use'] === Series::BLOCK) {
					$infos[] = \Asset::icon('exclamation-circle').'  '.s("Les variétés ont été réparties au mL alors que la culture est sur surface au libre au m².");
				} else {

					$sum = $eCultivation['cSlice']->sum('partLength');
					$limit = $eCultivation['series']['length'] ?? $eCultivation['series']['lengthTarget'];

					if(
						$limit !== NULL and
						$sum !== $limit
					) {

						$text = s("La production couvre {value} / {limit} mL.", ['limit' => $limit, 'value' => $sum]);

						if($sum < $limit) {
							$infos[] = $text;
						} else if($sum > $limit) {
							$infos[] = \Asset::icon('exclamation-circle').'  '.$text;
						}
					}

				}

				break;

			case Cultivation::AREA :

				if($eCultivation['series']['use'] === Series::BED) {
					$infos[] = \Asset::icon('exclamation-circle').'  '.s("Les variétés ont été réparties au m³ alors que la culture est sur planches au mL.");
				} else {

					$sum = $eCultivation['cSlice']->sum('partArea');
					$limit = $eCultivation['series']['area'] ?? $eCultivation['series']['areaTarget'];

					if(
						$limit !== NULL and
						$sum !== $limit
					) {

						$text = s("La production couvre {value} / {limit} m².", ['limit' => $limit, 'value' => $sum]);

						if($sum < $limit) {
							$infos[] = $text;
						} else if($sum > $limit) {
							$infos[] = \Asset::icon('exclamation-circle').'  '.$text;
						}
					}

				}

				break;

			case Cultivation::PLANT :

				$sum = $eCultivation['cSlice']->sum('partPlant');

				if($eCultivation['seedling'] === Cultivation::SOWING) {

					$limit = $eCultivation->getSeeds();

					if(
						$limit !== NULL and
						$sum !== $limit
					) {
						$infos[] = s("La production demande {limit} graines mais vous avez réparti les variétés sur {value} graines.", ['limit' => $limit, 'value' => $sum]);
					}

				} else {

					$limit = $eCultivation->getYoungPlants();

					if(
						$limit !== NULL and
						$sum !== $limit
					) {
						$infos[] = s("La production demande {limit} plants mais vous avez réparti les variétés sur {value} plants.", ['limit' => $limit, 'value' => $sum]);
					}

				}

				break;

			case Cultivation::TRAY :

				$sum = (int)ceil($eCultivation['cSlice']->sum('partTray'));

				if($eCultivation['seedling'] === Cultivation::SOWING) {
					$infos[] = \Asset::icon('exclamation-circle').'  '.s("Vous avez réparti les variétés en nombre de plateaux de semis alors que la production est implantée en semis direct.");
				} else {

					$plants = $eCultivation->getYoungPlants();
					$limit = $plants ? (int)ceil($plants / $eCultivation['varietiesTool']['routineValue']['value']) : NULL;

					if(
						$limit !== NULL and
						$sum !== $limit
					) {
						$infos[] = \Asset::icon('exclamation-circle').'  '.s("La production demande {limit} plateaux de semis mais vous avez réparti les variétés sur {value} plateaux.", ['limit' => $limit, 'value' => $sum]);
					}

					$tools = array_merge(...$cTask
						->find(fn($eTask) => (
							$eTask['action']['fqn'] === ACTION_SEMIS_PEPINIERE and
							($eTask['cultivation']->empty() or $eTask['cultivation']->is($eCultivation))
						))
						->getColumn('tools'));

					if(
						$tools !== [] and
						in_array($eCultivation['varietiesTool']['id'], $tools) === FALSE
					) {
						$infos[] = \Asset::icon('exclamation-circle').'  '.s("Vous avez réparti les variétés avec des plateaux de semis {value} alors que les interventions de semis en pépinière sur la série utilisent d'autres plateaux.", '<u>'.encode($eCultivation['varietiesTool']['name']).'</u>');
					}

				}

				break;

		}

		return $infos;

	}

	/**
	 * La frise d'une culture sur la fiche de sa série : celle du plan de culture, lue sans geste, sous les années et les
	 * mois de son axe. Ses semaines s'écrivent au rendu (Series.renderMarks()), qui mesure la frise à l'écran.
	 */
	protected function getSheetFrise(Series $eSeries, Cultivation $eCultivation, array $weekMonths): string {

		return $this->getSheetAxis($eSeries['season'], $weekMonths, $this->getTimeline($eSeries['structure'], $eSeries['season'], $eSeries, $eCultivation, $eCultivation['cTaskFrise'], plan: TRUE, writable: FALSE, links: TRUE, weekMonths: $weekMonths));

	}

	/**
	 * Une frise de fiche, celle d'une série ou d'un itinéraire technique (`\sequence\SequenceUi::getSheetFrises()`), posée
	 * sous les années et les mois de son axe. `$yearLabels` nomme les années d'un axe qui n'en porte pas de réelles, comme
	 * dans getListSeason().
	 */
	public function getSheetAxis(int $season, array $weekMonths, string $timeline, array $yearLabels = []): string {

		$h = '<div class="cultivation-frise" onrender="Series.renderFrise(this)">';
			$h .= $this->getListSeason(new \map\Configuration(), $season, weekMonths: $weekMonths, yearLabels: $yearLabels);
			// Avec $weekMonths, ni la configuration ni la saison ne sont lues
			$h .= '<div class="cultivation-frise-grid">'.$this->getListGrid(new \map\Configuration(), $season, hasWeeks: TRUE, weekMonths: $weekMonths).'</div>';
			$h .= $timeline;
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'axe des frises d'une fiche, semaine ISO => mois `Y-m` comme dans getListSeason() : les mois que ses cultures
	 * occupent, et un mois de chaque côté pour qu'un point ne tombe jamais sur le bord. Une semaine compte dans le mois de
	 * son jeudi, comme dans \util\DateLib::convertWeeksToMonths(). Resserré sur la fiche, l'axe donne à une semaine à peu
	 * près la place d'un point. Toutes les cultures de la fiche partagent cet axe : leurs frises se lisent l'une sous
	 * l'autre. Il ne sort ni de l'année d'avant ni de l'année d'après, sauf pour des cultures qui n'y touchent pas,
	 * datées sur une autre année : il les montre alors là où elles sont. Il montre la saison entière quand rien n'est à
	 * dessiner. Il n'est donc jamais vide.
	 *
	 * `$frises` porte une entrée `[Series, Cultivation, cTask]` par culture, telle que getTimeline() la dessine : la
	 * série et ses cultures, ou un itinéraire technique transposé sur la saison (`\sequence\SequenceUi::getPlanTimeline()`).
	 */
	public function getSheetWeeks(int $season, array $frises): array {

		$minTs = NULL;
		$maxTs = NULL;

		foreach($frises as [$eSeries, $eCultivation, $cTask]) {

			[$minCultivationTs, $maxCultivationTs] = $this->getTimestampBounds($eSeries, $eCultivation, $cTask);

			if($minCultivationTs !== NULL) {
				$minTs = min($minTs ?? $minCultivationTs, $minCultivationTs);
			}

			if($maxCultivationTs !== NULL) {
				$maxTs = max($maxTs ?? $maxCultivationTs, $maxCultivationTs);
			}

		}

		if($minTs === NULL or $maxTs === NULL) {
			$monthFirst = $season.'-01';
			$monthLast = $season.'-12';
		} else {
			$monthMin = date('Y-m', strtotime(toWeek($minTs).' + 3 DAY'));
			$monthMax = date('Y-m', strtotime(toWeek($maxTs).' + 3 DAY'));
			$monthFirst = date('Y-m', strtotime($monthMin.'-01 - 1 MONTH'));
			$monthLast = date('Y-m', strtotime($monthMax.'-01 + 1 MONTH'));
			// Bornées par les saisons n-1 à n+1, les cultures qui n'y touchent pas laisseraient l'axe vide
			if($monthMin <= ($season + 1).'-12' and $monthMax >= ($season - 1).'-01') {
				$monthFirst = max($monthFirst, ($season - 1).'-01');
				$monthLast = min($monthLast, ($season + 1).'-12');
			}
		}

		$weekMonths = [];

		for($week = toWeek($monthFirst.'-01 - 7 DAY'); $week <= toWeek($monthLast.'-28 + 7 DAY'); $week = toWeek(strtotime($week.' + 1 WEEK'))) {

			$month = date('Y-m', strtotime($week.' + 3 DAY'));

			if($month >= $monthFirst and $month <= $monthLast) {
				$weekMonths[$week] = $month;
			}

		}

		return $weekMonths;

	}

	/**
	 * Avec `$frise`, la fiche d'une série montre la frise de la culture (getSheetFrise()) à la place de ses mois de
	 * récolte : elle porte la même récolte, semaine par semaine, et les interventions. Sans elle, la ligne des mois reste,
	 * comme dans le panneau qui crée un itinéraire technique, qui compte la récolte en mois.
	 */
	public function getPresentation(Series $eSeries, Cultivation $eCultivation, int &$filled = 0, $withYields = TRUE, string $urlDensity = '', ?string $frise = NULL): string {

		Cultivation::setQuickAttribute('structure', $eSeries['structure']['id']);

		$uiCrop = new \sequence\CropUi();

		$h = '<dl class="util-presentation util-presentation-max-content util-presentation-2">';

			$h .= $uiCrop->getPresentationYieldExpected($eSeries, $eCultivation, $filled);

			$h .= $uiCrop->getPresentationDistance($eSeries, $eCultivation, $filled, $urlDensity);

			if($withYields) {
				$h .= '<dt>'.$this->p('yield').'</dt>';
				$h .= '<dd>'.$this->getYieldByUnits($eSeries, $eCultivation, $filled).'</dd>';
			}

			$h .= '<dt>'.s("Implantation").'</dt>';
			$h .= '<dd>';
				if($eCultivation['seedling']) {

					$filled++;

					$h .= [
						\series\Cultivation::SOWING => s("Semis direct"),
						\series\Cultivation::YOUNG_PLANT => s("Plant autoproduit"),
						\series\Cultivation::YOUNG_PLANT_BOUGHT => s("Plant acheté")
					][$eCultivation['seedling']];

				}
			$h .= '</dd>';

			if($withYields) {
				$h .= '<dt>'.$this->p('harvested').'</dt>';
				$h .= '<dd>'.$this->getHarvestedByUnits($eCultivation, $filled).'</dd>';
			}

			$h .= $uiCrop->getPresentationSeedlingSeeds($eSeries, $eCultivation);

			if($frise === NULL) {

				$h .= '<dt class="crop-item-harvest-label">'.self::p('harvestMonths')->label.'</dt>';

				if($eCultivation['harvestMonthsExpected'] !== NULL) {

					$h .= '<dd class="crop-item-harvest-value">';
						$h .= $this->getPeriod($eSeries, $eCultivation);
					$h .= '</dd>';

				} else {

					$h .= '<dd class="crop-item-harvest-value color-muted">';
						$h .= $this->getPeriod($eSeries, $eCultivation);
					$h .= '</dd>';

				}

			}

		$h .= '</dl>';

		// La frise suit la liste sans libellé : un dd seul se rattacherait au dt de la ligne d'avant
		if($frise !== NULL) {
			$h .= '<div class="cultivation-frise-value">'.$frise.'</div>';
		}

		return $h;

	}

	// Les mois de récolte de la fiche d'une production, attendus et récoltés, sur la saison et les mois voisins qui en
	// portent (une pérenne, sur l'année)
	protected function getPeriod(Series $eSeries, Cultivation $eCultivation): string {

		$eSeries->expects(['cycle', 'season']);

		$season = $eSeries['season'];

		if($eSeries['cycle'] === Series::PERENNIAL) {

			$h = '<div class="cultivation-periods cultivation-periods-00">';
				$h .= '<div class="cultivation-periods-season cultivation-periods-season-12">';
					$h .= $this->getPeriodMonths($this->getHarvestMonths($eCultivation, $season, [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12]));
				$h .= '</div>';
			$h .= '</div>';

			return $h;

		}

		$monthsList = [
			$season - 1 => [10, 11, 12],
			$season => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12],
			$season + 1 => [1, 2, 3, 4, 5, 6],
		];

		$harvestMonths = [];
		$harvestMonthsFilled = [];

		foreach($monthsList as $year => $months) {
			$harvestMonths[$year] = $this->getHarvestMonths($eCultivation, $year, $months);
			$harvestMonthsFilled[$year] = array_filter($harvestMonths[$year]);
		}

		$sequence = ($harvestMonthsFilled[$season - 1] ? '1' : '0').($harvestMonthsFilled[$season + 1] ? '1' : '0');

		$h = '<div class="cultivation-periods cultivation-periods-'.$sequence.'">';

		foreach($monthsList as $year => $months) {

			if($year !== $season and $harvestMonthsFilled[$year] === []) {
				continue;
			}

			$h .= '<div class="cultivation-periods-season cultivation-periods-season-'.count($months).'">';
				$h .= '<div class="cultivation-periods-year" style="grid-column: span '.count($months).'">'.$year.'</div>';
				$h .= $this->getPeriodMonths($harvestMonths[$year]);
			$h .= '</div>';

		}

		$h .= '</div>';

		return $h;

	}

	// Chaque mois de l'année donnée : récolté (done), attendu (expected) ou rien
	protected function getHarvestMonths(Cultivation $eCultivation, int $year, array $months): array {

		$eCultivation->expects(['harvestMonths', 'harvestMonthsExpected']);

		$harvestMonths = [];

		foreach($months as $month) {
			$harvestMonths[$year.'-'.sprintf('%02d', $month)] = NULL;
		}

		foreach($eCultivation['harvestMonths'] ?? [] as $monthHarvest) {
			if(array_key_exists($monthHarvest, $harvestMonths)) {
				$harvestMonths[$monthHarvest] = 'done';
			}
		}

		foreach($eCultivation['harvestMonthsExpected'] ?? [] as $monthExpected) {
			if(array_key_exists($monthExpected, $harvestMonths) and $harvestMonths[$monthExpected] === NULL) {
				$harvestMonths[$monthExpected] = 'expected';
			}
		}

		return $harvestMonths;

	}

	protected function getPeriodMonths(array $harvestMonths): string {

		$months = [];

		foreach($harvestMonths as $date => $status) {
			$months[$date] = ['month' => date_month($date), 'status' => $status];
		}

		return \main\DesignUi::getMonths($months);

	}

	public function getHarvestedByUnits(Cultivation $eCultivation, ?int &$filled = 0): ?string {

		if($eCultivation['harvestedByUnit'] === NULL) {
			return NULL;
		}

		$this->sortUnits($eCultivation);

		$harvested = [];

		foreach($eCultivation['harvestedByUnit'] as $unit => $value) {
			if($value > 0) {
				$harvested[] = \product\UnitUi::getValue($value, $unit, TRUE);
			}
		}

		if($harvested) {
			$filled++;
			return '<a href="/series/cultivation:harvest?structure='.$eCultivation['structure']['id'].'&id='.$eCultivation['id'].'">'.implode('<br/>', $harvested).'</a>';
		} else {
			return NULL;
		}

	}

	public function getYieldByUnits(Series $eSeries, Cultivation $eCultivation, ?int &$filled = 0): ?string {

		if($eCultivation['harvestedByUnit'] === NULL) {
			return NULL;
		}

		$values = [];

		foreach($eCultivation['yieldByUnit'] as $unit => $value) {
			if($eSeries['area'] > 0 and $value > 0) {
				$values[] = s("{value} / m²", \product\UnitUi::getValue(round($value / $eSeries['area'], 1), $unit, TRUE));
			}
		}

		if($values) {
			$filled++;
		}

		return $values ? implode('<br/>', $values) : NULL;

	}

	protected function sortUnits(Cultivation $eCultivation): void {

		$eCultivation->expects(['harvestedByUnit']);

		if($eCultivation['harvestedByUnit'] === NULL) {
			throw new \Exception('harvestedByUnit must not be NULL');
		}

		uksort($eCultivation['harvestedByUnit'], function($key1, $key2) use($eCultivation) {

			if($key1 === $eCultivation['mainUnit']) {
				return -1;
			}

			if($key2 === $eCultivation['mainUnit']) {
				return 1;
			}

			return strcmp($key1, $key2);

		});

	}

	/**
	 * La frise d'une production à la création : une tuile par étape, qui se modifie sur place (QuickInlineUi::get(),
	 * local), puis l'année de la série en rail, la pépinière, l'implantation et la récolte en plages. seriesWrite.js compte les dates sur les durées que la page lui donne (`durations`,
	 * \plant\CommunityLib::getDurationsBySources()), sans requête quand la série glisse ; il ne relit
	 * series:durations qu'au changement d'implantation ou de mode.
	 *
	 * Les champs postés sont dans les tuiles : la semaine de chaque action, et la récolte en liste de semaines
	 * (FormUi::weeks()), que la frise écrit aussi quand on la glisse.
	 *
	 * La frise d'une production d'itinéraire (`$itinerary`, Modifier l'itinéraire) se lit sur une saison de référence qui
	 * n'est pas une vraie année : les années s'y nomment n-1, n et n+1, sans nom pour l'année n sur une tuile, comme
	 * dans la fiche de l'itinéraire (\sequence\SequenceUi::getTextualYear()). Elle n'a ni assistant ni saisons, et
	 * son matériel se modifie dans l'intervention.
	 */
	public function getFrise(\util\FormUi $form, Cultivation $eCultivation, \Collection $cAction, string $suffix, bool $itinerary = FALSE): string {

		$eCultivation->expects(['plant', 'seedling', 'durations', 'series' => ['season', 'structure'], 'actionsTools', 'cToolFrise']);

		// Les semaines de la frise se comptent au rang de UtilWeekSet, semaine 53 comprise
		\Asset::js('util', 'week.js');
		\Asset::js('series', 'seriesWrite.js');
		\Asset::css('series', 'seriesWrite.css');

		$durations = $eCultivation['durations'];

		$months = array_values(\util\DateUi::months());

		$texts = [
			// Chaque semaine de tuile a sa forme courte, sous 450 px (SeriesWrite.weekText())
			'week' => s("Semaine {week} · {year}", ['week' => '{week}', 'year' => '{year}']),
			'weekShort' => s("s{week} · {year}", ['week' => '{week}', 'year' => '{year}']),
			'weeks' => s("Semaines {from} à {to} · {year}", ['from' => '{from}', 'to' => '{to}', 'year' => '{year}']),
			'weeksShort' => s("s{from} à {to} · {year}", ['from' => '{from}', 'to' => '{to}', 'year' => '{year}']),
			'ranges' => s("Semaines {ranges} · {year}", ['ranges' => '{ranges}', 'year' => '{year}']),
			'rangesShort' => s("s{ranges} · {year}", ['ranges' => '{ranges}', 'year' => '{year}']),
			'rangesYears' => s("Semaines {ranges}", ['ranges' => '{ranges}']),
			'rangesYearsShort' => s("s{ranges}", ['ranges' => '{ranges}']),
			'choose' => s("À choisir"),
			'toolsMore' => s("+{value}", ['value' => '{value}']),
			// Sous le rail, comme au plan de culture : la semaine de chaque étape et l'écart entre deux (SeriesWrite.renderMarks())
			'mark' => s("s{week}", ['week' => '{week}']),
			'span' => s("{value}\u{00A0}sem.", ['value' => '{value}']),
			'from' => s("à partir du {date}", ['date' => '{date}']),
			'until' => s("jusqu'au {date}", ['date' => '{date}']),
			'dayFirst' => s("1er"),
			'farms' => s("{value} fermes en {month}", ['value' => '{value}', 'month' => '{month}']),
			// Un palier sans assez de fermes à cette semaine prend ses durées sur le climat de la structure, puis sur toutes
			// les fermes ; un climat, sur toutes (SeriesWrite.durationsAt())
			'farmsClimate' => s("{value} fermes, même climat", ['value' => '{value}']),
			'farmsWide' => s("{value} fermes, tous lieux", ['value' => '{value}']),
			'few' => s("moins de {value} fermes", ['value' => \aggregate\CultivationSetting::SLOT_STRUCTURES_MIN]),
			// Une semaine où trop peu de fermes donnent la récolte, même toutes réunies et aux semaines voisines
			// (SeriesWrite.writePreview())
			'fewHarvest' => s("sans récolte connue"),
			'months' => $months,
			'unset' => s("Choisissez l'implantation de la production."),
			// L'étape de départ sans semaine, à l'envoi du formulaire (seriesWrite.js)
			'unsetWeek' => [
				ACTION_SEMIS_DIRECT => s("Choisissez la semaine du semis direct."),
				ACTION_PLANTATION => s("Choisissez la semaine de la plantation."),
			],
			'seasons' => [
				Series::GREENHOUSE => s("Sous abri"),
				Series::OPEN_FIELD => s("Plein champ"),
			],
		];

		// Les semaines où les étapes d'un itinéraire se posent (SeriesWrite.bounds()), pour chaque cycle : il se choisit dans
		// le formulaire à la création. Une série n'en a pas
		$bounds = NULL;

		if($itinerary) {

			$texts = array_merge($texts, $this->getFriseItineraryTexts());

			$bounds = json_encode([
				Series::ANNUAL => \sequence\Flow::getSeasonBounds($eCultivation['series']['season'], perennial: FALSE),
				Series::PERENNIAL => \sequence\Flow::getSeasonBounds($eCultivation['series']['season'], perennial: TRUE),
			]);

		}

		// Une production installée n'a plus que sa récolte (getFriseTiles()) : sans mode d'implantation, elle n'est pas pour
		// autant à choisir
		$installed = $eCultivation->isInstalled();

		// L'assistant s'ouvre dans la dernière position que le membre a choisie, à la création seulement, où il se montre.
		// seriesWrite.js écrit le choix sur l'adhésion : un visiteur, sans ligne, n'a rien où l'écrire
		$eMember = $eCultivation['series']['structure']->getMember();
		$assistant = ($eCultivation->exists() === FALSE and $itinerary === FALSE and $eCultivation['series']['structure']->getView('viewSeriesAssistant'));

		$h = '<div class="series-write-frise'.(($eCultivation['seedling'] === NULL and $installed === FALSE) ? ' series-write-frise-unset' : '').'" data-series-write onrender="SeriesWrite.start(this)" data-suffix="'.encode($suffix).'" data-structure="'.$eCultivation['series']['structure']['id'].'" data-plant="'.$eCultivation['plant']['id'].'"'.(($eCultivation['fromSequence'] ?? FALSE) ? ' data-from-sequence' : '').($installed ? ' data-series-write-installed' : '').($assistant ? ' data-assistant' : '').($eMember->exists() ? ' data-member="'.$eMember['id'].'"' : '').' data-season="'.$eCultivation['series']['season'].'" '.attr('data-bounds', $bounds).' data-durations="'.encode(json_encode($durations)).'" data-texts="'.encode(json_encode($texts)).'">';

			// seriesWrite.js retrouve les tuiles de chaque production par data-series-write-tiles : la page peut en porter
			// plusieurs, un id ne les distinguerait pas
			$h .= \main\DesignUi::getFigures([
				// Les étapes dans leur propre rangée : elles prennent la hauteur de la plus haute d'entre elles, et non celle de
				// l'assistant, qui grandit quand on l'allume (seriesWrite.css)
				'<div class="series-write-steps" data-series-write-steps>'.$this->getFriseTiles($form, $eCultivation, $cAction, $suffix, $itinerary).'</div>',
				// L'assistant, dernière tuile de la rangée : sa source redessine les saisons avec les semaines proposées. Il
				// sert à la création seulement (retour 163) : en modification d'une production, sa tuile se cache
				$this->getFriseSource($durations, $eCultivation['fromSequence'] ?? FALSE, hidden: ($eCultivation->exists() or $itinerary), assistant: $assistant),
			], 'series-write-tiles', attributes: ['data-series-write-tiles' => '']);

			// Les saisons de la source choisie, mois par mois au-dessus du rail, que seriesWrite.js dessine sur son axe, et
			// qui ne se montrent qu'assistant allumé. Elles viennent de la bibliothèque, comme l'assistant : une production
			// enregistrée ne les montre pas
			if($eCultivation->exists() === FALSE and $itinerary === FALSE) {
				$h .= '<div class="series-write-seasons" data-series-write-seasons></div>';
			}

			// Le rail de la saisie est un éditeur : seriesWrite.js en tient l'axe, y place ses étapes et remplit ses deux
			// graduations, la fonction n'en rend que la coquille
			$track = '<div class="series-write-grid" data-series-write-grid></div>';
			$track .= '<i class="util-rail-range series-write-median hide" data-series-write-median></i>';
			// Allumé, l'assistant éclaircit sur le rail les semaines que sa source conseille, étape par étape
			// (SeriesWrite.renderAdvised())
			$track .= '<div class="series-write-advised" data-series-write-advised></div>';
			$track .= '<i class="series-write-range series-write-range-dot hide" data-series-write-range="seedling" style="--series-write-color: '.$cAction[ACTION_SEMIS_PEPINIERE]['color'].'"></i>';
			$track .= '<i class="series-write-range series-write-range-dot hide" data-series-write-range="growth" data-color-planting="'.$cAction[ACTION_PLANTATION]['color'].'" data-color-sowing="'.$cAction[ACTION_SEMIS_DIRECT]['color'].'"></i>';
			// La récolte se glisse entière, ou par l'un de ses bords, comme au plan de culture
			$track .= '<i class="series-write-range series-write-range-bar hide" data-series-write-range="harvest" style="--series-write-color: var(--harvest)">';
				$track .= '<i class="series-write-bound series-write-bound-first" data-series-write-bound="first"></i>';
				$track .= '<i class="series-write-bound series-write-bound-last" data-series-write-bound="last"></i>';
			$track .= '</i>';
			// L'aperçu sous la souris de l'étape qu'un clic poserait (SeriesWrite.placing())
			$track .= '<i class="series-write-range series-write-range-dot series-write-ghost hide" data-series-write-ghost><span class="series-write-ghost-label" data-series-write-ghost-label></span></i>';
			// Allumé, l'assistant montre à la semaine survolée, ou touchée, la série que sa source y donnerait
			// (SeriesWrite.preview()) : la pépinière, l'implantation et la récolte, éclaircies
			$track .= '<i class="series-write-range series-write-range-dot series-write-ghost hide" data-series-write-preview="seedling"></i>';
			$track .= '<i class="series-write-range series-write-range-dot series-write-ghost hide" data-series-write-preview="growth"></i>';
			$track .= '<i class="series-write-range series-write-range-bar series-write-ghost hide" data-series-write-preview="harvest" style="--series-write-color: var(--harvest)"></i>';

			// Le 1er janvier sépare les années sous le rail, de la bande des semaines jusqu'aux années ; sur le rail,
			// c'est le quadrillage. Posé avant les semaines, dont les numéros positionnés se peignent par-dessus ; il passe
			// au-dessus des mois et des années, sans les toucher puisqu'il tombe entre deux mois
			$content = '<div class="series-write-year-rules" data-series-write-year-rules></div>';
			// La semaine de chaque étape sous sa marque, et l'écart entre deux, comme sous une série du plan de culture
			$content .= '<div class="series-marks series-write-marks" data-series-write-marks></div>';

			$graduation = \main\DesignUi::getGraduation([], attributes: ['data-series-write-graduation' => '', 'data-months' => json_encode(array_values(\util\DateUi::months('short')))]);
			$graduation .= \main\DesignUi::getGraduation([], class: 'series-write-years', attributes: ['data-series-write-years' => '']);

			$h .= \main\DesignUi::getRail(1, [], graduation: $graduation, class: 'series-write-rail', attributes: ['tabindex' => '0', 'data-series-write-rail' => ''], track: $track, content: $content);

			$h .= '<p class="hide" data-series-write-manual><a data-series-write-reset>'.s("Revenir aux semaines proposées").'</a></p>';

			$h .= $this->getFriseLocked($eCultivation['series']['season'], $itinerary ? $texts['years'] : []);

		$h .= '</div>';

		return $h;

	}

	/**
	 * La frise tant qu'aucune implantation n'est choisie (décidé le 2026-11-29) : les tuiles d'un plant autoproduit,
	 * qui en a le plus, et le rail gradué d'octobre à juin, en formes neutres du voile. Elles portent les
	 * classes de la vraie frise, donc sa hauteur : au choix d'une implantation, rien de ce qui suit ne bouge. Rien n'y
	 * répond au pointeur. Le voile n'a pas de variante sans carte, demandée au design system le 2026-11-29 : en
	 * attendant, toute la forme passe au-dessus d'une carte vide.
	 */
	protected function getFriseLocked(int $season, array $yearLabels = []): string {

		$labels = self::getActionsTileLabels();
		$months = array_values(\util\DateUi::months('short'));

		$h = '<div>';

			$tiles = [];

			// La date de chaque étape reste vide tant qu'aucune semaine n'est choisie, seul le lien de la récolte s'écrit
			foreach([$labels[ACTION_SEMIS_PEPINIERE], $labels[ACTION_PLANTATION], s("Récolte")] as $position => $label) {
				// La tuile grisée reprend le corps des vraies tuiles de saisie (getFriseActionTile())
				$tiles[] = \main\DesignUi::getFigureQuick(
					'<div class="series-write-tile-value"><span class="series-write-week series-write-locked-line">&#8203;'.\main\DesignUi::getLockedTitle(8).'</span></div>',
					\main\DesignUi::getLegendItem($label, \main\DesignUi::getLockedBar(1)),
					labelTop: TRUE,
					more: ($position === 2) ? '<div class="font-sm series-write-locked-line">&#8203;'.\main\DesignUi::getLockedBar(14).'</div>' : '',
					class: 'util-figure-top-plain series-write-tile'
				);
			}

			$h .= \main\DesignUi::getFigures($tiles, 'series-write-tiles');

			// Les 1er janvier de la saison et de la suivante, quatrième et seizième mois des 21 de l'axe
			$rules = '<i class="series-write-year-rule" style="left: '.(3 / 21 * 100).'%"></i><i class="series-write-year-rule" style="left: '.(15 / 21 * 100).'%"></i>';

			$track = '<div class="series-write-grid">'.$rules.'</div>';
			$track .= '<i class="series-write-range series-write-range-dot series-write-locked-seedling"></i>';
			$track .= '<i class="series-write-range series-write-range-dot series-write-locked-growth"></i>';
			$track .= '<i class="series-write-range series-write-range-bar series-write-locked-harvest"></i>';

			$content = '<div class="series-write-year-rules">'.$rules.'</div>';
			// La place des semaines sous le rail, gardée vide pour que la frise grisée ait la hauteur de la vraie
			$content .= '<div class="series-write-marks"></div>';

			$marks = [];

			for($month = -3; $month < 18; $month++) {
				$name = $months[($month % 12 + 12) % 12];
				$marks[] = mb_strtoupper(mb_substr($name, 0, 1)).'<span class="series-write-month-rest">'.mb_substr($name, 1).'</span>';
			}

			$graduation = \main\DesignUi::getGraduation($marks);
			$graduation .= \main\DesignUi::getGraduation([
				[$yearLabels[-1] ?? ($season - 1), TRUE, 'series-write-year series-write-locked-before'],
				[$yearLabels[0] ?? $season, TRUE, 'series-write-year series-write-locked-during'],
				[$yearLabels[1] ?? ($season + 1), TRUE, 'series-write-year series-write-locked-after'],
			], class: 'series-write-years');

			$h .= \main\DesignUi::getRail(21, [], graduation: $graduation, class: 'series-write-rail', track: $track, content: $content);

		$h .= '</div>';

		return '<div class="series-write-locked">'.\main\DesignUi::getLocked($h, '').'</div>';

	}

	/**
	 * Les textes d'une frise d'itinéraire, qui remplacent ceux d'une série : l'année d'une tuile se tait pour l'année n et
	 * se nomme n-1 ou n+1 sinon (`yearsTile`, collée à la semaine), celle de l'axe se nomme toujours (`years`). Clés par
	 * écart à la saison de référence.
	 */
	protected function getFriseItineraryTexts(): array {

		$years = [
			-1 => s("n-1"),
			0 => s("n"),
			1 => s("n+1"),
		];

		return [
			'week' => s("Semaine {week}{year}", ['week' => '{week}', 'year' => '{year}']),
			'weekShort' => s("s{week}{year}", ['week' => '{week}', 'year' => '{year}']),
			'weeks' => s("Semaines {from} à {to}{year}", ['from' => '{from}', 'to' => '{to}', 'year' => '{year}']),
			'weeksShort' => s("s{from} à {to}{year}", ['from' => '{from}', 'to' => '{to}', 'year' => '{year}']),
			'ranges' => s("Semaines {ranges}{year}", ['ranges' => '{ranges}', 'year' => '{year}']),
			'rangesShort' => s("s{ranges}{year}", ['ranges' => '{ranges}', 'year' => '{year}']),
			// Une semaine d'itinéraire n'a pas de date
			'from' => '',
			'until' => '',
			'years' => $years,
			'yearsTile' => [
				-1 => ' · '.$years[-1],
				0 => '',
				1 => ' · '.$years[1],
			],
		];

	}

	/**
	 * L'assistant, qui propose les semaines d'après une source de durées : les séries passées de la structure, son
	 * lieu, chaque palier d'altitude, chaque climat et toutes les fermes. C'est une tuile de la rangée des étapes
	 * (retour du 2026-12-05) : éteinte, elle ne montre que le bouton « Assistant », qui l'allume. Allumée, sous le
	 * bouton, la source se nomme et ouvre la liste, où se choisissent le climat et l'altitude, la tuile dit le nombre de
	 * fermes de la source à l'implantation posée, ou à la semaine survolée, et le rail éclaircit
	 * les semaines conseillées de chaque étape (décidé le 2026-12-03 pour le survol), sous les saisons, qui ne se
	 * montrent qu'allumé (retour du 2026-12-05). Éteint, la source, cachée, propose encore la récolte. Le nombre de
	 * fermes de chaque source dépend du mois d'implantation : seriesWrite.js l'écrit dans la liste et dans la tuile.
	 * Une frise ouverte sur les semaines d'un itinéraire le nomme, choisi : les tuiles en viennent, et il ne donne
	 * aucune durée quand on déplace l'implantation, comme « Aucune ». Sans autre source qui donne des durées, la tuile
	 * se cache. L'interrupteur naît dans la position que le membre a choisie en dernier (`$assistant`).
	 */
	public function getFriseSource(?array $durations, bool $fromSequence = FALSE, bool $hidden = FALSE, bool $assistant = FALSE): string {

		$proposed = [];

		if($fromSequence) {
			$proposed['sequence'] = s("Votre itinéraire technique");
		}

		if($durations !== NULL and $durations['history'] !== []) {
			$proposed['history'] = s("Vos séries précédentes");
		}

		$groups = [];

		if($durations !== NULL and $durations['places'] !== []) {

			$place = array_filter([
				($durations['place']['climate'] === NULL) ? NULL : \plant\CommunityUi::getClimateFilterNames()[$durations['place']['climate']],
				($durations['place']['altitude'] === NULL) ? NULL : \plant\CommunityUi::getAltitudeNames()[$durations['place']['altitude']],
			]);

			// Le palier d'altitude de la structure passe avant son lieu, qui le croise avec le climat : il réunit plus de
			// fermes (décidé le 2026-12-05). Il quitte la section des paliers, où il serait choisi deux fois
			$altitudes = [];
			foreach(\plant\CommunityUi::getAltitudeNames() as $altitude => $name) {

				if($altitude === $durations['place']['altitude']) {
					$proposed['altitude:'.$altitude] = $name;
				} else {
					$altitudes['altitude:'.$altitude] = $name;
				}

			}

			// Sans climat, le lieu ne serait que le palier, une seconde fois. Sans climat ni palier, il réunirait toutes les
			// fermes : elles se proposent sous leur nom (décidé le 2026-12-12)
			if($durations['place']['climate'] !== NULL) {
				$proposed['place'] = implode(', ', $place);
			} else if($durations['place']['altitude'] === NULL) {
				$proposed['all'] = s("Toutes les fermes");
			}

			$climates = [];
			foreach(\plant\CommunityUi::getClimateFilterNames() as $climate => $name) {
				$climates['climate:'.$climate] = $name;
			}

			// Le palier de la structure est monté dans les sources proposées : la section n'a plus que les autres
			$groups[] = [($durations['place']['altitude'] === NULL) ? s("Altitude") : s("Autres altitudes"), $altitudes];
			$groups[] = [s("Climat"), $climates];

		}

		if($proposed !== []) {
			array_unshift($groups, [s("Proposées"), $proposed]);
		}

		$groups[] = [s("Autres"), ($durations !== NULL and $durations['places'] !== [] and array_key_exists('all', $proposed) === FALSE) ? ['all' => s("Toutes les fermes"), 'none' => s("Aucune")] : ['none' => s("Aucune")]];

		// Sans choix, la première source, comme le premier choix d'un menu
		$selected = $fromSequence ? 'sequence' : array_key_first($groups[0][1]);

		$list = '';

		foreach($groups as [$label, $values]) {

			$list .= '<div class="dropdown-title">'.$label.'</div>';

			foreach($values as $value => $name) {
				$list .= '<a class="dropdown-item'.($value === $selected ? ' selected' : '').'" '.attr('data-series-write-source-value', $value).' '.attr('data-name', $name).'>'.encode($name).'</a>';
			}

		}

		// Sans data-series-write-tile, à la différence des tuiles des étapes : elle ne se range pas à une semaine, et reste
		// la dernière, hors de la rangée des étapes que SeriesWrite.sortTiles() range. Sans valeur non plus : en tête, comme
		// le nom d'une étape sur sa tuile, le nom de l'assistant et l'interrupteur qui l'allume ; dessous, éteint, ce qu'il
		// apporte, et allumé, la source qu'il suit (SeriesWrite.renderSource()). La liste suit le lien qui l'ouvre, sans
		// quoi Lime.Dropdown ne la trouve pas
		$head = '<div class="flex-justify-space-between flex-align-center">';
			// Une icône devant un libellé, sans marque à légender : util-legend-item n'en prend que l'alignement, ce n'est pas une légende
			$head .= '<span class="util-legend-item">'.\Asset::icon('magic').s("Assistant").'</span>';
			$head .= \util\TextUi::switch(['class' => 'field-switch-sm', 'data-series-write-source-activate' => ''], $assistant, s("Oui"), s("Non"));
		$head .= '</div>';

		$more = '<div class="util-annotation series-write-source-description" data-series-write-source-description>'.s("Le savoir-faire de la communauté pour caler les dates de vos séries.").'</div>';
		$more .= '<div class="util-figure-label" data-series-write-source-link>';
			$more .= '<a class="dropdown-toggle dropdown-toggle-ellipsis" data-dropdown="bottom-start"><span data-series-write-source-name></span></a>';
			$more .= '<div class="dropdown-list series-write-source-list">'.$list.'</div>';
		$more .= '</div>';
		// Allumé, le nombre de fermes de la source à l'implantation posée, ou à la semaine survolée ou touchée (SeriesWrite.preview())
		$more .= '<div class="util-annotation series-write-source-preview" data-series-write-preview-label></div>';

		return \main\DesignUi::getFigure(NULL, $head, labelTop: TRUE, more: $more, attributes: [
			'data-series-write-source' => $selected,
			'data-series-write-source-hidden' => $hidden ? '' : NULL,
		], class: 'util-figure-top-plain series-write-tile series-write-source'.($hidden ? ' hide' : ''));

	}

	/**
	 * L'implantation se lit d'un coup d'œil avant la frise, qu'elle redessine : un contrôle segmenté plutôt qu'une
	 * liste. Une fois un semis ou une plantation fait, elle ne change plus (décidé le 2026-11-30) et se lit en texte,
	 * marquée du cadenas, sans option qui aurait l'air d'un choix (#convention-valeur-figee) ; un champ caché poste sa
	 * valeur. La raison se lit sur la tuile de l'étape, qui dit « Fait ». Une production sans implantation garde son
	 * choix, même avec une étape faite : il n'y a rien à garder.
	 */
	public function getFriseSeedling(\util\FormUi $form, Cultivation $eCultivation, string $name, array $values): string {

		$done = (
			$eCultivation->exists() and
			$eCultivation['seedling'] !== NULL and
			in_array(TRUE, array_column($eCultivation['implantation'], 'done'), TRUE)
		);

		if($done === FALSE) {
			return $form->segments($name, $values, $eCultivation['seedling'], [
				'data-series-write-previous' => (string)$eCultivation['seedling'],
				'callbackRadioAttributes' => fn() => ['onchange' => 'Cultivation.changeSeedling(this)'],
			]);
		}

		return '<div data-field="'.$name.'">'.\Asset::icon('lock-fill').' '.encode($values[$eCultivation['seedling']]).$form->hidden($name, $eCultivation['seedling']).'</div>';

	}

	// Un champ semaine sans semaine reçoit l'année de la saison : son calendrier s'ouvre sur elle, et non sur
	// l'année en cours
	protected function getFriseActionTile(\util\FormUi $form, Cultivation $eCultivation, \work\Action $eAction, string $suffix, bool $itinerary = FALSE): string {

		$fqn = $eAction['fqn'];
		$visible = match($eCultivation['seedling']) {
			Cultivation::SOWING => [ACTION_SEMIS_DIRECT],
			Cultivation::YOUNG_PLANT => [ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION],
			Cultivation::YOUNG_PLANT_BOUGHT => [ACTION_PLANTATION],
			NULL => []
		};

		$name = 'actions'.$suffix.'['.$fqn.']';
		$id = 'series-write-'.$fqn.str_replace(['[', ']'], '-', $suffix);

		$field = $form->week($name, $eCultivation['actions'][$fqn] ?? $eCultivation['series']['season']);

		// En modification, une implantation faite, ou portée par plusieurs interventions, ne se déplace plus
		// d'ici (TaskLib::acceptImplantationUpdate()) : la tuile la montre sans crayon. Le champ reste, caché,
		// pour que la frise compte ses dates sur elle, et CultivationLib::writeTasks() ignore ce qu'il poste
		// Sur un itinéraire, une étape que plusieurs interventions portent ne se déplace pas d'ici non plus
		// (\sequence\FlowLib::acceptFrise())
		$implantation = ($eCultivation->exists() or $itinerary) ? $eCultivation['implantation'][$fqn] : ['writable' => TRUE, 'done' => FALSE];

		if($implantation['writable']) {
			$value = \main\QuickInlineUi::get($id, \main\QuickInlineUi::open('<span class="series-write-week" data-series-write-week></span>'), '', [], $field, class: 'util-quick-inline-float', local: TRUE);
		} else {
			$value = '<span class="series-write-week" data-series-write-week></span>';
			$value .= '<div class="hide">'.$field.'</div>';
		}

		$more = '<div class="util-annotation" data-series-write-date></div>';
		if($implantation['writable']) {
			$more .= '<div class="series-write-tile-foot">';
				if($itinerary === FALSE) {
					$more .= $this->getFriseTools($form, $eCultivation, $eAction, 'actionsTools'.$suffix.'['.$fqn.']', $eCultivation['actionsTools'][$fqn] ?? [], $id);
				}
				$more .= self::getFriseErase();
			$more .= '</div>';
		}
		// L'état d'une étape qui ne se déplace plus vient sous sa date, en bas de la tuile : dans l'intitulé, il
		// le ferait passer à la ligne, et la valeur ne s'alignerait plus sur celle de la tuile voisine
		if($implantation['done']) {
			$more .= '<div class="util-annotation series-write-tile-state"><span class="badge badge-success badge-dot">'.s("Fait").'</span></div>';
		} else if($implantation['writable'] === FALSE) {
			$more .= '<div class="util-annotation series-write-tile-state">'.\Asset::icon('lock-fill').' '.($itinerary ? s("À déplacer depuis les interventions") : s("À déplacer depuis le planning")).'</div>';
		}

		// Une étape faite garde sa marque pleine sur le rail, les autres sont prévues (SeriesWrite.renderExpected())
		$h = \main\DesignUi::getFigureQuick(
			'<div class="series-write-tile-value">'.$value.'</div>',
			\main\DesignUi::getLegendItem(self::getActionsTileLabels()[$fqn], \main\DesignUi::getLegendMark('series-write-mark', '--series-write-color: '.$eAction['color'])),
			labelTop: TRUE,
			more: $more,
			attributes: [
				'data-wrapper' => $name.' actionsTools'.$suffix.'['.$fqn.']',
				'data-series-write-tile' => $fqn,
				'data-series-write-done' => $implantation['done'] ? '' : NULL,
			],
			class: 'util-figure-top-plain series-write-tile'.(in_array($fqn, $visible) ? '' : ' hide')
		);

		return $h;

	}

	// La récolte prévue est une liste de semaines, trous compris, choisie sur le calendrier de FormUi::weeks() :
	// une récolte prévue par mois y montre ses semaines (Cultivation::getHarvestWeeksShown()), et ne passe à la semaine
	// que si on la change (SeriesLib::buildHarvestFromForm())
	protected function getFriseHarvestTile(\util\FormUi $form, Cultivation $eCultivation, string $suffix, bool $itinerary = FALSE): string {

		$id = 'series-write-harvest'.str_replace(['[', ']'], '-', $suffix);

		// Une production neuve (CultivationLib::getNew()) n'a encore ni semaines ni mois
		$weeks = ($eCultivation->offsetExists('harvestWeeksExpected') and $eCultivation->offsetExists('harvestMonthsExpected')) ? $eCultivation->getHarvestWeeksShown() : [];

		// Comme celui d'une étape, le calendrier de la récolte s'ouvre en modale (SeriesWrite.open()) : une bulle posée sur
		// la tuile sortait du panneau quand la rangée était en haut (décidé le 2026-12-05). Ses jetons retirent une plage
		$field = '<div class="series-write-harvest-weeks">'.$form->weeks('harvestWeeksExpected'.$suffix, $weeks).'</div>';

		$months = ($eCultivation->offsetExists('harvestPeriodExpected') and $eCultivation['harvestPeriodExpected'] === Cultivation::MONTH and ($eCultivation['harvestMonthsExpected'] ?? []) !== []);

		// Plusieurs récoltes d'un itinéraire, ou une récolte répétée, se montrent sans crayon (\sequence\FlowLib::acceptFrise()) :
		// le champ reste, caché, pour que la frise les dessine, et CropLib::writeFlows() ignore ce qu'il poste
		if($itinerary === FALSE or $eCultivation['implantation'][ACTION_RECOLTE]['writable']) {
			$value = \main\QuickInlineUi::get($id, \main\QuickInlineUi::open('<span class="series-write-week" data-series-write-week></span>'), '', [], $field, class: 'util-quick-inline-float util-quick-inline-float-end', local: TRUE);
			$more = '<div class="util-annotation" data-series-write-date></div><div class="series-write-tile-foot">'.self::getFriseErase().'</div>';
		} else {
			$value = '<span class="series-write-week" data-series-write-week></span><div class="hide">'.$field.'</div>';
			$more = '<div class="util-annotation" data-series-write-date></div><div class="util-annotation series-write-tile-state">'.\Asset::icon('lock-fill').' '.s("À déplacer depuis les interventions").'</div>';
		}

		$h = \main\DesignUi::getFigureQuick(
			'<div class="series-write-tile-value">'.$value.'</div>',
			\main\DesignUi::getLegendItem(s("Récolte"), \main\DesignUi::getLegendMark('series-write-mark', '--series-write-color: var(--harvest)')),
			labelTop: TRUE,
			more: $more,
			attributes: [
				'data-wrapper' => 'harvestWeeksExpected'.$suffix,
				'data-series-write-tile' => 'harvest',
				'data-series-write-harvest-months' => $months ? '' : NULL,
			],
			class: 'util-figure-top-plain series-write-tile'
		);

		return $h;

	}

	/**
	 * La poubelle d'une étape (demandée le 2026-12-05) vide sa semaine, ou toutes les semaines de la récolte, comme on
	 * viderait le champ : la tuile revient à « À choisir » et sa marque quitte le rail (SeriesWrite.erase()). Elle ne
	 * demande pas de confirmation, une semaine se reposant d'un clic au rail, comme la poubelle d'une durée
	 * (\planning\DurationUi::getStepPanel()). Elle se range en bas de la tuile, au bout du matériel : à côté de la
	 * semaine, elle élargirait chaque tuile et ferait passer l'assistant sous la rangée. Une tuile sans semaine la
	 * cache (SeriesWrite.render()) ; choisie ou non, une tuile qui porte une semaine la montre.
	 */
	protected static function getFriseErase(): string {
		return '<a class="btn btn-only-icon btn-sm btn-outline-primary series-write-erase hide" data-series-write-erase>'.\Asset::icon('trash').'</a>';
	}

	/**
	 * Les tuiles de la frise dans l'ordre de leurs semaines (retour 169), que SeriesWrite.sortTiles() garde à chaque
	 * semaine choisie : une implantation sans semaine en tête, une récolte sans semaine à la fin, et à semaine égale
	 * l'ordre d'écriture. Une semaine s'écrit « 2027-W07 », qui se range comme du texte. Les autres interventions de la
	 * série n'ont pas de tuile (décidé le 2026-12-04) : elles se gèrent depuis sa liste d'interventions.
	 */
	protected function getFriseTiles(\util\FormUi $form, Cultivation $eCultivation, \Collection $cAction, string $suffix, bool $itinerary = FALSE): string {

		$tiles = [];

		// Une plantation sans semaine suit sa pépinière, une implantation sans pépinière tient la tête (sortTiles())
		$seedling = $eCultivation['actions'][ACTION_SEMIS_PEPINIERE] ?? '';

		// Une production installée a été semée et plantée une saison précédente : ni tuile ni semaine d'implantation à
		// poster, ses interventions restent telles qu'en base (SeriesLib::getPropertiesCultivation())
		$fqns = $eCultivation->isInstalled() ? [] : [ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION, ACTION_SEMIS_DIRECT];

		foreach($fqns as $fqn) {
			$tiles[] = [$eCultivation['actions'][$fqn] ?? ($fqn === ACTION_PLANTATION ? $seedling : ''), $this->getFriseActionTile($form, $eCultivation, $cAction[$fqn], $suffix, $itinerary)];
		}

		// Une production neuve (CultivationLib::getNew()) n'a encore ni semaines ni mois
		$weeks = ($eCultivation->offsetExists('harvestWeeksExpected') and $eCultivation->offsetExists('harvestMonthsExpected')) ? $eCultivation->getHarvestWeeksShown() : [];
		$tiles[] = [$weeks[0] ?? NULL, $this->getFriseHarvestTile($form, $eCultivation, $suffix, $itinerary)];

		// usort() est stable : à semaine égale, l'ordre d'écriture reste
		usort($tiles, fn(array $tile1, array $tile2) => [$tile1[0] === NULL, $tile1[0] ?? ''] <=> [$tile2[0] === NULL, $tile2[0] ?? '']);

		return implode('', array_column($tiles, 1));

	}

	/**
	 * Le matériel d'une étape, sous sa date, qui s'ouvre comme sa semaine : une boîte QuickInlineUi par-dessus la tuile,
	 * avec la saisie à suggestions de l'intervention (TaskUi, `tools`), bornée au matériel de l'action. Fermée, elle
	 * montre le premier matériel et le compte des autres, sur toutes les tuiles, ou un bouton d'ajout sur la tuile
	 * choisie seulement (seriesWrite.css). seriesWrite.js redessine la vue fermée à chaque choix (renderTools()).
	 */
	protected function getFriseTools(\util\FormUi $form, Cultivation $eCultivation, \work\Action $eAction, string $name, array $tools, string $id): string {

		$cTool = $eCultivation['cToolFrise']->find(fn(\work\Tool $eTool) => in_array($eTool['id'], $tools, TRUE));

		[
			'query' => $query,
			'results' => $results
		] = $form->autocomplete($name.'[]', '/work/tool:query', ['action' => $eAction['id'], 'structure' => $eCultivation['series']['structure']['id'], 'create' => TRUE, 'autocomplete' => $id.'-tools'], '#'.$id.'-tools', $cTool->makeArray(fn(\work\Tool $eTool) => \work\ToolUi::getAutocomplete($eTool)), FALSE, FALSE, [
			'placeholder' => s("Ajoutez du matériel"),
			'data-autocomplete-id' => 'tool',
			'data-autocomplete-width' => 'group'
		]);

		$count = $cTool->count();

		// Les deux liens qui ouvrent la boîte s'écrivent à la main plutôt que par QuickInlineUi::open() : le bouton
		// d'ajout n'est pas un lien util-quick. Le matériel s'ouvre au clavier sur chaque tuile
		$view = '<a tabindex="0" class="btn btn-dashed btn-xs series-write-tools-add'.($count > 0 ? ' hide' : '').'" data-quick-inline-open data-series-write-tools-add>'.\Asset::icon('plus-lg').' '.s("Matériel").'</a>';
		$view .= '<span class="series-write-tools-chosen'.($count === 0 ? ' hide' : '').'" data-series-write-tools-chosen>';
			$view .= \Asset::icon('tools').' ';
			$view .= '<a class="util-quick" tabindex="0" data-quick-inline-open><span class="series-write-tools-first" data-series-write-tools-first>'.($count === 0 ? '' : encode($cTool->first()['name'])).'</span><span class="series-write-tools-count" data-series-write-tools-count>'.$count.'</span></a>';
			$view .= ' <span class="color-muted series-write-tools-more" data-series-write-tools-more>'.($count > 1 ? s("+{value}", ['value' => $count - 1]) : '').'</span>';
		$view .= '</span>';

		$field = '<div class="util-quick-inline-fill-fields series-write-tools-search">'.$form->inputGroup($query).$results.'</div>';

		$h = '<div class="series-write-tools" id="'.$id.'-tools" data-series-write-tools>';
			$h .= '<div class="series-write-tools-links">';
				$h .= \main\QuickInlineUi::get($id.'-tools-box', $view, '', [], $field, class: 'util-quick-inline-float util-quick-inline-stack', local: TRUE);
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	private static function getActionsTileLabels(): array {

		return [
			ACTION_SEMIS_PEPINIERE => s("Semis pépinière"),
			ACTION_PLANTATION => s("Plantation"),
			ACTION_SEMIS_DIRECT => s("Semis direct"),
		];

	}

	public static function getMainUnitField(\util\FormUi $form, Cultivation $eCultivation, ?string $suffix = NULL): string {

		return $form->dynamicGroup($eCultivation, 'mainUnit'.$suffix, function(\PropertyDescriber $d) use($eCultivation, $suffix) {
			$d->attributes = ['onchange' => 'Cultivation.changeUnit(this, "'.$suffix.'")'];
		});

	}

	public static function getYieldExpectedField(\util\FormUi $form, Cultivation $eCultivation, ?string $suffix = NULL, string $after = ''): string {

		$h = $form->dynamicGroup($eCultivation, 'yieldExpected'.$suffix, function(\PropertyDescriber $d) use($eCultivation, $suffix, $after) {
			$d->unit = s("{value}&nbsp;/ m²", '<span data-ref="cultivation-unit-'.$suffix.'">'.self::p('mainUnit')->values[$eCultivation['mainUnit']].'</span>');
			if($after !== '') {
				$d->after = $after;
			}
		});

		if($eCultivation['harvestedByUnit']) {

			$h .= '<div data-ref="cultivation-weight-'.$suffix.'" '.($eCultivation['mainUnit'] !== Cultivation::KG ? 'hide' : '').'>';

			foreach(['bunch', 'unit'] as $unit) {

				if(array_key_exists($unit, $eCultivation['harvestedByUnit'])) {

					$h .= $form->dynamicGroup($eCultivation, $unit.'Weight'.$suffix);

				} else {
					$h .= $form->hidden($unit.'Weight', '');
				}

			}

			$h .= '</div>';

		}

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Cultivation::model()->describer($property, [
			'structure' => s("Ferme"),
			'sequence' => s("Itinéraire technique"),
			'plant' => s("Espèce"),
			'density' => s("Densité d'implantation"),
			'rows' => s("Nombre de rangs par planche"),
			'rowSpacing' => s("Espace inter-rangs"),
			'plantSpacing' => s("Espace sur le rang"),
			'stagger' => s("Quinconce"),
			'seedling' => s("Implantation"),
			'seedlingSeeds' => '<span class="cultivation-field-young-plant">'.s("Graines par plant").'</span><span class="cultivation-field-sowing">'.s("Graines par trou").'</span>',
			'harvested' => s("Récolte"),
			'yield' => s("Rendement obtenu"),
			'yieldExpected' => s("Objectif de rendement"),
			'mainUnit' => s("Unité de récolte principale"),
			'bunchWeight' => s("Poids d'une botte"),
			'unitWeight' => s("Poids d'une unité"),
			'harvestMonths' => s("Mois de récolte"),
			'harvestMonthsExpected' => s("Mois de récolte attendus"),
			'harvestWeeks' => s("Semaines de récolte"),
			'harvestWeeksExpected' => s("Semaines de récolte attendues"),
			'createdAt' => s("Créé le"),
		]);

		switch($property) {

			case 'yieldExpected' :
				$d->unit = fn(\util\FormUi $form, Cultivation $e) => s("{value}&nbsp;/ m²", self::p('mainUnit')->values[$e['mainUnit']]);
				break;

			case 'rowSpacing' :
				$d->unit = s("cm inter-rangs");
				$d->attributes['oninput'] = 'Cultivation.updateDensity(this)';
				break;

			case 'plantSpacing' :
				$d->unit = s("cm sur le rang");
				$d->attributes['oninput'] = 'Cultivation.updateDensity(this)';
				break;

			case 'rows' :
				$d->unit = s("rangs");
				$d->attributes['oninput'] = 'Cultivation.updateDensity(this)';
				break;

			case 'density' :
				$d->unit = s("plantes / m²");
				$d->attributes['oninput'] = 'Cultivation.updateDensity(this)';
				break;

			case 'harvested' :
				$d->values = \product\UnitUi::getBasicList();
				break;

			case 'plant' :
				$d->autocompleteBody = function(\util\FormUi $form, Cultivation $e) {
					$e->expects(['structure']);
					return [
						'structure' => $e['structure']['id'],
						'new' => TRUE
					];
				};
				new \plant\PlantUi()->query($d);
				break;

			case 'sequence' :
				new \sequence\SequenceUi()->query($d);
				break;

			case 'seedling' :
				$d->field = 'select';
				$d->values = [
					Cultivation::SOWING => s("Semis direct"),
					Cultivation::YOUNG_PLANT => s("Plant autoproduit"),
					Cultivation::YOUNG_PLANT_BOUGHT => s("Plant acheté")
				];
				$d->attributes = fn(\util\FormUi $form, $e) => [
					'onchange' => 'Cultivation.changeSeedling(this)'
				];
				break;

			case 'seedlingSeeds' :
				$d->unit = '<span class="cultivation-field-young-plant">'.s("graine(s) / plant").'</span><span class="cultivation-field-sowing">'.s("graine(s) / trou").'</span>';
				$d->group = fn($e) => [
					'data-action' => $e['seedling'] ?? ''
				];
				$d->attributes = [
					'onfocus' => 'this.select()'
				];
				break;

			case 'mainUnit' :
				$d->field = 'select';
				$d->required = TRUE;
				$d->values = \product\UnitUi::getBasicList();
				break;

			case 'unitWeight' :
				$d->unit = s("kg / unité");
				break;

			case 'bunchWeight' :
				$d->unit = s("kg / botte");
				break;

		}

		return $d;

	}

}
?>
