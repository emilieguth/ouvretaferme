<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \selling\CustomerInviteUi()->create($data->e);
});
?>
