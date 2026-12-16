<?php
namespace preaccounting;

class MainObserverUi {

	public static function getDataLists(): array {

		return [
			'export-precomptable' => ['label' => s("Colonnes de l'export précomptable"), 'list' => CsvUi::getExportFecDataList(...)],
		];

	}

}
?>
