<?php
new AdaptativeView('/ferme/{id}/releves-de-prix/regions', function($data, StructureTemplate $t) {

	$t->nav = 'analyze-commercialisation';
	$t->subNav = 'quotation';

	$t->title = s("Les prix par région");

	// Le même en-tête que les deux écrans voisins, qui posent tous deux getTitle() :
	// « Relevés de prix » est le titre de la page, « Les prix par région » celui de la
	// section sous les onglets. Sans cela le nouvel écran perdait l'en-tête commun, et
	// son titre de section prenait la taille d'un titre de page.
	$t->mainTitle = new \quotation\SuggestionUi()->getTitle($data->eStructure);

	echo new \quotation\SuggestionUi()->getTabs($data->eStructure, 'regions', $data->regions);

	echo new \quotation\RegionUi()->get(
		$data->eStructure,
		$data->filters,
		$data->date,
		$data->comparison,
		$data->view,
		$data->cSector
	);

});

new AdaptativeView('/ferme/{id}/releves-de-prix/regions/{area}', function($data, StructureTemplate $t) {

	$t->nav = 'analyze-commercialisation';
	$t->subNav = 'quotation';

	// Le titre de la page est celui de la région : c'est elle le sujet, et la barre
	// d'onglets commune resterait sur « Relevés de prix » sans le dire.
	$t->title = \quotation\QuotationSetting::getAreaName($data->area);

	// La bande nomme la région et porte le retour au classement, comme la fiche d'une
	// cotation porte le sien vers la liste.
	$t->mainTitle = new \quotation\RegionUi()->getAreaTitle($data->eStructure, $data->filters, $data->comparison, $data->area);

	// Les onglets de la section : c'est par eux qu'on quitte la page de région, et le
	// lien de retour ne mène qu'au classement.
	echo new \quotation\SuggestionUi()->getTabs($data->eStructure, 'regions', $data->regions);

	echo new \quotation\RegionUi()->getArea(
		$data->eStructure,
		$data->filters,
		$data->comparison,
		$data->duel,
		$data->area,
		$data->second,
		$data->cSector
	);

});
?>
