<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \network\PersonUi()->create($data->e);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \network\PersonUi()->update($data->e);
});

// Une ancienne fiche revenue par « Ajouter une personne » : sa page, et le bandeau qui la nomme.
new JsonView('doRestore', function($data, AjaxTemplate $t) {
	$t->ajaxRedirect(\network\PersonUi::url($data->e), purgeLayers: TRUE);
	$t->js()->success('network', 'Person::restored', ['name' => \network\PersonUi::getName($data->e)]);
});
?>
