<?php
new AdaptativeView('panel', function($data, PanelTemplate $t) {

	return new \bank\StatementUi()->getPanel($data->eStructure, $data->e, $data->periodStart, $data->periodEnd, $data->shortcuts);

});
?>
