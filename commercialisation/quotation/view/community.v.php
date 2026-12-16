<?php
$render = function($data, CommunityCommonTemplate $t) {

	$t->tab = 'quotation';
	$t->title = s("Relevés de prix");

	$ui = new \quotation\CommunityUi();

	// Relevés éteints : la page existe et le dit. Elle ne prépare rien, donc rien de ce qui suit
	// ne peut être lu.
	if($data->quotationEnabled === FALSE) {

		$t->mainTitle = $ui->getTitle($data->eStructure);

		echo $ui->getDisabled($data->eStructure);

		return;

	}

	// Le geste de l'onglet ouvert porte sur toute sa liste : il monte dans la bande, à côté du titre.
	[$content, $create] = match($data->tab) {
		'respondents' => [$ui->getMembers($data->eStructure, $data->cCollectOpen, $data->cCollectClosed), $ui->getMembersCreate($data->eStructure, $data->cCollectOpen)],
		'collects' => [new \quotation\CollectUi()->getListMember($data->eStructure, $data->cCollectOpen, $data->cCollectClosed), ''],
		'quotations' => [$ui->getQuotations($data->eStructure, $data->cQuotation, $data->cSectorEnabled), $ui->getQuotationsCreate($data->eStructure, $data->eSector)],
		'settings' => [$ui->getSettings($data->eStructure, 'settings', $ui->getSettingsForm($data->eStructure, $data->eCommunity).$ui->getPreview($data->preview, $data->withinRetention, $data->date)), ''],
		'sectors' => [$ui->getSettings($data->eStructure, 'sectors', new \quotation\SectorUi()->getSectorsTitle($data->eStructure).new \quotation\SectorUi()->getTab($data->eStructure, $data->cSector, $data->sectorQuotations)), ''],
		'mails' => [new \quotation\MailUi()->getTab($data->eCollect, $data->cCustomize), ''],
	};

	$t->mainTitle = $ui->getTitle($data->eStructure, $create);
	$t->mainTabs = $ui->getTabs($data->eStructure, $data->tab, $data->manage);
	$t->mainTabsFold = TRUE;

	if($data->tab === 'quotations') {
		$t->mainFilter = $ui->getQuotationsFilter($data->eStructure, $data->eSector, $data->cSectorEnabled, $data->sectorQuotationsActive);
	}

	echo $content;

};

new AdaptativeView('/groupe/{id}/releves-de-prix', $render);
new AdaptativeView('/groupe/{id}/releves-de-prix/cotations', $render);
new AdaptativeView('/groupe/{id}/releves-de-prix/reglages', $render);
new AdaptativeView('/groupe/{id}/releves-de-prix/reglages/filieres', $render);
new AdaptativeView('/groupe/{id}/releves-de-prix/e-mails', $render);

$renderCollect = function($data, CommunityCommonTemplate $t): void {

	$t->tab = 'quotation';
	$t->title = $data->eCollect['name'];

	// Le titre de la section cède la place à celui de la collecte, qui porte le retour : la page
	// est une fiche, sur le modèle de `selling/ui/Invoice.u.php`.
	if($data->manage === FALSE) {

		$t->mainTitle = new \quotation\CollectUi()->getPageMemberTitle($data->eStructure, $data->eCollect);

		echo new \quotation\CollectUi()->getPageMember($data->eStructure, $data->eCollect, $data->contributor, $data->eCollect->getMinimum($data->eCommunity));

		return;

	}

	$t->mainTitle = new \quotation\CollectUi()->getPageTitle($data->eStructure, $data->eCollect);
	$t->mainTabs = new \quotation\CollectUi()->getReadingTabs($data->eStructure, $data->eCollect, $data->reading, $data->regions);

	echo match($data->reading) {
		'collect', 'participants' => new \quotation\CollectUi()->getPage($data->eStructure, $data->eCommunity, $data->eCollect, $data->cMember, $data->cResponse, $data->cInvitationPending),
		'results' => new \quotation\CollectUi()->getResults($data->eStructure, $data->eCommunity, $data->eCollect),
		'regions' => new \quotation\CollectUi()->getFactsRecord($data->eStructure, $data->eCollect, TRUE).match($data->view) {
			'ranking', 'matrix' => new \quotation\RegionUi($data->eCollect, $data->minimum)->get($data->eStructure, $data->filters, $data->date, $data->comparison, $data->view, $data->cSector),
			'duel' => new \quotation\RegionUi($data->eCollect, $data->minimum)->getArea($data->eStructure, $data->filters, $data->comparison, $data->duel, $data->area, $data->second, $data->cSector),
		},
	};

};

new AdaptativeView('/groupe/{id}/releves-de-prix/collecte/{collect}', $renderCollect);
new AdaptativeView('/groupe/{id}/releves-de-prix/collecte/{collect}/participants', $renderCollect);
new AdaptativeView('/groupe/{id}/releves-de-prix/collecte/{collect}/regions', $renderCollect);
new AdaptativeView('/groupe/{id}/releves-de-prix/collecte/{collect}/regions/{area}', $renderCollect);

new JsonView('previewSettings', function($data, AjaxTemplate $t) {

	// Seule la carte d'aperçu est réécrite : le formulaire est en cours de saisie, le
	// remplacer déplacerait le curseur du champ que l'on vient de modifier.
	$t->qs('#quotation-preview')->outerHtml(
		new \quotation\CommunityUi()->getPreview($data->preview, $data->withinRetention, $data->date)
	);

});

// Le panneau d'où part le test reste ouvert : seul le message dit que l'e-mail est parti.
new JsonView('doTestMail', function($data, AjaxTemplate $t) {

	$t->js()->success('quotation', 'CommunityMail::tested', ['email' => $data->email]);

});

new AdaptativeView('downloadCollect', function($data, PanelTemplate $t) {

	return new \quotation\PdfUi()->getCollectPanel($data->eStructure, $data->eCollect, $data->circuits, $data->panelZones);

});

new JsonView('previewCollect', function($data, PdfFrameTemplate $t) {

	if($data->cQuotationPublished->empty()) {
		echo new \quotation\PdfUi()->getCollectPreviewEmpty();
		return;
	}

	echo new \quotation\PdfUi()->getCommunity($data->eStructure, $data->eCommunity, $data->eCollect, $data->cQuotationPublished, $data->cSector, $data->scope, $data->type, $data->date, $data->zones, $data->range);

});

new AdaptativeView('requestCollect', function($data, PanelTemplate $t) {

	return new \quotation\CollectUi()->requestCollect($data->eStructure, $data->eCollect, $data->targets, $data->eCustomize);

});

new AdaptativeView('remindCollect', function($data, PanelTemplate $t) {

	return new \quotation\CollectUi()->remindCollect($data->eStructure, $data->eCollect, $data->remindable, $data->eCustomize);

});

new AdaptativeView('inviteCollect', function($data, PanelTemplate $t) {

	return new \quotation\CollectUi()->inviteCollect($data->eStructure, $data->eCollect, $data->eCustomize);

});

new AdaptativeView('writeCollect', function($data, PanelTemplate $t) {

	return new \quotation\CollectUi()->writeCollect($data->eStructure, $data->eCollect, $data->recipients, $data->eCustomize);

});

new JsonView('doWritePreview', function($data, AjaxTemplate $t) {

	$t->qs('#mail-customize-preview')->outerHtml(new \quotation\CollectUi()->getWritePreview($data->eStructure, $data->eCustomize));

});

new AdaptativeView('closeCollect', function($data, PanelTemplate $t) {

	return new \quotation\CollectUi()->closeCollect($data->eStructure, $data->eCollect, $data->answers);

});

new AdaptativeView('deleteCollect', function($data, PanelTemplate $t) {

	return new \quotation\CollectUi()->deleteCollect($data->eStructure, $data->eCollect);

});

new AdaptativeView('sendReport', function($data, PanelTemplate $t) {

	return new \quotation\CollectUi()->sendReport($data->eStructure, $data->eCollect, $data->recipients, $data->eCustomize);

});

new AdaptativeView('updateWord', function($data, PanelTemplate $t) {

	return new \quotation\CollectUi()->updateWord($data->eStructure, $data->eCollect);

});

new AdaptativeView('rebuildCollect', function($data, PanelTemplate $t) {

	return new \quotation\CollectUi()->rebuildCollect($data->eStructure, $data->eCollect);

});

new JsonView('previewRebuildCollect', function($data, AjaxTemplate $t) {

	// Seul l'aperçu est réécrit : le formulaire est en cours de saisie, le remplacer déplacerait le
	// curseur du champ que l'on vient de modifier.
	$t->qs('#quotation-collect-preview')->outerHtml(new \quotation\CollectUi()->getPreview($data->eCollect));

});

new AdaptativeView('createQuotation', function($data, PanelTemplate $t) {

	return new \quotation\CommunityUi()->createQuotation($data->eStructure, $data->cUnit, $data->cSectorEnabled, $data->eSector);

});

new JsonView('queryPlant', function($data, AjaxTemplate $t) {

	$t->push('results', $data->cPlant->makeArray(fn($ePlant) => \plant\PlantUi::getAutocomplete($ePlant)));

});

new AdaptativeView('createSector', function($data, PanelTemplate $t) {

	return new \quotation\SectorUi()->create($data->eStructure);

});

new AdaptativeView('updateSeason', function($data, PanelTemplate $t) {

	return new \quotation\CommunityUi()->updateSeason($data->eStructure, $data->eQuotation);

});

new AdaptativeView('updateSeasonCollection', function($data, PanelTemplate $t) {

	return new \quotation\CommunityUi()->updateSeasonCollection($data->eStructure, $data->cQuotation, $data->seasonMonths);

});

new JsonView('doUpdateExclusion', function($data, AjaxTemplate $t) {

	$ui = new \quotation\CommunityUi();

	$eSector = $data->eQuotation['sector'];

	$t->qs('#quotation-exclusion-'.$data->eQuotation['id'].' .field-switch')->outerHtml(
		$ui->getQuotationSwitch($data->eStructure, $data->eQuotation)
	);

	$t->qs('#quotation-sector-count-'.$eSector['id'])->outerHtml(
		$ui->getQuotationsCounter($eSector, $data->sectorQuotationsActive[$eSector['id']])
	);

});

new AdaptativeView('openCollect', function($data, PanelTemplate $t) {

	return new \quotation\CollectUi()->create($data->eStructure, $data->cSection, $data->departments, $data->cSector, $data->restricted, $data->eCollectFrom);

});

new AdaptativeView('updateCollect', function($data, PanelTemplate $t) {

	return new \quotation\CollectUi()->update($data->eStructure, $data->eCollect);

});
?>
