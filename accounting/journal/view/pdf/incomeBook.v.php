<?php
new HtmlView('index', function($data, PdfTemplate $t) {
	echo new \journal\IncomeBookUi()->getPdf($data->eStructureDeclarant, $data->year, $data->book);
});
?>
