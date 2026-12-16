<?php
namespace api;

/**
 * `/api/oauth/token` et `/api/oauth/revoke` répondent dans un processus où rien de l'API n'est encore chargé, comme
 * une requête du web. Les autres tests de l'API ont déjà chargé league et `ServerLib` quand ils appellent ces routes,
 * et un refus levé avant le premier appel au serveur OAuth y passait, alors que le web rendait 500 à tout échange.
 * Chaque appel se joue donc dans un processus neuf.
 *
 * Les appels partent d'une adresse de test (TEST-NET-3) dont le compteur des refus (`ThrottleLib::acceptApi()`)
 * s'efface en entrant et en sortant : il vit dans Redis, partagé avec tout appel qui part de la même adresse.
 *
 * Lancement : dev/test package=api file=TokenRoute
 */
class TokenRouteTest extends \Test {

	const SECRET = 'secret-de-test';

	const IP = '203.0.113.82';

	public function init(): void {

		if(\Cache::isDisabled()) {
			throw new \Exception('Le cache est désactivé, les refus par adresse ne peuvent pas se compter');
		}

	}

	public function setUp(): void {

		parent::setUp();

		\user\ThrottleLib::clear('api-ip', self::IP);

	}

	public function tearDown(): void {

		\user\ThrottleLib::clear('api-ip', self::IP);

		parent::tearDown();

	}

	public function testTokenAnswersInAFreshProcess(): void {

		$this->assertEquals('api\PsrResponseAction 401 invalid_client', $this->runFresh('/api/oauth/token', [
			'grant_type' => 'authorization_code',
			'client_id' => 'zzTest-oauth-inconnu',
			'code' => 'x',
			'device_name' => 'Appareil',
		]), 'un échange de code');

		$this->assertEquals('api\PsrResponseAction 401 invalid_client', $this->runFresh('/api/oauth/token', [
			'grant_type' => 'refresh_token',
			'client_id' => 'zzTest-oauth-inconnu',
			'refresh_token' => 'x',
		]), 'un renouvellement');

		// Le nom ne se juge que pour un client connu, et celui des clés personnelles existe sur toute installation
		$this->assertEquals('api\PsrResponseAction 400 invalid_request', $this->runFresh('/api/oauth/token', [
			'grant_type' => 'authorization_code',
			'client_id' => ApiSetting::PERSONAL_CLIENT_ID,
			'code' => 'x',
			'device_name' => str_repeat('a', 400),
		]), 'un nom d\'appareil refusé avant tout appel au serveur OAuth');

	}

	public function testRevokeAnswersInAFreshProcess(): void {

		$this->assertEquals('api\PsrResponseAction 401 invalid_client', $this->runFresh('/api/oauth/revoke', [
			'client_id' => 'zzTest-oauth-inconnu',
			'token' => 'x',
		]), 'une application inconnue');

	}

	/**
	 * Ce qui compte dans le plafond des refus par adresse : un client inconnu ou un secret faux (`invalid_client`), et
	 * un code refusé (`invalid_grant`) une fois le client passé. Un client confidentiel sans secret se refuse par
	 * league avant toute vérification (`invalid_request`), et ne compte pas.
	 */
	public function testClientRefusalsCount(): void {

		[$eClientPublic, $eClientConfidential] = $this->createClients();

		try {

			$cases = [
				'un client inconnu, refusé sans secret à vérifier' => [[
					'client_id' => 'zzTest-oauth-inconnu',
				], 'api\PsrResponseAction 401 invalid_client', 1],
				'un client confidentiel et un secret faux, refusé par password_verify()' => [[
					'client_id' => $eClientConfidential['clientId'],
					'client_secret' => 'faux',
				], 'api\PsrResponseAction 401 invalid_client', 1],
				'un client confidentiel sans secret, refusé par league avant password_verify()' => [[
					'client_id' => $eClientConfidential['clientId'],
				], 'api\PsrResponseAction 400 invalid_request', 0],
				'un client confidentiel et son secret, qui passe et bute sur le code' => [[
					'client_id' => $eClientConfidential['clientId'],
					'client_secret' => self::SECRET,
				], 'api\PsrResponseAction 400 invalid_grant', 1],
				'un client public sans secret, qui passe et bute sur le code' => [[
					'client_id' => $eClientPublic['clientId'],
				], 'api\PsrResponseAction 400 invalid_grant', 1],
			];

			foreach($cases as $case => [$post, $expected, $counted]) {

				$before = \user\ThrottleLib::count('api-ip', self::IP);

				$this->assertEquals($expected, $this->runFresh('/api/oauth/token', $post + [
					'grant_type' => 'authorization_code',
					'code' => 'x',
					'device_name' => 'Appareil',
				]), $case);

				$this->assertEquals($before + $counted, \user\ThrottleLib::count('api-ip', self::IP), $case.', compté '.$counted.' fois');

			}

		} finally {
			$this->deleteClients($eClientPublic, $eClientConfidential);
		}

	}

	/**
	 * Une salve de secrets faux use le plafond de l'adresse, puis se refuse avant league, donc avant le
	 * `password_verify()` : le secret juste aussi, jusqu'à la fin de la fenêtre.
	 */
	public function testConfidentialSecretSalvoIsThrottled(): void {

		[$eClientPublic, $eClientConfidential] = $this->createClients();

		$post = [
			'grant_type' => 'authorization_code',
			'client_id' => $eClientConfidential['clientId'],
			'code' => 'x',
			'device_name' => 'Appareil',
		];

		try {

			$lines = explode("\n", $this->runFresh('/api/oauth/token', $post + ['client_secret' => 'faux'], \user\ThrottleLib::LIMIT_API_IP + 1));

			$this->assertEquals(array_fill(0, \user\ThrottleLib::LIMIT_API_IP, 'api\PsrResponseAction 401 invalid_client'), array_slice($lines, 0, \user\ThrottleLib::LIMIT_API_IP), 'chaque secret faux est vérifié et refusé jusqu\'au plafond');

			$refused = 'api\PsrResponseAction 429 rate_limit_authentication Retry-After '.\user\ThrottleLib::WINDOW_API;

			$this->assertEquals($refused, $lines[\user\ThrottleLib::LIMIT_API_IP], 'le suivant est refusé par le plafond');
			$this->assertEquals($refused, $this->runFresh('/api/oauth/token', $post + ['client_secret' => self::SECRET]), 'le secret juste aussi, sans être vérifié');
			$this->assertEquals(\user\ThrottleLib::LIMIT_API_IP, \user\ThrottleLib::count('api-ip', self::IP), 'un refus par le plafond ne compte pas');

		} finally {
			$this->deleteClients($eClientPublic, $eClientConfidential);
		}

	}

	/**
	 * Un client public et un client confidentiel, écrits hors de toute transaction pour que le processus neuf les
	 * lise.
	 *
	 * @return Client[]
	 */
	private function createClients(): array {
		return [$this->createClient(FALSE), $this->createClient(TRUE)];
	}

	// Insertion directe : `ClientLib::create()` ne pose pas d'identifiant choisi, et le décor veut exactement ces valeurs
	private function createClient(bool $isConfidential): Client {

		$eClient = new Client([
			'clientId' => 'zzTest-oauth-'.bin2hex(random_bytes(8)),
			'name' => 'zzTest oauth',
			'secret' => $isConfidential ? password_hash(self::SECRET, PASSWORD_DEFAULT) : NULL,
			'redirectUris' => ['https://example.org/oauth'],
			'isConfidential' => $isConfidential,
			'isPersonal' => FALSE,
			'isOfficial' => FALSE,
			'status' => Client::ACTIVE,
		]);

		Client::model()->insert($eClient);

		return $eClient;

	}

	// Suppression directe, comme l'insertion : aucun jeton ni accès n'a été écrit pour ces clients
	private function deleteClients(Client ...$eClients): void {

		foreach($eClients as $eClient) {
			Client::model()->delete($eClient);
		}

	}

	/**
	 * La classe de l'action levée, le statut, le code d'erreur et le délai `Retry-After` de la réponse, ou l'erreur
	 * qui l'a empêchée, une ligne par appel quand le même envoi se répète dans le même processus.
	 */
	private function runFresh(string $route, array $post, int $times = 1): string {

		$code = '
			new \ReflectionProperty(\Route::class, "requestMethod")->setValue(NULL, "POST");
			$_POST = $_REQUEST = json_decode('.var_export(json_encode($post), TRUE).', TRUE);
			$_GET = [];
			$_SERVER["REQUEST_METHOD"] = "POST";
			$_SERVER["REQUEST_URI"] = '.var_export($route, TRUE).';
			$_SERVER["CONTENT_TYPE"] = "application/x-www-form-urlencoded";
			$_SERVER["REMOTE_ADDR"] = '.var_export(self::IP, TRUE).';
			foreach(range(1, '.$times.') as $call) {
				try {
					\Page::execute([["api/token", '.var_export($route, TRUE).', [], NULL]], new \stdClass());
					echo "aucune action";
				} catch(\api\PsrResponseAction $action) {
					$response = new \ReflectionProperty($action, "response")->getValue($action);
					echo get_class($action), " ", $response->getStatusCode(), " ", json_decode((string)$response->getBody(), TRUE)["error"] ?? "";
					if($response->hasHeader("Retry-After")) {
						echo " Retry-After ", $response->getHeaderLine("Retry-After");
					}
				} catch(\Throwable $e) {
					echo get_class($e), " ", $e->getMessage();
				}
				echo "\n";
			}
		';

		$process = proc_open([PHP_BINARY, LIME_DIRECTORY.'/framework/lime.php', '-e', LIME_ENV, '-r', $code], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

		$output = stream_get_contents($pipes[1]);
		stream_get_contents($pipes[2]);

		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($process);

		return trim($output);

	}

}
?>
