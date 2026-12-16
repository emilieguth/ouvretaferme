<?php
namespace asset;

class MainObserverLib {

	/**
	 * La liste de l'import des immobilisations (`\main\CsvLib::getDataLists()`), qui ne prend aucun argument.
	 */
	public static function getDataLists(): array {

		return [
			'immobilisations' => [],
		];

	}

}
?>
