<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \asset\ExpenseUi()->create($data->e);

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$results = [];

	foreach($data->cOperation as $eOperation) {
		$results[] = \asset\ExpenseUi::getOperationAutocomplete($eOperation);
	}

	$t->push('results', $results);

});
