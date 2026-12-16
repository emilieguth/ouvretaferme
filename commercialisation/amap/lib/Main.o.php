<?php
namespace amap;

class MainObserverLib {

	/**
	 * Les listes de l'import et de l'export des adhérents (`\main\CsvLib::getDataLists()`), chacune avec
	 * ses colonnes, celles que la documentation présente.
	 */
	public static function getDataLists(): array {

		$parts = CsvLib::getExportCustomersParts();

		return [
			'amap-adherents' => [\selling\CsvLib::IMPORT_CUSTOMER_COLUMNS_AMAP],
			'amap-export-adherents' => [$parts['customers']],
			'amap-export-adhesions' => [$parts['membership']],
			'amap-export-formulaire' => [$parts['form']],
		];

	}

}
?>
