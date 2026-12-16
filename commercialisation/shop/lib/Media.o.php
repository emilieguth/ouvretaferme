<?php
namespace shop;

class MediaObserverLib {

	public static function getTypes(): array {

		return [

			'shop-logo' => [
				'class' => 'shop\ShopLogo',
				'element' => 'shop\Shop',
				'field' => 'logo'
			] + \media\MediaSetting::getLogoFormat(),

			'shop-banner' => [
				'class' => 'shop\ShopBanner',
				'element' => 'shop\Shop',
				'field' => 'banner'
			] + \media\MediaSetting::getBannerFormat(),

		];

	}

}
?>
