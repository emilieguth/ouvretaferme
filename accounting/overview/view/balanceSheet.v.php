<?php
new AdaptativeView('/@/etats-financiers/bilan:poste', function($data, PanelTemplate $t) {

	return new \overview\BalanceSheetModelUi()->getPost(
		$data->eStructure,
		$data->eStructure['eFinancialYear'],
		$data->eFinancialYearComparison,
		$data->model,
		$data->side,
		$data->post,
		$data->cAccount
	);

});
?>
