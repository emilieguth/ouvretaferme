<?php
namespace preaccounting;

class MainObserverLib {

	/**
	 * La liste de l'export précomptable (`\main\CsvLib::getDataLists()`), qui ne prend aucun argument.
	 */
	public static function getDataLists(): array {

		return [
			'export-precomptable' => [],
		];

	}

}
?>
