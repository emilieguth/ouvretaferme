<?php
new Page(function($data) {

	// Même accès que /design/ (`page/index.p.php`)
	if(\design\DesignLib::canRead(LIME_ENV, $data->eUserOnline, \user\ConnectionLib::isSuper()) === FALSE) {
		\user\ConnectionLib::checkLogged();
		throw new RedirectAction(Lime::getUrl());
	}

})
	->get('index', function($data) {

		$data->categoriesFile = 'categories.svg';
		$data->categoriesIcons = \product\Category::getIcons();
		$data->categoriesSymbols = \design\DesignLib::getSvgSymbols('product', $data->categoriesFile);

		throw new ViewAction($data);

	});

?>
