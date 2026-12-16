<?php
new AdaptativeView('harvest', function($data, PanelTemplate $t) {
	return new \series\CultivationUi()->harvest($data->e, $data->cTask);
});
?>
