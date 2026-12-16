<?php
new AdaptativeView('producers', function($data, PanelTemplate $t) {

	return new \amap\WidgetUi()->getProducersPanel($data->widget);

});

new AdaptativeView('distributions', function($data, PanelTemplate $t) {

	return new \amap\WidgetUi()->getDistributionsPanel($data->widget);

});

new AdaptativeView('membership', function($data, PanelTemplate $t) {

	return new \amap\WidgetUi()->getMembershipPanel($data->e['structure'], $data->membership, $data->widget);

});
?>
