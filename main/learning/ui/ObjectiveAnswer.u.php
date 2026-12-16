<?php
namespace learning;

/**
 * Le niveau de départ d'une personne sur les objectifs de la formation : la grille du formulaire
 * d'inscription et de la page de l'inscription, et sa lecture dans la liste des inscrits et dans
 * l'export.
 */
class ObjectiveAnswerUi {

	/**
	 * L'échelle fixe de l'auto-évaluation, du plus faible au plus fort, la même pour toutes les
	 * formations : un réseau compare ainsi une date à l'autre.
	 */
	public static function getLevels(): array {

		return [
			1 => s("Je ne connais pas"),
			2 => s("Je connais sans savoir faire"),
			3 => s("Je sais faire seul·e"),
			4 => s("Je pourrais l'expliquer à quelqu'un"),
		];

	}

	/**
	 * Un groupe « Votre niveau de départ » dans le formulaire d'inscription, dont le champ est un bloc
	 * d'objectifs comme l'adresse postale (`getBlock()`). Sans objectifs listés, pas de grille.
	 */
	public function getBeforeGroup(\util\FormUi $form, \Collection $cObjective, \Collection $cObjectiveAnswer): string {

		if($cObjective->empty()) {
			return '';
		}

		return $form->group(s("Votre niveau de départ"), $this->getBlock($form, $cObjective, $cObjectiveAnswer), ['data-wrapper' => 'levels']);

	}

	/**
	 * La même grille sans libellé, sous le titre que la page de l'inscription lui donne.
	 */
	public function getBeforeFields(\util\FormUi $form, \Collection $cObjective, \Collection $cObjectiveAnswer): string {
		return $form->group(content: $this->getBlock($form, $cObjective, $cObjectiveAnswer), attributes: ['data-wrapper' => 'levels']);
	}

	/**
	 * Chaque objectif en gras, puis ses quatre crans l'un sous l'autre, comme les autres questions du
	 * formulaire, au bureau comme au téléphone. Aucun cran n'est exigé, et aucun « Aucun » ne se
	 * propose : un objectif laissé sans cran ne s'écrit pas. Le champ se nomme `rating[<objectif>]`
	 * pour `ObjectiveAnswerLib::buildBefore()`, sous un `data-wrapper` du même nom.
	 */
	protected function getBlock(\util\FormUi $form, \Collection $cObjective, \Collection $cObjectiveAnswer): string {

		$h = '<div class="form-control-block">';

			foreach($cObjective as $eObjective) {

				$name = 'rating['.$eObjective['id'].']';
				$selected = $cObjectiveAnswer->offsetExists($eObjective['id']) ? $cObjectiveAnswer[$eObjective['id']]['rating'] : NULL;

				$h .= $form->group(
					'<b>'.encode($eObjective['label']).'</b>',
					$form->radios($name, self::getLevels(), $selected, [
						'required' => TRUE,
					]),
					['data-wrapper' => $name],
					nested: TRUE
				);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une colonne par objectif de l'export, sous son libellé du jour.
	 */
	public static function getExportHeader(\Collection $cObjective): array {
		return $cObjective->makeArray(fn(Objective $eObjective) => s("Niveau de départ, {value}", $eObjective['label']));
	}

	/**
	 * Le libellé du cran choisi sur chaque objectif, vide sans réponse. Un objectif retouché depuis la
	 * réponse rend aussi le libellé auquel la personne a répondu.
	 */
	public static function getExportAnswers(\Collection $cObjective, \Collection $cObjectiveAnswer): array {

		$levels = self::getLevels();

		return $cObjective->makeArray(function(Objective $eObjective) use($cObjectiveAnswer, $levels) {

			if($cObjectiveAnswer->offsetExists($eObjective['id']) === FALSE) {
				return '';
			}

			$eObjectiveAnswer = $cObjectiveAnswer[$eObjective['id']];

			if($eObjectiveAnswer['label'] === $eObjective['label']) {
				return $levels[$eObjectiveAnswer['rating']];
			}

			return s("{level}, en réponse à « {label} »", ['level' => $levels[$eObjectiveAnswer['rating']], 'label' => $eObjectiveAnswer['label']]);

		});

	}

}
?>
