<?php
new AdaptativeView('forecastSold', function($data, StructureTemplate $t) {

	$t->canonical = \structure\StructureUi::urlCultivationForecastSold($data->eStructure, season: $data->season);
	$t->title = s("Prévisionnel financier de {value}", $data->eStructure['name']);
	$t->nav = 'cultivation';
	$t->subNav = 'forecast';

	$t->js()->replaceHistory(\plant\ForecastSoldUi::url($data->eStructure, $data->season, $data->search));

	$t->mainTitle = \series\HeaderUi::getForecast($data->eStructure, $data->season, url: fn(int $season) => \structure\StructureUi::urlCultivationForecastSold($data->eStructure, season: $season));

	echo \series\HeaderUi::getForecastViews($data->eStructure, $data->season, 'sold');
	echo new \plant\ForecastSoldUi()->get($data->eStructure, $data->season, $data->sold, $data->search);

});

// Un tri remplace le tableau, puis l'adresse triée de la page suit dans l'historique, comme dans la Saisie
new JsonView('list', function($data, AjaxTemplate $t) {

	$url = \plant\ForecastSoldUi::url($data->eStructure, $data->season, $data->search);

	$t->qs('#forecast-sold-list')->outerHtml(new \plant\ForecastSoldUi()->getList(
		$data->eStructure,
		$data->season,
		$data->sold['groups'],
		$data->sold['cPlant'],
		$data->search,
		$data->eStructure->hasVat()
	));
	$t->js()->pushHistory($url);
	$t->qs('body')->setAttribute('data-context', $url);

});
?>
