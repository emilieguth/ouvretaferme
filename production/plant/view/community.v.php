<?php
new AdaptativeView('/ferme/{id}/bibliotheque/variete/{reference@int}', function($data, PanelTemplate $t) {

	if($data->locked) {
		return new \plant\CommunityUi()->getVarietyPanelLocked($data->eStructure, $data->ePlantVariety, $data->ePlant, $data->filters);
	}

	return new \plant\CommunityUi()->getVarietyPanel($data->eStructure, $data->ePlantVariety, $data->ePlant, $data->sheet, $data->rating, $data->filters);

});

new AdaptativeView('/ferme/{id}/bibliotheque', function($data, StructureTemplate $t) {

	$t->nav = 'cultivation';
	$t->subNav = 'library';

	$t->title = s("Bibliothèque de cultures");

	$t->mainTitle = \main\DesignUi::getPageHeader(
		$t->title,
		settings: \plant\CommunityUi::getSettingsButton($data->eStructure)
	);

	echo \plant\CommunityUi::getLibraryViews($data->eStructure, 'library');

	echo new \plant\CommunityHomeUi()->getStart($data->plants, $data->structures);

	echo new \plant\CommunityHomeUi()->get($data->eStructure, $data->home, $data->filters, $data->search);

});

new AdaptativeView('/ferme/{id}/bibliotheque/{plant}', function($data, StructureTemplate $t) {

	$t->nav = 'cultivation';
	$t->subNav = 'library';

	$t->title = $data->ePlant['name'];

	$ui = new \plant\CommunityUi();

	$t->mainTitle = \main\DesignUi::getPageHeader(
		encode($t->title),
		logo: \plant\PlantUi::getVignette($data->ePlant, size: '3rem'),
		back: \plant\CommunityMonthUi::urlBack($data->eStructure, $data->filters),
		settings: \plant\CommunityUi::getSettingsButton($data->eStructure)
	);

	if($data->locked) {
		echo $ui->getCropPlanLocked($data->eStructure, $data->filters);
		return;
	}

	echo $ui->getCropPlan(
		$data->eStructure,
		$data->ePlant,
		$data->cropPlan,
		$data->filters
	);

});

new AdaptativeView('settings', function($data, PanelTemplate $t) {

	return new \plant\CommunityUi()->updateSettings($data->eStructure, $data->eMember);

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$results = \plant\CommunityUi::getSuggestions(
		$data->eStructure,
		$data->cPlant,
		$data->filters,
		$data->query
	);

	$t->push('results', $results);

	if($results === []) {
		$t->push('said', s("Aucune espèce ne porte ce nom."));
	}

});

new JsonView('/ferme/{id}/bibliotheque/mois/{month@int}', function($data, AjaxTemplate $t) {

	$t->qs('#community-month')->outerHtml(new \plant\CommunityMonthUi()->get($data->eStructure, $data->plan, $data->seasonCreate));

});
