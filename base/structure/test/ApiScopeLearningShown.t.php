<?php
namespace structure;

/**
 * Les autorisations des formations, « Contenu des formations » (`learning.course`) et « Dates et inscriptions »
 * (`learning.session`), ne vont qu'à la structure qui écrit des formations (`Structure::getApiScopesGranted()`,
 * décidé le 2026-12-13) : l'écran de consentement ne les montre pas à une autre, le code puis le jeton ne les
 * reçoivent pas, et la carte d'une application autorisée avant ne les affiche plus. Le réseau qui a les formations
 * garde les trois.
 *
 * La page d'autorisation se joue pour de vrai (`\api\OAuthTest`), avec le résolveur de `main/Lime.s.php` : F1, ferme
 * du décor qui a l'API par son offre, sous son auteur, et G4, réseau du décor qui a les formations, sous son
 * administrateur. L'application est une application de l'équipe qui porte les trois scopes du connecteur MCP lus ici.
 *
 * Lancement : dev/test package=structure file=ApiScopeLearningShown
 */
class ApiScopeLearningShownTest extends \api\OAuthTest {

	const EMAIL_GROUP_ADMIN = 'decor.c.admin@example.org';

	const SCOPES = ['production.crops:read', 'learning.course:read', 'learning.session:read'];

	private Structure $eStructureFarm;
	private Structure $eStructureNetwork;
	private \user\User $eUserFarm;
	private \user\User $eUserNetwork;

	public function init(): void {

		parent::init();

		$this->eStructureFarm = StructureLib::getById(FixtureLib::F1);
		$this->eStructureNetwork = StructureLib::getById(FixtureLib::G4);
		$this->eUserFarm = \user\UserLib::getByEmail(FixtureLib::AUTHOR);
		$this->eUserNetwork = \user\UserLib::getByEmail(self::EMAIL_GROUP_ADMIN);

	}

	private function assertDecor(): bool {

		return (
			$this->assertDecorPresent(MemberLib::isAdmin($this->eUserFarm, $this->eStructureFarm), 'l\'auteur du décor administre F1') and
			$this->assertDecorPresent($this->eStructureFarm->acceptFeature(Structure::FEATURE_API), 'F1 a l\'API par l\'offre du décor') and
			$this->assertDecorPresent($this->eStructureFarm->acceptLearning() === FALSE, 'F1 n\'écrit pas de formations') and
			$this->assertDecorPresent(MemberLib::isAdmin($this->eUserNetwork, $this->eStructureNetwork), self::EMAIL_GROUP_ADMIN.' administre G4') and
			$this->assertDecorPresent($this->eStructureNetwork->acceptFeature(Structure::FEATURE_API), 'G4 a l\'API') and
			$this->assertDecorPresent($this->eStructureNetwork->acceptLearning(), 'G4 écrit des formations')
		);

	}

	/**
	 * Hors build() : le client et ses accès s'insèrent comme dans `\api\OAuthTest::createClient()`, les trois scopes
	 * étant ceux que l'admin de l'API accorderait.
	 */
	private function createLearningClient(): \api\Client {

		$eClient = new \api\Client([
			'clientId' => 'zzTest-learning-'.bin2hex(random_bytes(8)),
			'name' => 'zzTest formations',
			'redirectUris' => [self::REDIRECT_URI],
			'isConfidential' => FALSE,
			'isPersonal' => FALSE,
			'isOfficial' => FALSE,
			'status' => \api\Client::ACTIVE,
		]);

		\api\Client::model()->insert($eClient);

		foreach(\api\ScopeLib::getByNames(self::SCOPES) as $eScope) {
			$eClientScope = new \api\ClientScope(['client' => $eClient, 'scope' => $eScope]);
			\api\ClientScope::model()->insert($eClientScope);
		}

		return $eClient;

	}

	private function getQuery(\api\Client $eClient, Structure $eStructure, string $verifier): array {
		return ['scope' => implode(' ', self::SCOPES), 'structure' => $eStructure['id']] + $this->getAuthorizeQuery($eClient, $verifier);
	}

	/**
	 * Les scopes que montre l'écran de consentement, et les scopes de domaine que la structure ne peut pas recevoir,
	 * que la phrase des domaines non demandés ne dit pas refusés.
	 *
	 * @return array{0: string[], 1: string[]}
	 */
	private function getShown(\api\Client $eClient, Structure $eStructure, \user\User $eUser): array {

		$action = $this->runPage('api/authorize', '/api/oauth/authorize', 'GET', $eUser, $this->getQuery($eClient, $eStructure, bin2hex(random_bytes(32))));

		$this->assertTrue($action instanceof \ViewAction, 'l\'écran de consentement s\'affiche');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return [
			$data->scopeNamesShown,
			$data->scopeNamesClosed,
		];

	}

	/**
	 * Les scopes du code émis au consentement, puis ceux du jeton échangé contre lui.
	 *
	 * @return array{0: string[], 1: string[]}
	 */
	private function getGranted(\api\Client $eClient, Structure $eStructure, \user\User $eUser): array {

		$verifier = bin2hex(random_bytes(32));

		$response = $this->getResponse($this->runPage('api/authorize', '/api/oauth/authorize', 'POST', $eUser, $this->getQuery($eClient, $eStructure, $verifier), ['approved' => '1']));
		$this->assertEquals(302, $response->getStatusCode(), 'le code repart vers l\'application');

		parse_str((string)parse_url($response->getHeaderLine('Location'), PHP_URL_QUERY), $query);

		$eAuthCode = \api\AuthCode::model()
			->select(['scopes', 'reference'])
			->whereClient($eClient)
			->get();

		$this->assertEquals($eStructure['id'], $eAuthCode['reference'], 'le code est celui de la structure choisie');

		$token = $this->callToken([
			'grant_type' => 'authorization_code',
			'client_id' => $eClient['clientId'],
			'redirect_uri' => self::REDIRECT_URI,
			'code' => $query['code'] ?? '',
			'code_verifier' => $verifier,
		]);

		$this->assertEquals(200, $token['status'], 'le code s\'échange');

		return [$eAuthCode['scopes'], $this->getAccessTokenByJwt($token['body']['access_token'] ?? '')['scopes']];

	}

	public function testFarmDoesNotSeeLearning(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$eClient = $this->createLearningClient();

		[$shown, $closed] = $this->getShown($eClient, $this->eStructureFarm, $this->eUserFarm);

		$this->assertEquals(['production.crops:read'], $shown, 'la ferme ne voit que les cultures');
		$this->assertEquals(['learning:read', 'learning:write'], $closed, 'et les formations ne se disent pas refusées : elle n\'en a pas');

		[$code, $token] = $this->getGranted($eClient, $this->eStructureFarm, $this->eUserFarm);

		$this->assertEquals(['production.crops:read'], $code, 'le code ne reçoit que ce que l\'écran a montré');
		$this->assertEquals(['production.crops:read'], $token, 'le jeton non plus');

	}

	public function testNetworkSeesLearning(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$eClient = $this->createLearningClient();

		[$shown, $closed] = $this->getShown($eClient, $this->eStructureNetwork, $this->eUserNetwork);

		$this->assertEquals(self::SCOPES, $shown, 'le réseau voit les trois');
		$this->assertEquals([], $closed, 'aucun domaine ne lui est fermé');

		[$code, $token] = $this->getGranted($eClient, $this->eStructureNetwork, $this->eUserNetwork);

		$this->assertEquals(self::SCOPES, $code, 'le code les reçoit');
		$this->assertEquals(self::SCOPES, $token, 'le jeton aussi');

	}

	/**
	 * Une application autorisée sur la ferme avant la porte garde ses scopes dans son jeton, que la carte ne montre
	 * plus ; `writesProofs()` relit toujours les scopes du jeton.
	 */
	public function testFarmCardHidesLearningOfAnOlderToken(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$eClient = $this->createLearningClient();

		// Hors de la page : le jeton d'avant le lot, que le consentement d'aujourd'hui n'émettrait plus
		$eAccessToken = new \api\AccessToken([
			'tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0'),
			'client' => $eClient,
			'user' => $this->eUserFarm,
			'reference' => $this->eStructureFarm['id'],
			'scopes' => self::SCOPES,
			'expiryDateTime' => '2030-01-01 00:00:00',
			'revoked' => FALSE,
		]);

		\api\AccessToken::model()->insert($eAccessToken);

		\user\ConnectionLib::setOnline($this->eUserFarm);
		StructureLib::connectDatabase($this->eStructureFarm, migrate: FALSE);

		$data = new \stdClass();
		$data->eStructure = $this->eStructureFarm;
		$data->apiClosed = FALSE;

		$cAccessToken = \api\AccessTokenLib::getByReference($this->eStructureFarm['id']);
		$cAccessTokenApplication = \api\AccessTokenLib::getApplicationsByReference($this->eStructureFarm['id']);

		// Dans l'ordre de la page des clés (`apiKey.p.php`), `isOpen()` posant les abonnements que `fillManage()` lit
		$this->assertTrue(ApiKeyLib::isOpen($data, $cAccessToken, $cAccessTokenApplication), 'la page des clés de F1 s\'ouvre');

		ApiKeyLib::fillManage($data, $cAccessToken, $cAccessTokenApplication);

		$eAccessTokenCard = $data->cAccessTokenApplication->find(fn(\api\AccessToken $e) => $e['client']->is($eClient))->first();

		if($this->assertDecorPresent($eAccessTokenCard !== NULL, 'l\'application insérée est sur la page') === FALSE) {
			return;
		}

		$this->assertEquals(['production.crops' => 'read'], $eAccessTokenCard['accesses'], 'la carte ne montre que les cultures');
		$this->assertEquals(self::SCOPES, $eAccessTokenCard['scopes'], 'le jeton garde ses scopes');

	}

	public function testGrantedRule(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$names = ['general:read', 'learning:read', 'learning.course:write', 'learning.session:read', 'accounting:read'];

		$this->assertEquals(['general:read', 'accounting:read'], $this->eStructureFarm->getApiScopesGranted($names), 'la ferme perd le domaine et les usages des formations, et rien d\'autre');
		$this->assertEquals($names, $this->eStructureNetwork->getApiScopesGranted($names), 'le réseau les garde');

		$this->assertFalse($this->eStructureFarm->acceptApiScope('learning.course:read'), 'l\'appel refuse toujours les formations à la ferme');
		$this->assertTrue($this->eStructureNetwork->acceptApiScope('learning.course:read'), 'et les ouvre au réseau');

	}

}
?>
