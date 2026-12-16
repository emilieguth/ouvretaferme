<?php
// La ligne naît au premier geste, sur cette route POST : l'écran et la boutique la lisent sans jamais l'écrire
new \payment\ConfigurationPage(function($data) {

	if(OTF_DEMO) {
		throw new \FailAction('payment\Configuration::demo.write');
	}

	if(\payment\PaymentSetting::$providerOpen === FALSE) {
		throw new \FailAction('payment\Configuration::yesterday.write');
	}

})
	->getElement(function($data) {

		$eStructure = \structure\StructureLib::getById(POST('structure'))->validate('canManage', 'acceptPaymentSettings');

		return \payment\ConfigurationLib::getOrCreateByStructure($eStructure);

	})
	->doUpdateProperties('doUpdateCardPartner', ['cardPartner'], fn($data) => throw new ReloadAction());
?>
