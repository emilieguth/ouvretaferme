<?php

new AdaptativeView('/design/', function($data, BaseTemplate $t) {

	if($data->forDev) {

		$t->title = s("Travailler avec les agents");
		$t->header = \design\NavigationUi::getHeader($t->title, \design\NavigationUi::DEV);

		echo new \design\DevUi()->all();

	} else if($data->extraTab !== NULL) {

		$t->title = \design\DesignUi::getExtraTabs()[$data->extraTab];
		$t->header = \design\NavigationUi::getHeader($t->title, '/?'.$data->extraTab);

		echo \design\DesignUi::getExtraPanel($data->extraTab);

	} else if($data->forTests) {

		$t->title = s("Le décor des tests");
		$t->header = \design\NavigationUi::getHeader($t->title, \design\NavigationUi::TESTS, $data->forAgents);

		echo new \design\DecorUi()->all($data->decorStructures, $data->decorUsers, $data->forAgents);

	} else if($data->section !== '') {

		$designUi = new \design\DesignUi();

		$t->title = $designUi->getSectionTitle($data->section);
		$t->header = \design\NavigationUi::getHeader($t->title, '/', $data->forAgents, $data->section);

		echo $designUi->one($data->section, $data->forAgents);

	} else {

		$t->title = s("Design system de {siteName}");
		$t->header = \design\NavigationUi::getHeader($t->title, '/', $data->forAgents);

		echo new \design\DesignUi()->all($data->forAgents);

	}

});

new AdaptativeView('/design/abonnements', function($data, BaseTemplate $t) {

	$t->title = s("Abonnements");
	$t->header = \design\NavigationUi::getHeader($t->title, \design\NavigationUi::SUBSCRIPTIONS, $data->forAgents);

	echo new \design\DesignUi()->all($data->forAgents, \design\NavigationUi::SUBSCRIPTIONS);

});

new AdaptativeView('/design/web-mobile', function($data, BaseTemplate $t) {

	$t->title = s("Web mobile");
	$t->header = \design\NavigationUi::getHeader($t->title, \design\NavigationUi::WEB_MOBILE, $data->forAgents);

	echo new \design\DesignUi()->all($data->forAgents, \design\NavigationUi::WEB_MOBILE);

});
