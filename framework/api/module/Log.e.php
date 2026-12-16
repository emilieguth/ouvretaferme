<?php
namespace api;

class Log extends LogElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>