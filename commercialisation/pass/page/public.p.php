<?php
/**
 * La souscription en ligne d'une offre d'abonnement, sur la boutique qui la vend (`Offer.shops`) : connexion,
 * première livraison et point, puis paiement par carte, dont l'avis fait naître l'abonnement
 * (`ShopObserverLib::salePaid()`). Ni le client ni la vente ne viennent de la requête : le client est celui de
 * l'utilisateur connecté, la vente son panier pour cette offre (`PassLib::getBasket()`).
 */
new Page(function($data) {

		$data->eShop = \shop\ShopPublicLib::getByAddress(GET('fqn'), NULL);

		// L'hôte d'abord : sous un nom qui n'est pas le sien, une boutique fermée est introuvable comme les autres
		\shop\ShopLib::validateHost($data->eShop);

		if(
			$data->eShop->empty() or
			$data->eShop->acceptPublicRead() === FALSE or
			$data->eShop['type'] !== \shop\Shop::PRIVATE or
			$data->eShop['shared']
		) {
			throw new NotExistsAction();
		}

		$data->eShop['structure'] = \structure\StructureLib::getById($data->eShop['structure']);

		if(\pass\PassSetting::isActive($data->eShop['structure']) === FALSE) {
			throw new NotExistsAction();
		}

		$data->eUserShop = \shop\ShopLib::getUser();
		$data->eCustomer = \selling\CustomerLib::getByUserAndStructure($data->eUserShop, $data->eShop['structure']);

		if($data->eShop->canCustomerRead($data->eCustomer) === FALSE) {
			throw new NotAllowedAction();
		}

		\structure\StructureLib::connectDatabase($data->eShop['structure']);

		$data->eShop['ccPoint'] = \shop\PointLib::getByStructure($data->eShop['structure']);

		\shop\ShopPublicLib::applyCustomize($data->eShop);
		\shop\ShopPublicLib::applyDesign($data->eShop);

		// L'offre est relue parmi celles que la boutique vend aujourd'hui, avec ses premières livraisons possibles
		$data->eOffer = \pass\OfferLib::getPublicByShop($data->eShop)->find(fn(\pass\Offer $eOffer) => $eOffer['id'] === GET('offer', 'int'), limit: 1, default: new \pass\Offer());

		if($data->eOffer->empty()) {
			$data->eSale = new \selling\Sale();
		} else {

			$data->eSale = \pass\PassLib::getBasket($data->eOffer, $data->eShop, $data->eCustomer);

			if($data->eSale->notEmpty()) {

				$data->eSale['cPayment'] = \payment\PaymentTransactionLib::getAll($data->eSale);

				// « Modifier l'abonnement » retrouve la première livraison du panier
				\pass\OfferLib::fillPublicStart($data->eOffer, $data->eSale['deliveredAt']);

			}

		}

	})
	->get('/shop/public/{fqn}/abonnement/{offer}', function($data) {

		if($data->eOffer->empty()) {
			throw new ViewAction($data, ':unavailable');
		}

		if($data->isLogged === FALSE) {

			$data->eUser = \user\UserLib::getNew();
			$data->eUser['roleCustomer'] = TRUE;
			$data->eUser['type'] = \user\User::PRIVATE;

			\user\ConnectionLib::loadSignUp($data);

			throw new ViewAction($data, ':authenticate');

		}

		// Seul un particulier s'abonne (`Pass::customer.shopPrivate`) : la fiche que l'envoi prendra, ou à défaut celle
		// qui naitra du compte (`CustomerLib::createFromUser()`), se juge avant que le formulaire s'ouvre. La fiche du
		// compte passe avant celle de son adresse, comme dans `CustomerLib::getByUserOrEmailAndStructure()`.
		$eCustomer = $data->eCustomer->notEmpty() ? $data->eCustomer : \selling\CustomerLib::getByUserOrEmailAndStructure($data->eUserShop, $data->eShop['structure']);

		$data->private = $eCustomer->notEmpty() ? $eCustomer->isPrivate() : ($data->eUserShop['type'] === \user\User::PRIVATE);

		$data->cPoint = $data->eShop['hasPoint'] ? \shop\PointLib::getUpcomingByShop($data->eShop) : new Collection();

		// Et son point, tant que la boutique le propose encore
		$ePointBasket = $data->eSale->empty() ? new \shop\Point() : $data->eSale['shopPoint'];
		$data->ePointSelected = ($ePointBasket->notEmpty() and $data->cPoint->offsetExists($ePointBasket['id'])) ? $data->cPoint[$ePointBasket['id']] : new \shop\Point();

		throw new ViewAction($data);

	})
	->post('/shop/public/{fqn}/abonnement/{offer}:doCreate', function($data) {

		\user\ConnectionLib::checkLogged();

		if($data->eOffer->empty()) {
			throw new FailAction('pass\Pass::offer.unavailable');
		}

		// Les conditions de vente se demandent comme au panier de la boutique
		if(
			$data->eShop['terms'] and
			$data->eShop['termsField'] and
			POST('terms', 'bool') === FALSE
		) {
			throw new FailAction('shop\Sale::terms');
		}

		$eCustomer = \shop\ShopLib::getOrAutocreateCustomer($data->eUserShop, $data->eShop['structure']);

		if($eCustomer->isPrivate() === FALSE) {
			throw new FailAction('pass\Pass::customer.shopPrivate');
		}

		$ePass = new \pass\Pass([
			'structure' => $data->eShop['structure'],
			'offer' => $data->eOffer,
			'customer' => $eCustomer,
		]);

		$fw = new FailWatch();

		$ePass->build(['startAt'], $_POST, new \PropertyList('create'));

		// Le point, quand la page en propose (`getUpcomingByShop()`), se construit sur une vente de la boutique sans date,
		// que l'étape `shopPoint.available` borne à ces mêmes points. Sans point posté, le refus est celui de la
		// souscription, pas le message du panier de la boutique.
		$eSalePoint = new \selling\Sale([
			'structure' => $data->eShop['structure'],
			'shop' => $data->eShop,
			'shopDate' => new \shop\Date(),
			'shopPoint' => new \shop\Point(),
		]);

		if(
			$data->eShop['hasPoint'] and
			\shop\PointLib::getUpcomingByShop($data->eShop)->notEmpty()
		) {

			if(POST('shopPoint', '?int') === NULL) {
				Fail::log('pass\Pass::shopPoint.check');
			} else {
				$eSalePoint->build(['shopPoint'], $_POST, new \PropertyList('create'));
			}

		}

		$fw->validate();

		$eSale = \pass\PassLib::createBasket($ePass, $data->eShop, $eSalePoint['shopPoint'], $data->eUserShop);

		throw new RedirectAction(\pass\SubscribeUi::url($data->eShop, $data->eOffer, $eSale->empty() ? '/confirmation' : '/paiement'));

	})
	->get('/shop/public/{fqn}/abonnement/{offer}/paiement', function($data) {

		\user\ConnectionLib::checkLogged();

		if($data->eOffer->empty()) {
			throw new ViewAction($data, ':unavailable');
		}

		if($data->eSale->empty()) {
			throw new RedirectAction(\pass\SubscribeUi::url($data->eShop, $data->eOffer, '/confirmation'));
		}

		// Une page de carte payée dont l'avis n'est pas arrivé ne se paie pas une seconde fois
		if(\payment\PaymentOnlineLib::getWaitingCheckoutStatus($data->eSale) !== NULL) {
			throw new RedirectAction(\pass\SubscribeUi::url($data->eShop, $data->eOffer, '/confirmation'));
		}

		throw new ViewAction($data);

	})
	->post('/shop/public/{fqn}/abonnement/{offer}:doCreatePayment', function($data) {

		\user\ConnectionLib::checkLogged();

		// La carte se refuse sur une offre qui n'est plus en vente, ou sur une boutique qui ne la fait plus payer
		if(
			$data->eOffer->empty() or
			$data->eSale->empty()
		) {
			throw new FailAction('pass\Pass::offer.unavailable');
		}

		try {

			$url = \pass\PassLib::createCardPayment(
				$data->eSale,
				\pass\SubscribeUi::url($data->eShop, $data->eOffer, '/confirmation'),
				\pass\SubscribeUi::url($data->eShop, $data->eOffer, '/paiement')
			);

		} catch(Exception $e) {

			if($e instanceof Action) {
				throw $e;
			}

			\dev\ErrorPhpLib::handle($e);

			// La page de la tentative précédente a pu être payée : un nouveau paiement risquerait un second débit
			if($e instanceof \payment\PartnerCheckoutUnknownException) {
				throw new FailAction('shop\Shop::payment.unverified');
			}

			// La souscription ne se paie que par carte : son refus ne propose pas d'autre mode de règlement
			throw new FailAction('pass\Pass::payment.create');

		}

		throw new RedirectAction($url ?? \pass\SubscribeUi::url($data->eShop, $data->eOffer, '/confirmation'));

	})
	->post('/shop/public/{fqn}/abonnement/{offer}:doCancel', function($data) {

		\user\ConnectionLib::checkLogged();

		if($data->eSale->empty()) {
			throw new RedirectAction(\shop\ShopUi::url($data->eShop));
		}

		if(\pass\PassLib::cancelBasket($data->eSale) === FALSE) {
			throw new RedirectAction(\pass\SubscribeUi::url($data->eShop, $data->eOffer, '/confirmation'));
		}

		throw new RedirectAction(\shop\ShopUi::url($data->eShop));

	})
	->get('/shop/public/{fqn}/abonnement/{offer}/confirmation', function($data) {

		\user\ConnectionLib::checkLogged();

		// La dernière souscription du client à cette offre sur la boutique. Annulée par la structure sans abonnement né,
		// avec une page de carte payée ou ouverte, le client qui l'a payée l'apprend ; toute autre souscription annulée,
		// résiliée ou abandonnée, laisse la place à la dernière née ou au panier
		$data->eSale = \pass\PassLib::getLastFromShop(GET('offer', 'int'), $data->eShop, $data->eCustomer, withCanceled: TRUE);

		if(
			$data->eSale->notEmpty() and
			$data->eSale['preparationStatus'] === \selling\Sale::CANCELED
		) {

			$data->eSale['checkoutStatus'] = \payment\PaymentOnlineLib::getCheckoutStatusBySale($data->eSale);

			if(
				$data->eSale['pass']->empty() and
				$data->eSale['checkoutStatus'] !== NULL
			) {
				throw new ViewAction($data, ':confirmationCanceled');
			}

			$data->eSale = \pass\PassLib::getLastFromShop(GET('offer', 'int'), $data->eShop, $data->eCustomer);

		}

		if($data->eSale->empty()) {
			throw new RedirectAction(\shop\ShopUi::url($data->eShop));
		}

		if($data->eSale['pass']->notEmpty()) {

			$data->ePass = \pass\PassLib::getById($data->eSale['pass'], \pass\Pass::getSelection());
			$data->cDelivery = \pass\DeliveryLib::getByPass($data->ePass);
			$data->eSale['shopPoint'] = \shop\PointLib::getById($data->eSale['shopPoint']);
			$data->checkoutWaiting = NULL;

		} else if($data->eSale['preparationStatus'] === \selling\Sale::BASKET) {

			$data->eSale['cPayment'] = \payment\PaymentTransactionLib::getAll($data->eSale);
			$data->checkoutWaiting = \payment\PaymentOnlineLib::getWaitingCheckoutStatus($data->eSale);
			$data->cDelivery = new Collection();

			if($data->checkoutWaiting === NULL) {
				throw new RedirectAction(\pass\SubscribeUi::url($data->eShop, new \pass\Offer(['id' => GET('offer', 'int')]), '/paiement'));
			}

		} else {
			throw new RedirectAction(\shop\ShopUi::url($data->eShop));
		}

		throw new ViewAction($data);

	});
?>
