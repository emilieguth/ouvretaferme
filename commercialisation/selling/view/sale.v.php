<?php
new AdaptativeView('salePanel', function($data, PanelTemplate $t) {

		$h = '';

		$h .= new \selling\SaleUi()->getContent($data->e, $data->ccPdf, $data->cHistory);
		$h .= new \selling\ItemUi()->getBySale($data->e, $data->cItem, cSubscription: $data->cSubscription);
		$h .= new \selling\SaleUi()->getMarket($data->eStructure, $data->ccSaleMarket, $data->cPaymentMethod);
		$h .= new \selling\HistoryUi()->getList($data->e, $data->cHistory);

		return new \Panel(
			id: 'panel-sale',
			title: \selling\SaleUi::getName($data->e),
			body: $h,
			close: 'reload'
		);

});

new AdaptativeView('salePlain', function($data, StructureTemplate $t) {

	$t->title = \selling\SaleUi::getName($data->e);

	$t->nav = 'selling';
	$t->subNav = 'sale';

	$t->mainTitle = new \selling\SaleUi()->getHeader($data->e);

	echo new \selling\SaleUi()->getContent($data->e, $data->ccPdf, $data->cHistory);
	echo new \payment\LinkUi()->getList($data->e);
	echo new \selling\ItemUi()->getBySale($data->e, $data->cItem, cSubscription: $data->cSubscription);
	echo new \selling\SaleUi()->getMarket($data->eStructure, $data->ccSaleMarket, $data->cPaymentMethod);
	echo new \selling\HistoryUi()->getList($data->e, $data->cHistory);

});

// La vente d'une place, que le réseau ouvre pour vérifier un paiement : ni roue, ni articles, ni avoir, la vente
// étant fabriquée par l'inscription (`DateEnrollmentSaleLib`), qui compare son total au prix de la ligne, et son
// article n'ayant pas de produit qu'un avoir reprendrait.
new AdaptativeView('saleCommunity', function($data, CommunityCommonTemplate $t) {

	$t->tab = 'learning';
	$t->title = \selling\SaleUi::getName($data->e);

	$t->mainTitle = \main\DesignUi::getPageHeader(\selling\SaleUi::getName($data->e), state: \selling\SaleUi::getStatusBadge($data->e));

	echo new \payment\DateEnrollmentSaleUi()->getSalePresentation($data->e, $data->e['eDateEnrollmentSale']);
	echo new \selling\SaleUi()->getSummary($data->e);
	echo new \selling\HistoryUi()->getList($data->e, $data->cHistory);

});

new AdaptativeView('salePreparing', function($data, StructureTemplate $t) {

	$t->title = \selling\SaleUi::getName($data->e);

	$t->nav = 'selling';
	$t->subNav = 'sale';

	$t->template .= ' structure-preparing';

	$t->mainTitle = new \selling\PreparationUi()->getHeader($data->e, $data->preparing);

	echo new \selling\SaleUi()->getHeader($data->e);
	echo new \selling\SaleUi()->getPresentation($data->e, $data->ccPdf);
	echo new \selling\PreparationUi()->getSummary($data->e, $data->cItem, $data->preparing);
	echo new \selling\ItemUi()->getBySale($data->e, $data->cItem, isPreparing: $data->e['preparationStatus'] === \selling\Sale::CONFIRMED, cSubscription: $data->cSubscription);
	echo new \selling\SaleUi()->getMarket($data->eStructure, $data->ccSaleMarket, $data->cPaymentMethod);
	echo new \selling\HistoryUi()->getList($data->e, $data->cHistory);

});

new AdaptativeView('generateOrderForm', function($data, PanelTemplate $t) {
	return new \selling\PdfUi()->createOrderForm($data->e);
});

new AdaptativeView('generateDeliveryNote', function($data, PanelTemplate $t) {
	return new \selling\PdfUi()->createDeliveryNote($data->e);
});

new AdaptativeView('doGenerateDocument', function($data, AjaxTemplate $t) {

	$actions = '<div class="mt-1">';
		$actions .= '<a href="'.\selling\PdfUi::url($data->ePdf).'" data-ajax-download data-waiter class="btn btn-transparent">'.s("Télécharger").'</a>';
		if($data->ePdf->acceptSend()) {
			$actions .= ' <a data-ajax="/selling/sale:doSendDocument" post-id="'.$data->e['id'].'" post-type="'.$data->ePdf['type'].'" class="btn btn-transparent" data-confirm="'.s("Confirmer l'envoi du document au client par e-mail ?").'">'.\Asset::icon('send').' '.s("Envoyer au client par e-mail").'</a>';
		}
	$actions .= '</div>';

	$t->ajaxReload();
	$t->js()->success('selling', 'Sale::pdfCreated', [
		'type' => $data->ePdf['type'],
		'actions' => $actions
	]);

});

new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \selling\SaleUi()->create($data->e);
});

new AdaptativeView('createComposition', function($data, PanelTemplate $t) {
	return new \selling\CompositionUi()->createByCatalog($data->eCatalog, $data->cProductBasket);
});

new AdaptativeView('createCollection', function($data, PanelTemplate $t) {
	return new \selling\SaleUi()->createCollection($data->e, $data->cCustomerGroup);
});

new AdaptativeView('getBasketReplacement', function($data, AjaxTemplate $t) {
	$t->qs('#sale-basket-replacement')->outerHtml(new \selling\SaleUi()->getBasketReplacement(new \util\FormUi(), $data->replacement, $data->date, $data->customers, $data->checked));
});

new AdaptativeView('getCompositionDate', function($data, AjaxTemplate $t) {

	$t->qs('[data-composition-restart]')->innerHtml(new \selling\CompositionUi()->getRestartList($data->e));

	$returns = $data->e['compositionReturns'];

	// La grille se rend deux fois, pour les produits déjà composés puis pour tous. Sans composition d'avant la date,
	// les cases se vident et la colonne reste, prête pour une autre date
	$t->qsa('[data-returns-dates]')->innerHtml($returns === [] ? '' : \selling\ItemUi::getReturnDates(first($returns)['dates']));

	foreach($data->e['cProduct'] as $eProduct) {

		$t->qsa('[data-returns="'.$eProduct['id'].'"]')->innerHtml($returns === [] ? '' : \selling\ItemUi::getReturnBoxes($returns[$eProduct['id']]));

		// Le filtre des produits composés et leur rang suivent les cases (`SellingStall.arrange()`)
		$composed = \selling\StallUi::countReturns($data->e, $eProduct);
		if($composed > 0) {
			$t->qs('#stall-card-'.$eProduct['id'])->setAttribute('data-composed', $composed);
		} else {
			$t->qs('#stall-card-'.$eProduct['id'])->removeAttribute('data-composed');
		}

	}

	$t->js()->eval('SellingStall.setComposed('.json_encode(\selling\StallUi::getComposedSuggestion($data->e, $data->e['cProduct'])).')');
	$t->js()->eval('SellingStall.search()');

});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \selling\SaleUi()->update($data->e);
});

new AdaptativeView('updatePayment', function($data, PanelTemplate $t) {
	return new \selling\SaleUi()->updatePayment($data->e, $data->cInvoiceDeposit, $data->paymentNext, $data->paymentSteps, $data->paymentNew, $data->ePassPayment);
});

new AdaptativeView('updateOverpaid', function($data, PanelTemplate $t) {
	return new \payment\OverpaidUi()->update($data->e);
});

new AdaptativeView('updatePaymentStatusCollection', function($data, PanelTemplate $t) {
	return \payment\PaymentTransactionUi::updatePaymentStatusCollection($data->c);
});

new AdaptativeView('duplicate', function($data, PanelTemplate $t) {
	return new \selling\SaleUi()->duplicate($data->e);
});

new AdaptativeView('creditNote', function($data, PanelTemplate $t) {
	return new \selling\SaleUi()->creditNote($data->e, $data->eTransaction, $data->ePaymentStripe);
});

new AdaptativeView('updateShop', function($data, PanelTemplate $t) {
	return new \selling\SaleUi()->updateShop($data->e);
});

new AdaptativeView('updateCustomer', function($data, PanelTemplate $t) {
	return new \selling\SaleUi()->updateCustomer($data->e);
});

new AdaptativeView('updateDiscount', function($data, PanelTemplate $t) {
	return new \selling\SaleUi()->updateDiscount($data->e);
});

new HtmlView('getExport', function($data, PdfTemplate $t) {

	$t->title = new \selling\PdfUi()->getSalesTitle($data->c);

	echo new \selling\PdfUi()->getSales($data->eStructure, $data->c, $data->cItem, $data->template);

});
?>
