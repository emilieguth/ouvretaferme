<?php
new AdaptativeView('/@/journal/grand-livre', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'book';

	$t->title = s("Le grand livre de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlJournal($data->eStructure).'/grand-livre';

	$omnibox = $data->isBookEmpty ? '' : new \journal\BookUi()->getOmnibox($data->eStructure, $data->eStructure['eFinancialYear'], $data->filters, $data->eThirdParty, $data->cOperation->count());

	$t->mainTitle = new \journal\BookUi()->getBookTitle($data->eStructure, $data->eFinancialYearDocument, $data->filters, $omnibox, \journal\BookUi::getReviewUrl($data->eStructure, $data->eStructure['eFinancialYear'], $data->question));

	if($data->isBookEmpty) {

		echo new \journal\BookUi()->getEmpty($data->canCreateOperation);

	} else {

		echo new \journal\BookUi()->getBook($data->eStructure, $data->book, $data->eStructure['eFinancialYear'], $data->withLettering);
		echo \util\TextUi::pagination($data->book['page'], $data->book['nPage']);

	}


});

new JsonView('query', function($data, AjaxTemplate $t) {

	$t->push('results', new \journal\BookUi()->getOmniboxSuggestions(
		$data->eStructure,
		$data->eFinancialYear,
		$data->filters,
		$data->accountLabels,
		$data->cThirdParty,
		$data->dates,
		$data->query
	));

});
