<?php
namespace selling;

/**
 * Le décor des ventes en cours que les postes de caisse partagent et se transfèrent (chantier caisse, lots R17 et
 * R18) : un marché qui vend, deux postes ouverts par l'administrateur du décor sous deux clés, et la vente en cours
 * telle que l'appareil la garde, l'article du marché à 3 € une fois.
 */
abstract class MarketDeviceDraftFixtureTest extends MarketDeviceFixtureTest {

	const KEY = '5d0b8e3a-1f2c-4a6b-9c7d-3e4f5a6b7c80';
	const KEY_OTHER = '9a8b7c6d-5e4f-4a3b-8c2d-1e0f9a8b7c61';

	protected function getTransactionModel(): \ModuleModel {
		return new MarketDeviceDraftModel();
	}

	protected function openMarket(): Sale {
		return $this->createMarket(['preparationStatus' => Sale::SELLING]);
	}

	protected function takeDevice(Sale $eSaleMarket, string $key): MarketDevice {

		$eMarketDevice = $this->takeService($eSaleMarket, $key);
		$eMarketDevice['market'] = SaleLib::getById($eSaleMarket['id']);

		return $eMarketDevice;

	}

	/** Une vente en cours de l'appareil, l'article du marché à 3 € une fois, que `$more` complète. */
	protected function getDraft(Sale $eSaleMarket, int $id, int $revision = 1, array $more = []): array {

		return $more + [
			'id' => $id,
			'revision' => $revision,
			'createdAt' => '2026-10-30 11:52:08',
			'customer' => NULL,
			'total' => 300,
			'discountPercent' => 0,
			'discountValue' => 0,
			'round' => FALSE,
			'items' => [[
				'parent' => $this->getItemParent($eSaleMarket['id'])['id'],
				'locked' => Item::PRICE,
				'number' => 10000,
				'unitPrice' => 30000,
				'unitPriceInitial' => NULL,
				'price' => 300,
				'packaging' => NULL,
			]],
			'payments' => [],
		];

	}

	/** L'heure où un poste qui s'est signalé à 11:53:00 se tait depuis plus longtemps que le silence admis. */
	protected function getSilentTime(): string {
		return date('Y-m-d H:i:s', strtotime('2026-10-30 11:53:00') + SellingSetting::MARKET_DEVICE_SILENCE + 1);
	}

	/** Les ventes en cours que le poste a en base, révision par id de l'appareil. */
	protected function getRevisions(MarketDevice $eMarketDevice): array {

		return MarketDeviceDraft::model()
			->select(['draft', 'revision'])
			->whereMarketDevice($eMarketDevice)
			->whereDraft('!=', NULL)
			->getCollection()
			->getColumn('revision', 'draft');

	}

	protected function share(MarketDevice $eMarketDevice, mixed $drafts): array {

		$fw = new \FailWatch();

		$shared = MarketDeviceDraftLib::share($eMarketDevice, $drafts);

		$this->assertTrue($fw->ok(), 'le partage passe : '.json_encode($fw->get()));

		return $shared;

	}

}
?>
