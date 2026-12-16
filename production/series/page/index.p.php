<?php
/**
 * L'ancien planning est retiré (décidé le 2026-11-23) : ses adresses, gardées en favori ou dans un lien,
 * ouvrent le même écran du nouveau planning, en redirection permanente. Une période hors des saisons de la
 * structure ouvre la semaine en cours, comme le refus d'avant renvoyait vers elle.
 *
 * Ses trois affichages s'écrivent en toutes lettres dans les routes : le nouveau planning vit sous
 * `/ferme/{id}/planning/`, et un segment variable à cette place y prendrait ses adresses de même priorité.
 */
$redirectOldPlanning = function(\stdClass $data, string $view): never {

	$data->eStructure->validate('canPlanningLimited');

	$eConfiguration = $data->eStructure->conf(\map\Configuration::class);

	switch($view) {

		case 'daily' :
		case 'weekly' :

			$week = GET('period', fn($value) => Filter::check('week', $value), \Clock::week());

			if($eConfiguration->isSeasonValid(week_year($week)) === FALSE) {
				$week = \Clock::week();
			}

			throw new RedirectAction(match($view) {
				'daily' => \planning\TaskDayUi::url($data->eStructure, $week),
				'weekly' => \planning\TaskWeekUi::url($data->eStructure, $week)
			});

		case 'yearly' :

			$year = GET('period', 'int', \Clock::year());
			$month = max(1, min(12, GET('subPeriod', 'int', (int)\Clock::format('n'))));

			// Le 4 d'un mois est toujours dans une semaine ISO de la même année.
			if(
				$eConfiguration->isSeasonValid($year) === FALSE or
				($year === \Clock::year() and $month === (int)\Clock::format('n'))
			) {
				$week = \Clock::week();
			} else {
				$week = toWeek(sprintf('%04d-%02d-04', $year, $month));
			}

			throw new RedirectAction(\planning\TaskYearUi::url($data->eStructure, $week));

	}

};

new Page(function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

	})
	->get(['/ferme/{id}/planning/daily', '/ferme/{id}/planning/daily/{period}', '/ferme/{id}/planning/daily/{period}/{subPeriod}'], fn($data) => $redirectOldPlanning($data, 'daily'))
	->get(['/ferme/{id}/planning/weekly', '/ferme/{id}/planning/weekly/{period}', '/ferme/{id}/planning/weekly/{period}/{subPeriod}'], fn($data) => $redirectOldPlanning($data, 'weekly'))
	->get(['/ferme/{id}/planning/yearly', '/ferme/{id}/planning/yearly/{period}', '/ferme/{id}/planning/yearly/{period}/{subPeriod}'], fn($data) => $redirectOldPlanning($data, 'yearly'))
	// Le panneau d'une action sur une semaine n'a pas d'équivalent (abandonné le 2026-11-23) : la Semaine la montre.
	->get('/ferme/{id}/intervention/{week}/{action}', function($data) {

		$data->eStructure->validate('canPlanningLimited');

		$week = GET('week', fn($value) => Filter::check('week', $value), \Clock::week());

		throw new RedirectAction(\planning\TaskWeekUi::url($data->eStructure, $week));

	})
	->get(['/ferme/{id}/series', '/ferme/{id}/series/{season}'], function($data) {

		$data->eStructure->validate('canProduction');

		$data->season = \structure\MemberLib::getDynamicSeason($data->eStructure, GET('season', 'int'));

		if(get_exists('view')) {

			$data->view = \structure\Member::GET('view', 'viewSeries', \structure\Member::AREA);

			if(
				$data->view === \structure\Member::WORKING_TIME and
				$data->eStructure->conf(\structure\Feature::class)['time'] === FALSE
			) {
				$data->view = \structure\Member::AREA;
			}

			\structure\MemberLib::setView('viewSeries', $data->eStructure, $data->view);

		} else {
			$data->view = $data->eStructure->getView('viewSeries');
		}

		if(get_exists('harvestExpected')) {
			\structure\MemberLib::setView('viewPlanningHarvestExpected', $data->eStructure, \structure\Member::GET('harvestExpected', 'viewPlanningHarvestExpected', \structure\Member::TOTAL));
		}

		if(get_exists('field')) {
			\structure\MemberLib::setView('viewPlanningField', $data->eStructure, \structure\Member::GET('field', 'viewPlanningField', \structure\Member::SOIL));
		}

		if(get_exists('area')) {
			\structure\MemberLib::setView('viewPlanningArea', $data->eStructure, \structure\Member::GET('area', 'viewPlanningArea', \structure\Member::LENGTH));
		}

		// Les réglages allumés de la console d'affichage du tableau ouvert, tous à chaque fois : une adresse vide les éteint tous
		if(get_exists('columns')) {

			$columns = (GET('columns') === '') ? [] : explode(',', GET('columns'));

			if($data->view === \structure\Member::AREA) {
				\structure\MemberLib::setSeriesColumns($data->eStructure, $columns);
			} else if(in_array($data->view, [\structure\Member::HARVESTING, \structure\Member::WORKING_TIME])) {
				\structure\MemberLib::setSeriesTable($data->eStructure, $data->view, $columns);
			}

		}

		// Le retour de setView() et non la valeur lue une seconde fois : un lecteur sans adhésion ne retient rien, et voit quand même l'ordre qu'il demande.
		if(get_exists('sort')) {
			$data->sort = \structure\MemberLib::setView('viewSeriesSort', $data->eStructure, \structure\Member::GET('sort', 'viewSeriesSort', \structure\Member::PLANT));
		} else {
			$data->sort = $data->eStructure->getView('viewSeriesSort');
		}

		// Les cartes de reprise de la saison précédente ne se montrent que sur la vue Séries, où les séries reprises
		// arrivent (décidé le 2026-12-12)
		if($data->view === \structure\Member::AREA) {

			$data->cSeriesImportPerennial = \series\SeriesLib::getImportPerennial($data->eStructure, $data->season);

			// Le bloc des séries annuelles à reprendre n'en dit que le nombre, sa fenêtre relit la liste ; il ne se montre qu'à qui gère la structure
			$data->nSeriesImportAnnual = (
				$data->eStructure->canManage() and
				$data->eStructure->conf(\map\Configuration::class)->acceptImportAnnual($data->season)
			) ? count(\series\SeriesLib::getImportAnnualIds($data->eStructure, $data->season)) : 0;

		} else {
			$data->cSeriesImportPerennial = new Collection();
			$data->nSeriesImportAnnual = 0;
		}

		$data->nSeries = \series\SeriesLib::countByStructure($data->eStructure, $data->season);

		if($data->nSeries === 0) {
			$data->firstSeries = (\series\SeriesLib::countByStructure($data->eStructure) === 0);
		} else {
			$data->firstSeries = FALSE;
		}

		\work\ActionLib::getMainByStructure($data->eStructure);

		// Séries et Récoltes se dessinent sur les trente-six mois de l'assolement, dont la barre des années montre une fenêtre
		\series\PlaceUi::setContinuous(TRUE);

		// Par où ce lecteur emporterait ce plan chez lui.
		//
		// ⚠️ Posé avant le `switch` et non dans une seule de ses branches : l'en-tête est le même
		// sur les trois vues et le lit à chaque fois.
		//
		// ⚠️ Rien à chercher pour qui administre la ferme : les deux rendus qui s'en servent, le
		// bouton CSV de l'en-tête et la barre d'emport, se refusent tous deux à ce lecteur, et
		// l'appel lit les rattachements de la ferme.
		$data->eStructureCommunityExport = $data->eStructure->canManage()
			? new \structure\Structure()
			: $data->eStructure->getExportCommunity();

		// L'astuce du plan suit ses onglets, que la vue pose en tête du contenu : celle du gabarit (`$data->tip`) les précéderait.
		$data->planTip = NULL;

		switch($data->view) {

			case \structure\Member::AREA :
				$data->ccCultivation = \series\CultivationLib::getForArea($data->eStructure, $data->season, $data->sort);
				$data->eActionHarvest = \work\ActionLib::getByStructure($data->eStructure, fqn: ACTION_RECOLTE);
				// Ce qui change dans le plan se présente à qui peut planifier. Un plan vide a déjà son affiche, qui ouvre la première série.
				if(
					$data->nSeries > 0 and
					new \series\Series(['structure' => $data->eStructure])->canCreate()
				) {
					$data->planTip = \structure\TipLib::pickOne($data->eUserOnline, 'series-plan-news');
				}
				// La récolte par semaine se pose sur la ligne d'une espèce, qui n'existe que dans le tri par espèce
				if($data->sort === \structure\Member::PLANT) {
					\series\CultivationLib::fillHarvestedByWeek($data->eStructure, $data->season, $data->ccCultivation);
				}
				// Les séries des saisons voisines se rangent autour de celles de chaque espèce, qui n'a de ligne que dans le tri
				// par espèce. Comme les autres interventions, elles ne se lisent que si l'Affichage les allume : les allumer
				// recharge l'écran (seriesPlan.js)
				if($data->sort === \structure\Member::PLANT and in_array(\structure\Member::OTHER_SEASONS, $data->eStructure->getSeriesColumns())) {
					$data->cccCultivationOther = \series\CultivationLib::getForAreaOthers($data->eStructure, $data->season, $data->ccCultivation->getKeys());
				} else {
					$data->cccCultivationOther = new Collection();
				}
				if(in_array(\structure\Member::OTHER_TASKS, $data->eStructure->getSeriesColumns())) {
					// Les frises des saisons voisines portent aussi les points des autres interventions
					$cCultivationShown = $data->ccCultivation->linearize();
					foreach($data->cccCultivationOther as $ccCultivationOther) {
						foreach($ccCultivationOther as $cCultivationOther) {
							$cCultivationShown->mergeCollection($cCultivationOther);
						}
					}
					$data->cActionOther = \series\CultivationLib::getOtherActions($data->eStructure);
					$data->cActionShown = \series\CultivationLib::fillOtherTasks($cCultivationShown, $data->cActionOther, $data->eStructure->getView('viewSeriesActions'));
				} else {
					$data->cActionOther = new Collection();
					$data->cActionShown = new Collection();
				}
				break;

			case \structure\Member::HARVESTING :
				$data->ccCultivation = \series\CultivationLib::getForHarvesting($data->eStructure, $data->season);
				break;

			case \structure\Member::WORKING_TIME :
				$data->ccCultivation = \series\CultivationLib::getWorkingTimeByStructure($data->eStructure, $data->season);
				break;

		}

		throw new ViewAction($data, ':series');

	})
	// La scène du plan de la ferme, sous les onglets du plan de culture. Sans parcelle, la page ne renvoie pas vers la création du
	// plan comme `MapLib::load()` : on reste dans le plan de culture, et la scène dit elle-même ce qui lui manque
	->get(['/ferme/{id}/series-3d', '/ferme/{id}/series-3d/{season}'], function($data) {

		$data->eStructure->validate('canProduction');

		$data->season = \structure\MemberLib::getDynamicSeason($data->eStructure, GET('season', 'int'));
		\map\SeasonLib::setOnline($data->season);

		\map\SceneLib::load($data, $data->eStructure, $data->season);

		// Le décor se pose depuis le plan de la ferme : ici, il se montre sans se modifier
		$data->decor = FALSE;

		throw new ViewAction($data, ':scene');

	})
	->get(['/ferme/{id}/previsionnel', '/ferme/{id}/previsionnel/{season}'], function($data) {

		$data->eStructure->validate('canAnalyzeProduction');

		$data->season = \structure\MemberLib::getDynamicSeason($data->eStructure, GET('season', 'int'));

		\work\ActionLib::getMainByStructure($data->eStructure);

		$cccCultivation = \series\CultivationLib::getForForecast($data->eStructure, $data->season);
		$data->ccForecast = \plant\ForecastLib::getByStructure($data->eStructure, $data->season, $cccCultivation);
		$data->ccForecastHidden = \plant\ForecastLib::getHidden($data->eStructure, $data->season);
		$data->eCompositionPlan = \plant\ForecastCompositionLib::getPlan($data->eStructure, $data->season);

		$data->search = \plant\ForecastLib::getSearch(GET('sort'));
		\plant\ForecastLib::sortPlants($data->ccForecast, $data->search);

		// L'astuce dit quoi saisir, y compris sur un prévisionnel vide. Le lecteur d'un prévisionnel vide qui ne peut ni
		// ajouter de ligne ni créer de série n'y saisirait rien : il lit l'état de la saison, sans astuce.
		// Elle suit les onglets, que la vue pose en tête du contenu : celle du gabarit (`$data->tip`) les précéderait.
		$data->forecastTip = NULL;

		if(
			$data->ccForecast->notEmpty() or
			$data->ccForecastHidden->notEmpty() or
			new \plant\Forecast(['structure' => $data->eStructure])->canCreate() or
			new \series\Series(['structure' => $data->eStructure])->canCreate()
		) {
			$data->forecastTip = \structure\TipLib::pickOne($data->eUserOnline, 'series-forecast-help');
		}

		// La tête lit la saison et ses voisines, après `getByStructure()`, qui a pu semer la saison de la page
		$data->month = \plant\ForecastMonthLib::getBySeason($data->eStructure, $data->season, $cccCultivation);
		$data->monthTotals = \plant\ForecastMonthLib::getTotals($data->month);

		throw new ViewAction($data, ':forecast');

	})
	->get(['/ferme/{id}/semences-plants', '/ferme/{id}/semences-plants/{season}'], function($data) {

		$data->eStructure->validate('canAnalyzeProduction');
		$data->season = \structure\MemberLib::getDynamicSeason($data->eStructure, GET('season', 'int'));

		\work\ActionLib::getMainByStructure($data->eStructure);

		$data->nSeries = \series\SeriesLib::countByStructure($data->eStructure, $data->season);

		$data->cSupplier = \work\SupplierLib::getByStructure($data->eStructure);

		// Un fournisseur d'une autre structure ne filtre rien : la liste ne le connaît pas
		$eSupplierSearched = new \work\Supplier(['id' => GET('supplier', '?int')]);

		$group = \series\CultivationLib::getSeedlingGroup();

		$data->search = new Search([
			'supplier' => $data->cSupplier->find(fn(\work\Supplier $eSupplier) => $eSupplier->is($eSupplierSearched))->first() ?? new \work\Supplier(),
			'seedling' => \series\Cultivation::GET('seedling', 'seedling'),
			'week' => \series\CultivationLib::getSeedlingWeek(),
			'group' => $group,
			'noSupplier' => \series\CultivationLib::isSeedlingWithoutSupplier(),
			'plant' => \series\CultivationLib::getSeedlingText('plant'),
			'variety' => \series\CultivationLib::getSeedlingText('variety'),
		]);

		$byWeek = ($data->search->get('group') === 'week');

		$data->items = $byWeek ?
			\series\CultivationLib::getForSeedlingByWeek($data->eStructure, $data->season, $data->search) :
			\series\CultivationLib::getForSeedling($data->eStructure, $data->season, $data->search);

		$data->weeks = \series\CultivationLib::getSeedlingWeeks($data->eStructure, $data->season, $data->search);

		// Les variétés mènent à leur fiche de la bibliothèque, comme celles d'une série (`SeriesLib`, `libraryOpened`)
		$data->plantLibrary = $data->eStructure->assertIntelligenceVegetable() ? \plant\CommunityLib::getPlantReference()->getIds() : [];

		$data->groups = ($data->search->get('group') === 'supplier') ?
			\series\CultivationLib::groupSeedlingBySupplier($data->items) :
			NULL;

		throw new ViewAction($data, ':seedling');

	})
	->get(['/ferme/{id}/assolement', '/ferme/{id}/assolement/{season}'], function($data) {

		$data->eStructure->validate('canProduction');

		// ⚠️ Le mode voyage sur $data, il ne se relit pas depuis l'adhésion. `setView()` est un
		// souvenir pour la prochaine visite, et il se perd sans adhésion
		// (`structure/lib/Member.l.php:438`) : une vue qui le relirait pour retrouver la décision
		// que sa route vient de prendre obtiendrait le défaut du schéma. Même forme que
		// `series.p.php:440`.
		$data->soilView = \structure\MemberLib::getSoilView($data->eStructure, GET('view'));

		\structure\MemberLib::setView('viewSoil', $data->eStructure, $data->soilView);

		$data->season = \structure\MemberLib::getDynamicSeason($data->eStructure, GET('season', 'int'));
		\map\SeasonLib::setOnline($data->season);

		$data->cZone = \map\ZoneLib::getByStructure($data->eStructure, season: $data->season);
		$data->eZoneSelected = GET('zone', 'map\Zone');

		\work\ActionLib::getMainByStructure($data->eStructure);


		$seasonsSeries = [$data->season + 1, $data->season, $data->season - 1];

		\map\PlotLib::putFromZoneWithSeries($data->eStructure, $data->cZone, $data->season, $seasonsSeries, onlySeries: TRUE, withTaskWeeks: $data->eStructure->getView('viewSoilTaskWeeks'));

		\series\CultivationLib::putSearchVocabulary($data->eStructure, $data->cZone);
		$data->cPlantSearch = \series\CultivationLib::getSearchPlants($data->cZone);

		$data->hasGardenGroups = (\series\GardenChairsLib::getGroups($data->cZone) !== []);

		$data->placeHelper = \structure\MemberLib::hasHelper($data->eStructure, \series\PlaceLib::HELPER_EDITING) ? '' : \series\PlaceLib::HELPER_EDITING;

		throw new ViewAction($data, ':soil');

	})
	->get(['/ferme/{id}/rotation', '/ferme/{id}/rotation/{season}'], function($data) {

		$data->eStructure->validate('canProduction');

		// ⚠️ Sans cette ligne, la rotation d'une ferme sans adhésion rendait une 500 : l'écriture
		// se perdait, la vue relisait `viewSoil` et recevait le défaut du schéma — `garden` —
		// donc elle prenait la branche du plan et lisait `$data->placeHelper`, que seule la route
		// assolement pose. Mesuré le 2026-09-05 sur `/ferme/2/rotation/2027`.
		$data->soilView = \structure\Member::ROTATION;

		\structure\MemberLib::setView('viewSoil', $data->eStructure, $data->soilView);

		$data->season = \structure\MemberLib::getDynamicSeason($data->eStructure, GET('season', 'int'));
		\map\SeasonLib::setOnline($data->season);

		$data->selectedSeasons = $data->eStructure->conf(\map\Configuration::class)->getRotationSeasons($data->season);

		$data->cZone = \map\ZoneLib::getByStructure($data->eStructure, season: $data->season);
		$data->eZoneSelected = GET('zone', 'map\Zone');
		// Les colonnes vont par année d'implantation (`Cultivation::getRotationYear()`) : une série de la saison suivante
		// implantée cette année, un ail d'automne, entre dans la colonne de la saison.
		\map\PlotLib::putFromZoneWithSeries($data->eStructure, $data->cZone, $data->season, array_merge([$data->season + 1], $data->selectedSeasons), onlySeries: TRUE, withTaskWeeks: $data->eStructure->getView('viewSoilTaskWeeks'));
		\map\BedLib::putFamilyReturns($data->cZone, $data->season, $data->eStructure->conf(\map\Configuration::class)['rotationYears'], $data->eStructure->conf(\map\Configuration::class)['rotationExclude']);

		$data->search = new Search([
			'cPlantFamily' => \reference\PlantFamilyLib::getList(),
			'family' => GET('family', 'reference\PlantFamily'),
			'seen' => GET('seen', '?int'),
			'last' => \series\PlaceLib::getRotationLast(GET('seen', '?int'), GET('last', '?int')),
			'bed' => GET('bed', 'bool')
		]);

		// Une famille cherchée sans retour garde les planches où elle n'a jamais été vue sur les saisons de la grille
		if($data->search->get('family')->notEmpty() and $data->search->get('seen') === NULL and $data->search->get('last') === NULL) {
			$data->search->set('seen', last($data->selectedSeasons));
		}

		\series\PlaceLib::filterRotationsByFamily($data->eStructure, $data->cZone, $data->season, $data->search);

		// Les planches que la recherche garde, NULL sans recherche
		$data->found = ($data->search->get('family')->notEmpty() or $data->search->get('bed')) ?
			$data->cZone->reduce(fn($eZone, $v) => $eZone['cPlot']->reduce(fn($ePlot, $w) => $ePlot['cBed']->find(fn($eBed) => ($eBed['plotFill'] === FALSE and $eBed['zoneFill'] === FALSE))->count() + $w, 0) + $v, 0) :
			NULL;

		throw new ViewAction($data, ':soil');

	})
	->get(['/ferme/{id}/analyses/planning', '/ferme/{id}/analyses/planning/{year}', '/ferme/{id}/analyses/planning/{year}/{category}'], function($data) {

		$data->eStructure->validate('canAnalyzeProduction');

		if($data->eStructure->conf(\structure\Feature::class)['time'] === FALSE) {
			throw new RedirectAction(\structure\StructureUi::urlAnalyzeCultivation($data->eStructure));
		}

		$data->years = \series\AnalyzeLib::getYears($data->eStructure);

		if($data->years) {

			if(get_exists('year')) {
				$selectedYear = GET('year', 'int');
				$data->year = in_array($selectedYear, $data->years) ? $selectedYear : first($data->years);
				\structure\MemberLib::setView('viewAnalyzeYear', $data->eStructure, $data->year);
			} else {
				$currentYear = $data->eStructure->getView('viewAnalyzeYear');
				$data->year = in_array($currentYear, $data->years) ? $currentYear : first($data->years);
			}

			$data->category = GET('category', 'string', $data->eStructure->getView('viewPlanningCategory'));
			$data->month = GET('month', fn($value) => Filter::check(['?int', 'min' => 1, 'max' => 12], $value));
			$data->week = GET('week', '?string');

			switch($data->category) {

				case \structure\Member::TIME :

					\structure\MemberLib::setView('viewPlanningCategory', $data->eStructure, \structure\Member::TIME);

					$data->monthly = get_exists('monthly');

					$data->globalTime = \series\AnalyzeLib::getGlobalWorkingTime($data->eStructure, $data->year, $data->month, $data->week);
					$data->cTimesheetAction = \series\AnalyzeLib::getActionTimesheet($data->eStructure, $data->year, $data->month, $data->week);
					$data->cTimesheetCategory = \series\AnalyzeLib::getCategoryTimesheet($data->eStructure, $data->year, $data->month, $data->week);
					$data->cTimesheetPlant = \series\AnalyzeLib::getPlantsTimesheet($data->eStructure, $data->year, $data->month, $data->week);
					$data->cTimesheetSeries = \series\AnalyzeLib::getSeriesTimesheet($data->eStructure, $data->year, $data->month, $data->week);

					if(
						($data->month === NULL and $data->week === NULL) or
						$data->monthly
					) {
						$data->ccTimesheetSeriesMonthly = \series\AnalyzeLib::getSeriesMonthly($data->eStructure, $data->year);
					} else {
						$data->ccTimesheetSeriesMonthly = new Collection();
					}

					if($data->monthly) {
						$data->cccTimesheetActionMonthly = \series\AnalyzeLib::getActionMonthly($data->eStructure, $data->year);
						$data->ccTimesheetCategoryMonthly = \series\AnalyzeLib::getCategoryMonthly($data->eStructure, $data->year);
						$data->ccTimesheetPlantMonthly = \series\AnalyzeLib::getMonthlyPlantsTimesheet($data->eStructure, $data->year);
					} else {
						$data->cccTimesheetActionMonthly = new Collection();
						$data->ccTimesheetCategoryMonthly = new Collection();
						$data->ccTimesheetPlantMonthly = new Collection();
					}

					break;

				case \structure\Member::TEAM :

					\structure\MemberLib::setView('viewPlanningCategory', $data->eStructure, \structure\Member::TEAM);

					$data->ccWorkingTimeMonthly = \series\AnalyzeLib::getMonthlyWorkingTime($data->eStructure, $data->year, $data->month, $data->week);
					$data->workingTimeWeekly = \series\AnalyzeLib::getWeeklyWorkingTime($data->eStructure, $data->year, $data->month, $data->week);
					$data->ccTimesheetAction = \series\AnalyzeLib::getActionTimesheetByUser($data->eStructure, $data->year, $data->month, $data->week);
					$data->ccTimesheetCategory = \series\AnalyzeLib::getCategoryTimesheetByUser($data->eStructure, $data->year, $data->month, $data->week);
					break;

				case \structure\Member::PACE :

					\structure\MemberLib::setView('viewPlanningCategory', $data->eStructure, \structure\Member::PACE);

					$data->cAction = \work\ActionLib::getByStructureWithPace($data->eStructure);
					$data->ccPlant = \series\CultivationLib::getPaceByStructure($data->eStructure, $data->year, $data->cAction);

					$data->yearCompare = GET('compare', '?int');

					if($data->yearCompare !== NULL) {
						$data->ccPlantCompare = \series\CultivationLib::getPaceByStructure($data->eStructure, $data->yearCompare, $data->cAction);
					} else {
						$data->ccPlantCompare = new Collection();
					}
					break;

				case \structure\Member::PERIOD :

					\structure\MemberLib::setView('viewPlanningCategory', $data->eStructure, \structure\Member::PERIOD);

					$data->cWorkingTimeMonth = \series\AnalyzeLib::getStructureMonths($data->eStructure, $data->year);
					$data->cWorkingTimeMonthBefore = \series\AnalyzeLib::getStructureMonths($data->eStructure, $data->year - 1);
					
					$data->cWorkingTimeWeek = \series\AnalyzeLib::getStructureWeeks($data->eStructure, $data->year);
					$data->cWorkingTimeWeekBefore = \series\AnalyzeLib::getStructureWeeks($data->eStructure, $data->year - 1);
					break;

				default :
					throw new NotExpectedAction('Invalid category');

			}

		} else {
			$data->year = NULL;
			$data->category = NULL;
		}

		throw new ViewAction($data, ':analyzeWorkingTime');

	})
	->get(['/ferme/{id}/analyses/cultures', '/ferme/{id}/analyses/cultures/{season}/{category}'], function($data) {

		$data->eStructure->validate('canAnalyzeProduction');

		$data->seasons = $data->eStructure->conf(\map\Configuration::class)->getSeasons();

		if(get_exists('season')) {
			$selectedSeason = GET('season', 'int');
			$data->season = in_array($selectedSeason, $data->seasons) ? $selectedSeason : first($data->seasons);
			\structure\MemberLib::setView('viewAnalyzeYear', $data->eStructure, $data->season);
		} else {
			$currentYear = $data->eStructure->getView('viewAnalyzeYear');
			$data->season = in_array($currentYear, $data->seasons) ? $currentYear : last($data->seasons);
		}

		$data->category = GET('category', 'string', $data->eStructure->getView('viewCultivationCategory'));

		switch($data->category) {

			case \structure\Member::AREA :

				\structure\MemberLib::setView('viewCultivationCategory', $data->eStructure, \structure\Member::AREA);

				$data->area = \plant\AnalyzeLib::getArea($data->eStructure, $data->seasons);
				$data->areaByGreenhouse = \plant\AnalyzeLib::getAreaByGreenhouse($data->eStructure, $data->season);
				break;

			case \structure\Member::PLANT :

				\structure\MemberLib::setView('viewCultivationCategory', $data->eStructure, \structure\Member::PLANT);

				$data->search = new Search([
					'cycle' => \series\Series::GET('cycle', 'cycle'),
					'use' => \series\Series::GET('use', 'use'),
				], REQUEST('sort'));

				$data->ccCultivationPlant = \plant\AnalyzeLib::getPlants($data->eStructure, $data->season, $data->search);
				break;

			case \structure\Member::FAMILY :

				\structure\MemberLib::setView('viewCultivationCategory', $data->eStructure, \structure\Member::FAMILY);

				$data->area = \plant\AnalyzeLib::getArea($data->eStructure, $data->seasons);

				$data->search = new Search([
					'cycle' => \series\Series::GET('cycle', 'cycle'),
					'use' => \series\Series::GET('use', 'use'),
				], REQUEST('sort'));

				$data->ccCultivationFamily = \plant\AnalyzeLib::getFamilies($data->eStructure, $data->season, $data->search);
				break;

			case \structure\Member::ROTATION :

				\structure\MemberLib::setView('viewCultivationCategory', $data->eStructure, \structure\Member::ROTATION);

				$data->selectedSeasons = $data->eStructure->conf(\map\Configuration::class)->getRotationSeasons($data->season);
				$data->selectedSeasons = array_reverse($data->selectedSeasons);

				$data->area = \plant\AnalyzeLib::getArea($data->eStructure, [$data->season])[$data->season];

				// Planches de l'année
				$data->cBed = \map\BedLib::getByStructure($data->eStructure, $data->season);

				// Recherche des cultures dans les planches de l'année
				$ccccPlaceRotation = \series\PlaceLib::getForRotations($data->eStructure, $data->cBed, $data->selectedSeasons);

				$data->cPlantFamily = new Collection();
				$ccccPlaceRotation->map(fn($ePlace) => $ePlace['family']->notEmpty() ? ($data->cPlantFamily[$ePlace['family']['id']] = $ePlace['family']) : NULL, 4);
				$data->cPlantFamily->sort('name');

				$data->rotations = \series\PlaceLib::getRotationsStats($ccccPlaceRotation);
				break;

			default :
				throw new NotExpectedAction('Invalid category');

		}


		throw new ViewAction($data, ':analyzeCultivation');

	})
	/**
	 * Les réglages allumés de la console d'affichage de Séries, tous à chaque fois, une liste vide les éteignant tous.
	 * L'écran a déjà basculé de lui-même (seriesPlan.js) : la réponse n'a rien à redessiner. L'écriture passe par
	 * setSeriesColumns(), comme le GET columns= de la page, et non par doUpdateProperties() de member.p.php : la liste se
	 * filtre dans Member::filterSeriesColumns(), et un visiteur du groupe sans adhésion n'écrit rien.
	 */
	->post('doUpdateColumns', function($data) {

		$data->eStructure->validate('canProduction');

		$columns = (POST('columns') === '') ? [] : explode(',', POST('columns'));
		$display = \structure\Member::POST('display', 'viewSeries', \structure\Member::AREA);

		if($display === \structure\Member::AREA) {
			\structure\MemberLib::setSeriesColumns($data->eStructure, $columns);
		} else if(in_array($display, [\structure\Member::HARVESTING, \structure\Member::WORKING_TIME])) {
			\structure\MemberLib::setSeriesTable($data->eStructure, $display, $columns);
		}

		throw new VoidAction();

	})
	/**
	 * Les actions dont Séries montre les interventions sur la frise, toutes à chaque fois, dans la liste postée : ajouter
	 * et retirer une action sont le même geste. Chacune est une de celles que la frise sait montrer
	 * (`CultivationLib::getOtherActions()`), `Member::SERIES_ACTIONS_MAX` au plus, ce que `build()` vérifie. L'écran se recharge au retour (seriesPlan.js), et un
	 * visiteur du groupe sans adhésion n'écrit rien, comme pour `doUpdateColumns`.
	 */
	->post('doUpdateActions', function($data) {

		$data->eStructure->validate('canProduction');

		$actions = json_decode(POST('actions'), TRUE);

		if(is_array($actions) === FALSE or array_is_list($actions) === FALSE) {
			throw new NotExpectedAction('Actions must be a list');
		}

		$eMember = $data->eStructure->getMember();

		if($eMember->exists()) {

			$fw = new FailWatch();

			$eMember['cAction'] = \series\CultivationLib::getOtherActions($data->eStructure);
			$eMember->build(['viewSeriesActions'], ['viewSeriesActions' => $actions]);

			$fw->validate();

			\structure\MemberLib::update($eMember, ['viewSeriesActions']);

		}

		throw new VoidAction();

	});

?>
