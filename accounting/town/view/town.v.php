<?php
new AdaptativeView('/@/analyses/comptabilite-3d', function($data, StructureTemplate $t) {

	// Le bourg vit parmi les analyses : la barre latérale garde « Comptabilité › Synthèse » en surbrillance
	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("{view} de {structure}", ['view' => s("Analyses financières"), 'structure' => $data->eStructure['name']]);
	$t->canonical = \town\TownUi::url($data->eStructure, $data->eFinancialYear, $data->eFinancialYearComparison);

	$uiDashboard = new \overview\AnalysisUi();

	$t->mainTitle = $uiDashboard->getTitle($data->eStructure, \overview\AnalysisLib::TAB_TOWN, $data->eStructure['cFinancialYear'], $data->eFinancialYear, $data->eFinancialYearComparison, FALSE);

	echo $uiDashboard->getTabs($data->eStructure, \overview\AnalysisLib::TAB_TOWN, $data->tabs, $data->eStructure['eFinancialYear'], $data->eFinancialYearComparison);

	if($data->isTeaser) {
		echo new \town\PreviewUi()->getTeaser();
		return;
	}

	if($data->hasOperation === FALSE) {
		echo $uiDashboard->getEmpty();
		return;
	}

	echo new \town\TownUi()->get($data->scene['eStructure'], $data->scene['payload'], $data->scene['bake'], $data->scene['cUnit'], $data->eUserEditor);

});

new JsonView('scene', function($data, AjaxTemplate $t) {

	// L'image seule, et non tout l'aperçu : l'attente posée à côté d'elle au clic (`PreviewUi::get()`) reste le même
	// nœud, qui bat sans repartir de zéro jusqu'à la première image de la scène
	$t->qs('#town-preview .town-preview-image')->outerHtml(new \town\TownUi()->get($data->scene['eStructure'], $data->scene['payload'], $data->scene['bake'], $data->scene['cUnit'], $data->eUserEditor));

});
?>
