<?php
namespace pass;

/**
 * Ce que valent à une date les livraisons faites et celles qui restent d'un abonnement (`DeliveryLib::getSharesAt()`),
 * mesuré par les parts de chaque livraison, que la clôture lit à la place du prorata du nombre de livraisons.
 *
 * L'offre du décor vaut 30,00 € en 6 livraisons de 5,00 €, une courgette à 2,70 € à 5,5 % et deux salades à 4,00 € à
 * 20 % : la courgette prend 7,57 € de la souscription, 1,26 € par livraison et 1,27 € à la troisième, les salades
 * 22,43 €, 3,74 € par livraison et 3,73 € à la troisième (`DeliveryLib::getShares()`, centimes au plus fort reste).
 *
 * Lancement : dev/test package=pass file=SharesAt
 */
class SharesAtTest extends PassFixtureTest {

	/**
	 * Trois livraisons faites sur six, à deux taux : 3,79 € de courgettes et 11,21 € de salades livrés, la troisième
	 * livraison donnant le centime au plus fort reste, 3,78 € et 11,22 € qui restent, chaque taux ramené à son hors taxe.
	 */
	public function testTwoRates(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$this->done($ePass, [1, 2, 3]);

		$this->assertEquals(
			[
				'deliveredTtc' => 15.0,
				'delivered' => ['5.5' => 3.59, '20' => 9.34],
				'remaining' => ['5.5' => 3.58, '20' => 9.35],
			],
			DeliveryLib::getSharesAt($this->eStructure, [$ePass['id']], \Clock::date())[$ePass['id']] ?? [],
			'les parts des livraisons faites et de celles qui restent, taux par taux'
		);

	}

	/**
	 * 10,00 € en 6 livraisons : cinq parts de 1,66 € et une dernière de 1,70 €. Cinq faites, la sixième annulée par un
	 * avoir du jour : 8,30 € livrés, là où le prorata du nombre de livraisons dirait 8,33 €, et rien ne reste. La
	 * veille, rien n'est livré et l'avoir n'est pas encore facturé : les six livraisons restent.
	 */
	public function testPriceNotDivisible(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'price' => 10.0], [$this->getProduct()['id'] => 1]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$this->done($ePass, [1, 2, 3, 4, 5]);

		$eDelivery = $this->getDelivery($ePass, 6);

		if($this->assertTrue(DeliveryLib::cancel($eDelivery), 'décor : la sixième livraison annulée par son avoir') === FALSE) {
			return;
		}

		$this->assertEquals(
			['deliveredTtc' => 8.3, 'delivered' => ['5.5' => 7.87], 'remaining' => []],
			DeliveryLib::getSharesAt($this->eStructure, [$ePass['id']], \Clock::date())[$ePass['id']] ?? [],
			'les cinq parts de 1,66 €, la sixième rendue par l\'avoir du jour'
		);

		$this->assertEquals(
			['deliveredTtc' => 0.0, 'delivered' => [], 'remaining' => ['5.5' => 9.48]],
			DeliveryLib::getSharesAt($this->eStructure, [$ePass['id']], date('Y-m-d', strtotime(\Clock::date().' -1 day')))[$ePass['id']] ?? [],
			'la veille, les livraisons faites du jour et l\'annulée par un avoir du jour restent'
		);

	}

	/**
	 * La première livraison a sa vente, née de « Créer les ventes » sous un autre partage, à 1,20 € de courgette et
	 * 3,80 € de salades : sa part se lit sur sa vente, les autres sur `getShares()`. Il reste 7,51 € de courgettes,
	 * et non 7,57 €.
	 */
	public function testDeliverySold(): void {

		$ePass = $this->subscribe($this->createOffer());

		$eDelivery = $this->getDelivery($ePass, 1);

		if($this->assertEquals(1, DeliveryLib::createSales($this->eStructure, $eDelivery['date']), 'décor : la vente de la première livraison') === FALSE) {
			return;
		}

		$eDelivery = $this->getDelivery($ePass, 1);
		$cItem = \selling\Item::model()
			->select(['id', 'price'])
			->whereSale($eDelivery['sale'])
			->sort(['id' => SORT_ASC])
			->getCollection();

		if($this->assertEquals([1.26, 3.74], array_map(fn($price) => (float)$price, array_values($cItem->getColumn('price'))), 'décor : une ligne par produit, à sa part') === FALSE) {
			return;
		}

		$prices = [1.20, 3.80];

		foreach($cItem as $eItem) {
			// Sans build() : aucune route de la vente ne change les lignes d'une vente de livraison, le décor pose le partage d'une vente créée avant que le prix d'une livraison soit arrondi une seule fois
			\selling\Item::model()->update($eItem, ['price' => array_shift($prices)]);
		}

		$this->assertEquals(
			['deliveredTtc' => 0.0, 'delivered' => [], 'remaining' => ['5.5' => 7.12, '20' => 18.74]],
			DeliveryLib::getSharesAt($this->eStructure, [$ePass['id']], \Clock::date())[$ePass['id']] ?? [],
			'la livraison vendue se lit sur sa vente, 7,51 € de courgettes et 22,49 € de salades'
		);

	}

	/** Une livraison décalée reste : les six parts restent entières, 7,57 € de courgettes et 22,43 € de salades. */
	public function testDeliveryMoved(): void {

		$ePass = $this->subscribe($this->createOffer());

		$eDelivery = $this->getDelivery($ePass, 1);
		$moves = DeliveryLib::getMoveDates($eDelivery);
		$eDelivery['date'] = end($moves);

		if($this->assertTrue(DeliveryLib::move($eDelivery), 'décor : la première livraison décalée') === FALSE) {
			return;
		}

		$this->assertEquals(
			['deliveredTtc' => 0.0, 'delivered' => [], 'remaining' => ['5.5' => 7.18, '20' => 18.69]],
			DeliveryLib::getSharesAt($this->eStructure, [$ePass['id']], end($moves))[$ePass['id']] ?? [],
			'la livraison décalée reste avec les autres'
		);

	}

	/**
	 * Résilié sans règlement ni livraison prise : la vente est annulée et les six livraisons le sont sans avoir
	 * (`PassLib::cancel()`). Leurs parts restent, la vente annulée n'étant plus lue par la clôture
	 * (`ClosingAccrualLib::getPassSales()`, ventes livrées seulement).
	 */
	public function testCanceledNothingTaken(): void {

		$ePass = $this->subscribe($this->createOffer());

		if($this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => 0])), 'décor : résilié sans rien de pris') === FALSE) {
			return;
		}

		$this->assertEquals(\selling\Sale::CANCELED, \selling\SaleLib::getById($ePass['sale']['id'])['preparationStatus'], 'la vente est annulée');
		$this->assertEquals(0, \selling\Sale::model()->whereDuplicateOf($ePass['sale'])->count(), 'aucun avoir');

		$this->assertEquals(
			['deliveredTtc' => 0.0, 'delivered' => [], 'remaining' => ['5.5' => 7.18, '20' => 18.69]],
			DeliveryLib::getSharesAt($this->eStructure, [$ePass['id']], \Clock::date())[$ePass['id']] ?? [],
			'les six livraisons annulées sans avoir restent'
		);

	}

	/** L'abonnement de la structure ne se lit pas sous une autre structure. */
	public function testStructureForeign(): void {

		if($this->requireStructureForeign() === FALSE) {
			return;
		}

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$this->done($ePass, [1]);

		$this->assertTrue(isset(DeliveryLib::getSharesAt($this->eStructure, [$ePass['id']], \Clock::date())[$ePass['id']]), 'témoin : lu sous sa structure');
		$this->assertEquals([], DeliveryLib::getSharesAt($this->getStructureForeign(), [$ePass['id']], \Clock::date()), 'rien sous une autre');

	}

	// « Marquer livrée » les livraisons des positions données
	private function done(Pass $ePass, array $positions): void {

		foreach($positions as $position) {
			$this->assertTrue(DeliveryLib::done($this->getDelivery($ePass, $position)), 'décor : la livraison '.$position.' faite');
		}

	}

	private function getDelivery(Pass $ePass, int $position): Delivery {

		return Delivery::model()
			->select(Delivery::getSelection() + ['pass' => Pass::getSelection()])
			->wherePass($ePass)
			->wherePosition($position)
			->get();

	}

}
?>
