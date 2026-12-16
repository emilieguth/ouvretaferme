<?php
new AdaptativeView('updateCommercialisation', function($data, StructureTemplate $t) {

	$t->title = s("L'export des commandes en PDF de {value}", $data->eStructure['name']);
	$t->nav = 'feature';
	$t->subNav = 'settings-commercialisation';

	$t->mainTitle = \main\DesignUi::getPageHeader(
		s("L'export des commandes en PDF"),
		back: \structure\StructureUi::urlSettingsCommercialisation($data->eStructure)
	);

	if($data->eStructure->isVerifiedCountry()) {

		echo new \selling\ConfigurationUi()->updateCommercialisation($data->eConfiguration);

	} else {

		echo new \structure\StructureUi()->getLegalForm($data->eStructure, onlyCountry: TRUE);

	}

});

new AdaptativeView('updateDocuments', function($data, StructureTemplate $t) {

	$t->title = s("Les devis, bons de livraison et factures de {value}", $data->eStructure['name']);
	$t->nav = 'feature';
	$t->subNav = 'settings-commercialisation';

	$t->mainTitle = \main\DesignUi::getPageHeader(
		s("Devis, bons de livraison et factures"),
		back: \structure\StructureUi::urlSettingsCommercialisation($data->eStructure)
	);

	if($data->eStructure->isVerifiedCountry() and $data->eStructure->isLegalInfo()) {

		echo new \selling\ConfigurationUi()->updateDocuments($data->eConfiguration, $data->eSaleExample, $data->cCustomize, $data->tab);

	} else {

		echo new \structure\StructureUi()->getLegalForm($data->eStructure);

	}

});

new AdaptativeView('updateWallet', function($data, StructureTemplate $t) {

	$t->title = s("Les cagnottes de {value}", $data->eStructure['name']);
	$t->nav = 'feature';
	$t->subNav = 'settings-commercialisation';

	$t->mainTitle = \main\DesignUi::getPageHeader(
		s("Cagnottes"),
		back: \structure\StructureUi::urlSettingsCommercialisation($data->eStructure)
	);

	if($data->eStructure->isVerifiedCountry()) {

		echo new \selling\ConfigurationUi()->updateWallet($data->eConfiguration);

	} else {

		echo new \structure\StructureUi()->getLegalForm($data->eStructure, onlyCountry: TRUE);

	}

});
?>
