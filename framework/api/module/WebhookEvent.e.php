<?php
namespace api;

class WebhookEvent extends WebhookEventElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>
