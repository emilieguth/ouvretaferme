<?php
new Page()
	->cron('auto', function($data) {

		\selling\SaleLib::autoClosing();
		\external\ReadLib::rescue();
		\external\DocumentLib::clean();

	}, interval: '0 0 * * *');
?>
