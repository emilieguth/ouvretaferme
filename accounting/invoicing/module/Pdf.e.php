<?php
namespace invoicing;

class Pdf extends PdfElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

}
?>