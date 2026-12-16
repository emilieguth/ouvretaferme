<?php
new AdaptativeView('denied', function($data, \shop\ShopTemplate $t) {

	$eUserOnline = \user\ConnectionLib::getOnline();

	// Sans boutique en ligne, il n'y a pas d'accès à restreindre : hors de l'iframe, la page connectée porte le nom de la boutique, sans cadenas, et la phrase seule.
	$withoutShop = ($data->amapShop === FALSE and \shop\Shop::isEmbed() === FALSE and $eUserOnline->notEmpty());

	$t->title = $withoutShop ? $data->eShop['name'] : s("Boutique en accès restreint");
	$t->header = '<h1>'.($withoutShop ? '' : Asset::icon('lock-fill').' ').encode($t->title).'</h1>';

	// Sous le domaine d'un site d'AMAP, le cookie de session ne part pas vers l'iframe : l'adhérent ouvre la boutique à part.
	if(\shop\Shop::isEmbed()) {

		echo '<div class="shop-info">';

			if($data->amapShop === FALSE) {
				echo '<p>'.s("Cette AMAP ne propose pas de boutique en ligne.").'</p>';
			} else if($data->eShop['structure']->isAmap()) {
				echo '<p>'.s("Cette boutique est réservée aux adhérents de l'AMAP.").'</p>';
				echo '<a href="'.\shop\ShopUi::url($data->eShop).'" target="_blank" class="btn btn-primary">'.s("Ouvrir la boutique").'</a>';
			} else {
				echo s("Les boutiques en ligne restreintes à certains clients ne peuvent pas être embarquées sur un site internet.");
			}

		echo '</div>';

	} else {

		if($eUserOnline->empty()) {

			echo '<div class="shop-block">';
				echo '<h4>'.s("Vous n'êtes pas connecté !").'</h4>';
				echo s("Veuillez vous connecter pour accéder à cette page.");
			echo '</div>';

			echo new \user\UserUi()->logInBasic();

		} else if($data->amapShop === FALSE) {

			echo '<div class="shop-block">';
				echo s("Cette AMAP ne propose pas de boutique en ligne.");
			echo '</div>';

		} else {

			echo '<div class="shop-block">';
				echo '<h4>'.s("Accès impossible").'</h4>';

				if($data->eShop['structure']->isAmap()) {
					echo s("Cette boutique est réservée aux adhérents de l'AMAP. Pour adhérer, rapprochez-vous de son bureau.");
				} else {
					echo s("Vous n'avez pas accès à cette page, rapprochez-vous de la ferme pour corriger ce problème.");
				}

			echo '</div>';

		}

	}

});
new AdaptativeView('shop', function($data, \shop\ShopTemplate $t) {

	$t->title = $data->eShop['name'];
	$t->header = new \shop\ShopUi()->getHeader($data->eShop, $data->cDate);

	if($data->eShop['logo'] !== NULL) {
		$t->og['image'] = new \shop\ShopLogoUi()->getUrlByElement($data->eShop);
	}

	Asset::js('shop', 'basket.js');

	if(
		$data->eShop->isClosed() and
		$data->eShop->assertWrite()
	) {

		echo '<div class="shop-info">';
			echo s("Cette boutique est actuellement fermée. Vos clients ne pourront pas consulter cette page tant que vous ne l'aurez pas ouverte !");
		echo '</div>';

	}

	if($data->eShop->assertPublicRead($data->eCustomer) === FALSE) {

		echo '<div class="shop-info">';
			echo s("La boutique est actuellement fermée.");
		echo '</div>';

		return;

	}

	echo new \shop\ShopUi()->getPublicOffers($data->eShop, $data->publicOffers);

	if(
		$data->saleReference === NULL and
		(
			$data->cDateVisible->count() > 1 or
			$data->nDateHidden > 0
		)
	) {

		echo '<div class="shop-header-flow">';
			echo new \shop\DateUi()->getDeliveryPeriods($data->eShop, $data->cDateVisible, $data->cDateDelivery, $data->eDateSelected, $data->nDateHidden);
		echo '</div>';

	}

	if($data->eDateSelected->notEmpty()) {

		// Le filtre par producteur a rejoint la barre du menu, avec la recherche :
		// le titre de la livraison reprend donc toute sa ligne.
		if($data->eDateSelected['deliveryDate'] !== NULL) {
			echo \main\DesignUi::getTitle('h3', \shop\DateUi::name($data->eDateSelected));
		}

		if($data->eDateSelected['description'] !== NULL) {
			echo '<div class="shop-block">';
				echo new \editor\EditorUi()->value($data->eDateSelected['description']);
			echo '</div>';
		}

		$details = [];

		if($data->eDateSelected->acceptOrder()) {

			if($data->cSaleCurrent->notEmpty()) {

				echo new \shop\SaleUi()->getCurrent($data->eShop, $data->eDateSelected, $data->cSaleCurrent);

				if($data->canBasket) {
					echo '<h3 class="mt-2">'.s("Passer une autre commande pour cette livraison").'</h3>';
				}

			} else {

				if(
					\shop\Shop::isEmbed() === FALSE and
					$data->eUserOnline->empty()
				) {

					echo '<div class="shop-block">';
						echo '<h3>'.s("Vous avez un compte sur la boutique ?").'  <a href="'.\shop\ShopUi::getLogInUrl().'" class="btn btn-outline-secondary" style="margin: 0.25rem 0">'.s("Connectez-vous maintenant").'</a></h3>';
						echo '<p>'.s("Si c'est votre première commande, ajoutez librement les articles à votre panier et renseignez les informations qui permettront de vous contacter à l'étape suivante !").'</p>';
					echo '</div>';

				}

				$orderPeriod = new \shop\DateUi()->getOrderPeriod($data->eDateSelected);
				$orderLimits = new \shop\DateUi()->getOrderLimits($data->eShop, $data->eDateSelected['ccPoint']);

				if($orderPeriod) {
					$details[] = Asset::icon('clock').'  '.$orderPeriod;
				}

				if($orderLimits) {
					$details[] = Asset::icon('cart').'  '.$orderLimits;
				}

				if(array_sum($data->discounts) > 0) {

					if($data->eShop['shared']) {
						$details[] = Asset::icon('check-lg').'  '.s("Vos remises commerciales chez certains producteurs seront prises en compte à l'étape suivante");
					} else {
						$discount = $data->discounts[$data->eShop['structure']['id']];
						$details[] = Asset::icon('check-lg').'  '.s("Votre remise commerciale de {value} % sera prise en compte à l'étape suivante", $discount);
					}
				}

				if($data->eDateSelected['productsApproximate']) {
					$details[] = Asset::icon('pen').'  '.s("Certains produits en vente nécessitent une pesée et le montant de votre commande est donc approximatif");
				}

				if($data->eSaleWriteReference->notEmpty()) {

					echo '<div class="shop-block">';
						echo '<h3>'.s("Bonjour {name} !", ['name' => encode($data->eSaleWriteReference['customer']->getName())]).'</h3>';
						echo '<p>';
							echo s("Vous êtes actuellement en train de modifier votre commande.");
						echo '</p>';
					echo '</div>';

				}

			}

		} else if(
			$data->eDateSelected['isDeliverable'] and
			$data->cSaleWrite->notEmpty()
		) {

			$details[] = Asset::icon('lock-fill').'  '.s("La vente est maintenant fermée, n'oubliez pas de venir chercher votre commande le {value} !", \util\DateUi::textual($data->eDateSelected['deliveryDate']));

		} else if($data->eDateSelected['isSoonOpen']) {

			$details[] = Asset::icon('clock').'  '.s("Les prises de commandes démarrent bientôt, revenez le {date} pour passer commande !", ['date' => \util\DateUi::textual($data->eDateSelected['orderStartAt'], \util\DateUi::DATE_HOUR_MINUTE)]);

		} else {

			$details[] = Asset::icon('lock-fill').'  '.s("Cette vente est désormais terminée !");

		}

		if($details) {
			echo '<p>';
				echo implode('<br/>', $details);
			echo '</p>';
		}

		echo new \catalog\OfferUi()->getList($data->eShop, $data->eDateSelected, $data->eSaleWriteReference, $data->cItemDue, $data->priceDue, $data->cCategory, $data->basketProducts, $data->canBasket, $data->saleReference);

	}

});

new AdaptativeView('/shop/public/{fqn}:dates', function($data, AjaxTemplate $t) {

	$t->qs('#shop-date-sheet .util-sheet-body')->innerHtml(new \shop\DateUi()->getDeliverySheetBody($data->eShop, $data->ccDateDelivery, $data->eDateSelected));

});

new AdaptativeView('/shop/public/{fqn}:conditions', function($data, PanelTemplate $t) {

	return new \shop\BasketUi()->getTerms($data->eShop);

});

new AdaptativeView('/shop/public/{fqn}/{date}/panier', function($data, \shop\ShopTemplate $t) {

	$uiBasket = new \shop\BasketUi();

	$t->title = $data->eShop['name'];
	$t->header = $uiBasket->getHeader($data->eShop);


	echo $uiBasket->getDeliveryTitle($data->eDate);
	echo '<div id="shop-basket-changed"></div>';
	echo $uiBasket->getSteps($data->eShop, $data->eDate, $data->step, $data->refused, $data->sharedCard);

	echo $uiBasket->getAccount($data->eUserShop);

	echo '<div id="shop-basket-summary" '.attr('onrender', 'BasketManage.loadSummary('.$data->eDate['id'].', '.($data->basketProducts === NULL ? 'null' : json_encode($data->basketProducts)).', '.($data->saleReference ? '"'.$data->saleReference.'"': 'null').', '.($data->refused ? 'true' : 'false').');').'></div>';

	if(
		$data->eUserShop->exists() and
		$data->eUserShop['phone'] === NULL
	) {

		echo '<div id="shop-basket-phone">';
			echo new \shop\BasketUi()->getPhoneForm($data->eShop, $data->eDate, $data->eUserShop);
		echo '</div>';

		$showDelivery = FALSE;

	} else {
		$showDelivery = TRUE;
	}

	echo '<div id="shop-basket-delivery" class="'.($showDelivery ? '' : 'hide').' mb-2">';

		if(
			$data->eDate['deliveryDate'] === NULL and
			$data->eShop['openingDelivery'] !== NULL
		) {

			echo  '<h2>'.s("Modalités de livraison").'</h2>';
			echo  '<div class="shop-block">';
				echo  new \editor\EditorUi()->value($data->eShop['openingDelivery']);
			echo  '</div>';

		}

		echo $uiBasket->getDeliveryForm($data->eShop, $data->eDate, $data->eDate['ccPoint'], $data->eUserShop, $data->ePointSelected);
		echo $uiBasket->getComment($data->eShop, $data->eSaleWriteReference);
		echo $uiBasket->getSubmitBasket($data->eShop, $data->eDate, $data->eSaleWriteReference, $data->eUserShop, $data->ePointSelected);

	echo '</div>';


});

new JsonView('/shop/public/{fqn}/{date}/:getBasket', function($data, AjaxTemplate $t) {

	$uiBasket = new \shop\BasketUi();

	$t->push('basketSummary', $uiBasket->getPriceChanges($data->priceChanges, $data->price, $data->approximate).$uiBasket->getSummary($data->eShop, $data->eDate, $data->eSaleWriteReference, $data->cItemReplaced, $data->cItemDue, $data->priceDue, $data->basketByStructure));
	$t->push('basketPrice', $data->price);
	$t->push('basketPriceInitial', $data->priceInitial);
	$t->push('basketPriceDue', $data->priceDue);
	$t->push('basketApproximate', $data->approximate);
	$t->push('basketProducts', $data->basketProducts);
	$t->push('basketChanged', $uiBasket->getChanged($data->eSaleWriteReference, $data->basketChanged, $data->refused));

});

new AdaptativeView('authenticateAll', function($data, \shop\ShopTemplate $t) {

	$uiBasket = new \shop\BasketUi();

	$t->title = $data->eShop['name'];
	$t->header = $uiBasket->getHeader($data->eShop);

	echo $uiBasket->getDeliveryTitle($data->eDate);
	echo $uiBasket->getSteps($data->eShop, $data->eDate, $data->step);

	echo $uiBasket->getAuthenticateAll($data->eUser);

});

new AdaptativeView('authenticateAccount', function($data, \shop\ShopTemplate $t) {

	$uiBasket = new \shop\BasketUi();

	$t->title = $data->eShop['name'];
	$t->header = $uiBasket->getHeader($data->eShop);

	echo $uiBasket->getAuthenticateAccount();

});

new AdaptativeView('/shop/public/{fqn}/{date}/paiement', function($data, \shop\ShopTemplate $t) {

	$uiBasket = new \shop\BasketUi();

	$t->title = $data->eShop['name'];
	$t->header = $uiBasket->getHeader($data->eShop);

	$cardOnlyWithdrawn = \shop\BasketUi::isCardOnlyWithdrawn($data->eShop);

	echo $uiBasket->getPaymentOrder($data->eShop, $data->eDate, $data->eSaleWriteReference, withModify: $cardOnlyWithdrawn === FALSE);
	echo $uiBasket->getSteps($data->eShop, $data->eDate, $data->step, cardOnlyWithdrawn: $cardOnlyWithdrawn);
	echo $uiBasket->getPayment($data->eShop, $data->eDate, $data->eSaleWriteReference, $data->walletOnline);

});

new AdaptativeView('sharedPayment', function($data, \shop\ShopTemplate $t) {

	$uiBasket = new \shop\BasketUi();

	$t->title = $data->eShop['name'];
	$t->header = $uiBasket->getHeader($data->eShop);

	echo $uiBasket->getPaymentOrder($data->eShop, $data->eDate, $data->eSaleWriteReference);
	echo $uiBasket->getSteps($data->eShop, $data->eDate, $data->step);
	echo $uiBasket->getSharedPayment($data->eShop, $data->eDate, $data->eSaleWriteReference, $data->cSaleWrite);

});

new AdaptativeView('/shop/public/{fqn}/{date}/carte', function($data, \shop\ShopTemplate $t) {

	$uiBasket = new \shop\BasketUi();

	$t->title = $data->eShop['name'];
	$t->header = $uiBasket->getHeader($data->eShop);

	echo $uiBasket->getPaymentOrder($data->eShop, $data->eDate, $data->eSaleWriteReference);
	echo $uiBasket->getSharedCard($data->eShop, $data->eDate, $data->eSaleWriteReference, $data->cSaleWrite);

});

new AdaptativeView('/shop/public/{fqn}/{date}/confirmation', function($data, \shop\ShopTemplate $t) {

	$uiBasket = new \shop\BasketUi();

	$t->title = $data->eShop['name'];
	$t->header = $uiBasket->getHeader($data->eShop);

	echo $uiBasket->getPaymentStatus($data->eShop, $data->eDate, $data->eSaleWriteReference);
	echo $uiBasket->getConfirmation($data->eShop, $data->eDate, $data->eSaleWriteReference, $data->cSaleWrite, $data->cItemWrite);

});

new AdaptativeView('confirmationEmpty', function($data, \shop\ShopTemplate $t) {

	$uiBasket = new \shop\BasketUi();

	$t->title = $data->eShop['name'];
	$t->header = $uiBasket->getHeader($data->eShop);

	echo '<div class="shop-block">';
		echo '<h4>'.s("Aucune commande enregistrée").'</h4>';
		if($data->eDate['deliveryDate'] !== NULL) {
			echo '<p>'.s("Nous n'avons pas retrouvé de commande enregistrée à votre nom pour la livraison du {value}.", \util\DateUi::textual($data->eDate['deliveryDate'])).'</p>';
		} else {

		}
		echo '<a href="'.\shop\ShopUi::url($data->eShop).'" class="btn btn-secondary">'.s("Revenir sur la boutique").'</a>';
	echo '</div>';

});

new AdaptativeView('confirmationCanceled', function($data, \shop\ShopTemplate $t) {

	$uiBasket = new \shop\BasketUi();

	$t->title = $data->eShop['name'];
	$t->header = $uiBasket->getHeader($data->eShop);

	echo $uiBasket->getConfirmationCanceled($data->eShop, $data->eSaleCanceled['checkoutStatus'] === \payment\Payment::PAID);

});

new AdaptativeView('/shop/public/{fqn}/{date}/:doCreateSale', function($data, AjaxTemplate $t) {

	$t->js()->eval('BasketManage.deleteBasket('.$data->eDate['id'].')');

	$t->redirect($data->url);

});

new AdaptativeView('/shop/public/{fqn}/{date}/:doUpdateSale', function($data, AjaxTemplate $t) {

	$t->js()->eval('BasketManage.deleteBasket('.$data->eDate['id'].')');

	$t->redirect($data->url);

});

new AdaptativeView('/shop/public/{fqn}/{date}/:doCancelCustomer', function($data, AjaxTemplate $t) {

	$t->js()->eval('BasketManage.deleteBasket('.$data->eDate['id'].')');
	$t->redirect(\shop\ShopUi::dateUrl($data->eShop, $data->eDate).'?success=selling\\Sale::userCanceled');

});

new AdaptativeView('/shop/public/{fqn}/{date}/:doUpdatePhone', function($data, AjaxTemplate $t) {

	if($data->e['phone'] !== NULL) {

		$t->js()->success('shop', 'Sale::phone');
		$t->qs('#shop-basket-phone')->remove();
		$t->qs('#shop-basket-delivery')->removeClass('hide');
		$t->qs('#shop-basket-address-phone')->innerHtml(encode($data->e['phone']));

	}

});

new AdaptativeView('/shop/public/{fqn}/{date}/:doUpdateAddress', function($data, AjaxTemplate $t) {

	// L'adresse a bien été renseignée
	if($data->e->hasDeliveryAddress()) {

		$t->js()->success('shop', 'Sale::address');
		$t->qs('#shop-basket-address')->remove();
		$t->qs('#shop-basket-submit')->removeClass('hide');
		$t->qs('#shop-basket-address-wrapper')->innerHtml(new \shop\BasketUi()->getAddress($data->e));

	}

});
?>
