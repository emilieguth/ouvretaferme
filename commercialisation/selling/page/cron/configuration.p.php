<?php
new Page()
	->cron('newYear', function($data) {

		\selling\ConfigurationLib::newYear();

	}, interval: '0 0 1 1 *');
?>
