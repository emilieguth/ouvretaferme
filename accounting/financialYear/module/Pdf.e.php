<?php
namespace financialYear;

class Pdf extends PdfElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canAnalyzeAccounting();
	}

}
?>
