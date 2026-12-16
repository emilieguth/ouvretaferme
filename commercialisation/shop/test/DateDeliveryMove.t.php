<?php
namespace shop;

/**
 * Une vente de boutique est livrée à la date de son créneau. Quand le créneau change de date de
 * livraison, `DateLib::update()` déplace ses ventes encore ouvertes, et leurs articles avec elles,
 * par `SaleLib::updateDeliveredAtByDate()`. Une vente livrée ou annulée garde la sienne.
 *
 * Relevé le 11/11 sur une boutique collective : un créneau avancé du 20 au 10 novembre gardait ses
 * 42 ventes au 20, l'API les rendait au 20 pendant que l'écran disait le créneau terminé le 10.
 *
 * Le décor pose un créneau qui porte à la fois une vente ouverte et une vente livrée, chacune avec un article à
 * la date du créneau : c'est la frontière que le test éprouve.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=shop file=DateDeliveryMove
 */
class DateDeliveryMoveTest extends ShopPageFixtureTest {

	public function testOpenSalesFollowTheDateAndDeliveredOnesStay(): void {

		$eShop = $this->createShop();
		$eDateCreated = $this->createDate($eShop, 5);

		foreach([\selling\Sale::CONFIRMED, \selling\Sale::DELIVERED] as $status) {
			$this->createItem($this->createSale($eShop, $eDateCreated, $status));
		}

		$itemsBefore = \selling\Item::model()
			->whereShopDate($eDateCreated)
			->whereDeliveredAt($eDateCreated['deliveryDate'])
			->count();

		if($this->assertDecorPresent($itemsBefore === 2, 'un article par vente, à la date du créneau') === FALSE) {
			return;
		}

		$eDate = DateLib::getById($eDateCreated['id']);

		$deliveredAtBefore = \selling\Sale::model()
			->select(['id', 'deliveredAt'])
			->whereShopDate($eDate)
			->getCollection()
			->getColumn('deliveredAt', 'id');

		$deliveryDate = date('Y-m-d', strtotime($eDate['deliveryDate'].' + 3 days'));

		$eDate['deliveryDate'] = $deliveryDate;

		DateLib::update($eDate, ['deliveryDate']);

		$cSale = \selling\Sale::model()
			->select(['id', 'deliveredAt', 'preparationStatus', 'invoice', 'closed'])
			->whereShopDate($eDate)
			->getCollection();

		$moved = 0;
		$kept = 0;

		foreach($cSale as $eSale) {

			$open = (
				in_array($eSale['preparationStatus'], [\selling\Sale::BASKET, \selling\Sale::CONFIRMED, \selling\Sale::PREPARED]) and
				$eSale['invoice']->empty() and
				$eSale['closed'] === FALSE
			);

			if($open) {

				$this->assertEquals($deliveryDate, $eSale['deliveredAt'], 'la vente ouverte #'.$eSale['id'].' n\'a pas suivi son créneau');

				$itemsLeft = \selling\Item::model()
					->whereSale($eSale)
					->whereDeliveredAt('!=', $deliveryDate)
					->count();

				$this->assertEquals(0, $itemsLeft, 'des articles de la vente #'.$eSale['id'].' sont restés à l\'ancienne date');

				$moved++;

			} else {

				$this->assertEquals($deliveredAtBefore[$eSale['id']], $eSale['deliveredAt'], 'la vente #'.$eSale['id'].' ('.$eSale['preparationStatus'].') a changé de date de livraison');

				$kept++;

			}

		}

		$this->assertTrue($moved > 0, 'aucune vente ouverte éprouvée');
		$this->assertTrue($kept > 0, 'aucune vente livrée éprouvée');

	}

	/** Un article libre, que `ItemLib::createCollection()` date de la livraison de sa vente. */
	private function createItem(\selling\Sale $eSale): void {

		$eSale['vatApplication'] = \selling\Sale::NORMAL;

		// Sans build() : il vérifierait le produit et les bornes des montants, et l'article ne sert qu'à suivre ou non sa vente
		\selling\ItemLib::createCollection($eSale, new \Collection([
			new \selling\Item([
				'sale' => $eSale,
				'structure' => $eSale['structure'],
				'product' => new \product\Product(),
				'unit' => new \product\Unit(),
				'nature' => \selling\Item::GOOD,
				'name' => 'Article de la vente '.$eSale['id'],
				'unitPrice' => 3.0,
				'unitPriceInitial' => NULL,
				'packaging' => NULL,
				'locked' => \selling\Item::PRICE,
				'organic' => \product\Product::NO,
				'qualities' => new \Set(),
				'number' => 2.0,
				'price' => 6.0,
				'vatRate' => 5.5,
			])
		]));

	}

}
?>
