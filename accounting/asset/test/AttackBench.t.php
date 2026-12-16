<?php
namespace asset;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';

/**
 * Le banc d'attaque des immobilisations (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque
 * route d'écriture ou de lecture de `asset` qui désigne un élément, contre un élément de F1 joué par l'administrateur
 * de F2 et par un lecteur qui n'est pas membre de F1.
 *
 * Lancement : dev/test package=asset file=AttackBench
 */
class AttackBenchTest extends SaleFixtureTest {

	use \structure\AttackBenchFixture;

	const PAGES = ['accounting/asset/page'];

	const MODULES = [
		Asset::class,
		Allocation::class,
		Expense::class,
		\journal\Operation::class,
	];

	const UNCOVERED = [];

	/**
	 * L'écriture de vente veut une fiche vendue sans son produit, la sortie fiscale une fiche sortie sans dotation, des
	 * titres sans plan d'amortissement.
	 */
	const ELEMENTS = [
		'asset/index:calculateSale' => 'assetSold',
		'asset/index:doSale' => 'assetSold',
		'asset/index:doUpdateFiscal' => 'assetTitleSold',
		'asset/index:sale' => 'assetSold',
		'asset/index:updateFiscal' => 'assetTitleSold',
		'asset/index:unattach' => 'assetAttached',
	];

	/**
	 * Une cession que la sortie accepte : sans elle, son refus annule la transaction du test avec la sienne. Le
	 * détachement poste l'écriture rattachée à la fiche de la route (`getInput()`).
	 */
	const INPUTS = [
		'asset/index:doDispose' => ['disposalReason' => Asset::SALE, 'endedDate' => self::ENDED_DATE, 'amountSold' => '2000', 'vatRate' => '20'],
		'asset/index:unattach' => ['operation' => 'operationAttached'],
		'asset/index:calculateVatFlip' => ['accountLabel' => ['462'], 'asset' => ['1'], 'type' => [\journal\Operation::CREDIT], 'amount' => ['100']],
		'asset/index:query' => ['action' => 'allocate'],
	];

	/**
	 * Les routes `->post()` rejouées, route => [élément, champ qui le désigne] : la vente calculée depuis une opération
	 * bancaire, et la bascule de TVA d'une ligne de créance de cession (`462`), qui lit le tiers de la ligne puis ne
	 * garde la fiche postée (`INPUTS`) que réglable pour lui. Le banc poste l'identifiant `1`, sous l'auto-incrément
	 * des fiches de F1, qui n'en désigne aucune : le témoin lit le tiers et passe sur une vue sans fiche. La vente lit
	 * aussi les fiches de `asset[]`, sans garde, dans la base de la structure postée.
	 *
	 * La recherche de fiches lit la subvention dans son adresse (`grant`, sous `action=allocate`), et lève
	 * `NotExistsAction` quand elle n'est pas dans la base de la structure postée. Sous `action=write`, elle lit aussi le
	 * tiers posté d'une créance de cession, sans garde, dans cette même base, que borne la garde du constructeur
	 * (`canObserveAccounting`).
	 */
	const POSTS = [
		'asset/index:calculateSaleFromCashflow' => ['cashflow', 'id'],
		'asset/index:calculateVatFlip' => ['thirdParty', 'thirdParty[]'],
		'asset/index:query' => [Asset::class, 'grant'],
		'asset/csv:doImportAssets' => [\structure\Structure::class, 'structure'],
		'asset/csv:doCreateAssets' => [\structure\Structure::class, 'structure'],
	];

	/**
	 * Une fiche se crée dans la structure postée : avec `structure` à B, B crée chez lui.
	 * Des pages de lecture de la structure postée y figurent aussi : avec `structure` à B, B lirait la sienne.
	 */
	const ATTACK_A_ONLY = [
		'asset/csv:doImportAssets' => 'l\'import se fait dans la structure postée, que la garde du constructeur borne (canManageAccounting)',
		'asset/csv:doCreateAssets' => 'les fiches se créent dans la structure postée, que la garde du constructeur borne (canManageAccounting)',
		'asset/index:doCreate' => 'la fiche se crée dans la structure postée, que canCreate borne',
		'asset/amortization:/@/immobilisations' => 'la page ne désigne que la structure postée, les amortissements de l\'exercice ouvert de la structure, bornés par la garde du constructeur (canAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'asset/amortization:/@/immobilisations/acquisitions' => 'la page ne désigne que la structure postée, les acquisitions de l\'exercice ouvert de la structure, bornées par la garde du constructeur (canAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'asset/amortization:/@/immobilisations/simulation' => 'la page ne désigne que la structure postée, la simulation des amortissements de l\'exercice ouvert de la structure, bornée par la garde du constructeur (canAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'asset/csv:index' => 'la page ne désigne que la structure postée, la page d\'import d\'immobilisations de la structure ouverte, bornée par la garde du constructeur (canManageAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'asset/csv:importAssets' => 'la page ne désigne que la structure postée, le fichier d\'immobilisations déposé par la structure ouverte, qu\'un reset dans l\'adresse efface, bornés à elle par la garde du constructeur (canManageAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [
		'Lecture servie en POST qui ne désigne aucun élément (durée conseillée pour un numéro de compte) : elle ne lit que les durées du plan et le compte posté, bornée par la garde du constructeur (canObserveAccounting)' => [
			'asset/index:getRecommendedDuration',
		],
	];

	const BREACHES = [];

	const UNJUDGED = [
		'asset/ancillary:doCreate' => 'refus du témoin par acceptCreate : une affectation veut un exercice ouvert, derrière la porte de l\'activité annexe (Account::isAncillaryWritable()), et une fiche amortissable sur cet exercice, que le décor de F1 ne réunit pas. (a) et (c) refusés par la garde du constructeur (canManageAccounting), (b) par la fiche absente de la base de B. Se lève quand le banc ouvrira l\'activité annexe de F1',
		'asset/recovery:doCreate' => 'refus du témoin par acceptRecover : une reprise veut une dépréciation à reprendre sur l\'exercice, que la fiche du banc n\'a pas. (a) et (c) refusés par la garde du constructeur (canManageAccounting). Se lève quand le banc fabriquera une fiche dépréciée',
	];

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/** Les routes `->get()` rejouées : les pages de la structure postée, sur F1 elle-même (`ATTACK_A_ONLY`). */
	protected static function getGetRoutes(): array {
		return [
			'asset/amortization:/@/immobilisations' => [\structure\Structure::class, 'structure'],
			'asset/amortization:/@/immobilisations/acquisitions' => [\structure\Structure::class, 'structure'],
			'asset/amortization:/@/immobilisations/simulation' => ['structureAmortized', 'structure'],
			'asset/csv:index' => [\structure\Structure::class, 'structure'],
			'asset/csv:importAssets' => [\structure\Structure::class, 'structure'],
		];
	}

	/**
	 * Les créations d'une fiche, dans la structure postée, d'une affectation, sur la subvention de `grant`, et d'une
	 * activité annexe, d'une dépréciation, d'une reprise et d'une révision, sur la fiche de `asset`.
	 */
	protected static function getCreateRoutes(): array {
		return [
			'asset/index:doCreate' => [\structure\Structure::class, 'structure'],
			'asset/allocation:doCreate' => ['grant', 'grant'],
			'asset/ancillary:doCreate' => [Asset::class, 'asset'],
			'asset/depreciation:doCreate' => [Asset::class, 'asset'],
			'asset/recovery:doCreate' => [Asset::class, 'asset'],
			'asset/revision:doCreate' => [Asset::class, 'asset'],
		];
	}

	/** La recherche de fiches lit son action et sa subvention dans l'adresse. */
	protected static function getAddressInputs(): array {
		return [
			'asset/index:query' => ['action', 'grant'],
		];
	}

	/**
	 * L'opération bancaire et le tiers se lisent dans la base de la structure postée, sans garde : en (b), celle de B,
	 * où ceux de A ne sont pas. Seules (a) et (c) éprouvent ces routes, par la garde du constructeur
	 * (`canManageAccounting`).
	 */
	protected function getBoundedInAttackB(): array {
		return [
			'asset/index:calculateSaleFromCashflow' => 'opération lue dans la base de B, où celle de A n\'existe pas : la route ne rend rien (VoidAction)',
			'asset/index:calculateVatFlip' => 'tiers lu dans la base de B, où celui de A n\'existe pas : sans acquéreur, la route lit les cessions de B, qui n\'a pas la fiche postée',
		];
	}

	/** La fiche d'`assetAttached`, à qui `operationAttached` se rattache. */
	private Asset $eAssetAttached;

	public function setUp(): void {

		parent::setUp();

		$this->setUpAttackers();

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testAsset(): void {
		$this->attackModule(Asset::class);
	}

	public function testAllocation(): void {
		$this->attackModule(Allocation::class);
	}

	public function testExpense(): void {
		$this->attackModule(Expense::class);
	}

	public function testOperation(): void {
		$this->attackModule(\journal\Operation::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected function getInput(string $name, mixed $value): mixed {

		if($value === 'operationAttached') {
			return $this->fabricate($value)['id'];
		}

		return $value;

	}

	protected function createElement(string $element): \Element {

		return match($element) {
			Asset::class => self::asset($this->eFinancialYear(), ['description' => 'Fiche du banc']),
			'assetSold' => $this->createAssetSold(),
			'assetAttached' => $this->eAssetAttached = self::asset($this->eFinancialYear(), ['description' => 'Fiche du banc']),
			'operationAttached' => $this->createOperationAttached(),
			'assetTitleSold' => $this->createAssetTitleSold(),
			Allocation::class => $this->createAllocation(),
			Expense::class => $this->createExpense(),
			\journal\Operation::class => $this->createOperation('2154', 1200.0),
			'cashflow' => $this->createCashflow(),
			'thirdParty' => $this->eThirdParty(),
			'grant' => self::asset($this->eFinancialYear(), ['accountNumber' => '131', 'accountLabel' => \account\AccountLabelLib::pad('131'), 'description' => 'Subvention du banc']),
			\structure\Structure::class => \structure\StructureLib::getById(\structure\FixtureLib::F1),
			'structureAmortized' => $this->createStructureAmortized(),
		};

	}

	/**
	 * F1, qui porte une fiche à amortir sur les exercices que simule la page : sans elle, la simulation n'a rien à
	 * montrer et refuse le témoin (`AmortizationLib::hasProjection()`).
	 */
	private function createStructureAmortized(): \structure\Structure {

		self::asset($this->eFinancialYear(), ['description' => 'Fiche du banc']);

		return \structure\StructureLib::getById(\structure\FixtureLib::F1);

	}

	/** Une fiche vendue au panneau de cession sans son écriture de vente, que la fiche propose ensuite. */
	private function createAssetSold(): Asset {

		$eAsset = self::asset($this->eFinancialYear(), ['description' => 'Fiche vendue du banc']);

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->input(), sale: FALSE);

		return AssetLib::getById($eAsset['id']);

	}

	/** Des titres sans plan d'amortissement, vendus : leur sortie n'écrit aucune dotation, et se complète encore. */
	private function createAssetTitleSold(): Asset {

		$eAsset = self::asset($this->eFinancialYear(), [
			'accountNumber' => '271',
			'accountLabel' => \account\AccountLabelLib::pad('271'),
			'description' => 'Titres du banc',
			'value' => 1000.0,
			'acquisitionDate' => '2023-03-01',
			'startDate' => '2023-03-01',
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
			'resumeDate' => $this->eFinancialYear()['startDate'],
		]);

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->input(['amountSold' => '800']), sale: FALSE);

		return AssetLib::getById($eAsset['id']);

	}

	/** Une opération bancaire de F1 sur un compte bancaire, dont la vente lit le numéro de compte. */
	private function createCashflow(): \bank\Cashflow {

		$eBankAccount = \bank\BankFixtureTest::createBankAccount();

		$eCashflow = new \bank\Cashflow([
			'import' => \bank\BankFixtureTest::createImport($eBankAccount),
			'date' => self::ENDED_DATE,
			'type' => \bank\Cashflow::CREDIT,
			'amount' => 2400.0,
			'memo' => 'VIR ACQUEREUR DU BANC',
			'status' => \bank\Cashflow::WAITING,
			'cashStatus' => \bank\Cashflow::WAITING,
		]);

		\bank\CashflowLib::create($eCashflow);

		// Sans build() : aucun geste du produit n'écrit le compte d'un mouvement, il vient de l'import
		$eCashflow['account'] = $eBankAccount;
		\bank\Cashflow::model()->select('account')->update($eCashflow);

		return $eCashflow;

	}

	private function createAllocation(): Allocation {

		$eFinancialYear = $this->eFinancialYear();

		$eAllocation = new Allocation([
			'grant' => self::asset($eFinancialYear, ['accountNumber' => '131', 'accountLabel' => \account\AccountLabelLib::pad('131'), 'description' => 'Subvention du banc']),
			'asset' => self::asset($eFinancialYear, ['description' => 'Fiche financée du banc']),
			'amount' => 600.0,
			'createdBy' => $this->getUser(),
		]);

		// Sans build() : le panneau construit l'affectation sur la subvention lue par la page, que le banc pose ici ;
		// le Lib initialise la part déjà reprise
		AllocationLib::create($eAllocation);

		return $eAllocation;

	}

	private function createExpense(): Expense {

		$eAsset = self::asset($this->eFinancialYear(), ['description' => 'Fiche du banc']);
		$eOperation = $this->createOperation('6155', 240.0);

		\structure\Structure::getConnected()['eFinancialYear'] = $this->eFinancialYear();

		$fw = new \FailWatch();

		$cExpense = ExpenseLib::buildCollection($eAsset, [$eOperation['id']], [$eOperation['id'] => '80']);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		ExpenseLib::createCollection($cExpense);

		return $cExpense->first();

	}

	/** Des frais rattachés à la fiche comme par son panneau, qui montent sa valeur de leur montant. */
	private function createOperationAttached(): \journal\Operation {

		$eOperation = \journal\OperationLib::getByIdWithElements($this->createOperation('2154', 240.0)['id']);

		$fw = new \FailWatch();

		$eOperationAsset = new \journal\OperationAsset();
		$eOperationAsset->build(['mode', 'asset', 'operation', 'amount'], \journal\OperationAssetLib::getAttachInput($eOperation, [
			'mode' => \journal\OperationAsset::ADD,
			'asset' => $this->eAssetAttached['id'],
			'amount' => 240.0,
		]));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		AssetLib::attach($eOperationAsset);

		return $eOperation;

	}

	private function createOperation(string $accountClass, float $amount): \journal\Operation {

		$eFinancialYear = $this->eFinancialYear();

		$eOperation = new \journal\Operation([
			'accountNumber' => $accountClass,
			'accountLabel' => \account\AccountLabelLib::pad($accountClass),
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => $eFinancialYear['startDate'],
			'description' => 'Écriture du banc',
			'amount' => $amount,
			'type' => \journal\Operation::DEBIT,
			'financialYear' => $eFinancialYear,
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'journalCode' => \journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
		]);

		// Insertion directe : une écriture se saisit avec sa contrepartie, qu'un frais ou un rattachement ne lit pas ;
		// build() aurait refusé une écriture seule
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		return $eOperation;

	}

}
?>
