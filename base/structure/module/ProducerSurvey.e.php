<?php
namespace structure;

class ProducerSurvey extends ProducerSurveyElement {

	// Les réponses n'appartiennent qu'à leur auteur
	public function canRead(): bool {

		return (
			$this['user']->notEmpty() and
			$this['user']->is(\user\ConnectionLib::getOnline())
		);

	}

	// Une réponse est définitive : l'accueil cesse de proposer le questionnaire dès qu'elle est envoyée
	public function acceptUpdate(): bool {
		return ($this['answeredAt'] === NULL);
	}

	public static function properties(\PropertyList $l): void {

		// Un oui / non laissé sans réponse n'est pas un non : sans l'étape, le cast le ramènerait à FALSE
		$l->property('network')->required();

		$l->property('accounting')->required();

	}

}
?>
