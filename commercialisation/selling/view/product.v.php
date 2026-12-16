<?php
new AdaptativeView('analyze', function($data, PanelTemplate $t) {
	return new \selling\AnalyzeUi()->getProduct($data->e, $data->switchComposition, $data->year, $data->cItemYear, $data->cItemUnit, $data->eUnit, $data->ccItemCustomer, $data->cItemType, $data->cItemMonth, $data->cItemMonthBefore, $data->cItemWeek, $data->cItemWeekBefore, $data->search, $data->cItemVariant);
});
?>
