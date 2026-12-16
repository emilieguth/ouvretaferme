<?php
namespace dev;

class QueryStatement extends QueryStatementElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>