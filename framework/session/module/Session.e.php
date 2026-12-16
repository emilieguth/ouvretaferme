<?php
namespace session;

class Session extends SessionElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>