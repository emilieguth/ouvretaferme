<?php
namespace account;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';

/**
 * Le banc d'attaque du plan de comptes (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque
 * route d'écriture ou de lecture de `account` qui désigne un élément, contre un élément de F1 joué par l'administrateur
 * de F2 et par un lecteur qui n'est pas membre de F1.
 *
 * Lancement : dev/test package=account file=AttackBench
 */
class AttackBenchTest extends AccountingTest {

	use \structure\AttackBenchFixture;

	const PAGES = ['accounting/account/page'];

	const MODULES = [
		Account::class,
		AncillaryMove::class,
	];

	const UNCOVERED = [];

	/** Le déplacement vers l'activité annexe ne s'ouvre que sur un compte qui porte une catégorie de revenu (`isAncillary()`). */
	const ELEMENTS = [
		'account/ancillary:move' => 'accountAncillary',
		'account/ancillary:doMove' => 'accountAncillary',
	];

	const INPUTS = [];

	/**
	 * Les routes `->post()` rejouées, route => [élément, champ qui le désigne] : la recherche de comptes d'un journal, la
	 * recherche de numéros de compte d'un tiers. La recherche de comptes lit aussi `thirdParty` et `register`, des
	 * nombres qui ne font que trier les comptes trouvés dans la base de la structure postée.
	 */
	const POSTS = [
		'account/index:query' => [\journal\JournalCode::class, 'journalCode'],
		'account/index:queryLabel' => [\thirdParty\ThirdParty::class, 'thirdParty'],
	];

	const ATTACK_A_ONLY = [
		'account/index:index' => 'l\'exercice se lit dans la base de la structure postée : en (b), B lirait l\'exercice de même numéro de F2, ce qu\'il a le droit de faire',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [];

	const BREACHES = [];

	const UNJUDGED = [];

	private array $accountingSaved = [];

	private int $accounts = 0;

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/**
	 * Le journal et le tiers se lisent dans la base de la structure postée, sans garde : en (b), celle de B, où ceux de A
	 * ne sont pas, et la recherche rend les comptes de B. Seules (a) et (c) éprouvent ces routes, par la garde du
	 * constructeur (`canObserveAccounting`).
	 */
	protected function getBoundedInAttackB(): array {
		return [
			'account/index:query' => 'journal lu dans la base de B, où celui de A n\'existe pas : la recherche rend les comptes de B',
			'account/index:queryLabel' => 'tiers lu dans la base de B, où celui de A n\'existe pas : la recherche rend les numéros de B',
		];
	}

	/** La route `->get()` rejouée : le plan comptable, ouvert sur un exercice désigné par l'adresse. */
	protected static function getGetRoutes(): array {
		return [
			'account/index:index' => [\financialYear\FinancialYear::class, 'financialYear'],
		];
	}

	/**
	 * L'activité annexe s'ouvre en mémoire, comme dans `AncillaryRoute` : ses gestes ne répondent qu'à une structure
	 * qui la déclare, et le témoin doit les passer.
	 */
	public function setUp(): void {

		parent::setUp();

		$eConfiguration = \structure\Structure::getConnected()->conf(Configuration::class);

		$this->accountingSaved = $eConfiguration->extracts(['hasAncillaryActivity']);
		$eConfiguration['hasAncillaryActivity'] = TRUE;

		$this->setUpAttackers();

	}

	public function tearDown(): void {

		\structure\Structure::getConnected()->conf(Configuration::class)['hasAncillaryActivity'] = $this->accountingSaved['hasAncillaryActivity'];

		parent::tearDown();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testAccount(): void {
		$this->attackModule(Account::class);
	}

	public function testAncillaryMove(): void {
		$this->attackModule(AncillaryMove::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected function createElement(string $element): \Element {

		return match($element) {
			Account::class => $this->createAccount(),
			'accountAncillary' => $this->createAccount(Account::COMMERCIAL_SALES),
			AncillaryMove::class => $this->createAncillaryMove(),
			\financialYear\FinancialYear::class => $this->findFinancialYearByYear('2026'),
			\journal\JournalCode::class => $this->createJournalCode(),
			\thirdParty\ThirdParty::class => $this->createThirdParty(),
		};

	}

	/**
	 * Un compte de charges neuf sur 2026. Son numéro est unique sur l'exercice, et une méthode du banc en fabrique un par
	 * route et par élément : il suit un compteur, en sautant ceux que l'exercice porte déjà.
	 */
	private function createAccount(?string $incomeCategory = NULL): Account {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		do {
			$class = '6068'.(100 + $this->accounts++);
		} while(Account::model()->whereFinancialYear($eFinancialYear)->whereClass($class)->exists());

		$eAccount = new Account([
			'financialYear' => $eFinancialYear,
			'class' => $class,
			'description' => 'Compte du banc',
			'visible' => TRUE,
			'status' => Account::ACTIVE,
			'incomeCategory' => $incomeCategory,
			'createdBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
		]);

		// Sans build() : le banc veut un compte de charges sur 2026, que build() aurait admis, catégorie de revenu comprise
		// (un numéro de classe 6 hors des préfixes interdits à l'activité annexe)
		AccountLib::create($eAccount);

		return $eAccount;

	}

	/** Un journal neuf, sous un code que la structure ne porte pas encore. */
	private function createJournalCode(): \journal\JournalCode {

		do {
			$code = 'B'.random_int(100, 999);
		} while(\journal\JournalCode::model()->whereCode($code)->exists());

		$eJournalCode = new \journal\JournalCode();

		$fw = new \FailWatch();
		$eJournalCode->build(\journal\JournalCodeLib::getPropertiesCreate(), ['code' => $code, 'name' => 'Journal du banc']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\journal\JournalCodeLib::create($eJournalCode);

		return $eJournalCode;

	}

	private function createThirdParty(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty();

		$fw = new \FailWatch();
		$eThirdParty->build(['name'], ['name' => 'Tiers du banc '.uniqid()]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	private function createAncillaryMove(): AncillaryMove {

		$eAncillaryMove = new AncillaryMove([
			'account' => $this->createAccount(),
			'parentClass' => '6068',
			'operations' => [],
			'cashes' => [],
			'products' => [],
			'status' => AncillaryMove::DONE,
			'createdBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
		]);

		// Insertion directe : un déplacement naît du geste doMove, qui exige des écritures à déplacer ; l'annulation
		// d'un déplacement vide ne remet rien sur le compte parent
		AncillaryMove::model()->insert($eAncillaryMove);

		return $eAncillaryMove;

	}

}
?>
