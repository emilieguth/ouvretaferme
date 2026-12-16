<?php
new HtmlView('index', function($data, PdfTemplate $t) {
	echo new \journal\PdfUi()->book($data->eStructureIdentity, $data->cOperation, $data->eFinancialYearSelected, $data->lettering, $data->date, $data->withLettering, $data->hasLate);
});

?>
