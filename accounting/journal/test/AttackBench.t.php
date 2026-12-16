<?php
namespace journal;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';
require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Le banc d'attaque du journal (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque route
 * d'écriture ou de lecture de `journal` qui désigne un élément, contre un élément de F1 joué par l'administrateur de F2
 * et par un lecteur qui n'est pas membre de F1.
 *
 * Lancement : dev/test package=journal file=AttackBench
 */
class AttackBenchTest extends \account\AccountingTest {

	use \structure\AttackBenchFixture;
	use \structure\StructureConnectionFixture;

	const PAGES = ['accounting/journal/page'];

	const MODULES = [
		JournalCode::class,
		Operation::class,
		Pattern::class,
	];

	const UNCOVERED = [];

	const ELEMENTS = [];

	/**
	 * Ce que les routes lisent de l'élément sous un autre nom que son identifiant, et ce que le témoin poste en plus
	 * pour atteindre l'écriture ou l'écran : le groupe d'écritures par son `hash` et ses lignes par `id[]`, les
	 * opérations bancaires par `cashflow[]` avec l'écriture et le tiers qu'on leur rattache, la ligne du solde des tiers
	 * par sa clé, sur la vue d'un tiers comme sur le lettrage, les deux lignes à lettrer et la lettre à retirer
	 * (`getInput()`), et la propriété que la modification groupée ouvre, le journal, ou écrit, la pièce comptable, sans
	 * laquelle elle refuse.
	 */
	const INPUTS = [
		'journal/operation:doUpdate' => ['hash' => 'elementHash', 'id' => 'elementIds', 'financialYear' => 'elementFinancialYear'],
		'journal/operations:doAttach' => ['cashflow' => 'elementIds', 'operations' => 'attachOperations', 'thirdParty' => 'attachThirdParty'],
		'journal/thirdPartyBalance:/@/journal/comptes-de-tiers:doLetter' => ['thirdParty' => 'elementBalanceKey', 'ids' => 'letteringIds'],
		'journal/thirdPartyBalance:/@/journal/comptes-de-tiers:doUnletter' => ['thirdParty' => 'elementBalanceKey', 'lettering' => 'lettering'],
		'journal/thirdPartyBalance:/@/journal/comptes-de-tiers' => ['thirdParty' => 'elementBalanceKey'],
		'journal/operation:updatePropertyCollection' => ['property' => ['journalCode']],
		'journal/operation:doUpdateProperty' => ['property' => ['document'], 'document' => 'BANC-1'],
		'journal/operation:assetField' => ['accountLabel' => '6068'],
		'journal/operation:selectPattern' => ['amount' => '100', 'date' => '2026-08-07'],
		'journal/operation:doCreate' => [
			'financialYear' => 'financialYearNext',
			'date' => ['2027-03-02', '2027-03-02'],
			'accountNumber' => ['2154', '467'],
			'accountLabel' => ['21540000', '46700000'],
			'description' => ['Achat du banc', 'Achat du banc'],
			'document' => ['', ''],
			'thirdParty' => ['', ''],
			'type' => [Operation::DEBIT, Operation::CREDIT],
			'amount' => ['100', '100'],
			'vatRate' => ['0', '0'],
			'vatValue' => ['0', '0'],
		],
	];

	/**
	 * Les routes `->post()` rejouées, route => [élément, champ qui le désigne]. Les lectures servies au formulaire de
	 * saisie et aux recherches lisent d'autres clés, sans garde, dans la base de la structure postée, celle de B en (b),
	 * où celles de A ne sont pas : l'exercice de `financialYear` cherché parmi ceux de la structure (`book:query`), le
	 * tiers de `assetField` sous `form` `bank-cashflow-allocate` seul, le journal de `code` (`addOperation`), le
	 * justificatif de `proof` (`selectPattern`, que le banc ne poste pas, `WritingLib::isWritable()` le jugeant ensuite),
	 * le tiers de `operation:query`, `selectPattern` et `pattern:query`, l'opération bancaire de `pattern:query`.
	 */
	const POSTS = [
		// Le témoin ne poste aucune ligne : il passe les gardes du groupe et finit sur un groupe vide, sans éprouver
		// l'écriture des lignes. Une ligne postée bute sur `Operation::accountNumber.notExists`, que le décor du banc
		// ne sait pas encore satisfaire
		'journal/operation:doUpdate' => [Operation::class, 'id'],
		'journal/operations:doAttach' => ['cashflowWaiting', 'id'],
		'journal/thirdPartyBalance:/@/journal/comptes-de-tiers:doLetter' => ['operationsCustomer', 'id'],
		'journal/thirdPartyBalance:/@/journal/comptes-de-tiers:doUnletter' => ['operationsLettered', 'id'],
		'journal/balance:query' => [\financialYear\FinancialYear::class, 'financialYear'],
		'journal/book:query' => [\thirdParty\ThirdParty::class, 'thirdParty'],
		'journal/operation:assetField' => [Operation::class, 'id'],
		'journal/operation:selectAccount' => [\account\Account::class, 'account'],
		'journal/operation:selectThirdParty' => [\thirdParty\ThirdParty::class, 'thirdParty'],
		'journal/operation:addOperation' => [\thirdParty\ThirdParty::class, 'thirdParty'],
		'journal/operation:selectPattern' => [Pattern::class, 'pattern'],
		'journal/operation:query' => [\bank\Cashflow::class, 'cashflow'],
		'journal/operation:queryForDeferral' => ['financialYearEnded', 'financialYear'],
		'journal/operation:queryDescription' => [\thirdParty\ThirdParty::class, 'thirdParty'],
		'journal/operations:query' => [\financialYear\FinancialYear::class, 'financialYear'],
		'journal/operations:queryCashflowForAttach' => [Operation::class, 'operations[]'],
		'journal/pattern:query' => [Pattern::class, 'patternApplied'],
		'journal/operation:doCreate' => [\structure\Structure::class, 'structure'],
	];

	const ATTACK_A_ONLY = [
		'journal/balance:query' => 'l\'exercice se cherche parmi ceux de la structure postée (FinancialYearLib::getAll()), et un exercice porte le même identifiant dans la base de A et dans celle de B : en (b), B lirait sa propre balance, ce qu\'il a le droit de faire',
		'journal/operation:queryForDeferral' => 'l\'exercice se lit par son identifiant dans la base de la structure postée, puis acceptCheck et acceptAccountingWrite, et un exercice porte le même identifiant dans la base de A et dans celle de B : en (b), B chercherait dans son propre exercice, ce qu\'il a le droit de faire',
		'journal/operations:query' => 'l\'exercice se cherche parmi ceux de la structure postée (FinancialYearLib::getAll()), et un exercice porte le même identifiant dans la base de A et dans celle de B : en (b), B chercherait dans son propre livre-journal, ce qu\'il a le droit de faire',
		'journal/cashReceiptsBook:downloadPdf' => 'le tiers part signé avec la structure postée, et la page du PDF le relit dans sa base : en (b), B ferait imprimer son propre livre par le navigateur sans tête, ce qu\'il a le droit de faire et que le banc n\'appelle pas',
		'journal/operation:doUpdate' => 'le groupe se relit par son hash dans la base de la structure postée, et un hash absent y donne un groupe vide sans refus : en (b), B ne touche que sa propre base, où le groupe de A n\'existe pas, et la réponse se lirait comme un passage',
		'journal/journalCode:/@/journal/journalCode:doCreate' => 'le journal se crée dans la structure postée, que la garde du constructeur borne (canManageAccounting)',
		'journal/pattern:doCreate' => 'la trame se crée dans la structure postée, que la garde du constructeur borne (canManageAccounting)',
		'journal/pattern:doCreateFromOperations' => 'la trame se crée dans la structure postée, que la garde du constructeur borne (canManageAccounting)',
		'journal/balance:/@/journal/balance' => 'la page ne désigne que la structure postée, la balance de l\'exercice ouvert de la structure, cherché parmi les siens (loadFinancialYear()), bornée par la garde du constructeur (canAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'journal/incomeBook:/@/journal/livre-journal-des-recettes' => 'la page ne désigne que la structure postée, le livre d\'une année que la structure ouverte porte, bornée par la garde du constructeur (canAnalyzeAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'journal/journalCode:/@/journal/journalCode' => 'la page ne désigne que la structure postée, la liste des journaux de la structure ouverte, bornée par la garde du constructeur (canManageAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'journal/pattern:/@/journal/trames' => 'la page ne désigne que la structure postée, la liste des trames de la structure ouverte, filtrée sur un numéro de compte, bornée par la garde du constructeur (canManageAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'journal/purchaseBook:/@/journal/registre-des-achats' => 'la page ne désigne que la structure postée, le registre d\'une année que la structure ouverte porte, borné par la garde du constructeur (canAnalyzeAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [
		'Lecture servie en POST qui ne désigne aucun élément (doublon d\'un justificatif choisi jugé sans rien écrire, ligne neuve d\'une trame) : elle ne lit que la structure postée, bornée par la garde du constructeur (canManageAccounting), et par canProof et Proof::canCreate() pour le justificatif' => [
			'journal/operation:checkProof',
			'journal/pattern:addLine',
		],
	];

	const BREACHES = [];

	const UNJUDGED = [
		'journal/cashReceiptsBook:downloadPdf' => 'refus du témoin choisi par le banc, qui ne passe pas son exercice au livre des recettes pour cette route : un témoin qui passe ferait imprimer le livre par le navigateur sans tête (CashReceiptsBookLib::generatePdf()), un service que le banc n\'appelle pas. (a) et (c) ne jugent rien, le NotExistsAction du même constructeur les refusant sans la garde canAccounting. Se lève quand le banc saura tenir lieu du service d\'impression',
		'journal/incomeBook:/@/journal/livre-journal-des-recettes' => 'le témoin y est refusé, le livre n\'a aucune année chez F1, dont aucun exercice n\'est au micro-BA ni ne porte d\'activité annexe (IncomeBookLib::getYears()), à fabriquer en L7e-2',
		'journal/purchaseBook:/@/journal/registre-des-achats' => 'le témoin y est refusé, le registre n\'a aucune année chez F1, dont aucun exercice n\'est au micro-BA ni ne porte d\'activité annexe (PurchaseBookLib::getYears()), à fabriquer en L7e-2',
	];

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/** Les créations d'un journal et d'une trame, saisie ou tirée d'écritures, dans la structure postée. */
	protected static function getCreateRoutes(): array {
		return [
			'journal/journalCode:/@/journal/journalCode:doCreate' => [\structure\Structure::class, 'structure'],
			'journal/pattern:doCreate' => [\structure\Structure::class, 'structure'],
			'journal/pattern:doCreateFromOperations' => [\structure\Structure::class, 'structure'],
		];
	}

	/**
	 * Les routes `->get()` rejouées : les livres filtrés sur un tiers, le formulaire de modification groupée et le
	 * rattachement d'écritures désignées par leurs identifiants, et la vue d'un tiers du solde des tiers. Le livre-journal
	 * lit aussi une opération bancaire (`cashflow`), un exercice (`financialYearReset`) et une écriture (`operation`) que
	 * le banc ne poste pas : la garde du constructeur et la base de la structure postée les bornent comme le tiers.
	 */
	protected static function getGetRoutes(): array {
		return [
			'journal/book:/@/journal/grand-livre' => [\thirdParty\ThirdParty::class, 'thirdParty'],
			'journal/cashReceiptsBook:downloadPdf' => [\thirdParty\ThirdParty::class, 'thirdParty'],
			'journal/cashReceiptsBook:downloadXlsx' => ['thirdPartyCashReceipts', 'thirdParty'],
			'journal/cashReceiptsBook:downloadGeneralXlsx' => ['thirdPartyCashReceipts', 'thirdParty'],
			'journal/operation:updatePropertyCollection' => [Operation::class, 'ids'],
			'journal/operations:/@/journal/livre-journal' => [\thirdParty\ThirdParty::class, 'thirdParty'],
			'journal/operations:/journal/livre-journal' => [\thirdParty\ThirdParty::class, 'thirdParty'],
			'journal/operations:attach' => ['operationForAttach', 'ids'],
			'journal/thirdPartyBalance:/@/journal/comptes-de-tiers' => ['operationsCustomer', 'id'],
			// Les pages de la structure postée, rejouées sur F1 elle-même (ATTACK_A_ONLY)
			'journal/balance:/@/journal/balance' => [\structure\Structure::class, 'structure'],
			'journal/incomeBook:/@/journal/livre-journal-des-recettes' => [\structure\Structure::class, 'structure'],
			'journal/journalCode:/@/journal/journalCode' => [\structure\Structure::class, 'structure'],
			'journal/pattern:/@/journal/trames' => [\structure\Structure::class, 'structure'],
			'journal/purchaseBook:/@/journal/registre-des-achats' => [\structure\Structure::class, 'structure'],
		];
	}

	/**
	 * Le tiers se lit dans la base ouverte, celle de B en (b), où celui de A n'existe pas : le livre y retombe sur un
	 * filtre vide. La ligne du solde des tiers se cherche parmi celles de la structure ouverte, et l'écran retombe sur la
	 * liste quand elle n'y est pas. Le rattachement écrit l'astuce qu'il montre à B avant de chercher les écritures. Les
	 * lectures servies en POST lisent leur élément dans la base de B et rendent une vue sans lui. Seules (a) et (c)
	 * éprouvent ces routes, par la garde du constructeur (`canAccounting`, `canManageAccounting`, `canObserveAccounting`).
	 */
	protected function getBoundedInAttackB(): array {
		return [
			'journal/book:query' => 'tiers lu dans la base de B, où celui de A n\'existe pas : la recherche rend le filtre de B sans tiers, et ses comptes et ses tiers à partir de trois caractères tapés',
			'journal/operation:assetField' => 'écriture lue dans la base de B, où celle de A n\'existe pas : la route rend le champ d\'immobilisation d\'une ligne neuve',
			'journal/operation:selectAccount' => 'compte lu dans la base de B, où celui de A n\'existe pas : la route rend une ligne sans compte',
			'journal/operation:selectThirdParty' => 'tiers lu dans la base de B, où celui de A n\'existe pas : la route rend une ligne sans tiers',
			'journal/operation:addOperation' => 'tiers lu dans la base de B, où celui de A n\'existe pas : la route rend une ligne neuve sans tiers',
			'journal/operation:selectPattern' => 'trame lue dans la base de B, où celle de A n\'existe pas : la route rend la grille sans trame',
			'journal/operation:query' => 'opération bancaire lue dans la base de B, où celle de A n\'existe pas : la recherche ne rend aucune écriture',
			'journal/operation:queryDescription' => 'tiers lu dans la base de B, où celui de A n\'existe pas : la route ne propose aucun libellé',
			'journal/pattern:query' => 'trame lue dans la base de B, où celle de A n\'existe pas : la recherche rend les trames de B',
			'journal/book:/@/journal/grand-livre' => 'tiers lu dans la base de B, où celui de A n\'existe pas : la page montre le grand livre de B sans filtre',
			'journal/cashReceiptsBook:downloadXlsx' => 'tiers lu dans la base de B, où celui de A n\'existe pas : la route télécharge le livre de B sans filtre, ou refuse un exercice de B qui n\'est pas au livre des recettes',
			'journal/cashReceiptsBook:downloadGeneralXlsx' => 'tiers lu dans la base de B, où celui de A n\'existe pas : la route télécharge les écritures de B sans filtre, ou refuse un exercice de B qui n\'est pas au livre des recettes',
			'journal/operations:attach' => 'la route montre d\'abord une astuce à B, qu\'elle écrit sur son compte (TipLib::pickOne()), puis cherche les écritures dans la base de B, où celles de A n\'existent pas, et refuse la liste vide',
			'journal/operations:/@/journal/livre-journal' => 'tiers lu dans la base de B, où celui de A n\'existe pas : la page montre le livre-journal de B sans filtre',
			'journal/operations:/journal/livre-journal' => 'tiers lu dans la base de B, où celui de A n\'existe pas : la page montre le livre-journal de B sans filtre',
			'journal/thirdPartyBalance:/@/journal/comptes-de-tiers' => 'la ligne se cherche parmi celles de B, où celle de A n\'est pas : la page montre la liste des tiers de B',
		];
	}

	public function setUp(): void {

		parent::setUp();

		$this->setUpAttackers();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testJournalCode(): void {
		$this->attackModule(JournalCode::class);
	}

	public function testOperation(): void {
		$this->attackModule(Operation::class);
	}

	public function testPattern(): void {
		$this->attackModule(Pattern::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	/**
	 * `doAttach` ne lit les opérations bancaires postées que dans la base ouverte (`CashflowLib::getByIds()`) : celles
	 * d'une autre structure n'y sont pas, et la liste vide se refuse par le même échec qu'une liste non postée.
	 */
	protected function isRefusedResponse(\Throwable $thrown): bool {

		return (
			$thrown instanceof \FailAction and
			$thrown->getFailWatch()->has('Operation::cashflowRequiredForAttach')
		);

	}

	/** Le dernier élément fabriqué, celui de la route rejouée, dont `getInput()` lit les autres noms. */
	private \Element $eElementLast;

	/** Ce que la route rejouée poste en plus de son élément, fabriqué avec lui. */
	private array $inputs = [];

	/** L'horloge est avancée par `getFinancialYearEnded()`. */
	private bool $clockMoved = FALSE;

	/** L'exercice que `createThirdPartyCashReceipts()` a passé au livre des recettes, et sa tenue d'avant. */
	private array $financialYearRestored = [];

	/**
	 * Un groupe d'écritures de F2, la structure de B, sur l'exercice 2027 de A : seul exercice ouvert de F1 dont
	 * l'identifiant n'existe pas dans la base de F2, où celui de 2026 désignerait le sien (`getAimedOwnInput()`).
	 */
	protected static function getStructureFields(): array {
		return [
			'journal/operation:doCreate' => 'structure',
		];
	}

	protected static function getRolledBackInAimed(): array {
		return [
			'journal/operation:doCreate' => 'la page ouvre sa transaction avant de lire l\'exercice, et l\'annule quand OperationLib refuse celui que la base de B n\'a pas',
		];
	}

	/** Le même groupe sur l'exercice 2026 de F2, les dates avec lui : une écriture appartient à l'exercice de sa date. */
	protected function getAimedOwnInput(string $key): array {

		if($key !== 'journal/operation:doCreate') {
			return [];
		}

		$eFinancialYearNext = $this->findFinancialYearByYear('2027');

		return $this->inStructure(\structure\StructureLib::getById(\structure\FixtureLib::F2), function() use($eFinancialYearNext) {

			$this->assertTrue(\financialYear\FinancialYearLib::getById($eFinancialYearNext['id'])->empty(), 'l\'exercice 2027 de F1 a un homonyme dans la base de F2 : B y écrirait chez lui');

			return [
				'financialYear' => $this->findFinancialYearByYear('2026')['id'],
				'date' => ['2026-03-02', '2026-03-02'],
			];

		});

	}

	/** L'exercice de A n'est pas dans la base de B : tous les refus de la page sortent par la même ligne, seul le code le dit. */
	protected function isRefusedAimedResponse(string $key, \Throwable $thrown): bool {

		return (
			$key === 'journal/operation:doCreate' and
			$thrown instanceof \FailAction and
			$thrown->getFailWatch()->has('Operation::FinancialYear.notUpdatable')
		);

	}

	protected function createElement(string $element): \Element {

		// Les routes se rejouent l'une après l'autre dans la même transaction : la tenue posée pour un téléchargement du
		// livre des recettes fermerait aux suivantes le solde des tiers et le grand livre
		if($this->financialYearRestored !== []) {

			[$eFinancialYear, $values] = $this->financialYearRestored;

			// Sans le Lib, comme l'écriture qu'elle défait : la tenue revient à sa valeur lue avant, que l'écran refuse
			// de changer sur un exercice qui porte des écritures
			\financialYear\FinancialYear::model()
				->select(array_keys($values))
				->update($eFinancialYear, $values);

			\financialYear\FinancialYearLib::deleteCache(\structure\StructureLib::getById(\structure\FixtureLib::F1));

			$this->financialYearRestored = [];

		}

		// L'horloge avancée pour l'exercice échu revient à l'heure du serveur avant l'élément suivant
		if($this->clockMoved) {
			\Clock::reset();
			$this->clockMoved = FALSE;
		}

		$this->eElementLast = match($element) {
			JournalCode::class => $this->createJournalCode(),
			Operation::class => $this->createOperation(),
			Pattern::class => $this->createPattern(),
			'cashflowWaiting' => $this->createCashflowForAttach(),
			'operationsCustomer' => $this->createOperationsCustomer(FALSE),
			'operationsLettered' => $this->createOperationsCustomer(TRUE),
			\thirdParty\ThirdParty::class => $this->createThirdParty(),
			'thirdPartyCashReceipts' => $this->createThirdPartyCashReceipts(),
			'operationForAttach' => $this->createOperationForAttach(),
			\financialYear\FinancialYear::class => $this->findFinancialYearByYear('2026'),
			'financialYearEnded' => $this->getFinancialYearEnded(),
			\account\Account::class => $this->createAccount(),
			\bank\Cashflow::class => \cash\RegisterFixtureTest::createCashflow(\bank\Cashflow::DEBIT, -12.5, 'Prélèvement du banc'),
			\structure\Structure::class => \structure\StructureLib::getById(\structure\FixtureLib::F1),
		};

		return $this->eElementLast;

	}

	/**
	 * Les autres noms de l'élément de la route : la ligne du solde des tiers se désigne par la clé que la page
	 * recalcule sur l'exercice ouvert (`ThirdPartyBalanceLib::getByFinancialYear()`), celle dont le compte est celui de
	 * l'écriture fabriquée.
	 */
	protected function getInput(string $name, mixed $value): mixed {

		return match($value) {
			'elementHash' => $this->eElementLast['hash'],
			'elementIds' => [$this->eElementLast['id']],
			'elementFinancialYear' => $this->eElementLast['financialYear']['id'],
			'elementBalanceKey' => $this->getBalanceKey($this->eElementLast),
			'financialYearNext' => $this->findFinancialYearByYear('2027')['id'],
			'attachOperations', 'attachThirdParty', 'letteringIds', 'lettering' => $this->inputs[$value],
			default => $value,
		};

	}

	private function getBalanceKey(Operation $eOperation): string {

		$rows = $this->getBalanceRows();

		foreach($rows as $key => $row) {
			if(in_array($eOperation['accountLabel'], $row['accounts'], TRUE)) {
				return (string)$key;
			}
		}

		$this->assertFail('aucune ligne du solde des tiers ne porte le compte '.$eOperation['accountLabel'].' de l\'écriture du banc');

		return '';

	}

	/** Les lignes du solde des clients que la page relit, à sa date par défaut. */
	private function getBalanceRows(): array {

		$eFinancialYear = $this->getWitnessFinancialYear();

		return ThirdPartyBalanceLib::getByFinancialYear($eFinancialYear, ThirdPartyBalanceLib::CUSTOMER, ThirdPartyBalanceLib::getSituationDate($eFinancialYear, NULL), FALSE);

	}

	private function createThirdParty(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty();

		$fw = new \FailWatch();
		$eThirdParty->build(['name'], ['name' => 'Tiers du banc '.uniqid()]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	/** Un tiers de F1, dont l'exercice que le témoin ouvre passe au livre des recettes, seul où ses téléchargements s'ouvrent. */
	private function createThirdPartyCashReceipts(): \thirdParty\ThirdParty {

		$eFinancialYear = $this->getWitnessFinancialYear();

		$this->financialYearRestored = [$eFinancialYear, $eFinancialYear->extracts(['accountingMode', 'accountingType'])];

		// Sans le Lib : l'écran de l'exercice refuse de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()
			->select('accountingMode', 'accountingType')
			->update($eFinancialYear, ['accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS, 'accountingType' => \financialYear\FinancialYear::CASH]);

		// Les exercices se mémorisent pour la requête, que le rejeu partage avec le test
		\financialYear\FinancialYearLib::deleteCache(\structure\StructureLib::getById(\structure\FixtureLib::F1));

		return $this->createThirdParty();

	}

	/** Une écriture d'un exercice en trésorerie, seul régime où une écriture se rattache (`Operation::acceptCashflowLinkEdit()`). */
	private function createOperationForAttach(): Operation {

		// Sans le Lib : le régime se choisit à l'ouverture de l'exercice, dont le banc ne rejoue pas le formulaire
		\financialYear\FinancialYear::model()
			->select('accountingType')
			->update($this->findFinancialYearByYear('2026'), ['accountingType' => \financialYear\FinancialYear::CASH]);

		\financialYear\FinancialYearLib::deleteCache(\structure\StructureLib::getById(\structure\FixtureLib::F1));

		return $this->createOperation();

	}

	/**
	 * Une opération bancaire en attente au débit, avec ce que le témoin lui rattache : une charge du même montant et
	 * un tiers de F1. L'exercice 2026 passe en trésorerie, seul régime où une écriture se rattache à une opération
	 * bancaire (`Operation::acceptCashflowLinkEdit()`).
	 */
	private function createCashflowForAttach(): \bank\Cashflow {

		// Sans le Lib : le régime se choisit à l'ouverture de l'exercice, dont le banc ne rejoue pas le formulaire
		\financialYear\FinancialYear::model()
			->select('accountingType')
			->update($this->findFinancialYearByYear('2026'), ['accountingType' => \financialYear\FinancialYear::CASH]);

		// Les exercices se mémorisent pour la requête, que le rejeu partage avec le test
		\financialYear\FinancialYearLib::deleteCache(\structure\StructureLib::getById(\structure\FixtureLib::F1));

		$eThirdParty = new \thirdParty\ThirdParty();

		$fw = new \FailWatch();
		$eThirdParty->build(['name'], ['name' => 'Tiers du banc '.uniqid()]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		$this->inputs = [
			'attachOperations' => [$this->createOperation()['id']],
			'attachThirdParty' => $eThirdParty['id'],
		];

		$eCashflow = \cash\RegisterFixtureTest::createCashflow(\bank\Cashflow::DEBIT, -12.5, 'Prélèvement du banc');

		// Le compte bancaire porte la classe de la contrepartie que le rattachement écrit ; un relevé le pose à l'import
		\bank\Cashflow::model()
			->select('account')
			->update($eCashflow, ['account' => \bank\BankFixtureTest::createBankAccount()]);

		return $eCashflow;

	}

	/**
	 * Deux lignes ouvertes du compte client, au débit puis au crédit, qui se lettrent l'une l'autre ; lettrées d'avance
	 * pour la route qui retire la lettre. L'élément est la première.
	 */
	private function createOperationsCustomer(bool $lettered): Operation {

		$eFinancialYear = $this->getWitnessFinancialYear();
		$account = \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS;

		$eOperationDebit = $this->createOperation($account, $eFinancialYear, Operation::DEBIT);
		$eOperationCredit = $this->createOperation($account, $eFinancialYear, Operation::CREDIT);

		$ids = [$eOperationDebit['id'], $eOperationCredit['id']];

		$this->inputs = ['letteringIds' => $ids];

		if($lettered) {

			$row = $this->getBalanceRows()[$this->getBalanceKey($eOperationDebit)];

			$fw = new \FailWatch();
			$this->inputs['lettering'] = LetteringLib::letter($eFinancialYear, ThirdPartyBalanceLib::getOpenOperations($eFinancialYear, $row, $ids), $ids);
			$this->assertTrue($fw->ok(), json_encode($fw->get()));

		}

		return $eOperationDebit;

	}

	/**
	 * L'exercice 2026 de F1, échu et ouvert : la recherche des charges et produits constatés d'avance ne s'ouvre que sur
	 * un exercice qui se clôt (`FinancialYear::acceptCheck()`), et 2026 court encore tant que l'horloge n'a pas passé son
	 * dernier jour (`isClosingSimulation()`). L'horloge part au 15 janvier suivant le temps de la route.
	 */
	private function getFinancialYearEnded(): \financialYear\FinancialYear {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$this->setClock(date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 15 days')).' 10:00:00');
		$this->clockMoved = TRUE;

		return $eFinancialYear;

	}

	/** Un compte de charges neuf de 2026, sous l'auto-incrément des comptes de F1, que la base de F2 n'atteint pas. */
	private function createAccount(): \account\Account {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$number = 100;

		do {
			$class = '6068'.$number++;
		} while(\account\Account::model()->whereFinancialYear($eFinancialYear)->whereClass($class)->exists());

		$eAccount = new \account\Account([
			'financialYear' => $eFinancialYear,
			'class' => $class,
			'description' => 'Compte du banc',
			'visible' => TRUE,
			'status' => \account\Account::ACTIVE,
			'createdBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
		]);

		// Sans build(), comme le banc d'account : un compte de charges sur 2026, que build() aurait admis
		\account\AccountLib::create($eAccount);

		return $eAccount;

	}

	private function createJournalCode(): JournalCode {

		$eJournalCode = new JournalCode();

		$fw = new \FailWatch();
		$eJournalCode->build(['name', 'code'], ['name' => 'Journal du banc '.uniqid(), 'code' => 'Z'.strtoupper(substr(bin2hex(random_bytes(2)), 0, 3))]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		JournalCodeLib::create($eJournalCode);

		return $eJournalCode;

	}

	/**
	 * L'exercice que la page du solde des tiers ouvre pour le témoin : sans `financialYear` dans l'adresse, celui qu'il
	 * a regardé en dernier, sinon le plus récent (`FinancialYearLib::loadFinancialYear()`). Ses écritures s'y lisent.
	 */
	private function getWitnessFinancialYear(): \financialYear\FinancialYear {

		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail('decor.f1.admin@example.org'));

		try {
			return \financialYear\FinancialYearLib::loadFinancialYear(\structure\StructureLib::getById(\structure\FixtureLib::F1), FALSE);
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

	private function createOperation(string $account = '6068', \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear(), string $type = Operation::DEBIT): Operation {

		if($eFinancialYear->empty()) {
			$eFinancialYear = $this->findFinancialYearByYear('2026');
		}

		return OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => min(max('2026-08-07', $eFinancialYear['startDate']), $eFinancialYear['endDate']),
			'accountNumber' => $account,
			'accountLabel' => \account\AccountLabelLib::pad($account),
			'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'description' => 'Écriture du banc',
			'type' => $type,
			'amount' => 12.5,
		]);

	}

	private function createPattern(): Pattern {

		$ePattern = new Pattern();

		$fw = new \FailWatch();
		$ePattern->build(PatternLib::getPropertiesCreate(), ['name' => 'Trame du banc '.uniqid()]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		PatternLib::create($ePattern);

		return $ePattern;

	}

}
?>
