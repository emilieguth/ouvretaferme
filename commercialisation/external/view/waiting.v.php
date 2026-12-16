<?php
new AdaptativeView('/@/ventes-a-importer', function($data, StructureTemplate $t) {

	$t->title = s("Ventes à importer");

	$t->nav = 'selling';
	$t->subNav = 'sale';

	$ui = new \external\DocumentUi();

	$t->mainTitle = $ui->getWaitingHeader($data->eStructure, $data->cDocument, $data->depositedFrom, $data->locked);

	if($data->locked) {
		echo new \external\PreviewUi()->getLocked($data->eStructure, $data->preview, $data->page);
	} else {
		echo $ui->getWaitingTable($data->cDocument);
	}

});
?>
