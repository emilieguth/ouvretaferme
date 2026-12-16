<?php
new AdaptativeView('/client/{id}', function($data, StructureTemplate $t) {

	$t->title = s("Client {value}", $data->e['name']);

	$t->nav = 'selling';
	$t->subNav = 'customer';

	$t->mainTitle = new \selling\CustomerUi()->displayTitle($data->e);

	echo new \selling\CustomerMergeUi()->getMerged($data->e);
	echo new \selling\CustomerUi()->getOne($data->e, $data->cSaleTurnover, $data->severalCategories);
	echo new \selling\CustomerUi()->getTabs($data->e, $data->cGrid, $data->cGridGroup, $data->cSale, $data->cPurchase, $data->cEmail, $data->cInvoice, $data->cWallet, $data->walletPage, $data->cPaymentMethod);

});

new JsonView(['getGroupField', 'getGroupFieldCreate'], function($data, AjaxTemplate $t) {

	$t->qs('#customer-group-field')->outerHtml(new \selling\CustomerUi()->getGroupField(
		new \util\FormUi(),
		$data->eCustomer
	));

});

new AdaptativeView('analyze', function($data, PanelTemplate $t) {
	return new \selling\AnalyzeUi()->getCustomer($data->e, $data->year, $data->cSaleTurnover, $data->cItemProduct, $data->cItemMonth, $data->cItemMonthBefore, $data->cItemWeek, $data->cItemWeekBefore);
});

new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \selling\CustomerUi()->create($data->e, $data->eDocument, $data->origin);
});

// Le client créé depuis la recherche d'un champ (`origin=field`), rendu au champ qui a ouvert le panneau
new JsonView('doCreate', function($data, AjaxTemplate $t) {

	$t->js()->success('selling', 'Customer::created');
	$t->js()->closePanel('#panel-customer-create');
	$t->js()->eval('Customer.applyToField('.json_encode(\selling\CustomerUi::getAutocomplete($data->e)).')');

});

new AdaptativeView('updateForElectronicAddress', function($data, PanelTemplate $t) {
	return new \selling\CustomerUi()->updateForElectronicAddress($data->e);
});

new AdaptativeView('createCollective', function($data, PanelTemplate $t) {
	return new \selling\CustomerUi()->createCollective($data->e);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \selling\CustomerUi()->update($data->e);
});

new AdaptativeView('merge', function($data, PanelTemplate $t) {
	return new \selling\CustomerMergeUi()->merge($data->e, $data->cCustomer, $data->chosen);
});

new AdaptativeView('mergeCompose', function($data, PanelTemplate $t) {
	return new \selling\CustomerMergeUi()->mergeCompose($data->eCustomerKept, $data->e, $data->differences, $data->checked, $data->cPaymentMethod, $data->cCustomerGroup);
});

new JsonView('doUpdateStatus', function($data, AjaxTemplate $t) {

	$t->qs('#customer-switch-'.$data->e['id'])->toggleSwitch('post-status', [\selling\Customer::ACTIVE, \selling\Customer::INACTIVE]);

	// Le rang de la liste : tout le plateau change, la vente et la modification n'y étant offertes qu'à un client actif.
	// Son contenu et non la cellule, qu'un `<td>` analysé hors de sa table perdrait.
	$row = '#customer-'.$data->e['id'];

	$t->qs($row.' > .util-list-swipe')->innerHtml(new \selling\CustomerUi()->getSwipe($data->e));
	$t->qs($row.' .customer-list-status')->remove();

	if($data->e['status'] === \selling\Customer::ACTIVE) {
		$t->qs($row)->removeClass('tr-disabled');
	} else {
		$t->qs($row)->addClass('tr-disabled');
		// Sous le filtre Désactivés, la recherche dit déjà l'état de tous les rangs (`CustomerUi::getListRow()`).
		$t->qs('.customer-list-table:not([data-status="'.\selling\Customer::INACTIVE.'"]) '.$row.' .customer-list-marks')->insertAdjacentHtml('beforeend', \selling\CustomerUi::getStatusBadge());
	}

});

new AdaptativeView('doUpdateForElectronicAddress', function($data, AjaxTemplate $t) {

	$t->js()->closePanel('#panel-customer-update-for-electronic-address');

});
new JsonView('query', function($data, AjaxTemplate $t) {

	$results = $data->cCustomer->makeArray(fn($eCustomer) => \selling\CustomerUi::getAutocomplete($eCustomer));

	if($data->hasNew) {
		$results[] = \selling\CustomerUi::getAutocompleteCreate($data->eStructure, $data->origin);
	}

	$t->push('results', $results);

});
?>
