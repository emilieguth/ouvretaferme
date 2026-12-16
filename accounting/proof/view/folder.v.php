<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \proof\FolderUi()->create($data->e, $data->ids);

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \proof\FolderUi()->update($data->e);

});
?>
