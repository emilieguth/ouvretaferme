<?php
new AdaptativeView(['/vente/{id}/marche', '/caisse/{id@int}/'], function($data, \selling\MarketTemplate $t) {

	$t->marketDevice = new \selling\MarketDeviceUi()->getMark($data->e, $data->eUserOnline, $data->marketDeviceVersion, $data->terminalCharge);

	$session = $data->e->acceptMarketDeviceSession();

	if($session) {
		\selling\MarketDeviceUi::addMarket();
		$t->snapshot = new \selling\MarketDeviceUi()->getMount($data->marketDeviceVersion);
	}

	// Sous drapeau, l'accueil d'un marché qui vend n'invite à vendre qu'une fois la caisse chargée sur l'appareil
	$load = ($session and $data->e->isMarketSelling());

	echo '<div class="market-default">';

		if($load) {
			echo new \selling\MarketDeviceUi()->getScreenLoad($data->e);
		}

		echo $load ? '<div class="hide" '.\selling\MarketDeviceUi::getShown('open').'>' : '<div>';

			echo '<h2 class="market-default-title">';

				if($data->e['preparationStatus'] === \selling\Sale::DELIVERED) {
					echo s("Cette vente est terminée !");
				} else if($data->e['preparationStatus'] === \selling\Sale::CANCELED) {
					echo s("Vous avez annulé la caisse enregistreuse.");
				} else {
					echo OTF_DEMO ? s("Bienvenue sur la caisse enregistreuse de démonstration, à vous de jouer !") : s("Bienvenue sur la caisse enregistreuse, à vous de jouer !");
				}

			echo '</h2>';

			if($data->nItems === 0) {

				echo '<div class="util-block-info market-default-info">';
					echo '<p>'.s("Vous n'avez pas encore ajouté d'article à votre vente, vous risquez de décevoir vos clients !").'</p>';
					echo '<a href="'.\selling\SaleUi::urlMarketPage($data->e, 'articles').'" class="btn btn-secondary">'.s("Ajouter des articles").'</a>';
				echo '</div>';

			}

			echo new \selling\MarketDeviceUi()->getMarketCancel($data->e, $data->ccSale, $data->cMarketDevice, $data->cUserMarketDevice);

		echo '</div>';

	echo '</div>';

	if($session) {
		echo new \selling\MarketDeviceUi()->getScreen($data->e, $data->eSaleTemplate, $data->cItemMarket, $data->cPaymentMethod, $data->screen);
	}

});

new AdaptativeView('refused', function($data, BaseTemplate $t) {

	$t->title = s("La caisse n'est pas accessible");

	echo new \selling\MarketUi()->getRefused($data->eStructure);

});

new AdaptativeView('/caisse/coquille', function($data, \selling\MarketTemplate $t) {

	$t->shell = TRUE;

	\selling\MarketDeviceUi::addMarket();

	echo new \selling\MarketDeviceUi()->getShell($data->version);

});

new AdaptativeView(['/vente/{id}/marche/vente/{subId}', '/caisse/{id@int}/vente/{subId@int}'], function($data, \selling\MarketTemplate $t) {

	$t->marketDevice = new \selling\MarketDeviceUi()->getMark($data->e, $data->eUserOnline, $data->marketDeviceVersion, $data->terminalCharge);

	$t->selected = 'sales';

	echo new \selling\MarketUi()->displaySale($data->eSale, $data->cItemSale, $data->e, $data->cItemMarket, $data->cPaymentMethod, $data->salesFound);

});

new AdaptativeView(['/vente/{id}/marche/encours/{subId}', '/caisse/{id@int}/encours/{subId@int}'], function($data, \selling\MarketTemplate $t) {

	$t->marketDevice = new \selling\MarketDeviceUi()->getMark($data->e, $data->eUserOnline, $data->marketDeviceVersion, $data->terminalCharge);

	$t->selected = 'sales';

	echo new \selling\MarketDeviceDraftUi()->getRead($data->eMarketDeviceDraft, $data->e, $data->eSale, $data->cItem, $data->cMethod);

});

// Le rendu des deux pages ci-dessus, posé dans la colonne de droite de l'écran de la caisse resté monté
new AdaptativeView('sale', function($data, AjaxTemplate $t) {

	$t->qs('#market-device-received')->innerHtml(new \selling\MarketUi()->displaySale($data->eSale, $data->cItemSale, $data->e, $data->cItemMarket, $data->cPaymentMethod, $data->salesFound));

});

new AdaptativeView('shared', function($data, AjaxTemplate $t) {

	$t->qs('#market-device-received')->innerHtml(new \selling\MarketDeviceDraftUi()->getRead($data->eMarketDeviceDraft, $data->e, $data->eSale, $data->cItem, $data->cMethod));

});

new AdaptativeView('doUpdateSale', function($data, AjaxTemplate $t) {

	$t->qs('.market-main')->innerHtml(new \selling\MarketUi()->displaySale($data->e, $data->cItemSale, $data->eSaleMarket, $data->cItemMarket, $data->cPaymentMethod));
	$t->qs('#market-sale-'.$data->e['id'].'-price')->innerHtml(\util\TextUi::money($data->e['priceIncludingVat'] ?? 0));

});

// « Vente payée » ou un article saisi (doUpdateSale), refusés sur une vente qu'un autre écran a changée : la vente se
// redessine telle qu'elle est, avec le refus
new AdaptativeView('doPaidMarketSale', function($data, AjaxTemplate $t) {

	$t->qs('.market-main')->innerHtml(new \selling\MarketUi()->displaySale($data->e, $data->cItemSale, $data->eSaleMarket, $data->cItemMarket, $data->cPaymentMethod));
	$t->qs('#market-sale-'.$data->e['id'].'-price')->innerHtml(\util\TextUi::money($data->e['priceIncludingVat'] ?? 0));

	$t->js()->errors($data->fw);

});

new AdaptativeView(['/vente/{id}/marche/articles', '/caisse/{id@int}/articles'], function($data, \selling\MarketTemplate $t) {

	$t->marketDevice = new \selling\MarketDeviceUi()->getMark($data->e, $data->eUserOnline, $data->marketDeviceVersion, $data->terminalCharge);

	$t->selected = 'items';

	echo new \selling\MarketUi()->displayItems($data->e, $data->cItemMarket);

});

new AdaptativeView(['/vente/{id}/marche/ventes', '/caisse/{id@int}/ventes'], function($data, \selling\MarketTemplate $t) {

	$t->marketDevice = new \selling\MarketDeviceUi()->getMark($data->e, $data->eUserOnline, $data->marketDeviceVersion, $data->terminalCharge);

	$t->selected = 'sales';

	if($data->cSale->empty()) {

		echo '<h2>'.s("Ventes").'</h2>';
		echo '<div class="util-empty">';
			echo s("Vous n'avez encore saisi aucune vente !");
		echo '</div>';

	} else {

		echo new \selling\MarketUi()->getStats($data->e, $data->ccSaleLast);
		echo new \selling\MarketUi()->getHours($data->hours);
		echo new \selling\SaleUi()->getMarketSummary($data->e, ['register']);
		echo new \selling\MarketUi()->getBestProducts($data->e['structure'], $data->cSale, $data->cItem, $data->cItemStats);

		echo '<h3>'.s("Détail des ventes").'</h3>';

		echo new \selling\SaleUi()->getListSales($data->e['structure'], $data->cSale, hide: ['deliveredAt', 'actions', 'documents'], show: ['createdAt'], cPaymentMethod: $data->cPaymentMethod, salesFound: $data->salesFound, salesCorrected: $data->salesCorrected);

	}

});

new AdaptativeView(['/vente/{id}/marche/configuration', '/caisse/{id@int}/configuration'], function($data, \selling\MarketTemplate $t) {

	$t->marketDevice = new \selling\MarketDeviceUi()->getMark($data->e, $data->eUserOnline, $data->marketDeviceVersion, $data->terminalCharge);

	$t->selected = 'settings';

	echo '<h2>'.s("Réglages de la caisse enregistreuse").'</h2>';
	echo new \selling\ConfigurationUi()->updateMarket($data->eConfiguration);

});

new AdaptativeView(['/vente/{id}/marche/postes', '/caisse/{id@int}/postes'], function($data, \selling\MarketTemplate $t) {

	$t->marketDevice = new \selling\MarketDeviceUi()->getMark($data->e, $data->eUserOnline, $data->marketDeviceVersion, $data->terminalCharge);

	$t->selected = 'devices';
	$t->title = s("Postes de caisse");

	echo '<h2>'.s("Postes de caisse").'</h2>';

	echo '<div class="util-block-info">';
		echo '<p>'.s("Un poste de caisse est un téléphone, une tablette ou un ordinateur sur lequel un vendeur a chargé la caisse. Il peut vendre même sans réseau et envoie ses ventes dès que le réseau revient.").'</p>';
		echo '<p>'.s("Un marché accepte jusqu'à {value} postes de caisse ouverts en même temps. Chaque vendeur ferme son poste de caisse en fin de marché, une fois ses ventes envoyées.", \selling\SellingSetting::MARKET_DEVICE_OPEN).'</p>';
	echo '</div>';

	if($data->e['marketDevices'] > 0 or $data->e['marketDevicesSetAsideWithoutDevice'] > 0) {
		echo new \selling\MarketDeviceUi()->getSection($data->e, $data->cMarketDeviceOpen, $data->cMarketDeviceSetAside, $data->cMarketDeviceEnded, $data->ended, $data->cardsToVerify);
	} else {
		echo \main\DesignUi::getBlockEmpty(s("Aucun poste de caisse n'a encore été ouvert sur ce marché"), s("Un vendeur ouvre un poste de caisse en chargeant la caisse sur son appareil."));
	}

});

new AdaptativeView('sendTicket', function($data, PanelTemplate $t) {

	return new \selling\MarketUi()->getTicketForm($data->e);

});

new JsonView('doCloseTicket', function($data, AjaxTemplate $t) {
	$t->js()->eval('Market.printTicket("/selling/market:printTicket?id='.$data->e['id'].'")');
});

new HtmlView('printTicket', function($data, PdfTemplate $t) {

	$t->title = s("Ticket de caisse");

	echo new \selling\MarketUi()->getTicketPrint($data->eSale, $data->size, $data->isDuplicate);

});

new HtmlView('pdf', function($data, PdfTemplate $t) {

	echo new \selling\MarketUi()->getTicketContent($data->eSale, $data->size, $data->isDuplicate);

});

new AdaptativeView('sales', function($data, AjaxTemplate $t) {

	$t->qs('#market-sales-'.$data->e['id'])->outerHtml(new \selling\MarketUi()->getSales($data->e, $data->ccSale, $data->eSaleSelected, $data->salesFound, $data->menu, $data->eUserOnline));
	$t->qs('#market-sales-count-'.$data->e['id'])->outerHtml(new \selling\MarketUi()->getSalesCount($data->e, $data->nSale));

	// Une vente reçue d'un appareil change ce que l'en-tête et son menu comptent et retire l'annulation de l'accueil, qu'un
	// rechargement montrerait : la liste relue les remet d'accord avec lui
	$t->qs('#market-top-sales-'.$data->e['id'])->innerHtml($data->e['marketSales'])->setAttribute('data-count', $data->e['marketSales']);
	$t->qs('#market-menu-sales-'.$data->e['id'])->innerHtml($data->e['marketSales'])->setAttribute('data-count', $data->e['marketSales']);
	$t->qs('#market-device-cancel')->outerHtml(new \selling\MarketDeviceUi()->getMarketCancel($data->e, $data->ccSale, $data->cMarketDevice, $data->cUserMarketDevice));

});

new AdaptativeView('close', function($data, PanelTemplate $t) {

	$pointing = ($data->closing === NULL) ? '' : \payment\TerminalUi::getClosing($data->e, $data->closing, $data->canConnect);

	return new \selling\MarketUi()->close($data->e, $data->cSaleUnfinished, $data->priceIncludingVat, $data->marketSales, $data->averageBasket, $pointing, $data->integration, $data->cMarketDevice, $data->cUserMarketDevice, $data->cardsToVerify, $data->hasCorrectionRefused, $data->setAsideUnreadable, $data->cMarketDeviceDraftSilent, $data->cMarketDeviceDraftHeld);

});

new AdaptativeView('doPoint', function($data, AjaxTemplate $t) {

	$t->qs('#market-close-pointing')->outerHtml(\payment\TerminalUi::getClosing($data->e, $data->closing, $data->canConnect));

});

new AdaptativeView('doPointAfterPaid', function($data, AjaxTemplate $t) {

	foreach($data->cSaleFound as $eSale) {

		$t->qs('#market-sale-'.$eSale['id'].'-price')->outerHtml(new \selling\MarketUi()->getListPrice($eSale, TRUE));

		foreach($eSale['cPayment'] as $ePayment) {

			if($ePayment['method']['fqn'] === \payment\MethodLib::SUMUP_CARD) {
				$t->qs('#market-payment-'.$ePayment['id'].'-method')->innerHtml(new \selling\MarketUi()->getPaymentMethod($ePayment, TRUE));
			}

		}

	}

});

new AdaptativeView(['doUpdateTerminalMethod', 'doAttachGap'], function($data, AjaxTemplate $t) {

	$t->qs('#market-close-summary')->outerHtml(new \selling\MarketUi()->getCloseSummary($data->e));
	$t->qs('#market-close-pointing')->outerHtml(\payment\TerminalUi::getClosing($data->e, $data->closing, $data->canConnect));

});

?>
