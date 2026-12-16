<?php
namespace learning;

/**
 * Les leçons des formations du groupe de la clé. Le module d'une leçon est contrôlé par l'étape
 * `Lesson::chapter.owned`, qui le cherche dans `cChapter` et en déduit la formation.
 *
 * Une leçon ne change jamais de formation : en modification, `cChapter` ne porte que les modules de
 * la sienne, et un module d'une autre formation est refusé comme celui d'un autre groupe. La
 * progression de ses lecteurs, qui porte la formation, n'a donc jamais à suivre.
 *
 * `format` se lit et ne s'écrit pas : c'est la forme que donne le contenu de la leçon
 * (`LessonLib::getFormat()`), `video`, `steps`, `text` ou `empty`. Un PUT qui le nomme seul est
 * refusé (`property_unknown`), et un corps entier qui le porte le voit ignoré.
 *
 * `mandatory` dit si la leçon compte parmi celles qu'un lecteur doit avoir suivies pour que la
 * formation émette sa notification de fin (`ProgressLib::countMandatoryLeft()`). Aucun écran ne le
 * règle.
 */
class Lesson_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'learning';
	public string $scopeUsage = 'course';

	public function __construct() {

		$this->create('lesson');
		$this->read('lesson/{id}');
		$this->update('lesson/{id}');
		$this->delete('lesson/{id}');

		// Les questions du quiz, chacune avec ses choix, se rendent par la déclaration de
		// `Question_0_1betaApi`. `listBy()` ajoute cette sélection à la sienne et ne la lit pas pour
		// compter.
		$this->listBy('lesson/{id}/questionsList', fn(\ApiData $data) => new QuestionModel()
			->select([
				'cChoice' => Question_0_1betaApi::delegateChoices()
			])
			->whereLesson($data->e));

		// Les blocs d'une leçon se listent ici, à plat, chacun désignant son parent : `listBy()` charge
		// `{id}` par le modèle de la classe qui déclare la route, donc dans le bornage des leçons. Un
		// bloc se rend par la déclaration de `Block_0_1betaApi`. Les blocs et les questions d'une leçon
		// se rangent ici pour la même raison (`Course_0_1betaApi::updateOrder()`).
		$this->listBy('lesson/{id}/blocksList', fn(\ApiData $data) => new \block\BlockModel()
			->whereOwner(BlockOwnerLib::LESSON)
			->whereReference($data->e['id']));

		// Seuls les blocs de premier niveau se rangent, comme dans le plan de l'écran
		// (`BlockLib::updatePositions()`) : les enfants d'un bloc gardent l'ordre de leur création. Le
		// bloc porte la leçon, `Block::acceptWrite()` jugeant comme sur la page de l'éditeur.
		$this->requestPut('lesson/{id}/blocksOrder', [
			'ids' => new \ArrayValidator(new \FilterValidator('serial'))
		], function(\ApiData $data) {

			$eBlock = new \block\Block([
				'owner' => BlockOwnerLib::LESSON,
				'reference' => $data->e['id'],
				'eOwner' => $data->e,
			]);

			Course_0_1betaApi::updateOrder($data, $eBlock, fn(array $ids) => \block\BlockLib::updatePositions(BlockOwnerLib::LESSON, $data->e['id'], $ids));

		});

		$this->requestPut('lesson/{id}/questionsOrder', [
			'ids' => new \ArrayValidator(new \FilterValidator('serial'))
		], function(\ApiData $data) {
			Course_0_1betaApi::updateOrder($data, $data->e, fn(array $ids) => QuestionLib::updatePositions($data->e, $ids));
		});

		// `position` se lit et ne s'écrit pas en propriété : l'ordre des leçons d'un module se change par
		// la liste entière, `chapter/{id}/lessonsOrder`.
		//
		// `content` se lit dans les blocs de la leçon, ses textes mis bout à bout sous une seule
		// enveloppe (`BlockLib::getText()`) : la colonne est figée depuis la reprise. Il s'écrit tel
		// quel, `LessonLib` le range dans le bloc texte.
		//
		// `format` se calcule sur les blocs lisibles de la leçon, chargés à plat par la sélection
		// (`getSelection()`, et celle de `chapter/{id}/lessonList`) : aucune requête par leçon.
		$this->element(
			'learning\Lesson',
			fn() => [
				'id', 'course', 'chapter',
				'name', 'objective', 'mandatory', 'format', 'minutes', 'content',
				'validation', 'quizThreshold', 'feature',
				'position', 'updatedAt'
			],
			[
				'content' => fn(\ApiData $data, mixed $value, string $direction) => match($direction) {
					'in' => $value,
					// L'arbre rebâti sur la liste à plat, comme pour `format` : les textes d'une Section sont
					// ses enfants, que `getText()` lit dans l'arbre.
					'out' => \block\BlockLib::getText(\block\BlockLib::getReadableFromFlat($value['cBlockFlat'])),
				},
				'format' => fn(\ApiData $data, mixed $value, string $direction) => match($direction) {
					'out' => LessonLib::getFormat($value, \block\BlockLib::getReadableFromFlat($value['cBlockFlat'])),
				},
			]
		);

	}

	/**
	 * Une leçon neuve se juge dans sa formation (`Lesson::canWrite()`), que l'étape `chapter.owned` déduit du module
	 * posté, construit avant le geste (`Course_0_1betaApi::buildParent()`).
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if($routeInfo['id']) {
			return;
		}

		Course_0_1betaApi::buildParent($data, 'chapter');

	}

	public function getNewModel(\ApiData $data): LessonModel {

		Course_0_1betaApi::validateStructure($data);

		return new LessonModel()
			->whereCourse('IN', new CourseModel()->select('id')->whereCommunity($data->eStructure)->getSql());

	}

	public function getNewElement(\ApiData $data): Lesson {

		Course_0_1betaApi::validateStructure($data);

		// `objective` et `mandatory` portent ici la valeur d'une leçon créée sans eux, que
		// `convertProperties()` reprend quand le corps ne les donne pas.
		return new Lesson([
			'cChapter' => ChapterLib::getByCommunity($data->eStructure),
			'cBlock' => new \Collection(),
			'objective' => NULL,
			'mandatory' => TRUE,
		]);

	}

	/**
	 * `objective` et `mandatory` s'ajoutent au contrat après ses premiers clients : un corps complet,
	 * création ou PUT sans `properties`, qui ne les porte pas reprend la valeur de l'élément, celle
	 * d'une leçon neuve (`getNewElement()`) ou celle qui est en base. `null` est une valeur et non
	 * une absence : il retire l'objectif, et vaut `false` pour `mandatory`, que le contrôle des
	 * booléens du cadriciel convertit sans refus. Un PUT qui nomme l'un d'eux dans `properties` doit le
	 * porter, comme toute propriété qu'il cite.
	 */
	public function convertProperties(\ApiData $data, array $properties, \PropertyList $l): array {

		if(
			$l->for === 'create' or
			$data->body['properties'] === NULL
		) {

			foreach(['objective', 'mandatory'] as $property) {

				if(array_key_exists($property, $data->body) === FALSE) {
					$data->body[$property] = $data->e[$property];
				}

			}

		}

		return parent::convertProperties($data, $properties, $l);

	}

	/**
	 * Les blocs à plat d'une leçon, d'où se lisent son contenu et sa forme : `BlockLib::getReadableFromFlat()`
	 * en rebâtit l'arbre, où les textes d'une Section sont ses enfants.
	 */
	public function getSelection(\ModuleModel $m): array {

		return parent::getSelection($m) + [
			'cBlockFlat' => \block\BlockLib::delegateByOwner(BlockOwnerLib::LESSON),
		];

	}

	/**
	 * Comme `LessonPage->applyElement()` : sans les modules de sa formation, l'étape `chapter.owned`
	 * n'a rien où chercher. `cBlock` sert à l'étape `content.blocks`.
	 *
	 * `holdsProgram` et `holdsCompleted` se posent sur les leçons de la collection, pas sur l'élément
	 * que l'API a chargé à part, et `Lesson::acceptDelete()` les lit sur celui-là.
	 */
	public function getById(\ApiData $data): Lesson {

		$eLesson = parent::getById($data);
		$eLesson['cChapter'] = ChapterLib::getByCourse($eLesson['course']);

		ChapterLib::fillHolds($eLesson['course'], $eLesson['cChapter']);

		$eLessonProgram = $eLesson['cChapter'][$eLesson['chapter']['id']]['cLesson']
			->find(fn(Lesson $e) => $e['id'] === $eLesson['id'])
			->first();

		$eLesson['holdsProgram'] = $eLessonProgram['holdsProgram'];
		$eLesson['holdsCompleted'] = $eLessonProgram['holdsCompleted'];
		$eLesson['cBlock'] = \block\BlockLib::getByOwnerAndReference(BlockOwnerLib::LESSON, $eLesson['id']);

		return $eLesson;

	}

}
?>
