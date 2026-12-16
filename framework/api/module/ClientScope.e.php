<?php
namespace api;

class ClientScope extends ClientScopeElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>
