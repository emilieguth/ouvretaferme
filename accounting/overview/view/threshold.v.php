<?php
new AdaptativeView('/@/etats-financiers/exercice:seuils', function($data, PanelTemplate $t) {

	return new \overview\ThresholdUi($data->eFinancialYear->isCashReceipts())->getPanel($data->eFinancialYear, $data->thresholds, $data->canWriteIncome, $data->canWriteStartedAt);

});
?>
