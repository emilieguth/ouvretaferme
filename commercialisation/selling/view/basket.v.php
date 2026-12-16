<?php
new AdaptativeView('/ferme/{id}/paniers', function($data, StructureTemplate $t) {

	$t->title = s("Paniers de {value}", $data->eStructure['name']);
	$t->canonical = \selling\BasketUi::url($data->eStructure);

	$t->nav = 'selling';
	$t->subNav = 'basket';
	$t->subNavTarget = $t->canonical;

	$t->mainTitle = new \selling\BasketUi()->getHeader();

	echo new \selling\BasketUi()->getTiles($data->eStructure, $data->cProduct, $data->eProduct, 'compositions');
	echo new \selling\BasketUi()->getCompositions($data->eProduct, $data->acceptCreate);

});
?>
