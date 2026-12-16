<?php
/**
 * La souscription en ligne que le client abandonne depuis son espace client, avant de l'avoir payée. Seul le client
 * de la vente y passe (`Sale::canCustomer()`), et la vente se relit parmi ses souscriptions en attente
 * (`PassLib::getBasketByUser()`) : une vente qui a quitté le panier est introuvable.
 */
new Page(function($data) {

		\user\ConnectionLib::checkLogged();

		$eSale = \selling\SaleLib::getById(POST('id'), ['id', 'customer' => ['user'], 'profile'])->validate('canCustomer');

		$data->eSale = \pass\PassLib::getBasketByUser($data->eUserOnline, $eSale);

		if($data->eSale->empty()) {
			throw new NotExistsAction();
		}

	})
	->post('doCancel', function($data) {

		// Une page de carte payée entre-temps garde la vente : l'avis fera naître l'abonnement, que la confirmation attend
		if(\pass\PassLib::cancelBasket($data->eSale) === FALSE) {
			throw new RedirectAction(\pass\SubscribeUi::url($data->eSale['shop'], $data->eSale['eOffer'], '/confirmation'));
		}

		throw new ReloadAction('pass', 'Pass::basketCanceled');

	});
?>
