<?php
namespace planning;

/**
 * Le PDF du planning d'une semaine (`work/planning:getWeeklyPdf`) : un bloc par action, les interventions de
 * la semaine, puis celles en retard sous « Retardé ». Le papier se lit et se coche à la main : chaque
 * intervention garde sa case, et rien d'autre ne réagit à un geste.
 *
 * Le rendu reprend les classes de l'écran d'avant (`series/static/css/task.css`), que la feuille du PDF
 * (`#planning-export-container`, `series/static/css/planning.css`) adapte au papier.
 */
class TaskWeekPdfUi {

	public function __construct() {

		\Asset::css('series', 'planning.css');
		\Asset::css('series', 'task.css');
		\Asset::css('sequence', 'flow.css');

		\series\TaskUi::setExport(TRUE);

	}

	public function getWeek(\structure\Structure $eStructure, string $week, \Collection $ccTask): string {

		$h = '';

		foreach($ccTask as $cTask) {
			$h .= $this->getAction($eStructure, $cTask, $week);
		}

		return $h;

	}

	public function getDelayed(\structure\Structure $eStructure, string $week, \Collection $ccTask): string {

		$h = $this->getWeek($eStructure, $week, $ccTask);

		if($h === '') {
			return '';
		}

		return '<div class="planning-week-title">'.s("Retardé").'</div>'.$h;

	}

	private function getAction(\structure\Structure $eStructure, \Collection $cTask, string $week): string {

		if($cTask->empty()) {
			return '';
		}

		$eAction = $cTask->first()['action'];
		$form = new \util\FormUi();

		$h = '<div class="tasks-planning-items">';

			// La première colonne aligne le nom de l'action sur les cases des interventions.
			$h .= '<div class="tasks-planning-action">';
				$h .= '<span class="tasks-planning-select"></span>';
				$h .= '<a href="'.TaskWeekUi::url($eStructure, $week).'" class="tasks-planning-action-name">';
					$h .= encode($eAction['name']);
				$h .= '</a>';
			$h .= '</div>';

			foreach($cTask as $eTask) {
				$h .= $this->getTask($form, $eStructure, $eTask, $week);
			}

		$h .= '</div>';

		return $h;

	}

	private function getTask(\util\FormUi $form, \structure\Structure $eStructure, \series\Task $eTask, string $week): string {

		$series = new \series\TaskUi()->getTaskPlace($eTask, $week);

		$h = '<div class="tasks-planning-item '.($series ? 'tasks-planning-item-with-series' : '').' '.($eTask->isDone() ? 'tasks-planning-item-done' : 'tasks-planning-item-todo').'">';

			// Le papier coche d'avance ce qui est déjà fait.
			$h .= '<label class="tasks-planning-select">';
				$h .= $form->inputCheckbox(attributes: ['checked' => $eTask->isDone()]);
			$h .= '</label>';

			$h .= '<div class="tasks-planning-item-base">';

				$h .= '<a href="'.\planning\TaskDetailUi::url($eTask).'" class="tasks-planning-item-main">';
					$h .= $series;
					$h .= new \series\TaskUi()->getTaskContent(
						$eTask,
						showPlant: ($eTask['category']['fqn'] !== CATEGORIE_CULTURE),
						showAction: FALSE,
						showTools: TRUE
					);
					$h .= new \series\TaskUi()->getTaskDescription($eTask);
					$h .= $this->getTaskDetails($eStructure, $eTask);
				$h .= '</a>';

				// La colonne vide garde l'écart que la grille de l'écran d'avant réservait aux actions.
				$h .= '<div class="tasks-planning-item-actions"></div>';

			$h .= '</div>';

			$h .= $this->getTaskSeedling($eTask);

		$h .= '</div>';

		return $h;

	}

	private function getTaskSeedling(\series\Task $eTask): string {

		$eSeries = $eTask['series'];
		$eAction = $eTask['action'];

		if(in_array($eAction['fqn'], [ACTION_SEMIS_DIRECT, ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION]) === FALSE) {
			return '';
		}

		$body = '';

		foreach($eTask['cCultivation'] as $eCultivation) {

			if(
				($eAction['fqn'] === ACTION_SEMIS_DIRECT and $eCultivation['seedling'] !== \series\Cultivation::SOWING) or
				($eAction['fqn'] === ACTION_SEMIS_PEPINIERE and $eCultivation['seedling'] !== \series\Cultivation::YOUNG_PLANT) or
				($eAction['fqn'] === ACTION_PLANTATION and in_array($eCultivation['seedling'], [\series\Cultivation::YOUNG_PLANT, \series\Cultivation::YOUNG_PLANT_BOUGHT]) === FALSE)
			) {
				continue;
			}

			foreach($eCultivation['cSlice'] as $eSlice) {

				$eVariety = $eSlice['variety'];

				$body .= '<tr>';
					$body .= '<td>';
						$body .= $eVariety->empty() ? '<i>'.s("Variété non renseignée").'</i>' : encode($eVariety['name']);
						if($eSlice['area'] > 0) {
							$body .= ' <span class="util-annotation planning-plant-area hide-xs-down">'.s("{value} m²", $eSlice['area']).'</span>';
						}
					$body .= '</td>';

					if($eAction['fqn'] !== ACTION_SEMIS_DIRECT) {

						$body .= '<td class="planning-plant-value '.($eSeries->isTargeted() ? 'color-todo' : '').'">';

							if($eSlice['youngPlants'] > 0) {

								if($eAction['fqn'] === ACTION_SEMIS_PEPINIERE) {
									$body .= $eSlice['youngPlants'];
								} else {
									$body .= p("{value} plant", "{value} plants", $eSlice['youngPlants']);
								}

								if($eSeries->isTargeted()) {
									$body .= '&nbsp;*';
								}

								if($eVariety->exists() and $eSlice['seeds'] > 0 and $eVariety['numberPlantKilogram'] !== NULL) {
									$body .= '<small class="color-muted"> / '.\plant\VarietyUi::getPlantsWeight($eVariety, $eSlice['seeds']).'</small>';
								}

							} else {
								$body .= '?';
							}

						$body .= '</td>';
					}

					if($eAction['fqn'] !== ACTION_PLANTATION) {

						$body .= '<td class="planning-plant-value '.($eSeries->isTargeted() ? 'color-todo' : '').'">';

							if($eSlice['seeds'] > 0) {

								if($eAction['fqn'] === ACTION_SEMIS_PEPINIERE) {
									$body .= $eSlice['seeds'];
								} else {
									$body .= p("{value} graine", "{value} graines", $eSlice['seeds']);
								}

								if($eSeries->isTargeted()) {
									$body .= '&nbsp;*';
								}

								if($eVariety->exists() and $eSlice['seeds'] > 0 and $eVariety['weightSeed1000'] !== NULL) {
									$body .= '<small class="color-muted"> / '.\plant\VarietyUi::getSeedsWeight1000($eVariety, $eSlice['seeds']).'</small>';
								}

							} else {
								$body .= '?';
							}

						$body .= '</td>';
					}

					if($eAction['fqn'] === ACTION_SEMIS_PEPINIERE) {

						$body .= '<td class="planning-plant-value">';

							foreach($eTask['cTool?']() as $eTool) {

								if($eTool['routineValue']) {

									$body .= '<div>';
										$body .= (ceil($eSlice['youngPlants'] / $eTool['routineValue']['value'] * 10) / 10);
									$body .= '</div>';

								}

							}

						$body .= '</td>';

					}
				$body .= '</tr>';

			}

		}

		if($body === '') {
			return '';
		}

		$h = '<table class="table-unstyled planning-plant-list planning-plant-list-'.$eAction['fqn'].'" style="grid-column: span 3">';

			if($eAction['fqn'] === ACTION_SEMIS_PEPINIERE) {

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th></th>';
						$h .= '<th class="planning-plant-value">'.s("Plants").'</th>';
						$h .= '<th class="planning-plant-value">'.s("Semences").'</th>';
						$h .= '<th class="planning-plant-value">'.s("Plateaux").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

			}

			$h .= $body;

		$h .= '</table>';

		return $h;

	}

	private function getTaskDetails(\structure\Structure $eStructure, \series\Task $eTask): string {

		if(
			$eStructure->conf(\structure\Feature::class)['time'] === FALSE or
			$eTask['timeExpected'] <= 0
		) {
			return '';
		}

		$h = '<div class="tasks-planning-item-details">';
			$h .= '<div class="tasks-planning-item-more">';
				$h .= '<span>'.s("Travail estimé à {value}", \series\TaskUi::convertTime($eTask['timeExpected'])).'</span>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

}
?>
