<?php
namespace shop;

class ShopBannerLib extends \media\MediaLib {

	protected $type = 'shop-banner';

	public function buildElement(): Shop {

		$eShop = POST('id', 'shop\Shop');

		if($eShop->empty()) {
			throw new \NotExistsAction('Shop');
		}

		// La ligne se lit dans la structure qui la porte, ouverte avant le droit, qui se juge ensuite sur elle
		\structure\StructureLib::connectByIds(Shop::model(), [$eShop['id']]);

		if(
			Shop::model()
				->select(Shop::getSelection())
				->get($eShop) === FALSE
		) {
			throw new \NotExistsAction('Shop');
		}

		// L'utilisateur n'est pas le propriétaire de la ferme
		if($eShop->assertWrite() === FALSE) {

			throw new \NotAllowedAction();

		}

		return $eShop;

	}

}
?>
