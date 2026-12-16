<?php
namespace account;

class DevObserverLib {

	public static function integrity(): \Generator {

		$cStructure = \structure\Feature::model()
			->select(['structure' => ['id', 'version']])
			->whereHasAccounting(TRUE)
			->getCollection()
			->getColumnCollection('structure');

		foreach($cStructure as $eStructure) {

			yield self::getMissingAccounts($eStructure);

		}

	}

	/**
	 * On doit avoir autant de account groupés par FY que de FY
	 */
	public static function getMissingAccounts(\structure\Structure $eStructure): ?array {

		\structure\StructureLib::connectDatabase($eStructure);

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();

		$cAccount = \account\Account::model()
			->select(['financialYear', 'n' => new \Sql('COUNT(*)', 'int')])
			->group(['financialYear'])
			->getCollection();

		if($cAccount->count() !== $cFinancialYear->count()) {
			return [
				'Structure #'.$eStructure['id'].' avec '.$cFinancialYear->count().' financialYear et '.$cAccount->count().' groupes d\'account.',
				[]
			];
		} else {
			return NULL;
		}

	}

}
?>
