<?php
namespace learning;

/**
 * Ce que les formations écoutent du package user.
 *
 * Le nom du fichier n'est pas suffixé : le mécanisme d'observateurs déduit du basename le package
 * qui émet l'événement et le nom de la classe (`framework/dev/lib/Package.l.php`), et un
 * `UserAi.o.php` ne serait jamais appelé (`ObserverNameSentinel`).
 */
class UserObserverLib {

	/**
	 * À chaque connexion, y compris celle qui suit la création du compte (`SignUpLib` connecte par
	 * `ConnectionLib::logInUser()`, une connexion ordinaire) : les inscriptions faites sans compte à
	 * cette adresse sur la page publique d'un réseau prennent le compte (lot L10c, arbitrage 1 a ; retirer
	 * cet appel suffit à le défaire). Les fiches de formateur à son adresse prennent aussi le compte,
	 * s'il est vérifié (`SupervisorLib::attachByUser()`).
	 */
	public static function logIn(\user\User $eUser) {

		if(LearningSetting::isActiveAnywhere() === FALSE) {
			return;
		}

		DateEnrollmentLib::attachByUser($eUser);
		SupervisorLib::attachByUser($eUser);

	}

	/**
	 * À la fermeture d'un compte (`DropLib::closeNow()`), la copie personnelle de ses inscriptions
	 * se vide (`DateEnrollmentLib::dropPersonalByUser()`), et ses fiches de formateur ne le désignent
	 * plus.
	 */
	public static function dropClose(\user\User $eUser) {

		if(LearningSetting::isActiveAnywhere() === FALSE) {
			return;
		}

		DateEnrollment::model()->beginTransaction();

			DateEnrollmentLib::dropPersonalByUser($eUser);
			EnrollmentLib::dropPersonalByUser($eUser);
			SupervisorLib::detachByUser($eUser);

		DateEnrollment::model()->commit();

	}

}
?>
