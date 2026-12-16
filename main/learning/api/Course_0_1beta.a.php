<?php
namespace learning;

/**
 * Les formations d'un groupe de formation ou d'un réseau, écrites par l'API avec la clé de ce
 * groupe. Celles de l'équipe Ouvretaferme ne s'écrivent qu'à l'écran : aucune clé ne les porte.
 *
 * Les routes se déclarent avant toute clé, donc sans structure : c'est `validateStructure()`, posée
 * par `getNewModel()` et `getNewElement()` de chaque ressource du package, qui ferme l'API à une
 * structure que `Structure::acceptLearning()` n'ouvre pas aux formations.
 *
 * Les modules et les phases d'une formation se listent ici (`course/{id}/chapterList`,
 * `course/{id}/phasesList`) et non dans `Chapter_0_1betaApi` ou `Phase_0_1betaApi` : `listBy()`
 * charge `{id}` par le modèle de la classe qui déclare la route, donc celle de la formation. L'usage d'une formation se lit ici aussi, pour la même raison.
 * Les modules se rangent ici (`course/{id}/chaptersOrder`) pour la même raison, la route chargeant
 * `{id}` par le modèle de la classe qui la déclare.
 */
class Course_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'learning';
	public string $scopeUsage = 'course';

	public function __construct() {

		$this->list(
			'courseList',
			[
				'?status' => Course::getValidator('status')
			]
		);

		$this->create('course');
		$this->read('course/{id}');
		// « Formation payante » à non gouverne les quatre champs du prix et le prix abonné, comme dans
		// son panneau, où ils sont toujours postés : ceux qu'un corps ne nomme pas sont construits à
		// leur tour, avec la même `PropertyList`, pour que leur étape `free` les ramène à 0 ou les vide.
		$this->update('course/{id}', function(\ApiData $data, array $properties) {

			$l = new \PropertyList('update', 'api');
			$body = $this->convertProperties($data, $properties, $l);

			$data->e->build($properties, $body, $l);

			if(
				$l->isBuilt('paid') and
				$data->e['paid'] === FALSE
			) {
				$data->e->build(array_values(array_diff([...CourseLib::getPropertiesPrice(), 'priceSubscribed'], $properties)), $body, $l);
			}

		});

		$this->delete('course/{id}');

		/**
		 * La liste des objectifs, que « Modifier la fiche technique » pose (`doUpdateDetails` de
		 * `course.p.php`, sous `canUpdate()` et `acceptUpdate()`), par `ObjectiveLib::buildForCourse()` :
		 * la liste entière dans l'ordre voulu, un objectif enregistré désigné par son id, et celui que la
		 * liste ne reprend pas retiré. Elle a sa route : le contrat de `PUT course/{id}` exige toutes ses
		 * propriétés, et un client qui ne la connait pas ne l'envoie pas. La première pose date la
		 * formation, qui lit dès lors sa liste et plus son texte (`Course::objectives.listed`).
		 */
		$this->requestPut('course/{id}/objectiveList', [], function(\ApiData $data) {

			if($data->e->acceptUpdate() === FALSE) {
				throw new \ApiException('Can not update', 'accept_update', 412, []);
			}

			$fw = new \FailWatch();

			$input = self::getObjectivesInput($data->body['objectives'] ?? NULL);

			if($input !== NULL) {
				$data->e->build(['objectiveList'], ['objectiveList' => $input], new \PropertyList('update', 'api'));
			}

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			CourseLib::update($data->e, ['objectiveList']);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$data->httpCode = 200;
			$data->pushObject(NULL, $this->getById($data));

		});

		$this->listBy('course/{id}/chapterList', fn(\ApiData $data) => new ChapterModel()
			->whereCourse($data->e));

		$this->listBy('course/{id}/phasesList', fn(\ApiData $data) => new PhaseModel()
			->whereCourse($data->e));

		$this->requestPut('course/{id}/chaptersOrder', [
			'ids' => new \ArrayValidator(new \FilterValidator('serial'))
		], function(\ApiData $data) {
			self::updateOrder($data, $data->e, fn(array $ids) => ChapterLib::updatePositions($data->e, $ids));
		});

		// Les thématiques et les niveaux sont ceux de l'équipe, communs à toutes les formations : une
		// poignée de lignes, rendues d'un bloc et sans pagination. Chaque thématique rend ses
		// sous-thématiques dans l'ordre (`subthemes`).
		$this->requestGet('themeList', [], function(\ApiData $data) {
			$data->pushCollection('list', ThemeLib::getAll());
		});

		$this->requestGet('levelList', [], function(\ApiData $data) {
			$data->pushCollection('list', LevelLib::getAll());
		});

		/**
		 * Le Bilan d'une formation en ligne, celui de l'onglet Bilan de son éditeur
		 * (`/formation/{id}/bilan`) : des comptes et aucun lecteur nommé, un groupe voit ce que sa
		 * formation rassemble, pas qui la suit. La période (`period`) et le pas de la série (`step`) sont
		 * ceux de l'écran, 90 jours par semaine par défaut, et la réponse est la préparation de l'écran,
		 * `UsageLib::get()`, avec les mêmes définitions. Une formation à dates n'en a pas, l'écran
		 * n'ouvre pas l'onglet et l'API le dit.
		 *
		 * Le nombre d'inscrits ne se lit que sur cette route : posé sur l'élément de `getById()`, il
		 * coûterait une requête à la lecture, à l'écriture et à la suppression, et deux à un `PUT`, que
		 * `ModuleApi` relit après avoir écrit.
		 */
		$this->requestGet('course/{id}/usage', [
			'?period' => new \FilterValidator(['enum', UsageLib::PERIODS]),
			'?step' => new \FilterValidator(['enum', UsageLib::STEPS])
		], function(\ApiData $data) {

			$period = $data->get('?period', UsageLib::PERIOD_DEFAULT);
			$step = $data->get('?step', UsageLib::STEP_DEFAULT);

			// Un pas que la période n'admet pas (le mois sur 30 jours) est refusé comme un argument
			// hors de son masque, par le même `step.check` : chaque argument se valide seul, avant la
			// route, et seule la route connaît les deux.
			$fw = new \FailWatch();

			if(in_array($step, UsageLib::getSteps($period), TRUE) === FALSE) {
				\Fail::log('step.check');
			}

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			if($data->e->acceptUsage() === FALSE) {
				Course::fail('usage.dated');
				throw new \ResourceApiException($fw);
			}

			EnrollmentLib::fillReaders(new \Collection([$data->e]));

			$usage = UsageLib::get($data->e, ChapterLib::getByCourse($data->e), $period, $step);

			// L'écran lit les leçons par leur id, l'API les rend en liste, dans l'ordre du programme.
			$usage['lessons'] = array_values($usage['lessons']);

			foreach($usage as $name => $value) {
				$data->push($name, $value);
			}

		});

		// Ni `catalog` ni `open` ne sont rendus : la place au catalogue se décide côté équipe, et la
		// lecture sans compte n'existe que pour ses formations. L'offre d'une formation en ligne se lit
		// (lot L15a) et ne s'écrit qu'à l'écran, comme celle d'une date. Le prix d'une formation de
		// réseau s'écrit aussi par l'API (`CourseLib::getPropertiesUpdate()`), sauf `funding` et
		// `fundingNote`, et `paid` ne se relit pas : il n'est pas une colonne, les montants le disent.
		// Le réglage de l'inscription et l'adresse de l'organisme ne s'écrivent qu'à l'écran (lot
		// annuaire). La sous-thématique s'écrit avec la thématique qu'elle doit suivre, et un PUT qui
		// change la thématique sans elle vide celle qui n'en fait plus partie (`CourseLib::update()`).
		// La pause des inscriptions se lit, et ne se règle qu'à l'écran, sous `acceptUpdateEnrollmentPaused()`.
		// Leur clôture, en jours avant chaque date, se lit, et ne se règle qu'à l'écran, avec le réglage de l'inscription.
		// La formation en ligne qui prolonge une formation datée se lit, et ne se choisit qu'à l'écran (décidé
		// le 2026-11-06), sous `acceptUpdateCourseOnline()`.
		// Les objectifs se lisent dans `objectiveList` une fois la liste posée, qui s'écrit par sa route ;
		// le texte `objectives` se lit alors vide, comme la fiche le tait.
		// `help` désigne la formation que `/aide` montre, et s'écrit ici seulement : aucun écran ne la règle.
		$this->element(
			'learning\Course',
			fn() => [
				'id',
				'name', 'type', 'summary', 'status', 'help', 'theme', 'subtheme', 'level',
				'offer', 'priceFunded', 'price',
				'externalOnly', 'externalUrl', 'enrollmentPaused', 'enrollmentEndDays', 'courseOnline',
				'description', 'objectives', 'objectiveList', 'audience', 'prerequisites',
				'access', 'accessibility', 'recognition',
				'publishedAt', 'updatedAt'
			],
			[
				'objectives' => fn(\ApiData $data, mixed $value, string $direction) => match($direction) {
					'in' => $value,
					'out' => $value->isObjectivesListed() ? NULL : $value['objectives'],
				},
				'objectiveList' => fn(\ApiData $data, mixed $value, string $direction) => match($direction) {
					'out' => $value->isObjectivesListed() ? self::exportObjectives($value['cObjective']) : NULL,
				},
			]
		);

		$this->element(
			'learning\Theme',
			fn() => [
				'id', 'name', 'icon', 'color', 'position', 'subthemes'
			],
			[
				'subthemes' => fn(\ApiData $data, Theme $e) => $data->exportCollection($e['cSubtheme'])
			]
		);

		$this->element(
			'learning\Subtheme',
			fn() => [
				'id', 'name', 'position'
			]
		);

		$this->element(
			'learning\Level',
			fn() => [
				'id', 'name', 'position'
			]
		);

	}

	/**
	 * `type` s'ajoute au contrat de création après ses premiers clients : `convertProperties()` exige
	 * toutes les clés de la liste (`Course::type.missing`), et un client qui ne la poste pas crée donc
	 * en ligne, comme avant. Seule la création la construit, la modification ne la change pas.
	 *
	 * `paid` de même dans la modification d'une formation de réseau : la lecture ne le rend pas, un
	 * client qui renvoie ce qu'il a lu ne le porte donc pas, et NULL ne change rien au prix.
	 *
	 * `help` s'ajoute à la modification après ses premiers clients : un PUT complet qui ne le porte pas
	 * garde la formation telle qu'elle est en base, aide ou non. Un PUT qui nomme ses propriétés
	 * (`properties`) et cite `help` doit le porter, comme toute propriété qu'il cite.
	 */
	public function convertProperties(\ApiData $data, array $properties, \PropertyList $l): array {

		$data->body['type'] ??= Course::ONLINE;
		$data->body['paid'] ??= NULL;

		if(
			in_array('help', $properties) and
			$data->body['properties'] === NULL
		) {
			$data->body['help'] ??= $data->e['help'];
		}

		return parent::convertProperties($data, $properties, $l);

	}

	/**
	 * La liste postée, convertie dans la forme du formulaire de l'écran, que lit
	 * `ObjectiveLib::buildForCourse()` : une ligne par rang, l'`id` à 0 pour un objectif neuf. Un libellé
	 * vide est refusé : l'écran écarte une ligne laissée vide, un client l'envoie exprès.
	 */
	private static function getObjectivesInput(mixed $objectives): ?array {

		if(
			is_array($objectives) === FALSE or
			array_is_list($objectives) === FALSE
		) {
			Course::fail('objectiveList.check');
			return NULL;
		}

		if(count($objectives) > Objective::MAX) {
			Course::fail('objectiveList.max');
			return NULL;
		}

		$input = [
			'id' => [],
			'label' => [],
		];

		foreach($objectives as $index => $objective) {

			$id = is_array($objective) ? ($objective['id'] ?? NULL) : NULL;

			if(
				is_array($objective) === FALSE or
				is_string($objective['label'] ?? NULL) === FALSE or
				$objective['label'] === '' or
				($id !== NULL and (is_int($id) === FALSE or $id <= 0))
			) {
				Course::fail('objectiveList.check');
				return NULL;
			}

			$input['id'][$index] = $id ?? 0;
			$input['label'][$index] = $objective['label'];

		}

		return $input;

	}

	/**
	 * Un objectif n'a pas de route : il se rend dans sa formation, dans l'ordre de la liste.
	 */
	private static function exportObjectives(\Collection $cObjective): array {

		$objectives = [];

		foreach($cObjective as $eObjective) {
			$objectives[] = [
				'id' => $eObjective['id'],
				'label' => $eObjective['label'],
			];
		}

		return $objectives;

	}

	public function getList(\ApiData $data): CourseModel {

		return $this->getNewModel($data)
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'));

	}

	public function getNewModel(\ApiData $data): CourseModel {

		self::validateStructure($data);

		return new CourseModel()
			->whereCommunity($data->eStructure);

	}

	/**
	 * Une place confirmée retient la formation (`Course::acceptDelete()`), qui lit le compte : seule
	 * la route `DELETE` appelle `acceptDelete()`, les autres ne le chargent pas.
	 */
	public function getById(\ApiData $data): Course {

		$eCourse = parent::getById($data);

		if(\Route::getRequestMethod() === 'DELETE') {
			DateEnrollmentLib::fillCountByCourse(new \Collection([$eCourse]));
		}

		return $eCourse;

	}

	public function getNewElement(\ApiData $data): Course {

		self::validateStructure($data);

		return CourseLib::getCreateElement($data->eStructure);

	}

	/**
	 * Les quatre routes de rang du package (`course/{id}/chaptersOrder`, `chapter/{id}/lessonsOrder`,
	 * `lesson/{id}/blocksOrder`, `lesson/{id}/questionsOrder`) font le geste du plan de l'écran : la
	 * liste entière des enfants, dans l'ordre voulu (`doUpdatePositions` de `course.p.php`,
	 * `lesson.p.php`, `question.p.php` et `base/block/page/block.p.php`). Le parent est chargé dans le
	 * bornage de la clé, et l'état qu'il doit accepter est celui que la page valide : `acceptUpdate()`
	 * du parent, ou pour les blocs `acceptWrite()` d'un bloc qui porte la leçon, auquel
	 * `acceptUpdate()` revient. C'est le Lib de l'écran qui juge la liste, et rien ne s'écrit quand
	 * elle oublie un enfant, en répète un ou en cite un autre (`positionsIncomplete`).
	 *
	 * La réponse rend le rang que le Lib vient d'écrire, celui de chaque id dans la liste : un client
	 * qui veut l'élément entier le relit par sa route.
	 */
	public static function updateOrder(\ApiData $data, \Element $eElementParent, \Closure $update): void {

		if($eElementParent->acceptUpdate() === FALSE) {
			throw new \ApiException('Can not update', 'accept_update', 412, []);
		}

		$ids = $data->get('ids');

		$fw = new \FailWatch();

		$update($ids);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

		$data->push('list', array_map(
			fn(int $id, int $position) => ['id' => $id, 'position' => $position],
			$ids,
			array_keys($ids)
		));

	}

	/**
	 * Seuls un groupe de formation et un réseau écrivent des formations (`Course::acceptWrite()`).
	 * Une ferme, ou un groupe d'un autre type, reçoit la réponse d'une ressource qui n'existe pas :
	 * l'API ne lui dit pas qu'elle existe ailleurs. Un groupe qui a éteint ses formations reçoit la
	 * même réponse que l'onglet qu'il a fermé.
	 */
	public static function validateStructure(\ApiData $data): void {

		if(
			(
				$data->eStructure->isEducation() === FALSE and
				$data->eStructure->isNetwork() === FALSE
			) or
			$data->eStructure->acceptLearning() === FALSE
		) {
			throw new \ApiException('Not found', 'not_found', 404);
		}

	}

	/**
	 * L'écran pose le parent d'un module, d'une phase ou d'une leçon neuve avant d'en juger la création
	 * (`chapter.p.php`, `lesson.p.php`), et `ModuleApi` juge `canCreate()` à la fin du `load()` de la route,
	 * avant de construire le corps : le parent posté s'y construit donc d'abord, seul, par la conversion et
	 * l'étape `owned` que la construction du corps rejoue ensuite. Il refuse sous les mêmes clés qu'elle, un
	 * parent absent du corps, d'un autre groupe ou dans un état qui ne s'écrit plus.
	 *
	 * Question et Block lisent leur leçon autrement, par une requête dans `load()` qui rend 404 sur une leçon
	 * inconnue (`unknown_lesson`) : la leçon n'y est pas une propriété que construit une étape `owned`. Celle d'une
	 * question doit être entière avant la construction, qui juge ses choix selon elle, et celle d'un bloc est sa
	 * `reference`, d'où se déduit la liste des propriétés que la place admet. Les deux formes restent, chacune
	 * celle de la construction de son élément, et le 404 de ces deux routes est déjà publié.
	 */
	public static function buildParent(\ApiData $data, string $property): void {

		$l = new \PropertyList('create', 'api');

		$fw = new \FailWatch();

		$body = $data->api->convertProperties($data, [$property], $l);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

		$data->e->build([$property], $body, $l);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

	}

}
?>
