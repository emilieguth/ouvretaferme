<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \external\LineUi()->create($data->e);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \external\LineUi()->update($data->e);
});

new AdaptativeView('updateVat', function($data, PanelTemplate $t) {
	return new \external\LineUi()->updateVat($data->e);
});

new AdaptativeView('createProduct', function($data, PanelTemplate $t) {
	return new \external\LineUi()->createProduct($data->e, $data->eProduct);
});

new JsonView(['doUpdatePrice', 'doUpdateQuantity'], function($data, AjaxTemplate $t) {

	$eDocument = $data->e['document'];
	$eSaleOrder = $eDocument['eSaleOrder'];
	$eLine = $eDocument['cLine'][$data->e['position']];

	$t->qs('[data-external-row="'.$eLine['id'].'"]')->innerHtml(new \external\LineUi()->getRowOrderCells($eDocument, $eLine));
	// La mention « Pas de remise » de chaque article suit la remise de la vente
	if($data->discountChanged) {
		$t->qs('#external-order-table')->outerHtml(new \external\LineUi()->getSaleOrderTable($eSaleOrder, $eDocument['cLine']));
	} else {
		$t->qs('#external-order-item-'.$eLine['id'])->innerHtml(new \external\LineUi()->getSaleOrderItem($eSaleOrder, $eLine, $eSaleOrder['cItem'][$eLine['id']]));
	}
	$t->qs('#external-document-summary')->innerHtml(new \external\DocumentUi()->getSummary($eDocument));
	$t->qs('#external-document-bar')->outerHtml(new \external\DocumentUi()->getBar($eDocument));
	$t->qs('#external-document-end')->outerHtml(new \external\DocumentUi()->getEnd($eDocument));
	$t->qs('#external-document-state')->innerHtml(new \external\DocumentUi()->getState($eDocument));

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$results = \external\LineUi::getAutocompleteResults($data->cProduct);
	$results[] = \external\LineUi::getAutocompleteCreate($data->e);

	$t->push('results', $results);

});
?>
