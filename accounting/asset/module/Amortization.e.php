<?php
namespace asset;

class Amortization extends AmortizationElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public static function getSelection(): array {

		return parent::getSelection() + [
				'financialYear' => \financialYear\FinancialYear::getSelection(),
			];

	}
}
?>
