<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \asset\DepreciationUi()->create($data->eStructure, $data->eAsset, $data->eDepreciation);

});
