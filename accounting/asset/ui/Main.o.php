<?php
namespace asset;

class MainObserverUi {

	public static function getDataLists(): array {

		return [
			'immobilisations' => ['label' => s("Colonnes de l'import des immobilisations"), 'list' => CsvUi::getImportAssetsDataList(...)],
		];

	}

}
?>
