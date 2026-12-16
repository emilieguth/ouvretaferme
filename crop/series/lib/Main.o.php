<?php
namespace series;

class MainObserverLib {

	/**
	 * La liste de l'import d'un plan de culture (`\main\CsvLib::getDataLists()`), rendue sans structure :
	 * une leçon ne connaît pas celle du lecteur, et la liste se rend alors comme pour un visiteur sans compte.
	 */
	public static function getDataLists(): array {

		return [
			'series' => [new \structure\Structure()],
		];

	}

}
?>
