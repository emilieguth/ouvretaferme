<?php
namespace api;

class RateLimit extends RateLimitElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>