<?php
new HtmlView('balance', function($data, AccountingPdfTemplate $t) {

	echo new \journal\PdfUi()->balance($data->eStructureIdentity, $data->trialBalanceData, $data->type);

});

?>
