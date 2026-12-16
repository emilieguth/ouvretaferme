<?php
new HtmlView('refund', function($data, AccountingPdfTemplate $t) {

	\Asset::css('financialYear', 'pdf.css');

	echo new \vat\RefundUi()->getPdf($data->eStructureDeclarant, $data->eDeclaration);

});
?>
