<?php
new AdaptativeView('/paiement', function($data, BaseTemplate $t) {

	if($data->eDateEnrollmentSale->notEmpty()) {
		$t->title = s("Votre paiement sur {siteName}");
		$t->header = new \payment\DateEnrollmentSaleUi()->getPublic($data->eLink, $data->eDateEnrollmentSale, $data->eCommunity);
		return;
	}

	switch($data->eLink['source']) {

		case \payment\Link::INVOICE :
			$eElement = $data->eLink['invoice'];
			$name = \selling\InvoiceUi::getName($eElement);
			$title = s("Récapitulatif de votre facture");
			break;

		case \payment\Link::SALE :
			$eElement = $data->eLink['sale'];
			$name = s("Commande n°{value}", $eElement['document']);
			$title = s("Récapitulatif de votre paiement");
			break;

		case \payment\Link::WALLET :
			$eElement = $data->eLink['customer'];
			$name = s("Créditer votre cagnotte");
			$title = s("Récapitulatif de votre paiement");
			break;

	}

	$h = '<div class="text-center">';
		$h .= '<br/><br/>';
		$h .= '<h2 class="color-success">'.Asset::icon('check-lg').' '.s("Votre paiement a bien été enregistré !").'</h2>';
		$h .= '<a href="/" class="btn btn-primary btn-lg mt-1">'.s("Retourner sur la page d'accueil").'</a>';
		$h .= '<br/><br/><br/>';

		$h .= '<h4>';
			$h .= $title;
		$h .= '</h4>';
		$h .= '<div class="util-block stick-xs" style="max-width: 600px; margin: auto;">';

		$h .= '<dl class="util-presentation util-presentation-1" style="grid-template-columns: auto auto">';

			$h .= '<dt class="text-end">'.s("Producteur").'</dt>';
			$h .= '<dd class="text-start">'.encode($eElement['structure']['name']).'</dd>';

			$h .= '<dt class="text-end">'.s("Objet du règlement").'</dt>';
			$h .= '<dd class="text-start">'.$name.'</dd>';

			$h .= '<dt class="text-end">'.s("Montant réglé ce jour").'</dt>';
			$h .= '<dd class="text-start">'.\util\TextUi::money($data->eLink['amountIncludingVat']).'</dd>';

			$h .= '<dt class="text-end">'.s("Mode de règlement").'</dt>';
			$h .= '<dd class="text-start">'.s("Carte bancaire").'</dd>';

		$h .= '</dl>';


		$h .= '</div>';
	$h .= '</div>';

	$t->title = s("Votre paiement sur {siteName}");
	$t->header = $h;

});
