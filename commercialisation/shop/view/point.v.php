<?php
new AdaptativeView('manage', function($data, DynamicTemplate $t) {

	if($t instanceof AmapTemplate) {
		$t->nav = 'settings';
	}

	if($t instanceof StructureTemplate) {
		$t->nav = 'feature';
		$t->subNav = 'settings-commercialisation';
	}

	if($data->eStructure->isAmap()) {
		$t->title = s("Points de retrait de {value}", $data->eStructure['name']);
	} else {
		$t->title = s("Modes de livraison de {value}", $data->eStructure['name']);
	}

	$t->mainTitle = \main\DesignUi::getPageHeader(
		$data->eStructure->isAmap() ? s("Les points de retrait") : s("Les modes de livraison"),
		back: \structure\StructureUi::urlSettingsCommercialisation($data->eStructure),
		backLabel: $data->eStructure->isAmap() ? s("Paramètres") : '',
		level: $t->getTitleLevel()
	);

	echo new \shop\PointUi()->getList($data->eStructure, $data->ccPoint, $data->pointsUsed);

});

new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \shop\PointUi()->create($data->e);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \shop\PointUi()->update($data->e);
});
?>
