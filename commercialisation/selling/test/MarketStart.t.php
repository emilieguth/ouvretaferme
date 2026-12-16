<?php
namespace selling;

/**
 * L'entrée dans la caisse d'un marché (chantier caisse, lot onboarding) : la page de la vente poste la caisse qu'on y
 * ouvre, et la liste des caisses ne montre l'offre de la caisse sans réseau qu'après un premier marché clôturé.
 *
 * Lancement : dev/test package=selling file=MarketStart
 */
class MarketStartTest extends MarketDeviceFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Le marché passe en vente, et la redirection suit la caisse postée ; sans elle, le choix du marché. */
	public function testOpenFollowsThePostedDevice(): void {

		$cases = [
			'nouvelle version' => [['device' => '1'], fn(Sale $eSaleMarket) => SaleUi::urlMarketDevice($eSaleMarket)],
			'ancienne caisse' => [['device' => '0'], fn(Sale $eSaleMarket) => SaleUi::urlMarket($eSaleMarket)],
			'sans caisse postée' => [[], fn(Sale $eSaleMarket) => SaleUi::urlMarketPage($eSaleMarket)],
		];

		foreach($cases as $name => [$input, $getUrl]) {

			$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::CONFIRMED]);

			$action = $this->executePage('doUpdateSellingCollection', ['ids' => [$eSaleMarket['id']]] + $input, $this->getAdmin(), page: 'selling/sale');

			$this->assertTrue($action instanceof \RedirectAction, $name.' : '.get_class($action));

			if($action instanceof \RedirectAction) {
				$this->assertEquals($getUrl($eSaleMarket), new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action), $name);
			}

			$eSaleMarket = $this->getMarketWithChoice($eSaleMarket);

			$this->assertEquals(Sale::SELLING, $eSaleMarket['preparationStatus'], $name.' : le marché est en vente');
			$this->assertEquals([FALSE, FALSE], [$eSaleMarket['marketSaleOnline'], $eSaleMarket['marketDeviceEngaged']], $name.' : ouvrir une caisse ne fixe pas le choix');

		}

	}

	/** La première vente en ligne d'un marché sans choix ramène sous l'ancienne caisse, que cette vente vient de fixer. */
	public function testFirstOnlineSaleStaysOnline(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$action = $this->executePage('doCreateSale', ['id' => $eSaleMarket['id']], $this->getAdmin(), page: 'selling/market');

		$this->assertTrue($action instanceof \RedirectAction, 'la vente s\'ouvre : '.get_class($action));

		if($action instanceof \RedirectAction) {
			$this->assertTrue(str_starts_with(new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action), SaleUi::urlMarket($eSaleMarket).'/vente/'), 'sous l\'ancienne caisse');
		}

		$eSaleMarket = $this->getMarketWithChoice($eSaleMarket);

		$this->assertEquals([TRUE, FALSE], [$eSaleMarket['marketSaleOnline'], $eSaleMarket['marketDeviceEngaged']], 'la vente en ligne fixe l\'ancienne caisse');

	}

	/**
	 * Sur un marché que rien n'a fixé, une action ramène à la caisse d'où part son formulaire : régler ses prix ou
	 * clôturer depuis l'ancienne caisse n'ouvre pas la nouvelle version.
	 */
	public function testActionReturnsToItsAddress(): void {

		$cases = [
			'depuis l\'ancienne caisse' => [['device' => '0'], SaleUi::urlMarket(...)],
			'depuis la nouvelle version' => [['device' => '1'], SaleUi::urlMarketDevice(...)],
			'sans adresse postée' => [[], SaleUi::urlMarketDevice(...)],
		];

		foreach(['doUpdatePrices', 'doClose'] as $route) {

			foreach($cases as $name => [$input, $getUrl]) {

				$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

				$action = $this->executePage($route, ['id' => $eSaleMarket['id']] + $input, $this->getAdmin(), page: 'selling/market');

				$this->assertTrue($action instanceof \RedirectAction, $route.', '.$name.' : '.get_class($action));

				if($action instanceof \RedirectAction) {
					$url = new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action);
					$this->assertTrue(str_starts_with($url, $getUrl($eSaleMarket)), $route.', '.$name.' : '.$url);
				}

			}

		}

	}

	public function testExistsClosedByStructure(): void {

		// Une structure que rien ne porte en base : aucun marché, donc aucun marché clôturé
		$this->assertFalse(MarketLib::existsClosedByStructure(new \structure\Structure(['id' => 0])), 'sans marché');

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$closedBefore = Sale::model()
			->whereStructure($eSaleMarket['structure'])
			->whereProfile(Sale::MARKET)
			->wherePreparationStatus(Sale::DELIVERED)
			->count();

		$this->assertEquals($closedBefore > 0, MarketLib::existsClosedByStructure($eSaleMarket['structure']), 'un marché en vente ne compte pas');

		$this->createMarket(['preparationStatus' => Sale::DELIVERED]);

		$this->assertTrue(MarketLib::existsClosedByStructure($eSaleMarket['structure']), 'un marché clôturé ouvre l\'affiche');

	}

}
