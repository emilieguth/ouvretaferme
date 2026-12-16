<?php

new Page()
	->cron('index', function($data) {

		// La coupure d'abord : un abonnement coupé cette nuit ne reçoit pas en plus l'e-mail d'un échec
		\api\WebhookLib::disableByToken();
		\api\WebhookLib::mailFailing();
		\api\WebhookLib::mailTokenExpiring();

	}, interval: '17 6 * * *');
?>
