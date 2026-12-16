<?php
namespace shop;

/**
 * L'entrée d'un producteur sur une boutique collective, pour les tests de parents différents (`\dev\ApiTest`,
 * `\catalog\CatalogFixtureTest`, `ShopSharedFixtureTest`, `\amap\SubscriptionFixtureTest`). Un trait hors d'un
 * `.t.php`, chargé par `require_once`, comme `base/structure/test/StructureConnectionFixture.php`, dont la classe
 * qui l'utilise, ou son parent, fait aussi `use` : `inStructure()` vient de lui.
 *
 * Le produit joue `ShopLib::joinShared()` à l'entrée d'un producteur (`base/structure/lib/Invite.l.php`,
 * `commercialisation/amap/lib/Producer.l.php`). Le décor en reprend le corps sous la structure qui entre, sans
 * la notification à la propriétaire (`NotificationLib::shareJoined()`) : un décor pose une participation, il
 * n'éprouve pas ce que la propriétaire en apprend.
 */
trait ShareFixture {

	protected function joinAsProducer(Shop $eShop, \structure\Structure $eStructureProducer): void {

		$this->inStructure($eStructureProducer, function() use($eShop, $eStructureProducer) {

			$eShare = new Share([
				'shop' => $eShop,
				'structure' => $eStructureProducer
			]);

			try {

				ShareLib::create($eShare);

				// Refusée au plafond (`ShareLib::create()`), la participation n'existe pas et rien ne la suit
				if($eShare->exists() === FALSE) {
					return;
				}

				ShareLib::clearCache($eShop);

				\structure\FeatureLib::updateFeature($eStructureProducer, 'hasShops', TRUE);

			} catch(\DuplicateException) {
			}

		});

	}

}
?>
