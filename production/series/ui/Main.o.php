<?php
namespace series;

class MainObserverUi {

	public static function getDataLists(): array {

		return [
			'series' => ['label' => s("Colonnes de l'import d'un plan de culture"), 'list' => CsvUi::getImportSeriesDataList(...)],
		];

	}

}
?>
