<?php
namespace journal;

class OperationCashflow extends OperationCashflowElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public static function getSelection(): array {

		return parent::getSelection() + [
				'cashflow' => [
					'id', 'amount', 'type', 'date', 'memo', 'name', 'reconciliationStatus',
					'account' => ['id', 'accountNumber'], 'import',
					'createdAt', 'createdBy' => ['id', 'firstName', 'lastName'],
					'cReconciliation' => \bank\ReconciliationLib::delegateByCashflow()
				],
				'operation' => [
					'id', 'number', 'vatDeclaration', 'isOpening', 'accountLabel', 'financialYear' => \financialYear\FinancialYearElement::getSelection(), 'description', 'type', 'amount', 'hash', 'cOperationAsset' => OperationAssetLib::delegateByOperation()
				],
			];

	}
}
?>
