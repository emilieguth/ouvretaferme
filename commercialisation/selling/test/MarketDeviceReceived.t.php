<?php
namespace selling;

/**
 * Le nombre « Ventes reçues » d'un poste de caisse (chantier caisse, lot L4b) : la page Postes de caisse le lit par
 * getOpenNotLostByMarket(), qui compte les ventes que le poste a fait entrer dans le marché. Une vente mise de côté
 * avance la séquence du poste sans y entrer, et le nombre ne bouge pas. Le panneau hors ligne, qui compte sur
 * l'appareil, est éprouvé par MarketDeviceRefused.
 *
 * Lancement : dev/test package=selling file=MarketDeviceReceived
 */
class MarketDeviceReceivedTest extends MarketDeviceFixtureTest {

	const KEY = '5c8e2a71-3d9b-4f60-a2e4-7b1d9c3f6e85';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	protected function getInput(int $sequence, ?string $chainHash): array {

		return [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => $chainHash,
			'soldAt' => \Clock::date().' 09:30:00',
		];

	}

	/** `$route` postée au nom de l'administrateur du décor, qui a pris le service, comme l'appareil la poste. */
	protected function post(string $route, Sale $eSaleMarket, array $sale): void {

		$action = $this->executePage($route, [
			'market' => $eSaleMarket['id'],
			'sale' => json_encode($sale),
		], $this->getAdmin());

		$this->assertTrue($action instanceof \ViewAction, $route.' rend sa réponse : '.get_class($action));

	}

	/** Le poste tel que la page Postes de caisse le lit. */
	protected function getReceived(Sale $eSaleMarket, MarketDevice $eMarketDevice): MarketDevice {
		return MarketDeviceLib::getOpenNotLostByMarket($eSaleMarket)[$eMarketDevice['id']];
	}

	public function testSetAsideIsNotReceived(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$chainHash = MarketDeviceLib::chain(NULL, 1);

		$fw = new \FailWatch();
		$this->sendFromDevice($eSaleMarket, $this->getInput(1, $chainHash));
		$this->assertTrue($fw->ok(), 'la première vente est reçue : '.json_encode($fw->get()));

		$this->assertEquals(1, $this->getReceived($eSaleMarket, $eMarketDevice)['sales'], 'la vente reçue est comptée');

		// Sans SaleLib::update() : le test pose l'état qui fait refuser la vente suivante, un marché ni en vente ni
		// fini, sans rejouer les gestes qui y mènent, que d'autres tests éprouvent
		Sale::model()->update($eSaleMarket, ['preparationStatus' => Sale::CONFIRMED]);

		$input = $this->seal($eSaleMarket, $this->getInput(2, MarketDeviceLib::chain($chainHash, 2)));

		$this->post('doSend', $eSaleMarket, $input);
		$this->post('doSetAsideRefused', $eSaleMarket, $input);

		$this->assertEquals(1, MarketDeviceSetAside::model()->whereMarketDevice($eMarketDevice)->count(), 'la vente refusée est mise de côté');

		$eMarketDeviceReceived = $this->getReceived($eSaleMarket, $eMarketDevice);

		$this->assertEquals(2, $eMarketDeviceReceived['sequence'], 'la mise de côté avance la séquence');
		$this->assertEquals(1, $eMarketDeviceReceived['sales'], 'mais n\'entre pas dans les ventes reçues');

	}

}
?>
