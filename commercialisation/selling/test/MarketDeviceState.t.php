<?php
namespace selling;

/**
 * L'envoi d'un appareil de caisse selon l'état de ce qui le reçoit : le marché (clos, pas encore ouvert,
 * supprimé, d'un autre profil, d'une autre structure), la structure (ferme école), celui qui envoie (sans
 * droit d'écriture), et une clé déjà connue ailleurs. Un refus ne laisse ni service, ni vente, ni alerte.
 * Sur un marché qui ne vend plus, l'envoi d'un service pris quand il vendait est mis de côté (lot L2a).
 *
 * Les envois acceptés et leurs alertes sont dans `MarketDevice`, les champs refusés dans `MarketDeviceInput`.
 *
 * Lancement : dev/test package=selling file=MarketDeviceState
 */
class MarketDeviceStateTest extends MarketDeviceFixtureTest {

	const KEY = '9b8a7c6d-5e4f-4a3b-9c2d-1e0f9a8b7c6d';
	const KEY_OTHER = 'c4d5e6f7-a8b9-4c0d-8e1f-2a3b4c5d6e7f';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Un marché ouvert, où l'appareil du décor a pris son service. */
	protected function openMarket(): Sale {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$this->takeService($eSaleMarket, self::KEY);

		return $eSaleMarket;

	}

	protected function getInput(int $sequence, array $more = []): array {

		return $more + [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 08:15:00',
		];

	}

	protected function post(Sale $eSaleMarket, array $input): array {
		return $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $input));
	}

	protected function countWritten(Sale $eSaleMarket): array {

		return [
			'ventes' => Sale::model()->whereMarketParent($eSaleMarket)->count(),
			'appareils' => MarketDevice::model()->whereMarket($eSaleMarket)->count(),
			'alertes' => MarketDeviceAlert::model()->whereMarket($eSaleMarket)->count(),
			'mises de côté' => MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count(),
		];

	}

	/**
	 * La catégorie d'une structure est retenue par processus (`Structure::producerType()`), hors de la
	 * transaction : purgée après le passage en ferme école, et de nouveau en fin de test.
	 */
	protected function forgetProducerType(): void {
		new \ReflectionProperty(\structure\Structure::class, 'producerType')->setValue(NULL, []);
	}

	public function testClosedMarketSetsTheSaleAside(): void {

		$eSaleMarket = $this->openMarket();

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		$online = $this->post($eSaleMarket, []);
		$this->assertEquals(412, $online['status'], 'sans appareil, un marché clos n\'encaisse plus');
		$this->assertEquals('market_not_selling', $online['body'][0]['code'] ?? NULL);

		$response = $this->post($eSaleMarket, $this->getInput(1));
		$this->assertEquals(202, $response['status'], json_encode($response['body']));
		$this->assertEquals(MarketDeviceSetAside::AFTER_CLOSE, $response['body']['setAside']['reason'] ?? NULL);
		$this->assertEquals(1, $response['body']['setAside']['marketSequence'] ?? NULL);

		$this->assertEquals(['ventes' => 0, 'appareils' => 1, 'alertes' => 0, 'mises de côté' => 1], $this->countWritten($eSaleMarket), 'l\'envoi est gardé hors du marché, sans alerte');
		$this->assertTrue(SaleLib::getById($eSaleMarket['id'])->isMarketClosed(), 'l\'envoi reçu ne rouvre pas le marché');

	}

	public function testMarketThatIsNotSellingRefusesTheDevice(): void {

		foreach([Sale::DRAFT, Sale::CONFIRMED] as $preparationStatus) {

			$eSaleMarket = $this->createMarket(['preparationStatus' => $preparationStatus]);

			$service = $this->callApi('POST', 'marketDevice', body: ['market' => $eSaleMarket['id'], 'key' => self::KEY, 'secret' => $this->getSecret(self::KEY)]);

			$this->assertEquals(412, $service['status'], $preparationStatus.' : '.json_encode($service['body']));
			$this->assertEquals('market_not_selling', $service['body'][0]['code'] ?? NULL, $preparationStatus.' : aucun service ne se prend');

			$response = $this->post($eSaleMarket, $this->getInput(1));

			$this->assertEquals(412, $response['status'], $preparationStatus.' : '.json_encode($response['body']));
			$this->assertEquals('market_device_no_service', $response['body'][0]['code'] ?? NULL, $preparationStatus);
			$this->assertEquals(['ventes' => 0, 'appareils' => 0, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarket), $preparationStatus);

		}

	}

	/**
	 * Un marché terminé, annulé ou facturé met de côté l'envoi d'un appareil comme un marché clos : la vente a eu
	 * lieu, son en-tête est gardé hors des totaux (décidé le 2026-10-14).
	 */
	public function testMarketThatIsOverSetsTheSaleAside(): void {

		$cases = [
			'terminé' => ['preparationStatus' => Sale::DELIVERED],
			'annulé' => ['preparationStatus' => Sale::CANCELED],
			// Une facture ne se pose sur un marché que par la facturation, et seul compte ici que le marché en porte une
			'facturé' => ['preparationStatus' => Sale::DELIVERED, 'invoice' => new Invoice(['id' => 1])],
		];

		foreach($cases as $case => $properties) {

			$eSaleMarket = $this->openMarket();

			// Sans le Lib : le service se prend sur un marché qui vend, et seul l'état d'arrivée compte ici, pas le
			// chemin de la clôture, de l'annulation ou de la facturation
			Sale::model()->update(new Sale(['id' => $eSaleMarket['id']]), $properties);

			$eSaleMarket = SaleLib::getById($eSaleMarket['id']);

			$online = $this->post($eSaleMarket, []);
			$this->assertEquals(412, $online['status'], $case.' : sans appareil, on n\'y encaisse plus');

			$response = $this->post($eSaleMarket, $this->getInput(1));
			$this->assertEquals(202, $response['status'], $case.' : '.json_encode($response['body']));
			$this->assertEquals(MarketDeviceSetAside::AFTER_CLOSE, $response['body']['setAside']['reason'] ?? NULL, $case);

			$this->assertEquals(['ventes' => 0, 'appareils' => 1, 'alertes' => 0, 'mises de côté' => 1], $this->countWritten($eSaleMarket), $case);
			$this->assertEquals($properties['preparationStatus'], Sale::model()->whereId($eSaleMarket['id'])->getValue('preparationStatus'), $case.' : le marché ne change pas d\'état');

		}

	}

	public function testSchoolAnswers412AndWritesNothing(): void {

		$eSaleMarket = $this->openMarket();

		$eStructure = new \structure\Structure([
			'id' => $this->eStructure['id'],
			'producerType' => \structure\Structure::SCHOOL,
		]);

		try {

			// Sans build() : l'étape `producerType.type` refuse SCHOOL, qu'aucun formulaire ne propose
			// parce qu'une ferme école naît de la copie de sa source. C'est cet état que le test éprouve.
			\structure\StructureLib::update($eStructure, ['producerType']);

			$this->forgetProducerType();

			$service = $this->callApi('POST', 'marketDevice', body: ['market' => $eSaleMarket['id'], 'key' => self::KEY_OTHER, 'secret' => $this->getSecret(self::KEY_OTHER)]);

			$this->assertEquals(412, $service['status'], 'service : '.json_encode($service['body']));
			$this->assertEquals('market_school', $service['body'][0]['code'] ?? NULL, 'une ferme école ne prend aucun service');

			foreach(['appareil' => $this->getInput(1), 'en ligne' => []] as $case => $input) {

				$response = $this->post($eSaleMarket, $input);

				$this->assertEquals(412, $response['status'], $case.' : '.json_encode($response['body']));
				$this->assertEquals('market_school', $response['body'][0]['code'] ?? NULL, $case);

			}

			// Le chemin du web, par la Lib que la page appelle avec le marché relu de la base
			$fw = new \FailWatch();

			$eSale = $this->sendFromDevice(SaleLib::getById($eSaleMarket['id']), $this->getInput(1));

			$this->assertTrue($eSale->empty());
			$this->assertTrue($fw->has('Sale::market.write'), json_encode($fw->get()));

			$this->assertEquals(['ventes' => 0, 'appareils' => 1, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarket), 'seul reste le service pris avant le passage en ferme école');

		} finally {
			$this->forgetProducerType();
		}

	}

	public function testSaleOfAnotherProfileIsNotAMarket(): void {

		$eSale = $this->createSale();

		$response = $this->post($eSale, $this->getInput(1));

		$this->assertEquals(404, $response['status'], json_encode($response['body']));
		$this->assertEquals('unknown_market', $response['body'][0]['code'] ?? NULL);

		// Une vente de caisse n'est pas un marché non plus : on n'encaisse pas sous une vente
		$eSaleMarket = $this->openMarket();
		$first = $this->post($eSaleMarket, $this->getInput(1));
		$this->assertEquals(201, $first['status'], json_encode($first['body']));

		$nested = $this->callApi('POST', 'marketSale', body: ['market' => $first['body']['id']] + $this->seal($first['body']['id'], $this->getInput(2)));
		$this->assertEquals(404, $nested['status'], json_encode($nested['body']));

		// Le chemin du web, où la page ne valide plus le profil : un refus, pas une exception
		foreach(['appareil' => $this->getInput(1), 'en ligne' => []] as $case => $input) {

			$fw = new \FailWatch();

			$eSaleCreated = $this->sendFromDevice(SaleLib::getById($eSale['id']), $input);

			$this->assertTrue($eSaleCreated->empty(), $case);
			$this->assertTrue($fw->has('Sale::canNotSell'), $case.' : '.json_encode($fw->get()));

		}

		$this->assertEquals(0, MarketDevice::model()->whereMarket($eSale)->count());
		$this->assertEquals(0, Sale::model()->whereMarketParent($eSale)->count());

	}

	public function testDeletedMarketIsUnknown(): void {

		$eSaleMarket = $this->createMarket();

		SaleLib::delete($eSaleMarket);

		$this->assertFalse(Sale::model()->whereId($eSaleMarket['id'])->exists(), 'le marché du décor est bien supprimé');

		$response = $this->post($eSaleMarket, $this->getInput(1));

		$this->assertEquals(404, $response['status'], json_encode($response['body']));
		$this->assertEquals('unknown_market', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(['ventes' => 0, 'appareils' => 0, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarket));

	}

	public function testMarketOfAnotherStructureIsUnknown(): void {

		if($this->requireStructureForeign() === FALSE) {
			return;
		}

		$eSaleMarketForeign = $this->createMarket([
			'structure' => \structure\StructureLib::getById($this->getStructureForeign()['id']),
			'preparationStatus' => Sale::SELLING,
		]);

		$response = $this->post($eSaleMarketForeign, $this->getInput(1));

		$this->assertEquals(404, $response['status'], json_encode($response['body']));
		$this->assertEquals('unknown_market', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(['ventes' => 0, 'appareils' => 0, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarketForeign));

		$service = $this->callApi('POST', 'marketDevice', body: ['market' => $eSaleMarketForeign['id'], 'key' => self::KEY, 'secret' => $this->getSecret(self::KEY)]);

		$this->assertEquals(404, $service['status'], 'aucun service sur le marché d\'une autre structure : '.json_encode($service['body']));
		$this->assertEquals(0, MarketDevice::model()->whereMarket($eSaleMarketForeign)->count());

	}

	/** La clé est tirée par l'appareil, qui la garde d'un marché à l'autre : chaque marché tient sa séquence. */
	public function testSameKeyOnAnotherMarketIsAnotherDevice(): void {

		$eSaleMarket = $this->openMarket();
		$eSaleMarketOther = $this->openMarket();

		$first = $this->post($eSaleMarket, $this->getInput(1));
		$second = $this->post($eSaleMarket, $this->getInput(2));
		$other = $this->post($eSaleMarketOther, $this->getInput(1));

		$this->assertEquals([201, 201, 201], [$first['status'], $second['status'], $other['status']], 'la séquence 1 de l\'autre marché n\'est pas un rejeu');
		$this->assertTrue($first['body']['id'] !== $other['body']['id']);
		$this->assertEquals($eSaleMarketOther['id'], $other['body']['market']);

		$this->assertEquals(['ventes' => 2, 'appareils' => 1, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarket));
		$this->assertEquals(['ventes' => 1, 'appareils' => 1, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarketOther), 'ni trou ni alerte sur le marché qui commence');

		$this->assertEquals(2, MarketDevice::model()->whereMarket($eSaleMarket)->getValue('sequence'));
		$this->assertEquals(1, MarketDevice::model()->whereMarket($eSaleMarketOther)->getValue('sequence'));

		$replay = $this->post($eSaleMarketOther, $this->getInput(1));
		$this->assertEquals(200, $replay['status']);
		$this->assertEquals($other['body']['id'], $replay['body']['id'], 'le rejeu rend la vente de son marché, pas celle de l\'autre');

	}

	public function testSameKeyInAnotherStructureIsAnotherDevice(): void {

		$eStructureForeign = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($this->assertDecorPresent($eStructureForeign->notEmpty(), 'le décor porte la structure '.\structure\FixtureLib::F2.', autre que la '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eSaleMarketForeign = $this->createMarket(['structure' => $eStructureForeign, 'preparationStatus' => Sale::SELLING]);

		$this->takeService($eSaleMarketForeign, self::KEY);

		$fw = new \FailWatch();

		foreach([1, 2, 3] as $sequence) {
			$this->sendFromDevice($eSaleMarketForeign, $this->getInput($sequence));
		}

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$eSaleMarket = $this->openMarket();

		$response = $this->post($eSaleMarket, $this->getInput(1));

		$this->assertEquals(201, $response['status'], 'la séquence 1 n\'est pas le rejeu de celle de l\'autre structure : '.json_encode($response['body']));
		$this->assertEquals(['ventes' => 1, 'appareils' => 1, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarket));

		$eMarketDevice = MarketDevice::model()
			->select(['structure', 'sequence'])
			->whereMarket($eSaleMarket)
			->get();

		$this->assertEquals($this->eStructure['id'], $eMarketDevice['structure']['id']);
		$this->assertEquals(1, $eMarketDevice['sequence']);
		$this->assertEquals(3, MarketDevice::model()->whereMarket($eSaleMarketForeign)->getValue('sequence'), 'l\'appareil de l\'autre structure ne bouge pas');
		$this->assertEquals(0, MarketDeviceAlert::model()->whereStructure($eStructureForeign)->whereMarket($eSaleMarketForeign)->count());

	}

	public function testUserWithoutWriteRightSendsNothing(): void {

		$eSaleMarket = $this->openMarket();

		$eUser = $this->getUser();

		try {

			// La page du web valide `canWrite` avant d'appeler la Lib (`selling/page/market.p.php`, doCreateSale)
			\user\ConnectionLib::setOnline($eUser);

			$this->assertFalse(SaleLib::getById($eSaleMarket['id'])->canWrite(), 'un utilisateur étranger à la structure n\'écrit pas dans ses ventes');

			\api\ApiSetting::$devAccessToken = fn() => new \api\AccessToken([
				'client' => new \api\Client(['isOfficial' => FALSE]),
				'reference' => $this->eStructure['id'],
				'user' => $eUser,
			]);

			$response = $this->post($eSaleMarket, $this->getInput(1));

			$this->assertTrue(in_array($response['status'], [401, 403]), 'un jeton dont le porteur n\'administre pas la structure est refusé : '.$response['status'].' '.json_encode($response['body']));
			$this->assertEquals(['ventes' => 0, 'appareils' => 1, 'alertes' => 0, 'mises de côté' => 0], $this->countWritten($eSaleMarket), 'seul reste le service du décor');

		} finally {

			\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($this->eStructure['id']);

			$this->setAdminOnline();

		}

	}

}
?>
