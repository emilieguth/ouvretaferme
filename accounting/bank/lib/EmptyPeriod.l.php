<?php
namespace bank;

class EmptyPeriodLib extends EmptyPeriodCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['account', 'startDate', 'endDate'];
	}

	public static function getByAccount(BankAccount $eBankAccount): \Collection {

		return EmptyPeriod::model()
			->select(EmptyPeriod::getSelection())
			->whereAccount($eBankAccount)
			->sort(['startDate' => SORT_ASC])
			->getCollection();

	}

	public static function deleteCovered(BankAccount $eBankAccount): void {

		if($eBankAccount->empty()) {
			return;
		}

		$cEmptyPeriod = self::getByAccount($eBankAccount);

		if($cEmptyPeriod->empty()) {
			return;
		}

		$cImport = Import::model()
			->select(['startDate', 'endDate', 'status'])
			->whereAccount($eBankAccount)
			->whereStatus('IN', [Import::PARTIAL, Import::FULL, Import::NONE])
			->whereStartDate('!=', NULL)
			->getCollection();

		foreach($cEmptyPeriod as $eEmptyPeriod) {

			$cImportOverlapping = $cImport->find(fn(Import $eImport) => (
				substr($eImport['startDate'], 0, 10) <= $eEmptyPeriod['endDate'] and
				substr($eImport['endDate'], 0, 10) >= $eEmptyPeriod['startDate']
			));

			if(
				$cImportOverlapping->empty() or
				substr(max($cImportOverlapping->getColumn('endDate')), 0, 10) < $eEmptyPeriod['endDate'] or
				array_any(ImportLib::getGaps($cImportOverlapping, $eEmptyPeriod['startDate']), fn(array $gap) => $gap['from'] <= $eEmptyPeriod['endDate'])
			) {
				continue;
			}

			self::delete($eEmptyPeriod);

		}

	}

	public static function deleteByAccount(BankAccount $eBankAccount): void {

		foreach(self::getByAccount($eBankAccount) as $eEmptyPeriod) {
			self::delete($eEmptyPeriod);
		}

	}

}
?>
