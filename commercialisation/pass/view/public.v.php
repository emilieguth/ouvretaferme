<?php
new AdaptativeView('/shop/public/{fqn}/abonnement/{offer}', function($data, \shop\ShopTemplate $t) {

	$t->title = $data->eOffer['name'];
	$t->header = new \shop\BasketUi()->getHeader($data->eShop);

	echo new \pass\SubscribeUi()->getCreate($data->eShop, $data->eOffer, $data->cPoint, $data->ePointSelected, $data->eUserShop, $data->private);

});

new AdaptativeView('authenticate', function($data, \shop\ShopTemplate $t) {

	$t->title = $data->eOffer['name'];
	$t->header = new \shop\BasketUi()->getHeader($data->eShop);

	echo new \pass\SubscribeUi()->getAuthenticate($data->eOffer, $data->eUser);

});

new AdaptativeView('unavailable', function($data, \shop\ShopTemplate $t) {

	$t->title = $data->eShop['name'];
	$t->header = new \shop\BasketUi()->getHeader($data->eShop);

	echo new \pass\SubscribeUi()->getUnavailable($data->eShop);

});

new AdaptativeView('/shop/public/{fqn}/abonnement/{offer}/paiement', function($data, \shop\ShopTemplate $t) {

	$t->title = $data->eOffer['name'];
	$t->header = new \shop\BasketUi()->getHeader($data->eShop);

	echo new \pass\SubscribeUi()->getPayment($data->eShop, $data->eOffer, $data->eSale);

});

new AdaptativeView('/shop/public/{fqn}/abonnement/{offer}/confirmation', function($data, \shop\ShopTemplate $t) {

	$t->title = $data->eShop['name'];
	$t->header = new \shop\BasketUi()->getHeader($data->eShop);

	echo new \pass\SubscribeUi()->getConfirmation($data->eSale, $data->cDelivery, $data->checkoutWaiting);

});

new AdaptativeView('confirmationCanceled', function($data, \shop\ShopTemplate $t) {

	$t->title = $data->eShop['name'];
	$t->header = new \shop\BasketUi()->getHeader($data->eShop);

	echo new \shop\BasketUi()->getConfirmationCanceled($data->eShop, $data->eSale['checkoutStatus'] === \payment\Payment::PAID);

});
?>
