<?php
new \structure\StructurePage()
	->read('tasks', function($data) {

		$data->e->validate('canAnalyzeProduction', 'canPersonalData');
		\structure\StructureLib::connectDatabase($data->e);

		$data->page = GET('page', 'int');

		$data->year = GET('year', 'int');
		$data->month = GET('month', fn($value) => Filter::check(['int', 'min' => 1, 'max' => 12], $value));
		$data->week = GET('week', fn($value) => Filter::check('?week', $value));
		$data->years = \series\AnalyzeLib::getYears($data->e);

		$data->eStructure = $data->e;

		$data->cUserStructure = \hr\TeammateLib::getUsersForPlanning($data->e);

		// Le filtre nomme une personne de l'équipe, ou une personne qui a saisi du temps dans la structure : les liens
		// de l'analyse du temps de travail mènent aussi à qui l'a quittée
		if(get_exists('user')) {

			$eUser = GET('user', 'user\User');

			if(
				$eUser->empty() or
				(
					$data->cUserStructure->offsetExists($eUser['id']) === FALSE and
					\series\TimesheetLib::existsByUser($data->e, $eUser) === FALSE
				)
			) {
				throw new NotExpectedAction('Invalid user');
			}

			$eUser = \user\UserLib::getById($eUser);

		} else {
			$eUser = new \user\User();
		}

		$data->search = new Search([
			'year' => $data->year,
			'month' => $data->month,
			'week' => $data->week,
			'plant' => get_exists('plant') ? \plant\PlantLib::getById(GET('plant'))->validateProperty('structure', $data->eStructure) : NULL,
			'user' => $eUser,
			'action' => get_exists('action') ? \work\ActionLib::getByStructure($data->eStructure, id: GET('action'))->validate() : NULL,
			'series' => get_exists('series') ? \series\SeriesLib::getById(GET('series'), ['id', 'name', 'structure'])->validateProperty('structure', $data->eStructure) : NULL,
			'category' => get_exists('category') ? \work\CategoryLib::getByStructure($data->eStructure, id: GET('category'))->validate() : NULL,
			'status' => \series\Task::GET('status', 'status'),
		]);

		if(get_exists('noSeries')) {
			$data->search->set('series', new \series\Series());
		}

		[$data->cTask, $nTask] = \series\TaskLib::getByStructure($data->e, $data->page, $data->search);

		\work\ActionLib::getMainByStructure($data->e);

		$data->pages = $nTask / 100;

		throw new ViewAction($data);

	});
?>
