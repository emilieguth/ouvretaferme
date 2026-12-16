<?php
namespace selling;

/**
 * L'envoi d'une vente par un appareil de caisse (chantier caisse, lot L1) : le même envoi rejoué rend
 * la même vente, une vente perdue ou une chaîne rompue laissent une alerte, et une vente envoyée ne se
 * supprime plus. Depuis le lot L2a, chaque envoi part sous un service pris sur le marché, et un envoi sur un
 * marché clos est mis de côté au lieu d'y entrer (MarketDeviceSetAside). Depuis le lot L2b, la vente arrive
 * entière et scellée, et le même numéro sous un autre sceau est mis de côté (MarketDeviceSale pour le contenu).
 *
 * Le chemin web et le chemin API passent par le même `MarketLib::createFromMarket()` ; le web s'y éprouve
 * par la Lib, l'API par `callApi()`, qui seul voit le code 200 d'un rejeu.
 *
 * Le doublon simultané, où l'insertion perd contre un autre envoi, annule toute la pile de transactions :
 * il est éprouvé à part, dans `MarketDeviceDuplicate`.
 *
 * Lancement : dev/test package=selling file=MarketDevice
 */
class MarketDeviceTest extends MarketDeviceFixtureTest {

	const KEY = '3f2b8c1e-7d4a-4b6f-9e21-5a8c0d1f2e3b';
	const KEY_OTHER = 'a1c9e4d2-0b7f-4c3a-8d5e-6f1a2b3c4d5e';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Un marché du jour ouvert, qui propose l'article du décor, où les deux appareils du décor ont pris leur service. */
	protected function openMarket(): Sale {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$this->takeService($eSaleMarket, self::KEY);
		$this->takeService($eSaleMarket, self::KEY_OTHER);

		return $eSaleMarket;

	}

	protected function getMarket(int $id): Sale {

		return Sale::model()
			->select(Sale::getSelection())
			->whereId($id)
			->get();

	}

	protected function getInput(int $sequence, ?string $chainHash = NULL, string $key = self::KEY, array $more = []): array {

		return $more + [
			'key' => $key,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => $chainHash,
			'soldAt' => \Clock::date().' 08:15:00',
		];

	}

	protected function send(Sale $eSaleMarket, array $input): Sale {

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, $input);

		$this->assertTrue($fw->ok(), 'l\'envoi est accepté : '.json_encode($fw->get()));

		return $eSale;

	}

	/** Chaque alerte du marché, dans l'ordre où elle a été posée : cause, séquence attendue, séquence reçue, maillon attendu. */
	protected function getAlertRows(Sale $eSaleMarket): array {

		return MarketDeviceAlert::model()
			->select(['reason', 'sequenceExpected', 'sequenceReceived', 'chainHashExpected'])
			->whereMarket($eSaleMarket)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->makeArray(fn(MarketDeviceAlert $eMarketDeviceAlert) => [
				$eMarketDeviceAlert['reason'],
				$eMarketDeviceAlert['sequenceExpected'],
				$eMarketDeviceAlert['sequenceReceived'],
				$eMarketDeviceAlert['chainHashExpected'],
			]);

	}

	protected function getDevice(Sale $eSaleMarket, string $key = self::KEY): MarketDevice {

		return MarketDevice::model()
			->select(['id', 'sequence', 'chainHash', 'pending'])
			->whereMarket($eSaleMarket)
			->whereKey($key)
			->get();

	}

	protected function close(Sale $eSaleMarket): Sale {

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		return $this->getMarket($eSaleMarket['id']);

	}

	protected function getAlerts(Sale $eSaleMarket): array {

		return MarketDeviceAlert::model()
			->whereMarket($eSaleMarket)
			->sort(['id' => SORT_ASC])
			->getColumn('reason');

	}

	public function testReplayThroughTheApiReturnsTheSameSale(): void {

		$eSaleMarket = $this->openMarket();

		$body = ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $this->getInput(1, MarketDeviceLib::chain(NULL, 1)));

		$first = $this->callApi('POST', 'marketSale', body: $body);
		$this->assertEquals(201, $first['status'], json_encode($first['body']));

		$second = $this->callApi('POST', 'marketSale', body: $body);
		$this->assertEquals(200, $second['status'], 'un rejeu ne crée rien et le dit : '.json_encode($second['body']));
		$this->assertEquals($first['body']['id'], $second['body']['id'], 'le rejeu rend la vente du premier envoi');

		$this->assertEquals(1, Sale::model()->whereMarketParent($eSaleMarket)->whereMarketSequence(1)->count(), 'une seule vente pour la séquence 1');
		$this->assertEquals([], $this->getAlerts($eSaleMarket), 'un rejeu n\'est pas une vente perdue');

	}

	public function testReplayThroughTheLibReturnsTheSameSale(): void {

		$eSaleMarket = $this->openMarket();

		$eSale = $this->send($eSaleMarket, $this->getInput(1));
		$this->assertFalse($eSale['replayed']);

		$eSaleReplayed = $this->send($eSaleMarket, $this->getInput(1));
		$this->assertTrue($eSaleReplayed['replayed']);
		$this->assertEquals($eSale['id'], $eSaleReplayed['id']);

		$this->assertEquals(1, MarketDevice::model()->whereMarket($eSaleMarket)->whereKey(self::KEY)->getValue('sequence'));

		$this->send($eSaleMarket, $this->getInput(2, more: ['pending' => 4]));
		$this->send($eSaleMarket, $this->getInput(1, more: ['pending' => 7]));

		$this->assertEquals(4, MarketDevice::model()->whereMarket($eSaleMarket)->whereKey(self::KEY)->getValue('pending'), 'un rejeu en retard ne remplace pas ce que la vente la plus récente a déclaré en attente');

	}

	public function testTwoDevicesKeepTheirOwnSequence(): void {

		$eSaleMarket = $this->openMarket();

		$eSale = $this->send($eSaleMarket, $this->getInput(1));
		$eSaleOther = $this->send($eSaleMarket, $this->getInput(1, key: self::KEY_OTHER));

		$this->assertTrue($eSale->is($eSaleOther) === FALSE, 'la séquence 1 de chaque appareil est une vente');
		$this->assertEquals(2, MarketDevice::model()->whereMarket($eSaleMarket)->count());

	}

	public function testSaleWithoutDeviceStillOpens(): void {

		$eSaleMarket = $this->openMarket();

		$eSale = $this->send($eSaleMarket, []);

		$this->assertTrue($eSale->exists());
		$this->assertTrue($eSale['marketDevice']->empty());
		$this->assertEquals(2, MarketDevice::model()->whereMarket($eSaleMarket)->count(), 'sans clé, aucun service n\'est pris en plus de ceux du décor');

	}

	public function testSoldAtIsBoundedToTheMarketDay(): void {

		$this->setClock(\Clock::date().' 12:00:00');

		$eSaleMarket = $this->openMarket();

		$eSale = $this->send($eSaleMarket, $this->getInput(1, more: ['soldAt' => \Clock::date().' 09:30:00']));
		$this->assertEquals(\Clock::date().' 09:30:00', $eSale['soldAt'], 'une heure dans la journée du marché et avant l\'envoi est gardée');

		$eSale = $this->send($eSaleMarket, $this->getInput(2, more: ['soldAt' => '2001-01-01 09:30:00']));
		$this->assertEquals(\Clock::datetime(), $eSale['soldAt'], 'une heure hors de la journée prend l\'heure d\'envoi');

		$eSale = $this->send($eSaleMarket, $this->getInput(3, more: ['soldAt' => \Clock::date().' 18:00:00']));
		$this->assertEquals(\Clock::datetime(), $eSale['soldAt'], 'une heure postérieure à l\'envoi prend l\'heure d\'envoi');

	}

	public function testInvalidSendIsRefused(): void {

		$eSaleMarket = $this->openMarket();

		// Une heure illisible ou au format ISO 8601 se refuse : comparée telle quelle aux bornes, elle serait lue de travers
		$cases = [
			['MarketDevice::key.uuid', $this->getInput(1, key: 'pas-un-uuid-pas-un-uuid-pas-un-uuid1')],
			['Sale::marketSequence.required', $this->getInput(1, more: ['marketSequence' => NULL])],
			['Sale::soldAt.check', $this->getInput(1, more: ['soldAt' => \Clock::date().' 0abc'])],
			['Sale::soldAt.check', $this->getInput(1, more: ['soldAt' => \Clock::date().'T09:30:00'])],
			['Sale::marketChainHash.sha256', $this->getInput(1, str_repeat('A', 64))],
		];

		foreach($cases as [$fail, $input]) {

			$fw = new \FailWatch();

			$eSale = $this->sendFromDevice($eSaleMarket, $input);

			$this->assertTrue($eSale->empty(), $fail);
			$this->assertTrue($fw->has($fail), $fail.' : '.json_encode($fw->get()));

		}

		$this->assertEquals(2, MarketDevice::model()->whereMarket($eSaleMarket)->count(), 'un envoi refusé ne prend aucun service');
		$this->assertEquals(0, $this->getDevice($eSaleMarket)['sequence'], 'et n\'avance pas l\'appareil');
		$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'ni n\'ouvre de vente');

		$response = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $cases[0][1]));
		$this->assertEquals(400, $response['status'], json_encode($response['body']));

	}

	public function testSequenceGapRaisesAnAlert(): void {

		$eSaleMarket = $this->openMarket();

		$this->send($eSaleMarket, $this->getInput(1));
		$this->send($eSaleMarket, $this->getInput(3));

		$this->assertEquals([MarketDeviceAlert::SEQUENCE_GAP], $this->getAlerts($eSaleMarket));

		$eMarketDeviceAlert = MarketDeviceAlert::model()
			->select(['sequenceExpected', 'sequenceReceived'])
			->whereMarket($eSaleMarket)
			->get();

		$this->assertEquals(2, $eMarketDeviceAlert['sequenceExpected']);
		$this->assertEquals(3, $eMarketDeviceAlert['sequenceReceived']);

		// La vente manquante arrive enfin : elle comble le trou sans nouvelle alerte ni recul de la séquence
		$this->send($eSaleMarket, $this->getInput(2));

		$this->assertEquals([MarketDeviceAlert::SEQUENCE_GAP], $this->getAlerts($eSaleMarket));
		$this->assertEquals(3, MarketDevice::model()->whereMarket($eSaleMarket)->getValue('sequence'));

	}

	public function testChainBrokenRaisesAnAlert(): void {

		$eSaleMarket = $this->openMarket();

		$chainHash1 = MarketDeviceLib::chain(NULL, 1);

		$this->send($eSaleMarket, $this->getInput(1, $chainHash1));
		$this->send($eSaleMarket, $this->getInput(2, MarketDeviceLib::chain($chainHash1, 2)));

		$this->assertEquals([], $this->getAlerts($eSaleMarket), 'une chaîne suivie ne lève rien');

		$this->send($eSaleMarket, $this->getInput(3, MarketDeviceLib::chain(NULL, 3)));

		$this->assertEquals([MarketDeviceAlert::CHAIN_BROKEN], $this->getAlerts($eSaleMarket));

	}

	public function testSaleAfterCloseIsSetAside(): void {

		$eSaleMarket = $this->openMarket();

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		$eSaleMarket = $this->getMarket($eSaleMarket['id']);
		$this->assertTrue($eSaleMarket->isMarketClosed());

		$fw = new \FailWatch();
		MarketLib::createFromMarket($eSaleMarket, []);
		$this->assertTrue($fw->has('Sale::canNotSell'), 'sans appareil, un marché clos n\'encaisse plus');

		$eSale = $this->send($eSaleMarket, $this->getInput(1));

		$this->assertFalse($eSale->exists(), 'la vente encaissée hors ligne n\'entre pas dans un marché clos');
		$this->assertEquals(MarketDeviceSetAside::AFTER_CLOSE, $eSale['eMarketDeviceSetAside']['reason'], 'elle est mise de côté');
		$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count());
		$this->assertEquals([], $this->getAlerts($eSaleMarket), 'la mise de côté ne lève pas d\'alerte de clôture');

	}

	public function testMarketNotOpenRefusesTheDevice(): void {

		$eSaleMarket = $this->createMarket();

		$service = $this->callApi('POST', 'marketDevice', body: ['market' => $eSaleMarket['id'], 'key' => self::KEY, 'secret' => $this->getSecret(self::KEY)]);

		$this->assertEquals(412, $service['status'], json_encode($service['body']));
		$this->assertEquals('market_not_selling', $service['body'][0]['code'] ?? NULL);

		$response = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $this->getInput(1)));

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('market_device_no_service', $response['body'][0]['code'] ?? NULL, 'sans service, l\'envoi est refusé');

	}

	public function testDeviceSaleIsNotDeletedAndReplayKeepsItCanceled(): void {

		$eSaleMarket = $this->openMarket();

		$eSale = $this->send($eSaleMarket, $this->getInput(1));
		$eSale = SaleLib::getById($eSale['id']);

		$this->assertFalse($eSale->acceptDeleteMarketSale(), 'une vente envoyée par un appareil ne se supprime pas');

		$eSaleWeb = SaleLib::getById($this->send($eSaleMarket, [])['id']);
		$this->assertTrue($eSaleWeb->acceptDeleteMarketSale(), 'une vente vide de l\'encaissement en ligne reste supprimable');

		$this->assertTrue(SaleLib::updatePreparationStatus($eSale, Sale::CANCELED));

		$eSaleReplayed = $this->send($eSaleMarket, $this->getInput(1));

		$this->assertEquals($eSale['id'], $eSaleReplayed['id'], 'le renvoi tardif rend la vente annulée');
		$this->assertEquals(Sale::CANCELED, $eSaleReplayed['preparationStatus'], 'et ne la recrée pas');

	}

	public function testSchoolCanNotSell(): void {

		$eSaleMarket = $this->openMarket();
		$eSaleMarket['structure']['producerType'] = \structure\Structure::SCHOOL;

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1));

		$this->assertTrue($eSale->empty());
		$this->assertTrue($fw->has('Sale::market.write'), json_encode($fw->get()));
		$this->assertEquals(0, $this->getDevice($eSaleMarket)['sequence']);

	}

	/** Ajoutées à toutes les ventes, ces données changeraient la signature de celles déjà signées. */
	public function testSignatureDataOnlyGrowsForDeviceSales(): void {

		$eSaleMarket = $this->openMarket();

		$eSaleWeb = SaleLib::getById($this->send($eSaleMarket, [])['id']);
		$eSaleDevice = SaleLib::getById($this->send($eSaleMarket, $this->getInput(1))['id']);

		$dataWeb = SaleLib::getSignatureData($eSaleWeb, new \Collection(), new \Collection());
		$dataDevice = SaleLib::getSignatureData($eSaleDevice, new \Collection(), new \Collection());

		$this->assertEquals(['id', 'status', 'amountIncludingVat', 'transactionDate', 'paymentDate', 'paymentStatus', 'paymentMethods', 'items'], array_keys($dataWeb));
		$this->assertEquals(1, $dataDevice['marketSequence']);
		$this->assertEquals($eSaleDevice['marketDevice']['id'], $dataDevice['marketDevice']);
		$this->assertEquals($eSaleDevice['soldAt'], $dataDevice['soldAt']);

	}

	public function testReplayTenTimesKeepsOneSale(): void {

		$eSaleMarket = $this->openMarket();

		$body = ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $this->getInput(1, MarketDeviceLib::chain(NULL, 1), more: ['pending' => 3]));

		$first = $this->callApi('POST', 'marketSale', body: $body);
		$this->assertEquals(201, $first['status'], json_encode($first['body']));

		$eSale = new Sale(['id' => $first['body']['id']]);

		$payments = \payment\Payment::model()->whereSale($eSale)->count();
		$device = $this->getDevice($eSaleMarket)->extracts(['id', 'sequence', 'chainHash', 'pending']);

		for($replay = 1; $replay <= 10; $replay++) {

			$response = $this->callApi('POST', 'marketSale', body: $body);

			$this->assertEquals(200, $response['status'], 'rejeu '.$replay.' : '.json_encode($response['body']));
			$this->assertEquals($first['body']['id'], $response['body']['id'], 'rejeu '.$replay);

		}

		$this->assertEquals(1, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'une seule vente après dix rejeux');
		$this->assertEquals(2, MarketDevice::model()->whereMarket($eSaleMarket)->count(), 'aucun service de plus que ceux du décor');
		$this->assertEquals($device, $this->getDevice($eSaleMarket)->extracts(['id', 'sequence', 'chainHash', 'pending']), 'l\'appareil ne bouge pas');
		$this->assertEquals($payments, \payment\Payment::model()->whereSale($eSale)->count(), 'le règlement par défaut n\'est pas reposé');
		$this->assertEquals([], $this->getAlertRows($eSaleMarket));

	}

	/**
	 * Le sceau fait l'identité de la vente sur l'appareil : le même numéro renvoyé sous un autre sceau, vérifié, est
	 * une seconde vente. La première reste telle qu'elle a été reçue, la seconde est mise de côté entière, et le
	 * gérant en est averti, une alerte par envoi.
	 */
	public function testSequenceReusedKeepsTheFirstSaleAndSetsTheOtherAside(): void {

		$this->setClock(\Clock::date().' 12:00:00');

		$eSaleMarket = $this->openMarket();

		$chainHash = MarketDeviceLib::chain(NULL, 1);

		$eSale = $this->send($eSaleMarket, $this->getInput(1, $chainHash));

		// Le rejeu de la même vente, autant de fois qu'on veut, la file déclarée n'étant pas scellée : aucune alerte
		$this->send($eSaleMarket, $this->getInput(1, $chainHash, more: ['pending' => 5]));
		$this->send($eSaleMarket, $this->getInput(1, $chainHash));

		$this->assertEquals([], $this->getAlertRows($eSaleMarket));

		$inputReused = $this->getInput(1, MarketDeviceLib::chain(NULL, 9), more: [
			'pending' => 5,
			'soldAt' => \Clock::date().' 11:00:00',
		]);

		$eSaleReused = $this->send($eSaleMarket, $inputReused);

		$this->assertFalse($eSaleReused->exists(), 'la seconde vente n\'est pas créée');
		$this->assertEquals(MarketDeviceSetAside::SEQUENCE_REUSED, $eSaleReused['eMarketDeviceSetAside']['reason'], 'elle est mise de côté');

		$eSaleStored = Sale::model()
			->select(['marketChainHash', 'soldAt'])
			->whereId($eSale['id'])
			->get();

		$this->assertEquals(['marketChainHash' => $chainHash, 'soldAt' => \Clock::date().' 08:15:00'], $eSaleStored->extracts(['marketChainHash', 'soldAt']), 'la première n\'est pas réécrite');
		$this->assertEquals(['sequence' => 1, 'chainHash' => $chainHash, 'pending' => 0], $this->getDevice($eSaleMarket)->extracts(['sequence', 'chainHash', 'pending']));
		$this->assertEquals(1, Sale::model()->whereMarketParent($eSaleMarket)->count());

		// L'alerte porte le maillon de la vente gardée, et la séquence que l'appareil devait envoyer ensuite
		$rows = [[MarketDeviceAlert::SEQUENCE_REUSED, 2, 1, $chainHash]];

		$this->assertEquals($rows, $this->getAlertRows($eSaleMarket));

		$response = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $inputReused));

		$this->assertEquals(202, $response['status'], json_encode($response['body']));
		$this->assertEquals(MarketDeviceSetAside::SEQUENCE_REUSED, $response['body']['setAside']['reason'] ?? NULL);
		$this->assertEquals($eSaleReused['eMarketDeviceSetAside']['id'], $response['body']['setAside']['id'] ?? NULL, 'le renvoi de la seconde rend la même ligne');

		$rows[] = [MarketDeviceAlert::SEQUENCE_REUSED, 2, 1, $chainHash];

		$this->assertEquals($rows, $this->getAlertRows($eSaleMarket), 'une alerte par envoi, pas davantage');

	}

	/**
	 * Tout ce que l'appareil scelle compare deux envois du même numéro : l'heure, le maillon, une ligne, un
	 * règlement. Chaque différence est une autre vente, mise de côté sur sa propre ligne.
	 */
	public function testSequenceReusedIsReadOnTheWholeSale(): void {

		$this->setClock(\Clock::date().' 12:00:00');

		$eSaleMarket = $this->openMarket();

		$eSale = $this->send($eSaleMarket, $this->getInput(1));

		$item = $this->seal($eSaleMarket, $this->getInput(1))['items'][0];

		$cases = [
			'une autre heure' => ['soldAt' => \Clock::date().' 08:15:01'],
			'un maillon' => ['marketChainHash' => MarketDeviceLib::chain(NULL, 1)],
			'une autre quantité' => ['items' => [['number' => 20000, 'price' => 600] + $item]],
			'deux règlements' => ['payments' => [['method' => $this->getMethod()['id'], 'amount' => 100], ['method' => $this->getMethod()['id'], 'amount' => 200]]],
		];

		$rows = [];

		foreach($cases as $case => $more) {

			$eSaleReused = $this->send($eSaleMarket, $this->getInput(1, more: $more));

			$rows[] = [MarketDeviceAlert::SEQUENCE_REUSED, 2, 1, NULL];

			$this->assertEquals(MarketDeviceSetAside::SEQUENCE_REUSED, $eSaleReused['eMarketDeviceSetAside']['reason'] ?? NULL, $case);
			$this->assertEquals($rows, $this->getAlertRows($eSaleMarket), $case.' : une alerte, une seule');

		}

		$this->assertEquals(count($cases), MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count(), 'une ligne par vente différente');
		$this->assertEquals(1, Sale::model()->whereMarketParent($eSaleMarket)->count());

		$eSaleReplayed = $this->send($eSaleMarket, $this->getInput(1, more: ['pending' => 3]));

		$this->assertTrue($eSaleReplayed['replayed'], 'le même contenu reste un rejeu');
		$this->assertEquals($eSale['id'], $eSaleReplayed['id']);

	}

	/**
	 * Un appareil dont l'horloge avance envoie une heure à venir : le serveur range la vente à l'heure d'envoi,
	 * mais garde l'heure envoyée. Le même envoi rejoué plus tard, quand cette heure est passée, est reconnu.
	 */
	public function testReplayFromADeviceWhoseClockIsAheadRaisesNothing(): void {

		$this->setClock(\Clock::date().' 12:00:00');

		$eSaleMarket = $this->openMarket();

		$ahead = \Clock::date().' 12:04:00';
		$otherDay = date('Y-m-d', strtotime(\Clock::date().' - 1 DAY')).' 18:30:00';

		$eSale = $this->send($eSaleMarket, $this->getInput(1, more: ['soldAt' => $ahead]));
		$eSaleOtherDay = $this->send($eSaleMarket, $this->getInput(2, more: ['soldAt' => $otherDay]));

		$this->assertEquals(
			['soldAt' => \Clock::date().' 12:00:00', 'marketSoldAt' => $ahead],
			Sale::model()->select(['soldAt', 'marketSoldAt'])->whereId($eSale['id'])->get()->extracts(['soldAt', 'marketSoldAt']),
			'l\'heure à venir date la vente à l\'envoi et se garde telle quelle à côté'
		);
		$this->assertEquals($otherDay, Sale::model()->whereId($eSaleOtherDay['id'])->getValue('marketSoldAt'));

		// Cinq minutes plus tard, l'heure envoyée est passée : le serveur la garderait désormais pour `soldAt`
		$this->setClock(\Clock::date().' 12:05:00');

		$eSaleReplayed = $this->send($eSaleMarket, $this->getInput(1, more: ['soldAt' => $ahead]));
		$this->send($eSaleMarket, $this->getInput(2, more: ['soldAt' => $otherDay]));

		$this->assertTrue($eSaleReplayed['replayed']);
		$this->assertEquals($eSale['id'], $eSaleReplayed['id']);
		$this->assertEquals([], $this->getAlertRows($eSaleMarket), 'le même envoi rejoué n\'est pas une autre vente');

		// Le cas visé reste vu : le même numéro avec une autre heure
		$this->send($eSaleMarket, $this->getInput(1, more: ['soldAt' => \Clock::date().' 12:04:30']));

		$this->assertEquals([[MarketDeviceAlert::SEQUENCE_REUSED, 3, 1, NULL]], $this->getAlertRows($eSaleMarket));

	}

	public function testReplayAfterCloseAnswers200WithoutAlert(): void {

		$eSaleMarket = $this->openMarket();

		$body = ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $this->getInput(1));

		$first = $this->callApi('POST', 'marketSale', body: $body);
		$this->assertEquals(201, $first['status'], json_encode($first['body']));

		$this->close($eSaleMarket);

		$replay = $this->callApi('POST', 'marketSale', body: $body);

		$this->assertEquals(200, $replay['status'], json_encode($replay['body']));
		$this->assertEquals($first['body']['id'], $replay['body']['id']);
		$this->assertEquals([], $this->getAlertRows($eSaleMarket), 'la vente a été reçue avant la clôture, son rejeu ne la signale pas');
		$this->assertEquals(1, Sale::model()->whereMarketParent($eSaleMarket)->count());

	}

	/** Sans le filtre, MySQL lirait « 12abc » comme 12 et la vente entrerait sur un marché que l'envoi ne nomme pas. */
	public function testMalformedMarketIsUnknown(): void {

		$eSaleMarket = $this->openMarket();

		foreach([
			'suffixe' => $eSaleMarket['id'].'abc',
			'espace' => ' '.$eSaleMarket['id'],
			'décimale en chaîne' => $eSaleMarket['id'].'.0',
			'décimale en nombre' => $eSaleMarket['id'] + 0.5,
			'tableau' => [$eSaleMarket['id']],
			'négatif, inconnu avec ou sans filtre' => -3,
		] as $case => $market) {

			$response = $this->callApi('POST', 'marketSale', body: ['market' => $market] + $this->seal($eSaleMarket, $this->getInput(1)));

			$this->assertEquals(404, $response['status'], $case.' : '.json_encode($response['body']));
			$this->assertEquals('unknown_market', $response['body'][0]['code'] ?? NULL, $case);
			$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), $case.' : aucune vente créée');

		}

		$response = $this->callApi('POST', 'marketSale', body: ['market' => (string)$eSaleMarket['id']] + $this->seal($eSaleMarket, $this->getInput(1)));

		$this->assertEquals(201, $response['status'], json_encode($response['body']));
		$this->assertEquals(1, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'l\'identifiant en chaîne de chiffres désigne bien le marché');

		$replay = $this->callApi('POST', 'marketSale', body: ['market' => (float)$eSaleMarket['id']] + $this->seal($eSaleMarket, $this->getInput(1)));

		$this->assertEquals(200, $replay['status'], 'un flottant entier désigne le marché, et le même envoi y est un rejeu : '.json_encode($replay['body']));
		$this->assertEquals($response['body']['id'], $replay['body']['id']);

	}

	public function testDeviceSaleIsNotDeletedThroughTheApi(): void {

		$eSaleMarket = $this->openMarket();

		$body = ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $this->getInput(1));

		$first = $this->callApi('POST', 'marketSale', body: $body);
		$this->assertEquals(201, $first['status'], json_encode($first['body']));

		$delete = $this->callApi('DELETE', 'marketSale/{id}', get: ['id' => $first['body']['id']]);

		$this->assertTrue($delete['status'] >= 400 and $delete['status'] < 500, 'la suppression est refusée : '.$delete['status'].' '.json_encode($delete['body']));
		$this->assertTrue(Sale::model()->whereId($first['body']['id'])->exists(), 'la vente est toujours là');

		$replay = $this->callApi('POST', 'marketSale', body: $body);

		$this->assertEquals(200, $replay['status'], json_encode($replay['body']));
		$this->assertEquals($first['body']['id'], $replay['body']['id'], 'le rejeu ne recrée pas la vente qu\'on a voulu supprimer');

	}

	public function testReceiveCalledTwiceWritesNothingMore(): void {

		$eSaleMarket = $this->openMarket();

		$this->send($eSaleMarket, $this->getInput(1));
		$eSale = $this->send($eSaleMarket, $this->getInput(3, MarketDeviceLib::chain(NULL, 3), more: ['pending' => 2]));

		$rows = $this->getAlertRows($eSaleMarket);
		$device = $this->getDevice($eSaleMarket)->extracts(['sequence', 'chainHash', 'pending']);

		$this->assertEquals([[MarketDeviceAlert::SEQUENCE_GAP, 2, 3, NULL]], $rows);

		MarketDeviceLib::receive($eSale['marketDevice'], $eSale, NULL);
		MarketDeviceLib::receive($eSale['marketDevice'], $eSale, NULL);

		$this->assertEquals($rows, $this->getAlertRows($eSaleMarket), 'la même vente reçue de nouveau ne lève pas une seconde alerte');
		$this->assertEquals($device, $this->getDevice($eSaleMarket)->extracts(['sequence', 'chainHash', 'pending']));

	}

	public function testTwoDevicesWithTheSameSequenceRaiseNothing(): void {

		$eSaleMarket = $this->openMarket();

		foreach([1, 2, 3] as $sequence) {
			$this->send($eSaleMarket, $this->getInput($sequence));
			$this->send($eSaleMarket, $this->getInput($sequence, key: self::KEY_OTHER));
		}

		$this->assertEquals(6, Sale::model()->whereMarketParent($eSaleMarket)->count());
		$this->assertEquals(3, Sale::model()->whereMarketDevice($this->getDevice($eSaleMarket))->count());
		$this->assertEquals(3, Sale::model()->whereMarketDevice($this->getDevice($eSaleMarket, self::KEY_OTHER))->count());
		$this->assertEquals([], $this->getAlertRows($eSaleMarket));

	}

	public function testGapOfOneAndOfAThousandCarryTheirSequences(): void {

		$eSaleMarket = $this->openMarket();

		// Un appareil neuf qui commence à 2 : la séquence 1 manque déjà
		$this->send($eSaleMarket, $this->getInput(2));
		$this->send($eSaleMarket, $this->getInput(3));
		$this->send($eSaleMarket, $this->getInput(5));
		$this->send($eSaleMarket, $this->getInput(1006));

		$this->assertEquals([
			[MarketDeviceAlert::SEQUENCE_GAP, 1, 2, NULL],
			[MarketDeviceAlert::SEQUENCE_GAP, 4, 5, NULL],
			[MarketDeviceAlert::SEQUENCE_GAP, 6, 1006, NULL],
		], $this->getAlertRows($eSaleMarket));

	}

	public function testLateSequenceMovesNothingBack(): void {

		$eSaleMarket = $this->openMarket();

		$chainHash5 = MarketDeviceLib::chain(NULL, 5);

		$this->send($eSaleMarket, $this->getInput(1));
		$this->send($eSaleMarket, $this->getInput(5, $chainHash5, more: ['pending' => 4]));

		$device = ['sequence' => 5, 'chainHash' => $chainHash5, 'pending' => 4];
		$rows = [[MarketDeviceAlert::SEQUENCE_GAP, 2, 5, NULL]];

		$this->assertEquals($device, $this->getDevice($eSaleMarket)->extracts(['sequence', 'chainHash', 'pending']));

		// Les ventes restées en file arrivent dans le désordre, avec des maillons que plus rien ne permet de juger
		foreach([3, 4, 2] as $sequence) {

			$eSale = $this->send($eSaleMarket, $this->getInput($sequence, MarketDeviceLib::chain(NULL, $sequence), more: ['pending' => 9]));

			$this->assertFalse($eSale['replayed'], 'la séquence '.$sequence.' en retard est une vente neuve');
			$this->assertEquals($device, $this->getDevice($eSaleMarket)->extracts(['sequence', 'chainHash', 'pending']), 'séquence '.$sequence);
			$this->assertEquals($rows, $this->getAlertRows($eSaleMarket), 'séquence '.$sequence);

		}

		$this->send($eSaleMarket, $this->getInput(6, MarketDeviceLib::chain($chainHash5, 6)));

		$this->assertEquals($rows, $this->getAlertRows($eSaleMarket), 'la suite reprend sur la dernière séquence reçue, sans alerte');
		$this->assertEquals(5, Sale::model()->whereMarketParent($eSaleMarket)->whereMarketSequence('<', 6)->count());

	}

	public function testFirstSaleChainedOnSomethingBreaksTheChain(): void {

		$eSaleMarket = $this->openMarket();

		$this->send($eSaleMarket, $this->getInput(1, MarketDeviceLib::chain(NULL, 2)));

		$this->assertEquals([[MarketDeviceAlert::CHAIN_BROKEN, 1, 1, MarketDeviceLib::chain(NULL, 1)]], $this->getAlertRows($eSaleMarket));

	}

	public function testChainBrokenAtTheSecondSendThenFollowed(): void {

		$eSaleMarket = $this->openMarket();

		$chainHash1 = MarketDeviceLib::chain(NULL, 1);
		$chainHashBroken = MarketDeviceLib::chain(NULL, 2);

		$this->send($eSaleMarket, $this->getInput(1, $chainHash1));
		$this->send($eSaleMarket, $this->getInput(2, $chainHashBroken));

		$rows = [[MarketDeviceAlert::CHAIN_BROKEN, 2, 2, MarketDeviceLib::chain($chainHash1, 2)]];

		$this->assertEquals($rows, $this->getAlertRows($eSaleMarket));
		$this->assertEquals($chainHashBroken, $this->getDevice($eSaleMarket)['chainHash'], 'le maillon reçu est gardé, même rompu');

		// Juste après la rupture, la vente suivante se chaîne sur le maillon reçu : une rupture, une alerte
		$chainHash3 = MarketDeviceLib::chain($chainHashBroken, 3);
		$this->send($eSaleMarket, $this->getInput(3, $chainHash3));

		$this->assertEquals($rows, $this->getAlertRows($eSaleMarket));

		// Chaînée sur le maillon d'avant la rupture, elle en lève une seconde
		$this->send($eSaleMarket, $this->getInput(4, MarketDeviceLib::chain($chainHash1, 4)));

		$rows[] = [MarketDeviceAlert::CHAIN_BROKEN, 4, 4, MarketDeviceLib::chain($chainHash3, 4)];

		$this->assertEquals($rows, $this->getAlertRows($eSaleMarket));

	}

	/** Un appareil qui n'a jamais envoyé de maillon ne tient pas de chaîne : rien ne se compare, rien ne se lève. */
	public function testDeviceThatNeverChainedRaisesNothing(): void {

		$eSaleMarket = $this->openMarket();

		$this->send($eSaleMarket, $this->getInput(1));
		$this->send($eSaleMarket, $this->getInput(2));

		$this->assertEquals(NULL, $this->getDevice($eSaleMarket)['chainHash']);

		// Son premier maillon arrive en cours de route : il n'y a rien à quoi le comparer
		$chainHash3 = MarketDeviceLib::chain(NULL, 99);
		$this->send($eSaleMarket, $this->getInput(3, $chainHash3));

		$this->assertEquals([], $this->getAlertRows($eSaleMarket));
		$this->assertEquals($chainHash3, $this->getDevice($eSaleMarket)['chainHash'], 'la chaîne commence au premier maillon reçu');

	}

	/** Un appareil qui a chaîné puis envoie une vente sans maillon a rompu sa chaîne, et le dernier maillon reçu reste attendu. */
	public function testSaleWithoutLinkAfterAChainBreaksIt(): void {

		$eSaleMarket = $this->openMarket();

		$chainHash1 = MarketDeviceLib::chain(NULL, 1);

		$this->send($eSaleMarket, $this->getInput(1, $chainHash1));
		$this->send($eSaleMarket, $this->getInput(2));

		$rows = [[MarketDeviceAlert::CHAIN_BROKEN, 2, 2, MarketDeviceLib::chain($chainHash1, 2)]];

		$this->assertEquals($rows, $this->getAlertRows($eSaleMarket));
		$this->assertEquals(['sequence' => 2, 'chainHash' => $chainHash1], $this->getDevice($eSaleMarket)->extracts(['sequence', 'chainHash']), 'le maillon attendu n\'est pas effacé');

		// La comparaison ne s'éteint pas : une seconde vente sans maillon est signalée à son tour
		$this->send($eSaleMarket, $this->getInput(3));

		$rows[] = [MarketDeviceAlert::CHAIN_BROKEN, 3, 3, MarketDeviceLib::chain($chainHash1, 3)];

		$this->assertEquals($rows, $this->getAlertRows($eSaleMarket));

		// Chaînée sur le dernier maillon reçu, la vente suivante reprend la chaîne sans alerte
		$chainHash4 = MarketDeviceLib::chain($chainHash1, 4);
		$this->send($eSaleMarket, $this->getInput(4, $chainHash4));

		$this->assertEquals($rows, $this->getAlertRows($eSaleMarket));
		$this->assertEquals($chainHash4, $this->getDevice($eSaleMarket)['chainHash']);

	}

	/** Le rejeu rend la vente reçue sans rien y réécrire : un règlement retiré depuis n'est pas reposé. */
	public function testReplayDoesNotPutBackAPaymentRemovedByTheCashier(): void {

		$eSaleMarket = $this->openMarket();

		$eSale = $this->send($eSaleMarket, $this->getInput(1));

		// Sans Lib : seul compte ici qu'il n'y ait plus de règlement, quel que soit le geste qui l'a retiré
		\payment\Payment::model()->whereSale($eSale)->delete();

		$this->send($eSaleMarket, $this->getInput(1));

		$this->assertEquals(0, \payment\Payment::model()->whereSale($eSale)->count());

	}

	public function testGapWithAnUnknownLinkRaisesOnlyTheGap(): void {

		$eSaleMarket = $this->openMarket();

		$this->send($eSaleMarket, $this->getInput(1, MarketDeviceLib::chain(NULL, 1)));
		$this->send($eSaleMarket, $this->getInput(4, MarketDeviceLib::chain(NULL, 99)));

		$rows = [[MarketDeviceAlert::SEQUENCE_GAP, 2, 4, NULL]];

		$this->assertEquals($rows, $this->getAlertRows($eSaleMarket), 'le maillon d\'une vente après un trou ne se juge pas');

		// La vente qui suit le trou se chaîne sur le maillon reçu : pas de rupture
		$this->send($eSaleMarket, $this->getInput(5, MarketDeviceLib::chain(MarketDeviceLib::chain(NULL, 99), 5)));

		$this->assertEquals($rows, $this->getAlertRows($eSaleMarket));

	}

	/**
	 * Sur un marché clos, l'envoi est mis de côté mais le service ouvert avance comme pour une vente reçue, sans
	 * quoi il ne pourrait jamais être rendu : les alertes de suite sont posées, celle de clôture ne l'est pas.
	 */
	public function testSetAsideOnAClosedMarketKeepsTheOtherAlerts(): void {

		$eSaleMarket = $this->openMarket();

		$chainHash1 = MarketDeviceLib::chain(NULL, 1);
		$chainHashBroken = MarketDeviceLib::chain(NULL, 2);

		$this->send($eSaleMarket, $this->getInput(1, $chainHash1));

		$eSaleMarket = $this->close($eSaleMarket);

		$this->send($eSaleMarket, $this->getInput(2, $chainHashBroken));
		$this->send($eSaleMarket, $this->getInput(4));
		$this->send($eSaleMarket, $this->getInput(3));
		$this->send($eSaleMarket, $this->getInput(4));

		$this->assertEquals([
			[MarketDeviceAlert::CHAIN_BROKEN, 2, 2, MarketDeviceLib::chain($chainHash1, 2)],
			[MarketDeviceAlert::SEQUENCE_GAP, 3, 4, NULL],
		], $this->getAlertRows($eSaleMarket), 'la vente en retard et le renvoi de la 4 ne lèvent rien');

		$this->assertEquals(4, $this->getDevice($eSaleMarket)['sequence']);
		$this->assertEquals(3, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count(), 'le renvoi de la 4 rend la ligne déjà gardée');
		$this->assertEquals(1, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'seule la vente d\'avant la clôture est entrée');

	}

	public function testAlertsCarryTheirStructureAndTheirDevice(): void {

		$eSaleMarket = $this->openMarket();
		$eSaleMarketOther = $this->openMarket();

		$this->send($eSaleMarket, $this->getInput(1));
		$this->send($eSaleMarket, $this->getInput(2, key: self::KEY_OTHER));
		$this->send($eSaleMarketOther, $this->getInput(1));

		$cMarketDeviceAlert = MarketDeviceAlert::model()
			->select(['structure', 'market', 'marketDevice'])
			->whereStructure($this->eStructure)
			->whereMarket('IN', [$eSaleMarket, $eSaleMarketOther])
			->getCollection();

		$this->assertEquals(1, $cMarketDeviceAlert->count(), 'un seul des trois appareils a un trou');

		$eMarketDeviceAlert = $cMarketDeviceAlert->first();

		$this->assertEquals($this->eStructure['id'], $eMarketDeviceAlert['structure']['id']);
		$this->assertEquals($eSaleMarket['id'], $eMarketDeviceAlert['market']['id']);
		$this->assertEquals($this->getDevice($eSaleMarket, self::KEY_OTHER)['id'], $eMarketDeviceAlert['marketDevice']['id']);

		if($this->requireStructureForeign()) {
			$this->assertEquals(0, MarketDeviceAlert::model()->whereStructure($this->getStructureForeign())->whereMarket('IN', [$eSaleMarket, $eSaleMarketOther])->count(), 'lue sous une autre structure, l\'alerte n\'existe pas');
		}

	}

	/**
	 * Les trois champs de l'appareil s'ajoutent après ceux d'avant le lot L1, puis les quatre d'une vente scellée
	 * après eux (lot L2b), et l'appareil seul les fait apparaître.
	 */
	public function testSignatureDataFollowsTheDeviceAndNothingElse(): void {

		$this->setClock(\Clock::date().' 12:00:00');

		$eSaleMarket = $this->openMarket();

		$eSaleWeb = SaleLib::getById($this->send($eSaleMarket, [])['id']);
		$eSaleDevice = SaleLib::getById($this->send($eSaleMarket, $this->getInput(7, MarketDeviceLib::chain(NULL, 7)))['id']);

		$keys = ['id', 'status', 'amountIncludingVat', 'transactionDate', 'paymentDate', 'paymentStatus', 'paymentMethods', 'items'];

		$dataDevice = SaleLib::getSignatureData($eSaleDevice, new \Collection(), new \Collection());

		$this->assertEquals([...$keys, 'marketDevice', 'marketSequence', 'soldAt', 'marketSeal', 'marketSoldAt', 'document', 'paymentPaidAt'], array_keys($dataDevice));
		$this->assertEquals(
			[
				'marketDevice' => $this->getDevice($eSaleMarket)['id'],
				'marketSequence' => 7,
				'soldAt' => \Clock::date().' 08:15:00',
				'marketSeal' => $eSaleDevice['marketSeal'],
				'marketSoldAt' => \Clock::date().' 08:15:00',
				'document' => $eSaleDevice['document'],
				'paymentPaidAt' => [],
			],
			array_slice($dataDevice, count($keys))
		);
		$this->assertFalse(in_array($eSaleDevice['marketChainHash'], $dataDevice, TRUE), 'le maillon de l\'appareil n\'entre pas dans la signature');

		// Une vente en ligne ne reçoit aucun des champs de l'appareil, pas même l'heure d'envoi : ce qu'elle signe ne change pas
		$this->assertEquals(
			['marketSequence' => NULL, 'marketChainHash' => NULL, 'soldAt' => NULL],
			Sale::model()->select(['marketSequence', 'marketChainHash', 'soldAt'])->whereId($eSaleWeb['id'])->get()->extracts(['marketSequence', 'marketChainHash', 'soldAt'])
		);
		$this->assertTrue(Sale::model()->select(['marketDevice'])->whereId($eSaleWeb['id'])->get()['marketDevice']->empty());

		// La même vente sans son appareil signe ce que signe une vente en ligne, à la valeur près
		$eSaleStripped = clone $eSaleDevice;
		$eSaleStripped['marketDevice'] = new MarketDevice();

		$this->assertEquals(
			array_slice($dataDevice, 0, count($keys)),
			SaleLib::getSignatureData($eSaleStripped, new \Collection(), new \Collection())
		);

	}

}
?>
