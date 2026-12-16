<?php
new AdaptativeView('analyze', function($data, PanelTemplate $t) {
	return new \selling\AnalyzeUi()->getPlantSales($data->eStructure, $data->e, $data->switchComposition, $data->year, $data->cItemTurnover, $data->cItemYear, $data->ccItemCustomer, $data->cItemType, $data->cItemMonth, $data->cItemMonthBefore, $data->cItemWeek, $data->cItemWeekBefore, $data->search);
});
?>
