<?php
namespace network;

/**
 * Ce que les fiches des réseaux écoutent du package user.
 *
 * Le nom du fichier n'est pas suffixé : le mécanisme d'observateurs déduit du basename le package qui émet
 * l'événement et le nom de la classe (`framework/dev/lib/Package.l.php`, `ObserverNameSentinel`).
 */
class UserObserverLib {

	/**
	 * À chaque connexion, y compris celle qui suit la création du compte : les fiches sans compte à son adresse
	 * vérifiée le prennent (`PersonLib::attachByUser()`).
	 */
	public static function logIn(\user\User $eUser) {

		PersonLib::attachByUser($eUser);

	}

	/**
	 * À la fermeture d'un compte, ses fiches perdent l'adresse ou le compte (`PersonLib::detachByUser()`).
	 */
	public static function dropClose(\user\User $eUser) {

		PersonLib::detachByUser($eUser);

	}

}
?>
