<?php
/**
 * Les ventes de la liste de `/ferme/{id}/ventes`, d'après l'adresse (page, recherche, tri), et les chiffres des
 * prochains jours de vente. `entry` relit exactement ce que la page affiche, pour que sa réponse ciblée rende
 * les mêmes lignes qu'un rechargement.
 */
function sellingIndexSales(\stdClass $data, int $number): void {

	$data->page = GET('page', 'int');

	if($data->page === 0) {
		$data->nextSales = \selling\SaleLib::getNextByStructure($data->eStructure, $data->type);
	} else {
		$data->nextSales = [];
	}

	// Du jour même à une année pour les ventes à venir, d'un jour à une année pour les ventes passées.
	// Au-delà de l'an 9999 la date que le filtre calcule sort du calendrier de la base, la liste ne rendant
	// alors rien sans le dire.
	$coming = GET('coming', '?int');
	$delivered = GET('delivered', '?int');

	$data->search = new Search([
		'document' => GET('document', '?int'),
		'type' => $data->type,
		'ids' => GET('ids'),
		'customerName' => GET('customerName'),
		'deliveredAt' => GET('deliveredAt'),
		'delivered' => ($delivered !== NULL and $delivered >= 1 and $delivered <= 366) ? $delivered : NULL,
		'coming' => ($coming !== NULL and $coming >= 0 and $coming <= 366) ? $coming : NULL,
		'preparationStatus' => GET('preparationStatus'),
		'paymentMethod' => GET('paymentMethod'),
		'paymentStatus' => GET('paymentStatus'),
		// Un mois AAAA-MM, le seul que la recherche propose : toute autre valeur ne filtre rien.
		'paidAt' => (preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/', GET('paidAt')) === 1) ? GET('paidAt') : NULL,
		'late' => GET('late', 'bool'),
	], GET('sort'));

	// Une fenêtre de zéro jour filtre la liste, alors qu'un zéro est vide pour la recherche
	// (`Search::isFiltered()`) : l'écran se rend comme sous toute autre recherche.
	$data->searched = ($data->search->empty(['ids', 'type']) === FALSE or $data->search->get('coming') !== NULL);

	$data->cPaymentMethod = \payment\MethodLib::getForBatch($data->eStructure);

	// La recherche propose Soldée sous la condition de l'entrée Abonnements du menu (`base/structure/lib/Menu.l.php`),
	// que les deux écritures gardent identique
	$data->hasContracts = (
		$data->eStructure->conf(\structure\Feature::class)['hasContracts'] and
		\pass\PassSetting::isActive($data->eStructure)
	);

	$data->cSale = \selling\SaleLib::getSalesByStructure($data->eStructure, $data->page * 100, $number, $data->search);

	// Le badge d'un marché en vente mène à sa caisse (SaleUi::urlMarketPage())
	\selling\MarketLib::applyDeviceChoice($data->cSale);

	\external\DocumentLib::fillSales($data->eStructure, $data->cSale);

	// Une vente d'abonnement nomme son offre et la vente de souscription qui la règle (`SaleUi::getDeliverySource()`)
	\pass\PassLib::fillBySales($data->cSale);

	// La souscription d'un abonnement réglé par la cagnotte nomme ce moyen avant le premier débit
	\selling\SaleLib::fillPaymentMethodAwaited($data->cSale);

	// La colonne Règlement dit l'état sous lequel la recherche retient la vente (`PaymentTransactionUi::getPaymentBoxShown()`)
	\selling\SaleLib::fillPaymentStatusShown($data->cSale);

	\payment\TerminalLib::applyToElements($data->cSale);

}

new Page(function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		// Les en-têtes, les listes de ventes et de factures de ces écrans lisent la configuration commerciale.

	})
	->get([
		'/ferme/{id}/ventes',
		'/ferme/{id}/ventes/particuliers',
		'/ferme/{id}/ventes/professionnels',
		], function($data) {

		$data->eStructure->validate('canSelling');

		switch($data->__page['name']) {

			case '/ferme/{id}/ventes' :
				$data->type = NULL;
				\structure\MemberLib::setView('viewSellingSales', $data->eStructure, \structure\Member::SALE);
				break;

			case '/ferme/{id}/ventes/particuliers' :
				$data->type = \selling\Sale::PRIVATE;
				\structure\MemberLib::setView('viewSellingSales', $data->eStructure, \structure\Member::SALE_PRIVATE);
				break;

			case '/ferme/{id}/ventes/professionnels' :
				$data->type = \selling\Sale::PRO;
				\structure\MemberLib::setView('viewSellingSales', $data->eStructure, \structure\Member::SALE_PRO);
				break;

		}

		sellingIndexSales($data, 100);

		// L'alerte des premières ventes compte les ventes de la structure, comme la liste des caisses, et non la page affichée
		$data->hasFewSales = ($data->searched === FALSE and \selling\SaleLib::hasFewerByStructure($data->eStructure, \selling\SellingSetting::WARNING_SALES));

		$data->cPaymentMethodSearch = \payment\MethodLib::getByStructure($data->eStructure, NULL);

		if(
			$data->page === 0 and
			$data->searched === FALSE and
			new \external\Document()->canRead() and
			\external\ExternalSetting::acceptStructure($data->eStructure)
		) {
			$data->nDocumentWaiting = \external\DocumentLib::countWaiting();
		} else {
			$data->nDocumentWaiting = 0;
		}

		throw new ViewAction($data, ':sellingSales');

	})
	->get('entry', function($data) {

		// Une vente écrite ou annulée par le champ de saisie, depuis la liste des ventes (`SellingSaleEntry`, sale.js) :
		// la liste se relit telle que la page l'affiche, avec une vente de plus, celle que l'écriture pousse hors
		// de la page.
		$data->eStructure->validate('canSelling');

		$data->type = \selling\Sale::GET('type', 'type');
		$data->action = GET('action', ['write', 'cancel'], fn() => throw new NotExpectedAction());

		sellingIndexSales($data, 101);

		// Sous cinq ventes et sans recherche, la page change de forme (`SaleUi::getWarning()`, l'écran de démarrage) ;
		// hors de la première page, chaque ligne glisse d'un rang.
		if($data->page > 0 or ($data->searched === FALSE and $data->cSale->count() <= 5)) {
			throw new ReloadAction();
		}

		$data->change = \selling\SaleLib::getEntryChange($data->cSale, $data->action, GET('sale', 'int'), GET('shown', 'bool'));

		// La 101e vente ne sert qu'à la décision : la page n'en affiche que 100.
		if($data->cSale->count() > 100) {
			$data->cSale = $data->cSale->slice(0, 100, TRUE)->setFound($data->cSale->getFound());
		}

		// L'intertitre de la ligne qui part : la vente annulée n'est plus en base, la page le reçoit de la ligne affichée.
		$data->groupRemoved = GET('group');

		throw new ViewAction($data);

	})
	->get('/ferme/{id}/achats', function($data) {

		if($data->eStructure->conf(\structure\Feature::class)['hasPurchases'] === FALSE) {
			throw new RedirectAction(\structure\StructureUi::urlSellingSalesAll($data->eStructure));
		}

		$data->eStructure->validate('canSelling');

		$data->tip = \structure\TipLib::pickOne($data->eUserOnline, 'selling-purchase');

		\structure\MemberLib::setView('viewSellingSales', $data->eStructure, \structure\Member::PURCHASE);

		$data->page = GET('page', 'int');

		$data->search = new Search([
			'document' => GET('document', '?int'),
			'customerName' => GET('customerName'),
			'deliveredAt' => GET('deliveredAt'),
		], GET('sort'));

		$data->cSale = \selling\SaleLib::getPurchasesByStructure($data->eStructure, $data->page * 100, 100, $data->search);

		throw new ViewAction($data, ':sellingPurchases');

	})
	->get('/ferme/{id}/caisse', function($data) {

		$data->eStructure->validate('canSelling');

		$data->tip = \structure\TipLib::pickOne($data->eUserOnline, 'selling-market-start');

		// La liste de cette page porte les caisses : l'alerte des premières ventes compte les ventes de la structure, pas elles
		$data->hasFewSales = \selling\SaleLib::hasFewerByStructure($data->eStructure, \selling\SellingSetting::WARNING_SALES);

		$data->page = GET('page', 'int');

		// L'offre qui ouvre la caisse sans réseau, vide quand la structure la tient : son affiche attend un premier marché clôturé, et ne se montre qu'à qui gère la structure
		$data->marketOfflineOffer = ($data->eStructure->canManage() and \selling\MarketLib::existsClosedByStructure($data->eStructure)) ?
			\structure\StructureLib::getFeatureOffer($data->eStructure, \structure\Structure::FEATURE_MARKET_OFFLINE, TRUE) :
			[];

		$data->search = new Search([
			'customerName' => GET('customerName'),
			'deliveredAt' => GET('deliveredAt'),
		], GET('sort'));

		$data->cCustomer = \selling\CustomerLib::getMarketByStructure($data->eStructure);
		$data->cSale = \selling\SaleLib::getMarketsByStructure($data->eStructure, $data->page * 100, 100, $data->search);

		// Le badge d'un marché en vente mène à sa caisse (SaleUi::urlMarketPage())
		\selling\MarketLib::applyDeviceChoice($data->cSale);

		// L'invitation à encaisser au TPE ne se montre qu'à qui gère la structure
		$data->terminalPromotion = $data->eStructure->canManage() ? \payment\TerminalLib::getPromotion($data->eStructure) : NULL;

		throw new ViewAction($data);

	})
	->get([
		'/ferme/{id}/clients',
		'/ferme/{id}/clients/particuliers',
		'/ferme/{id}/clients/professionnels',
		], function($data) {

		$data->eStructure->validate('canSelling');

		// Les pages d'un type ont cédé la place aux tuiles des catégories, mais leurs adresses restent dans les favoris.
		// Elles portent aussi le message d'une suppression, d'où les arguments reconduits. Un point de vente quitte la page
		// des particuliers pour sa propre tuile.
		$categoryRedirected = match($data->__page['name']) {
			'/ferme/{id}/clients' => NULL,
			'/ferme/{id}/clients/particuliers' => \selling\Customer::PRIVATE,
			'/ferme/{id}/clients/professionnels' => \selling\Customer::PRO
		};

		if($categoryRedirected !== NULL) {
			throw new RedirectAction(\util\HttpUi::setArgument(\structure\StructureUi::urlSellingCustomersAll($data->eStructure).LIME_REQUEST_ARGS, 'category', $categoryRedirected), httpStatus: 'HTTP/1.1 302 Found');
		}

		\structure\MemberLib::setView('viewSellingCustomers', $data->eStructure, \structure\Member::CUSTOMER);

		$data->counts = \selling\CustomerLib::getCountsByCategory($data->eStructure);
		$data->severalCategories = \selling\CustomerLib::hasSeveralCategories($data->counts);

		$data->page = GET('page', 'int');

		$category = GET('category');

		$data->search = new Search([
			'name' => GET('name'),
			'group' => GET('group', 'selling\CustomerGroup'),
			'cCustomerGroup' => \selling\CustomerGroupLib::getByStructure($data->eStructure),
			'email' => GET('email'),
			'category' => in_array($category, [\selling\Customer::PRO, \selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE], TRUE) ? $category : NULL,
			'status' => (GET('status') === \selling\Customer::INACTIVE) ? \selling\Customer::INACTIVE : \selling\Customer::ACTIVE
		], GET('sort', default: 'lastName'));

		$data->cCustomer = \selling\CustomerLib::getByStructure($data->eStructure, selectSales: TRUE, selectInvite: TRUE, page: $data->page, search: $data->search);
		\pass\PassLib::fillWalletHeld($data->cCustomer);

		$data->cCustomerGroup = \selling\CustomerGroupLib::getByStructure($data->eStructure);

		// Une liste active vide sans recherche ouvre sur l'affiche de départ, sauf si la structure a des clients désactivés.
		// Une page au-delà de la dernière est vide aussi, sans rien dire des clients de la structure.
		$data->hasInactive = (
			$data->cCustomer->empty() and
			$data->page === 0 and
			$data->search->empty(['status']) and
			$data->search->get('status') === \selling\Customer::ACTIVE
		) ? \selling\CustomerLib::hasInactive($data->eStructure) : FALSE;

		throw new ViewAction($data, ':sellingCustomers');

	})
	->get('/ferme/{id}/stocks', function($data) {

		$data->eStructure->validate('canSelling');

		$data->search = new Search(sort: GET('sort'));

		$data->cProduct = \product\StockLib::getProductsByStructure($data->eStructure, $data->search);

		$data->ccItemPast = \selling\ItemLib::getForPastStock($data->eStructure);
		$data->cItemFuture = \selling\ItemLib::getForFutureStock($data->eStructure);

		$data->cStockBookmark = \product\StockLib::getBookmarksByStructure($data->eStructure);

		throw new ViewAction($data);

	})
	->get('/ferme/{id}/factures', function($data) {

		$data->eStructure->validate('canSelling');

		$data->page = max(0, GET('page', 'int'));

		// La recherche se lit comme la boîte la montre : un critère qui ne se lit pas n'y fait pas de jeton et ne filtre rien.
		$data->filters = \selling\InvoiceUi::readOmniboxQuery($_GET);
		$data->search = new Search($data->filters, GET('sort'));

		// Le client désigné par son numéro nomme son jeton, et seulement s'il est de la structure.
		$data->eCustomerSearched = (str_starts_with($data->filters['customer'] ?? '', '#')) ?
			\selling\CustomerLib::getFromQuery($data->filters['customer'], $data->eStructure, destination: \selling\Customer::INDIVIDUAL)->first() ?? new \selling\Customer() :
			new \selling\Customer();

		$data->cPaymentMethod = \payment\MethodLib::getForBatch($data->eStructure);

		[$data->cInvoice, $data->nInvoice] = \selling\InvoiceLib::getByStructure($data->eStructure, page: $data->page, search: $data->search);

		// La colonne Règlement dit l'état sous lequel la recherche retient la facture (`PaymentTransactionUi::getPaymentBoxShown()`),
		// sauf Soldée, que la recherche retient sous l'état de ses règlements
		\selling\InvoiceLib::fillPaymentStatusShown($data->cInvoice);

		$hasInvoicing = $data->cInvoice->find(fn($e) => $e['invoicing']->notEmpty())->count() > 0;

		// Utilisé pour les suggestions, la facture électronique : synchro et tiers
		\structure\StructureLib::connectDatabase($data->eStructure);

		if($data->eStructure->hasAccounting()) {
			$data->nSuggestion = \preaccounting\SuggestionLib::countWaiting($data->eStructure);
		} else {
			$data->nSuggestion = 0;
		}

		// Ces deux rattrapages sont opportunistes, comme sur la fiche d'une facture : la liste se consulte
		// sans eux, dans l'état que la base connaît déjà.
		try {

			if($data->eStructure->conf(\structure\Feature::class)['hasPdp'] and \invoicing\PlatformLib::exists()) {
				// Chargement des Invoicing et synchro des invoicing en attente
				\selling\InvoicingLib::checkInvoices($data->cInvoice);
			}

			// Synchronisation des factures et événements
			if($hasInvoicing and \invoicing\PlatformLib::exists()) { // TODO doit disparaître avec les webhooks de la plateforme
				\invoicing\PlatformLib::synchronize($data->eStructure);
			}

		} catch(\invoicing\PlatformUnreachableException) {
			// Rien à reprendre : le prochain affichage, ou le cron, rejouera la synchronisation.
		}

		// Récupération des ThirdParty
		$cThirdParty = \thirdParty\ThirdPartyLib::getByIds(
			$data->cInvoice
				->find(fn($e) => $e['customer']['thirdParty']->exists() and $e['customer']['type'] === \selling\Customer::PRO)
				->getColumnCollection('customer')
				->getColumnCollection('thirdParty')
				->getIds()
		);

		foreach($data->cInvoice as $eInvoice) {
			$eInvoice['customer']['thirdParty'] = $cThirdParty->find(
				fn($e) => $e->is($eInvoice['customer']['thirdParty']),
				limit: 1, default: new \thirdParty\ThirdParty()
			);
		}

		\payment\TerminalLib::applyToElements($data->cInvoice);

		// Le compte et non la page : une page au-delà de la dernière reste la liste, vide, et non l'accueil
		$data->hasInvoices = (
			$data->nInvoice > 0 or
			$data->search->notEmpty()
		);
		$data->hasSales = (
			$data->nInvoice > 0 or
			\selling\InvoiceLib::existsQualifiedSales($data->eStructure)
		);

		$data->transferMonth = date('Y-m', \Clock::shift('first day of last month'));

		// Les tuiles comptent toute la structure, recherche ou non : la tuile ouverte se reconnaît à ses filtres.
		// Les ventes à facturer ont la leur ; la page de démarrage a son ardoise, plus bas.
		if($data->hasInvoices) {
			$data->figures = \selling\InvoiceLib::getFigures($data->eStructure);
			$data->transfer = \selling\SaleLib::countTransferForMonthlyInvoice($data->eStructure, $data->transferMonth);
		} else {
			$data->figures = NULL;
			$data->transfer = 0;
		}

		$data->invoicingPromo = \invoicing\InvoicingLib::isPromoted($data->eStructure);

		// L'ardoise de la page de démarrage : les ventes du mois écoulé, celui que la facturation mensuelle reprend une fois fini.
		$data->invoiceable = [
			'month' => $data->transferMonth,
			'sales' => 0,
			'customers' => 0,
			'amount' => 0.0,
		];

		if(
			$data->hasInvoices === FALSE and
			$data->hasSales
		) {

			$cSale = \selling\SaleLib::getForMonthlyInvoice($data->eStructure, $data->invoiceable['month'], NULL);

			$data->invoiceable['sales'] = $cSale->sum('number');
			$data->invoiceable['customers'] = count(array_unique($cSale->getColumnCollection('customer')->getIds()));
			$data->invoiceable['amount'] = $cSale->sum('priceIncludingVat');

		}

		throw new ViewAction($data);

	})
	->get('/ferme/{id}/etiquettes', function($data) {

		$data->eStructure->validate('canSelling');

		\structure\MemberLib::setView('viewSellingSales', $data->eStructure, \structure\Member::LABEL);

		$data->cSale = \selling\SaleLib::getByStructureForLabel($data->eStructure);

		throw new ViewAction($data);

	})
	->get('/ferme/{id}/archives', function($data) {

		if($data->eStructure->conf(\structure\Feature::class)['hasSales'] === FALSE) {
			throw new RedirectAction(\structure\StructureUi::urlSellingSalesAll($data->eStructure));
		}

		// ⚠️ canManage() et non canSelling() : `SellingHeaderUi::getSalesCategories()` n'ajoute
		// la rubrique Archives que pour un gestionnaire d'une structure qui vend, et `getSales()` lit ensuite
		// `$categories[$selectedView]`. Ouverte plus largement, la route rendait un titre vide et
		// une notice `Undefined array key "archives"` — mesuré sur la ferme école, que
		// `canSelling()` ouvre. La route demande donc ce que l'écran exigeait déjà.
		$data->eStructure->validate('canManage');

		\structure\MemberLib::setView('viewSellingSales', $data->eStructure, \structure\Member::ARCHIVES);

		$data->cArchive = \selling\ArchiveLib::getList($data->eStructure);

		throw new ViewAction($data);

	})
	->get([
		'/ferme/{id}/analyses/ventes',
		'/ferme/{id}/analyses/ventes/{year}/{category}',
		'/ferme/{id}/analyses/ventes/{year}/{category}/compare/{compare}',
		], function($data) {

		$data->eStructure->validate('canAnalyzeCommercialisation');

		[$data->years, $data->salesByYear] = \selling\AnalyzeLib::getYears($data->eStructure);

		// L'onglet Paniers ne se retient pas (`viewSellingCategory`) : seule son adresse le demande
		if(GET('category') === \selling\BasketUi::TAB) {
			$data->years = \selling\CompositionSeasonLib::getYears($data->eStructure, $data->years);
		}

		if($data->years) {

			if(get_exists('year')) {
				$selectedYear = GET('year', 'int');
				$data->year = in_array($selectedYear, $data->years) ? $selectedYear : first($data->years);
				\structure\MemberLib::setView('viewAnalyzeYear', $data->eStructure, $data->year);
			} else {
				$currentYear = $data->eStructure->getView('viewAnalyzeYear');
				$data->year = in_array($currentYear, $data->years) ? $currentYear : first($data->years);
			}
			$data->month = GET('month', fn($value) => Filter::check(['?int', 'min' => 1, 'max' => 12], $value));
			$data->week = GET('week', '?string');

			$data->category = GET('category', 'string', $data->eStructure->getView('viewSellingCategory'));

			if(
				$data->category === \structure\Member::CUSTOMER or
				$data->category === \structure\Member::SHOP
			) {
				$data->eStructure->validate('canPersonalData');
			}

			$years = [];
			for($year = $data->year - 3; $year <= $data->year + 3; $year++) {
				$years[] = $year;
			}

			$data->search = \selling\AnalyzeLib::getSearch($data->eStructure);

			switch($data->category) {

				case \structure\Member::ITEM :

					\structure\MemberLib::setView('viewSellingCategory', $data->eStructure, \structure\Member::ITEM);

					$data->yearCompare = GET('compare', '?int');

					if($data->yearCompare !== NULL) {
						$years[] = $data->yearCompare;
					}

					$data->cSaleTurnover = \selling\AnalyzeLib::getGlobalTurnover($data->eStructure, $years, $data->month, $data->week, $data->search);
					$data->cItemProduct = \selling\AnalyzeLib::getStructureProducts($data->eStructure, $data->year, $data->month, $data->week, $data->search);
					$data->cPlant = \selling\AnalyzeLib::getStructurePlants($data->eStructure, $data->year, $data->month, $data->week, $data->search);

					// Avec une seule catégorie sur la structure, l'onglet ne dirait rien que « Par produit » ne dise déjà
					$hasCategories = (\product\CategoryLib::getByStructure($data->eStructure)->count() >= 2);

					$data->cItemCategory = $hasCategories ? \selling\AnalyzeLib::getStructureCategories($data->eStructure, $data->year, $data->month, $data->week, $data->search) : new Collection();

					$data->cItemProductCompare = new Collection();
					$data->cPlantCompare = new Collection();
					$data->cItemCategoryCompare = new Collection();

					if($data->yearCompare !== NULL) {

						if(in_array($data->yearCompare, $data->years) and $data->yearCompare !== $data->year) {

							$data->cItemProductCompare = \selling\AnalyzeLib::getStructureProducts($data->eStructure, $data->yearCompare, $data->month, $data->week ? str_replace($data->year, $data->yearCompare, $data->week) : NULL, $data->search);

							$data->cPlantCompare = \selling\AnalyzeLib::getStructurePlants($data->eStructure, $data->yearCompare, $data->month, $data->week ? str_replace($data->year, $data->yearCompare, $data->week) : NULL, $data->search);

							$data->cItemCategoryCompare = $hasCategories ? \selling\AnalyzeLib::getStructureCategories($data->eStructure, $data->yearCompare, $data->month, $data->week ? str_replace($data->year, $data->yearCompare, $data->week) : NULL, $data->search) : new Collection();

						} else {
							$data->yearCompare = NULL;
						}

					}

					$data->monthly = $data->yearCompare ? NULL : GET('monthly', ['turnover', 'quantity', 'average'], NULL);

					if($data->monthly) {
						$data->cItemProductMonthly = \selling\AnalyzeLib::getMonthlyStructureProducts($data->eStructure, $data->year, $data->search);
						$data->cccItemPlantMonthly = \selling\AnalyzeLib::getMonthlyStructurePlants($data->eStructure, $data->year, $data->search);
					} else {
						$data->cItemProductMonthly = new Collection();
						$data->cccItemPlantMonthly = new Collection();
					}

					$data->cProductVariantOpen = new Collection();

					$keyOpen = GET('variants', '?string');

					foreach($data->cItemProduct as $key => $eItemProduct) {

						if(
							$eItemProduct['product']['variants'] > 0 and
							$key === $keyOpen
						) {
							$data->cProductVariantOpen[$eItemProduct['product']['id']] = $eItemProduct['product'];
						}

					}

					$ccItemProductVariant = \selling\AnalyzeLib::getStructureProductVariants($data->eStructure, $data->cProductVariantOpen, $data->year, $data->month, $data->week, $data->search);

					$data->ccItemProductVariant = new Collection();

					if($keyOpen !== NULL and $ccItemProductVariant->offsetExists($keyOpen)) {
						$data->ccItemProductVariant[$keyOpen] = $ccItemProductVariant[$keyOpen];
					}

					if($data->monthly) {

						foreach(\selling\AnalyzeLib::getMonthlyStructureProductVariants($data->eStructure, $data->cProductVariantOpen, $data->year, $data->search) as $productId => $ccItemMonth) {
							$data->cItemProductMonthly[$productId] = $ccItemMonth;
						}

					}

					break;

				case \structure\Member::CUSTOMER :

					\structure\MemberLib::setView('viewSellingCategory', $data->eStructure, \structure\Member::CUSTOMER);

					$data->ccItemCustomer = \selling\AnalyzeLib::getStructureCustomers($data->eStructure, $data->year, $data->month, $data->week, $data->search);

					$data->monthly = GET('monthly', ['turnover'], NULL);

					if($data->monthly) {
						$data->ccItemCustomerMonthly = \selling\AnalyzeLib::getMonthlyStructureCustomers($data->eStructure, $data->year, $data->search);
					} else {
						$data->ccItemCustomerMonthly = new Collection();
					}
					break;

				case \structure\Member::SHOP :

					\structure\MemberLib::setView('viewSellingCategory', $data->eStructure, \structure\Member::SHOP);

					$data->cShop = \shop\ShopLib::getList($data->eStructure)->linearize(FALSE);

					if($data->cShop->notEmpty()) {

						if(get_exists('shop')) {
							$selectedshop = GET('shop', 'int');
							$data->eShop = $data->cShop[$selectedshop] ?? $data->cShop->first();
						} else {
							$data->eShop = $data->cShop->first();
						}


						$data->cSaleTurnover = \selling\AnalyzeLib::getShopTurnover($data->eShop, $data->eStructure, $years, $data->month, $data->week);
						$data->cItemProduct = \selling\AnalyzeLib::getShopProducts($data->eShop, $data->eStructure, $data->year, $data->month, $data->week);
						$data->cPlant = \selling\AnalyzeLib::getShopPlants($data->eShop, $data->eStructure, $data->year, $data->month, $data->week);
						$data->ccItemCustomer = \selling\AnalyzeLib::getShopCustomers($data->eShop, $data->eStructure, $data->year, $data->month, $data->week);

						$data->monthly = GET('monthly', ['turnover', 'quantity', 'average'], NULL);

						if($data->monthly) {
							$data->cItemProductMonthly = \selling\AnalyzeLib::getMonthlyShopProducts($data->eShop, $data->eStructure, $data->year)  ;
							$data->cccItemPlantMonthly = \selling\AnalyzeLib::getMonthlyShopPlants($data->eShop, $data->eStructure, $data->year);
						} else {
							$data->cItemProductMonthly = new Collection();
							$data->cccItemPlantMonthly = new Collection();
						}

					}

					break;

				case \structure\Member::PERIOD :

					\structure\MemberLib::setView('viewSellingCategory', $data->eStructure, \structure\Member::PERIOD);

					$data->cItemMonth = \selling\AnalyzeLib::getStructureMonths($data->eStructure, $data->year, $data->search);
					$data->cItemMonthBefore = \selling\AnalyzeLib::getStructureMonths($data->eStructure, $data->year - 1, $data->search);
					$data->cItemWeek = \selling\AnalyzeLib::getStructureWeeks($data->eStructure, $data->year, $data->search);
					$data->cItemWeekBefore = \selling\AnalyzeLib::getStructureWeeks($data->eStructure, $data->year - 1, $data->search);
					break;

				// L'onglet Paniers ne se retient pas dans viewSellingCategory, qui demanderait une valeur de plus à son enum,
				// donc un schéma et sa migration : la page s'ouvre sur l'onglet d'avant, et l'adresse de l'onglet Paniers le
				// garde. Sa synthèse porte sur l'année entière, sans mois ni semaine.
				case \selling\BasketUi::TAB :

					$data->month = NULL;
					$data->week = NULL;

					$data->cProduct = \selling\BasketLib::getByStructure($data->eStructure);

					if($data->cProduct->empty()) {
						throw new NotExistsAction('No basket');
					}

					// La synthèse de tous les paniers n'existe qu'à partir de deux paniers actifs (retour du 2026-12-05)
					if(GET('panier') === 'tous' and $data->cProduct->count() >= 2) {

						$data->eProduct = new \product\Product();
						$data->summary = \selling\CompositionSeasonLib::getSummaryByBaskets($data->eStructure, $data->cProduct, $data->year);

					} else {

						$data->eProduct = \selling\BasketLib::getSelected($data->cProduct, GET('panier', '?int'));
						$data->eProduct['structure'] = $data->eStructure;

						$data->summary = \selling\CompositionSeasonLib::getSummary($data->eProduct, $data->year);

					}

					break;

				default :
					throw new NotExpectedAction('Invalid category');

			}

		} else {
			$data->year = NULL;
			$data->category = NULL;
			$data->month = NULL;
			$data->week = NULL;
		}

		throw new ViewAction($data, ':analyzeSelling');

	})
	->get('/ferme/{id}/analyses/ventes/variantesAi', function($data) {

		// Le même droit que l'écran qu'elle sert, dont le chevron la charge : un droit plus large
		// rendrait par l'adresse les chiffres d'une famille à qui l'écran est refusé.
		$data->eStructure->validate('canAnalyzeCommercialisation');

		// Sans droit propre au produit : celui de l'adresse est porté par la structure, à laquelle la
		// condition suivante borne le produit.
		$data->eProductPrincipal = \product\ProductLib::getById(GET('product', '?int'))
			->validate();

		if(
			$data->eProductPrincipal['structure']->is($data->eStructure) === FALSE or
			$data->eProductPrincipal['variants'] === 0
		) {
			throw new NotExpectedAction('Product #'.$data->eProductPrincipal['id'].' is not a family of this structure');
		}

		$data->year = GET('year', '?int');
		$data->month = GET('month', fn($value) => Filter::check(['?int', 'min' => 1, 'max' => 12], $value));
		$data->week = GET('week', '?string');
		$data->monthly = GET('monthly', ['turnover', 'quantity', 'average'], NULL);
		$data->totalTurnover = GET('total', 'float');

		$data->eUnit = GET('unit', 'product\Unit');

		$data->search = \selling\AnalyzeLib::getSearch($data->eStructure);

		$cProductPrincipal = new Collection([$data->eProductPrincipal['id'] => $data->eProductPrincipal]);

		$data->cItemProductMonthly = $data->monthly ?
			\selling\AnalyzeLib::getMonthlyStructureProductVariants($data->eStructure, $cProductPrincipal, $data->year, $data->search) :
			new Collection();

		$data->keyFamily = \selling\AnalyzeLib::getProductKey($data->eProductPrincipal, $data->eUnit);

		$data->cItemVariant = \selling\AnalyzeLib::getStructureProductVariants($data->eStructure, $cProductPrincipal, $data->year, $data->month, $data->week, $data->search)[$data->keyFamily] ?? new Collection();

		throw new ViewAction($data);

	});

?>
