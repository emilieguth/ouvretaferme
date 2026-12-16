<?php
namespace financialYear;

class PdfContent extends PdfContentElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canAnalyzeAccounting();
	}

}
?>
