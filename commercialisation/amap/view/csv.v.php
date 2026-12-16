<?php
new AdaptativeView('period', function($data, PanelTemplate $t) {
	return new \amap\BalanceUi()->getPeriod($data->e, $data->startAt, $data->endAt);
});
?>
