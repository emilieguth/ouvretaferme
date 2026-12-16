<?php
new AdaptativeView('/@/company/accountingHelp', function($data, StructureTemplate $t) {

	$t->title = s("Aide à l'initialisation de votre comptabilité");
	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	if($data->eAccountingHelp->notEmpty()) {
		$t->mainTitle = new \company\AccountingHelpUi()->getHeader($data->eAccountingHelp);
		echo new \company\AccountingHelpUi()->show($data->eStructure, $data->eAccountingHelp, $data->cMessage, $data->reply);
	} else {
		$t->mainTitle = \main\DesignUi::getPageHeader(s("Aide à l'initialisation de votre comptabilité"), back: NULL);
		echo new \company\AccountingHelpUi()->create($data->eStructure, $data->eYear, $data->eFinancialYear, $data->origin, $data->featureOffer, $data->tosFeature);
	}

});
new AdaptativeView('locked', function($data, StructureTemplate $t) {

	$t->title = s("Aide à l'initialisation de votre comptabilité");
	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Aide à l'initialisation de votre comptabilité"), back: NULL);

	echo new \company\AccountingHelpUi()->getLocked($data->eStructure, $data->featureOffer);

});
?>
