<?php
/**
 * L'e-mail de cagnotte basse, le matin (`\pass\PaymentLib::emailWalletLow()`).
 */
new Page()
	->cron('low', function($data) {

		\pass\PaymentLib::emailWalletLow();

	}, interval: '0 8 * * *');
?>
