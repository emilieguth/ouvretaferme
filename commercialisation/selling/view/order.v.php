<?php
new AdaptativeView('/commandes/particuliers', function($data, BaseTemplate $t) {

	$t->title = s("Toutes mes commandes");

	echo new \selling\OrderUi()->getSales($data->cSale, \selling\Customer::PRIVATE, $data->sellerTypes);

});

new AdaptativeView('/factures/particuliers', function($data, BaseTemplate $t) {

	$t->title = s("Mes factures");

	echo new \selling\OrderUi()->getInvoices($data->cInvoice, \selling\Customer::PRIVATE, $data->sellerTypes);

});

new AdaptativeView('/commandes/professionnels/{structure}', function($data, BaseTemplate $t) {

	$t->title = s("Mes commandes");
	$t->header = new \selling\OrderUi()->getStructureHeader($data->eCustomer['structure'], $data->eCustomer);

	echo new \selling\OrderUi()->getForPro($data->eCustomer, $data->cSale, $data->cInvoice);

});

new AdaptativeView('/commande/{id}', function($data, BaseTemplate $t) {

	$t->title = \selling\OrderUi::getName($data->e, $data->ePass);

	// Un membre de la structure ouvre aussi la commande (`Sale::canAccess()`) : la page ne lui parle pas comme au client,
	// et le retour vers les commandes du client, qui sont celles du compte connecté, ne lui sert pas
	$own = $data->e->canCustomer();

	if($own) {
		$back = match($data->e['customer']['type']) {
			\selling\Customer::PRO => '<a href="/commandes/professionnels/'.$data->eStructure['id'].'" class="btn btn-outline-primary">'.\Asset::icon('chevron-left').' '.s("Toutes les commandes").'</a>',
			\selling\Customer::PRIVATE => '<a href="/commandes/particuliers" class="btn btn-outline-primary">'.\Asset::icon('chevron-left').' '.s("Toutes mes commandes").'</a>'
		};
	} else {
		$back = '';
	}

	$t->header = new \selling\OrderUi()->getStructureHeader($data->eStructure, $data->e['customer'], $back);

	echo new \selling\OrderUi()->displaySale($data->e, $own, $data->ePass, $data->ePassDelivery, $data->ePassCredited);

	if($data->ePass->notEmpty()) {

		echo new \pass\PassUi()->getCustomerContact($data->ePass, $own);

		// Ce qu'il doit et quand, avant de confier sa carte
		if($data->ePass['cPayment']->notEmpty()) {

			echo \main\DesignUi::getTitle('h3', s("Échéances"));

			echo new \pass\PassUi()->getCustomerPayments($data->ePass, $own);

		}

		echo new \pass\SubscribeUi()->getCardEntry($data->ePass, $own);

		echo \main\DesignUi::getTitle('h3', s("Livraisons"));

		echo new \pass\PassUi()->getDeliveries($data->ePass, $data->calendar, canWrite: FALSE, customer: TRUE);

		echo '<br/>';

	}

	if($data->cItem->empty()) {
		echo \main\DesignUi::getBlockEmpty(s("Il n'y a aucun article dans cette commande"));
	} else {

		echo \main\DesignUi::getTitle('h3', $data->e->isCreditNote() ? s("Articles") : s("Articles commandés"));

		echo new \selling\OrderUi()->getItemsBySale($data->e, $data->cItem, cSubscription: $data->cSubscription);
	}

});

?>
