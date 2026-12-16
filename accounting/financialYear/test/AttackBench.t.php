<?php
namespace financialYear;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';

/**
 * Le banc d'attaque des exercices (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque route
 * d'écriture ou de lecture de `financialYear` qui désigne un élément, contre un élément de F1 joué par l'administrateur
 * de F2 et par un lecteur qui n'est pas membre de F1.
 *
 * Deux routes `->post()` écrivent sur ce que la structure postée tient sans le désigner par un identifiant : le lot
 * d'imports en cours (`fec:doImport`) et les recettes d'une année (`income:doUpdate`). Elles se rejouent par `POSTS`
 * sur F1 elle-même, avec `structure` à F1 seulement, et l'empreinte relit les imports et les recettes de F1
 * (`getTrace()`).
 *
 * Lancement : dev/test package=financialYear file=AttackBench
 */
class AttackBenchTest extends \account\AccountingTest {

	use \structure\AttackBenchFixture;

	/** Le compte d'emprunt que les écritures du banc mouvementent, et que sa pièce justifie. */
	const ACCOUNT_LOAN = '16400000';

	const PAGES = ['accounting/financialYear/page'];

	const MODULES = [
		ArchiveDocument::class,
		FinancialYear::class,
		Import::class,
		Inventory::class,
	];

	const UNCOVERED = [];

	const ELEMENTS = [
		'financialYear/index:doUpdateReelSimplifie' => 'financialYearReelNormal',
		'financialYear/index:doConfirmTaxSystem' => 'financialYearReelNormal',
		'financialYear/index:doUpdateSelfConsumptionVat' => 'financialYearGaec',
		'financialYear/index:doOpen' => 'financialYearFirst',
		'financialYear/index:doEntryBalanceDuration' => 'financialYearAfterBook',
		'financialYear/index:doEntryBalanceMissing' => 'financialYearAfterBook',
		'financialYear/index:doClose' => 'financialYearOpened',
		'financialYear/index:doReclose' => 'financialYearReopened',
		'financialYear/review:doUpdate' => 'financialYearOpened',
		'financialYear/fec:doAttach' => 'importDone',
		'financialYear/fec:doAttachTie' => 'importDone',
		'financialYear/fec:doWithdraw' => 'importDone',
		'financialYear/index:open' => 'financialYearFirst',
		'financialYear/index:entryBalanceDuration' => 'financialYearAfterBook',
		'financialYear/index:downloadReconcileFile' => 'financialYearLoan',
		'financialYear/allocation:downloadFile' => 'financialYearFiles',
		'financialYear/inventory:downloadFile' => 'financialYearFiles',
		'financialYear/pdf:download' => 'financialYearDocument',
		'financialYear/fec:finish' => 'financialYearImported',
		'financialYear/fec:ties' => 'financialYearImported',
		'financialYear/index:close' => 'financialYearOpened',
		'financialYear/index:reclose' => 'financialYearUnbalanced',
		'financialYear/review:index' => 'financialYearOpened',
		'financialYear/review:question' => 'financialYearOpened',
	];

	/**
	 * Le témoin poste les recettes agricoles d'une année close, avant le jour figé, la pièce, le document ou la question
	 * que l'exercice de la route porte, et le bien de F1 dont l'ouverture attend la durée (`getInput()`).
	 */
	const INPUTS = [
		'financialYear/index:entryBalanceDuration' => ['asset' => 'assetBook'],
		'financialYear/index:doEntryBalanceDuration' => ['asset' => 'assetBook', 'duration' => 'assetBookDuration'],
		'financialYear/index:downloadReconcileFile' => ['checkKey' => ReconciliationLib::CHECK_LOAN, 'reference' => self::ACCOUNT_LOAN],
		'financialYear/pdf:download' => ['type' => DocumentLib::OPENING],
		'financialYear/review:question' => ['question' => 'B-EMPRUNTS-1'],
		'financialYear/income:index' => ['year' => 2025],
		'financialYear/income:doUpdate' => ['year' => 2025, 'amountExcludingVat' => [Income::AGRICULTURAL => '1000'], 'amountIncludingVat' => [Income::AGRICULTURAL => '1055'], 'amountSubsidy' => [Income::AGRICULTURAL => '0']],
	];

	/** Les routes `->post()` rejouées, route => [élément, champ qui le désigne]. */
	const POSTS = [
		'financialYear/fec:doImport' => ['structureImportLot', 'structure'],
		'financialYear/income:doUpdate' => [\structure\Structure::class, 'structure'],
	];

	const ATTACK_A_ONLY = [
		'financialYear/fec:doImport' => 'Le lot d\'imports se lit sur la structure postée, sans champ qui le désigne : sous F2, la route vise le lot de B',
		'financialYear/income:doUpdate' => 'Les recettes de l\'année se lisent sur la structure postée, sans champ qui les désigne : sous F2, la route vise celles de B',
		'financialYear/archives:index' => 'la page ne désigne que la structure postée, les archives de l\'exercice ouvert de la structure, bornées par la garde du constructeur (canAnalyzeAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'financialYear/fec:import' => 'la page ne désigne que la structure postée, les imports de FEC de la structure ouverte, bornés par la garde du constructeur (canObserveAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'financialYear/income:index' => 'la page ne désigne que la structure postée, les recettes d\'une année civile de la structure ouverte, bornées par le constructeur (canCreate et acceptCreate d\'Income sur l\'année) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'financialYear/index:getByDate' => 'la page ne désigne que la structure postée, l\'exercice de la structure ouverte qui couvre une date, borné par la garde du constructeur (canManageAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [
		'Lecture servie en POST qui ne désigne aucun élément (sondes d\'avancement de l\'import et des documents, contrôle d\'une étape du tunnel d\'import) : elle lit le lot d\'import en attente ou les documents de l\'exercice affiché de la structure postée, bornée par la garde du constructeur (canObserveAccounting de l\'import, canAnalyzeAccounting des documents) et, pour le tunnel, par canManageAccounting dans la route' => [
			'financialYear/fec:check',
			'financialYear/fec:weigh',
			'financialYear/fec:checkStep',
			'financialYear/pdf:check',
		],
	];

	const BREACHES = [];

	const UNJUDGED = [
		'financialYear/selfConsumption:index' => 'applyElement : ClosingSelfConsumptionLib::getData() rend NULL sans client en autoconsommation ni vente livrée sur l\'exercice, que le décor de F1 ne pose pas',
		'financialYear/selfConsumption:preview' => 'applyElement : ClosingSelfConsumptionLib::getData() rend NULL sans client en autoconsommation ni vente livrée sur l\'exercice, que le décor de F1 ne pose pas',
		'financialYear/allocation:doUpdateCollection' => 'acceptAllocationUpdate : un résultat à affecter, donc des écritures de produits et de charges sur l\'exercice, que le décor de F1 ne pose pas',
		'financialYear/index:doUpdateIncomeTax' => 'acceptTaxReturn : la liasse fiscale, fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'financialYear/index:doReopen' => 'acceptReOpen : l\'exercice rejoué est ouvert, alors que seul un exercice clos se rouvre, et getReOpenLock() rendrait de toute façon REOPEN_LOCK_OPEN_COUNT, F1 tenant déjà les deux exercices ouverts que permet MAX_FINANCIAL_YEAR_OPEN (2026 et 2027)',
		'financialYear/selfConsumption:doSave' => 'applyElement : ClosingSelfConsumptionLib::getData() rend NULL sans client en autoconsommation ni vente livrée sur l\'exercice, que le décor de F1 ne pose pas',
		'financialYear/selfConsumption:doReversal' => 'applyElement : ClosingSelfConsumptionLib::getData() rend NULL sans client en autoconsommation ni vente livrée sur l\'exercice, que le décor de F1 ne pose pas',
		'financialYear/selfConsumption:doDeleteReversal' => 'applyElement : ClosingSelfConsumptionLib::getData() rend NULL sans client en autoconsommation ni vente livrée sur l\'exercice, que le décor de F1 ne pose pas',
		'financialYear/selfConsumption:doRecognizeManual' => 'applyElement : ClosingSelfConsumptionLib::getData() rend NULL sans client en autoconsommation ni vente livrée sur l\'exercice, que le décor de F1 ne pose pas',
		'financialYear/selfConsumption:doUnrecognizeManual' => 'applyElement : ClosingSelfConsumptionLib::getData() rend NULL sans client en autoconsommation ni vente livrée sur l\'exercice, que le décor de F1 ne pose pas',
	];

	private array $fecAttestation = [];

	/** Le seul exercice 2023 des routes du bilan d'entrée, qui n'y écrivent rien : deux 2022 se disputeraient sa précédence. */
	private FinancialYear $eFinancialYearAfterBook;

	/** Le bien d'`assetBook`, dont la clé porte la durée postée. */
	private \asset\Asset $eAssetBook;

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/** Les routes `->get()` rejouées : les pages de la structure postée, sur F1 elle-même (`ATTACK_A_ONLY`). */
	protected static function getGetRoutes(): array {
		return [
			'financialYear/archives:index' => [\structure\Structure::class, 'structure'],
			'financialYear/fec:import' => [\structure\Structure::class, 'structure'],
			'financialYear/income:index' => [\structure\Structure::class, 'structure'],
			'financialYear/index:getByDate' => [\structure\Structure::class, 'structure'],
		];
	}

	/** Les témoins arrêtés dans l'action, avec ce qui leur manque pour aller au bout. */
	protected static function getWitnessStopped(): array {
		return [
			'financialYear/index:attestation' => 'extérieur : l\'attestation se rend par le navigateur sans tête, que le setUp() du banc écarte en vidant son réglage',
		];
	}

	/** Le jour se fige après l'exercice 2028 du banc : clôture, contrôles et inventaire refusent un exercice qui court encore. */
	public function setUp(): void {

		parent::setUp();

		$this->setClock('2029-02-01 12:00:00');

		// Personne n'atteste le FEC : le témoin de `index:attestation` s'arrête avant de faire imprimer l'attestation par
		// le navigateur sans tête (`FecPdfLib::generateAttestation()`), un service que le banc n'appelle pas
		$this->fecAttestation = FinancialYearSetting::$fecAttestation;
		FinancialYearSetting::$fecAttestation = [];

		// Une seule instance joue toutes les méthodes, et l'exercice part avec la transaction de la sienne
		$this->eFinancialYearAfterBook = new FinancialYear();

		\proof\StoredFileTest::record();

		$this->setUpAttackers();

	}

	/** Le fichier de `financialYearDocument`, que l'annulation de la transaction ne défait pas, quitte le disque. */
	public function tearDown(): void {

		FinancialYearSetting::$fecAttestation = $this->fecAttestation;

		parent::tearDown();

		\proof\StoredFileTest::clear();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testArchiveDocument(): void {
		$this->attackModule(ArchiveDocument::class);
	}

	public function testFinancialYear(): void {
		$this->attackModule(FinancialYear::class);
	}

	public function testImport(): void {
		$this->attackModule(Import::class);
	}

	public function testInventoryLine(): void {
		$this->attackModule(Inventory::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	/** Les imports et les recettes de F1, que les routes rejouées sur la structure écrivent. */
	protected function getTrace(\Element $eElement): array {

		if(($eElement instanceof \structure\Structure) === FALSE) {
			return [];
		}

		return [
			Import::model()->select(['id', 'status'])->getCollection()->getArrayCopy(),
			Income::model()->select(Income::model()->getProperties())->getCollection()->getArrayCopy(),
		];

	}

	protected function getInput(string $name, mixed $value): mixed {

		return match($value) {
			'assetBook' => $this->fabricate('assetBook')['id'],
			'assetBookDuration' => [EntryBalanceLib::RULE_ASSET.'-'.$this->eAssetBook['id'] => '24'],
			default => $value,
		};

	}

	protected function createElement(string $element): \Element {

		return match($element) {
			ArchiveDocument::class => $this->createArchiveDocument(),
			FinancialYear::class => $this->createFinancialYear(),
			'financialYearReelNormal' => $this->createFinancialYear(['taxSystem' => FinancialYear::BA_REEL_NORMAL, 'incomeTax' => FinancialYear::IR]),
			'financialYearGaec' => $this->createFinancialYear(['legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC]),
			'financialYearFirst' => $this->createFinancialYear(['startDate' => '2023-01-01', 'endDate' => '2023-12-31']),
			'financialYearOpened' => $this->createFinancialYear(['openDate' => '2028-01-01', 'hasOpeningBalance' => TRUE]),
			'financialYearReopened' => $this->createFinancialYear(['openDate' => '2028-01-01', 'hasOpeningBalance' => TRUE, 'closeDate' => '2029-01-15']),
			'financialYearAfterBook' => $this->getFinancialYearAfterBook(),
			'financialYearDocument' => $this->createFinancialYearDocument(),
			'financialYearFiles' => $this->createFinancialYearFiles(),
			'financialYearImported' => $this->createFinancialYearImported(),
			'financialYearLoan' => $this->createFinancialYearLoan(),
			'financialYearUnbalanced' => $this->createFinancialYearUnbalanced(),
			'assetBook' => $this->eAssetBook = $this->createAssetBook(),
			Import::class => $this->createImport(Import::FEEDBACK_REQUESTED),
			'importDone' => $this->createImport(Import::DONE),
			Inventory::class => $this->createInventory(),
			\structure\Structure::class => $this->eStructure,
			'structureImportLot' => $this->createImportLot(),
		};

	}

	/** Un exercice 2028 qui suit le 2027 ouvert de F1, sur son régime, et que `$values` met dans l'état qu'une route attend. */
	private function createFinancialYear(array $values = []): FinancialYear {

		$eFinancialYearLast = $this->findFinancialYearByYear('2027');

		$eFinancialYear = new FinancialYear($values + [
			'startDate' => '2028-01-01',
			'endDate' => '2028-12-31',
			'status' => FinancialYear::OPEN,
			'taxSystem' => $eFinancialYearLast['taxSystem'],
			'incomeTax' => $eFinancialYearLast['incomeTax'],
			'plan' => $eFinancialYearLast['plan'],
			'accountingType' => $eFinancialYearLast['accountingType'],
			'accountingMode' => $eFinancialYearLast['accountingMode'],
			'legalCategory' => $eFinancialYearLast['legalCategory'],
			'openDate' => NULL,
			'hasOpeningBalance' => FALSE,
			'closeDate' => NULL,
			'createdBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
		]);

		// Sans build() : il refuserait un exercice ouvert, rouvert ou antérieur à ceux de F1, c'est-à-dire les états que
		// les gestes de clôture et d'ouverture attendent et que seul leur propre cycle produit
		FinancialYearLib::create($eFinancialYear);

		return $eFinancialYear;

	}

	private function getFinancialYearAfterBook(): FinancialYear {

		if($this->eFinancialYearAfterBook->empty()) {
			$this->eFinancialYearAfterBook = $this->createFinancialYearAfterBook();
		}

		return $this->eFinancialYearAfterBook;

	}

	/**
	 * Le premier exercice au réel d'un exploitant individuel, 2023, après une année 2022 au micro-BA tenue au livre des
	 * recettes et close : son ouverture compose un bilan d'entrée. Tous deux précèdent les exercices de F1, qu'ils ne
	 * touchent pas.
	 */
	private function createFinancialYearAfterBook(): FinancialYear {

		$legalCategory = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

		$this->createFinancialYear([
			'startDate' => '2022-01-01',
			'endDate' => '2022-12-31',
			'taxSystem' => FinancialYear::MICRO_BA,
			'accountingMode' => FinancialYear::CASH_RECEIPTS,
			'accountingType' => FinancialYear::CASH,
			'legalCategory' => $legalCategory,
			'status' => FinancialYear::CLOSE,
			'closeDate' => '2023-01-15',
		]);

		return $this->createFinancialYear([
			'startDate' => '2023-01-01',
			'endDate' => '2023-12-31',
			'accountingType' => FinancialYear::CASH,
			'legalCategory' => $legalCategory,
		]);

	}

	/** Un matériel saisi au livre, en service avant 2023 et sans dotation, dont le bilan d'entrée attend la durée restante. */
	private function createAssetBook(): \asset\Asset {

		$eAsset = new \asset\Asset([
			'accountNumber' => '2154',
			'accountLabel' => \account\AccountLabelLib::pad('2154'),
			'value' => 5000.0,
			'residualValue' => 0.0,
			'description' => 'Matériel du banc',
			'economicMode' => \asset\Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => FALSE,
			'acquisitionVat' => FALSE,
			'acquisitionDate' => '2022-01-01',
			'startDate' => '2022-01-01',
			'status' => \asset\Asset::ONGOING,
			'createdBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
		]);

		// Insertion directe, comme `EntryBalanceBookFixtureTest::createAsset()` : le formulaire borne la mise en service à
		// l'exercice ouvert de la saisie, et la fiche est d'une année close
		\asset\Asset::model()->insert($eAsset);

		return $eAsset;

	}

	/** Un exercice 2023 clos, après un 2022 clos, dont le bilan d'ouverture est déjà généré : la page rend le fichier enregistré. */
	private function createFinancialYearDocument(): FinancialYear {

		$this->createFinancialYear(['startDate' => '2022-01-01', 'endDate' => '2022-12-31', 'status' => FinancialYear::CLOSE, 'closeDate' => '2023-01-15']);

		$eFinancialYear = $this->createFinancialYear([
			'startDate' => '2023-01-01',
			'endDate' => '2023-12-31',
			'openDate' => '2023-01-15',
			'hasOpeningBalance' => TRUE,
			'status' => FinancialYear::CLOSE,
			'closeDate' => '2024-01-15',
		]);

		$ePdfContent = new PdfContent();
		PdfContentLib::create($ePdfContent);

		$hash = NULL;
		new \media\FinancialYearPdfLib()->send($ePdfContent, $hash, '%PDF-1.4'."\n".'% bilan du banc'."\n".'%%EOF', 'pdf');

		$eDocument = new Document([
			'financialYear' => $eFinancialYear,
			'type' => DocumentLib::OPENING,
			'generation' => Document::SUCCESS,
			'generationAt' => \Clock::datetime(),
			'content' => $ePdfContent,
		]);

		// Insertion directe : le document naît de `DocumentLib::generate()`, dont le banc ne joue pas le rendu distant
		Document::model()->insert($eDocument);

		return $eFinancialYear;

	}

	/** Un exercice qui porte sa feuille de comptage et le procès-verbal de l'affectation de son résultat. */
	private function createFinancialYearFiles(): FinancialYear {

		$eFinancialYear = $this->createFinancialYear();

		// Sans `FileLib::store()`, qui exige un envoi HTTP
		FileLib::save($eFinancialYear, FileLib::TYPE_INVENTORY, 'comptage.pdf', 'Comptage du banc');
		FileLib::save($eFinancialYear, FileLib::TYPE_ALLOCATION, 'proces-verbal.pdf', 'Procès-verbal du banc');

		return $eFinancialYear;

	}

	/** Un exercice dont les écritures viennent d'un FEC importé : une vente encaissée en banque. */
	private function createFinancialYearImported(): FinancialYear {

		$eFinancialYear = $this->createFinancialYear(['openDate' => '2028-01-01', 'hasOpeningBalance' => TRUE]);

		FinancialYearLib::deleteCache($this->eStructure);

		$eImport = $this->createImport(Import::CREATED, implode("\n", [
			'JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit',
			'VEN|Ventes|1|20280301|51200000|Banque|||BANC-1|20280301|Encaissement du banc|100,00|0,00',
			'VEN|Ventes|1|20280301|70100000|Ventes|||BANC-1|20280301|Vente du banc|0,00|100,00',
		]), eFinancialYear: $eFinancialYear);

		ImportLib::treatImport($this->eStructure, ImportLib::getById($eImport['id']));

		$this->assertEquals(Import::DONE, ImportLib::getById($eImport['id'])['status'], 'contrôle du décor : le fichier est écrit');

		return $eFinancialYear;

	}

	/** Un exercice qui porte un emprunt et le tableau d'amortissement qui le justifie. */
	private function createFinancialYearLoan(): FinancialYear {

		$eFinancialYear = $this->createFinancialYear(['openDate' => '2028-01-01', 'hasOpeningBalance' => TRUE]);

		$this->createOperations($eFinancialYear, '46700000', self::ACCOUNT_LOAN);

		FileLib::save($eFinancialYear, FileLib::TYPE_LOAN, 'tableau.pdf', 'Tableau du banc', self::ACCOUNT_LOAN);

		return $eFinancialYear;

	}

	/** Un exercice rouvert dont une somme reste en compte d'attente : la page ne montre que les défauts. */
	private function createFinancialYearUnbalanced(): FinancialYear {

		$eFinancialYear = $this->createFinancialYear(['openDate' => '2028-01-01', 'hasOpeningBalance' => TRUE, 'closeDate' => '2029-01-15']);

		$this->createOperations($eFinancialYear, '47100000', self::ACCOUNT_LOAN);

		return $eFinancialYear;

	}

	/** Une écriture de 1 000 € sur l'exercice, par le chemin du formulaire de saisie. */
	private function createOperations(FinancialYear $eFinancialYear, string $accountLabelDebit, string $accountLabelCredit): void {

		FinancialYearLib::deleteCache($this->eStructure);

		$fw = new \FailWatch();

		$cOperation = \journal\OperationLib::prepareOperations($this->eStructure, [
			'financialYear' => $eFinancialYear['id'],
			'date' => ['2028-03-02', '2028-03-02'],
			'accountNumber' => [rtrim($accountLabelDebit, '0'), rtrim($accountLabelCredit, '0')],
			'accountLabel' => [$accountLabelDebit, $accountLabelCredit],
			'description' => ['Écriture du banc', 'Écriture du banc'],
			'document' => ['', ''],
			'thirdParty' => ['', ''],
			'type' => [\journal\Operation::DEBIT, \journal\Operation::CREDIT],
			'amount' => [1000.0, 1000.0],
			'vatRate' => [0.0, 0.0],
			'vatValue' => [0.0, 0.0],
		]);

		$this->assertTrue(($fw->ok() and $cOperation->notEmpty()), json_encode($fw->get()));

	}

	private function createImport(string $status, string $content = '', array $rules = [], FinancialYear $eFinancialYear = new FinancialYear()): Import {

		$eImport = new Import([
			'financialYear' => $eFinancialYear->empty() ? $this->findFinancialYearByYear('2026') : $eFinancialYear,
			'filename' => 'banc.txt',
			'status' => $status,
			'content' => $content,
			'createdBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
		]);

		// Sans règles données, la colonne garde la valeur par défaut que l'insertion lui pose : le schéma la refuse à NULL
		if($rules !== []) {
			$eImport['rules'] = $rules;
		}

		// Insertion directe : un import naît du dépôt d'un FEC et prend son statut de la file qui le traite ; le banc n'a
		// besoin que de la ligne, pas du fichier que build() aurait lu
		Import::model()->insert($eImport);

		return $eImport;

	}

	/**
	 * F1, dont un import attend les réponses de l'utilisateur : le lot que `fec:doImport` reprend. Le lot relit le
	 * séparateur du fichier sur sa ligne d'en-tête (`ImportLib::extractDelimiter()`), et les règles que la lecture du
	 * fichier pose : le fichier porte son en-tête seul, et des règles vides.
	 */
	private function createImportLot(): \structure\Structure {

		$this->createImport(Import::FEEDBACK_REQUESTED, implode("\t", FecLib::getHeader(FALSE))."\n", ['journaux' => [], 'comptes' => [], 'paiements' => [], 'tiers' => []]);

		return $this->eStructure;

	}

	/** Le FEC d'une archive manuelle de janvier 2026, calculé comme le produit le calcule sur les écritures de la période. */
	private function createArchiveDocument(): ArchiveDocument {

		$eArchive = new Archive([
			'financialYear' => $this->findFinancialYearByYear('2026'),
			'from' => '2026-01-01',
			'to' => '2026-01-31',
			'reason' => Archive::MANUAL,
			'createdBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
			'documents' => [ArchiveSetting::FEC],
		]);

		// Sans build() : il aurait vérifié que janvier tombe dans l'exercice 2026 que le banc vient de lire, et le motif
		// MANUAL ne se poste pas (`ArchiveLib::getPropertiesCreate()`)
		ArchiveLib::create($eArchive);

		return ArchiveDocument::model()
			->select(ArchiveDocument::getSelection())
			->whereArchive($eArchive)
			->whereType(ArchiveSetting::FEC)
			->get();

	}

	private function createInventory(): Inventory {

		$eInventory = new Inventory([
			'financialYear' => $this->findFinancialYearByYear('2026'),
			'accountLabel' => '31000000',
			'value' => 100.0,
			'variationAccountLabel' => '60310000',
			'createdBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
		]);

		// Insertion directe : une ligne d'inventaire s'écrit par doUpdateCollection, qui exige un exercice terminé ; build()
		// n'aurait vérifié que la forme des deux comptes, posés ici sur des classes de stock et de variation valides
		Inventory::model()->insert($eInventory);

		return $eInventory;

	}

}
?>
