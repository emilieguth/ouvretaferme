<?php
new Page()
	->get('/robots.txt', function($data) {

		$data = 'User-agent: *'."\n";

		if(\main\MainSetting::$indexed === FALSE) {
			$data .= 'Disallow: /'."\n";
		} else {
			$data .= 'Disallow: '."\n";
		}

		throw new DataAction($data, 'text/plain');

	});
?>
