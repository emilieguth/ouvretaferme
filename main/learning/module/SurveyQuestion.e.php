<?php
namespace learning;

/**
 * Une question du questionnaire de satisfaction d'une date, copiée de sa question (`question`) à
 * l'envoi, avec son libellé, son type, ses choix et les bouts de son échelle : le questionnaire reste
 * celui du jour de l'envoi, et les réponses se lisent sous ce qui a été demandé.
 */
class SurveyQuestion extends SurveyQuestionElement {

	/**
	 * Une copie se lit par ceux qui écrivent sa question.
	 */
	public function canRead(): bool {

		$this->expects(['question']);

		return $this['question']->canRead();

	}

}
?>
