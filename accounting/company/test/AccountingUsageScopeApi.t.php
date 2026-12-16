<?php
namespace company;

/**
 * Les sept usages de accounting (`entries`, `bank`, `cash`, `invoicing`, `asset`, `vat` et `proof`) :
 * chacun lit ses ressources et rien d'autre de la comptabilité, et le scope du domaine continue de les
 * ouvrir toutes.
 *
 * La clé de dev porte d'ordinaire tous les scopes personnels : `ApiSetting::$devScopes` la limite le
 * temps d'une méthode, et `tearDown()` la rend. Chaque refus est précédé d'un cas accepté sur la même
 * clé, pour qu'un 403 ne dise pas seulement que tout est refusé.
 *
 * Lancement : dev/test package=company file=AccountingUsageScopeApi
 */
class AccountingUsageScopeApiTest extends \dev\ApiTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	/**
	 * Par usage, ses classes d'API, ses lectures, et une route de création, appelée au corps vide : un
	 * 400 dit que le contrôle du scope est passé, sans rien écrire. Les factures électroniques et la TVA
	 * n'ont aucune route d'écriture.
	 */
	const USAGES = [
		'entries' => [
			'classes' => [
				'account\Account_0_1betaApi', 'journal\JournalCode_0_1betaApi', 'journal\Pattern_0_1betaApi', 'journal\Operation_0_1betaApi',
				'thirdParty\ThirdParty_0_1betaApi', 'financialYear\FinancialYear_0_1betaApi',
			],
			'reads' => ['journalCodeList', 'patternList', 'operationList', 'thirdPartyList', 'financialYearList'],
			'create' => 'journalCode',
		],
		'bank' => [
			'classes' => ['bank\BankAccount_0_1betaApi', 'bank\Cashflow_0_1betaApi', 'bank\Reconciliation_0_1betaApi'],
			'reads' => ['bankAccountList', 'cashflowList'],
			'create' => 'bankAccount',
		],
		'cash' => [
			'classes' => ['cash\Register_0_1betaApi', 'cash\Cash_0_1betaApi'],
			'reads' => ['registerList', 'cashList'],
			'create' => 'register',
		],
		'invoicing' => [
			'classes' => ['invoicing\Invoicing_0_1betaApi', 'invoicing\Line_0_1betaApi', 'invoicing\Event_0_1betaApi'],
			'reads' => ['invoicingList'],
			'create' => NULL,
		],
		'asset' => [
			'classes' => [
				'asset\Asset_0_1betaApi', 'asset\Allocation_0_1betaApi', 'asset\Amortization_0_1betaApi', 'asset\Depreciation_0_1betaApi', 'asset\Revision_0_1betaApi',
			],
			'reads' => ['assetList'],
			'create' => 'asset',
		],
		'vat' => [
			'classes' => ['vat\Declaration_0_1betaApi'],
			'reads' => ['vatDeclarationList'],
			'create' => NULL,
		],
		'proof' => [
			'classes' => ['proof\Proof_0_1betaApi'],
			'reads' => ['proofList'],
			'create' => 'proof',
		],
	];

	/**
	 * Les lectures qui répondent autre chose que 200 une fois le scope passé : la structure du décor
	 * n'a pas de plateforme agréée, et la liste des factures électroniques le dit après le contrôle.
	 */
	const READ_STATUS = [
		'invoicingList' => 412,
	];

	protected function getTransactionModel(): \ModuleModel {
		return new \journal\JournalCodeModel();
	}

	public function tearDown(): void {

		\api\ApiSetting::$devScopes = NULL;

		parent::tearDown();

	}

	private function assertRead(array $response, string $route, string $case): void {

		$this->assertEquals(self::READ_STATUS[$route] ?? 200, $response['status'], $case.', '.$route.' : '.json_encode($response['body']));

	}

	private function assertRefused(array $response, string $case): void {

		$this->assertEquals(403, $response['status'], $case);
		$this->assertEquals('scope_not_allowed', $response['body'][0]['code'] ?? NULL, $case.' ('.json_encode($response['body']).')');

	}

	/**
	 * `accounting.<usage>:read` lit chacune de ses routes, et reçoit 403 `scope_not_allowed` sur une
	 * lecture de chacun des autres usages.
	 */
	public function testUsageReadReadsOnlyItsUsage(): void {

		foreach(self::USAGES as $usage => $definition) {

			\api\ApiSetting::$devScopes = ['accounting.'.$usage.':read'];

			foreach($definition['reads'] as $route) {
				$this->assertRead($this->callApi('GET', $route), $route, 'accounting.'.$usage.':read');
			}

			foreach(self::USAGES as $usageOther => $definitionOther) {

				if($usageOther === $usage) {
					continue;
				}

				$this->assertRefused($this->callApi('GET', $definitionOther['reads'][0]), 'accounting.'.$usage.':read, GET '.$definitionOther['reads'][0]);

			}

		}

	}

	/**
	 * `accounting.<usage>:read` et `:write` passent le contrôle d'une création de l'usage, et reçoivent
	 * 403 sur la création de chacun des autres.
	 */
	public function testUsageWriteWritesOnlyItsUsage(): void {

		$creates = array_filter(array_column(self::USAGES, 'create', NULL));

		foreach(self::USAGES as $usage => $definition) {

			if($definition['create'] === NULL) {
				continue;
			}

			\api\ApiSetting::$devScopes = ['accounting.'.$usage.':read', 'accounting.'.$usage.':write'];

			$response = $this->callApi('POST', $definition['create'], body: []);
			$this->assertEquals(400, $response['status'], 'accounting.'.$usage.':write passe le contrôle de POST '.$definition['create'].' : '.json_encode($response['body']));

			foreach(array_diff($creates, [$definition['create']]) as $createOther) {
				$this->assertRefused($this->callApi('POST', $createOther, body: []), 'accounting.'.$usage.':write, POST '.$createOther);
			}

		}

	}

	/**
	 * Le scope du domaine rend sur chaque lecture le même corps que le scope d'usage, et passe le contrôle
	 * des créations : une clé personnelle et un jeton émis avant les usages n'y perdent rien. Une ligne par
	 * liste est exigée là où le décor en porte, pour que la comparaison ne porte pas sur des listes vides.
	 */
	public function testDomainScopeStillOpensEveryUsage(): void {

		$filled = ['journalCodeList', 'financialYearList'];

		foreach(self::USAGES as $usage => $definition) {

			foreach($definition['reads'] as $route) {

				\api\ApiSetting::$devScopes = ['accounting:read'];
				$domain = $this->callApi('GET', $route);

				\api\ApiSetting::$devScopes = ['accounting.'.$usage.':read'];
				$scoped = $this->callApi('GET', $route);

				$this->assertRead($domain, $route, 'accounting:read');
				$this->assertEquals(json_encode($scoped['body']), json_encode($domain['body']), 'accounting:read et accounting.'.$usage.':read rendent le même corps sur '.$route);

				if(in_array($route, $filled, TRUE)) {
					$this->assertTrue(($domain['body']['count'] ?? 0) > 0, 'la liste comparée '.$route.' n\'est pas vide');
				}

			}

			if($definition['create'] === NULL) {
				continue;
			}

			\api\ApiSetting::$devScopes = ['accounting:read', 'accounting:write'];

			$response = $this->callApi('POST', $definition['create'], body: []);
			$this->assertEquals(400, $response['status'], 'accounting:write passe le contrôle de POST '.$definition['create'].' : '.json_encode($response['body']));

		}

	}

	/**
	 * Toute route d'une ressource de accounting demande `accounting.<scopeUsage de sa classe>:<mode>`, ce
	 * scope est proposé (`ApiSetting::OAUTH_SCOPE_NAMES`, ou `PERSONAL_SCOPE_NAMES` pour les justificatifs),
	 * et aucune route n'écrit sous un usage en lecture seule. Lu sur les classes exposées et sur les routes
	 * déclarées, pour qu'une ressource ou une route ajoutée sans usage se voie.
	 */
	public function testRoutesInventory(): void {

		$classesByUsage = [];
		$withoutUsage = [];

		foreach(\dev\ApiDocLib::getExposedModules() as $module) {

			$class = $module.'_0_1betaApi';
			$properties = new \ReflectionClass($class)->getDefaultProperties();

			if($properties['scopeName'] !== 'accounting') {
				continue;
			}

			if($properties['scopeUsage'] === '') {
				$withoutUsage[] = $class;
			} else {
				$classesByUsage[$properties['scopeUsage']][] = $class;
			}

		}

		$this->assertEquals([], $withoutUsage, 'ressource de accounting sans usage');

		foreach(self::USAGES as $usage => $definition) {

			$classes = $definition['classes'];
			sort($classes);

			$found = $classesByUsage[$usage] ?? [];
			sort($found);

			$this->assertEquals($classes, $found, 'les ressources de accounting.'.$usage);

		}

		$this->assertEquals([], array_diff(array_keys($classesByUsage), array_keys(self::USAGES)), 'usage de accounting que ce test ne connaît pas');

		$property = new \ReflectionProperty(\Api::class, 'routes');
		$routes = $property->getValue();

		try {

			foreach(\dev\ApiDocLib::getExposedModules() as $module) {
				\ApiRoute::expose($module);
			}

			$declared = $property->getValue();

		} finally {
			$property->setValue(NULL, $routes);
		}

		$names = [...\api\ApiSetting::PERSONAL_SCOPE_NAMES, ...\api\ApiSetting::OAUTH_SCOPE_NAMES];

		$wrong = [];
		$missing = [];
		$count = 0;

		foreach($declared as $requestMethod => $routesForMethod) {

			foreach($routesForMethod as $route => $routeInfo) {

				$properties = new \ReflectionClass($routeInfo['class'])->getDefaultProperties();

				if($properties['scopeName'] !== 'accounting') {
					continue;
				}

				$count++;

				$mode = match($requestMethod) {
					'GET' => 'read',
					'POST', 'PUT', 'PATCH', 'DELETE' => 'write',
				};

				$scope = 'accounting.'.$properties['scopeUsage'].':'.$mode;

				if($routeInfo['scope'] !== $scope) {
					$wrong[] = $requestMethod.' '.$route.' '.$routeInfo['scope'].', attendu '.$scope;
				}

				if(in_array($scope, $names, TRUE) === FALSE) {
					$missing[] = $requestMethod.' '.$route.' '.$scope;
				}

			}

		}

		$this->assertTrue($count > 0, 'l\'inventaire trouve les routes de accounting');
		$this->assertEquals([], $wrong, 'route de accounting dont le scope ne suit pas l\'usage de sa classe');
		$this->assertEquals([], $missing, 'route de accounting dont le scope n\'est pas proposé, dont une écriture sous accounting.invoicing ou accounting.vat');

	}

}
?>
