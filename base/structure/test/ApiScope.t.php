<?php
namespace structure;

require_once __DIR__.'/../../../framework/api/vendor/autoload.php';

/**
 * Un jeton OAuth reçoit le `:read` de chaque `:write` demandé, ce que l'écran de consentement promet, à
 * condition que le client porte ce `:read` : `ScopeRepositoryLib::finalizeScopes()`, appelé par league à
 * l'échange du code comme au renouvellement.
 *
 * La structure porte la comptabilité et les justificatifs par son décor. Le jeton de dev porte exactement
 * les scopes que `finalizeScopes()` a rendus, sans passer par la clé de signature.
 *
 * Lancement : dev/test package=structure file=ApiScope
 */
class ApiScopeTest extends \dev\ApiTest {

	const STRUCTURE = FixtureLib::F2;

	protected function getTransactionModel(): \ModuleModel {
		return new \api\AccessTokenModel();
	}

	public function tearDown(): void {

		\api\ApiSetting::$devScopes = NULL;

		parent::tearDown();

	}

	public function testWriteAloneReadsWhatItWrites(): void {

		\api\ApiSetting::$devScopes = ['accounting.proof:write'];

		$before = $this->callApi('GET', 'proofList');
		$this->assertEquals(403, $before['status'], 'contrôle : accounting.proof:write seul ne passe pas une route en lecture');
		$this->assertEquals('scope_not_allowed', $before['body'][0]['code'] ?? NULL, 'contrôle : faute de accounting.proof:read');

		$names = $this->getNames($this->createClient(['accounting.proof:write', 'accounting.proof:read']), ['accounting.proof:write']);
		$this->assertEquals(['accounting.proof:write', 'accounting.proof:read'], $names, 'le jeton reçoit le jumeau');

		\api\ApiSetting::$devScopes = $names;

		$this->assertEquals(200, $this->callApi('GET', 'proofList')['status'], 'et lit les justificatifs');

	}

	/**
	 * Une application qui ne porte que la comptabilité lit les justificatifs, sans que son client porte
	 * `accounting.proof:read` : l'englobement se juge au contrôle de la route (`ApiSetting::getEnclosingScopes()`),
	 * et `finalizeScopes()` n'y ajoute rien qu'il devrait refuser.
	 */
	public function testAccountingReadReadsProofs(): void {

		$names = $this->getNames($this->createClient(['accounting:read']), ['accounting:read']);
		$this->assertEquals(['accounting:read'], $names, 'le jeton ne reçoit aucun scope des justificatifs');

		\api\ApiSetting::$devScopes = $names;

		$this->assertEquals(200, $this->callApi('GET', 'proofList')['status'], 'et lit les justificatifs');

	}

	public function testReadDoesNotWrite(): void {

		$eClient = $this->createClient(['production:read', 'production:write']);

		$names = $this->getNames($eClient, ['production:read']);
		$this->assertEquals(['production:read'], $names, 'une lecture n\'emporte rien');

		\api\ApiSetting::$devScopes = $names;

		$this->assertEquals(200, $this->callApi('GET', 'plantList')['status'], 'contrôle : la lecture passe');

		$response = $this->callApi('POST', 'plant', body: ['name' => 'zzTest']);
		$this->assertEquals(403, $response['status'], 'production:read n\'écrit pas');
		$this->assertEquals('scope_not_allowed', $response['body'][0]['code'] ?? NULL, 'faute de production:write');

	}

	public function testClientWithoutTheReadIsRefused(): void {

		$this->assertEquals('Check the `accounting.proof:read` scope', $this->getRefusal($this->createClient(['accounting.proof:write']), ['accounting.proof:write']), 'aucun ajout hors des droits du client');
		$this->assertEquals('Check the `accounting.proof:write` scope', $this->getRefusal($this->createClient(['accounting.proof:read']), ['accounting.proof:write']), 'le scope demandé reste contrôlé');

	}

	public function testNoDuplicate(): void {

		$eClient = $this->createClient(['accounting.proof:write', 'accounting.proof:read', 'general:write', 'general:read']);

		$this->assertEquals(['accounting.proof:read', 'accounting.proof:write'], $this->getNames($eClient, ['accounting.proof:read', 'accounting.proof:write']), 'le jumeau déjà demandé ne se répète pas');
		$this->assertEquals(['accounting.proof:write', 'general:write', 'accounting.proof:read', 'general:read'], $this->getNames($eClient, ['accounting.proof:write', 'general:write']), 'un jumeau par écriture');

	}

	/** Un jeton émis avant ce contrôle, `:write` seul, gagne son jumeau au premier renouvellement. */
	public function testRefreshGrantsTheTwin(): void {

		$eClient = $this->createClient(['accounting.proof:write', 'accounting.proof:read']);

		$scopes = $this->renew($eClient, ['accounting.proof:write'], $eAccessTokenOld);

		$this->assertEquals(['accounting.proof:write', 'accounting.proof:read'], $scopes, 'le jeton renouvelé porte le jumeau');
		$this->assertTrue(\api\AccessTokenLib::getById($eAccessTokenOld['id'])['revoked'], 'l\'ancien jeton est révoqué');

	}

	/** Le refus part avant la révocation de league : l'application garde le jeton qu'elle a. */
	public function testRefreshOfAClientWithoutTheReadIsRefused(): void {

		$eClient = $this->createClient(['accounting.proof:write']);

		try {
			$this->renew($eClient, ['accounting.proof:write'], $eAccessTokenOld);
			$this->assertTrue(FALSE, 'le renouvellement doit être refusé');
		} catch(\League\OAuth2\Server\Exception\OAuthServerException $exception) {
			$this->assertEquals('invalid_scope', $exception->getErrorType(), 'refusé au scope');
		}

		$this->assertFalse(\api\AccessTokenLib::getById($eAccessTokenOld['id'])['revoked'], 'l\'ancien jeton reste valable');

	}

	public function testRefreshCanNarrowToRead(): void {

		$eClient = $this->createClient(['accounting.proof:write', 'accounting.proof:read']);

		$this->assertEquals(['accounting.proof:read'], $this->renew($eClient, ['accounting.proof:write', 'accounting.proof:read'], $eAccessTokenOld, 'accounting.proof:read'), 'demander moins reste possible');

	}

	public function testClientFormStillAttachesTheRead(): void {

		$eClient = new \api\Client();
		$eClient->build(['cScope'], ['cScope' => ['accounting.proof:write']]);

		$this->assertEquals(['accounting.proof:read', 'accounting.proof:write'], $eClient['cScope']->getColumn('name'), 'le cast passe par la même méthode');

	}

	public function testUpdateSynchronizesScopes(): void {

		$eClient = $this->createClient(['production:read', 'production.parcel:read']);
		$eClient['name'] = 'zzTest renommé en mémoire';

		$eClient->build(['cScope'], ['cScope' => ['production.parcel:read', 'accounting.proof:write']]);
		\api\ClientLib::update($eClient, ['cScope']);

		$names = \api\ClientScopeLib::getScopesByClient($eClient)->getColumn('name');
		sort($names);

		$this->assertEquals(['accounting.proof:read', 'accounting.proof:write', 'production.parcel:read'], $names, 'retiré, ajouté, et le jumeau du :write ajouté');
		$this->assertEquals('zzTest scope', \api\ClientLib::getById($eClient['id'])['name'], 'seul cScope est écrit');

	}

	public function testPersonalClientIsNotUpdated(): void {

		$eClient = \api\ClientLib::getPersonalClient();

		if($this->assertDecorPresent($eClient->notEmpty(), 'le client des clés personnelles') === FALSE) {
			return;
		}

		$this->assertFalse($eClient->acceptUpdate(), 'la clé personnelle ne se modifie pas');
		$this->assertTrue($this->createClient(['production:read'])->acceptUpdate(), 'contrôle : une application tierce se modifie');

		try {
			\api\ClientLib::getById($eClient['id'])->validate('acceptUpdate');
			$this->assertTrue(FALSE, 'la validation des deux routes doit refuser');
		} catch(\NotExpectedAction) {
			$this->assertTrue(TRUE, 'refusé');
		}

	}

	/**
	 * Une structure compte une fois par scope, quel que soit le nombre de ses jetons. Le jeton expiré compte
	 * tant que son renouvellement vit ; un scope que le client ne porte plus ne se compte pas.
	 */
	public function testCountReferencesByScope(): void {

		$eClient = $this->createClient(['production:read', 'production.parcel:read', 'accounting.proof:read']);
		$eClientOther = $this->createClient(['production:read']);

		$this->createTokenFor($eClient, 900001, ['production.parcel:read', 'production:read'], '2030-01-01 00:00:00');
		$this->createTokenFor($eClient, 900001, ['production:read'], '2030-01-01 00:00:00');
		$this->createRefreshToken($this->createTokenFor($eClient, 900002, ['production:read', 'general:read'], '2020-01-01 00:00:00'));
		$this->createTokenFor($eClient, 900003, ['production:read'], '2030-01-01 00:00:00', TRUE);
		$this->createTokenFor($eClient, 900004, ['production:read'], '2020-01-01 00:00:00');
		$this->createTokenFor($eClientOther, 900005, ['production:read'], '2030-01-01 00:00:00');

		$properties = \api\Client::getSelection();
		$properties['cScope'] = \api\ClientScopeLib::delegateByClient();

		$this->assertEquals(
			['production:read' => 2, 'production.parcel:read' => 1],
			\api\AccessTokenLib::countReferencesByScope(\api\ClientLib::getById($eClient['id'], $properties)),
			'deux structures vivantes en production, une au parcellaire, dans l\'ordre de l\'écran'
		);

	}

	public function testScopesInScreenOrder(): void {

		$this->assertEquals(
			array_merge(...array_values(\api\ApiSetting::getNamesGrouped())),
			\api\ScopeLib::getAll()->getColumn('name'),
			'chaque scope de la table une fois, rangé sous son domaine'
		);

	}

	/** Ce que dit la pesée de l'écran d'admin quand un accès est retiré à une application. */
	public function testRefreshAfterScopeRemoved(): void {

		$eClient = $this->createClient(['production:read', 'production.parcel:read']);

		$eClient->build(['cScope'], ['cScope' => ['production.parcel:read']]);
		\api\ClientLib::update($eClient, ['cScope']);

		try {
			$this->renew($eClient, ['production:read', 'production.parcel:read'], $eAccessTokenOld);
			$this->assertTrue(FALSE, 'le renouvellement qui redemande tout doit être refusé');
		} catch(\League\OAuth2\Server\Exception\OAuthServerException $exception) {
			$this->assertEquals('invalid_scope', $exception->getErrorType(), 'refusé au scope retiré');
		}

		$this->assertEquals(['production.parcel:read'], $this->renew($eClient, ['production:read', 'production.parcel:read'], $eAccessTokenOld, 'production.parcel:read'), 'demander moins passe');

	}

	/**
	 * Un scope que le client ne porte pas est refusé avant l'écran de consentement, et non à l'échange du code
	 * que la personne aurait déjà autorisé. Le refus repart vers l'application, `state` intact.
	 */
	public function testAuthorizeRefusesScopeOutsideClient(): void {

		$eClient = $this->createClient(['production:read']);

		$exception = $this->getAuthorizeRefusal($eClient, ['scope' => 'production:write', 'state' => 'a&error=b', 'redirect_uri' => 'https://example.org/callback']);

		$this->assertEquals('invalid_scope', $exception?->getErrorType(), 'refusé dès la demande');

		$location = (string)$exception?->generateHttpResponse(new \Nyholm\Psr7\Response())->getHeaderLine('Location');
		parse_str((string)parse_url($location, PHP_URL_QUERY), $query);

		$this->assertTrue(str_starts_with($location, 'https://example.org/callback?'), 'vers l\'adresse de l\'application');
		$this->assertEquals('invalid_scope', $query['error'] ?? NULL, 'avec l\'erreur');
		$this->assertEquals('a&error=b', $query['state'] ?? NULL, 'et le state rendu intact');

	}

	public function testAuthorizeRefusalWithoutRedirectUri(): void {

		$exception = $this->getAuthorizeRefusal($this->createClient(['production:read']), ['scope' => 'production:write', 'state' => 'zzState']);

		$location = $exception?->generateHttpResponse(new \Nyholm\Psr7\Response())->getHeaderLine('Location');

		$this->assertTrue(str_starts_with((string)$location, 'https://example.org/callback?state=zzState&error=invalid_scope&'), 'vers l\'adresse unique du client, avec le state : '.$location);

	}

	public function testAuthorizeUnregisteredRedirectUri(): void {

		$exception = $this->getAuthorizeRefusal($this->createClient(['production:read']), ['scope' => 'production:write', 'redirect_uri' => 'https://example.com/elsewhere']);

		$this->assertEquals('invalid_client', $exception?->getErrorType(), 'une adresse que le client ne porte pas est refusée avant le scope');
		$this->assertEquals('', $exception?->generateHttpResponse(new \Nyholm\Psr7\Response())->getHeaderLine('Location'), 'sans redirection');

	}

	public function testAuthorizeWriteWithoutTheReadIsRefused(): void {

		$exception = $this->getAuthorizeRefusal($this->createClient(['accounting.proof:write']), ['scope' => 'accounting.proof:write']);

		$this->assertEquals('Check the `accounting.proof:read` scope', $exception?->getHint(), 'le jumeau est contrôlé dès la demande');

	}

	/**
	 * L'ancien nom des justificatifs (`ApiSetting::SCOPE_NAMES_RENAMED`) ne se demande plus, même à un client
	 * qui le porte encore : un consentement neuf se donne sous le nom d'aujourd'hui.
	 */
	public function testAuthorizeRenamedIsRefused(): void {

		$exception = $this->getAuthorizeRefusal($this->createClient(['proof:write', 'proof:read']), ['scope' => 'proof:read']);

		$this->assertEquals('invalid_scope', $exception?->getErrorType(), 'proof:read refusé à la demande');

	}

	/**
	 * Un jeton émis sous l'ancien nom se renouvelle tant que le client le porte, et lit toujours les
	 * justificatifs : l'application garde l'accès que la structure lui a donné.
	 */
	public function testRefreshKeepsTheRenamed(): void {

		$eClient = $this->createClient(['proof:write', 'proof:read']);

		$scopes = $this->renew($eClient, ['proof:write', 'proof:read'], $eAccessTokenOld);
		$this->assertEquals(['proof:write', 'proof:read'], $scopes, 'le jeton renouvelé garde l\'ancien nom');

		\api\ApiSetting::$devScopes = $scopes;

		$this->assertEquals(200, $this->callApi('GET', 'proofList')['status'], 'et lit les justificatifs');

	}

	public function testAuthorizeAccepted(): void {

		$exception = $this->getAuthorizeRefusal($this->createClient(['production:read', 'production:write']), ['scope' => 'production:write']);

		$this->assertEquals(NULL, $exception, 'contrôle : une demande que le client porte passe');

	}

	/**
	 * La vraie validation de la demande, par `ServerLib::validateAuthorizationRequest()`, qui lit la requête
	 * dans les variables globales : elles sont posées le temps de l'appel.
	 */
	private function getAuthorizeRefusal(\api\Client $eClient, array $parameters): ?\League\OAuth2\Server\Exception\OAuthServerException {

		$parameters += [
			'response_type' => 'code',
			'client_id' => $eClient['clientId'],
			'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', 'zzTest-verifier-zzTest-verifier-zzTest-verifier', TRUE)), '+/', '-_'), '='),
			'code_challenge_method' => 'S256',
		];

		[$get, $server] = [$_GET, $_SERVER];

		$_GET = $parameters;
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI'] = '/api/oauth/authorize?'.http_build_query($parameters);
		$_SERVER['QUERY_STRING'] = http_build_query($parameters);

		try {
			\api\ServerLib::validateAuthorizationRequest(\api\ServerLib::getAuthorizationServer());
			return NULL;
		} catch(\League\OAuth2\Server\Exception\OAuthServerException $exception) {
			return $exception;
		} finally {
			[$_GET, $_SERVER] = [$get, $server];
		}

	}

	private function getNames(\api\Client $eClient, array $names): array {

		$scopes = array_map(new \api\ScopeRepositoryLib()->getScopeEntityByIdentifier(...), $names);
		$client = new \api\ClientRepositoryLib()->getClientEntity($eClient['clientId']);

		$scopesFinal = new \api\ScopeRepositoryLib()->finalizeScopes($scopes, 'authorization_code', $client);

		return array_map(fn($scope) => $scope->getIdentifier(), $scopesFinal);

	}

	private function getRefusal(\api\Client $eClient, array $names): ?string {

		try {
			$this->getNames($eClient, $names);
		} catch(\League\OAuth2\Server\Exception\OAuthServerException $exception) {
			return $exception->getHint();
		}

		return NULL;

	}

	/**
	 * Le vrai renouvellement de league sur les vrais dépôts. Seul le déchiffrement du jeton de
	 * renouvellement est remplacé, et la clé de la grant est jetable, ce qui évite celles du serveur sans
	 * rien changer à ce qui est jugé : aucune réponse n'est signée. La suite de `validateOldRefreshToken()`
	 * est gardée, c'est elle qui relaie la référence au jeton neuf.
	 */
	private function renew(\api\Client $eClient, array $scopes, ?\api\AccessToken &$eAccessTokenOld, ?string $scopeRequested = NULL): array {

		$eAccessTokenOld = $this->createToken($eClient, $scopes);
		$eRefreshToken = $this->createRefreshToken($eAccessTokenOld);

		$payload = [
			'client_id' => $eClient['clientId'],
			'refresh_token_id' => $eRefreshToken['tokenId'],
			'access_token_id' => $eAccessTokenOld['tokenId'],
			'scopes' => $scopes,
			'user_id' => (string)$this->getAdmin()['id'],
			'expire_time' => strtotime('2030-01-01 00:00:00'),
		];

		$repository = new \api\RefreshTokenRepositoryLib();

		$grant = new class($repository, $payload) extends \League\OAuth2\Server\Grant\RefreshTokenGrant {

			public function __construct(
				\api\RefreshTokenRepositoryLib $repository,
				private array $payload
			) {
				parent::__construct($repository);
			}

			protected function validateOldRefreshToken(\Psr\Http\Message\ServerRequestInterface $request, string $clientId): array {

				$this->refreshTokenRepository->isRefreshTokenRevoked($this->payload['refresh_token_id']);

				return $this->payload;

			}

		};

		$grant->setClientRepository(new \api\ClientRepositoryLib());
		$grant->setAccessTokenRepository(new \api\AccessTokenRepositoryLib());
		$grant->setScopeRepository(new \api\ScopeRepositoryLib());
		$grant->setRefreshTokenTTL(new \DateInterval('P1M'));

		openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $privateKey);
		$grant->setPrivateKey(new \League\OAuth2\Server\CryptKey($privateKey));

		$body = [
			'grant_type' => 'refresh_token',
			'client_id' => $eClient['clientId'],
			'refresh_token' => 'zzTest',
		];

		if($scopeRequested !== NULL) {
			$body['scope'] = $scopeRequested;
		}

		$request = new \Nyholm\Psr7\ServerRequest('POST', '/api/oauth/token')->withParsedBody($body);

		$response = new class extends \League\OAuth2\Server\ResponseTypes\BearerTokenResponse {

			public function getAccessTokenIdentifier(): string {
				return $this->accessToken->getIdentifier();
			}

		};

		$grant->respondToAccessTokenRequest($request, $response, new \DateInterval('PT1H'));

		return \api\AccessToken::model()
			->select('scopes')
			->whereTokenId($response->getAccessTokenIdentifier())
			->get()['scopes'];

	}

	// Les lignes de décor s'insèrent directement : aucun formulaire ne poste un jeton, et le cast de
	// `cScope` rattacherait le `:read` au client qui, dans ces cas, doit ne pas l'avoir

	private function createClient(array $names): \api\Client {

		$eClient = new \api\Client([
			'clientId' => 'zzTest-scope-'.bin2hex(random_bytes(8)),
			'name' => 'zzTest scope',
			'redirectUris' => ['https://example.org/callback'],
			'isConfidential' => FALSE,
			'isPersonal' => FALSE,
		]);

		\api\Client::model()->insert($eClient);

		foreach(\api\ScopeLib::getByNames($names) as $eScope) {
			$eClientScope = new \api\ClientScope(['client' => $eClient, 'scope' => $eScope]);
			\api\ClientScope::model()->insert($eClientScope);
		}

		// Comme la page de modification, qui lit les accès enregistrés avant `build()` (`Client::cScope.renamed`)
		$eClient['cScope'] = \api\ScopeLib::getByNames($names);

		return $eClient;

	}

	private function createToken(\api\Client $eClient, array $scopes): \api\AccessToken {
		return $this->createTokenFor($eClient, $this->eStructure['id'], $scopes, '2030-01-01 00:00:00');
	}

	private function createTokenFor(\api\Client $eClient, int $reference, array $scopes, string $expiryDateTime, bool $revoked = FALSE): \api\AccessToken {

		$eAccessToken = new \api\AccessToken([
			'tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0'),
			'client' => $eClient,
			'user' => $this->getAdmin(),
			'reference' => $reference,
			'scopes' => $scopes,
			'expiryDateTime' => $expiryDateTime,
			'revoked' => $revoked,
		]);

		\api\AccessToken::model()->insert($eAccessToken);

		return $eAccessToken;

	}

	private function createRefreshToken(\api\AccessToken $eAccessToken): \api\RefreshToken {

		$eRefreshToken = new \api\RefreshToken([
			'tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0'),
			'accessToken' => $eAccessToken,
			'expiryDateTime' => '2030-02-01 00:00:00',
		]);

		\api\RefreshToken::model()->insert($eRefreshToken);

		return $eRefreshToken;

	}

}
?>
