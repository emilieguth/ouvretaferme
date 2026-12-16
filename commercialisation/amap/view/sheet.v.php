<?php
/**
 * La même feuille pour ses deux portes. Le bureau la lit dans le menu de son collectif, sous
 * Distributions ; le producteur dans ses ventes, sous AMAP.
 */
new AdaptativeView('get', function($data, DynamicTemplate $t) {

	$t->title = s("Feuille de distribution · {value}", \amap\DistributionUi::getDistributionTitle($data->eDistribution));

	if($t instanceof AmapTemplate) {
		$t->nav = 'amap-distribution';
		$t->subNav = 'distribution';
	} else {
		$t->nav = 'selling';
		$t->subNav = 'amap';
	}

	$ui = new \amap\SheetUi();

	$t->mainTitle = $ui->getHeader($data->eDistribution, $data->eProducer, $data->cProducerServing, level: $t->getTitleLevel(), help: $data->help);

	echo $ui->getCanceled($data->eDistribution, $data->eProducer);
	echo $ui->get($data->eDistribution, $data->cProducer, $data->eProducer, $data->gestures);

});

new HtmlView('getPdf', function($data, PdfTemplate $t) {

	$t->title = \amap\SheetUi::getPdfFilename($data->eDistribution, $data->eProducerSelected, $data->signing);

	if($data->signing) {
		echo new \amap\SheetUi()->getPdfSigning($data->eDistribution);
	} else {
		echo new \amap\SheetUi()->getPdf($data->eDistribution, $data->cProducer, $data->eProducer, $data->eProducerSelected);
	}

});

new AdaptativeView('credit', function($data, PanelTemplate $t) {
	return new \amap\WalletUi()->credit($data->eProducerRow, $data->eCustomer, $data->eWallet, \amap\SheetUi::getRowInput($data->eDistribution, $data->eProducerRow, $data->eSubscription, $data->origin === 'producer'));
});

/**
 * Chaque geste ne renvoie que les rangs qu'il a changés, à leur place : un émargement le sien, un
 * règlement ou un crédit tous ceux de l'adhérent chez ce producteur, qui partagent sa vente ou sa
 * cagnotte. Le crédit arrive d'un panneau, que la réponse referme.
 */
new AdaptativeView('doRows', function($data, AjaxTemplate $t) {

	foreach($data->cSubscriptionChanged as $eSubscription) {
		$t->qs('#'.\amap\SheetUi::getRowId($eSubscription))->outerHtml(\amap\SheetUi::getRow($data->eDistribution, $data->eProducerRow, $eSubscription, $data->origin === 'producer', $data->gestures));
	}

	if($data->panel !== NULL) {
		$t->js()->closePanel($data->panel);
	}

	if($data->success !== NULL) {
		$t->js()->success('amap', ...$data->success);
	}

});
?>
