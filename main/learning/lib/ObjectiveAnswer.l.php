<?php
namespace learning;

/**
 * Le niveau de départ d'une personne, objectif par objectif, sur son inscription à une date. Il se
 * construit avec l'inscription (`buildBefore()`, par la pseudo-propriété `levels`) et s'écrit dans
 * sa transaction, ou se rattrape par la page de l'inscription jusqu'au début de la date
 * (`updateBefore()`). Une formation sans objectifs listés n'a pas de grille.
 */
class ObjectiveAnswerLib extends ObjectiveAnswerCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['rating'];
	}

	/**
	 * Un niveau par objectif de la formation, lu par le serveur et jamais d'après les clés postées : un
	 * index forgé ne désigne aucun objectif. Le champ de chaque objectif se nomme `rating[<objectif>]`
	 * (`buildIndex()`), et un objectif laissé sans niveau ne s'écrit pas : la grille est facultative.
	 */
	public static function buildBefore(\Collection $cObjective, array $input): \Collection {

		$ratings = $input['rating'] ?? [];

		if(is_array($ratings) === FALSE) {
			$ratings = [];
		}

		$cObjectiveAnswer = new \Collection();

		foreach($cObjective as $eObjective) {

			$rating = $ratings[$eObjective['id']] ?? NULL;

			if($rating === NULL or $rating === '') {
				continue;
			}

			$eObjectiveAnswer = new ObjectiveAnswer([
				'objective' => $eObjective,
				'moment' => ObjectiveAnswer::BEFORE,
				'label' => $eObjective['label'],
			]);

			$eObjectiveAnswer->buildIndex(self::getPropertiesCreate(), ['rating' => $ratings], $eObjective['id']);

			$cObjectiveAnswer[$eObjective['id']] = $eObjectiveAnswer;

		}

		return $cObjectiveAnswer;

	}

	/**
	 * Le niveau de départ d'une inscription, par objectif.
	 */
	public static function getBeforeByDateEnrollment(DateEnrollment $eDateEnrollment): \Collection {

		return ObjectiveAnswer::model()
			->select(ObjectiveAnswer::getSelection())
			->whereDateEnrollment($eDateEnrollment)
			->whereMoment(ObjectiveAnswer::BEFORE)
			->getCollection(index: 'objective');

	}

	/**
	 * La liste des inscrits d'une date et son export : les objectifs de la formation sur la date
	 * (`cObjective`), qui ouvrent la colonne et les colonnes de l'export, et le niveau de départ de
	 * chaque ligne.
	 */
	public static function fillDate(Date $eDate, \Collection $cDateEnrollment): void {

		$eDate['cObjective'] = ObjectiveLib::getByCourse($eDate['course']);

		self::fillBefore($cDateEnrollment);

	}

	/**
	 * Pose sur chaque inscription son niveau de départ (`cObjectiveAnswerBefore`), indexé par
	 * objectif, en une requête pour toute la liste.
	 */
	public static function fillBefore(\Collection $cDateEnrollment): void {

		$cObjectiveAnswer = $cDateEnrollment->empty() ? new \Collection() : ObjectiveAnswer::model()
			->select(['dateEnrollment', 'objective', 'rating', 'label', 'createdAt'])
			->whereDateEnrollment('IN', $cDateEnrollment->getIds())
			->whereMoment(ObjectiveAnswer::BEFORE)
			->getCollection(index: ['dateEnrollment', 'objective']);

		foreach($cDateEnrollment as $eDateEnrollment) {
			$eDateEnrollment['cObjectiveAnswerBefore'] = $cObjectiveAnswer->offsetExists($eDateEnrollment['id']) ? $cObjectiveAnswer[$eDateEnrollment['id']] : new \Collection();
		}

	}

	/**
	 * Le nombre de stagiaires qui ont répondu sur chaque objectif, tous moments confondus, par id
	 * d'objectif. Un objectif sans réponse n'y figure pas.
	 */
	public static function countByObjectives(\Collection $cObjective): array {

		if($cObjective->empty()) {
			return [];
		}

		return ObjectiveAnswer::model()
			->select([
				'objective',
				'answers' => new \Sql('COUNT(DISTINCT dateEnrollment)', 'int')
			])
			->whereObjective('IN', $cObjective->getIds())
			->group('objective')
			->getCollection(index: 'objective')
			->makeArray(fn(ObjectiveAnswer $eObjectiveAnswer) => $eObjectiveAnswer['answers'], preserveKeys: TRUE);

	}

	/**
	 * Pose sur chaque objectif de la liste le nombre de stagiaires qui y ont répondu (`answers`), que
	 * le panneau de la fiche technique lit pour griser la croix. Un objectif proposé d'après le texte
	 * n'a pas encore de réponse.
	 */
	public static function fillAnswers(\Collection $cObjective): void {

		$answers = self::countByObjectives($cObjective->find(fn(Objective $eObjective) => $eObjective->exists()));

		foreach($cObjective as $eObjective) {
			$eObjective['answers'] = $eObjective->exists() ? ($answers[$eObjective['id']] ?? 0) : 0;
		}

	}

	/**
	 * Le niveau de départ d'une inscription, écrit dans la transaction de son écriture. Une ligne
	 * rouverte remplace celui de son inscription précédente, comme ses réponses aux questions.
	 */
	public static function createBefore(DateEnrollment $eDateEnrollment, \Collection $cObjectiveAnswer): void {

		self::deleteBefore($eDateEnrollment);

		foreach($cObjectiveAnswer as $eObjectiveAnswer) {

			$eObjectiveAnswer['dateEnrollment'] = $eDateEnrollment;

			self::create($eObjectiveAnswer);

		}

	}

	/**
	 * Le rattrapage par la page de l'inscription. L'état de la ligne et l'heure de début de la date se
	 * relisent sous verrou : une annulation ou un déplacement validés pendant l'envoi ferment la grille.
	 */
	public static function updateBefore(DateEnrollment $eDateEnrollment, \Collection $cObjectiveAnswer): void {

		ObjectiveAnswer::model()->beginTransaction();

			$eDateEnrollmentLocked = new DateEnrollmentModel()
				->select(['id', 'status', 'date' => ['startAt']])
				->whereId($eDateEnrollment)
				->getForUpdate();

			$eDateEnrollmentLocked['cObjective'] = $eDateEnrollment['cObjective'];

			if(
				$eDateEnrollmentLocked->empty() or
				$eDateEnrollmentLocked->acceptLevel() === FALSE
			) {
				ObjectiveAnswer::model()->commit();
				DateEnrollment::fail('levels.closed');
				return;
			}

			self::createBefore($eDateEnrollment, $cObjectiveAnswer);

		ObjectiveAnswer::model()->commit();

	}

	/**
	 * Au rattachement d'une ligne sans compte à la ligne du compte sur la même date, ou au déplacement
	 * d'une ligne sur une date où la personne en avait une autre : la ligne gardée garde ses réponses,
	 * et reçoit celles de la ligne écartée aux objectifs et moments qu'elle n'a pas, sans heurter
	 * `UNIQUE [dateEnrollment, objective, moment]`. Le reste part avec la ligne écartée.
	 */
	public static function moveDateEnrollment(DateEnrollment $eDateEnrollmentFrom, DateEnrollment $eDateEnrollmentTo): void {

		$kept = ObjectiveAnswer::model()
			->select(['objective', 'moment'])
			->whereDateEnrollment($eDateEnrollmentTo)
			->getCollection()
			->makeArray(fn(ObjectiveAnswer $eObjectiveAnswer) => $eObjectiveAnswer['objective']['id'].'-'.$eObjectiveAnswer['moment']);

		$cObjectiveAnswer = ObjectiveAnswer::model()
			->select(['id', 'objective', 'moment'])
			->whereDateEnrollment($eDateEnrollmentFrom)
			->getCollection();

		foreach($cObjectiveAnswer as $eObjectiveAnswer) {

			if(in_array($eObjectiveAnswer['objective']['id'].'-'.$eObjectiveAnswer['moment'], $kept, TRUE)) {
				self::delete($eObjectiveAnswer);
			} else {
				$eObjectiveAnswer['dateEnrollment'] = $eDateEnrollmentTo;
				self::update($eObjectiveAnswer, ['dateEnrollment']);
			}

		}

	}

	public static function deleteByDateEnrollment(DateEnrollment $eDateEnrollment): void {

		$cObjectiveAnswer = ObjectiveAnswer::model()
			->select('id')
			->whereDateEnrollment($eDateEnrollment)
			->getCollection();

		foreach($cObjectiveAnswer as $eObjectiveAnswer) {
			self::delete($eObjectiveAnswer);
		}

	}

	private static function deleteBefore(DateEnrollment $eDateEnrollment): void {

		$cObjectiveAnswer = ObjectiveAnswer::model()
			->select('id')
			->whereDateEnrollment($eDateEnrollment)
			->whereMoment(ObjectiveAnswer::BEFORE)
			->getCollection();

		foreach($cObjectiveAnswer as $eObjectiveAnswer) {
			self::delete($eObjectiveAnswer);
		}

	}

}
?>
