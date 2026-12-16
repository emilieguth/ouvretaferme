<?php
new AdaptativeView('generate', function($data, AjaxTemplate $t) {

	$t->ajaxReload();
	$t->js()->success('financialYear', 'FinancialYear::pdf.generationStacked', [
		'type' => $data->type,
	]);

});

new HtmlView('attestation', function($data, AccountingPdfTemplate $t) {

	echo new \financialYear\FecUi()->getAttestation($data->eStructureIdentity);

});
