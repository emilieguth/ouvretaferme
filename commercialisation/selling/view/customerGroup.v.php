<?php
new JsonView('query', function($data, AjaxTemplate $t) {

	$results = $data->cCustomerGroup->makeArray(fn($eCustomerGroup) => \selling\CustomerGroupUi::getAutocomplete($eCustomerGroup));

	if(new \selling\CustomerGroup(['structure' => $data->eStructure])->assertCreate()) {
		$results[] = \selling\CustomerGroupUi::getAutocompleteCreate($data->eStructure);
	}

	$t->push('results', $results);

});

new AdaptativeView('get', function($data, StructureTemplate $t) {

	$t->nav = 'selling';
	$t->subNav = 'customer';

	$t->title = $data->e['name'];

	$t->mainTitle = \main\DesignUi::getPageHeader(
		encode($t->title),
		back: \selling\CustomerGroupUi::url($data->e['structure']),
		settings: new \selling\CustomerGroupUi()->getMenu($data->e)
	);

	echo new \selling\CustomerGroupUi()->getOne($data->e, $data->cCustomer, $data->cGrid, $data->cCustomerGroup);
});

new AdaptativeView('manage', function($data, StructureTemplate $t) {

	$t->title = s("Les groupes de clients de {value}", $data->eStructure['name']);
	$t->canonical = \selling\CustomerGroupUi::url($data->eStructure);

	$t->nav = 'selling';
	$t->subNav = 'customer';
	// L'entrée Clients du menu ramène des groupes à la liste des clients, quelle que soit la page d'où l'on vient.
	$t->subNavTarget = \structure\StructureUi::urlSellingCustomersAll($data->eStructure);

	$t->mainTitle = \selling\HeaderUi::getCustomers($data->eStructure, \structure\Member::GROUP);

	echo new \selling\CustomerGroupUi()->getManage($data->eStructure, $data->cCustomerGroup);

});

new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \selling\CustomerGroupUi()->create($data->eStructure);

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \selling\CustomerGroupUi()->update($data->e);

});

new JsonView('doDelete', function($data, AjaxTemplate $t) {

	$t->js()->success('selling', 'CustomerGroup::deleted');
	$t->ajaxReloadLayer();

});
?>
