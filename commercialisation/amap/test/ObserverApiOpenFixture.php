<?php
namespace amapApiOpenFixture;

/**
 * L'observateur qui tient lieu du package des abonnements le temps d'un appel à l'API dont la structure du jeton ne
 * tient pas l'offre qui l'ouvre ce jour-là : il ouvre toutes les fonctionnalités, sans écrire de ligne d'abonnement
 * ni nommer le package des abonnements, que la copie publique n'emporte pas.
 *
 * Le package `amapApiOpenFixture` n'existe pas, et n'entre donc ni dans `\Package::getList()` ni dans la production.
 * Ce fichier est chargé par `require_once` depuis le test qui s'en sert, le lanceur ne prenant que les `.t.php`, et
 * l'observateur n'est inscrit à la place des vrais que le temps de l'appel.
 */
class StructureObserverLib {

	public static function acceptFeature(\structure\Structure $eStructure, string $feature): bool {
		return TRUE;
	}

}
?>
