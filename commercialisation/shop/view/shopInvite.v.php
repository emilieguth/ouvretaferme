<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \shop\ShopInviteUi()->create($data->e);
});
?>
