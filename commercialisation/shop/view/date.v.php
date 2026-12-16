<?php
new AdaptativeView('program', function($data, PanelTemplate $t) {

	return new \shop\DateUi()->program($data->eShop);

});

new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \shop\DateUi()->create($data->e, $data->cProduct, $data->eDateBase);

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \shop\DateUi()->update($data->e);

});

new AdaptativeView('updateCatalogs', function($data, PanelTemplate $t) {

	return new \shop\DateUi()->updateCatalogs($data->e);

});

new AdaptativeView('updateOrderCollection', function($data, PanelTemplate $t) {

	return new \shop\DateUi()->updateOrderCollection($data->c, $data->windows);

});

new AdaptativeView('updateCatalogsCollection', function($data, PanelTemplate $t) {

	return new \shop\DateUi()->updateCatalogsCollection($data->c, $data->e);

});

new AdaptativeView('createCollection', function($data, PanelTemplate $t) {

	return new \shop\DateUi()->createCollection($data->e, $data->windows, $data->calendar, $data->points);

});

new JsonView('getCollectionCalendar', function($data, AjaxTemplate $t) {

	$t->push('calendar', new \shop\DateUi()->getCollectionCalendar($data->calendar));
	$t->push('count', count($data->calendar['dates']));

});

new JsonView('getMonth', function($data, AjaxTemplate $t) {

	$t->qs('#dates-'.$data->month)->outerHtml(new \shop\DateUi()->getMonth($data->eStructure, $data->eShop, $data->month, $data->cDate));

});

new JsonView('doUpdatePoint', function($data, AjaxTemplate $t) {
	$t->qs('#point-switch-'.$data->ePoint['id'])->toggleSwitch('post-status', [TRUE, FALSE]);
	$t->qs('#date-'.$data->e['id'].'-tab-points .util-counter')->innerHtml($data->e['nPoint']);
});

new JsonView('doUpdateCatalog', function($data, AjaxTemplate $t) {
	$t->qs('#catalog-switch-'.$data->eCatalog['id'])->toggleSwitch('post-status', [TRUE, FALSE]);
});

new HtmlView('getSales', function($data, PdfTemplate $t) {

	$t->title = new \selling\PdfUi()->getSalesByDateTitle($data->e);

	echo new \selling\PdfUi()->getSalesByDate($data->e, $data->cSale, $data->cItem, $data->template, $data->eStructure);

});

?>
