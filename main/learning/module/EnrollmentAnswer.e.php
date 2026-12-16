<?php
namespace learning;

/**
 * La réponse d'une personne à une question d'inscription, sur son inscription à une date
 * (`dateEnrollment`) ou à une formation en ligne (`enrollment`). Elle garde le libellé de la question
 * du jour où elle a été donnée, et sa valeur s'écrit selon le type de la question, qui ne change
 * plus une fois répondue (`EnrollmentQuestionLib::getPropertiesUpdate()`).
 */
class EnrollmentAnswer extends EnrollmentAnswerElement {

	/**
	 * Une réponse se lit par l'équipe du réseau qui pose la question, comme son inscription.
	 */
	public function canRead(): bool {

		$this->expects(['question']);

		return $this['question']->canRead();

	}

	/**
	 * Les libellés copiés d'une réponse à choix multiples : un libellé de choix est un `text8`, qui ne
	 * porte jamais de saut de ligne.
	 */
	const SEPARATOR = "\n";

	/**
	 * La valeur telle qu'elle se lit : la date à la française, les choix séparés par une virgule,
	 * oui ou non, cochée. Une valeur vidée par l'anonymisation de la dev se lit comme une case vide, quel que
	 * soit le type. Non échappée.
	 */
	public function getValues(): array {

		$this->expects(['question' => ['type'], 'value']);

		if($this['value'] === '') {
			return [];
		}

		return match($this['question']['type']) {
			EnrollmentQuestion::MULTIPLE => explode(EnrollmentAnswer::SEPARATOR, $this['value']),
			EnrollmentQuestion::TEXT, EnrollmentQuestion::DATE, EnrollmentQuestion::SINGLE, EnrollmentQuestion::YES_NO, EnrollmentQuestion::CHECK => [$this['value']],
		};

	}

	/**
	 * La valeur postée dépend du type de la question, que `EnrollmentAnswerLib::buildByQuestions()`
	 * a posée sur l'élément avec ses choix : chaque étape ne juge que le sien et laisse passer les
	 * autres. Elles tournent avant la conversion, où la valeur est encore celle du formulaire, un
	 * tableau pour des choix multiples, et la ramènent à la chaîne que la colonne range.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('value')
			->required()
			->addBeforeCast('date', function(mixed &$value): bool {

				if($this['question']['type'] !== EnrollmentQuestion::DATE) {
					return TRUE;
				}

				return (
					is_string($value) and
					preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $value) === 1 and
					\util\DateLib::isValid($value)
				);

			})
			->addBeforeCast('choice', function(mixed &$value): bool {

				if($this['question']->hasChoices() === FALSE) {
					return TRUE;
				}

				$labels = $this['question']['cEnrollmentChoice']->getColumn('label');
				$values = match($this['question']['type']) {
					EnrollmentQuestion::SINGLE => is_string($value) ? [$value] : NULL,
					EnrollmentQuestion::MULTIPLE => is_array($value) ? array_values(array_unique($value)) : NULL,
				};

				if(
					$values === NULL or
					$values === [] or
					array_diff($values, $labels) !== []
				) {
					return FALSE;
				}

				$value = implode(EnrollmentAnswer::SEPARATOR, array_values(array_intersect($labels, $values)));

				return TRUE;

			})
			->addBeforeCast('yesNo', fn(mixed $value): bool => (
				$this['question']['type'] !== EnrollmentQuestion::YES_NO or
				in_array($value, ['0', '1'], TRUE)
			))
			->addBeforeCast('checked', fn(mixed $value): bool => (
				$this['question']['type'] !== EnrollmentQuestion::CHECK or
				$value === '1'
			));

	}

}
?>
