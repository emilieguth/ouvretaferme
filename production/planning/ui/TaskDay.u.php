<?php
namespace planning;

/**
 * Le Jour de l'écran « Interventions » (L5c), forme P1 retenue le 27/09 : la colonne « Sans
 * jour », puis une colonne par jour de la semaine, qui défilent de côté, aujourd'hui centré à
 * l'ouverture, comme le planning actuel et la maquette navigable (`jourColonnes()`).
 *
 * Les gestes de la composition J1 de `lots.md` s'y retrouvent ainsi (Q1, tranchée) : la
 * Journée est la colonne du jour, le Reste de la semaine est « Sans jour » ; « Aujourd'hui » et
 * « Retirer de la journée » sont le menu du jour de chaque carte à faire, que le glisser à la souris
 * double ; « J'ai aussi fait » est le « + » d'un jour passé ou d'aujourd'hui, qui ouvre « Nouvelle
 * intervention » avec Fait coché (retour 293).
 *
 * Chaque colonne a son identifiant stable (`#planning-day-<colonne>`) : un geste redessine les colonnes
 * qu'il change, et elles seules (`TaskDayLib::getChange()`).
 */
class TaskDayUi {

	public function __construct() {

		\Asset::css('planning', 'planning.css');
		\Asset::js('planning', 'planning.js');

	}

	public static function url(\structure\Structure $eStructure, ?string $week = NULL): string {

		$url = \structure\StructureUi::urlStructure($eStructure).'/planning/jour';

		if($week !== NULL and $week !== \Clock::week()) {
			$url .= '/'.$week;
		}

		return $url;

	}

	/**
	 * L'en-tête de semaine du planning actuel, comme la Semaine (`TaskWeekUi::getCalendar()`) : changer de
	 * semaine garde le Jour et le masque.
	 */
	public function getCalendar(\structure\Structure $eStructure, string $week): string {

		return new CalendarUi()->getWeek(
			$eStructure,
			$week,
			fn($week) => self::url($eStructure, $week)
		);

	}

	/**
	 * L'écran entier. Il porte ce que les gestes réémettent (`data-week`) et la semaine suivante du menu du jour
	 * (`data-week-next`), pour que leur réponse dessine les colonnes que l'on regarde.
	 * Les onglets sont au-dessus, hors de l'écran, comme sur la Semaine (`taskDay.v.php`).
	 *
	 * Une semaine sans aucune intervention (`$empty`) ne garde de la rangée des outils que la période, et
	 * « + À faire » et « + Fait » passent dans un état vide au-dessus des colonnes, comme à la Semaine
	 * (R-Retours-0410, point 18). Les colonnes restent : la tête d'un jour passé porte « J'ai aussi fait »,
	 * le seul geste qui y saisit ce qui a été fait.
	 *
	 * `$reminders` porte le pense-bête rangé par colonne (`ReminderLib::getByDay()`), NULL quand le membre l'a
	 * éteint.
	 */
	public function get(\structure\Structure $eStructure, string $week, string $weekNext, array $columns, \structure\Member $eMember, \Collection $cUser, bool $canCreate, array $canCreateByStatus, bool $empty, array $dues, ?array $reminders, array $zones): string {

		$h = '<div id="planning-day" class="'.TaskWeekUi::getColorClass($eMember).'" data-structure="'.$eStructure['id'].'" data-week="'.$week.'" data-week-next="'.$weekNext.'" data-batch="#planning-batch" onrender="PlanningTaskSelection.apply()">';

			$uiTab = new TabUi();

			$period = $uiTab->getPeriod('day', TaskWeekUi::url($eStructure, $week), self::url($eStructure, $week), TaskYearUi::url($eStructure, $week));

			if($empty) {

				$h .= $uiTab->getTools(\main\DesignUi::getGesturesBar('', start: $period));

				$h .= \main\DesignUi::getBlockEmpty(
					s("Aucune intervention cette semaine"),
					buttons: $canCreate ? TaskCreateUi::getEmptyButton($eStructure, 'taskDay', $week, $canCreateByStatus) : ''
				);

			} else {

				$h .= $uiTab->getTools(\main\DesignUi::getGesturesBar(
					'',
					$uiTab->getSearch($eMember, cUser: $cUser),
					$uiTab->getTaskDisplay($eMember).new TaskBatchUi()->getSelectButton().TaskCreateUi::getButton($eStructure, 'taskDay', $week, $canCreateByStatus),
					start: $period,
					searchWithStart: TRUE
				));

				$h .= $uiTab->getSearchEmpty();

			}

			$h .= '<div class="util-overflow-frame planning-day-scroll" onrender="PlanningTaskDay.center(this)">';
				$h .= '<div class="planning-day-columns">';

					foreach($columns as $key => $column) {
						$h .= $this->getColumn($eStructure, $week, $key, $column, $cUser, $canCreate, $empty, $reminders === NULL ? NULL : $reminders[$key], $zones);
					}

				$h .= '</div>';
			$h .= '</div>';

			$h .= new DueUi()->getZones($eStructure, $week, $dues);

			$h .= new TaskBatchUi()->get($eStructure, 'taskDay', $week, ['id' => $eStructure['id'], 'week' => $week], $eStructure['cUserTeamWeek']);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une colonne : sa tête, puis ses cartes rangées par action, sous le nom de l'action comme les blocs
	 * de la Semaine.
	 *
	 * La tête dit ce qui reste à faire en compteur et, sous un jour passé ou aujourd'hui, ce qui y a été
	 * fait et le temps passé ce jour-là par tout le monde. Un jour passé ou aujourd'hui porte
	 * « J'ai aussi fait » ; un jour à venir porte « Nouvelle intervention » sur ce jour (L5d).
	 *
	 * Aujourd'hui se nomme ainsi, et sa tête se teinte comme la colonne du même jour dans Récoltes.
	 *
	 * Les cartes vivent dans un corps distinct de la tête : à partir de la tablette, chaque colonne y défile
	 * seule, sous sa tête (R-Retours-0410, point 16).
	 *
	 * Au téléphone, « Sans jour » se replie en un rail le long des jours, qui porte son compte et s'ouvre
	 * par-dessus eux (maquette navigable, `centrerJourApresAssigner()`) : la flèche le referme.
	 *
	 * Sur un écran sans aucune intervention (`$empty`), le corps se tait : l'état vide de l'écran est le seul
	 * message, et huit états vides de même poids en dessous le noieraient, « Tout est posé sur un jour » le
	 * contredisant même (R-Retours-0410, point 18, décision). La tête reste, avec « J'ai aussi
	 * fait » sur un jour passé. « Sans jour » reste aussi, vide : `PlanningTaskDay.size()` lit sa largeur.
	 *
	 * Le pense-bête du jour ouvre le corps, au-dessus des cartes, y compris sur un écran vide : un rappel n'est
	 * pas une intervention. Son conteneur est rendu même sans rappel, pour qu'une réponse sache où l'écrire
	 * (`doReminder`, `taskDay.v.php`). Cette réponse ne redessine que lui : l'état vide de la colonne est donc rendu
	 * sans regarder les rappels, et c'est la feuille de style qui le masque tant que la colonne en montre un.
	 */
	public function getColumn(\structure\Structure $eStructure, string $week, string $key, array $column, \Collection $cUser, bool $canCreate, bool $empty, ?\Collection $cReminder, ?array $zones = NULL): string {

		$date = $column['date'];
		$today = \Clock::date();
		$past = ($date !== NULL and $date <= $today);

		$h = '<section class="util-card planning-day-column '.($date === $today ? 'planning-day-today' : '').'" id="planning-day-'.$key.'" data-column="'.$key.'" onrender="'.($date === NULL ? 'PlanningTaskDay.renderNone(this); ' : '').'PlanningTaskSelection.apply()">';

			$title = '<div class="planning-day-title">';

				if($date === NULL) {

					$title .= '<h4>'.s("Non défini").' '.\main\DesignUi::getCounter($column['todo'], class: 'planning-day-none-count').'</h4>';
					$title .= '<div class="util-annotation">'.s("Semaine {value}", week_number($week)).'</div>';

				} else {

					$title .= '<h4>';
						$title .= ($date === $today ? s("Aujourd'hui") : \util\DateUi::getDayName((int)date('N', strtotime($date)))).' ';
						$title .= '<span class="color-muted">'.\util\DateUi::numeric($date, \util\DateUi::DAY_MONTH).'</span>';
					$title .= '</h4>';

					if($past) {
						$title .= '<div class="util-annotation">'.$this->getDone($eStructure, $column).'</div>';
					}

				}

			$title .= '</div>';

			$end = '';

			if($date === NULL) {
				$end = '<a class="btn btn-only-icon btn-sm btn-outline-primary hide-sm-up planning-day-close" data-planning-day-close>'.\Asset::icon('chevron-left').'</a>';
			} else if($past and $canCreate) {
				$end = '<a href="'.encode(TaskCreateUi::url($eStructure, 'taskDay', $week, date: $date, status: \series\Task::DONE)).'" class="btn btn-sm btn-outline-primary">'.\Asset::icon('plus-lg').'<span class="hide-xs-down planning-day-also-label"> '.s("J'ai aussi fait").'</span></a>';
			} else if($canCreate) {
				$end = '<a href="'.encode(TaskCreateUi::url($eStructure, 'taskDay', $week, date: $date)).'" class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('plus-lg').'</a>';
			}

			$h .= \main\DesignUi::getTitle(NULL, $title, $end);

			$h .= '<div class="planning-day-body" onrender="PlanningTaskDay.restoreScroll(this)">';

				if($cReminder !== NULL) {
					$h .= $this->getReminders($eStructure, $week, $key, $cReminder);
				}

				if($column['cTask']->notEmpty()) {
					$h .= $this->getTasks($eStructure, $week, $key, $column['cTask'], $cUser, $canCreate and $past === FALSE);
				} else if($empty === FALSE) {
					$h .= \main\DesignUi::getBlockEmpty($this->getEmpty($column, $past), attributes: ['class' => 'planning-day-empty']);
				}

				if($date === NULL) {
					$h .= ($zones === NULL) ? '<div id="planning-day-zones"></div>' : $this->getZones($eStructure, $week, $zones, $cUser);
				}

			$h .= '</div>';

		$h .= '</section>';

		return $h;

	}

	/**
	 * « En retard » et « Non planifié » sous les cartes de « Sans jour », repliées tant que la personne ne les ouvre
	 * pas (`PlanningTaskDay.toggleZone()`), chacune avec son compte. Une zone vide ne se montre pas. Le nœud reste,
	 * vide, pour qu'une réponse qui redessine les zones le trouve. Une colonne redessinée sans que ses zones changent
	 * les rend sans elles (`$zones` à NULL dans `getColumn()`) : l'écran y remet celles qu'il avait, dépliées comme
	 * la personne les a laissées (`PlanningTaskDay.holdZones()`).
	 */
	public function getZones(\structure\Structure $eStructure, string $week, array $zones, \Collection $cUser): string {

		$h = '<div id="planning-day-zones" class="planning-day-zones">';

			foreach($zones as $zone) {
				if($zone['count'] > 0) {
					$h .= $this->getZone($eStructure, $week, $zone, $cUser);
				}
			}

		$h .= '</div>';

		return $h;

	}

	public function getZone(\structure\Structure $eStructure, string $week, array $zone, \Collection $cUser): string {

		$name = $zone['zone'];

		$head = \main\DesignUi::getTitle(
			NULL,
			\main\DesignUi::getFoldHead('<span class="planning-day-action-name">'.TaskWeekUi::getZoneTitle($name).'</span>'.\main\DesignUi::getCounter($zone['count']), '', 'planning-day-zone-toggle', ['data-planning-day-zone']),
			($name === TaskLateLib::LATE) ? TaskWeekUi::getLateDelay($eStructure, 'day') : '',
			'planning-day-zone-head'
		);

		$blocks = '';

		if($zone['loaded']) {
			foreach(array_keys($zone['blocks']) as $action) {
				$blocks .= $this->getZoneBlock($eStructure, $week, $zone, $action, $cUser);
			}
		}

		$h = \main\DesignUi::getFold($head, $blocks, $zone['loaded'], 'planning-day-zone', ['id' => 'planning-day-zone-'.$name, 'data-zone' => $name, 'data-count' => $zone['count']]);

		return $h;

	}

	/**
	 * Un bloc d'une zone, sous le nom de son action comme les groupes de la colonne, sans le « + » : une intervention se
	 * crée dans la semaine. Au-delà du plafond (`TaskLateLib::$threshold`), il montre ses plus récentes puis « Voir les
	 * N autres », qui le redessine entier.
	 */
	public function getZoneBlock(\structure\Structure $eStructure, string $week, array $zone, int $action, \Collection $cUser): string {

		$uiTaskCard = new TaskCardUi();

		$name = $zone['zone'];
		$block = $zone['blocks'][$action];

		$h = '<div class="planning-day-action" id="planning-day-zone-'.$name.'-'.$action.'" data-action="'.$action.'">';

			$h .= '<div class="planning-block-head planning-day-action-head">';
				$h .= '<div class="planning-block-name">';
					$h .= new TaskBatchUi()->getGroupCheckbox();
					$h .= TaskWeekUi::getActionCircle($block['eAction']);
					$h .= '<div class="planning-day-action-name">'.encode($block['eAction']['name']).'</div>';
				$h .= '</div>';
			$h .= '</div>';

			foreach($block['shown'] as $id) {
				$h .= $uiTaskCard->get($eStructure, $week, $zone['cTask'][$id], $cUser, $name);
			}

			$rest = $block['count'] - count($block['shown']);

			if($rest > 0) {
				$h .= '<div class="planning-week-more">';
					$h .= '<a data-ajax="'.encode(self::urlZone($eStructure, $week, $name, $action)).'" data-ajax-method="get" class="btn btn-sm btn-outline-primary">'.p("Voir l'autre", "Voir les {value} autres", $rest).'</a>';
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	public static function urlZone(\structure\Structure $eStructure, string $week, string $zone, ?int $action = NULL): string {

		return '/planning/taskDay:zone?'.http_build_query([
			'id' => $eStructure['id'],
			'week' => $week,
			'zone' => $zone,
			'action' => $action,
		]);

	}

	public function getReminders(\structure\Structure $eStructure, string $week, string $key, \Collection $cReminder): string {

		return '<div id="planning-day-reminders-'.$key.'">'.new ReminderUi()->getDay($eStructure, $week, $cReminder).'</div>';

	}

	protected function getDone(\structure\Structure $eStructure, array $column): string {

		if($column['done'] === 0) {
			return s("rien de fait");
		}

		$done = p("{value} faite", "{value} faites", $column['done']);

		if($eStructure->hasTime() and $column['time'] > 0.0) {
			$done .= ' · '.DurationUi::getSpent($column['time']);
		}

		return $done;

	}

	/**
	 * L'état vide d'une colonne dit si le masque l'a vidée ou s'il n'y a rien.
	 */
	protected function getEmpty(array $column, bool $past): string {

		if($column['hidden']) {
			return s("Rien ne reste à montrer");
		}

		if($column['date'] === NULL) {
			return s("Tout est posé sur un jour");
		}

		return $past ? s("Rien ce jour-là") : s("Rien de posé");

	}

	/**
	 * Les cartes d'une colonne, dans l'ordre de la Semaine (`TaskWeekLib::get()`), qui range déjà par
	 * action : un groupe s'ouvre à chaque action nouvelle. Sa tête porte, comme un bloc de la Semaine, la
	 * case qui prend ses cartes à faire et, dans « Sans jour » et les jours à venir, le « + » qui ouvre
	 * « Nouvelle intervention » sur son action et son jour (L5d). Le groupe porte son action, où le glisser
	 * d'une carte cherche sa place (`PlanningTaskDay.placeGhost()`).
	 */
	protected function getTasks(\structure\Structure $eStructure, string $week, string $key, \Collection $cTask, \Collection $cUser, bool $canCreate): string {

		$uiTaskCard = new TaskCardUi();
		$uiTaskBatch = new TaskBatchUi();

		$h = '';
		$action = NULL;

		foreach($cTask as $eTask) {

			if($eTask['action']['id'] !== $action) {

				if($action !== NULL) {
					$h .= '</div>';
				}

				$action = $eTask['action']['id'];

				$h .= '<div class="planning-day-action" data-action="'.$action.'">';
				$h .= '<div class="planning-block-head planning-day-action-head">';
					$h .= '<div class="planning-block-name">';
						$h .= $uiTaskBatch->getGroupCheckbox();
						$h .= TaskWeekUi::getActionCircle($eTask['action']);
						$h .= '<div class="planning-day-action-name">'.encode($eTask['action']['name']).'</div>';
					$h .= '</div>';
					if($canCreate) {
						$h .= '<a href="'.encode(TaskCreateUi::url($eStructure, 'taskDay', $week, eAction: $eTask['action'], date: ($key === TaskDayLib::NONE) ? NULL : $key)).'" class="btn btn-only-icon btn-xs btn-outline-primary">'.\Asset::icon('plus-lg').'</a>';
					}
				$h .= '</div>';

			}

			$h .= $uiTaskCard->get($eStructure, $week, $eTask, $cUser, $key);

		}

		$h .= '</div>';

		return $h;

	}

}
?>
