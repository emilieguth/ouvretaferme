<?php
new AdaptativeView('series', function($data, StructureTemplate $t) {

	$t->canonical = \structure\StructureUi::urlCultivationSeries($data->eStructure, $data->view, season: $data->season);
	$t->title = s("Plan de culture de {value}", $data->eStructure['name']);

	$t->nav = 'cultivation';
	$t->subNav = 'series';
	$t->subNavTarget = $t->canonical;

	$t->js()->replaceHistory($t->canonical);

	$uiSeries = new \series\SeriesUi();

	// Une ferme qui n'a aucune série n'a rien à ranger en vues, et l'écran se résume à sa première série (décidé le 31/10).
	// Les onglets ouvrent le contenu pour monter dans la tête, et l'astuce du plan les suit.
	if($data->firstSeries === FALSE) {
		echo \series\HeaderUi::getSeriesTabs($data->eStructure, $data->season, $data->view);
	}

	if($data->planTip !== NULL) {
		echo new \structure\TipUi()->getTip($data->eStructure, $data->planTip);
	}

	if(OTF_DEMO and $data->view === \structure\Member::AREA) {
		echo '<div class="util-block bg-secondary color-white">';
			echo '<h4>'.s("Bienvenue sur la démo !").'</h4>';
			echo '<p>'.s("Cette ferme est en libre service partagé entre tous les utilisateurs de {siteName} pour vous aider à découvrir les fonctionnalités de notre site. N'hésitez pas à parcourir toutes les pages et faire toutes sortes d'actions ! Les données de cette ferme sont automatiquement remises à zéro toutes les nuits.").'</p>';
		echo '</div>';
	}

	$t->mainTitle = \series\HeaderUi::getSeries($data->eStructure, $data->season, $data->view, $data->nSeries, $data->firstSeries, $data->eStructureCommunityExport);

	echo $uiSeries->displayImport($data->eStructure, $data->nSeries, $data->cSeriesImportPerennial, $data->nSeriesImportAnnual, $data->firstSeries, $data->season);

	if($data->nSeries === 0) {

		// Une ferme qui n'a jamais créé de série commence par la première, et le bloc de suppression l'en détournerait (décidé le 2026-12-05).
		if($data->firstSeries === FALSE) {
			echo $uiSeries->deleteSeason($data->eStructure, $data->season);
		}

		// ⚠️ **Deux absences, et deux phrases.** « Pas de série sur cette saison » quand la ferme
		// en a ailleurs : l'absence est ordinaire, elle ne dit rien de la ferme et le lecteur est
		// peut-être sur la mauvaise année. « Pas de plan de culture du tout » : la donnée n'existe
		// pas, et c'est ce que le visiteur venu d'un lien de groupe doit apprendre. La distinction
		// existe déjà côté page (`$data->firstSeries`), elle n'était simplement pas dite.
		//
		// ⚠️ Sans ce bloc, l'écran ne rendait **rien** pour un lecteur sans droit — ni proposition
		// ni constat — et c'est pourtant celui où un lien de groupe dépose le visiteur. Pas de
		// lien : les deux écrans où il mènerait demandent le droit de créer une série.
		if(new \series\Series(['structure' => $data->eStructure])->canCreate() === FALSE) {

			echo \main\DesignUi::getEmptyRead(
				$data->eStructure,
				$data->firstSeries
					? s("Aucun plan de culture n'a encore été créé, et votre rôle dans la structure ne permet pas d'en créer.")
					: s("Aucune série sur la saison {value}, et votre rôle dans la structure ne permet pas d'en créer.", $data->season),
				$data->firstSeries
					? s("Cette ferme n'a pas encore créé de plan de culture.")
					: s("Cette ferme n'a pas de série sur la saison {value}.", $data->season)
			);

		}

	} else {

		// ⚠️ Ce bloc ne se rend que chez soi, et n'a pas de version pour un visiteur. Son texte
		// — « Renseignez les ateliers de votre ferme pour mieux profiter des fonctionnalités à
		// venir » — est une promesse adressée au propriétaire, avec un bouton vers un écran de
		// modification qui refuserait : il n'a pas de formulation juste pour quelqu'un d'autre, et
		// tout vide ne mérite pas un bloc de remplacement.
		if(
			FEATURE_SYSTEM_PROMO and
			$data->eStructure->canManage() and
			\structure\ProductionLib::getByStructure($data->eStructure)->empty()
		) {
			echo new \structure\SystemUi()->getStart($data->eStructure->system());
		}

		echo match($data->view)  {
			\structure\Member::AREA => new \series\CultivationUi()->displayByArea($data->season, $data->eStructure, $data->ccCultivation, $data->eActionHarvest, $data->eStructureCommunityExport, $data->sort, $data->cActionOther, $data->cActionShown, $data->cccCultivationOther),
			\structure\Member::HARVESTING => new \series\CultivationUi()->displayByHarvesting($data->ccCultivation),
			\structure\Member::WORKING_TIME => new \series\CultivationUi()->displayByWorkingTime($data->eStructure, $data->ccCultivation)
		};


	}

});
new AdaptativeView('scene', function($data, StructureTemplate $t) {

	$t->canonical = \structure\StructureUi::urlCultivationScene($data->eStructure, $data->season);
	$t->title = s("Plan de culture de {value}", $data->eStructure['name']);

	$t->nav = 'cultivation';
	$t->subNav = 'series';

	$t->mainTitle = \series\HeaderUi::getSeries($data->eStructure, $data->season, \map\PlanUi::VIEW_SCENE);

	echo \series\HeaderUi::getSeriesTabs($data->eStructure, $data->season, \map\PlanUi::VIEW_SCENE);
	echo new \map\SceneUi()->get($data->eStructure, $data->eUserOnline, $data->season, $data->scene, $data->zones, $data->bake, $data->week, $data->day, $data->weeks, $data->decor, $data->bedsUndrawn);

});
new AdaptativeView('seedling', function($data, StructureTemplate $t) {

	$t->canonical = LIME_REQUEST;
	$t->title = s("Semences et plants de {value}", $data->eStructure['name']);
	$t->nav = 'cultivation';
	$t->subNav = 'seedling';

	$t->js()->replaceHistory($t->canonical);

	$t->mainTitle = \series\HeaderUi::getSeedling($data->eStructure, $data->season);

	// Une saison sans série n'a rien à montrer ni à l'approvisionnement ni à la pépinière : son affiche se passe des onglets
	if($data->nSeries > 0) {
		echo \series\HeaderUi::getSeedlingViews($data->eStructure, $data->season, 'seedling', \series\HeaderUi::getSeedlingGestures($data->eStructure, $data->season, $data->search, $data->cSupplier, $data->weeks));
	}

	echo new \series\CultivationUi()->displaySeedling($data->eStructure, $data->season, $data->items, $data->groups, $data->cSupplier, $data->search, $data->plantLibrary);

});
new AdaptativeView('forecast', function($data, StructureTemplate $t) {

	$t->canonical = \structure\StructureUi::urlCultivationForecast($data->eStructure, season: $data->season);
	$t->title = s("Prévisionnel financier de {value}", $data->eStructure['name']);
	$t->nav = 'cultivation';
	$t->subNav = 'forecast';

	// Le tri du tableau reste dans l'adresse, pour qu'un rechargement le garde
	$t->js()->replaceHistory(\plant\ForecastUi::url($data->eStructure, $data->season, $data->search));

	$t->mainTitle = \series\HeaderUi::getForecast($data->eStructure, $data->season, $data->ccForecast->notEmpty());

	// Les onglets ouvrent le contenu pour monter dans la tête, et l'astuce du prévisionnel les suit
	echo \series\HeaderUi::getForecastViews($data->eStructure, $data->season, 'input');

	if($data->forecastTip !== NULL) {
		echo new \structure\TipUi()->getTip($data->eStructure, $data->forecastTip);
	}

	// Une saison vide montre la page du prévisionnel à qui peut la remplir, par une ligne ou par une série. Le lecteur
	// sans l'un ni l'autre droit n'y aurait aucun geste : il lit l'état du prévisionnel. Une saison dont toutes les lignes
	// sont retirées garde de quoi les remettre.
	if(
		$data->ccForecast->empty() and
		$data->ccForecastHidden->empty() and
		new \plant\Forecast(['structure' => $data->eStructure])->canCreate() === FALSE and
		new \series\Series(['structure' => $data->eStructure])->canCreate() === FALSE
	) {

		echo \main\DesignUi::getEmptyRead(
			$data->eStructure,
			s("Le prévisionnel financier de cette saison est vide : il se remplit avec les séries, et seul un responsable de la structure peut en créer."),
			s("Cette ferme n'a pas encore de prévisionnel financier pour cette saison.")
		);

	} else {

		// Sans ligne au tableau, les tuiles et le graphique ne porteraient que des zéros
		if($data->ccForecast->notEmpty()) {
			echo new \plant\ForecastMonthUi()->get($data->eStructure, $data->ccForecast->count(), $data->season, $data->month, $data->monthTotals);
		}

		echo new \plant\ForecastUi()->display($data->eStructure, $data->season, $data->ccForecast, $data->search, $data->ccForecastHidden->notEmpty(), $data->eCompositionPlan);

	}

	echo new \plant\ForecastUi()->getHidden($data->eStructure, $data->season, $data->ccForecastHidden);

});
new AdaptativeView('soil', function($data, StructureTemplate $t) {

	$t->canonical = \structure\StructureUi::urlCultivationSoil($data->eStructure, season: $data->season);
	$t->title = s("Plan d'assolement de {value}", $data->eStructure['name']);

	$t->nav = 'cultivation';
	$t->subNav = 'soil';
	$t->subNavTarget = $t->canonical;

	$view = $data->soilView;

	$t->mainTitle = \series\HeaderUi::getSoilTitle($data->eStructure, $data->season);

	if($data->cZone->notEmpty()) {

		// Chaque vue porte sa recherche dans la ligne de gestes du haut, et les parcelles dans sa barre du bas, où le Plan
		// et la Liste ont aussi « Aujourd'hui » et la frise
		echo match($view) {
			\structure\Member::ROTATION => \series\HeaderUi::getSoilViews($data->eStructure, $data->season, $view, $data->cZone, search: $data->search, seasons: $data->selectedSeasons, found: $data->found),
			\structure\Member::PLAN, \structure\Member::GARDEN => \series\HeaderUi::getSoilViews($data->eStructure, $data->season, $view, $data->cZone, filter: \series\HeaderUi::getSoilFilter(cPlant: $data->cPlantSearch)),
		};

		if(in_array($view, [\structure\Member::PLAN, \structure\Member::GARDEN], TRUE)) {
			echo \series\PlaceUi::getLabels($data->eStructure);
			echo \series\PlaceUi::getEditingTip($data->placeHelper);
		}

		echo \map\ZoneUi::getPathLabels();

		switch($view) {

			case \structure\Member::PLAN :

				$this->template .= ' structure-fixed ';

				echo \series\SeriesUi::getSelectorShell($data->eStructure, $data->season, $data->hasGardenGroups);

				echo '<div class="zone-sticky-overlay-left"></div>';
				echo '<div class="zone-sticky-overlay-right"></div>';

				\series\PlaceUi::setContinuous(TRUE);

				echo new \map\ZoneUi()->getPlan($data->eStructure, $data->cZone, $data->eZoneSelected, $data->season);
				echo new \map\ZoneUi()->getSoilBar($data->eStructure, $data->cZone, $data->eZoneSelected, $data->season);
				echo new \series\PlaceSheetUi()->getEmpty($data->eStructure);

				break;

			case \structure\Member::GARDEN :

				echo \series\SeriesUi::getSelectorShell($data->eStructure, $data->season, $data->hasGardenGroups);

				\series\PlaceUi::setContinuous(TRUE);

				echo new \series\PlaceGardenUi()->getGarden($data->eStructure, $data->cZone, $data->eZoneSelected, $data->season);
				echo new \map\ZoneUi()->getSoilBar($data->eStructure, $data->cZone, $data->eZoneSelected, $data->season, garden: TRUE);
				echo new \series\PlaceSheetUi()->getEmpty($data->eStructure);

				break;

			case \structure\Member::ROTATION :
				$uiZone = new \map\ZoneUi();
				echo $uiZone->getRotation($data->eStructure, $data->cZone, $data->eZoneSelected, $data->season, $data->search);
				echo $uiZone->getRotationBar($data->eStructure, $data->cZone, $data->eZoneSelected, $data->season);
				break;

		}

	} else {

		// ⚠️ Un écran vide propose un geste, et un geste suppose un droit : le bouton mène au plan, que seul un responsable
		// peut configurer. Le visiteur n'a donc ni le geste ni la raison d'en chercher un — il
		// lit l'état de la ferme, et rien d'autre.
		if($data->eStructure->canManage()) {

			$start = '<p>'.s("Vous pourrez consulter votre plan d'assolement dès lors que vous aurez configuré le plan de votre ferme.").'</p>';

			echo \main\DesignUi::getStartPoster(
				title: s("Le plan d'assolement de votre ferme"),
				word: s("plan d'assolement"),
				content: $start,
				buttons: '<a href="'.\map\PlanUi::url($data->eStructure, $data->season).'" class="btn btn-xl btn-primary">'.s("Configurer le plan de la ferme").'</a>',
				friend: 'planches-tracees',
				friendAbove: TRUE
			);

		} else {

			echo \main\DesignUi::getEmptyRead(
				$data->eStructure,
				s("Le plan d'assolement demande que le plan de la ferme soit configuré, et seul un responsable de la structure peut le faire."),
				s("Cette ferme n'a pas encore configuré son plan, son assolement n'est donc pas consultable.")
			);

		}

	}


});
new AdaptativeView('analyzeWorkingTime', function($data, StructureTemplate $t) {

	$t->nav = 'analyze-production';
	$t->subNav = 'working-time';

	$t->title = s("Analyse du planning de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlAnalyzeWorkingTime($data->eStructure, $data->year, $data->category);

	if($data->years === []) {

		$t->mainTitle = \main\DesignUi::getPageHeader(s("Analyse du planning"));
		echo '<div class="util-block-info">';
			echo '<h4>'.s("Vous n'avez pas encore renseigné de temps de travail").'</h4>';
			echo '<p>'.s("L'analyse du planning sera disponible lorsque votre ferme aura démarré son activité !").'</p>';
		echo '</div>';

	} else {

		$t->mainTitle = \series\HeaderUi::getAnalyzeWorkingTime($data->eStructure, $data->years, $data->year, $data->month, $data->week, $data->category);

		$uiAnalyze = new \series\AnalyzeUi();

		echo match($data->category) {
			\structure\Member::TIME => $uiAnalyze->getBestActions($data->eStructure, $data->year, $data->month, $data->week, $data->globalTime, $data->cTimesheetAction, $data->cccTimesheetActionMonthly, $data->cTimesheetCategory, $data->ccTimesheetCategoryMonthly, $data->cTimesheetPlant, $data->ccTimesheetPlantMonthly, $data->cTimesheetSeries, $data->ccTimesheetSeriesMonthly, $data->monthly),
			\structure\Member::TEAM => $uiAnalyze->getWorkingTime($data->eStructure, $data->year, $data->month, $data->week, $data->ccWorkingTimeMonthly, $data->workingTimeWeekly, $data->ccTimesheetAction, $data->ccTimesheetCategory),
			\structure\Member::PACE => $uiAnalyze->getPace($data->eStructure, $data->years, $data->year, $data->cAction, $data->ccPlant, $data->ccPlantCompare, $data->yearCompare),
			\structure\Member::PERIOD => $uiAnalyze->getPeriod($data->year, $data->cWorkingTimeMonth, $data->cWorkingTimeMonthBefore, $data->cWorkingTimeWeek, $data->cWorkingTimeWeekBefore),
		};

	}


});
new AdaptativeView('analyzeCultivation', function($data, StructureTemplate $t) {

	$t->nav = 'analyze-production';
	$t->subNav = 'cultivation';

	$t->title = s("Analyse des cultures de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlAnalyzeCultivation($data->eStructure, $data->season, $data->category);

	$t->js()->replaceHistory($t->canonical);

	$uiAnalyze = new \plant\AnalyzeUi();

	$t->mainTitle = \series\HeaderUi::getAnalyzeCultivation($data->eStructure, $data->seasons, $data->season, $data->category);

	echo match($data->category) {
		\structure\Member::AREA => $uiAnalyze->getArea($data->seasons, $data->season, $data->area, $data->areaByGreenhouse),
		\structure\Member::PLANT => $uiAnalyze->getPlant($data->season, $data->ccCultivationPlant, $data->search),
		\structure\Member::FAMILY => $uiAnalyze->getFamily($data->season, $data->area, $data->ccCultivationFamily, $data->search),
		\structure\Member::ROTATION => $uiAnalyze->getRotation($data->eStructure, $data->selectedSeasons, $data->area, $data->cPlantFamily, $data->cBed, $data->rotations),
	};


});

// Un objectif saisi dans le mode « Modifier » de Séries : les chiffres et la récolte par semaine de chaque ligne de la
// série, que seriesPlan.js reprend dans les totaux et la récolte de l'espèce
new JsonView('planQuick', function($data, AjaxTemplate $t) {

	$ui = new \series\CultivationUi();

	foreach($data->cCultivation as $eCultivation) {

		$refresh = $ui->getPlanRefresh($data->eStructure, $eCultivation);

		$t->qs('#series-item-'.$eCultivation['id'].' > .series-plan-cols')->outerHtml($refresh['cols'], highlight: TRUE);
		$t->qs('#series-item-'.$eCultivation['id'].'[data-series-plan-harvest]')->setAttribute('data-series-plan-harvest', $refresh['harvest']);
		// Les barres de la ligne, que seul le tri par espèce dessine
		$t->qs('#series-item-'.$eCultivation['id'].' > .series-item-harvesting-weeks')->innerHtml($refresh['weeks']);

	}

});

?>
