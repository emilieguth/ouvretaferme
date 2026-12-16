<?php
namespace planning;

/**
 * Une intervention neuve du nouveau planning : « Nouvelle intervention » de la Semaine, du Jour, de l'Année
 * et du Temps de travail (`doCreate`, faite ou à faire, retour 244), dont l'état est fixé par l'entrée qui
 * l'ouvre (piste F de R-CreationRapide), Fait pour « J'ai aussi fait » (retour 293).
 *
 * La série, la saison et l'espèce viennent de la culture choisie, lue par son identifiant et bornée à la
 * structure ; la catégorie est postée et bornée à la structure ; le reste passe par `build()` avec les
 * propriétés de création.
 */
class TaskCreateLib {

	/**
	 * L'action posée d'avance par le « + » d'un bloc, la page d'une série ou le registre phytosanitaire, cherchée
	 * parmi celles que le panneau propose (`TaskDayLib::getCategoriesForCreate()`), et sa catégorie, la première
	 * qui la porte. Vides sans action.
	 *
	 * @return array [\work\Action, \work\Category]
	 */
	public static function getAction(\structure\Structure $eStructure, ?int $action): array {

		if($action === NULL) {
			return [new \work\Action(), new \work\Category()];
		}

		foreach(TaskDayLib::getCategoriesForCreate($eStructure) as $eCategory) {

			foreach($eCategory['cAction'] as $eAction) {

				if($eAction['id'] === $action) {
					return [$eAction, $eCategory];
				}

			}

		}

		throw new \NotExpectedAction('Action not offered');

	}

	/**
	 * L'intervention de « Nouvelle intervention », sur laquelle se posent les champs de l'ancien formulaire qui
	 * dépendent de l'action (`TaskCreateUi::getFields()`, `getWorkFields()`) : « Méthodes de travail » et
	 * « Matériel nécessaire » (retour 255), le produit ou les intrants, la fertilisation et le traitement (retour
	 * 256), ce que l'action et sa catégorie en proposent, rien sans action. Quand l'action change dans le panneau,
	 * `series/task:getFields` redessine les champs. « Espèce ou série » part vide, sauf ouvert depuis la fiche d'une
	 * planche, qui y pose les cultures de sa série (`cCultivationChosen`, `HarvestWeekLib::getForTaskSeries()`), ou
	 * par « Plus d'options » du « + », qui y pose la culture ou l'espèce de la phrase (`buildFromEntry()`). Le champ
	 * se décide sur la semaine où le panneau s'ouvre (`query`, `TaskQueryLib::getField()`).
	 */
	public static function getNew(\structure\Structure $eStructure, string $week, \work\Action $eAction, \work\Category $eCategory = new \work\Category()): \series\Task {

		return new \series\Task([
			'structure' => $eStructure,
			'action' => $eAction,
			'category' => $eCategory,
			'description' => NULL,
			'timeExpected' => NULL,
			'timeOnline' => NULL,
			'hasMethods' => \work\MethodLib::getForWork($eStructure, $eAction),
			'cMethod?' => fn() => new \Collection(),
			'hasTools' => \work\ToolLib::getForWork($eStructure, $eAction),
			'cTool?' => fn() => new \Collection(),
			'hasProducts' => \work\ToolLib::getProductsForWork($eStructure, $eAction),
			'cProduct?' => fn() => new \Collection(),
			'cCultivationChosen' => new \Collection(),
			'series' => new \series\Series(),
			'query' => TaskQueryLib::getField($eStructure, TaskQueryLib::TASK, $week),
		]);

	}

	/**
	 * Les champs de l'ancien formulaire qui dépendent des choix d'« Espèce ou série » (retour 256), que
	 * `taskDay:getCultivationFields` redessine à chaque choix :
	 * - les variétés des cultures choisies, celles qu'elles n'ont pas toutes désactivées ; aucune dès qu'une espèce
	 *   hors série est choisie, qu'aucune variété ne désigne (`Task::variety`) ; une culture dite « Partagé » n'en
	 *   apporte aucune, l'intervention de sa série n'ayant pas de culture (`prepare()`), donc aucune quand toutes
	 *   le sont ;
	 * - les calibres, quand tous les choix sont d'une seule espèce, une espèce hors série comprise ;
	 * - les cultures dont la série en compte plusieurs, qui peuvent laisser la place à une intervention
	 *   « Partagé » de la série (`TaskCreateUi::getShared()`).
	 *
	 * Chaque culture et chaque espèce sont bornées à la structure.
	 *
	 * @param \work\Category $eCategory La catégorie sous laquelle l'action est choisie : hors culture, la culture choisie
	 * sera refusée (`prepare()`), et « Partagé » se cache (`TaskCreateUi::getSharedFields()`), comme la variété
	 * (`TaskCreateUi::getFields()`, `PlanningTaskAction.toggle()`).
	 * @param array $shared Le choix « Partagé » posté par culture (`shared[<culture>]`), comme le lit `prepare()`.
	 */
	public static function getNewForChoices(\structure\Structure $eStructure, \work\Action $eAction, \work\Category $eCategory, array $values, array $shared = []): \series\Task {

		$cultivations = [];
		$plants = [];

		foreach($values as $value) {

			['cultivation' => $cultivation, 'plant' => $plant] = self::readChoice($value);

			if($cultivation !== NULL) {
				$cultivations[] = $cultivation;
			} else if($plant !== NULL) {
				$plants[] = $plant;
			}

		}

		$cCultivation = \series\CultivationLib::getByIds(array_values(array_unique($cultivations)), [
			'id', 'structure',
			'series' => ['name', 'plants'],
			'plant' => ['name', 'fqn', 'vignette'],
		], index: 'id');

		foreach($cCultivation as $eCultivation) {

			$eCultivation
				->validate('canWrite')
				->validateProperty('structure', $eStructure);

		}

		$cPlant = \plant\PlantLib::getByIds(array_values(array_unique($plants)), index: 'id');

		foreach($cPlant as $ePlant) {
			$ePlant->validateProperty('structure', $eStructure);
		}

		$eTask = new \series\Task([
			'structure' => $eStructure,
			'action' => $eAction,
			'category' => $eCategory,
			'cVariety' => new \Collection(),
			'varietiesIntersect' => [],
			'cSize' => new \Collection(),
			'cCultivationShared' => $cCultivation->find(fn(\series\Cultivation $eCultivation) => $eCultivation['series']['plants'] > 1),
		]);

		$cCultivationVariety = $cCultivation->find(fn(\series\Cultivation $eCultivation) => (
			$eTask['cCultivationShared']->offsetExists($eCultivation['id']) === FALSE or
			var_filter($shared[$eCultivation['id']] ?? NULL, 'bool') === FALSE
		));

		if($cPlant->empty() and $cCultivationVariety->notEmpty()) {
			$eTask->merge(\series\SliceLib::getVarietiesByCultivations($cCultivationVariety));
		}

		$cPlantChosen = new \Collection();

		foreach($cCultivation as $eCultivation) {
			$cPlantChosen[$eCultivation['plant']['id']] = $eCultivation['plant'];
		}

		$cPlantChosen->appendCollection($cPlant);

		if($cPlantChosen->count() === 1) {
			$eTask['cSize'] = \plant\SizeLib::getByStructureAndPlant($eStructure, $cPlantChosen->first());
		}

		return $eTask;

	}

	/**
	 * « Nouvelle intervention » ouvert par « Plus d'options » du « + » (`origin=saisie`), rempli de ce que la phrase
	 * a déjà dit et que l'adresse porte :
	 * - la culture choisie, ou l'espèce hors série, en choix d'« Espèce ou série », bornée à la structure ;
	 * - les méthodes, le matériel et, à faire, le temps prévu, par `build()`, qui ne garde que ce que l'action
	 *   propose (`Task::methods`, `Task::tools`) ;
	 * - faite, le temps passé de la personne connectée (`timeOnline`, en heures), construit comme un temps de
	 *   travail (`Timesheet::time`), que « Temps de travail » pose sous elle.
	 * La description n'y est pas : texte libre, elle finirait dans les journaux avec l'adresse. Le « + » la pose dans
	 * le champ une fois le panneau ouvert (`fill`, `UtilOmnibox.fill()`), et `build()` la lit à l'enregistrement.
	 */
	public static function buildFromEntry(\structure\Structure $eStructure, \series\Task $eTask, string $week, string $status, ?int $cultivation, ?int $plant, array $query): void {

		$fw = new \FailWatch();

		$properties = ['methods', 'tools'];

		if($status === \series\Task::TODO) {
			$properties[] = 'timeExpected';
		}

		$eTask->build($properties, $query);

		$eTimesheet = new \series\Timesheet([
			'structure' => $eStructure,
			'time' => NULL,
		]);

		// `Timesheet::time` n'est pas nullable : `build()` refuserait l'absence de temps, qu'une phrase sans durée
		// laisse légitimement, et « Temps de travail » part alors vide.
		if($status === \series\Task::DONE and isset($query['time'])) {
			$eTimesheet->build(['time'], $query);
		}

		$fw->validate();

		$eTask['timeOnline'] = $eTimesheet['time'];

		$eTask['cMethod?'] = fn() => \work\MethodLib::askCollection($eTask['methods'], $eStructure);
		$eTask['cTool?'] = fn() => \work\ToolLib::askCollection($eTask['tools'], $eStructure);

		if($cultivation !== NULL) {

			self::chooseCultivation($eStructure, $eTask, $week, $cultivation);

		} else if($plant !== NULL) {

			$ePlant = \plant\PlantLib::getById($plant)->validateProperty('structure', $eStructure);

			// Une espèce entre seule dans `cCultivationChosen`, sans culture : les ids des deux modules ne s'y côtoient pas.
			$eTask['cCultivationChosen'] = new \Collection([$ePlant['id'] => $ePlant]);

		}

	}

	/**
	 * La culture choisie d'« Espèce ou série », bornée à la structure, dans la sélection que le champ affiche
	 * (`TaskQueryUi::getCultivation()`).
	 */
	public static function chooseCultivation(\structure\Structure $eStructure, \series\Task $eTask, string $week, int $cultivation): void {

		$eCultivation = \series\CultivationLib::getById($cultivation, ['id', 'structure', 'series'])
			->validate('canWrite')
			->validateProperty('structure', $eStructure);

		$eTask['cCultivationChosen'] = HarvestWeekLib::getForTaskSeries($eStructure, $eCultivation['series'], $week)
			->find(fn(\series\Cultivation $eCultivationSeries) => $eCultivationSeries['id'] === $cultivation);

	}

	/**
	 * Les pastilles sous le champ « Intervention » (piste F de R-CreationRapide) : les actions les plus fréquentes
	 * (`TaskDayLib::getActionsFrequent()`), parmi celles que le champ propose, chacune avec la catégorie qui part
	 * avec elle. Aucune quand le panneau s'ouvre sur une série et son action : il n'a alors pas de champ. Une action
	 * posée sans série, par le « + » d'un bloc ou le registre phytosanitaire, se rechoisit d'un clic (R-SaisieEtapes).
	 */
	public static function getShortcuts(\structure\Structure $eStructure, \series\Task $eTask): \Collection {

		if($eTask['series']->notEmpty() and $eTask['action']->notEmpty()) {
			return new \Collection();
		}

		$cCategory = TaskDayLib::getCategoriesForCreate($eStructure);

		return TaskDayLib::getActionsFrequent($eStructure, $cCategory, PlanningSetting::TASK_CREATE_SHORTCUTS);

	}

	/**
	 * Les semaines de « Quand » (piste F) autour de la semaine en cours, sur `\Clock` et non sur l'écran : la
	 * suivante pour À faire, la précédente pour Fait, celle qu'on vient de finir. Une semaine hors des saisons de
	 * la structure n'est pas proposée, `createCollection()` la refuserait.
	 *
	 * @return array [semaine => `current`, `next` ou `previous`]
	 */
	public static function getWeeks(\structure\Structure $eStructure, string $status): array {

		$weekCurrent = \Clock::week();

		$weeks = [
			$weekCurrent => 'current',
			toWeek(week_date_starts($weekCurrent).match($status) {
				\series\Task::TODO => ' + 7 days',
				\series\Task::DONE => ' - 7 days',
			}) => match($status) {
				\series\Task::TODO => 'next',
				\series\Task::DONE => 'previous',
			},
		];

		return array_filter($weeks, fn(string $week) => $eStructure->conf(\map\Configuration::class)->isSeasonValid(week_year($week)), ARRAY_FILTER_USE_KEY);

	}

	/**
	 * Les jours du panneau (`ReminderLib::getDays()`), chacun avec le statut qu'il propose (`status`, retour
	 * 244) : un jour passé est fait, aujourd'hui et un jour à venir sont à faire. Aujourd'hui à faire est une
	 * hypothèse, lecture littérale de « date dans le passé : fait ». Chacun dit aussi s'il peut
	 * porter une intervention faite (`done`, retour 258) : pas un jour à venir, que `createCollection()` refuse.
	 * Aujourd'hui est enfin le jour que Fait prend quand aucun jour qui peut l'être n'est choisi (`doneDefault`,
	 * arbitrage) : une semaine passée n'en a aucun, faute de savoir lequel de ses jours.
	 */
	public static function getDays(string $week): array {

		$today = \Clock::date();

		$days = ReminderLib::getDays($week);

		foreach($days as $date => $day) {
			$days[$date]['status'] = ($date < $today) ? \series\Task::DONE : \series\Task::TODO;
			$days[$date]['done'] = ($date <= $today);
			$days[$date]['doneDefault'] = ($date === $today);
		}

		return $days;

	}

	/**
	 * Le jour qu'une nouvelle intervention de la Semaine prend à l'ouverture du panneau : aujourd'hui quand la
	 * semaine le contient (`getDays()`, sur `\Clock`), aucun sur une semaine passée ou à venir. Ce qu'on ajoute
	 * à la semaine en cours depuis le planning, on vient en général de le faire : le panneau s'ouvre alors sur
	 * Fait, aujourd'hui (retour 392). Une semaine passée n'a pas de jour à proposer, une semaine à venir aucun
	 * jour qui puisse être fait.
	 */
	public static function getDateToday(array $days): ?string {

		foreach($days as $date => $day) {

			if($day['doneDefault']) {
				return $date;
			}

		}

		return NULL;

	}

	/**
	 * Une semaine peut porter une intervention faite tant qu'un de ses jours est passé ou est aujourd'hui (`getDays()`).
	 */
	public static function hasDone(string $week): bool {

		foreach(self::getDays($week) as $day) {

			if($day['done']) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Le jour posé à l'ouverture du panneau : aujourd'hui dans la semaine en cours (`getDateToday()`, retour 392).
	 * « + Fait », qui demande Fait (`$status`), ouvre une semaine passée sur son dernier jour, le plus proche de ce
	 * que l'on vient de faire. « + À faire » s'ouvre sur « Non défini » (piste F de R-CreationRapide) : ce qu'on
	 * prévoit a rarement déjà son jour.
	 */
	public static function getDateDefault(array $days, ?string $status): ?string {

		if($status === \series\Task::TODO) {
			return NULL;
		}

		$date = self::getDateToday($days);

		if($date === NULL and $status === \series\Task::DONE) {

			$date = array_key_last($days);

			if($days[$date]['done'] === FALSE) {
				return NULL;
			}

		}

		return $date;

	}

	/**
	 * L'état du panneau, qu'il ne change plus une fois ouvert (piste F de R-CreationRapide) : À faire quand il est
	 * demandé (`$status`, « + À faire »), sinon celui que propose le jour posé par l'adresse (`getDays()`), À faire
	 * sans jour. Fait peut être demandé par « + Fait », par « J'ai aussi fait » (retour 293) et par la Semaine en
	 * cours (`getDateToday()`, retour 392) ; il ne vaut que pour un jour qui peut le porter : un jour à venir reste
	 * à faire.
	 */
	public static function getStatus(array $days, ?string $date, ?string $status): string {

		if($status === \series\Task::TODO or $date === NULL) {
			return \series\Task::TODO;
		}

		if($status === \series\Task::DONE and $days[$date]['done']) {
			return \series\Task::DONE;
		}

		return $days[$date]['status'];

	}

	/**
	 * Les personnes du temps d'une intervention faite (retour 245), celles de la saisie d'une récolte dans la
	 * semaine de l'écran (`HarvestWeekLib::getTimeTeam()`, retour 254), dans la forme qu'en attend sa table
	 * (`HarvestEntryUi::getPeople()`) : la personne connectée montrée, les autres derrière « Ajouter une
	 * personne ». Vide quand la structure ne suit pas le temps : le panneau n'a pas de table, et
	 * `TimeTeamLib::prepare()` n'écrit aucun temps.
	 *
	 * Ouvert depuis la fiche de temps d'une personne (`$eUserFirst`, retour 293), le panneau la montre à la
	 * place de la personne connectée, en tête : on écrit le temps de la fiche que l'on regarde. La table
	 * épingle la personne marquée `isOnline` et propose toutes les autres (`HarvestEntryUi::getTimeAdd()`) :
	 * la marque va donc à la personne de la fiche, et la personne connectée passe derrière « Ajouter une
	 * personne ». Une personne sortie de la structure garde son onglet tant qu'elle a une présence dans la
	 * semaine, mais son temps ne s'écrit plus (`TimeTeamLib::getUsersForWeek()`) : la personne connectée
	 * reprend alors la tête.
	 */
	public static function getTimeUsers(\structure\Structure $eStructure, string $week, \user\User $eUserFirst = new \user\User()): \Collection {

		if($eStructure->hasTime() === FALSE) {
			return new \Collection();
		}

		$cUserTeam = HarvestWeekLib::getTimeTeam($eStructure, $week);

		if($eUserFirst->empty() or $cUserTeam->offsetExists($eUserFirst['id']) === FALSE) {
			$eUserFirst = \user\ConnectionLib::getOnline();
		}

		$cUser = new \Collection([
			$eUserFirst['id'] => $cUserTeam[$eUserFirst['id']]
		]);

		foreach($cUserTeam as $userId => $eUser) {

			if($cUser->offsetExists($userId) === FALSE) {
				$cUser[$userId] = $eUser;
			}

		}

		foreach($cUser as $eUser) {

			$eUser['isOnline'] = $eUser->is($eUserFirst);
			$eUser['worked'] = FALSE;
			$eUser['timeLine'] = $eUser['isOnline'] ? 'shown' : 'hidden';

		}

		return $cUser;

	}

	/**
	 * « Nouvelle intervention » dans la semaine choisie sous « Quand » (`$when`), faite ou à faire (`status`, retour 244).
	 *
	 * À faire, au jour choisi (`day`) ou sans jour, avec son temps prévu et sa répétition. Faite, au jour
	 * choisi, qui ne peut être ni absent ni à venir, avec le temps de chaque
	 * personne (`time[<user>]`, `TimeTeamLib::prepare()`). Une récolte peut se créer faite (retour 248), sans sa
	 * quantité, qui se saisit au pavé (« + Récolté »).
	 *
	 * Une intervention par culture choisie (`cultivation[]`), toutes de la même action, du même jour et de
	 * la même description, chacune avec sa répétition ; aucune culture en donne une seule, hors série. Une
	 * culture dite « Partagé » donne l'intervention de sa série (`prepare()`, retour 256).
	 * Toutes se construisent avant la première écriture, et s'écrivent ensemble ou pas du tout : une culture
	 * refusée n'en laisse créer aucune.
	 */
	public static function createCollection(\structure\Structure $eStructure, string $when, array $input): \Collection {

		if($eStructure->conf(\map\Configuration::class)->isSeasonValid(week_year($when)) === FALSE) {
			throw new \NotExpectedAction('Invalid week');
		}

		$day = $input['day'] ?? '';

		if($day !== '' and in_array($day, week_dates($when), TRUE) === FALSE) {
			throw new \NotExpectedAction('Day out of the week');
		}

		$status = var_filter($input['status'] ?? NULL, [\series\Task::TODO, \series\Task::DONE], \series\Task::TODO);

		$fw = new \FailWatch();

		if($status === \series\Task::TODO) {

			// « Non planifié » ne pose ni semaine ni jour : `when` reste la semaine que « Quand » montre.
			if(var_filter($input['unplanned'] ?? NULL, 'bool')) {
				$input['planned'] = NULL;
			} else {
				$input['planned'] = ($day === '') ? ['week' => $when] : ['date' => $day];
			}

		} else {

			if($day === '') {
				\series\Task::fail('done.day');
			} else if($day > \Clock::date()) {
				\series\Task::fail('done.future');
			}

			$input['done'] = ['date' => $day];

		}

		$fw->validate();

		$choices = [];

		foreach(var_filter($input['cultivation'] ?? NULL, 'array') as $value) {

			['cultivation' => $cultivation, 'plant' => $plant] = self::readChoice($value);

			if($cultivation === NULL and $plant === NULL) {
				continue;
			}

			$choices[] = (string)$value;

		}

		$choices = array_values(array_unique($choices));

		if(count($choices) > \series\SeriesSetting::TASK_CREATE_LIMIT) {
			\series\Task::fail('cultivation.tooMany');
		}

		$fw->validate();

		$cTask = new \Collection();

		// Deux cultures d'une même série dites « Partagé » désignent la même intervention de la série.
		$seriesShared = [];

		foreach(($choices === []) ? [NULL] : $choices as $choice) {

			$input['cultivation'] = $choice;

			$eTask = self::prepare($eStructure, $input, $status);

			$fw->validate();

			if($eTask['shared']) {

				if(in_array($eTask['series']['id'], $seriesShared, TRUE)) {
					continue;
				}

				$seriesShared[] = $eTask['series']['id'];

			}

			$cTask[] = $eTask;

		}

		$cTimesheet = match($status) {
			\series\Task::DONE => TimeTeamLib::prepare($eStructure, TimeTeamLib::getUsersForWeek($eStructure, $when), $day, $input),
			\series\Task::TODO => new \Collection()
		};

		$fw->validate();

		\series\Task::model()->beginTransaction();

		\series\TaskLib::createCollection($cTask);

		// Le temps de plusieurs interventions faites se partage à parts égales, une récolte comprise : sa quantité se
		// saisit au pavé, par « + Récolté » (décidé le 2026-12-08)
		TimeTeamLib::createForTasks($cTask, $cTimesheet, 'fair');

		\series\Task::model()->commit();

		return $cTask;

	}

	/**
	 * Le message d'une création hors de l'écran (décision du 24/10) : la réponse ne redessine que ce que l'écran
	 * montre, et une intervention d'une autre semaine n'y paraît pas. Le message nomme sa semaine, et son année
	 * quand elle n'est pas celle de l'écran ; rien quand l'intervention entre dans l'écran.
	 *
	 * @param array $weeksShown Les semaines que l'écran montre, la sienne ou celles de l'Année.
	 * @return ?array Les options du message (`AlertUi::getSuccess()`), NULL sans message.
	 */
	public static function getSuccessOutside(\Collection $cTask, string $when, array $weeksShown): ?array {

		$eTask = $cTask->first();

		// Une intervention non planifiée n'a de place dans aucune semaine.
		if($eTask['status'] === \series\Task::TODO and $eTask['plannedWeek'] === NULL) {
			return [
				'week' => NULL,
				'count' => $cTask->count(),
			];
		}

		if(in_array($when, $weeksShown, TRUE)) {
			return NULL;
		}

		return [
			'week' => week_number($when),
			'year' => (week_year($when) === week_year($weeksShown[0])) ? NULL : week_year($when),
			'count' => $cTask->count(),
		];

	}

	/**
	 * Une intervention de « Nouvelle intervention », pour un seul choix d'« Espèce ou
	 * série » (`cultivation`). Une culture dite « Partagé » (`shared[<culture>]`, `TaskCreateUi::getShared()`,
	 * retour 256) donne, comme dans l'ancien formulaire, une intervention de sa série sans culture ni espèce
	 * (`shared`), qui suppose une série de plusieurs cultures et une autre action que la récolte.
	 */
	public static function prepare(\structure\Structure $eStructure, array $input, string $status): \series\Task {

		$fw = new \FailWatch();

		$eCategory = \work\CategoryLib::getByStructure($eStructure, id: var_filter($input['category'] ?? NULL, 'int'));

		if($eCategory->empty()) {
			\series\Task::fail('action.check');
		}

		$fw->validate();

		['cultivation' => $cultivation, 'plant' => $plant] = self::readChoice($input['cultivation'] ?? NULL);

		$fw->validate();

		if($plant !== NULL) {

			if($eCategory['fqn'] !== CATEGORIE_CULTURE) {
				\series\Task::fail('plant.category');
			}

			$fw->validate();

			$input['plant'] = $plant;

		}

		// Les unités et les poids : une récolte créée recalcule le récolté de sa culture (`TaskLib::recalculateHarvest()`).
		// La densité fonde le partage d'une récolte de plusieurs séries par le nombre de plants (`TaskBatchLib::fillBases()`).
		$eCultivation = \series\CultivationLib::getById($cultivation, [
			'id', 'structure', 'mainUnit', 'unitWeight', 'bunchWeight', 'density',
			'series' => \series\Series::getSelection(),
			'plant' => ['name'],
		]);

		if($cultivation !== NULL and $eCultivation->empty()) {
			\series\Task::fail('cultivation.unknown');
		}

		$fw->validate();

		if($eCultivation->notEmpty()) {

			$eCultivation
				->validate('canWrite')
				->validateProperty('structure', $eStructure);

			if($eCategory['fqn'] !== CATEGORIE_CULTURE) {
				\series\Task::fail('cultivation.category');
			}

			$fw->validate();

		}

		$shared = ($eCultivation->notEmpty() and var_filter($input['shared'][$eCultivation['id']] ?? NULL, 'bool'));

		if($shared) {

			// Une série d'une seule culture n'a pas d'intervention partagée.
			if($eCultivation['series']['plants'] === 1) {
				\series\Task::fail('cultivation.check');
			}

			$fw->validate();

			// Le choix des variétés vaut pour les cultures choisies, et une intervention de la série n'en a pas
			// (`Task::variety`) : celle du panneau ne la concerne pas.
			$input['variety'] = NULL;

		}

		$eTask = new \series\Task([
			'structure' => $eStructure,
			'category' => $eCategory,
			'series' => $eCultivation->empty() ? new \series\Series() : $eCultivation['series'],
			'season' => $eCultivation->empty() ? NULL : $eCultivation['series']['season'],
			'cultivation' => $shared ? new \series\Cultivation() : $eCultivation,
			'plant' => ($eCultivation->empty() or $shared) ? new \plant\Plant() : $eCultivation['plant'],
			'status' => $status,
			'shared' => $shared,
			'harvest' => NULL,
			'harvestUnit' => NULL,
			// Une intervention neuve n'a rien récolté, ce que `\series\TaskLib::fillHarvestDates()` ne peut pas lire
			// en base sans identifiant.
			'harvestDates' => [],
		]);

		$eTask->validate('canCreate');

		// L'unité d'une récolte ne vaut que pour l'intervention qui reçoit une quantité, et le panneau n'en saisit
		// aucune : elle se construit avec la quantité, au pavé.
		$eTask->build(array_values(array_diff(\series\TaskLib::getPropertiesCreate()($eTask), ['harvestUnit'])), $input, new \PropertyList('create'));

		$fw->validate();

		// Une récolte se saisit sur une espèce, et `plant` ne se construit pas quand la série est posée
		// (`TaskLib::getPropertiesCreate()`) : le panneau ne propose pas « Partagé » pour une récolte, ce refus le garde.
		if($shared and $eTask['action']['fqn'] === ACTION_RECOLTE) {
			\series\Task::fail('harvestConsistency.plant');
		}

		return $eTask;

	}

	/**
	 * Un choix du champ « Espèce ou série », qui n'a qu'un nom pour deux sortes de valeurs : l'identifiant
	 * d'une culture, ou `plant:<id>` pour une espèce hors série (`TaskQueryUi::getPlant()`). Une
	 * valeur vide ne choisit rien.
	 *
	 * @return array ['cultivation' => ?int, 'plant' => ?int]
	 */
	public static function readChoice(mixed $value): array {

		$plant = self::readPlant($value);

		if($plant !== NULL) {
			return ['cultivation' => NULL, 'plant' => $plant];
		}

		$cultivation = var_filter($value, '?int');

		// var_filter() rend NULL pour une valeur vide comme pour une valeur illisible, et seule la vide ne choisit rien.
		if(
			($cultivation === NULL and $value !== NULL and $value !== '') or
			($cultivation !== NULL and $cultivation <= 0)
		) {
			\series\Task::fail('cultivation.unknown');
		}

		return ['cultivation' => $cultivation, 'plant' => NULL];

	}

	/**
	 * L'espèce d'un choix d'« Espèce ou série » écrit `plant:<id>`, ou rien.
	 */
	public static function readPlant(mixed $value): ?int {

		if(is_string($value) and preg_match('/^plant:([0-9]+)$/', $value, $match) === 1) {
			return (int)$match[1];
		}

		return NULL;

	}

	/**
	 * Les espèces de la recherche, par leur nom ou un de leurs alias (`PlantLib::getFromQuery()`), et par leur
	 * nom sans rien de tapé, dès l'ouverture de la liste (retour 243). Les espèces écartées le sont avant la
	 * coupe, qui garde ainsi sa pleine mesure, et que `$all` lève.
	 *
	 * @return array [les espèces retenues, combien d'autres la coupe laisse de côté]
	 */
	public static function getPlantsForQuery(\structure\Structure $eStructure, string $name, array $plantsExcluded = [], bool $all = FALSE): array {

		$cPlantFound = \plant\PlantLib::getFromQuery($name, $eStructure, properties: ['id', 'name', 'fqn', 'vignette'])
			->find(fn(\plant\Plant $ePlant) => in_array($ePlant['id'], $plantsExcluded, TRUE) === FALSE);

		if($all) {
			return [$cPlantFound, 0];
		}

		$cPlant = $cPlantFound->find(limit: PlanningSetting::TASK_QUERY_PLANTS);

		return [$cPlant, $cPlantFound->count() - $cPlant->count()];

	}

}
?>
