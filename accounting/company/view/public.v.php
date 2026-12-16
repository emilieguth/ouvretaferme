<?php
new AdaptativeView('/comptabilite/decouvrir', function($data, StructureTemplate $t) {

	$t->title = s("Découvrir la comptabilité sur {siteName}");
	$t->nav = 'accounting';
	$t->subNav = 'start';

	$t->mainTitle = \main\DesignUi::getPageHeader(s("La gestion avec {siteName}"));

	echo new \company\OnboardingUi()->getDiscover($data->eStructure, $data->software, $data->trialEnd);

});

new AdaptativeView('/comptabilite/demarrer', function($data, StructureTemplate $t) {

	$t->title = s("Démarrer avec la gestion sur {siteName}");
	$t->nav = 'accounting';
	$t->subNav = 'start';

	$t->mainTitle = \main\DesignUi::getPageHeader(s("La gestion avec {siteName}"));

	echo new \company\OnboardingUi()->getStart($data->eStructure, $data->origin, $data->closingTrial);

});

new AdaptativeView('/comptabilite/parametrer', function($data, StructureTemplate $t) {

	$t->title = s("Démarrer la comptabilité sur {siteName}");
	$t->nav = 'accounting';
	$t->subNav = 'start';

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Démarrer la comptabilité"));

	echo new \company\OnboardingUi()->getOnboarding($data->eStructure, $data->eFinancialYear, $data->step, $data->hasVat, $data->vatNumber, $data->bankAccountClass, $data->cashAccountClass, $data->eAccountingHelp);

});

?>
