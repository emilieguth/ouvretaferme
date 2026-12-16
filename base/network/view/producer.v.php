<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \network\ProducerUi()->create($data->e);
});

// Une ferme du même nom et du même code postal : le panneau se redessine avec elle, sans rien créer.
new JsonView('doCreateDuplicate', function($data, AjaxTemplate $t) {
	$t->qs('#panel-network-producer-create')->replacePanel(new \network\ProducerUi()->create($data->e));
});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \network\ProducerUi()->update($data->e);
});

// Une ancienne ferme choisie de nouveau : la page d'où l'on vient, et le bandeau qui la nomme.
new JsonView('doRestore', function($data, AjaxTemplate $t) {
	$t->ajaxRedirect($data->url, purgeLayers: TRUE);
	$t->js()->success('network', 'Producer::restored', ['name' => $data->e['name']]);
});

// Les premières fermes actives du réseau, le nombre des autres, puis la création tant qu'aucune ne porte exactement le
// nom tapé, montrée ou non (`ProducerLib::getForAutocomplete()`).
new JsonView('query', function($data, AjaxTemplate $t) {

	$results = $data->cProducer->makeArray(fn($eProducer) => \network\ProducerUi::getAutocomplete($eProducer));

	if($data->others > 0) {
		$results[] = \work\ToolUi::getAutocompleteOthers($data->others);
	}

	if($data->exact === FALSE) {
		$results[] = \network\ProducerUi::getCreateAutocomplete($data->query);
	}

	$t->push('results', $results);

});
?>
