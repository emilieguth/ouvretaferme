<?php
new AdaptativeView('display', function($data, StructureTemplate $t) {

	$t->title = $data->e['name'];
	$t->nav = 'cultivation';
	$t->subNav = 'sequence';

	$publication = new \sequence\SequenceUi()->getPublication($data->eStructure, $data->e);

	$t->mainTitle = new \sequence\SequenceUi()->getHeader($data->eStructure, $data->e, $publication);
	echo new \sequence\SequenceUi()->getDetails($data->e);
	echo new \sequence\SequenceUi()->getRecord($data->eStructure, $data->e, $data->cFlow, $data->ccSeries, $publication);

	echo new \sequence\CropUi()->displayBySequence($data->e, $data->cActionMain);

	if($data->e->canWrite()) {
		echo new \sequence\SequenceUi()->getComment($data->e);
	}

	echo new \note\NoteUi()->getLinked($data->eStructure, $data->cNoteLinked, withTargets: TRUE);

	echo \main\DesignUi::getTitle('h3', s("Interventions"), new \sequence\FlowUi()->planTask($data->e));

	echo new \sequence\FlowUi()->getTimeline($data->e, $data->events, $data->e->canWrite());
	echo new \sequence\SequenceUi()->getSeries($data->e, $data->ccSeries);
	echo new \sequence\SequenceUi()->getPhotos($data->e, $data->cPhoto);

});

new AdaptativeView('createFrom', function($data, PanelTemplate $t) {
	return new \sequence\SequenceUi()->createFrom($data->e);
});

new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \sequence\SequenceUi()->create($data->e, $data->eCultivation, $data->ePlant, $data->cAction, $data->season);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \sequence\SequenceUi()->update($data->e, $data->cCultivation, $data->cAction, $data->add, $data->focus);
});

new AdaptativeView('duplicate', function($data, PanelTemplate $t) {
	return new \sequence\SequenceUi()->duplicate($data->e, $data->season, $data->cCultivation, $data->cAction, $data->weekMonths, $data->weekWindow);
});

new JsonView(['addPlant', 'createAddPlant'], function($data, AjaxTemplate $t) {

	$t->qs('#series-create-plant input[name="index"]')->value($data->nextIndex);
	$t->qs('#series-create-plant-list')->insertAdjacentHtml('beforeend', new \series\SeriesUi()->addFromPlant($data->eCultivation['series'], $data->eCultivation, $data->ePlant, $data->nextIndex, $data->cAction, itinerary: TRUE));
	$t->js()->eval('Series.showOrHideDeletePlant()');

});

new JsonView('changePlant', function($data, AjaxTemplate $t) {

	$t->qs('#series-create-plant [data-series-write-production="'.$data->index.'"]')->outerHtml(new \series\SeriesUi()->addFromPlant($data->eCultivation['series'], $data->eCultivation, $data->ePlant, $data->index, $data->cAction, itinerary: TRUE));
	$t->js()->eval('Series.showOrHideDeletePlant()');

});

new AdaptativeView('updateComment', function($data, PanelTemplate $t) {
	return new \sequence\SequenceUi()->updateComment($data->e);
});

new JsonView('query', function($data, AjaxTemplate $t) {

	$t->push('results', \sequence\SequenceUi::getAutocomplete($data->cSequence, $data->cActionMain));

});
?>
