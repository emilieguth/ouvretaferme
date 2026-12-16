<?php
namespace shop;

class ShopLogoUi extends \media\MediaUi {

	protected $type = 'shop-logo';
	protected bool $crop = FALSE;

	protected function getCameraContent(\Element $eElement, int|string|null $size = NULL, int|string|null $width = NULL, int|string|null $height = NULL): string {
		return ShopUi::getLogo($eElement, $size);
	}

}
?>
