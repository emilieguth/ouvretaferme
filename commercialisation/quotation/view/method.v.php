<?php
new AdaptativeView('/ferme/{id}/releves-de-prix/methode', function($data, StructureTemplate $t) {

	$t->nav = 'analyze-commercialisation';
	$t->subNav = 'quotation';

	$t->title = s("Méthodologie des relevés de prix");

	$t->mainTitle = \main\DesignUi::getPageHeader(
		$t->title,
		back: \quotation\ResultUi::url($data->eStructure, $data->filters)
	);

	echo new \quotation\MethodUi()->get($data->eStructure, $data->filters);

});
?>
