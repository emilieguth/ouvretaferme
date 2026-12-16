<?php
new AdaptativeView('sellingSales', function($data, StructureTemplate $t) {

	$t->title = s("Ventes de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlSellingSales($data->eStructure);

	$t->nav = 'selling';
	$t->subNav = 'sale';
	$t->subNavTarget = $t->canonical;

	// Un document en attente d'import se lit au-dessus de la liste des ventes : sans vente, il la garde quand même.
	// L'écran vide, lui, ne propose pas l'import : on n'importe pas avant sa première vente (décidé le 2026-11-01,
	// redit le 2026-11-11).
	if(
		$data->cSale->getFound() === 0 and
		$data->nDocumentWaiting === 0 and
		$data->type === NULL and
		$data->searched === FALSE and
		$data->search->empty()
	) {

		$t->mainTitle = \main\DesignUi::getPageHeader(s("Ventes"));

		$canStart = (
			$data->eStructure->isVerifiedCountry() and
			$data->eStructure->isVatAccountingConfigured() and
			new \selling\Sale(['structure' => $data->eStructure])->acceptCreate()
		);

		$start = '<p>'.s("Vous créez ici les ventes de vos clients particuliers et professionnels, et vous éditez leurs devis, bons de livraison et factures au format PDF.").'</p>';
		$start .= '<ul>';
			$start .= '<li>'.s("Référencez <link>votre gamme de produits</link>", ['link' => '<a href="'.\structure\StructureUi::urlSellingProducts($data->eStructure).'">']).'</li>';
			$start .= '<li>'.s("Créez les ventes de vos <link>clients particuliers et professionnels</link>", ['link' => '<a href="'.\structure\StructureUi::urlSellingCustomers($data->eStructure).'">']).'</li>';
			$start .= '<li>'.s("Éditez vos devis, bons de livraisons et factures au format PDF").'</li>';
			$start .= '<li>'.s("Ouvrez <link>des boutiques en ligne</link> avec en option le paiement par carte bancaire", ['link' => '<a href="'.\structure\StructureUi::urlSellingShop($data->eStructure).'">']).'</li>';
			$start .= '<li>'.s("Analysez vos ventes avec graphiques et statistiques").'</li>';
		$start .= '</ul>';

		echo \main\DesignUi::getStartPoster(
			title: s("Gérez vos ventes avec {siteName}"),
			word: s("ventes"),
			content: $start,
			buttons: $canStart ? '<a href="/selling/sale:create?structure='.$data->eStructure['id'].'" class="btn btn-xl btn-primary">'.s("Ajouter une première vente").'</a>' : '',
			friend: 'panier',
			pills: [
				['box-seam', s("Produits"), '', 'commercialisation', \structure\StructureUi::urlSellingProducts($data->eStructure)],
				['people', s("Clients"), '', 'commercialisation', \structure\StructureUi::urlSellingCustomers($data->eStructure)],
				['shop', s("Boutiques en ligne"), '', 'commercialisation', \structure\StructureUi::urlSellingShop($data->eStructure)],
			]
		);

		if($data->eStructure->isVerifiedCountry() === FALSE) {

			echo '<br/>';
			echo new \structure\StructureUi()->getLegalForm($data->eStructure, onlyCountry: TRUE);

		} else if($data->eStructure->isVatAccountingConfigured() === FALSE) {

			echo '<br/>';
			echo '<h3>'.s("Informations requises par rapport à la TVA pour votre structure").'</h3>';
			echo new \structure\ConfigurationUi()->updateVat($data->eStructure, new Collection());

		}

	} else {

		$search = new \selling\SaleUi()->getSalesOmnibox($data->eStructure, $data->search, $data->cPaymentMethodSearch, $data->hasContracts, LIME_REQUEST_PATH, $data->cSale->getFound());

		$t->mainTitle = \selling\HeaderUi::getSales($data->eStructure, $data->eStructure->getView('viewSellingSales'), $search);

		if($data->searched === FALSE) {

			echo new \external\DocumentUi()->getLinkToWaiting($data->eStructure, $data->nDocumentWaiting);

			echo new \selling\SaleUi()->getNextSales($data->eStructure, $data->type, $data->nextSales);

			if($data->hasFewSales) {
				echo new \selling\SaleUi()->getWarning(TRUE);
			}

		}

		echo new \selling\SaleUi()->getSalesPageList($data->eStructure, $data->cSale, $data->search, $data->page, $data->type, $data->cPaymentMethod);

	}

});
/**
 * La réponse ciblée d'une vente écrite ou annulée par le champ de saisie (`SellingSaleEntry`, sale.js) : la ligne
 * qui entre ou qui part, à sa place, et les chiffres des prochains jours. Une liste qui change de disposition
 * (colonnes, pages, regroupement), ou une ligne qui ouvrirait un intertitre ou en laisserait un seul, se recharge
 * entière.
 */
new JsonView('entry', function($data, AjaxTemplate $t) {

	$ui = new \selling\SaleUi();
	$layout = $ui->getSalesPageLayout($data->eStructure, $data->cSale, $data->search, $data->page);

	if(\selling\SaleUi::getListSalesSignature($layout) !== GET('layout')) {
		$t->ajaxReload();
		return;
	}

	$list = '#sale-list[data-structure="'.$data->eStructure['id'].'"]';
	$row = fn(int $id) => $list.' tr[data-sale="'.$id.'"]';

	$change = $data->change;

	if($change !== NULL) {

		$eSaleInserted = $change['eSale'];

		// Regroupée, la liste ne se touche par lignes que si chaque intertitre garde les siennes : celui de la ligne
		// qui part doit en porter encore une, et la ligne qui entre doit en rejoindre un, celui d'une voisine.
		$getGroup = fn(\selling\Sale $eSale) => \selling\SaleUi::getListSalesGroup($eSale, $layout['group']);

		if($layout['hasGroup'] and $change['removed'] !== NULL) {

			$groupRemoved = $change['eSaleRemoved']->notEmpty() ? $getGroup($change['eSaleRemoved']) : $data->groupRemoved;

			if($data->cSale->contains(fn(\selling\Sale $eSale) => $getGroup($eSale) === $groupRemoved) === FALSE) {
				$t->ajaxReload();
				return;
			}

		}

		if($eSaleInserted->notEmpty()) {

			$sameGroup = fn(?int $id) => (
				$id !== NULL and
				($layout['hasGroup'] === FALSE or $getGroup($data->cSale->findById($id)) === $getGroup($eSaleInserted))
			);

			if($sameGroup($change['previous'])) {
				$t->qs($row($change['previous']))->insertAdjacentHtml('afterend', $ui->getListSalesRow($eSaleInserted, $layout));
			} else if($sameGroup($change['next'])) {
				$t->qs($row($change['next']))->insertAdjacentHtml('beforebegin', $ui->getListSalesRow($eSaleInserted, $layout));
			} else {
				$t->ajaxReload();
				return;
			}

		}

		if($change['removed'] !== NULL) {
			$t->qs($row($change['removed']))->remove();
		}

	}

	if($data->searched === FALSE) {

		if(GET('next', 'bool')) {
			$t->qs('#sale-next')->outerHtml($ui->getNextSales($data->eStructure, $data->type, $data->nextSales));
		} else if($data->nextSales !== []) {
			$t->ajaxReload();
		}

	}

});
new AdaptativeView('sellingPurchases', function($data, StructureTemplate $t) {

	$t->title = s("Achats de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlSellingPurchases($data->eStructure);

	$t->nav = 'selling';
	$t->subNav = 'sale';
	$t->subNavTarget = $t->canonical;

	$search = new \selling\SaleUi()->getPurchasesOmnibox($data->eStructure, $data->search, LIME_REQUEST_PATH, $data->cSale->getFound());

	$t->mainTitle = \selling\HeaderUi::getSales($data->eStructure, $data->eStructure->getView('viewSellingSales'), $search);

	echo new \selling\SaleUi()->getListPurchases($data->eStructure, $data->cSale, $data->search, page: $data->page);

});
new AdaptativeView('/ferme/{id}/caisse', function($data, StructureTemplate $t) {

	$t->title = s("Caisse enregistreuse de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlSellingMarket($data->eStructure);

	$t->nav = 'selling';
	$t->subNav = 'market';

	// La recherche suit la liste des marchés, qu'une structure sans pays ni TVA réglés n'a pas.
	$search = ($data->eStructure->isVerifiedCountry() and $data->eStructure->isVatAccountingConfigured()) ?
		new \selling\SaleUi()->getMarketOmnibox($data->eStructure, $data->search, LIME_REQUEST_PATH, $data->cSale->getFound()) :
		'';

	$t->mainTitle = \selling\HeaderUi::getMarket($data->eStructure, $search);

	if(
		$data->tip === NULL and
		$data->cCustomer->empty() and
		$data->cSale->empty()
	) {

		$start = '<p>'.s("La caisse enregistreuse virtuelle proposée par {siteName} vous permet d'enregistrer les ventes que vous réalisez pendant vos marchés avec une tablette ou un téléphone. C'est une solution simple et efficace qui permet de gérer un grand nombre de clients par heure.").'</p>';
		$start .= '<p>'.s("À la fin de chaque marché, vous pouvez importer facilement les règlements que vous avez reçus dans votre <link>cahier de caisse</link> pour vous conformer à vos obligations légales de traçabilité.", ['link' => '<a href="'.\structure\StructureUi::urlCash(eStructure: $data->eStructure).'">']).'</p>';

		echo \main\DesignUi::getStartPoster(
			title: s("Faites vos marchés avec {siteName}"),
			word: s("marchés"),
			content: $start,
			buttons: '<a href="/selling/customer:createCollective?structure='.$data->eStructure['id'].'" class="btn btn-xl btn-primary">'.s("Nouveau point de vente").'</a>'.\learning\HelpUi::getButton(\learning\HelpUi::url('caisse-a-quoi'), size: 'btn-xl'),
			friend: 'etal',
			tools: [
				['phone', s("Votre tablette ou votre téléphone"), s("La caisse tourne sur l'appareil que vous avez déjà, sans matériel à acheter."), 'commercialisation'],
				['shield-check', s("Conformité légale"), s("Conforme à l'article 286 du code général des impôts sur les logiciels de caisse."), 'accounting'],
			],
			toolsLayout: 'cards',
			friendAbove: TRUE
		);

	}

	if($data->eStructure->isVerifiedCountry() and $data->eStructure->isVatAccountingConfigured()) {

		echo new \selling\MarketUi()->getNew($data->eStructure, $data->cSale, $data->cCustomer);

		if($data->terminalPromotion !== NULL) {
			echo \payment\TerminalUi::getPromotion($data->eStructure, $data->terminalPromotion, 'market');
		}

		echo new \selling\SaleUi()->getListSales($data->eStructure, $data->cSale, $data->search, show: ['average', 'market'], hide: ['items'], page: $data->page, group: 'month', cPaymentMethod: new Collection());

		if(
			$data->search->empty() and
			$data->cCustomer->notEmpty() and
			$data->hasFewSales
		) {
			echo new \selling\SaleUi()->getWarning(TRUE);
		}

		if($data->marketOfflineOffer !== []) {
			echo new \selling\MarketUi()->getOfflineOffer($data->eStructure, $data->marketOfflineOffer);
		}

	} else if($data->eStructure->isVerifiedCountry() === FALSE) {

		echo new \structure\StructureUi()->getLegalForm($data->eStructure, onlyCountry: TRUE);

	} else if($data->eStructure->isVatAccountingConfigured() === FALSE) {

		echo '<h3>'.s("Informations requises par rapport à la TVA pour votre structure").'</h3>';
		echo new \structure\ConfigurationUi()->updateVat($data->eStructure, new Collection());

	}

});
new AdaptativeView('sellingCustomers', function($data, StructureTemplate $t) {

	$t->title = s("Clients de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlSellingCustomers($data->eStructure);

	$t->nav = 'selling';
	$t->subNav = 'customer';
	$t->subNavTarget = $t->canonical;

	// L'état actif est le défaut de la liste, pas un filtre choisi : il n'empêche pas l'affiche d'une structure sans client.
	// Une structure dont tous les clients sont désactivés en a, sa liste vide mène vers eux.
	if(
		$data->cCustomer->empty() and
		$data->search->empty(['status']) and
		$data->search->get('status') === \selling\Customer::ACTIVE and
		$data->page === 0 and
		$data->hasInactive === FALSE
	) {

		$t->mainTitle = \main\DesignUi::getPageHeader(s("Clients"));

		$canStart = (
			$data->eStructure->isVerifiedCountry() and
			$data->eStructure->isVatAccountingConfigured() and
			new \selling\Customer(['structure' => $data->eStructure])->canCreate()
		);

		echo \main\DesignUi::getStartPoster(
			title: s("Gérez vos clients avec {siteName}"),
			word: s("clients"),
			content: '<p>'.s("Vous enregistrez ici les clients à qui vous vendez. Les clients professionnels sont facturés HT et les particuliers TTC si vous êtes redevable de la TVA.").'</p>',
			buttons: $canStart ? '<a href="/selling/customer:create?structure='.$data->eStructure['id'].'" class="btn btn-xl btn-primary">'.s("Nouveau client").'</a>' : '',
			friend: 'personnes',
			tools: [
				['currency-euro', s("Prix personnalisables"), s("Vous fixez des prix propres à un client ou à un groupe de clients."), 'commercialisation'],
				['shop', s("Inscrits par la boutique"), s("Avec une boutique en ligne, vos clients s'inscrivent eux-mêmes lors de leur première commande."), 'commercialisation'],
			],
			toolsLayout: 'cards',
			friendAbove: TRUE
		);

		echo '<br/>';

		if($data->eStructure->isVerifiedCountry() and $data->eStructure->isVatAccountingConfigured()) {

			echo '<h3>'.s("Ajouter un premier client").'</h3>';

			$eCustomer = new \selling\Customer([
				'structure' => $data->eStructure,
				'user' => new \user\User(),
				'invoiceStreet1' => NULL,
				'invoiceCity' => NULL,
				'nGroup' => $data->cCustomerGroup->count()
			]);

			echo new \selling\CustomerUi()->create($eCustomer)->body;

		} else if($data->eStructure->isVerifiedCountry() === FALSE) {

			echo new \structure\StructureUi()->getLegalForm($data->eStructure, onlyCountry: TRUE);

		} else if($data->eStructure->isVatAccountingConfigured() === FALSE) {

			echo '<h3>'.s("Informations requises par rapport à la TVA pour votre structure").'</h3>';
			echo new \structure\ConfigurationUi()->updateVat($data->eStructure, new Collection());

		}

	} else {
		
		$category = $data->search->get('category');

		// La catégorie d'une tuile reste quand la recherche change : l'omnibox la reprend de l'adresse de la liste.
		$url = ($category === NULL) ? LIME_REQUEST_PATH : LIME_REQUEST_PATH.'?category='.$category;

		$search = new \selling\CustomerUi()->getOmnibox($data->search, $url, $data->cCustomer->getFound());

		$t->mainTitle = \selling\HeaderUi::getCustomers($data->eStructure, \structure\Member::CUSTOMER, $search, category: $category);

		if($data->severalCategories) {
			echo new \selling\CustomerUi()->getFigures($data->eStructure, $data->counts, $category);
		}

		if($data->hasInactive) {
			echo new \selling\CustomerUi()->getEmptyInactive($data->eStructure);
		} else {
			echo new \selling\CustomerUi()->getList($data->eStructure, $data->cCustomer, $data->cCustomerGroup, search: $data->search, page: $data->page, tint: $data->severalCategories);
		}

	}


});
new AdaptativeView('/ferme/{id}/stocks', function($data, StructureTemplate $t) {

	$t->nav = 'selling';
	$t->subNav = 'stock';

	$t->title = s("Stocks de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlSellingStock($data->eStructure);

	$eConfiguration = $data->eStructure->conf(\product\Configuration::class);

	$items = '<a href="/product/stock:add?structure='.$data->eStructure['id'].'" class="dropdown-item">'.s("Activer le suivi du stock pour un produit").'</a>';
	if($eConfiguration['stockNotes'] === NULL) {
		$items .= '<a data-ajax="/product/stock:doNoteStatus" post-id="'.$eConfiguration['id'].'" post-enable="1" class="dropdown-item">'.s("Ajouter des notes à cette page").'</a>';
	} else {
		$items .= '<a data-ajax="/product/stock:doNoteStatus" post-id="'.$eConfiguration['id'].'" post-enable="0" class="dropdown-item">'.s("Désactiver les notes de stock").'</a>';
	}

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Stocks"), settings: \main\DesignUi::getGear($items, s("Stocks")));

	if($data->cProduct->empty()) {

		echo \main\DesignUi::getStartPoster(
			title: s("La gestion des stocks"),
			word: s("stocks"),
			content: '<p>'.s("Le suivi des stocks tient le compte des entrées et des sorties de vos produits.").'</p>',
			buttons: '<a href="/product/stock:add?structure='.$data->eStructure['id'].'" class="btn btn-xl btn-primary">'.s("Activer le suivi du stock pour un produit").'</a><a href="'.\structure\StructureUi::urlSellingProducts($data->eStructure).'" class="btn btn-xl btn-outline-primary">'.s("Voir mes produits").'</a>',
			friend: 'etagere',
			tools: [
				['list-check', s("Les produits que vous choisissez"), s("Vous activez le suivi produit par produit, sur ceux qui comptent pour vous."), 'commercialisation'],
				['magic', s("Un suivi en partie automatique"), s("Vos saisies de récoltes et les ventes avec vos catalogues mettent le stock à jour."), 'commercialisation'],
			],
			toolsLayout: 'cards',
			friendAbove: TRUE
		);

	} else {

		echo new \product\StockUi()->getNotes($data->eStructure);
		echo new \selling\StockUi()->getList($data->cProduct, $data->cStockBookmark, $data->ccItemPast, $data->cItemFuture, $data->search);

	}


});
new AdaptativeView('/ferme/{id}/factures', function($data, StructureTemplate $t) {

	$t->nav = 'selling';
	$t->subNav = 'invoice';

	$t->title = s("Factures pour {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlSellingSalesInvoice($data->eStructure);

	$tools = '';
	$create = '';

	// Les paiements à rapprocher ont leur tuile ; sans facture, la page n'a pas de tuiles et garde le bouton.
	if($data->nSuggestion > 0 and $data->figures === NULL) {
		$tools .= new \preaccounting\PreaccountingUi()->getLinkToReconciliate($data->eStructure, $data->nSuggestion, 'btn-outline-secondary', 'invoice', short: TRUE).' ';
	}

	$tools .= \learning\HelpUi::getButton(\learning\HelpUi::url('facturation-creer'));

	$omnibox = $data->hasInvoices ? new \selling\InvoiceUi()->getOmnibox($data->eStructure, $data->filters, $data->eCustomerSearched, $data->nInvoice) : '';

	if($data->hasSales) {
		$create .= \selling\InvoiceUi::getCreateMenu($data->eStructure, 'btn-secondary', 'bottom-end');
	}

	// Les deux files de relance ont leur tuile ; leur réunion et leur reste, où mènent les liens de l'accueil, gardent leur titre.
	if(in_array($data->search->get('reminder'), [\selling\Invoice::REMINDER_ANY, \selling\Invoice::REMINDER_NONE], TRUE)) {
		$t->mainTitle = \main\DesignUi::getPageHeader(\selling\InvoiceUi::getReminderTitle($data->search->get('reminder')), back: \structure\StructureUi::urlSellingInvoices($data->eStructure), tools: $tools, create: $create, search: $omnibox);
	} else {
		$t->mainTitle = \main\DesignUi::getPageHeader(s("Factures"), tools: $tools, create: $create, search: $omnibox);
	}

	echo new \selling\InvoiceUi()->getActionCards($data->eStructure, $data->invoicingPromo);

	if($data->figures !== NULL) {
		echo new \selling\InvoiceUi()->getFigures($data->eStructure, $data->figures, $data->transfer, $data->transferMonth, $data->nSuggestion, $data->filters);
	}

	if($data->hasInvoices === FALSE) {

		$start = '<p>'.s("Vous éditez les factures de n'importe laquelle de vos ventes déjà livrées, et vous les envoyez par e-mail à vos clients ou sur la plateforme de facturation électronique.").'</p>';
		if($data->hasSales and $data->eStructure->isLegalInfo() === FALSE) {
			$start .= '<p>'.s("Il manque encore quelques informations sur votre structure pour facturer vos premières ventes.").'</p>';
		} else if($data->hasSales === FALSE and $data->eStructure->isLegalInfo()) {
			$start .= '<p>'.s("Vous ne pouvez pas encore générer de facture car vous n'avez encore livré aucune vente !").'</p>';
		}

		$buttons = '';

		if($data->eStructure->isLegalInfo()) {
			$buttons = $data->hasSales ?
				\selling\InvoiceUi::getCreateMenu($data->eStructure, 'btn-xl btn-primary', 'bottom-start') :
				'<a href="'.\structure\StructureUi::urlSellingSalesAll($data->eStructure).'" class="btn btn-xl btn-primary">'.s("Retourner sur les ventes").'</a>';
		}

		$invoiceable = $data->invoiceable;

		// Sans vente à facturer le mois écoulé, l'ardoise montre un exemple, annoncé à la place du mois pour qu'on ne le prenne pas pour ses propres chiffres.
		$slate = ($invoiceable['sales'] > 0) ?
			['subtitle' => ucfirst(\util\DateUi::textual($invoiceable['month'], \util\DateUi::MONTH_YEAR))] + $invoiceable :
			['subtitle' => s("Exemple")] + \selling\InvoiceUi::SLATE_EXAMPLE;

		echo \main\DesignUi::getStartPoster(
			title: s("Éditez les factures de vos ventes"),
			word: s("factures"),
			content: $start,
			buttons: $buttons,
			friend: 'gendarme',
			slate: [
				'title' => s("Ventes à facturer"),
				'subtitle' => $slate['subtitle'],
				'rows' => [
					[s("Ventes"), $slate['sales']],
					[s("Clients"), $slate['customers']],
					[s("Montant TTC"), \util\TextUi::money($slate['amount'], precision: 0)],
				],
			],
			tools: [
				['calendar-month', s("Un mois de ventes, une facture par client"), s("Toutes vos factures du mois éditées en un clic"), 'commercialisation'],
				['bell', s("Relances par e-mail"), s("Vos relances automatiquement envoyées pour être payé plus rapidement"), 'commercialisation'],
			],
			toolsLayout: 'cards'
		);

		if($data->eStructure->isLegalInfo() === FALSE) {
			echo '<h3>'.s("Informations requises pour facturer vos ventes").'</h3>';
			echo new \structure\StructureUi()->getLegalForm($data->eStructure);
		}

	} else {

		echo new \selling\InvoiceUi()->getList($data->cInvoice, $data->cPaymentMethod, $data->nInvoice, page: $data->page);

	}

});
new AdaptativeView('/ferme/{id}/etiquettes', function($data, StructureTemplate $t) {

	$t->nav = 'selling';
	$t->subNav = 'sale';

	$t->title = s("Étiquettes de colisage pour {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlSellingSalesLabel($data->eStructure);

	$t->mainTitle = \selling\HeaderUi::getSales($data->eStructure, \structure\Member::LABEL);

	echo new \selling\SaleUi()->getLabels($data->eStructure, $data->cSale);

});
new AdaptativeView('/ferme/{id}/archives', function($data, StructureTemplate $t) {

	$t->nav = 'selling';
	$t->subNav = 'sale';

	$t->title = s("Archivage des ventes pour {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlSellingSalesArchives($data->eStructure);

	$t->mainTitle = \selling\HeaderUi::getSales($data->eStructure, \structure\Member::ARCHIVES);

	echo new \selling\ArchiveUi()->getList($data->eStructure, $data->cArchive);

});
new JsonView('/ferme/{id}/analyses/ventes/variantesAi', function($data, AjaxTemplate $t) {

	if($data->cItemVariant->empty()) {
		return;
	}

	$t->qs('#analyze-family-'.$data->keyFamily.'-variants')
		->innerHtml(new \selling\AnalyzeUi()->getBestProductVariants($data->cItemVariant, FALSE, $data->totalTurnover, $data->cItemProductMonthly, $data->monthly, [], new Collection(), $data->year, $data->search, ($data->month === NULL and $data->week === NULL)));

	$t->qs('#analyze-family-'.$data->keyFamily)->addClass('analyze-family-open');

});

new AdaptativeView('analyzeSelling', function($data, StructureTemplate $t) {

	$t->nav = 'analyze-commercialisation';
	$t->subNav = 'sales';

	$t->title = s("Analyse des ventes de {value}", $data->eStructure['name']);

	$t->canonical = \structure\StructureUi::urlAnalyzeSelling($data->eStructure, $data->year, $data->category);

	$arguments = [];
	if($data->week) {
		$arguments[] = 'week='.$data->week;
	}
	if($data->month) {
		$arguments[] = 'month='.$data->month;
	}
	if(get_exists('shop')) {
		$arguments[] = 'shop='.$data->eShop['id'];
	}
	if($data->category === \selling\BasketUi::TAB) {
		$arguments[] = 'panier='.($data->eProduct->empty() ? 'tous' : $data->eProduct['id']);
	}

	if($arguments) {
		$t->canonical .= '?'.implode('&', $arguments);
	}

	$t->js()->replaceHistory($t->canonical);

	if($data->years === []) {

		$t->mainTitle = \main\DesignUi::getPageHeader(s("Analyse des ventes"));
		echo '<div class="util-block-info">';
			echo '<h4>'.s("Aucune vente livrée pour l'instant").'</h4>';
			echo '<p>'.s("L'analyse des ventes commence avec votre première vente livrée.").'</p>';
		echo '</div>';

	} else {

		$uiAnalyze = new \selling\AnalyzeUi();

		$t->mainTitle = \selling\HeaderUi::getAnalyze($data->eStructure, $data->years, $data->year, $data->month, $data->week, $data->category, ($data->category === \selling\BasketUi::TAB) ? $data->eProduct : new \product\Product());

		echo \selling\HeaderUi::getAnalyzeTabs($data->eStructure, $data->year, $data->category);

		if($data->category === \structure\Member::ITEM) {
			echo $uiAnalyze->getTurnover($data->eStructure, $data->cSaleTurnover, $data->year, $data->month, $data->week);
			echo '<br/>';
		}

		echo match($data->category) {
			\structure\Member::ITEM => $uiAnalyze->getBestSeller($data->eStructure, $data->cItemProduct, $data->cItemProductMonthly, $data->cPlant, $data->cccItemPlantMonthly, $data->cItemCategory, $data->year, $data->cItemProductCompare, $data->cPlantCompare, $data->cItemCategoryCompare, $data->yearCompare, $data->salesByYear, $data->monthly, $data->month, $data->week, $data->search, $data->ccItemProductVariant),
			\structure\Member::CUSTOMER => $uiAnalyze->getBestCustomers($data->eStructure, $data->ccItemCustomer, $data->ccItemCustomerMonthly, $data->year, $data->month, $data->week, $data->monthly, $data->search),
			\structure\Member::SHOP => $data->cShop->empty() ? $uiAnalyze->getEmptyShop() : $uiAnalyze->getShop($data->eStructure, $data->cShop, $data->eShop, $data->cSaleTurnover, $data->cItemProduct, $data->cItemProductMonthly, $data->cPlant, $data->cccItemPlantMonthly, $data->ccItemCustomer, $data->year, $data->monthly),
			\structure\Member::PERIOD => $uiAnalyze->getPeriod($data->eStructure, $data->year, $data->cItemMonth, $data->cItemMonthBefore, $data->cItemWeek, $data->cItemWeekBefore, $data->search),
			\selling\BasketUi::TAB => new \selling\BasketUi()->getTiles($data->eStructure, $data->cProduct, $data->eProduct, \selling\BasketUi::TAB, $data->year).($data->eProduct->empty() ?
				new \selling\CompositionSeasonUi()->getSummaryByBaskets($data->eStructure, $data->cProduct, $data->year, $data->summary) :
				new \selling\CompositionSeasonUi()->getSummary($data->eProduct, $data->year, $data->summary)),
		};

	}


});
?>
