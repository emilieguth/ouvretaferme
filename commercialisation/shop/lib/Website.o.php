<?php
namespace shop;

class WebsiteObserverLib {

	public static function getWidgets(\website\Website $eWebsite): array {

		return [
			'shop' => fn(array $values) => self::getShopWidgets($eWebsite, $values, 'limited'),
			'fullShop' => fn(array $values) => self::getShopWidgets($eWebsite, $values, 'full'),
		];

	}

	/**
	 * @param array<string, ?int> $values La boutique désignée par chaque code de la page
	 * @return array<string, \Closure>
	 */
	private static function getShopWidgets(\website\Website $eWebsite, array $values, string $mode): array {

		$cShop = ShopLib::getByIds(array_values(array_unique(array_filter($values, fn(?int $id) => $id !== NULL))), index: 'id');

		return array_map(fn(?int $id) => self::getShopWidget($eWebsite, ($id !== NULL and $cShop->offsetExists($id)) ? $cShop[$id] : new Shop(), $mode), $values);

	}

	private static function getShopWidget(\website\Website $eWebsite, Shop $eShop, string $mode): \Closure {

		if($eShop->empty()) {
			return fn() => '';
		}

		// Pas les accès en écriture sur la boutique
		if(
			$eShop['shared'] === FALSE and
			$eShop['structure']->is($eWebsite['structure']) === FALSE
		) {
			return fn() => '';
		}

		return fn() => new ShopUi()->getEmbedScript($eShop, $mode);

	}

}
?>
