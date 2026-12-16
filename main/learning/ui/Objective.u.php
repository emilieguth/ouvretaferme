<?php
namespace learning;

/**
 * La liste des objectifs dans « Modifier la fiche technique », rangée à la poignée comme les choix
 * d'une question d'inscription (`EnrollmentQuestionUi::getChoices()`). Une formation qui n'a pas
 * posé sa liste la reçoit remplie d'après son texte, et le dit sous le libellé.
 */
class ObjectiveUi {

	public function __construct() {
		\Asset::css('learning', 'learning.css');
		\Asset::js('learning', 'learning.js');
	}

	/**
	 * `cObjective` porte la liste posée, ou celle que la page propose d'après le texte, que
	 * `objectivesProposed` signale, et `objectivesLeft` ce que la proposition n'a pas repris du texte.
	 */
	public function getGroup(\util\FormUi $form, Course $eCourse): string {

		$eCourse->expects(['cObjective', 'objectivesProposed', 'objectivesLeft']);

		$cObjective = $eCourse['cObjective'];

		$label = CourseUi::p('objectives')->label;

		if($eCourse['objectivesProposed']) {
			$label .= '<div class="util-annotation">'.s("Repris de votre texte").'</div>';
		}

		$h = '<div class="util-table util-table-bordered learning-table-objective" '.\main\FormRowsUi::getAttributes().'>';

			$index = 0;

			foreach($cObjective as $eObjective) {
				$h .= $this->getRow($form, $eObjective, (string)$index++);
			}

		$h .= '</div>';

		$h .= \main\FormRowsUi::getAdd('#learning-objective-template', $index, Objective::MAX, s("Ajouter un objectif"));

		$h .= $this->getLeftOut($eCourse['objectivesLeft']);

		$h .= $form->hidden('objectiveList[posted]', 1);
		// Le gabarit d'une ligne neuve se pose hors du groupe, dont le libellé viserait sinon son champ.
		return $form->group($label, $h, ['data-wrapper' => 'objectiveList']).
			'<template id="learning-objective-template">'.$this->getRow($form, new Objective(['label' => NULL]), '{index}').'</template>';

	}

	/**
	 * Le texte que la proposition laisse de côté, en lecture seule sous la liste : il disparaitrait
	 * sinon à l'enregistrement sans que l'écran l'ait montré. Chaque phrase passe dans la liste d'un
	 * geste.
	 */
	protected function getLeftOut(array $left): string {

		if($left === []) {
			return '';
		}

		$h = '<div class="mt-1 mb-1" data-learning-objective-left>';
			$h .= '<div class="util-annotation">'.s("Pas repris dans la liste").'</div>';

			foreach($left as $label) {
				$h .= '<div class="learning-objective-left-item">';
					$h .= '<span>'.encode($label).'</span>';
					$h .= '<a onclick="LearningObjective.take(this)" data-label="'.encode($label).'" class="btn btn-outline-primary btn-sm">'.\Asset::icon('plus-circle').' '.s("Ajouter à la liste").'</a>';
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le libellé passe à la ligne dans son champ plutôt que de s'y couper, au téléphone comme au
	 * bureau. Chaque champ porte un id tiré du rang : `FormUi` en tirerait un au hasard, que le modèle
	 * recopierait tel quel à chaque objectif ajouté.
	 */
	protected function getRow(\util\FormUi $form, Objective $eObjective, string $index): string {

		$h = '<div class="util-table-row" data-form-row>';

			$h .= '<div>'.\main\DesignUi::getDragHandle().'</div>';

			$h .= '<div data-wrapper="label['.$index.']">';
				$h .= $form->hidden('objectiveList[id]['.$index.']', $eObjective->exists() ? $eObjective['id'] : NULL, ['id' => 'learning-objective-'.$index.'-id']);
				$h .= $form->textarea('objectiveList[label]['.$index.']', $eObjective['label'], [
					'id' => 'learning-objective-'.$index.'-label',
					'class' => 'learning-objective-label',
					'rows' => 1,
					'onkeydown' => 'LearningObjective.keydown(event)',
					'oninput' => 'LearningObjective.size(this)',
					'onrender' => 'LearningObjective.size(this)'
				]);

				// Un objectif répondu se retouche mais ne se retire pas (`Course::objectiveList.answered`) :
				// la raison se lit sous le libellé, au doigt comme à la souris, et la croix reste neutre.
				$answered = (
					$eObjective->exists() and
					$eObjective['answers'] > 0
				);

				if($answered) {
					$h .= '<div class="util-annotation">'.p("{value} stagiaire a répondu", "{value} stagiaires ont répondu", $eObjective['answers']).'</div>';
				}
			$h .= '</div>';

			$h .= '<div>';
				if($answered) {
					$h .= '<a class="btn btn-only-icon btn-sm btn-outline-secondary disabled">'.\Asset::icon('x-lg').'<span class="util-icon-name">'.s("Retirer l'objectif").'</span></a>';
				} else {
					$h .= '<a onclick="MainFormRows.remove(this)" class="btn btn-only-icon btn-sm btn-outline-danger">'.\Asset::icon('x-lg').'</a>';
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

}
?>
