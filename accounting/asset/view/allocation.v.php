<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \asset\AllocationUi()->create($data->eStructure, $data->eGrant, $data->e);

});
