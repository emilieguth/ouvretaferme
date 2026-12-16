<?php
new Page(function($data) {

	// Même accès que /design/ (`page/index.p.php`)
	if(\design\DesignLib::canRead(LIME_ENV, $data->eUserOnline, \user\ConnectionLib::isSuper()) === FALSE) {
		\user\ConnectionLib::checkLogged();
		throw new RedirectAction(Lime::getUrl());
	}

})
	->get('index', function($data) {

		$data->friendsFolder = 'friends';
		$data->friends = \design\DesignLib::getSvgFiles('main', $data->friendsFolder);

		throw new ViewAction($data);

	});

?>
