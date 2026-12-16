<?php
namespace api;

require_once __DIR__.'/../../dev/test/GetAllHeadersPolyfill.php';

/**
 * Le décor commun des tests qui jouent les routes OAuth pour de vrai : la page d'autorisation, puis
 * `/api/oauth/token` et `/api/oauth/revoke`, appelées par `\Page::execute()` avec la requête que league lit
 * dans les superglobales (`ServerLib::getRequestFromGlobals()`).
 *
 * Les cas tournent sous une adresse de test (TEST-NET-3), pour que les refus comptés par `\user\ThrottleLib`
 * ne pèsent pas sur celle de la ligne de commande, et effacent ce compteur en entrant et en sortant : il vit
 * dans Redis, hors de la transaction.
 *
 * Abstraite, donc ignorée par `TestLib::run()`.
 */
abstract class OAuthTest extends \dev\TransactionTest {

	const IP = '203.0.113.81';

	const REDIRECT_URI = 'https://example.org/officiel/oauth';

	const SCOPE = 'general:read';

	private array $serverInitial;
	private array $cookieInitial;

	protected \user\User $eUser;
	protected \user\User $eUserOther;

	protected function getTransactionModel(): \ModuleModel {
		return new AccessTokenModel();
	}

	public function init(): void {

		if(\Cache::isDisabled()) {
			throw new \Exception('Le cache est désactivé, les refus par adresse ne peuvent pas se compter');
		}

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

	}

	public function setUp(): void {

		parent::setUp();

		$this->serverInitial = $_SERVER;
		$this->cookieInitial = $_COOKIE;

		$_SERVER['REMOTE_ADDR'] = self::IP;
		$_SERVER['HTTP_HOST'] = 'www.dev-ouvretaferme.org';
		$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
		unset($_SERVER['HTTP_AUTHORIZATION']);

		\user\ThrottleLib::clear('api-ip', self::IP);

		$this->eUser = $this->createUser('Alice');
		$this->eUserOther = $this->createUser('Bruno');

	}

	public function tearDown(): void {

		\user\ThrottleLib::clear('api-ip', self::IP);
		\user\ConnectionLib::setOnline(new \user\User());

		$_SERVER = $this->serverInitial;
		$_COOKIE = $this->cookieInitial;

		parent::tearDown();

	}

	private function createUser(string $firstName): \user\User {

		$eUser = new \user\User([
			'firstName' => $firstName,
			'lastName' => 'Décor',
			'email' => 'api-oauth-'.uniqid().'@example.org',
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
	 * Le client et son accès s'insèrent directement : le client officiel naît d'un script de configuration, et
	 * `ClientLib::create()` ne pose ni `isOfficial` ni un identifiant choisi.
	 */
	protected function createClient(bool $isOfficial, string $status = Client::ACTIVE): Client {

		$eClient = new Client([
			'clientId' => 'zzTest-oauth-'.bin2hex(random_bytes(8)),
			'name' => 'zzTest oauth',
			'redirectUris' => [self::REDIRECT_URI],
			'isConfidential' => FALSE,
			'isPersonal' => FALSE,
			'isOfficial' => $isOfficial,
			'status' => $status,
		]);

		Client::model()->insert($eClient);

		$cScope = ScopeLib::getByNames([self::SCOPE]);

		$eClientScope = new ClientScope([
			'client' => $eClient,
			'scope' => $cScope->first(),
		]);

		ClientScope::model()->insert($eClientScope);

		return $eClient;

	}

	/**
	 * La connexion entière, telle que l'application la mène : l'autorisation approuvée par la personne, puis
	 * l'échange du code. Rend la réponse de l'échange.
	 *
	 * @return array{status: int, body: array}
	 */
	protected function connect(Client $eClient, \user\User $eUser, array $tokenPost = []): array {

		$verifier = bin2hex(random_bytes(32));

		$code = $this->authorize($eClient, $eUser, $verifier);

		return $this->callToken([
			'grant_type' => 'authorization_code',
			'client_id' => $eClient['clientId'],
			'redirect_uri' => self::REDIRECT_URI,
			'code' => $code,
			'code_verifier' => $verifier,
		] + $tokenPost);

	}

	/**
	 * Le code que rend la page d'autorisation approuvée, lu sur l'adresse de retour.
	 */
	protected function authorize(Client $eClient, \user\User $eUser, string $verifier): string {

		$response = $this->getResponse($this->runPage('api/authorize', '/api/oauth/authorize', 'POST', $eUser, $this->getAuthorizeQuery($eClient, $verifier), ['approved' => '1']));

		$this->assertEquals(302, $response->getStatusCode(), 'l\'autorisation approuvée repart vers l\'application');

		parse_str((string)parse_url($response->getHeaderLine('Location'), PHP_URL_QUERY), $query);

		return $query['code'] ?? '';

	}

	protected function getAuthorizeQuery(Client $eClient, string $verifier): array {

		return [
			'response_type' => 'code',
			'client_id' => $eClient['clientId'],
			'redirect_uri' => self::REDIRECT_URI,
			'scope' => self::SCOPE,
			'state' => 'etat',
			'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, TRUE)), '+/', '-_'), '='),
			'code_challenge_method' => 'S256',
		];

	}

	/**
	 * @return array{status: int, body: array, headers: array}
	 */
	protected function callToken(array $post): array {
		return $this->call('/api/oauth/token', $post);
	}

	/**
	 * @return array{status: int, body: array, headers: array}
	 */
	protected function callRevoke(array $post): array {
		return $this->call('/api/oauth/revoke', $post);
	}

	private function call(string $route, array $post): array {

		$response = $this->getResponse($this->runPage('api/token', $route, 'POST', new \user\User(), [], $post));

		return [
			'status' => $response->getStatusCode(),
			'body' => json_decode((string)$response->getBody(), TRUE) ?? [],
			'headers' => $response->getHeaders(),
		];

	}

	protected function getResponse(\Action $action): \Psr\Http\Message\ResponseInterface {

		if($action instanceof PsrResponseAction === FALSE) {
			throw new \Exception('La page a levé '.get_class($action).' au lieu d\'une réponse OAuth');
		}

		return new \ReflectionProperty(PsrResponseAction::class, 'response')->getValue($action);

	}

	/**
	 * La page jouée comme le serveur la jouerait : méthode de la route, superglobales que league relit, et
	 * l'en-tête du corps posté, sans lequel league ne lit pas `$_POST`.
	 */
	protected function runPage(string $request, string $route, string $requestMethod, \user\User $eUser, array $get, array $post = []): \Action {

		\user\ConnectionLib::setOnline($eUser);

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, $requestMethod);

		[$getBefore, $postBefore, $requestBefore, $serverBefore] = [$_GET, $_POST, $_REQUEST, $_SERVER];
		$_GET = $get;
		$_POST = $post;
		$_REQUEST = $get + $post;
		$_SERVER['REQUEST_METHOD'] = $requestMethod;
		$_SERVER['REQUEST_URI'] = $route.($get === [] ? '' : '?'.http_build_query($get));
		$_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		try {
			\Page::execute([[$request, $route, [], NULL]], $data);
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_POST, $_REQUEST, $_SERVER] = [$getBefore, $postBefore, $requestBefore, $serverBefore];
			$method->setValue(NULL, $methodBefore);
		}

		throw new \Exception($request.':'.$route.' n\'a levé aucune action');

	}

	protected function getAccessTokenByJwt(string $jwt): AccessToken {

		$eAccessToken = AccessTokenLib::getFromSignedString($jwt);

		if($eAccessToken->notEmpty()) {
			$eAccessToken = AccessToken::model()
				->select(AccessToken::getSelection())
				->whereId($eAccessToken['id'])
				->get();
		}

		return $eAccessToken;

	}

}
?>
