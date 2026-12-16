<?php
namespace structure;

/**
 * Le compte sous lequel agit une clé d'API pendant les tests, remis avant chaque fichier par `main/Lime.s.php`.
 *
 * Le dépôt de l'équipe le déclare dans `UserSetting::$apiUserId`, marqué `#[\ClosedSource]`, et la copie publique
 * reçoit cette déclaration vide : ses tests agissent alors sous le compte d'API du décor, retrouvé par son adresse.
 * La base n'est lue que dans ce cas, et la valeur fermée ne se reconstitue pas.
 *
 * L'affectation vit sous `test/`, comme celle d'`ApiKeyRight.t.php` : hors d'un test, une valeur marquée ne se
 * réaffecte pas (`PublicDataSentinel::testClosedSourceMarked()`), et le produit d'une installation publique garde
 * la déclaration vide. Hors d'un `.t.php`, que le lanceur instancierait, le fichier se charge par `require_once`.
 */
class ApiUserFixture {

	public static function reset(?int $declared): void {
		\user\UserSetting::$apiUserId = $declared ?? FixtureLib::getApiUserId();
	}

}
?>
