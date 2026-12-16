<?php
new AdaptativeView('/@/vente-externe/{id}', function($data, StructureTemplate $t) {

	$t->title = \external\DocumentUi::getName($data->e);

	$t->nav = 'selling';
	$t->subNav = 'sale';

	$ui = new \external\DocumentUi();

	$t->mainTitle = $ui->getHeader($data->e, '<span id="external-document-state">'.$ui->getState($data->e).'</span>');

	echo $ui->display($data->e);

});

new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \external\DocumentUi()->create($data->eDocumentReplaced, $data->tosFeature);
});

new AdaptativeView('files', function($data, PanelTemplate $t) {
	return new \external\DocumentUi()->files($data->e);
});

new AdaptativeView('import', function($data, PanelTemplate $t) {
	return new \external\DocumentUi()->import($data->e);
});

new AdaptativeView('importSheet', function($data, PanelTemplate $t) {
	return new \external\DocumentUi()->importSheet($data->e);
});

new JsonView('checkWaiting', function($data, AjaxTemplate $t) {

	$ui = new \external\DocumentUi();

	foreach($data->cDocumentDone as $eDocument) {
		$t->qs('#external-waiting-'.$eDocument['id'])->outerHtml($ui->getWaitingRow($eDocument));
	}

	foreach($data->idsGone as $id) {
		$t->qs('#external-waiting-'.$id)->remove();
	}

});

new JsonView('doAbandon', function($data, AjaxTemplate $t) {

	$t->qs('#external-waiting-'.$data->e['id'])->remove(['mode' => 'fadeOutSlideUp']);
	$t->qs('#external-waiting-context')->outerHtml(new \external\DocumentUi()->getWaitingContext($data->cDocument, $data->depositedFrom));

	$t->js()->success('external', 'Document::abandoned');

});
?>
