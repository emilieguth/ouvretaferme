<?php
new Page()
	->cron('index', function($data) {

		\dev\ErrorPhpLib::clean();
		\dev\ErrorPhpLib::replaySpool();
		\dev\QueryLib::clean();

	}, interval: '47 5 * * *');
?>
