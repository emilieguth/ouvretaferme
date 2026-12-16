<?php
new AdaptativeView('/ferme/{id}/varietes/criteres', function($data, StructureTemplate $t) {

	$t->nav = 'cultivation';
	$t->subNav = 'library';

	$t->title = s("Bibliothèque de cultures");

	$t->mainTitle = \main\DesignUi::getPageHeader($t->title);

	echo \plant\CommunityUi::getLibraryViews($data->eStructure, 'variety');

	echo \plant\VarietyRatingUi::getStart($data->votes);

	// La frise est celle de la campagne : c'est le même écran en trois temps, et elle
	// est ce par quoi on passe de l'un à l'autre.
	echo new \plant\CommunityUi()->getCalendar($data->eStructure, 'criteria');

	echo new \plant\PlantUi()->updateCriterion(
		$data->eStructure,
		$data->cPlant,
		$data->cPlantCriterionByType,
		\structure\StructureUi::urlIntelligenceVarietyCriteria($data->eStructure),
		$data->filter
	);

});

// Une action ne renvoie que ce qui change : poser un critère modifie la case, le
// compteur de la ligne et le plafond des cases restantes, tous dans la même ligne.
new AdaptativeView('doToggle', function($data, AjaxTemplate $t) {

	$t->qs('#plant-criterion-row-'.$data->e['id'])->innerHtml(
		new \plant\PlantUi()->getCriterionCells($data->e, $data->cPlantCriterionByType)
	);

});
?>
