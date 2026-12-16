<?php
new HtmlView('index', function($data, PdfTemplate $t) {
	echo new \journal\PurchaseBookUi()->getPdf($data->eStructureDeclarant, $data->year, $data->book);
});
?>
