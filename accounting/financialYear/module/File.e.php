<?php
namespace financialYear;

class File extends FileElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

}
?>
