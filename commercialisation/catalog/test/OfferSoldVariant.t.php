<?php
namespace catalog;

/**
 * Une variante vendue sur un créneau qui ne la propose plus.
 *
 * Signalé en production le 24/09 (« Undefined array key "type" », boutique 1817, créneau 21313) :
 * l'onglet des ventes d'une livraison reconstitue depuis les ventes les produits vendus absents des
 * offres (`aggregateBySales()`). Ces offres ne portaient pas de type, et quand l'une d'elles est une
 * variante dont la famille n'est pas proposée, la porteuse de la famille (`getFamilyCarrier()`) le
 * lisait sur elle.
 *
 * Décor : une famille de deux produits, une vente et un article de la variante, posés dans la transaction de la
 * méthode.
 *
 * Lancement : dev/test package=product file=OfferSoldVariant
 */
class OfferSoldVariantTest extends CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new OfferModel();
	}

	/** Une vente confirmée qui porte une variante, dont la famille n'est proposée sur aucun créneau. */
	private function getSale(): \selling\Sale {

		$eProductFamily = $this->createProduct('Courge du décor');
		$eProductVariant = $this->createProduct('Courge du décor, butternut', ['variantOf' => $eProductFamily]);

		$eSale = $this->createSale(properties: ['preparationStatus' => \selling\Sale::CONFIRMED]);

		$this->createItem($eSale, $eProductVariant);

		return $eSale;

	}

	public function testSoldVariantTakesTheDateType(): void {

		$eSale = $this->getSale();

		foreach([\shop\Date::PRO, \shop\Date::PRIVATE] as $type) {

			$eDate = new \shop\Date([
				'type' => $type,
				'cxSale' => new \Collection([$eSale['id'] => $eSale])
			]);

			$cOffer = OfferLib::aggregateBySales($eDate);

			$this->assertTrue($cOffer->notEmpty(), 'la vente '.$eSale['id'].' ne rend aucune offre');

			foreach($cOffer as $eOffer) {
				$this->assertEquals($type, $eOffer['type'], 'offre reconstituée sans le type du créneau (produit '.$eOffer['product']['id'].')');
			}

			$cOfferOrdered = OfferLib::reorderVariants($cOffer, OfferLib::getFamilyProducts($cOffer));

			$cOfferCarrier = $cOfferOrdered->find(fn($eOffer) => $eOffer->offsetExists('id') === FALSE);

			$this->assertTrue($cOfferCarrier->notEmpty(), 'aucune famille rangée depuis la vente '.$eSale['id']);

			foreach($cOfferCarrier as $eOfferCarrier) {
				$this->assertEquals($type, $eOfferCarrier['type'], 'porteuse de famille sans le type du créneau (produit '.$eOfferCarrier['product']['id'].')');
			}

		}

	}

}
?>
