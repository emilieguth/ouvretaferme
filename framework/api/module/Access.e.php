<?php
namespace api;

class Access extends AccessElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>