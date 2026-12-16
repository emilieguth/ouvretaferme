<?php
namespace selling;

/**
 * Déclarer perdu un appareil de caisse par l'API (`PATCH marketDevice/{id}/lost`), comme la page de clôture
 * (`doDeclareLost`, `MarketDeviceLib::declareLost()`) : une décision de gérant, lue pour la personne du jeton, sur un
 * service resté ouvert à la clôture du marché. Le constat porte la personne du jeton, efface les brouillons du
 * service et se signe.
 *
 * Lancement : dev/test package=selling file=MarketMobileLostApi
 */
class MarketMobileLostApiTest extends MarketMobileFixtureTest {

	const KEY = '2c7e9a41-5b3d-4f86-9e12-7a0b4c6d8e53';
	const KEY_OTHER = 'd5f81b2e-3c4a-4e97-8b60-1a2c3e5f7b94';

	public function setUp(): void {

		parent::setUp();

		\api\ApiSetting::$devScopes = self::SCOPES_OFFICIAL;

	}

	protected function getDevice(MarketDevice $eMarketDevice): MarketDevice {

		return MarketDevice::model()
			->select(MarketDevice::getSelection())
			->whereId($eMarketDevice)
			->get();

	}

	protected function getSignatures(MarketDevice $eMarketDevice): int {

		return \securing\Signature::model()
			->whereSource(\securing\Signature::MARKET_DEVICE)
			->whereReference($eMarketDevice['id'])
			->count();

	}

	/** Clôture le marché en listant les services restés ouverts, qui reçoivent leur constat. */
	protected function close(Sale $eSaleMarket, array $marketDevices): void {

		$fw = new \FailWatch();

		MarketLib::close(SaleLib::getById($eSaleMarket['id']), $marketDevices);

		$this->assertTrue($fw->ok(), 'le marché est clôturé : '.json_encode($fw->get()));

	}

	/** Une vente en cours partagée par le service, l'article du marché à 3 € une fois. */
	protected function shareDraft(Sale $eSaleMarket, MarketDevice $eMarketDevice): void {

		$eMarketDevice['market'] = SaleLib::getById($eSaleMarket['id']);

		$fw = new \FailWatch();

		MarketDeviceDraftLib::share($eMarketDevice, [[
			'id' => 1,
			'revision' => 1,
			'createdAt' => \Clock::datetime(),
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
		]]);

		$this->assertTrue($fw->ok(), 'le brouillon est partagé : '.json_encode($fw->get()));
		$this->assertEquals(1, MarketDeviceDraft::model()->whereMarketDevice($eMarketDevice)->count(), 'le service a un brouillon');

	}

	/**
	 * Un refus d'état, lu par MarketDeviceLib::declareLost() sous verrou : le code et le message sont ceux de la page,
	 * et rien n'est écrit.
	 */
	protected function assertLostRefused(MarketDevice $eMarketDevice, string $case): void {

		$before = $this->getDevice($eMarketDevice);
		$signatures = $this->getSignatures($eMarketDevice);

		$response = $this->callAs($this->getDecorUser(self::ADMIN), 'PATCH', 'marketDevice/{id}/lost', get: ['id' => $eMarketDevice['id']]);

		$this->assertEquals(
			[400, 'MarketDevice::lost', AlertUi::getError('MarketDevice::lost', [])],
			[$response['status'], $response['body'][0]['code'] ?? NULL, $response['body'][0]['message'] ?? NULL],
			$case
		);

		$after = $this->getDevice($eMarketDevice);

		$this->assertEquals([$before['lostAt'], $before['status']], [$after['lostAt'], $after['status']], $case.', rien n\'est écrit');
		$this->assertTrue($after['lostBy']->is($before['lostBy']), $case.', la signature de la perte est inchangée');
		$this->assertEquals($signatures, $this->getSignatures($eMarketDevice), $case.', aucun maillon');

	}

	public function testTheManagerDeclaresLost(): void {

		$eUserSeller = $this->getSeller(self::SELLER);
		$eUserAdmin = $this->getDecorUser(self::ADMIN);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY, NULL, $eUserSeller);

		$this->shareDraft($eSaleMarket, $eMarketDevice);

		// Une vente en cours retiendrait la clôture (`Market::draftsHeld`) : l'appareil la supprime, et son partage
		// suivant ne la porte plus
		$fw = new \FailWatch();

		MarketDeviceDraftLib::share($eMarketDevice, []);

		$this->assertTrue($fw->ok(), 'le partage passe : '.json_encode($fw->get()));
		$this->assertEquals(0, MarketDeviceDraft::model()->whereMarketDevice($eMarketDevice)->count(), 'le service n\'a plus de brouillon');

		$this->close($eSaleMarket, [$eMarketDevice['id']]);

		$signatures = $this->getSignatures($eMarketDevice);

		$this->assertRefused('market_device_lost_not_allowed', 403, $this->callAs($eUserSeller, 'PATCH', 'marketDevice/{id}/lost', get: ['id' => $eMarketDevice['id']]), 'le vendeur, même preneur du service, ne déclare pas la perte');
		$this->assertEquals(NULL, $this->getDevice($eMarketDevice)['lostAt'], 'rien n\'est écrit');

		$before = $this->callAs($eUserAdmin, 'GET', 'marketDevice/{id}', get: ['id' => $eMarketDevice['id']]);

		$this->assertEquals([FALSE, NULL], [$before['body']['lost'], $before['body']['lostAt']], 'avant la perte, la lecture ne la porte pas');

		$response = $this->callAs($eUserAdmin, 'PATCH', 'marketDevice/{id}/lost', get: ['id' => $eMarketDevice['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));

		$read = $this->callAs($eUserAdmin, 'GET', 'marketDevice/{id}', get: ['id' => $eMarketDevice['id']]);

		$this->assertEquals($read['body'], $response['body'], 'la réponse est le service sous la forme de GET marketDevice/{id}');

		$eMarketDeviceLost = $this->getDevice($eMarketDevice);

		$this->assertEquals([TRUE, $eMarketDeviceLost['lostAt']], [$response['body']['lost'], $response['body']['lostAt']], 'la réponse et la lecture portent la perte');
		$this->assertEquals(MarketDevice::OPEN, $response['body']['status'], 'le statut reste celui d\'un service ouvert');

		$this->assertTrue($eMarketDeviceLost['lostAt'] !== NULL, 'le constat de perte est daté');
		$this->assertTrue($eMarketDeviceLost['lostBy']->is($eUserAdmin), 'au nom de la personne du jeton');
		$this->assertEquals(MarketDevice::OPEN, $eMarketDeviceLost['status'], 'le service n\'est pas rendu');
		$this->assertEquals($signatures + 1, $this->getSignatures($eMarketDevice), 'un maillon de perte');

		$this->assertLostRefused($eMarketDevice, 'la perte ne se déclare qu\'une fois');

	}

	public function testStateRefusals(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$eMarketDeviceReturned = $this->takeService($eSaleMarket, self::KEY_OTHER);

		$this->assertLostRefused($eMarketDevice, 'un service d\'un marché qui vend');

		$this->returnService($eMarketDeviceReturned, 0);
		$this->close($eSaleMarket, [$eMarketDevice['id']]);

		$this->assertLostRefused($eMarketDeviceReturned, 'un service rendu');

	}

	public function testDeviceOfAnotherStructureIsNotFound(): void {

		$eUserAdmin = $this->getDecorUser(self::ADMIN);

		$eSaleMarketForeign = $this->createMarketForeign(\structure\StructureLib::getById(\structure\FixtureLib::F2), self::KEY_OTHER);

		$eMarketDeviceForeign = MarketDevice::model()
			->select(['id'])
			->whereMarket($eSaleMarketForeign)
			->get();

		$this->assertRefused('not_found', 404, $this->callAs($eUserAdmin, 'PATCH', 'marketDevice/{id}/lost', get: ['id' => $eMarketDeviceForeign['id']]), 'un service d\'une autre structure');
		$this->assertEquals(NULL, MarketDevice::model()->whereId($eMarketDeviceForeign)->getValue('lostAt'), 'rien n\'est écrit');

	}

}
?>
