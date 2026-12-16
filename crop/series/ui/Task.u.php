<?php
namespace series;

class TaskUi {

	private static $export = FALSE;

	public function __construct() {

		\Asset::css('sequence', 'flow.css');

		\Asset::css('series', 'task.css');
		\Asset::js('series', 'task.js');

	}

	public static function setExport(bool $export): void {
		self::$export = $export;
	}

	public static function getPanelHeader(Task $eTask): string {

		$eTask->expects([
			'action' => ['name']
		]);

		return encode($eTask['action']['name']);

	}

	/**
	 * @param Series $eSeries La série dont la page porte la barre : ses gestes redessinent la page (`origin=serie`), et
	 *   Temps et Récolte ouvrent les panneaux du nouveau planning (R-FicheSerie).
	 */
	public function getBatch(\structure\Structure $eStructure, Series $eSeries): string {

		$form = new \util\FormUi();

		$sheet = $form->hidden('structure', $eStructure);
		$sheet .= $form->hidden('id', $eStructure);
		$sheet .= $this->getSheetHidden($form, $eSeries);

		$urlHarvest = '/planning/taskWeek:batchHarvest';

		$menu = $sheet;

		if($eStructure->canPlanning()) {
			// « Récolte » ouvre le pavé du planning par son délégué (`planning.js`), comme « Fait » de la pépinière
			// (`NurseryUi`)
			\Asset::js('planning', 'planning.js');
			$menu .= '<a data-planning-batch-harvest-open="'.$urlHarvest.'" class="batch-one-item batch-harvest">'.\Asset::icon('basket2').'<span>'.s("Récolte").'</span></a>';
		}
		if($eStructure->canPlanning()) {
			$menu .= '<a data-ajax-submit="/series/task:doUpdateTodoCollection" class="batch-one-item batch-todo" data-confirm="'.s("Annuler la réalisation de cette intervention ?").'">'.\Asset::icon('arrow-up-left').'<span>'.s("À faire").'</span></a>';
		}
		if($eStructure->canPlanning()) {

			$menu .= '<div class="batch-planned">';
				$menu .= '<a data-dropdown="top-start" class="batch-one-item">';
					$menu .= \Asset::icon('watch');
					$menu .= '<span>'.s("Planifier").'</span>';
				$menu .= '</a>';
				$menu .= $this->getBatchPlanned('batch-task-one-form');
			$menu .= '</div>';

		}
		if($eStructure->canPlanningLimited()) {
			$menu .= '<a data-ajax-submit="/series/comment:createCollection" data-ajax-method="get" class="batch-one-item">'.\Asset::icon('chat-dots-fill').'<span>'.s("Commenter").'</span></a>';
		}
		if($eStructure->canPlanning()) {
			$menu .= '<a class="batch-one-item batch-update" data-structure="'.$eStructure['id'].'">'.\Asset::icon('gear-fill').'<span>'.s("Modifier").'</span></a>';
		}
		if($eStructure->canPlanning()) {
			$menu .= '<a data-ajax-submit="/series/task:doDeleteCollection" class="batch-one-item batch-item-delete" data-confirm="'.s("Confirmer la suppression de cette intervention ?").'">'.\Asset::icon('trash').'<span>'.s("Supprimer").'</span></a>';
		}

		$h = \util\BatchUi::one('batch-task-one', $menu);

		$menu = $sheet;
		
		if(
			$eStructure->conf(\structure\Feature::class)['time'] and
			$eStructure->canPlanningLimited()
		) {

			$menu .= '<a data-ajax-submit="/planning/taskWeek:batchTime" data-ajax-method="get" class="batch-item batch-timesheet">';
				$menu .= \Asset::icon('clock');
				$menu .= '<span>'.s("Temps de travail").'</span>';
			$menu .= '</a>';

		}

		if($eStructure->canPlanning()) {

			$menu .= '<a data-ajax-submit="'.$urlHarvest.'" data-ajax-method="get" class="batch-item batch-harvest">';
				$menu .= \Asset::icon('basket2');
				$menu .= '<span>'.s("Récolte").'</span>';
			$menu .= '</a>';

		}

		if($eStructure->canPlanning()) {

			// Une semaine vide vaut la semaine courante, une semaine absente est refusée (`doUpdateDoneCollection`).
			$menu .= '<a data-ajax-submit="/series/task:doUpdateDoneCollection" post-done-week="" class="batch-item batch-done">';
				$menu .= \Asset::icon('check-lg');
				$menu .= '<span>'.s("Fait !").'</span>';
			$menu .= '</a>';

			$menu .= '<a data-ajax-submit="/series/task:doUpdateTodoCollection" data-confirm="'.s("Annuler la réalisation des interventions ?").'" class="batch-item batch-todo">';
				$menu .= \Asset::icon('arrow-up-left');
				$menu .= '<span>'.s("À faire").'</span>';
			$menu .= '</a>';

		}

		if($eStructure->canPlanning()) {

			$menu .= '<div class="batch-planned">';
				$menu .= '<a data-dropdown="top-start" class="batch-item">';
					$menu .= \Asset::icon('watch');
					$menu .= '<span>'.s("Planifier").'</span>';
				$menu .= '</a>';
				$menu .= $this->getBatchPlanned('batch-task-form');
			$menu .= '</div>';

		}

		if($eStructure->canPlanningLimited()) {

			$menu .= '<a data-ajax-submit="/series/comment:createCollection" data-ajax-method="get" class="batch-item">';
				$menu .= \Asset::icon('chat-dots-fill');
				$menu .= '<span>'.s("Commenter").'</span>';
			$menu .= '</a>';

		}

		if($eStructure->canPlanning()) {

			$danger = '<a data-ajax-submit="/series/task:doDeleteCollection" data-confirm="'.s("Confirmer la suppression de ces interventions ?").'" class="batch-item batch-item-delete">';
				$danger .= \Asset::icon('trash');
				$danger .= '<span>'.s("Supprimer").'</span>';
			$danger .= '</a>';

		} else {
			$danger = NULL;
		}
		
		$h .= \util\BatchUi::group('batch-task', $menu, $danger, title: s("Pour les interventions sélectionnées"), hide: 'Task.hidePlanningSelection()');

		return $h;

	}

	protected function getBatchPlanned(string $formId) {

		$h = '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.s("Planifier").'</div>';
			$h .= '<div class="batch-planned-weeks">';
				$h .= '<a data-ajax-submit="/series/task:doUpdatePlannedCollection" data-ajax-target="#'.$formId.'" post-planned-week="'.\Clock::week().'" class="dropdown-item batch-planned-other">';
					$h .= '<div>'.s("Cette semaine").'</div>';
					$h .= '<div class="batch-planned-days-date">'.s("Semaine {week}, {year}", ['week' => week_number(\Clock::week()), 'year' => week_year(\Clock::week())]).'</div>';
				$h .= '</a>';
				$h .= '<a data-ajax-submit="/series/task:updatePlannedCollection" data-ajax-method="get" data-ajax-target="#'.$formId.'" class="dropdown-item batch-planned-other">';
					$h .= '<div>'.s("Une autre semaine").'</div>';
				$h .= '</a>';
			$h .= '</div>';
			$h .= '<a data-ajax-submit="/series/task:doIncrementPlannedCollection" data-ajax-target="#'.$formId.'" class="dropdown-item batch-postpone" post-increment="-1">'.s("Décaler une semaine plus tôt").'</a>';
			$h .= '<a data-ajax-submit="/series/task:doIncrementPlannedCollection" data-ajax-target="#'.$formId.'" class="dropdown-item batch-postpone" post-increment="1">'.s("Décaler une semaine plus tard").'</a>';
			$h .= '<a data-ajax-submit="/series/task:incrementPlannedCollection" data-ajax-method="get" data-ajax-target="#'.$formId.'" class="dropdown-item batch-postpone">'.s("Décaler davantage").'</a>';
		$h .= '</div>';

		return $h;

	}

	public function getBatchHarvestString(Task $eTask): string {

		$eTask->expects(['plant', 'variety', 'harvestSize', 'harvestUnit']);

		return
			($eTask['plant']->empty() ? '' : $eTask['plant']['id'])
			.'-'.($eTask['variety']->empty() ? '' : $eTask['variety']['id'])
			.'-'.($eTask['harvestSize']->empty() ? '' : $eTask['harvestSize']['id'])
			.'-'.($eTask['harvestUnit'] ?? '');

	}

	/**
	 * Ce qu'un envoi parti de la page d'une série réémet, pour que la réponse redessine cette page
	 * (`series/series:doSheet`) au lieu de la recharger.
	 */
	protected function getSheetHidden(\util\FormUi $form, Series $eSeries): string {

		if($eSeries->empty()) {
			return '';
		}

		return $form->hidden('origin', 'serie').$form->hidden('series', $eSeries);

	}

	public function getBatchCheckbox(\util\FormUi $form, Task $eTask): string {

		$batch = [];

		if($eTask['action']['fqn'] === ACTION_RECOLTE) {
			$batch[] = 'harvest';
		}
		if($eTask->acceptPostpone() === FALSE) {
			$batch[] = 'not-postpone';
		}
		if($eTask->isDone()) {
			$batch[] = 'done';
		}
		if($eTask['series']->notEmpty()) {
			$batch[] = 'series';
		}
		if($eTask->isTodo()) {
			$batch[] = 'todo';
		}
		if($eTask['plannedUsers']) {
			$batch[] = 'users';
			foreach($eTask['plannedUsers'] as $user) {
				$batch[] = 'user-'.$user;
			}
		}

		$checked = (
			self::$export and
			$eTask->isDone()
		);

		return $form->inputCheckbox('batch[]', $eTask['id'], [
			'checked' => $checked,
			'data-week' => $eTask['doneWeek'] ?? $eTask['plannedWeek'],
			'data-batch' => implode(' ', $batch),
			'data-series' => $eTask['series']->empty() ? '' : $eTask['series']['id'],
			'oninput' => 'Task.changePlanningSelection()'
		]);

	}

	public function getTaskPlace(Task $eTask, ?string $week = NULL): string {

		$place = '';

		if(
			self::$export and
			$eTask['plant']->notEmpty()
		) {
			$place .= \plant\PlantUi::getVignette($eTask['plant'], '1.5rem');
			$place .= '<span class="tasks-planning-item-plant">'.encode($eTask['plant']['name']).'</span>';
		}

		if($eTask['series']->empty() === FALSE) {
			$name = '<span class="tasks-planning-item-series-name">'.SeriesUi::name($eTask['series']).'</span>';
			$place .= '<span>';
				$place .= s("Série {value}", $name);
				// La structure connectée est celle dont la base a fourni l'intervention
				$place .= \sequence\CropUi::start($eTask['cultivation'], \work\WorkSetting::getMainActions(\structure\Structure::getConnected()));
				if(
					$week !== NULL and
					$eTask['series']['season'] !== week_year($week)
				) {
					$place .= ' - '.s("Saison {value}", $eTask['series']['season']);
				}
				if($eTask['series']['cccPlace']->notEmpty()) {
					$place .= ' - <div class="tasks-planning-item-series-places">'.new CultivationUi()->displayPlaces($eTask['series']['use'], $eTask['series']['cccPlace']).'</div>';
				}
			$place .= '</span>';
		} else if($eTask['cccPlace']->notEmpty()) {
			$place .= '<div class="tasks-planning-item-series-places">'.new CultivationUi()->displayPlaces(Series::BED, $eTask['cccPlace']).'</div>';
		} else {
			return '';
		}

		return '<div class="tasks-planning-item-series">'.$place.'</div>';

	}

	public function getTaskContent(Task $eTask, bool $showPlant = TRUE, bool $showAction = TRUE, bool $showTools = FALSE): string {

		\Asset::css('structure', 'action.css');

		$content = '';

		if($showAction) {

			$content .= '<div class="tasks-planning-item-label">';
				if($eTask->isDone() and $eTask['action']['fqn'] === ACTION_RECOLTE) {
					if($showPlant) {
						$content .= '<span class="action-name">'.encode($eTask['plant']['name']).'</span> ';
					}
					$content .= $this->getMore($eTask);
				} else {
					$content .= $this->getAction($eTask);
				}
			$content .= '</div>';

		} else {

			if($eTask['plant']->notEmpty()) {
				if($showPlant) {
					$content .= '<span class="action-name">'.encode($eTask['plant']['name']).'</span> ';
				}
			}

			$content .= $this->getMore($eTask);

			if($showTools) {
				$content .= $this->getTaskTools($eTask);
			}

		}

		$h = '';

		if($content) {
			$h .= '<div class="tasks-planning-item-content">';
				$h .= $content;
			$h .= '</div>';
		}

		return $h;
	}

	/**
	 * Les produits puis les outils d'une intervention, à la suite de son complément, avec la dose d'un produit
	 * phytosanitaire : le planning actuel et la grille de la Semaine les écrivent ainsi. `FlowUi::getTools()` en
	 * fait un bloc à part, sans la dose, qui ne se place pas sur la ligne du complément.
	 */
	public function getTaskTools(Task $eTask): string {

		$h = '';

		foreach(new \Collection()->mergeCollection($eTask['cProduct?']())->mergeCollection($eTask['cTool?']()) as $eTool) {
			$h .= ' <span class="flow-tool-name">'.\work\ToolUi::getVignette($eTool, '2rem', '1.5rem').' '.encode($eTool['name']).$this->getTreatmentSummary($eTask, $eTool).'</span> ';
		}

		return $h;

	}

	protected function getTreatmentSummary(Task $eTask, \work\Tool $eTool): string {

		if(
			$eTool['routineName'] !== 'phyto' or
			$eTask['treatment'] === NULL or
			$eTask['treatment']['dose'] === NULL
		) {
			return '';
		}

		$h = ' · '.\util\TextUi::number($eTask['treatment']['dose'], NULL).' '.($eTask['treatment']['unit'] ?? $eTool['routineValue']['unit']);

		if($eTool['routineValue']['readyToUse'] === FALSE and $eTask['treatment']['water'] !== NULL) {
			$h .= ' · '.s("{value} L/ha", $eTask['treatment']['water']);
		}

		return $h;

	}

	public function getTaskDescription(Task $eTask): string {

		\Asset::css('structure', 'action.css');

		$h = '';

		$description = $this->getDescription($eTask);

		if($description) {
			$h .= '<div class="tasks-planning-item-description">';
				$h .= $description;
			$h .= '</div>';
		}

		return $h;
	}

	public function getTaskComplement(Task $eTask) {

		$h = '';

		foreach($this->getTaskSizeVariety($eTask) as $part) {
			$h .= ' '.$part.' ';
		}

		$h .= $this->getTaskMethods($eTask);

		return $h;

	}

	public function getTaskSizeVariety(Task $eTask): array {

		$parts = [];

		if($eTask['action']['fqn'] === ACTION_RECOLTE) {

			$eTask->expects(['harvestSize', 'variety']);

			if($eTask['harvestSize']->notEmpty()) {
				$parts[] = '<span class="task-size-name">'.encode($eTask['harvestSize']['name']).'</span>';
			}

		}

		if($eTask['variety']->notEmpty()) {
			$parts[] = '<span class="task-variety-name">'.encode($eTask['variety']['name']).'</span>';
		}

		return $parts;

	}

	public function getTaskMethods(Task $eTask): string {

		$h = '';

		foreach($eTask['cMethod?']() as $eMethod) {
			$h .= ' <span class="flow-method-name">'.encode($eMethod['name']).'</span> ';
		}

		return $h;

	}

	public function getMore(Task $eTask): string {

		$h = $this->getTaskComplement($eTask);
		$h .= new \sequence\FlowUi()->getMore($eTask);

		return $h;

	}

	public function getTimeline(\structure\Structure $eStructure, Series $eSeries, \Collection $cCultivation, \Collection $cTask): string {

		\Asset::css('sequence', 'flow.css');

		if($cTask->empty()) {
			return $this->getEmptyTimeline($eSeries);
		}

		$form = new \util\FormUi();

		$h = '<script type="text/javascript">Task.labels = '.json_encode([
			'withFollowing' => s("avec les suivantes"),
			'alone' => s("seule"),
		]).';</script>';

		$h .= '<div id="series-task-wrapper" data-structure="'.$eSeries['structure']['id'].'" data-series="'.$eSeries['id'].'" data-batch="#batch-task" onrender="Task.settleMove(this); Task.layoutDelays(this)">';

			$h .= \main\DesignUi::getTitle('h3', s("Interventions"), $this->planTask($eSeries));

			$h .= '<div class="flow-timeline-wrapper flow-timeline-vertical stick-xs">';

				$h .= '<div class="flow-timeline flow-timeline-header">';

					$h .= '<div></div>';
					$h .= '<div class="util-table-header flow-timeline-axis-header">';
						$h .= s("Semaine");
					$h .= '</div>';
					$h .= '<div></div>';
					$h .= '<div class="util-table-header flow-timeline-rows-header">';
						$h .= '<label class="flow-timeline-update">';
							$h .= $form->inputCheckbox(attributes: ['onclick' => 'Task.checkPlanningSeries(this)', 'class' => 'batch-all']);
							$h .= '<span>'.s("Intervention").'</span>';
						$h .= '</label>';
					$h .= '</div>';

				$h .= '</div>';

				$h .= $this->getTimelineBody($cTask, [
					'item' => function(Task $eTask, bool $newWeek) {

						$h = '';

						if($newWeek) {
							$h .= '<div class="flow-timeline-circle">'.s("s{value}", week_number($eTask['display'])).'</div>';
						}

						return $h;

					},
					'content' => function(Task $eTask, string $update) use($eStructure, $eSeries, $cCultivation, $form) {

						if($eTask['cultivation']->empty() === FALSE) {
							$eCultivation = $cCultivation[$eTask['cultivation']['id']];
							$eTask['plant'] = $eCultivation['plant'];
							$eTask['cultivation'] = $eCultivation;
						}

						// La fiche : le nom et la description côte à côte, le temps, l'état
						// et la case à droite ; le matériel et les commentaires dessous.
						$h = '<div class="flow-timeline-card-head">';
							$h .= $update;
							$h .= '<a href="'.\planning\TaskDetailUi::url($eTask).'" class="flow-timeline-text">'.$this->getAction($eTask).'</a>';
							$h .= $this->getDescription($eTask);
							$h .= '<div class="flow-timeline-card-side">';
								if($eStructure->conf(\structure\Feature::class)['time']) {
									$h .= $this->getTime($eTask);
								}
								// Sur la fiche, on coche après coup ce qui s'est fait comme prévu : la semaine prévue, et non
								// celle où l'on coche comme dans le planning (décidé le 28/10).
								$h .= $this->getDone($eTask, $eTask['plannedWeek'] ?? \Clock::week(), eSeries: $eSeries);
							$h .= '</div>';
						$h .= '</div>';

						$h .= new \sequence\FlowUi()->getTools($eTask);
						$h .= $this->getComments($eTask);

						return $h;

					},
					'update' => function(Task $eTask) use($form) {

						$filters = [
							'data-filter-action' => $eTask['action']['id'],
							'data-filter-plant' => ($eTask['plant']->empty() ? '' : $eTask['plant']['id']),
							'data-filter-harvest' => $this->getBatchHarvestString($eTask)
						];

						$h = '<label class="flow-timeline-select batch-checkbox" '.attrs($filters).'>';
							$h .= $this->getBatchCheckbox($form, $eTask);
						$h .= '</label>';

						return $h;

					}
				], TRUE, $cCultivation, harvestMovable: ($eSeries['status'] === Series::OPEN));

			$h .= '</div>';

		$h .= '</div>';

		$h .= $this->getBatch($eStructure, eSeries: $eSeries);

		return $h;

	}

	/**
	 * Ce que poste la coche de `getDone()`, et chaque jour de la bulle d'un traitement qu'elle ouvre (`getDoneDay()`).
	 */
	public static function getDoneBody(Task $eTask, string $week, Series $eSeries): array {

		$body = [['structure', $eTask['structure']['id']], ['ids[]', $eTask['id']], ['doneWeek', $week]];

		if($eSeries->notEmpty()) {
			$body[] = ['origin', 'serie'];
			$body[] = ['series', $eSeries['id']];
		}

		return $body;

	}

	/**
	 * La bulle du jour d'un traitement que la coche de `getDone()` laisserait sans jour, posée sous la coche : chaque
	 * jour recoche avec ce jour, la croix ferme sans rien écrire.
	 */
	public function getDoneDay(Task $eTask, string $week, array $days, Series $eSeries): string {

		$body = self::getDoneBody($eTask, $week, $eSeries);

		$h = '<div class="task-done-day" id="series-task-day-'.$eTask['id'].'">';
			$h .= \planning\TaskCardUi::getDayChoice($days, fn(string $date) => 'data-ajax="/series/task:doUpdateDoneCollection" '.attrAjaxBody(array_merge($body, [['doneDate', $date]])));
			$h .= '<div class="task-done-day-foot">';
				$h .= '<a class="util-sheet-close" data-task-done-day-close>'.\Asset::icon('x-lg').'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	protected function getEmptyTimeline(Series $eSeries): string {

		$h = '<div id="series-task-wrapper" data-structure="'.$eSeries['structure']['id'].'" data-series="'.$eSeries['id'].'">';
			$h .= \main\DesignUi::getTitle('h3', s("Interventions"), $this->planTask($eSeries));
			$h .= \main\DesignUi::getEmpty(s("Vous n'avez pas encore saisi d'intervention pour cette série."));
		$h .= '</div>';

		return $h;

	}

	public function planTask(Series $eSeries): string {

		if(
			$eSeries['status'] !== Series::OPEN or
			(new Task(['structure' => $eSeries['structure']]))->canWrite() === FALSE
		) {
			return '';
		}

		$h = '<div>';
			$h .= '<a class="btn btn-outline-primary dropdown-toggle" data-dropdown="bottom-end">'.\Asset::icon('calendar-plus').' '.s("Nouvelle intervention").'</a>';
			$h .= '<div class="dropdown-list">';

				$h .= '<div class="dropdown-title">'.s("Nouvelle intervention").'</div>';
				$h .= '<a href="'.encode(\planning\TaskCreateUi::url($eSeries['structure'], 'taskWeek', \Clock::week(), status: Task::TODO, eSeries: $eSeries, origin: 'serie')).'" class="dropdown-item">'.s("Planifier une future intervention").'</a>';
				$h .= '<a href="'.encode(\planning\TaskCreateUi::url($eSeries['structure'], 'taskWeek', \Clock::week(), status: Task::DONE, eSeries: $eSeries, origin: 'serie')).'" class="dropdown-item">'.s("Ajouter une intervention déjà réalisée").'</a>';

			$h .= '</div>';
		$h .= '</div>';

		return $h;
	}

	/**
	 * @param Series $eSeries La série dont la page porte la case, que la réponse redessine (`origin=serie`).
	 */
	public function getDone(Task $eTask, string $week, array $onUpdate = [], Series $eSeries = new Series()): string {

		\Asset::css('sequence', 'flow.css');

		$h = '<div class="flow-timeline-done" id="series-task-done-'.$eTask['id'].'">';

			if(
				$eTask->isTodo() and
				$eTask->canWrite()
			) {

				$h .= '<a data-ajax="/series/task:doUpdateDoneCollection" '.attrs($onUpdate).' '.attrAjaxBody(self::getDoneBody($eTask, $week, $eSeries)).' class="flow-timeline-status-todo">';
					$h .= \Asset::icon('check');
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getAction(Task $eTask, \Collection $cActionMain = new \Collection()): string {
		return \work\ActionUi::text($eTask, $cActionMain).' '.$this->getMore($eTask);
	}

	// La bulle du glissé : ce que « avec la suite » emporte, semaine par semaine.
	// Chargée à l'appui long, pas avant — la liste vit côté serveur ; le choix,
	// lui, se fait au geste (monter ou descendre jusqu'à une cible).
	public function getShiftChoice(Task $eTask, \Collection $cTaskFollowing, \Collection $cCultivationFollowing): string {

		$eTask->expects(['action', 'plannedWeek']);

		$tasks = implode(',', $cTaskFollowing->getIds());
		$cultivations = implode(',', $cCultivationFollowing->getIds());
		$count = $cTaskFollowing->count() + $cCultivationFollowing->count();

		$h = '<div id="series-choice" class="series-item-timeline-choice" data-tasks="'.$tasks.'" data-cultivations="'.$cultivations.'">';

			$h .= '<div class="series-item-timeline-choice-title">'.encode($eTask['action']['name']).' <span>'.s("s{value}", week_number($eTask['plannedWeek'])).'</span></div>';

			$h .= '<div class="series-item-timeline-choice-body">';

				if($count > 0) {

					$h .= '<ul class="series-item-timeline-choice-list">';
						foreach($cTaskFollowing as $eTaskFollowing) {
							$h .= '<li>';
								$h .= \work\ActionUi::getCircle($eTaskFollowing['action']).' ';
								$h .= encode($eTaskFollowing['action']['name']);
								$h .= '<span>'.s("s{value}", week_number($eTaskFollowing['plannedWeek'])).'</span>';
							$h .= '</li>';
						}
						foreach($cCultivationFollowing as $eCultivation) {
							$weeks = $eCultivation['harvestWeeksExpected'];
							sort($weeks);
							$h .= '<li>';
								$h .= '<span class="series-item-timeline-choice-harvest">'.s("R").'</span> ';
								$h .= s("Récolte attendue de {value}", encode($eCultivation['plant']['name']));
								$h .= '<span>'.s("s{from} – s{to}", ['from' => week_number($weeks[0]), 'to' => week_number(end($weeks))]).'</span>';
							$h .= '</li>';
						}
					$h .= '</ul>';

				} else {

					$h .= '<div class="series-item-timeline-choice-alone">'.s("Rien ne suit cette intervention : elle se déplace seule.").'</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getDescription(Task $eTask): string {

		if($eTask['description'] === NULL) {
			return '';
		}

		$description = \util\TextUi::tiny(\util\TextUi::multiline($eTask['description']), FALSE);

		$lines = [];

		foreach(explode("\n", $description) as $position => $content) {

			if(str_starts_with($content, 'o ') or str_starts_with($content, 'O ')) {
				$line = '<div class="flow-timeline-description-list util-tick-line">';
					if($eTask->canWrite()) {
						$line .= '<div class="util-tick" data-action="task-checkbox" post-structure="'.$eTask['structure']['id'].'" post-id="'.$eTask['id'].'" post-position="'.$position.'" post-check="1" data-ajax-navigation="never">'.\Asset::icon('circle').'</div>';
					} else {
						$line .= \Asset::icon('circle');
					}
					$line .= '<div>'.ltrim(mb_substr($content, 1)).'</div>';
				$line .= '</div>';
			} else if(str_starts_with($content, 'x ') or str_starts_with($content, 'X ')) {
				$line = '<div class="flow-timeline-description-list util-tick-line">';
					if($eTask->canWrite()) {
						$line .= '<div class="util-tick" data-action="task-checkbox" post-structure="'.$eTask['structure']['id'].'" post-id="'.$eTask['id'].'" post-position="'.$position.'" post-check="0" data-ajax-navigation="never">'.\Asset::icon('check-circle').'</div>';
					} else {
						$line .= \Asset::icon('check-circle');
					}
					$line .= '<div>'.ltrim(mb_substr($content, 1)).'</div>';
				$line .= '</div>';
			} else {
				$line = $content;
			}

			$lines[] = $line;

		}

		$h = '<div class="flow-timeline-description" data-task="'.$eTask['id'].'">';
			$h .= implode("\n", $lines);
		$h .= '</div>';

		return $h;

	}

	public function getComments(Task $eTask): string {

		$h = '';

		if($eTask['cComment']->notEmpty()) {
			$h .= '<div class="flow-timeline-comments util-print-hide" id="task-'.$eTask['id'].'-comments">';
				$h .= new CommentUi()->getList($eTask['cComment']);
			$h .= '</div>';
		}

		return $h;

	}

	/**
	 * `$origin` est le lieu où le menu est affiché, que la suppression poste pour que la réponse sache où revenir
	 * (`doDelete`, `doDeleteRepeat`).
	 */
	protected function getDeleteItems(Task $eTask, string $origin): string {

		$postTask = ' post-structure="'.$eTask['structure']['id'].'" post-origin="'.$origin.'"';

		if($eTask['repeat']->empty()) {
			return '<a data-ajax="/series/task:doDelete" class="dropdown-item" post-id="'.$eTask['id'].'"'.$postTask.' data-confirm="'.s("Confirmer la suppression de cette intervention ?").'">'.s("Supprimer l'intervention").'</a>';
		}

		$h = '<div class="dropdown-subtitle">'.s("Supprimer").'</div>';
		$h .= '<a data-ajax="/series/task:doDelete" class="dropdown-item" post-id="'.$eTask['id'].'"'.$postTask.' data-confirm="'.s("Confirmer la suppression de cette intervention ?").'"> '.\Asset::icon('arrow-right').'  '.s("Uniquement cette intervention").'</a>';
		$h .= '<a data-ajax="/series/task:doDeleteRepeat" class="dropdown-item" post-id="'.$eTask['id'].'"'.$postTask.' data-confirm="'.s("Confirmer la suppression de cette intervention et de toutes les suivantes ?").'"> '.\Asset::icon('arrow-right').'  '.s("Cette intervention et toutes les suivantes").'</a>';

		return $h;

	}

	private static function urlUpdate(Task $eTask): string {
		return '/series/task:update?structure='.$eTask['structure']['id'].'&id='.$eTask['id'];
	}

	private static function urlUpdateCultivation(Task $eTask): string {
		return '/series/task:updateCultivation?structure='.$eTask['structure']['id'].'&id='.$eTask['id'];
	}

	private static function getTodoAttributes(Task $eTask): array {
		return [
			'data-ajax' => '/series/task:doUpdateTodoCollection',
			// Le corps que `attrAjaxBody()` écrirait, en tableau parce que le disque prend ses attributs ainsi.
			'data-ajax-body' => json_encode([['structure', $eTask['structure']['id']], ['ids[]', $eTask['id']]]),
			'data-confirm' => s("Annuler la réalisation de l'intervention ?")
		];
	}

	public function getUsersReadOnly(Task $eTask, \Collection $cUser): string {

		$h = '<div class="tasks-item-users-list">';

			foreach($cUser as $eUser) {

				if($eUser['time'] !== NULL) {
					$h .= $this->getUser($eUser);
				}

			}

		$h .= '</div>';

		return $h;

	}

	protected function getUser(\user\User $eUser, string $size = '2rem'): string {

		$h = '<div>';
			$h .= \user\UserUi::getVignette($eUser, $size);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le temps d'une intervention, qui mène au tableau Temps de travail de sa page, ouverte sur sa semaine
	 * (`\planning\TaskDetailLib::getOpeningWeek()`), où il se lit et se saisit (décidé le 12/12).
	 */
	public static function getTime(Task $eTask, ?float $time = NULL): string {

		$time ??= $eTask['time'];

		$h = '<a href="'.\planning\TaskDetailUi::url($eTask).'#planning-task-detail-time" class="tasks-planning-item-time">';
			$h .= '<div class="tasks-planning-item-time-icon">';
				$h .= \Asset::icon('clock');
			$h .= '</div>';
				$h .= self::getTimeValue($time);
		$h .= '</a>';

		return $h;

	}

	public static function getTimeValue(?float $time): string {

		$h = '<div class="tasks-planning-item-time-value '.($time > 0 ? 'text-end' : 'text-center').'">';

		if($time > 0) {
			$h .= self::convertTime($time);
		} else {
			$h .= '&middot; &middot; &middot;';
		}

		$h .= '</div>';

		return $h;

	}

	public static function convertTime(float $time, ?bool $showMinutes = TRUE): string {

		\Asset::css('series', 'task.css');

		$hours = intval($time);

		$minutes = round(($time - $hours) * 60);

		if($minutes === 60.0) {
			$minutes = 0;
			$hours++;
		}

		if(
			$showMinutes === TRUE or
			($showMinutes === NULL and $minutes > 0)
		) {

			return '<span><span class="task-time-hours">'.$hours.'</span><small class="task-time-hour">h</small><span class="task-time-minutes">'.sprintf('%02d', $minutes).'</span></span>';

		} else {
			return '<span><span class="task-time-hours">'.$hours.'</span><small class="task-time-hour">h</small></span>';
		}

	}

	public static function convertTimeText(float $time): string {

		$hours = intval($time);
		$minutes = round(($time - $hours) * 60);

		return $hours.' h '.sprintf('%02d', $minutes);

	}

	// Le diagramme du plan de culture, posé à la verticale : toutes les semaines
	// de la série (plus trois de marge de part et d'autre) forment une colonne
	// continue, une bande par semaine — occupée ou non. Sur le rail : le ruban de
	// la série de sa première à sa dernière intervention, la campagne de récolte
	// attendue, et la pastille de chaque intervention. Le glissé d'une pastille
	// suit le rail et se dépose sur une bande.
	protected function getTimelineBody(\Collection $cTask, array $callbacks, bool $canWrite, \Collection $cCultivation = new \Collection(), bool $harvestMovable = TRUE): string {

		array_expects($callbacks, ['content']);

		$today = \Clock::week();
		$months = \util\DateUi::months();
		$monthOf = fn(string $week) => (int)date('n', strtotime($week.' + 3 DAY'));
		$monthLast = fn(string $week) => $monthOf($week) !== $monthOf(toWeek(strtotime($week.' + 1 WEEK')));

		// Les interventions par semaine ; celles sans semaine à part, en tête.
		$byWeek = [];
		$orphans = [];

		foreach($cTask as $eTask) {
			$eTask->expects(['display']);
			if($eTask['display'] === NULL) {
				$orphans[] = $eTask;
			} else {
				$byWeek[$eTask['display']][] = $eTask;
			}
		}

		ksort($byWeek);

		$weeks = array_keys($byWeek);

		// La campagne de récolte attendue, toutes cultures confondues.
		$harvest = [];

		foreach($cCultivation as $eCultivation) {
			foreach($eCultivation['harvestWeeksExpected'] ?? [] as $week) {
				$harvest[$week] = TRUE;
			}
		}

		if($weeks === [] and $harvest === []) {
			$first = NULL;
		} else {
			$bounds = array_merge($weeks, array_keys($harvest));
			$first = toWeek(strtotime(min($bounds).' - 3 WEEK'));
			$last = toWeek(strtotime(max($bounds).' + 3 WEEK'));
		}

		// Le ruban va de la première intervention à la dernière — ou à la fin de la
		// campagne attendue si elle est plus loin, comme sur le plan.
		$harvestWeeks = array_keys($harvest);
		sort($harvestWeeks);
		$spanFirst = $weeks ? $weeks[0] : ($harvestWeeks ? $harvestWeeks[0] : NULL);
		$spanLast = ($weeks or $harvestWeeks) ? max(array_merge($weeks, $harvestWeeks)) : NULL;
		$harvestMiddle = $harvestWeeks ? $harvestWeeks[intdiv(count($harvestWeeks), 2)] : NULL;
		$harvestAlone = ($harvestWeeks and array_intersect($harvestWeeks, $weeks) === []);

		// Chaque culture a sa campagne : une barre par culture sur le rail, côte à
		// côte, avec ses propres poignées ; la première dessine à gauche.
		$harvestByCultivation = [];
		$harvestPlant = [];

		foreach($cCultivation as $eCultivation) {
			$weeksExpected = $eCultivation['harvestWeeksExpected'] ?? [];
			if($weeksExpected !== []) {
				sort($weeksExpected);
				$harvestByCultivation[$eCultivation['id']] = $weeksExpected;
				$harvestPlant[$eCultivation['id']] = $eCultivation['plant'];
			}
		}

		$harvestCount = count($harvestByCultivation);

		// Les délais du plan : entre deux repères consécutifs, le nombre de semaines,
		// culture par culture — le semis d'une espèce mène à sa plantation puis à sa
		// récolte, pas à celles de l'espèce d'à côté. Dans une semaine, le repère
		// d'une culture est son semis ou sa plantation (le dernier s'il y en a
		// plusieurs), pas la protection posée à côté.
		// Seules ces quatre étapes jalonnent un cycle : le reste (sol, fertilisation,
		// protection, traitement, taille…) se pose entre elles sans les décaler.
		$isKey = fn(Task $eTask) => in_array($eTask['action']['fqn'], [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION, ACTION_RECOLTE]);

		$keyTaskOf = function(string $w, ?int $cultivationId) use($byWeek, $isKey): ?Task {
			$eTaskKey = NULL;
			foreach($byWeek[$w] ?? [] as $eTask) {
				if($isKey($eTask) and ($cultivationId === NULL or $eTask['cultivation']['id'] === $cultivationId)) {
					$eTaskKey = $eTask;
				}
			}
			return $eTaskKey;
		};

		// Une chaîne par culture : ses semaines de semis / plantation et les bouts
		// de sa campagne. Sans aucun semis ni plantation, une seule chaîne où
		// chaque semaine occupée compte, comme sur le plan.
		$chains = [];

		foreach($byWeek as $w => $cTaskWeek) {
			foreach($cTaskWeek as $eTask) {
				if($isKey($eTask) and $eTask['cultivation']->notEmpty()) {
					$chains[$eTask['cultivation']['id']]['weeks'][$w] = TRUE;
				}
			}
		}

		foreach($harvestByCultivation as $cultivationId => $weeksExpected) {
			$chains[$cultivationId]['harvest'] = [$weeksExpected[0], end($weeksExpected)];
		}

		$hasKey = array_filter($chains, fn($chain) => ($chain['weeks'] ?? []) !== []) !== [];

		// Sans aucune de ces étapes, il n'y a pas de cycle à mesurer : reste la
		// campagne attendue, dont on donne la longueur.
		if($hasKey === FALSE) {
			$chains = $harvestWeeks ? ['' => ['weeks' => [], 'harvest' => [$harvestWeeks[0], end($harvestWeeks)]]] : [];
		}

		// Plusieurs cultures sur la série : les chaînes se croiseraient dans la
		// colonne des semaines sans qu'on sache laquelle est à qui — on n'en
		// affiche aucune.
		if($cCultivation->count() > 1) {
			$chains = [];
		}

		// Chaque semaine porte ses segments : le trait entier sur une bande vide, un
		// départ ou une arrivée sur la bande d'un repère, accroché à la pastille ou
		// au bout de la campagne ; le nombre au milieu. La chaîne k dessine à
		// k traits du rail.
		$delays = [];
		$rank = 0;

		foreach($chains as $cultivationId => $chain) {

			$cultivationId = ($cultivationId === '' or $cultivationId === NULL) ? NULL : (int)$cultivationId;
			$harvestBounds = $chain['harvest'] ?? NULL;

			$steps = array_keys($chain['weeks'] ?? []);
			if($harvestBounds !== NULL) {
				$steps[] = $harvestBounds[0];
				$steps[] = $harvestBounds[1];
			}
			$steps = array_values(array_unique($steps));
			sort($steps);

			$anchorOf = function(string $w) use($cultivationId, $keyTaskOf, $byWeek, $harvestBounds, $hasKey): string {
				if($hasKey ? ($keyTaskOf($w, $cultivationId) !== NULL) : isset($byWeek[$w])) {
					return 'pill';
				}
				return ($harvestBounds !== NULL and $w === $harvestBounds[0]) ? 'top' : 'bottom';
			};

			foreach($steps as $i => $step) {

				if($i === 0) {
					continue;
				}

				$previous = $steps[$i - 1];
				$n = (int)round((strtotime($step) - strtotime($previous)) / 604800);

				if($n < 2) {
					continue;
				}

				$between = [];
				for($w = toWeek(strtotime($previous.' + 1 WEEK')); $w < $step; $w = toWeek(strtotime($w.' + 1 WEEK'))) {
					$between[] = $w;
				}

				$group = $rank.'-'.$i;

				$delays[$previous][] = ['type' => 'start-'.$anchorOf($previous), 'label' => NULL, 'group' => $group, 'chain' => $rank, 'cultivation' => $cultivationId];

				foreach($between as $position => $w) {
					$delays[$w][] = ['type' => 'full', 'label' => ($position === intdiv(count($between), 2)) ? $n : NULL, 'group' => $group, 'chain' => $rank, 'cultivation' => $cultivationId];
				}

				$delays[$step][] = ['type' => 'end-'.$anchorOf($step), 'label' => NULL, 'group' => $group, 'chain' => $rank, 'cultivation' => $cultivationId];

			}

			$rank++;

		}

		$h = '<div class="flow-timeline-body">';

			foreach($orphans as $eTask) {
				$h .= $this->getTimelineOrphan($eTask, $callbacks, $canWrite);
			}

			$lastMonth = NULL;
			$lastYear = NULL;

			$week = $first;

			while($week !== NULL and $week <= $last) {

				$year = week_year($week);
				$month = $monthOf($week);

				if($year !== $lastYear) {
					$h .= '<div class="flow-timeline flow-timeline-year">';
						$h .= '<div></div>';
						$h .= '<div class="flow-timeline-year-value">'.$year.'</div>';
						$h .= '<div></div>';
						$h .= '<div></div>';
					$h .= '</div>';
					$lastYear = $year;
					$lastMonth = NULL;
				}

				$occupied = isset($byWeek[$week]);
				$inSpan = ($spanFirst !== NULL and $week >= $spanFirst and $week <= $spanLast);
				$inHarvest = isset($harvest[$week]);

				$class = 'flow-timeline flow-timeline-band';
				$class .= $occupied ? ' flow-timeline-band-occupied' : ' flow-timeline-band-empty';
				$class .= $inSpan ? ' flow-timeline-band-span' : '';
				$class .= $inHarvest ? ' flow-timeline-band-harvest' : '';
				if($inHarvest and $week === $harvestWeeks[0]) {
					$class .= ' flow-timeline-band-harvest-first';
				}
				if($inHarvest and $week === end($harvestWeeks)) {
					$class .= ' flow-timeline-band-harvest-last';
				}
				$class .= ($week === $today) ? ' flow-timeline-band-today' : '';
				if($inSpan and $week === $spanFirst) {
					$class .= ' flow-timeline-band-span-first';
				}
				if($inSpan and $week === $spanLast) {
					$class .= ' flow-timeline-band-span-last';
				}

				$monthFirst = ($month !== $lastMonth);
				$isMonthLast = $monthLast($week);
				$class .= $monthFirst ? ' flow-timeline-band-month-first' : '';
				$class .= $isMonthLast ? ' flow-timeline-band-month-last' : '';

				$h .= '<div class="'.$class.'" data-week="'.$week.'">';

					// La gouttière des mois : le nom à la verticale au début du mois, un
					// trait qui court sur toute sa hauteur, un cran à chaque bout.
					$h .= '<div class="flow-timeline-month">';
						if($monthFirst) {
							$h .= '<span class="flow-timeline-month-name">'.mb_substr($months[$month], 0, 1).'<span class="flow-timeline-month-rest">'.mb_substr($months[$month], 1).'</span></span>';
							$lastMonth = $month;
						}
					$h .= '</div>';

					// L'axe : la semaine, et ses dates en chiffres sur la même ligne.
					$h .= '<a class="flow-timeline-axis" onclick="Task.checkPlanningWeekSeries(this)">';
						$h .= '<span class="flow-timeline-axis-week">'.s("s{value}", week_number($week)).'</span>';
						if($occupied) {
							$dates = week_dates($week);
							$h .= '<span class="flow-timeline-axis-days">'.date('d/m', strtotime($dates[0])).'<span class="flow-timeline-axis-days-separator">–</span><br/>'.date('d/m', strtotime($dates[6])).'</span>';
						}
						foreach($delays[$week] ?? [] as $delay) {
							if($delay['type'] === 'start-pill') {
								continue;
							}
							// L'arrivée s'accroche à la pastille du semis ou de la plantation
							// de la culture s'il y en a une, sinon à la première ; la hauteur
							// exacte est posée en JS (Task.layoutDelays), le CSS vise la première.
							$anchor = ($delay['type'] === 'end-pill') ? ' data-task="'.($keyTaskOf($week, $delay['cultivation']) ?? $byWeek[$week][0])['id'].'"' : '';
							$h .= '<span class="flow-timeline-delay flow-timeline-delay-'.$delay['type'].'" data-delay="'.$delay['group'].'" style="--chain: '.$delay['chain'].';"'.$anchor.'>';
								if($delay['label'] !== NULL) {
									$h .= '<span class="flow-timeline-delay-label">'.s("{value}\u{00A0}sem.", $delay['label']).'</span>';
								}
							$h .= '</span>';
						}
					$h .= '</a>';

					// Le rail, avec les pastilles de la semaine, et les bornes de la campagne
					// attendue quand une seule culture la porte : glisser l'une ou l'autre
					// avance, retarde, allonge ou raccourcit — comme sur le plan.
					$h .= '<div class="flow-timeline-rail">';
						$k = 0;
						foreach($harvestByCultivation as $cultivationId => $weeksExpected) {
							if(in_array($week, $weeksExpected)) {
								$h .= $this->getTimelineHarvest($week, $cultivationId, $weeksExpected, $k, $harvestCount, $harvestMovable, $harvestPlant[$cultivationId] ?? new \plant\Plant());
							}
							$k++;
						}
					$h .= '</div>';

					// Les fiches : une ligne par intervention, la pastille en tête, posée
					// sur le rail par sa marge ; la fiche est découpée autour d'elle.
					$h .= '<div class="flow-timeline-rows">';
						if($occupied) {
							// Le délai vers le repère suivant part de la dernière pastille de
							// la semaine : c'est la dernière ligne qui porte le segment.
							// Les départs de la semaine, chacun porté par la ligne du semis ou
							// de la plantation de sa culture (la dernière ligne, en repli).
							$starts = [];
							foreach($delays[$week] ?? [] as $delay) {
								if($delay['type'] === 'start-pill') {
									$eTaskStart = $keyTaskOf($week, $delay['cultivation']) ?? $byWeek[$week][array_key_last($byWeek[$week])];
									$starts[$eTaskStart['id']][] = $delay;
								}
							}
							foreach($byWeek[$week] as $eTask) {
								$h .= $this->getTimelineRow($eTask, $callbacks, $canWrite, $starts[$eTask['id']] ?? []);
							}
						} else if($week === $harvestMiddle and $harvestAlone) {
							$h .= '<div class="flow-timeline-harvest-note">'.s("Période de récolte attendue").'</div>';
						}
					$h .= '</div>';

				$h .= '</div>';

				$week = toWeek(strtotime($week.' + 1 WEEK'));

			}

		$h .= '</div>';

		return $h;

	}

	// Un segment de la campagne d'une culture, sur une bande : le premier et le
	// dernier portent les poignées, celui du milieu la lettre.
	protected function getTimelineHarvest(string $week, int $cultivationId, array $weeksExpected, int $k, int $count, bool $canWrite, \plant\Plant $ePlant = new \plant\Plant()): string {

		$first = $weeksExpected[0];
		$last = end($weeksExpected);
		$middle = $weeksExpected[intdiv(count($weeksExpected), 2)];

		$class = 'flow-timeline-harvest';
		$class .= ($week === $first) ? ' flow-timeline-harvest-first' : '';
		$class .= ($week === $last) ? ' flow-timeline-harvest-last' : '';

		$h = '<span class="'.$class.'" data-cultivation="'.$cultivationId.'" data-first="'.$first.'" data-last="'.$last.'" style="--k: '.$k.'; --n: '.$count.';">';
			if($week === $middle) {
				// En association, la barre porte la vignette de sa culture : le R ne
				// dirait pas laquelle des deux campagnes on lit. À trois campagnes et
				// plus, l'intérieur de la barre (--harvest-width, series.css, moins ses
				// deux bords) n'a plus la place du R : sans vignette, elle se reconnaît
				// à sa teinte et à ses poignées.
				if($count > 1 and $ePlant->notEmpty()) {
					$h .= '<span class="flow-timeline-harvest-plant">'.\plant\PlantUi::getVignette($ePlant, '0.9rem').'</span>';
				} else if($count < 3) {
					$h .= '<span class="flow-timeline-harvest-label">'.s("R").'</span>';
				}
			}
			if($canWrite and $week === $first) {
				$h .= '<span class="flow-timeline-harvest-bound flow-timeline-harvest-bound-first" data-cultivation="'.$cultivationId.'" data-first="'.$first.'" data-last="'.$last.'"></span>';
			}
			if($canWrite and $week === $last) {
				$h .= '<span class="flow-timeline-harvest-bound flow-timeline-harvest-bound-last" data-cultivation="'.$cultivationId.'" data-first="'.$first.'" data-last="'.$last.'"></span>';
			}
		$h .= '</span>';

		return $h;

	}

	protected function getTimelinePill(Task $eTask, bool $canWrite): string {

		$eAction = $eTask['action'];

		if($eTask->isDone()) {
			$style = 'background-color: '.$eAction['color'].'; border-color: '.$eAction['color'].';';
			$class = 'series-item-timeline-event-done';
		} else {
			$style = 'color: '.$eAction['color'].'; border-color: '.$eAction['color'].';';
			$class = 'series-item-timeline-event-expected';
		}

		$movable = ($canWrite and $eTask->acceptPostpone());

		return '<div class="flow-timeline-pill '.$class.($movable ? ' flow-timeline-pill-movable' : '').'" data-task="'.$eTask['id'].'" data-week="'.$eTask['display'].'" style="'.$style.'">'.\work\ActionUi::getShort($eAction).'</div>';

	}

	protected function getTimelineRow(Task $eTask, array $callbacks, bool $canWrite, array $starts = []): string {

		$update = $canWrite ? ($callbacks['update'])($eTask) : '';

		$h = '<div class="flow-timeline-row" data-task="'.$eTask['id'].'">';
			$h .= $this->getTimelinePill($eTask, $canWrite);
			$h .= '<div class="flow-timeline-card">'.($callbacks['content'])($eTask, $update).'</div>';
			foreach($starts as $delay) {
				$h .= '<span class="flow-timeline-delay flow-timeline-delay-start-row" data-delay="'.$delay['group'].'" style="--chain: '.$delay['chain'].';"></span>';
			}
		$h .= '</div>';

		return $h;

	}

	// Une intervention sans semaine : une bande à part, hors de l'axe.
	protected function getTimelineOrphan(Task $eTask, array $callbacks, bool $canWrite): string {

		$h = '<div class="flow-timeline flow-timeline-band flow-timeline-band-orphan">';
			$h .= '<div class="flow-timeline-month"></div>';
			$h .= '<div class="flow-timeline-axis"><span class="flow-timeline-axis-week">'.\Asset::icon('question-circle-fill').'</span></div>';
			$h .= '<div class="flow-timeline-rail"></div>';
			$h .= '<div class="flow-timeline-rows">'.$this->getTimelineRow($eTask, $callbacks, $canWrite).'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que l'intervention a posé, selon son action : la densité d'un semis ou d'une plantation, pour chaque
	 * culture, ou l'apport d'une fertilisation ou d'un traitement sur une série.
	 */
	public function getDetailWork(Task $eTask, \Collection $cPlace): string {

		$h = '';

		if(in_array($eTask['action']['fqn'], [ACTION_SEMIS_DIRECT, ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION])) {

			foreach($eTask['cCultivation'] as $eCultivation) {

				$eTaskSelected = (clone $eTask)->merge([
					'cultivation' => $eCultivation,
					'plant' => $eCultivation['plant']
				]);

				$h .= match($eTaskSelected['action']['fqn']) {

					ACTION_SEMIS_DIRECT => $this->displaySowing($eTaskSelected),
					ACTION_SEMIS_PEPINIERE => $this->displayYoungPlant($eTaskSelected),
					ACTION_PLANTATION => $this->displayPlanting($eTaskSelected),
					default => ''

				};

			}

		}

		// Un traitement hors série porte sa surface en m², la fertilisation part des emplacements de la série.
		$h .= match($eTask['action']['fqn']) {

			ACTION_FERTILISATION => $eTask['series']->notEmpty() ? $this->displayFertilizer($eTask, $cPlace) : '',
			ACTION_TRAITEMENT => $this->displayTreatment($eTask, $cPlace),
			default => ''

		};

		return $h;

	}

	/**
	 * Les informations de la fiche d'une intervention du planning (`\planning\TaskDetailUi`),
	 * indexées par la propriété qui les porte, chacune seulement si elle a une valeur : la série, les dates,
	 * l'affectation et la répétition, puis les intrants et le matériel, et la description en dernier : un texte de
	 * plusieurs lignes, qui éloignerait de la tête les valeurs courtes posées après lui. L'affectation n'y vient que si le
	 * tableau de l'équipe ne la porte pas (`$assign`).
	 */
	public function getDetailPanelItems(Task $eTask, \Collection $cUser, bool $assign): array {

		$eTask->expects(['cTool', 'cProduct']);

		$items = [];

		if($eTask['series']->notEmpty()) {
			$items['series'] = ['label' => s("Série"), 'value' => SeriesUi::link($eTask['series'])];
		}

		$items += $this->getDetailScheduleItems($eTask);

		if($assign) {
			$items += $this->getDetailAssignedItems($eTask, $cUser);
		}

		$items += $this->getDetailRepeatItems($eTask);

		if($eTask['cProduct']->notEmpty()) {
			$items['cProduct'] = [
				'label' => ($eTask['action']['fqn'] === ACTION_TRAITEMENT ? s("Produit") : s("Intrants")),
				'value' => new \work\ToolUi()->getList($eTask['cProduct'])
			];
		}

		if($eTask['cTool']->notEmpty()) {
			$items['cTool'] = ['label' => s("Matériel"), 'value' => new \work\ToolUi()->getList($eTask['cTool'])];
		}

		if($eTask['description'] !== NULL) {
			$items['description'] = ['label' => s("Description"), 'value' => $this->getDescription($eTask), 'class' => 'util-record-item-wide'];
		}

		return $items;

	}

	protected function getDetailAssignedItems(Task $eTask, \Collection $cUser): array {

		if(
			$cUser->count() <= 1 or
			$eTask['plannedUsers'] === []
		) {
			return [];
		}

		$value = '';

		foreach($eTask['plannedUsers'] as $user) {

			if($cUser->offsetExists($user)) {

				$eUser = $cUser[$user];
				$value .= ' '.\user\UserUi::getVignette($eUser, '1rem');

			}

		}

		return ['plannedUsers' => ['label' => s("Affectée"), 'value' => $value]];

	}

	protected function getDetailRepeatItems(Task $eTask): array {

		if($eTask['repeat']->empty()) {
			return [];
		}

		return ['repeat' => ['label' => s("Répétée"), 'value' => RepeatUi::getSequence($eTask['repeat'])]];

	}

	/**
	 * Quand l'intervention est planifiée (`plannedWeek`) et quand elle est réalisée (`doneWeek`) : le jour quand il
	 * est connu, la semaine sinon. Une intervention sans semaine n'a rien.
	 */
	protected function getDetailScheduleItems(Task $eTask): array {

		$items = [];

		if($eTask['plannedDate'] !== NULL) {
			$items['plannedWeek'] = ['label' => s("Planifiée"), 'value' => \util\DateUi::numeric($eTask['plannedDate'])];
		} else if($eTask['plannedWeek'] !== NULL) {
			$items['plannedWeek'] = ['label' => s("Planifiée"), 'value' => $this->getDetailWeek($eTask['plannedWeek'])];
		}

		if($eTask['doneDate'] !== NULL) {
			$items['doneWeek'] = ['label' => s("Réalisée"), 'value' => \util\DateUi::numeric($eTask['doneDate'])];
		} else if($eTask['doneWeek'] !== NULL) {
			$items['doneWeek'] = ['label' => s("Réalisée"), 'value' => $this->getDetailWeek($eTask['doneWeek'])];
		}

		return $items;

	}

	protected function getDetailWeek(string $week): string {
		return s("Semaine {value}", week_number($week)).'<span class="task-item-presentation-week-days">'.\util\DateUi::weekToDays($week).'</span>';
	}

	/**
	 * Le menu qui affecte une intervention à faire, pour une semaine où l'équipe est connue.
	 */
	public function getAssign(Task $eTask, \Collection $cUser): string {

		if(
			$eTask->isTodo() === FALSE or
			$eTask['plannedWeek'] === NULL
		) {
			return '';
		}

		$h = '';

		$h .= '<a data-dropdown="bottom-end" class="btn btn-outline-primary dropdown-toggle">'.($eTask['plannedUsers'] ? \Asset::icon('people-fill') : \Asset::icon('person-fill-add')).'</a>';
		$h .= '<div class="dropdown-list">';

			$h .= '<div class="dropdown-title">'.s("Affecter à...").'</div>';

			foreach($cUser as $eUser) {

				if(
					$eUser['isMember'] === FALSE or
					\hr\Presence::isWeekPresent($eUser['cPresence'], $eTask['plannedWeek'])->empty()
				) {
					continue;
				}

				$has = in_array($eUser['id'], $eTask['plannedUsers']);

				$h .= '<a data-ajax="/series/task:doUpdateUserCollection" post-structure="'.$eTask['structure']['id'].'" post-ids="'.$eTask['id'].'" post-user="'.$eUser['id'].'" post-action="'.($has ? 'delete' : 'add').'" post-reload="layer" class="dropdown-item">';
					$h .= $has ? \Asset::icon('x-lg') : \Asset::icon('plus-lg');
					$h .= ' '.\user\UserUi::getPerson($eUser, '1.5rem');
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getDetailComments(Task $eTask, \Collection $cComment): string {

		$h = \main\DesignUi::getTitle('h3', s("Commentaires"), '<div>'.$this->getCommentCreate($eTask).'</div>');

		if($cComment->notEmpty()) {

			$h .= '<div>';
				$h .= new CommentUi()->getList($cComment, TRUE, TRUE);
			$h .= '</div>';
			$h .= '<br/>';

		}

		return $h;

	}

	public function getCommentCreate(Task $eTask): string {

		if(new \series\Comment(['structure' => $eTask['structure']])->canCreate()) {
			return '<a href="/series/comment:createCollection?structure='.$eTask['structure']['id'].'&ids[]='.$eTask['id'].'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Nouveau commentaire").'</a>';
		} else {
			return '';
		}

	}

	/**
	 * @param bool $withEmpty Sans quoi l'assolement et les photos vides ne se montrent pas : leurs gestes sont
	 * des disques à côté de la fiche (`getDetailDiscs()`).
	 */
	public function getDetailPlaceAndPhotos(Task $eTask, \Collection $cPlace, \Collection $cPhoto, bool $withEmpty = TRUE): string {

		$h = '';

		if($eTask['series']->notEmpty()) {

			if($cPlace->empty() === FALSE) {

				$h .= '<h3>'.s("Assolement").'</h3>';

				$h .= '<div class="util-overflow-md">';
					$h .= new SeriesUi()->getPlace('series', $eTask['series'], $cPlace);
				$h .= '</div>';

				$h .= '<br/>';

			}

		} else if(
			$eTask->acceptSoil() and
			($withEmpty or $cPlace->notEmpty())
		) {

			$place = '';

			if($eTask->canWrite()) {
				$place .= '<a href="/series/place:update?structure='.$eTask['structure']['id'].'&task='.$eTask['id'].'&close=reloadIgnoreCascade" class="btn '.($cPlace->empty() ? 'btn-outline-primary' : 'btn-color-primary').'">';
					if($cPlace->empty()) {
						$place .= \Asset::icon('plus-circle').' '.s("Assoler");
					} else {
						$place .= \Asset::icon('gear-fill');
					}
				$place .= '</a>';
			}

			$h .= \main\DesignUi::getTitle('h3', s("Assolement"), $place);

			if($cPlace->empty() === FALSE) {

				$h .= '<div class="util-overflow-md">';
					$h .= new SeriesUi()->getPlace('task', $eTask, $cPlace);
				$h .= '</div>';
				$h .= '<br/>';

			}

		}


		if(
			$cPhoto->notEmpty() or
			($withEmpty and $eTask->canWrite())
		) {

			$add = '';

			if($eTask->canWrite()) {

				$add .= '<div data-media="gallery" post-structure="'.$eTask['structure']['id'].'" post-task="'.$eTask['id'].'">';
					$add .= new \media\GalleryUi()->getDropdownLinks(
						\Asset::icon('plus-circle').' <span>'.s("Nouvelle photo").'</span>',
						'btn-outline-primary',
						uploadInputAttributes: ['multiple' => 'multiple']
					);
				$add .= '</div>';

			}

			$h .= \main\DesignUi::getTitle(NULL, '<h3 id="scroll-photos">'.s("Photos").'</h3>', $add);

		}

		if($cPhoto->notEmpty()) {
			$h .= new \gallery\PhotoUi()->getList($cPhoto, NULL, 4);
		}


		return $h;

	}

	/**
	 * Les gestes de la fiche d'une intervention dans le planning, en disques à côté d'elle : la modification, le retour
	 * à faire, la série, l'assolement et les photos tant qu'ils n'ont rien, l'écran ne montrant pas leurs sections vides
	 * (`getDetailPlaceAndPhotos()`), puis « Plus d'actions » (`getMoreActions()`). La récolte se saisit dans la fiche
	 * (`\planning\TaskDetailUi::getHarvest()`). La photo s'envoie depuis son disque comme depuis son bouton : le bloc
	 * porte l'intervention que la galerie poste (`data-media` et ses `post-*`).
	 */
	public function getDetailDiscs(Task $eTask, \Collection $cPlace, \Collection $cPhoto, string $items, string $origin): string {

		if($eTask->canWrite() === FALSE) {
			return '';
		}

		$h = \main\DesignUi::getDiscLink(s("Modifier l'intervention"), 'pencil', ['href' => self::urlUpdate($eTask)]);

		if($eTask->isDone()) {
			$h .= \main\DesignUi::getDiscLink(s("Marquer &laquo; À faire &raquo;"), 'arrow-counterclockwise', self::getTodoAttributes($eTask));
		}

		if($eTask['cultivation']->notEmpty()) {
			$h .= \main\DesignUi::getDiscLink(s("Changer de série"), 'arrow-left-right', ['href' => self::urlUpdateCultivation($eTask)]);
		}

		if(
			$eTask['series']->empty() and
			$eTask->acceptSoil() and
			$cPlace->empty()
		) {
			$h .= \main\DesignUi::getDiscLink(s("Assoler"), 'geo-alt', ['href' => '/series/place:update?structure='.$eTask['structure']['id'].'&task='.$eTask['id'].'&close=reloadIgnoreCascade']);
		}

		if($cPhoto->empty()) {

			$uiGallery = new \media\GalleryUi();

			$h .= $uiGallery->getUploadLink(\main\DesignUi::getDiscLabel(s("Nouvelle photo"), 'image'), ['class' => 'util-disc-link hide-touch'], ['multiple' => 'multiple']);
			$h .= $uiGallery->getUploadLink(\main\DesignUi::getDiscLabel(s("Choisir une photo sur le disque"), 'image'), ['class' => 'util-disc-link hide-notouch'], ['multiple' => 'multiple']);
			$h .= $uiGallery->getCaptureLink(\main\DesignUi::getDiscLabel(s("Prendre une photo"), 'camera'), ['class' => 'util-disc-link']);

		}

		$h .= $this->getMoreActions($eTask, $items, $origin);

		return '<div class="util-record-actions util-discs" data-media="gallery" post-structure="'.$eTask['structure']['id'].'" post-task="'.$eTask['id'].'">'.$h.'</div>';

	}

	/**
	 * « Plus d'actions » : les entrées de l'écran (`$items`), puis après un trait la suppression.
	 */
	protected function getMoreActions(Task $eTask, string $items, string $origin): string {
		return \main\DesignUi::getDiscMore($items, $this->getDeleteItems($eTask, $origin));
	}

	public function getTitle(Task $eTask): string {

		if($eTask['plant']->notEmpty()) {
			$title = s("{action} de {plant}", ['action' => encode($eTask['action']['name']), 'plant' => encode($eTask['plant']['name'])]);
		} else {
			$title = encode($eTask['action']['name']);
		}

		$title .= $this->getTaskComplement($eTask);

		return $title;

	}

	protected function displayAction(Task $eTask, string $content): string {

		$ePlant = $eTask['plant'];

		$h = '<h3>'.\plant\PlantUi::getVignette($ePlant, '2rem').'  '.encode($ePlant['name']).'</h3>';

		if($eTask['cultivation']->notEmpty()) {

			$info = [
				'plant' => \plant\PlantUi::getVignette($ePlant, '1.5rem').' <a href="/plant/plant:update?structure='.\structure\Structure::getConnected()['id'].'&id='.$ePlant['id'].'">'.encode($ePlant['name']).'</a>'
			];

			switch($eTask['cultivation']['sliceError']) {

				case 'density' :
					$h .= \main\DesignUi::getCallout('todo', s("Il manque la densité d'implantation de la production pour afficher ces informations."));
					break;

				case 'area' :
					$h .= \main\DesignUi::getCallout('todo', s("Il manque la surface de cette série pour afficher ces informations."));
					break;

				case 'seedling' :
					$h .= \main\DesignUi::getCallout('todo', s("Il manque le choix d'implantation de la production pour afficher ces informations."));
					break;

				default :

					switch($eTask['cultivation']['seedling']) {

						case Cultivation::SOWING :
							if($ePlant['seedsSafetyMargin'] !== NULL) {
								$h .= '<div class="util-block-info">';
									$h .= s("Les quantités indiquées incluent la marge de sécurité de {value} % sur vos semis directs de {plant}.", ['value' => $ePlant['seedsSafetyMargin']] + $info);
								$h .= '</div>';
							}
							break;

						case Cultivation::YOUNG_PLANT :
							if($ePlant['plantsSafetyMargin'] !== NULL) {
								$h .= '<div class="util-block-info">';
									$h .= s("Les quantités indiquées incluent la marge de sécurité de {value} % sur vos plants autoproduits de {plant}.", ['value' => $ePlant['plantsSafetyMargin']] + $info);
								$h .= '</div>';
							}
							break;

					}

			}

		}

		$h .= '<div class="task-item-action">';
			$h .= $content;
		$h .= '</div>';

		return $h;

	}

	protected function displayInvalidAction(Task $eTask, string $content): string {

		$h = '<h3>'.encode($eTask['action']['name']).'</h3>';
		$h .= '<div class="task-item-action">';
			$h .= \main\DesignUi::getCallout('warning', $content);
		$h .= '</div>';

		return $h;

	}

	protected function displaySowing(Task $eTask): string {

		if($eTask['cultivation']['seedling'] === Cultivation::YOUNG_PLANT or $eTask['cultivation']['seedling'] === Cultivation::YOUNG_PLANT_BOUGHT) {
			return $this->displayInvalidAction($eTask, s("Ce semis direct est incohérent avec l'implantation que vous avez choisie pour cette production."));
		}

		$h = '<dl class="util-presentation util-presentation-2">';
			$h .= $this->displaySowingPresentation($eTask);
			$h .= $this->displayPlans($eTask);
		$h .= '</dl>';

		return $this->displayAction($eTask, $h);

	}

	protected function displaySowingPresentation(Task $eTask): string {

		$eTask->expects([
			'cultivation' => ['series']
		]);

		$eCultivation = $eTask['cultivation'];
		$eSeries = $eCultivation['series'];

		$uiCrop = new \sequence\CropUi();

		$h = $uiCrop->getPresentationDistance($eSeries, $eCultivation);
		$h .= $this->getPresentationSize($eSeries);
		$h .= $this->getPresentationSeeds($eTask);
		$h .= $this->getPresentationSeedling($eTask);

		return $h;

	}

	protected function displayYoungPlant(Task $eTask): string {

		if($eTask['cultivation']['seedling'] === Cultivation::SOWING or $eTask['cultivation']['seedling'] === Cultivation::YOUNG_PLANT_BOUGHT) {
			return $this->displayInvalidAction($eTask, s("Ce semis en pépinière est incohérent avec l'implantation que vous avez choisie pour cette production."));
		}

		$h = '<dl class="util-presentation util-presentation-2">';
			$h .= $this->displayYoungPlantPresentation($eTask);
			$h .= $this->displayYoungPlantTools($eTask);
		$h .= '</dl>';

		if(
			$eTask['cultivation']['cSlice']->contains(fn($eSlice) => $eSlice['youngPlants'] !== NULL) and
			$eTask['series']->isTargeted()
		) {
			$h .= '<br/>';
			$h .= new CultivationUi()->getTargetedNote();
		}

		return $this->displayAction($eTask, $h);

	}

	protected function displayYoungPlantPresentation(Task $eTask): string {

		$eTask->expects([
			'cultivation' => ['series']
		]);

		$h = $this->getPresentationYoungPlants($eTask);
		$h .= $this->getPresentationSeeds($eTask);
		$h .= $this->getPresentationSeedling($eTask);

		return $h;

	}

	protected function displayYoungPlantTools(Task $eTask): string {

		$cSlice = $eTask['cultivation']['cSlice'];

		$youngPlants = $cSlice->sum('youngPlants');

		if($youngPlants === 0) {
			return '';
		}

		$h = '';

		foreach($eTask['cTool?']() as $eTool) {

			if(
				$eTool['routineName'] === 'tray' and
				$eTool['routineValue']['value']
			) {

				$h .= '<dt>'.s("Matériel").'</dt>';
				$h .= '<dd>';
					$h .= '<b>';
						$h .= encode($eTool['name']);
					$h .= '</b>';

					$h .= '<div class="task-presentation-seedling-tools">';

						$sum = 0;

						foreach($cSlice as $eSlice) {

							$eVariety = $eSlice['variety'];
							$trays = $eSlice['youngPlants'] ? $eSlice['youngPlants'] / $eTool['routineValue']['value'] : NULL;

							$h .= '<div>';
								$h .= $eVariety->empty() ? '<i>'.s("Variété non renseignée").'</i>' : encode($eVariety['name']);
							$h .= '</div>';
							$h .= '<div class="text-end '.($eTask['series']->isTargeted() ? 'color-todo' : '').'">';
								if($trays !== NULL) {
									$sum += $trays;
									$h .= (round($trays, 1) !== $trays ? '~ ' : '').round($trays, 1).' '.($eTask['series']->isTargeted() ? '*' : '');
								} else {
									$h .= '?';
								}
							$h .= '</div>';
						}

						if($cSlice->count() >= 2 and $sum > 0) {
							$h .= '<div><b>'.s("Total").'</b></div>';
							$h .= '<div class="text-end '.($eTask['series']->isTargeted() ? 'color-todo' : '').'">';
								$h .= (round($sum, 1) !== $sum ? '~ ' : '').round($sum, 1).' '.($eTask['series']->isTargeted() ? '*' : '');
							$h .= '</div>';
						}

					$h .= '</div>';
				$h .= '</dd>';

			}
		}

		return $h;

	}

	protected function displayPlans(Task $eTask): string {

		$plans = new \sequence\DensityPlanUi()->getFigures($eTask['cultivation']['densityPlans']);

		if($plans === '') {
			return '';
		}

		return '<dt class="task-item-plans">'.s("Plan").'</dt><dd class="util-presentation-fill task-item-plans">'.$plans.'</dd>';

	}

	protected function displayPlanting(Task $eTask): string {

		if($eTask['cultivation']['seedling'] === Cultivation::SOWING) {
			return $this->displayInvalidAction($eTask, s("Cette plantation est incohérente avec l'implantation en semis direct que vous avez choisie pour cette production."));
		}

		$h = '<dl class="util-presentation util-presentation-2">';
			$h .= $this->displayPlantingPresentation($eTask);
			$h .= $this->displayPlans($eTask);
		$h .= '</dl>';

		return $this->displayAction($eTask, $h);


	}

	public function displayTreatment(Task $eTask, \Collection $cPlace): string {

		$eTask->expects(['eToolPhyto', 'cToolSprayer']);

		if($eTask['eToolPhyto']->empty()) {
			return '';
		}

		$eSeries = $eTask['series'];
		$eToolPhyto = $eTask['eToolPhyto'];
		$treatment = $eTask['treatmentShown'];
		$unit = $treatment['unit'];
		$spray = $treatment['spray'];

		$h = '<div id="task-treatment">';

			$h .= '<h3>'.s("Traitement avec {value}", encode($eToolPhyto['name'])).'</h3>';

			if($eTask->canWrite()) {

				$form = new \util\FormUi();

				$h .= $form->openAjax('/series/task:doUpdateTreatment', ['class' => 'task-treatment-settings', 'data-action' => 'task-treatment']);

					$h .= $form->hidden('structure', $eTask['structure']);
					$h .= $form->hidden('id', $eTask);

					$h .= $form->inputGroup(
						$form->addon(s("Dose")).
						$form->number('treatment[dose]', $treatment['dose'], ['step' => 0.001, 'min' => 0]).
						$form->select('treatment[unit]', array_combine(\work\RoutineLib::PHYTO_UNITS, \work\RoutineLib::PHYTO_UNITS), $unit, ['required' => TRUE])
					);

					if($spray) {

						$h .= $form->inputGroup(
							$form->addon(s("Bouillie")).
							$form->number('treatment[water]', $treatment['water'], ['min' => 1]).
							$form->unit(s("L/ha"))
						);

						if($eTask['cToolSprayer']->notEmpty()) {

							$sprayers = [0 => s("Sans pulvérisateur")];

							foreach($eTask['cToolSprayer'] as $eToolSprayer) {
								$sprayers[$eToolSprayer['id']] = s("{name}, {value} L", ['name' => $eToolSprayer['name'], 'value' => \util\TextUi::number($eToolSprayer['routineValue']['capacity'], NULL)]);
							}

							$h .= $form->select('sprayer', $sprayers, $treatment['eToolSprayer']->empty() ? 0 : $treatment['eToolSprayer']['id'], ['required' => TRUE, 'data-action' => 'task-treatment-sprayer']);

						}

					}

					if($eSeries->empty()) {
						$h .= $this->getTreatmentAreaGroup($form, $eTask, $this->getTreatmentAreaQuantity($eTask));
					} else {
						$h .= $this->getTreatmentPartGroup($form, $eTask, FALSE, NULL);
					}

					$h .= $this->getTreatmentComplementsLine($form, $eTask);

					$h .= $form->submit(s("Enregistrer"), ['class' => 'btn btn-primary hide', 'data-treatment' => 'save']);

				$h .= $form->close();

			} else {

				$h .= '<p>';
					$h .= ($treatment['dose'] === NULL) ? s("Dose non renseignée") : s("Dose de {value}", \util\TextUi::number($treatment['dose'], NULL).' '.$unit);
					if($treatment['water'] !== NULL) {
						$h .= ', '.s("bouillie de {value} L/ha", $treatment['water']);
					}
					if($eSeries->empty()) {
						if($eTask->getTreatmentArea() !== NULL) {
							$h .= ', '.s("sur {value} m²", \util\TextUi::number($eTask->getTreatmentArea(), NULL));
							$quantity = $this->getTreatmentAreaQuantity($eTask);
							if($quantity !== '') {
								$h .= ', '.$quantity;
							}
						}
					} else if($eTask->getTreatmentPart() < 100) {
						$h .= ', '.s("sur {value} % de la série", \util\TextUi::number($eTask->getTreatmentPart(), NULL));
					}
				$h .= '</p>';

			}

			// Hors série, aucun emplacement : la surface saisie suffit.
			if($eSeries->notEmpty()) {

				$h .= '<div class="util-overflow-xs">';
					$h .= '<div class="task-fertilizer-grid'.($spray ? ' task-treatment-grid-spray' : '').'">';

						$h .= '<div class="util-table-header">'.s("Parcelle").'</div>';
						$h .= '<div class="util-table-header">'.s("Jardin").'</div>';
						$h .= '<div class="util-table-header">';
							if($eSeries['use'] === Series::BED) {
								$h .= s("Planche");
							}
						$h .= '</div>';
						$h .= '<div class="util-table-header text-end">'.s("Surface").'</div>';
						$h .= '<div class="util-table-header text-end">'.s("Produit").'</div>';
						if($spray) {
							$h .= '<div class="util-table-header text-end">'.s("Bouillie").'</div>';
						}

						foreach($cPlace as $ePlace) {

							$h .= '<div class="task-fertilizer-grid-zone">'.encode($ePlace['zone']['name']).'</div>';
							$h .= '<div class="task-fertilizer-grid-plot">'.encode($ePlace['plot']['name']).'</div>';
							$h .= '<div class="task-fertilizer-grid-bed">';
								if($eSeries['use'] === Series::BED) {
									$h .= ($ePlace['bed']['name'] !== NULL) ? encode($ePlace['bed']['name']) : s("Temporaire");
								}
							$h .= '</div>';
							$h .= '<div class="task-fertilizer-grid-size util-unit">'.s("{value} m²", round($ePlace['treatmentArea'])).'</div>';
							$h .= '<div class="task-fertilizer-grid-size">'.self::getTreatmentQuantity($ePlace['treatmentQuantity'], $unit).'</div>';
							if($spray) {
								$h .= '<div class="task-fertilizer-grid-size">'.$this->getTreatmentWater($ePlace['treatmentWater']).'</div>';
							}

						}

						if($cPlace->count() > 1) {

							$h .= '<div style="grid-column: span 3"></div>';
							$h .= '<div class="task-fertilizer-grid-size util-unit task-fertilizer-grid-total">'.s("{value} m²", round($treatment['area'])).'</div>';
							$h .= '<div class="task-fertilizer-grid-size task-fertilizer-grid-total">'.self::getTreatmentQuantity($treatment['quantity'], $unit).'</div>';
							if($spray) {
								$h .= '<div class="task-fertilizer-grid-size task-fertilizer-grid-total">'.$this->getTreatmentWater($treatment['waterTotal']).'</div>';
							}

						}

					$h .= '</div>';
				$h .= '</div>';

			}

			if($treatment['tanks'] !== []) {

				$h .= '<h4 class="mt-1">'.s("À préparer").'</h4>';

				$h .= '<div class="util-table task-treatment-tanks">';
					$h .= '<div class="util-table-head">';
						$h .= '<div>'.s("Cuve").'</div>';
						$h .= '<div class="text-end">'.s("Eau").'</div>';
						$h .= '<div class="text-end">'.encode($eToolPhyto['name']).'</div>';
					$h .= '</div>';
					foreach($treatment['tanks'] as $position => $tank) {
						$h .= '<div class="util-table-row">';
							$h .= '<div>'.($position + 1).'</div>';
							$h .= '<div class="text-end">'.$this->getTreatmentWater($tank['water']).'</div>';
							$h .= '<div class="text-end">'.self::getTreatmentQuantity($tank['quantity'], $unit).'</div>';
						$h .= '</div>';
					}
				$h .= '</div>';

			}

			$h .= '<br/>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La dose est par hectare, en kg ou en L : une quantité sous l'unité se lit en g ou en mL.
	 */
	public static function getTreatmentQuantity(?float $quantity, string $unit): string {

		if($quantity === NULL) {
			return '';
		}

		$base = match($unit) {
			'kg/ha' => ['kg', 'g'],
			'L/ha' => ['L', 'mL'],
		};

		if($quantity < 1) {
			return \util\TextUi::number((int)round($quantity * 1000)).' '.$base[1];
		} else {
			return \util\TextUi::number(round($quantity, 2), NULL).' '.$base[0];
		}

	}

	protected function getTreatmentWater(?float $water): string {

		if($water === NULL) {
			return '';
		}

		return s("{value} L", \util\TextUi::number(round($water, 1), NULL));

	}

	protected function displayFertilizer(Task $eTask, \Collection $cPlace): string {

		if(
			$eTask['fertilizer'] === NULL or
			array_filter($eTask['fertilizer']) === []
		) {
			return '';
		}

		$eSeries = $eTask['series'];
		$cTool = $eTask['cProduct?']()->find(fn($eTool) => $eTool['routineName'] === 'fertilizer');

		if($cTool->empty()) {
			return '';
		}

		$form = new \util\FormUi();

		// Liste des N, P, K de la tâche
		$elementsValues = [];

		foreach(\work\RoutineUi::getListFertilizer() as $key => $label) {
			if($eTask['fertilizer'][$key] !== NULL) {
				$elementsValues[$key] = $eTask['fertilizer'][$key].' '.$label;
			}
		}

		$elementSelected = GET('element', array_keys($elementsValues), default: array_key_first($elementsValues));

		if(count($elementsValues) > 1) {

			$fieldElement = $form->select(NULL, $elementsValues, $elementSelected, attributes: [
				'data-action' => 'task-fertilizer-element',
				'class' => 'task-fertilizer-field',
				'onchange' => '',
				'required' => TRUE
			]);

		} else {
			$fieldElement = first($elementsValues);
			$fieldElement .= $form->hidden(NULL, $elementSelected, ['data-action' => 'task-fertilizer-element']);
		}

		// Liste des fertilisants
		$toolsValues = [];

		foreach($cTool as $eTool) {

			$name = encode($eTool['name']);

			[$major, $minor] = new \work\RoutineUi()->getSeparateFertilizer($eTool['routineValue'], ' ');

			if($minor or $major) {

				$name .= '  →  ';
				$name .= implode(' / ', $major);
				if($major and $minor) {
					$name .= ' + ';
				}
				$name .= implode(' / ', $minor);

			}

			$toolsValues[$eTool['id']] = $name;

		}

		$default = array_key_first($toolsValues);

		$toolSelected = (int)GET('tool', array_keys($toolsValues), default: $default);
		$eToolSelected = $cTool->find(fn($eTool) => $eTool['id'] === $toolSelected, limit: 1);

		if(count($toolsValues) > 1) {

			$fieldTool = $form->select(NULL, $toolsValues, $toolSelected, attributes: [
				'data-action' => 'task-fertilizer-tool',
				'class' => 'task-fertilizer-field',
				'placeholder' => 'Choisissez un intrant'
			]);

		} else {
			$fieldTool = $form->select(NULL, $toolsValues, $toolSelected, attributes: [
				'data-action' => 'task-fertilizer-tool',
				'class' => 'task-fertilizer-field',
				'disabled'
			]);
		}

		$elementExpected = $eTask['fertilizer'][$elementSelected];
		$elementPart = $eToolSelected['routineValue'][$elementSelected];

		$h = '<h3>';
			$h .= s("Fertilisation pour {value}", $fieldElement);
		$h .= '</h3>';

		$h .= '<div class="mb-1">';
			$h .= $form->inputGroup(
				$form->addon(s("Intrant")).
				$fieldTool
			);
		$h .= '</div>';

		$h .= '<div class="util-overflow-xs">';
			$h .= '<div class="task-fertilizer-grid">';

				$h .= '<div class="util-table-header">'.s("Parcelle").'</div>';
				$h .= '<div class="util-table-header">'.s("Jardin").'</div>';
				$h .= '<div class="util-table-header">';
					if($eSeries['use'] === Series::BED) {
						$h .= s("Planche");
					}
				$h .= '</div>';
				$h .= '<div class="util-table-header text-end">'.s("Surface").'</div>';
				$h .= '<div class="util-table-header">'.s("Intrant").'</div>';

				foreach($cPlace as $ePlace) {

					$h .= '<div class="task-fertilizer-grid-zone">'.encode($ePlace['zone']['name']).'</div>';
					$h .= '<div class="task-fertilizer-grid-plot">'.encode($ePlace['plot']['name']).'</div>';
					$h .= '<div class="task-fertilizer-grid-bed">';
						if($eSeries['use'] === Series::BED) {

							if($ePlace['bed']['name'] !== NULL) {
								$h .= encode($ePlace['bed']['name']);
							} else {
								$h .= s("Temporaire");
							}

						}
					$h .= '</div>';
					$h .= '<div class="task-fertilizer-grid-size util-unit">';
						$h .= s("{value} m²", round($ePlace['area']));
					$h .= '</div>';
					$h .= '<div class="task-fertilizer-grid-weight">';

						if($elementPart === NULL) {
							$h .= s("Pas de {value} dans l'intrant", \work\RoutineUi::getListFertilizer()[$elementSelected]);
						} else {
							$h .= s("{value} kg", round($ePlace['area'] * $elementExpected / 10000 / ($elementPart / 100), 1));
						}

					$h .= '</div>';

				}

				if($cPlace->count() > 1) {
					$h .= '<div style="grid-column: span 3"></div>';

					$h .= '<div class="task-fertilizer-grid-size util-unit task-fertilizer-grid-total">';
						$h .= s("{value} m²", round($eSeries['area']));
					$h .= '</div>';
					$h .= '<div class="task-fertilizer-grid-weight task-fertilizer-grid-total">';

						if($elementPart === NULL) {
							$h .= s("Pas de {value} dans l'intrant", \work\RoutineUi::getListFertilizer()[$elementSelected]);
						} else {
							$h .= s("{value} kg", round($eSeries['area'] * $elementExpected / 10000 / ($elementPart / 100), 1));
						}

					$h .= '</div>';

				}

			$h .= '</div>';
		$h .= '</div>';

		$h .= '<br/>';

		return $h;


	}

	protected function displayPlantingPresentation(Task $eTask): string {

		$eTask->expects([
			'cultivation' => ['series']
		]);

		$eCultivation = $eTask['cultivation'];
		$eSeries = $eCultivation['series'];

		$uiCrop = new \sequence\CropUi();

		$h = $uiCrop->getPresentationDistance($eSeries, $eCultivation);
		$h .= $this->getPresentationSize($eSeries);
		$h .= $this->getPresentationYoungPlants($eTask);

		return $h;

	}



	protected function getPresentationSize(Series $eSeries): string {

		if($eSeries['length'] !== NULL) {
			$size = s("{value}\u{00A0}mL", $eSeries['length']);
		} else if($eSeries['area'] > 0) {
			$size = s("{value} m²", $eSeries['area']);
		} else {
			$size = NULL;
		}


		$h = '<dt>'.s("Surface").'</dt>';
		$h .= '<dd>'.$size.'</dd>';

		return $h;

	}

	protected function getPresentationYoungPlants(Task $eTask): string {

		$h = '<dt>'.s("Plants").'</dt>';
		$h .= '<dd>'.$this->getPresentationSeedlingList($eTask, 'youngPlants').'</dd>';

		return $h;

	}

	protected function getPresentationSeeds(Task $eTask): string {

		$h = '<dt>'.s("Semences").'</dt>';
		$h .= '<dd>'.$this->getPresentationSeedlingList($eTask, 'seeds').'</dd>';

		return $h;

	}

	protected function getPresentationSeedling(Task $eTask): string {

		$h = '';

		if($eTask['cultivation']['seedling'] === Cultivation::YOUNG_PLANT) {
			$h .= '<dt>'.s("Semis").'</dt>';
			$h .= '<dd>'.p("{value} graine / plant", "{value} graines / plant", $eTask['cultivation']['seedlingSeeds']).'</dd>';
		} else if($eTask['cultivation']['seedling'] === Cultivation::SOWING and $eTask['cultivation']['seedlingSeeds'] > 1) {
			$h .= '<dt>'.s("Semis").'</dt>';
			$h .= '<dd>'.p("{value} graine / trou", "{value} graines / trou", $eTask['cultivation']['seedlingSeeds']).'</dd>';
		}

		return $h;

	}

	protected function getPresentationSeedlingList(Task $eTask, string $property): string {

		$cSlice = $eTask['cultivation']['cSlice'];
		$sum = 0;

		$list = '<div class="task-presentation-seedling">';

		foreach($cSlice as $eSlice) {

			$eVariety = $eSlice['variety'];

			$list .= '<div>';
				$list .= $eVariety->empty() ? '<i>'.s("Variété non renseignée").'</i>' : encode($eVariety['name']);
			$list .= '</div>';
			$list .= '<div class="text-end">';
				if($eSlice[$property] !== NULL) {
					$sum += $eSlice[$property];
					$list .= $eTask['series']->isTargeted() ? '<span class="color-todo">'.$eSlice[$property].' *</span>' : $eSlice[$property];
				} else {
					$list .= '?';
				}
			$list .= '</div>';
			$list .= '<div>';
				if(
					$eSlice[$property] !== NULL and
					$eVariety->notEmpty()
				) {
					$list .= match($property) {
						'seeds' => ($eVariety['weightSeed1000'] !== NULL) ? '<small class="color-muted">('.\plant\VarietyUi::getSeedsWeight1000($eVariety, $eSlice[$property]).')</small>' : '',
						'youngPlants' => ($eVariety['numberPlantKilogram'] !== NULL) ? '<small class="color-muted">('.\plant\VarietyUi::getPlantsWeight($eVariety, $eSlice[$property]).')</small>' : ''
					};
				}
			$list .= '</div>';
		}

		if($cSlice->count() >= 2 and $sum > 0) {
			$list .= '<div><b>'.s("Total").'</b></div>';
			$list .= '<div class="text-end '.($eTask['series']->isTargeted() ? 'color-todo' : '').'">';
				$list .= $sum.' '.($eTask['series']->isTargeted() ? '*' : '');
			$list .= '</div>';
		}

		$list .= '</div>';

		return $list;

	}

	public function getCreateTitle(Task $eTask): string {
		
		$eTask->expects(['action']);

		return self::getCreateTitleByStatus($eTask['status'], ($eTask['action']->notEmpty() and $eTask['action']['fqn'] === ACTION_RECOLTE));

	}

	/**
	 * Le titre d'un formulaire de création, pour une récolte ou pour toute autre action. « Nouvelle intervention » du
	 * planning porte les deux, l'action s'y choisissant après l'ouverture.
	 */
	public static function getCreateTitleByStatus(string $status, bool $harvest): string {

		if($harvest) {

			return match($status) {
				Task::TODO => s("Planifier une future récolte"),
				Task::DONE => s("Consigner une récolte")
			};

		} else {

			return match($status) {
				Task::TODO => s("Planifier une future intervention"),
				Task::DONE => s("Consigner une intervention")
			};

		}

	}

	/**
	 * « Modifier une intervention », dans la forme de « Nouvelle intervention » (`TaskCreateUi::create()`) :
	 * l'intervention repliée sur son action et choisie dans sa seule catégorie, la variété repliée sur sa valeur, Quand
	 * dans les semaines autour de la sienne. Une récolte ne change pas d'action (`TaskLib::getPropertiesUpdate()`).
	 */
	public function update(Task $eTask, \Collection $cActionShortcut, array $weeks, string $when, array $days, ?string $date, bool $unplanned): \Panel {

		$form = new \util\FormUi();

		$harvest = ($eTask['action']['fqn'] === ACTION_RECOLTE);

		$property = match($eTask['status']) {
			Task::TODO => 'planned',
			Task::DONE => 'done',
		};

		$h = $form->hidden('structure', $eTask['structure']);
		$h .= $form->hidden('id', $eTask['id']);

		if($harvest) {
			$h .= $form->group(s("Intervention"), '<h3>'.encode($eTask['action']['name']).'</h3>');
		} else {
			$h .= \planning\TaskCreateUi::getActionField($form, $eTask['structure'], $when, $cActionShortcut, $eTask['action'], $eTask['category'], categoryFixed: TRUE);
		}

		$h .= '<div data-planning-task-create-rest>';

			if(
				$eTask['series']->notEmpty() and
				$harvest === FALSE
			) {

				if($eTask['series']['cCultivation']->count() > 1) {

					$values = [
						'' => s("Partagé")
					];

					foreach($eTask['series']['cCultivation'] as $eCultivation) {
						$values[$eCultivation['id']] = \plant\PlantUi::getVignette($eCultivation['plant'], '2rem').' '.encode($eCultivation['plant']['name']);
					}

					$h .= $form->group(
						s("Espèce"),
						$form->radios('cultivation', $values, $eTask['cultivation'], attributes: [
							'required' => TRUE,
							'callbackRadioAttributes' => fn() => ['onclick' => 'Task.updateSelectCultivation(this)']
						]),
						['data-wrapper' => 'cultivation']
					);

				} else {
					$h .= $form->hidden('cultivation', $eTask['cultivation']);
				}

			} else if($eTask['plant']->notEmpty()) {
				$h .= $form->group(s("Espèce"), \plant\PlantUi::getVignette($eTask['plant'], '2rem').' '.encode($eTask['plant']['name']));
			}

			$h .= '<div data-ref="varieties">';
				if($eTask['cultivation']->notEmpty()) {
					$h .= $this->getVarietyFold($form, $eTask, $eTask['cultivation']['cSlice']->getColumnCollection('variety'), $eTask['variety']->empty() ? s("Toutes") : encode($eTask['variety']['name']));
				}
			$h .= '</div>';

			if($harvest and $eTask['cSize']->notEmpty()) {
				$h .= $this->getHarvestSizeField($form, $eTask);
			}

			if($eTask['category']['fqn'] === CATEGORIE_CULTURE) {
				$h .= $this->getProductsGroup($form, $eTask);
				$h .= $this->getFertilizerField($form, $eTask);
				$h .= $this->getTreatmentField($form, $eTask, $eTask['series']->empty() ? 'area' : 'part');
			}

			$h .= $form->group(
				s("Quand").match($eTask['status']) {
					Task::DONE => \util\FormUi::asterisk(),
					Task::TODO => '',
				},
				\planning\TaskCreateUi::getWhenWrapper($eTask['structure'], $eTask['status'], new \planning\TaskCreateUi()->getWhen($eTask['structure'], $weeks, $when, $days, $date, $eTask['status'], $property, $unplanned), $property).
				match($eTask['status']) {
					Task::DONE => '',
					Task::TODO => \planning\TaskCreateUi::getUnplanned($form, $property, $unplanned)
				},
				['data-wrapper' => $property.' '.$property.'Week '.$property.'Date']
			);

			$h .= $this->getTreatmentComplements($form, $eTask);

			if(
				$eTask['status'] === Task::TODO and
				$eTask['structure']->hasTime()
			) {

				$h .= $form->group(
					s("Temps prévu"),
					new \planning\HarvestEntryUi()->getTimeExpectedField($form, $eTask['timeExpected']),
					['data-wrapper' => 'timeExpected']
				);

			}

			$h .= \planning\TaskCreateUi::getWorkFields($form, $eTask);

			$h .= $form->dynamicGroup($eTask, 'description', function(\PropertyDescriber $d) {
				$d->label = s("Description");
			});

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= '</div>';

		return new \Panel(
			id: 'panel-task-update',
			title: s("Modifier une intervention"),
			subTitle: $eTask['series']->empty() ? NULL : SeriesUi::getPanelHeader($eTask['series']),
			dialogOpen: $form->openAjax('/series/task:doUpdate', ['id' => 'task-update', 'class' => 'panel-dialog', 'data-ajax-origin' => \Route::getRequestedOrigin(), 'autocomplete' => 'off']),
			dialogClose: $form->close(),
			body: $h,
			close: 'reloadOnHistory'
		);

	}

	/**
	 * La variété repliée sur `$value`, que « Nouvelle intervention » (`TaskCreateUi::getVariety()`) et « Modifier une
	 * intervention » déplient au clic sur le choix de `getVarietyField()`. Une seule variété ne se choisit pas.
	 */
	public function getVarietyFold(\util\FormUi $form, Task $eTask, \Collection $cVariety, string $value, ?array $varietiesIntersect = NULL): string {

		if($cVariety->count() <= 1) {
			return $this->getVarietyGroup($form, $eTask, $cVariety);
		}

		return $form->group(
			s("Variété"),
			\main\DesignUi::getFoldField($value, $this->getVarietyField($form, $eTask, $cVariety, $varietiesIntersect)),
			['data-wrapper' => 'variety']
		);

	}

	public function updateIncrementPlannedCollection(\structure\Structure $eStructure, \Collection $cTask, Series $eSeries = new Series()): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/series/task:doIncrementPlannedCollection', ['autocomplete' => 'off']);

			$h .= $form->hidden('structure', $eStructure);
			$h .= $this->getSheetHidden($form, $eSeries);

			$h .= $form->group(
				p("Intervention", "Interventions", $cTask->count()),
				$this->getTasksField($form, $cTask, displayPlanned: TRUE),
				['data-wrapper' => 'tasks']
			);

			$h .= $form->group(
				s("Décaler de ..."),
				$form->inputGroup(
					$form->number('increment', attributes: [
						'onrender' => 'this.focus();',
						'min' => -26,
						'max' => 26
					]).
					$form->unit(s("semaine(s)"))
				).
				\util\FormUi::info(s("Utilisez un nombre négatif pour décaler plus tôt et positif pour décaler plus tard"))
			);

			$h .= $form->group(
				content: $form->submit(s("Valider"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-task-increment',
			title: s("Décaler"),
			body: $h
		);

	}

	public function updateHarvestCollection(\structure\Structure $eStructure, \Collection $cTask, \Collection $cProductStock, \product\Product $eProductBookmark): \Panel {

		$form = new \util\FormUi();

		$eTask = $cTask->first();

		$h = '';

		$h .= $form->openAjax('/series/task:doUpdateHarvestCollection', ['autocomplete' => 'off']);

			$h .= $form->hidden('structure', $eStructure);

			if($eTask['harvestUnit'] === NULL) {

				$h .= $form->group(
					s("Quantité récoltée"),
					$form->inputGroup($form->dynamicField($eTask, 'harvestMore').$form->dynamicField($eTask, 'harvestUnit')),
					['data-wrapper' => 'harvest harvestUnit']
				);

			} else {

				$h .= $form->group(
					s("Quantité récoltée"),
					$form->inputGroup($form->dynamicField($eTask, 'harvestMore').$form->unit(\product\UnitUi::getSingular($eTask['harvestUnit']))),
					['data-wrapper' => 'harvest']
				);

			}

			$h .= $form->dynamicGroup($eTask, 'harvestDate');

			$h .= $this->getPlantsByTasksField($form, $cTask);
			$h .= $this->getStockField($form, $eTask, $cProductStock, $eProductBookmark);

			if($cTask->count() > 1) {
				$h .= $form->group(
					s("Répartition de la récolte sur les productions"),
					self::getDistributionField($form, $cTask, 'plant')
				);
			}

			$h .= $form->group(
				content: $form->submit(s("Valider"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-task-harvest',
			title: s("Compléter la récolte"),
			body: $h
		);

	}

	public function updatePlannedCollection(\structure\Structure $eStructure, \Collection $cTask, Series $eSeries = new Series()): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/series/task:doUpdatePlannedCollection', ['autocomplete' => 'off']);

			$h .= $form->hidden('structure', $eStructure);
			$h .= $this->getSheetHidden($form, $eSeries);

			$h .= $this->getTasksField($form, $cTask, displayPlanned: TRUE);

			$h .= $form->dynamicGroup($cTask->first(), 'plannedWeek');

			$h .= $form->group(
				content: $form->submit(s("Valider"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-task-planned',
			title: s("Planifier"),
			body: $h
		);

	}
	
	public function getTasksField(\util\FormUi $form, \Collection $cTask, string $field = 'checkbox', string $class = '', bool $displayArea = FALSE, bool $displayDensity = FALSE, bool $displayPlanned = FALSE): string {

		if($displayArea) {
			$cTask->expects(['distributionArea']);
		}

		$display = ($field === 'checkbox' and $cTask->count() > 1) ? 'checkbox' : 'hidden';

		$h = '<div class="'.$class.' stick-xs mb-1">';
			$h .= '<table>';

				$h .= '<thead>';
					$h .= '<tr>';
						if($display === 'checkbox') {
							$h .= '<th></th>';
						}
						$h .= '<th>'.s("Intervention").'</th>';
						if($displayPlanned) {
							$h .= '<th>'.s("Planifiée").'</th>';
						}
						if($displayArea) {
							$h .= '<th class="text-end">'.s("Surface").'</th>';
						}
						if($displayDensity) {
							$h .= '<th class="text-end hide-sm-down">';
								$h .= s("Densité");
							$h .= '</th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';


					foreach($cTask as $eTask) {
						$h .= '<tr>';
							if($display === 'checkbox') {
								$h .= '<td class="td-checkbox">';
									$h .= '<label>'.$form->inputCheckbox('ids[]', $eTask['id'], ['checked']).'</label>';
								$h .= '</td>';
							}
							$h .= '<td>';
								if($eTask['plant']->notEmpty()) {
									$h .= \plant\PlantUi::getVignette($eTask['plant'], '1.5rem').'&nbsp;&nbsp;';
								}
								$h .= $this->getAction($eTask);
							$h .= '</td>';
							if($displayPlanned) {
								$h .= '<td>';
									if($eTask['plannedWeek']) {
										$h .= '<b>'.s("Semaine {value}", week_number($eTask['plannedWeek'])).'</b>';
										$h .= '  <span class="util-annotation" style="white-space: nowrap">'.\util\DateUi::weekToDays($eTask['plannedWeek']).'</span>';
									} else {
										$h .= s("Non planifiée");
									}
								$h .= '</td>';
							}
							if($displayArea) {
								$h .= '<td class="text-end">'.($eTask['distributionArea'] ? s("{value} m²", round($eTask['distributionArea'])) : '-').'</td>';
							}
							if($displayDensity) {

								$h .= '<td class="text-end hide-sm-down">';
									if($eTask['cultivation']->notEmpty() and $eTask['cultivation']['density'] !== NULL) {
										$density = round($eTask['cultivation']['density'], 1);
										$h .= s("{value} / m²", $density);
									} else {
										$h .= '-';
									}
								$h .= '</td>';

							}
						$h .= '</tr>';
					}

				$h .= '</tbody>';

			$h .= '</table>';
		$h .= '</div>';

		if($display === 'hidden') {
			foreach($cTask as $eTask) {
				$h .= $form->hidden('ids[]', $eTask['id']);
			}
		}
		
		return $h;
		
	}

	public function getPlantsByTasksField(\util\FormUi $form, \Collection $cTask): string {

		$h = '<table class="stick-xs mb-0">';

			$h .= '<tbody>';

				foreach($cTask as $eTask) {
					$h .= '<tr>';
						if($cTask->count() > 1) {
							$h .= '<td class="td-checkbox">';
								$h .= $form->checkbox('ids[]', $eTask['id'], ['checked' => TRUE]);
							$h .= '</td>';
						}
						$h .= '<td>';
							if($cTask->count() === 1) {
								$h .= $form->hidden('ids[]', $eTask['id']);
							}
							$h .= '<div class="task-field-vignette">';
								$h .= '<div>';
									$h .= \plant\PlantUi::getVignette($eTask['plant'], '2rem');
								$h .= '</div>';
								$h .= '<div>';
									$h .= '<div class="task-field-link">';
										$h .= encode($eTask['plant']['name']);
										$h .= $this->getTaskComplement($eTask);
									$h .= '</div>';
									$h .= '<div class="task-field-place">';
										if($eTask['series']->notEmpty()) {
											$h .= s("Série {value}", SeriesUi::link($eTask['series'], newTab: TRUE));
										} else {
											$h .= s("Hors série");
										}
									$h .= '</div>';
								$h .= '</div>';
							$h .= '</div>';
						$h .= '</td>';
					$h .= '</tr>';
				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $form->group(
			p("Production", "Productions", $cTask->count()),
			$h,
			attributes: ['for' => FALSE]
		);

	}

	public function getStockField(\util\FormUi $form, Task $eTask, \Collection $cProductStock, \product\Product $eProductBookmark, string $id = 'task-harvest-stock'): string {

		$h = '<div id="'.$id.'">';

			if($cProductStock->notEmpty()) {

				$h .= $form->group(
					s("Ajouter à un stock"),
					$this->getStockInput($form, $eTask, $cProductStock, $eProductBookmark),
					attributes: [
						'data-wrapper' => 'stock',
						'for' => FALSE
					]
				);

			}

			$h .= '</div>';

			return $h;

	}

	/**
	 * Le choix du stock et l'étoile qui le mémorise, sans leur libellé, pour un écran qui titre ses champs
	 * autrement qu'en groupe de formulaire.
	 *
	 * Le texte de l'étoile nomme l'unité où `\product\StockLib::getCompatibleProducts()` choisit les stocks proposés :
	 * celle de la récolte, et, tant que rien n'est récolté, l'unité principale de la culture, sans laquelle aucun stock
	 * n'est proposé.
	 */
	public function getStockInput(\util\FormUi $form, Task $eTask, \Collection $cProductStock, \product\Product $eProductBookmark): string {

		$values = [];

		foreach($cProductStock as $eProductStock) {

			$name = \product\ProductUi::getVignette($eProductStock, '2rem').'  ';
			$name .= encode($this->getStockText($eProductStock));

			$values[$eProductStock['id']] = $name;

		}

		$confirmText = s("Ajouter automatiquement les quantités récoltées de {value} à ce stock dans le futur ?", $this->getStockText(new \product\Product([
			'name' => $eTask['plant']['name'],
			'variety' => $eTask['variety']->notEmpty() ? $eTask['variety']['name'] : NULL,
			'unit' => $eTask['harvestUnit'] ?? $eTask['cultivation']['mainUnit']
		])));

		return $form->inputGroup(
			$form->selectDropdown('stock', $values, $eProductBookmark, attributes: ['placeholder' => s("Pas de mise en stock"), 'class' => 'form-control-lg']).
			'<label class="input-group-addon task-field-bookmark">'.$form->inputCheckbox('stockRemember', attributes: [
				'checked' => $eProductBookmark->notEmpty(),
				'data-confirm' => $eProductBookmark->notEmpty() ? NULL : $confirmText,
				'data-confirm-text' => $confirmText,
				'onclick' => 'Task.changeBookmark(this)'
			]).\Asset::icon('star', ['class' => 'task-field-bookmark-no']).\Asset::icon('star-fill', ['class' => 'task-field-bookmark-yes']).'</label>'
		);

	}

	protected function getStockText(\product\Product $eProduct): string {

		$text = encode($eProduct['name']).' ('.\product\UnitUi::getSingular($eProduct['unit']).')';

		if($eProduct['variety'] !== NULL) {
			$text .= ' / '.$eProduct['variety'];
		}
		
		return $text;

	}

	public function updateCultivation(Task $eTask, \Collection $cCultivation): \Panel {

		$form = new \util\FormUi();

		if($cCultivation->count() < 2) {

			$h = \main\DesignUi::getBlockEmpty(
				s("Aucune autre série compatible"),
				s("Seule une série en cours de {season} qui cultive la même espèce peut recevoir cette intervention.", ['season' => $eTask['season']])
			);

		} else {

			$h = '';

			$h .= $form->openAjax('/series/task:doUpdateCultivation', ['id' => 'task-update', 'data-ajax-origin' => \Route::getRequestedOrigin(), 'autocomplete' => 'off']);

				$h .= $form->hidden('structure', $eTask['structure']);
				$h .= $form->hidden('id', $eTask['id']);

				$h .= $form->group(
					s("Nouvelle série"),
					$form->dynamicField($eTask, 'cultivation', function($d) use($cCultivation) {

						$d->values = $cCultivation->makeArray(function($eCultivation, &$key) {
							$key = $eCultivation['id'];
							return $eCultivation['series']['name'].' / '.\sequence\CropUi::startText($eCultivation);
						});
						asort($d->values);

						$d->required = TRUE;


					}),
					['data-wrapper' => 'harvest']
				);

				$h .= $form->group(
					content: $form->submit(s("Valider"))
				);

			$h .= $form->close();

		}

		return new \Panel(
			id: 'panel-task-update-cultivation',
			title: s("Changer de série"),
			subTitle: $eTask['series']->empty() ? NULL : SeriesUi::getPanelHeader($eTask['series']),
			body: $h
		);

	}

	public function getVarietyGroup(\util\FormUi $form, Task $eTask, \Collection $cVariety, ?array $varietiesIntersect = NULL): string {

		if($cVariety->count() > 1) {
			return $form->group(s("Variété"), $this->getVarietyField($form, $eTask, $cVariety, $varietiesIntersect));
		} else {
			return $form->hidden('variety', '');
		}

	}

	/**
	 * Le choix de la variété parmi celles de la culture, plus de une : des boutons jusqu'à trois, une liste
	 * au-delà, « Toutes » en tête. Une variété que les cultures choisies ne partagent pas (`$varietiesIntersect`)
	 * ne se choisit pas.
	 */
	public function getVarietyField(\util\FormUi $form, Task $eTask, \Collection $cVariety, ?array $varietiesIntersect = NULL): string {

		$cVariety->sort('name');

		$attributes = [
			'placeholder' => s("Toutes")
		];

		if($cVariety->count() <= 3) {

			if($varietiesIntersect !== NULL) {
				$attributes['callbackRadioAttributes'] = function($eVariety) use($varietiesIntersect) {
					if($eVariety !== NULL) {
						return in_array($eVariety['id'], $varietiesIntersect) ? [] : ['disabled'];
					} else {
						return [];
					}
				};
			}

			return $form->radios('variety', $cVariety, $eTask['variety'] ?? new \plant\Variety(), $attributes + [
				'columns' => 2,
				'callbackRadioContent' => fn(\plant\Variety $eVariety) => encode($eVariety['name']),
			]);

		}

		$values = [];

		foreach($cVariety as $eVariety) {

			$values[] = [
				'value' => $eVariety['id'],
				'label' => $eVariety['name'],
				'attributes' => ($varietiesIntersect === NULL or in_array($eVariety['id'], $varietiesIntersect)) ? [] : ['disabled']
			];

		}

		return $form->select('variety', $values, $eTask['variety'] ?? new \plant\Variety(), $attributes);

	}

	public function getToolsGroup(\util\FormUi $form, Task $eTask): string {

		$h = '<div data-ref="tools" data-structure="'.$eTask['structure']['id'].'">';
			if($eTask['hasTools']->notEmpty()) {
				$h .= $form->dynamicGroup($eTask, 'tools');
			}
		$h .= '</div>';

		return $h;

	}

	public function getProductsGroup(\util\FormUi $form, Task $eTask): string {

		$h = '<div data-ref="products" data-structure="'.$eTask['structure']['id'].'">';
			$h .= $this->getProductsField($form, $eTask);
		$h .= '</div>';

		return $h;

	}

	public function getProductsField(\util\FormUi $form, Task $eTask): string {

		$eTask->expects(['action', 'hasProducts']);

		if($eTask['action']->empty()) {
			return '';
		}

		return match($eTask['action']['fqn']) {

			ACTION_TRAITEMENT => $form->dynamicGroup($eTask, 'products', function(\PropertyDescriber $d) {
				$d->label = s("Produit");
				$d->placeholder = s("Nom commercial ou numéro d'AMM");
				$d->multiple = FALSE;
				$d->autocompleteDefault = fn(Task $e) => $e['cProduct?']()->empty() ? new \work\Tool() : $e['cProduct?']()->first();
			}).
			$form->hidden('productQuery', '').
			$this->getProductNewField($form),

			ACTION_FERTILISATION => $eTask['hasProducts']->empty() ? '' : $form->dynamicGroup($eTask, 'products', function(\PropertyDescriber $d) {
				$d->label = s("Intrants");
				$d->placeholder = s("Ajoutez un intrant");
				$d->multiple = TRUE;
			}),

			default => ''

		};

	}

	// Désactivé tant que « Créer » n'est pas choisi dans la recherche : un fieldset désactivé ne poste rien (Task.js).
	protected function getProductNewField(\util\FormUi $form): string {

		$h = $form->group(
			s("Nom du produit").\util\FormUi::asterisk(),
			$form->text('productNew[name]'),
			['data-wrapper' => 'name']
		);

		return $form->rubricFieldset(s("Nouveau produit"), $h, attributes: ['class' => 'hide', 'data-ref' => 'product-new', 'disabled' => 'disabled']);

	}

	public function getMethodsGroup(\util\FormUi $form, Task $eTask): string {

		$h = '<div data-ref="methods" data-structure="'.$eTask['structure']['id'].'">';
			if($eTask['hasMethods']->notEmpty()) {
				$h .= $form->dynamicGroup($eTask, 'methods');
			}
		$h .= '</div>';

		return $h;

	}

	public function getHarvestSizeField(\util\FormUi $form, Task $eTask): string {

		$eTask->expects(['action', 'cSize']);

		return $form->group(
			self::p('harvestSize')->label,
			$form->dynamicField($eTask, 'harvestSize'),
			['class' => ($eTask['action']->notEmpty() and $eTask['action']['fqn'] === ACTION_RECOLTE) ? '' : 'hide']
		);

	}

	public function getFertilizerField(\util\FormUi $form, Task $eTask): string {

		$eTask->expects(['action']);

		return $form->group(
			self::p('fertilizer')->label,
			new \work\RoutineUi()->getFieldFertilizer($form, 'fertilizer', $eTask['fertilizer'] ?? NULL),
			['class' => ($eTask['action']->notEmpty() and $eTask['action']['fqn'] === ACTION_FERTILISATION) ? '' : 'hide', 'data-wrapper' => 'fertilizer']
		);

	}

	/**
	 * Vide à la création, l'intervention prend la dose et la bouillie du produit, et les garde.
	 *
	 * La surface traitée se saisit en % de la série (`part`) ou, sans série, en m² (`area`). « Nouvelle
	 * intervention » du planning rend les deux et montre celle que ses choix demandent (`choice`). Le panneau
	 * du registre ne la montre pas (NULL) : il pose un produit sur des traitements qui gardent chacun la leur.
	 */
	public function getTreatmentField(\util\FormUi $form, Task $eTask, ?string $surface, bool $unchanged = FALSE): string {

		$eTask->expects(['action']);

		$treatment = $eTask['treatment'] ?? NULL;

		$eToolProduct = $eTask['cProduct?']()->first() ?? new \work\Tool();
		$readyToUse = ($eToolProduct->notEmpty() and $eToolProduct['routineName'] === 'phyto' and $eToolProduct['routineValue']['readyToUse']);

		$units = array_combine(\work\RoutineLib::PHYTO_UNITS, \work\RoutineLib::PHYTO_UNITS);

		// Sur plusieurs traitements, un champ laissé vide garde la valeur de chacun.
		$placeholder = $unchanged ? s("Inchangée") : NULL;
		$unitAttributes = $unchanged ? ['placeholder' => ''] : ['required' => TRUE];
		$unitDefault = $unchanged ? NULL : \work\RoutineLib::PHYTO_UNITS[0];

		$h = $form->inputGroup(
			$form->addon(s("Dose")).
			$form->number('treatment[dose]', $treatment['dose'] ?? NULL, ['step' => 0.001, 'min' => 0, 'placeholder' => $placeholder]).
			$form->select('treatment[unit]', $units, $treatment['unit'] ?? $unitDefault, $unitAttributes)
		);

		$h .= $form->inputGroup(
			$form->addon(s("Bouillie")).
			$form->number('treatment[water]', $readyToUse ? NULL : ($treatment['water'] ?? NULL), ['min' => 1, 'placeholder' => $placeholder]).
			$form->unit(s("L/ha")),
			['class' => $readyToUse ? 'hide' : '', 'data-treatment' => 'water']
		);

		$h .= match($surface) {
			'part' => $this->getTreatmentPartGroup($form, $eTask, TRUE, $eTask['series']->empty() ? NULL : $eTask['series']->getAreaOrTarget()),
			'area' => $this->getTreatmentAreaGroup($form, $eTask),
			'choice' => $this->getTreatmentPartGroup($form, $eTask, TRUE, NULL).$this->getTreatmentAreaGroup($form, $eTask),
			NULL => '',
		};

		return $form->group(
			self::p('treatment')->label,
			'<div class="task-treatment-settings">'.$h.'</div>',
			['class' => ($eTask['action']->notEmpty() and $eTask['action']['fqn'] === ACTION_TRAITEMENT) ? '' : 'hide', 'data-wrapper' => 'treatment']
		);

	}

	/**
	 * Les compléments du registre phytosanitaire d'un formulaire d'intervention : un groupe plié sous son lien,
	 * comme Répéter (`TaskCreateUi::create()`), ouvert d'office quand l'intervention en porte un. Caché avec la
	 * ligne Traitement quand l'intervention n'en est pas un (`data-treatment-complements`, task.js et planning.js).
	 */
	public function getTreatmentComplements(\util\FormUi $form, Task $eTask): string {

		$link = $this->getTreatmentComplementsLink($eTask);

		return (
			($link === '' ? '' : $form->group(content: \main\DesignUi::getFoldLinks($link))).
			$this->getTreatmentComplementsLinked($form, $eTask)
		);

	}

	/**
	 * Le lien des compléments, enveloppé pour se cacher avec la ligne Traitement : il se pose seul dans sa ligne, ou
	 * dans celle d'un autre pli (Répéter d'une intervention faite, `TaskCreateUi::create()`), qui part avec son
	 * dernier lien visible. Rien quand le groupe s'ouvre d'office.
	 */
	public function getTreatmentComplementsLink(Task $eTask): string {

		if($this->hasTreatmentComplements($eTask)) {
			return '';
		}

		return '<span'.($this->isTreatment($eTask) ? '' : ' class="hide"').' data-treatment-complements>'.\main\DesignUi::getFoldLink('regulation', s("Compléments réglementaires")).'</span>';

	}

	/**
	 * Le groupe des compléments que plie ce lien, ouvert d'office quand l'intervention en porte un.
	 */
	public function getTreatmentComplementsLinked(\util\FormUi $form, Task $eTask): string {

		return \main\DesignUi::getFoldLinked('regulation', $form->group(
			s("Compléments réglementaires"),
			'<div class="task-treatment-settings">'.$this->getTreatmentComplementsFields($form, $eTask).'</div>',
			[
				'class' => $this->isTreatment($eTask) ? '' : 'hide',
				'data-treatment-complements' => '',
				'data-wrapper' => 'treatmentStart treatmentStop treatmentReentry treatmentBbch'
			]
		), $this->hasTreatmentComplements($eTask));

	}

	protected function isTreatment(Task $eTask): bool {

		$eTask->expects(['action']);

		return ($eTask['action']->notEmpty() and $eTask['action']['fqn'] === ACTION_TRAITEMENT);

	}

	/**
	 * Les mêmes compléments dans le bloc Traitement d'une intervention, en seconde ligne du formulaire qu'« Enregistrer »
	 * emporte avec la dose.
	 */
	protected function getTreatmentComplementsLine(\util\FormUi $form, Task $eTask): string {

		$h = '<div class="task-treatment-complements">';

			$open = $this->hasTreatmentComplements($eTask);

			if($open === FALSE) {
				$h .= \main\DesignUi::getFoldLinks(\main\DesignUi::getFoldLink('regulation', s("Compléments réglementaires")));
			}

			$h .= \main\DesignUi::getFoldLinked('regulation', '<div class="task-treatment-settings">'.$this->getTreatmentComplementsFields($form, $eTask).'</div>', $open);

		$h .= '</div>';

		return $h;

	}

	protected function hasTreatmentComplements(Task $eTask): bool {

		if($eTask->exists() === FALSE) {
			return FALSE;
		}

		$eTask->expects(['treatmentStart', 'treatmentStop', 'treatmentReentry', 'treatmentBbch']);

		return (
			$eTask['treatmentStart'] !== NULL or
			$eTask['treatmentStop'] !== NULL or
			$eTask['treatmentReentry'] !== NULL or
			$eTask['treatmentBbch'] !== NULL
		);

	}

	protected function getTreatmentComplementsFields(\util\FormUi $form, Task $eTask): string {

		return (
			$form->dynamicField($eTask, 'treatmentStart').
			$form->dynamicField($eTask, 'treatmentStop').
			$form->dynamicField($eTask, 'treatmentReentry').
			$form->dynamicField($eTask, 'treatmentBbch')
		);

	}

	/**
	 * La part de la série, suivie de la surface qu'elle donne (`SeriesTreatmentSurface`, task.js), sauf
	 * dans le bloc de l'intervention, dont le tableau donne déjà le total. Une série connue d'avance donne
	 * sa surface au groupe (`$area`) ; sinon elle est sur chaque série que le formulaire laisse choisir.
	 */
	public function getTreatmentPartGroup(\util\FormUi $form, Task $eTask, bool $withResult, ?int $area): string {

		$attributes = [
			'class' => $withResult ? 'task-treatment-surface task-treatment-surface-result' : 'task-treatment-surface',
			'data-treatment' => 'part',
		];

		if($withResult) {

			$attributes['onrender'] = 'SeriesTreatmentSurface.update(this.closest("form"))';

			if($area !== NULL) {
				$attributes['data-area'] = $area;
			}

		}

		return $form->inputGroup(
			$form->addon(s("Surface traitée")).
			$form->number('treatment[part]', $eTask->exists() ? $eTask->getTreatmentPart() : 100, ['min' => 1, 'max' => 100, 'step' => 0.1]).
			$form->unit(s("%")).
			($withResult ? '<span class="input-group-addon field-week-preview" data-treatment="result" data-text="'.encode(s("soit {value} m²", '{value}')).'"></span>' : ''),
			$attributes
		);

	}

	/**
	 * La surface hors série, suivie dans le bloc de l'intervention de la quantité de produit qu'elle
	 * demande (`$result`), rendue de nouveau à l'enregistrement.
	 */
	public function getTreatmentAreaGroup(\util\FormUi $form, Task $eTask, string $result = ''): string {

		return $form->inputGroup(
			$form->addon(s("Surface traitée")).
			$form->number('treatment[area]', $eTask->exists() ? $eTask->getTreatmentArea() : NULL, ['min' => 0.1, 'step' => 0.1]).
			$form->unit(s("m²")).
			($result === '' ? '' : '<span class="input-group-addon field-week-preview">'.$result.'</span>'),
			['class' => ($result === '') ? 'task-treatment-surface' : 'task-treatment-surface task-treatment-surface-result', 'data-treatment' => 'area']
		);

	}

	/**
	 * « soit 30 g » pour une intervention hors série, rien sans surface ni dose : une quantité tirée d'une
	 * surface que personne n'a saisie se lirait comme une dose nulle.
	 */
	protected function getTreatmentAreaQuantity(Task $eTask): string {

		$treatment = $eTask['treatmentShown'];

		if($eTask->getTreatmentArea() === NULL or $treatment['quantity'] === NULL) {
			return '';
		}

		return s("soit {value}", self::getTreatmentQuantity($treatment['quantity'], $treatment['unit']));

	}

	public static function getDistributionField(\util\FormUi $form, \Collection $cTask, string $default): ?string {

		$cTask->expects([
			'category'
		]);

		$values = [
			'area' => s("En fonction de la surface"),
			'plant' => s("En fonction du nombre de plants"),
			'fair' => s("Égalitaire")
		];

		// Gestion du cas où au moins une intervention ni concerne ni le sol, ni la plante
		// Répartition uniquement égalitaire
		foreach($cTask as $eTask) {

			if($eTask['category']['fqn'] !== CATEGORIE_CULTURE) {

				$h = $form->hidden('distribution', 'fair');
				$h .= '<b>'.$values['fair'].'</b>';
				$h .= \main\DesignUi::getCallout('info', s("Les autres options de répartition ne sont pas disponibles car au moins une intervention ne concerne pas les cultures."));

				return $h;

			}

		}

		$byPlant = NULL;
		$byArea = NULL;

		foreach($cTask as $eTask) {

			// Pas série, répartition uniquement égalitaire
			if($eTask['series']->empty()) {


				if($default === 'area' or $default === 'plant') {
					$default = 'fair';
				}

				$byArea = 'noSeries';
				$byPlant = 'noSeries';

			} else {

				$eTask['series']->expects(['area']);

				// La série n'a pas de surface renseignée, impossible de répartir par surface
				if($eTask['series']['area'] === NULL) {
					$byArea = 'noArea';
					$default = 'fair';
				}

				// La culture de la série n'a pas de densité renseignée, impossible de répartir par densité
				if($eTask['cultivation']->notEmpty()) {

					$eTask['cultivation']->expects(['density']);

					if($eTask['cultivation']['density'] === NULL) {

						$byPlant = 'noDensity';

						if($default === 'plant') {
							$default = ($byArea === NULL) ? 'area' : 'fair';
						}

					}

				}

			}

		}

		if($byArea === 'noSeries') {
			$values['area'] = '<span class="color-muted">'.$values['area'].' - '.\Asset::icon('info-circle').' '.s("indisponible car au moins une intervention n'est pas liée à une série").'</span>';
		} else if($byArea === 'noArea') {
			$values['area'] = '<span class="color-muted">'.$values['area'].' - '.\Asset::icon('info-circle').' '.s("indisponible car vous n'avez pas saisi la surface de toutes les séries").'</span>';
		}

		if($byPlant === 'noSeries') {
			$values['plant'] = '<span class="color-muted">'.$values['plant'].' - '.\Asset::icon('info-circle').' '.s("indisponible car au moins une intervention n'est pas liée à une série").'</span>';
		} else if($byPlant === 'noDensity') {
			$values['plant'] = '<span class="color-muted">'.$values['plant'].' - '.\Asset::icon('info-circle').' '.s("indisponible car vous n'avez pas saisi la densité de toutes les séries").'</span>';
		}

		return $form->radios('distribution', $values, $default, [
			'required' => TRUE,
			'callbackRadioAttributes' => function($option, $key) use($byPlant, $byArea) {
				if(
					($key === 'area' and $byArea !== NULL) or
					($key === 'plant' and $byPlant !== NULL)
				) {
					return ['disabled'];
				} else {
					return [];
				}
			}
		]);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Task::model()->describer($property, [
			'action' => s("Intervention"),
			'cultivation' => s("Série"),
			'planned' => s("Planifié"),
			'plannedWeek' => s("Planifié"),
			'done' => s("Réalisé"),
			'doneWeek' => s("Réalisé"),
			'time' => s("Temps de travail effectué"),
			'timeExpected' => s("Temps de travail estimé"),
			'method' => s("Méthode de travail"),
			'description' => s("Observations"),
			'fertilizer' => s("Apports"),
			'treatment' => s("Traitement"),
			'treatmentStart' => s("Heure de début"),
			'treatmentStop' => s("Heure de fin"),
			'treatmentReentry' => s("Délai de rentrée anticipée"),
			'treatmentBbch' => s("Stade BBCH"),
			'harvestSize' => s("Calibre récolté"),
			'harvestMore' => s("Quantité récoltée"),
			'harvestDay' => s("Quantité récoltée ce jour"),
			'harvestDate' => s("Jour de récolte"),
			'methods' => s("Méthodes de travail"),
			'products' => s("Produits"),
			'tools' => s("Matériel nécessaire")
		]);

		switch($property) {

			case 'action' :
				$d->field = 'radio';
				$d->values = fn(Task $e) => $e['cAction'] ?? $e->expects(['cAction']);
				$d->attributes = [
					'columns' => 3,
					'callbackRadioAttributes' => function(\work\Action $eAction) {
						return [
							'disabled' => ($eAction['disabled'] ?? FALSE) ? 'disabled' : NULL,
							'data-action' => 'task-write-action-change',
							'data-fqn' => $eAction['fqn'],
							'data-structure' => $eAction['structure']['id']
						];
					}
				];
				$d->required = TRUE;
				break;

			case 'timeExpected' :
				$d->unit = s("h");
				break;

			case 'treatmentStart' :
				$d->prepend = s("Début");
				break;

			case 'treatmentStop' :
				$d->prepend = s("Fin");
				break;

			case 'treatmentReentry' :
				$d->prepend = s("Rentrée anticipée");
				$d->unit = s("h");
				$d->inputGroup = ['class' => 'task-treatment-reentry'];
				break;

			case 'treatmentBbch' :
				$d->prepend = s("Stade BBCH");
				break;

			case 'planned' :
			case 'done' :
				$d->field = function(\util\FormUi $form, Task $e) use($property) {

					$e->expects([$property.'Week', $property.'Date']);

					if(isset($e[$property.'Selection'])) {

						$isWeek = ($e[$property.'Selection'] === 'week');
						$isDate = ($e[$property.'Selection'] === 'date');

					} else {

						$isWeek = ($e[$property.'Week'] !== NULL and $e[$property.'Date'] === NULL);
						$isDate = ($e[$property.'Date'] !== NULL);

					}

					$h = '<div class="task-write-planned" data-period="'.($isWeek ? 'week' : ($isDate ? 'date' : 'unplanned')).'">';

						$h .= '<div class="task-write-planned-field task-write-planned-week">';
							$h .= $form->week($property.'[week]', $e[$property.'Week'], $isWeek ? [] : ['disabled']);
						$h .= '</div>';

						$h .= '<div class="task-write-planned-field task-write-planned-date">';
							$h .= $form->date($property.'[date]', $e[$property.'Date'], $isDate ? [] : ['disabled']);
						$h .= '</div>';

						$h .= '<div class="task-write-planned-field task-write-planned-unplanned">';
							$h .= $form->fake(s("Non planifié"));
						$h .= '</div>';

						$labelWeek = match($property) {
							'planned' => s("Planifier à la semaine"),
							'done' => s("Consigner à la semaine")
						};

						$labelDate = match($property) {
							'planned' => s("Planifier à la journée"),
							'done' => s("Consigner à la journée")
						};

						$action = '<span class="task-write-planned-link-week">';
							$action .= '<a '.attr('onclick', 'Task.changePlanned(this, "week")').'>'.$labelWeek.'</a>';
						$action .= '</span>';
						$action .= '<span class="task-write-planned-separator-1"> | </span>';
						$action .= '<span class="task-write-planned-link-date">';
							$action .= '<a '.attr('onclick', 'Task.changePlanned(this, "date")').'>'.$labelDate.'</a>';
						$action .= '</span>';
						if($property === 'planned') {
							$action .= '<span class="task-write-planned-separator-2"> | </span>';
							$action .= '<span class="task-write-planned-link-unplanned">';
								$action .= '<a '.attr('onclick', 'Task.changePlanned(this, "unplanned")').'>'.s("Non planifié").'</a>';
							$action .= '</span>';
						}
						if($e->exists() === FALSE) {
							$action .= '<span class="task-write-repeat">';
								$action .= ' | '.\Asset::icon('caret-down-fill').' <a '.attr('onclick', 'Task.changeRepeat(this, true)').'>'.s("Répéter").'</a>';
							$action .= '</span>';
							$action .= '<span class="task-write-norepeat hide">';
								$action .= ' | '.\Asset::icon('caret-up-fill').' <a '.attr('onclick', 'Task.changeRepeat(this, false)').'>'.s("Une seule fois").'</a>';
							$action .= '</span>';
						}

						$h .= \util\FormUi::getFieldAction($action);

						if($e->exists() === FALSE) {

							$eRepeat = new Repeat();

							$h .= '<div class="task-write-repeat-field hide">';
								$h .= '<h5>'.s("Répéter l'intervention").'</h5>';
								$h .= $form->dynamicField($eRepeat, 'frequency', function($d) {
									$d->attributes['callbackRadioAttributes'] = fn() => ['disabled'];
								});
								$h .= '<div class="mt-1">';
									$h .= '<h5>'.s("Jusqu'à :").'</h5>';
									$h .= $form->dynamicField($eRepeat, 'stop', function($d) {
										$d->attributes = ['disabled'];
									});
								$h .= '</div>';
							$h .= '</div>';

						}

					$h .= '</div>';

					return $h;

				};
				$d->wrapper = $property.'Week '.$property.'Date '.$property.' frequency stop repeatMaster';
				break;

			case 'plant' :
				$d->autocompleteBody = function(\util\FormUi $form, Task $e) {
					$e->expects(['structure']);
					return [
						'structure' => $e['structure']['id']
					];
				};
				new \plant\PlantUi()->query($d);
				break;

			case 'harvestUnit' :
				$d->field = 'select';
				$d->attributes = [
					'onchange' => fn(\util\FormUi $form, Task $e) => 'Task.changeHarvestUnit('.$e['id'].', this)'
				];
				$d->required = TRUE;
				$d->values = \product\UnitUi::getBasicList();
				$d->default = function(Task $e) {
					if($e['cultivation']->notEmpty()) {
						return $e['cultivation']['mainUnit'];
					} else {
						return NULL;
					}
				};
				break;

			case 'harvestMore' :
				$d->type = 'float';
				$d->attributes = [
					'onrender' => 'this.focus();',
					'step' => 0.001
				];
				$d->wrapper = 'harvest';
				break;

			case 'harvestDay' :
				$d->type = 'float';
				$d->attributes = [
					'step' => 0.001,
					'min' => 0
				];
				break;

			case 'harvestDate' :
				$d->field = 'date';
				$d->default = date('Y-m-d', \Clock::format('G') <= 6 ? \Clock::shift('yesterday') : \Clock::timestamp());
				$d->wrapper = 'harvestDates';
				$d->attributes = [
					'max' => \Clock::date()
				];
				break;

			case 'harvestSize' :
				$d->attributes = ['placeholder' => s("Aucun")];
				$d->values = fn(Task $e) => $e['cSize'] ?? $e->expects(['cSize']);
				break;

			case 'status' :
				$d->values = [
					Task::TODO => s("À faire"),
					Task::DONE => s("Fait"),
				];
				break;

			case 'methods' :
				$d->autocompleteDefault = fn(Task $e) => ($e['cMethod?'] ?? $e->expects(['cMethod?']))();
				$d->autocompleteBody = function(\util\FormUi $form, Task $e) {
					$e->expects(['action', 'structure']);
					return [
						'action' => $e['action']['id'],
						'structure' => $e['structure']['id']
					];
				};
				new \work\MethodUi()->query($d, TRUE);
				$d->wrapper = 'methods';
				break;

			case 'tools' :
				$d->autocompleteDefault = fn(Task $e) => ($e['cTool?'] ?? $e->expects(['cTool?']))();
				$d->autocompleteBody = function(\util\FormUi $form, Task $e) {
					$e->expects(['action', 'structure']);
					return [
						'action' => $e['action']['id'],
						'structure' => $e['structure']['id']
					];
				};
				new \work\ToolUi()->query($d, TRUE);
				$d->wrapper = 'tools';
				break;

			case 'products' :
				$d->autocompleteDefault = fn(Task $e) => ($e['cProduct?'] ?? $e->expects(['cProduct?']))();
				$d->autocompleteBody = function(\util\FormUi $form, Task $e) {
					$e->expects(['action', 'structure']);
					return [
						'action' => $e['action']['id'],
						'structure' => $e['structure']['id'],
						'catalog' => TRUE
					];
				};
				new \work\ToolUi()->queryProduct($d);
				$d->wrapper = 'products';
				break;

		}

		return $d;

	}

}
?>
