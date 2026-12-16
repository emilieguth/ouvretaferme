<?php
namespace dev;

class Query extends QueryElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>