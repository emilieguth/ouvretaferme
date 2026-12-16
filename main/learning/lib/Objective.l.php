<?php
namespace learning;

/**
 * Les objectifs d'une formation. Ils se construisent tous ensemble, depuis « Modifier la fiche
 * technique » ou la route de l'API (`Course::objectiveList`), et s'écrivent avec la formation, dans
 * sa transaction (`saveForCourse()`), sur le modèle des choix d'une question d'inscription
 * (`EnrollmentChoiceLib`).
 */
class ObjectiveLib extends ObjectiveCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['label'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['label'];
	}

	public static function getByCourse(Course $eCourse): \Collection {

		return Objective::model()
			->select(Objective::getSelection())
			->whereCourse($eCourse)
			->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Les objectifs de chaque formation, par formation puis dans l'ordre de la liste.
	 */
	public static function getByCourses(\Collection $cCourse): \Collection {

		if($cCourse->empty()) {
			return new \Collection();
		}

		return Objective::model()
			->select(Objective::getSelection())
			->whereCourse('IN', $cCourse)
			->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: ['course', 'id']);

	}

	/**
	 * La liste que l'éditeur propose à une formation qui n'a pas encore posé la sienne, d'après son
	 * texte (`readText()`). Elle reprend tout, au-delà du nombre d'objectifs permis comme d'un libellé
	 * trop long : le panneau les montre tels quels, et l'enregistrement les refuse comme toute saisie,
	 * plutôt que d'en perdre une part sans le dire.
	 */
	public static function getProposed(Course $eCourse): \Collection {

		$eCourse->expects(['objectives']);

		$cObjective = new \Collection();

		foreach(self::readText($eCourse['objectives'])['proposed'] as $label) {
			$cObjective[] = new Objective([
				'label' => $label
			]);
		}

		return $cObjective;

	}

	/**
	 * Ce que la proposition laisse du texte, une phrase par ligne : le panneau le montre sous la
	 * liste, pour que rien ne disparaisse à l'enregistrement sans que l'écran l'ait dit.
	 */
	public static function getLeftOut(Course $eCourse): array {

		$eCourse->expects(['objectives']);

		return self::readText($eCourse['objectives'])['left'];

	}

	/**
	 * Lit le texte des objectifs, bloc par bloc. S'il porte des puces, chaque puce est proposée, et
	 * les autres blocs (une phrase d'introduction, un paragraphe final) restent de côté, une ligne par
	 * phrase. Sans puce, chaque ligne est proposée, un paragraphe comme un retour à la ligne. Un texte
	 * écrit hors de l'éditeur, sans son `<main>`, se lit pareil ; un texte qui ne se lit pas du tout
	 * reste entier de côté.
	 *
	 * @return array{proposed: string[], left: string[]}
	 */
	private static function readText(?string $text): array {

		if($text === NULL) {
			return ['proposed' => [], 'left' => []];
		}

		// Les erreurs d'analyse se lisent par libxml : un `@` ne fait pas taire un avertissement que
		// le gestionnaire d'erreurs du cadriciel relève quand même.
		$errors = libxml_use_internal_errors(TRUE);

		$document = new \DOMDocument();
		$read = $document->loadXML('<text>'.$text.'</text>');

		libxml_clear_errors();
		libxml_use_internal_errors($errors);

		if($read === FALSE) {
			$left = self::clean([strip_tags($text)]);
			return ['proposed' => [], 'left' => $left];
		}

		$root = $document->getElementsByTagName('main')->item(0) ?? $document->documentElement;

		// La liste que rend `getElementsByTagName()` suit le document : remplacer pendant qu'on la
		// parcourt en sauterait un sur deux.
		foreach(iterator_to_array($document->getElementsByTagName('br')) as $node) {
			$node->parentNode->replaceChild($document->createTextNode("\n"), $node);
		}

		$items = [];
		$lines = [];

		foreach($root->childNodes as $node) {

			if(in_array($node->nodeName, ['ul', 'ol'])) {

				foreach($node->getElementsByTagName('li') as $item) {
					$items[] = $item->textContent;
				}

			} else {
				array_push($lines, ...explode("\n", $node->textContent));
			}

		}

		if($items === []) {
			return ['proposed' => self::clean($lines), 'left' => []];
		} else {
			return ['proposed' => self::clean($items), 'left' => self::clean($lines)];
		}

	}

	/**
	 * Les blancs resserrés, les lignes vides écartées.
	 */
	private static function clean(array $labels): array {

		$labels = array_map(fn(string $label) => trim(preg_replace('/\s+/u', ' ', $label)), $labels);

		return array_values(array_filter($labels, fn(string $label) => $label !== ''));

	}

	/**
	 * Construit la liste postée, un objectif par rang, dans l'ordre du formulaire, qui est celui de
	 * la poignée. Chaque rang porte `label[<rang>]` et, pour un objectif déjà enregistré, son id dans
	 * `id[<rang>]`. Un rang sans libellé est une ligne ajoutée puis laissée vide : il ne compte pas.
	 *
	 * Un id posté qui n'est pas un objectif de cette formation est un appel forgé, qui désignerait
	 * l'objectif d'une autre formation ; un id posté deux fois compterait deux objectifs pour un seul
	 * enregistré. L'écran ne poste ni l'un ni l'autre, un appel forgé le peut.
	 *
	 * Un objectif sur lequel un stagiaire a donné son niveau se retouche mais ne se retire pas : le
	 * niveau d'arrivée se compare au niveau de départ sur le même objectif. L'écran grise sa croix,
	 * l'API reçoit le refus.
	 */
	public static function buildForCourse(Course $eCourse, array $input): \Collection {

		$labels = $input['label'] ?? [];
		$ids = $input['id'] ?? [];

		if(
			is_array($labels) === FALSE or
			is_array($ids) === FALSE
		) {
			Course::fail('objectiveList.check');
			return new \Collection();
		}

		$cObjectiveExisting = self::getByCourse($eCourse);

		$cObjective = new \Collection();
		$idsBuilt = [];
		$position = 0;

		foreach($labels as $index => $label) {

			if($label === NULL or $label === '') {
				continue;
			}

			$id = (int)($ids[$index] ?? 0);

			if($id === 0) {
				$eObjective = new Objective(['course' => $eCourse]);
				$properties = self::getPropertiesCreate();
			} else if(
				$cObjectiveExisting->offsetExists($id) and
				in_array($id, $idsBuilt, TRUE) === FALSE
			) {
				$eObjective = $cObjectiveExisting[$id];
				$properties = self::getPropertiesUpdate();
				$idsBuilt[] = $id;
			} else {
				Course::fail('objectiveList.check');
				return new \Collection();
			}

			$eObjective->buildIndex($properties, $input, $index);

			$eObjective['position'] = $position++;

			$cObjective[] = $eObjective;

		}

		if($cObjective->count() > Objective::MAX) {
			Course::fail('objectiveList.max');
		}

		$cObjectiveRemoved = $cObjectiveExisting->find(fn(Objective $eObjective) => in_array($eObjective['id'], $idsBuilt, TRUE) === FALSE);

		if(ObjectiveAnswerLib::countByObjectives($cObjectiveRemoved) !== []) {
			Course::fail('objectiveList.answered');
		}

		return $cObjective;

	}

	/**
	 * Écrit la liste construite : un objectif enregistré se met à jour, un objectif neuf se crée, et
	 * un objectif enregistré qui n'a pas été reposté part. Appelé par `CourseLib::update()`, qui tient
	 * la transaction et date la première liste posée (`objectivesListedAt`).
	 */
	public static function saveForCourse(Course $eCourse, \Collection $cObjective): void {

		$cObjectiveExisting = Objective::model()
			->select('id')
			->whereCourse($eCourse)
			->getCollection(index: 'id');

		foreach($cObjective as $eObjective) {

			$eObjective['course'] = $eCourse;

			if($eObjective->exists()) {
				self::update($eObjective, ['label', 'position']);
				$cObjectiveExisting->offsetUnset($eObjective['id']);
			} else {
				self::create($eObjective);
			}

		}

		// Relu dans la transaction : un niveau donné entre la construction de la liste et son écriture
		// garde son objectif, que `buildForCourse()` aurait refusé de retirer.
		$answered = array_keys(ObjectiveAnswerLib::countByObjectives($cObjectiveExisting));

		foreach($cObjectiveExisting as $eObjectiveRemoved) {

			if(in_array($eObjectiveRemoved['id'], $answered, TRUE) === FALSE) {
				self::delete($eObjectiveRemoved);
			}

		}

	}

	public static function deleteByCourse(Course $eCourse): void {

		$cObjective = Objective::model()
			->select('id')
			->whereCourse($eCourse)
			->getCollection();

		foreach($cObjective as $eObjective) {
			self::delete($eObjective);
		}

	}

}
?>
