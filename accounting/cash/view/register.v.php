<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \cash\RegisterUi()->create($data->e);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \cash\RegisterUi()->update($data->e);
});

new AdaptativeView('ledger', function($data, PanelTemplate $t) {
	return new \cash\LedgerGapUi()->getPanel($data->eStructure, $data->e, $data->comparison, $data->causes, $data->eFinancialYear, $data->eJournalCodeBilan);
});

new AdaptativeView('linkStripeCash', function($data, PanelTemplate $t) {
	return new \cash\RegisterUi()->linkStripeCash($data->e);
});

new AdaptativeView('link', function($data, PanelTemplate $t) {
	return new \cash\RegisterUi()->link($data->e, $data->partner, [
		'dateMinimum' => $data->dateMinimum,
		'dateLastValid' => $data->dateLastValid,
		'dateFirst' => $data->dateFirst,
		'isOpen' => $data->isOpen,
		'fromDate' => $data->fromDate,
		'balance' => $data->balance,
		'amountInitial' => $data->amountInitial,
		'balanceRegister' => $data->balanceRegister,
		'hasBalanceGap' => $data->hasBalanceGap,
		'acceptBalance' => $data->acceptBalance,
		'isLinkable' => $data->isLinkable,
	]);
});
