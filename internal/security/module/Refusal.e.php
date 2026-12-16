<?php
namespace security;

class Refusal extends RefusalElement {

	public function canRead(): bool {
		return \user\ConnectionLib::isSuper();
	}

}
?>
