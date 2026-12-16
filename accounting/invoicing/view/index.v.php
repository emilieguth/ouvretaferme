<?php
new AdaptativeView('/@/facturation-electronique/achats/', function($data, StructureTemplate $t) {

	$t->nav = 'invoicing';
	$t->subNav = 'buy';

	$t->title = s("Les factures d'achat de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlInvoicingBuy($data->eStructure);

	$omnibox = $data->isInvoicingEmpty ? '' : new \invoicing\InvoicingUi()->getOmnibox($data->search, $data->addressValues, $data->searchCriteria, $data->nInvoicing);

	$t->mainTitle = new \invoicing\InvoicingUi()->getListTitle(\invoicing\Invoicing::IN, $omnibox);

	echo new \invoicing\InvoicingUi()->getListHeader($data->eStructure, $data->address, $data->synchronization);

	if($data->isInvoicingEmpty) {

		$start = '<p>'.s("Lorsqu'une facture électronique vous est transmise sur la plateforme agréée {superpdp} par un de vos fournisseurs, vous la retrouverez cette page et pourrez indiquer à votre fournisseur que vous l'avez réglée.", ['superpdp' => \invoicing\PlatformUi::name()]).'</p>';
		// Sans adresse valide, le bloc de `noAddress()` qui suit dit comment la créer, ou où lire pourquoi elle est en erreur.
		if($data->address !== NULL) {
			$start .= '<p>'.s("Pour rappel, voici votre adresse de facturation électronique à communiquer à vos fournisseurs :").'</p>';
			$start .= \invoicing\PlatformUi::getAddressForCopy($data->address);
		}

		echo \main\DesignUi::getStartPoster(
			title: s("Vos factures électroniques d'achat sur {siteName}"),
			content: $start
		);

	}

	echo \invoicing\PlatformUi::noAddress($data->address, $data->isInvoicingEmpty, $data->hasRefusedAddress);

	echo new \invoicing\InvoicingUi()->getFigures($data->eStructure, \invoicing\Invoicing::IN, $data->figures, $data->search->get('state'));

	if($data->cInvoicing->empty()) {

		if($data->isInvoicingEmpty) {

			echo '<div class="util-block-info">';
				echo '<p>';
					echo s("Vous n'avez reçu aucune facture électronique à ce jour.<br/>Si vous pensez avoir reçu une facture très récemment, vous pouvez relancer manuellement la mise à jour de vos factures.", \invoicing\PlatformUi::name());
				echo '</p>';

			echo '</div>';

			return;

		}

		echo \main\DesignUi::getBlockEmpty(s("Aucune facture ne correspond à vos critères de recherche"), '<a href="'.LIME_REQUEST_PATH.'">'.s("Réinitialiser la recherche").'</a>');
		return;

	}

	echo new \invoicing\InvoicingUi()->getList($data->eStructure, $data->search->get('direction'), $data->cInvoicing, $data->nInvoicing, $data->page);


});


new AdaptativeView('/@/facturation-electronique/ventes/', function($data, StructureTemplate $t) {

	$t->nav = 'invoicing';
	$t->subNav = 'sell';

	$t->title = s("Les factures de vente de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlInvoicingSell($data->eStructure);

	$omnibox = $data->isInvoicingEmpty ? '' : new \invoicing\InvoicingUi()->getOmnibox($data->search, $data->addressValues, $data->searchCriteria, $data->nInvoicing);

	$t->mainTitle = new \invoicing\InvoicingUi()->getListTitle(\invoicing\Invoicing::OUT, $omnibox);

	echo new \invoicing\InvoicingUi()->getListHeader($data->eStructure, $data->address, $data->synchronization, $data->nCashedWaitingConnection, $data->nCashedRetrying);

	if($data->isInvoicingEmpty) {

		$start = '<p>'.s("Vous retrouvez sur cette page toutes vos factures de vente déposées sur la plateforme agréée {superpdp} avec votre adresse de facturation électronique.", ['superpdp' => \invoicing\PlatformUi::name()]).'</p>';

		$start .= '<h3>'.s("Comment envoyer une facture électronique à un client ?").'</h3>';

		$start .= '<ol>';
			$start .= '<li><a href="'.\structure\StructureUi::urlSellingSalesAll($data->eStructure).'">'.s("Créez une vente pour votre client professionnel").'</a></li>';
			$start .= '<li><a href="'.\structure\StructureUi::urlSellingInvoices($data->eStructure).'">'.s("Générez la facture pour cette vente").'</a></li>';
			$start .= '<li>'.s("Envoyez la facture sur la plateforme agréée depuis la page de facturation").'</li>';
		$start .= '</ol>';

		$start .= '<p>'.s("Pour rappel, vous devez disposer de <mark>l'adresse de facturation électronique de votre client</mark> pour lui envoyer une facture électronique !", ['mark' => '<b class="util-mark">']).'</p>';

		echo \main\DesignUi::getStartPoster(
			title: s("Vos factures électroniques de vente sur {siteName}"),
			word: s("factures"),
			content: $start,
			buttons: '<a href="'.\structure\StructureUi::urlSellingSales($data->eStructure).'" class="btn btn-primary">'.s("Mes ventes").'</a><a href="'.\structure\StructureUi::urlSellingInvoices($data->eStructure).'" class="btn btn-outline-primary">'.s("Mes factures").'</a>'
		);

	}

	echo \invoicing\PlatformUi::noAddress($data->address, $data->isInvoicingEmpty, $data->hasRefusedAddress);

	echo new \invoicing\InvoicingUi()->getFigures($data->eStructure, \invoicing\Invoicing::OUT, $data->figures, $data->search->get('state'));

	if($data->cInvoicing->empty()) {

		if($data->isInvoicingEmpty) {

			echo '<div class="util-block-info">';
				echo '<p>';
					echo s("À ce jour, vous n'avez pas envoyé de facture électronique à un client depuis cette adresse.<br/>Si vous avez envoyé une facture très récemment, vous pouvez relancer manuellement la mise à jour de vos factures.");
				echo '</p>';
			echo '</div>';

			return;

		}

		echo \main\DesignUi::getBlockEmpty(s("Aucune facture ne correspond à vos critères de recherche"), '<a href="'.LIME_REQUEST_PATH.'">'.s("Réinitialiser la recherche").'</a>');
		return;
	}

	echo new \invoicing\InvoicingUi()->getList($data->eStructure, $data->search->get('direction'), $data->cInvoicing, $data->nInvoicing, $data->page);

});

