<?php
namespace learning;

/**
 * Les choix d'une question d'inscription. Ils se construisent tous ensemble depuis le panneau de
 * la question (`buildForQuestion()`), et s'écrivent avec elle, dans sa transaction
 * (`saveForQuestion()`), sur le modèle des choix d'une question de quiz (`ChoiceLib`).
 */
class EnrollmentChoiceLib extends EnrollmentChoiceCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['label'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['label'];
	}

	/**
	 * Construit les choix postés avec une question à choix, un par rang, dans l'ordre du formulaire,
	 * qui est celui de la poignée. Chaque rang porte `label[<rang>]` et, pour un choix déjà
	 * enregistré, son id dans `id[<rang>]`. Une question sans choix n'en garde aucun : ceux qu'elle
	 * avait partent à l'enregistrement.
	 *
	 * Un id posté qui n'est pas un choix de cette question est un appel forgé : il désignerait le
	 * choix d'une autre question, qu'`update()` écrirait. Un id posté deux fois compterait deux choix
	 * pour un seul enregistré : la question passerait le plancher de choix, et `saveForQuestion()`
	 * supprimerait les autres. L'écran ne le poste jamais, un appel forgé le peut.
	 */
	public static function buildForQuestion(EnrollmentQuestion $eEnrollmentQuestion, array $input): \Collection {

		if($eEnrollmentQuestion->hasChoices() === FALSE) {
			return new \Collection();
		}

		$labels = $input['label'] ?? [];
		$ids = $input['id'] ?? [];

		if(
			is_array($labels) === FALSE or
			is_array($ids) === FALSE
		) {
			throw new \NotExpectedAction('Choices');
		}

		$cEnrollmentChoiceExisting = $eEnrollmentQuestion->exists() ? self::getByQuestion($eEnrollmentQuestion) : new \Collection();

		$cEnrollmentChoice = new \Collection();
		$idsBuilt = [];
		$position = 0;

		foreach(array_keys($labels) as $index) {

			$id = (int)($ids[$index] ?? 0);

			if(in_array($id, $idsBuilt, TRUE)) {
				EnrollmentQuestion::fail('choices.repeated');
				return $cEnrollmentChoice;
			}

			if($id === 0) {
				$eEnrollmentChoice = new EnrollmentChoice(['question' => $eEnrollmentQuestion]);
				$properties = self::getPropertiesCreate();
			} else if($cEnrollmentChoiceExisting->offsetExists($id)) {
				$eEnrollmentChoice = $cEnrollmentChoiceExisting[$id];
				$properties = self::getPropertiesUpdate();
				$idsBuilt[] = $id;
			} else {
				throw new \NotExpectedAction('Choice');
			}

			$eEnrollmentChoice->buildIndex($properties, $input, $index);

			$eEnrollmentChoice['position'] = $position++;

			$cEnrollmentChoice[] = $eEnrollmentChoice;

		}

		if(
			$cEnrollmentChoice->count() < EnrollmentQuestion::CHOICES_MIN or
			$cEnrollmentChoice->count() > EnrollmentQuestion::CHOICES_MAX
		) {
			EnrollmentQuestion::fail('choices.count');
		}

		return $cEnrollmentChoice;

	}

	public static function getByQuestion(EnrollmentQuestion $eEnrollmentQuestion): \Collection {

		return EnrollmentChoice::model()
			->select(EnrollmentChoice::getSelection())
			->whereQuestion($eEnrollmentQuestion)
			->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Écrit les choix d'une question, déjà construits et contrôlés : un choix enregistré se met à
	 * jour, un choix neuf se crée, et un choix enregistré qui n'a pas été reposté part. Les réponses
	 * qui le citaient gardent son libellé copié. Appelé par `EnrollmentQuestionLib::create()` et
	 * `update()`, qui tiennent la transaction.
	 */
	public static function saveForQuestion(EnrollmentQuestion $eEnrollmentQuestion, \Collection $cEnrollmentChoice): void {

		$cEnrollmentChoiceExisting = EnrollmentChoice::model()
			->select('id')
			->whereQuestion($eEnrollmentQuestion)
			->getCollection(index: 'id');

		foreach($cEnrollmentChoice as $eEnrollmentChoice) {

			$eEnrollmentChoice['question'] = $eEnrollmentQuestion;

			if($eEnrollmentChoice->exists()) {
				self::update($eEnrollmentChoice, ['label', 'position']);
				$cEnrollmentChoiceExisting->offsetUnset($eEnrollmentChoice['id']);
			} else {
				self::create($eEnrollmentChoice);
			}

		}

		foreach($cEnrollmentChoiceExisting as $eEnrollmentChoiceRemoved) {
			self::delete($eEnrollmentChoiceRemoved);
		}

	}

	public static function deleteByQuestion(EnrollmentQuestion $eEnrollmentQuestion): void {

		$cEnrollmentChoice = EnrollmentChoice::model()
			->select('id')
			->whereQuestion($eEnrollmentQuestion)
			->getCollection();

		foreach($cEnrollmentChoice as $eEnrollmentChoice) {
			self::delete($eEnrollmentChoice);
		}

	}

}
?>
