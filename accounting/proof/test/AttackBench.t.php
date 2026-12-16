<?php
namespace proof;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';
require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Le banc d'attaque des justificatifs (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque
 * route d'écriture ou de lecture de `proof` qui désigne un élément, contre un élément de F1 joué par l'administrateur
 * de F2 et par un lecteur qui n'est pas membre de F1.
 *
 * Il hérite du décor des justificatifs (`ProofFixtureTest`) pour les justificatifs ouverts à F1, le dépôt tel que la
 * page le fait et les rattachements.
 *
 * Lancement : dev/test package=proof file=AttackBench
 */
class AttackBenchTest extends ProofFixtureTest {

	use \structure\AttackBenchFixture;
	use \structure\StructureConnectionFixture;

	const PAGES = ['accounting/proof/page'];

	const MODULES = [
		Asset::class,
		Cash::class,
		Cashflow::class,
		File::class,
		Folder::class,
		Operation::class,
		OperationMissing::class,
		Proof::class,
	];

	const UNCOVERED = [];

	/**
	 * « Mes justificatifs » ne s'ouvre qu'aux dépôts de qui la demande (`Proof::canReadDeposit()`), le témoin y joue
	 * donc un dépôt à lui. La restauration et la purge ne se demandent qu'à un justificatif mis à la corbeille. Le
	 * téléchargement du justificatif entier vide les tampons de sortie puis y écrit le fichier : le témoin y joue un
	 * justificatif dont les fichiers sont effacés, et la route s'arrête avant.
	 */
	const ELEMENTS = [
		'proof/mine:doRead' => 'proofMine',
		'proof/mine:doDelete' => 'proofMine',
		'proof/mine:doDeleteFile' => 'fileMine',
		'proof/proof:doRestore' => 'proofDeleted',
		'proof/proof:doPurge' => 'proofDeleted',
		'proof/mine:index' => 'proofMine',
		'proof/mine:content' => 'proofMine',
		'proof/mine:checkReading' => 'proofMine',
		'proof/mine:download' => 'proofMineErased',
		'proof/mine:contentFile' => 'fileMine',
		'proof/mine:downloadFile' => 'fileMine',
		'proof/proof:download' => 'proofErased',
		'proof/proof:compare' => 'proofDuplicate',
		'proof/proof:doAccept' => 'proofSuggested',
		'proof/proof:doReject' => 'proofSuggested',
		'proof/proof:doBankStatement' => 'proofBankStatement',
	];

	/**
	 * L'écran d'où vient le geste, que ces routes exigent avant de rien lire : sans lui le témoin s'arrête à `Origin`.
	 * Le rangement groupé poste le dossier où ranger, un dossier de F1 (`getInput()`). La liste ne s'ouvre sur le dossier
	 * désigné que par l'onglet qui le nomme (`tab`) : sans lui, elle montre l'onglet à traiter sans lire le dossier, et
	 * la recherche de même. Le choix de l'associé exige un exercice de la base postée, celui de F1 (`getInput()`).
	 * Une proposition s'accepte ou s'écarte sur le justificatif qui la porte, celui de la route. Un relevé bancaire part
	 * vers un compte de F1 (`getInput()`).
	 */
	const INPUTS = [
		'proof/proof:doAccept' => ['origin' => 'read', 'suggestion' => 'suggestionProposed'],
		'proof/proof:doReject' => ['origin' => 'read', 'suggestion' => 'suggestionProposed'],
		'proof/proof:candidates' => ['target' => 'cashflow'],
		'proof/proof:compare' => ['source' => Distinct::PROOF],
		'proof/proof:doDeleteFile' => ['origin' => 'read'],
		'proof/proof:doCreateFile' => ['origin' => 'read'],
		'proof/index:/@/justificatifs:doUpdateFolderBatch' => ['folder' => 'folderNew'],
		'proof/index:/@/justificatifs' => ['tab' => 'customFolder'],
		'proof/index:query' => ['tab' => 'customFolder'],
		'proof/writing:selectPaidBy' => ['index' => '0', 'paidBy' => WritingLib::EMPLOYEE_CLASS],
		'proof/writing:selectAssociate' => ['index' => '0', 'financialYear' => 'financialYearF1'],
		'proof/operationMissing:doCreate' => ['hash' => 'purchaseGroup', 'reason' => OperationMissing::LOST],
		'proof/batch:correct' => ['property' => 'nature'],
		'proof/batch:doCorrect' => ['property' => 'nature', 'value' => Proof::OTHER],
		'proof/batch:doWriting' => ['pattern' => 'patternF1'],
		'proof/proof:doBankStatement' => ['bankAccount' => 'bankAccountF1'],
	];

	/**
	 * Les routes `->post()` rejouées, route => [élément, champ qui le désigne]. Une page ne s'ajoute qu'à un
	 * justificatif en image, un PDF portant déjà toutes les siennes (`File::acceptCreate()`), et s'ajoute ici sans
	 * fichier dans `$_FILES` : le témoin passe les contrôles du justificatif et s'arrête à `build()` sur le contenu
	 * absent, sans rien écrire.
	 *
	 * Trois lectures servies en POST rejouées de même : la recherche de justificatifs ouverte sur un dossier, le payeur
	 * choisi pour un justificatif lu (un salarié, `421`, payeur admis comme dans
	 * `WritingJournalTest::testPaidByOutsideTheListIsRefused()`), l'associé choisi sur un exercice de F1. Le choix du
	 * payeur lit aussi, quand il désigne un associé, celui de `associate`, sans garde, dans la base de la structure postée.
	 */
	const POSTS = [
		'proof/index:/@/justificatifs:doAttachBatch' => [Proof::class, 'ids'],
		'proof/index:/@/justificatifs:doUpdateFolderBatch' => [Proof::class, 'ids'],
		'proof/mine:doCreateFile' => ['proofMineImage', 'proof'],
		'proof/proof:doCreateFile' => ['proofImage', 'proof'],
		'proof/index:query' => [Folder::class, 'customFolder'],
		'proof/writing:selectPaidBy' => ['proofRead', 'proof'],
		'proof/writing:selectAssociate' => [\thirdParty\ThirdParty::class, 'thirdParty'],
		'proof/mine:doCreate' => [\structure\Structure::class, 'structure'],
		'proof/proof:doCreate' => [\structure\Structure::class, 'structure'],
		'proof/batch:doWriting' => [Proof::class, 'ids'],
		'proof/batch:doCorrect' => [Proof::class, 'ids'],
		'proof/batch:doTrash' => [Proof::class, 'ids'],
	];

	const ATTACK_A_ONLY = [
		'proof/index:/@/justificatifs:doAttachBatch' => 'les justificatifs se lisent dans la base de la structure postée, et un identifiant absent y est ignoré sans refus : en (b), B ne touche que sa propre base, et la réponse se lirait comme un passage',
		'proof/index:/@/justificatifs:doUpdateFolderBatch' => 'les justificatifs se lisent dans la base de la structure postée, et un identifiant absent y est ignoré sans refus : en (b), B ne touche que sa propre base, et la réponse se lirait comme un passage',
		'proof/batch:doWriting' => 'les justificatifs se lisent dans la base de la structure postée, et un identifiant absent y est ignoré sans refus : en (b), B ne touche que sa propre base, et la réponse se lirait comme un passage',
		'proof/batch:doCorrect' => 'les justificatifs se lisent dans la base de la structure postée, et un identifiant absent y est ignoré sans refus : en (b), B ne touche que sa propre base, et la réponse se lirait comme un passage',
		'proof/batch:doTrash' => 'les justificatifs se lisent dans la base de la structure postée, et un identifiant absent y est ignoré sans refus : en (b), B ne touche que sa propre base, et la réponse se lirait comme un passage',
		'proof/index:/@/justificatifs:zip' => 'l\'exercice se lit dans la base de la structure postée, où B lirait légitimement l\'exercice de même numéro de F2',
		'proof/mine:doCreate' => 'le justificatif se dépose dans la structure postée, que la garde du constructeur (canReadDepositProof, acceptProof) et canCreate bornent',
		'proof/proof:doCreate' => 'le justificatif se dépose dans la structure postée, que la garde du constructeur (canProof) et canCreate bornent',
		'proof/folder:doCreate' => 'le dossier se crée dans la structure postée, que la garde du constructeur borne (canProof)',
		'proof/index:/@/justificatifs:archive' => 'la page ne désigne que la structure postée, la liste des exercices de la structure ouverte dont les justificatifs s\'archivent, bornée par la garde du constructeur (canProof) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'proof/mine:/@/mes-justificatifs' => 'la page ne désigne que la structure postée, les dépôts de l\'utilisateur connecté dans la structure ouverte, bornés par la garde du constructeur (canReadDepositProof, acceptProof) et par l\'auteur dans la requête (DepositLib::getByDepositor()) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'proof/readOffer:index' => 'la page ne désigne que la structure postée, la page de l\'offre de lecture de la structure ouverte, bornée par la garde du constructeur (canProof) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [];

	const BREACHES = [];

	const UNJUDGED = [
		'proof/index:/@/justificatifs:zip' => 'refus du témoin choisi par le banc, qui lui poste un exercice que F1 n\'a pas, et qui ne basculera jamais : un témoin qui passe écrit l\'archive par readfile() après avoir vidé tous les tampons de sortie, dans la sortie du lanceur de tests. (a) et (c) ne jugent rien, un NotExistsAction comptant pour un refus d\'où qu\'il vienne. Se lève quand la route rendra l\'archive sans vider les tampons',
	];

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/**
	 * Les créations d'un dossier libre et d'une marque « justificatif manquant » sur un groupe d'écritures de
	 * `INPUTS`, dans la structure postée.
	 */
	protected static function getCreateRoutes(): array {
		return [
			'proof/folder:doCreate' => [\structure\Structure::class, 'structure'],
			'proof/operationMissing:doCreate' => [\structure\Structure::class, 'structure'],
		];
	}

	/**
	 * Les routes `->get()` rejouées : la liste ouverte sur un dossier, l'archive d'un exercice, et les deux relectures
	 * des justificatifs en lecture, désignés par leurs identifiants.
	 */
	protected static function getGetRoutes(): array {
		return [
			'proof/index:/@/justificatifs' => [Folder::class, 'customFolder'],
			'proof/index:/@/justificatifs:zip' => ['financialYearAbsent', 'financialYear'],
			'proof/index:checkReading' => [Proof::class, 'ids'],
			'proof/mine:checkReadingList' => ['proofMine', 'ids'],
			'proof/batch:writing' => [Proof::class, 'ids'],
			'proof/batch:correct' => [Proof::class, 'ids'],
			'proof/batch:trash' => [Proof::class, 'ids'],
			// Les pages de la structure postée, rejouées sur F1 elle-même (ATTACK_A_ONLY)
			'proof/index:/@/justificatifs:archive' => [\structure\Structure::class, 'structure'],
			'proof/mine:/@/mes-justificatifs' => [\structure\Structure::class, 'structure'],
			'proof/readOffer:index' => [\structure\Structure::class, 'structure'],
		];
	}

	/**
	 * Le dossier se cherche parmi ceux de la structure ouverte, et les justificatifs dans sa base, celle de B en (b),
	 * où ceux de A ne sont pas : la liste retombe sur l'onglet à traiter, les relectures ne rendent rien. Seules (a) et
	 * (c) éprouvent ces routes, par la garde du constructeur (`canProof`, `canReadDepositProof`).
	 */
	protected function getBoundedInAttackB(): array {
		return [
			'proof/index:/@/justificatifs' => 'le dossier se cherche parmi ceux de B, où celui de A n\'est pas : la page montre l\'onglet à traiter de B',
			'proof/index:checkReading' => 'justificatifs lus dans la base de B, où ceux de A n\'existent pas : la route ne rend rien',
			'proof/batch:writing' => 'justificatifs lus dans la base de B, où ceux de A n\'existent pas : le panneau ne vérifie aucun justificatif',
			'proof/batch:correct' => 'justificatifs lus dans la base de B, où ceux de A n\'existent pas : le panneau ne vérifie aucun justificatif',
			'proof/batch:trash' => 'justificatifs lus dans la base de B, où ceux de A n\'existent pas : le panneau ne vérifie aucun justificatif',
			'proof/mine:checkReadingList' => 'dépôts lus dans la base de B, où ceux de A n\'existent pas : la route ne rend rien',
			'proof/index:query' => 'le dossier se lit dans la base de B, où celui de A n\'est pas : la recherche rend les justificatifs de B',
			'proof/writing:selectPaidBy' => 'justificatif lu dans la base de B, où celui de A n\'est pas : la route refuse par NotExpectedAction, levée dans sa fonction, sans rien lire de A',
			'proof/writing:selectAssociate' => 'tiers et exercice lus dans la base de B, où le tiers de A n\'est pas : la route rend la ligne de B, ou refuse sur un exercice que B n\'a pas',
		];
	}

	/** Les témoins arrêtés dans l'action, avec ce qui leur manque pour aller au bout. */
	protected static function getWitnessStopped(): array {
		return [
			'proof/mine:download' => 'rejeu : le justificatif entier s\'écrit dans la sortie du lanceur de tests après avoir vidé ses tampons ; le banc joue un justificatif dont les fichiers sont effacés',
			'proof/proof:download' => 'rejeu : le justificatif entier s\'écrit dans la sortie du lanceur de tests après avoir vidé ses tampons ; le banc joue un justificatif dont les fichiers sont effacés',
		];
	}

	/** Le justificatif de `proofSuggested`, dont `suggestionProposed` lit la proposition. */
	private Proof $eProofSuggested;

	public function setUp(): void {

		parent::setUp();

		$this->setUpAttackers();

	}

	/**
	 * Une trame d'achat de F1 à une ligne de charge, comme l'écran la crée : sans elle, le lot entier se refuse
	 * avant de rien écrire, et le témoin de `proof/batch:doWriting` s'arrêterait là.
	 */
	private function createPattern(): \journal\Pattern {

		$fw = new \FailWatch();

		$ePattern = new \journal\Pattern();
		$ePattern->build(\journal\PatternLib::getPropertiesCreate('fromOperations'), [
			'name' => 'Trame du banc '.uniqid(),
			'privateShare' => NULL,
			'privateAccountNumber' => NULL,
			'privateAccountLabel' => NULL,
			'accountNumber' => ['606'],
			'accountLabel' => [\account\AccountLabelLib::pad('606')],
			'description' => [NULL],
			'type' => [\journal\Operation::DEBIT],
			'amountMode' => [\journal\PatternLine::FULL],
			'amountValue' => [NULL],
			'amountFixed' => [NULL],
			'vatRate' => [NULL],
			'vatCoefficient' => [NULL],
			'vatRule' => [NULL],
			'lineId' => [''],
		]);

		$this->assertEquals([], array_column($fw->get(), 1), 'la trame du banc est acceptée');

		\journal\PatternLib::create($ePattern);

		return $ePattern;

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testAsset(): void {
		$this->attackModule(Asset::class);
	}

	public function testCash(): void {
		$this->attackModule(Cash::class);
	}

	public function testCashflow(): void {
		$this->attackModule(Cashflow::class);
	}

	public function testFile(): void {
		$this->attackModule(File::class);
	}

	public function testFolder(): void {
		$this->attackModule(Folder::class);
	}

	public function testOperation(): void {
		$this->attackModule(Operation::class);
	}

	public function testOperationMissing(): void {
		$this->attackModule(OperationMissing::class);
	}

	public function testProof(): void {
		$this->attackModule(Proof::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected function getInput(string $name, mixed $value): mixed {

		return match($value) {
			'folderNew' => $this->createFolder()['id'],
			'financialYearF1' => $this->getFinancialYear()['id'],
			'purchaseGroup' => $this->createPurchaseGroup(12.0),
			'patternF1' => $this->createPattern()['id'],
			'bankAccountF1' => $this->getBankAccount()['id'],
			'suggestionProposed' => $this->fabricate('suggestionProposed')['id'],
			default => $value,
		};

	}

	/** La marque d'un groupe d'écritures de A, créée dans F2, la structure de B : le groupe se cherche dans la base ouverte. */
	protected static function getStructureFields(): array {
		return [
			'proof/operationMissing:doCreate' => 'structure',
		];
	}

	/** `OperationMissing::acceptCreate()` refuse le groupe de A sans le nommer, et admet le même groupe de F2. */
	protected function getAimedOwnInput(string $key): array {

		return match($key) {
			'proof/operationMissing:doCreate' => ['hash' => $this->inStructure(\structure\StructureLib::getById(\structure\FixtureLib::F2), fn() => $this->createPurchaseGroup(12.0))],
			default => [],
		};

	}

	protected function createElement(string $element): \Element {

		return match($element) {
			Asset::class => $this->createProofAsset(),
			Cash::class => $this->createProofCash(),
			Cashflow::class => $this->createProofCashflow(),
			File::class => $this->createFile(),
			Folder::class => $this->createFolder(),
			Operation::class => $this->createProofOperation(),
			OperationMissing::class => $this->createOperationMissing(),
			Proof::class => $this->depositOk(),
			\thirdParty\ThirdParty::class => $this->createThirdPartyByName('Tiers du banc '.uniqid()),
			'proofMine' => $this->depositByWitness(),
			'proofMineImage' => $this->depositByWitness(self::getImage('jpeg'), 'ticket.jpg'),
			'proofImage' => $this->depositOk(self::getImage('jpeg'), 'ticket.jpg'),
			'proofRead' => $this->createProofRead(),
			'proofBankStatement' => $this->createProofBankStatement(),
			'proofDuplicate' => $this->createProofDuplicate(),
			'proofSuggested' => $this->eProofSuggested = $this->createProofSuggested(),
			'suggestionProposed' => SuggestionLib::getByProof($this->eProofSuggested)->first(),
			'fileMine' => $this->depositByWitness()['cFile']->first(),
			'proofDeleted' => $this->createProofDeleted(),
			'proofErased' => $this->eraseFiles($this->depositOk()),
			'proofMineErased' => $this->eraseFiles($this->depositByWitness()),
			'financialYearAbsent' => $this->getFinancialYearAbsent(),
			\structure\Structure::class => \structure\StructureLib::getById(\structure\FixtureLib::F1),
		};

	}

	/**
	 * Un exercice que F1 n'a pas : l'archive refuse le témoin avant de la construire (`proof/index:/@/justificatifs:zip`
	 * dans `UNJUDGED`).
	 */
	private function getFinancialYearAbsent(): \financialYear\FinancialYear {

		$ids = \financialYear\FinancialYearLib::getAll()->getIds();

		return new \financialYear\FinancialYear(['id' => max($ids) + 1]);

	}

	/** Un justificatif lu, daté de l'exercice de F1 : le payeur ne se choisit que sur un justificatif qui s'écrit. */
	private function createProofRead(): Proof {

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['date'] = $this->getFinancialYear()['startDate'];
		$eProof['amount'] = 144.66;
		$eProof['vatByRate'] = [['rate' => 20, 'base' => 120.55, 'amount' => 24.11]];
		$eProof['currency'] = 'EUR';

		// Sans build() : la lecture du justificatif vient du modèle de langue, que le banc n'appelle pas
		ProofLib::update($eProof, ['reading', 'date', 'amount', 'vatByRate', 'currency']);

		return $eProof;

	}

	/**
	 * Un relevé bancaire que rien n'a envoyé, faute de compte désigné : la fiche propose d'en choisir un. Son fichier,
	 * dont Ghostscript ne compte aucune page, fait refuser l'import au dépôt sans rien ranger sur le disque ni rien
	 * pousser dans la file : le témoin va au bout, refus écrit sur le justificatif.
	 */
	private function createProofBankStatement(): Proof {

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = Proof::BANK_STATEMENT;
		$eProof['bankImportRefusal'] = Proof::ACCOUNT;

		// Sans build() : la nature vient du modèle de langue, que le banc n'appelle pas, et le refus de l'envoi
		ProofLib::update($eProof, ['reading', 'nature', 'bankImportRefusal']);

		return $eProof;

	}

	/** Un justificatif lu, à qui la recherche propose l'opération bancaire du même jour et du même montant. */
	private function createProofSuggested(): Proof {

		$this->createBankCashflow(\bank\Cashflow::DEBIT, -144.66, 'Achat du banc', $this->getFinancialYear()['startDate']);

		$eProof = $this->createProofRead();

		$this->assertTrue(SuggestionLib::getByProof($eProof)->notEmpty(), 'contrôle du décor : l\'opération bancaire est proposée au justificatif');

		return $eProof;

	}

	/** Le second de deux justificatifs lus avec le même nom, le même jour et le même montant : le doublon du premier. */
	private function createProofDuplicate(): Proof {

		$name = 'Fournisseur du banc '.uniqid();

		foreach([$this->createProofRead(), $this->createProofRead()] as $eProof) {

			$eProof['thirdPartyName'] = $name;

			// Sans build(), comme `createProofRead()` : le nom vient de la lecture
			ProofLib::update($eProof, ['thirdPartyName']);

		}

		$this->assertTrue(ProofLib::getById($eProof['id'])['duplicateOf']->notEmpty(), 'contrôle du décor : le second justificatif est le doublon du premier');

		return $eProof;

	}

	private function createProofAsset(): Asset {

		$this->attachAsset($this->depositOk(), $this->createAsset());

		return Asset::model()->select(Asset::getSelection())->sort(['id' => SORT_DESC])->get();

	}

	private function createProofCash(): Cash {

		$eCash = $this->createCashForProof($this->createRegisterOpen(1000.0), \cash\Cash::BUY_MANUAL, 12.0, 'Achat du banc');

		$fw = $this->attachCash($this->depositOk(), $eCash);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		return Cash::model()->select(Cash::getSelection())->whereCash($eCash)->get();

	}

	private function createProofCashflow(): Cashflow {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -12.0, 'Opération du banc');

		$fw = $this->attachCashflow($this->depositOk(), $eCashflow);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		return Cashflow::model()->select(Cashflow::getSelection())->whereCashflow($eCashflow)->get();

	}

	private function createFile(): File {

		return $this->depositOk()['cFile']->first();

	}

	private function createFolder(): Folder {

		$eFolder = new Folder();

		$fw = new \FailWatch();
		$eFolder->build(FolderLib::getPropertiesCreate(), ['name' => 'Dossier du banc '.random_int(1000, 9999)]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		FolderLib::create($eFolder);

		return $eFolder;

	}

	private function createProofOperation(): Operation {

		$hash = $this->createPurchaseGroup(12.0);

		$fw = $this->attachOperation($this->depositOk(), $hash);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		return Operation::model()->select(Operation::getSelection())->whereHash($hash)->get();

	}

	private function createOperationMissing(): OperationMissing {

		$eOperationMissing = new OperationMissing(['hash' => $this->createPurchaseGroup(12.0)]);

		$fw = new \FailWatch();
		$eOperationMissing->build(OperationMissingLib::getPropertiesCreate(), ['reason' => OperationMissing::LOST, 'reasonText' => '']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		OperationMissingLib::create($eOperationMissing);

		return $eOperationMissing;

	}

	/** Un dépôt de l'administrateur de F1, le témoin du banc, comme « Mes justificatifs » le fait. */
	private function depositByWitness(?string $content = NULL, string $name = 'ticket.pdf'): Proof {

		$eUserOnline = \user\ConnectionLib::getOnline();

		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail('decor.f1.admin@example.org'));

		try {
			return $this->depositOk($content, $name);
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

	private function createProofDeleted(): Proof {

		$eProof = $this->depositOk();

		ProofLib::delete($eProof);

		$this->assertEquals(Proof::DELETED, ProofLib::getById($eProof['id'])['status'], 'contrôle du décor : le justificatif est à la corbeille');

		return $eProof;

	}

	/**
	 * Un justificatif dont les fichiers n'ont plus d'empreinte : `FileLib::write()` n'a rien à écrire, et le
	 * téléchargement lève `NotExistsAction` avant de vider les tampons de sortie du lanceur.
	 */
	private function eraseFiles(Proof $eProof): Proof {

		FileLib::eraseByProof($eProof);

		return $eProof;

	}

}
?>
