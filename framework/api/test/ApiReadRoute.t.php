<?php
namespace api;

/**
 * `\ApiRoute::readRoute()` : la lecture d'une route GET de l'API sous un jeton, pour un appelant qui sert déjà la
 * requête de ce jeton (le serveur MCP). Elle juge le jeton comme `run()`, le scope de la route, et ne cherche la route
 * que parmi les GET, quelle que soit la méthode de la requête servie.
 *
 * Chaque lecture d'une route résolue laisse sa ligne de journal, close sur toute sortie, sans le corps d'une lecture
 * réussie.
 *
 * Le jeton est celui d'une application tierce, porté par un administrateur de F1 : la personne agit sous ses
 * droits, ramenés aux scopes du jeton (`ApiData::getUserActing()`).
 *
 * Lancement : dev/test package=api file=ApiReadRoute
 */
class ApiReadRouteTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new AccessTokenModel();
	}

	private array $files = [];

	public function tearDown(): void {

		foreach($this->files as $path) {
			if(is_file($path)) {
				unlink($path);
			}
		}

		$this->files = [];

		parent::tearDown();

		\user\ConnectionLib::unrestrict();

	}

	public function testReadsUnderAPostRequest(): void {

		$output = $this->readRoute('me', []);

		$this->assertEquals($this->eStructure['id'], $output['id'], 'la structure du jeton, sous une requête POST');

		$output = $this->readRoute('seriesList', ['limit' => '1']);

		$this->assertTrue(array_key_exists('count', $output) and array_key_exists('list', $output), 'une liste');

	}

	public function testRefusals(): void {

		// [route, arguments, scopes, code]
		$cases = [
			'route d\'écriture seule' => ['series', [], NULL, 'method_not_allowed'],
			'route inconnue' => ['nothing', [], NULL, 'unknown_route'],
			'scope absent' => ['seriesList', [], ['general.structure:read'], 'scope_not_allowed'],
			'argument refusé' => ['taskList', ['plannedWeek' => 'cette semaine'], NULL, NULL],
			'route qui rend un PDF' => ['invoice/{id}/download', ['id' => (string)$this->createInvoicePdf()['id']], NULL, 'route_not_allowed'],
		];

		foreach($cases as $case => [$route, $query, $scopes, $code]) {

			try {
				$this->readRoute($route, $query, $scopes);
				$this->assertTrue(FALSE, $case.' est refusé');
			} catch(\ResourceApiException) {
				$this->assertEquals(NULL, $code, $case.' est refusé par la ressource');
			} catch(\ApiException $e) {
				$this->assertEquals($code, $e->getCode(), $case);
			}

		}

	}

	/**
	 * La ligne nomme la route lue et sa query, sous la méthode GET, et non la requête POST servie ; une lecture réussie
	 * ne garde pas son corps.
	 */
	public function testSuccessIsLogged(): void {

		$idBefore = $this->getLastLogId();

		$this->readRoute('seriesList', ['limit' => '1']);

		$cLog = $this->getLogsAfter($idBefore);

		$this->assertEquals(1, $cLog->count(), 'une ligne par lecture');

		$eLog = $cLog->first();

		$this->assertEquals(
			['get', '/'.self::VERSION.'/seriesList?limit=1', 'seriesList', Log::SUCCESS, 200, NULL, $this->eStructure['id']],
			[$eLog['requestMethod'], $eLog['requestUrl'], $eLog['route'], $eLog['status'], $eLog['responseStatusCode'], $eLog['responseBody'], $eLog['reference']]
		);

		$this->assertTrue(\ApiRoute::getLog()->empty(), 'le journal de la lecture ne survit pas à la lecture');

	}

	/**
	 * Un refus clôt sa ligne avec le corps d'erreur que l'appelant reçoit, y compris la route qui rend un fichier, refusée
	 * après s'être jouée. Une route inconnue se refuse avant la ligne : les routes lues sont celles que l'appelant déclare.
	 */
	public function testRefusalsAreLogged(): void {

		// [route, arguments, scopes, statut, code, adresse]
		$cases = [
			'scope absent' => ['seriesList', [], ['general.structure:read'], 403, 'scope_not_allowed', '/'.self::VERSION.'/seriesList'],
			'argument refusé, encodé dans l\'adresse' => ['taskList', ['plannedWeek' => 'a&b=1'], NULL, 400, NULL, '/'.self::VERSION.'/taskList?plannedWeek=a%26b%3D1'],
		];

		$eInvoice = $this->createInvoicePdf();
		$cases['route qui rend un PDF'] = ['invoice/{id}/download', ['id' => (string)$eInvoice['id']], NULL, 403, 'route_not_allowed', '/'.self::VERSION.'/invoice/'.$eInvoice['id'].'/download'];

		foreach($cases as $case => [$route, $query, $scopes, $statusCode, $code, $requestUrl]) {

			$idBefore = $this->getLastLogId();

			try {
				$this->readRoute($route, $query, $scopes);
				$this->assertTrue(FALSE, $case.' est refusé');
			} catch(\ApiException) {
			}

			$eLog = $this->getLogsAfter($idBefore)->first() ?? new Log();

			$this->assertEquals([Log::ERROR, $statusCode, $requestUrl], [$eLog['status'] ?? NULL, $eLog['responseStatusCode'] ?? NULL, $eLog['requestUrl'] ?? NULL], $case);
			$this->assertTrue(is_array($eLog['responseBody'] ?? NULL) and $eLog['responseBody'] !== [], $case.' garde le corps d\'erreur');

			if($code !== NULL) {
				$this->assertEquals($code, $eLog['responseBody'][0]['code'] ?? NULL, $case);
			}

		}

		$idBefore = $this->getLastLogId();

		try {
			$this->readRoute('nothing', []);
		} catch(\ApiException) {
		}

		$this->assertEquals(0, $this->getLogsAfter($idBefore)->count(), 'une route inconnue ne laisse pas de ligne');

	}

	/**
	 * Le contrôle entier du jeton, comme `run()` : un porteur qui n'administre plus la structure est refusé.
	 */
	public function testAuthorizedIsReplayed(): void {

		$eAccessToken = $this->getAccessToken();
		$eAccessToken['user'] = new \user\User();

		try {
			\ApiRoute::readRoute(self::VERSION, 'me', [], $eAccessToken, ApiSetting::PERSONAL_SCOPE_NAMES);
			$this->assertTrue(FALSE, 'un porteur sans adhésion est refusé');
		} catch(\ApiException $e) {
			$this->assertEquals('user_not_allowed', $e->getCode());
		}

	}

	/**
	 * Un appel englobant sous `run()` retrouve son jeton et son journal après la lecture, qu'elle rende ou qu'elle refuse.
	 */
	public function testEnclosingTokenIsKept(): void {

		$property = new \ReflectionProperty(\ApiRoute::class, 'eAccessToken');
		$previous = $property->isInitialized() ? $property->getValue() : NULL;

		$propertyLog = new \ReflectionProperty(\ApiRoute::class, 'eLog');
		$previousLog = $propertyLog->isInitialized() ? $propertyLog->getValue() : NULL;

		$eAccessTokenEnclosing = new AccessToken(['id' => 1]);
		$property->setValue(NULL, $eAccessTokenEnclosing);

		$eLogEnclosing = new Log(['id' => 1]);
		$propertyLog->setValue(NULL, $eLogEnclosing);

		try {

			$this->readRoute('me', []);
			$this->assertTrue(\ApiRoute::getAccessToken() === $eAccessTokenEnclosing and \ApiRoute::getLog() === $eLogEnclosing, 'après une lecture');

			try {
				$this->readRoute('seriesList', [], ['general.structure:read']);
			} catch(\ApiException) {
			}

			$this->assertTrue(\ApiRoute::getAccessToken() === $eAccessTokenEnclosing and \ApiRoute::getLog() === $eLogEnclosing, 'après un refus');

		} finally {
			$property->setValue(NULL, $previous ?? new AccessToken());
			$propertyLog->setValue(NULL, $previousLog ?? new Log());
		}

	}

	/**
	 * Une facture de la structure du jeton et son PDF, un fichier écrit dans le stockage sous un nom tiré au hasard,
	 * retiré en tearDown(), comme `selling\InvoiceDownloadCollectionTest`.
	 */
	private function createInvoicePdf(): \selling\Invoice {

		$ePdfContent = new \selling\PdfContent([
			'hash' => substr(bin2hex(random_bytes(10)), 0, 19).'f', // la dernière lettre dit l'extension (`MediaUi::getExtension()`)
		]);

		\selling\PdfContent::model()->insert($ePdfContent);

		$path = \storage\DriverLib::directory().'/'.new \media\PdfContentUi()->getBasenameByHash($ePdfContent['hash']);
		file_put_contents($path, '%PDF-1.4 '.$ePdfContent['hash']);

		$this->files[] = $path;

		// Insertion directe : seul compte le PDF que la route lit, la facture et son client n'en sont que le support
		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'groups' => [],
			'invoiceCountry' => new \user\Country(['id' => \user\UserSetting::FR]),
			'deliveryCountry' => new \user\Country(['id' => \user\UserSetting::FR]),
		]);

		\selling\Customer::model()->insert($eCustomer);

		$eInvoice = new \selling\Invoice([
			'customer' => $eCustomer,
			'structure' => $this->eStructure,
			'number' => 'FA9001',
			'sales' => [],
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatByRate' => [],
			'vat' => 0.0,
			'priceExcludingVat' => 0.0,
			'priceIncludingVat' => 0.0,
			'netPriceIncludingVat' => 0.0,
			'date' => \Clock::date(),
			'content' => $ePdfContent,
			'status' => \selling\Invoice::GENERATED,
		]);

		\selling\Invoice::model()->insert($eInvoice);

		return $eInvoice;

	}

	private function getLastLogId(): int {
		return (int)Log::model()->getValue(new \Sql('MAX(id)', 'int'));
	}

	private function getLogsAfter(int $id): \Collection {

		return Log::model()
			->select('requestMethod', 'requestUrl', 'route', 'status', 'responseStatusCode', 'responseBody', 'reference')
			->whereReference($this->eStructure['id'])
			->whereId('>', $id)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	private function getAccessToken(): AccessToken {

		$eAccessToken = $this->getDevAccessToken($this->eStructure['id']);
		$eAccessToken['client'] = new Client(['isOfficial' => FALSE, 'isPersonal' => FALSE]);

		return $eAccessToken;

	}

	private function readRoute(string $route, array $query, ?array $scopes = NULL): array {

		$routeProperty = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethod = $routeProperty->getValue();
		$routeProperty->setValue(NULL, 'POST');

		try {
			return \ApiRoute::readRoute(self::VERSION, $route, $query, $this->getAccessToken(), $scopes ?? ScopeLib::getNamesWithRead(ApiSetting::PERSONAL_SCOPE_NAMES));
		} finally {
			$routeProperty->setValue(NULL, $requestMethod);
		}

	}

}
?>
