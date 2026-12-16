<?php
new Page()
	->cron('index', function($data) {

		\selling\CampaignLib::sendConfirmed();

	}, interval: 'permanent@2');
?>
