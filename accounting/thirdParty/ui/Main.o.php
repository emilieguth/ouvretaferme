<?php
namespace thirdParty;

class MainObserverUi {

	public static function getDataLists(): array {

		return [
			'tiers' => ['label' => s("Colonnes de l'import des tiers"), 'list' => CsvUi::getImportThirdPartiesDataList(...)],
		];

	}

}
?>
