<?php
namespace learning;

/**
 * Les réponses d'une personne au questionnaire d'une date, qui ne la nomment pas : ni inscription, ni
 * heure. L'inscription retient seulement qu'elle a répondu (`DateEnrollment::surveyAnswered`).
 */
class SurveyResponse extends SurveyResponseElement {

	/**
	 * Une réponse ne se lit jamais seule : la restitution de la date les compte ensemble, à partir d'un
	 * nombre de réponses qui ne désigne personne.
	 */
	public function canRead(): bool {
		return FALSE;
	}

}
?>
