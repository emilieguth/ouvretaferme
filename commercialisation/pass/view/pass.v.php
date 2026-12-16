<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \pass\PassUi()->create($data->eOffer, $data->ePassFrom, $data->starts, $data->datesByStart, $data->priceByStart, $data->start, $data->paymentsMax, $data->cPayment, $data->cMethod, $data->cCustomerGroup, $data->walletShare);
});

new AdaptativeView('createCollection', function($data, PanelTemplate $t) {
	return new \pass\PassUi()->createCollection($data->eOffer, $data->cCustomer, $data->cCustomerSubscribed, $data->starts, $data->datesByStart, $data->priceByStart, $data->start, $data->paymentsMax, $data->cPayment, $data->cMethod, $data->walletShare);
});

new AdaptativeView('payments', function($data, AjaxTemplate $t) {

	if($data->eOffer->isWallet()) {
		$t->qs('#panel-pass-create [data-wrapper="paymentMode"]')->outerHtml(new \pass\PassUi()->getWalletGroup(new \util\FormUi(), $data->walletShare));
	} else {
		$t->qs('#panel-pass-create [data-wrapper="payments"]')->outerHtml(new \pass\PassUi()->getPaymentsGroup(new \util\FormUi(), $data->paymentsMax, $data->cPayment, $data->collection));
	}

});

new AdaptativeView('cancel', function($data, PanelTemplate $t) {
	return new \pass\PassUi()->cancel($data->e, $data->cMethod, $data->origin);
});

new AdaptativeView('refund', function($data, PanelTemplate $t) {
	return new \pass\PassUi()->refund($data->e, $data->cMethod, $data->origin);
});

new AdaptativeView('cancelPayment', function($data, PanelTemplate $t) {
	return new \pass\PassUi()->cancelPayment($data->e, $data->origin);
});

new AdaptativeView('/abonnement/{id}', function($data, StructureTemplate $t) {

	$t->title = s("Abonnement {value}", \entry\IntentionUi::of($data->e['customer']->getName(), lower: FALSE));
	$t->canonical = \pass\PassUi::url($data->e);

	$t->nav = 'selling';
	$t->subNav = 'pass';

	$t->mainTitle = \pass\PassUi::getTitle($data->e, $data->back);

	echo new \pass\PassUi()->getOne($data->e, $data->cPassProduct, $data->cDeliveryPlanned, $data->calendar, $data->canWrite);

});
?>
