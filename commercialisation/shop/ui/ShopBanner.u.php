<?php
namespace shop;

class ShopBannerUi extends \media\MediaUi {

	protected $type = 'shop-banner';

	protected function getCameraContent(\Element $eElement, int|string|null $size = NULL, int|string|null $width = NULL, int|string|null $height = NULL): string {
		return ShopUi::getBanner($eElement, $width);
	}

}
?>
