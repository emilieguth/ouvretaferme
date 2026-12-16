<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \proof\OperationMissingUi()->update($data->e);

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \proof\OperationMissingUi()->update($data->e);

});
?>
