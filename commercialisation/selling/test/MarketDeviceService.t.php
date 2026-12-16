<?php
namespace selling;

/**
 * Le service d'un appareil de caisse sur un marché (chantier caisse, lot L2a) : il se prend sur un marché qui
 * vend, se rend quand l'appareil n'a plus rien à envoyer, et chacun de ces deux gestes pose un maillon. Un service
 * rendu ne se reprend pas, et un marché porte au plus `MARKET_DEVICE_OPEN` services en même temps et
 * `MARKET_DEVICE_CREATED` en tout.
 *
 * La ressource n'expose que la prise, le rendu, la lecture et le remplacement d'un mode de règlement (éprouvé dans
 * `MarketDeviceReplacePaymentApi`) : toute autre route rend 404 ou 405 sans rien écrire. L'interblocage, qui rend
 * 409 et défait toute la pile des transactions, est éprouvé dans `MarketDeviceAtomic`, dont le décor survit à
 * l'annulation.
 *
 * Lancement : dev/test package=selling file=MarketDeviceService
 */
class MarketDeviceServiceTest extends MarketDeviceFixtureTest {

	const KEY = '2e4c6a8b-1d3f-4e5a-9b7c-0d2e4f6a8b1c';
	const KEY_OTHER = 'f1e2d3c4-b5a6-4978-8a6b-5c4d3e2f1a0b';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	protected function openMarket(): Sale {
		return $this->createMarket(['preparationStatus' => Sale::SELLING]);
	}

	protected function take(Sale $eSaleMarket, string $key = self::KEY): array {
		return $this->callApi('POST', 'marketDevice', body: ['market' => $eSaleMarket['id'], 'key' => $key, 'secret' => $this->getSecret($key)]);
	}

	protected function giveBack(int $id, int $sequence, int $pending = 0): array {
		return $this->callApi('PATCH', 'marketDevice/{id}/return', body: ['sequence' => $sequence, 'pending' => $pending], get: ['id' => $id]);
	}

	/** Une clé par service : un uuid v4 tiré du numéro, comme l'appareil le tirerait. */
	protected function getKey(int $number): string {
		return sprintf('%08x-0000-4000-8000-000000000000', $number);
	}

	protected function getSignatures(int $reference): int {

		return \securing\Signature::model()
			->whereSource(\securing\Signature::MARKET_DEVICE)
			->whereReference($reference)
			->count();

	}

	protected function getRow(int $id): array {

		return MarketDevice::model()
			->select(['status', 'sequence', 'pending', 'returnedAt'])
			->whereId($id)
			->get()
			->extracts(['status', 'sequence', 'pending', 'returnedAt']);

	}

	public function testServiceIsTakenOnceAndSigned(): void {

		$eSaleMarket = $this->openMarket();

		$first = $this->take($eSaleMarket);

		$this->assertEquals(201, $first['status'], json_encode($first['body']));
		$this->assertEquals(MarketDevice::OPEN, $first['body']['status'] ?? NULL);
		$this->assertEquals($eSaleMarket['id'], $first['body']['market'] ?? NULL);
		$this->assertEquals(0, $first['body']['sequence'] ?? NULL);
		$this->assertTrue(($first['body']['takenAt'] ?? NULL) !== NULL, 'l\'heure de prise est rendue');
		$this->assertTrue(array_key_exists('createdAt', $first['body']) === FALSE, 'sous le nom de takenAt seulement');

		$id = $first['body']['id'];

		$this->assertEquals(1, $this->getSignatures($id), 'la prise pose un maillon');

		$replay = $this->take($eSaleMarket);

		$this->assertEquals(200, $replay['status'], 'la même prise renvoyée ne crée rien et le dit : '.json_encode($replay['body']));
		$this->assertEquals($id, $replay['body']['id']);
		$this->assertEquals(1, $this->getSignatures($id), 'sans second maillon');
		$this->assertEquals(1, MarketDevice::model()->whereMarket($eSaleMarket)->count());

		$read = $this->callApi('GET', 'marketDevice/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status'], json_encode($read['body']));
		$this->assertEquals(self::KEY, $read['body']['key'] ?? NULL);

		// Le service est au porteur du jeton, et non au compte technique sous lequel l'API s'exécute : c'est lui que
		// le maillon nomme, et lui seul qui envoie sous ce service
		$this->assertEquals($this->getAdmin()['id'], MarketDevice::model()->whereId($id)->getValue('user')['id']);
		$this->assertEquals([], MarketDeviceLib::controlSignatures($this->eStructure), 'le service se contrôle juste');

	}

	public function testServiceIsRefusedOnAMarketThatDoesNotSell(): void {

		$cases = [
			'brouillon' => ['preparationStatus' => Sale::DRAFT],
			'confirmé' => ['preparationStatus' => Sale::CONFIRMED],
			'terminé' => ['preparationStatus' => Sale::DELIVERED],
			'annulé' => ['preparationStatus' => Sale::CANCELED],
		];

		foreach($cases as $case => $properties) {

			$eSaleMarket = $this->createMarket($properties);

			$response = $this->take($eSaleMarket);

			$this->assertEquals(412, $response['status'], $case.' : '.json_encode($response['body']));
			$this->assertEquals('market_not_selling', $response['body'][0]['code'] ?? NULL, $case);
			$this->assertEquals(0, MarketDevice::model()->whereMarket($eSaleMarket)->count(), $case);

		}

	}

	/** Le marché que l'appelant tient vend encore, celui de la base est clos : seule la lecture verrouillante le dit. */
	public function testServiceIsJudgedOnTheMarketReadUnderLock(): void {

		$eSaleMarket = $this->openMarket();

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		$this->assertTrue($eSaleMarket->isMarketSelling(), 'l\'élément de l\'appelant croit le marché ouvert');

		$fw = new \FailWatch();

		$eMarketDevice = new MarketDevice([
			'structure' => $this->eStructure,
			'market' => $eSaleMarket,
			'key' => self::KEY,
			'secret' => $this->getSecret(self::KEY),
			'user' => $this->getAdmin(),
		]);

		MarketDeviceLib::create($eMarketDevice);

		$this->assertTrue($fw->has('Sale::canNotSell'), json_encode($fw->get()));
		$this->assertFalse($eMarketDevice->exists());
		$this->assertEquals(0, MarketDevice::model()->whereMarket($eSaleMarket)->count());
		$this->assertTrue(MarketDevice::model()->inTransaction(), 'le refus rend le verrou sans défaire la transaction de l\'appelant');

	}

	/**
	 * Une prise dont la réponse s'est perdue se renvoie, et le marché a pu cesser de vendre entre-temps : la clé se
	 * cherche avant que l'état du marché soit jugé, et le renvoi rend le service pris, comme un envoi renvoyé rend
	 * la vente reçue. Une clé neuve sur le même marché reste refusée.
	 */
	public function testTakeSentAgainAfterCloseGivesTheService(): void {

		$eSaleMarket = $this->openMarket();

		$first = $this->take($eSaleMarket);
		$this->assertEquals(201, $first['status'], json_encode($first['body']));

		$id = $first['body']['id'];

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		// La prise, puis le constat de clôture du service resté ouvert
		$this->assertEquals(2, $this->getSignatures($id));

		$replay = $this->take($eSaleMarket);

		$this->assertEquals(200, $replay['status'], 'la prise renvoyée rend le service, marché clos ou non : '.json_encode($replay['body']));
		$this->assertEquals($id, $replay['body']['id'] ?? NULL);
		$this->assertEquals(MarketDevice::OPEN, $replay['body']['status'] ?? NULL);
		$this->assertEquals(2, $this->getSignatures($id), 'sans maillon pour le renvoi');
		$this->assertEquals(1, MarketDevice::model()->whereMarket($eSaleMarket)->count());

		$other = $this->take($eSaleMarket, self::KEY_OTHER);

		$this->assertEquals(412, $other['status'], json_encode($other['body']));
		$this->assertEquals('market_not_selling', $other['body'][0]['code'] ?? NULL, 'une clé neuve ne prend rien sur un marché clos');

		$giveBack = $this->giveBack($id, 0);
		$this->assertEquals(200, $giveBack['status'], json_encode($giveBack['body']));

		$returned = $this->take($eSaleMarket);

		$this->assertEquals(412, $returned['status'], json_encode($returned['body']));
		$this->assertEquals('market_device_key_returned', $returned['body'][0]['code'] ?? NULL, 'la clé d\'un service rendu le dit avant l\'état du marché');
		$this->assertEquals([], MarketDeviceLib::controlSignatures($this->eStructure));

	}

	public function testReturnedServiceIsNotTakenAgain(): void {

		$eSaleMarket = $this->openMarket();

		$id = $this->take($eSaleMarket)['body']['id'];

		$this->assertEquals(200, $this->giveBack($id, 0)['status']);

		$response = $this->take($eSaleMarket);

		$this->assertEquals(412, $response['status'], json_encode($response['body']));
		$this->assertEquals('market_device_key_returned', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(MarketDevice::RETURNED, $this->getRow($id)['status'], 'le service rendu ne se rouvre pas');

		$other = $this->take($eSaleMarket, self::KEY_OTHER);

		$this->assertEquals(201, $other['status'], 'l\'appareil reprend son service sous une clé neuve : '.json_encode($other['body']));

	}

	public function testMarketOnlineTakesNoService(): void {

		$eSaleMarket = $this->createMarketOnline();

		$response = $this->take($eSaleMarket);

		$this->assertEquals(412, $response['status'], json_encode($response['body']));
		$this->assertEquals('market_online', $response['body'][0]['code'] ?? NULL, 'un marché tenu en ligne refuse le poste sous son propre code');
		$this->assertEquals(0, MarketDevice::model()->whereMarket($eSaleMarket)->count(), 'aucun poste écrit');

	}

	public function testOpenServicesAreCapped(): void {

		$eSaleMarket = $this->openMarket();

		$ids = [];

		for($number = 1; $number <= SellingSetting::MARKET_DEVICE_OPEN; $number++) {

			$response = $this->take($eSaleMarket, $this->getKey($number));
			$this->assertEquals(201, $response['status'], 'service '.$number.' : '.json_encode($response['body']));

			$ids[] = $response['body']['id'];

		}

		$response = $this->take($eSaleMarket, $this->getKey(0));

		$this->assertEquals(412, $response['status'], json_encode($response['body']));
		$this->assertEquals('market_device_limit', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(SellingSetting::MARKET_DEVICE_OPEN, MarketDevice::model()->whereMarket($eSaleMarket)->count());

		$this->assertEquals(200, $this->giveBack($ids[0], 0)['status']);

		$this->assertEquals(201, $this->take($eSaleMarket, $this->getKey(0))['status'], 'un service rendu libère sa place');

	}

	public function testServicesTakenAreCapped(): void {

		$eSaleMarket = $this->openMarket();

		for($number = 1; $number <= SellingSetting::MARKET_DEVICE_CREATED; $number++) {

			$response = $this->take($eSaleMarket, $this->getKey($number));
			$this->assertEquals(201, $response['status'], 'service '.$number.' : '.json_encode($response['body']));

			$this->assertEquals(200, $this->giveBack($response['body']['id'], 0)['status'], 'rendu '.$number);

		}

		$response = $this->take($eSaleMarket, $this->getKey(0));

		$this->assertEquals(412, $response['status'], json_encode($response['body']));
		$this->assertEquals('market_device_limit', $response['body'][0]['code'] ?? NULL, 'les services rendus comptent dans le plafond des prises');
		$this->assertEquals(SellingSetting::MARKET_DEVICE_CREATED, MarketDevice::model()->whereMarket($eSaleMarket)->count());

	}

	public function testReturnIsRefusedWhileTheDeviceHasSalesToSend(): void {

		$eSaleMarket = $this->openMarket();

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$fw = new \FailWatch();
		$this->sendFromDevice($eSaleMarket, ['key' => self::KEY, 'pending' => 1, 'marketSequence' => 1, 'marketChainHash' => NULL, 'soldAt' => \Clock::datetime()]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$before = $this->getRow($eMarketDevice['id']);

		foreach([
			'file non vide' => [1, 2],
			'numéro en retard' => [0, 0],
			'numéro en avance' => [2, 0],
		] as $case => [$sequence, $pending]) {

			$response = $this->giveBack($eMarketDevice['id'], $sequence, $pending);

			$this->assertEquals(412, $response['status'], $case.' : '.json_encode($response['body']));
			$this->assertEquals('market_device_pending', $response['body'][0]['code'] ?? NULL, $case);
			$this->assertEquals($before, $this->getRow($eMarketDevice['id']), $case.' : le service ne bouge pas');

		}

		$this->assertEquals(1, $this->getSignatures($eMarketDevice['id']), 'aucun maillon de rendu');

		foreach([
			'sans numéro' => ['pending' => 0],
			'sans file' => ['sequence' => 1],
			'numéro en texte' => ['sequence' => 'un', 'pending' => 0],
			'file négative' => ['sequence' => 1, 'pending' => -1],
		] as $case => $body) {

			$response = $this->callApi('PATCH', 'marketDevice/{id}/return', body: $body, get: ['id' => $eMarketDevice['id']]);

			$this->assertEquals(400, $response['status'], $case.' : '.json_encode($response['body']));
			$this->assertEquals($before, $this->getRow($eMarketDevice['id']), $case);

		}

	}

	/**
	 * Le rendu n'a de sens que sur une file et un numéro déclarés par l'appareil : un champ absent ou vide n'y
	 * vaut pas 0, et une valeur qui n'est pas un entier n'y est pas tronquée en un entier.
	 */
	public function testReturnBodyIsJudgedOnItsForm(): void {

		$eSaleMarket = $this->openMarket();

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$before = $this->getRow($eMarketDevice['id']);

		foreach([
			'file absente' => ['MarketDevice::pending.required', ['sequence' => 0]],
			'file vide' => ['MarketDevice::pending.required', ['sequence' => 0, 'pending' => '']],
			'file décimale' => ['MarketDevice::pending.check', ['sequence' => 0, 'pending' => '2.5']],
			'file entière écrite en décimal' => ['MarketDevice::pending.check', ['sequence' => 0, 'pending' => '3.0']],
			'numéro absent' => ['MarketDevice::sequence.required', ['pending' => 0]],
			'numéro vide' => ['MarketDevice::sequence.required', ['sequence' => '', 'pending' => 0]],
			'numéro décimal' => ['MarketDevice::sequence.check', ['sequence' => '2.5', 'pending' => 0]],
			'numéro entier écrit en décimal' => ['MarketDevice::sequence.check', ['sequence' => '3.0', 'pending' => 0]],
		] as $case => [$fail, $body]) {

			$response = $this->callApi('PATCH', 'marketDevice/{id}/return', body: $body, get: ['id' => $eMarketDevice['id']]);

			$this->assertEquals(400, $response['status'], $case.' : '.json_encode($response['body']));
			$this->assertEquals([$fail], array_column($response['body'], 'code'), $case);
			$this->assertEquals($before, $this->getRow($eMarketDevice['id']), $case.' : le service ne bouge pas');

		}

		$this->assertEquals(1, $this->getSignatures($eMarketDevice['id']), 'aucun maillon de rendu');

		$response = $this->giveBack($eMarketDevice['id'], 0);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(MarketDevice::RETURNED, $this->getRow($eMarketDevice['id'])['status'], 'le rendu en règle passe ensuite');

	}

	public function testReturnIsSignedOnce(): void {

		$eSaleMarket = $this->openMarket();

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$fw = new \FailWatch();
		$this->sendFromDevice($eSaleMarket, ['key' => self::KEY, 'pending' => 0, 'marketSequence' => 1, 'marketChainHash' => NULL, 'soldAt' => \Clock::datetime()]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$this->assertEquals([], MarketDeviceLib::controlSignatures($this->eStructure), 'la séquence avance sans toucher à la donnée signée du service ouvert');

		$response = $this->giveBack($eMarketDevice['id'], 1);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(MarketDevice::RETURNED, $response['body']['status'] ?? NULL);
		$this->assertTrue(($response['body']['returnedAt'] ?? NULL) !== NULL);
		$this->assertEquals(2, $this->getSignatures($eMarketDevice['id']), 'le rendu pose un maillon');

		$row = $this->getRow($eMarketDevice['id']);

		$replay = $this->giveBack($eMarketDevice['id'], 1);

		$this->assertEquals(200, $replay['status'], json_encode($replay['body']));
		$this->assertEquals($row, $this->getRow($eMarketDevice['id']), 'le rendu renvoyé ne réécrit rien');
		$this->assertEquals(2, $this->getSignatures($eMarketDevice['id']), 'ni ne pose de second maillon');

		$this->assertEquals([], MarketDeviceLib::controlSignatures($this->eStructure), 'le service rendu se contrôle juste, séquence comprise');

	}

	public function testReturnIsAcceptedOnAMarketClosedMeanwhile(): void {

		$eSaleMarket = $this->openMarket();

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		$this->assertEquals(200, $this->giveBack($eMarketDevice['id'], 0)['status'], 'un appareil vidé après la clôture rend son service');

	}

	public function testMalformedBodyIsRefused(): void {

		$eSaleMarket = $this->openMarket();

		$cases = [
			'sans marché' => [400, ['key' => self::KEY]],
			'marché en texte' => [404, ['market' => $eSaleMarket['id'].'abc', 'key' => self::KEY]],
			'marché inconnu' => [404, ['market' => 999999999, 'key' => self::KEY]],
			'sans clé' => [400, ['market' => $eSaleMarket['id']]],
			'clé en majuscules' => [400, ['market' => $eSaleMarket['id'], 'key' => strtoupper(self::KEY)]],
			'clé d\'un uuid v1' => [400, ['market' => $eSaleMarket['id'], 'key' => '2e4c6a8b-1d3f-1e5a-9b7c-0d2e4f6a8b1c']],
			'sans secret' => [400, ['market' => $eSaleMarket['id'], 'key' => self::KEY]],
			'secret vide' => [400, ['market' => $eSaleMarket['id'], 'key' => self::KEY, 'secret' => '']],
			'secret en majuscules' => [400, ['market' => $eSaleMarket['id'], 'key' => self::KEY, 'secret' => strtoupper($this->getSecret(self::KEY))]],
			'secret de 63 caractères' => [400, ['market' => $eSaleMarket['id'], 'key' => self::KEY, 'secret' => substr($this->getSecret(self::KEY), 0, 63)]],
			'secret en entier' => [400, ['market' => $eSaleMarket['id'], 'key' => self::KEY, 'secret' => 12]],
			'secret en tableau' => [400, ['market' => $eSaleMarket['id'], 'key' => self::KEY, 'secret' => [$this->getSecret(self::KEY)]]],
		];

		foreach($cases as $case => [$status, $body]) {

			$response = $this->callApi('POST', 'marketDevice', body: $body);

			$this->assertEquals($status, $response['status'], $case.' : '.json_encode($response['body']));

		}

		$this->assertEquals(0, MarketDevice::model()->whereMarket($eSaleMarket)->count());

	}

	public function testMarketOfAnotherStructureIsUnknown(): void {

		$eStructureForeign = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($this->assertDecorPresent($eStructureForeign->notEmpty(), 'le décor porte la structure '.\structure\FixtureLib::F2.', autre que la '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eSaleMarketForeign = $this->createMarket(['structure' => $eStructureForeign, 'preparationStatus' => Sale::SELLING]);

		$eMarketDeviceForeign = $this->takeService($eSaleMarketForeign, self::KEY);

		$this->assertEquals(404, $this->take($eSaleMarketForeign)['status']);
		$this->assertEquals(404, $this->callApi('GET', 'marketDevice/{id}', get: ['id' => $eMarketDeviceForeign['id']])['status'], 'le service d\'une autre structure ne se lit pas');
		$this->assertEquals(404, $this->giveBack($eMarketDeviceForeign['id'], 0)['status'], 'ni ne se rend');
		$this->assertEquals(MarketDevice::OPEN, $this->getRow($eMarketDeviceForeign['id'])['status']);

	}

	/**
	 * Hors de la prise, du rendu, de la lecture et du remplacement d'un mode de règlement, la ressource n'a pas de
	 * route : l'état, la séquence et l'heure de rendu ne s'écrivent que par le Lib, et sont signés. Une route absente
	 * rend 405 si le chemin existe sous un autre verbe, 404 sinon, et la mise de côté n'a aucune route.
	 */
	public function testOnlyItsRoutesExist(): void {

		$eSaleMarket = $this->openMarket();

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$before = $this->getRow($eMarketDevice['id']);

		$body = ['status' => MarketDevice::RETURNED, 'sequence' => 9, 'returnedAt' => \Clock::datetime()];

		foreach(['PATCH', 'DELETE', 'PUT'] as $method) {

			$response = $this->callApi($method, 'marketDevice/{id}', body: $body, get: ['id' => $eMarketDevice['id']]);

			$this->assertEquals(405, $response['status'], $method.' : '.json_encode($response['body']));

		}

		$this->assertEquals($before, $this->getRow($eMarketDevice['id']), 'le service n\'a pas bougé');
		$this->assertEquals(405, $this->callApi('GET', 'marketDevice')['status'], 'aucune liste des services');

		foreach(['GET', 'POST', 'PATCH', 'DELETE'] as $method) {

			$this->assertEquals(404, $this->callApi($method, 'marketDeviceSetAside', body: [])['status'], $method.' marketDeviceSetAside');
			$this->assertEquals(404, $this->callApi($method, 'marketDeviceSetAside/{id}', body: [], get: ['id' => 1])['status'], $method.' marketDeviceSetAside/{id}');

		}

	}

}
?>
