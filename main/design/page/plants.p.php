<?php
new Page(function($data) {

	// Même accès que /design/ (`page/index.p.php`)
	if(\design\DesignLib::canRead(LIME_ENV, $data->eUserOnline, \user\ConnectionLib::isSuper()) === FALSE) {
		\user\ConnectionLib::checkLogged();
		throw new RedirectAction(Lime::getUrl());
	}

})
	->get('index', function($data) {

		$data->plantsFile = 'plants.svg';
		$data->plants = \design\DesignLib::getSvgSymbols('plant', $data->plantsFile);

		throw new ViewAction($data);

	});

?>
