<?php
namespace selling;

/**
 * Trois gardes du lot L2c de caisse autour de la vie d'un marché.
 *
 * L'annulation d'un marché qui vend se juge comme sa clôture, sous les mêmes verrous : ses ventes en cours sans
 * montant s'annulent avec lui, et un montant au TPE, un règlement encaissé, une vente en cours qui compte, une vente
 * encaissée pendant l'attente ou un service d'appareil ouvert la refusent.
 *
 * Un marché qui a reçu un appareil ne se supprime pas : les services et mises de côté sont signés sous lui.
 *
 * Le recalcul du marché (MarketLib::updateSaleMarket()) ne touche ni un marché clos, dont les totaux sont signés,
 * ni un marché qui prépare, dont les articles portent les quantités prévues. Il continue sur un marché qui ouvre.
 *
 * Lancement : dev/test package=selling file=MarketCancel
 */
class MarketCancelTest extends MarketDeviceFixtureTest {

	const KEY = '1d2e3f40-5162-4738-89a0-b1c2d3e4f506';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	protected function openMarket(): Sale {
		return $this->createMarket(['preparationStatus' => Sale::SELLING]);
	}

	protected function createSaleDraft(Sale $eSaleMarket, ?float $unitPrice = NULL): Sale {

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket(SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue($fw->ok(), 'vente du décor refusée : '.json_encode($fw->get()));

		if($unitPrice !== NULL) {

			$create = $this->callApi('POST', 'marketSaleItem', body: [
				'sale' => $eSale['id'],
				'parent' => $this->getItemParent($eSaleMarket['id'])['id'],
				'locked' => Item::PRICE,
				'number' => 1,
				'unitPrice' => $unitPrice,
				'unitPriceInitial' => NULL,
				'price' => NULL,
				'packaging' => NULL
			]);

			$this->assertEquals(201, $create['status'], json_encode($create['body']));

		}

		return SaleLib::getById($eSale['id']);

	}

	protected function cancel(Sale $eSaleMarket): array {

		$fw = new \FailWatch();

		$canceled = SaleLib::updatePreparationStatus(SaleLib::getById($eSaleMarket['id']), Sale::CANCELED);

		return [$canceled, $fw];

	}

	protected function getStatus(Sale $eSale): string {

		return Sale::model()
			->whereId($eSale)
			->getValue('preparationStatus');

	}

	protected function getItemNumber(Sale $eSaleMarket): float {

		return Item::model()
			->whereId($this->getItemParent($eSaleMarket['id']))
			->getValue('number');

	}

	/**
	 * Le décor des gardes du recalcul pose l'état d'un marché et la quantité de son article sans passer par les
	 * Libs : build() et les accept* refuseraient de remettre en préparation un marché qui a des ventes, ou de
	 * réécrire l'article d'un marché clos, et c'est précisément ce que le test éprouve.
	 */
	protected function forceMarket(Sale $eSaleMarket, string $preparationStatus, float $number): void {

		Sale::model()->update($eSaleMarket, ['preparationStatus' => $preparationStatus]);
		Item::model()->update($this->getItemParent($eSaleMarket['id']), ['number' => $number]);

	}

	public function testCancelTakesTheEmptyDraftsAlong(): void {

		$eSaleMarket = $this->openMarket();
		$eSaleDraft = $this->createSaleDraft($eSaleMarket);

		[$canceled, $fw] = $this->cancel($eSaleMarket);

		$this->assertTrue($canceled and $fw->ok(), json_encode($fw->get()));
		$this->assertEquals(Sale::CANCELED, $this->getStatus($eSaleMarket));
		$this->assertEquals(Sale::CANCELED, $this->getStatus($eSaleDraft), 'la vente en cours vide s\'annule avec le marché');

	}

	public function testCancelIsRefusedLikeTheClosing(): void {

		$eSaleMarket = $this->openMarket();
		$eSaleDraft = $this->createSaleDraft($eSaleMarket, 2.0);

		[$canceled, $fw] = $this->cancel($eSaleMarket);

		$this->assertTrue($canceled === FALSE and $fw->has('Market::saleUnfinished'), 'une vente en cours qui compte : '.json_encode($fw->get()));
		$this->assertEquals(Sale::SELLING, $this->getStatus($eSaleMarket));
		$this->assertEquals(Sale::DRAFT, $this->getStatus($eSaleDraft));

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		[$canceled, $fw] = $this->cancel($eSaleMarket);

		$this->assertTrue($canceled === FALSE and $fw->has('Market::deviceOpenCancel'), 'un service ouvert : '.json_encode($fw->get()));
		$this->assertEquals(Sale::SELLING, $this->getStatus($eSaleMarket));

	}

	/** La page ne propose plus l'annulation dès qu'une vente est encaissée, et le Lib le rejuge sous verrou. */
	public function testCancelIsRefusedOnceASaleIsDelivered(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$eSale = $this->sendFromDevice($eSaleMarket, [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => 1,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 11:00:00',
		]);

		$this->assertTrue($eSale->exists(), 'la vente est reçue');

		$this->returnService($eMarketDevice, 1);

		[$canceled, $fw] = $this->cancel($eSaleMarket);

		$this->assertTrue($canceled === FALSE and $fw->has('Market::saleSold'), json_encode($fw->get()));
		$this->assertEquals(Sale::SELLING, $this->getStatus($eSaleMarket));

	}

	/** Le refus d'un marché qui vend ne défait pas ses voisines d'un lot : il s'annule seul, et le lot entier est refusé. */
	public function testMarketIsCanceledAlone(): void {

		$eSaleMarketFree = $this->openMarket();
		$eSaleMarketBusy = $this->openMarket();
		$this->takeService($eSaleMarketBusy, self::KEY);

		$fw = new \FailWatch();

		$canceled = SaleLib::updatePreparationStatusCollection(new \Collection([
			SaleLib::getById($eSaleMarketFree['id']),
			SaleLib::getById($eSaleMarketBusy['id']),
		]), Sale::CANCELED);

		$this->assertTrue($canceled === FALSE and $fw->has('Sale::market.cancelAlone'), json_encode($fw->get()));
		$this->assertEquals(Sale::SELLING, $this->getStatus($eSaleMarketFree), 'la voisine du lot reste en vente');
		$this->assertEquals(Sale::SELLING, $this->getStatus($eSaleMarketBusy));

	}

	/** Seul dans son lot, le marché refusé rend le refus au lot : l'appelant ne dit pas annulé un marché qui vend encore. */
	public function testMarketAloneRefusedRefusesTheLot(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$fw = new \FailWatch();

		$canceled = SaleLib::updatePreparationStatusCollection(new \Collection([
			$eSaleMarket['id'] => SaleLib::getById($eSaleMarket['id']),
		]), Sale::CANCELED);

		$this->assertTrue($canceled === FALSE and $fw->has('Market::deviceOpenCancel'), json_encode($fw->get()));
		$this->assertEquals(Sale::SELLING, $this->getStatus($eSaleMarket));

	}

	public function testMarketWithADeviceIsNotDeleted(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$this->returnService($eMarketDevice, 0);

		// Un marché se supprime en préparation, état qu'aucun geste ne rend à un marché qui a vendu
		Sale::model()->update($eSaleMarket, ['preparationStatus' => Sale::DRAFT]);

		$fw = new \FailWatch();

		SaleLib::delete(SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue($fw->has('Sale::market.devices'), json_encode($fw->get()));
		$this->assertEquals(1, Sale::model()->whereId($eSaleMarket)->count(), 'le marché reste');

		$eSaleMarketEmpty = $this->createMarket(['preparationStatus' => Sale::DRAFT]);

		$fw = new \FailWatch();

		SaleLib::delete(SaleLib::getById($eSaleMarketEmpty['id']));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(0, Sale::model()->whereId($eSaleMarketEmpty)->count(), 'un marché sans appareil se supprime');

	}

	/** L'annulation et la suppression d'une vente en cours d'un marché qui prépare laissent ses quantités prévues. */
	public function testRecalculationLeavesAPreparingMarketAlone(): void {

		$eSaleMarket = $this->openMarket();
		$eSaleCanceled = $this->createSaleDraft($eSaleMarket);
		$eSaleDeleted = $this->createSaleDraft($eSaleMarket);

		$this->forceMarket($eSaleMarket, Sale::CONFIRMED, 5.0);

		$fw = new \FailWatch();

		SaleLib::updatePreparationStatus($eSaleCanceled, Sale::CANCELED);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(5.0, $this->getItemNumber($eSaleMarket), 'annulation (SaleLib::update())');

		SaleLib::delete($eSaleDeleted);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(0, Sale::model()->whereId($eSaleDeleted)->count());
		$this->assertEquals(5.0, $this->getItemNumber($eSaleMarket), 'suppression (SaleLib::delete())');

	}

	public function testRecalculationLeavesAClosedMarketAlone(): void {

		$eSaleMarket = $this->openMarket();

		$fw = new \FailWatch();

		MarketLib::close(SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		// Hors du Lib, qui refuse d'écrire l'article d'un marché clos : le test éprouve ce que le recalcul en ferait
		Item::model()->update($this->getItemParent($eSaleMarket['id']), ['number' => 7.0]);

		MarketLib::updateSaleMarket(new Sale(['id' => $eSaleMarket['id']]));

		$this->assertEquals(7.0, $this->getItemNumber($eSaleMarket), 'les totaux signés ne se réécrivent pas');

	}

	/** Un marché qui ouvre se recalcule comme avant (SaleLib::update(), passage à `selling`). */
	public function testRecalculationGoesOnWhenTheMarketOpens(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::CONFIRMED]);

		$this->assertEquals(1.0, $this->getItemNumber($eSaleMarket), 'la quantité prévue du décor');

		$open = $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $eSaleMarket['id']]);

		$this->assertEquals(200, $open['status'], json_encode($open['body']));
		$this->assertEquals(0.0, $this->getItemNumber($eSaleMarket), 'le marché qui ouvre compte ses ventes');

	}

}
?>
