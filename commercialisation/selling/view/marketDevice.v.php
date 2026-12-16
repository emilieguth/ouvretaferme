<?php
new AdaptativeView('ended', function($data, AjaxTemplate $t) {

	$t->qs('#market-devices-ended')->outerHtml(new \selling\MarketDeviceUi()->getEnded($data->eSaleMarket, $data->cMarketDeviceEnded, $data->cMarketDeviceEnded->count(), TRUE));

});

new AdaptativeView('marketCancel', function($data, AjaxTemplate $t) {

	$t->qs('#market-device-cancel')->outerHtml(new \selling\MarketDeviceUi()->getMarketCancel($data->eSaleMarket, $data->ccSale, $data->cMarketDevice, $data->cUserMarketDevice));
	$t->qs('#market-top-devices-'.$data->eSaleMarket['id'])->innerHtml($data->eSaleMarket['marketDevicesOpen']);
	$t->qs('#market-menu-devices-'.$data->eSaleMarket['id'])->innerHtml($data->eSaleMarket['marketDevicesOpen']);

});

// Le poste part dans le repli fermé : l'éclat dit où il est allé
new AdaptativeView('doDeclareLost', function($data, AjaxTemplate $t) {

	$t->js()->success('selling', 'MarketDevice::lost');

	$t->qs('#market-devices-open')->outerHtml(new \selling\MarketDeviceUi()->getOpen($data->eSaleMarket, $data->cMarketDeviceOpen));
	$t->qs('#market-devices-ended')->outerHtml(new \selling\MarketDeviceUi()->getEnded($data->eSaleMarket, $data->cMarketDeviceEnded, $data->ended, FALSE), highlight: TRUE);

});

// `service` sous une session perdue ; le service lu répond en json depuis la page
new AdaptativeView('service', function($data, AjaxTemplate $t) {

	$t->push('disconnected', TRUE);

});

// Le service rendu, ou l'erreur de la session perdue (`disconnected`) ou du droit retiré (`denied`), que la chaîne ajax
// affiche sur la même réponse
new AdaptativeView('doReturn', function($data, AjaxTemplate $t) {

	if(
		$data->disconnected or
		$data->denied
	) {
		$t->js()->errors($data->fw);
	} else {
		$t->push('service', $data->e->extracts(\selling\MarketDeviceLib::SESSION_PROPERTIES));
	}

	$t->push('disconnected', $data->disconnected);
	$t->push('denied', $data->denied);

});

new AdaptativeView('load', function($data, PanelTemplate $t) {

	return new \selling\MarketDeviceUi()->getLoad($data->eSaleMarket, $data->eUserOnline);

});

// Depuis le panneau de clôture, la liste des postes et ceux que la clôture constate changent ensemble : le panneau
// se recharge. Depuis les Réglages, le poste part dans le repli fermé
new AdaptativeView('doDeclareReturned', function($data, AjaxTemplate $t) {

	$t->js()->success('selling', 'MarketDevice::returned');

	if($data->origin === 'close') {
		$t->ajaxReloadLayer();
	} else {
		$t->qs('#market-devices-open')->outerHtml(new \selling\MarketDeviceUi()->getOpen($data->eSaleMarket, $data->cMarketDeviceOpen));
		$t->qs('#market-devices-ended')->outerHtml(new \selling\MarketDeviceUi()->getEnded($data->eSaleMarket, $data->cMarketDeviceEnded, $data->ended, FALSE), highlight: TRUE);
	}

});

// Les deux issues de l'envoi, et celles de la mise de côté d'une vente refusée, qui rend les mêmes verdicts, se
// rendent ici : le verdict et le service que l'appareil lit, et les erreurs quand la page les lui a confiées, que la
// chaîne ajax affiche sur la même réponse
new AdaptativeView(['doSend', 'doSetAsideRefused'], function($data, AjaxTemplate $t) {

	if($data->fw !== NULL) {
		$t->js()->errors($data->fw);
	}

	$t->push('verdict', $data->verdict);
	// L'id de la vente reçue, rejeu compris : l'appareil la retire de son écran gardé quand celui-ci la porte
	$t->push('sale', $data->verdict === 'received' ? $data->eSale['id'] : NULL);
	$t->push('disconnected', $data->disconnected);
	$t->push('denied', $data->denied);
	$t->push('chargeWaiting', $data->chargeWaiting);
	$t->push('service', $data->eMarketDevice->empty() ? NULL : $data->eMarketDevice->extracts(\selling\MarketDeviceLib::SESSION_PROPERTIES));
	// Vrai quand le ticket joint à l'envoi a fermé ce qu'il vise, ou que c'était déjà fait : l'appareil n'a plus à l'envoyer
	$t->push('ticket', $data->ticket);
	// Une indication que l'appareil lit pour demander un pointage une fois sa file vidée (doPointAfterPaid)
	$t->push('point', $data->point);
	// Null sans session : le marché n'a pas été lu
	$t->push('selling', $data->selling);

});

// L'acte d'un ticket envoyé après sa vente : l'appareil le garde tant que `verdict` vaut keep
new AdaptativeView('doTicket', function($data, AjaxTemplate $t) {

	$t->push('verdict', $data->verdict);
	// Le script d'un appareil resté hors ligne pendant un déploiement ne lit que `ticket`, et rejouerait sans fin un
	// acte pris sans lui
	$t->push('ticket', ($data->verdict === 'taken'));
	$t->push('disconnected', $data->disconnected);
	$t->push('denied', $data->denied);

});

new AdaptativeView('doTicketEmail', function($data, AjaxTemplate $t) {

	$t->push('verdict', $data->verdict);
	$t->push('reason', $data->reason);
	$t->push('disconnected', $data->disconnected);
	$t->push('denied', $data->denied);

});

// Le remplacement d'un mode de règlement envoyé après la vente : l'appareil le garde tant que `verdict` vaut keep
new AdaptativeView('doReplacePayment', function($data, AjaxTemplate $t) {

	$t->push('verdict', $data->verdict);
	$t->push('disconnected', $data->disconnected);
	$t->push('denied', $data->denied);

	if($data->payments !== NULL) {
		$t->push('payments', $data->payments);
	}

	if($data->walletBalance !== NULL) {
		$t->push('refusal', \payment\AlertUi::getError('Payment::method.replaceWalletBalance', [$data->walletBalance])());
	}

});

new AdaptativeView('grid', function($data, AjaxTemplate $t) {

	$t->push('grid', new \selling\MarketDeviceUi()->getGrid($data->cItemMarket));
	$t->push('customerName', $data->customerName);
	$t->push('customerEmail', $data->customerEmail);
	$t->push('customerWallet', $data->customerWallet);

});

/**
 * Le partage des ventes en cours d'un poste de caisse (lots R17 et R18). Une vente reçue part dans la forme où
 * l'appareil garde une vente en cours, avec la grille de son client, que l'appareil garde pour la calculer sans réseau,
 * et le texte de la pastille qui l'annonce. `taken` nomme, parmi les ventes de `transferred`, celles qui vivent chez
 * un autre poste, et `takenMessage` le dit au vendeur dont l'appareil ne les avait pas données lui-même.
 */
new AdaptativeView('doShareDrafts', function($data, AjaxTemplate $t) {

	$received = [];

	foreach($data->shared['cMarketDeviceDraftReceived'] as $eMarketDeviceDraft) {

		$received[] = $eMarketDeviceDraft['deviceDraft'] + [
			'grid' => new \selling\MarketDeviceUi()->getGrid($eMarketDeviceDraft['cItemMarketGrid']),
			'message' => new \selling\MarketDeviceDraftUi()->getReceived($eMarketDeviceDraft),
		];

	}

	// Des listes et non des objets indexés : vides, ils partiraient en tableaux
	$t->push('shared', array_map(fn(int $id, int $revision) => ['id' => $id, 'revision' => $revision], array_keys($data->shared['shared']), $data->shared['shared']));
	$t->push('transferred', $data->shared['transferred']);
	$t->push('taken', $data->shared['taken']);

	if($data->shared['taken'] !== []) {
		$t->push('takenMessage', \selling\AlertUi::getError('MarketDevice::draftsTaken', []));
	}

	$t->push('received', $received);
	$t->push('others', $data->others);
	$t->push('sales', $data->sales);
	$t->push('targets', $data->cMarketDeviceTarget->count());
	$t->push('targetsHtml', new \selling\MarketDeviceDraftUi()->getTargets($data->cMarketDeviceTarget));

});

// La vente est au poste de caisse qui la reçoit : celui qui la donne l'efface et le dit
new AdaptativeView('doTransferDraft', function($data, AjaxTemplate $t) {

	$t->push('transferred', TRUE);
	$t->push('message', new \selling\MarketDeviceDraftUi()->getTransferred($data->eMarketDeviceDraft, $data->eMarketDeviceTarget));

});

// La vente est au poste de l'appareil qui l'a demandée, qui la crée comme une vente reçue du partage. Une demande
// renvoyée après que l'appareil l'a prise ne la porte plus
new AdaptativeView('doPullDraft', function($data, AjaxTemplate $t) {

	$t->push('pulled', TRUE);
	$t->push('received', $data->received ? $data->eMarketDeviceDraft['deviceDraft'] + [
		'grid' => new \selling\MarketDeviceUi()->getGrid($data->eMarketDeviceDraft['cItemMarketGrid']),
		'message' => \selling\AlertUi::getSuccess('MarketDeviceDraft::pulled', ['eMarketDeviceDraft' => $data->eMarketDeviceDraft]),
	] : NULL);

});

new AdaptativeView('doSendNotPaid', function($data, AjaxTemplate $t) {

	$t->js()->success('selling', 'Market::saleExcluded');

	$t->push('sale', $data->eSale['id']);

});

new AdaptativeView('doResume', function($data, AjaxTemplate $t) {

	$t->js()->success('selling', 'MarketDeviceSetAside::resumed');

	$t->qs('#market-devices')->outerHtml(new \selling\MarketDeviceUi()->getSection($data->eSaleMarket, $data->cMarketDeviceOpen, $data->cMarketDeviceSetAside, $data->cMarketDeviceEnded, $data->ended, $data->cardsToVerify));

});

new AdaptativeView('doResumeWithCheckout', function($data, AjaxTemplate $t) {

	$t->js()->success('selling', 'MarketDeviceSetAside::resumed');

	$t->qs('#market-devices')->outerHtml(new \selling\MarketDeviceUi()->getSection($data->eSaleMarket, $data->cMarketDeviceOpen, $data->cMarketDeviceSetAside, $data->cMarketDeviceEnded, $data->ended, $data->cardsToVerify));

});

new AdaptativeView('doDismiss', function($data, AjaxTemplate $t) {

	$t->js()->success('selling', 'MarketDeviceSetAside::dismissed');

	$t->qs('#market-devices-verify')->outerHtml(new \selling\MarketDeviceUi()->getCards($data->cardsToVerify, TRUE));
	$t->qs('#market-devices-set-aside')->outerHtml(new \selling\MarketDeviceUi()->getSetAside($data->cMarketDeviceSetAside));

});
?>
