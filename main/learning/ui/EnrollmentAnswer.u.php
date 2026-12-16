<?php
namespace learning;

/**
 * Les réponses aux questions d'inscription d'un réseau : leurs champs dans le formulaire
 * d'inscription, et leur lecture dans le panneau d'une inscription et dans l'export.
 */
class EnrollmentAnswerUi {

	/**
	 * Un champ par question posée, nommé `value[<question>]` pour `EnrollmentAnswerLib::buildByQuestions()`,
	 * sous un `data-wrapper` du même nom, où se pose le refus de sa réponse.
	 */
	public function getFields(\util\FormUi $form, \Collection $cEnrollmentQuestion): string {

		$h = '';

		foreach($cEnrollmentQuestion as $eEnrollmentQuestion) {

			$name = 'value['.$eEnrollmentQuestion['id'].']';

			$label = encode($eEnrollmentQuestion['label']);

			if($eEnrollmentQuestion['required']) {
				$label .= \util\FormUi::asterisk();
			}

			// Une case porte son libellé à côté d'elle, comme les engagements. Le libellé est en flex
			// (.field-checkbox) : sans le span, le texte y deviendrait une colonne pleine largeur dès la
			// deuxième ligne, et l'astérisque partirait au bord droit au lieu de suivre le dernier mot.
			if($eEnrollmentQuestion['type'] === EnrollmentQuestion::CHECK) {
				$h .= $form->group(
					content: $form->checkbox($name, '1', [
						'callbackLabel' => fn(string $input): string => $input.'<span>'.$label.'</span>',
					]),
					attributes: ['data-wrapper' => $name]
				);
			} else {
				$h .= $form->group(
					$label,
					$this->getField($form, $eEnrollmentQuestion, $name),
					['data-wrapper' => $name]
				);
			}

		}

		return $h;

	}

	protected function getField(\util\FormUi $form, EnrollmentQuestion $eEnrollmentQuestion, string $name): string {

		$labels = $eEnrollmentQuestion['cEnrollmentChoice']->getColumn('label');
		$values = array_combine($labels, array_map(encode(...), $labels));

		return match($eEnrollmentQuestion['type']) {
			EnrollmentQuestion::TEXT => $form->text($name),
			EnrollmentQuestion::DATE => $form->date($name),
			EnrollmentQuestion::SINGLE => $form->radios($name, $values, attributes: [
				'required' => $eEnrollmentQuestion['required'],
			]),
			EnrollmentQuestion::MULTIPLE => $form->checkboxes($name.'[]', $values, attributes: [
				'all' => FALSE,
			]),
			EnrollmentQuestion::YES_NO => $form->yesNo($name, attributes: [
				'required' => $eEnrollmentQuestion['required'],
			]),
		};

	}

	/**
	 * La réponse telle qu'elle se lit, échappée : une ligne par choix d'une réponse à choix
	 * multiples, la date à la française, oui ou non, cochée. Une valeur vide se lit comme une case vide.
	 */
	public static function getValue(EnrollmentAnswer $eEnrollmentAnswer): string {

		return implode('<br/>', array_map(
			fn(string $value): string => encode(self::formatValue($eEnrollmentAnswer['question']['type'], $value)),
			$eEnrollmentAnswer->getValues()
		));

	}

	/**
	 * La même réponse dans une cellule d'export, non échappée : les choix multiples séparés par une
	 * virgule, oui ou non en toutes lettres.
	 */
	public static function getExportValue(EnrollmentAnswer $eEnrollmentAnswer): string {

		return implode(', ', array_map(
			fn(string $value): string => self::formatValue($eEnrollmentAnswer['question']['type'], $value),
			$eEnrollmentAnswer->getValues()
		));

	}

	/**
	 * Une colonne par question de l'export (`EnrollmentQuestionLib::getForExport()`), sous son
	 * libellé du jour, et pour chaque inscription sa réponse, vide si elle n'en a pas donné.
	 */
	public static function getExportHeader(\Collection $cEnrollmentQuestion): array {
		return $cEnrollmentQuestion->getColumn('label');
	}

	public static function getExportAnswers(\Collection $cEnrollmentQuestion, \Collection $cEnrollmentAnswer): array {

		return $cEnrollmentQuestion->makeArray(fn(EnrollmentQuestion $eEnrollmentQuestion) => $cEnrollmentAnswer->offsetExists($eEnrollmentQuestion['id'])
			? self::getExportValue($cEnrollmentAnswer[$eEnrollmentQuestion['id']])
			: '');

	}

	protected static function formatValue(string $type, string $value): string {

		return match($type) {
			EnrollmentQuestion::DATE => \util\DateUi::numeric($value, \util\DateUi::DATE),
			EnrollmentQuestion::YES_NO => ($value === '1') ? s("oui") : s("non"),
			EnrollmentQuestion::CHECK => s("cochée"),
			EnrollmentQuestion::TEXT, EnrollmentQuestion::SINGLE, EnrollmentQuestion::MULTIPLE => $value,
		};

	}

}
?>
