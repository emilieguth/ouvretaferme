<?php
new Page(function($data) {

	\structure\StructureLib::load($data, parameterName: 'id');

})
	// Un onglet de « Semences et plants », sous le même droit
	->get(['/ferme/{id}/pepiniere', '/ferme/{id}/pepiniere/{season}'], function($data) {

		$data->eStructure->validate('canAnalyzeProduction');

		$data->season = \structure\MemberLib::getDynamicSeason($data->eStructure, GET('season', 'int'));

		// « Remplissage de la pépinière » s'ouvre déplié, sauf quand l'adresse le garde replié ; au téléphone, nursery.js
		// le replie quand l'adresse ne dit rien, la largeur n'étant connue que du navigateur. Le choix d'une saison le
		// garde, saison sans série comprise
		$data->open = GET('open', 'bool', TRUE);

		// Une saison sans série attend ses séries, comme l'approvisionnement, quoi que l'année porte en pépinière
		$data->nSeries = \series\SeriesLib::countByStructure($data->eStructure, $data->season);

		if($data->nSeries === 0) {
			throw new ViewAction($data, ':nursery');
		}

		// La Pépinière montre une année civile : tout ce qui y est en pépinière de janvier à décembre, quelle que soit la
		// saison de sa série. C'est celle de la saison, ou celle que les flèches du bloc des plateaux ou une semaine d'une
		// autre année ont choisie, sans changer la saison choisie en haut de la page. Elle reste l'une des saisons que la
		// page ouvre (checkSeason(), comme getDynamicSeason())
		$week = GET('week', fn($value) => Filter::check('week', $value));
		$year = GET('year', 'int', $data->season);

		if($week !== NULL and $data->eStructure->conf(\map\Configuration::class)->checkSeason(week_year($week))) {
			$data->year = week_year($week);
		} else {
			$week = NULL;
			$data->year = $data->eStructure->conf(\map\Configuration::class)->checkSeason($year) ? $year : $data->season;
		}

		$data->nursery = \series\NurseryLib::getWeeks($data->eStructure, $data->year);
		$data->yearWeeks = \series\NurseryLib::getYear($data->year);
		$data->weekMonths = \series\NurseryLib::getWeekMonths($data->yearWeeks);

		// Le formulaire d'un plateau et la surface de la pépinière ne s'ouvrent qu'à une personne qui gère la structure
		foreach([$data->nursery['cTool'], $data->nursery['cToolUnused']] as $cTool) {
			foreach($cTool as $eTool) {
				$eTool['structure'] = $data->eStructure;
				$eTool['canWrite'] = $eTool->canWrite();
			}
		}

		// « Fait » d'une ligne passe par la coche du planning (`taskWeek:doDone`), à la semaine du jour : il ne s'offre qu'à
		// une personne qui peut cocher l'intervention, sur une semaine que la structure accepte, et pas sur une intervention
		// prévue plus tard, que la coche daterait de sa semaine prévue sans offrir la saisie du temps (TaskLib::getDoneSql())
		$doneWeek = \Clock::week();
		$doneWeekValid = $data->eStructure->conf(\map\Configuration::class)->isSeasonValid(week_year($doneWeek));

		foreach($data->nursery['cCultivation'] as $eCultivation) {

			// Un plateau se choisit sur le semis lu, par qui peut écrire l'intervention (`task:doUpdateTray`)
			$eTaskSeedling = $eCultivation['eTaskSeedling'];
			$eTaskSeedling['structure'] = $data->eStructure;
			$eTaskSeedling['canTray'] = $eTaskSeedling->assertWrite();

			$eTask = $eCultivation['eTaskNext'];
			if($eTask->notEmpty()) {
				$eTask['structure'] = $data->eStructure;
				$eTask['canDone'] = ($doneWeekValid and ($eTask['plannedWeek'] === NULL or $eTask['plannedWeek'] <= $doneWeek) and $eTask->canWrite());
			}

		}

		// Une copie : la configuration est mémorisée pour tout le processus, ce que la page lui ajoute n'en sort pas
		$data->eConfiguration = clone $data->eStructure->conf(\map\Configuration::class);
		$data->eConfiguration['structure'] = $data->eStructure;
		$data->eConfiguration['canWrite'] = $data->eConfiguration->canWrite();

		$data->place = \series\NurseryLib::getPlace($data->nursery, $data->eConfiguration['nurseryArea']);

		// Sans semaine dans l'adresse, ou avec une semaine d'une année que la page n'ouvre pas, la page s'ouvre sur la
		// semaine du jour quand l'année la compte, sinon sur la plus chargée
		if($data->place['busiest'] === NULL) {
			$data->week = NULL;
		} else if($week !== NULL and in_array($week, $data->yearWeeks, TRUE)) {
			$data->week = $week;
		} else if(in_array(\Clock::week(), $data->yearWeeks, TRUE)) {
			$data->week = \Clock::week();
		} else {
			$data->week = $data->place['busiest'];
		}

		// Le tri de la liste par un en-tête, gardé dans l'adresse : par plateau (`tray`) ou par surface, la plus grande
		// d'abord (`area-`) ; un tri inconnu, ou aucun, groupe par semaine de plantation
		$sort = GET('sort');
		$data->search = new Search(sort: ($sort === '') ? NULL : $sort);

		if($data->search->getSort() !== NULL) {
			$data->search->validateSort(['area', 'tray']);
		}

		$data->groups = ($data->week === NULL) ? [] : \series\NurseryLib::getGroups($data->nursery['cCultivation'], $data->week, $data->search->getSort());

		// Le graphique choisi par une pastille, gardé dans l'adresse : la surface au rang 0, puis un rang par plateau de
		// l'année, puis par plateau qui n'y sert pas ; un rang inconnu montre la surface
		$chart = GET('chart', 'int', 0);
		$data->chart = ($chart >= 0 and $chart <= $data->nursery['cTool']->count() + $data->nursery['cToolUnused']->count()) ? $chart : 0;

		// La pastille d'ajout d'un plateau, sous le droit d'écrire le matériel : NULL sans ce droit
		$data->trays = $data->eStructure->canManage() ? \work\ToolLib::countByStructure($data->eStructure, 'tray')[\work\Tool::ACTIVE] : NULL;

		throw new ViewAction($data, ':nursery');

	});
?>
