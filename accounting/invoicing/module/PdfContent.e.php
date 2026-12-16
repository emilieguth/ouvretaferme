<?php
namespace invoicing;

class PdfContent extends PdfContentElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

}
?>