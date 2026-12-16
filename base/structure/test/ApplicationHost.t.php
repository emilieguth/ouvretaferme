<?php
namespace structure;

/**
 * Une IA reliée se nomme par l'hôte qui a reçu son code d'autorisation, jamais par le nom qu'elle déclare à
 * l'enregistrement, que n'importe qui choisit (`ApiKeyLib::fillApplicationHosts()`, `ApiKeyUi::getApplicationName()`).
 *
 * Clients, codes et jetons posés sur F1 sous son administrateur, dans la transaction.
 *
 * Lancement : dev/test package=structure file=ApplicationHost
 */
class ApplicationHostTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return new \api\ClientModel();
	}

	public function testHostOfTheLatestCode(): void {

		$eClient = $this->createClient('Claude', ['https://a.example.org/cb', 'https://b.example.org/cb']);

		$this->createAuthCode($eClient, 'https://a.example.org/cb', '2026-12-01 10:00:00');
		$this->createAuthCode($eClient, 'https://b.example.org/cb', '2026-12-02 10:00:00');
		$this->createAccessToken($eClient);

		$eAccessToken = $this->getApplication($eClient);

		$this->assertTrue($eAccessToken['client']['isDynamic']);
		$this->assertEquals('b.example.org', $eAccessToken['redirectHost'], 'le code le plus récent donne l\'hôte');
		$this->assertEquals('b.example.org', ApiKeyUi::getApplicationName($eAccessToken));

	}

	public function testSingleAddressWithoutCode(): void {

		$eClient = $this->createClient('Claude', ['https://c.example.org/cb']);
		$this->createAccessToken($eClient);

		$eAccessToken = $this->getApplication($eClient);

		$this->assertEquals('c.example.org', $eAccessToken['redirectHost'], 'sans code, l\'unique adresse du client');

	}

	public function testNoHostWithoutCodeAmongSeveralAddresses(): void {

		$eClient = $this->createClient('Claude', ['https://a.example.org/cb', 'https://b.example.org/cb']);
		$this->createAccessToken($eClient);

		$eAccessToken = $this->getApplication($eClient);

		$this->assertEquals(NULL, $eAccessToken['redirectHost']);
		$this->assertEquals(s("Application enregistrée seule"), ApiKeyUi::getApplicationName($eAccessToken), 'jamais le nom déclaré');

	}

	public function testDeclaredNameNeverShown(): void {

		$eClient = $this->createClient('Claude', ['https://pas-claude.example.org/cb']);
		$this->createAuthCode($eClient, 'https://pas-claude.example.org/cb', '2026-12-01 10:00:00');
		$this->createAccessToken($eClient);

		$eAccessToken = $this->getApplication($eClient);
		$name = ApiKeyUi::getApplicationName($eAccessToken);

		$this->assertEquals('pas-claude.example.org', $name);

		$eStructure = StructureLib::getById(FixtureLib::F1);
		$eAccessToken['accesses'] = ApiKeyLib::getAccesses($eAccessToken);
		$html = new \ReflectionMethod(ApiKeyUi::class, 'getApplication')->invoke(new ApiKeyUi(), $eStructure, $eAccessToken);

		$this->assertFalse(str_contains($html, 'Claude'), 'ni la carte ni la confirmation ne reprennent le nom déclaré');

	}

	public function testLoopback(): void {

		$eClient = $this->createClient('Claude', ['http://127.0.0.1:33418/cb']);
		$this->createAuthCode($eClient, 'http://127.0.0.1:33418/cb', '2026-12-01 10:00:00');
		$this->createAccessToken($eClient);

		$this->assertEquals(s("Application installée sur cet ordinateur"), ApiKeyUi::getApplicationName($this->getApplication($eClient)));

	}

	public function testTeamClientKeepsItsName(): void {

		$eClient = $this->createClient('zzTest équipe', ['https://d.example.org/cb'], dynamic: FALSE);
		$this->createAccessToken($eClient);

		$eAccessToken = $this->getApplication($eClient);

		$this->assertFalse($eAccessToken['client']['isDynamic']);
		$this->assertEquals(NULL, $eAccessToken['redirectHost']);
		$this->assertEquals('zzTest équipe', ApiKeyUi::getApplicationName($eAccessToken));

	}

	private function createClient(string $name, array $redirectUris, bool $dynamic = TRUE): \api\Client {

		$eClient = new \api\Client([
			'name' => $name,
			'redirectUris' => $redirectUris,
			'cScope' => \api\ScopeLib::getByNames(['production.crops:read']),
		]);

		// Hors build() : le décor pose un nom, des adresses et un scope que build() accepterait tels quels
		\api\ClientLib::create($eClient);

		// Hors du Lib : ClientLib::create() ne pose jamais isDynamic, qui ne naît que de l'enregistrement par /mcp/register
		\api\Client::model()
			->whereId($eClient['id'])
			->update(['isDynamic' => $dynamic]);

		return $eClient;

	}

	private function createAuthCode(\api\Client $eClient, string $redirectUri, string $createdAt): void {

		$eAuthCode = new \api\AuthCode([
			'code' => bin2hex(random_bytes(64)),
			'client' => $eClient,
			'user' => $this->getAuthor(),
			'reference' => FixtureLib::F1,
			'scopes' => [],
			'redirectUri' => $redirectUri,
			'expiryDateTime' => date('Y-m-d H:i:s', \Clock::shift('+10 minutes')),
			'revoked' => FALSE,
			'createdAt' => $createdAt,
		]);

		\api\AuthCode::model()->insert($eAuthCode);

	}

	private function createAccessToken(\api\Client $eClient): void {

		$eAccessToken = new \api\AccessToken([
			'tokenId' => bin2hex(random_bytes(64)),
			'client' => $eClient,
			'user' => $this->getAuthor(),
			'reference' => FixtureLib::F1,
			'scopes' => [],
			'expiryDateTime' => date('Y-m-d H:i:s', \Clock::shift('+1 hour')),
			'revoked' => FALSE,
		]);

		\api\AccessToken::model()->insert($eAccessToken);

	}

	private function getApplication(\api\Client $eClient): \api\AccessToken {

		$eStructure = StructureLib::getById(FixtureLib::F1);

		$cAccessTokenApplication = \api\AccessTokenLib::getApplicationsByReference($eStructure['id']);
		ApiKeyLib::fillApplicationHosts($eStructure, $cAccessTokenApplication);

		return $cAccessTokenApplication->find(fn(\api\AccessToken $e) => $e['client']->is($eClient))->first();

	}

	private function getAuthor(): \user\User {
		return \user\UserLib::getByEmail(FixtureLib::AUTHOR);
	}

}
?>
