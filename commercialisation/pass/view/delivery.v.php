<?php
new AdaptativeView('date', function($data, PanelTemplate $t) {
	return new \pass\DeliveryUi()->getDate($data->eStructure, $data->date, $data->due, $data->cDelivery, $data->products, $data->creatable, $data->closable, $data->cOfferClosed, $data->search, $data->owed);
});

new AdaptativeView('closeDate', function($data, PanelTemplate $t) {
	return new \pass\DeliveryUi()->closeDate($data->eStructure, $data->eOffer, $data->date, $data->late, $data->closableDates, $data->cDelivery, $data->cOfferRefused);
});

/**
 * Au stand, les abonnés se marquent l'un après l'autre dans la liste de la date : le calque se relit à sa place, et la
 * console d'en dessous, dont les comptes ont changé, se relit à la fermeture de la liste (`Lime.Panel.internalClose()`).
 * La fiche d'un abonnement, page sans calque, n'a pas de liste à marquer, et le rechargement du calque la relit entière.
 */
new JsonView('doDone', function($data, AjaxTemplate $t) {

	$t->qs('#panel-pass-date')->setAttribute('data-close', 'reload');
	$t->js()->success('pass', 'Delivery::done');
	$t->ajaxReloadLayer();

});

new JsonView('doDoneCollection', function($data, AjaxTemplate $t) {

	$t->qs('#panel-pass-date')->setAttribute('data-close', 'reload');
	$t->js()->success('pass', 'Delivery::doneCollection');
	$t->ajaxReloadLayer();

});

/**
 * « Remettre à livrer » s'ouvre par-dessus la liste de la date ou la fiche de l'abonnement. Relire le calque relirait
 * le panneau lui-même, dont l'adresse est en tête de l'historique et que le geste vient de fermer : il se ferme, et sa
 * fermeture relit ce qu'il couvrait, la liste à sa place avec sa recherche, ou la fiche.
 */
new JsonView('doUndo', function($data, AjaxTemplate $t) {

	$t->qs('#panel-pass-undo')->setAttribute('data-close', 'reload');
	$t->js()->success('pass', 'Delivery::undo');
	$t->js()->closePanel('#panel-pass-undo');

});

new HtmlView('getPdf', function($data, PdfTemplate $t) {

	$t->title = \pass\DeliveryUi::getPdfFilename($data->date);

	echo new \pass\DeliveryUi()->getPdf($data->eStructure, $data->date, $data->ccDelivery, $data->deliveries, $data->unpaid, $data->products, $data->cOfferClosed, $data->phone);

});

new AdaptativeView('createSales', function($data, PanelTemplate $t) {
	return new \pass\DeliveryUi()->createSales($data->eStructure, $data->date, $data->cDelivery, $data->cDeliveryOther);
});

new AdaptativeView('undo', function($data, PanelTemplate $t) {
	return new \pass\DeliveryUi()->undo($data->e);
});

new AdaptativeView('cancel', function($data, PanelTemplate $t) {
	return new \pass\DeliveryUi()->cancel($data->e, $data->cDelivery, $data->planned, $data->done, $data->origin);
});

new AdaptativeView('move', function($data, PanelTemplate $t) {
	return new \pass\DeliveryUi()->move($data->e, $data->cDelivery, $data->takenDates);
});
?>
