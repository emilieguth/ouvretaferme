<?php
namespace learning;

/**
 * La réponse à une question du questionnaire d'une date (`SurveyQuestion`), dans une réponse au
 * questionnaire (`SurveyResponse`).
 */
class SurveyAnswer extends SurveyAnswerElement {

	/**
	 * Les libellés copiés d'une réponse à choix multiples, comme à l'inscription (`EnrollmentAnswer::SEPARATOR`).
	 */
	const SEPARATOR = "\n";

	/**
	 * Ce que poste et range « Autre » d'un choix unique : les choix se postent par leur rang, des
	 * chiffres, que ce mot ne peut pas être. La précision va dans `other`.
	 */
	const OTHER = 'other';

	/**
	 * Comme la réponse qui la porte (`SurveyResponse::canRead()`).
	 */
	public function canRead(): bool {
		return FALSE;
	}

	/**
	 * La valeur postée dépend du type de la question copiée, que `SurveyAnswerLib::buildByQuestions()`
	 * a posée sur l'élément : chaque étape ne juge que le sien et laisse passer les autres. Un choix se
	 * poste par son rang dans la copie, et s'écrit par son libellé copié. Elles tournent avant la
	 * conversion, où la valeur est encore celle du formulaire, un tableau pour des choix multiples.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('value')
			->required()
			->addBeforeCast('scale', fn(mixed $value): bool => (
				$this['question']['type'] !== SurveyQuestion::SCALE or
				in_array($value, ['1', '2', '3', '4', '5'], TRUE)
			))
			->addBeforeCast('choice', function(mixed &$value): bool {

				$type = $this['question']['type'];

				if(in_array($type, [SurveyQuestion::SINGLE, SurveyQuestion::MULTIPLE], TRUE) === FALSE) {
					return TRUE;
				}

				if(
					$type === SurveyQuestion::SINGLE and
					$value === SurveyAnswer::OTHER
				) {
					return $this['question']['other'];
				}

				$labels = $this['question']['choices'];
				$positions = match($type) {
					SurveyQuestion::SINGLE => is_string($value) ? [$value] : NULL,
					SurveyQuestion::MULTIPLE => is_array($value) ? array_values(array_unique($value)) : NULL,
				};

				if(
					$positions === NULL or
					$positions === []
				) {
					return FALSE;
				}

				$values = [];

				foreach($positions as $position) {

					if(
						is_string($position) === FALSE or
						ctype_digit($position) === FALSE or
						array_key_exists((int)$position, $labels) === FALSE
					) {
						return FALSE;
					}

					$values[(int)$position] = $labels[(int)$position];

				}

				ksort($values);

				$value = implode(SurveyAnswer::SEPARATOR, $values);

				return TRUE;

			});

		// La précision ne s'écrit qu'avec « Autre », et le lui demande. Elle juge le choix posté, et non
		// la valeur construite, que le refus d'un choix forgé laisse sans valeur.
		$l->property('other')
			->addBeforeCast('other', function(mixed &$value, \PropertyList $l): bool {

				if(($l->input['value'] ?? NULL) !== SurveyAnswer::OTHER) {
					$value = NULL;
					return TRUE;
				}

				return (
					is_string($value) and
					trim($value) !== ''
				);

			});

	}

}
?>
