<?php
namespace api;

/**
 * `/api/oauth/revoke` (RFC 7009) coupe la connexion d'un jeton, d'accès ou de renouvellement, pour l'application
 * à qui il a été délivré seulement. La réponse ne dit rien du jeton : coupé, inconnu, expiré ou déjà révoqué, il
 * reçoit 200. Un jeton que le serveur n'a ni signé ni chiffré se compte sur l'adresse, comme un code ou un
 * renouvellement forgé sur `/api/oauth/token`, et l'adresse qui a atteint le seuil est refusée en 429.
 *
 * Lancement : dev/test package=api file=Revoke
 */
class RevokeTest extends OAuthTest {

	public function testRefreshTokenCutsItsConnectionOnly(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$connection = $this->connect($eClient, $this->eUser)['body'];
		$connectionOther = $this->connect($eClient, $this->eUser)['body'];

		$response = $this->callRevoke(['client_id' => $eClient['clientId'], 'token' => $connection['refresh_token']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([], $response['body'], 'sans corps');

		$this->assertTrue($this->getAccessTokenByJwt($connection['access_token'])['revoked'], 'le jeton d\'accès de la connexion est coupé');
		$this->assertFalse($this->getAccessTokenByJwt($connectionOther['access_token'])['revoked'], 'l\'autre appareil de la personne reste connecté');

		$this->assertEquals('invalid_grant', $this->refresh($eClient, $connection['refresh_token'])['body']['error'] ?? NULL, 'le renouvellement de la connexion coupée est refusé');
		$this->assertEquals(200, $this->refresh($eClient, $connectionOther['refresh_token'])['status'], 'celui de l\'autre passe');

	}

	public function testExpiredAccessTokenCutsItsConnection(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$connection = $this->connect($eClient, $this->eUser)['body'];

		$eAccessToken = $this->getAccessTokenByJwt($connection['access_token']);

		$response = $this->callRevoke(['client_id' => $eClient['clientId'], 'token' => $this->sign($eAccessToken, '-1 hour')]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue($this->getAccessTokenByJwt($connection['access_token'])['revoked'], 'un jeton expiré se révoque encore');
		$this->assertEquals('invalid_grant', $this->refresh($eClient, $connection['refresh_token'])['body']['error'] ?? NULL, 'et son renouvellement avec lui');

	}

	public function testOtherClientIsRefused(): void {

		$eClient = $this->createClient(isOfficial: TRUE);
		$eClientOther = $this->createClient(isOfficial: FALSE);

		$connection = $this->connect($eClient, $this->eUser)['body'];

		foreach(['access_token', 'refresh_token'] as $type) {

			$response = $this->callRevoke(['client_id' => $eClientOther['clientId'], 'token' => $connection[$type]]);

			$this->assertEquals(400, $response['status'], $type);
			$this->assertEquals('unauthorized_client', $response['body']['error'] ?? NULL, $type);

		}

		$this->assertFalse($this->getAccessTokenByJwt($connection['access_token'])['revoked'], 'rien n\'est coupé');

	}

	public function testUnknownOrPersonalClientIsRefused(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$connection = $this->connect($eClient, $this->eUser)['body'];

		foreach(['zzTest-inconnu', ApiSetting::PERSONAL_CLIENT_ID] as $clientId) {

			$response = $this->callRevoke(['client_id' => $clientId, 'token' => $connection['access_token']]);

			$this->assertEquals(401, $response['status'], $clientId);
			$this->assertEquals('invalid_client', $response['body']['error'] ?? NULL, $clientId);

		}

		$response = $this->callRevoke(['client_id' => $eClient['clientId']]);

		$this->assertEquals(400, $response['status'], 'sans jeton');
		$this->assertEquals('invalid_request', $response['body']['error'] ?? NULL, 'sans jeton');

		$this->assertFalse($this->getAccessTokenByJwt($connection['access_token'])['revoked'], 'rien n\'est coupé');

	}

	public function testRevokedTokenIsAcceptedWithoutWriting(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$connection = $this->connect($eClient, $this->eUser)['body'];

		$this->callRevoke(['client_id' => $eClient['clientId'], 'token' => $connection['access_token']]);

		$revokedAt = $this->getAccessTokenByJwt($connection['access_token'])['revokedAt'];

		$this->setClock('2037-01-01 00:00:00');

		$response = $this->callRevoke(['client_id' => $eClient['clientId'], 'token' => $connection['access_token']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($revokedAt, $this->getAccessTokenByJwt($connection['access_token'])['revokedAt'], 'la date de la coupure ne bouge pas');
		$this->assertEquals(0, \user\ThrottleLib::count('api-ip', self::IP), 'un jeton du serveur, même révoqué, n\'est pas forgé');

	}

	public function testAuthorizationCodeRevokesNothing(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$verifier = bin2hex(random_bytes(32));
		$code = $this->authorize($eClient, $this->eUser, $verifier);

		$response = $this->callRevoke(['client_id' => $eClient['clientId'], 'token' => $code]);

		$this->assertEquals(200, $response['status'], 'un code d\'autorisation n\'est pas un jeton, la réponse ne dit rien');
		$this->assertEquals(0, \user\ThrottleLib::count('api-ip', self::IP), 'un code chiffré par le serveur n\'est pas forgé');

		$response = $this->callToken([
			'grant_type' => 'authorization_code',
			'client_id' => $eClient['clientId'],
			'redirect_uri' => self::REDIRECT_URI,
			'code' => $code,
			'code_verifier' => $verifier,
		]);

		$this->assertEquals(200, $response['status'], 'le code s\'échange encore');

	}

	public function testDisabledClientStillRevokes(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$connection = $this->connect($eClient, $this->eUser)['body'];

		$eClient['status'] = Client::DISABLED;
		Client::model()->select('status')->update($eClient);

		$response = $this->callRevoke(['client_id' => $eClient['clientId'], 'token' => $connection['refresh_token']]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue($this->getAccessTokenByJwt($connection['access_token'])['revoked'], 'une application désactivée coupe encore ce qu\'elle a obtenu');

	}

	public function testForgedTokenIsCountedThenThrottled(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$connection = $this->connect($eClient, $this->eUser)['body'];

		// Un JWT signé par une autre clé : la signature est vérifiée et refusée
		$forgedJwt = $this->forgeJwt($this->getAccessTokenByJwt($connection['access_token']));

		$forged = [
			'jeton d\'accès forgé' => $forgedJwt,
			'jeton de renouvellement forgé' => bin2hex(random_bytes(200)),
		];

		$count = 0;

		foreach($forged as $label => $token) {

			$response = $this->callRevoke(['client_id' => $eClient['clientId'], 'token' => $token]);

			$this->assertEquals(200, $response['status'], $label.' : la réponse ne le distingue pas d\'un jeton inconnu');
			$this->assertEquals(++$count, \user\ThrottleLib::count('api-ip', self::IP), $label.' : compté sur l\'adresse');

		}

		$this->assertFalse($this->getAccessTokenByJwt($connection['access_token'])['revoked'], 'rien n\'est coupé');

		$this->fillThrottle();

		$response = $this->callRevoke(['client_id' => $eClient['clientId'], 'token' => $connection['refresh_token']]);

		$this->assertEquals(429, $response['status'], 'au seuil, l\'adresse est refusée');
		$this->assertEquals('rate_limit_authentication', $response['body']['error'] ?? NULL);
		$this->assertEquals([(string)\user\ThrottleLib::WINDOW_API], $response['headers']['Retry-After'] ?? NULL, 'avec le délai');
		$this->assertFalse($this->getAccessTokenByJwt($connection['access_token'])['revoked'], 'refusée avant toute lecture du jeton');

	}

	public function testForgedGrantIsCountedOnTokenRoute(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$response = $this->refresh($eClient, bin2hex(random_bytes(200)));

		$this->assertEquals('invalid_grant', $response['body']['error'] ?? NULL, 'renouvellement forgé');
		$this->assertEquals(1, \user\ThrottleLib::count('api-ip', self::IP), 'compté sur l\'adresse');

		$response = $this->callToken([
			'grant_type' => 'authorization_code',
			'client_id' => $eClient['clientId'],
			'redirect_uri' => self::REDIRECT_URI,
			'code' => bin2hex(random_bytes(200)),
			'code_verifier' => bin2hex(random_bytes(32)),
		]);

		$this->assertEquals('invalid_grant', $response['body']['error'] ?? NULL, 'code forgé');
		$this->assertEquals(2, \user\ThrottleLib::count('api-ip', self::IP), 'compté sur l\'adresse');

		$response = $this->callToken(['grant_type' => 'refresh_token', 'client_id' => $eClient['clientId']]);

		$this->assertEquals('invalid_request', $response['body']['error'] ?? NULL, 'une demande incomplète');
		$this->assertEquals(2, \user\ThrottleLib::count('api-ip', self::IP), 'n\'a rien déchiffré et ne compte pas');

		$this->fillThrottle();

		$response = $this->connect($eClient, $this->eUser);

		$this->assertEquals(429, $response['status'], 'au seuil, l\'échange d\'un code valable est refusé aussi');
		$this->assertEquals([(string)\user\ThrottleLib::WINDOW_API], $response['headers']['Retry-After'] ?? NULL, 'avec le délai');
		$this->assertEquals(0, AccessToken::model()->whereClient($eClient)->count(), 'aucun jeton délivré');

	}

	/**
	 * Le compteur porté au seuil, comme ApiThrottle.t.php le porte.
	 */
	private function fillThrottle(): void {

		while(\user\ThrottleLib::count('api-ip', self::IP) < \user\ThrottleLib::LIMIT_API_IP) {
			\user\ThrottleLib::failApi();
		}

	}

	private function refresh(Client $eClient, string $refreshToken): array {

		return $this->callToken([
			'grant_type' => 'refresh_token',
			'client_id' => $eClient['clientId'],
			'refresh_token' => $refreshToken,
		]);

	}

	/**
	 * Le jeton d'une ligne existante, signé par le serveur avec l'expiration voulue, comme league le signe.
	 */
	private function sign(AccessToken $eAccessToken, string $expiry): string {

		$token = $this->getTokenEntity($eAccessToken, $expiry);
		$token->setPrivateKey(new \League\OAuth2\Server\CryptKey(ApiSetting::getPrivateKeyPath()));

		return $token->toString();

	}

	/**
	 * Le même jeton signé par une clé que le serveur n'a pas.
	 */
	private function forgeJwt(AccessToken $eAccessToken): string {

		$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
		openssl_pkey_export($key, $pem);

		$token = $this->getTokenEntity($eAccessToken, '+1 hour');
		$token->setPrivateKey(new \League\OAuth2\Server\CryptKey($pem, NULL, FALSE));

		return $token->toString();

	}

	private function getTokenEntity(AccessToken $eAccessToken, string $expiry): \League\OAuth2\Server\Entities\AccessTokenEntityInterface {

		$eAccessToken->expects(['tokenId', 'client', 'user']);

		$eClient = ClientLib::getById($eAccessToken['client']['id']);

		$token = new AccessTokenRepositoryLib()->getNewToken(new ClientRepositoryLib()->getClientEntity($eClient['clientId']), [], (string)$eAccessToken['user']['id']);
		$token->setIdentifier($eAccessToken['tokenId']);
		$token->setExpiryDateTime(new \DateTimeImmutable('@'.\Clock::machine())->modify($expiry));

		return $token;

	}

}
?>
