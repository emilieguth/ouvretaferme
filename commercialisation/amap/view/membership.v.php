<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \amap\MembershipUi()->create($data->e, $data->cMethod);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \amap\MembershipUi()->update($data->e, $data->properties);
});
?>
