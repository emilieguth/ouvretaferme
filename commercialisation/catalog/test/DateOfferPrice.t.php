<?php
namespace catalog;

/**
 * Le prix d'un produit posé directement sur une livraison, cadenas fermé.
 *
 * Le cadenas fermé annonce « Le prix de base du produit est utilisé » : une livraison à venir suit
 * donc le prix et les paliers du produit quand la fiche change, et le cadenas qui se referme les
 * reprend tous les deux. Une livraison passée garde les prix auxquels elle a vendu, et une offre au
 * prix propre ne bouge pas. Signalé le 15/11/2026 : une remise sur volume posée sur la fiche
 * n'arrivait pas dans la boutique.
 *
 * Décor : la structure de `CatalogFixtureTest`, une livraison à venir et une passée, sans catalogue.
 * Tout est posé dans la transaction de la méthode.
 *
 * Lancement : dev/test package=catalog file=DateOfferPrice
 */
class DateOfferPriceTest extends CatalogFixtureTest {

	const STEPS = [
		['from' => 10.0, 'price' => 2.0]
	];

	const STEPS_OTHER = [
		['from' => 10.0, 'price' => 3.5]
	];

	protected function getTransactionModel(): \ModuleModel {
		return new OfferModel();
	}

	public function testUpcomingDateFollowsProduct(): void {

		$this->setClock('2026-11-15 12:00:00');

		$eProduct = $this->getProduct();

		$eShop = $this->createShop('Boutique des prix '.uniqid());

		$eDateUpcoming = $this->createDate($eShop, '2026-11-23', [
			['product' => $eProduct, 'price' => $eProduct['privatePrice']],
			['product' => $this->getProductOther(), 'price' => 9.99]
		]);
		$eDatePast = $this->createDate($eShop, '2026-11-09', [
			['product' => $eProduct, 'price' => $eProduct['privatePrice']]
		]);

		$eOfferUpcoming = $this->getOffer($eDateUpcoming, $eProduct);
		$eOfferOwn = $this->getOffer($eDateUpcoming, $this->getProductOther());
		$eOfferPast = $this->getOffer($eDatePast, $eProduct);

		$this->assertEquals(Offer::PRODUCT, $eOfferUpcoming['priceSource'], 'le cadenas est fermé');
		$this->assertEquals(Offer::OFFER, $eOfferOwn['priceSource'], 'celle-là a son prix propre');

		$fw = new \FailWatch();
		$eProduct->build(['privatePriceSteps'], ['privatePriceSteps' => self::STEPS], new \PropertyList('update'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		// Le prix se pose sans build() : ce cas éprouve sa descente sur les offres, pas sa saisie
		$eProduct['privatePrice'] = 2.5;

		\product\ProductLib::update($eProduct, ['privatePrice', 'privatePriceSteps']);

		$eOfferUpcoming = $this->getOffer($eDateUpcoming, $eProduct);
		$this->assertEquals(2.5, $eOfferUpcoming['price'], 'la livraison à venir prend le prix du produit');
		$this->assertEquals(self::STEPS, $eOfferUpcoming['priceSteps'], 'et sa remise sur volume');

		$eOfferPast = $this->getOffer($eDatePast, $eProduct);
		$this->assertEquals(2.7, $eOfferPast['price'], 'la livraison passée garde son prix');
		$this->assertEquals([], $eOfferPast['priceSteps'], 'et ses paliers');

		$this->assertEquals(9.99, $this->getOffer($eDateUpcoming, $this->getProductOther())['price'], 'le prix propre ne bouge pas');

	}

	public function testClosingTheLockTakesTheSteps(): void {

		$this->setClock('2026-11-15 12:00:00');

		$eProductOther = $this->getProductOther();

		$eShop = $this->createShop('Boutique du cadenas '.uniqid());

		$eDate = $this->createDate($eShop, '2026-11-23', [
			['product' => $eProductOther, 'price' => 9.99]
		]);

		$fw = new \FailWatch();
		$eProductOther->build(['privatePriceSteps'], ['privatePriceSteps' => self::STEPS_OTHER], new \PropertyList('update'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::update($eProductOther, ['privatePriceSteps']);

		$eOffer = $this->getOffer($eDate, $eProductOther);
		$this->assertEquals([], $eOffer['priceSteps'], 'au prix propre, la fiche ne descend pas');

		$fw = new \FailWatch();
		$eOffer->build(['priceSource'], ['priceSource' => Offer::PRODUCT], new \PropertyList('update'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		OfferLib::update($eOffer, ['priceSource']);

		$eOffer = $this->getOffer($eDate, $eProductOther);
		$this->assertEquals(4.0, $eOffer['price'], 'le cadenas refermé reprend le prix du produit');
		$this->assertEquals(self::STEPS_OTHER, $eOffer['priceSteps'], 'et sa remise sur volume');

	}

	private function getOffer(\shop\Date $eDate, \product\Product $eProduct): Offer {

		return Offer::model()
			->select(Offer::getSelection())
			->whereDate($eDate)
			->whereProduct($eProduct)
			->get();

	}

	private function createDate(\shop\Shop $eShop, string $deliveryDate, array $offers): \shop\Date {

		$cOffer = new \Collection();

		foreach($offers as $offer) {

			$cOffer[] = new Offer($offer + [
				'catalog' => new Catalog(),
				'priceInitial' => NULL
			]);

		}

		$eDate = new \shop\Date([
			'shop' => $eShop,
			'type' => \shop\Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => \shop\Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', strtotime($deliveryDate.' -7 day')),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime($deliveryDate.' -1 day')),
			'deliveryDate' => $deliveryDate,
			'points' => [],
			'catalogs' => NULL,
			'source' => 'date-direct',
			'cOffer' => $cOffer
		]);

		\shop\DateLib::create($eDate);

		return $eDate;

	}

}
?>
