<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \amap\CustomerLinkUi()->create($data->eStructure, $data->eStructureProducer, $data->cStructure->count(), $data->cCustomer, $data->cCustomerGroup, $data->eConfiguration, $data->households);
});

new AdaptativeView('choose', function($data, PanelTemplate $t) {
	return new \amap\CustomerLinkUi()->choose($data->eStructure, $data->cStructure);
});

new JsonView('weigh', function($data, AjaxTemplate $t) {
	$t->qs('#amap-customer-link-weigh')->outerHtml(new \amap\CustomerLinkUi()->getWeigh($data->eStructure, $data->eStructureProducer, $data->cStructure->count(), $data->cCustomerSelected, $data->eConfiguration, $data->households));
});
?>
