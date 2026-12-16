<?php

new AdaptativeView('/@/journal/balance', function ($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'balance';

	$t->title = s("La balance de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlJournal($data->eStructure).'/balance';

	$omnibox = $data->isBalanceEmpty ? '' : new \journal\BalanceUi()->getOmnibox($data->eStructure, $data->eStructure['eFinancialYear'], $data->filters, $data->hasProof);

	$t->mainTitle = new \journal\BalanceUi()->getTitle($data->eStructure, $data->eFinancialYearDocument, $data->document, $data->precision, $omnibox);

	if($data->isBalanceEmpty) {
		echo new \journal\BalanceUi()->getEmpty($data->canCreateOperation);
	} else if($data->isBalanceSearchEmpty) {
		echo new \journal\JournalUi()->getNoResult();
	} else {
		echo new \journal\BalanceUi()->list($data->eStructure['eFinancialYear'], $data->eFinancialYearPrevious, $data->trialBalanceData, $data->trialBalancePreviousData, $data->search, $data->searches, $data->hasProof, $data->showProof, $data->nonJustified);
	}
echo '</div>';


});

new JsonView('query', function($data, AjaxTemplate $t) {

	$t->push('results', new \journal\BalanceUi()->getOmniboxSuggestions(
		$data->eStructure,
		$data->eFinancialYear,
		$data->filters,
		$data->accountLabels,
		$data->query,
		$data->hasProof
	));

});
