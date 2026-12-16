<?php
namespace quotation;

/**
 * Ce que les relevés de prix écoutent du package user.
 *
 * ⚠️ Le nom du fichier n'est pas suffixé `Ai` contrairement à l'usage : le
 * mécanisme d'observateurs déduit du basename à la fois le package qui émet
 * l'événement et le nom de la classe (`framework/dev/lib/Package.l.php`,
 * `getObservers()`). `UserAi.o.php` chercherait donc les événements d'un package
 * `userAi` qui n'existe pas, et ne serait jamais appelé.
 *
 * Deux événements pour une seule chose — créer la ferme décrite au tunnel — parce
 * que le moment compte : `signUpCreate` dit que c'est une inscription et non une
 * connexion, `logIn` est le premier instant où l'on peut écrire sans risque.
 */
class UserObserverLib {

	/**
	 * Un compte vient d'être créé, dans la transaction qui l'insère.
	 *
	 * Rien de plus qu'un marqueur en session ici : un `Fail` levé pendant cet
	 * événement annule l'inscription entière (`SignUpLib::create()`), et l'écriture
	 * d'une ferme n'a pas à décider du sort d'un compte.
	 */
	public static function signUpCreate(\user\User $eUser) {

		ContributeLib::markSignUp();

	}

	/**
	 * La connexion qui suit immédiatement l'inscription, hors transaction.
	 *
	 * C'est là que la ferme décrite au tunnel est créée pour de bon, avec ses prix.
	 * Une connexion ordinaire ne porte pas le marqueur et ne fait donc rien suivre.
	 */
	public static function logIn(\user\User $eUser) {

		if(ContributeLib::isSignUp() === FALSE) {
			return;
		}

		ContributeLib::createForSignUp($eUser);

	}

}
?>
