<?php
namespace series;

/**
 * La Pépinière, onglet de « Semences et plants » : les plateaux d'une année civile semaine par semaine, quelle que soit
 * la saison de leur série, et les séries en pépinière la semaine choisie. L'année est celle de la saison, ou celle que
 * ses deux flèches ont choisie sans changer la saison. Choisir une semaine recharge la page sans la faire défiler.
 */
class NurseryUi {

	public function __construct() {
		// L'en-tête des semaines et le quadrillage sont ceux du plan de culture (CultivationUi::getListSeason())
		\Asset::css('series', 'series.css');
		\Asset::css('series', 'place.css');
		\Asset::css('series', 'nursery.css');
		\Asset::js('series', 'nursery.js');
	}

	public function get(\structure\Structure $eStructure, \map\Configuration $eConfiguration, int $season, int $year, array $nursery, array $place, array $yearWeeks, array $weekMonths, ?string $week, array $groups, bool $open, ?int $trays, int $chosen, \Search $search): string {

		// Les liens d'une semaine et d'une année gardent l'état du bloc des plateaux, que nursery.js tient à jour quand il
		// change, et le tri de la liste. Ils gardent aussi la saison de la page : la semaine dit son année, et le lien
		// d'une année garde le numéro de la semaine choisie, ramené à la dernière semaine d'une année plus courte, ou
		// laisse la page choisir sa semaine quand l'année montrée n'en a pas. Le graphique choisi, désigné par son rang,
		// ne suit pas sur le lien d'une année ni sur celui d'une semaine d'une autre année : une autre année n'a pas les
		// mêmes plateaux
		$keep = '&open='.($open ? 1 : 0).($search->getSort() === NULL ? '' : '&sort='.$search->getSort());

		$url = fn(string $week) => \structure\StructureUi::urlCultivationNursery($eStructure, $season).'?week='.$week.$keep.($this->isOtherYear($week, $year) ? '' : '&chart='.$chosen);
		$urlYear = fn(int $year) => \structure\StructureUi::urlCultivationNursery($eStructure, $season).(
			($week === NULL) ?
				'?year='.$year :
				'?week='.sprintf('%04d-W%02d', $year, min(week_number($week), getWeeksInYear($year)))
		).$keep;

		$h = '<div id="nursery" class="nursery" onrender="SeriesNursery.fold(this)">';

			$h .= $this->getFigures($eConfiguration, $nursery, $place, $year);
			$h .= $this->getTrays($eStructure, $eConfiguration, $year, $nursery, $place, $yearWeeks, $weekMonths, $week, $url, $urlYear, $open, $trays, $chosen);

			if($week !== NULL) {
				$h .= $this->getList($eStructure, $week, $groups, $nursery['cToolChoice'], $url, $search);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une semaine d'une autre année que celle montrée. Le menu des semaines (CalendarUi::getWeek()) bâtit son lien sur
	 * une semaine à remplacer, « __CURRENT__ », dont l'année n'est pas lisible : il garde le graphique choisi, même
	 * pour une semaine d'une autre année choisie par ses propres flèches, où ce rang peut désigner un autre plateau.
	 */
	protected function isOtherYear(string $week, int $year): bool {
		return (is_week($week) and week_year($week) !== $year);
	}

	/**
	 * Les flèches de l'année précédente et de la suivante, éteintes au-delà des saisons que la page ouvre. Le titre du
	 * bloc nomme déjà l'année : rien ne s'écrit entre les flèches.
	 */
	protected function getYearSteps(\map\Configuration $eConfiguration, int $year, \Closure $urlYear): string {

		return \main\DesignUi::getPeriodSteps(
			$eConfiguration->checkSeason($year - 1) ? $urlYear($year - 1) : NULL,
			'',
			$eConfiguration->checkSeason($year + 1) ? $urlYear($year + 1) : NULL
		);

	}

	/**
	 * La surface de la pépinière, puis le pic de remplissage, la semaine la plus chargée en part de la surface, et les
	 * semaines où la place manque. Sans surface, sa tuile attend d'être renseignée, et le pic se dit en m². Sans
	 * plateau dans l'année, la surface reste seule, à renseigner avant les plateaux. Chaque intitulé se lit au-dessus de
	 * sa valeur, à la même place dans toute la rangée.
	 */
	protected function getFigures(\map\Configuration $eConfiguration, array $nursery, array $place, int $year): string {

		$area = $place['area'];

		$tiles = [$this->getFigureArea($eConfiguration, $area)];

		if($nursery['cTool']->notEmpty() and $area !== NULL) {

			$occupied = $place['values'][$place['busiest']];

			// Le pic au-delà de la surface et une semaine qui manque de place passent à l'orange d'alerte
			$tiles[] = \main\DesignUi::getFigure(
				s("{value} %", \util\TextUi::number(round($occupied / $area * 100), 0)),
				s("Pic de remplissage"),
				tone: ($occupied > $area) ? 'warning' : '',
				annotation: s("{value} m²", \util\TextUi::number(round($occupied, 1), NULL)),
				labelTop: TRUE
			);

			$tiles[] = \main\DesignUi::getFigure(
				p("{value} semaine", "{value} semaines", count($place['short'])),
				s("Manque de place"),
				tone: ($place['short'] !== []) ? 'warning' : '',
				annotation: $this->writeRuns($place['runs'], $year),
				labelTop: TRUE
			);

		} else if($nursery['cTool']->notEmpty()) {

			$occupied = $place['values'][$place['busiest']];

			$tiles[] = \main\DesignUi::getFigure(s("{value} m²", \util\TextUi::number(round($occupied, 1), NULL)), s("Pic de remplissage"), labelTop: TRUE);

		}

		return \main\DesignUi::getFigures($tiles, 'mb-2');

	}

	/**
	 * La surface de la pépinière, qui ouvre son formulaire à qui peut le modifier. Sans surface, la page ne sait pas dire
	 * où la place manque : la tuile attend la valeur au lieu d'un chiffre.
	 */
	protected function getFigureArea(\map\Configuration $eConfiguration, ?int $area): string {

		$url = $eConfiguration['canWrite'] ? $this->urlArea($eConfiguration) : NULL;

		if($area !== NULL) {
			return \main\DesignUi::getFigure(s("{value} m²", \util\TextUi::number($area)), s("Surface de la pépinière"), $url, labelTop: TRUE);
		}

		return \main\DesignUi::getFigure(s("À renseigner"), s("Surface de la pépinière"), $url, ($url === NULL) ? 'muted' : 'todo', labelTop: TRUE);

	}

	protected function urlArea(\map\Configuration $eConfiguration): string {
		return '/map/configuration:updateNursery?structure='.$eConfiguration['structure']['id'].'&id='.$eConfiguration['id'];
	}

	/**
	 * Des suites de semaines (NurseryLib::getRuns()) écrites « s2 à s4, s6 à s9 ». Elles sont toutes de l'année montrée
	 * (NurseryLib::getWeeks()), writeWeek() les écrit donc sans année.
	 */
	protected function writeRuns(array $runs, int $year): string {

		return implode(', ', array_map(fn(array $run) => ($run[0] === $run[1]) ?
			$this->writeWeek($run[0], $year) :
			s("{from} à {to}", ['from' => $this->writeWeek($run[0], $year), 'to' => $this->writeWeek($run[1], $year)]), $runs));

	}

	/**
	 * Une semaine écrite « s12 » dans l'année montrée, et « s1, 2026 » hors d'elle, comme la fiche d'une série
	 * (SeriesSheetUi) : la Pépinière d'une année porte aussi les séries de la saison suivante, dont la plantation peut
	 * tomber l'année d'après.
	 */
	protected function writeWeek(string $week, int $year): string {

		return (week_year($week) === $year) ?
			s("s{value}", week_number($week)) :
			s("s{week}, {year}", ['week' => week_number($week), 'year' => week_year($week)]);

	}

	/**
	 * Un bloc dépliable sur son titre (util-fold) : une rangée de jetons choisit le graphique, la pépinière entière à
	 * l'arrivée, puis chaque plateau, et un jeton porte une alerte dès qu'une semaine de l'année dépasse la surface ou
	 * le stock. Sous les jetons, l'en-tête des semaines du plan de culture, puis le seul graphique choisi, sur toute la
	 * largeur, à l'échelle de son plus fort. Un seul quadrillage des semaines court de l'en-tête au graphique, comme sur
	 * l'assolement (nursery.css). Les flèches de l'année suivent le chevron du titre, et y restent quand le bloc est replié. Une année sans
	 * plateau garde ses jetons, pour montrer où la surface et les plateaux se renseignent, et dit ce qui manque dessous ;
	 * une année sans rien en pépinière n'a que sa phrase. Les plateaux qui ne comptent aucun plateau dans l'année
	 * suivent ceux de l'année, éteints, avec leur stock et sans barre.
	 */
	protected function getTrays(\structure\Structure $eStructure, \map\Configuration $eConfiguration, int $year, array $nursery, array $place, array $yearWeeks, array $weekMonths, ?string $week, \Closure $url, \Closure $urlYear, bool $open, ?int $trays, int $chosen): string {

		$body = '';

		if($week === NULL) {

			$body .= \main\DesignUi::getBlockEmpty(s("Aucune série n'est en pépinière en {value}", $year), buttons: '<a href="'.\structure\StructureUi::urlCultivationSeries($eStructure, season: $year).'" class="btn btn-primary">'.s("Saisir mon plan de culture").'</a>');

		} else if($nursery['cTool']->empty()) {

			$charts = [['label' => s("Surface"), 'short' => FALSE, 'unused' => FALSE, 'params' => '']];

			foreach($nursery['cToolUnused'] as $eTool) {
				$charts[] = $this->getTrayUnused($eTool);
			}

			$body .= $this->getChips($eStructure, $charts, $chosen, $trays);
			$body .= \main\DesignUi::getEmpty(s("Pour voir le remplissage de la pépinière, indiquez les plateaux que vous utilisez sur chaque semis en pépinière."), attributes: ['class' => 'mb-0']);
			$body .= $this->getParams($charts, $chosen);

		} else {

			$max = max(max($place['values']), $place['area'] ?? 0);

			$charts = [[
				'label' => s("Surface"),
				'short' => ($place['short'] !== []),
				'unused' => FALSE,
				'max' => s("{value} m²", \util\TextUi::number(round($max, 1), NULL)),
				'params' => '',
				'chart' => $this->getChart($this->onYear($place['values'], $yearWeeks), $max, $place['area'], $week, $url),
			]];

			foreach($nursery['cTool'] as $eTool) {

				$values = [];

				foreach($yearWeeks as $yearWeek) {
					$values[$yearWeek] = $nursery['weeks'][$yearWeek]['trays'][$eTool['id']] ?? 0;
				}

				// Un stock plus haut que le plus fort besoin donne l'échelle, pour que son pointillé reste dans le graphique
				$max = max($eTool['peak'], $eTool['stock'] ?? 0);

				// L'alerte compte son plus fort besoin de l'année, les semaines que la surface, les chiffres de tête et les
				// barres comptent aussi
				$charts[] = [
					'label' => encode($eTool['name']),
					'short' => ($eTool['stock'] !== NULL and $eTool['peak'] > $eTool['stock']),
					'unused' => FALSE,
					'max' => $max,
					'params' => $this->getTrayParams($eTool),
					// Un stock à zéro sans aucun besoin ne trace pas de seuil : l'échelle serait nulle
					'chart' => $this->getChart($values, $max, ($max > 0) ? $eTool['stock'] : NULL, $week, $url, limitValue: TRUE),
				];

			}

			foreach($nursery['cToolUnused'] as $eTool) {
				$charts[] = $this->getTrayUnused($eTool) + [
					'max' => $eTool['stock'] ?? 0,
					'chart' => $this->getChart(array_fill_keys($yearWeeks, 0), $eTool['stock'] ?? 0, ($eTool['stock'] ?? 0) > 0 ? $eTool['stock'] : NULL, $week, $url),
				];
			}

			$body .= $this->getChips($eStructure, $charts, $chosen, $trays);

			$body .= '<div class="util-table nursery-trays">';

				$body .= '<div class="util-table-row">';
					$body .= '<div>'.new CultivationUi()->getListSeason(new \map\Configuration(), $year, hasWeeks: TRUE, weekMonths: $weekMonths, soilYears: TRUE).'</div>';
				$body .= '</div>';

				foreach($charts as $position => $chart) {
					$body .= '<div class="util-table-row'.($position === $chosen ? '' : ' hide').'" data-chart="'.$position.'">';
						$body .= '<div>';
							// Le plus fort du graphique écrit au départ de son trait, en chiffre seul pour un plateau
							$body .= '<div class="util-bars-max"><b class="nursery-max">'.$chart['max'].'</b></div>';
							$body .= $chart['chart'];
						$body .= '</div>';
					$body .= '</div>';
				}

				// Avec $weekMonths, la configuration, la saison et les jours de l'axe configuré ne sont pas lus
				$body .= '<div class="nursery-trays-grid">'.new CultivationUi()->getWeeklyListGrid(new \map\Configuration(), 0, 0, $weekMonths).'</div>';

			$body .= '</div>';

			$body .= $this->getParams($charts, $chosen);

		}

		// Les flèches suivent le chevron du pli, sur sa rangée : le titre passe à la ligne avant elles
		$h = \main\DesignUi::getFold(\main\DesignUi::getTitle(NULL, '<div class="util-title-main"><h3 class="mb-0">'.\main\DesignUi::getFoldHead(s("Remplissage de la pépinière en {value}", $year), 'SeriesNursery.toggle(this)').'</h3>'.$this->getYearSteps($eConfiguration, $year, $urlYear).'</div>'), $body, $open, 'util-block');

		return $h;

	}

	/**
	 * Les paramètres de la pastille choisie, sous le graphique : le bloc grandit de leur ligne quand la pastille en a, et
	 * rien au-dessus du graphique ne bouge d'une pastille à l'autre.
	 */
	protected function getParams(array $charts, int $chosen): string {

		$h = '<div class="nursery-params">';
			foreach($charts as $position => $chart) {
				if($chart['params'] !== '') {
					$h .= '<div class="nursery-param'.($position === $chosen ? '' : ' hide').'" data-chart="'.$position.'">'.$chart['params'].'</div>';
				}
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Un plateau qui ne compte aucun plateau dans l'année, faute de semis ou de plants renseignés : son jeton éteint et
	 * ses paramètres, sans alerte.
	 */
	protected function getTrayUnused(\work\Tool $eTool): array {

		return [
			'label' => encode($eTool['name']),
			'short' => FALSE,
			'unused' => TRUE,
			'params' => $this->getTrayParams($eTool),
		];

	}

	/**
	 * Les jetons des graphiques, la surface puis chaque plateau, grisé quand l'année ne s'en sert pas, et au bout celui
	 * qui ajoute un plateau, pour qui peut écrire le matériel.
	 */
	protected function getChips(\structure\Structure $eStructure, array $charts, int $chosen, ?int $trays): string {

		$h = '';

		foreach($charts as $position => $chart) {

			$label = $chart['label'];

			if($chart['short']) {
				$label .= ' <span class="util-text-state util-deck-accent-danger">'.\Asset::icon('exclamation-circle').'</span>';
			}

			$h .= \main\DesignUi::getChip('a', $label, $position === $chosen, $chart['unused'] ? ['link', 'off'] : ['link'], attributes: [
				'data-chart' => $position,
				'onclick' => 'SeriesNursery.chart(this)',
			]);

		}

		if($trays !== NULL) {
			$h .= $this->getTrayCreate($eStructure, $trays);
		}

		return \main\DesignUi::getChips($h, 'scroll', 'mb-1');

	}

	/**
	 * Les valeurs d'une semaine occupée sur chaque semaine de l'année, 0 hors de la pépinière.
	 */
	protected function onYear(array $values, array $yearWeeks): array {
		return array_map(fn(string $week) => $values[$week] ?? 0, array_combine($yearWeeks, $yearWeeks));
	}

	protected function urlTool(\work\Tool $eTool): string {
		return '/work/tool:update?structure='.$eTool['structure']['id'].'&id='.$eTool['id'];
	}

	/**
	 * La pastille qui ouvre la création d'un plateau, au bout des pastilles : « + » seul quand la structure a déjà ses
	 * plateaux, nommée tant qu'elle n'en a aucun. Le formulaire du matériel recharge la page à l'enregistrement.
	 */
	protected function getTrayCreate(\structure\Structure $eStructure, int $trays): string {

		$url = '/work/tool:create?structure='.$eStructure['id'].'&routineName=tray';

		if($trays === 0) {
			return \main\DesignUi::getChip('a', \Asset::icon('plus').' '.s("Ajouter un plateau"), states: ['link'], attributes: ['href' => $url]);
		} else {
			return \main\DesignUi::getChip('a', \Asset::icon('plus'), states: ['link'], attributes: ['href' => $url]);
		}

	}

	/**
	 * Les paramètres d'un plateau, au-dessus de sa frise : son stock, ses mottes, puis le bouton qui fait renseigner le
	 * stock quand il manque, ou la roue qui ouvre son formulaire pour qui peut le modifier, le lien vers sa fiche sinon.
	 * La roue n'a pas de texte, pour ne pas se lire comme une pastille de plus.
	 */
	protected function getTrayParams(\work\Tool $eTool): string {

		$h = '';

		if($eTool['stock'] !== NULL) {
			$h .= '<b>'.p("{value} plateau en stock", "{value} plateaux en stock", $eTool['stock']).'</b> ';
		}

		$h .= '<span class="util-annotation">'.p("{value} motte", "{value} mottes", $eTool['routineValue']['value']).' · '.s("{length} × {width} cm", ['length' => $eTool['routineValue']['length'], 'width' => $eTool['routineValue']['width']]).'</span>';

		if($eTool['stock'] === NULL and $eTool['canWrite']) {
			$h .= ' <a href="'.$this->urlTool($eTool).'" class="btn btn-sm btn-outline-primary">'.s("stock à renseigner").'</a>';
		} else if($eTool['canWrite']) {
			$h .= ' <a href="'.$this->urlTool($eTool).'" class="btn btn-sm btn-only-icon btn-color-primary">'.\Asset::icon('gear-fill').'</a>';
		} else {
			$h .= ' <a href="'.\work\ToolUi::url($eTool).'" class="btn btn-sm btn-outline-primary">'.s("Voir le plateau").'</a>';
		}

		return $h;

	}

	/**
	 * Une valeur semaine par semaine sur l'année, en barres fines (util-bars-thin) : la semaine choisie pleine, et un lien
	 * par semaine qui l'ouvre sans déplacer la page (data-ajax-keep-scroll). Un seuil, le stock d'un plateau ou la surface
	 * de la pépinière, est un pointillé sur toute l'année (util-bars-limit), la part de chaque barre au-dessus de lui en
	 * orange (--short). Avec $limitValue, le stock d'un plateau est écrit au départ de son pointillé, comme le plus fort
	 * au départ de son trait, sauf quand il est lui-même le plus fort, déjà écrit au-dessus du graphique.
	 */
	protected function getChart(array $values, float $max, ?int $limit, string $week, \Closure $url, bool $limitValue = FALSE): string {

		// Le stock écrit au départ de son pointillé se place sur la hauteur des seules barres, dans un bloc à lui
		$limitWritten = ($limitValue and $limit !== NULL and $limit < $max);

		$h = $limitWritten ? '<div class="nursery-chart">' : '';

		$h .= '<div class="util-bars util-bars-thin color-production'.($limit !== NULL ? ' util-bars-limit' : '').'" style="--bars: '.count($values).($limit !== NULL ? '; --bars-limit: '.round($limit / $max, 4) : '').'">';

			foreach($values as $valueWeek => $value) {

				$style = '--bar: '.($max > 0 ? round($value / $max, 4) : 0);

				if($limit !== NULL and $value > $limit) {
					$style .= '; --short: '.round(($value - $limit) / $value, 4);
				}

				$h .= '<a href="'.$url($valueWeek).'" data-ajax-keep-scroll'.($valueWeek === $week ? ' class="util-bars-selected"' : '').' style="'.$style.'"></a>';

			}

		$h .= '</div>';

		// Après les barres, pour passer devant elles sans couche à soi
		if($limitWritten) {
			$h .= '<div class="nursery-limit" style="--bars-limit: '.round($limit / $max, 4).'"><b class="nursery-max">'.$limit.'</b></div>';
			$h .= '</div>';
		}

		return $h;

	}

	protected function getList(\structure\Structure $eStructure, string $week, array $groups, \Collection $cToolChoice, \Closure $url, \Search $search): string {

		$count = array_sum(array_map(fn(\Collection $cCultivation) => $cCultivation->count(), $groups));

		$canDone = FALSE;

		foreach($groups as $cCultivation) {
			$canDone = ($canDone or $cCultivation->find(fn(Cultivation $eCultivation) => $eCultivation['eTaskNext']['canDone'] ?? FALSE)->notEmpty());
		}

		// « Fait » est la coche du planning (`PlanningTask.done()`), et la saisie du temps qui la suit sa feuille
		// (`TaskCardUi::getSheet()`) : la liste leur donne la structure, la semaine du jour et son origine
		if($canDone) {
			\Asset::css('planning', 'planning.css');
			\Asset::js('planning', 'planning.js');
		}

		// La semaine choisie est toujours dans l'année montrée : une semaine d'une autre année y montre la sienne
		$year = week_year($week);

		// La semaine se change comme au planning, entre ses deux flèches ou par son menu, à l'adresse d'un clic sur une
		// semaine du graphique : une semaine hors de l'année montre son année, sans changer de saison (nursery.p.php). Le
		// titre de la page est le h1, la semaine titre la liste
		$h = new \planning\CalendarUi()->getWeek($eStructure, $week, $url, level: 2, label: s("En pépinière semaine {week}, {year}", ['week' => week_number($week), 'year' => week_year($week)]));

		if($count === 0) {
			return $h.\main\DesignUi::getBlockEmpty(s("Aucune série n'est en pépinière en {value}", s("s{value}", week_number($week))));
		}

		// Le rang entier mène à sa série, à toutes les largeurs, et ses gestes gardent leur action
		$h .= '<table class="tr-even util-table-stack util-list-cards util-link-cover-wide"'.($canDone ? ' data-planning-task-scope data-structure="'.$eStructure['id'].'" data-week="'.\Clock::week().'" data-origin="nursery"' : '').'>';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.$this->getSortLink($search, NULL, s("Culture"), $url($week)).'</th>';
					// Trier par plateau groupe la liste par plateau, trier par surface la met à plat
					$h .= '<th class="text-end">'.$this->getSortLink($search, 'tray', s("Plateaux"), $url($week)).'</th>';
					$h .= '<th class="text-end hide-sm-down">'.$this->getSortLink($search, 'area-', s("Surface"), $url($week)).'</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			// Triée par surface, la liste est à plat, sans tête de groupe
			$property = ($search->getSort() === NULL) ? NULL : rtrim($search->getSort(), '+-');

			foreach($groups as $key => $cCultivation) {

				if($property !== 'area') {
					$h .= $this->getListGroup($cCultivation, ($property === 'tray') ? $this->getListGroupTray($cCultivation) : $this->getListGroupWeek($key, $cCultivation, $year));
				}

				$h .= '<tbody class="tbody-group-sub">';
					foreach($cCultivation as $eCultivation) {
						$h .= $this->getListRow($eCultivation, $cToolChoice, $year, $property === 'tray');
					}
				$h .= '</tbody>';

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * La tête d'un groupe de la liste, son titre puis les totaux de ses plateaux et de sa surface. C'est l'intertitre de
	 * la liste des factures (InvoiceUi::getList()) : un tbody nu dans un tableau tr-even, qui la pose au téléphone sur le
	 * fond de la page, hors des cartes des rangs.
	 */
	protected function getListGroup(\Collection $cCultivation, string $title): string {

		$trays = 0;
		$area = 0.0;

		foreach($cCultivation as $eCultivation) {
			$trays += $eCultivation['trays'] ?? 0;
			$area += $eCultivation['area'] ?? 0;
		}

		$totals = [
			'trays' => ($trays > 0) ? p("{value} plateau", "{value} plateaux", $trays) : '',
			'area' => ($area > 0) ? s("{value} m²", \util\TextUi::number(round($area, 1), NULL)) : '',
		];

		$h = '<tbody class="tbody-group-head">';
			$h .= '<tr class="tr-title">';
				$h .= '<td>';
					$h .= $title;
					if($trays > 0) {
						$h .= '<div class="util-annotation hide-md-up">'.implode(' · ', array_filter($totals)).'</div>'; // second rendu des totaux du groupe : leurs colonnes partent au téléphone, et aucune grille ne ramène deux cellules sous le titre
					}
				$h .= '</td>';
				$h .= '<td class="text-end hide-sm-down">'.$totals['trays'].'</td>';
				$h .= '<td class="text-end hide-sm-down">'.$totals['area'].'</td>';
				$h .= '<td class="hide-sm-down"></td>';
			$h .= '</tr>';
		$h .= '</tbody>';

		return $h;

	}

	/**
	 * Le titre d'un groupe de la liste sans tri : sa semaine de plantation, et ce qu'elle a d'estimé.
	 */
	protected function getListGroupWeek(string $end, \Collection $cCultivation, int $year): string {

		$h = s("À planter en {week}", ['week' => $this->writeWeek($end, $year)]);
		$h .= ' '.\main\DesignUi::getCounter($cCultivation->count());

		$state = $this->getGroupState($cCultivation);

		if($state !== NULL) {
			$h .= ' <span class="util-annotation">'.$state.'</span>';
		}

		return $h;

	}

	/**
	 * Le titre d'un groupe de la liste triée par plateau : le nom du plateau, ou « Sans plateau ».
	 */
	protected function getListGroupTray(\Collection $cCultivation): string {

		$eToolTray = $cCultivation->first()['eToolTray'];

		$h = $eToolTray->empty() ? s("Sans plateau") : encode($eToolTray['name']);
		$h .= ' '.\main\DesignUi::getCounter($cCultivation->count());

		return $h;

	}

	/**
	 * La prochaine intervention à faire d'une culture en pépinière, son semis puis sa plantation, et sa coche, celle
	 * du planning (`taskWeek:doDone`, `origin=nursery`), que sa réponse redessine faite.
	 */
	public function getTaskDone(Task $eTask): string {

		$h = '<div id="nursery-task-'.$eTask['id'].'" data-planning-task-card data-task="'.$eTask['id'].'">';

			$label = match($eTask['action']['fqn']) {
				ACTION_SEMIS_PEPINIERE => s("Semis fait"),
				ACTION_PLANTATION => s("Plantation faite"),
				default => s("Fait"),
			};

			if($eTask->isTodo()) {
				$h .= '<a class="btn btn-sm btn-outline-primary" data-planning-task-done>'.\Asset::icon('check-lg').' '.$label.'</a>';
			} else {
				$h .= '<span class="color-success">'.\Asset::icon('check-lg').' '.$label.'</span>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que la tête d'un groupe dit de sa semaine de plantation quand elle est estimée, pour tout le groupe ou une
	 * partie, rien quand chaque série du groupe a sa plantation.
	 */
	protected function getGroupState(\Collection $cCultivation): ?string {

		$estimated = $cCultivation->find(fn(Cultivation $eCultivation) => $eCultivation['nurseryEndKind'] !== 'plantation')->count();

		if($estimated === $cCultivation->count()) {
			return s("plantation estimée");
		} else if($estimated > 0) {
			return p("dont {value} série à date estimée", "dont {value} séries à date estimée", $estimated);
		} else {
			return NULL;
		}

	}

	/**
	 * Un en-tête qui trie la liste, sur le dessin de `\Search::linkSort()`, en deux états plutôt qu'en trois : le
	 * premier clic trie, le second rend la liste groupée par semaine de plantation, qui est sa vue sans tri. Sans $sort,
	 * l'en-tête mène à cette vue, et la marque quand elle est montrée.
	 */
	protected function getSortLink(\Search $search, ?string $sort, string $label, string $url): string {

		$active = ($search->getSort() === $sort);

		$h = '<span style="white-space: nowrap">';
			$h .= '<a href="'.(($active or $sort === NULL) ? \util\HttpUi::removeArgument($url, 'sort') : \util\HttpUi::setArgument($url, 'sort', $sort)).'" style="white-space: initial">'.$label.'</a>';
			if($active) {
				$h .= '&nbsp;'.\Asset::icon(($sort !== NULL and str_ends_with($sort, '-')) ? 'sort-alpha-down-alt' : 'sort-alpha-down');
			}
		$h .= '</span>';

		return $h;

	}

	/**
	 * Un rang de la liste. Groupée par plateau, la liste dit le plateau dans la tête du groupe, et le rang n'en garde que
	 * le nombre.
	 */
	protected function getListRow(Cultivation $eCultivation, \Collection $cToolChoice, int $year, bool $byTray = FALSE): string {

		$eSeries = $eCultivation['series'];
		$color = $eCultivation['plant']['color'];
		$without = ($eCultivation['trays'] === NULL);

		$annotation = [];
		$annotation[] = ($eCultivation['youngPlants'] === NULL) ?
			s("plants non renseignés") :
			p("{value} plant", "{value} plants", $eCultivation['youngPlants']);
		$annotation[] = s("semée en {week}", ['week' => $this->writeWeek($eCultivation['nurseryStart'], $year)]);

		// La série en marque diluée, à la teinte de l'espèce, et non en lien : le rang entier mène déjà à elle
		$annotation[] = '<span class="badge"'.($color === NULL ? '' : ' style="'.\util\ColorUi::getBadgeStyle($color).'"').'>'.encode($eSeries['name']).'</span>';

		if($eCultivation['cToolTrayOther']->notEmpty()) {
			$annotation[] = s("aussi prévue en {tools}", ['tools' => implode(', ', $eCultivation['cToolTrayOther']->makeArray(fn(\work\Tool $eTool) => encode($eTool['name'])))]);
		}

		$h = '<tr class="tr-sub">';

			$h .= '<td class="util-list-subject">';
				$h .= '<div class="nursery-list-species">';
					$h .= \plant\PlantUi::getVignette($eCultivation['plant'], '2rem');
					$h .= '<div>';
						$h .= '<a href="'.SeriesUi::url($eSeries).'" class="util-link-cover"><b>'.encode($eCultivation['plant']['name']).'</b></a>';
						// Le point reste avec ce qu'il suit, pour qu'un retour à la ligne avant la série ne le laisse pas seul
						$h .= '<div class="util-annotation">'.implode('&nbsp;· ', $annotation).'</div>';
					$h .= '</div>';
				$h .= '</div>';
			$h .= '</td>';

			$h .= '<td class="text-end util-unit util-table-stack-action">';
				if($without === FALSE) {
					$h .= '<div class="nursery-list-trays">';
						$h .= '<b class="font-xl">'.$eCultivation['trays'].'</b>';
						if($byTray === FALSE) {
							$h .= '<span class="util-annotation">'.encode($eCultivation['eToolTray']['name']).'</span>';
						}
					$h .= '</div>';
				} else if($eCultivation['eToolTray']->empty()) {
					$h .= $this->getTrayChoice($eCultivation, $cToolChoice);
				} else {
					$h .= \util\TextUi::none();
				}
			$h .= '</td>';

			$h .= '<td class="text-end util-unit hide-sm-down">';
				$h .= ($eCultivation['area'] !== NULL) ? s("{value} m²", \util\TextUi::number(round($eCultivation['area'], 1), NULL)) : '';
			$h .= '</td>';

			$eTask = $eCultivation['eTaskNext'];

			$h .= '<td class="text-end util-unit">';
				if($eTask->notEmpty() and $eTask['canDone']) {
					$h .= $this->getTaskDone($eTask);
				}
			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	/**
	 * « Choisir un plateau » d'un semis qui n'en porte pas : une liste des plateaux que le semis accepte, dont chacun
	 * s'enregistre sur le semis et recharge la page. Sans le droit d'écrire l'intervention, ou sans plateau à proposer,
	 * le bouton mène à la série.
	 */
	protected function getTrayChoice(Cultivation $eCultivation, \Collection $cToolChoice): string {

		$eTask = $eCultivation['eTaskSeedling'];

		if($eTask['canTray'] === FALSE or $cToolChoice->empty()) {
			return '<a href="'.SeriesUi::url($eCultivation['series']).'" class="btn btn-sm btn-outline-muted">'.s("Choisir un plateau").'</a>';
		}

		$h = '<a data-dropdown="bottom-end" class="btn btn-sm btn-outline-muted dropdown-toggle">'.s("Choisir un plateau").'</a>';
		$h .= '<div class="dropdown-list">';
			foreach($cToolChoice as $eTool) {
				$h .= '<a data-ajax="/series/task:doUpdateTray" post-id="'.$eTask['id'].'" post-structure="'.$eTask['structure']['id'].'" post-tool="'.$eTool['id'].'" class="dropdown-item">'.encode($eTool['name']).'</a>';
			}
		$h .= '</div>';

		return $h;

	}

}
?>
