<?php
new AdaptativeView('unlock', function($data, PanelTemplate $t) {

	return new \portability\CodeUi()->unlock($data->eRequest, $data->eMailCode, $data->eUserOnline);

});
?>
