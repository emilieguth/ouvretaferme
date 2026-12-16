<?php
new Page()
	->post('weekChange', function($data) {

		$data->id = POST('id');
		$data->year = POST('year', 'int');
		$data->minYear = POST('minYear', '?int');
		$data->maxYear = POST('maxYear', '?int');
		$data->maxWeek = POST('maxWeek', fn($value) => Filter::check('week', $value));
		$data->minWeek = POST('minWeek', fn($value) => Filter::check('week', $value));
		$data->linkWeeks = POST('linkWeeks');
		$data->linkMonths = POST('linkMonths');
		$data->default = POST('default');
		$data->onclickWeeks = POST('onclickWeeks', '?string');
		$data->onclickMonths = POST('onclickMonths', '?string');
		$data->onrender = POST('onrender', '?string');
		$data->close = POST('close', 'bool');

		throw new ViewAction($data);

	});
?>
