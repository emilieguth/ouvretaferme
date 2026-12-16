<?php
new AdaptativeView('updateRefund', function($data, PanelTemplate $t) {

	return new \vat\RefundUi()->update($data->eStructure, $data->e);

});

/**
 * La demande est enregistrée, le formulaire ne l'est pas : le montant se recopie dans sa case sans recharger
 * l'écran, qui perdrait ce qui n'a pas encore été sauvegardé.
 */
new JsonView('doUpdateRefund', function($data, AjaxTemplate $t) {

	$t->js()->closePanel('#panel-vat-refund');
	$t->qs('.vat-cerfa-form [name="'.$data->requestedField.'"]')->value($data->e['refundAmount']);
	$t->qs('#vat-refund-action')->outerHtml(new \vat\RefundUi()->getAction($data->eStructure, $data->e, $data->requestedField));
	$t->js()->eval('VatRefund.saved()');
	$t->js()->success('vat', 'Declaration::refundSaved');

});
?>
