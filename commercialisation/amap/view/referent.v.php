<?php
new AdaptativeView('/ferme/{id}/referents', function($data, AmapTemplate $t) {

	$t->title = s("Les référents de {value}", $data->eStructure['name']);

	$t->nav = 'amap-producer';
	$t->subNav = 'referent';

	$uiReferent = new \amap\ReferentUi();

	$t->mainTitle = $uiReferent->getPageTitle($data->eStructure, $data->cProducer->notEmpty(), level: $t->getTitleLevel(), help: $data->help);

	echo $uiReferent->getPage($data->eStructure, $data->cProducer, $data->cUserReferent, $data->cProducerOrphan, $data->eRoleProducer);

});

new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \amap\ReferentUi()->create($data->e);
});

new AdaptativeView('createCollection', function($data, PanelTemplate $t) {
	return new \amap\ReferentUi()->createCollection($data->eStructure, $data->cProducer);
});

new JsonView('query', function($data, AjaxTemplate $t) {
	$t->push('results', \amap\ReferentUi::getAutocompleteResults($data->cCustomer));
});

new JsonView('queryCollection', function($data, AjaxTemplate $t) {
	$t->push('results', \amap\ReferentUi::getAutocompleteResults($data->cCustomer));
});
?>
