<?php
new HtmlView('getForecast', function($data, PdfTemplate $t) {

	$t->title = \plant\PdfUi::getForecastTitle($data->season);

	$figures = new \plant\ForecastMonthUi()->getPdfFigures($data->ccForecast->count(), $data->month, $data->monthTotals);

	echo new \plant\PdfUi()->getForecast($data->eStructure, $data->season, $data->ccForecast, $data->totals, $figures);

});
?>
