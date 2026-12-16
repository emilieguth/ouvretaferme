<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \network\ProducerPersonUi()->create($data->e);
});
?>
