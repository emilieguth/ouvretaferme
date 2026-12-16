<?php
new AdaptativeView('/ferme/{id}/distributions', function($data, AmapTemplate $t) {

	$t->title = s("Les distributions de {value}", $data->eStructure['name']);

	$t->nav = 'amap-distribution';
	$t->subNav = 'distribution';

	$uiDistribution = new \amap\DistributionUi();

	$t->mainTitle = $uiDistribution->getTitle($data->eStructure, $data->summary, $data->seasonMissing, $data->hasDistribution, $data->hasUpcoming, $data->seasonCreate, $data->select, $data->months, level: $t->getTitleLevel(), help: $data->help);

	echo $uiDistribution->getCollectionUpdated($data->added, $data->restored, $data->notified, $data->unchanged);
	echo $uiDistribution->getPointDefault($data->eStructure, $data->ePointDefault);
	echo $uiDistribution->getScreen($data->eStructure, $data->cDistributionShown, $data->cDistributionFollowing, $data->cDistributionComing, $data->calendar, $data->pointLegend, $data->cDistributionCanceled, $data->upcoming, $data->eDistributionUnfolded, $data->duties, $data->summary, $data->seasonMissing, $data->hasDistribution, $data->seasonCreate, $data->select, $data->past, $data->hasPast);

});

new AdaptativeView('createCollection', function($data, PanelTemplate $t) {
	return new \amap\DistributionUi()->createCollection($data->eStructure, $data->calendar, $data->weekday, $data->ePointDefault, $data->eConfiguration, $data->producers);
});

new AdaptativeView('updateDates', function($data, PanelTemplate $t) {
	return new \amap\DistributionUi()->updateDates($data->eStructure, $data->calendar, $data->weekday, $data->ePointDefault, $data->eConfiguration);
});

/** Des dates décochées : l'écran se recharge sur ce qui a changé, puis le panneau d'annulation s'ouvre sur elles. */
new JsonView('doUpdateDates', function($data, AjaxTemplate $t) {

	$t->ajaxRedirect($data->url, purgeLayers: TRUE);
	$t->js()->ajax('GET', '/amap/distribution:cancelCollection?'.http_build_query(['ids' => $data->cDistributionCancel->getIds()]));

});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \amap\DistributionUi()->update($data->e);
});

new AdaptativeView('updateHolders', function($data, PanelTemplate $t) {
	return new \amap\DistributionUi()->updateHolders($data->e, $data->cProducer);
});

new AdaptativeView('cancel', function($data, PanelTemplate $t) {
	return new \amap\DistributionUi()->cancel($data->e, $data->cSubscriptionDistributionDeducted, $data->amountDeducted, $data->cSubscriptionDistributionFollowing, $data->help);
});

new AdaptativeView('postpone', function($data, PanelTemplate $t) {
	return new \amap\DistributionUi()->postpone($data->e, $data->cProducer, $data->eDistributionHolder, $data->help);
});

new AdaptativeView('cancelCollection', function($data, PanelTemplate $t) {
	return new \amap\DistributionUi()->cancelCollection($data->c, $data->cSubscriptionDistributionDeducted, $data->amountDeducted, $data->cSubscriptionDistributionFollowing, $data->cCustomerNotified, $data->cProducerNotified, $data->cCustomerUnreachable, $data->origin, $data->help);
});

new AdaptativeView('updateSlotCollection', function($data, PanelTemplate $t) {
	return new \amap\DistributionUi()->updateSlotCollection($data->c, $data->pointsSeveral);
});

new JsonView('getCollectionCalendar', function($data, AjaxTemplate $t) {

	$t->push('calendar', new \shop\DateUi()->getCollectionCalendar($data->calendar, checkAll: TRUE, amap: TRUE));

});

new JsonView('getUpdateCalendar', function($data, AjaxTemplate $t) {

	$t->push('calendar', new \shop\DateUi()->getCollectionCalendar($data->calendar, amap: TRUE));

});
?>
