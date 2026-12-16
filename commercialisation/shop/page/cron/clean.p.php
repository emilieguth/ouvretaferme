<?php

new Page()
	->cron('expired', function($data) {

		\shop\SaleLib::cancelExpired();

	}, interval: '15 * * * *')
	->cron('customers', function($data) {

		\shop\SharedCardLib::forgetOrphans();

	}, interval: '15 4 * * *');
?>
