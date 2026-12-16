<?php
namespace pass;

class ShopObserverUi {

	public static function getPublicOffersUi(\shop\Shop $eShop, array $offers): string {
		return new SubscribeUi()->getList($eShop, $offers['pass']);
	}

}
?>
