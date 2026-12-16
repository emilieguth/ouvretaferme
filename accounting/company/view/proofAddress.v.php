<?php
new AdaptativeView('accept', function($data, PanelTemplate $t) {

	return new \company\ProofAddressUi()->accept($data->eStructure, $data->eProofAddress);

});

new JsonView('doAccept', function($data, AjaxTemplate $t) {

	$t->qs('#proof-address-item')->outerHtml(new \company\ProofAddressUi()->getRecordCopy($data->eProofAddress));
	$t->qs('#proof-address-button')->outerHtml(new \company\ProofAddressUi()->getCopyButton($data->eProofAddress));
	$t->js()->closePanel('#panel-proof-address-accept');
	$t->js()->success('company', 'ProofAddress::accepted');

});
?>
