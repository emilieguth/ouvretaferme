<?php
/**
 * Le rappel d'une date, chaque matin, aux personnes confirmées dont la date commence dans un ou deux
 * jours (`DateEnrollmentLib::remind()`). Deux matins pour une date : le second rattrape un passage
 * manqué, et la ligne déjà rappelée n'en reçoit pas un second. Une personne qui n'a pas
 * encore reçu le lien, qu'il reste à poser ou qu'il soit posé sans lui être parti
 * (`DateEnrollment::isLinkAwaited()`), est rappelée quand même : l'e-mail dit que le lien suit sans le
 * montrer.
 *
 * L'invitation à donner son avis, chaque matin, aux personnes confirmées d'une date terminée la
 * veille ou l'avant-veille (`DateEnrollmentLib::invite()`, lot L15c), sur le même principe. Jamais
 * lancée à la main en dev : elle balaie toute la base.
 *
 * La nuit, les inscriptions parties payer sans paiement depuis deux jours s'effacent avec leur vente
 * (`DateEnrollmentLib::purgePaying()`).
 */
new Page()
	->cron('remind', function($data) {

		if(\learning\LearningSetting::isActiveAnywhere() === FALSE) {
			return;
		}

		\learning\DateEnrollmentLib::remind();

	}, interval: '30 7 * * *')
	->cron('invite', function($data) {

		if(\learning\LearningSetting::isActiveAnywhere() === FALSE) {
			return;
		}

		\learning\DateEnrollmentLib::invite(\learning\DateEnrollmentLib::getReviewable());

	}, interval: '0 9 * * *')
	->cron('purgePaying', function($data) {

		if(\learning\LearningSetting::isActiveAnywhere() === FALSE) {
			return;
		}

		\learning\DateEnrollmentLib::purgePaying();

	}, interval: '15 4 * * *');
?>
