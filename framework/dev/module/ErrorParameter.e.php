<?php
namespace dev;

class ErrorParameter extends ErrorParameterElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>