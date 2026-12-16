<?php
// Enregistrement des réglages d'apparence depuis la barre posée sur la boutique.
// La route vit sur le domaine des boutiques : le producteur habille sa boutique
// sans la quitter, et rien n'a à traverser deux domaines.
new Page()
	->post([[
		'/shop/public/customize',
		'@priority' => 1
	]], function($data) {

		\shop\ShopLib::validateHost(new \shop\Shop());

		// La boutique se lit sous sa structure, ouverte par l'identifiant reçu : le droit d'écrire se juge ensuite
		\structure\StructureLib::connectByIds(\shop\Shop::model(), [POST('id', 'int')]);

		$eShop = \shop\ShopLib::getById(POST('id'))->validate('canWrite', 'acceptWrite');

		\shop\ShopLib::validateFeature($eShop, \structure\Structure::FEATURE_DESIGN);

		$properties = \shop\ShopLib::getPropertiesCustomize();

		// La barre poste l'état complet et n'a pas de place pour un message par
		// champ : un réglage refusé doit donc faire échouer l'enregistrement en
		// bloc. Sans ce garde, `build()` gardait l'ancienne valeur et l'on
		// répondait quand même « ok » — le producteur voyait sa couleur à l'écran,
		// la croyait enregistrée, et la retrouvait perdue au rechargement suivant.
		$fw = new \FailWatch();

		$eShop->build($properties, $_POST);

		$fw->validate();

		\shop\ShopLib::update($eShop, $properties);

		throw new ReloadAction('shop', 'Shop::customized');

	});

new Page(fn() => \shop\ShopLib::validateHost(new \shop\Shop()))
	->get('/shop/public/', function($data) {
		throw new RedirectAction(Lime::getUrl());
	})
	->get([[
		'/shop/public/robots.txt',
		'@priority' => 1
	]], function($data) {

		$data = 'User-agent: *'."\n";
		$data .= 'Disallow: '."\n";

		throw new DataAction($data, 'text/plain');

	});

new Page(function($data) {

		// On vérifie les redirections
		if(get_exists('fqn')) {

			try {
				$eShopRedirect = \shop\ShopPublicLib::getRedirect(GET('fqn'));
			}
			// Impossible de gérer les problèmes utf8 avec CONVERT() pour une raison inconnue
			catch(Exception) {
				$eShopRedirect = new \shop\Shop();
			}

			if($eShopRedirect->notEmpty()) {
				\shop\ShopLib::validateHost($eShopRedirect);
				throw new PermanentRedirectAction(\shop\ShopUi::url($eShopRedirect));
			}

		}

		try {

			if(get_exists('fqn')) {
				$data->eShop = \shop\ShopPublicLib::getByAddress(GET('fqn'), NULL);
			} else if(get_exists('id')) {
				$data->eShop = \shop\ShopPublicLib::getByAddress(NULL, GET('id', 'int'));
			} else {
				throw new NotExpectedAction('Missing parameter');
			}

		}
		// Impossible de gérer les problèmes utf8 avec CONVERT() pour une raison inconnue
		catch(Exception) {
			$data->eShop = new \shop\Shop();
		}

		\shop\ShopLib::validateHost($data->eShop);

		if(
			$data->eShop->empty() or
			$data->eShop->isDeleted()
		) {
			$action = new ViewAction($data, '/error:404');
			$action->setStatusCode(404);
			throw $action;
		}

		$data->eShop['structure'] = \structure\StructureLib::getById($data->eShop['structure']);
		$data->eShop['ccPoint'] = \shop\PointLib::getByStructure($data->eShop['structure']);

		\shop\ShopPublicLib::applyCustomize($data->eShop);
		\shop\ShopPublicLib::applyDesign($data->eShop);

		$data->eUserShop = \shop\ShopLib::getUser();

	})
	->get([[
		'/shop/public/embed-limited.js',
		'@priority' => 1
	]], function($data) {

		\shop\ShopLib::validateHost(new \shop\Shop());

		$eCustomer = \selling\CustomerLib::getByUserAndStructure($data->eUserShop, $data->eShop['structure']);

		if($data->eShop->canCustomerRead($eCustomer) === FALSE) {
			return;
		}

		$eDate = \shop\DateLib::getMostRelevantByShop($data->eShop, one: TRUE);

		// Sur la boutique d'une AMAP, la fin des commandes annoncée est celle des contrats de tous ses
		// producteurs (`shop\Date::getOrderEndShown()`).
		if($eDate->notEmpty() and $data->eShop['structure']->isAmap()) {
			\amap\ContractLib::fillOrdersDeadlineByShopDates(new \Collection([$eDate]), $data->eShop['structure']);
		}

		$content = new \shop\WidgetUi()->getShop($data->eShop, $eDate);
		$content = str_replace("\n", "", $content);
		$content = addcslashes($content, '\'\\');

		$css = Lime::getUrl().(string)Asset::getCssPath('website', 'widget.css');
		$key = random_int(0, 1000000);
		$target = GET('target', default: 'otf-limited');

		if(toFqn($target) !== $target) {
			throw new NotExpectedAction();
		}

		echo <<<END

		let otfCss$key  = document.createElement('link');
		otfCss$key.rel  = 'stylesheet';
		otfCss$key.type = 'text/css';
		otfCss$key.href = '$css';
		
		document.getElementsByTagName("head")[0].appendChild(otfCss$key);
		
		document.getElementById("$target").innerHTML = '$content';
END;

	})
	->get([[
		'/shop/public/embed-full.js',
		'@priority' => 1
	]], function($data) {

		\shop\ShopLib::validateHost(new \shop\Shop());

		if(
			$data->eShop['embedUrl'] === NULL and
			$data->eShop->assertWrite() === FALSE
		) {
			return;
		}

		header('Content-Type: application/javascript');
		header('Sec-Fetch-Dest: script');
		header('Sec-Fetch-Mode: no-cors');
		header('Sec-Fetch-Site: cross-site');
		header('Sec-GPC: 1');

		$url = \shop\ShopUi::url($data->eShop).'?embed';
		$origin = \shop\ShopUi::domain();
		$key = random_int(0, 1000000);
		$target = GET('target', default: 'otf-full');

		if(toFqn($target) !== $target) {
			throw new NotExpectedAction();
		}

		echo <<<END

		let otfIframe$key = document.createElement("iframe");
		let otfIframeHeight$key = 500;
		otfIframe$key.src = "$url";
		otfIframe$key.style.width = "1px";
		otfIframe$key.style.minWidth = "100%";
		otfIframe$key.style.border = "none";
		otfIframe$key.style.height = otfIframeHeight$key +"px";
		document.getElementById("$target").appendChild(otfIframe$key);
		
		let otfIframeTop$key = null;
		let otfIframeVisibleHeight$key = null;
		
		function otfIframeFollow$key() {
		
			  const bounds = otfIframe$key.getBoundingClientRect();
			  const top = Math.max(0, Math.round(0 - bounds.top));
			  const visibleHeight = Math.max(0, Math.round(Math.min(bounds.height, window.innerHeight - bounds.top) - top));
		
			  if (
					 (top !== otfIframeTop$key || visibleHeight !== otfIframeVisibleHeight$key) &&
					 otfIframe$key.contentWindow !== null
			  ) {
					 otfIframe$key.contentWindow.postMessage({top: top, visibleHeight: visibleHeight}, '*');
					 otfIframeTop$key = top;
					 otfIframeVisibleHeight$key = visibleHeight;
			  }
		
		}
		
		window.addEventListener('scroll', otfIframeFollow$key, {capture: true, passive: true});
		window.addEventListener('resize', otfIframeFollow$key);
		otfIframe$key.addEventListener('load', function() {
			  otfIframeTop$key = null;
			  otfIframeFollow$key();
		});
		
		// Toute fenêtre qui détient une référence vers cette page peut lui poster un message, celle qui
		// l'a ouverte comme celle qu'elle a ouverte : seule l'iframe de la boutique est écoutée. La source
		// ne suffit pas, car une fenêtre parente peut faire naviguer l'iframe ailleurs et la source reste
		// alors la même fenêtre : l'origine dit que c'est encore la boutique qui parle.
		window.addEventListener('message', function(e) {
		
			  if (
					 e.source !== otfIframe$key.contentWindow ||
					 e.origin !== "$origin"
			  ) {
					 return;
			  }
		
			  let message = e.data;
		
			  if (
					 message.height &&
					 message.height !== otfIframeHeight$key
			  ) {
					 otfIframe$key.style.height = (message.height + 50) +'px';
					 otfIframeHeight$key = message.height;
			  }
		
			  if (message.scroll !== undefined) {
					 window.scrollTo({
						  left: 0,
						  top: otfIframe$key.getBoundingClientRect().top + window.scrollY + message.scroll
					 });
			  }
		
			  if (message.redirect) {
		
					 // Une adresse en javascript: s'exécuterait sur l'origine de la page qui intègre la boutique.
					 let redirect;
		
					 try {
						  redirect = new URL(message.redirect);
					 } catch(error) {
						  return;
					 }
		
					 if (
						  redirect.protocol !== 'http:' &&
						  redirect.protocol !== 'https:'
					 ) {
						  return;
					 }
		
					 if (window.self === window.top) {
						  window.location = redirect.href;
					 } else {
						  window.parent.location = redirect.href;
					 }
		
			  }
		
		},false);
END;

	})
	->get('/shop/public/{fqn}:conditions', function($data) {

		$data->eCustomer = \selling\CustomerLib::getByUserAndStructure($data->eUserShop, $data->eShop['structure']);

		if($data->eShop->canCustomerRead($data->eCustomer) === FALSE) {
			throw new NotAllowedAction();
		}

		throw new ViewAction($data);

	})
	->get('/shop/public/{fqn}:dates', function($data) {

		$data->eCustomer = \selling\CustomerLib::getByUserAndStructure($data->eUserShop, $data->eShop['structure']);

		if($data->eShop->assertPublicRead($data->eCustomer) === FALSE) {
			throw new NotAllowedAction();
		}

		if(
			$data->eShop->assertWrite() === FALSE and
			$data->eShop->isEmbedRequired()
		) {
			\main\OutsideLib::check($data, $data->eShop['embedUrl']);
			throw new RedirectAction($data->eShop['embedUrl'], httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->cDate = \shop\DateLib::getMostRelevantByShop($data->eShop);

		// Sur la boutique d'une AMAP, la fin des commandes annoncée est celle des contrats de tous ses
		// producteurs (`shop\Date::getOrderEndShown()`).
		if($data->eShop['structure']->isAmap()) {
			\amap\ContractLib::fillOrdersDeadlineByShopDates($data->cDate, $data->eShop['structure']);
		}
		$data->ccDateDelivery = \shop\DateLib::findDeliveryByState($data->cDate);
		$data->eDateSelected = \shop\DateLib::getSelected($data->cDate, GET('date', '?int'));

		throw new ViewAction($data);

	})
	->get([
		'/shop/public/{fqn}',
		'/shop/public/{fqn}/{date}',
	], function($data) {

		// Les réglages d'apparence sont déjà appliqués par le constructeur de la
		// page ; il ne reste ici qu'à savoir si l'on est en prévisualisation, pour
		// ne pas exiger l'intégration dans une page tierce.
		$isCustomize = (
			$data->eShop->assertWrite() and
			get_exists('customize')
		);

		$data->saleReference = \shop\SaleLib::getSaleReference();

		$data->eCustomer = \selling\CustomerLib::getByUserAndStructure($data->eUserShop, $data->eShop['structure']);

		if($data->eShop->canCustomerRead($data->eCustomer) === FALSE) {
			// Le refus dit si l'AMAP a éteint sa boutique en ligne, avant de dire qu'elle est réservée à ses adhérents.
			$data->amapShop = $data->eShop->acceptAmapShop();
			throw new ViewAction($data, path: ':denied');
		}

		// Après le droit, une connexion migrant la base. Une boutique collective lit chaque producteur dans sa base (`OfferLib::getByDate()`)
		if($data->eShop['shared'] === FALSE) {
			\structure\StructureLib::connectDatabase($data->eShop['structure']);
		}

		if(
			$data->saleReference === NULL and
			$isCustomize === FALSE and
			$data->eShop->isEmbedRequired()
		) {
			\main\OutsideLib::check($data, $data->eShop['embedUrl']);
			throw new RedirectAction($data->eShop['embedUrl'], httpStatus: 'HTTP/1.1 302 Found');
		}

		if($data->eShop['shared']) {

			$data->eShop['cShare'] = \shop\ShareLib::getByShop($data->eShop);
			$data->eShop['ccRange'] = \shop\RangeLib::getByShop($data->eShop);
			$data->eShop['cDepartment'] = \shop\DepartmentLib::getByShop($data->eShop);

			$data->cCustomerExisting = \selling\CustomerLib::getByUserAndStructures($data->eUserShop, $data->eShop['cShare']->getColumnCollection('structure'));

		} else {
			$data->cCustomerExisting = new Collection([
				$data->eShop['structure']['id'] => $data->eCustomer
			]);
		}

		$data->cDate = \shop\DateLib::getMostRelevantByShop($data->eShop);

		// Sur la boutique d'une AMAP, la fin des commandes annoncée est celle des contrats de tous ses
		// producteurs (`shop\Date::getOrderEndShown()`).
		if($data->eShop['structure']->isAmap()) {
			\amap\ContractLib::fillOrdersDeadlineByShopDates($data->cDate, $data->eShop['structure']);
		}
		$data->eDateSelected = \shop\DateLib::getSelected($data->cDate, GET('date', '?int'));

		// Une commande qu'on modifie ne propose rien d'autre
		$data->publicOffers = ($data->saleReference === NULL and $data->eShop['shared'] === FALSE) ? \shop\ShopLib::getPublicOffers($data->eShop) : [];

		$data->cDateVisible = \shop\DateLib::findVisible($data->eShop, $data->cDate, $data->eDateSelected);
		$data->cDateDelivery = \shop\DateLib::findDelivery($data->cDate);
		$data->nDateHidden = $data->cDateDelivery->count() - \shop\DateLib::findDelivery($data->cDateVisible)->count();

		if($data->cDate->notEmpty()) {

			$data->eDateSelected['shop'] = $data->eShop;

			if($data->saleReference === NULL) {
				$data->cSaleCurrent = \shop\SaleLib::getCurrentSalesForDate($data->eShop, $data->eDateSelected, $data->eUserShop, $data->eCustomer, $data->cCustomerExisting);
			} else {
				$data->cSaleCurrent = new Collection();
			}

			[
				$data->eSaleWriteReference,
				$data->cSaleWrite
			] = \shop\SaleLib::getWriteSaleForDate($data->eShop, $data->eDateSelected, $data->saleReference);

			\shop\ShopPublicLib::validateRead($data, $data->eShop, $data->eDateSelected, $data->eSaleWriteReference);

			$data->cItemWrite = \selling\ItemLib::getBySales($data->cSaleWrite);
			$data->cItemDue = \shop\BasketLib::getItemsDue($data->cItemWrite);
			$data->priceDue = round($data->cItemDue->sum('price'), 2);

			if(
				$data->eShop->isShared() and
				$data->eDateSelected['deliveryDate'] === NULL
			) {
				\shop\ShopLib::applySharedCatalogs($data->eShop, $data->eDateSelected);
			}

			$data->discounts = \shop\SaleLib::getDiscounts($data->cSaleWrite, $data->cCustomerExisting);

			$cOffer = \catalog\OfferLib::getByDate($data->eDateSelected, $data->eCustomer, cSaleExclude: $data->cSaleWrite, withIngredients: TRUE, public: TRUE, cDateNext: $data->cDate, withFamily: TRUE, eUser: $data->eUserShop);

			$cOfferAvailable = \catalog\OfferLib::findAvailable($data->eShop, $cOffer, \shop\BasketLib::getItemsReplaced($data->cItemWrite), $data->eDateSelected);

			\catalog\OfferLib::applyIndexing($data->eShop, $data->eDateSelected, $cOfferAvailable);

			// Le bureau et les producteurs d'une AMAP lisent sa boutique sans y commander, et y suivent le stock.
			// Ailleurs, sans panier, la date est lue par un client qui a déjà commandé : le stock ne lui sert plus.
			$data->eDateSelected['stockWithoutBasket'] = $data->eShop['structure']->isAmap();

			$data->eDateSelected['structure'] = $data->eShop['structure'];

			$data->eDateSelected['ccPoint'] = $data->eShop['ccPoint'];
			$data->eDateSelected['ccPoint']->filter(fn($ePoint) => in_array($ePoint['id'], $data->eDateSelected['points']), depth: 2);

			$data->cCategory = $data->eShop->isShared() ?
				\product\CategoryLib::getByStructures($data->eShop['cShare']->getColumnCollection('structure')) :
				\product\CategoryLib::getByStructure($data->eShop['structure']);

			if($data->saleReference) {
				$data->basketProducts = \shop\BasketLib::getProductsFromItem($data->cItemWrite);
			} else {
				$data->basketProducts = \shop\BasketLib::getProductsFromQuery();
			}

			$data->canBasket = $data->eSaleWriteReference->canBasket($data->eShop, $data->eDateSelected, $data->eCustomer);

		}

		throw new ViewAction($data, path: ':shop');

	});

new Page(function($data) {

		$data->step = NULL;

		$data->eShop = \shop\ShopPublicLib::getByAddress(GET('fqn'), NULL);

		// L'hôte d'abord : sous un nom qui n'est pas le sien, une boutique fermée est introuvable comme les autres
		\shop\ShopLib::validateHost($data->eShop);

		$data->eShop->validate('isOpen');

		$data->eShop['structure'] = \structure\StructureLib::getById($data->eShop['structure']);

		$data->eUserShop = \shop\ShopLib::getUser();
		$data->eShop['ccPoint'] = \shop\PointLib::getByStructure($data->eShop['structure']);

		\shop\ShopPublicLib::applyCustomize($data->eShop);
		\shop\ShopPublicLib::applyDesign($data->eShop);

		$data->eDate = \shop\DateLib::getById(GET('date'))->validateProperty('shop', $data->eShop);

		$data->eCustomer = \selling\CustomerLib::getByUserAndStructure($data->eUserShop, $data->eShop['structure']);

		if($data->eShop->canCustomerRead($data->eCustomer) === FALSE) {
			// Le refus dit si l'AMAP a éteint sa boutique en ligne, avant de dire qu'elle est réservée à ses adhérents.
			$data->amapShop = $data->eShop->acceptAmapShop();
			throw new ViewAction($data, path: ':denied');
		}

		// Après le droit, une connexion migrant la base. Une boutique collective lit chaque producteur dans sa base (`OfferLib::getByDate()`)
		if($data->eShop['shared'] === FALSE) {
			\structure\StructureLib::connectDatabase($data->eShop['structure']);
		}

		if($data->eShop['shared']) {

			$data->eShop['cShare'] = \shop\ShareLib::getByShop($data->eShop);
			$data->eShop['cStructure'] = $data->eShop['cShare']->getColumnCollection('structure', index: 'structure');

			$data->cCustomerExisting = \selling\CustomerLib::getByUserAndStructures($data->eUserShop, $data->eShop['cStructure']);

		} else {

			$data->eShop['cStructure'] = new Collection([
				$data->eShop['structure']['id'] => $data->eShop['structure']
			]);

			$data->cCustomerExisting = new Collection([
				$data->eShop['structure']['id'] => $data->eCustomer
			]);

		}

		$data->saleReference = \shop\SaleLib::getSaleReference();

		[
			$data->eSaleWriteReference,
			$data->cSaleWrite
		] = \shop\SaleLib::getWriteSaleForDate($data->eShop, $data->eDate, $data->saleReference);

		if(
			$data->eShop->isShared() and
			$data->eDate['deliveryDate'] === NULL
		) {

			$data->eShop['ccRange'] = \shop\RangeLib::getByShop($data->eShop);
			\shop\ShopLib::applySharedCatalogs($data->eShop, $data->eDate);

		}

		$data->eDate['shop'] = $data->eShop;

		$data->cItemWrite = \selling\ItemLib::getBySales($data->cSaleWrite, withIngredients: TRUE, public: TRUE);

		$data->discounts = \shop\SaleLib::getDiscounts($data->cSaleWrite, $data->cCustomerExisting);

		$data->eDate['cOffer'] = \catalog\OfferLib::getByDate($data->eDate, $data->eCustomer, cSaleExclude: $data->cSaleWrite, public: TRUE, eUser: $data->eUserShop);

		$data->eDate['ccPoint'] = $data->eShop['ccPoint'];
		$data->eDate['ccPoint']->filter(fn($ePoint) => in_array($ePoint['id'], $data->eDate['points']), depth: 2);

		if($data->cSaleWrite->notEmpty()) {
			$data->cSaleWrite->setColumn('shopDate', $data->eDate);
		}

		$data->canBasket = $data->eSaleWriteReference->canBasket($data->eShop, $data->eDate, $data->eCustomer);

	})
	->get('/shop/public/{fqn}/{date}/panier', function($data) {

		$data->step = \shop\BasketUi::STEP_SUMMARY;

		\shop\ShopPublicLib::validateOrder($data);
		\shop\ShopPublicLib::validateLogged($data);

		if(
			$data->canBasket === FALSE and
			$data->saleReference === NULL
		) {
			throw new RedirectAction(\shop\ShopUi::dateUrl($data->eShop, $data->eDate));
		}

		$data->ePointSelected = \shop\PointLib::getSelected($data->eShop, $data->eDate['ccPoint'], $data->eCustomer, $data->eSaleWriteReference);

		$data->basketProducts = \shop\BasketLib::getProductsFromQuery();
		$data->refused = GET('refused', 'bool');

		$data->sharedCard = (
			$data->eShop->isShared() and
			\shop\SharedPaymentLib::isCardOffered($data->eShop)
		);

		throw new ViewAction($data);

	})
	->match(['get', 'post'], '/shop/public/{fqn}/{date}/paiement', function($data) {

		$data->step = \shop\BasketUi::STEP_PAYMENT;

		\shop\ShopPublicLib::validateLogged($data);
		\shop\ShopPublicLib::validateSale($data);

		// L'écran mène au choix du règlement, que seul peut faire celui qui écrit la vente (`:doCreatePayment`). Une page
		// s'affiche là où l'action, qui répond en ajax, échoue.
		if($data->eSaleWriteReference->canWriteFromShop($data->eShop) === FALSE) {
			throw new ViewAction($data, ':authenticateAccount');
		}

		// Si la vente est déjà payée ou validée, on ne peut pas changer de mode de règlement, y compris quand elle a été
		// payée chez SumUp sans que la notification soit encore arrivée
		if(
			$data->eSaleWriteReference['preparationStatus'] !== \selling\Sale::BASKET or
			\payment\PartnerLib::settleWaiting($data->eSaleWriteReference)
		) {
			throw new RedirectAction(\shop\ShopUi::confirmationUrl($data->eShop, $data->eDate, $data->eSaleWriteReference));
		}

		// Une commande collective au panier se paie par carte ou se règle à chaque producteur en direct (`SharedPaymentLib`).
		// Sans carte, elle est confirmée en direct, comme une boutique collective sans carte confirme la commande dès la
		// validation du panier, sans page de choix (`SaleLib::createForShop()`)
		if($data->eSaleWriteReference->isShared()) {

			\shop\ShopPublicLib::validateSharedOrder($data);

			// La carte offerte à la validation du panier ne l'est plus : le client lit pourquoi sa commande est confirmée sans paiement
			if(\shop\SharedPaymentLib::isCardPayable($data->eShop, $data->cSaleWrite) === FALSE) {
				// Une tentative débitée ou en attente de la banque n'est pas fermée : la page de la commande dit où elle en est
				$direct = \shop\SharedPaymentLib::confirmDirect($data->eShop, $data->eDate, $data->eSaleWriteReference, $data->cItemWrite);
				throw new RedirectAction(\shop\ShopUi::confirmationUrl($data->eShop, $data->eDate, $data->eSaleWriteReference).($direct ? '&success=shop\\Shop::sharedCardWithdrawn' : ''));
			}

			$data->eSaleWriteReference['cItem'] = $data->cItemWrite;
			$data->eSaleWriteReference['isApproximate'] = (
				$data->eShop->isApproximate() and
				\selling\Item::containsApproximate($data->cItemWrite)
			);

			throw new ViewAction($data, ':sharedPayment');

		}

		// Si le paiement est désactivé, on retourne sur le panier
		if($data->eShop['hasPayment'] === FALSE) {
			throw new RedirectAction(\shop\ShopUi::basketModifyUrl($data->eShop, $data->eDate, $data->eSaleWriteReference));
		}

		[
			$data->eShop['paymentsSelected'],
			$data->eShop['cardMinimum']
		] = \shop\ShopLib::getPaymentsForSale(
			$data->eShop,
			$data->eShop['ccPoint']->find(fn($ePoint) => $data->eSaleWriteReference['shopPoint']->is($ePoint), depth: 2, limit: 1, default: new \shop\Point()),
			$data->eSaleWriteReference
		);

		$data->walletOnline = $data->eSaleWriteReference['customer']->acceptPublicWalletOnline();

		$data->eSaleWriteReference['cItem'] = $data->cItemWrite;
		$data->eSaleWriteReference['isApproximate'] = (
			$data->eShop->isApproximate() and
			\selling\Item::containsApproximate($data->cItemWrite)
		);

		throw new ViewAction($data);

	})
	->post('/shop/public/{fqn}/{date}/:doCreatePayment', function($data) {

		\shop\ShopPublicLib::validateLogged($data);
		\shop\ShopPublicLib::validateSaleWrite($data);

		// Le mode de règlement ne change que sur une vente au panier, comme le refuse l'écran, et jamais sur une vente
		// payée, y compris chez SumUp sans que la notification soit encore arrivée
		if(
			$data->eSaleWriteReference['preparationStatus'] !== \selling\Sale::BASKET or
			$data->eSaleWriteReference['paymentStatus'] === \selling\Sale::PAID or
			\payment\PartnerLib::settleWaiting($data->eSaleWriteReference)
		) {
			throw new RedirectAction(\shop\ShopUi::confirmationUrl($data->eShop, $data->eDate, $data->eSaleWriteReference));
		}

		// Une commande collective n'a ici qu'un choix, le règlement en direct : la carte passe par `:doSharedCardCharge`
		if($data->eSaleWriteReference->isShared()) {

			\shop\ShopPublicLib::validateSharedOrder($data);

			\shop\SharedPaymentLib::confirmDirect($data->eShop, $data->eDate, $data->eSaleWriteReference, $data->cItemWrite);

			throw new RedirectAction(\shop\ShopUi::confirmationUrl($data->eShop, $data->eDate, $data->eSaleWriteReference));

		}

		if($data->eSaleWriteReference['shopPoint']->notEmpty()) {
			$data->eSaleWriteReference['shopPoint'] = $data->eShop['ccPoint']->find(fn($ePoint) => $ePoint['id'] === $data->eSaleWriteReference['shopPoint']['id'], depth: 2, limit: 1, default: new \shop\Point());
		}

		$data->payment = POST('payment');

		$paymentsSelected = \shop\ShopLib::getPayments(
			$data->eShop,
			$data->eSaleWriteReference['shopPoint'],
			$data->eSaleWriteReference['customer']
		);

		if(in_array($data->payment, $paymentsSelected) === FALSE) {
			throw new NotExpectedAction('Invalid payment for shop');
		}

		$data->eSaleWriteReference['cItem'] = $data->cItemWrite;

		$data->eSaleWriteReference['shop']['structure'] = $data->eSaleWriteReference['structure'];

		try {
			$url = \shop\SaleLib::createPayment($data->payment, $data->eSaleWriteReference);
		} catch(Exception $e) {

			if($e instanceof Action) {
				throw $e;
			}

			\dev\ErrorPhpLib::handle($e);

			// La page de la tentative précédente a pu être payée : un nouveau paiement risquerait un second débit
			if($e instanceof \payment\PartnerCheckoutUnknownException) {
				throw new FailAction('shop\Shop::payment.unverified');
			}

			throw new FailAction($data->eDate->canWrite() ? 'shop\Shop::payment.createOwner' : 'shop\Shop::payment.create', ['message' => $e->getMessage()]);

		}

		throw new RedirectAction($url);

	})
	->get('/shop/public/{fqn}/{date}/carte', function($data) {

		$data->step = \shop\BasketUi::STEP_PAYMENT;

		\shop\ShopPublicLib::validateLogged($data);
		\shop\ShopPublicLib::validateSale($data);

		if($data->eSaleWriteReference->canWriteFromShop($data->eShop) === FALSE) {
			throw new ViewAction($data, ':authenticateAccount');
		}

		if(
			$data->eSaleWriteReference->isShared() === FALSE or
			$data->eSaleWriteReference['preparationStatus'] !== \selling\Sale::BASKET
		) {
			throw new RedirectAction(\shop\ShopUi::confirmationUrl($data->eShop, $data->eDate, $data->eSaleWriteReference));
		}

		\shop\ShopPublicLib::validateSharedOrder($data);

		if(\shop\SharedPaymentLib::isCardPayable($data->eShop, $data->cSaleWrite) === FALSE) {
			throw new RedirectAction(\shop\ShopUi::paymentUrl($data->eShop, $data->eDate, $data->eSaleWriteReference));
		}

		// La carte n'est offerte qu'à une boutique sans prix approximatif (`SharedPaymentLib::isCardOffered()`)
		$data->eSaleWriteReference['isApproximate'] = FALSE;

		throw new ViewAction($data);

	})
	->post('/shop/public/{fqn}/{date}/:doSharedCardSetup', function($data) {

		\shop\ShopPublicLib::validateLogged($data);
		\shop\ShopPublicLib::validateSaleWrite($data);

		if(
			$data->eSaleWriteReference->isShared() === FALSE or
			$data->eSaleWriteReference['preparationStatus'] !== \selling\Sale::BASKET or
			$data->eSaleWriteReference['paymentStatus'] === \selling\Sale::PAID
		) {
			throw new RedirectAction(\shop\ShopUi::confirmationUrl($data->eShop, $data->eDate, $data->eSaleWriteReference));
		}

		\shop\ShopPublicLib::validateSharedOrder($data);

		if(\shop\SharedPaymentLib::isCardPayable($data->eShop, $data->cSaleWrite) === FALSE) {
			throw new RedirectAction(\shop\ShopUi::paymentUrl($data->eShop, $data->eDate, $data->eSaleWriteReference));
		}

		try {
			$clientSecret = \shop\SharedCardLib::createSetup($data->eSaleWriteReference, $data->cSaleWrite);
		} catch(Exception $e) {
			\dev\ErrorPhpLib::handle($e);
			throw new FailAction('shop\Shop::payment.create');
		}

		throw new JsonAction([
			'clientSecret' => $clientSecret
		]);

	})
	->post('/shop/public/{fqn}/{date}/:doSharedCardCharge', function($data) {

		\shop\ShopPublicLib::validateLogged($data);
		\shop\ShopPublicLib::validateSaleWrite($data);

		if($data->eSaleWriteReference->isShared() === FALSE) {
			throw new RedirectAction(\shop\ShopUi::confirmationUrl($data->eShop, $data->eDate, $data->eSaleWriteReference));
		}

		if(post_exists('setupIntent') === FALSE) {
			throw new NotExpectedAction('Missing parameter');
		}

		// Une tentative en cours après la fermeture n'est pas prélevée : ses réservations sont libérées quand la commande expire
		if($data->eSaleWriteReference['preparationStatus'] === \selling\Sale::BASKET) {

			\shop\ShopPublicLib::validateSharedOrder($data);

			// Sans prestataire de la carte, la page de la carte est fermée (`SharedPaymentLib::isCardPayable()`). Avec lui,
			// `charge()` libère les parts d'une commande que la carte ne paie plus avant de mener au règlement
			if(\shop\SharedCardLib::getProvider() === NULL) {
				throw new RedirectAction(\shop\ShopUi::paymentUrl($data->eShop, $data->eDate, $data->eSaleWriteReference));
			}

		}

		$fw = new FailWatch();

		try {
			$result = \shop\SharedCardLib::charge($data->eShop, $data->eDate, $data->eSaleWriteReference, POST('setupIntent'));
		} catch(\payment\PartnerException $e) {

			// Une erreur du prestataire se journalise ; un prestataire retiré pendant la saisie de la carte n'en est pas une
			if($e->getPrevious() !== NULL) {
				\dev\ErrorPhpLib::handle($e);
			}

			throw new FailAction('shop\Shop::payment.create');

		} catch(Exception $e) {
			\dev\ErrorPhpLib::handle($e);
			throw new FailAction('shop\Shop::payment.create');
		}

		$fw->validate();

		if(isset($result['url'])) {
			throw new RedirectAction($result['url']);
		}

		throw new JsonAction($result);

	})
	->post('/shop/public/{fqn}/{date}/:getBasket', function($data) {

		\shop\ShopPublicLib::validateOrder($data);

		if(
			$data->eSaleWriteReference->canBasket($data->eShop, $data->eDate, $data->eCustomer) === FALSE and
			$data->saleReference === NULL
		) {
			throw new RedirectAction(\shop\ShopUi::url($data->eShop));
		}

		$basket = \shop\BasketLib::checkAvailableProducts(POST('products', 'array', []), $data->eDate['cOffer'], $data->cItemWrite, $data->eDate);

		$data->cItemDue = \shop\BasketLib::getItemsDue($data->cItemWrite);
		$data->cItemReplaced = \shop\BasketLib::getItemsReplaced($data->cItemWrite);
		$data->priceDue = round($data->cItemDue->sum('price'), 2);

		if(
			$basket === [] and
			$data->cItemDue->empty()
		) {
			throw new RedirectAction(\shop\ShopUi::url($data->eShop));
		}

		[$data->basketByStructure, $data->price, $data->approximate, $data->priceInitial] = \shop\BasketLib::reorganizeByStructure($data->eShop, $basket, $data->discounts);

		$data->priceChanges = \shop\BasketLib::getPriceChanges($basket, $data->cItemWrite);

		$data->basketProducts = \shop\BasketLib::getProductsFromBasket($basket);
		$data->basketChanged = \shop\BasketLib::getChanged($basket);
		$data->refused = POST('refused', 'bool');

		throw new ViewAction($data);

	})
	->post('/shop/public/{fqn}/{date}/:doCreateSale', function($data) {

		\shop\ShopPublicLib::validateLogged($data);

		if($data->cSaleWrite->notEmpty()) {
			throw new RedirectAction(\shop\ShopUi::paymentUrl($data->eShop, $data->eDate, $data->eSaleWriteReference));
		}

		// Le panier se ferme à l'écran quand la date porte déjà une commande du client, un POST arrive encore après
		if($data->canBasket === FALSE) {
			throw new RedirectAction(\shop\ShopUi::dateUrl($data->eShop, $data->eDate));
		}

		if(
			$data->eShop['terms'] and
			$data->eShop['termsField'] and
			POST('terms', 'bool') === FALSE
		) {
			throw new FailAction('shop\Sale::terms');
		}

		$eSaleCreate = new \selling\Sale([
			'shop' => $data->eShop,
			'shopDate' => $data->eDate,
			'shopShared' => $data->eShop['shared'],
			'cItem' => new Collection()
		]);

		$fw = new FailWatch();

		$properties = ['productsBasket', 'shopPoint'];

		if($data->eShop['comment']) {
			$properties[] = 'shopComment';
		}

		$eSaleCreate->build($properties, $_POST);

		// L'adresse ne porte que le fait du refus, qui choisit le titre et la consigne : le panier nomme lui-même chaque produit changé (`BasketUi::getChanged()`)
		if($fw->has('Sale::productsBasket.check')) {
			throw new RedirectAction(\shop\ShopUi::basketUrl($data->eShop, $data->eDate).'?refused=1');
		}

		$fw->validate();

		if($data->eUserShop->exists() === FALSE) {
			\shop\ShopLib::createUser($data->eUserShop, $eSaleCreate);
		}

		if($data->eUserShop['phone'] === NULL) {
			\selling\Sale::fail('phone.check');
		}

		if(
			$eSaleCreate['shopPoint']->notEmpty() and
			$eSaleCreate['shopPoint']['type'] === \shop\Point::HOME and
			$data->eUserShop->hasDeliveryAddress() === FALSE
		) {
			\selling\Sale::fail('address.check');
		}

		$fw->validate(onKo: fn() => \shop\Shop::fail('basket'));

		$data->url = \shop\SaleLib::createForShop($eSaleCreate, $data->eUserShop, $data->discounts);

		// Le même refus, rendu cette fois par la disponibilité relue sous verrou à l'enregistrement
		if($fw->has('Sale::productsBasket.check')) {
			throw new RedirectAction(\shop\ShopUi::basketUrl($data->eShop, $data->eDate).'?refused=1');
		}

		$fw->validate();

		throw new ViewAction($data);

	})
	->post('/shop/public/{fqn}/{date}/:doUpdatePayment', function($data) {

		\user\ConnectionLib::checkLogged();
		\shop\ShopPublicLib::validateSaleWrite($data);

		if($data->eSaleWriteReference->acceptUpdatePaymentByCustomer()) {

			\shop\SaleLib::changePaymentForShop($data->eSaleWriteReference);

			$link = \shop\ShopUi::paymentUrl($data->eShop, $data->eDate, $data->eSaleWriteReference);
		} else {
			$link = \shop\ShopUi::confirmationUrl($data->eShop, $data->eDate, $data->eSaleWriteReference);
		}

		throw new RedirectAction($link);

	})
	->post('/shop/public/{fqn}/{date}/:doUpdateSale', function($data) {

		\shop\ShopPublicLib::validateSaleWrite($data);

		$fw = new FailWatch();

		if(\shop\SaleLib::canUpdateForShop($data->eSaleWriteReference) === FALSE) {
			throw new FailAction('shop\Sale::update.payment');
		}

		if(
			$data->eShop['terms'] and
			$data->eShop['termsField'] and
			POST('terms', 'bool') === FALSE
		) {
			throw new FailAction('shop\Sale::terms');
		}

		$properties = ['productsBasket', 'shopPoint'];
		if($data->eShop['comment']) {
			$properties[] = 'shopComment';
		}

		$data->eSaleWriteReference->merge([
			'shop' => $data->eShop,
			'shopDate' => $data->eDate,
			'cItem' => $data->cItemWrite
		]);

		$data->eSaleWriteReference->build($properties, $_POST);

		// L'adresse ne porte que le fait du refus, qui choisit le titre et la consigne : le panier nomme lui-même chaque produit changé (`BasketUi::getChanged()`)
		if($fw->has('Sale::productsBasket.check')) {
			throw new RedirectAction(\shop\ShopUi::basketModifyUrl($data->eShop, $data->eDate, $data->eSaleWriteReference).'&refused=1');
		}

		$fw->validate();

		if(
			$data->eSaleWriteReference['shopPoint']->notEmpty() and
			$data->eSaleWriteReference['shopPoint']['type'] === \shop\Point::HOME and
			$data->eUserShop->hasDeliveryAddress() === FALSE
		) {
			\selling\Sale::fail('address.check');
		}

		$fw->validate();

		$data->url = \shop\SaleLib::updateForShop($data->eSaleWriteReference, $data->cSaleWrite, $data->eUserShop, $data->discounts);

		// Le même refus, rendu cette fois par la disponibilité relue sous verrou à l'enregistrement
		if($fw->has('Sale::productsBasket.check')) {
			throw new RedirectAction(\shop\ShopUi::basketModifyUrl($data->eShop, $data->eDate, $data->eSaleWriteReference).'&refused=1');
		}

		$fw->validate();

		throw new ViewAction($data);

	})
	->post('/shop/public/{fqn}/{date}/:doCancelCustomer', function($data) {

		\shop\ShopPublicLib::validateSaleWrite($data);

		$fw = new FailWatch();

		\shop\SaleLib::cancelForShop($data->eShop, $data->eDate, $data->eSaleWriteReference, $data->cSaleWrite);

		$fw->validate();

		throw new ViewAction($data);

	});

new Page()
	->get('/shop/public/{fqn}/{date}/confirmation', function($data) {

		$data->step = \shop\BasketUi::STEP_CONFIRMATION;

		$data->eShop = \shop\ShopPublicLib::getByAddress(GET('fqn'), NULL);

		// L'hôte d'abord : sous un nom qui n'est pas le sien, une boutique fermée est introuvable comme les autres
		\shop\ShopLib::validateHost($data->eShop);

		$data->eShop->validate('isOpen');

		$data->eShop['structure'] = \structure\StructureLib::getById($data->eShop['structure']);

		$data->eUserShop = \shop\ShopLib::getUser();
		$data->eShop['ccPoint'] = \shop\PointLib::getByStructure($data->eShop['structure']);

		\shop\ShopPublicLib::applyCustomize($data->eShop);
		\shop\ShopPublicLib::applyDesign($data->eShop);

		$data->eDate = \shop\DateLib::getById(GET('date'))->validateProperty('shop', $data->eShop);

		$data->eCustomer = \selling\CustomerLib::getByUserAndStructure($data->eUserShop, $data->eShop['structure']);

		// La référence de la commande ne lève pas la réserve de la boutique : un client d'une boutique réservée se connecte pour la lire
		if($data->eShop->canCustomerRead($data->eCustomer) === FALSE) {
			$data->amapShop = $data->eShop->acceptAmapShop();
			throw new ViewAction($data, path: ':denied');
		}

		$data->saleReference = \shop\SaleLib::getSaleReference();

		[
			$data->eSaleWriteReference,
			$data->cSaleWrite
		] = \shop\SaleLib::getWriteSaleForDate($data->eShop, $data->eDate, $data->saleReference);

		if($data->eSaleWriteReference->empty()) {

			$data->eSaleCanceled = \shop\SaleLib::getCanceledByCheckoutForDate($data->eShop, $data->eDate, $data->saleReference);

			if($data->eSaleCanceled->notEmpty()) {
				throw new ViewAction($data, ':confirmationCanceled');
			}

			throw new ViewAction($data, ':confirmationEmpty');

		}

		$data->eSaleWriteReference['shopPoint'] = \shop\PointLib::getById($data->eSaleWriteReference['shopPoint']);

		$data->cItemWrite = \selling\ItemLib::getBySales($data->cSaleWrite, withIngredients: TRUE, public: TRUE);

		$data->eSaleWriteReference['cItem'] = $data->cItemWrite;
		$data->eSaleWriteReference['isApproximate'] = (
			$data->eShop->isApproximate() and
			\selling\Item::containsApproximate($data->cItemWrite)
		);

		[
			$data->eShop['paymentsSelected'],
			$data->eShop['cardMinimum']
		] = \shop\ShopLib::getPaymentsForSale(
			$data->eShop,
			$data->eShop['ccPoint']->find(fn($ePoint) => $data->eSaleWriteReference['shopPoint']->is($ePoint), depth: 2, limit: 1, default: new \shop\Point()),
			$data->eSaleWriteReference
		);

		// La tentative de carte d'une commande collective, dont l'état se lit sur les règlements de ses ventes. Une
		// commande au panier sans tentative attend encore le choix de son règlement
		if($data->eSaleWriteReference->isShared()) {

			$data->eSaleWriteReference['sharedAttempt'] = \shop\SharedPaymentLib::getAttemptStatus($data->eSaleWriteReference, $data->cSaleWrite);

			if(
				$data->eSaleWriteReference['preparationStatus'] === \selling\Sale::BASKET and
				$data->eSaleWriteReference['sharedAttempt'] === NULL
			) {

				// Une carte refusée dès son enregistrement n'a ouvert aucune tentative : rien n'a été débité, et la page le
				// dit comme pour un refus au prélèvement (`stripe/static/js/stripeIntent.js`)
				if(GET('declined', 'bool')) {
					$data->eSaleWriteReference['sharedAttempt'] = \shop\SharedPaymentLib::ATTEMPT_FAILED;
				} else {
					throw new RedirectAction(\shop\ShopUi::paymentUrl($data->eShop, $data->eDate, $data->eSaleWriteReference));
				}

			}

		} else {
			$data->eSaleWriteReference['sharedAttempt'] = NULL;
		}

		// Le client revient de Stripe avant l'avis du paiement : sa page se relit pour ne pas lui dire qu'il a échoué
		if(
			$data->eShop->isPersonal() and
			in_array($data->eSaleWriteReference['paymentStatus'], [\selling\Sale::NOT_PAID, \selling\Sale::FAILED], TRUE)
		) {
			$data->eSaleWriteReference['checkoutWaiting'] = \payment\PaymentOnlineLib::getWaitingCheckoutStatus($data->eSaleWriteReference);
		} else if($data->eSaleWriteReference['sharedAttempt'] === \shop\SharedPaymentLib::ATTEMPT_OPEN) {
			// Une tentative ouverte peut être débitée : la commande ne se modifie pas tant qu'elle n'est pas tranchée
			$data->eSaleWriteReference['checkoutWaiting'] = \payment\PaymentOnlineLib::CHECKOUT_UNVERIFIED;
		} else {
			$data->eSaleWriteReference['checkoutWaiting'] = NULL;
		}

		throw new ViewAction($data);

	});

new \user\UserPage(function() {

		\shop\ShopLib::validateHost(\shop\ShopPublicLib::getByAddress(GET('fqn'), NULL));

		// Le téléphone et l'adresse s'écrivent sur le compte : là où il ne se règle pas sur place, ils ne s'écrivent pas
		// non plus depuis le panier. Ni la démo ni le bac à sable ne servent les boutiques, mais leur www mène ces
		// adresses à PHP.
		if(\user\UserSetting::$accountOpen === FALSE) {
			throw new FailAction('user\User::account.closed');
		}

	})
	->getElement(fn() => \user\ConnectionLib::getOnline())
	->doUpdateProperties('/shop/public/{fqn}/{date}/:doUpdatePhone', ['phone'], fn($data) => throw new ViewAction($data))
	->doUpdateProperties('/shop/public/{fqn}/{date}/:doUpdateAddress', ['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'deliveryAddressMandatory'], fn($data) => throw new ViewAction($data));
?>
