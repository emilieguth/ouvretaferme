<?php
new AdaptativeView('/@/facturation-electronique/facture/{id}', function($data, StructureTemplate $t) {

	$t->nav = 'invoicing';

	if($data->e->isSeller()) {

		$t->subNav = 'sell';

	} else {

		$t->subNav = 'buy';

	}

	$t->title = s("{invoicing} de {structure}", ['invoicing' => \invoicing\InvoicingUi::getName($data->e), 'structure' => $data->eStructure['name']]);
	$t->canonical = \invoicing\InvoicingUi::url($data->e);

	if($data->e['invoice']->notEmpty()) {

		$eInvoice = $data->e['invoice'];
		$eInvoice['invoicing'] = $data->e;

		$t->mainTitle = new \selling\InvoiceUi()->getHeader($eInvoice, 'invoicing');

		echo new \selling\InvoiceUi()->view($eInvoice, $data->cHistory);

	} else {

		$t->mainTitle = new \invoicing\InvoicingUi()->getMainTitle($data->e);

		echo new \invoicing\InvoicingUi()->view($data->e, $data->withAccount);

	}


});

new JsonView('candidates', function($data, AjaxTemplate $t) {

	$t->qs('#invoicing-candidates-cashflow')->outerHtml(new \invoicing\InvoicingUi()->getCashflowTable($data->e, $data->cCashflow, $data->searching));

});

new AdaptativeView('updateStatus', function($data, PanelTemplate $t) {

	return new \invoicing\InvoicingUi()->updateStatus($data->eStructure, $data->e);

});

new AdaptativeView('changeStatus', function($data, PanelTemplate $t) {

	return new \invoicing\EventUi()->add($data->e, $data->status);

});

new AdaptativeView('/@/invoicing/invoicing:updatePayment', function($data, PanelTemplate $t) {
	return new \invoicing\InvoicingUi()->updatePayment($data->e, $data->cInvoiceDeposit);
});

new AdaptativeView('updateComment', function($data, PanelTemplate $t) {
	return new \invoicing\InvoicingUi()->updateComment($data->e);
});
