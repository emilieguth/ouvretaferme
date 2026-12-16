<?php
/**
 * L'écran de la caisse, à l'adresse de la caisse en ligne comme à celle de la caisse sur appareil : les deux lisent
 * les mêmes données. Seul cet écran charge les postes du marché, et donc pose le mode vidange (`marketDeviceDrain`) :
 * les autres écrans de la caisse, qui portent aussi la marque, le posent à faux.
 */
function sellingMarketRead(\stdClass $data): void {

	$data->nItems = \selling\ItemLib::countBySale($data->e);
	$data->ccSale = \selling\SaleLib::getByParent($data->e);
	$data->salesFound = \payment\TerminalLib::getSalesFound($data->e, $data->ccSale);
	$data->nSale = \selling\MarketLib::countListed($data->ccSale);
	$data->e['listed'] = \selling\MarketDeviceDraftLib::getListed($data->e, $data->ccSale);
	$data->pointAfterPaid = \payment\TerminalLib::isPointingRequested($data->e);

	if($data->pointAfterPaid) {
		\payment\TerminalLib::resetPointingRequested();
	}

	$data->menu = get_exists('menu');

	$data->cMarketDevice = \selling\MarketDeviceLib::getOpenByMarket($data->e);
	$data->cUserMarketDevice = \selling\MarketDeviceLib::nameSellers($data->cMarketDevice);

	// Hors de la caisse sur appareil, l'écran porte la marque du poste tant que le connecté en tient un ouvert sur ce marché : sa file et
	// son rendu partent d'ici, la caisse de l'appareil ne se rouvrant plus après une coupure (lot L3f)
	$data->e['marketDeviceDrain'] = (
		$data->e->acceptMarketDeviceSession() === FALSE and
		$data->cMarketDevice->find(fn(\selling\MarketDevice $eMarketDevice) => $eMarketDevice['user']->is($data->eUserOnline))->notEmpty()
	);

	$data->eSaleSelected = new \selling\Sale();

	// L'écran de vente de l'appareil se pose ici seul : une vente en cours s'ouvre sur cette adresse
	if($data->e->acceptMarketDeviceSession()) {

		\selling\MarketLib::load($data->e);

		$data->eSaleTemplate = \selling\MarketDeviceLib::getSaleTemplate($data->e);

		$data->cItemMarket = \selling\ItemLib::getBySaleForMarketDisplay($data->e);
		\selling\GridLib::applyPriceStepsByCustomer($data->cItemMarket, $data->eSaleTemplate['customer'], $data->eSaleTemplate['type']);

		$readers = \payment\TerminalLib::getReaders($data->e['structure']);

		// Sur l'appareil, l'invitation à encaisser au TPE ne se montre qu'à qui gère la structure : le vendeur ne voit que le geste
		$data->e['terminalPromotion'] = $data->e['structure']->canManage() ?
			\payment\TerminalLib::getPromotion($data->e['structure']) :
			NULL;

		// Même règle que \payment\TerminalLib::isMethodReplaceable(), sur les TPE que l'écran lit déjà
		$data->eSaleTemplate['marketReplaceTerminal'] = ($readers === []);

		// Le ticket que l'appareil imprime sans réseau ne passe pas par le générateur de PDF : sur une instance coupée,
		// c'est son gabarit qui porte la marque.
		$data->eSaleTemplate['cutOff'] = \main\MainSetting::isCutOff();

		$data->cPaymentMethod = \payment\MethodLib::getForMarketScreen($data->e['structure']);
		$data->screen = \selling\MarketDeviceLib::getScreen($data->e, $data->cItemMarket, $data->cPaymentMethod, $readers);

	}

}

/**
 * Un marché que ni vente ni poste de caisse n'a encore fixé s'ouvre aux deux adresses, et la caisse en ligne s'y rend
 * comme sur un marché qui porte déjà sa première vente : c'est la vente créée là qui fixera le choix. `$device` dit
 * l'adresse d'où vient la requête, que la page lit dans son chemin, et qu'un panneau ou une action reçoivent du lien
 * ou du formulaire qui les ouvre, pour revenir à la caisse d'où l'on vient. Sur un marché fixé, elle ne décide de rien.
 */
function sellingMarketOpened(\selling\Sale $e, bool $device): void {

	if(
		$device === FALSE and
		$e['marketSaleOnline'] === FALSE and
		$e['marketDeviceEngaged'] === FALSE
	) {
		\selling\MarketLib::applyOnlineOpened($e);
	}

}

/**
 * Une page de la caisse ouverte à l'une de ses deux adresses, `$device` pour celle qui vit sous `/caisse/{id}/`. La
 * caisse sur appareil vit sous `/caisse/`, la portée de son service worker, qui la rouvre sans réseau ; la caisse en
 * ligne, sous l'écran de la vente. L'adresse de l'autre côté redirige en 302 et non en 301, que le navigateur
 * garderait : une coupure de la caisse sur appareil redirige dans l'autre sens, et fermerait une boucle. La requête suit, avec la vente qu'elle ouvre.
 */
function sellingMarketAddress(\stdClass $data, bool $device, string $page): void {

	$data->e->validate('validateMarketRead');

	$chosen = ($data->e['marketSaleOnline'] or $data->e['marketDeviceEngaged']);

	if(
		$chosen and
		$data->e->acceptMarketDeviceSession() !== $device
	) {
		throw new RedirectAction(\selling\SaleUi::urlMarketPage($data->e, $page).LIME_REQUEST_ARGS, 'replace', 'HTTP/1.1 302 Found');
	}

	sellingMarketOpened($data->e, $device);

	if($device) {
		header('Content-Security-Policy: '.\selling\MarketDeviceLib::getPolicy());
	}

	// La page Postes de caisse s'ouvre à l'adresse de l'appareil, et ailleurs sur un marché qui a eu des postes de caisse ou des
	// ventes déclarées par un téléphone dont le poste n'a jamais été reçu : le mode vidange, les ventes mises de côté et les
	// cartes à vérifier y ramènent encore. Ailleurs, aucun appareil ne peut ouvrir de poste, et ni l'onglet ni l'adresse n'y mènent
	$data->e['marketDevicesPage'] = (
		$device or
		\selling\MarketDeviceLib::countByMarket($data->e) > 0 or
		\selling\MarketDeviceSetAsideLib::countWithoutDeviceByMarket($data->e) > 0
	);

	// Le nombre que portent l'onglet Postes et, sur l'appareil, la pastille du poste de caisse, sur chaque page de la
	// caisse : le même ensemble que les postes ouverts de la page Postes de caisse, pour que les nombres concordent
	$data->e['marketDevicesOpen'] = $data->e['marketDevicesPage'] ? \selling\MarketDeviceLib::countOpenNotLostByMarket($data->e) : 0;

	// La version de la coquille, que la marque porte sur chaque page de la caisse : une page sans écran monté ne laisse
	// vendre que si la coquille de cette version y rouvrirait l'écran (SellingMarketDeviceShell.judge())
	$data->marketDeviceVersion = \selling\MarketDeviceLib::getVersion();

	// Les gestes de la carte, que la marque porte aussi : une page sans écran monté relit encore la carte qui attend
	$data->terminalCharge = \payment\TerminalLib::getCharge();

	// Les ventes en cours que les postes de caisse partagent, dans la liste des ventes de chaque page de la caisse (lot R17)
	$data->e['cMarketDeviceDraftShared'] = $device ? \selling\MarketDeviceDraftLib::getSharedByMarket($data->e) : new Collection();
	$data->e['eMarketDeviceDraftSelected'] = new \selling\MarketDeviceDraft();
	$data->e['salesSignature'] = $device ? \selling\MarketLib::getSalesSignature($data->e) : NULL;

}

/** Une vente du marché, ouverte en ligne. Une vente d'un autre marché ne s'ouvre pas sous celui-ci. */
function sellingMarketSale(\stdClass $data): void {

	$data->e['marketDeviceDrain'] = FALSE;

	$data->ccSale = \selling\SaleLib::getByParent($data->e);
	$data->salesFound = \payment\TerminalLib::getSalesFound($data->e, $data->ccSale);
	$data->nSale = \selling\MarketLib::countListed($data->ccSale);
	$data->e['listed'] = \selling\MarketDeviceDraftLib::getListed($data->e, $data->ccSale);
	$data->pointAfterPaid = \payment\TerminalLib::isPointingRequested($data->e);

	if($data->pointAfterPaid) {
		\payment\TerminalLib::resetPointingRequested();
	}

	sellingMarketSaleShown($data);

	$data->menu = get_exists('menu');
	$data->eSaleSelected = $data->eSale;

}

/**
 * La vente du marché que montre sa page, sans la colonne des ventes : la page entière la rend avec la caisse, et l'écran
 * de la caisse resté monté la lit seule (lecture `sale`). Une vente d'un autre marché ne s'ouvre pas sous celui-ci.
 */
function sellingMarketSaleShown(\stdClass $data): void {

	$data->cItemMarket = \selling\ItemLib::getBySaleForMarketDisplay($data->e);

	$data->eSale = \selling\SaleLib::getById(GET('subId'), \selling\Sale::getSelection() + [
		'createdBy' => ['firstName', 'lastName', 'vignette'],
		'cPayment' => \payment\PaymentTransactionLib::delegateBySale(),
	]);

	$data->eStructure = $data->e['structure'];

	\selling\MarketLib::load($data->e);

	if($data->eSale->empty()) {
		throw new RedirectAction(\selling\SaleUi::urlMarketPage($data->e));
	}

	$data->eSale->validate('canWrite');

	if(
		$data->eSale->isMarketSale() === FALSE or
		$data->eSale['marketParent']['id'] !== $data->e['id']
	) {
		throw new NotExpectedAction('Parent mismatch');
	}

	$data->cItemSale = \selling\ItemLib::getBySale($data->eSale, withIngredients: TRUE, index: 'product');
	\selling\SaleLib::applyDiscountBase($data->eSale);
	\selling\SaleLib::applyRound($data->eSale);

	\selling\GridLib::applyMarketItemsByCustomer($data->cItemMarket, $data->eSale['customer'], $data->eSale['type']);
	\selling\GridLib::applyPriceStepsByCustomer($data->cItemSale, $data->eSale['customer'], $data->eSale['type']);

	\payment\TerminalLib::applyToSale($data->eSale);
	\selling\SaleLib::applyHasPaymentCollected(new Collection([$data->eSale['id'] => $data->eSale]));

	\selling\MarketLib::applyReplace($data->eSale, $data->e->acceptMarketDeviceSession());
	\selling\MarketLib::applyWallet($data->eSale);

	$data->cPaymentMethod = \payment\MethodLib::getForMarketSale($data->eSale);
	$data->eMember = $data->e['structure']->getMember();

	// La vente neuve se calcule sur cet écran, que la page d'une vente reçue n'a pas par ailleurs. Sans TPE : elle se
	// dessinera sur l'écran entier de la caisse
	if($data->eSale['marketCorrect'] !== NULL) {
		$data->eSale['marketCorrectScreen'] = \selling\MarketDeviceLib::getScreen($data->e, $data->cItemMarket, $data->cPaymentMethod, []);
	}

}

/**
 * Le panneau de clôture après un geste du pointage : la caisse et le pointage se relisent, comme au premier affichage.
 */
function sellingMarketPointed(\stdClass $data): void {

	$data->ccSaleMarket = \selling\SaleLib::getByParent($data->e);
	$data->e['cPayment'] = \payment\PaymentMarketLib::calculateAggregation($data->e, $data->ccSaleMarket);
	\payment\PaymentMarketLib::applySales($data->e['cPayment'], $data->ccSaleMarket);

	$data->closing = \payment\TerminalLib::pointForClosing($data->e);
	$data->canConnect = ($data->e['structure']->canManage() and $data->e['structure']->acceptPaymentSettings());

}

/**
 * La vente en cours d'un poste de caisse, lue depuis un autre écran de la caisse (lot R17). Une vente qui n'est plus
 * partagée, payée, supprimée ou partie avec la fermeture de son poste, ramène à l'accueil de la caisse.
 */
function sellingMarketShared(\stdClass $data): void {

	$data->e['marketDeviceDrain'] = FALSE;

	sellingMarketSharedShown($data);

	$data->ccSale = \selling\SaleLib::getByParent($data->e);
	$data->salesFound = \payment\TerminalLib::getSalesFound($data->e, $data->ccSale);
	$data->nSale = \selling\MarketLib::countListed($data->ccSale);
	$data->e['listed'] = \selling\MarketDeviceDraftLib::getListed($data->e, $data->ccSale);
	$data->pointAfterPaid = \payment\TerminalLib::isPointingRequested($data->e);

	if($data->pointAfterPaid) {
		\payment\TerminalLib::resetPointingRequested();
	}

	$data->eSaleSelected = new \selling\Sale();
	$data->e['eMarketDeviceDraftSelected'] = $data->eMarketDeviceDraft;

	$data->menu = get_exists('menu');

}

/**
 * La vente en cours d'un poste de caisse que montre sa page, sans la colonne des ventes : la page entière la rend avec
 * la caisse, et l'écran de la caisse resté monté la lit seule (lecture `shared`).
 */
function sellingMarketSharedShown(\stdClass $data): void {

	$data->eMarketDeviceDraft = \selling\MarketDeviceDraftLib::getSharedById($data->e, GET('subId', '?int'));

	if($data->eMarketDeviceDraft->empty()) {
		throw new RedirectAction(\selling\SaleUi::urlMarketPage($data->e));
	}

	// Ouverte depuis le panneau de clôture, la vente se transfère aussi quand son poste répond (MarketDeviceUi::getCloseDrafts())
	$data->eMarketDeviceDraft['closing'] = (GET('origin') === 'close');

	\selling\MarketLib::load($data->e);

	[
		'eSale' => $data->eSale,
		'cItem' => $data->cItem
	] = \selling\MarketDeviceDraftLib::getSale($data->e, $data->eMarketDeviceDraft);

	$data->cMethod = \payment\MethodLib::getForMarketDevice($data->e['structure']);

}

/** Les articles du marché. */
function sellingMarketItems(\stdClass $data): void {

	$data->e['marketDeviceDrain'] = FALSE;

	\selling\MarketLib::load($data->e);

	$data->ccSale = \selling\SaleLib::getByParent($data->e);
	$data->salesFound = \payment\TerminalLib::getSalesFound($data->e, $data->ccSale);
	$data->nSale = \selling\MarketLib::countListed($data->ccSale);
	$data->e['listed'] = \selling\MarketDeviceDraftLib::getListed($data->e, $data->ccSale);
	$data->pointAfterPaid = \payment\TerminalLib::isPointingRequested($data->e);

	if($data->pointAfterPaid) {
		\payment\TerminalLib::resetPointingRequested();
	}
	$data->cItemMarket = \selling\ItemLib::getBySale($data->e);

	$data->menu = get_exists('menu');
	$data->eSaleSelected = new \selling\Sale();

}

/** Les ventes du marché et leurs statistiques. */
function sellingMarketSales(\stdClass $data): void {

	$data->e['marketDeviceDrain'] = FALSE;

	$data->ccSaleLast = \selling\MarketLib::getLast($data->e);

	$data->hours = \selling\MarketLib::getByHour($data->e);

	$data->ccSale = \selling\SaleLib::getByParent($data->e);
	$data->salesFound = \payment\TerminalLib::getSalesFound($data->e, $data->ccSale);
	$data->nSale = \selling\MarketLib::countListed($data->ccSale);
	$data->e['listed'] = \selling\MarketDeviceDraftLib::getListed($data->e, $data->ccSale);
	$data->pointAfterPaid = \payment\TerminalLib::isPointingRequested($data->e);

	if($data->pointAfterPaid) {
		\payment\TerminalLib::resetPointingRequested();
	}
	$data->cSale = $data->ccSale
		->linearize()
		->sort(['id' => SORT_DESC]);
	$data->salesCorrected = $data->cSale->find(fn(\selling\Sale $eSale) => $eSale['marketCorrectPair'])->getIds();

	$data->e['cPayment'] = \payment\PaymentMarketLib::getAggregation($data->e, $data->ccSale);
	\payment\PaymentMarketLib::applySales($data->e['cPayment'], $data->ccSale);

	$data->cItem = \selling\AnalyzeLib::getSaleProducts($data->e, FALSE);
	$data->cItemStats = \selling\MarketLib::getItemStats($data->cSale);

	$data->cPaymentMethod = \payment\MethodLib::getByStructure($data->e['structure'], FALSE);

	$data->menu = get_exists('menu');
	$data->eSaleSelected = new \selling\Sale();

}

/** Les réglages de la caisse. */
function sellingMarketSettings(\stdClass $data): void {

	// La page ne s'ouvre qu'à qui peut enregistrer les réglages, ni par le menu ni par l'adresse, qui ramène à la caisse
	if(new \selling\Configuration(['structure' => $data->e['structure']])->canUpdate() === FALSE) {
		throw new RedirectAction(\selling\SaleUi::urlMarketPage($data->e), 'replace', 'HTTP/1.1 302 Found');
	}

	$data->e['marketDeviceDrain'] = FALSE;

	$data->ccSale = \selling\SaleLib::getByParent($data->e);
	$data->salesFound = \payment\TerminalLib::getSalesFound($data->e, $data->ccSale);
	$data->nSale = \selling\MarketLib::countListed($data->ccSale);
	$data->e['listed'] = \selling\MarketDeviceDraftLib::getListed($data->e, $data->ccSale);
	$data->pointAfterPaid = \payment\TerminalLib::isPointingRequested($data->e);

	if($data->pointAfterPaid) {
		\payment\TerminalLib::resetPointingRequested();
	}

	$data->eStructure = $data->e['structure'];
	$data->eStructure['cPaymentMethod'] = \payment\MethodLib::getForMarket($data->eStructure, new \selling\Customer());

	// La ligne mémoïsée sert à toute la requête : le formulaire part de sa propre lecture, qui porte la
	// structure dont ses champs lisent les moyens de paiement.
	$data->eConfiguration = \selling\ConfigurationLib::readByStructure($data->eStructure);

	$data->menu = get_exists('menu');
	$data->eSaleSelected = new \selling\Sale();

}

/**
 * La vente de caisse en ligne que vise un geste sur ses articles : encore en cours, sur un marché qui vend. Le refus
 * d'une vente terminée entre-temps passe par l'écran, comme celui du verrou (`MarketLib::lockSale()`).
 */
function sellingMarketSaleWritable(\stdClass $data): void {

	$data->e->validate('isMarketSale');

	if($data->e['preparationStatus'] !== \selling\Sale::DRAFT) {
		throw new \FailAction('selling\Sale::market.status');
	}

	$data->eSaleMarket = \selling\SaleLib::getById($data->e['marketParent']);
	$data->eSaleMarket->validateMarketSelling();

	\selling\MarketLib::load($data->eSaleMarket);

}

/** La colonne de droite de la caisse en ligne, relue après un geste sur la vente (vue `doUpdateSale`). */
function sellingMarketSaleUpdated(\stdClass $data): void {

	$data->e = \selling\SaleLib::getById($data->e, \selling\Sale::getSelection() + [
		'createdBy' => ['firstName', 'lastName', 'vignette'],
		'cPayment' => \payment\PaymentTransactionLib::delegateBySale(),
	]);

	\payment\TerminalLib::applyToSale($data->e);
	\selling\SaleLib::applyHasPaymentCollected(new Collection([$data->e['id'] => $data->e]));

	// Une vente en cours change ses règlements par ses propres gestes, et ne remplace le mode d'aucun
	\selling\MarketLib::applyReplace($data->e, FALSE);
	\selling\MarketLib::applyWallet($data->e);
	$data->cItemMarket = \selling\ItemLib::getBySaleForMarketDisplay($data->eSaleMarket);
	$data->cItemSale = \selling\ItemLib::getBySale($data->e, withIngredients: TRUE, index: 'product');
	\selling\SaleLib::applyRound($data->e);

	\selling\GridLib::applyMarketItemsByCustomer($data->cItemMarket, $data->e['customer'], $data->e['type']);
	\selling\GridLib::applyPriceStepsByCustomer($data->cItemSale, $data->e['customer'], $data->e['type']);

	$data->cPaymentMethod = \payment\MethodLib::getForMarketSale($data->e);

	$data->eMember = $data->e['structure']->getMember();

}

/** Les postes de caisse du marché, ouverts, fermés et perdus, avec les ventes mises de côté et les cartes à vérifier. */
function sellingMarketDevices(\stdClass $data): void {

	// Sur un marché où aucun poste de caisse ne peut s'ouvrir ni ne s'est ouvert, l'adresse ramène à la caisse
	if($data->e['marketDevicesPage'] === FALSE) {
		throw new RedirectAction(\selling\SaleUi::urlMarketPage($data->e), 'replace', 'HTTP/1.1 302 Found');
	}

	$data->e['marketDeviceDrain'] = FALSE;

	$data->ccSale = \selling\SaleLib::getByParent($data->e);
	$data->salesFound = \payment\TerminalLib::getSalesFound($data->e, $data->ccSale);
	$data->nSale = \selling\MarketLib::countListed($data->ccSale);
	$data->e['listed'] = \selling\MarketDeviceDraftLib::getListed($data->e, $data->ccSale);
	$data->pointAfterPaid = \payment\TerminalLib::isPointingRequested($data->e);

	if($data->pointAfterPaid) {
		\payment\TerminalLib::resetPointingRequested();
	}

	// Un marché sans poste de caisse n'a rien d'autre à lire, sauf les ventes que des téléphones y ont déclarées sans que
	// leur poste soit jamais reçu
	$data->e['marketDevices'] = \selling\MarketDeviceLib::countByMarket($data->e);
	$data->e['marketDevicesSetAsideWithoutDevice'] = \selling\MarketDeviceSetAsideLib::countWithoutDeviceByMarket($data->e);

	if($data->e['marketDevices'] > 0 or $data->e['marketDevicesSetAsideWithoutDevice'] > 0) {

		$data->cMarketDeviceOpen = \selling\MarketDeviceLib::getOpenNotLostByMarket($data->e);
		\payment\TerminalLib::applyToMarket($data->e, $data->cMarketDeviceOpen);
		$data->ended = \selling\MarketDeviceLib::countEndedByMarket($data->e);
		$data->cMarketDeviceEnded = \selling\MarketDeviceLib::getEndedByMarket($data->e, \selling\SellingSetting::MARKET_DEVICE_ENDED_FIRST);

		// Le contenu d'une vente mise de côté ne se lit que gérant (MarketDeviceSetAside::canRead()), et les cartes à
		// vérifier en citent le montant et le vendeur
		$data->cMarketDeviceSetAside = $data->e['structure']->canManage()
			? \selling\MarketDeviceSetAsideLib::getWaitingByMarket($data->e)
			: new Collection();

		$data->cardsToVerify = $data->e['structure']->canManage()
			? \selling\MarketDeviceLib::getCardsToVerify($data->e, $data->cMarketDeviceSetAside)
			: \selling\MarketDeviceLib::getCardsNone();

	}

	$data->menu = get_exists('menu');
	$data->eSaleSelected = new \selling\Sale();

}

// L'écran de la caisse, à ses deux adresses : le membre que son rôle tient hors des ventes apprend pourquoi il ne
// s'ouvre pas, là où le refus du droit (`canWrite`) ne dit rien. Les autres, une ferme école qui lit ses ventes
// sans les écrire comprise, gardent le refus du droit
new \selling\SalePage(fn($data) => \structure\StructureLib::connectByIds(\selling\Sale::model(), [INPUT('id')]))
	->applyElement(function($data, \selling\Sale $e) {

		\selling\MarketLib::applyDeviceChoice(new Collection([$e]));

		if(
			$e['structure']->isMember() and
			$e['structure']->canSelling() === FALSE
		) {

			$data->eStructure = $e['structure'];

			$action = new ViewAction($data, ':refused');
			$action->setStatusCode(403);

			throw $action;

		}

	})
	->read('/vente/{id}/marche', function($data) {

		sellingMarketAddress($data, FALSE, '');
		sellingMarketRead($data);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('/caisse/{id@int}/', function($data) {

		sellingMarketAddress($data, TRUE, '');
		sellingMarketRead($data);

		throw new ViewAction($data);

	}, validate: ['canWrite']);

new \selling\SalePage(fn($data) => \structure\StructureLib::connectByIds(\selling\Sale::model(), [INPUT('id')]))
	->applyElement(function($data, \selling\Sale $e) {

		\selling\MarketLib::applyDeviceChoice(new Collection([$e]));

		// Un geste du vendeur sur une vente de la caisse qu'un autre a clôturée depuis l'affichage, et que la clôture a
		// donc terminée : la caisse se recharge et dit qu'elle est clôturée, comme le poste de caisse
		// (SellingMarketDevice.leaveSelling()), au lieu de refuser le geste. Le ticket d'une vente payée reste à portée
		if(
			$e->isMarketSale() and
			$e['preparationStatus'] !== \selling\Sale::DELIVERED and
			$e->canWrite()
		) {

			$eSaleMarket = \selling\SaleLib::getById($e['marketParent']);

			if($eSaleMarket->isMarketOver()) {
				throw new RedirectAction(\selling\SaleUi::urlMarket($eSaleMarket));
			}

		}

	})
	->read('/vente/{id}/marche/vente/{subId}', function($data) {

		sellingMarketAddress($data, FALSE, 'vente/'.GET('subId', 'int'));
		sellingMarketSale($data);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('/caisse/{id@int}/vente/{subId@int}', function($data) {

		sellingMarketAddress($data, TRUE, 'vente/'.GET('subId', 'int'));
		sellingMarketSale($data);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('/vente/{id}/marche/encours/{subId}', function($data) {

		sellingMarketAddress($data, FALSE, 'encours/'.GET('subId', 'int'));
		sellingMarketShared($data);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('/caisse/{id@int}/encours/{subId@int}', function($data) {

		sellingMarketAddress($data, TRUE, 'encours/'.GET('subId', 'int'));
		sellingMarketShared($data);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('/vente/{id}/marche/articles', function($data) {

		sellingMarketAddress($data, FALSE, 'articles');
		sellingMarketItems($data);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('/caisse/{id@int}/articles', function($data) {

		sellingMarketAddress($data, TRUE, 'articles');
		sellingMarketItems($data);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('sales', function($data) {

		$data->e->validate('validateMarketRead');

		// La signature se lit avant la liste : une vente reçue entre les deux lectures fait relire la liste au partage
		// suivant, au lieu d'être comptée sans être montrée
		$data->e['salesSignature'] = $data->e->acceptMarketDeviceSession() ? \selling\MarketLib::getSalesSignature($data->e) : NULL;
		$data->ccSale = \selling\SaleLib::getByParent($data->e);
		$data->salesFound = \payment\TerminalLib::getSalesFound($data->e, $data->ccSale);
		$data->nSale = \selling\MarketLib::countListed($data->ccSale);
		$data->menu = get_exists('menu');
		$data->cMarketDevice = \selling\MarketDeviceLib::getOpenByMarket($data->e);
		$data->cUserMarketDevice = \selling\MarketDeviceLib::nameSellers($data->cMarketDevice);
		$data->e['cMarketDeviceDraftShared'] = $data->e->acceptMarketDeviceSession() ? \selling\MarketDeviceDraftLib::getSharedByMarket($data->e) : new Collection();
		$data->e['eMarketDeviceDraftSelected'] = new \selling\MarketDeviceDraft();
		$data->e['listed'] = \selling\MarketDeviceDraftLib::getListed($data->e, $data->ccSale);

		// La vente ouverte se cherche parmi celles du marché de la route : un id d'un autre marché ne choisit rien
		$selected = GET('selected', 'int');
		$data->eSaleSelected = new \selling\Sale();

		foreach($data->ccSale as $cSale) {

			foreach($cSale as $eSale) {

				if($eSale['id'] === $selected) {
					$data->eSaleSelected = $eSale;
				}

			}

		}

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	// Les deux pages qu'une ligne de la liste ouvre, lues par l'écran de la caisse resté monté, qui ne demande que leur
	// colonne de droite (SellingMarketDeviceSale.showReceived()) : seul l'écran de la caisse sur appareil les appelle
	->read('sale', function($data) {

		$data->e->validate('validateMarketRead', 'acceptMarketDeviceSession');

		$data->ccSale = \selling\SaleLib::getByParent($data->e);
		$data->salesFound = \payment\TerminalLib::getSalesFound($data->e, $data->ccSale);

		sellingMarketSaleShown($data);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('shared', function($data) {

		$data->e->validate('validateMarketRead', 'acceptMarketDeviceSession');

		sellingMarketSharedShown($data);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('close', function($data) {

		$data->e->validateMarketSelling();

		sellingMarketOpened($data->e, (get_exists('device') === FALSE or GET('device', 'bool')));

		$data->ccSaleMarket = \selling\SaleLib::getByParent($data->e);
		$data->e['cPayment'] = \payment\PaymentMarketLib::calculateAggregation($data->e, $data->ccSaleMarket);
		\payment\PaymentMarketLib::applySales($data->e['cPayment'], $data->ccSaleMarket);

		$cSaleDelivered = $data->ccSaleMarket->offsetExists(\selling\Sale::DELIVERED)
			? $data->ccSaleMarket[\selling\Sale::DELIVERED]
			: new Collection();

		$data->cSaleUnfinished = $data->ccSaleMarket->offsetExists(\selling\Sale::DRAFT)
			? $data->ccSaleMarket[\selling\Sale::DRAFT]->find(fn(\selling\Sale $eSaleMarket) => $eSaleMarket->isMarketSaleUnfinished())
			: new Collection();

		$data->marketSales = $cSaleDelivered->count();
		$data->priceIncludingVat = round($cSaleDelivered->sum(fn($eSaleMarket) => $eSaleMarket['priceIncludingVat']), 2);
		$data->averageBasket = \selling\MarketLib::getAverageBasket($cSaleDelivered);

		$cMarketDeviceSetAsideWaiting = \selling\MarketDeviceSetAsideLib::getWaitingByMarket($data->e);

		// Qui clôture voit les cartes que la clôture laisse derrière elle, même s'il ne peut pas les marquer
		$data->cardsToVerify = \selling\MarketDeviceLib::getCardsToVerify($data->e, $cMarketDeviceSetAsideWaiting);

		$data->hasCorrectionRefused = $cMarketDeviceSetAsideWaiting->find(fn(\selling\MarketDeviceSetAside $e) => $e['reason'] === \selling\MarketDeviceSetAside::CORRECTION_REFUSED)->notEmpty();
		$data->setAsideUnreadable = $cMarketDeviceSetAsideWaiting->find(fn(\selling\MarketDeviceSetAside $e) => $e['reason'] === \selling\MarketDeviceSetAside::CARD_UNREADABLE)->count();

		$data->closing = \payment\TerminalLib::pointForClosing($data->e);
		$data->canConnect = ($data->e['structure']->canManage() and $data->e['structure']->acceptPaymentSettings());
		$data->integration = \payment\TerminalLib::getClosingIntegration($data->e['structure']);

		$data->cMarketDevice = \selling\MarketDeviceLib::getOpenByMarket($data->e);
		\payment\TerminalLib::applyToMarket($data->e, $data->cMarketDevice);
		$data->cUserMarketDevice = \selling\MarketDeviceLib::nameSellers($data->cMarketDevice);

		$data->cMarketDeviceDraftSilent = \selling\MarketDeviceDraftLib::getSilentByMarket($data->e);
		\selling\MarketDeviceDraftLib::applyCheckouts($data->e, $data->cMarketDeviceDraftSilent);

		// Les ventes qui retiennent la clôture. Drapeau coupé, plus aucun appareil ne peut les prendre : la clôture les
		// efface comme avant. Celle d'un poste muet garde le rapprochement de ses cartes, que le gérant enregistre d'ici
		$data->cMarketDeviceDraftHeld = \selling\SellingSetting::isMarketDeviceActive() ? \selling\MarketDeviceDraftLib::getHeldByMarket($data->e) : new Collection();

		foreach($data->cMarketDeviceDraftHeld as $id => $eMarketDeviceDraft) {

			$paid = ($data->cMarketDeviceDraftSilent->offsetExists($id) and $data->cMarketDeviceDraftSilent[$id]['paid']);

			$eMarketDeviceDraft['recorded'] = FALSE;
			$eMarketDeviceDraft['paid'] = $paid;
			$eMarketDeviceDraft['paidAt'] = $paid ? $data->cMarketDeviceDraftSilent[$id]['paidAt'] : NULL;

		}

		// Les autres ventes des postes muets gardent leur sort : enregistrées, ou effacées avec la clôture
		$data->cMarketDeviceDraftSilent = $data->cMarketDeviceDraftSilent->find(fn(\selling\MarketDeviceDraft $eMarketDeviceDraft) => $data->cMarketDeviceDraftHeld->offsetExists($eMarketDeviceDraft['id']) === FALSE);

		// Le poste de l'appareil qui clôture se ferme avec la clôture (SellingMarketDevice.submitClose()), et seul
		// l'appareil sait lequel c'est : chaque poste porte ce que la clôture laisserait ouvert si c'était le sien, les
		// ventes qu'il retient et celles que retiennent les autres
		foreach($data->cMarketDevice->getIds() as $marketDeviceId) {

			$eMarketDevice = $data->cMarketDevice[$marketDeviceId];

			$eMarketDevice['cMarketDeviceDraftOther'] = $data->cMarketDeviceDraftHeld->find(fn(\selling\MarketDeviceDraft $eMarketDeviceDraft) => $eMarketDeviceDraft['marketDevice']->is($eMarketDevice) === FALSE);
			$eMarketDevice['draftsHeld'] = $data->cMarketDeviceDraftHeld->count() - $eMarketDevice['cMarketDeviceDraftOther']->count();

			if($data->e->acceptMarketDeviceSession()) {

				$cMarketDeviceOther = $data->cMarketDevice->find(fn(\selling\MarketDevice $eMarketDeviceOpen) => $eMarketDeviceOpen['id'] !== $marketDeviceId);

				$eMarketDevice['othersOpen'] = $cMarketDeviceOther->count();
				$eMarketDevice['cUserOther'] = \selling\MarketDeviceLib::nameSellers($cMarketDeviceOther);

			}

		}

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptWrite'])
	->write('doPoint', function($data) {

		if(\payment\TerminalLib::acceptPointing($data->e['structure']) === FALSE) {
			throw new NotExpectedAction('No account to point');
		}

		$data->closing = \payment\TerminalLib::pointForClosing($data->e);

		// Le compte retiré entre la garde et la lecture
		if($data->closing === NULL) {
			throw new NotExpectedAction('No account to point');
		}

		$data->canConnect = ($data->e['structure']->canManage() and $data->e['structure']->acceptPaymentSettings());

		throw new ViewAction($data);

	}, addValidate: ['isMarketSelling'])
	->write('doPointAfterPaid', function($data) {

		$cPaymentMemorized = \payment\TerminalLib::pointAfterPaid($data->e);

		if($cPaymentMemorized->empty()) {
			throw new VoidAction();
		}

		$data->ccSale = \selling\SaleLib::getByParent($data->e);
		$data->salesFound = \payment\TerminalLib::getSalesFound($data->e, $data->ccSale);

		$salesMemorized = $cPaymentMemorized->getColumnCollection('sale')->getIds();

		$data->cSaleFound = $data->ccSale[\selling\Sale::DELIVERED]->find(fn(\selling\Sale $eSale) => (
			in_array($eSale['id'], $data->salesFound, TRUE) and
			in_array($eSale['id'], $salesMemorized, TRUE)
		));

		throw new ViewAction($data);

	}, addValidate: ['isMarketSelling'])
	->write('doUpdateTerminalMethod', function($data) {

		if(\payment\TerminalLib::switchMethod($data->e, POST('payments', 'json', [])) === FALSE) {
			throw new NotExpectedAction('Payments cannot switch to the terminal card');
		}

		sellingMarketPointed($data);

		throw new ViewAction($data);

	}, addValidate: ['isMarketSelling'])
	// Le montant ne vient pas de l'écran : seul l'id du règlement est posté, et le pointage relu désigne la transaction
	->write('doAttachGap', function($data) {

		if(\payment\TerminalLib::attachGap($data->e, POST('payment', 'int')) === FALSE) {
			throw new NotExpectedAction('Payment cannot be attached to its transaction despite the gap');
		}

		sellingMarketPointed($data);

		throw new ViewAction($data);

	}, addValidate: ['isMarketSelling'])
	->write('doClose', function($data) {

		$fw = new FailWatch();

		\selling\MarketLib::close($data->e, array_map(intval(...), POST('marketDevices', 'array')));

		$fw->validate();

		sellingMarketOpened($data->e, (post_exists('device') === FALSE or POST('device', 'bool')));

		throw new RedirectAction(\selling\SaleUi::urlMarketPage($data->e).'?success=selling\\Market::closed');

	})
	// La vente restée sur un poste de caisse qui se tait s'enregistre depuis le panneau de clôture, que l'action recharge
	// avec sa ligne passée à « Enregistrée »
	->write('doRecordDraft', function($data) {

		$eMarketDeviceDraft = new \selling\MarketDeviceDraft([
			'id' => POST('draft', 'int'),
			'revision' => POST('revision', 'int')
		]);

		$fw = new FailWatch();

		\selling\MarketLib::recordFromMarketDeviceDraft($data->e, $eMarketDeviceDraft, $data->eUserOnline);

		$fw->validate();

		throw new ReloadLayerAction();

	}, validate: ['canManage', 'acceptWrite', 'isMarketSelling'])
	->write('doFillPaymentMethod', function($data) {

		$eMethod = \payment\MethodLib::getById(POST('paymentMethod'))
			->validateProperty('structure', $data->e['structure'])
			->validate('canUse');

		$fw = new FailWatch();

		\payment\PaymentMarketLib::fillMethod($data->e, $eMethod);

		$fw->validate();

		throw new ReloadLayerAction();
	}, validate: ['canWrite', 'acceptMarketSaleUpdate'])
	->write('doUpdatePaymentMethod', function($data) {

		$action = POST('action', 'string', 'update');

		// Le retrait ne lit pas de mode : celui du règlement retiré, la cagnotte d'un client qui l'a fermée depuis par
		// exemple, n'est pas toujours parmi ceux que la caisse propose encore
		$getMethod = function() use($data): \payment\Method {
			$cPaymentMethod = \payment\MethodLib::getForMarketSale($data->e);
			return $cPaymentMethod[POST('paymentMethod', 'int')] ?? throw new NotExpectedAction();
		};

		$fw = new FailWatch();

		switch($action) {

			case 'update':
				$ePayment = \payment\PaymentLib::getById(POST('payment'));
				\payment\PaymentMarketLib::updateMethod($data->e, $ePayment, $getMethod());
				break;

			case 'remove':
				\payment\PaymentMarketLib::deleteMethod($data->e, \payment\PaymentLib::getById(POST('payment')));
				break;

			case 'complete':
				\payment\PaymentMarketLib::fillMethod($data->e, $getMethod());
				break;

			default:
				throw new NotExpectedAction('Unknown action "'.$action.'"');

		}

		$fw->validate();

		throw new ReloadAction();
	}, validate: ['canWrite', 'acceptMarketSaleUpdate'])
	->write('doPaidMarketSale', function($data) {

		// Un appui rejoué après une réponse perdue trouve la vente payée par le premier : il rend ce que le premier
		// aurait rendu
		if($data->e['preparationStatus'] === \selling\Sale::DELIVERED) {
			throw new ReloadAction();
		}

		if($data->e->acceptMarketSaleUpdate() === FALSE) {
			throw new FailAction('selling\Sale::market.status');
		}

		$fw = new FailWatch();

		// Un écran chargé avant que « Vente payée » poste son total se fait redessiner la vente, comme un écran resté sur un autre total
		if(post_exists('total')) {
			\selling\MarketLib::doPaidMarketSale($data->e, POST('total', 'int'));
		} else {
			Fail::log('selling\Market::saleChanged');
		}

		// La vente a changé sur un autre écran : celui-ci la montre telle qu'elle est, avec le refus
		if($fw->has('Market::saleChanged')) {

			sellingMarketSaleWritable($data);
			sellingMarketSaleUpdated($data);

			$data->fw = $fw;

			throw new ViewAction($data);

		}

		// Un appui rejoué pendant que le premier encaissait encore attend le verrou de la vente, puis la trouve payée :
		// il rend lui aussi ce que le premier aurait rendu, et non un refus qui contredirait la vente payée
		if($fw->has('Sale::market.status')) {

			\selling\Sale::model()
				->select('preparationStatus')
				->get($data->e);

			if($data->e['preparationStatus'] === \selling\Sale::DELIVERED) {
				throw new ReloadAction();
			}

		}

		$fw->validate();

		if(\payment\TerminalLib::isPointableAfterPaid($data->e)) {
			\payment\TerminalLib::setPointingRequested($data->e['marketParent']);
		}

		throw new ReloadAction();

	}, addValidate: ['isMarketSale'])
	->write('doNotPaidMarketSale', function($data) {

		if($data->e['customer']->empty()) {
			throw new NotExpectedAction('Missing customer');
		}

		$eSaleMarket = $data->e['marketParent'];

		$fw = new FailWatch();

		\selling\MarketLib::dissociateMarketSale($data->e);

		$fw->validate();

		throw new RedirectAction(\selling\SaleUi::urlMarket($eSaleMarket).'?success=selling\\Market::saleExcluded');

	}, addValidate: ['isMarketSale', 'acceptMarketSaleUpdate'])
	->write('doUpdatePrices', function($data) {

		$fw = new FailWatch();

		$cItem = \selling\MarketLib::checkNewPrices($data->e, POST('unitPrice', 'array', []));

		$fw->validate();

		\selling\MarketLib::updateMarketPrices($data->e, $cItem);

		sellingMarketOpened($data->e, (post_exists('device') === FALSE or POST('device', 'bool')));

		throw new RedirectAction(\selling\SaleUi::urlMarketPage($data->e, 'articles').'?success=selling\\Market::pricesUpdated');


	}, validate: ['canWrite', 'isMarketSelling'])
	->write('doUpdateSale', function($data) {

		sellingMarketSaleWritable($data);

		$fw = new FailWatch();

		\selling\MarketLib::updateSaleItems($data->e, $_POST, post_exists('total') ? POST('total', 'int') : NULL);

		// La vente a changé sur un autre écran : celui-ci la montre telle qu'elle est, avec le refus
		if($fw->has('Market::saleChangedItems')) {

			sellingMarketSaleUpdated($data);

			$data->fw = $fw;

			throw new ViewAction($data, ':doPaidMarketSale');

		}

		$fw->validate();

		sellingMarketSaleUpdated($data);

		throw new ViewAction($data);

	})
	->write('doStepSale', function($data) {

		$step = POST('step', 'int');

		if(in_array($step, [-1, 1], TRUE) === FALSE) {
			throw new NotExpectedAction('Invalid step');
		}

		sellingMarketSaleWritable($data);

		$fw = new FailWatch();

		\selling\MarketLib::stepSaleItem($data->e, POST('item', 'int'), $step);

		$fw->validate();

		sellingMarketSaleUpdated($data);

		throw new ViewAction($data, ':doUpdateSale');

	})
	->read('/vente/{id}/marche/ventes', function($data) {

		sellingMarketAddress($data, FALSE, 'ventes');
		sellingMarketSales($data);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('/caisse/{id@int}/ventes', function($data) {

		sellingMarketAddress($data, TRUE, 'ventes');
		sellingMarketSales($data);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('/vente/{id}/marche/configuration', function($data) {

		sellingMarketAddress($data, FALSE, 'configuration');
		sellingMarketSettings($data);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('/caisse/{id@int}/configuration', function($data) {

		sellingMarketAddress($data, TRUE, 'configuration');
		sellingMarketSettings($data);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('/vente/{id}/marche/postes', function($data) {

		sellingMarketAddress($data, FALSE, 'postes');
		sellingMarketDevices($data);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('/caisse/{id@int}/postes', function($data) {

		sellingMarketAddress($data, TRUE, 'postes');
		sellingMarketDevices($data);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->write('doCreateSale', function($data) {

		// « Nouvelle vente » sur une caisse qu'un autre a clôturée depuis l'affichage : la caisse se recharge et le dit
		if($data->e->isMarketOver()) {
			throw new RedirectAction(\selling\SaleUi::urlMarket($data->e));
		}

		$data->e->validate('acceptCreateMarketSaleOnline', onFail: fn() => throw new FailAction('selling\Sale::market.online'));

		$fw = new FailWatch();

		// Un appareil n'envoie que par l'API, sous un service pris : une clé reçue ici ouvrirait une vente en ligne à
		// chaque renvoi. L'état du marché se juge dans MarketLib::createFromMarket(), commun au web et à l'API
		if(\selling\MarketDeviceLib::isSent($_POST)) {
			\selling\MarketDevice::fail('key.refused');
		} else {
			// Un envoi d'appareil verrouille son poste avant le marché, à l'inverse d'ici : la victime d'un interblocage se rend en refus
			\selling\MarketDeviceLib::writeOrFail(function() use ($data) {
				$data->eSale = \selling\MarketLib::createOnline($data->e, $_POST, $data->eUserOnline);
			});
		}

		$fw->validate();

		// La vente qui vient de s'ouvrir tient le marché sur cette caisse : l'adresse de retour est la sienne
		$data->e['marketSaleOnline'] = TRUE;

		$hasMenu = INPUT('menu', 'bool');
		throw new RedirectAction(\selling\SaleUi::urlMarketPage($data->e, 'vente/'.$data->eSale['id']).($hasMenu ? '?menu' : ''));

	}, validate: ['canWrite'])
	->write('doDelete', function($data) {

		// Une vente qu'un autre écran a payée ou annulée depuis l'affichage le dit, plutôt que de refuser sans un mot
		$data->e->validate('acceptDelete', onFail: fn() => throw new FailAction('selling\Sale::market.deleteStale'));

		$fw = new \FailWatch();

		\selling\SaleLib::delete($data->e);

		$fw->validate();

		$hasMenu = INPUT('menu', 'bool');
		throw new RedirectAction(\selling\SaleUi::urlMarket($data->e['marketParent']).'?success=selling\\Sale::deleted'.($hasMenu ? '&menu' : ''));

	}, validate: ['canDelete'])
	->read('sendTicket', function($data) {

		$data->e['cItem'] = \selling\ItemLib::getBySale($data->e);

		$data->e->validate('acceptSendTicket');

		throw new ViewAction($data);

	})
	->write('doCloseTicket', function($data) {

		$data->e->validate('acceptSendTicket');

		$fw = new \FailWatch();

		$isOriginal = ($data->e['closed'] === FALSE);

		\selling\MarketLib::closeTicket($data->e);

		$fw->validate();

		if($isOriginal) {
			\session\SessionLib::set('sellingTicketOriginal-'.$data->e['id'], \Clock::timestamp());
		}

		throw new ViewAction($data);

	})
	->read('printTicket', function($data) {

		if($data->e['closed'] === FALSE) {
			throw new NotAllowedAction();
		}

		$data->e['cItem'] = \selling\ItemLib::getBySale($data->e);

		$data->e->validate('acceptSendTicket');

		// Passé le délai d'envoi, l'appareil qui a demandé la fermeture a imprimé son propre original
		$closedAt = \session\SessionLib::exists('sellingTicketOriginal-'.$data->e['id']) ? \session\SessionLib::get('sellingTicketOriginal-'.$data->e['id']) : NULL;

		$data->isDuplicate = (
			$closedAt === NULL or
			\Clock::timestamp() - $closedAt > \selling\MarketDeviceLib::SEND_TIMEOUT
		);

		if($closedAt !== NULL) {
			\session\SessionLib::delete('sellingTicketOriginal-'.$data->e['id']);
		}

		$data->eSale = $data->e;
		$data->eSale['eMarketDeviceSetAside'] = \selling\MarketDeviceSetAsideLib::getBySale($data->eSale);
		$data->size = $data->e['structure']->conf(\selling\Configuration::class)['marketReceiptRollSize'];

		// Le navigateur imprime ce ticket sans passer par le générateur de PDF : sur une instance coupée, c'est la page
		// qui porte la marque.
		$data->eSale['cutOff'] = \main\MainSetting::isCutOff();

		throw new ViewAction($data);

	})
	->write('doSendTicket', function($data) {

		$data->e->validate('acceptSendTicket');

		$fw = new \FailWatch();

		$email = POST('email');
		if(\Filter::check('email', $email) === FALSE) {
			\selling\Sale::fail('ticket.email');
		}

		$fw->validate();

		\selling\MarketLib::sendTicket($data->e, $email);

		$fw->validate();

		throw new ReloadAction('selling', 'Sale::ticket.send');

	});

new Page(function($data) {
	\structure\StructureLib::load($data);
})
	->remote('pdf', 'selling', function($data) {

		$data->size = GET('size');
		if(in_array($data->size, [\selling\Configuration::SIZE_57, \selling\Configuration::SIZE_80]) === FALSE) {
			return new VoidAction();
		}

		$data->isDuplicate = GET('isDuplicate', 'bool');

		$data->eSale = \selling\SaleLib::getById(GET('id'))->validate('isMarketSale');

		if($data->eSale->empty()) {
			throw new VoidAction();
		}
		$data->eSale['cItem'] = \selling\ItemLib::getBySale($data->eSale);
		$data->eSale['eMarketDeviceSetAside'] = \selling\MarketDeviceSetAsideLib::getBySale($data->eSale);

		throw new ViewAction($data);

	});

// La coquille et le script du service worker de la caisse se demandent sans cookie : ni l'un ni l'autre ne lit de
// session, et rien de ce qu'ils rendent ne nomme un compte, une structure ou un marché
new Page()
	->get('/caisse/coquille', function($data) {

		// La version passe telle quelle dans un script en ligne de la page (Asset::importHtml()) : seule la version
		// calculée par le serveur y entre, jamais celle de la requête
		$version = \selling\MarketDeviceLib::getVersion();

		if(GET('v') !== $version) {
			throw new StatusAction(404);
		}

		\Asset::setVersion($version);

		$data->version = $version;

		header('Content-Security-Policy: '.\selling\MarketDeviceLib::getPolicy());

		throw new ViewAction($data);

	})
	->get('/caisse/service-worker.js', function($data) {

		if(\selling\MarketDeviceLib::isWorkerServed(get_exists('v') ? GET('v') : NULL) === FALSE) {
			throw new StatusAction(404);
		}

		header("Content-Security-Policy: default-src 'self'");

		throw new DataAction(\selling\MarketDeviceLib::getWorker(LIME_ENV), 'application/javascript; charset=utf-8');

	});
?>
