<?php
namespace api;

class RateLimitUser extends RateLimitUserElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>
