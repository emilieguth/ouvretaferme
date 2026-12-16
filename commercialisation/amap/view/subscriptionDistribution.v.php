<?php
new AdaptativeView('absent', function($data, PanelTemplate $t) {
	return new \amap\SubscriptionDistributionUi()->absent($data->e, $data->absencesAllowed, $data->absencesLeft, $data->amountDeducted, $data->forOther, $data->dutyMode);
});

new AdaptativeView('absentNew', function($data, PanelTemplate $t) {
	return new \amap\SubscriptionDistributionUi()->absentNew($data->eSubscriptionDistribution, $data->refusal, $data->absencesAllowed, $data->absencesLeft, $data->forOther, $data->dutyMode);
});

new AdaptativeView('keep', function($data, PanelTemplate $t) {
	return new \amap\SubscriptionDistributionUi()->keep($data->e);
});
?>
