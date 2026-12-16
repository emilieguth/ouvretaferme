<?php
new JsonView('doCreate', function($data, AjaxTemplate $t) {

	$t->js()->success('gallery', 'Photo.created');

	if($data->e['task']->notEmpty()) {
		$t->ajaxReloadLayer();
	} else {
		$t->ajaxReload();
	}

});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new gallery\PhotoUi()->update($data->e);
});

new JsonView('doDelete', function($data, AjaxTemplate $t) {

	// Une photo d'intervention est aussi celle de sa série, et peut se montrer deux fois, sur la page et dans un panneau
	$t->qsa('.gallery-photo[data-id="'.$data->e['id'].'"]')->remove(vanish: TRUE);

	$t->js()->success('gallery', 'Photo.deleted');

});
?>
