<?php
namespace api;

class Scope extends ScopeElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>
