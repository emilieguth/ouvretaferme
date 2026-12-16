<?php
new AdaptativeView('/@/etats-financiers/exercice:creances', function($data, PanelTemplate $t) {

	return new \taxReturn\TaxSystemChangeUi()->getFirstMicroDetail($data->eStructure, $data->eFinancialYear, $data->receivables, $data->descriptions);

});
?>
