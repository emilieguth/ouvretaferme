<?php
new HtmlView('index', function($data, AccountingPdfTemplate $t) {

	\Asset::css('financialYear', 'pdf.css');

	echo new \bank\StatementUi()->getPdf($data->eStructureDeclarant, $data->eBankAccount, $data->from, $data->to, $data->date, $data->cCashflow, $data->totals, $data->hasAnnotations, $data->hasAccounting, $data->isCashReceipts);

});
?>
