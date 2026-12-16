<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \asset\AncillaryUi()->create($data->eStructure, $data->eAsset, $data->e, $data->categories);

});
