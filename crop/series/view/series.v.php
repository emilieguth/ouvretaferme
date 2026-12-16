<?php
new AdaptativeView('/ferme/{structure}/serie/{id@int}', function($data, StructureTemplate $t) {

	$t->title = s("Série {value}", $data->e['name']);
	$t->nav = 'cultivation';
	$t->subNav = 'series';

	$uiSeries = new \series\SeriesUi();

	$t->mainTitle = $uiSeries->getHeader($data->e);

	echo $uiSeries->getRecord($data->e);
	echo $uiSeries->getSheetCultivation($data->e);
	echo $uiSeries->getSheetNote($data->eStructure, $data->e);
	echo $uiSeries->getSheetTask($data->eStructure, $data->e);
	echo $uiSeries->getSheetWorkingTime($data->eStructure, $data->e);

	echo $uiSeries->getPhotos($data->e, $data->cPhoto);

});

/**
 * La réponse d'un geste fait sur les interventions de la page d'une série : les blocs qui les lisent.
 */
new JsonView('doSheet', function($data, AjaxTemplate $t) {

	// « Récolter » écrit depuis le pavé (`planning/taskWeek:batchHarvest`)
	if($data->panel === 'planning-harvest-keypad') {
		$t->js()->eval('PlanningHarvestKeypad.close()');
	} else if($data->panel !== NULL) {
		$t->js()->closePanel('#'.$data->panel);
	}

	$uiSeries = new \series\SeriesUi();

	$t->qs('#series-sheet-cultivation')->outerHtml($uiSeries->getSheetCultivation($data->eSeries));
	$t->qs('#series-sheet-note')->outerHtml($uiSeries->getSheetNote($data->eStructure, $data->eSeries));
	$t->qs('#series-sheet-task')->outerHtml($uiSeries->getSheetTask($data->eStructure, $data->eSeries));
	$t->qs('#series-sheet-time')->outerHtml($uiSeries->getSheetWorkingTime($data->eStructure, $data->eSeries));

});

new AdaptativeView('duplicate', function($data, PanelTemplate $t) {

	$t->section = 'production';

	// Ouvert depuis la fenêtre des annuelles (season posée), le panneau la remplace au lieu de s'empiler dessus.
	if($data->season !== NULL) {
		$t->js()->closePanel('#panel-series-import-annual');
	}

	return new \series\SeriesUi()->duplicate($data->eStructure, $data->c, $data->cTaskMetadata, $data->hasPlaces, $data->ccCultivation, $data->weekMonths, $data->weekWindow, $data->copiesMax, $data->season);

});

new AdaptativeView('createSequence', function($data, PanelTemplate $t) {

	$t->section = 'production';

	return new \series\SeriesUi()->createSequence($data->e, $data->cCultivation, $data->cTaskMetadata);

});

new AdaptativeView('updateSeasonCollection', function($data, PanelTemplate $t) {
	return new \series\SeriesUi()->updateSeason($data->eStructure, $data->c);
});

new AdaptativeView('importPerennial', function($data, PanelTemplate $t) {
	return new \series\SeriesUi()->importPerennial($data->eStructure, $data->season, $data->ccCultivation);
});

// Après un geste de la fenêtre de reprise des pérennes, elle se redessine sur place (series.p.php, $reloadImportPerennial)
new JsonView(['perennialContinued', 'perennialFinished'], function($data, AjaxTemplate $t) {
	$t->qs('#panel-series-import-perennial')->replacePanel(new \series\SeriesUi()->importPerennial($data->eStructure, $data->season, $data->ccCultivation));
});

new AdaptativeView('importAnnual', function($data, PanelTemplate $t) {
	return new \series\SeriesUi()->importAnnual($data->eStructure, $data->season, $data->ccCultivation, $data->eActionHarvest);
});

new AdaptativeView('closeCollection', function($data, PanelTemplate $t) {
	return new \series\SeriesUi()->closeCollection($data->eStructure, $data->c);
});

/**
 * La clôture faite, le panneau devient celui de l'évaluation des variétés. Le panneau repeint garde le nœud du premier
 * et son enveloppe (`Lime.Panel.paint()` ne touche pas au `<form>`) : son `data-close`, pour que le fermer recharge
 * l'écran d'où il a été ouvert, qui montre encore les séries ouvertes, et l'adresse où il poste, qui devient celle de
 * l'évaluation.
 */
new JsonView('doCloseCollection', function($data, AjaxTemplate $t) {

	$t->qs('#panel-series-close')->setAttribute('data-close', 'reload');
	$t->qs('#panel-series-close .panel-dialog')->setAttribute('data-ajax-form', '/plant/varietyRating:doRateCollection');

	$panel = new \plant\VarietyRatingUi()->getRateAfterClose($data->eStructure, $data->c, $data->cPlant);

	$t->qs('#panel-series-close')->replacePanel($panel);
	$t->qs('title')->innerHtml($panel->getDocumentTitle());

});

new AdaptativeView('numberCollection', function($data, PanelTemplate $t) {
	return new \series\SeriesUi()->numberCollection($data->eStructure, $data->c, $data->numbering);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	$t->section = 'production';

	return new \series\SeriesUi()->update($data->e, $data->add, $data->focus, $data->forecast);

});

new JsonView('changePlant', function($data, AjaxTemplate $t) {

	$t->qs('#series-create-plant [data-series-write-production="'.$data->index.'"]')->outerHtml(new \series\SeriesUi()->addFromPlant($data->e, $data->eCultivation, $data->ePlant, $data->index, $data->e['cAction']));
	$t->js()->eval('Series.showOrHideDeletePlant()');
	// Le bloc est rendu sur la série enregistrée : l'objectif saisi et pas encore enregistré reprend sa place de mesure
	$t->js()->eval('Series.updateArea(qs("#series-create-plant-list"))');

	if($data->fwInput !== NULL) {
		$t->js()->errors($data->fwInput);
	}

});

new AdaptativeView('updateComment', function($data, PanelTemplate $t) {
	return new \series\SeriesUi()->updateComment($data->e);
});

new AdaptativeView('createFrom', function($data, PanelTemplate $t) {

	$t->section = 'production';

	return new \series\SeriesUi()->createFrom($data->eStructure, $data->season);

});

new JsonView('queryCreate', function($data, AjaxTemplate $t) {
	$t->push('results', \series\SeriesUi::getAutocompleteCreate($data->eStructure, $data->season, $data->cPlant, $data->ccCrop, $data->cActionMain));
});

new AdaptativeView('createFromPlant', function($data, PanelTemplate $t) {

	$t->section = 'production';

	return new \series\SeriesUi()->createFromPlant($data->eStructure, $data->season, $data->eSeries, $data->eCultivation, $data->ePlant, $data->cAction);

});

new JsonView('addPlant', function($data, AjaxTemplate $t) {

	$t->qs('#series-create-plant input[name="index"]')->value($data->nextIndex);
	$t->qs('#series-create-plant-list')->insertAdjacentHtml('beforeend', new \series\SeriesUi()->addFromPlant($data->eSeries, $data->eCultivation, $data->ePlant, $data->nextIndex, $data->cAction));
	$t->js()->eval('Series.showOrHideDeletePlant()');
	// La série n'est pas postée : la mesure des variétés se reprend du formulaire, objectif saisi compris
	$t->js()->eval('Series.updateArea(qs("#series-create-plant-list"))');

});

new JsonView('durations', function($data, AjaxTemplate $t) {

	$t->push('durations', $data->durations);
	$t->push('source', new \series\CultivationUi()->getFriseSource($data->durations, $data->fromSequence, assistant: $data->eStructure->getView('viewSeriesAssistant')));

});

new JsonView('changeDensities', function($data, AjaxTemplate $t) {

	// La bibliothèque peut s'être fermée à la structure depuis l'ouverture du formulaire.
	// Un créneau ouvre ce formulaire sur une seule production, à l'index 0.
	// Le menu se désigne par son espèce : un formulaire rouvert sur une autre pendant la requête n'a pas à recevoir cette réponse.
	$t->qsa('#series-create-plant [data-density-plant="'.$data->ePlant['id'].'"]')->outerHtml($data->densities === [] ? '' : \plant\CommunityUi::getDensityMenu($data->densities, '[0]'));

});

new AdaptativeView('createFromSequence', function($data, PanelTemplate $t) {

	$t->section = 'production';

	return new \series\SeriesUi()->createFromSequence($data->eStructure, $data->season, $data->eSequence, $data->cCultivation, $data->cFlow, $data->events, $data->cAction);

});

new AdaptativeView('getTasksFromSequence', function($data, AjaxTemplate $t) {

	$t->qs('#series-create-tasks')->innerHtml(
		new \series\SeriesUi()->getTasksFromSequence($data->season, $data->eSequence, $data->events)
	);

});

new AdaptativeView('getCultivation', function($data, PdfTemplate $t) {

	$t->title = s("Plan de culture {value}", $data->season);

	echo \main\PdfUi::getHeader();
	echo \main\PdfUi::getStructure($data->e, $t->title, s("Saison {value}", $data->season));

	echo new \series\CultivationUi()->getPrinting($data->season, $data->e, $data->ccCultivation, $data->columns);

	echo \main\PdfUi::getFooter($data->e, note: s("Plan de culture édité le {date}.", ['date' => \util\DateUi::numeric(\Clock::date(), \util\DateUi::DATE)]), page: s("Page 1"));

});

new AdaptativeView('seedlingSeries', function($data, PanelTemplate $t) {
	return new \series\CultivationUi()->getSeedlingSeriesPanel($data->ePlant, $data->eVariety, $data->line, $data->cActionMain);
});

new AdaptativeView('getSeedling', function($data, PdfTemplate $t) {

	$t->title = s("Semences et plants {value}", $data->season);

	echo \main\PdfUi::getHeader();
	$criteria = \series\HeaderUi::getSeedlingCriteria($data->search);

	echo \main\PdfUi::getStructure($data->e, $t->title, s("Saison {value}", $data->season).($criteria === '' ? '' : ' &middot; '.$criteria));

	echo new \series\CultivationUi()->getSeedlingPrinting($data->sections, $data->search);

	echo \main\PdfUi::getFooter($data->e, note: s("Semences et plants édités le {date}.", ['date' => \util\DateUi::numeric(\Clock::date(), \util\DateUi::DATE)]));

});

new AdaptativeView('getSoil', function($data, PdfTemplate $t) {

	$t->title = match($data->soilView) {
		\structure\Member::GARDEN => s("Plan d'assolement {value}", $data->season),
		\structure\Member::PLAN => s("Liste d'assolement {value}", $data->season),
	};

	echo \main\PdfUi::getHeader();
	echo \main\PdfUi::getStructure($data->e, $t->title, s("Saison {value}", $data->season));

	echo match($data->soilView) {
		\structure\Member::GARDEN => new \series\PlaceGardenUi()->getPrinting($data->e, $data->cZone, $data->season),
		\structure\Member::PLAN => new \map\ZoneUi()->getPrinting($data->e, $data->cZone, $data->season),
	};

	echo \main\PdfUi::getFooter($data->e, note: match($data->soilView) {
		\structure\Member::GARDEN => s("Plan d'assolement édité le {date}.", ['date' => \util\DateUi::numeric(\Clock::date(), \util\DateUi::DATE)]),
		\structure\Member::PLAN => s("Liste d'assolement éditée le {date}.", ['date' => \util\DateUi::numeric(\Clock::date(), \util\DateUi::DATE)]),
	});

});

new AdaptativeView('density', function($data, PanelTemplate $t) {

	$t->section = 'production';

	return new \series\CultivationUi()->density($data->e, $data->eCultivation);

});

new JsonView('densityPlan', function($data, AjaxTemplate $t) {

	$t->push('plan', \sequence\CropUi::getImplantationPlan($data->plan));
	$t->push('stagger', \sequence\DensityPlanUi::hasStaggerChoice($data->plan));

});
?>
