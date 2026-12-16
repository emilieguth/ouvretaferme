<?php
new AdaptativeView('index', function($data, PanelTemplate $t) {

	return new \financialYear\IncomeUi()->update($data->eStructure, $data->year, $data->categories, $data->cIncome, $data->isTurnover);

});
?>
