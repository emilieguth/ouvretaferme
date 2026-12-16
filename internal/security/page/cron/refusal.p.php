<?php
new Page()
	->cron('watch', function($data) {

		\security\RefusalLib::watch();
		\security\RefusalLib::clean();

	}, interval: '5 * * * *');
?>
