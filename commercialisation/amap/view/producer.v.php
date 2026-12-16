<?php
// La liste et la fiche se rangent sous « Mes producteurs » pour un référent hors du bureau, qui n'a
// que les siens et pas le menu Producteurs du bureau (`MenuLib::getAmapGroupMenus()`).
new AdaptativeView('/ferme/{id}/producteurs', function($data, AmapTemplate $t) {

	$t->title = s("Les producteurs de {value}", $data->eStructure['name']);

	$t->nav = $data->bureau ? 'amap-producer' : 'amap-referent-space';
	$t->subNav = 'producer';

	$uiProducer = new \amap\ProducerUi();

	$t->mainTitle = $uiProducer->getTitle($data->eStructure, $data->cProducer, $data->eRoleProducer, $data->bureau, level: $t->getTitleLevel(), invites: $data->invites, help: $data->help);
	$t->mainFilter = $data->bureau ? $uiProducer->getFilters($data->eStructure, $data->counts, $data->status, $data->cInvite, $data->cInviteFinished, $data->invitesWaiting, $data->invites) : '';

	if($data->bureau) {
		echo $uiProducer->getFull($data->eStructure);
	}

	if($data->invites) {
		echo $uiProducer->getInvites($data->cInvite, $data->cInviteFinished);
	} else {
		echo $uiProducer->getList($data->eStructure, $data->cProducer, $data->eRoleProducer, $data->status, TRUE, $data->bureau);
	}

});

new AdaptativeView('/ferme/{id}/producteurs/{producer}', function($data, AmapTemplate $t) {

	$t->title = $data->eProducer['producer']['name'];

	$t->nav = $data->bureau ? 'amap-producer' : 'amap-referent-space';
	$t->subNav = NULL;

	$uiProducer = new \amap\ProducerUi();

	$t->mainTitle = $uiProducer->getSheetHeader($data->eProducer, level: $t->getTitleLevel());

	echo $uiProducer->getSheet($data->eProducer, $data->cReferent, $data->cDistributionHeld, $data->months);

});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \amap\ProducerUi()->update($data->e);
});

new AdaptativeView('archive', function($data, PanelTemplate $t) {
	return new \amap\ProducerUi()->archive($data->e, $data->eMember, $data->referents, $data->holds, $data->holdsFrom);
});

new AdaptativeView('leave', function($data, PanelTemplate $t) {
	return \amap\HeaderUi::leave($data->e['producer'], $data->e, $data->eMember, $data->referents, $data->holds, $data->holdsFrom, $data->subscriptions, $data->notifies);
});

new AdaptativeView('updateHolder', function($data, PanelTemplate $t) {
	return new \amap\DistributionUi()->updateHolder($data->e, $data->calendar, $data->origin);
});

new JsonView('getDatesCalendar', function($data, AjaxTemplate $t) {
	$t->push('calendar', new \amap\DistributionUi()->getHolderCalendar($data->calendar));
});

new AdaptativeView('doUpdateHolder', function($data, AjaxTemplate $t) {

	$t->qs('#'.\amap\DistributionUi::getHeldBlockId($data->e))->outerHtml(new \amap\DistributionUi()->getHeldBlock($data->e, $data->cDistributionHeld, $data->months));
	$t->qs('#'.\amap\ContractUi::getSheetBlockId($data->e))->outerHtml(new \amap\ContractUi()->getSheetBlock($data->e, $data->cDistributionHeld));

	$t->js()->closePanel('#panel-producer-held');
	$t->js()->success('amap', 'Producer::holderUpdated');

});

new AdaptativeView('doUpdateAbsence', function($data, AjaxTemplate $t) {

	// Les deux rangées, et non celle du geste : la route ne dit pas quel membre elle a changé, et
	// l'autre se relit dans la même ligne.
	foreach([\amap\Producer::CUSTOMER, \amap\Producer::REFERENT] as $bit) {
		$t->qs('#'.\amap\ProducerUi::getAbsenceRowId($data->e, $bit))->outerHtml(\amap\ProducerUi::getAbsenceRow($data->e, $bit));
	}

	$t->js()->success('amap', 'Producer::absenceUpdated');

});

new AdaptativeView('doUpdateDelivery', function($data, AjaxTemplate $t) {

	// La rangée entière et non la boite seule : la ligne qui accompagne la saisie se referme avec elle.
	$t->qs('#'.\amap\ProducerUi::getContentAnnouncedRowId($data->e))->outerHtml(\amap\ProducerUi::getContentAnnouncedRow($data->e));
	$t->js()->highlight(['#'.\amap\ProducerUi::getContentAnnouncedBoxId($data->e)]);

});

new AdaptativeView('doUpdateEmail', function($data, AjaxTemplate $t) {

	$t->qs('#'.\amap\ProducerUi::getEmailRowId($data->e))->outerHtml(\amap\ProducerUi::getEmailRow($data->e['producer'], $data->e));
	$t->js()->success('amap', 'Producer::emailUpdated');

});

// La carte de la demande se redessine avec la rangée : une réponse la retire de l'onglet.
new AdaptativeView('doUpdateManage', function($data, AjaxTemplate $t) {

	$t->qs('#'.\amap\ProducerUi::getManageRequestId($data->e))->outerHtml(\amap\ProducerUi::getManageRequest($data->e));
	$t->qs('#'.\amap\ProducerUi::getManageRowId($data->e))->outerHtml(\amap\ProducerUi::getManageRow($data->e));

	$t->js()->success('amap', match($data->e['manage']) {
		\amap\Producer::GRANTED => 'Producer::manageGranted',
		\amap\Producer::REFUSED => 'Producer::manageRefused',
		\amap\Producer::NONE => 'Producer::manageRemoved'
	});

});
?>
