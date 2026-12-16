<?php
new AdaptativeView('incrementPlannedCollection', function($data, PanelTemplate $t) {
	return new \series\TaskUi()->updateIncrementPlannedCollection($data->eStructure, $data->c, $data->eSeries);
});

// La coche d'un traitement sans jour (`doUpdateDoneCollection`) : rien n'est écrit, la bulle du jour se pose sous la coche.
new JsonView('doUpdateDoneDay', function($data, AjaxTemplate $t) {

	$t->qs('#series-task-day-'.$data->eTask['id'])->remove();
	$t->qs('#series-task-done-'.$data->eTask['id'])->insertAdjacentHtml('afterend', new \series\TaskUi()->getDoneDay($data->eTask, $data->doneWeek, $data->days, $data->eSeries));

});

new AdaptativeView('doCheck', function($data, AjaxTemplate $t) {

	$t->qsa('.flow-timeline-description[data-task="'.$data->e['id'].'"]')->outerHtml(new \series\TaskUi()->getDescription($data->e));

});

new AdaptativeView('getFields', function($data, AjaxTemplate $t) {

	if($data->eTask['hasTools']->empty()) {
		$t->push('tools', '');
	} else {
		$t->push('tools', new \util\FormUi()->dynamicGroup($data->eTask, 'tools'));
	}

	$t->push('products', new \series\TaskUi()->getProductsField(new \util\FormUi(), $data->eTask));

	if($data->eTask['hasMethods']->empty()) {
		$t->push('methods', '');
	} else {
		$t->push('methods', new \util\FormUi()->dynamicGroup($data->eTask, 'methods'));
	}


});

new AdaptativeView('following', function($data, AjaxTemplate $t) {

	$t->qs('#series-choice')->outerHtml(new \series\TaskUi()->getShiftChoice($data->e, $data->cTaskFollowing, $data->cCultivationFollowing));

});

new AdaptativeView('getVarietiesField', function($data, AjaxTemplate $t) {

	if($data->eCultivation['cSlice']->empty()) {
		$t->push('field', '');
	} else {

		$cVariety = $data->eCultivation['cSlice']->getColumnCollection('variety');

		$t->push('field', new \series\TaskUi()->getVarietyGroup(new \util\FormUi(), $data->e, $cVariety));
	}


});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \series\TaskUi()->update($data->e, $data->cActionShortcut, $data->weeks, $data->when, $data->days, $data->date, $data->unplanned);
});

new AdaptativeView('updateHarvestCollection', function($data, PanelTemplate $t) {
	return new \series\TaskUi()->updateHarvestCollection($data->eStructure, $data->c, $data->cProductStock, $data->eProductBookmark);
});

new AdaptativeView('updatePlannedCollection', function($data, PanelTemplate $t) {
	return new \series\TaskUi()->updatePlannedCollection($data->eStructure, $data->c, $data->eSeries);
});

new JsonView('doUpdateHarvestCollection', function($data, AjaxTemplate $t) {
	$t->ajaxReload();
});

new JsonView('doUpdateUserCollection', function($data, AjaxTemplate $t) {

	switch(POST('reload')) {

		case 'context' :
			$t->ajaxReload();
			break;

		case 'layer' :
			$t->ajaxReloadLayer();
			$t->ajaxReload(purgeLayers: FALSE); // Le contexte principal ne doit pas interférer
			break;

	};

});

new AdaptativeView('updateCultivation', function($data, PanelTemplate $t) {
	return new \series\TaskUi()->updateCultivation($data->e, $data->cCultivation);
});

new JsonView('doUpdateCultivation', function($data, AjaxTemplate $t) {

	$t->ajaxRedirect(\series\SeriesUi::url($data->e['series']), purgeLayers: true);
	$t->js()->success('series', 'Task::cultivationUpdated');

});

new JsonView('getStockField', function($data, AjaxTemplate $t) {

	$t->qs('#task-harvest-stock')->outerHtml(new \series\TaskUi()->getStockField(
		new \util\FormUi(),
		$data->e,
		$data->cProductStock,
		$data->eProductBookmark
	));

});

new JsonView('doDelete', function($data, AjaxTemplate $t) {

	// Le message suit l'écran rechargé, comme la redirection du cadriciel rend ses instructions après elle :
	// affiché avant, il partirait avec les couches que le rechargement retire.
	if($data->urlBack === NULL) {
		$t->ajaxReload();
		$t->js()->success('series', 'Task::deleted');
	} else {
		$t->js()->eval('PlanningTaskDetail.deleted('.json_encode($data->urlBack).', '.json_encode(\series\AlertUi::getSuccess('Task::deleted')).')');
	}

});
?>
