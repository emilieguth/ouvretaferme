<?php
new AdaptativeView('createCustomer', function($data, PanelTemplate $t) {
	return new \selling\InvoiceUi()->createCustomer($data->eStructure);
});

new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \selling\InvoiceUi()->create($data->e, $data->eSale, $data->cInvoiceDeposit);

});

new AdaptativeView('createDeposit', function($data, PanelTemplate $t) {

	return new \selling\InvoiceUi()->createDeposit($data->e, $data->eSale);

});

new AdaptativeView('createCollection', function($data, PanelTemplate $t) {

	return new \selling\InvoiceUi()->createCollection($data->e, $data->cSaleSelected, $data->cSaleMore, $data->since);

});

new AdaptativeView('updateOverpaid', function($data, PanelTemplate $t) {
	return new \payment\OverpaidUi()->update($data->e);
});

new AdaptativeView('updatePaymentStatusCollection', function($data, PanelTemplate $t) {
	return \payment\PaymentTransactionUi::updatePaymentStatusCollection($data->c);
});

new AdaptativeView('regenerate', function($data, PanelTemplate $t) {
	return new \selling\InvoiceUi()->regenerate($data->e);
});

new AdaptativeView('configureElectronicAddresses', function($data, PanelTemplate $t) {
	return new \selling\InvoiceUi()->electronicAddressesForm($data->e, $data->for);
});

new AdaptativeView('doCreate', function($data, AjaxTemplate $t) {

	$t->ajaxReload();
	$t->js()->success('selling', 'Invoice::created', [
		'actions' => new \selling\InvoiceUi()->getSuccessActions($data->e)
	]);

});

new AdaptativeView('doRegenerate', function($data, AjaxTemplate $t) {

	$t->ajaxReload();
	$t->js()->success('selling', 'Invoice::regenerated', [
		'actions' => new \selling\InvoiceUi()->getSuccessActions($data->e)
	]);

});

new AdaptativeView('updatePayment', function($data, PanelTemplate $t) {
	return new \selling\InvoiceUi()->updatePayment($data->e, $data->cInvoiceDeposit, $data->paymentNext, $data->paymentNew, $data->ePassPayment);
});

new AdaptativeView('updateComment', function($data, PanelTemplate $t) {
	return new \selling\InvoiceUi()->updateComment($data->e);
});

new AdaptativeView('createMonthly', function($data, PanelTemplate $t) {

	if($data->eContract->notEmpty()) {
		return new \selling\InvoiceUi()->createMonthly($data->eStructure, NULL, NULL, $data->e, $data->cSale, $data->cCustomerGroup, $data->eContract, $data->period);
	} else if($data->month === NULL) {
		return new \selling\InvoiceUi()->selectMonth($data->eStructure, $data->cCustomerGroup);
	} else {
		return new \selling\InvoiceUi()->createMonthly($data->eStructure, $data->month, $data->type, $data->e, $data->cSale, $data->cCustomerGroup);
	}

});


new AdaptativeView('/facture/{id}', function($data, StructureTemplate $t) {

	$t->title = \selling\InvoiceUi::getName($data->e);

	$t->nav = 'selling';
	$t->subNav = 'invoice';

	$t->mainTitle = new \selling\InvoiceUi()->getHeader($data->e, 'invoice');

	echo new \selling\InvoiceUi()->view($data->e, $data->cHistory);

});

new JsonView('query', function($data, AjaxTemplate $t) {
	$t->push('results', new \selling\InvoiceUi()->getOmniboxSuggestions($data->eStructure, $data->filters, $data->cCustomer, $data->query));
});
?>
