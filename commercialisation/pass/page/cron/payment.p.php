<?php
/**
 * Le débit des échéances sur la carte de l'abonnement, avant leur e-mail (`\pass\PaymentLib::debitCards()`), puis
 * l'e-mail du jour de l'échéance, le matin (`\pass\PaymentLib::emailDue()`). Chaque heure, les débits restés en cours
 * se reprennent ; chaque nuit, les cartes à retirer le sont chez le prestataire, les débits illisibles se cherchent, et
 * les clients laissés chez le prestataire se suppriment.
 */
new Page()
	->cron('card', function($data) {

		\pass\PaymentLib::debitCards();

	}, interval: '0 7 * * *')
	->cron('cardResume', function($data) {

		\pass\PaymentLib::resumeCards(\pass\Payment::PROCESSING);

	}, interval: '5 * * * *')
	->cron('cardCustomers', function($data) {

		\pass\PassLib::forgetCards();
		\pass\PaymentLib::resumeCards(\pass\Payment::UNKNOWN);
		\pass\PassCardLib::forgetOrphans();

	}, interval: '25 4 * * *')
	->cron('due', function($data) {

		\pass\PaymentLib::emailDue();

	}, interval: '0 8 * * *');
?>
