<?php
new AdaptativeView('/ferme/{id}/outils/produits', function($data, StructureTemplate $t) {

	$t->nav = 'toolbox';
	$t->subNav = \toolbox\ToolboxSetting::TOOL_CATALOG;

	$t->title = s("Catalogue E-Phy");

	$uiCatalog = new \toolbox\CatalogUi();

	$t->mainTitle = $uiCatalog->getHeader($data->eStructure, $data->toolsFavorite);

	if($data->start) {
		echo $uiCatalog->getStart($data->eStructure);
	} else {
		echo $uiCatalog->get($data->eStructure, $data->filters, $data->products, $data->page);
	}

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$results = new \toolbox\CatalogUi()->getSuggestions($data->eStructure, $data->filters, $data->suggestions);

	$t->push('results', $results);

	if($results === []) {
		$t->push('said', s("Aucune espèce, cible, fonction ni produit ne correspond à cette recherche."));
	}

});

new AdaptativeView('product', function($data, PanelTemplate $t) {

	return new \toolbox\CatalogUi()->displayProduct($data->eStructure, $data->ePhyto, $data->filters);

});
?>
