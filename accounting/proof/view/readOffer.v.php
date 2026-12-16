<?php
new AdaptativeView('index', function($data, PanelTemplate $t) {
	return new \proof\ReadOfferUi()->get($data->eStructure, $data->page);
});
?>
