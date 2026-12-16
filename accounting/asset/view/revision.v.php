<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \asset\RevisionUi()->create($data->eStructure, $data->eAsset, $data->eRevision);

});
