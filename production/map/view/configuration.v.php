<?php
new AdaptativeView('updateCrop', function($data, StructureTemplate $t) {

	$t->title = s("Le paramétrage des cultures de {value}", $data->eStructure['name']);
	$t->nav = 'feature';
	$t->subNav = 'settings-production';

	$t->mainTitle = \main\DesignUi::getPageHeader(
		s("Les cultures"),
		back: \structure\StructureUi::urlSettingsProduction($data->eStructure)
	);

	echo new \map\ConfigurationUi()->updateCrop($data->e);

});

new AdaptativeView('updateNursery', function($data, PanelTemplate $t) {

	return new \map\ConfigurationUi()->updateNursery($data->e);

});

new AdaptativeView('share', function($data, AjaxTemplate $t) {

	$t->qs('#map-scene-share')->outerHtml(new \map\ScenePublicUi()->getShare($data->e, open: TRUE));

});
?>
