<?php
new HtmlView('index', function($data, AccountingPdfTemplate $t) {

	\Asset::css('vat', 'vat.css');
	\Asset::css('taxReturn', 'taxReturn.css');
	\Asset::css('taxReturn', 'pdf.css');

	echo new \taxReturn\PdfUi()->get($data->eStructure, $data->eStructureDeclarant, $data->eFinancialYear, $data->form, $data->taxReturnData, $data->associates, $data->descriptions, $data->state);

});
?>
