<?php
namespace learning;

/**
 * Les réponses aux questions du questionnaire d'une date. Elles se construisent avant la réponse qui
 * les porte (`buildByQuestions()`), et s'écrivent dans sa transaction (`SurveyResponseLib::create()`).
 */
class SurveyAnswerLib extends SurveyAnswerCrud {

	/**
	 * Une réponse par question copiée sur la date, lue par le serveur et jamais d'après les clés
	 * postées : un index forgé ne désigne aucune question. Le champ d'une question se nomme
	 * `survey[<question>]`, sa précision `surveyOther[<question>]`, deux noms que la page retire du
	 * journal des erreurs (`public.p.php`) ; une réponse facultative laissée vide ne s'écrit pas.
	 */
	public static function buildByQuestions(\Collection $cSurveyQuestion, array $input): \Collection {

		$values = $input['survey'] ?? [];
		$others = $input['surveyOther'] ?? [];

		if(is_array($values) === FALSE) {
			$values = [];
		}

		if(is_array($others) === FALSE) {
			$others = [];
		}

		$cSurveyAnswer = new \Collection();

		foreach($cSurveyQuestion as $eSurveyQuestion) {

			$value = $values[$eSurveyQuestion['id']] ?? NULL;

			if(
				$eSurveyQuestion['required'] === FALSE and
				($value === NULL or $value === '' or $value === [])
			) {
				continue;
			}

			$eSurveyAnswer = new SurveyAnswer([
				'question' => $eSurveyQuestion,
			]);

			$eSurveyAnswer->buildIndex(['value', 'other'], ['value' => $values, 'other' => $others], $eSurveyQuestion['id']);

			$cSurveyAnswer[$eSurveyQuestion['id']] = $eSurveyAnswer;

		}

		return $cSurveyAnswer;

	}

}
?>
