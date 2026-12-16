<?php
new AdaptativeView('createCollection', function($data, PanelTemplate $t) {
	return new \series\CommentUi()->createCollection($data->eStructure, $data->cTask);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \series\CommentUi()->update($data->e);
});

new AdaptativeView('doDelete', function($data, AjaxTemplate $t) {

	$t->ajaxReloadLayer();

});
?>
