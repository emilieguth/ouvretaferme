<?php
namespace planning;

/**
 * L'écran des récoltes d'une semaine : une ligne par culture, les jours de lundi à dimanche, et la somme
 * de la semaine à droite.
 *
 * Les sept jours sont les plis d'un `util-bellows` en colonnes (piste D de la planche des jours) : un jour
 * fermé est une bande, son nom écrit à la verticale en tête et une marque sur chaque ligne où il porte une
 * récolte ; le jour ouvert (`open`, `HarvestWeekLib::getDays()`) n'a plus de bande, et son panneau montre
 * le contenu du jour. Un clic sur une bande y ouvre le panneau (`MainBellows`, `bellows.js`),
 * sans aller-retour : chaque cellule porte déjà sa marque et son contenu. Les jours à venir sont des
 * bandes inactives.
 *
 * Qui peut saisir (`$canHarvest`) trouve dans le jour ouvert ses gestes : une quantité qui se remplace en
 * `util-quick` et son « + » qui ajoute, le même « + » seul sur une case vide, et la ligne qui ouvre au clavier la saisie du jour ouvert,
 * à défaut du jour proposé sur une semaine passée qu'on lit sans jour ouvert (`proposed`, `HarvestWeekLib::getDays()`).
 *
 * Le « + » d'une culture sans part ouvre le pavé (`HarvestKeypadUi`), le même que celui de l'écran par espèce ;
 * une culture récoltée par variété ou par calibre garde, en saisie rapide, un champ dans chaque case vide du jour
 * ouvert (`getCell()`) et son « + ». Une case déjà récoltée garde sa quantité, qui ouvre le pavé en remplacement.
 *
 * Les ventes à venir et le stock (`$sales`, une autre préférence du membre, V47) prennent deux colonnes entre
 * la série et lundi pour qui la structure ouvre la vente, sous le jeton des ventes et le titre Stock (`getSalesHead()`),
 * la même tête à l'écran par espèce. Toutes les séries d'une espèce partagent ces chiffres (`HarvestWeekLib::prepareSales()`) :
 * seul l'intertitre de l'espèce les dit (`getSection()`), et chaque ligne garde ses deux cases vides, pour que les
 * plis gardent leur rang d'une ligne à l'autre (`bellows.js`).
 *
 * La colonne Temps (`$time`), sur une structure qui suit le temps de travail, écrit dans le panneau de chaque jour passé le temps
 * de la récolte après sa quantité, « 15 kg · 12 min », puis le « + » (`getQuantitiesWithAdd()`, retour 38), aux deux
 * écrans, et ajoute au pavé la case Temps de travail.
 *
 * Une culture récoltée par variété ou par calibre range ses parts sous sa ligne (`getPart()`), une
 * sous-ligne par couple, chacune avec ses plis et ses gestes ; la ligne de la culture n'en garde que les
 * totaux, en texte : remplacer un total réparti entre plusieurs couples ne dirait pas lequel change.
 *
 * Une saisie répond par `getRow()` sur les seules lignes touchées, `#planning-harvest-<id>` : la ligne
 * se rend seule, à partir de ce que la page a préparé et de rien d'autre, sans rien changer au reste.
 */
class HarvestWeekUi {

	public function __construct(protected bool $time = FALSE) {

		\Asset::css('planning', 'planning.css');
		\Asset::css('series', 'task.css');
		\Asset::js('planning', 'planning.js');
		\Asset::css('series', 'timesheet.css');
		\Asset::js('series', 'timesheet.js');
		\Asset::js('main', 'bellows.js');

	}

	/**
	 * Sans `$open`, l'écran s'ouvre sur aujourd'hui dans la semaine courante ; une semaine passée s'ouvre sans
	 * jour ouvert, sauf en saisie rapide, qui ouvre le jour proposé (`harvestWeek.p.php`).
	 */
	public static function url(\structure\Structure $eStructure, ?string $week = NULL, ?string $open = NULL): string {

		$url = \structure\StructureUi::urlStructure($eStructure).'/planning/recoltes';

		if($week !== NULL and $week !== \Clock::week()) {
			$url .= '/'.$week;
		}

		if($open !== NULL) {
			$url .= '?'.http_build_query(['open' => $open]);
		}

		return $url;

	}

	/**
	 * La saisie détaillée du pavé d'une case (`harvestWeek:open`). Une part (`$part`, `HarvestWeekLib::getPart()`)
	 * ouvre la saisie sur son couple, posé même vide : c'est ce qui distingue « Non spécifiée » de la culture
	 * entière. Une intervention (`$eTask`) ouvre la saisie dans son unité (`HarvestWeekLib::getTaskChosen()`), et
	 * une autre unité sans intervention se nomme (`$unit`).
	 */
	public static function urlOpen(\structure\Structure $eStructure, string $week, \series\Cultivation $eCultivation, string $date, string $mode, array $part = [], \series\Task $eTask = new \series\Task(), ?string $unit = NULL): string {

		$arguments = [
			'id' => $eStructure['id'],
			'week' => $week,
			'cultivation' => $eCultivation['id'],
			'date' => $date,
			'mode' => $mode,
		];

		if($part !== []) {
			$arguments += self::getCoupleArguments($part);
		}

		if($eTask->notEmpty()) {
			$arguments['task'] = $eTask['id'];
		}

		if($unit !== NULL) {
			$arguments['harvestUnit'] = $unit;
		}

		return '/planning/harvestWeek:open?'.http_build_query($arguments);

	}

	/**
	 * La saisie détaillée du pavé d'un jour de la ligne hors série (M-HorsSerie-2b), en remplacement sur la récolte
	 * que la case désigne.
	 */
	public static function urlOpenOutside(\structure\Structure $eStructure, string $week, \plant\Plant $ePlant, string $date, string $mode, \series\Task $eTask = new \series\Task(), bool $species = FALSE): string {

		$arguments = [
			'id' => $eStructure['id'],
			'week' => $week,
			'plant' => $ePlant['id'],
			'date' => $date,
			'mode' => $mode,
		];

		if($eTask->notEmpty()) {
			$arguments['outsideTask'] = $eTask['id'];
		}

		if($species) {
			$arguments['species'] = 1;
		}

		return '/planning/harvestWeek:open?'.http_build_query($arguments);

	}

	public static function getCoupleArguments(array $part): array {

		return [
			'variety' => $part['eVariety']->empty() ? '' : $part['eVariety']['id'],
			'harvestSize' => $part['eSize']->empty() ? '' : $part['eSize']['id'],
		];

	}

	/**
	 * « Nouvelle récolte » des Récoltes : la recherche, puis le pavé (`harvestWeek:opener`), sur la semaine de l'écran.
	 * Le jour ouvert s'y ajoute quand une colonne s'ouvre (`planning.js`).
	 */
	public static function urlSearch(\structure\Structure $eStructure, string $week): string {

		return HarvestKeypadUi::urlOpener($eStructure, 'recoltes', [
			'screen' => $week,
			'week' => $week,
		]);

	}

	/**
	 * L'en-tête de semaine est celui du planning actuel (`CalendarUi::getWeek()`), pour que
	 * passer d'un planning à l'autre ne change pas la façon de changer de semaine. La saisie rapide se garde
	 * d'une semaine à l'autre par le membre, sans voyager dans l'adresse.
	 */
	public function getCalendar(\structure\Structure $eStructure, string $week): string {

		return new CalendarUi()->getWeek(
			$eStructure,
			$week,
			fn($week) => self::url($eStructure, $week)
		);

	}

	/**
	 * La liste entière, sous un identifiant stable : c'est elle que remplace une saisie qui fait passer
	 * l'écran du bloc vide à la grille, ou l'inverse. Elle porte les onglets, puis la rangée de l'écran pour
	 * qui saisit (`$canHarvest`) ou que la structure ouvre à la vente (`$canSales`) : « Nouvelle récolte » à gauche,
	 * qui n'y est que devant une grille, le bloc vide gardant la sienne, puis le choix de la saisie et le jeton
	 * Affichage à droite, actifs sur toute semaine, comme la barre du Plan de culture (décidé le 2026-12-08). Une semaine à venir n'a pas de « Nouvelle récolte »
	 * (`$canCreate`) : la saisie appartient à la semaine affichée.
	 *
	 * `data-quick`, `data-entry`, `data-sales` et `data-time` disent à `harvestWeek.v.php` la forme des lignes à l'écran : une
	 * réponse ne remplace que des lignes de la même forme, une préférence pouvant avoir changé dans un autre onglet.
	 */
	public function get(\structure\Structure $eStructure, string $week, array $days, \Collection $cCultivation, \structure\Member $eMember, bool $canHarvest = FALSE, bool $canCreate = FALSE, bool $quick = FALSE, bool $canSales = FALSE, bool $sales = FALSE, array $outside = ['head' => [], 'after' => []], ?array $sold = NULL): string {

		$uiTab = new TabUi();

		// Les cases des séries nourrissent la barre « Récolter » (`getBatch()`), posée hors de la liste.
		$h = '<div id="planning-harvest-list" data-structure="'.$eStructure['id'].'" data-week="'.$week.'" data-quick="'.($quick ? 1 : 0).'" data-entry="'.\structure\Member::SERIES.'" data-sales="'.($sales ? 1 : 0).'" data-time="'.($this->time ? 1 : 0).'"'.($canCreate ? ' data-batch="#planning-harvest-batch"' : '').'>';

			if($cCultivation->empty() and $outside['head'] === []) {

				$h .= $uiTab->get($eStructure, $week, 'recoltes', $eMember);

				$h .= \main\DesignUi::getBlockEmpty(
					s("Aucune culture en récolte cette semaine"),
					buttons: $canCreate ? $this->getEmptyButton($eStructure, $week) : ''
				);

				$h .= $this->getSold($eStructure, $week, $eMember, $sold, $canCreate, \structure\Member::SERIES, empty: TRUE);

			} else {

				$h .= $uiTab->get($eStructure, $week, 'recoltes', $eMember);

				$h .= $this->getTools($eStructure, $eMember, $canHarvest, $canCreate, $canSales, $this->getCreateButton($eStructure, $week));

				$h .= $this->getGrid($eStructure, $week, $days, $cCultivation, $eMember, $canHarvest, $quick, $canCreate, $sales, $outside);

				$h .= $this->getSold($eStructure, $week, $eMember, $sold, $canCreate, \structure\Member::SERIES);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La rangée des outils, la même aux deux écrans : « Nouvelle récolte » (`$create`) sur une semaine où récolter, le
	 * geste que la ligne met en avant, calé à gauche, puis les réglages de l'écran à droite, le choix de la saisie et
	 * le jeton Affichage des ventes et du stock, comme la barre du Plan de culture
	 * (`\series\HeaderUi::getSeriesTools()`, « Nouvelle série » au bord gauche, décidé le 2026-12-08).
	 */
	protected function getTools(\structure\Structure $eStructure, \structure\Member $eMember, bool $canHarvest, bool $canCreate, bool $canSales, string $create): string {

		if($canHarvest === FALSE and $canSales === FALSE) {
			return '';
		}

		$uiTab = new TabUi();

		$settings = ($canHarvest ? $uiTab->getHarvestEntrySwitch($eMember) : '').$uiTab->getHarvestDisplay($eMember, $canSales);
		$create = $canCreate ? $create : '';

		if($settings.$create === '') {
			return '';
		}

		return $uiTab->getTools(\main\DesignUi::getGesturesBar($settings, start: $create));

	}

	/**
	 * La barre « Pour la sélection » des séries cochées (DG-2), qui ne porte que « Récolter », le pavé du
	 * planning (`TaskBatchUi::getHarvest()`). Elle se range hors de la liste, qu'une réponse peut remplacer
	 * entière. Le jour ouvert voyage avec le geste (`post-open`, `PlanningHarvestSelection.change()`).
	 */
	public function getBatch(\structure\Structure $eStructure, string $week, array $days): string {

		$attributes = [
			'post-id' => $eStructure['id'],
			'post-week' => $week,
			'post-open' => array_find_key($days, fn($day) => $day['open']) ?? '',
		];

		$h = '<a data-planning-batch-harvest-open="/planning/harvestWeek:batchHarvest" '.attrs($attributes).' class="batch-item">'.\Asset::icon('basket').'<span>'.s("Récolter").'</span></a>';

		return \util\BatchUi::group('planning-harvest-batch', $h, hide: 'PlanningHarvestSelection.clear()');

	}

	/**
	 * Le geste principal de la ligne, celui d'une création (`DesignUi::getCreateButton()`), comme « Nouvelle série » du
	 * Plan de culture (décidé le 2026-12-08).
	 */
	protected function getCreateButton(\structure\Structure $eStructure, string $week): string {

		return \main\DesignUi::getActionButton(s("Nouvelle récolte"), 'plus-circle', ['data-ajax' => self::urlSearch($eStructure, $week), 'data-ajax-method' => 'get', 'data-planning-harvest-create' => '']);

	}

	/**
	 * Le même geste dans l'état vide, qui n'a pas de rangée : le bouton principal de `util-block-empty`,
	 * comme « + À faire » (`TaskCreateUi::getEmptyButton()`), pour que les onglets vides se
	 * ressemblent (retours 272 et 273).
	 */
	protected function getEmptyButton(\structure\Structure $eStructure, string $week): string {

		return '<a data-ajax="'.encode(self::urlSearch($eStructure, $week)).'" data-ajax-method="get" class="btn btn-primary" data-planning-harvest-create>'.s("Nouvelle récolte").'</a>';

	}

	/**
	 * Le bloc du bas, sous la dernière ligne, aux deux écrans (retour 19, 2026-12-08) : une carte d'action qui dit ce
	 * que la liste montre, pour qu'on comprenne pourquoi une série ou une espèce n'y est pas, et « Nouvelle récolte »
	 * pour une autre. Les espèces vendues dans la fenêtre du membre qui n'ont pas de ligne (`$sold`) lui donnent son
	 * chiffre et son ton, une ligne chacune, dont le nom ouvre le pavé sur elle (`harvestWeek:opener`) ; sans vente, ni
	 * chiffre ni ton, et sans accès aux ventes (`$sold` vide de sens, `NULL`), la carte seule. Une semaine sans ligne
	 * (`$empty`) a déjà son bloc vide et son bouton : la carte n'y vient qu'avec des espèces vendues. Son identifiant
	 * reste, vide, pour que le choix de la fenêtre des ventes la trouve (`doSalesDays`).
	 */
	public function getSold(\structure\Structure $eStructure, string $week, \structure\Member $eMember, ?array $sold, bool $canCreate, string $entry, bool $empty = FALSE): string {

		$h = '<div id="planning-harvest-sold" class="planning-harvest-sold">';

		if($empty and ($sold ?? []) === []) {
			return $h.'</div>';
		}

		$h .= '<div class="util-reading">';

		$tone = NULL;
		$value = NULL;
		$body = '';

		if(($sold ?? []) === []) {

			$title = match($entry) {
				\structure\Member::SERIES => s("Récolter une autre série"),
				\structure\Member::PLANT => s("Récolter une autre espèce"),
			};

		} else {

			$day = $this->getSalesDayName($eMember['viewPlanningSalesDays'], $eMember['salesDate']);

			$tone = 'info';
			$value = (string)count($sold);
			$title = match($entry) {
				\structure\Member::SERIES => p("espèce vendue {day} n'a aucune ligne dans la liste", "espèces vendues {day} n'ont aucune ligne dans la liste", count($sold), ['day' => $day]),
				\structure\Member::PLANT => p("espèce vendue {day} n'est pas dans la liste", "espèces vendues {day} ne sont pas dans la liste", count($sold), ['day' => $day]),
			};

			$rows = '';

			foreach($sold as ['ePlant' => $ePlant, 'sold' => $entries]) {

				$name = $canCreate ?
					'<a tabindex="0" onclick="PlanningHarvestKeypad.request(this)" data-keypad-opener="'.encode(self::urlSearch($eStructure, $week).'&plant='.$ePlant['id']).'">'.encode($ePlant['name']).'</a>' :
					encode($ePlant['name']);

				$cells = \main\DesignUi::getVignette('span', '<span data-keypad-vignette-source>'.\plant\PlantUi::getVignette($ePlant, '2rem').'</span>', $name);
				$cells .= '<div class="text-end">'.$this->getSalesValue($entries, TRUE).'</div>';

				$rows .= \main\DesignUi::getRow('div', $cells, attributes: ['id' => 'planning-harvest-sold-'.$ePlant['id']]);

			}

			$body = \main\DesignUi::getRows($rows);

		}

		$text = match($entry) {
			\structure\Member::SERIES => s("La liste montre les séries en cours de récolte, mais vous pouvez en ajouter d'autres."),
			\structure\Member::PLANT => s("La liste montre les espèces dont une série est en cours de récolte, mais vous pouvez en ajouter d'autres."),
		};

		$buttons = '';

		if($canCreate and $empty === FALSE) {
			$buttons = '<a data-ajax="'.encode(self::urlSearch($eStructure, $week)).'" data-ajax-method="get" class="btn btn-outline-primary" data-planning-harvest-create>'.\Asset::icon('plus-circle').' '.s("Nouvelle récolte").'</a>';
		}

		$h .= \main\DesignUi::getActionCard($tone, $title, $text, $buttons, $value, body: $body);

		$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La fin de la fenêtre des ventes dans la phrase du bloc du bas : « d'ici jeudi 26 », ou « aujourd'hui ».
	 */
	protected function getSalesDayName(int $salesDays, string $date): string {

		if($salesDays === 0) {
			return s("aujourd'hui");
		}

		return s("d'ici {day}", ['day' => mb_strtolower(\util\DateUi::getDayName((int)date('N', strtotime($date)))).' '.(int)date('j', strtotime($date))]);

	}

	/**
	 * La grille porte la variable du jour ouvert (`--util-bellows-<n>`), que les pistes des plis lisent
	 * (`planning.css`) : la première peinture est juste sans attendre le script. Une semaine à venir n'a aucun
	 * jour ouvert, donc aucune variable.
	 *
	 * Les lignes se séparent d'un trait (`util-table-bordered`), en lecture comme en saisie : le fond de
	 * la grille est uni, pour que la colonne du jour s'en soulève (retour 181), et rien d'autre ne
	 * sépare deux séries (retour 216).
	 *
	 * Après la semaine, la colonne de la semaine précédente.
	 */
	protected function getGrid(\structure\Structure $eStructure, string $week, array $days, \Collection $cCultivation, \structure\Member $eMember, bool $canHarvest, bool $quick, bool $canSelect, bool $sales, array $outside): string {

		$h = $this->getGridStart($days, $sales, $eMember);

				$h .= $this->getHead($eStructure, $week, $days, $eMember, $sales, s("Série"));

				$plant = NULL;

				$h .= $this->getOutsideRows($eStructure, $week, $days, $outside['head'], $canHarvest, $canSelect, $sales);

				foreach($cCultivation as $eCultivation) {

					if($eCultivation['plant']['id'] !== $plant) {
						$plant = $eCultivation['plant']['id'];
						$h .= $this->getSection($eCultivation['plant'], $days, $canSelect, $sales, $eCultivation['sales']);
					}

					$h .= $this->getRow($eStructure, $week, $days, $eCultivation, $canHarvest, $quick, $canSelect, $sales);
					$h .= $this->getOutsideRows($eStructure, $week, $days, $outside['after'][$eCultivation['id']] ?? [], $canHarvest, $canSelect, $sales);

				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le cadre de la grille, le même aux deux écrans, qui ouvre le pli du jour ouvert et se ferme par deux `</div>`.
	 * Il défile de côté sous 768 px, comme la grille de l'écran par série que déclare `OverflowSentinel` : l'écran par
	 * espèce la reprend telle quelle, pour que les deux se lisent pareil, et la sentinelle ne voit pas ce second écran,
	 * la classe venant d'ici. Son passage en rangs au téléphone (`util-table-stack`) reste à trancher.
	 *
	 * Les ventes et le stock s'allument chacun par sa préférence du membre (décidé le 2026-12-08) : `$sales` dit que
	 * l'un ou l'autre l'est, et la grille éteint la colonne de celui qui ne l'est pas (`planning.css`).
	 */
	protected function getGridStart(array $days, bool $sales, \structure\Member $eMember): string {

		$openDate = array_find_key($days, fn($day) => $day['open']);
		$style = ($openDate === NULL) ? '' : ' style="--util-bellows-'.$days[$openDate]['day'].': 1"';

		$h = '<div class="util-overflow-md planning-harvest-overflow">';
		$h .= '<div class="util-table util-table-bordered util-table-sticky planning-harvest-grid util-bellows-columns planning-harvest-grid-week'.($sales ? ' planning-harvest-grid-sales'.($eMember['viewPlanningSales'] ? '' : ' planning-harvest-grid-no-sold').($eMember['viewPlanningStock'] ? '' : ' planning-harvest-grid-no-stock') : '').'"'.$style.'>';

		return $h;

	}

	/**
	 * La tête de la grille, la même aux deux écrans : le nom des lignes (`$name`), les titres Ventes et Stock, les sept
	 * jours, la semaine puis la précédente.
	 */
	protected function getHead(\structure\Structure $eStructure, string $week, array $days, \structure\Member $eMember, bool $sales, string $name): string {

		$h = '<div class="util-table-head">';
			$h .= '<div>'.$name.'</div>';
			if($sales) {
				$h .= $this->getSalesHead($eStructure, $week, $eMember);
				// La case des titres couvre aussi la colonne du stock : la case du stock reste, cachée, parce que `MainBellows`
				// range les cellules de la tête et des lignes par leur rang
				$h .= '<div class="hide"></div>';
			}
			foreach($days as $date => $day) {
				$h .= $this->getHeadDay($date, $day);
			}
			$h .= '<div class="text-end hide-xs-down">'.s("Récolté<br/>cette semaine").'</div>';
			$h .= '<div class="text-end planning-harvest-previous hide-lg-down">'.s("Semaine précédente").'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'en-tête d'un jour le dit deux fois : son nom à la verticale dans la bande, et en titre du panneau la
	 * pastille du planning (`DateUi::calendarWeekday()`, comme `util-day` dans la fiche d'une intervention ;
	 * contre-recette du lot I, I6). La feuille du socle montre l'un ou l'autre selon `util-bellows-titled`. Un
	 * jour à venir ne s'ouvre pas et n'a pas de titre. Le jour ouvert porte la grande pastille, pleine
	 * (`util-calendar-lg`, `util-calendar-selected`), celle de la colonne qui se détache du tableau (retour 181,
	 * puis R-Retours-1210 V39 : la pastille pleine dit le jour ouvert, plus aujourd'hui), et
	 * `PlanningHarvest.followBellows()` la déplace quand un autre jour s'ouvre.
	 * Les chevrons qui encadrent la pastille ouvrent le jour d'avant ou d'après (`previous`, `next` de
	 * `HarvestWeekLib::getDays()`), et s'éteignent au bout de la semaine ou devant un jour à venir. Chaque titre
	 * porte les siens : seul celui du pli ouvert se voit. Ils n'ont ni fond ni bordure (`btn-bare`, V38).
	 * `data-date` dit à `planning.js` quel jour est ouvert à l'écran.
	 */
	protected function getHeadDay(string $date, array $day): string {

		$name = \util\DateUi::getDayName($day['day']).' '.$day['number'];

		$h = '<div class="'.$this->getDayClass($date, $day, head: TRUE).'" data-date="'.$date.'">';

			$h .= '<div class="util-bellows-band"'.($day['future'] ? '' : ' tabindex="0"').'>';
				$h .= '<span class="util-bellows-name">'.$name.'</span>';
			$h .= '</div>';

			$h .= '<div class="util-bellows-panel">';
				if($day['future'] === FALSE) {
					$h .= '<div class="util-bellows-title">';
						$h .= '<span class="planning-harvest-day-step">';
							$h .= $this->getHeadDayStep($day['previous'], 'chevron-left');
							$h .= \util\DateUi::calendarWeekday($date, selected: $day['open'], large: $day['open']);
							$h .= $this->getHeadDayStep($day['next'], 'chevron-right');
						$h .= '</span>';
					$h .= '</div>';
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getHeadDayStep(?string $date, string $icon): string {

		if($date === NULL) {
			return '<a class="btn btn-only-icon btn-bare disabled">'.\Asset::icon($icon).'</a>';
		} else {
			return '<a class="btn btn-only-icon btn-bare" data-planning-harvest-step="'.$date.'">'.\Asset::icon($icon).'</a>';
		}

	}

	/**
	 * Seul le « + » d'un jour ouvre son pavé, au clic comme à Entrée ; la ligne n'ouvre rien (décidé le 2026-12-08).
	 * Elle prend le focus sans entrer dans l'ordre de tabulation. Les parts suivent les totaux, dans le rang de la ligne.
	 *
	 * La case de la série (`$canSelect`, DG-2) la coche pour « Récolter » (`getBatch()`), dans la colonne de la
	 * vignette de son espèce.
	 */
	public function getRow(\structure\Structure $eStructure, string $week, array $days, \series\Cultivation $eCultivation, bool $canHarvest = FALSE, bool $quick = FALSE, bool $canSelect = FALSE, bool $sales = FALSE): string {

		$focus = $canHarvest ? ' tabindex="-1"' : '';

		// Une culture ventilée additionne ses parts : la ligne le dit (retour 433).
		$sum = ($eCultivation['harvestedParts'] === []) ? '' : ' planning-harvest-sum';

		$h = '<div class="util-table-row'.$sum.'" id="planning-harvest-'.$eCultivation['id'].'" data-plant="'.$eCultivation['plant']['id'].'"'.$focus.'>';

			$h .= '<div class="planning-harvest-crop">';
				if($canSelect) {
					$h .= $this->getCheckbox($eCultivation);
				}
				$h .= '<div>';
					$h .= '<div class="planning-harvest-crop-line">';
						$h .= '<span>';
							$h .= '<a href="'.\series\SeriesUi::url($eCultivation['series']).'" class="planning-harvest-name">'.$this->getName($eCultivation, places: FALSE, startWeek: FALSE).'</a>';
							$h .= \sequence\CropUi::start($eCultivation, \work\WorkSetting::getMainActions($eStructure));
							// Sans coupure possible, le nom et « Année 1 » ne font qu'un mot, qui déborde de la colonne de la
							// série à son plancher.
							$h .= '<wbr>'.\series\CultivationUi::getPerennialSeason($eCultivation['series']);
						$h .= '</span>';
						$h .= $this->getPlaces($eCultivation);
					$h .= '</div>';
					// Sous 576, la période de routine s'efface pour laisser la carte au nom et aux planches ; « hors
					// période prévue » reste, c'est le signal d'une exception et non une information répétée.
					$expectedHidden = ($eCultivation['expectedFirst'] === NULL) ? '' : ' hide-xs-down';
					$h .= '<div class="util-annotation'.$expectedHidden.' hide-md-up">'.$this->getExpected($eCultivation).'</div>';
				$h .= '</div>';
			$h .= '</div>';

			if($sales) {
				$h .= $this->getSalesCellsBlank();
			}

			// Une semaine à venir pose ses sept plis comme une autre, sans en ouvrir aucun : chaque jour y marque
			// les récoltes qu'on y a prévues (retour 410).
			foreach($days as $date => $day) {
				$h .= '<div class="'.$this->getDayClass($date, $day).'">';
					$h .= '<div class="util-bellows-band">'.$this->getMark(($eCultivation['harvestedParts'] === []) ? ($eCultivation['harvestedDays'][$date] ?? []) : []).$this->getPlanned($eCultivation['plannedDays'][$date] ?? 0).'</div>';
					$h .= '<div class="util-bellows-panel planning-harvest-day-panel">'.$this->getDay($eStructure, $week, $eCultivation, $date, $day, $canHarvest, $quick).'</div>';
				$h .= '</div>';
			}

			// Une culture ventilée ne porte ni le total de sa semaine ni celui de la précédente, que chaque part dit
			// pour elle : sa ligne ne sert qu'à saisir (« La série contient uniquement le formulaire de saisie »).
			$h .= '<div class="text-end planning-harvest-total hide-xs-down">'.(($eCultivation['harvestedParts'] === []) ? $this->getHarvested($eCultivation['harvestedWeek'], $eCultivation['harvestColor']) : '').'</div>';
			$h .= '<div class="text-end planning-harvest-previous hide-lg-down">'.(($eCultivation['harvestedParts'] === []) ? $this->getQuantities($eCultivation['harvestedWeekPrevious']) : '').'</div>';

			foreach($eCultivation['harvestedParts'] as $part) {
				$h .= $this->getPart($eStructure, $week, $days, $eCultivation, $part, $canHarvest, $quick, $canSelect, $sales);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les lignes hors série qui suivent une ligne de la grille, ou viennent en tête (`HarvestWeekLib::prepareOutside()`),
	 * chacune sous son intertitre quand son espèce n'a pas de série dans la semaine.
	 */
	protected function getOutsideRows(\structure\Structure $eStructure, string $week, array $days, array $plants, bool $canHarvest, bool $canSelect, bool $sales): string {

		$h = '';

		foreach($plants as $ePlant) {

			if($ePlant['outsideSection']) {
				$h .= $this->getSection($ePlant, $days, sales: $sales, salesPlant: $ePlant['sales']);
			}

			$h .= $this->getOutsideRow($eStructure, $week, $days, $ePlant, $canHarvest, $canSelect, $sales);

		}

		return $h;

	}

	/**
	 * La ligne des récoltes hors série d'une espèce (M-HorsSerie-2a), sous ses séries : elle se lit comme celle d'une
	 * série, sans case, puisque « Récolter » ne vise que des cultures, et sans période prévue, qu'aucune série ne
	 * porte. Son nom se place comme celui d'une série, dans la colonne que la case laisse quand les séries se
	 * cochent (`$canSelect`). Chaque jour ouvre son pavé (`getOutsideDay()`), en saisie rapide comme sans : la
	 * ligne n'a pas de champ à elle.
	 */
	public function getOutsideRow(\structure\Structure $eStructure, string $week, array $days, \plant\Plant $ePlant, bool $canHarvest = FALSE, bool $canSelect = FALSE, bool $sales = FALSE): string {

		$h = '<div class="util-table-row planning-harvest-outside" id="planning-harvest-outside-'.$ePlant['id'].'">';

			$h .= '<div class="planning-harvest-crop'.($canSelect ? ' planning-harvest-crop-beside-select' : '').'">';
				$h .= '<div>';
					$h .= '<div class="planning-harvest-crop-line">';
						$h .= '<span class="planning-harvest-name">'.encode($ePlant['name']).'</span>';
						$h .= '<i class="planning-harvest-outside-label">'.s("hors série").'</i>';
					$h .= '</div>';
				$h .= '</div>';
			$h .= '</div>';

			if($sales) {
				$h .= $this->getSalesCellsBlank();
			}

			foreach($days as $date => $day) {
				$h .= '<div class="'.$this->getDayClass($date, $day).'">';
					$h .= '<div class="util-bellows-band">'.$this->getMark($ePlant['outsideDays'][$date] ?? []).'</div>';
					$h .= '<div class="util-bellows-panel planning-harvest-day-panel">'.$this->getOutsideDay($eStructure, $week, $ePlant, $date, $day, $canHarvest).'</div>';
				$h .= '</div>';
			}

			$h .= '<div class="text-end planning-harvest-total hide-xs-down">'.$this->getHarvested($ePlant['outsideWeek'], $ePlant['harvestColor']).'</div>';
			$h .= '<div class="text-end planning-harvest-previous hide-lg-down">'.$this->getQuantities($ePlant['outsideWeekPrevious']).'</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le jour d'une ligne hors série, comme celui d'une série (`getDay()`) : ses quantités et ses minutes, qui
	 * ouvrent le pavé en remplacement, puis le « + » qui l'ouvre en ajout, sa saisie détaillée portant les méthodes,
	 * le stock et le temps (M-HorsSerie-2b, écart l ; pavé depuis le 2026-12-08). Chaque récolte du jour se
	 * remplace sur la sienne (écart o) : seule, ses minutes l'ouvrent aussi, à plusieurs, les minutes du jour n'en
	 * désignent aucune. En saisie rapide, la case n'a pas de champ, qui ne pourrait pas porter les méthodes (écart n).
	 */
	protected function getOutsideDay(\structure\Structure $eStructure, string $week, \plant\Plant $ePlant, string $date, array $day, bool $canHarvest): string {

		$entries = $ePlant['outsideEntries'][$date] ?? [];

		if($canHarvest === FALSE or $day['future']) {
			return $this->getQuantities($ePlant['outsideDays'][$date] ?? []);
		}

		$button = $this->getOutsideOpener($eStructure, $week, $ePlant, $date, $day, HarvestKeypadUi::getUnits([]));

		if($entries === []) {
			return $this->getQuantitiesWithAdd('', $button, $date);
		}

		$single = (count($entries) === 1);

		$quantities = '';

		foreach($entries as $entry) {

			$values = [];

			foreach($entry['quantities'] as $unit => $quantity) {
				$values[] = \product\UnitUi::getValue($quantity, $unit, short: TRUE);
			}

			// Une récolte qui n'a encore que du temps n'a pas de quantité à rouvrir : seule du jour, ses minutes la
			// rouvrent, sur une structure qui suit le temps
			if($values !== []) {
				$quantities .= $this->getOutsideReplace($eStructure, $week, $ePlant, $date, $day, $entry, '<b>'.implode('<br/>', $values).'</b>');
			}

		}

		// Seule, la récolte du jour porte aussi son temps, qui la rouvre ; à plusieurs, le temps n'en désigne aucune
		$minutes = $this->getDayMinutes(
			$ePlant['outsideTimeDays'][$date] ?? 0.0,
			$single ? fn(string $content) => $this->getOutsideReplace($eStructure, $week, $ePlant, $date, $day, $entries[array_key_first($entries)], $content) : NULL
		);

		return $this->getQuantitiesWithAdd($quantities, $button, $date, $minutes, $single ? '' : 'planning-harvest-day-entries');

	}

	/**
	 * La quantité ou les minutes d'une récolte hors série du jour (`$entry`), qui ouvrent le pavé en remplacement sur
	 * elle, dans son unité.
	 */
	protected function getOutsideReplace(\structure\Structure $eStructure, string $week, \plant\Plant $ePlant, string $date, array $day, array $entry, string $content, ?string $unit = NULL, string $class = 'util-quick', string $onclick = '', string $vignette = ''): string {

		$unit ??= array_key_first($entry['quantities']) ?? $entry['eTask']['harvestUnit'] ?? \series\Task::KG;

		return HarvestKeypadUi::getReplaceOpener(
			$content,
			$ePlant['name'],
			\util\DateUi::getDayName($day['day']).' '.$day['number'],
			$unit,
			$entry['quantities'][$unit] ?? 0.0,
			'/planning/harvestWeek:doHarvest',
			[
				'id' => $eStructure['id'],
				'week' => $week,
				'open' => $date,
				'date' => $date,
				'plant' => $ePlant['id'],
				'outsideTask' => $entry['eTask']['id'],
			],
			self::urlOpenOutside($eStructure, $week, $ePlant, $date, 'replace', $entry['eTask']),
			'<i class="planning-harvest-outside-label">'.s("hors série").'</i>',
			$this->time,
			$ePlant,
			$vignette,
			$class,
			$onclick
		);

	}

	/**
	 * Le « + » d'une espèce hors série au jour `$date`, celui de sa ligne et celui d'une espèce vendue du bloc du bas
	 * (`harvestWeek:opener`), qui ouvre le pavé dans les unités `$units`.
	 */
	public function getOutsideOpener(\structure\Structure $eStructure, string $week, \plant\Plant $ePlant, string $date, array $day, array $units): string {

		return HarvestKeypadUi::getOpener(
			$ePlant['name'],
			\util\DateUi::getDayName($day['day']).' '.$day['number'],
			$units,
			'/planning/harvestWeek:doHarvest',
			[
				'id' => $eStructure['id'],
				'week' => $week,
				'open' => $date,
				'date' => $date,
				'plant' => $ePlant['id'],
				'mode' => 'add',
				'origin' => 'list',
			],
			'planning-harvest-button',
			'<i class="planning-harvest-outside-label">'.s("hors série").'</i>',
			self::urlOpenOutside($eStructure, $week, $ePlant, $date, 'add'),
			$this->time,
			$ePlant
		);

	}

	/**
	 * La case d'une série : elle récolte la culture sans variété ni calibre, dans son intervention de récolte de la
	 * semaine, ou en crée une (`HarvestWeekLib::getTasksForBatch()`). Elle ne coche pas les variétés et calibres de
	 * la série, qui ont chacun leur case (demandé le 2026-11-03), et tient lieu de celle de « Non spécifiée », qui
	 * porte la même valeur.
	 */
	protected function getCheckbox(\series\Cultivation $eCultivation): string {
		return $this->getBatchCheckbox($eCultivation, $eCultivation['batch']);
	}

	/**
	 * La case d'une ligne que « Récolter » écrit, une série sans part ou l'une des parts d'une série, qui porte
	 * sa culture et son couple (`HarvestWeekLib::getBatchValue()`). `PlanningHarvestSelection` retient les lignes
	 * cochées quand une réponse redessine leur série. Une part se marque (`$part`) : la vignette de l'espèce ne
	 * coche que les cases de ses séries.
	 */
	protected function getBatchCheckbox(\series\Cultivation $eCultivation, string $value, bool $part = FALSE): string {

		$form = new \util\FormUi();

		$attributes = [
			'class' => 'util-checkbox-select',
			'data-plant' => $eCultivation['plant']['id'],
			'data-cultivation' => $eCultivation['id'],
			'onrender' => 'PlanningHarvestSelection.restore(this)',
		];

		if($part) {
			$attributes['data-part'] = '1';
		}

		$h = '<label class="planning-harvest-select">';
			$h .= $form->inputCheckbox('batch[]', $value, $attributes);
		$h .= '</label>';

		return $h;

	}

	/**
	 * Une part : le couple, ses jours et sa semaine, en sous-ligne qui reprend les colonnes du tableau.
	 * Elle se manie comme une ligne, sur son couple : son « + » ajoute, une quantité se remplace, ou porte le
	 * champ en saisie rapide. Une part qui ne se
	 * saisit plus (`writable`) se lit, sans case de « Récolter » (`$canSelect`), et « Non spécifiée » se coche
	 * par la case de sa série (`getCheckbox()`).
	 */
	protected function getPart(\structure\Structure $eStructure, string $week, array $days, \series\Cultivation $eCultivation, array $part, bool $canHarvest, bool $quick, bool $canSelect, bool $sales): string {

		$canHarvestPart = ($canHarvest and $part['writable']);
		$focus = $canHarvestPart ? ' tabindex="-1"' : '';

		$h = '<div class="planning-harvest-row-sub" id="planning-harvest-'.$eCultivation['id'].'-'.$part['key'].'"'.$focus.'>';

			$h .= '<div class="planning-harvest-crop">';
				if($canSelect and $part['writable'] and ($part['eVariety']->notEmpty() or $part['eSize']->notEmpty())) {
					$h .= $this->getBatchCheckbox($eCultivation, $part['batch'], part: TRUE);
				}
				$h .= self::getCoupleName($part['eVariety'], $part['eSize']);
			$h .= '</div>';

			if($sales) {
				$h .= $this->getSalesCellsBlank();
			}

			foreach($days as $date => $day) {
				$h .= '<div class="'.$this->getDayClass($date, $day).'">';
					$h .= '<div class="util-bellows-band">'.$this->getMark($part['days'][$date] ?? []).'</div>';
					$h .= '<div class="util-bellows-panel planning-harvest-day-panel">'.$this->getPartDay($eStructure, $week, $eCultivation, $part, $date, $day, $canHarvestPart, $quick).'</div>';
				$h .= '</div>';
			}

			$h .= '<div class="text-end planning-harvest-total hide-xs-down">'.$this->getHarvested($part['week'], $eCultivation['harvestColor']).'</div>';
			$h .= '<div class="text-end planning-harvest-previous hide-lg-down">'.$this->getQuantities($part['weekPrevious']).'</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getPartDay(\structure\Structure $eStructure, string $week, \series\Cultivation $eCultivation, array $part, string $date, array $day, bool $canHarvest, bool $quick): string {

		$quantities = $part['days'][$date] ?? [];

		if($canHarvest === FALSE or $day['future']) {
			return $this->getQuantities($quantities);
		}

		// Des minutes sans quantité ce jour-là ouvrent le remplacement dans l'unité de la part
		$minutes = $this->getDayMinutes($part['timeDays'][$date] ?? 0.0, fn(string $content) => $this->getReplace($eStructure, $week, $eCultivation, $date, $day, $quantities, array_find_key($quantities, fn($quantity) => $quantity > 0.0) ?? $part['unit'], $content, $part));

		$harvested = $this->getDayHarvested($eStructure, $week, $eCultivation, $date, $day, $quantities, $part);

		if($harvested !== '' or $minutes !== '') {
			return $this->getQuantitiesWithAdd($harvested, $this->getKeypadAdd($eStructure, $week, $eCultivation, $date, $day, $part), $date, $minutes);
		}

		if($quick) {
			return $this->getCell($eStructure, $eCultivation, $date, $part);
		}

		return $this->getQuantitiesWithAdd('', $this->getKeypadAdd($eStructure, $week, $eCultivation, $date, $day, $part), $date);

	}

	/**
	 * Le nom d'une part, dans les deux styles de la variété et du calibre des interventions
	 * (`\series\TaskUi`). Sans l'un ni l'autre, la part est « Non spécifiée ».
	 */
	public static function getCoupleName(\plant\Variety $eVariety, \plant\Size $eSize): string {

		if($eVariety->empty() and $eSize->empty()) {
			return '<i>'.s("Non spécifiée").'</i>';
		}

		$names = [];

		if($eVariety->notEmpty()) {
			$names[] = '<span class="task-variety-name">'.encode($eVariety['name']).'</span>';
		}

		if($eSize->notEmpty()) {
			$names[] = '<span class="task-size-name">'.encode($eSize['name']).'</span>';
		}

		return implode(' ', $names);

	}

	/**
	 * La marque d'un jour fermé qui porte une récolte. Le panneau d'un jour ouvert montre les quantités,
	 * dans toutes les unités : la feuille du socle y efface la marque. Les quantités suivent la marque :
	 * quand la grille a la place d'élargir les bandes (retour 102), `planning.css` les montre à la place du
	 * point. Sans cette place, elles se lisent en ouvrant le jour, aucun survol n'existant au doigt.
	 */
	protected function getMark(array $quantities): string {

		if($quantities === []) {
			return '';
		}

		$h = '<div class="planning-harvest-band-content">';
			$h .= '<span class="util-bellows-mark"></span>';
			$h .= '<div class="text-center planning-harvest-band-value">'.$this->getQuantities($quantities).'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Un point par récolte prévue sur un jour à venir (`plannedDays`), dans la bande de ce jour : la marque d'un
	 * jour récolté, sur la hachure du jour qui n'est pas arrivé, sans quantité à montrer à sa place.
	 */
	protected function getPlanned(int $planned): string {
		return str_repeat('<span class="util-bellows-mark"></span>', $planned);
	}

	/**
	 * Le contenu d'un jour, dans son panneau. Sans droit de saisir, ou un jour à venir, il ne porte que les
	 * quantités. Sinon, une quantité se remplace et garde un « + » qui ajoute, une case vide ajoute par le
	 * même « + », aujourd'hui comme un jour passé ouvert. Sur une structure qui suit le temps, les minutes du jour suivent la
	 * quantité (`getDayMinutes()`) ; sur une autre, la case ne dit rien du temps (retour 38). Une culture qui a des parts ne
	 * dit rien de ses jours : chaque part dit sa quantité et ses minutes, et la case de la culture pose le champ de la
	 * saisie rapide (`getCell()`).
	 */
	protected function getDay(\structure\Structure $eStructure, string $week, \series\Cultivation $eCultivation, string $date, array $day, bool $canHarvest, bool $quick): string {

		// La somme des parts se lisait comme une récolte de la série en plus des leurs (21/10, « n'affiche
		// pas la somme c'est confus ») : la case ne garde que de quoi écrire une variété ou un calibre qui n'a pas
		// encore de ligne, le champ sans couple en saisie rapide (HN-B, scène 3), le « + » de la culture sinon.
		if($eCultivation['harvestedParts'] !== []) {

			if($canHarvest === FALSE or $day['future']) {
				return '';
			}

			if($quick) {
				return $this->getCell($eStructure, $eCultivation, $date);
			}

			return $this->getQuantitiesWithAdd('', $this->getKeypadAdd($eStructure, $week, $eCultivation, $date, $day), $date);

		}

		$quantities = $eCultivation['harvestedDays'][$date] ?? [];

		if($canHarvest === FALSE or $day['future']) {
			return $this->getQuantities($quantities);
		}

		// Un jour récolté dans une autre unité que celle de la semaine remplace et ajoute dans la sienne
		// (`HarvestWeekLib::prepareTask()`), et son ajout dans son unité seule.
		$eTask = ($quantities !== []) ? $eCultivation['harvestTaskDays'][$date] : new \series\Task();

		$harvested = $this->getDayHarvested($eStructure, $week, $eCultivation, $date, $day, $quantities);

		// Les minutes ouvrent la quantité de tête, comme l'intervention qu'elles comptent (`prepareTime()`)
		// Des minutes sans quantité ce jour-là ouvrent le remplacement dans l'unité de la semaine
		$minutes = $this->getDayMinutes($eCultivation['harvestTimeDays'][$date] ?? 0.0, fn(string $content) => $this->getReplace($eStructure, $week, $eCultivation, $date, $day, $quantities, array_find_key($quantities, fn($quantity) => $quantity > 0.0) ?? $eCultivation['harvestUnitWeek'], $content));

		$add = $this->getKeypadAdd($eStructure, $week, $eCultivation, $date, $day, eTask: $eTask, unit: $eTask->empty() ? NULL : array_find_key($quantities, fn($quantity) => $quantity > 0.0));

		return $this->getQuantitiesWithAdd($harvested, $add, $date, $minutes);

	}

	/**
	 * Le « + » qui ajoute une récolte, seul sur une case vide, celle d'une culture comme celle d'une part
	 * (retour 3 du 04/10), ou à côté d'une quantité : le même partout (R-Retours-0810, 217). Il ouvre le pavé
	 * (`HarvestKeypadUi`), dont la saisie détaillée reprend ce que le tiroir d'ajout saisissait avant le 2026-12-08 :
	 * la variété et le calibre d'une culture qui a des parts, le couple d'une part déjà posé. Une case qui désigne son
	 * intervention (`$eTask`) ajoute dans son unité seule (`$unit`).
	 */
	protected function getKeypadAdd(\structure\Structure $eStructure, string $week, \series\Cultivation $eCultivation, string $date, array $day, array $part = [], \series\Task $eTask = new \series\Task(), ?string $unit = NULL): string {

		$post = [
			'id' => $eStructure['id'],
			'week' => $week,
			'open' => $date,
			'date' => $date,
			'cultivation' => $eCultivation['id'],
			'mode' => 'add',
		];

		if($part !== []) {
			$post += self::getCoupleArguments($part);
		}

		if($eTask->notEmpty()) {
			$post['task'] = $eTask['id'];
		}

		if($unit !== NULL) {
			$units = [$unit];
		} else {
			$units = HarvestKeypadUi::getUnits([($part === []) ? $eCultivation['harvestUnitWeek'] : $part['unit']]);
		}

		return HarvestKeypadUi::getOpener(
			$eCultivation['plant']['name'],
			\util\DateUi::getDayName($day['day']).' '.$day['number'],
			$units,
			'/planning/harvestWeek:doHarvest',
			$post,
			'planning-harvest-button',
			$this->getName($eCultivation).(($part === []) ? '' : ' · '.self::getCoupleName($part['eVariety'], $part['eSize'])),
			self::urlOpen($eStructure, $week, $eCultivation, $date, 'add', $part, $eTask),
			$this->time,
			$eCultivation['plant']
		);

	}

	/**
	 * Une case qui porte déjà une récolte garde l'ajout à côté de sa quantité (retour 116), en saisie rapide
	 * comme sans (V52) : la quantité se remplace, le « + » ajoute une pesée. La quantité
	 * porte son jour : la réponse d'une saisie la nomme pour l'éclairer (`harvestWeek.v.php`). Sur une
	 * structure qui suit le temps, ses minutes (`getDayMinutes()`) suivent la quantité dans la même case, puis le « + », « 15 kg ·
	 * 12 min (+) » (retour 38). `$class` marque la case de plusieurs récoltes hors série (`getOutsideDay()`).
	 */
	protected function getQuantitiesWithAdd(string $quantities, string $add, string $date, string $minutes = '', string $class = ''): string {

		if($quantities === '' and $minutes === '' and $add === '') {
			return '';
		}

		$h = '<div class="planning-harvest-day-total'.($class === '' ? '' : ' '.$class).'">';
			if($quantities !== '' or $minutes !== '') {
				$h .= '<div class="planning-harvest-day-quantities" data-date="'.$date.'">';
					$h .= $quantities.$minutes;
				$h .= '</div>';
			}
			$h .= $add;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce qu'un jour a récolté, la quantité en gras, une unité par ligne, chacune ouvrant le pavé en remplacement sur
	 * elle (`getReplace()`), où se corrigent sa quantité et le temps de chaque personne. Vide sans quantité : un
	 * temps posé avant la pesée se lit par les minutes de la colonne Temps (`getDayMinutes()`).
	 */
	protected function getDayHarvested(\structure\Structure $eStructure, string $week, \series\Cultivation $eCultivation, string $date, array $day, array $quantities, array $part = []): string {

		$values = [];

		foreach($quantities as $unit => $quantity) {
			$values[] = $this->getReplace($eStructure, $week, $eCultivation, $date, $day, $quantities, $unit, '<b>'.\product\UnitUi::getValue($quantity, $unit, short: TRUE).'</b>', $part);
		}

		return implode('<br/>', $values);

	}

	/**
	 * Une quantité du jour dans l'unité `$unit`, ou les minutes du jour (`$content`), qui ouvrent le pavé en
	 * remplacement sur elle (`HarvestKeypadUi::getReplaceOpener()`). Une unité désigne l'intervention qui la porte
	 * dans la semaine (`harvestTaskUnitDays`, `HarvestWeekLib::prepareTask()`), sauf l'unité de la semaine ; sans elle,
	 * une autre unité se nomme. Une part garde son couple, sans intervention, et ne nomme que son autre unité : son
	 * intervention est celle du couple dans cette unité (`HarvestWeekLib::getTaskChosen()`). `$class`, `$onclick` et
	 * `$vignette` servent la feuille du jour de l'écran par espèce (`HarvestPlantUi::getDaySheet()`), qui passe aussi
	 * l'espèce et ses caisses (`$ePlantCrate`, `HarvestWeekLib::prepareCrate()`).
	 */
	protected function getReplace(\structure\Structure $eStructure, string $week, \series\Cultivation $eCultivation, string $date, array $day, array $quantities, string $unit, string $content, array $part = [], string $class = 'util-quick', string $onclick = '', string $vignette = '', \plant\Plant $ePlantCrate = new \plant\Plant()): string {

		$post = [
			'id' => $eStructure['id'],
			'week' => $week,
			'open' => $date,
			'date' => $date,
			'cultivation' => $eCultivation['id'],
		];

		if($part === []) {

			$eTask = $eCultivation['harvestTaskUnitDays'][$date][$unit] ?? new \series\Task();
			$unitOther = ($eTask->empty() and $unit !== $eCultivation['harvestUnitWeek']) ? $unit : NULL;

			if($eTask->notEmpty()) {
				$post['task'] = $eTask['id'];
			}

			$detail = self::urlOpen($eStructure, $week, $eCultivation, $date, 'replace', eTask: $eTask, unit: $unitOther);
			$series = $this->getName($eCultivation);

		} else {

			$post += self::getCoupleArguments($part);

			$detail = self::urlOpen($eStructure, $week, $eCultivation, $date, 'replace', $part, unit: ($unit === $part['unit']) ? NULL : $unit);
			$series = $this->getName($eCultivation).' · '.self::getCoupleName($part['eVariety'], $part['eSize']);

		}

		return HarvestKeypadUi::getReplaceOpener(
			$content,
			$eCultivation['plant']['name'],
			\util\DateUi::getDayName($day['day']).' '.$day['number'],
			$unit,
			$quantities[$unit] ?? 0.0,
			'/planning/harvestWeek:doHarvest',
			$post,
			$detail,
			$series,
			$this->time,
			$ePlantCrate->empty() ? $eCultivation['plant'] : $ePlantCrate,
			$vignette,
			$class,
			$onclick
		);

	}

	/**
	 * Un temps de la colonne Temps, en minutes entières de toutes les personnes, « 12 min », vide sans temps.
	 */
	protected static function getMinutes(float $time): string {

		$minutes = (int)round($time * 60);

		return ($minutes === 0) ? '' : s("{value} min", $minutes);

	}

	/**
	 * Les minutes d'un jour sur une structure qui suit le temps, après la quantité de la case (`getQuantitiesWithAdd()`),
	 * dont un point les sépare (`planning.css`), hors du lien. Avec `$replace`, qui les pose dans le lien d'une
	 * quantité du jour, elles ouvrent le pavé en remplacement comme elle, où chaque personne corrige son temps.
	 * Vides sur une structure qui ne le suit pas.
	 */
	protected function getDayMinutes(float $time, ?\Closure $replace = NULL): string {

		$minutes = $this->time ? self::getMinutes($time) : '';

		if($minutes === '') {
			return '';
		}

		if($replace !== NULL) {
			$minutes = $replace($minutes);
		}

		return '<span class="planning-harvest-day-minutes">'.$minutes.'</span>';

	}

	/**
	 * La case d'un jour que la réponse d'une saisie éclaire (`HarvestWeekLib::getWritten()`), dans le panneau
	 * de son pli : sa quantité et son temps (`getQuantitiesWithAdd()`), ou en saisie rapide le champ d'une
	 * case restée vide (`getCell()`), une ligne ne rendant que l'une des deux.
	 * Les parts sont rendues dans la ligne de leur culture : le chemin part des enfants directs de la ligne
	 * visée, pour ne pas éclairer la même journée de chaque part avec celle de la culture.
	 */
	public static function getWrittenSelectors(array $written): array {

		$line = '#planning-harvest-'.$written['cultivation'].(($written['part'] === NULL) ? '' : '-'.$written['part']);

		return [
			$line.' > * > .util-bellows-panel .planning-harvest-day-quantities[data-date="'.$written['date'].'"]',
			$line.' > * > .util-bellows-panel > .planning-harvest-cell[data-date="'.$written['date'].'"]',
		];

	}

	/**
	 * La case d'un jour en saisie rapide qui n'a encore rien récolté (HN-B), un jour récolté rendant sa quantité
	 * et son « + » comme sans saisie rapide (`getQuantitiesWithAdd()`) : le champ de saisie, qui ne lit que la
	 * récolte de cette culture, ce jour-là et, pour une part, sur son couple, même vide : « Non spécifiée »
	 * refuse une variété ou un calibre dits (`\entry\EntryUi::getHarvestCell()`). Le champ porte tout ce
	 * contexte : la case n'a ni nombre, ni unité, ni horloge, que la phrase dit.
	 *
	 * Chaque pli de la semaine porte ses champs, ouvert ou non : un pli s'ouvre dans le navigateur, sans requête
	 * (`MainBellows`), et le champ du jour qu'on vient d'ouvrir doit y être aussitôt.
	 */
	protected function getCell(\structure\Structure $eStructure, \series\Cultivation $eCultivation, string $date, array $part = []): string {

		$h = '<div class="planning-harvest-cell" data-date="'.$date.'">';

			if($part === []) {
				$h .= new \entry\EntryUi()->getHarvestCell($eStructure, $eCultivation, $date);
			} else {
				$h .= new \entry\EntryUi()->getHarvestCell($eStructure, $eCultivation, $date, $part['eVariety'], $part['eSize'], part: TRUE);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * `util-bellows-titled` ne se pose qu'en tête : `MainBellows.title()` ne mesure que les cellules qui
	 * portent un nom, et une ligne n'en porte pas. Aujourd'hui prend la teinte de la grille des Interventions
	 * (retour 388), par la même règle.
	 */
	protected function getDayClass(string $date, array $day, bool $head = FALSE): string {

		$class = 'planning-harvest-day util-bellows-item'.TaskWeekGridUi::getTodayClass($date);

		if($day['future']) {
			$class .= ' util-bellows-inactive';
		}

		if($day['open']) {
			$class .= $head ? ' util-bellows-open util-bellows-titled' : ' util-bellows-open';
		}

		return $class;

	}

	/**
	 * L'assolement de la ligne, à la suite de son nom (retour 243), avec les mots des cartes de la vue
	 * Interventions (`TaskCardUi::getPlace()`).
	 */
	protected function getPlaces(\series\Cultivation $eCultivation): string {

		$eSeries = $eCultivation['series'];

		$places = new TaskCardUi()->getPlaces($eSeries['use'], $eSeries['cccPlace']);

		if($places === '') {
			return '';
		}

		return '<div class="planning-task-place">'.$places.'</div>';

	}

	/**
	 * L'intertitre d'une espèce, au-dessus de ses séries : sa vignette et son nom, que les séries ne répètent
	 * pas (R-Retours-0810, 225).
	 *
	 * L'intertitre n'a rien à saisir, mais il porte les plis des jours comme une ligne, vides, pour que chaque
	 * colonne de jour coure sans coupure du haut au bas de la grille (retours 238 et 239) : son nom s'arrête à
	 * la colonne de la série. Ses plis ne dépendent pas d'un jour ouvert, qu'un lecteur ouvre aussi par sa tête
	 * sur une semaine passée qui n'en ouvre aucun (`proposed`, `HarvestWeekLib::getDays()`). Une semaine à
	 * venir ne propose aucun jour : rien ne s'y lit d'un jour sur l'autre au niveau de l'espèce, et son
	 * intertitre court sur toute la ligne, au-dessus des plis de ses séries, sauf quand il porte les ventes et
	 * le stock de l'espèce (`$sales`, V47) : il pose alors toutes les cases d'une ligne, pour que ces deux
	 * colonnes tombent sous leur en-tête.
	 */
	public function getSection(\plant\Plant $ePlant, array $days, bool $canSelect = FALSE, bool $sales = FALSE, array $salesPlant = ['sold' => [], 'stock' => []]): string {

		$proposedDate = array_find_key($days, fn($day) => $day['proposed']);
		$full = ($proposedDate === NULL and $sales === FALSE);

		$h = '<div class="util-table-row planning-harvest-section" id="planning-harvest-plant-'.$ePlant['id'].'">';
			$h .= '<div class="'.($full ? 'util-table-full ' : '').'planning-harvest-crop">';
				// Quand les séries se cochent, la vignette coche ou décoche toutes celles de l'espèce (DG-2).
				if($canSelect) {
					$h .= '<a class="planning-harvest-select-plant" data-planning-harvest-select-plant="'.$ePlant['id'].'" data-keypad-vignette-source>'.\plant\PlantUi::getVignette($ePlant, '2rem').'</a>';
				} else {
					$h .= '<span data-keypad-vignette-source>'.\plant\PlantUi::getVignette($ePlant, '2rem').'</span>';
				}
				$h .= '<span class="planning-harvest-section-name">'.encode($ePlant['name']).'</span>';
			$h .= '</div>';

			if($sales) {
				$h .= $this->getSalesCells($salesPlant['sold'], $salesPlant['stock']);
			}

			if($full === FALSE) {

				foreach($days as $date => $day) {
					$h .= '<div class="'.$this->getDayClass($date, $day).'">';
						$h .= '<div class="util-bellows-band"></div>';
						$h .= '<div class="util-bellows-panel"></div>';
					$h .= '</div>';
				}

				$h .= '<div class="planning-harvest-total hide-xs-down"></div>';
				$h .= '<div class="planning-harvest-previous hide-lg-down"></div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les têtes des ventes et du stock, les mêmes aux deux écrans : deux colonnes, chacune son titre (décidé le
	 * 2026-12-08). Celle des ventes est un titre à deux lignes sans cadre, leur nom puis la fin de leur fenêtre, qui
	 * la choisit sur place parmi celles de la roue du planning (`getSalesWindowMenu()`).
	 */
	public function getSalesHead(\structure\Structure $eStructure, string $week, \structure\Member $eMember): string {

		$h = '<div class="planning-harvest-sales planning-harvest-sales-head">';
			$h .= '<div class="text-end planning-harvest-sales-label">'.$this->getSalesWindowMenu($eStructure, $week, $eMember).'</div>';
			$h .= '<div class="text-end planning-harvest-stock-label">'.s("Stock").'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le titre des ventes et la fin de leur fenêtre, sur deux lignes et sans cadre, à l'encre des titres de colonne, la
	 * flèche de `dropdown-toggle` au bout du jour : le titre ouvre la liste des fenêtres (retour 35, 2026-12-08). Chaque
	 * fenêtre de la liste dit son dernier jour à côté de sa durée, sauf aujourd'hui, qui n'en a pas d'autre.
	 */
	protected function getSalesWindowMenu(\structure\Structure $eStructure, string $week, \structure\Member $eMember): string {

		$h = '<a data-dropdown="bottom-end" class="dropdown-toggle planning-harvest-sales-window">'.$this->getSalesWindow($eMember['viewPlanningSalesDays'], $eMember['salesDate']).'</a>';

		$h .= '<div class="dropdown-list">';

			foreach(PlanningSetting::SALES_DAYS as $salesDays) {

				$label = TaskWeekUi::getSalesDaysLabel($salesDays);

				if($salesDays > 0) {
					$label .= ' <span class="util-annotation"><i>('.$this->getSalesDay($eMember['salesDates'][$salesDays]).')</i></span>';
				}

				$h .= '<a '.attr('data-ajax', '/planning/harvestWeek:doSalesDays').' '.attr('data-ajax-body', json_encode(['id' => $eStructure['id'], 'week' => $week, 'viewPlanningSalesDays' => $salesDays])).' class="dropdown-item'.($salesDays === $eMember['viewPlanningSalesDays'] ? ' selected' : '').'">'.$label.'</a>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le libellé du titre des ventes : « Ventes jusqu'à » puis, en gras, le dernier jour de la fenêtre, en toutes lettres et
	 * abrégé sous 992, où la colonne se resserre (décidé le 2026-12-08) ; « Ventes » puis « d'aujourd'hui » pour la
	 * seule journée en cours. Le stock, lui, n'a pas de fenêtre.
	 */
	protected function getSalesWindow(int $salesDays, string $date): string {

		if($salesDays === 0) {
			return s("Ventes").'<br/><b>'.s("d'aujourd'hui").'</b>';
		}

		$day = (int)date('N', strtotime($date));
		$number = (int)date('j', strtotime($date));

		$h = s("Ventes jusqu'à").'<br/>';
		$h .= '<b>';
			$h .= '<span class="hide-md-down">'.mb_strtolower(\util\DateUi::getDayName($day)).'</span>';
			// Un libellé raccourci que le CSS ne tire pas du jour entier : l'abréviation porte un point (« mar. »)
			$h .= '<span class="hide-lg-up">'.mb_strtolower(\util\DateUi::getDayNameShort($day)).'</span>';
			$h .= ' '.$number;
		$h .= '</b>';

		return $h;

	}

	/**
	 * Le dernier jour d'une fenêtre du menu, « mercredi 10/11 ».
	 */
	protected function getSalesDay(string $date): string {
		return mb_strtolower(\util\DateUi::getDayName((int)date('N', strtotime($date)))).' '.\util\DateUi::numeric($date, \util\DateUi::DAY_MONTH);
	}

	/**
	 * Les ventes à venir et le stock d'une espèce, une valeur par unité. Sous 768, leurs colonnes sont retirées et
	 * l'intertitre les passe sous son nom, une ligne chacun, où elles portent le libellé de leur en-tête.
	 */
	protected function getSalesCells(array $sold, array $stock): string {
		return $this->getSalesCell($sold).$this->getStockCell($stock);
	}

	/**
	 * Les deux cases d'une ligne de série, sans tiret : ventes et stock appartiennent à l'espèce, dont l'intertitre les
	 * porte (`getRow()`, `getPart()`). Sous 768, la ligne de série ne garde aucune des deux.
	 */
	protected function getSalesCellsBlank(): string {
		return '<div class="planning-harvest-sales text-end"></div><div class="planning-harvest-stock text-end hide-sm-down"></div>';
	}

	/**
	 * La case du stock seule, qu'une saisie hors série redessine sous l'intertitre de son espèce
	 * (`harvestWeek:doHarvestOutside`). Vide, elle se marque `planning-harvest-stock-none` et se retire sous 768, comme
	 * celle des ventes.
	 */
	public function getStockCell(array $stock): string {
		return '<div class="planning-harvest-stock text-end'.(($stock === []) ? ' planning-harvest-stock-none' : '').'">'.$this->getStockLabel($stock).$this->getSalesValue($stock, FALSE).'</div>';
	}

	/**
	 * La case des ventes seule, que le choix de la fenêtre redessine sans le stock (`harvestWeek:doSalesDays`). Vide, elle
	 * se marque `planning-harvest-sales-none` : sous 768, où elle passe sous le nom de l'espèce, hors de toute colonne,
	 * son tiret ne dirait rien et elle se retire.
	 */
	public function getSalesCell(array $sold): string {
		return '<div class="planning-harvest-sales text-end'.(($sold === []) ? ' planning-harvest-sales-none' : '').'">'.$this->getSalesLabel($sold).$this->getSalesValue($sold, TRUE).'</div>';
	}

	/**
	 * Les libellés que les ventes et le stock portent sous 768, où ils passent sous le nom de l'espèce, loin de leur
	 * en-tête, aux deux écrans (`HarvestPlantUi::getPlantSalesLine()`). Aux deux écrans, le stock passe aussi sous le nom
	 * au-dessus de 768 quand le tableau est trop étroit pour sa colonne : c'est la feuille qui retire son libellé hors de
	 * ce cas.
	 */
	protected function getSalesLabel(array $sold): string {
		return ($sold === []) ? '' : '<span class="util-annotation hide-md-up">'.s("Ventes à venir").'</span>';
	}

	protected function getStockLabel(array $stock): string {
		// Second rendu de l'en-tête « Stock », une autre rangée de la grille que le CSS ne rapproche pas de la case
		return ($stock === []) ? '' : '<span class="util-annotation planning-harvest-stock-caption">'.s("Stock").'</span>';
	}

	/**
	 * Une valeur par unité, le nombre à l'encre et l'unité en retrait comme le récolté (`HarvestPlantUi::getFigure()`), les
	 * ventes à venir en gras (`$bold`, décidé le 2026-12-08).
	 */
	protected function getSalesValue(array $entries, bool $bold): string {

		if($entries === []) {
			return \util\TextUi::none();
		}

		$h = '';

		foreach($entries as $entry) {
			$h .= '<div>'.HarvestPlantUi::getFigure($entry['value'], $entry['unit'], $bold).'</div>';
		}

		return $h;

	}

	/**
	 * Le nom d'une ligne : la série, puis sa saison, son
	 * lieu, la semaine de départ et les variétés quand `HarvestWeekLib::prepareNames()` a jugé qu'il
	 * fallait les dire. L'autocomplétion du panneau le reprend pour ses résultats. La ligne de la grille dit
	 * ses lieux et sa semaine de départ à côté du nom (`getRow()`), d'où `$places` et `$startWeek`.
	 */
	public function getName(\series\Cultivation $eCultivation, bool $places = TRUE, bool $startWeek = TRUE): string {

		$eSeries = $eCultivation['series'];

		$parts = [encode($eSeries['name'])];

		if($eCultivation['nameWithSeason']) {
			$parts[] = s("Saison {value}", $eSeries['season']);
		}

		$placesDisplayed = $places ? new TaskCardUi()->getPlaces($eSeries['use'], $eSeries['cccPlace']) : '';

		if($placesDisplayed !== '') {
			$parts[] = $placesDisplayed;
		}

		if($startWeek and $eCultivation['nameWithStartWeek']) {
			$parts[] = s("s{value}", week_number($eCultivation->getStartWeek($eCultivation['season'])));
		}

		if($eCultivation['nameWithVarieties']) {
			$parts[] = encode(implode(', ', $eCultivation['cSlice']->makeArray(fn($eSlice) => $eSlice['variety']['name'])));
		}

		return implode(' · ', $parts);

	}

	protected function getExpected(\series\Cultivation $eCultivation): string {

		if($eCultivation['expectedFirst'] === NULL) {
			return s("hors période prévue");
		}

		if($eCultivation['expectedFirst'] === $eCultivation['expectedLast']) {
			return s("prévue s{value}", week_number($eCultivation['expectedFirst']));
		}

		return s("prévue s{first} à s{last}", [
			'first' => week_number($eCultivation['expectedFirst']),
			'last' => week_number($eCultivation['expectedLast'])
		]);

	}

	/**
	 * Les quantités d'une semaine, dans la forme de la récolte, à la couleur de l'action Récolte.
	 */
	protected function getHarvested(array $quantities, string $color): string {

		$h = '';

		foreach($quantities as $unit => $quantity) {
			$h .= '<div><span class="annotation color-action" style="--action-color: '.$color.'">'.\product\UnitUi::getValue($quantity, $unit, short: TRUE).'</span></div>';
		}

		return $h;

	}

	/**
	 * Une quantité par unité, chacune sur sa ligne : deux unités d'une même période ne s'additionnent pas.
	 */
	public function getQuantities(array $quantities): string {

		$h = '';

		foreach($quantities as $unit => $quantity) {
			$h .= '<div>'.\product\UnitUi::getValue($quantity, $unit, short: TRUE).'</div>';
		}

		return $h;

	}

}
?>
