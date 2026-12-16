<?php
namespace selling;

class MainObserverUi {

	public static function getDataLists(): array {

		return [
			'clients' => ['label' => s("Colonnes de l'import des clients"), 'list' => CsvUi::getImportCustomersDataList(...)],
			'prix' => ['label' => s("Colonnes de l'import des prix"), 'list' => CsvUi::getImportPricesDataList(...)],
		];

	}

}
?>
