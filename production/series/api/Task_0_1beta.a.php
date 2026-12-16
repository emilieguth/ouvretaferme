<?php
namespace series;

class Task_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'tasks';

	public function __construct() {

		// La saison et l'action filtrent comme la pépinière lit ses semis et ses plantations (`NurseryLib::getWeeks()`,
		// page `series/nursery`)
		$this->list(
			'taskList',
			[
				'?season' => Task::getValidator('season'),
				'?action' => Task::getValidator('action'),
				'?series' => Task::getValidator('series'),
				'?cultivation' => Task::getValidator('cultivation'),
				'?plant' => Task::getValidator('plant'),
				'?plannedWeek' => Task::getValidator('plannedWeek'),
				'?doneWeek' => Task::getValidator('doneWeek'),
				'?updatedAtFrom' => new \FilterValidator('datetime')
			]
		);

		/**
		 * Ce que l'écran tient de sa page avant de construire (task.p.php) se lit ici dans le corps,
		 * par load() : le statut, la catégorie, la série et sa mise en culture décident de ce que
		 * TaskLib::getPropertiesCreate() construit. La répétition n'est pas ouverte à l'API.
		 */
		$this->create('task');
		$this->read('task/{id}');
		$this->update('task/{id}');
		$this->delete('task/{id}');

		/**
		 * Saisir une récolte. La quantité s'ajoute à celle déjà portée par l'intervention plutôt que de
		 * la remplacer, et elle est datée : deux passages sur la même intervention se distinguent dans
		 * le journal des récoltes (ressource harvest), là où `harvest` n'en porte que le total. C'est
		 * pourquoi la colonne n'est pas modifiable par PUT — TaskLib::getPropertiesWrite() ne la
		 * construit pas — et que le geste passe par ici, comme dans le produit.
		 *
		 * Une quantité négative corrige une saisie de trop : elle est acceptée tant qu'elle ne rend
		 * négatif ni le total de l'intervention, ni ce qui a été récolté ce jour-là.
		 *
		 * L'unité ne se pose qu'une fois. Une intervention qui n'en a pas encore prend celle du corps ;
		 * ensuite elle s'impose, une même intervention ne mélangeant pas les kilos et les bottes : une autre
		 * unité est refusée (`Task::harvestUnit.locked`), une unité absente reprend la sienne. Une quantité
		 * ajoutée après aujourd'hui est refusée (`Task::harvestDates.future`), un retrait reste permis.
		 *
		 * L'écran propose en plus d'entrer la quantité au stock d'un produit (task.p.php,
		 * doUpdateHarvestCollection). L'API ne le fait pas : un mouvement de stock est une écriture qui
		 * regarde le catalogue, et elle aura sa ressource plutôt qu'un effet de bord ici.
		 */
		$this->requestPatch('task/{id}/harvest', [], function(\ApiData $data) {

			if($data->e->acceptUpdate() === FALSE) {
				throw new \ApiException('Can not update', 'accept_update', 412);
			}

			$fw = new \FailWatch();

			if($data->e['action']['fqn'] !== ACTION_RECOLTE) {
				Task::fail('harvest.notHarvest');
				throw new \ResourceApiException($fw);
			}

			foreach(['quantity', 'date'] as $property) {
				if(array_key_exists($property, $data->body) === FALSE) {
					throw new \ApiException('Missing '.$property, 'missing_'.$property, 400);
				}
			}

			// buildHarvests() lit les deux sur chaque intervention : ce qui a déjà été récolté par date,
			// pour refuser un retrait plus grand que la journée, et la part qui revient à celle-ci.
			$cTask = new \Collection([$data->e]);

			TaskLib::fillHarvestDates($cTask);
			TaskLib::fillDistribution($cTask);

			// 'fair' sur une intervention seule lui donne toute la quantité : la répartition sur
			// plusieurs interventions est un geste de tableau, que l'API laisse à l'appelant.
			TaskLib::buildHarvests(
				$cTask,
				(float)$data->body['quantity'],
				(string)$data->body['date'],
				(string)($data->body['unit'] ?? $data->e['harvestUnit'] ?? ''),
				'fair'
			);

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			TaskLib::update($data->e, ['harvest', 'harvestUnit']);

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Marquer faite une intervention à faire, comme « Fait ! » sur l'intervention (task.p.php,
		 * doUpdateDoneCollection, qui refuse une intervention déjà faite). PUT ne change pas le statut,
		 * TaskLib::getPropertiesWrite() ne construisant jamais `status`.
		 *
		 * `done` est construit comme à la création d'une intervention faite, par les mêmes étapes : un
		 * traitement avec produit y exige son jour. Le web, lui, fait à la semaine courante une sélection
		 * cochée sans semaine ; la route n'en devine aucune, et un corps sans `done` est refusé par son
		 * étape. Un jour à venir est refusé comme au web (TaskLib::checkDoneDate()). Hors de ce traitement,
		 * à la semaine seule, la semaine faite et son jour sont déduits comme au web
		 * (TaskLib::updateDoneCollection()).
		 *
		 * Un refus d'état part en 400 par un fail du module, et non en 412 `accept_*` comme task/{id}/harvest :
		 * le cliquet ROUTE_MESSAGE de ApiDocWriteSentinel refuse un code de route sans message traduit, et le
		 * message d'un fail vit dans Alert.u.php. La même raison vaut pour task/{id}/todo.
		 *
		 * La coche du planning hebdomadaire ajoute du temps à la personne qui coche quand la structure
		 * suit le temps (updateDoneWithTime()) : l'API ne le fait pas, le temps passe par POST timesheet.
		 */
		$this->requestPatch('task/{id}/done', [], function(\ApiData $data) {

			$fw = new \FailWatch();

			if($data->e->isTodo() === FALSE) {
				Task::fail('status.done');
				throw new \ResourceApiException($fw);
			}

			$data->e->build(['done'], $data->body, new \PropertyList('update', 'api'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			if($data->e['doneDate'] !== NULL) {
				TaskLib::checkDoneDate($data->e['doneDate'], $data->e['doneWeek']);
			}

			$cTask = TaskLib::updateDoneCollection(new \Collection([$data->e['id'] => $data->e]), $data->e['doneWeek'], $data->e['doneDate']);

			// Un traitement resté sans jour n'est pas fait (TaskLib::getDoneDayMissing()) : l'étape de `done` l'a
			// déjà refusé, sauf écriture d'une autre voie survenue entre les deux.
			if($cTask->empty()) {
				Task::fail('done.treatmentDay');
				throw new \ResourceApiException($fw);
			}

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Remettre à faire une intervention faite, comme le web (task.p.php, doUpdateTodoCollection, qui
		 * refuse une intervention à faire). La semaine et le jour faits sont effacés, la planification et le
		 * temps passé restent.
		 */
		$this->requestPatch('task/{id}/todo', [], function(\ApiData $data) {

			$fw = new \FailWatch();

			if($data->e->isDone() === FALSE) {
				Task::fail('status.todo');
				throw new \ResourceApiException($fw);
			}

			TaskLib::updateTodoCollection(new \Collection([$data->e['id'] => $data->e]));

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Décaler de `increment` semaines un lot d'interventions à faire, comme « Décaler » sur une sélection (task.p.php,
		 * doIncrementPlannedCollection ; planning/taskWeek.p.php, doBatchIncrement) : le jour prévu suit la semaine, et
		 * l'ordre dans la semaine se perd. Comme à l'écran, le lot est refusé en entier, avant toute écriture, dès qu'une
		 * de ses interventions ne se décale pas : faite, sans semaine prévue, ou d'une série clôturée.
		 *
		 * L'écran décale ce qu'il a coché ; l'API borne le lot à SeriesSetting::TASK_BATCH_LIMIT interventions. Les
		 * écritures tiennent dans la transaction de la route, qu'une erreur en cours de lot laisse ouverte et que l'appel
		 * défait. La réponse rend les interventions du lot relues (`list`) et celles que l'appel a changées (`changed`),
		 * ici tout le lot : un décalage se défait par l'opposé sur les mêmes interventions.
		 */
		$this->requestPost('task/plannedIncrement', [], function(\ApiData $data) {

			$fw = new \FailWatch();

			// Un entier JSON et non une chaîne ni un décimal : il finit dans le SQL du décalage (TaskLib::incrementPlanned()).
			// Zéro écrirait quand même, l'ordre dans la semaine étant remis à zéro.
			$increment = $data->body['increment'] ?? NULL;

			if(is_int($increment) === FALSE or $increment === 0) {
				Task::fail('planned.increment');
				throw new \ResourceApiException($fw);
			}

			$cTask = $this->getBatch($data);

			if($cTask->find(fn(Task $eTask) => $eTask->acceptPostpone() === FALSE)->notEmpty()) {
				Task::fail('tasks.postpone');
				throw new \ResourceApiException($fw);
			}

			Series::model()->beginTransaction();

			TaskLib::incrementPlannedCollection($cTask, $increment);

			// Le seul refus du Lib, un décalage de plus de 26 semaines, tombe avant la première écriture
			Series::model()->commit();

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$data->pushCollection('list', $this->getBatchAfter($data, $cTask));
			$data->push('changed', $cTask->getIds());

		});

		/**
		 * Affecter une personne de l'équipe à un lot d'interventions à faire (`action` add), ou l'en retirer (delete),
		 * comme le menu des personnes d'une sélection (task.p.php, doUpdateUserCollection ; planning/taskWeek.p.php,
		 * doBatchUser) : par les mêmes contrôles (\planning\TaskBatchLib::getUser()), une personne qui n'est pas dans
		 * l'équipe une semaine où l'une des interventions est prévue ne s'affecte pas. Le lot est refusé en entier dès
		 * qu'une de ses interventions est faite, et borné comme `task/plannedIncrement`.
		 *
		 * Une intervention qui porte déjà la personne, ou ne la porte pas pour un retrait, ne change pas : `changed` rend
		 * celles que l'appel a vraiment changées, pour que l'appelant défasse ce geste, et lui seul, par le geste inverse.
		 */
		$this->requestPost('task/plannedUsers', [], function(\ApiData $data) {

			$fw = new \FailWatch();

			$action = $data->body['action'] ?? NULL;

			if(in_array($action, ['add', 'delete'], TRUE) === FALSE) {
				Task::fail('plannedUsers.action');
				throw new \ResourceApiException($fw);
			}

			// Un compte qui n'existe pas et un compte hors de l'équipe ont le même refus : la route ne dit rien des comptes
			$user = $data->body['user'] ?? NULL;
			$eUser = is_int($user) ? \user\UserLib::getById($user) : new \user\User();

			if(
				$eUser->empty() or
				\structure\MemberLib::isMember($eUser, $data->eStructure) === FALSE
			) {
				Task::fail('plannedUsers.member');
				throw new \ResourceApiException($fw);
			}

			$cTask = $this->getBatch($data);

			if($cTask->find(fn(Task $eTask) => $eTask->isTodo() === FALSE)->notEmpty()) {
				Task::fail('tasks.todo');
				throw new \ResourceApiException($fw);
			}

			[$eUser, $action] = \planning\TaskBatchLib::getUser($data->eStructure, ['user' => $eUser['id'], 'action' => $action], $cTask);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$usersBefore = [];

			foreach($cTask as $eTask) {
				$usersBefore[$eTask['id']] = $eTask['plannedUsers'];
			}

			Series::model()->beginTransaction();

			TaskLib::updateUser($cTask, $eUser, $action);

			Series::model()->commit();

			$cTaskAfter = $this->getBatchAfter($data, $cTask);

			$changed = [];

			foreach($cTaskAfter as $eTask) {

				// Sur les personnes et non sur les clés : une affectation écrite en objet par le passé se réécrit en liste
				if(array_values($eTask['plannedUsers']) !== array_values($usersBefore[$eTask['id']])) {
					$changed[] = $eTask['id'];
				}

			}

			$data->pushCollection('list', $cTaskAfter);
			$data->push('changed', $changed);

		});

		$this->element(
			'series\Task',
			fn() => [
				'id',
				'cultivation', 'series', 'plant', 'variety', 'action', 'category',
				'methods', 'tools', 'products', 'description', 'time', 'timeExpected',
				'harvest', 'harvestUnit', 'harvestSize', 'fertilizer', 'treatment',
				'treatmentStart', 'treatmentStop', 'treatmentReentry', 'treatmentBbch',
				'plannedWeek', 'plannedDate', 'plannedUsers', 'doneWeek', 'doneDate',
				'status', 'createdAt', 'updatedAt'
				// repeat* n'est pas exposé pour cause de trop grande complexité à gérer
			],
			[
				'updatedAt' => fn(\ApiData $data, Task $e) => $e->getUpdatedOrCreatedAt()
			]
		);

	}

	/**
	 * Une écriture complète doit nommer chaque propriété de la liste (convertProperties()). Les compléments
	 * du registre phytosanitaire y sont entrés après l'ouverture de l'API, et ils sont facultatifs : un corps
	 * qui ne les porte pas reçoit ici leur valeur de départ en création, leur valeur enregistrée en
	 * modification. Ils restent ainsi dans la liste et passent par build() comme au web, dont l'étape de
	 * l'action les efface quand l'intervention n'est plus un traitement. Une modification qui nomme ses
	 * propriétés ne construit que celles-là, et ce qui dépend de l'action quand elle la nomme.
	 */
	const PROPERTIES_OPTIONAL = ['treatmentStart', 'treatmentStop', 'treatmentReentry', 'treatmentBbch'];

	/**
	 * Ce qui ne décrit qu'une action, et que son étape `action` de Task::properties() efface ou filtre quand
	 * l'action change. Le web construit toujours toute la liste ; une modification de l'API qui change
	 * l'action sans eux les reçoit donc ici, avec leur valeur enregistrée, pour que l'étape joue comme au web.
	 * Une action reposée telle quelle n'ajoute rien : ce qui la décrit n'a pas à repasser par build(). Le
	 * matériel n'y est pas, son étape gardant ce que l'élément porte en base, ni le calibre, l'action d'une
	 * récolte ne se changeant pas.
	 */
	const PROPERTIES_ACTION = ['methods', 'products', 'fertilizer', 'treatment', 'treatmentStart', 'treatmentStop', 'treatmentReentry', 'treatmentBbch'];

	/**
	 * Le corps construit-il un autre produit que celui de l'intervention ? La lecture suit celle de l'étape `products` de
	 * Task::properties() : un seul produit retenu, et l'AMM d'un produit que la structure a déjà vaut ce produit. Une AMM
	 * sans produit et « new » désignent un produit à créer, donc un changement. Un id que l'étape écarte, inconnu ou d'une
	 * autre structure, ne désigne aucun produit : il n'en change pas, et une faute de frappe n'efface pas une dose.
	 */
	private function changesProducts(\ApiData $data): bool {

		if(
			is_array($data->body['properties'] ?? NULL) and
			in_array('products', $data->body['properties'], TRUE) === FALSE
		) {
			return FALSE;
		}

		$products = array_slice(array_values(array_diff((array)($data->body['products'] ?? []), [''])), 0, 1);

		if($products !== [] and is_string($products[0]) and str_starts_with($products[0], 'amm-')) {

			$eTool = \work\ToolLib::getPhytoByAmm($data->eStructure, substr($products[0], 4));

			if($eTool->empty()) {
				return TRUE;
			}

			$products = [$eTool['id']];

		}

		if($products !== [] and $products[0] !== 'new') {

			$products = \work\ToolLib::filterProducts($data->eStructure, 'phyto', $products);

			if($products === []) {
				return FALSE;
			}

		}

		return array_map(strval(...), $products) !== array_map(strval(...), array_slice($data->e['products'], 0, 1));

	}

	/**
	 * Une clé absente de `treatment` garde la dose et la bouillie, et ne s'efface que par `null` ou une chaîne vide, qui
	 * restent ici des valeurs. Cela ne peut pas se décider dans checkTreatment() : le champ bouillie du web, désactivé sur
	 * un produit prêt à l'emploi, ne poste rien, et cette absence-là doit effacer.
	 *
	 * Un corps qui change de produit, ou qui en pose un sur une intervention qui n'en avait pas, ne garde rien : ces
	 * valeurs ne décrivent pas ce produit, et update() les y reporterait. Elles s'effacent aussi quand il ne nomme pas
	 * `treatment`, sinon le corps partiel suivant, qui ne peut plus voir le changement, les écrirait sur ce produit. Une
	 * dose nommée sans son unité est refusée, checkTreatment() reprenant sinon l'unité de l'ancien produit. Le panneau du
	 * registre du web garde les valeurs, lui, parce qu'il les montre à la personne qui corrige le produit, ce qu'une
	 * route ne peut pas faire.
	 */
	private function completeTreatment(\ApiData $data): void {

		if($this->changesProducts($data) === FALSE) {

			if(is_array($data->body['treatment'] ?? NULL)) {
				$data->body['treatment'] += array_intersect_key($data->e['treatment'], ['dose' => TRUE, 'water' => TRUE]);
			}

			return;

		}

		if(is_array($data->body['treatment'] ?? NULL)) {
			$data->body['treatment']['unit'] ??= '';
		}

		if(
			is_array($data->body['properties'] ?? NULL) and
			in_array('treatment', $data->body['properties'], TRUE) === FALSE
		) {
			$data->body['properties'][] = 'treatment';
			$data->body['treatment'] = ['dose' => NULL, 'water' => NULL];
		}

	}

	/**
	 * Les interventions d'une écriture en lot, nommées par `tasks`. La liste se juge avant toute lecture en base : une
	 * liste JSON d'entiers positifs, d'au plus SeriesSetting::TASK_BATCH_LIMIT éléments comptés avant que les doublons
	 * se réduisent. Elles se lisent ensuite en une requête bornée par la structure, et un identifiant qu'elle ne rend pas,
	 * absent ou d'une autre structure, refuse le lot sans dire lequel.
	 */
	private function getBatch(\ApiData $data): \Collection {

		$fw = new \FailWatch();

		$ids = $data->body['tasks'] ?? NULL;

		if(
			is_array($ids) === FALSE or
			$ids === [] or
			array_is_list($ids) === FALSE
		) {
			Task::fail('tasks.check');
		} else if(count($ids) > SeriesSetting::TASK_BATCH_LIMIT) {
			Task::fail('tasks.tooMany');
		} else if(array_filter($ids, fn(mixed $id) => (is_int($id) and $id > 0)) !== $ids) {
			Task::fail('tasks.check');
		}

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

		$ids = array_values(array_unique($ids));

		// La sélection de l'écran (\planning\TaskBatchLib::getByIds()) : la série que lit Task::acceptPostpone(), l'action et
		// la structure que recalcule le décalage, les personnes que lit l'affectation
		$cTask = $this->getNewModel($data)
			->select(Task::getSelection())
			->whereId('IN', $ids)
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		if($cTask->count() !== count($ids)) {
			Task::fail('tasks.unknown');
			throw new \ResourceApiException($fw);
		}

		return $cTask;

	}

	/**
	 * Les interventions du lot relues après l'écriture, comme `GET task/{id}` les rend.
	 */
	private function getBatchAfter(\ApiData $data, \Collection $cTask): \Collection {

		$mTask = $this->getNewModel($data);

		return $mTask
			->select($this->getSelection($mTask))
			->whereId('IN', $cTask)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		$isCreate = ($routeInfo['requestMethod'] === 'POST' and $routeInfo['requestRoute'] === 'task');
		$isUpdate = ($routeInfo['requestMethod'] === 'PUT' and $routeInfo['requestRoute'] === 'task/{id}');

		if($isUpdate and $data->e['treatment'] !== NULL) {
			$this->completeTreatment($data);
		}

		if(
			$isUpdate and
			is_array($data->body['properties'] ?? NULL) and
			in_array('action', $data->body['properties'], TRUE) and
			array_key_exists('action', $data->body) and
			(int)$data->body['action'] !== $data->e['action']['id']
		) {

			foreach(self::PROPERTIES_ACTION as $property) {

				if(in_array($property, $data->body['properties'], TRUE) === FALSE) {
					$data->body['properties'][] = $property;
					$data->body[$property] = $data->e[$property];
				}

			}

		}

		if(
			$isCreate or
			(
				$isUpdate and
				($data->body['properties'] ?? NULL) === NULL
			)
		) {

			foreach(self::PROPERTIES_OPTIONAL as $property) {
				if(array_key_exists($property, $data->body) === FALSE) {
					$data->body[$property] = $isCreate ? NULL : $data->e[$property];
				}
			}

		}

		if($isCreate === FALSE) {
			return;
		}

		foreach(['status', 'category'] as $property) {
			if(array_key_exists($property, $data->body) === FALSE) {
				throw new \ApiException('Missing '.$property, 'missing_'.$property, 400);
			}
		}

		if(in_array($data->body['status'], [Task::TODO, Task::DONE], TRUE) === FALSE) {
			throw new \ApiException('Unknown status', 'unknown_status', 400);
		}

		$eCategory = \work\CategoryLib::getByStructure($data->eStructure, id: $data->body['category']);

		if($eCategory->empty()) {
			throw new \ApiException('Unknown category', 'unknown_category', 404);
		}

		$eSeries = new Series();
		$eCultivation = new Cultivation();

		if(($data->body['series'] ?? NULL) !== NULL) {

			// La sélection complète : TaskLib::create() recalcule la série, et ce recalcul lit son cycle et
			// ses dimensions.
			$eSeries = new SeriesModel()
				->select(Series::getSelection())
				->whereStructure($data->eStructure)
				->whereId($data->body['series'])
				->get();

			if($eSeries->empty()) {
				throw new \ApiException('Unknown series', 'unknown_series', 404);
			}

		}

		if(($data->body['cultivation'] ?? NULL) !== NULL) {

			if($eSeries->empty() or $eCategory['fqn'] !== CATEGORIE_CULTURE) {
				Task::fail('cultivation.check');
				return;
			}

			$eCultivation = new CultivationModel()
				->select(Cultivation::getSelection())
				->whereSeries($eSeries)
				->whereId($data->body['cultivation'])
				->get();

			if($eCultivation->empty()) {
				throw new \ApiException('Unknown cultivation', 'unknown_cultivation', 404);
			}

		} else if(
			$eSeries->notEmpty() and
			$eSeries['plants'] === 1 and
			$eCategory['fqn'] === CATEGORIE_CULTURE
		) {
			// Une série d'une seule espèce rattache ses travaux de culture à sa mise en culture.
			Task::fail('cultivation.check');
			return;
		}

		$data->e->merge([
			'status' => $data->body['status'],
			'category' => $eCategory,
			'series' => $eSeries,
			'season' => $eSeries->empty() ? NULL : $eSeries['season'],
			'cultivation' => $eCultivation,
			'plant' => $eCultivation->empty() ? new \plant\Plant() : $eCultivation['plant'],
			'repeatMaster' => new Repeat()
		]);

	}

	public function getList(\ApiData $data): TaskModel {

		// Une intervention hors série n'a pas de saison, et sort du filtre `season`
		$mTask = $this->getNewModel($data)
			->whereSeason(fn() => $data->get('season'), if: $data->exists('season'))
			->whereAction(fn() => $data->get('action'), if: $data->exists('action'))
			->whereSeries(fn() => $data->get('series'), if: $data->exists('series'))
			->whereCultivation(fn() => $data->get('cultivation'), if: $data->exists('cultivation'))
			->wherePlant(fn() => $data->get('plant'), if: $data->exists('plant'))
			->wherePlannedWeek(fn() => $data->get('plannedWeek'), if: $data->exists('plannedWeek'))
			->whereDoneWeek(fn() => $data->get('doneWeek'), if: $data->exists('doneWeek'));

		if($data->exists('updatedAtFrom')) {
			TaskLib::whereUpdatedFrom($mTask, $data->get('updatedAtFrom'));
		}

		return $mTask;

	}

	public function getNewModel(\ApiData $data): TaskModel {

		return new \series\TaskModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Task {

		return new \series\Task([
			'structure' => $data->eStructure
		]);

	}

}
?>
