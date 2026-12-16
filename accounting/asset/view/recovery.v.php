<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \asset\RecoveryUi()->create($data->eStructure, $data->eAsset, $data->eDepreciation);

});
