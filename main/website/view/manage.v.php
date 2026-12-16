<?php
new AdaptativeView('index', function($data, DynamicTemplate $t) {

	$t->title = s("Le site internet de {value}", $data->eStructure['name']);
	// Le site est une page de Communication pour une ferme, une rubrique à lui pour une AMAP.
	if($t instanceof StructureTemplate) {
		$t->nav = 'communications';
		$t->subNav = 'website';
	} else if($t instanceof AmapTemplate) {
		$t->nav = 'amap-website';
		$t->subNav = 'website';
	}

	if($data->eWebsite->empty()) {

		// Une page de rubrique d'une AMAP prend le nom de la rubrique, ce qui reste à créer se lit dans l'écran.
		$t->mainTitle = \main\DesignUi::getPageHeader(($t instanceof AmapTemplate) ? s("Site internet") : s("Créer votre site internet"), level: $t->getTitleLevel());

		echo new \website\ManageUi()->create($data->eStructure, $data->websiteName);

	} else {

		$t->mainTitle = new \website\ManageUi()->displayTitle($data->eWebsite, $t->getTitleLevel());

		echo new \website\ManageUi()->display($data->eWebsite);
		echo new \website\ManageUi()->configure($data->eWebsite, $data->cWebpage, $data->cMenu, $data->cNews);
	}


});

new AdaptativeView('qrCode', function($data, PanelTemplate $t) {

	$url = '/website/manage:downloadQrCode?structure='.$data->e['structure']['id'].'&id='.$data->e['id'];

	return new \util\QrCodeUi()->getPanel(s("QR code du site"), \website\WebsiteUi::url($data->e['eWebsiteDomain']), $url.'&format=png', $url.'&format=svg');

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \website\ManageUi()->update($data->e);

});

new AdaptativeView('contact', function($data, PanelTemplate $t) {

	return new \website\ManageUi()->contact($data->e);

});

new AdaptativeView('newsletter', function($data, PanelTemplate $t) {

	return new \website\ManageUi()->newsletter($data->e);

});
?>
