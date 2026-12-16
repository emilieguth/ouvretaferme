<?php
namespace selling;

/**
 * L'alerte des premières ventes, sur la liste des caisses : elle compte les ventes de la structure, pas ses caisses.
 *
 * Lancement : dev/test package=selling file=SaleFewer
 */
class SaleFewerTest extends MarketDeviceFixtureTest {

	/** La clé du service, un uuid v4 comme l'appareil le tire : le marché refuse une vente envoyée sous une autre forme. */
	const KEY = '4e7b2c91-6d3a-4f85-9b20-8c1e5a7d3f64';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Le seuil se juge sur les ventes du décor : atteint, l'alerte se tait ; une vente plus haut, elle reste. */
	public function testFewerCountsSalesNotMarkets(): void {

		// Une structure que rien ne porte en base : aucune vente, donc moins que tout seuil
		$this->assertTrue(SaleLib::hasFewerByStructure(new \structure\Structure(['id' => 0]), SellingSetting::WARNING_SALES), 'sans vente');

		// Un marché en vente, un poste pris, et la première vente que ce poste envoie, réglée
		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY);

		$fw = new \FailWatch();

		$this->sendFromDevice($eSaleMarket, [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => 1,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 09:30:00',
		]);

		$this->assertTrue($fw->ok(), 'la vente du poste est reçue : '.json_encode($fw->get()));

		$count = fn(array $profiles) => Sale::model()
			->whereStructure($eSaleMarket['structure'])
			->whereProfile('IN', $profiles)
			->count();

		$sales = $count([Sale::SALE, Sale::MARKET, Sale::SALE_MARKET]);
		$markets = $count([Sale::MARKET]);

		$this->assertTrue($sales > $markets, 'le décor porte des ventes qui ne sont pas des caisses');
		$this->assertFalse(SaleLib::hasFewerByStructure($eSaleMarket['structure'], $sales), 'au seuil, les ventes y sont');
		$this->assertTrue(SaleLib::hasFewerByStructure($eSaleMarket['structure'], $sales + 1), 'une vente sous le seuil');
		$this->assertFalse(SaleLib::hasFewerByStructure($eSaleMarket['structure'], $markets + 1), 'les ventes hors caisse comptent');

	}

}
?>
