<?php
new HtmlView('index', function($data, PdfTemplate $t) {
	echo new \journal\CashReceiptsBookUi()->getPdf($data->eStructureIdentity, $data->eFinancialYear, $data->filters, $data->eThirdParty, $data->amountRange, $data->book, $data->summary, $data->hasVat);
});

new HtmlView('general', function($data, PdfTemplate $t) {
	echo new \journal\CashReceiptsBookUi()->getGeneralPdf($data->eStructureIdentity, $data->eFinancialYear, $data->filters, $data->eThirdParty, $data->eCashflow, $data->cPaymentMethod, $data->amountRange, $data->cOperation, $data->accounts);
});
?>
