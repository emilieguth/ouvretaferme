<?php
namespace portabilityFollowFixture;

/**
 * Un package qui déclare un suivi que l'export doit refuser (`\portability\ExportLib::getFollows()`). Le package
 * `portabilityFollowFixture` n'existe pas, et n'entre donc ni dans `\Package::getList()` ni dans la production. Ce
 * fichier est chargé par `require_once` depuis le test qui s'en sert, le lanceur ne prenant que les `.t.php`, et
 * l'observateur n'est inscrit à côté des vrais que le temps d'un cas.
 */
class PortabilityObserverLib {

	/** Le suivi que le cas déclare. */
	public static array $follows = [];

	public static function getExportModulesFollow(): array {
		return self::$follows;
	}

}
?>
