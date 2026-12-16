<?php
new Page()
	->post('getFields', function($data) {

		$eStructure = \structure\StructureLib::getById(POST('structure'));

		\structure\StructureLib::connectDatabase($eStructure, migrate: $eStructure->canRead());

		$eAction = \work\ActionLib::getById(POST('action'))->validateProperty('structure', $eStructure);

		// Le formulaire « Modifier » poste l'intervention : revenir à son action retrouve ce qu'elle porte
		// en base, que les champs redessinés pour une autre action n'ont pas gardé.
		$eTaskSaved = \series\TaskLib::getById(POST('id'));

		if($eTaskSaved->notEmpty()) {
			$eTaskSaved
				->validate('canWrite')
				->validateProperty('structure', $eStructure);
		}

		if($eTaskSaved->notEmpty() and $eTaskSaved['action']->is($eAction)) {
			$values = $eTaskSaved->extracts(['tools', 'products', 'methods']);
		} else {
			$values = [
				'tools' => [],
				'products' => [],
				'methods' => []
			];
		}

		$data->eTask = new \series\Task([
			'structure' => $eStructure,
			'action' => $eAction
		] + $values);

		$data->eTask->validate('canWrite');

		$data->eTask['hasTools'] = \work\ToolLib::getForWork($eStructure, $eAction, $values['tools']);
		$data->eTask['hasProducts'] = \work\ToolLib::getProductsForWork($eStructure, $eAction, $values['products']);
		$data->eTask['hasMethods'] = \work\MethodLib::getForWork($eStructure, $eAction);

		$data->eTask['cTool?'] = fn() => \work\ToolLib::askCollection($values['tools'], $eStructure);
		$data->eTask['cProduct?'] = fn() => \work\ToolLib::askCollection($values['products'], $eStructure);
		$data->eTask['cMethod?'] = fn() => \work\MethodLib::askCollection($values['methods'], $eStructure);

		throw new \ViewAction($data);

	});

/**
 * Où revenir après une suppression depuis la page d'une intervention du nouveau planning
 * (`\planning\TaskDetailUi::ORIGIN`) : sa semaine, celle de sa réalisation avant celle prévue, ou la semaine
 * en cours quand elle n'en a pas. Seul le client sait si la page est seule ou ouverte au-dessus d'un écran, qu'il
 * recharge alors comme ailleurs (`PlanningTaskDetail.deleted()`). Les autres lieux n'ont pas d'adresse de retour.
 */
$getUrlBack = function(\series\Task $eTask): ?string {

	if(POST('origin') !== \planning\TaskDetailUi::ORIGIN) {
		return NULL;
	}

	return \planning\TaskWeekUi::url($eTask['structure'], $eTask['doneWeek'] ?? $eTask['plannedWeek']);

};

new \series\TaskPage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \series\TaskLib::getById(INPUT('id', 'int'))->validateProperty('structure', $data->eStructure))
	->read('following', function($data) {

		$data->cTaskFollowing = \series\TaskLib::getFollowing($data->e);
		$data->cCultivationFollowing = ($data->e['series']->notEmpty() and $data->e['plannedWeek'] !== NULL) ?
			\series\CultivationLib::getFollowingHarvest(new Collection([$data->e['series']]), $data->e['plannedWeek']) :
			new Collection();

		throw new ViewAction($data);

	})
	->write('doIncrementPlanned', function($data) {

		$data->e->validate('acceptPostpone');

		$fw = new FailWatch();

		$increment = POST('increment', 'int');

		if(POST('mode', ['only', 'following'], 'following') === 'only') {
			\series\TaskLib::incrementPlannedCollection(new Collection([$data->e]), $increment);
		} else {
			\series\TaskLib::incrementPlannedFollowing($data->e, $increment);
		}

		$fw->validate();

		throw new ReloadAction();

	})
	// Le plateau d'un semis en pépinière, choisi dans la liste de la Pépinière : une intention, « ce plateau », et non le
	// matériel entier, que doUpdate reconstruirait avec toutes les propriétés du formulaire
	->write('doUpdateTray', function($data) {

		$fw = new FailWatch();

		\series\TaskLib::updateTray($data->e, POST('tool', 'int'));

		$fw->validate();

		throw new ReloadAction();

	})
	->read('getVarietiesField', function($data) {

		$data->eCultivation = \series\CultivationLib::getById(POST('cultivation'))->validateProperty('series', $data->e['series']);

		if($data->eCultivation->notEmpty()) {
			$data->eCultivation['cSlice'] = \series\SliceLib::getByCultivation($data->eCultivation);
		}

		throw new \ViewAction($data);

	}, method: 'post')
	->update(function($data) {

		if($data->e['series']->empty()) {

			$data->cZone = \map\ZoneLib::getByStructure($data->e['structure']);
			\map\PlotLib::putFromZone($data->cZone);

		} else {

			$data->e['series']['cCultivation'] = \series\CultivationLib::getBySeries($data->e['series']);

			if($data->e['cultivation']->notEmpty()) {
				$data->e['cultivation']['cSlice'] = \series\SliceLib::getByCultivation($data->e['cultivation']);
			}

			$data->cZone = new Collection();

			// La variété se replie sur son nom (`TaskUi::getVarietyFold()`).
			if($data->e['variety']->notEmpty()) {
				$data->e['variety'] = \plant\VarietyLib::getById($data->e['variety']);
			}

		}

		if($data->e['plant']->empty()) {
			$data->e['cSize'] = new Collection();
		} else {
			$data->e['cSize'] = \plant\SizeLib::getByStructureAndPlant($data->e['structure'], $data->e['plant']);
		}

		$data->e['hasMethods'] = \work\MethodLib::getForWork($data->e['structure'], $data->e['action']);
		$data->e['hasTools'] = \work\ToolLib::getForWork($data->e['structure'], $data->e['action'], $data->e['tools']);
		$data->e['hasProducts'] = \work\ToolLib::getProductsForWork($data->e['structure'], $data->e['action'], $data->e['products']);

		\series\TaskLib::fillTreatmentFromProducts($data->e, $data->e['cProduct?']());

		// « Intervention » et « Quand » de « Nouvelle intervention » : les actions fréquentes de la catégorie, une
		// récolte ne changeant pas d'action, et les semaines autour de celle de l'intervention, ou de la semaine en
		// cours pour une intervention à faire qui n'est pas planifiée.
		if($data->e['action']['fqn'] === ACTION_RECOLTE) {
			$data->cActionShortcut = new Collection();
		} else {
			$data->cActionShortcut = \planning\TaskDayLib::getActionsFrequent($data->e['structure'], \planning\TaskDayLib::getCategoriesForUpdate($data->e['structure'], $data->e['category']), \planning\PlanningSetting::TASK_CREATE_SHORTCUTS);
		}

		[$week, $data->date] = match($data->e['status']) {
			\series\Task::TODO => [$data->e['plannedWeek'], $data->e['plannedDate']],
			\series\Task::DONE => [$data->e['doneWeek'], $data->e['doneDate']],
		};

		$data->unplanned = ($week === NULL);
		$data->when = $week ?? \Clock::week();
		$data->weeks = \planning\TaskCreateLib::getWeeks($data->e['structure'], $data->e['status']);
		$data->days = \planning\TaskCreateLib::getDays($data->when);

		throw new ViewAction($data);

	})
	->doUpdate(fn($data) => throw new BackAction(highlight: [
		'#task-'.$data->e['id'].'-presentation',
		'#planning-task-detail-intervention[data-task="'.$data->e['id'].'"]',
		'.flow-timeline-row[data-task="'.$data->e['id'].'"] > .flow-timeline-card',
		'.planning-task[data-task="'.$data->e['id'].'"]',
		'#analyze-task-'.$data->e['id'],
		'#treatment-task-'.$data->e['id'],
	]))
	->quick(['description', 'doneDate' => ['done']])
	->update(function($data) {

		if($data->e['series']->empty()) {
			throw new NotExpectedAction('No series');
		}

		$data->cCultivation = \series\CultivationLib::getBySamePlants($data->e['structure'], $data->e['season'], $data->e['plant']);

		throw new ViewAction($data);

	}, page: 'updateCultivation')
	->doUpdateProperties('doUpdateCultivation', function(\series\Task $e): array {

		// Une récolte hors série rejoint une série par « Associer » de l'écran Récoltes, qui recalcule la série, jamais par ce formulaire.
		if($e['series']->empty()) {
			throw new NotExpectedAction('No series');
		}

		return ['cultivation'];

	}, fn($data) => throw new ViewAction($data))
	->doUpdateProperties('doUpdateTreatment', ['treatment', 'treatmentStart', 'treatmentStop', 'treatmentReentry', 'treatmentBbch'], fn($data) => throw new ReloadAction('series', 'Task::treatmentUpdated'))
	->write('doCheck', function($data) {

		\series\TaskLib::updateCheck($data->e, POST('position', 'int'), POST('check', 'bool'));

		throw new ViewAction($data);

	})
	->doDelete(function($data) use($getUrlBack) {

		$data->urlBack = $getUrlBack($data->e);

		throw new ViewAction($data);

	})
	->write('doDeleteRepeat', function($data) use($getUrlBack) {

		\series\TaskLib::deleteRepeat($data->e);

		$data->urlBack = $getUrlBack($data->e);

		throw new ViewAction($data, ':doDelete');

	}, validate: ['canDelete']);

(new Page(function($data) {

		\structure\StructureLib::load($data);

		$data->c = \series\TaskLib::getByIds(REQUEST('ids', 'array'), properties: \series\Task::getSelection() + [
			'cccPlace' => \series\PlaceLib::delegateByTask()
		])->validateProperty('structure', $data->eStructure);

		\series\Task::validateBatch($data->c);

		// La page d'une série d'où part le geste se lit avant toute écriture, que sa réponse redessinera ; les
		// panneaux « Une autre semaine » et « Décaler davantage » la réémettent.
		if(REQUEST('origin') === 'serie') {
			$data->eSeries = \series\SeriesLib::getById(REQUEST('series', 'int'))
				->validate('canRead')
				->validateProperty('structure', $data->eStructure);
		} else {
			$data->eSeries = new \series\Series();
		}

	}))
	->get('updateHarvestCollection', function($data) {

		$data->c->validate('canWrite');
		$data->c->setColumn('harvestDate', GET('date', default: \Clock::date()));

		\series\Task::validateSameAction($data->c, \work\ActionLib::getByStructure($data->eStructure, fqn: ACTION_RECOLTE));
		\series\Task::validateSameHarvest($data->c);

		\series\TaskLib::fillDistribution($data->c);

		$data->cProductStock = \product\StockLib::getCompatibleProducts($data->c->first());

		$data->eProductBookmark = \product\StockLib::getBookmark($data->c->first());

		\work\ActionLib::getMainByStructure($data->eStructure);

		throw new ViewAction($data);

	})
	->post('doUpdateHarvestCollection', function($data) {

		$data->c->validate('canWrite');

		$eAction = \work\ActionLib::getByStructure($data->eStructure, fqn: ACTION_RECOLTE);

		\series\Task::validateSameAction($data->c, $eAction);
		\series\Task::validateSameHarvest($data->c);

		\series\TaskLib::fillHarvestDates($data->c);
		\series\TaskLib::fillDistribution($data->c);

		$data->harvestDate = POST('harvestDate');
		$data->harvestMore = POST('harvestMore', 'float', 0.0);

		$fw = new FailWatch();

		\series\TaskLib::buildHarvests(
			$data->c,
			$data->harvestMore,
			$data->harvestDate,
			POST('harvestUnit'),
			POST('distribution', ['area', 'plant', 'fair'], 'fair')
		);

		$fw->validate();

		foreach($data->c as $e) {
			\series\TaskLib::update($e, ['harvest', 'harvestUnit']);
		}

		if(post_exists('stock')) {

			$productStock = POST('stock', '?int');

			if($productStock !== NULL) {

				$eProductStock = \product\ProductLib::getById($productStock)
					->validate('acceptStock', onFail: fn() => \series\Task::fail('stock.check'))
					->validateProperty('structure', $data->eStructure);

			} else {
				$eProductStock = new \product\Product();
			}

			$fw->validate();

			// Mise à jour du stock
			if($data->harvestMore !== 0.0) {

				if($eProductStock->notEmpty()) {

					\product\StockLib::increment($eProductStock, $data->harvestMore, new \product\Stock([
						'comment' => $eAction['name']
					]), zeroIfNegative: TRUE);

				}

			}

			// Mise à jour du marquage ou non en favori du stock
			if(POST('stockRemember', 'bool')) {
				\product\StockLib::remember($data->c->first(), $eProductStock);
			} else {
				\product\StockLib::forget($data->c->first());
			}

		}

		throw new ViewAction($data);

	})
	->post('doUpdateTodoCollection', function($data) {

		$data->c->validate('isDone', 'canWrite');

		\series\TaskLib::updateTodoCollection($data->c);

		seriesTaskReload($data);

	})
	->post('doUpdateDoneCollection', function($data) {

		$data->c->validate('isTodo', 'canWrite');

		// Le « Fait ! » d'une sélection ne poste pas toujours de semaine : c'est la semaine courante, comme pour `getDoneSql()`,
		// qu'un traitement avec produit refuse, faute d'un jour choisi.
		$doneWeek = \series\Task::POST('doneWeek', 'doneWeek', fn() => throw new NotExpectedAction('Invalid week'));

		if($doneWeek === NULL) {
			\series\TaskLib::validateDoneSelection($data->c);
		}

		$newDone = $doneWeek ?? \Clock::week();

		// Un traitement que la semaine laisserait sans jour demande d'abord son jour, sans rien écrire. Plusieurs
		// interventions cochées ensemble n'ont pas de bulle et se refusent.
		$doneDate = \series\TaskLib::checkDoneDate(POST('doneDate'), $newDone);

		if(
			$doneDate === NULL and
			\series\TaskLib::getDoneDayMissing($data->c, $newDone)->notEmpty()
		) {

			if($data->c->count() > 1) {
				\series\TaskLib::validateDoneDay($data->c, $newDone);
			}

			\series\TaskLib::validateDoneWeekPast($newDone);

			$data->eTask = $data->c->first();
			$data->doneWeek = $newDone;
			$data->days = \planning\TaskCreateLib::getDays($newDone);

			throw new ViewAction($data, ':doUpdateDoneDay');

		}

		\series\TaskLib::updateDoneCollection($data->c, $newDone, $doneDate);

		seriesTaskReload($data);

	})
	->get('updatePlannedCollection', function($data) {

		$data->c->validate('isTodo', 'canWrite');

		throw new ViewAction($data);

	})
	->post('doUpdatePlannedCollection', function($data) {

		$data->c->validate('isTodo', 'canWrite');

		$fw = new FailWatch();

		$e = new \series\Task();
		$e->build(['plannedWeek'], $_POST);

		$fw->validate();

		\series\TaskLib::updatePlannedCollection($data->c, $e['plannedWeek']);

		seriesTaskReload($data, 'panel-task-planned');

	})
	->get('incrementPlannedCollection', function($data) {

		$data->c->validate('acceptPostpone', 'canWrite');

		throw new ViewAction($data);

	})
	->post('doIncrementPlannedCollection', function($data) {

		$data->c->validate('acceptPostpone', 'canWrite');

		$fw = new FailWatch();

		\series\TaskLib::incrementPlannedCollection($data->c, POST('increment', 'int'));

		$fw->validate();

		seriesTaskReload($data, 'panel-task-increment');

	})
	->post('doUpdateUserCollection', function($data) {

		$data->c->validate('isTodo', 'canWrite');

		$fw = new FailWatch();

		[$eUser, $action] = \planning\TaskBatchLib::getUser($data->eStructure, $_POST, $data->c);

		$fw->validate();

		\series\TaskLib::updateUser($data->c, $eUser, $action);

		if($data->eSeries->notEmpty()) {
			seriesTaskRespond($data, $data->eSeries);
		}

		throw new ViewAction($data);

	})
	->post('doDeleteCollection', function($data) {

		$data->c->validate('canDelete');

		\series\TaskLib::deleteCollection($data->c);

		seriesTaskReload($data);

	});

new \series\TaskPage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \series\TaskLib::getById(INPUT('id', 'int'))->validateProperty('structure', $data->eStructure))
	->read('getStockField', function($data) {

		$data->e['harvestUnit'] = \series\Task::POST('harvestUnit', 'harvestUnit', fn() => throw new NotExpectedAction('Invalid unit'));

			$data->cProductStock = \product\StockLib::getCompatibleProducts($data->e);
			$data->eProductBookmark = \product\StockLib::getBookmark($data->e);

		throw new \ViewAction($data);

	}, method: 'post', validate: ['canWrite']);

/**
 * Les envois des panneaux du nouveau planning ouverts depuis la page d'une série (R-FicheSerie) : « Nouvelle
 * intervention », Temps et Récolte. Ils écrivent comme leurs routes du planning (`planning/taskWeek`), sous les mêmes
 * contrôles, recopiés comme le Jour les recopie, et la réponse redessine la page de la série au lieu de la Semaine.
 * La semaine est celle que le panneau réémet, que rien ne borne d'autre que la saison.
 */
new Page(function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		$data->eStructure->validate('canPlanningLimited');

		$data->week = POST('week', fn($value) => Filter::check('week', $value)) ?? throw new NotExpectedAction('Invalid week');

		if($data->eStructure->conf(\map\Configuration::class)->isSeasonValid(week_year($data->week)) === FALSE) {
			throw new NotExpectedAction('Invalid week');
		}

		$data->eSeries = \series\SeriesLib::getById(POST('series', 'int'))
			->validate('canRead')
			->validateProperty('structure', $data->eStructure);

	})
	/**
	 * Comme `planning/taskWeek:doCreate` : `TaskCreateLib::createCollection()` refuse une semaine hors saison et un
	 * jour hors de la semaine.
	 */
	->post('doCreateSheet', function($data) {

		if(new \series\Task(['structure' => $data->eStructure])->canCreate() === FALSE) {
			throw new NotAllowedAction();
		}

		$when = POST('when', fn($value) => Filter::check('week', $value)) ?? throw new NotExpectedAction('Invalid week');

		\planning\TaskCreateLib::createCollection($data->eStructure, $when, $_POST);

		seriesTaskRespond($data, $data->eSeries, 'panel-planning-task-create');

	})
	/**
	 * Comme `planning/taskWeek:doBatchTime`.
	 */
	->post('doBatchTimeSheet', function($data) {

		$data->eStructure->validate('hasTime');

		$cTask = \planning\TaskBatchLib::getByIds($data->eStructure, POST('ids', 'array'));
		$cTask->validate('canRead');

		$eUser = \user\ConnectionLib::getOnline();

		new \series\Timesheet([
			'structure' => $data->eStructure,
			'user' => $eUser,
		])->validate('canWrite', 'acceptWrite');

		$cUser = \planning\TimeTeamLib::getUsersForWeek($data->eStructure, $data->week, $cTask);

		\planning\TaskBatchLib::fillTimes($cTask, $data->week, $cUser);
		\planning\TaskBatchLib::prepareTimes($data->eStructure, $cTask, $data->week, $cUser, $_POST);

		\planning\TaskBatchLib::writeTimes($data->eStructure, $cTask, $data->week);

		seriesTaskRespond($data, $data->eSeries, 'panel-planning-batch-time');

	})
	/**
	 * Comme `planning/taskWeek:doBatchHarvest`.
	 */
	->post('doBatchHarvestSheet', function($data) {

		$cTask = \planning\TaskBatchLib::getByIds($data->eStructure, POST('ids', 'array'));
		$cTask->validate('canWrite');

		\planning\TaskBatchLib::validateHarvests($cTask);

		if($data->week > \Clock::week()) {
			throw new NotExpectedAction('Future week');
		}

		$eUser = \user\ConnectionLib::getOnline();

		if($data->eStructure->hasTime()) {
			new \series\Timesheet([
				'structure' => $data->eStructure,
				'user' => $eUser,
			])->validate('canWrite', 'acceptWrite');
		}

		\planning\TaskBatchLib::fillTimes($cTask, $data->week);

		// Les minutes de la case Temps du pavé, en heures de la personne connectée
		$fw = new FailWatch();

		$input = \planning\HarvestWeekLib::getKeypadInput($_POST);

		$fw->validate();

		$harvest = \planning\TaskBatchLib::prepareHarvests($data->eStructure, $cTask, $data->week, $input);

		\planning\TaskBatchLib::writeHarvests($harvest);

		seriesTaskRespond($data, $data->eSeries, 'planning-harvest-keypad');

	});

/**
 * La réponse d'un geste fait depuis la page d'une série (`origin=serie`, `TaskUi::getBatch()`) : la page relue, dont
 * les blocs qui lisent les interventions se redessinent (`series/series:doSheet`).
 */
function seriesTaskRespond(\stdClass $data, \series\Series $eSeries, ?string $panel = NULL): void {

	\series\SeriesLib::fillSheet($eSeries, $data->eStructure);

	$data->eSeries = $eSeries;
	$data->panel = $panel;

	throw new \ViewAction($data, 'series/series:doSheet');

}

/**
 * Un geste de la barre de sélection : la page d'une série se redessine, et ferme le panneau d'où part le geste que
 * le rechargement de l'ancien planning faisait disparaître.
 */
function seriesTaskReload(\stdClass $data, ?string $panel = NULL): void {

	if($data->eSeries->notEmpty()) {
		seriesTaskRespond($data, $data->eSeries, $panel);
	}

	throw new ReloadAction();

}
?>
