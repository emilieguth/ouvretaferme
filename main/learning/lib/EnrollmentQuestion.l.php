<?php
namespace learning;

/**
 * Les questions qu'un réseau pose à l'inscription à ses formations ou dans leur questionnaire de
 * satisfaction, et celles qu'une de ses formations ajoute. Une question s'écrit toujours avec ses
 * choix, dans une seule transaction (`create()`, `update()`), comme une question de quiz
 * (`QuestionLib`).
 *
 * Deux portées, chacune rangée pour elle-même et par usage : les questions du réseau (`course` vide),
 * à la poignée sur leur page, et celles d'une formation, dans leur ordre d'ajout, posées après celles
 * du réseau (`getByCourse()`, `getSurveyByCourse()`). Chaque lecture d'une portée prend l'usage en
 * paramètre, sans défaut : une lecture qui l'oublierait poserait une question de satisfaction à
 * l'inscription.
 */
class EnrollmentQuestionLib extends EnrollmentQuestionCrud {

	/**
	 * Une remplaçante prend le type de la question qu'elle remplace (`getReplacementElement()`) et ne
	 * le construit pas.
	 *
	 * `ModulePage` lie la closure rendue à la page (`Closure::call()`), où `self` ne désigne plus ce
	 * Lib : la méthode privée y entre en callable, créé ici.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): \Closure {

		$getProperties = self::getPropertiesByKind(...);

		return fn(EnrollmentQuestion $e) => $e->isReplacement()
			? ['replaces', ...$getProperties($e, withType: FALSE)]
			: $getProperties($e, withType: TRUE);

	}

	/**
	 * Le type d'une question répondue est figé : une date de naissance ne devient jamais un oui ou
	 * non. Il ne se construit pas, et une valeur postée à la main ne s'écrit pas. Celui d'une
	 * remplaçante reste celui de la question du réseau, que le questionnaire compare d'une formation à
	 * l'autre.
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {

		$getProperties = self::getPropertiesByKind(...);

		return fn(EnrollmentQuestion $e) => $getProperties($e, withType: ($e['answered'] === FALSE and $e->isReplacement() === FALSE));

	}

	/**
	 * Le type se construit avant ce qui en dépend : les bouts d'une échelle ne se demandent qu'à elle.
	 */
	private static function getPropertiesByKind(EnrollmentQuestion $e, bool $withType): array {

		$e->expects(['kind']);

		$properties = ['label'];

		if($withType) {
			$properties[] = 'type';
		}

		if($e->isSurvey()) {
			array_push($properties, 'scaleLow', 'scaleHigh', 'other');
		}

		$properties[] = 'required';

		return $properties;

	}

	/**
	 * Les questions actives du réseau dans un usage, sans celles de ses formations, dans l'ordre du réseau.
	 */
	public static function getByCommunity(\structure\Structure $eStructureCommunity, string $kind): \Collection {

		return EnrollmentQuestion::model()
			->select(EnrollmentQuestion::getSelection())
			->whereCommunity($eStructureCommunity)
			->whereCourse(NULL)
			->whereKind($kind)
			->whereStatus(EnrollmentQuestion::ACTIVE)
			->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Les questions actives propres à une formation dans un usage, dans leur ordre d'ajout, sans ses
	 * remplaçantes, qui se posent à la place d'une question du réseau (`getReplacementsByCourse()`).
	 */
	public static function getByCourseOnly(Course $eCourse, string $kind): \Collection {

		return EnrollmentQuestion::model()
			->select(EnrollmentQuestion::getSelection())
			->whereCourse($eCourse)
			->whereKind($kind)
			->whereReplaces(NULL)
			->whereStatus(EnrollmentQuestion::ACTIVE)
			->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Les remplaçantes actives d'une formation, indexées par la question du réseau qu'elles remplacent :
	 * il n'y en a qu'une par question (`acceptReplace()`). Seul un questionnaire en porte.
	 */
	public static function getReplacementsByCourse(Course $eCourse): \Collection {

		$cEnrollmentQuestion = EnrollmentQuestion::model()
			->select(EnrollmentQuestion::getSelection())
			->whereCourse($eCourse)
			->whereKind(EnrollmentQuestion::SURVEY)
			->whereReplaces('!=', NULL)
			->whereStatus(EnrollmentQuestion::ACTIVE)
			->getCollection();

		$cEnrollmentQuestionReplacement = new \Collection();

		foreach($cEnrollmentQuestion as $eEnrollmentQuestion) {
			$cEnrollmentQuestionReplacement[$eEnrollmentQuestion['replaces']['id']] = $eEnrollmentQuestion;
		}

		return $cEnrollmentQuestionReplacement;

	}

	/**
	 * Toutes les questions actives propres à une formation, des deux usages, remplaçantes comprises :
	 * ce que sa copie reprend (`CourseLib::copy()`).
	 */
	public static function getByCourseForCopy(Course $eCourse): \Collection {

		return EnrollmentQuestion::model()
			->select(EnrollmentQuestion::getSelection())
			->whereCourse($eCourse)
			->whereStatus(EnrollmentQuestion::ACTIVE)
			->sort(['kind' => SORT_ASC, 'position' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Les questions posées à l'inscription à une formation : celles de son réseau qu'elle n'écarte
	 * pas, puis les siennes. Aucune hors d'un réseau, ni sur une formation dont les inscriptions se
	 * font chez l'organisme, qui ne reçoit pas d'inscription ici.
	 */
	public static function getByCourse(Course $eCourse): \Collection {

		$eCourse->expects(['community', 'externalOnly']);

		if(
			$eCourse->isNetwork() === FALSE or
			$eCourse->isExternal()
		) {
			return new \Collection();
		}

		$excluded = EnrollmentQuestionExclusionLib::getQuestionsByCourse($eCourse);

		$cEnrollmentQuestion = self::getByCommunity($eCourse['community'], EnrollmentQuestion::ENROLLMENT)->find(fn(EnrollmentQuestion $eEnrollmentQuestion) => in_array($eEnrollmentQuestion['id'], $excluded) === FALSE);

		foreach(self::getByCourseOnly($eCourse, EnrollmentQuestion::ENROLLMENT) as $eEnrollmentQuestion) {
			$cEnrollmentQuestion[$eEnrollmentQuestion['id']] = $eEnrollmentQuestion;
		}

		return $cEnrollmentQuestion;

	}

	/**
	 * Les questions du questionnaire de satisfaction d'une formation : celles de son réseau qu'elle
	 * n'écarte pas, chacune remplacée à sa place par la question que la formation a écrite pour elle,
	 * puis les siennes. Aucune hors d'une formation qui se tient à des dates.
	 */
	public static function getSurveyByCourse(Course $eCourse): \Collection {

		$eCourse->expects(['community', 'type', 'externalOnly']);

		if($eCourse->acceptSurvey() === FALSE) {
			return new \Collection();
		}

		$excluded = EnrollmentQuestionExclusionLib::getQuestionsByCourse($eCourse);
		$cEnrollmentQuestionReplacement = self::getReplacementsByCourse($eCourse);

		$cEnrollmentQuestion = new \Collection();

		foreach(self::getByCommunity($eCourse['community'], EnrollmentQuestion::SURVEY) as $eEnrollmentQuestion) {

			if(in_array($eEnrollmentQuestion['id'], $excluded)) {
				continue;
			}

			if($cEnrollmentQuestionReplacement->offsetExists($eEnrollmentQuestion['id'])) {
				$eEnrollmentQuestion = $cEnrollmentQuestionReplacement[$eEnrollmentQuestion['id']];
			}

			$cEnrollmentQuestion[$eEnrollmentQuestion['id']] = $eEnrollmentQuestion;

		}

		foreach(self::getByCourseOnly($eCourse, EnrollmentQuestion::SURVEY) as $eEnrollmentQuestion) {
			$cEnrollmentQuestion[$eEnrollmentQuestion['id']] = $eEnrollmentQuestion;
		}

		return $cEnrollmentQuestion;

	}

	/**
	 * Les questions qu'une formation pose ou dont elle a reçu des réponses, supprimées ou écartées
	 * depuis comprises : les colonnes de son export. Dans l'ordre du formulaire, puis les autres.
	 */
	public static function getForExport(Course $eCourse, array $questionsAnswered): \Collection {

		$cEnrollmentQuestion = self::getByCourse($eCourse);

		$questionsMissing = array_diff($questionsAnswered, $cEnrollmentQuestion->getIds());

		if($questionsMissing !== []) {

			$cEnrollmentQuestionMissing = EnrollmentQuestion::model()
				->select(EnrollmentQuestion::getSelection())
				->whereId('IN', $questionsMissing)
				->sort(['course' => SORT_ASC, 'position' => SORT_ASC, 'id' => SORT_ASC])
				->getCollection(index: 'id');

			foreach($cEnrollmentQuestionMissing as $eEnrollmentQuestion) {
				$cEnrollmentQuestion[$eEnrollmentQuestion['id']] = $eEnrollmentQuestion;
			}

		}

		return $cEnrollmentQuestion;

	}

	/**
	 * Une question neuve du réseau, ou d'une de ses formations, dans un usage qu'elle garde : le réseau
	 * est celui de la formation, que la page a validée en écriture. Son type part vide, pour que le
	 * panneau n'en suggère aucun.
	 */
	public static function getCreateElement(\structure\Structure $eStructureCommunity, Course $eCourse, string $kind): EnrollmentQuestion {

		return new EnrollmentQuestion([
			'community' => $eStructureCommunity,
			'course' => $eCourse,
			'kind' => $kind,
			'replaces' => new EnrollmentQuestion(),
			'label' => NULL,
			'type' => NULL,
			'scaleLow' => NULL,
			'scaleHigh' => NULL,
			'other' => FALSE,
			'summary' => NULL,
			'required' => TRUE,
			'status' => EnrollmentQuestion::ACTIVE,
			'answered' => FALSE,
			'cEnrollmentChoice' => new \Collection(),
		]);

	}

	/**
	 * La question qu'une formation écrit à la place d'une question du réseau : elle en part, son type
	 * compris, qui ne change pas, et ses choix deviennent les siens. `replaces` se construit ensuite,
	 * ce qui contrôle la question remplacée (`EnrollmentQuestion::properties()`).
	 */
	public static function getReplacementElement(Course $eCourse, EnrollmentQuestion $eEnrollmentQuestionReplaced): EnrollmentQuestion {

		$eEnrollmentQuestionReplaced->expects(['kind', 'label', 'type', 'scaleLow', 'scaleHigh', 'other', 'required', 'cEnrollmentChoice']);

		$e = self::getCreateElement($eCourse['community'], $eCourse, $eEnrollmentQuestionReplaced['kind']);

		$e->merge([
			'replaces' => $eEnrollmentQuestionReplaced,
			'label' => $eEnrollmentQuestionReplaced['label'],
			'type' => $eEnrollmentQuestionReplaced['type'],
			'scaleLow' => $eEnrollmentQuestionReplaced['scaleLow'],
			'scaleHigh' => $eEnrollmentQuestionReplaced['scaleHigh'],
			'other' => $eEnrollmentQuestionReplaced['other'],
			'required' => $eEnrollmentQuestionReplaced['required'],
		]);

		foreach($eEnrollmentQuestionReplaced['cEnrollmentChoice'] as $eEnrollmentChoice) {
			$e['cEnrollmentChoice'][] = new EnrollmentChoice(['label' => $eEnrollmentChoice['label']]);
		}

		return $e;

	}

	/**
	 * Une formation ne remplace qu'une question active de son réseau, du même usage et du même type, et
	 * une seule fois : la question remplacée se relit, l'id posté n'en dit rien.
	 */
	public static function acceptReplace(EnrollmentQuestion $e, EnrollmentQuestion $eEnrollmentQuestionReplaced): bool {

		$e->expects(['community', 'course', 'kind', 'type']);

		if($e['course']->empty()) {
			return FALSE;
		}

		$eEnrollmentQuestionReplaced = EnrollmentQuestion::model()
			->select(['id', 'community', 'course', 'kind', 'type', 'status'])
			->whereId($eEnrollmentQuestionReplaced)
			->get();

		return (
			$eEnrollmentQuestionReplaced->notEmpty() and
			$eEnrollmentQuestionReplaced['community']->is($e['community']) and
			$eEnrollmentQuestionReplaced['course']->empty() and
			$eEnrollmentQuestionReplaced['kind'] === $e['kind'] and
			$eEnrollmentQuestionReplaced['type'] === $e['type'] and
			$eEnrollmentQuestionReplaced['status'] === EnrollmentQuestion::ACTIVE and
			new EnrollmentQuestionModel()
				->whereCourse($e['course'])
				->whereReplaces($eEnrollmentQuestionReplaced)
				->whereStatus(EnrollmentQuestion::ACTIVE)
				->exists() === FALSE
		);

	}

	/**
	 * Ce que la section des questions d'une formation lit, et le panneau qui choisit celles du réseau
	 * qu'elle pose : les questions actives du réseau (`cEnrollmentQuestionCommunity`), celles
	 * qu'elle écarte (`cEnrollmentQuestionExcluded`), les ids de celles qu'elle pose
	 * (`questionsPosed`) et ses propres questions (`cEnrollmentQuestionCourse`).
	 */
	public static function fillByCourse(Course $eCourse): void {

		$eCourse->expects(['community']);

		$cEnrollmentQuestionCommunity = self::getByCommunity($eCourse['community'], EnrollmentQuestion::ENROLLMENT);
		$questionsExcluded = EnrollmentQuestionExclusionLib::getQuestionsByCourse($eCourse);

		$eCourse['cEnrollmentQuestionCommunity'] = $cEnrollmentQuestionCommunity;
		$eCourse['cEnrollmentQuestionExcluded'] = $cEnrollmentQuestionCommunity->find(fn(EnrollmentQuestion $eEnrollmentQuestion) => in_array($eEnrollmentQuestion['id'], $questionsExcluded));
		$eCourse['questionsPosed'] = array_values(array_diff($cEnrollmentQuestionCommunity->getIds(), $questionsExcluded));
		$eCourse['cEnrollmentQuestionCourse'] = self::getByCourseOnly($eCourse, EnrollmentQuestion::ENROLLMENT);

	}

	/**
	 * Ce que la section du questionnaire d'une formation lit, et le panneau qui choisit celles du réseau
	 * qu'elle pose, sous les mêmes noms que `fillByCourse()` suivis de `Survey`, plus ses remplaçantes
	 * indexées par la question du réseau qu'elles remplacent (`cEnrollmentQuestionSurveyReplacement`).
	 */
	public static function fillSurveyByCourse(Course $eCourse): void {

		$eCourse->expects(['community']);

		$cEnrollmentQuestionCommunity = self::getByCommunity($eCourse['community'], EnrollmentQuestion::SURVEY);
		$questionsExcluded = EnrollmentQuestionExclusionLib::getQuestionsByCourse($eCourse);

		$eCourse['cEnrollmentQuestionSurveyCommunity'] = $cEnrollmentQuestionCommunity;
		$eCourse['cEnrollmentQuestionSurveyExcluded'] = $cEnrollmentQuestionCommunity->find(fn(EnrollmentQuestion $eEnrollmentQuestion) => in_array($eEnrollmentQuestion['id'], $questionsExcluded));
		$eCourse['questionsSurveyPosed'] = array_values(array_diff($cEnrollmentQuestionCommunity->getIds(), $questionsExcluded));
		$eCourse['cEnrollmentQuestionSurveyCourse'] = self::getByCourseOnly($eCourse, EnrollmentQuestion::SURVEY);
		$eCourse['cEnrollmentQuestionSurveyReplacement'] = self::getReplacementsByCourse($eCourse);

	}

	/**
	 * `answered` : une personne a répondu, ou le questionnaire est parti avec la question, et le type
	 * est figé. Une réponse au questionnaire porte sur la copie envoyée (`SurveyQuestion`).
	 */
	public static function fillAnswered(EnrollmentQuestion $e): void {

		$e['answered'] = $e->isSurvey()
			? SurveyQuestionLib::existsByQuestion($e)
			: EnrollmentAnswerLib::existsByQuestion($e);

	}

	/**
	 * Le nombre de questions actives de la portée d'une question dans son usage : son réseau, ou sa
	 * formation. Une remplaçante ne compte pas, elle prend la place d'une question du réseau.
	 */
	public static function countByScope(EnrollmentQuestion $e): int {

		$e->expects(['community', 'course', 'kind']);

		return new EnrollmentQuestionModel()
			->whereCommunity($e['community'])
			->whereCourse($e['course']->empty() ? NULL : $e['course'])
			->whereKind($e['kind'])
			->whereReplaces(NULL)
			->whereStatus(EnrollmentQuestion::ACTIVE)
			->count();

	}

	/**
	 * La question se range en dernier dans sa portée, et ses choix, déjà construits et contrôlés par
	 * `EnrollmentChoiceLib::buildForQuestion()`, s'écrivent avec elle. Le rang suit la plus grande
	 * position de la portée, supprimées comprises : une question supprimée garde la sienne, et un
	 * compte des seules actives rangerait la neuve avant des anciennes.
	 */
	public static function create(EnrollmentQuestion $e, \Collection $cEnrollmentChoice = new \Collection()): void {

		self::prepare($e);

		EnrollmentQuestion::model()->beginTransaction();

			$e['position'] = new EnrollmentQuestionModel()
				->whereCommunity($e['community'])
				->whereCourse($e['course']->empty() ? NULL : $e['course'])
				->whereKind($e['kind'])
				->getValue(new \Sql('IFNULL(MAX(position) + 1, 0)', 'int'));

			parent::create($e);

			EnrollmentChoiceLib::saveForQuestion($e, $cEnrollmentChoice);

		EnrollmentQuestion::model()->commit();

	}

	public static function update(EnrollmentQuestion $e, array $properties, \Collection $cEnrollmentChoice = new \Collection()): void {

		self::prepare($e);

		EnrollmentQuestion::model()->beginTransaction();

			parent::update($e, $properties);

			EnrollmentChoiceLib::saveForQuestion($e, $cEnrollmentChoice);

		EnrollmentQuestion::model()->commit();

	}

	/**
	 * Les bouts d'une échelle ne valent qu'à une échelle, « Autre » qu'au choix unique d'un
	 * questionnaire : le panneau garde leurs champs sous les autres types, pour qu'un aller et retour
	 * retrouve ce qui y était écrit, et ce qu'ils postent ne s'écrit pas.
	 */
	private static function prepare(EnrollmentQuestion $e): void {

		if($e->isSurvey() === FALSE) {
			return;
		}

		if($e->isScale() === FALSE) {
			$e['scaleLow'] = NULL;
			$e['scaleHigh'] = NULL;
		}

		if($e->acceptOther() === FALSE) {
			$e['other'] = FALSE;
		}

	}

	/**
	 * L'ordre des questions du réseau dans un usage, tel que la poignée l'a laissé : toutes ses
	 * questions actives, chacune une fois, sinon rien ne s'écrit. Un id d'un autre réseau, d'une
	 * formation ou de l'autre usage est un appel forgé, refusé comme un jeu incomplet.
	 */
	public static function updatePositions(\structure\Structure $eStructureCommunity, string $kind, array $ids): void {

		$cEnrollmentQuestion = EnrollmentQuestion::model()
			->select('id')
			->whereCommunity($eStructureCommunity)
			->whereCourse(NULL)
			->whereKind($kind)
			->whereStatus(EnrollmentQuestion::ACTIVE)
			->getCollection();

		$positions = array_flip(array_values($ids));

		if(
			count($ids) !== $cEnrollmentQuestion->count() or
			count($positions) !== count($ids) or
			array_diff($ids, $cEnrollmentQuestion->getIds()) !== []
		) {
			EnrollmentQuestion::fail('positionsIncomplete');
			return;
		}

		EnrollmentQuestion::model()->beginTransaction();

			foreach($cEnrollmentQuestion as $eEnrollmentQuestion) {

				$eEnrollmentQuestion['position'] = $positions[$eEnrollmentQuestion['id']];

				EnrollmentQuestion::model()
					->select('position')
					->update($eEnrollmentQuestion);

			}

		EnrollmentQuestion::model()->commit();

	}

	/**
	 * Une question supprimée n'est plus posée, et ses réponses restent lisibles sur les inscriptions et
	 * dans l'export, sous le libellé du jour où elles ont été données : elle passe à `DELETED`. Une
	 * question du réseau emporte les remplaçantes que ses formations ont écrites pour elle. Supprimer
	 * une remplaçante rend à sa formation la question du réseau.
	 */
	public static function delete(EnrollmentQuestion $e): void {

		$e->expects(['course']);

		EnrollmentQuestion::model()->beginTransaction();

			$e['status'] = EnrollmentQuestion::DELETED;

			parent::update($e, ['status']);

			if($e['course']->empty()) {

				$cEnrollmentQuestionReplacement = EnrollmentQuestion::model()
					->select(['id', 'status'])
					->whereReplaces($e)
					->whereStatus(EnrollmentQuestion::ACTIVE)
					->getCollection();

				foreach($cEnrollmentQuestionReplacement as $eEnrollmentQuestionReplacement) {

					$eEnrollmentQuestionReplacement['status'] = EnrollmentQuestion::DELETED;

					parent::update($eEnrollmentQuestionReplacement, ['status']);

				}

			}

		EnrollmentQuestion::model()->commit();

	}

	/**
	 * Les questions et les exclusions d'une formation qu'on supprime, avec les réponses à ses propres
	 * questions, dans la transaction de `CourseLib::delete()`. Les inscriptions de la formation sont
	 * déjà parties, avec leurs réponses.
	 */
	public static function deleteByCourse(Course $eCourse): void {

		EnrollmentQuestionExclusionLib::deleteByCourse($eCourse);

		$cEnrollmentQuestion = EnrollmentQuestion::model()
			->select('id')
			->whereCourse($eCourse)
			->getCollection();

		foreach($cEnrollmentQuestion as $eEnrollmentQuestion) {

			EnrollmentAnswerLib::deleteByQuestion($eEnrollmentQuestion);
			EnrollmentChoiceLib::deleteByQuestion($eEnrollmentQuestion);

			parent::delete($eEnrollmentQuestion);

		}

	}

}
?>
