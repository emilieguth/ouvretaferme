<?php
new AdaptativeView('/ferme/{id}/amap', function($data, StructureTemplate $t) {

	$t->title = s("Les AMAP de {value}", $data->eStructure['name']);

	$t->nav = 'selling';
	$t->subNav = 'amap';

	$uiList = new \amap\ListUi();

	$t->mainTitle = $uiList->getTitle($data->cProducer);

	if($data->legal !== NULL) {
		echo \amap\ProducerUi::getLegalTodo($data->eStructure, $data->legal['missing'], $data->legal['sales']);
	}

	echo $uiList->getList($data->eStructure, $data->cProducer, $data->archived);

});

new AdaptativeView('/ferme/{id}/amap/{amap}', function($data, StructureTemplate $t) {

	$t->title = $data->eProducer['amap']['name'];

	$t->nav = 'selling';
	$t->subNav = 'amap';

	$t->mainTitle = \amap\HeaderUi::getAmap($data->eStructure, $data->eProducer, $data->cProducer, $data->canCreateAmap, 'producer-distributions', $data->help);

	echo \amap\HeaderUi::getAmapTabs($data->eStructure, $data->eProducer, '');

	echo \amap\HomeUi::getProducerLine($data->eProducer);

	// Au-dessus d'« À traiter » et hors de son compteur : les ventes comptées sont celles de toutes ses AMAP.
	if($data->legal !== NULL) {
		echo \amap\ProducerUi::getLegalTodo($data->eStructure, $data->legal['missing'], $data->legal['sales']);
	}

	echo \amap\ProducerUi::getTodoTitle($data->eProducer['todo']);
	echo new \amap\SubscriptionRequestUi()->getProducerDecks($data->cSubscriptionRequest);
	echo new \amap\ContractWaitingUi()->getPlacesToOffer($data->eStructure, $data->eProducer, $data->placesToOffer);

	echo new \amap\DistributionUi()->getHeld($data->eProducer, $data->eDistributionNext, $data->cDistributionCanceled, $data->months, $data->cDistributionDesignable, $data->cDistributionAdded);

	if($data->membershipRequestOpen !== NULL) {
		echo \amap\MembershipRequestUi::getProducerInvite($data->eStructure, $data->eProducer, $data->membershipRequestOpen, $data->membershipRequestCampaign);
	}

});

new AdaptativeView('/ferme/{id}/amap/{amap}/retrait', function($data, StructureTemplate $t) {

	$t->title = $data->eProducer['amap']['name'];

	$t->nav = 'selling';
	$t->subNav = 'amap';

	$t->mainTitle = \amap\HeaderUi::getAmap($data->eStructure, $data->eProducer, $data->cProducer, $data->canCreateAmap, 'producer-delivery', $data->help);

	echo \amap\HeaderUi::getAmapTabs($data->eStructure, $data->eProducer, 'delivery');

	echo new \amap\ProducerUi()->getSettings($data->eStructure, $data->eProducer);
	echo new \amap\ProducerUi()->getLeave($data->eProducer);

});

new AdaptativeView('/ferme/{id}/amap/{amap}/reglements', function($data, StructureTemplate $t) {

	$t->title = $data->eProducer['amap']['name'];

	$t->nav = 'selling';
	$t->subNav = 'amap';

	$t->mainTitle = \amap\HeaderUi::getAmap($data->eStructure, $data->eProducer, $data->cProducer, $data->canCreateAmap, 'producer-payments', $data->help);

	echo \amap\HeaderUi::getAmapTabs($data->eStructure, $data->eProducer, 'payment');

	echo new \amap\SubscriptionPaymentUi()->getForProducer($data->eStructure, $data->eProducer, $data->modes, $data->mode, $data->dates, $data->pdfDate);

});

new AdaptativeView('join', function($data, PanelTemplate $t) {
	return new \amap\ListUi()->join($data->e);
});

// Le défilement mène à la fiche, que le calendrier précède sur l'écran de l'AMAP.
new AdaptativeView('heldDeck', function($data, AjaxTemplate $t) {

	$t->qs('#'.\amap\DistributionUi::getHeldRecordId($data->eProducer))->innerHtml(new \amap\DistributionUi()->getHeldDeck($data->eProducer, $data->eDistribution, $data->eContract))->scrollTo('start', 'smooth');

});

new AdaptativeView('heldSales', function($data, PanelTemplate $t) {
	return new \amap\DistributionUi()->getHeldSales($data->eProducer, $data->eDistribution);
});

new AdaptativeView('cancelDelivery', function($data, PanelTemplate $t) {
	return new \amap\DistributionHolderUi()->cancel($data->eDistributionHolder, $data->help);
});

new AdaptativeView('postponeDelivery', function($data, PanelTemplate $t) {
	return new \amap\DistributionHolderUi()->postpone($data->eDistributionHolder, $data->help);
});

new AdaptativeView('createSales', function($data, PanelTemplate $t) {
	return new \amap\DistributionUi()->createSales($data->eProducer, $data->eDistribution, $data->eContract);
});

new AdaptativeView('doCreateSales', function($data, AjaxTemplate $t) {

	// Le bloc des souscriptions sautées précède la fiche et ne se rend qu'avec elle : celui d'un geste
	// précédent part d'abord, pour ne jamais en empiler deux.
	$t->qs('#'.\amap\DistributionUi::getSalesSkippedId($data->eDistribution))->remove();
	$t->qs('#'.\amap\DistributionUi::getHeldDeckId($data->eDistribution))->outerHtml(new \amap\DistributionUi()->getSalesSkipped($data->eDistribution, $data->skipped).new \amap\DistributionUi()->getHeldDeck($data->eProducer, $data->eDistribution, $data->eContract));
	$t->js()->closePanel('#'.\amap\DistributionUi::getCreateSalesPanelId());

	if($data->skipped === []) {
		$t->js()->success('amap', 'Distribution::salesCreated');
	}

});

new AdaptativeView('content', function($data, PanelTemplate $t) {
	return new \amap\DistributionContentUi()->update($data->eProducer, $data->eDistribution, $data->eDistributionHolder, $data->eContract);
});

new AdaptativeView('doContent', function($data, AjaxTemplate $t) {

	$t->qs('#'.\amap\DistributionUi::getHeldDeckId($data->eDistribution))->outerHtml(new \amap\DistributionUi()->getHeldDeck($data->eProducer, $data->eDistribution, $data->eContract));
	$t->js()->closePanel('#'.\amap\DistributionContentUi::getPanelId());
	$t->js()->success('amap', 'DistributionContent::saved');

});

new AdaptativeView('doUpdateContentQuantities', function($data, AjaxTemplate $t) {

	$t->qs('#'.\amap\DistributionContentUi::getQuantitiesRowId($data->eDistributionHolder))->outerHtml(\amap\DistributionContentUi::getQuantitiesRow($data->eDistributionHolder));
	$t->js()->success('amap', 'DistributionHolder::contentQuantitiesUpdated');

});
?>
