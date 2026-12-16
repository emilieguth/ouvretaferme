<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return match($data->e['type']) {
		\amap\SubscriptionRequest::CHANGE => new \amap\SubscriptionRequestUi()->create($data->e),
		\amap\SubscriptionRequest::STOP => new \amap\SubscriptionRequestUi()->stop($data->e)
	};
});

new AdaptativeView('refuse', function($data, PanelTemplate $t) {
	return new \amap\SubscriptionRequestUi()->refuse($data->e);
});
?>
