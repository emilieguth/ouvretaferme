<?php
namespace work;

class WorkSetting extends \Settings {

	const SEASON_BEGIN = '01-01';

	const CATEGORIES_LIMIT = 5;

	const CATEGORIES_STRUCTURELLES = [CATEGORIE_CULTURE, CATEGORIE_PRODUCTION];

	/**
	 * Les actions principales de chaque structure lue dans le processus, rangées par id de structure : une
	 * requête ou une boucle qui lit plusieurs structures ne rend jamais à l'une les couleurs de l'autre. Elles
	 * vivent ici et non dans `ActionLib` parce que les écrans les lisent, et qu'une UI n'appelle aucun Lib.
	 */
	private static array $cActionMainByStructure = [];

	/**
	 * `NULL` tant que `ActionLib::getMainByStructure()` ou `saveMain()` ne les a pas lues pour cette structure.
	 */
	public static function getMainActions(\structure\Structure $eStructure): ?\Collection {
		return self::$cActionMainByStructure[$eStructure['id']] ?? NULL;
	}

	public static function setMainActions(\structure\Structure $eStructure, \Collection $cAction): \Collection {
		return self::$cActionMainByStructure[$eStructure['id']] = $cAction;
	}

	/**
	 * Oublie les actions principales lues, comme le fait une requête neuve : les tests qui jouent plusieurs
	 * routes dans le même processus s'en servent entre deux appels.
	 */
	public static function forgetMainActions(): void {
		self::$cActionMainByStructure = [];
	}

}

?>
