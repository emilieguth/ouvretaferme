<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \plant\ForecastUi()->create($data->e);
});

new AdaptativeView('plant', function($data, PanelTemplate $t) {
	return new \plant\ForecastUi()->getPlant($data->eStructure, $data->season, $data->ePlant, $data->eForecast);
});

new AdaptativeView('series', function($data, PanelTemplate $t) {
	return new \plant\ForecastUi()->getSeries($data->eStructure, $data->season, $data->ePlant, $data->ccForecast[$data->ePlant['id']], $data->cActionMain);
});

new AdaptativeView('prices', function($data, PanelTemplate $t) {
	return new \plant\ForecastUi()->getPrices($data->eStructure, $data->season, $data->cForecast);
});

new AdaptativeView('composition', function($data, PanelTemplate $t) {
	return new \plant\ForecastUi()->getComposition($data->eStructure, $data->season, $data->cForecast);
});

// Un tri remplace le tableau, puis l'adresse triée de la page suit dans l'historique, qu'un rechargement après une
// écriture relit (précédent : `production/aid/view/aid.v.php`).
new JsonView('list', function($data, AjaxTemplate $t) {

	$url = \plant\ForecastUi::url($data->eStructure, $data->season, $data->search);

	$t->qs('#forecast-list')->outerHtml(new \plant\ForecastUi()->getList($data->eStructure, $data->season, $data->ccForecast, $data->search));
	$t->js()->pushHistory($url);
	$t->qs('body')->setAttribute('data-context', $url);

});

// Après une écriture, la tête de la page et les lignes d'une espèce, chacune dans son tbody, rendues comme à
// l'ouverture de l'écran
$renderHead = function(AjaxTemplate $t, \structure\Structure $eStructure, int $season, \Collection $ccForecast, array $month, array $monthTotals): void {

	$uiMonth = new \plant\ForecastMonthUi();

	$t->qs('#forecast-month-figures')->outerHtml($uiMonth->getFigures($eStructure, $ccForecast->count(), $season, $month, $monthTotals));
	$t->qs('#forecast-month-season')->outerHtml($uiMonth->getSeason($eStructure, $season, $month, $monthTotals));

};

$renderRows = function(AjaxTemplate $t, \structure\Structure $eStructure, int $season, \plant\Plant $ePlant, \Collection $ccForecast): void {

	$cForecast = $ccForecast[$ePlant['id']];
	$multiple = ($cForecast->count() > 1);

	foreach($cForecast as $eForecast) {
		$t->qs('#forecast-row-'.$eForecast['id'])->innerHtml(new \plant\ForecastUi()->getRowContent($eStructure, $season, $eForecast, $multiple));
	}

};

$renderPlant = function(AjaxTemplate $t, \structure\Structure $eStructure, int $season, \plant\Plant $ePlant, \Collection $ccForecast, array $month, array $monthTotals) use($renderHead, $renderRows): void {

	$renderRows($t, $eStructure, $season, $ePlant, $ccForecast);
	$renderHead($t, $eStructure, $season, $ccForecast, $month, $monthTotals);

};

new JsonView('doUpdatePlant', function($data, AjaxTemplate $t) use($renderPlant) {

	$renderPlant($t, $data->eStructure, $data->season, $data->ePlant, $data->ccForecast, $data->month, $data->monthTotals);

	$t->js()->closePanel('#panel-forecast-plant');
	// La ligne du panneau s'éclaire une fois le panneau parti (MainJuiciness.flush())
	$t->js()->highlight(['#forecast-row-'.$data->eForecast['id'].' > .util-table-stack-lead']);

});

// Une valeur d'une série écrite dans le panneau des séries (`series/cultivation` et `series/series`, saisie rapide) : le
// panneau se recharge, et derrière lui la tête de la page et les lignes des espèces de la série que l'écran montre
new JsonView('doQuick', function($data, AjaxTemplate $t) use($renderHead, $renderRows) {

	foreach($data->cPlant as $ePlant) {

		if($data->ccForecast->offsetExists($ePlant['id'])) {
			$renderRows($t, $data->eStructure, $data->season, $ePlant, $data->ccForecast);
		}

	}

	$renderHead($t, $data->eStructure, $data->season, $data->ccForecast, $data->month, $data->monthTotals);

	$t->ajaxReloadLayer();

});

new JsonView('doUpdatePart', function($data, AjaxTemplate $t) use($renderPlant) {

	$renderPlant($t, $data->eStructure, $data->season, $data->ePlant, $data->ccForecast, $data->month, $data->monthTotals);

	$t->js()->highlight(['tbody[data-forecast-plant="'.$data->ePlant['id'].'"] > .util-table-stack-lead']);

});
?>
