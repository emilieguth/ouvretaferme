<?php
namespace api;

class AuthCode extends AuthCodeElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>
