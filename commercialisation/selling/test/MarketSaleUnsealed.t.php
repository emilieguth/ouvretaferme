<?php
namespace selling;

/**
 * La vente que l'application de caisse a encaissée sans pouvoir la sceller et qu'elle déclare (chantier caisse,
 * lot S2, commercialisation/selling/api/MarketSaleUnsealed_0_1beta.a.php) : chaque code de retour de
 * `POST marketSaleUnsealed`, `GET marketSaleUnsealed/{id}` et `POST marketSaleUnsealed/{id}/manual`, le rejeu, le
 * conflit et le plafond, puis la clé `unsealedKey` qu'une vente scellée cite sur `POST marketSale`.
 *
 * Les gestes du gérant sur une vente déclarée, sans poste ni numéro, sont éprouvés dans `MarketDeviceDeclared`.
 *
 * Lancement : dev/test package=selling file=MarketSaleUnsealed
 */
class MarketSaleUnsealedTest extends MarketMobileFixtureTest {

	const KEY = '2e7a9c4b-5d1f-4b8e-a3c6-9f2d7b1e4a85';

	protected function openMarket(): Sale {
		return $this->createMarket(['preparationStatus' => Sale::SELLING]);
	}

	protected function newKey(): string {
		return bin2hex(random_bytes(16));
	}

	/** Une vente à 3 € réglée par le premier moyen de la caisse, comme celle que scelle le décor. */
	protected function getDeclaration(Sale $eSaleMarket, string $key, array $more = []): array {

		$eItemParent = $this->getItemParent($eSaleMarket['id']);

		return $more + [
			'market' => $eSaleMarket['id'],
			'key' => $key,
			'reason' => MarketDeviceSetAside::SERVICE_UNANSWERED,
			'soldAt' => \Clock::date().' 10:00:00',
			'discountPercent' => 0,
			'discountValue' => 0,
			'round' => FALSE,
			'items' => [[
				'parent' => $eItemParent['id'],
				'locked' => Item::PRICE,
				'number' => 10000,
				'unitPrice' => 30000,
				'unitPriceInitial' => NULL,
				'price' => 300,
				'packaging' => NULL,
			]],
			'payments' => [[
				'method' => $this->getMethod()['id'],
				'amount' => 300,
			]],
			'total' => 300,
		];

	}

	protected function declare(array $body): array {
		return $this->callApi('POST', 'marketSaleUnsealed', body: $body);
	}

	/** Un appel du jeton officiel de `$eUser`, sous l'en-tête `X-Structure` de F1, avec un corps. */
	protected function callAsWithBody(\user\User $eUser, string $method, string $route, array $body, array $get = []): array {

		\api\ApiSetting::$devAccessToken = fn() => $this->getDevOfficialAccessToken($eUser);

		$_SERVER['HTTP_X_STRUCTURE'] = (string)$this->eStructure['id'];

		try {
			return $this->callApi($method, $route, body: $body, get: $get);
		} finally {
			unset($_SERVER['HTTP_X_STRUCTURE']);
			\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($this->eStructure['id']);
			$this->setAdminOnline();
		}

	}

	protected function getRow(string $key): MarketDeviceSetAside {

		return MarketDeviceSetAside::model()
			->select(['id', 'structure', 'market', 'marketDevice', 'sequence', 'reason', 'key', 'content', 'sha256', 'user', 'status', 'sale', 'handledAt', 'handledBy', 'createdAt'])
			->whereKey($key)
			->get();

	}

	protected function getStatus(string $key): string {
		return $this->getRow($key)['status'];
	}

	protected function postSealed(Sale $eSaleMarket, int $sequence, array $more = []): array {

		return $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $more + [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 10:05:00',
		]));

	}

	public function testDeclarationIsSetAsideWithoutDevice(): void {

		$eSaleMarket = $this->openMarket();
		$key = $this->newKey();

		$signatures = \securing\Signature::model()->whereSource(\securing\Signature::MARKET_DEVICE_SET_ASIDE)->count();

		$response = $this->declare($this->getDeclaration($eSaleMarket, $key));

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		$e = $this->getRow($key);

		$this->assertEquals(['id' => $e['id'], 'key' => $key, 'outcome' => 'pending', 'sale' => NULL], $response['body'], 'la vente déclarée, en attente');
		$this->assertTrue($e['marketDevice']->empty(), 'sans poste');
		$this->assertEquals(NULL, $e['sequence'], 'sans numéro');
		$this->assertEquals(MarketDeviceSetAside::SERVICE_UNANSWERED, $e['reason']);
		$this->assertEquals($this->getAdmin()['id'], $e['user']['id'], 'au nom de la personne de la clé');
		$this->assertEquals(300, $e['content']['total'], 'le total gardé tel qu\'envoyé');
		$this->assertEquals($key, $e['content']['key'], 'la clé du téléphone à la place de celle du poste');
		$this->assertEquals(MarketDeviceSetAsideLib::getSha256($e['content']), $e['sha256']);
		$this->assertTrue(MarketDeviceLib::isCanonical($e['content']), 'une forme scellée lisible par la reprise');
		$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'aucune vente dans le marché');
		$this->assertEquals($signatures + 1, \securing\Signature::model()->whereSource(\securing\Signature::MARKET_DEVICE_SET_ASIDE)->count(), 'un maillon');
		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));

	}

	public function testDeclarationIsKeptAsSent(): void {

		$eSaleMarket = $this->openMarket();

		$cases = [
			'heure de vente ancienne' => ['soldAt' => '2020-01-01 10:00:00'],
			'total négatif d\'une consigne' => ['total' => -200],
			'sans règlement' => ['payments' => []],
			'règlement à zéro' => ['payments' => [['method' => $this->getMethod()['id'], 'amount' => 0]], 'total' => 0],
			'total qui ne rend pas les règlements' => ['total' => 999],
			'marché clôturé' => [],
		];

		foreach($cases as $case => $more) {

			if($case === 'marché clôturé') {
				$close = $this->closeFromApi($eSaleMarket);
				$this->assertEquals(200, $close['status'], json_encode($close['body']));
			}

			$key = $this->newKey();

			$response = $this->declare($this->getDeclaration($eSaleMarket, $key, $more));

			$this->assertEquals(201, $response['status'], $case.' : '.json_encode($response['body']));
			$this->assertEquals($more['total'] ?? 300, $this->getRow($key)['content']['total'], $case.' : le total tel qu\'envoyé');

		}

		// Deux déclarations du même contenu sous deux clés sont deux ventes
		$same = $this->getDeclaration($eSaleMarket, $this->newKey());
		$other = ['key' => $this->newKey()] + $same;

		$this->assertEquals([201, 201], [$this->declare($same)['status'], $this->declare($other)['status']], 'les doublons sous deux clés');

	}

	public function testDeclarationRefusesItsForm(): void {

		$eSaleMarket = $this->openMarket();
		$key = $this->newKey();
		$declaration = $this->getDeclaration($eSaleMarket, $key);

		$cases = [
			'sans clé' => array_diff_key($declaration, ['key' => TRUE]),
			'clé en majuscules' => ['key' => strtoupper($key)] + $declaration,
			'clé de 31 caractères' => ['key' => substr($key, 1)] + $declaration,
			'clé numérique' => ['key' => 12] + $declaration,
			'motif ordinaire' => ['reason' => MarketDeviceSetAside::AFTER_CLOSE] + $declaration,
			'motif inconnu' => ['reason' => 'lost'] + $declaration,
			'sans ligne' => ['items' => []] + $declaration,
			'total en chaîne' => ['total' => '300'] + $declaration,
			'sans total' => array_diff_key($declaration, ['total' => TRUE]),
			'règlement en chaîne' => ['payments' => [['method' => $this->getMethod()['id'], 'amount' => '300']]] + $declaration,
			'carte passée au TPE' => ['payments' => [['method' => $this->getMethod()['id'], 'amount' => 300, 'checkout' => 1]]] + $declaration,
			'heure de vente illisible' => ['soldAt' => 'hier'] + $declaration,
			'même article deux fois' => ['items' => [$declaration['items'][0], $declaration['items'][0]]] + $declaration,
		];

		foreach($cases as $case => $body) {

			$response = $this->declare($body);

			$this->assertEquals(400, $response['status'], $case.' : '.json_encode($response['body']));

		}

		$this->assertEquals(0, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count(), 'rien n\'est écrit');

	}

	public function testReplayAndConflict(): void {

		$eSaleMarket = $this->openMarket();
		$key = $this->newKey();
		$declaration = $this->getDeclaration($eSaleMarket, $key);

		$first = $this->declare($declaration);
		$this->assertEquals(201, $first['status'], json_encode($first['body']));

		$replay = $this->declare($declaration);

		$this->assertEquals(200, $replay['status'], json_encode($replay['body']));
		$this->assertEquals($first['body'], $replay['body'], 'la même ligne');
		$this->assertEquals(1, MarketDeviceSetAside::model()->whereKey($key)->count());

		$conflict = $this->declare(['total' => 500] + $declaration);
		$this->assertRefused('unsealed_key_conflict', 409, $conflict, 'la même clé avec un autre contenu');

		// Laissée hors du marché, la déclaration renvoyée le reste
		MarketDeviceSetAsideLib::dismiss($this->getRow($key), $this->getAdmin());

		$replay = $this->declare($declaration);

		$this->assertEquals(200, $replay['status'], json_encode($replay['body']));
		$this->assertEquals('dismissed', $replay['body']['outcome'] ?? NULL, 'jamais remise en attente');
		$this->assertEquals(MarketDeviceSetAside::DISMISSED, $this->getStatus($key));

		// La même clé et le même contenu au nom d'une autre personne
		$eUserSeller = $this->getSeller(self::SELLER);

		$this->assertRefused('unsealed_key_conflict', 409, $this->callAsWithBody($eUserSeller, 'POST', 'marketSaleUnsealed', $declaration), 'la clé d\'une autre personne');

	}

	public function testMarketDeviceIsKeptOnlyWhenItIsTheSellerDevice(): void {

		$eSaleMarket = $this->openMarket();
		$eSaleMarketOther = $this->openMarket();

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$eMarketDeviceOther = $this->takeService($eSaleMarketOther, self::KEY);
		$eMarketDeviceSeller = $this->takeService($eSaleMarket, 'b1c2d3e4-f5a6-4b7c-8d9e-0f1a2b3c4d5e', eUser: $this->getSeller(self::SELLER));

		$cases = [
			'son poste' => [$eMarketDevice['id'], $eMarketDevice['id']],
			'un poste d\'un autre marché' => [$eMarketDeviceOther['id'], NULL],
			'le poste d\'une autre personne' => [$eMarketDeviceSeller['id'], NULL],
			'un poste inconnu' => [999999999, NULL],
			'un poste écrit en chaîne' => [$eMarketDevice['id'].'abc', NULL],
			'une liste de postes' => [[$eMarketDevice['id']], NULL],
		];

		foreach($cases as $case => [$marketDevice, $expected]) {

			$key = $this->newKey();

			$response = $this->declare($this->getDeclaration($eSaleMarket, $key, ['marketDevice' => $marketDevice, 'reason' => MarketDeviceSetAside::SECRET_MISSING]));

			$this->assertEquals(201, $response['status'], $case.' : '.json_encode($response['body']));

			$e = $this->getRow($key);

			$this->assertEquals($expected, $e['marketDevice']->empty() ? NULL : $e['marketDevice']['id'], $case);

		}

	}

	public function testLimitByPersonAndMarket(): void {

		$eSaleMarket = $this->openMarket();
		$eSaleMarketOther = $this->openMarket();

		$keys = [];

		for($position = 0; $position < SellingSetting::MARKET_DEVICE_SET_ASIDE_DECLARED; $position++) {

			$keys[] = $key = $this->newKey();

			$response = $this->declare($this->getDeclaration($eSaleMarket, $key));
			$this->assertEquals(201, $response['status'], json_encode($response['body']));

		}

		$this->assertRefused('unsealed_limit', 412, $this->declare($this->getDeclaration($eSaleMarket, $this->newKey())), 'au-delà de 20 ventes déclarées en attente');

		// Le rejeu d'une vente déjà déclarée n'est pas une déclaration de plus
		$this->assertEquals(200, $this->declare($this->getDeclaration($eSaleMarket, $keys[0]))['status'], 'le rejeu passe au plafond');

		$this->assertEquals(201, $this->declare($this->getDeclaration($eSaleMarketOther, $this->newKey()))['status'], 'un autre marché');
		$this->assertEquals(201, $this->callAsWithBody($this->getSeller(self::SELLER), 'POST', 'marketSaleUnsealed', $this->getDeclaration($eSaleMarket, $this->newKey()))['status'], 'une autre personne');

		MarketDeviceSetAsideLib::dismiss($this->getRow($keys[0]), $this->getAdmin());

		$this->assertEquals(201, $this->declare($this->getDeclaration($eSaleMarket, $this->newKey()))['status'], 'une vente laissée hors du marché rend sa place');

	}

	public function testRights(): void {

		$eSaleMarket = $this->openMarket();
		$key = $this->newKey();

		$eUserNotSelling = $this->getDecorUser(self::SELLER);

		$this->assertRefused('user_not_allowed', 403, $this->callAsWithBody($eUserNotSelling, 'POST', 'marketSaleUnsealed', $this->getDeclaration($eSaleMarket, $key)), 'sans droit de vente, la déclaration');

		$this->assertEquals(201, $this->declare($this->getDeclaration($eSaleMarket, $key))['status']);

		$this->assertRefused('user_not_allowed', 403, $this->callAsWithBody($eUserNotSelling, 'GET', 'marketSaleUnsealed/{id}', [], ['id' => $key]), 'sans droit de vente, la lecture');
		$this->assertRefused('user_not_allowed', 403, $this->callAsWithBody($eUserNotSelling, 'POST', 'marketSaleUnsealed/{id}/manual', [], ['id' => $key]), 'sans droit de vente, l\'abandon');

		$eStructureForeign = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($this->assertDecorPresent($eStructureForeign->notEmpty(), 'le décor porte la structure '.\structure\FixtureLib::F2) === FALSE) {
			return;
		}

		$eSaleMarketForeign = $this->createMarket(['structure' => $eStructureForeign, 'preparationStatus' => Sale::SELLING]);

		$this->assertRefused('unknown_market', 404, $this->declare(['market' => $eSaleMarketForeign['id']] + $this->getDeclaration($eSaleMarket, $this->newKey())), 'le marché d\'une autre structure');
		$this->assertRefused('unknown_market', 404, $this->declare(['market' => 999999999] + $this->getDeclaration($eSaleMarket, $this->newKey())), 'un marché inconnu');
		$this->assertRefused('unknown_market', 404, $this->declare(['market' => $eSaleMarket['id'].'abc'] + $this->getDeclaration($eSaleMarket, $this->newKey())), 'un marché écrit en chaîne');
		$this->assertRefused('missing_market', 400, $this->declare(array_diff_key($this->getDeclaration($eSaleMarket, $this->newKey()), ['market' => TRUE])), 'sans marché');

		// La clé d'une autre structure ne se lit pas
		$keyForeign = $this->newKey();

		$this->declare($this->getDeclaration($eSaleMarket, $keyForeign));

		MarketDeviceSetAside::model()
			->whereKey($keyForeign)
			->update(['structure' => $eStructureForeign['id']]);

		$this->assertRefused('unknown_unsealed', 404, $this->callApi('GET', 'marketSaleUnsealed/{id}', get: ['id' => $keyForeign]), 'la lecture d\'une clé d\'une autre structure');
		$this->assertRefused('unknown_unsealed', 404, $this->callApi('POST', 'marketSaleUnsealed/{id}/manual', get: ['id' => $keyForeign]), 'l\'abandon d\'une clé d\'une autre structure');

	}

	public function testRead(): void {

		$eSaleMarket = $this->openMarket();
		$key = $this->newKey();

		$this->assertRefused('unknown_unsealed', 404, $this->callApi('GET', 'marketSaleUnsealed/{id}', get: ['id' => $key]), 'une clé pas encore déclarée');
		$this->assertRefused('unknown_unsealed', 404, $this->callApi('GET', 'marketSaleUnsealed/{id}', get: ['id' => 'nimporte']), 'une clé mal formée');

		$this->declare($this->getDeclaration($eSaleMarket, $key));

		$read = $this->callApi('GET', 'marketSaleUnsealed/{id}', get: ['id' => $key]);

		$this->assertEquals(200, $read['status'], json_encode($read['body']));
		$this->assertEquals('pending', $read['body']['outcome']);

		$fw = new \FailWatch();
		$eSale = MarketLib::resumeFromMarket(new MarketDeviceSetAside(['id' => $this->getRow($key)['id']]), $this->getAdmin());
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$read = $this->callApi('GET', 'marketSaleUnsealed/{id}', get: ['id' => $key]);

		$this->assertEquals(['id' => $this->getRow($key)['id'], 'key' => $key, 'outcome' => 'resumed', 'sale' => $eSale['id']], $read['body'], 'ajoutée au marché, avec la vente qui la porte');

		$keyDismissed = $this->newKey();
		$this->declare($this->getDeclaration($eSaleMarket, $keyDismissed));
		MarketDeviceSetAsideLib::dismiss($this->getRow($keyDismissed), $this->getAdmin());

		$this->assertEquals('dismissed', $this->callApi('GET', 'marketSaleUnsealed/{id}', get: ['id' => $keyDismissed])['body']['outcome'] ?? NULL);

	}

	public function testManual(): void {

		$eSaleMarket = $this->openMarket();
		$key = $this->newKey();

		$this->assertRefused('unknown_unsealed', 404, $this->callApi('POST', 'marketSaleUnsealed/{id}/manual', get: ['id' => $key]), 'une clé pas encore déclarée');

		$eUserSeller = $this->getSeller(self::SELLER);

		$declared = $this->callAsWithBody($eUserSeller, 'POST', 'marketSaleUnsealed', $this->getDeclaration($eSaleMarket, $key));
		$this->assertEquals(201, $declared['status'], json_encode($declared['body']));

		$this->assertRefused('unsealed_not_owner', 403, $this->callApi('POST', 'marketSaleUnsealed/{id}/manual', get: ['id' => $key]), 'une vente déclarée par une autre personne');
		$this->assertEquals(MarketDeviceSetAside::WAITING, $this->getStatus($key), 'elle reste en attente');

		$manual = $this->callAsWithBody($eUserSeller, 'POST', 'marketSaleUnsealed/{id}/manual', [], ['id' => $key]);

		$this->assertEquals(200, $manual['status'], json_encode($manual['body']));
		$this->assertEquals('dismissed', $manual['body']['outcome']);

		$e = $this->getRow($key);

		$this->assertEquals(MarketDeviceSetAside::DISMISSED, $e['status']);
		$this->assertEquals($eUserSeller['id'], $e['handledBy']['id'], 'au nom de la personne de la clé d\'API');

		$again = $this->callAsWithBody($eUserSeller, 'POST', 'marketSaleUnsealed/{id}/manual', [], ['id' => $key]);

		$this->assertEquals([200, 'dismissed'], [$again['status'], $again['body']['outcome'] ?? NULL], 'déjà laissée hors du marché');
		$this->assertEquals($eUserSeller['id'], $this->getRow($key)['handledBy']['id'], 'sans rien réécrire');

		$keyResumed = $this->newKey();
		$this->declare($this->getDeclaration($eSaleMarket, $keyResumed));

		MarketLib::resumeFromMarket(new MarketDeviceSetAside(['id' => $this->getRow($keyResumed)['id']]), $this->getAdmin());

		$this->assertRefused('unsealed_already_resumed', 409, $this->callApi('POST', 'marketSaleUnsealed/{id}/manual', get: ['id' => $keyResumed]), 'déjà ajoutée au marché');
		$this->assertEquals(MarketDeviceSetAside::RESUMED, $this->getStatus($keyResumed), 'elle y reste');

		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));

	}

	public function testSealedSaleResumesItsWaitingDeclaration(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$key = $this->newKey();
		$this->declare($this->getDeclaration($eSaleMarket, $key));

		$response = $this->postSealed($eSaleMarket, 1, ['unsealedKey' => $key]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		$e = $this->getRow($key);

		$this->assertEquals(MarketDeviceSetAside::RESUMED, $e['status'], 'la déclaration est ajoutée au marché');
		$this->assertEquals($response['body']['id'], $e['sale']['id'], 'par la vente reçue');
		$this->assertTrue($e['handledAt'] !== NULL);
		$this->assertEquals(1, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'une seule vente');
		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));

		// Renvoyée, la vente scellée rend la vente déjà reçue sans rien rejouer
		$replay = $this->postSealed($eSaleMarket, 1, ['unsealedKey' => $key]);

		$this->assertEquals([200, $response['body']['id']], [$replay['status'], $replay['body']['id'] ?? NULL], json_encode($replay['body']));

	}

	public function testSealedSaleIsSetAsideWhenItsDeclarationIsDone(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$keyDismissed = $this->newKey();
		$this->declare($this->getDeclaration($eSaleMarket, $keyDismissed));
		MarketDeviceSetAsideLib::dismiss($this->getRow($keyDismissed), $this->getAdmin());

		$keyResumed = $this->newKey();
		$this->declare($this->getDeclaration($eSaleMarket, $keyResumed));
		MarketLib::resumeFromMarket(new MarketDeviceSetAside(['id' => $this->getRow($keyResumed)['id']]), $this->getAdmin());

		$sales = Sale::model()->whereMarketParent($eSaleMarket)->count();

		foreach([1 => $keyDismissed, 2 => $keyResumed] as $sequence => $key) {

			$response = $this->postSealed($eSaleMarket, $sequence, ['unsealedKey' => $key]);

			$this->assertEquals(202, $response['status'], json_encode($response['body']));
			$this->assertEquals(MarketDeviceSetAside::UNSEALED_DONE, $response['body']['setAside']['reason'] ?? NULL);

			$eMarketDeviceSetAside = MarketDeviceSetAside::model()
				->select(MarketDeviceSetAside::getSelection() + ['market' => ['profile', 'preparationStatus']])
				->whereId($response['body']['setAside']['id'])
				->get();

			$this->assertFalse($eMarketDeviceSetAside->acceptResume(), 'elle ne compterait pas deux fois');

		}

		$this->assertEquals($sales, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'aucune vente de plus');
		$this->assertEquals([MarketDeviceSetAside::DISMISSED, MarketDeviceSetAside::RESUMED], [$this->getStatus($keyDismissed), $this->getStatus($keyResumed)], 'les déclarations ne changent pas');

	}

	public function testSealedSaleIgnoresAKeyItDoesNotOwn(): void {

		$eSaleMarket = $this->openMarket();
		$eSaleMarketOther = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$keyOtherMarket = $this->newKey();
		$this->declare($this->getDeclaration($eSaleMarketOther, $keyOtherMarket));

		$keyOtherUser = $this->newKey();
		$this->callAsWithBody($this->getSeller(self::SELLER), 'POST', 'marketSaleUnsealed', $this->getDeclaration($eSaleMarket, $keyOtherUser));

		$notices = [];

		set_error_handler(function(int $code, string $message) use (&$notices): bool {
			$notices[] = $message;
			return TRUE;
		}, E_USER_NOTICE);

		try {

			$cases = [
				1 => ['clé inconnue', $this->newKey(), 0],
				2 => ['clé d\'un autre marché', $keyOtherMarket, 1],
				3 => ['clé d\'une autre personne', $keyOtherUser, 1],
			];

			foreach($cases as $sequence => [$case, $key, $logged]) {

				$count = count($notices);

				$response = $this->postSealed($eSaleMarket, $sequence, ['unsealedKey' => $key]);

				$this->assertEquals(201, $response['status'], $case.' : '.json_encode($response['body']));
				$this->assertEquals($logged, count($notices) - $count, $case.' : tracée');

			}

		} finally {
			restore_error_handler();
		}

		$this->assertEquals([MarketDeviceSetAside::WAITING, MarketDeviceSetAside::WAITING], [$this->getStatus($keyOtherMarket), $this->getStatus($keyOtherUser)], 'les déclarations des autres attendent toujours');

	}

	public function testSealedSaleRefusesAMalformedKey(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		foreach(['majuscules' => strtoupper($this->newKey()), 'courte' => 'abc', 'entier' => 12] as $case => $key) {

			$response = $this->postSealed($eSaleMarket, 1, ['unsealedKey' => $key]);

			$this->assertEquals(400, $response['status'], $case.' : '.json_encode($response['body']));

		}

		$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count());

	}

	/** Point laissé au codeur : la vente reçue sous un poste mise de côté pour un motif ordinaire laisse sa déclaration hors du marché. */
	public function testSealedSaleSetAsideDismissesItsDeclaration(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$key = $this->newKey();
		$this->declare($this->getDeclaration($eSaleMarket, $key));

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		$response = $this->postSealed($eSaleMarket, 1, ['unsealedKey' => $key]);

		$this->assertEquals(202, $response['status'], json_encode($response['body']));
		$this->assertEquals(MarketDeviceSetAside::AFTER_CLOSE, $response['body']['setAside']['reason'] ?? NULL, 'le motif ordinaire');

		$e = $this->getRow($key);

		$this->assertEquals(MarketDeviceSetAside::DISMISSED, $e['status'], 'une seule des deux reste à reprendre');
		$this->assertEquals($this->getAdmin()['id'], $e['handledBy']['id'], 'au nom du vendeur');
		$this->assertEquals(1, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->whereStatus(MarketDeviceSetAside::WAITING)->count());
		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));

	}

}
?>
