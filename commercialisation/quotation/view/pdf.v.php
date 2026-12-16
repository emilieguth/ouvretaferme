<?php
new HtmlView('index', function($data, PdfTemplate $t) {

	echo new \quotation\PdfUi()->get($data->cQuotation, $data->cSector, $data->filters, $data->date, $data->respondents, $data->both);

});

new HtmlView('community', function($data, PdfTemplate $t) {

	echo new \quotation\PdfUi()->getCommunity($data->eStructure, $data->eCommunity, $data->eCollect, $data->cQuotationPublished, $data->cSector, $data->scope, $data->type, $data->date, $data->zones, $data->range);

});
?>
