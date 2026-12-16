<?php
/**
 * Le bloc « Assolement » de la fiche série, remis à jour depuis le panneau ouvert
 * par-dessus elle. Le panneau est une couche d'historique : sa fermeture repose la
 * page telle qu'elle était sans la redemander au serveur, c'est donc à l'écriture
 * de rafraîchir le bloc.
 *
 * $data->eContext porte la série de la fiche, relue après l'écriture par
 * PlaceLib::putPlanContext(). Le même panneau sert aussi à assoler une
 * intervention, qui ne touche pas l'assolement de la série : d'où le test de type.
 */
$refreshSeriesPlace = function(\stdClass $data, AjaxTemplate $t): void {

	if(
		$data->origin !== 'series' or
		($data->eContext instanceof \series\Series) === FALSE or
		$data->eContext->empty()
	) {
		return;
	}

	$t->qs('#series-soil')->outerHtml(new \series\SeriesUi()->updatePlace($data->eContext, $data->eContext['cPlace']));

};

/**
 * Le pied du panneau d'assolement d'une série, qui dit ce qui est placé face à l'objectif. Les gestes du
 * plan écrivent sans recharger le panneau : sans cette instruction, le pied garde la valeur de son
 * ouverture. Hors du panneau (page d'assolement), le sélecteur ne trouve rien et l'instruction n'agit pas.
 */
$refreshSubmit = function(\Element $eContext, AjaxTemplate $t): void {

	if(
		($eContext instanceof \series\Series) === FALSE or
		$eContext->empty()
	) {
		return;
	}

	$t->qs('#panel-place-update .place-update-submit')->outerHtml(new \series\PlaceUi()->getSubmit('series', $eContext));

};

/**
 * Les cartes du bac des séries qu'un geste redessine. Elles suivent la portée retenue, sans que les autres cartes
 * soient relues (`SeriesSelector.followCards()`).
 */
$replaceCards = function(array $cards, AjaxTemplate $t): void {

	if($cards === []) {
		return;
	}

	foreach($cards as $cultivation => $card) {
		$t->qs('#series-selector-'.$cultivation)->outerHtml($card);
	}

	$t->js()->eval('SeriesSelector.followCards('.json_encode(array_keys($cards)).')');

};

new AdaptativeView('updateModal', function($data, PanelTemplate $t) {
	return new \series\PlaceUi()->update($data->e['structure'], $data->source, $data->e, $data->cZone, $data->search, $data->viewSoil, $data->eZoneSelected, $data->origin);
});

new JsonView('updateCultivation', function($data, AjaxTemplate $t) use($replaceCards) {

	if($data->full) {

		$plan = ($data->viewSoil === \structure\Member::GARDEN) ?
			new \series\PlaceGardenUi()->setUngrouped($data->ungrouped)->setPlaced($data->e)->getGarden($data->e['structure'], $data->cZone, $data->eZoneSelected, $data->e['season']) :
			new \map\ZoneUi()->setPlaced($data->e)->getPlan($data->e['structure'], $data->cZone, $data->eZoneSelected, $data->e['season']);

		$t->qs('#zone-container')->outerHtml($plan);
		$t->js()->eval('SeriesPlacement.syncPosing()');

	} else if($data->viewSoil === \structure\Member::GARDEN) {

		$t->js()->eval('SeriesPlacement.applyGarden('.json_encode(
			new \series\PlaceGardenUi()->setPlaced($data->e)->getGardenState($data->e['structure'], $data->cZone, $data->e['season'])
		).')');

	} else {

		$t->js()->eval('SeriesPlacement.apply('.json_encode(
			new \series\PlaceUi()->getPlacementState($data->e['structure'], $data->cZone, $data->e, $data->e['season'])
		).')');

	}

	$cards = new \series\SeriesUi()->getSelectorCards($data->e['structure'], $data->ccCultivation, $data->e, $data->e, $data->cZone, $data->search);

	$replaceCards($cards, $t);

	$t->js()->eval('SeriesSelector.markSeries('.$data->e['id'].')');
	$t->js()->eval('SeriesResize.paintTarget()');

	if($data->full) {

		// Le plan vient d'être refait : il retrouve son défilement et il ignore le
		// filtre que la fiche affiche.
		$t->js()->eval('SeriesScroll.restore()');
		$t->js()->eval('SeriesPlace.search()');

	} else {

		$t->js()->eval('SeriesPlace.searchIfFiltered()');

	}

	$t->js()->eval('SeriesResize.updateJumpersAfterPaint()');

});

new JsonView('panel', function($data, AjaxTemplate $t) use($replaceCards) {

	$cards = new \series\SeriesUi()->getSelectorCards($data->e['structure'], $data->ccCultivation, $data->e, $data->e, $data->cZone, $data->search);

	$replaceCards($cards, $t);

	// Les filtres de la fiche s'appuient sur les attributs de test des colonnes du
	// plan : le panneau les calcule déjà, il lui restait à les y poser.
	$t->js()->eval('SeriesPlacement.applyFilters('.json_encode(
		new \series\PlaceUi()->getFilterState($data->cZone)
	).')');

	$t->js()->eval('SeriesSelector.markSeries('.$data->e['id'].')');
	$t->js()->eval('SeriesSelector.reveal('.$data->e['id'].')');

	$t->js()->eval('SeriesResize.restoreSelection('.$data->e['id'].')');

	$t->js()->eval('SeriesPlace.search()');

});

new JsonView('bedPanel', function($data, AjaxTemplate $t) {

	$t->qs('#place-panel')->innerHtml(
		new \series\PlacePanelUi()->getBedPanel($data->eBed, $data->eSeriesContext, $data->cSeriesBed, $data->rotations, $data->freeGap, $data->cBedSwap, $data->e['season'], $data->cNoteLinked)
	);

});

new JsonView('ungroupAi', function($data, AjaxTemplate $t) {

	$uiGarden = new \series\PlaceGardenUi()->setUngrouped($data->ungrouped);

	if($data->eContext->notEmpty()) {
		$uiGarden->setPlaced($data->eContext);
	}

	[$startTs, $stopTs] = $uiGarden->prepareGarden($data->e['structure'], $data->cZone, $data->e['season']);

	$months = $uiGarden->getGardenMonths($startTs, $stopTs, $data->e['season']);

	$targets = array_map(intval(...), $data->targetBeds ?? []);

	foreach($data->cZone as $eZone) {

		// Lu avant la boucle : une Collection n'a qu'un curseur, que hasNamedPlots() ramènerait au premier jardin nommé
		$named = \map\PlotUi::hasNamedPlots($eZone['cPlot']);

		foreach($eZone['cPlot'] as $ePlot) {

			$touched = FALSE;

			foreach($ePlot['cBed'] as $eBed) {

				if(in_array($eBed['id'], $targets, TRUE)) {
					$touched = TRUE;
					break;
				}

			}

			if($touched === FALSE) {
				continue;
			}

			$t->qs('#'.\series\PlaceGardenUi::getGardenPlotId($ePlot))->outerHtml(
				$uiGarden->getGardenPlot($data->e['structure'], $ePlot, $data->e['season'], $months, $startTs, $stopTs, named: $named, eZone: $eZone)
			);

		}

	}

	$t->js()->eval('SeriesHidden.repaint()');
	$t->js()->eval('SeriesPlace.search()');
	$t->js()->eval('SeriesPlace.repaintAfterRender()');
	$t->js()->eval('SeriesResize.updateJumpers()');
	$t->js()->eval('SeriesScroll.restore()');

});

new JsonView('doTargetAi', function($data, AjaxTemplate $t) use($refreshSeriesPlace, $refreshSubmit, $replaceCards) {

	$eContext = $data->eContext;

	$cards = [];

	if($data->e instanceof \series\Series) {

		// Une planche vidée ou échangée redessine les cartes des séries qu'elle portait (`PlaceLib::putPlanContext()`)
		foreach($data->cSeriesCards ?? [$data->e] as $eSeries) {
			$cards += new \series\SeriesUi()->getSelectorCards($data->e['structure'], $data->ccCultivation, $eSeries, $eContext, $data->cZone, $data->search);
		}

	}

	$replaceCards($cards, $t);

	if($eContext->notEmpty()) {
		$t->js()->eval('SeriesSelector.markSeries('.$eContext['id'].')');
	}

	$targets = array_map(intval(...), $data->targetBeds ?? []);

	$garden = ($data->viewSoil === \structure\Member::GARDEN);

	if($garden) {

		$uiGarden = new \series\PlaceGardenUi()->setUngrouped($data->ungrouped);

		if($eContext->notEmpty()) {
			$uiGarden->setPlaced($eContext);
		}

		[$startTs, $stopTs] = $uiGarden->prepareGarden($data->e['structure'], $data->cZone, $data->e['season']);

		$months = $uiGarden->getGardenMonths($startTs, $stopTs, $data->e['season']);

	} else {

		$uiBed = new \map\BedUi();
		$uiPlot = new \map\PlotUi();

		// Une planche redessinée seule reprend les bornes que le plan entier lui donne
		// (`PlotUi`) : sans elles, la planche qu'on vient de vider n'offrait plus de bouton Ajouter.
		$target = new \series\PlaceUi()->getPlacedBounds($data->e['structure'], $eContext, $data->e['season']);

	}

	foreach($data->cZone as $eZone) {

		// Lu avant la boucle : une Collection n'a qu'un curseur, que hasNamedPlots() ramènerait au premier jardin nommé
		$named = \map\PlotUi::hasNamedPlots($eZone['cPlot']);

		foreach($eZone['cPlot'] as $ePlot) {

			$touched = FALSE;

			foreach($ePlot['cBed'] as $eBed) {

				if(in_array($eBed['id'], $targets, TRUE)) {
					$touched = TRUE;
					break;
				}

			}

			if($touched === FALSE) {
				continue;
			}

			if($garden) {

				$t->qs('#'.\series\PlaceGardenUi::getGardenPlotId($ePlot))->outerHtml(
					$uiGarden->getGardenPlot($data->e['structure'], $ePlot, $data->e['season'], $months, $startTs, $stopTs, named: $named, eZone: $eZone)
				);

				continue;

			}

			$withSize = (\map\PlotUi::getBedsSize($ePlot) === NULL);

			foreach($ePlot['cBed'] as $eBed) {

				if(in_array($eBed['id'], $targets, TRUE) === FALSE) {
					continue;
				}

				$t->qs('#'.\map\BedUi::getBedLineId($eBed))->outerHtml(
					$uiBed->displayBedFromPlot($data->e['structure'], $ePlot, $eBed, $data->e['season'], $eContext, FALSE, target: $target, withSize: $withSize)
				);

			}

			$t->qs('#plot-foot-'.$ePlot['id'])->outerHtml($uiPlot->getPlotCardFoot($ePlot, $data->e['season'], $eContext));

		}

	}

	$refreshSeriesPlace($data, $t);
	$refreshSubmit($eContext, $t);

	$t->js()->eval('SeriesHidden.repaint()');
	$t->js()->eval('SeriesPlace.search()');
	$t->js()->eval('SeriesResize.updateJumpers()');
	$t->js()->eval('SeriesScroll.restore()');
	$t->js()->eval('SeriesResize.paintTarget()');

	// Une planche vidée ou échangée sans série armée n'a pas de série à faire arriver
	if($data->e->exists()) {
		$t->js()->eval('SeriesPlace.flashSeries('.$data->e['id'].', "'.$data->gesture.'", '.json_encode($targets).')');
		$t->js()->eval('SeriesResize.restoreSelection('.$data->e['id'].')');
	} else {
		$t->js()->eval('SeriesResize.restoreSelection()');
	}

	$t->js()->eval('SeriesPlace.search()');

});

new JsonView('doMove', function($data, AjaxTemplate $t) use($refreshSeriesPlace, $refreshSubmit) {

	$eContext = $data->eContext;

	$t->qs('#series-selector-list')->outerHtml(new \series\SeriesUi()->getSelectorSeries($data->e['structure'], $data->ccCultivation, $eContext, $data->cZone, $data->search));
	$t->js()->eval('SeriesSelector.restoreSort()');

	if($eContext->notEmpty()) {
		$t->js()->eval('SeriesSelector.markSeries('.$eContext['id'].')');
	}

	if($data->viewSoil === \structure\Member::GARDEN) {

		$garden = new \series\PlaceGardenUi()->setUngrouped($data->ungrouped);

		if($eContext->notEmpty()) {
			$garden->setPlaced($eContext);
		}

		$plan = $garden->getGarden($data->e['structure'], $data->cZone, $data->eZoneSelected, $data->e['season']);

	} else {

		$zone = new \map\ZoneUi();

		if($eContext->notEmpty()) {
			$zone->setPlaced($eContext);
		}

		$plan = $zone->getPlan($data->e['structure'], $data->cZone, $data->eZoneSelected, $data->e['season']);

	}

	$t->qs('#zone-container')->outerHtml($plan);

	$refreshSeriesPlace($data, $t);
	$refreshSubmit($eContext, $t);

	$t->js()->success('series', 'Series::movedSoil');
	$t->js()->eval('SeriesSelector.restoreFilter()');
	$t->js()->eval('SeriesHidden.repaint()');
	$t->js()->eval('SeriesPlace.search()');
	$t->js()->eval('SeriesResize.updateJumpers()');
	$t->js()->eval('SeriesScroll.restore()');
	$t->js()->eval('SeriesResize.paintTarget()');
	$t->js()->eval('SeriesPlace.flashSeries('.$data->e['id'].', "'.$data->gesture.'", '.json_encode(array_map(intval(...), $data->flashBeds ?? [])).')');
	$t->js()->eval('SeriesResize.restoreSelection('.$data->e['id'].')');

	$t->js()->eval('SeriesPlace.search()');

});

new JsonView('doUpdate', function($data, AjaxTemplate $t) {

	switch($data->source) {

		case 'cultivation' :
			$t->qs('#series-selector-list')->outerHtml(new \series\SeriesUi()->getSelectorSeries($data->e['structure'], $data->ccCultivation));
			$t->js()->eval('SeriesSelector.restoreSort()');
			if($data->viewSoil === \structure\Member::GARDEN) {
				$plan = new \series\PlaceGardenUi()->setUngrouped($data->ungrouped)->getGarden($data->e['structure'], $data->cZone, $data->eZoneSelected, $data->e['season']);
			} else {
				$plan = new \map\ZoneUi()->getPlan($data->e['structure'], $data->cZone, $data->eZoneSelected, $data->e['season']);
			}

			$t->qs('#zone-container')->outerHtml($plan);

			$t->js()->eval('SeriesScroll.restore()');
	$t->js()->eval('SeriesResize.paintTarget()');

			$t->js()->success('series', 'Series::updatedSoil');
			$t->js()->eval('SeriesSelector.select('.$data->eCultivation['id'].')');
			$t->js()->eval('SeriesSelector.restoreFilter()');
			break;

		case 'series' :
			$t->js()->moveHistory(-1);
			$t->qs('#series-soil')->outerHtml(new \series\SeriesUi()->updatePlace($data->e, $data->cPlace));
			break;

		case 'task' :
			$t->js()->moveHistory(-1);
			$t->ajaxReload(purgeLayers: FALSE);
			break;

	}

});

new JsonView('doSoilColor', function($data, AjaxTemplate $t) {

	$t->push('color', \series\PlaceUi::getSoilColor($data->eStructure));
	$t->push('blocks', \series\PlaceUi::getSoilRepaint($data->eStructure, $data->ccCultivation, $data->view));
	$t->push('cards', new \series\SeriesUi()->getSelectorRepaint($data->eStructure, $data->ccCultivation));

});

new JsonView('sheet', function($data, AjaxTemplate $t) {

	$t->qs('#place-sheet')->outerHtml(new \series\PlaceSheetUi()->get($data->eStructure, $data->eSeries, $data->date, $data->sheet, $data->color, $data->inPlace, $data->cCultivation, $data->canHarvest, $data->canTask));

});

new JsonView('doSheet', function($data, AjaxTemplate $t) {

	if($data->panel === 'planning-harvest-keypad') {
		$t->js()->eval('PlanningHarvestKeypad.close()');
	} else if($data->panel !== NULL) {
		$t->js()->closePanel('#'.$data->panel);
	}

	// Le panneau fermé, la fiche redessinée s'éclaire : c'est ce qui dit que la saisie est prise.
	$t->qs('#place-sheet')->outerHtml(new \series\PlaceSheetUi()->get($data->eStructure, $data->eSeries, $data->date, $data->sheet, $data->color, $data->inPlace, $data->cCultivation, $data->canHarvest, $data->canTask), highlight: $data->panel !== NULL);

});

/**
 * L'objectif de la série armée, modifié dans sa carte (`series:doQuick`, `origin=place`) : seul ce qui le lit se
 * redessine, le chiffre de chaque carte, les tuiles et la jauge, la cible que lit « Ajouter », et la portée de la
 * carte, qui sort de « À assoler » quand l'objectif est atteint ou y revient. Le formulaire de la
 * saisie ne porte pas les filtres de la fiche, que l'objectif ne change pas : redessiner la carte entière les rendrait
 * sans eux.
 */
new JsonView('doQuick', function($data, AjaxTemplate $t) {

	$cultivations = $data->cCultivation->getIds();

	[$value, $target] = \series\SeriesUi::getSelectorValues($data->e);

	$placed = \series\SeriesUi::isSelectorPlaced($value, $target);

	foreach($cultivations as $cultivation) {

		$card = '#series-selector-'.$cultivation;

		if($placed) {
			$t->qs($card)->setAttribute('data-placed', '');
		} else {
			$t->qs($card)->removeAttribute('data-placed');
		}

		$t->qs($card.' .series-selector-place')->outerHtml(\series\SeriesUi::getSelectorPlace($data->e));
		$t->qs($card.' > .place-context')
			->setAttribute('data-value', $value)
			->setAttribute('data-target', (string)$target);
		$t->qs($card.' .place-context-figures')->outerHtml(\series\PlaceUi::getPlaceFigures($data->e, $cultivation), highlight: TRUE);

	}

	$t->js()->eval('SeriesSelector.paintCounts()');

});
?>
