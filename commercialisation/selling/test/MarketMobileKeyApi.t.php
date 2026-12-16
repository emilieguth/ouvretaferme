<?php
namespace selling;

/**
 * La clé d'un service de caisse, son maillon et ses ventes en attente ne sortent de l'API que pour la personne qui l'a
 * pris et pour qui gère (`MarketDevice::canReadKeyBy()`), sur chaque route qui rend un service : la prise et son
 * rejeu, la lecture, le rendu et la perte. Un autre vendeur garde l'état du service, dont la caisse mobile a besoin.
 *
 * Lancement : dev/test package=selling file=MarketMobileKeyApi
 */
class MarketMobileKeyApiTest extends MarketMobileFixtureTest {

	const SELLER_OTHER = 'decor.f1.observateur@example.org';

	const KEY = '5e0b7c32-9a4d-4f18-b6e3-1d8c2f7a9b45';
	const KEY_OTHER = 'a83d1f56-2c7e-4b90-8f4a-6e5b9c0d3172';

	const CHAIN = 'b17e4a9c2d5f8063b17e4a9c2d5f8063b17e4a9c2d5f8063b17e4a9c2d5f8063';

	const FIELDS = ['id', 'market', 'status', 'sequence', 'takenAt', 'lastSeenAt', 'returnedAt', 'lost', 'lostAt'];
	const FIELDS_RESERVED = ['key', 'chainHash', 'pending'];

	private \user\User $eUserTaker;
	private \user\User $eUserOther;
	private \user\User $eUserAdmin;

	public function setUp(): void {

		parent::setUp();

		$this->eUserTaker = $this->getSeller(self::SELLER);
		$this->eUserOther = $this->getSeller(self::SELLER_OTHER);
		$this->eUserAdmin = $this->getDecorUser(self::ADMIN);

		$this->assertDecorPresent(\structure\MemberLib::isAdmin($this->eUserAdmin, $this->eStructure), 'le compte '.self::ADMIN.' administre F1');

	}

	/** Un service du premier vendeur, qui a envoyé une vente avec son maillon et `$pending` ventes déclarées en attente. */
	private function takeAndSend(Sale $eSaleMarket, string $key = self::KEY, int $pending = 2): MarketDevice {

		$eMarketDevice = $this->takeService($eSaleMarket, $key, NULL, $this->eUserTaker);

		$fw = new \FailWatch();

		MarketLib::createFromMarket($eSaleMarket, $this->seal($eSaleMarket, [
			'key' => $key,
			'pending' => $pending,
			'marketSequence' => 1,
			'marketChainHash' => self::CHAIN,
			'soldAt' => \Clock::date().' 09:30:00',
		]), $this->eUserTaker, acceptDeviceEngaged: TRUE);

		$this->assertTrue($fw->ok(), 'la vente est envoyée : '.json_encode($fw->get()));

		return $eMarketDevice;

	}

	private function take(?\user\User $eUser, Sale $eSaleMarket, string $key, array $more = []): array {
		return $this->call($eUser, 'POST', 'marketDevice', body: ['market' => $eSaleMarket['id'], 'key' => $key, 'secret' => $this->getSecret($key)] + $more);
	}

	/** Un appel sous le jeton de la caisse de `$eUser`, ou sous la clé personnelle de la structure sans lui. */
	private function call(?\user\User $eUser, string $method, string $route, array $get = [], array $body = []): array {

		if($eUser === NULL) {
			return $this->callApi($method, $route, $body, $get);
		}

		return $this->callAs($eUser, $method, $route, $get, $body);

	}

	private function assertReserved(array $expected, int $status, array $response, string $who): void {

		$this->assertEquals($status, $response['status'], $who.' : '.json_encode($response['body']));
		$this->assertEquals($expected, array_intersect_key($response['body'], array_flip(self::FIELDS_RESERVED)), $who.' lit la clé, le maillon et les ventes en attente');
		$this->assertEquals([], array_diff(self::FIELDS, array_keys($response['body'])), $who.' lit aussi le reste du service');

	}

	private function assertNotReserved(int $status, array $response, string $who): void {

		$this->assertEquals($status, $response['status'], $who.' : '.json_encode($response['body']));
		$this->assertEquals(self::FIELDS, array_keys($response['body']), $who.' lit le service sans la clé, le maillon ni les ventes en attente');

	}

	/** La prise rend la clé et le maillon à qui la fait, et son rejeu aussi ; un autre vendeur qui la rejoue ne les reçoit pas. */
	public function testTheTakingGivesTheKeyToTheTaker(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$this->assertReserved(['key' => self::KEY_OTHER, 'chainHash' => NULL, 'pending' => 0], 201, $this->take($this->eUserTaker, $eSaleMarket, self::KEY_OTHER), 'le preneur, à la prise');

		$this->takeAndSend($eSaleMarket);

		$expected = ['key' => self::KEY, 'chainHash' => self::CHAIN, 'pending' => 2];

		$this->assertReserved($expected, 200, $this->take($this->eUserTaker, $eSaleMarket, self::KEY), 'le preneur, au rejeu');
		$this->assertReserved($expected, 200, $this->take($this->eUserAdmin, $eSaleMarket, self::KEY), 'l\'administrateur, au rejeu');
		$this->assertReserved($expected, 200, $this->take(NULL, $eSaleMarket, self::KEY), 'la clé personnelle, au rejeu');
		$this->assertNotReserved(200, $this->take($this->eUserOther, $eSaleMarket, self::KEY), 'un autre vendeur, au rejeu');

	}

	/** Les champs réservés restent en lecture seule pour qui prend un service. */
	public function testTheTakingDoesNotWriteTheChain(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		foreach(['chainHash' => self::CHAIN, 'pending' => 3] as $property => $value) {
			$this->assertRefused('property_not_written', 400, $this->take($this->eUserTaker, $eSaleMarket, self::KEY, [$property => $value]), $property.' ne s\'écrit pas à la prise');
		}

	}

	public function testTheReadingGivesTheKeyToTheTakerAndTheManager(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$eMarketDevice = $this->takeAndSend($eSaleMarket);

		$expected = ['key' => self::KEY, 'chainHash' => self::CHAIN, 'pending' => 2];
		$read = fn(?\user\User $eUser) => $this->call($eUser, 'GET', 'marketDevice/{id}', ['id' => $eMarketDevice['id']]);

		$taker = $read($this->eUserTaker);
		$other = $read($this->eUserOther);

		$this->assertReserved($expected, 200, $taker, 'le preneur');
		$this->assertReserved($expected, 200, $read($this->eUserAdmin), 'l\'administrateur');
		$this->assertReserved($expected, 200, $read(NULL), 'la clé personnelle');
		$this->assertNotReserved(200, $other, 'un autre vendeur');

		$this->assertEquals($other['body'], array_intersect_key($taker['body'], $other['body']), 'les autres champs ont la même valeur pour le preneur et pour un autre vendeur');
		$this->assertEquals([MarketDevice::OPEN, NULL, $eMarketDevice['createdAt']], [$taker['body']['status'], $taker['body']['returnedAt'], $taker['body']['takenAt']], 'le preneur suit l\'état de son service');

		// Sous la seule lecture du marché, le rôle du jeton n'écrit plus de vente (`RoleLib::ROLE_SCOPES`)
		\api\ApiSetting::$devScopes = ['commercialisation.market:read'];

		$this->assertReserved($expected, 200, $read($this->eUserTaker), 'le preneur, sous un jeton de lecture');
		$this->assertReserved($expected, 200, $read($this->eUserAdmin), 'l\'administrateur, sous un jeton de lecture');
		$this->assertNotReserved(200, $read($this->eUserOther), 'un autre vendeur, sous un jeton de lecture');

	}

	/** Deux éléments vides sont égaux pour `Element::is()` : sans personne à juger, même un service sans preneur ne s'ouvre pas. */
	public function testNobodyReadsTheKey(): void {

		$eMarketDevice = new MarketDevice([
			'structure' => $this->eStructure,
			'user' => new \user\User(),
		]);

		$this->assertFalse($eMarketDevice->canReadKeyBy(new \user\User()), 'sans personne, la clé ne se lit pas');
		$this->assertTrue($eMarketDevice->canReadKeyBy($this->eUserAdmin), 'témoin, qui gère la lit');

	}

	/** Seuls le preneur et qui gère rendent un service : la réponse leur garde les trois champs. */
	public function testTheReturnGivesTheKey(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$expected = ['chainHash' => self::CHAIN, 'pending' => 0];
		$keys = [
			'le preneur' => [$this->eUserTaker, '10b7c32e-9a4d-4f18-b6e3-1d8c2f7a9b45'],
			'l\'administrateur' => [$this->eUserAdmin, '20b7c32e-9a4d-4f18-b6e3-1d8c2f7a9b45'],
			'la clé personnelle' => [NULL, '30b7c32e-9a4d-4f18-b6e3-1d8c2f7a9b45'],
		];

		foreach($keys as $who => [$eUser, $key]) {

			$eMarketDevice = $this->takeAndSend($eSaleMarket, $key, 0);
			$get = ['id' => $eMarketDevice['id']];
			$body = ['sequence' => 1, 'pending' => 0];

			$this->assertRefused('market_device_not_allowed', 403, $this->call($this->eUserOther, 'PATCH', 'marketDevice/{id}/return', $get, $body), 'un autre vendeur ne rend pas le service');

			$response = $this->call($eUser, 'PATCH', 'marketDevice/{id}/return', $get, $body);

			$this->assertReserved(['key' => $key] + $expected, 200, $response, $who.', au rendu');

			$read = $this->call($this->eUserTaker, 'GET', 'marketDevice/{id}', $get);

			$this->assertReserved(['key' => $key] + $expected, 200, $read, 'le preneur, une fois le service rendu');
			$this->assertEquals([MarketDevice::RETURNED, TRUE, $eMarketDevice['createdAt']], [$read['body']['status'], $read['body']['returnedAt'] !== NULL, $read['body']['takenAt']], 'le preneur lit le rendu de son service');

			$this->assertNotReserved(200, $this->call($this->eUserOther, 'GET', 'marketDevice/{id}', $get), 'un autre vendeur, une fois le service rendu');

		}

	}

	/** Sur un marché clôturé, chacun lit si le service est perdu ; la perte, que seul qui gère déclare, lui rend les trois champs. */
	public function testTheLossGivesTheKeyAndItsStateToAll(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$services = [
			'l\'administrateur' => [$this->eUserAdmin, self::KEY],
			'la clé personnelle' => [NULL, self::KEY_OTHER],
		];

		$cMarketDevice = new \Collection();

		foreach($services as $who => [, $key]) {
			$cMarketDevice[$who] = $this->takeAndSend($eSaleMarket, $key);
		}

		$this->assertEquals(200, $this->closeFromApi($eSaleMarket)['status'], 'le marché est clôturé');

		foreach($services as $who => [$eUser, $key]) {

			$get = ['id' => $cMarketDevice[$who]['id']];
			$expected = ['key' => $key, 'chainHash' => self::CHAIN, 'pending' => 2];
			$state = fn(array $response) => [$response['body']['id'], $response['body']['status'], $response['body']['lost'], $response['body']['lostAt']];

			$this->assertEquals([$get['id'], MarketDevice::OPEN, FALSE, NULL], $state($this->call($this->eUserOther, 'GET', 'marketDevice/{id}', $get)), 'un autre vendeur lit le service du marché clôturé');

			foreach([$this->eUserOther, $this->eUserTaker] as $eUserSeller) {
				$this->assertRefused('market_device_lost_not_allowed', 403, $this->call($eUserSeller, 'PATCH', 'marketDevice/{id}/lost', $get), 'un vendeur ne déclare pas la perte');
			}

			$response = $this->call($eUser, 'PATCH', 'marketDevice/{id}/lost', $get);

			$this->assertReserved($expected, 200, $response, $who.', à la perte');

			$lostAt = MarketDevice::model()->whereId($get['id'])->getValue('lostAt');

			$this->assertTrue($lostAt !== NULL, 'la perte est datée');
			$this->assertEquals([$get['id'], MarketDevice::OPEN, TRUE, $lostAt], $state($response), $who.' reçoit la perte');

			$other = $this->call($this->eUserOther, 'GET', 'marketDevice/{id}', $get);
			$taker = $this->call($this->eUserTaker, 'GET', 'marketDevice/{id}', $get);

			$this->assertNotReserved(200, $other, 'un autre vendeur, après la perte');
			$this->assertReserved($expected, 200, $taker, 'le preneur, après la perte');
			$this->assertEquals([$get['id'], MarketDevice::OPEN, TRUE, $lostAt], $state($other), 'un autre vendeur lit la perte');
			$this->assertEquals([$get['id'], MarketDevice::OPEN, TRUE, $lostAt], $state($taker), 'le preneur lit la perte');

		}

	}

}
?>
