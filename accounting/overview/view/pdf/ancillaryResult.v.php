<?php
new HtmlView('index', function($data, PdfTemplate $t) {
	echo new \overview\AncillaryResultUi()->getPdf($data->eStructureIdentity, $data->eFinancialYear, $data->result);
});
?>
