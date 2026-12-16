<?php
new AdaptativeView('/ferme/{structure}/3d/{token}', function($data, \map\PublicTemplate $t) {

	$t->title = $data->eStructure['name'];
	$t->og['title'] = $data->eStructure['name'];

	echo new \map\ScenePublicUi()->get($data->eStructure, $data->eConfiguration, $data->scene, $data->bake, $data->week, $data->day, $data->weeks);

});

new AdaptativeView('closed', function($data, BaseTemplate $t) {

	$t->title = s("Cette page n'est pas en ligne");
	$t->metaNoindex = TRUE;

	$t->header = '';
	$t->mainContainer = FALSE;

	echo new \map\ScenePublicUi()->getClosed();

});
?>
