<?php
new AdaptativeView('manage', function($data, StructureTemplate $t) {

	$t->title = s("Les modes de règlement de {value}", $data->eStructure['name']);
	$t->nav = 'feature';
	$t->subNav = 'settings-commercialisation';

	$t->mainTitle = new \payment\MethodUi()->getManageTitle($data->eStructure);
	echo new \payment\MethodUi()->getManage($data->eStructure, $data->terminalOffer, $data->cMethod, $data->cCustomer, $data->cCustomerGroup);

});

new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \payment\MethodUi()->create($data->e);
});

new AdaptativeView('createProvider', function($data, PanelTemplate $t) {
	return new \payment\MethodUi()->createProvider($data->e);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \payment\MethodUi()->update($data->e);
});

new JsonView('doUpdateStatus', function($data, AjaxTemplate $t) {
	$t->js()->success('payment', 'Method::updated'.ucfirst($data->e['status']));
	$t->qs('#method-switch-'.$data->e['id'])->toggleSwitch('post-status', [\payment\Method::ACTIVE, \payment\Method::INACTIVE]);
});
?>
