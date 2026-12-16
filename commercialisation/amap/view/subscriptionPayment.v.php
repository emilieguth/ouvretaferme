<?php
new AdaptativeView('/ferme/{id}/cagnottes-adherents', function($data, AmapTemplate $t) {

	$t->title = s("Les cagnottes de {value}", $data->eStructure['name']);

	$t->nav = 'amap-producer';
	$t->subNav = 'wallet';

	// Le titre est le nom du menu Producteurs, dont Cagnottes est une page : la page ouverte se lit
	// dans les onglets de tête.
	$t->mainTitle = \main\DesignUi::getPageHeader(s("Producteurs"), tools: \amap\HelpUi::getButton('producers-wallets', $data->help), level: $t->getTitleLevel());

	echo new \amap\SubscriptionPaymentUi()->getForAmap($data->eStructure, $data->cProducer, $data->counts, $data->retired);

});

new AdaptativeView('/ferme/{id}/amap/{amap}/reglements/echeances/{date}', function($data, StructureTemplate $t) {

	$t->title = $data->eProducer['amap']['name'];

	$t->nav = 'selling';
	$t->subNav = 'amap';

	$t->mainTitle = \amap\HeaderUi::getAmap($data->eStructure, $data->eProducer, $data->cProducer, $data->canCreateAmap, 'producer-payments', $data->help);

	echo \amap\HeaderUi::getAmapTabs($data->eStructure, $data->eProducer, 'payment');

	echo new \amap\SubscriptionPaymentUi()->getDate($data->eStructure, $data->eProducer, $data->date, $data->cSubscriptionPayment, $data->figures, $data->dates, $data->cMethod, $data->eMethod, $data->count);

});

new AdaptativeView('payCollection', function($data, PanelTemplate $t) {
	return new \amap\SubscriptionPaymentUi()->payCollection($data->date, $data->withYear, $data->c, $data->cMethod, $data->eMethodDefault, $data->amount, $data->paidAt);
});

/**
 * Un geste sur un rang du tableau Échéances ne renvoie que ce rang, à sa place, le titre de sa date,
 * dont le total et le retard suivent, et le groupe « Chèques à remettre », qu'une échéance au chèque change. La barre de sélection recompte : la case d'un rang réglé part.
 */
new AdaptativeView('doRow', function($data, AjaxTemplate $t) {

	$ui = new \amap\SubscriptionPaymentUi();

	$t->qs('#'.\amap\SubscriptionPaymentUi::getScheduledRowId($data->eSubscriptionPayment))->innerHtml($ui->getScheduledCells($data->eStructure, $data->eProducer, $data->group, $data->eSubscriptionPayment));
	$t->qs('#'.\amap\SubscriptionPaymentUi::getScheduledTitleId($data->group['date']))->outerHtml($ui->getScheduledTitle($data->eStructure, $data->eProducer, $data->group, $data->dates));

	// Le groupe « Chèques à remettre » se redessine entier sous la tête du tableau, où il peut paraître ou partir.
	$t->qs('#amap-payment-checks')->remove();
	$t->qsa('.amap-payment-schedule > [data-checks], .amap-payment-schedule > [data-fold="checks"]')->remove();
	foreach(array_reverse($ui->getChecksNodes($data->eStructure, $data->eProducer, $data->checks)) as $node) {
		$t->qs('#amap-payment-schedule-head')->insertAdjacentHtml('afterend', $node);
	}

	$t->js()->eval('AmapSubscriptionPayment.changeSelection()');

});

new HtmlView('getPdf', function($data, PdfTemplate $t) {

	$t->title = \amap\PdfUi::getPointageFilename($data->date);

	echo new \amap\PdfUi()->getPointage($data->eProducer, $data->date, $data->withYear, $data->cSubscriptionPaymentPaid, $data->cSubscriptionPaymentDue, $data->figures, $data->today, $data->eMethod);

});

new AdaptativeView('history', function($data, PanelTemplate $t) {
	return new \amap\PaymentHistoryUi()->getPanel($data->e, $data->eCustomer, $data->history);
});
?>
