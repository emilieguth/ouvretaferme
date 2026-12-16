<?php
new JsonView('index', function($data, AjaxTemplate $t) {

	$t->qs('[data-dropdown-id="structure-selector-list"]')->innerHtml(
		new \structure\SelectorUi()->get($data->eStructure, $data->cStructureOwn, $data->cStructureCommunity, $data->cStructureFavorite, $data->cStructureRecent, $data->home, $data->search, $data->community, $data->fromCommunity)
	);

});
?>
