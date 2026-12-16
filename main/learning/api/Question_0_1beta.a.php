<?php
namespace learning;

/**
 * Les questions des quiz des leçons des formations du groupe de la clé, chacune avec ses choix. Elles
 * se listent par leçon dans `Lesson_0_1betaApi` (`lesson/{id}/questionsList`), et s'y rangent
 * (`lesson/{id}/questionsOrder`).
 *
 * Une question s'écrit toujours avec tous ses choix, comme dans le panneau de l'écran
 * (`page/question.p.php`), dont les deux routes d'écriture reprennent le geste : la question se
 * construit, puis ses choix (`ChoiceLib::buildForQuestion()`), sous le même `FailWatch`, et un seul
 * appel au Lib écrit le tout dans sa transaction. `ModuleApi::create()` et `update()` ne s'y prêtent
 * pas, `QuestionLib` prenant les choix à part de l'élément.
 *
 * La modification est toujours complète : un choix enregistré se désigne par son `id`, et celui que
 * la liste ne reprend pas part avec les réponses des lecteurs qui l'avaient coché. Une liste renvoyée
 * sans ses `id` remplace donc tous les choix. Un `id` qui n'est pas un choix de la question est refusé
 * en 404 (`NotExpectedAction`), comme à l'écran, où il ne peut venir que d'un appel forgé.
 *
 * Les images de la question et des choix se déposent à l'écran seulement : l'API ne les lit ni ne les
 * écrit, et une modification garde celles qui sont posées, sur la question comme sur un choix repris
 * par son `id`.
 *
 * `lesson` se choisit à la création et ne change plus. `position` se lit, et l'ordre se change par la
 * liste entière.
 */
class Question_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'learning';
	public string $scopeUsage = 'course';

	/**
	 * Ce que la route construit sur la question : `image` n'en est pas, la question neuve la porte vide
	 * (`getNewElement()`) et `QuestionLib::update()` n'écrit que la liste qu'on lui donne.
	 */
	const PROPERTIES_BUILT = ['statement', 'type', 'explanation'];

	public function __construct() {

		$this->read('question/{id}');
		$this->delete('question/{id}');

		$this->requestPost('question', [], function(\ApiData $data) {

			if($data->e->acceptCreate() === FALSE) {
				throw new \ApiException('Can not create', 'accept_create', 412, []);
			}

			$cChoice = $this->buildQuestion($data, new \PropertyList('create', 'api'));

			QuestionLib::create($data->e, $cChoice);

			$this->pushCreated($data);

		});

		$this->requestPut('question/{id}', [], function(\ApiData $data) {

			if($data->e->acceptUpdate() === FALSE) {
				throw new \ApiException('Can not update', 'accept_update', 412, []);
			}

			if(($data->body['properties'] ?? NULL) !== NULL) {
				throw new \ApiException('A question is always updated in full, with its choices: properties is not accepted', 'property_not_allowed', 400, ['property' => 'properties', 'standalone' => FALSE]);
			}

			$cChoice = $this->buildQuestion($data, new \PropertyList('update', 'api'));

			QuestionLib::update($data->e, self::PROPERTIES_BUILT, $cChoice);

			$data->httpCode = 200;
			$data->pushObject(NULL, $this->getById($data));

		});

		$this->element(
			'learning\Question',
			fn() => [
				'id', 'lesson',
				'statement', 'type', 'explanation', 'choices',
				'position'
			],
			[
				'choices' => fn(\ApiData $data, mixed $value, string $direction) => match($direction) {
					'in' => $value,
					'out' => self::exportChoices($value['cChoice']),
				},
			]
		);

	}

	/**
	 * Une question n'atteint qu'une leçon d'une formation du groupe. La requête des leçons est citée
	 * sous celle des questions : la formation prend le troisième préfixe d'alias.
	 */
	public function getNewModel(\ApiData $data): QuestionModel {

		Course_0_1betaApi::validateStructure($data);

		return new QuestionModel()
			->whereLesson('IN', $this->getLessonModel($data)->select('id')->getSql());

	}

	/**
	 * La leçon se pose dans `load()`, une fois le corps lu. Le type est celui d'une question neuve à
	 * l'écran : `ChoiceLib::buildForQuestion()` juge les choix justes selon lui, même quand le type
	 * posté est refusé.
	 */
	public function getNewElement(\ApiData $data): Question {

		Course_0_1betaApi::validateStructure($data);

		return new Question([
			'type' => Question::SINGLE,
			'image' => NULL,
			'cChoice' => new \Collection(),
		]);

	}

	/**
	 * Les choix existants, dont la route reprend l'image et que la réponse rend.
	 */
	public function getSelection(\ModuleModel $m): array {

		return parent::getSelection($m) + [
			'cChoice' => self::delegateChoices(),
		];

	}

	/**
	 * La question neuve a besoin de sa leçon avant d'être construite : `acceptCreate()` juge l'état de
	 * la leçon, et le Lib range la question parmi les siennes. `getNewElement()` ne peut pas s'en
	 * charger, `ModuleApi::load()` l'appelant avant d'avoir lu le corps. La leçon se relit dans le
	 * bornage de la clé : celle d'un autre groupe est introuvable.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if($routeInfo['id']) {
			return;
		}

		$fw = new \FailWatch();

		$this->getArgument($data, $data->body, 'lesson', new \FilterValidator('serial'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

		$eLesson = $this->getLessonModel($data)
			->select(Lesson::getSelection())
			->whereId($data->get('lesson'))
			->get();

		if($eLesson->empty()) {
			throw new \ApiException('Unknown lesson', 'unknown_lesson', 404);
		}

		$data->e['lesson'] = $eLesson;

	}

	/**
	 * Les listes que la documentation publie. Les deux routes exigent celle d'une modification
	 * (`build()`), et `load()` exige `lesson` d'une création.
	 */
	public function getPropertiesCreate(\ApiData $data): array {
		return ['lesson', 'statement', 'type', 'explanation', 'choices'];
	}

	public function getPropertiesUpdate(\ApiData $data): array {
		return ['statement', 'type', 'explanation', 'choices'];
	}

	/**
	 * Aucune propriété ne se modifie seule : la route refuse `properties`, et la documentation les
	 * publie toutes comme non éligibles.
	 */
	public function getStandalonePropertiesUpdate(\ApiData $data): array {
		return [
			'exclude' => $this->getPropertiesUpdate($data),
			'group' => [],
			'addBuildOnly' => function(&$properties) {

			}
		];
	}

	/**
	 * Comme `doCreate` et `doUpdate` de la page : la question, puis ses choix, sous le même
	 * `FailWatch`, et rien ne s'écrit tant qu'il reste une erreur.
	 */
	private function buildQuestion(\ApiData $data, \PropertyList $l): \Collection {

		$fw = new \FailWatch();

		$body = $this->convertProperties($data, $this->getPropertiesUpdate($data), $l);

		$input = array_key_exists('choices', $body) ? self::getChoicesInput($data->e, $body['choices']) : NULL;

		$data->e->build(self::PROPERTIES_BUILT, $body, $l);

		$cChoice = ($input === NULL) ? new \Collection() : ChoiceLib::buildForQuestion($data->e, $input);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

		return $cChoice;

	}

	/**
	 * La liste postée, convertie dans la forme du formulaire de l'écran, que lit
	 * `ChoiceLib::buildForQuestion()` : une ligne par rang, l'`id` à 0 pour un choix neuf. L'image d'un
	 * choix repris par son `id` est celle qu'il porte, celle d'un choix neuf est vide : `Choice::image`
	 * ne voit jamais d'image qu'il n'a pas déjà.
	 *
	 * Une liste plus longue que le plafond est refusée avant d'être construite, choix par choix.
	 * `correct` est exigé en booléen : le contrôle du cadriciel convertirait `"non"` en vrai sans
	 * refus.
	 */
	private static function getChoicesInput(Question $eQuestion, mixed $choices): ?array {

		if(
			is_array($choices) === FALSE or
			array_is_list($choices) === FALSE
		) {
			Question::fail('choices.check');
			return NULL;
		}

		if(count($choices) > Question::CHOICES_MAX) {
			Question::fail('choices.count');
			return NULL;
		}

		$input = [
			'id' => [],
			'label' => [],
			'image' => [],
			'correct' => [],
		];

		foreach($choices as $index => $choice) {

			if(
				is_array($choice) === FALSE or
				array_key_exists('label', $choice) === FALSE or
				is_bool($choice['correct'] ?? NULL) === FALSE
			) {
				Question::fail('choices.check');
				return NULL;
			}

			$id = $choice['id'] ?? NULL;

			// Un choix neuf se poste sans id, et l'id d'un choix existant est un entier positif. Ce qui
			// n'est pas un entier est refusé avant la conversion, qui en ferait un autre nombre, et 0 aussi,
			// que `ChoiceLib::buildForQuestion()` lirait comme un choix neuf.
			if($id !== NULL and (is_int($id) === FALSE or $id <= 0)) {
				Question::fail('choices.check');
				return NULL;
			}

			$input['id'][$index] = $id ?? 0;
			$input['label'][$index] = $choice['label'];
			$input['image'][$index] = $eQuestion['cChoice']->offsetExists($id ?? 0) ? $eQuestion['cChoice'][$id]['image'] : NULL;
			$input['correct'][$index] = $choice['correct'];

		}

		return $input;

	}

	/**
	 * Un choix n'a pas de route : il se rend dans sa question, sans son image.
	 */
	private static function exportChoices(\Collection $cChoice): array {

		$choices = [];

		foreach($cChoice as $eChoice) {
			$choices[] = [
				'id' => $eChoice['id'],
				'label' => $eChoice['label'],
				'correct' => $eChoice['correct'],
				'position' => $eChoice['position'],
			];
		}

		return $choices;

	}

	/**
	 * Les choix de chaque question dans leur ordre, comme `QuestionLib::getByLesson()`, pour la
	 * question lue seule comme pour la liste d'une leçon.
	 */
	public static function delegateChoices(): \ModuleModel {

		return Choice::model()
			->select(['id', 'question', 'label', 'image', 'correct', 'position'])
			->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
			->delegateCollection('question', index: 'id');

	}

	/**
	 * Les leçons des formations du groupe.
	 */
	private function getLessonModel(\ApiData $data): LessonModel {

		return new LessonModel()
			->whereCourse('IN', new CourseModel()->select('id')->whereCommunity($data->eStructure)->getSql('t'));

	}

}
?>
