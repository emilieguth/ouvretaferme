<?php
new AdaptativeView('/ferme/{id}/cagnottes', function($data, StructureTemplate $t) {

	$t->title = s("Cagnottes de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlSellingCustomersWallet($data->eStructure);

	$t->nav = 'selling';
	$t->subNav = $data->eStructure->conf(\structure\Feature::class)['wallet'] ? 'wallet' : 'customer';
	// Hors du menu Commercialisation, les cagnottes s'ouvrent de la liste des clients : l'entrée Clients ramène à elle.
	$t->subNavTarget = $data->eStructure->conf(\structure\Feature::class)['wallet'] ? $t->canonical : \structure\StructureUi::urlSellingCustomersAll($data->eStructure);

	if($data->eStructure->conf(\structure\Feature::class)['wallet']) {

		// Sans cagnotte ouverte, l'affiche de la page porte seule le geste d'en activer une.
		if($data->eStructure->conf(\structure\Feature::class)['hasWallet']) {

			$uiWallet = new \payment\WalletUi();

			$t->mainTitle = \main\DesignUi::getPageHeader(
				s("Cagnottes"),
				tools: $uiWallet->getTools(),
				create: $uiWallet->getCreate($data->eStructure),
				settings: $uiWallet->getSettings($data->eStructure)
			);

		} else {
			$t->mainTitle = \main\DesignUi::getPageHeader(s("Cagnottes"));
		}

	} else {
		$t->mainTitle = \selling\HeaderUi::getCustomers($data->eStructure, \structure\Member::WALLET);
	}

	if($data->eStructure->conf(\structure\Feature::class)['hasWallet'] === FALSE) {

		echo new \structure\TipUi()->getTip($data->eStructure, 'selling-wallet', closable: FALSE);

	} else {

		echo new \payment\WalletUi()->getSearch($data->search);
		echo new \payment\WalletUi()->getList($data->cCustomer, $data->search);

	}


});
?>
