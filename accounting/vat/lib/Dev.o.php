<?php
namespace vat;

class DevObserverLib {

	public static function integrity(): \Generator {

		$cStructure = \structure\Feature::model()
			->select(['structure' => ['id', 'version']])
			->whereHasAccounting(TRUE)
			->getCollection()
			->getColumnCollection('structure');

		foreach($cStructure as $eStructure) {

			yield self::checkVatRules($eStructure);

		}

	}

	/**
	 * Vérifie que toutes les opérations HT / TVA ont la même règle de TVA
	 */
	public static function checkVatRules(\structure\Structure $eStructure): ?array {

		\structure\StructureLib::connectDatabase($eStructure);

		$cOperation = \journal\Operation::model()
			->select([
				'id', 'hash', 'accountNumber', 'vatRule',
				'operation' => ['id', 'accountNumber', 'vatRule']
			])
			->whereOperation('!=', NULL)
			->getCollection();

		$errors = [];

		foreach($cOperation as $eOperation) {

			if($eOperation['vatRule'] !== $eOperation['operation']['vatRule']) {
				$errors[] = $eOperation['hash'];
			}

		}

		if(empty($errors) === FALSE) {
			return [
				'Structure #'.$eStructure['id'].' : VAT rule integrity issue for hashes "'.implode('", "', $errors).'"',
				[]
			];
		} else {
			return NULL;
		}

	}
}
?>
