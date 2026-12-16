<?php
new HtmlView('index', function($data, AccountingPdfTemplate $t) {

	echo new \overview\PdfUi()->getBalanceSheet($data->eStructureIdentity, $data->type, $data->balanceSheetData, $data->balanceSheetGroups, $data->totals, $data->cAccount, $data->eFinancialYearPrevious, $data->model, $data->sheet, $data->isDetailed);

});

?>
