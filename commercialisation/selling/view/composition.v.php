<?php
new AdaptativeView('/vente/{id}/ardoise', function($data, PanelTemplate $t) {

	return new \selling\CompositionUi()->getSlatePanel($data->e, $data->cSale);

});

new HtmlView('getSlate', function($data, PdfTemplate $t) {

	$t->title = new \selling\CompositionUi()->getSlateFilename($data->e);

	echo new \selling\CompositionUi()->getSlate($data->eStructure, $data->e, $data->slate['cSale'], $data->slate['lines']);

});
?>
