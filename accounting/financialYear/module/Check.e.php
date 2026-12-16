<?php
namespace financialYear;

class Check extends CheckElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

}
?>
