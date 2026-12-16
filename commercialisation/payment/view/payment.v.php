<?php
new JsonView('transactions', function($data, AjaxTemplate $t) {

	foreach($data->cPayment as $ePayment) {
		$t->qs('[data-transaction="transaction['.$ePayment['position'].']"]')->innerHtml(new \payment\PaymentTransactionUi()->getTransactions($ePayment));
	}

	$t->js()->errors($data->fw);

});
?>
