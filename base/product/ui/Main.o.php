<?php
namespace product;

class MainObserverUi {

	public static function getDataLists(): array {

		return [
			'produits' => ['label' => s("Colonnes de l'import des produits"), 'list' => CsvUi::getImportProductsDataList(...)],
			'produits-autres' => ['label' => s("Colonnes facultatives de l'import des produits"), 'list' => CsvUi::getImportProductsOtherDataList(...)],
		];

	}

}
?>
