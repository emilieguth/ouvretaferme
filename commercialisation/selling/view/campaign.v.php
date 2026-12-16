<?php
new AdaptativeView('/ferme/{id}/campagnes', function($data, DynamicTemplate $t) {

	$t->title = s("Campagnes de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlCommunicationsMailing($data->eStructure);

	if($t instanceof StructureTemplate) {
		$t->nav = 'communications';
		$t->subNav = 'mailing';
	} else if($t instanceof AmapTemplate) {
		$t->nav = 'amap-mailing';
		$t->subNav = NULL;
	}

	if($t instanceof StructureTemplate) {
		$t->subNavTarget = $t->canonical;
	}

	$t->mainTitle = \selling\CampaignUi::getMailingHeader($data->eStructure, level: $t->getTitleLevel());

	$tabs = \mail\HeaderUi::getMailingTabs($data->eStructure, $data->counts, \structure\Member::CAMPAIGN);

	// Le gabarit d'un collectif porte les onglets dans sa bande, celui d'une ferme dans l'écran.
	if($t instanceof GroupTemplate) {
		$t->mainTabs = $tabs;
	} else {
		echo \main\DesignUi::getPageTabs($tabs);
	}

	echo new \selling\CampaignUi()->getList($data->eStructure, $data->cCampaign, $data->nCampaign, $data->page, $data->scheduledByWeek, $data->campaignLimit, $data->contactLimit, $data->limitOffers);

});

new AdaptativeView('createSelect', function($data, PanelTemplate $t) {
	return new \selling\CampaignUi()->createSelect($data->e, $data->cCustomerGroup, $data->ccShop, $data->cCampaignSource, $data->remaining, $data->eProducer);
});

new AdaptativeView('getLimits', function($data, AjaxTemplate $t) {

	$remaining = $data->e['limit'] - $data->e['alreadyScheduled'];

	$t->qs('#campaign-limit')->innerHtml($remaining);
	$t->qs('#campaign-limit-alert')->innerHtml(new \selling\CampaignUi()->getAlert($data->date, $remaining, $data->e['limit']));

});

new AdaptativeView('create', function($data, DynamicTemplate $t) {

	if($t instanceof StructureTemplate) {
		$t->nav = 'communications';
		$t->subNav = 'mailing';
	} else if($t instanceof AmapTemplate) {
		$t->nav = 'amap-mailing';
		$t->subNav = NULL;
	}

	$t->title = s("Programmer une campagne pour {structure}", ['structure' => $data->eStructure['name']]);
	$t->canonical = \structure\StructureUi::urlCommunicationsCampaign($data->eStructure);

	$t->mainTitle = \main\DesignUi::getPageHeader(
		s("Nouvelle campagne"),
		back: \structure\StructureUi::urlCommunicationsCampaign($data->eStructure),
		backLabel: $data->eStructure->isAmap() ? s("E-mailing") : '',
		level: $t->getTitleLevel()
	);

	echo new \selling\CampaignUi()->create($data->e);
});

// L'ancienne adresse reste servie : l'e-mail d'ouverture des ventes d'une boutique la donnait au producteur.
new AdaptativeView(['get', '/mail/campaign:get'], function($data, DynamicTemplate $t) {

	if($t instanceof StructureTemplate) {
		$t->nav = 'communications';
		$t->subNav = 'mailing';
	} else if($t instanceof AmapTemplate) {
		$t->nav = 'amap-mailing';
		$t->subNav = NULL;
	}

	$t->title = s("Campagne du {date}", ['date' => \util\DateUi::numeric($data->e['scheduledAt'], \util\DateUi::DATE_HOUR_MINUTE)]);

	$t->mainTitle = \main\DesignUi::getPageHeader(
		$t->title,
		back: \structure\StructureUi::urlCommunicationsCampaign($data->eStructure),
		settings: new \selling\CampaignUi()->getMenu($data->e),
		backLabel: $data->eStructure->isAmap() ? s("E-mailing") : '',
		level: $t->getTitleLevel()
	);

	echo new \selling\CampaignUi()->get($data->e, $data->cEmail);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \selling\CampaignUi()->update($data->e);
});

new AdaptativeView('doUploadAttachment', function($data, AjaxTemplate $t) {
	$t->qs('#campaign-attachment')->outerHtml(new \selling\CampaignUi()->getAttachmentField(new \util\FormUi(), $data->e, $data->eAttachment));
});

new AdaptativeView('getEmailFields', function($data, AjaxTemplate $t) {
	$t->qs('#campaign-write-email')->outerHtml(new \selling\CampaignUi()->getEmailFields(new \util\FormUi(), $data->e));
});
?>
