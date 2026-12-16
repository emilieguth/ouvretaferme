<?php
namespace api;

class RefreshToken extends RefreshTokenElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>
