<?php
new AdaptativeView('show', function($data, PanelTemplate $t) {

	return new \catalog\CatalogUi()->getOne($data->e);

});
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \catalog\CatalogUi()->create($data->e);

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \catalog\CatalogUi()->update($data->e);

});

new AdaptativeView('duplicate', function($data, PanelTemplate $t) {

	return new \catalog\CatalogUi()->duplicate($data->e);

});
?>
