<?php
// Comme `ReloadAction`, avec le bandeau des propositions retenues à la place du succès : il se pose après le
// rechargement, qui le retirerait sinon
new JsonView('doReconciliateProposed', function($data, AjaxTemplate $t) {

	$t->js()->errors($data->fw);

	if($data->origin === 'panel') {
		$t->ajaxReloadLayer();
	} else {
		$t->ajaxReload();
	}

});

new AdaptativeView('reconciliate', function($data, PanelTemplate $t) {

	return new \cash\TransactionUi()->reconciliate($data->e, $data->cPayment, $data->cElement, $data->partial, $data->gapMax, $data->isCashReceipts, $data->ePaymentSelected, $data->origin, $data->groupable);

});

new AdaptativeView('reconciliateGroup', function($data, PanelTemplate $t) {

	return new \cash\TransactionUi()->reconciliateGroup($data->e, $data->cPayment, $data->cTransaction, $data->ePaymentSelected, $data->group, $data->gapMax, $data->isCashReceipts, $data->origin);

});

new AdaptativeView('reconciliateTransaction', function($data, PanelTemplate $t) {

	return new \cash\TransactionUi()->reconciliateTransaction($data->e, $data->eSuggestion, $data->cTransaction, $data->gapMax, $data->origin);

});

new AdaptativeView('reconciliateCashflow', function($data, PanelTemplate $t) {

	return new \cash\TransactionUi()->reconciliateCashflow($data->e, $data->cCashflow, $data->origin);

});
