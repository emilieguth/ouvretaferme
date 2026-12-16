<?php
new JsonView('weekChange', function($data, AjaxTemplate $t) {
	$t->qs('#'.$data->id)->outerHtml(\util\FormUi::weekSelector(
		$data->year, $data->linkWeeks, $data->linkMonths,
		onclickWeeks: $data->onclickWeeks,
		onclickMonths: $data->onclickMonths,
		defaultWeek: $data->default,
		minYear: $data->minYear,
		maxYear: $data->maxYear,
		maxWeek: $data->maxWeek,
		minWeek: $data->minWeek,
		close: $data->close,
		onrender: $data->onrender
	));
});
?>
