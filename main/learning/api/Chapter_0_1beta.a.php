<?php
namespace learning;

/**
 * Les modules des formations du groupe de la clé. Le groupe est gardé par
 * `Course_0_1betaApi::validateStructure()`, la formation d'un module par l'étape `Chapter::course.owned`,
 * qui cherche la formation postée parmi celles du groupe.
 *
 * Les leçons d'un module se listent et se rangent ici (`chapter/{id}/lessonList`,
 * `chapter/{id}/lessonsOrder`), pour la raison que donne `Course_0_1betaApi` de ses modules.
 */
class Chapter_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'learning';
	public string $scopeUsage = 'course';

	public function __construct() {

		$this->create('chapter');
		$this->read('chapter/{id}');
		$this->update('chapter/{id}');
		$this->delete('chapter/{id}');

		// Le contenu et la forme d'une leçon se lisent dans la liste à plat de ses blocs (`cBlockFlat`),
		// chargée pour toute la page de la liste en une requête, que `BlockLib::getReadableFromFlat()`
		// rebâtit en arbre (`Lesson_0_1betaApi`). `listBy()` ajoute cette sélection à la sienne et ne la
		// lit pas pour compter.
		$this->listBy('chapter/{id}/lessonList', fn(\ApiData $data) => new LessonModel()
			->select([
				'cBlockFlat' => \block\BlockLib::delegateByOwner(BlockOwnerLib::LESSON)
			])
			->whereChapter($data->e));

		$this->requestPut('chapter/{id}/lessonsOrder', [
			'ids' => new \ArrayValidator(new \FilterValidator('serial'))
		], function(\ApiData $data) {
			Course_0_1betaApi::updateOrder($data, $data->e, fn(array $ids) => LessonLib::updatePositions($data->e, $ids));
		});

		// `position` se lit et ne s'écrit pas en propriété : l'ordre du programme se change par la liste
		// entière, `course/{id}/chaptersOrder` (`Course_0_1betaApi::updateOrder()`).
		$this->element(
			'learning\Chapter',
			fn() => [
				'id', 'course', 'phase',
				'name', 'summary',
				'position'
			]
		);

	}

	/**
	 * Un module neuf se juge dans sa formation (`Chapter::canWrite()`) : la formation postée se construit avant
	 * le geste (`Course_0_1betaApi::buildParent()`), puis se remplace par celle de `cCourse`, que l'étape
	 * `course.owned` vient d'y trouver, avec le groupe que lit le droit.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if($routeInfo['id']) {
			return;
		}

		Course_0_1betaApi::buildParent($data, 'course');

		$data->e['course'] = $data->e['cCourse'][$data->e['course']['id']];

	}

	public function getNewModel(\ApiData $data): ChapterModel {

		Course_0_1betaApi::validateStructure($data);

		return new ChapterModel()
			->whereCourse('IN', new CourseModel()->select('id')->whereCommunity($data->eStructure)->getSql());

	}

	public function getNewElement(\ApiData $data): Chapter {

		Course_0_1betaApi::validateStructure($data);

		return new Chapter([
			'cCourse' => CourseLib::getByCommunity($data->eStructure),
			'cPhase' => PhaseLib::getByCommunity($data->eStructure)
		]);

	}

	/**
	 * `holdsProgram` et `holdsCompleted` se posent sur les modules de la collection que rend
	 * `ChapterLib::getByCourse()`, pas sur l'élément que l'API a chargé à part, et
	 * `Chapter::acceptDelete()` les lit sur celui-là.
	 * Seule la route `DELETE` appelle `acceptDelete()` : les autres ne chargent pas le programme.
	 *
	 * `cPhase` est la liste où l'étape `Chapter::phase.consistent` cherche la phase postée par un `PUT`.
	 */
	public function getById(\ApiData $data): Chapter {

		$eChapter = parent::getById($data);

		if(\Route::getRequestMethod() === 'PUT') {
			$eChapter['cPhase'] = PhaseLib::getByCourse($eChapter['course']);
		}

		if(\Route::getRequestMethod() !== 'DELETE') {
			return $eChapter;
		}

		$cChapter = ChapterLib::getByCourse($eChapter['course']);
		ChapterLib::fillHolds($eChapter['course'], $cChapter);

		$eChapter['holdsProgram'] = $cChapter[$eChapter['id']]['holdsProgram'];
		$eChapter['holdsCompleted'] = $cChapter[$eChapter['id']]['holdsCompleted'];

		return $eChapter;

	}

}
?>
