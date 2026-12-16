<?php
namespace selling;

class MainObserverLib {

	/**
	 * Les listes de l'import des clients et des prix (`\main\CsvLib::getDataLists()`), qui ne prennent
	 * aucun argument.
	 */
	public static function getDataLists(): array {

		return [
			'clients' => [],
			'prix' => [],
		];

	}

}
?>
