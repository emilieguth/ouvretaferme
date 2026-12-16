<?php
new AdaptativeView('/@/configuration/accounting', function($data, StructureTemplate $t) {

	$t->nav = 'feature';
	$t->subNav = 'settings-accounting';

	$t->title = s("Paramétrer la comptabilité pour {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlSettingsAccounting($data->eStructure);

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Comptabilité"));

	echo new \company\CompanyUi()->getSettings($data->eStructure, $data->eConfiguration);

});

new AdaptativeView('updatePreaccounting', function($data, StructureTemplate $t) {

	$t->title = s("La précomptabilité de {value}", $data->e['name']);
	$t->nav = 'feature';
	$t->subNav = 'settings-commercialisation';

	$t->mainTitle = \main\DesignUi::getPageHeader(
		s("Précomptabilité"),
		back: \structure\StructureUi::urlSettingsCommercialisation($data->e)
	);

	if($data->eStructure->isVerifiedCountry() and $data->eStructure->isVatAccountingConfigured()) {

		echo new \account\ConfigurationUi()->updatePreaccounting($data->e, $data->eConfiguration, $data->cAccount, $data->eFinancialYearCurrent);

	} else if($data->eStructure->isVerifiedCountry() === FALSE) {

		echo new \structure\StructureUi()->getLegalForm($data->eStructure, onlyCountry: TRUE);

	} else if($data->eStructure->isVatAccountingConfigured() === FALSE) {

		echo '<h3>'.s("Informations requises par rapport à la TVA pour votre structure").'</h3>';
		echo new \structure\ConfigurationUi()->updateVat($data->eStructure, new Collection());
	}

});

new AdaptativeView('updateAncillaryActivity', function($data, StructureTemplate $t) {

	$t->title = s("L'activité annexe de {value}", $data->e['name']);
	$t->nav = 'feature';
	$t->subNav = 'settings-accounting';

	$t->mainTitle = \main\DesignUi::getPageHeader(
		s("Activité annexe").\account\AncillaryUi::getBetaStamp(),
		back: \structure\StructureUi::urlSettingsAccounting($data->e)
	);

	echo new \account\ConfigurationUi()->updateAncillaryActivity($data->eStructure, $data->eConfiguration, $data->cAccountAncillary);

});

new AdaptativeView('reset', function($data, StructureTemplate $t) {

	$t->title = s("Réinitialiser la comptabilité de {value}", $data->eStructure['name']);
	$t->nav = 'feature';
	$t->subNav = 'settings-accounting';

	$t->mainTitle = \main\DesignUi::getPageHeader(
		s("Réinitialiser la comptabilité"),
		back: \structure\StructureUi::urlSettingsAccounting($data->eStructure)
	);

	echo new \company\ResetUi()->get($data->eStructure, $data->summary);

});

new AdaptativeView('updateProofThresholds', function($data, PanelTemplate $t) {

	return new \account\ConfigurationUi()->updateProofThresholds($data->eStructure, $data->eConfiguration);

});

new AdaptativeView('updateVatRof', function($data, PanelTemplate $t) {

	return new \account\ConfigurationUi()->updateVatRof($data->eStructure, $data->eConfiguration);

});

new AdaptativeView('updateTaxReturnRof', function($data, PanelTemplate $t) {

	return new \account\ConfigurationUi()->updateTaxReturnRof($data->eStructure, $data->eFinancialYear, $data->e);

});
?>
