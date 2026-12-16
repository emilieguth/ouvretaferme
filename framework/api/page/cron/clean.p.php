<?php

new Page()
	->cron('index', function($data) {

		\api\LogLib::clean();
		\api\RateLimitLib::clean();
		\api\ClientLib::cleanDynamic();

		// Une même borne pour les deux tables, et les envois d'abord : un événement ne part jamais avant ses envois.
		$limit = date('Y-m-d H:i:s', \Clock::shift('-'.\api\ApiSetting::WEBHOOK_RETENTION_DAYS.' days'));

		\api\WebhookDeliveryLib::clean($limit);
		\api\WebhookEventLib::clean($limit);
		\api\WebhookLib::clean();

	}, interval: '29 0 * * *');
?>
