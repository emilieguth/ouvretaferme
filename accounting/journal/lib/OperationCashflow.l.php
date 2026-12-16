<?php
namespace journal;

class OperationCashflowLib extends OperationCashflowCrud {

	public static function delegateByCashflow(): OperationCashflowModel {

		// L'élément parent est l'opération bancaire elle-même : la relire sous chacune de ses écritures,
		// avec ses rapprochements, referait toute sa lecture une seconde fois
		$properties = OperationCashflow::getSelection();
		unset($properties['cashflow']);

		return OperationCashflow::model()
			->select($properties)
			->delegateCollection('cashflow');

	}
	public static function delegateByOperation(): OperationCashflowModel {

		// L'élément parent est l'écriture elle-même, pour la même raison que delegateByCashflow()
		$properties = OperationCashflow::getSelection();
		unset($properties['operation']);

		return OperationCashflow::model()
			->select($properties)
			->delegateCollection('operation');

	}

	public static function getOperationsByCashflows(array $ids): \Collection {

		return OperationCashflow::model()
			->select(['operation' => Operation::getSelection()])
			->whereCashflow('IN', $ids)
			->getCollection()
			->getColumnCollection('operation');

	}

	/**
	 * Les rapprochements de ces écritures, quand elles partent. La table n'a pas de clé propre, donc la suppression
	 * porte sur le critère, en une requête.
	 */
	public static function deleteByOperations(\Collection $cOperation): void {

		if($cOperation->empty()) {
			return;
		}

		OperationCashflow::model()
			->whereOperation('IN', $cOperation)
			->delete();

	}
}
?>
