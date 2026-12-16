<?php

new AdaptativeView('noPreaccounting', function($data, StructureTemplate $t) {

	new \preaccounting\PreaccountingUi()->setPreaccountingMeta($t, $data->eStructure);

	$start = '<p>'.s("À ce jour, vous n'avez pas encore utilisé le module de vente, la précomptabilité n'est donc pas encore disponible.").'</p>';

	echo \main\DesignUi::getStartPoster(
		title: s("Préparer vos données de vente pour la comptabilité"),
		word: s("données de vente"),
		content: $start,
		buttons: '<a href="'.\structure\StructureUi::urlSellingSales($data->eStructure).'" class="btn btn-primary">'.s("Créer une première vente").'</a>'
	);

});

new AdaptativeView('index', function($data, StructureTemplate $t) {

	new \preaccounting\PreaccountingUi()->setPreaccountingMeta($t, $data->eStructure);

	echo new \preaccounting\PreaccountingUi()->getTimeline($data->months, $data->eStructure['eFinancialYear'], $data->search, $data->tab, $t->canonical);

	echo new \preaccounting\PreaccountingUi()->getCheckSteps(
		$data->eStructure['eFinancialYear'],
		$data->nProductToCheck + $data->nItemToCheck,
		$data->nInvoiceForPaymentToCheck + $data->nSaleForPaymentToCheck,
		$data->cRegisterMissing->count(), $data->tab, 'fec', $t->canonical, $data->search, $data->hasPaymentCheck
	);

	switch($data->tab) {

		case 'product':
			echo '<div data-step="'.$data->tab.'" class="stick-md util-overflow-md">';
				echo new \preaccounting\PreaccountingUi()->products(
					$data->eStructure,
					$data->cProduct,
					$data->cCategories,
					$data->products,
					$data->search,
					$data->nProductToCheck,
					itemData: ['nToCheck' => $data->nItemToCheck, 'cItem' => $data->cItem],
				);
			echo '</div>';
			break;

		case 'payment':
			echo '<div data-step="'.$data->tab.'" class="stick-md util-overflow-md">';
				echo new \preaccounting\PreaccountingUi()->payments($data->eStructure, $data->cInvoiceForPayment, $data->cSaleForPayment, $data->cPaymentMethod, $data->search);
			echo '</div>';
			break;

		case 'export':
			echo new \preaccounting\PreaccountingUi()->export($data->eStructure, $data->operations, $data->nSale, $data->nInvoice, $data->nCash, $data->cInvoice, $data->cWallet, $data->cCashMissingAccount, $data->search);
			break;
	}

});
