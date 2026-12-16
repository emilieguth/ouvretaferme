<?php
namespace api;

require_once __DIR__.'/../../dev/test/GetAllHeadersPolyfill.php';

/**
 * Un client enregistré seul (RFC 7591, `Client::isDynamic`) : son jeton n'ouvre pas l'API, la liste de l'équipe ne le
 * montre pas, le filtre des journaux le propose une fois par nom, et la purge quotidienne efface celui qui n'a reçu aucun jeton un jour après son enregistrement.
 *
 * Lancement : dev/test package=api file=DynamicClient
 */
class DynamicClientTest extends \dev\TransactionTest {

	const REDIRECT_URI = 'https://example.org/agent/callback';

	private array $serverInitial;

	protected function getTransactionModel(): \ModuleModel {
		return new ClientModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->serverInitial = $_SERVER;

	}

	public function tearDown(): void {

		$_SERVER = $this->serverInitial;

		parent::tearDown();

	}

	public function testApiRefusesDynamicToken(): void {

		$getAuthorization = new \ReflectionMethod(\ApiRoute::class, 'getAuthorization');

		$devAccessToken = ApiSetting::$devAccessToken;
		ApiSetting::$devAccessToken = NULL;

		try {

			$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer '.$this->sign($this->createClient(isDynamic: FALSE));
			[$eAccessToken] = $getAuthorization->invoke(NULL);
			$this->assertTrue($eAccessToken->notEmpty(), 'le jeton d\'une application de l\'équipe ouvre l\'API');

			$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer '.$this->sign($this->createClient(isDynamic: TRUE));

			try {
				$getAuthorization->invoke(NULL);
				$this->assertTrue(FALSE, 'le jeton d\'un client enregistré seul n\'ouvre pas l\'API');
			} catch(\AuthentificationApiException $exception) {
				$this->assertEquals('invalid_token', $exception->getCode());
			}

		} finally {
			ApiSetting::$devAccessToken = $devAccessToken;
		}

	}

	public function testTeamListsIgnoreDynamicClients(): void {

		$eClientTeam = $this->createClient(isDynamic: FALSE);
		$eClientDynamic = $this->createClient(isDynamic: TRUE);

		$ids = ClientLib::getAll()->getIds();
		$this->assertTrue(in_array($eClientTeam['id'], $ids), 'getAll garde l\'application de l\'équipe');
		$this->assertFalse(in_array($eClientDynamic['id'], $ids), 'getAll écarte le client enregistré seul');

	}

	/**
	 * Le filtre des journaux propose un agent une fois par nom, sous son premier client, quel que soit le nombre de
	 * ses connexions.
	 */
	public function testLogFilterGroupsDynamicClientsByName(): void {

		// Un nom propre à cette passe : le premier client de ce nom est alors toujours celui du test
		$name = 'zzTest agent '.bin2hex(random_bytes(4));

		$eClientTeam = $this->createClient(isDynamic: FALSE);
		$eClientFirst = $this->createClient(isDynamic: TRUE, name: $name);
		$eClientSecond = $this->createClient(isDynamic: TRUE, name: $name);

		$cClient = ClientLib::getThirdParty();

		$this->assertTrue($cClient->offsetExists($eClientTeam['id']), 'getThirdParty garde l\'application de l\'équipe');
		$this->assertEquals(1, $cClient->find(fn(Client $eClient) => $eClient['name'] === $name)->count(), 'getThirdParty propose l\'agent une fois par nom');
		$this->assertTrue($cClient->offsetExists($eClientFirst['id']), 'getThirdParty représente l\'agent par son premier client');
		$this->assertTrue($cClient[$eClientFirst['id']]['isDynamic'], 'le représentant se lit comme un client enregistré seul');
		$this->assertFalse($cClient->offsetExists($eClientSecond['id']), 'getThirdParty ne répète pas l\'agent');

	}

	public function testCleanDynamic(): void {

		$this->setClock('2026-12-11 12:00:00');

		$eClientOld = $this->createClient(isDynamic: TRUE, createdAt: '2026-12-10 11:59:00');
		$eClientRecent = $this->createClient(isDynamic: TRUE, createdAt: '2026-12-10 12:01:00');
		$eClientConsented = $this->createClient(isDynamic: TRUE, createdAt: '2026-12-01 12:00:00');
		$eClientTeam = $this->createClient(isDynamic: FALSE, createdAt: '2026-12-01 12:00:00');

		$this->sign($eClientConsented);

		$eAuthCode = new AuthCode([
			'code' => bin2hex(random_bytes(64)),
			'client' => $eClientOld,
			'user' => $this->createUser(),
			'reference' => NULL,
			'scopes' => [],
			'redirectUri' => self::REDIRECT_URI,
			'expiryDateTime' => '2026-12-10 12:00:00',
		]);

		AuthCode::model()->insert($eAuthCode);

		ClientLib::cleanDynamic();

		$this->assertTrue(ClientLib::getById($eClientOld['id'])->empty(), 'un jour sans jeton : effacé');
		$this->assertEquals(0, ClientScope::model()->whereClient($eClientOld)->count(), 'avec ses droits');
		$this->assertEquals(0, AuthCode::model()->whereClient($eClientOld)->count(), 'et ses codes');

		$this->assertTrue(ClientLib::getById($eClientRecent['id'])->notEmpty(), 'moins d\'un jour : gardé');
		$this->assertTrue(ClientLib::getById($eClientConsented['id'])->notEmpty(), 'un jeton reçu : gardé');
		$this->assertTrue(ClientLib::getById($eClientTeam['id'])->notEmpty(), 'une application de l\'équipe : gardée');
		$this->assertEquals(1, ClientScope::model()->whereClient($eClientRecent)->count());

	}

	/**
	 * Le client s'insère directement : le test choisit sa date d'enregistrement, que `ClientLib::create()` laisse à la base.
	 */
	private function createClient(bool $isDynamic, ?string $createdAt = NULL, string $name = 'zzTest dynamic'): Client {

		$eClient = new Client([
			'clientId' => 'zzTest-dynamic-'.bin2hex(random_bytes(8)),
			'name' => $name,
			'redirectUris' => [self::REDIRECT_URI],
			'isConfidential' => FALSE,
			'isPersonal' => FALSE,
			'isOfficial' => FALSE,
			'isDynamic' => $isDynamic,
			'status' => Client::ACTIVE,
			'createdAt' => $createdAt ?? \Clock::datetime(),
		]);

		Client::model()->insert($eClient);

		$eClientScope = new ClientScope([
			'client' => $eClient,
			'scope' => ScopeLib::getByNames(['production.crops:read'])->first(),
		]);

		ClientScope::model()->insert($eClientScope);

		return $eClient;

	}

	private function createUser(): \user\User {

		$eUser = new \user\User([
			'firstName' => 'Agathe',
			'lastName' => 'Décor',
			'email' => 'api-dynamic-'.uniqid().'@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		// Hors build() : le domaine réservé et uniqid() assurent ce que build() vérifierait de l'adresse
		\user\UserLib::create($eUser);

		return $eUser;

	}

	/**
	 * Un jeton du client, inséré puis signé par le serveur comme league le signe.
	 */
	private function sign(Client $eClient): string {

		$eUser = $this->createUser();

		$eAccessToken = new AccessToken([
			'tokenId' => bin2hex(random_bytes(64)),
			'client' => $eClient,
			'user' => $eUser,
			'reference' => NULL,
			'scopes' => ['production.crops:read'],
			'expiryDateTime' => date('Y-m-d H:i:s', \Clock::machine() + 3600),
			'revoked' => FALSE,
		]);

		AccessToken::model()->insert($eAccessToken);

		$token = new AccessTokenRepositoryLib()->getNewToken(new ClientRepositoryLib()->getClientEntity($eClient['clientId']), [], (string)$eUser['id']);
		$token->setIdentifier($eAccessToken['tokenId']);
		$token->setExpiryDateTime(new \DateTimeImmutable('@'.(\Clock::machine() + 3600)));
		$token->setPrivateKey(new \League\OAuth2\Server\CryptKey(ApiSetting::getPrivateKeyPath()));

		return $token->toString();

	}

}
?>
