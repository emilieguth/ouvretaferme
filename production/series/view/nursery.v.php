<?php
new AdaptativeView('nursery', function($data, StructureTemplate $t) {

	$t->canonical = LIME_REQUEST;
	$t->title = s("Pépinière de {value}", $data->eStructure['name']);
	$t->nav = 'cultivation';
	$t->subNav = 'seedling';

	// Le choix d'une saison garde l'état du bloc des plateaux, que nursery.js tient à jour quand il change
	$t->mainTitle = \series\HeaderUi::getSeedling($data->eStructure, $data->season, fn(int $season) => \structure\StructureUi::urlCultivationNursery($data->eStructure, $season).'?open='.($data->open ? 1 : 0));

	// Une saison sans série montre l'affiche de « Semences et plants », sans onglets, comme l'approvisionnement
	if($data->nSeries === 0) {
		echo \series\CultivationUi::getSeedlingWaiting($data->eStructure, $data->season);
		return;
	}

	echo \series\HeaderUi::getSeedlingViews($data->eStructure, $data->season, 'nursery');
	echo new \series\NurseryUi()->get($data->eStructure, $data->eConfiguration, $data->season, $data->year, $data->nursery, $data->place, $data->yearWeeks, $data->weekMonths, $data->week, $data->groups, $data->open, $data->trays, $data->chart, $data->search);

});
?>
