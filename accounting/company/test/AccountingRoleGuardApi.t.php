<?php
namespace company;

/**
 * Une route d'écriture de la comptabilité refuse ce que sa page refuse au rôle de la personne. `ModuleApi` juge sur
 * l'élément le `can*` de chaque geste, ou celui que la route nomme (`validate:`, `addValidate:`) : le test vérifie que
 * ce droit est celui de la page, le `canWrite()` de l'élément pour ce que la page réserve à qui tient la comptabilité,
 * `Proof::canCreate()` pour le dépôt d'un justificatif, et `File::canCreate()` pour la page ajoutée à un dépôt de
 * l'API, que seul l'écran comptable ouvre.
 *
 * Aucun appel de bout en bout n'atteint ces refus aujourd'hui : `authorized()` ne sert une clé ou un jeton tiers qu'à
 * un administrateur, et le jeton de la caisse ne porte rien de la comptabilité. Le test lit donc la route lui-même,
 * comme `ApiRoute::run()` avant le callback, sous un jeton qui n'est pas une clé et que bornent les scopes de la
 * comptabilité. Une route à identifiant lit un élément de F1, et un identifiant absent rend 404 avant tout refus
 * (« 404 avant 403 », décidé le 2026-12-09). La personne du planning de F1 ne tient pas la comptabilité et dépose des
 * justificatifs ; le comptable et l'administrateur tiennent la comptabilité.
 *
 * Les trois listes classent par garde les routes d'écriture que `ApiAccountingWriteSentinelTest::WRITE_ROUTES` inventorie :
 * une route qui y entre se classe ici, ou le test rougit.
 *
 * Lancement : dev/test package=company file=AccountingRoleGuardApi
 */
class AccountingRoleGuardApiTest extends \dev\ApiTest {

	const EMAIL_PLANNING = 'decor.f1.planning@example.org';
	const EMAIL_ACCOUNTANT = 'decor.f1.comptable@example.org';

	/** Les routes que la page réserve à qui tient la comptabilité (`Structure::canManageAccounting()`). */
	const ROUTES_MANAGE = [
		'POST account', 'PUT account/{id}', 'DELETE account/{id}',
		'POST asset', 'PUT asset/{id}',
		'POST bankAccount', 'PUT bankAccount/{id}',
		'PUT cash/{id}', 'DELETE cash/{id}',
		'POST register', 'PUT register/{id}',
		'POST financialYear', 'PUT financialYear/{id}',
		'POST journalCode', 'PUT journalCode/{id}', 'DELETE journalCode/{id}',
		'POST pattern', 'PUT pattern/{id}', 'DELETE pattern/{id}',
		'POST thirdParty', 'PUT thirdParty/{id}', 'DELETE thirdParty/{id}',
	];

	/** Les routes que la page ouvre à qui dépose un justificatif (`Structure::canDepositProof()`). */
	const ROUTES_DEPOSIT = ['POST proof'];

	/** Les routes que la page ouvre à qui voit la comptabilité (`Structure::canObserveAccounting()`). */
	const ROUTES_OBSERVE = ['POST proof/{id}/file'];

	protected function getTransactionModel(): \ModuleModel {
		return new \journal\JournalCodeModel();
	}

	/** Le justificatif déposé par un cas laisse son fichier sur le disque, que l'annulation de la transaction ne défait pas. */
	public function setUp(): void {

		parent::setUp();

		\proof\StoredFileTest::record();

	}

	public function tearDown(): void {

		\proof\StoredFileTest::clear();
		\user\ConnectionLib::unrestrict();
		\structure\MemberLib::clearCache();

		parent::tearDown();

	}

	/** La description de la route `<méthode> <route>`. */
	private function getRouteInfo(string $key): array {

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());

		[$method, $route] = explode(' ', $key, 2);

		return new \ReflectionProperty(\Api::class, 'routes')->getValue()[$method][$route];

	}

	private function getUser(string $email): \user\User {

		return \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

	}

	/** La personne en ligne sous un jeton que bornent F1 et les scopes de la comptabilité, comme le pose `connect()`. */
	private function connectByToken(\user\User $eUser): void {

		$scopes = [];

		foreach([...\structure\RoleLib::ROLE_USAGES_ACCOUNTING, 'accounting.proof'] as $usage) {
			$scopes[] = $usage.':read';
			$scopes[] = $usage.':write';
		}

		\user\ConnectionLib::setOnline($eUser, byToken: TRUE);
		\user\ConnectionLib::restrictToken([$this->eStructure['id']], $scopes);
		\structure\MemberLib::clearCache();

	}

	/**
	 * Un élément de F1 par ressource qui a une route à identifiant, son identifiant rangé sous la classe de la
	 * ressource : la route lit l'élément avant de juger le geste. L'élément se pose dans la transaction du cas quand F1
	 * n'en a pas, et le justificatif est toujours un dépôt neuf de la clé, le seul auquel une page s'ajoute.
	 */
	private function getElements(): array {

		$elements = [];

		foreach(array_merge(self::ROUTES_MANAGE, self::ROUTES_DEPOSIT, self::ROUTES_OBSERVE) as $key) {

			$routeInfo = $this->getRouteInfo($key);

			if(
				$routeInfo['id'] === FALSE or
				array_key_exists($routeInfo['class'], $elements)
			) {
				continue;
			}

			if($routeInfo['class'] === \proof\Proof_0_1betaApi::class) {
				$elements[$routeInfo['class']] = $this->createProof();
				continue;
			}

			$data = $this->getData($routeInfo);

			$e = $data->api->getNewModel($data)
				->select('id')
				->sort(['id' => SORT_DESC])
				->get();

			$elements[$routeInfo['class']] = $e->notEmpty() ? $e['id'] : $this->createElement($routeInfo['class']);

		}

		return $elements;

	}

	/** L'identifiant d'un élément neuf de F1 pour la ressource `$class`. */
	private function createElement(string $class): int {

		return match($class) {
			\asset\Asset_0_1betaApi::class => $this->createAsset(),
			\bank\BankAccount_0_1betaApi::class => \bank\BankFixtureTest::createBankAccount()['id'],
			\cash\Register_0_1betaApi::class => $this->createRegister()['id'],
			\cash\Cash_0_1betaApi::class => $this->createRegister()['eCashInitial']['id'],
			\thirdParty\ThirdParty_0_1betaApi::class => $this->createThirdParty(),
			default => throw new \Exception('F1 n\'a aucun élément de '.$class.', que le test ne sait pas poser : sème le décor par structure/configure/fixtureAi write=1')
		};

	}

	/** Un justificatif déposé par la clé de F1, comme un intégrateur le dépose. */
	private function createProof(): int {

		$response = $this->callApi('POST', 'proof', body: [
			'fileName' => 'facture.pdf',
			'content' => base64_encode('%PDF-1.4'."\n".'% justificatif '.bin2hex(random_bytes(16))."\n".'%%EOF'),
		]);

		$this->assertEquals(201, $response['status'], 'prémisse : la clé dépose un justificatif');

		return $response['body']['id'] ?? 0;

	}

	private function createAsset(): int {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		$eAsset = new \asset\Asset([
			'accountNumber' => '215',
			'accountLabel' => \account\AccountLabelLib::pad('215'),
			'value' => 1000.0,
			'residualValue' => 0.0,
			'description' => 'Immobilisation du décor des droits',
			'economicMode' => \asset\Asset::LINEAR,
			'economicDuration' => 60,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 60,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'acquisitionDate' => $eFinancialYear['startDate'],
			'startDate' => $eFinancialYear['startDate'],
			'status' => \asset\Asset::ONGOING,
			'createdBy' => $this->getAdmin(),
		]);

		\asset\Asset::model()->insert($eAsset); // Sans build() : il contrôlerait les durées, les modes et le compte, ici fixés à des valeurs valides, le cas ne lisant que la garde de la route.

		return $eAsset['id'];

	}

	/** Un cahier ouvert par son solde initial, la première écriture que le cahier porte. */
	private function createRegister(): \cash\Register {

		$eMethod = new \payment\Method([
			'structure' => $this->eStructure,
			'fqn' => NULL,
			'name' => 'Mode de caisse du décor des droits '.uniqid(),
			'online' => FALSE,
			'status' => \payment\Method::ACTIVE,
		]);

		\payment\MethodLib::create($eMethod); // Sans build() : il demanderait un nom, ici unique, le cas ne lisant pas le mode.

		$eRegister = new \cash\Register([
			'paymentMethod' => $eMethod,
			'hasAccounts' => FALSE,
			'accountNumber' => NULL,
			'bankAccountNumber' => NULL,
		]);

		\cash\RegisterLib::create($eRegister); // Sans build() : il vérifierait que le mode est un mode de la structure sans cahier, ce qu'est un mode neuf.

		$eCash = new \cash\Cash([
			'register' => $eRegister,
			'date' => \cash\CashUi::getFirstDate(),
			'type' => \cash\Cash::CREDIT,
			'source' => \cash\Cash::INITIAL,
			'amountIncludingVat' => 100.0,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]);

		\cash\CashLib::create($eCash); // Sans build() : il vérifierait le type selon la source et le montant, ici cohérents.

		$eRegister['eCashInitial'] = $eCash;

		return $eRegister;

	}

	private function createThirdParty(): int {

		$eThirdParty = new \thirdParty\ThirdParty();

		$fw = new \FailWatch();

		$eThirdParty->build(\thirdParty\ThirdPartyLib::getPropertiesCreate(), ['name' => 'Tiers du décor des droits '.uniqid()]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers du décor refusé : '.json_encode($fw->get())));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty['id'];

	}

	/**
	 * Le refus que la route lève pour la personne en ligne, ou `NULL` si elle passe sa garde. Une route à identifiant
	 * lit l'élément de `$elements` que nomme sa ressource.
	 */
	private function getRefusal(array $routeInfo, array $elements): ?string {

		try {
			$this->loadInput($routeInfo, $routeInfo['id'] ? ['id' => $elements[$routeInfo['class']]] : []);
		} catch(\ApiException $e) {

			// Un élément introuvable n'a pas atteint la garde : il se rend, pour qu'un élément du cas mal posé ne passe pas
			// pour une route ouverte
			if(in_array($e->getCode(), ['user_not_allowed', 'not_found'], TRUE)) {
				return $e->getCode();
			}

		} catch(\Throwable) {
			// Tout autre refus vient après la garde : la route l'a passée
		}

		return NULL;

	}

	/**
	 * La lecture de la route, comme `ApiRoute::run()` la fait avant le callback : le `load()` de la ressource, où
	 * `ModuleApi` juge le geste d'une route à identifiant, puis le jugement d'une route sans identifiant.
	 */
	private function loadInput(array $routeInfo, array $query): void {

		$data = $this->getData($routeInfo, $query);

		\dev\ApiTestInput::set('{}');

		try {
			new \ReflectionMethod(\ApiRoute::class, 'loadInput')->invoke(NULL, $data, $routeInfo);
		} finally {
			\dev\ApiTestInput::restore();
		}

	}

	private function getData(array $routeInfo, array $query = []): \ApiData {

		$data = new \ApiData($routeInfo, new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE]),
			'user' => \user\ConnectionLib::getOnline()
		]));
		$data->eStructure = $this->eStructure;
		$data->query = $query;

		return $data;

	}

	/** Le code du refus que lève la lecture de la route, quel qu'il soit, ou `NULL`. */
	private function getLoadRefusal(array $routeInfo, array $query): ?string {

		try {
			$this->loadInput($routeInfo, $query);
		} catch(\ApiException $e) {
			return $e->getCode();
		}

		return NULL;

	}

	/** Le refus de chaque route déclarée pour la personne en ligne, sur les éléments de `$elements`. */
	private function getRouteRefusals(array $elements): array {

		$refusals = [];

		foreach(array_merge(self::ROUTES_MANAGE, self::ROUTES_DEPOSIT, self::ROUTES_OBSERVE) as $key) {
			$refusals[$key] = $this->getRefusal($this->getRouteInfo($key), $elements);
		}

		return $refusals;

	}

	/** Ce que rend chaque route à identifiant sur un identifiant qu'aucun élément ne porte. */
	private function getAbsentRefusals(array $elements): array {

		$refusals = [];

		foreach(array_merge(self::ROUTES_MANAGE, self::ROUTES_DEPOSIT, self::ROUTES_OBSERVE) as $key) {

			$routeInfo = $this->getRouteInfo($key);

			if($routeInfo['id']) {
				$refusals[$key] = $this->getLoadRefusal($routeInfo, ['id' => $elements[$routeInfo['class']] + 1000000]);
			}

		}

		return $refusals;

	}

	/** `$refused` refusées, toutes les autres routes déclarées ouvertes. */
	private function getExpected(array $refused): array {

		$expected = [];

		foreach(array_merge(self::ROUTES_MANAGE, self::ROUTES_DEPOSIT, self::ROUTES_OBSERVE) as $key) {
			$expected[$key] = in_array($key, $refused, TRUE) ? 'user_not_allowed' : NULL;
		}

		return $expected;

	}

	/** Chaque route de `WRITE_ROUTES` est classée par sa garde, une seule fois, et rien d'autre. */
	public function testDeclared(): void {

		$declared = array_merge(self::ROUTES_MANAGE, self::ROUTES_DEPOSIT, self::ROUTES_OBSERVE);
		$inventory = ApiAccountingWriteSentinelTest::WRITE_ROUTES;

		sort($declared);
		sort($inventory);

		$this->assertEquals($inventory, $declared, 'les routes de ApiAccountingWriteSentinelTest::WRITE_ROUTES, chacune dans ROUTES_MANAGE, ROUTES_DEPOSIT ou ROUTES_OBSERVE selon la garde de sa page');

	}

	/**
	 * Sans la comptabilité, une route à identifiant lit l'élément avant de juger le geste : un identifiant qu'aucun
	 * élément ne porte rend 404, et l'élément de F1 le refus du droit.
	 */
	public function testAbsentIdentifierIsNotFound(): void {

		$eUser = $this->getUser(self::EMAIL_PLANNING);

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$elements = $this->getElements();

		$this->connectByToken($eUser);

		$refusals = $this->getAbsentRefusals($elements);

		$this->assertEquals(array_fill_keys(array_keys($refusals), 'not_found'), $refusals, 'chaque route à identifiant rend 404 sur un identifiant absent');

		$routeInfo = $this->getRouteInfo('POST proof/{id}/file');

		$this->assertEquals('user_not_allowed', $this->getLoadRefusal($routeInfo, ['id' => $elements[\proof\Proof_0_1betaApi::class]]), 'un justificatif déposé par l\'API');

	}

	/** Sans la comptabilité, la personne dépose un justificatif et ne passe aucune autre route. */
	public function testWithoutAccountingIsRefused(): void {

		$eUser = $this->getUser(self::EMAIL_PLANNING);

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$elements = $this->getElements();

		$this->connectByToken($eUser);

		$this->assertEquals(FALSE, $this->eStructure->canObserveAccounting(), 'prémisse : la personne ne voit pas la comptabilité de F1');
		$this->assertEquals(TRUE, $this->eStructure->canDepositProof(), 'prémisse : la personne dépose des justificatifs');

		$this->assertEquals($this->getExpected([...self::ROUTES_MANAGE, ...self::ROUTES_OBSERVE]), $this->getRouteRefusals($elements));

	}

	/** Sans le droit de déposer, la personne ne dépose plus de justificatif. */
	public function testWithoutDepositIsRefused(): void {

		$eUser = $this->getUser(self::EMAIL_PLANNING);

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$eRole = \structure\Member::model()
			->select(['role' => ['structure']])
			->whereStructure($this->eStructure)
			->whereUser($eUser)
			->get()['role'];

		$elements = $this->getElements();

		// Sans build() : le cas ne veut que le droit de déposer retiré au rôle, que la page des rôles change après avoir
		// vérifié qui le pose, et la transaction du cas l'annule. Le Lib efface aussi les rôles gardés en cache, d'où les
		// droits se lisent, sans quoi la liste d'avant l'écriture garde le dépôt ouvert
		$eRole['accountingProof'] = FALSE;
		\structure\RoleLib::update($eRole, ['accountingProof']);

		$this->connectByToken($eUser);

		$this->assertEquals(FALSE, $this->eStructure->canDepositProof(), 'prémisse : la personne ne dépose plus');

		$this->assertEquals($this->getExpected([...self::ROUTES_MANAGE, ...self::ROUTES_DEPOSIT, ...self::ROUTES_OBSERVE]), $this->getRouteRefusals($elements));

	}

	/**
	 * En lecture seule de la comptabilité, la personne dépose et ajoute une page à un dépôt de l'API, et ne passe
	 * aucune route de gestion : le seul rôle où l'ajout d'une page (`File::canCreate()`) et le défaut de la route
	 * (`Proof::canWrite()`) se séparent.
	 */
	public function testReadOnlyAccountingIsRefusedManage(): void {

		$eUser = $this->getUser(self::EMAIL_PLANNING);

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$eRole = \structure\Member::model()
			->select(['role' => ['structure']])
			->whereStructure($this->eStructure)
			->whereUser($eUser)
			->get()['role'];

		$elements = $this->getElements();

		// Sans build() : le cas ne veut que la comptabilité ouverte en lecture au rôle, que la page des rôles change après
		// avoir vérifié qui le pose, et la transaction du cas l'annule. Le Lib efface aussi les rôles gardés en cache
		$eRole['accounting'] = \structure\Role::LIMITED;
		\structure\RoleLib::update($eRole, ['accounting']);

		$this->connectByToken($eUser);

		$this->assertEquals(TRUE, $this->eStructure->canObserveAccounting(), 'prémisse : la personne voit la comptabilité de F1');
		$this->assertEquals(FALSE, $this->eStructure->canManageAccounting(), 'prémisse : la personne ne tient pas la comptabilité de F1');
		$this->assertEquals(TRUE, $this->eStructure->canDepositProof(), 'prémisse : la personne dépose des justificatifs');

		$this->assertEquals($this->getExpected(self::ROUTES_MANAGE), $this->getRouteRefusals($elements));

	}

	/** Le comptable, qui n'administre pas, passe toutes les gardes. */
	public function testAccountantPasses(): void {

		$eUser = $this->getUser(self::EMAIL_ACCOUNTANT);

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_ACCOUNTANT.' de F1') === FALSE) {
			return;
		}

		$elements = $this->getElements();

		$this->connectByToken($eUser);

		$this->assertEquals(FALSE, $this->eStructure->canManage(), 'prémisse : le comptable ne gère pas F1');
		$this->assertEquals(TRUE, $this->eStructure->canManageAccounting(), 'prémisse : le comptable tient la comptabilité');

		$this->assertEquals($this->getExpected([]), $this->getRouteRefusals($elements));

	}

	/** L'administrateur passe toutes les gardes, sous le même jeton. */
	public function testAdministratorPasses(): void {

		$elements = $this->getElements();

		$this->connectByToken($this->getAdmin());

		$this->assertEquals(TRUE, $this->eStructure->canManageAccounting(), 'prémisse : l\'administrateur tient la comptabilité');

		$this->assertEquals($this->getExpected([]), $this->getRouteRefusals($elements));

	}

}
?>
