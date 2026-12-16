<?php
namespace product;

class MainObserverLib {

	/**
	 * Les listes de l'import des produits (`\main\CsvLib::getDataLists()`), rendues sans structure :
	 * une leçon ne connaît pas celle du lecteur, et la liste se rend alors comme pour un visiteur sans compte.
	 */
	public static function getDataLists(): array {

		return [
			'produits' => [new \structure\Structure(), CsvLib::getProductProfiles()],
			'produits-autres' => [new \structure\Structure()],
		];

	}

}
?>
