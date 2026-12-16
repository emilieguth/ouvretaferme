<?php
namespace api;

/**
 * Le jeton officiel (`Client.isOfficial`) sert une personne dans toutes ses structures :
 * ni le code ni le jeton ne portent de référence, la réponse de `/api/oauth/token` n'en annonce aucune, et le
 * renouvellement garde ce vide sans le prendre pour une référence oubliée. Le jeton porte le nom de l'appareil,
 * que l'application envoie à la connexion et que le renouvellement reprend.
 *
 * Lancement : dev/test package=api file=OfficialToken
 */
class OfficialTokenTest extends OAuthTest {

	public function testOfficialAuthorizationShowsNoConsent(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$before = AuthCode::model()->whereClient($eClient)->count();

		$action = $this->runPage('api/authorize', '/api/oauth/authorize', 'GET', $this->eUser, $this->getAuthorizeQuery($eClient, bin2hex(random_bytes(32))));

		$this->assertTrue($action instanceof \ViewAction, 'la page s\'affiche');
		$this->assertEquals(':official', new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action), 'l\'écran de l\'application officielle, sans choix de structure ni liste d\'accès');
		$this->assertEquals($before, AuthCode::model()->whereClient($eClient)->count(), 'l\'affichage n\'écrit aucun code');

	}

	/**
	 * Les textes de l'écran viennent de l'application (`ApiSetting::getOfficialTexts()`). Un client qu'elle ne
	 * nomme pas est désigné par son nom, encodé.
	 */
	public function testOfficialScreenNamesAClientTheApplicationDoesNot(): void {

		$eClient = $this->createClient(isOfficial: TRUE);
		Client::model()->update($eClient, ['name' => 'zzTest <i>officiel</i>']);

		$action = $this->runPage('api/authorize', '/api/oauth/authorize', 'GET', $this->eUser, $this->getAuthorizeQuery($eClient, bin2hex(random_bytes(32))));
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals(NULL, ApiSetting::getOfficialTexts($eClient['clientId'], $this->eUser), 'l\'application ne nomme pas ce client');

		$texts = new AuthorizeUi()->getOfficialTexts($data->authorizationRequest, $this->eUser);
		$html = new AuthorizeUi()->official($data->authorizationRequest, $texts);

		$this->assertEquals('Continuer vers zzTest <i>officiel</i>', $texts['title'], 'le titre de l\'onglet, que le gabarit encode');
		$this->assertTrue(str_contains($html, 'Continuer vers zzTest &lt;i&gt;officiel&lt;/i&gt; avec le compte de'), 'le titre nomme le client');
		$this->assertTrue(str_contains($html, '>Continuer vers zzTest &lt;i&gt;officiel&lt;/i&gt;</button>'), 'le bouton aussi');
		$this->assertFalse(str_contains($html, '<i>'), 'le nom ne passe jamais en HTML');

	}

	/**
	 * L'application officielle se connecte sans consentement : sans `state`, rien ne lui permettrait d'écarter un
	 * retour qu'elle n'a pas demandé, et la demande est refusée avant l'écran comme avant l'approbation. Une
	 * application tierce garde le choix que RFC 6749 lui laisse.
	 */
	public function testOfficialAuthorizationRequiresState(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$query = $this->getAuthorizeQuery($eClient, bin2hex(random_bytes(32)));
		unset($query['state']);

		foreach(['GET' => [], 'POST' => ['approved' => '1']] as $method => $post) {

			$response = $this->getResponse($this->runPage('api/authorize', '/api/oauth/authorize', $method, $this->eUser, $query, $post));

			$this->assertEquals(
				[400, 'invalid_request', ''],
				[$response->getStatusCode(), json_decode((string)$response->getBody(), TRUE)['error'] ?? NULL, $response->getHeaderLine('Location')],
				$method.' sans state : refusé sur place, sans repartir vers l\'application'
			);

		}

		$this->assertEquals(0, AuthCode::model()->whereClient($eClient)->count(), 'aucun code n\'est délivré');

		$eClientThirdParty = $this->createClient(isOfficial: FALSE);

		$query = $this->getAuthorizeQuery($eClientThirdParty, bin2hex(random_bytes(32)));
		unset($query['state']);

		// La demande validée passe au choix de la structure, que cette personne sans structure ne peut pas faire :
		// tout autre geste qu'une réponse OAuth dit que la validation l'a acceptée
		$action = $this->runPage('api/authorize', '/api/oauth/authorize', 'GET', $this->eUser, $query);

		$this->assertFalse($action instanceof PsrResponseAction, 'une application tierce sans state passe la validation');

	}

	/**
	 * La page d'autorisation est une écriture sous la session de la personne : une origine étrangère est refusée,
	 * une origine absente ne passe qu'avec l'en-tête d'un script du site, comme pour toute écriture
	 * (`SessionLib::checkOrigin()`).
	 */
	public function testAuthorizationPostChecksOrigin(): void {

		$_SERVER['SERVER_NAME'] = 'www.dev-ouvretaferme.org';
		$_COOKIE[\session\SessionLib::getCookieName('autologin')] = 'x.1';

		$methodBefore = new \ReflectionProperty(\Route::class, 'requestMethod')->getValue();
		new \ReflectionProperty(\Route::class, 'requestMethod')->setValue(NULL, 'POST');

		try {

			$_SERVER['HTTP_ORIGIN'] = 'https://autre.example';
			$this->assertFalse($this->acceptOrigin(), 'une origine étrangère');

			unset($_SERVER['HTTP_ORIGIN']);
			$this->assertFalse($this->acceptOrigin(), 'une origine absente, sans en-tête de script');

			$_SERVER['HTTP_X_REQUESTED_WITH'] = 'ajax';
			$this->assertTrue($this->acceptOrigin(), 'une origine absente, avec l\'en-tête que pose Ajax.Query');

		} finally {
			unset($_SERVER['HTTP_X_REQUESTED_WITH']);
			new \ReflectionProperty(\Route::class, 'requestMethod')->setValue(NULL, $methodBefore);
		}

	}

	private function acceptOrigin(): bool {

		try {
			new \ReflectionMethod(\session\SessionLib::class, 'checkOrigin')->invoke(NULL);
			return TRUE;
		} catch(\NotAllowedAction) {
			return FALSE;
		}

	}

	public function testOfficialTokenCarriesNoReference(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$response = $this->connect($eClient, $this->eUser, ['device_name' => 'Appareil d\'Alice']);

		$this->assertEquals(200, $response['status'], 'le code s\'échange');

		$keys = array_keys($response['body']);
		sort($keys);
		$this->assertEquals(['access_token', 'expires_in', 'refresh_token', 'token_type'], $keys, 'la réponse n\'annonce aucune structure');

		$eAuthCode = AuthCode::model()
			->select(['reference', 'revoked'])
			->whereClient($eClient)
			->get();

		$this->assertEquals(NULL, $eAuthCode['reference'], 'le code ne porte aucune structure');
		$this->assertTrue($eAuthCode['revoked'], 'le code ne sert qu\'une fois');

		$eAccessToken = $this->getAccessTokenByJwt($response['body']['access_token']);

		$this->assertEquals(NULL, $eAccessToken['reference'], 'le jeton ne porte aucune structure');
		$this->assertEquals($this->eUser['id'], $eAccessToken['user']['id'], 'le jeton sert la personne qui a approuvé');
		$this->assertEquals('Appareil d\'Alice', $eAccessToken['name'], 'le jeton porte le nom de l\'appareil');

		$response = $this->callToken([
			'grant_type' => 'refresh_token',
			'client_id' => $eClient['clientId'],
			'refresh_token' => $response['body']['refresh_token'],
			'device_name' => 'Autre nom',
		]);

		$this->assertEquals(200, $response['status'], 'le jeton se renouvelle sans référence');
		$this->assertFalse(array_key_exists('structure', $response['body']), 'le renouvellement n\'annonce aucune structure');

		$eAccessTokenRenewed = $this->getAccessTokenByJwt($response['body']['access_token']);

		$this->assertFalse($eAccessTokenRenewed->is($eAccessToken), 'un jeton neuf');
		$this->assertEquals(NULL, $eAccessTokenRenewed['reference'], 'le renouvellement garde le vide');
		$this->assertEquals('Appareil d\'Alice', $eAccessTokenRenewed['name'], 'le renouvellement reprend le nom de la connexion et ignore celui qu\'on lui envoie');

	}

	public function testDeviceNameAbsent(): void {

		$response = $this->connect($this->createClient(isOfficial: TRUE), $this->eUser);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(NULL, $this->getAccessTokenByJwt($response['body']['access_token'])['name'], 'sans nom envoyé, aucun nom');

	}

	public function testDeviceNameTooLongIsRefused(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$response = $this->connect($eClient, $this->eUser, ['device_name' => str_repeat('a', 1000)]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('invalid_request', $response['body']['error'] ?? NULL);
		$this->assertEquals(0, AccessToken::model()->whereClient($eClient)->count(), 'aucun jeton délivré');

		$eAuthCode = AuthCode::model()
			->select(['revoked'])
			->whereClient($eClient)
			->get();

		$this->assertFalse($eAuthCode['revoked'], 'le code n\'a pas été consommé');

		$this->assertEquals(0, \user\ThrottleLib::count('api-ip', self::IP), 'un nom refusé n\'est pas un jeton forgé');

	}

	/**
	 * Le nom refusé à un échange ne passe pas au suivant : la statique du relais se repose à chaque échange.
	 */
	public function testDeviceNameDoesNotLeakToTheNextConnection(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		AccessTokenRepositoryLib::setPendingName('Nom resté en attente');

		$response = $this->connect($eClient, $this->eUser);

		$this->assertEquals(NULL, $this->getAccessTokenByJwt($response['body']['access_token'])['name']);

	}

	/**
	 * Le changement de mot de passe, le bannissement et la fermeture du compte coupent l'application officielle de la
	 * personne, connexions et code en attente, sans toucher à ce qu'elle a donné à un tiers ni aux autres.
	 */
	public function testRevokeOfficialByUsersCutsOnlyTheirOfficialConnections(): void {

		$eClient = $this->createClient(isOfficial: TRUE);
		$eClientThirdParty = $this->createClient(isOfficial: FALSE);

		$connection = $this->connect($eClient, $this->eUser)['body'];
		$connectionOther = $this->connect($eClient, $this->eUserOther)['body'];

		$this->authorize($eClient, $this->eUser, bin2hex(random_bytes(32)));

		AccessTokenRepositoryLib::setPendingReference(999202);
		$tokenIdThirdParty = $this->persist($eClientThirdParty);

		AccessTokenLib::revokeOfficialByUsers([$this->eUser]);

		$this->assertTrue($this->getAccessTokenByJwt($connection['access_token'])['revoked'], 'l\'appareil de la personne est coupé');
		$this->assertEquals('invalid_grant', $this->callToken([
			'grant_type' => 'refresh_token',
			'client_id' => $eClient['clientId'],
			'refresh_token' => $connection['refresh_token'],
		])['body']['error'] ?? NULL, 'son renouvellement est refusé');

		$this->assertEquals(0, AuthCode::model()
			->whereClient($eClient)
			->whereUser($this->eUser)
			->whereRevoked(FALSE)
			->count(), 'le code en attente tombe');

		$this->assertFalse($this->getAccessTokenByJwt($connectionOther['access_token'])['revoked'], 'une autre personne reste connectée');
		$this->assertFalse(AccessToken::model()->select('revoked')->whereTokenId($tokenIdThirdParty)->get()['revoked'], 'l\'accès donné à un tiers ne relève pas de ces gestes');

	}

	public function testThirdPartyKeepsItsReferenceAndNoName(): void {

		$eClient = $this->createClient(isOfficial: FALSE);
		$reference = 999201;

		AccessTokenRepositoryLib::setPendingReference($reference);
		AccessTokenRepositoryLib::setPendingName('Appareil');

		$tokenId = $this->persist($eClient);

		$eAccessToken = AccessToken::model()
			->select(['reference', 'name'])
			->whereTokenId($tokenId)
			->get();

		$this->assertEquals($reference, $eAccessToken['reference'], 'un tiers garde sa structure');
		$this->assertEquals(NULL, $eAccessToken['name'], 'un tiers n\'a pas d\'écran qui affiche un nom d\'appareil');

	}

	public function testPersonalKeyKeepsItsName(): void {

		$eClient = ClientLib::getPersonalClient();

		if($this->assertDecorPresent($eClient->notEmpty(), 'le client des clés personnelles existe') === FALSE) {
			return;
		}

		AccessTokenRepositoryLib::setPendingReference(999202);
		AccessTokenRepositoryLib::setPendingName('Ma clé');

		$tokenId = $this->persist($eClient);

		$this->assertEquals('Ma clé', AccessToken::model()->select('name')->whereTokenId($tokenId)->get()['name'], 'la clé personnelle garde son libellé');

	}

	public function testThirdPartyWithoutReferenceIsRefused(): void {

		$eClient = $this->createClient(isOfficial: FALSE);

		try {
			$this->persist($eClient);
			$this->assertTrue(FALSE, 'un jeton tiers sans structure ne s\'écrit pas');
		} catch(\Exception $e) {
			$this->assertTrue(str_contains($e->getMessage(), 'no reference'), 'refusé faute de structure');
		}

		$this->assertEquals(0, AccessToken::model()->whereClient($eClient)->count());

	}

	public function testOfficialIgnoresPendingReference(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		AccessTokenRepositoryLib::setPendingReference(999203);

		$tokenId = $this->persist($eClient);

		$this->assertEquals(NULL, AccessToken::model()->select('reference')->whereTokenId($tokenId)->get()['reference'], 'une référence restée en attente n\'entre pas dans le jeton officiel');

	}

	public function testCountReferencesByScopeCountsPeople(): void {

		$eClient = $this->createClient(isOfficial: TRUE);

		$this->connect($eClient, $this->eUser);
		$this->connect($eClient, $this->eUser);
		$this->connect($eClient, $this->eUserOther);

		$properties = Client::getSelection();
		$properties['cScope'] = ClientScopeLib::delegateByClient();

		$this->assertEquals(
			[self::SCOPE => 2],
			AccessTokenLib::countReferencesByScope(ClientLib::getById($eClient['id'], $properties)),
			'deux personnes, l\'une sur deux appareils'
		);

	}

	public function testOfficialClientCannotBeUpdated(): void {

		$this->assertFalse($this->createClient(isOfficial: TRUE)->acceptUpdate(), 'l\'application officielle garde les accès que pose son script');
		$this->assertTrue($this->createClient(isOfficial: FALSE)->acceptUpdate(), 'une application tierce se modifie toujours');

	}

	public function testRefusalHasMessage(): void {

		$this->assertEquals("Ce nom est trop long", AlertUi::getError('AccessToken::name.check', []));

	}

	/**
	 * Le jeton écrit comme league l'écrit à la délivrance, sans passer par l'échange : les cas qui l'appellent
	 * éprouvent la règle d'écriture du relais, que la page ne permet pas d'isoler.
	 */
	private function persist(Client $eClient): string {

		$repository = new AccessTokenRepositoryLib();

		$token = $repository->getNewToken(new ClientRepositoryLib()->getClientEntity($eClient['clientId']), [], (string)$this->eUser['id']);
		$token->setIdentifier(bin2hex(random_bytes(40)));
		$token->setExpiryDateTime(new \DateTimeImmutable('@'.\Clock::machine())->add(new \DateInterval('PT1H')));

		$repository->persistNewAccessToken($token);

		return $token->getIdentifier();

	}

}
?>
