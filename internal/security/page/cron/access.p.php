<?php
new Page()
	->cron('events', function($data) {

		\security\AccessEventLib::collect();
		\security\AccessEventLib::clean();

	}, interval: '*/10 * * * *')
	->cron('summary', function($data) {

		\security\AccessEventLib::summarize();

	}, interval: '0 8 * * *')
	->cron('review', function($data) {

		\security\ScanReviewLib::notify();

	}, interval: '0 8 1 * *');
?>
