<?php
namespace dev;

class ErrorTrace extends ErrorTraceElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>