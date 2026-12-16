<?php
new Page(function($data) {

	// Réservée à l'équipe ; la communauté en lit les composants dans Construire (`/communaute/construire/design`).
	if(\design\DesignLib::canRead(LIME_ENV, $data->eUserOnline, \user\ConnectionLib::isSuper()) === FALSE) {
		\user\ConnectionLib::checkLogged();
		throw new RedirectAction(Lime::getUrl());
	}

	// La base des liens est un état de la classe, que Construire pose pour ses propres pages.
	\design\NavigationUi::setBase('');

})
	->get('/design/', function($data) {

		$data->forDev = get_exists('dev');
		$data->forTests = get_exists('tests');
		// L'onglet d'un package fermé dont la clé est dans l'adresse, sous la garde de la page entière
		$data->extraTab = array_find(array_keys(\design\DesignUi::getExtraTabs()), fn(string $key) => get_exists($key));

		$data->forAgents = ($data->forDev or $data->extraTab !== NULL) ? NULL : get_exists('agents');
		$data->section = GET('section');

		if($data->section !== '') {

			$redirect = new \design\DesignUi()->getSectionRedirect($data->section, $data->forAgents === TRUE, TRUE);

			if($redirect !== NULL) {
				throw new RedirectAction($redirect);
			}

		}

		if($data->forTests) {
			$data->decorStructures = \design\DecorLib::getStructures();
			$data->decorUsers = \design\DecorLib::getUsers();
		}

		throw new ViewAction($data);

	})
	->get('/design/abonnements', function($data) {

		$data->forAgents = get_exists('agents');

		throw new ViewAction($data);

	})
	->get('/design/web-mobile', function($data) {

		$data->forAgents = get_exists('agents');

		throw new ViewAction($data);

	});

?>
