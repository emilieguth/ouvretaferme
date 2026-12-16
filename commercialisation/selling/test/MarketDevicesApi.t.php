<?php
namespace selling;

/**
 * GET market/{id}/devicesList (commercialisation/selling/api/Market_0_1beta.a.php) : les services ouverts d'un marché,
 * ceux que la clôture attend dans `marketDevices`, un service déclaré perdu compris, sans la clé, la chaîne ni les
 * ventes en attente d'aucun.
 *
 * Lancement : dev/test package=selling file=MarketDevicesApi
 */
class MarketDevicesApiTest extends MarketMobileFixtureTest {

	const KEY = '3f6c2a91-8d4e-4b7a-9c15-6e2d8a4f1b03';
	const KEY_OTHER = '9a1e4c7b-2f5d-4e8a-b3c6-7d9f1a2e5c48';
	const KEY_RETURNED = 'd5b8e2f4-6a1c-4d9e-8f3b-2c7a5e1d9b60';

	const CHAIN = 'aa6f3c9e1b4d7a2e5f8c0b3d6a9e2f5c8b1d4a7e0f3c6b9d2a5e8f1c4b7d0a3e';

	/**
	 * Un marché où trois services ont été pris : le premier a envoyé une vente avec son maillon et deux ventes déclarées
	 * en attente, le second rien, le troisième a été rendu.
	 *
	 * @return array{Sale, MarketDevice, MarketDevice, MarketDevice}
	 */
	private function createMarketWithThreeServices(): array {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$eMarketDeviceOther = $this->takeService($eSaleMarket, self::KEY_OTHER);
		$eMarketDeviceReturned = $this->takeService($eSaleMarket, self::KEY_RETURNED);

		$this->returnService($eMarketDeviceReturned, 0);

		$this->sendFromDevice($eSaleMarket, [
			'key' => self::KEY,
			'pending' => 2,
			'marketSequence' => 1,
			'marketChainHash' => self::CHAIN,
			'soldAt' => \Clock::date().' 09:30:00',
		]);

		$eMarketDeviceSent = MarketDevice::model()
			->select(['chainHash', 'pending'])
			->whereId($eMarketDevice)
			->get();

		$this->assertDecorPresent($eMarketDeviceSent['chainHash'] === self::CHAIN and $eMarketDeviceSent['pending'] === 2, 'le premier service garde le maillon et les ventes en attente de son envoi');

		return [$eSaleMarket, $eMarketDevice, $eMarketDeviceOther, $eMarketDeviceReturned];

	}

	private function getList(Sale $eSaleMarket): array {
		return $this->callApi('GET', 'market/{id}/devicesList', get: ['id' => $eSaleMarket['id']]);
	}

	/** Les services de la liste, par id. */
	private function indexList(array $response): array {
		return array_column($response['body']['list'] ?? [], NULL, 'id');
	}

	public function testListsTheOpenServicesWithoutTheirSecrets(): void {

		[$eSaleMarket, $eMarketDevice, $eMarketDeviceOther] = $this->createMarketWithThreeServices();

		$response = $this->getList($eSaleMarket);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(2, $response['body']['count'], 'deux services ouverts, le rendu n\'y est pas');
		$this->assertEquals([$eMarketDevice['id'], $eMarketDeviceOther['id']], array_column($response['body']['list'], 'id'), 'les services ouverts, dans l\'ordre de leur prise');

		$eUserAdmin = $this->getAdmin();

		$listed = $this->indexList($response)[$eMarketDevice['id']];

		$this->assertEquals(['id', 'user', 'status', 'sequence', 'sales', 'takenAt', 'lastSeenAt', 'lost', 'lostAt'], array_keys($listed), 'ni key, ni chainHash, ni pending');
		$this->assertEquals(['id' => $eUserAdmin['id'], 'firstName' => $eUserAdmin['firstName'], 'lastName' => $eUserAdmin['lastName']], $listed['user'], 'le preneur du service');
		$this->assertEquals([MarketDevice::OPEN, 1, 1, FALSE, NULL], [$listed['status'], $listed['sequence'], $listed['sales'], $listed['lost'], $listed['lostAt']], 'son numéro et sa vente reçue');

		$body = json_encode($response['body']);

		foreach([self::KEY, self::KEY_OTHER, self::KEY_RETURNED, self::CHAIN, $this->getSecret(self::KEY), $this->getSecret(self::KEY_OTHER)] as $secret) {
			$this->assertFalse(str_contains($body, $secret), 'la réponse ne porte ni clé, ni maillon, ni secret');
		}

		$this->assertEquals([0, 0], [$this->indexList($response)[$eMarketDeviceOther['id']]['sales'], $this->indexList($response)[$eMarketDeviceOther['id']]['sequence']], 'le second n\'a rien envoyé');

	}

	/** La liste est celle que la clôture attend : sans l'un de ses services, elle refuse, avec tous, elle passe. */
	public function testTheListIsWhatTheClosingExpects(): void {

		[$eSaleMarket] = $this->createMarketWithThreeServices();

		$devices = array_column($this->getList($eSaleMarket)['body']['list'], 'id');

		$refused = $this->callApi('PATCH', 'market/{id}/close', body: ['marketDevices' => array_slice($devices, 0, 1)], get: ['id' => $eSaleMarket['id']]);

		$this->assertTrue($refused['status'] >= 400 and str_contains(json_encode($refused['body']), 'deviceOpen'), 'sans le second service, la clôture refuse : '.json_encode($refused['body']));

		$closed = $this->callApi('PATCH', 'market/{id}/close', body: ['marketDevices' => $devices], get: ['id' => $eSaleMarket['id']]);

		$this->assertEquals(200, $closed['status'], 'avec la liste, elle passe : '.json_encode($closed['body']));

	}

	/** Un service déclaré perdu après la clôture n'est pas rendu : il reste dans la liste, perdu. */
	public function testALostServiceStaysListed(): void {

		[$eSaleMarket, $eMarketDevice, $eMarketDeviceOther] = $this->createMarketWithThreeServices();

		$this->assertEquals(200, $this->closeFromApi($eSaleMarket)['status'], 'le marché se clôt avec ses deux services ouverts');

		$fw = new \FailWatch();

		MarketDeviceLib::declareLost(new MarketDevice(['id' => $eMarketDeviceOther['id'], 'structure' => $this->eStructure]), $this->getAdmin());

		$this->assertTrue($fw->ok(), 'le second service se déclare perdu : '.json_encode($fw->get()));

		$response = $this->getList($eSaleMarket);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(2, $response['body']['count'], 'le service perdu reste ouvert');

		$lost = $this->indexList($response)[$eMarketDeviceOther['id']];

		$this->assertTrue($lost['lost'], 'il se dit perdu');
		$this->assertTrue(is_string($lost['lostAt']), 'à son heure');
		$this->assertFalse($this->indexList($response)[$eMarketDevice['id']]['lost'], 'l\'autre ne l\'est pas');

	}

	/** Le service d'un vendeur dont le compte a été fermé depuis reste listé, sans son nom, comme sur le panneau. */
	public function testAClosedAccountIsNotNamed(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$eUser = $this->getSeller(self::SELLER);

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY, eUser: $eUser);

		// Sans passer par la fermeture d'un compte (DropLib::closeNow()) : elle vide l'e-mail, coupe les sessions et
		// prévient les autres packages, alors que le test ne lit que ce que la liste fait d'un statut fermé, et la
		// fermeture garde les noms en base comme ici
		\user\User::model()->update($eUser, ['status' => \user\User::CLOSED]);

		$response = $this->getList($eSaleMarket);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(['id' => $eUser['id'], 'firstName' => NULL, 'lastName' => NULL], $this->indexList($response)[$eMarketDevice['id']]['user'] ?? NULL, 'le compte fermé ne se nomme plus');
		$this->assertFalse(str_contains(json_encode($response['body']), json_encode($eUser['lastName'])), 'son nom n\'est nulle part dans la réponse');

	}

	/** Le refus de la caisse mobile, et la même demande acceptée ensuite, pour que le refus juge le droit. */
	public function testRefusedWithoutTheSellingRight(): void {

		[$eSaleMarket] = $this->createMarketWithThreeServices();

		$eUser = $this->getDecorUser(self::SELLER);

		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUser, 'GET', 'market/{id}/devicesList', ['id' => $eSaleMarket['id']]), 'sans la gestion des ventes, le membre ne lit pas les services');

		$this->getSeller(self::SELLER);

		$response = $this->callAs($eUser, 'GET', 'market/{id}/devicesList', ['id' => $eSaleMarket['id']]);

		$this->assertEquals([200, 2], [$response['status'], $response['body']['count'] ?? NULL], 'avec elle, il les lit');

	}

	public function testTheMarketOfAnotherStructureIsUnknown(): void {

		$eStructureForeign = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($this->assertDecorPresent($eStructureForeign->notEmpty(), 'le décor porte la structure '.\structure\FixtureLib::F2.', autre que la '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eSaleMarketForeign = $this->createMarketForeign($eStructureForeign, self::KEY);

		$this->assertRefused('not_found', 404, $this->getList($eSaleMarketForeign), 'le marché d\'une autre structure ne se lit pas');

	}

}
?>
