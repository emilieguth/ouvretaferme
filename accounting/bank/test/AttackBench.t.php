<?php
namespace bank;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';
require_once __DIR__.'/../../../base/structure/test/AttackBenchSecondFixture.php';

/**
 * Le banc d'attaque de la banque (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque route
 * d'écriture ou de lecture de `bank` qui désigne un élément, contre un élément de F1 joué par l'administrateur de F2 et
 * par un lecteur qui n'est pas membre de F1.
 *
 * Lancement : dev/test package=bank file=AttackBench
 */
class AttackBenchTest extends BankFixtureTest {

	use \structure\AttackBenchFixture;
	use \structure\AttackBenchSecondFixture;

	const PAGES = ['accounting/bank/page'];

	const MODULES = [
		Annotation::class,
		BankAccount::class,
		Cashflow::class,
		EmptyPeriod::class,
		Import::class,
		Reconciliation::class,
	];

	const UNCOVERED = [];

	const ELEMENTS = [
		'bank/account:doUpdateStatus' => 'bankAccountInactive',
		'bank/cashflow:selectWithoutProof' => 'cashflowMissingProof',
		'bank/cashflow:undoDelete' => 'cashflowDeleted',
		'bank/cashflow:doUpdateProofStatus' => 'cashflowDebit',
		'bank/cashflow:doDeallocate' => 'cashflowAllocated',
		'bank/import:doUpdateAccount' => 'importWithoutAccount',
		'bank/import:doImportPending' => 'importPending',
		'bank/import:doIgnorePending' => 'importPending',
		'bank/import:doDelete' => 'importRefused',
		'bank/cashflow:updateProofStatus' => 'cashflowDebit',
		'bank/cashflow:deAllocate' => 'cashflowAllocated',
		'bank/import:update' => 'importWithoutAccount',
		'bank/import:pending' => 'importPending',
		'bank/cashflow:attach' => 'cashflowCashAccounting',
		'bank/import:pdf' => 'importStatement',
	];

	/** Ce que le témoin poste pour aller au bout, une opération de caisse ou une facture reçue de F1 comprise (`getInput()`). */
	const INPUTS = [
		'bank/reconciliation:doAccounted' => ['invoicing' => 'invoicingReceived', 'paymentMethod' => 'methodPurchase'],
		'bank/cashflow:doWallet' => ['source' => \payment\Wallet::IN_PAYMENT],
		'bank/cashflow:doDeallocate' => ['action' => 'delete'],
		'bank/cashflow:doReconcileCash' => ['cash' => 'cashManual'],
		'bank/cashflow:selectWithoutProof' => ['missingTreatment' => \proof\WithoutProofLib::NOT_CHARGE],
		'bank/import:/banque/imports:reading' => ['origin' => 'imports'],
	];

	/**
	 * Les routes `->post()` rejouées, route => [élément, champ qui le désigne] : le compte où l'import écrit son relevé,
	 * le règlement que le panneau répartit sur des opérations, l'opération déjà comptabilisée qu'une facture reçue
	 * vient régler.
	 */
	const POSTS = [
		'bank/import:/banque/imports:doImport' => [BankAccount::class, 'bankAccount'],
		'bank/reconciliation:doCreateForPayment' => ['paymentPending', 'payment'],
		'bank/reconciliation:doAccounted' => ['cashflowDebit', 'cashflow'],
	];

	/** Un compte et une période sans opération se créent dans la structure postée : avec `structure` à B, B crée chez lui. */
	const ATTACK_A_ONLY = [
		'bank/account:doCreate' => 'le compte se crée dans la structure postée, que la garde du constructeur borne (canManageAccounting)',
		'bank/emptyPeriod:doCreate' => 'la période se déclare dans la structure postée, que la garde du constructeur borne (canManageAccounting)',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [
		'Lecture servie en POST (recherche de comptes, de tiers et de clients) : une recherche par texte, qui ne désigne aucun élément' => [
			'bank/account:query',
			'bank/cashflow:query',
			'bank/reconciliation:query',
		],
	];

	const BREACHES = [];

	const UNJUDGED = [];

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/**
	 * Les routes `->get()` rejouées : la ligne d'une opération dans la liste, la liste des opérations ouverte sur un
	 * compte, le panneau qui répartit un règlement sur des opérations, celui qui règle une opération déjà comptabilisée
	 * par une facture reçue.
	 */
	protected static function getGetRoutes(): array {
		return [
			'bank/annotation:row' => [Cashflow::class, 'cashflow'],
			'bank/cashflow:/@/banque/operations' => [BankAccount::class, 'bankAccount'],
			'bank/reconciliation:createForPayment' => ['paymentPending', 'payment'],
			'bank/reconciliation:accounted' => ['cashflowAccounted', 'cashflow'],
		];
	}

	/**
	 * Les créations d'un compte et d'une période sans opération, dans la structure postée, et celles d'une annotation,
	 * d'un rapprochement et d'un porte-monnaie, sur l'opération de `cashflow`.
	 */
	protected static function getCreateRoutes(): array {
		return [
			'bank/account:doCreate' => [\structure\Structure::class, 'structure'],
			'bank/emptyPeriod:doCreate' => [\structure\Structure::class, 'structure'],
			'bank/annotation:doCreate' => [Cashflow::class, 'cashflow'],
			'bank/reconciliation:doCreate' => [Cashflow::class, 'cashflow'],
			'bank/cashflow:doWallet' => [Cashflow::class, 'cashflow'],
		];
	}

	/**
	 * La liste des opérations lit le compte demandé dans la base ouverte, sans le valider : en (b), celle de B, où le
	 * compte de A n'existe pas, et la liste s'ouvre sur aucun compte. Seules (a) et (c) éprouvent la route, par la
	 * garde du constructeur (`canObserveAccounting`).
	 */
	protected function getBoundedInAttackB(): array {
		return [
			'bank/cashflow:/@/banque/operations' => 'compte lu dans la base de B, où celui de A n\'existe pas',
		];
	}

	/**
	 * Le service bancaire de l'installation est remplacé par un double, que le banc n'appelle jamais : `connect` s'ouvre
	 * sur une installation qui en déclare un, ce que le package privé qui le porte fait en dev et pas dans la copie
	 * publique.
	 */
	public function setUp(): void {

		parent::setUp();

		\proof\StoredFileTest::record();

		$this->setAggregator(
			array_fill_keys(AggregatorLib::OPERATIONS, fn() => throw new \Exception('The bank service of the decor is never called')),
			array_fill_keys(AggregatorUi::OPERATIONS, fn() => throw new \Exception('The bank service of the decor is never shown'))
		);

		$this->setUpAttackers();

	}

	/**
	 * `cashflowAccounted` ouvre la facturation électronique de F1 dans la transaction : son cache ne lui survit pas. Le
	 * fichier d'`importStatement`, que l'annulation de la transaction ne défait pas, quitte le disque. Le service
	 * bancaire de l'installation se relit au prochain appel.
	 */
	public function tearDown(): void {

		parent::tearDown();

		\proof\StoredFileTest::clear();

		\structure\FeatureLib::forgetAll();

		$this->setAggregator(NULL, NULL);

	}

	private function setAggregator(?array $aggregator, ?array $aggregatorUi): void {

		new \ReflectionProperty(AggregatorLib::class, 'aggregator')->setValue(NULL, $aggregator);
		new \ReflectionProperty(AggregatorUi::class, 'aggregator')->setValue(NULL, $aggregatorUi);

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testAnnotation(): void {
		$this->attackModule(Annotation::class);
	}

	public function testBankAccount(): void {
		$this->attackModule(BankAccount::class);
	}

	public function testCashflow(): void {
		$this->attackModule(Cashflow::class);
	}

	public function testEmptyPeriod(): void {
		$this->attackModule(EmptyPeriod::class);
	}

	public function testImport(): void {
		$this->attackModule(Import::class);
	}

	public function testReconciliation(): void {
		$this->attackModule(Reconciliation::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected static function getSecondElements(): array {
		return [
			'bank/cashflow:/@module/bank/Cashflow/doQuick' => ['suggestedMethod' => 'Cashflow::suggestedMethod.owned'],
			'bank/cashflow:doWallet' => [
				'customer' => 'Wallet::customer.check',
				'method' => 'Payment::method.allowed',
			],
			'bank/reconciliation:doCreate' => [
				'sale' => 'Reconciliation::sale.source',
				'invoice' => 'Reconciliation::invoice.source',
				// Le premier document coché, un règlement, se lit par la page avant tout `build()`
				'documents' => 'canWrite',
				'others' => 'Reconciliation::others.check',
				'creditNotes' => 'Reconciliation::creditNotes.check',
				// Sur une opération sans mode appris : avec un mode appris, `known` le met à la place de celui de A, écarté sans refus
				'paymentMethod' => 'Reconciliation::paymentMethod.known',
				// Le règlement se relit dans la structure ouverte (`ReconciliationLib::getPaymentForStructure()`)
				'payment' => 'Reconciliation::payment.reconcilable',
			],
		];
	}

	/**
	 * Les pièces, le règlement et le mode se lisent parmi ceux de la structure ouverte, B (`ReconciliationLib::getSaleForStructure()`
	 * et ses voisines, `MethodLib::getByStructure()`) : devenu membre de A, B a le droit de les rapprocher, et cette lecture
	 * l'arrête, doublée pour le règlement par l'étape `sale.source`, qui relit aussi la vente dans la structure ouverte. `documents` n'y entre pas : sa borne est `canWrite`, que le compte membre de A passe, et c'est
	 * l'étape `payment.reconcilable` qui l'arrête ensuite, celle que le champ `payment` éprouve.
	 */
	protected static function getSecondElementsMemberOfBoth(): array {
		return [
			'bank/reconciliation:doCreate' => ['sale', 'invoice', 'others', 'creditNotes', 'paymentMethod', 'payment'],
		];
	}

	/**
	 * Chaque saisie part d'une opération bancaire neuve de la structure ouverte. Le rapprochement y pose une vente
	 * ou une facture de la structure, comme le panneau la poste quand le document est coché sous « Tous ».
	 */
	protected function createSecondInput(string $key, string $field): array {

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 100.0, 'Virement du banc');

		return match($key) {

			'bank/cashflow:/@module/bank/Cashflow/doQuick' => [
				'id' => $eCashflow,
				'property' => 'suggestedMethod',
				'suggestedMethod' => $this->createMethod(),
			],

			'bank/cashflow:doWallet' => [
				'cashflow' => $eCashflow,
				'source' => \payment\Wallet::IN_PAYMENT,
				'customer' => $this->createCustomerWallet(),
				'amount' => 100.0,
				'description' => 'Cagnotte du banc',
				'method' => $this->createMethod(),
				'paidAt' => \Clock::date(),
			],

			'bank/reconciliation:doCreate' => match($field) {

				'documents' => [
					'cashflow' => $eCashflow,
					'documents' => [$this->getPaymentForReconciliation($this->createSaleForExport(100.0, \Clock::date()))],
					'amount' => 100.0,
				],

				'payment' => [
					'cashflow' => $eCashflow,
					'source' => Reconciliation::SALE,
					'payment' => $ePayment = $this->getPaymentForReconciliation($this->createSaleForExport(100.0, \Clock::date())),
					'paymentMethod' => $ePayment['method'],
					'amount' => 100.0,
				],

				// Deux ventes sur une opération qui les solde toutes deux
				'others' => [
					'cashflow' => $this->createBankCashflow(Cashflow::CREDIT, 200.0, 'Virement du banc'),
					'source' => Reconciliation::SALE,
					'sale' => $this->createSaleForExport(100.0, \Clock::date(), withPayment: FALSE),
					'paymentMethod' => $this->getMethod(),
					'amount' => 100.0,
					'others' => [$this->createSaleForExport(100.0, \Clock::date(), withPayment: FALSE)],
				],

				// Une vente et un avoir, que l'opération solde de leur différence
				'creditNotes' => [
					'cashflow' => $this->createBankCashflow(Cashflow::CREDIT, 50.0, 'Virement du banc'),
					'source' => Reconciliation::SALE,
					'sale' => $this->createSaleForExport(100.0, \Clock::date(), withPayment: FALSE),
					'paymentMethod' => $this->getMethod(),
					// Net de l'avoir, que `amount.tooHigh` ajoute
					'amount' => 50.0,
					'creditNotes' => [$this->createSaleForExport(-50.0, \Clock::date(), withPayment: FALSE)],
				],

				'paymentMethod' => [
					'cashflow' => $eCashflow,
					'source' => Reconciliation::SALE,
					'sale' => $this->createSaleForExport(100.0, \Clock::date(), withPayment: FALSE),
					// Une vente se rapproche avec un mode qui arrive sur le relevé (`ReconciliationLib::getMethodsForSale()`)
					'paymentMethod' => self::createMethodByFqn($this->eStructure, \payment\MethodLib::CHECK, 'Chèque'),
					'amount' => 100.0,
				],

				'sale' => [
					'cashflow' => $eCashflow,
					'source' => Reconciliation::SALE,
					'sale' => $this->createSaleForExport(100.0, \Clock::date(), withPayment: FALSE),
					'paymentMethod' => $this->getMethod(),
					'amount' => 100.0,
				],

				'invoice' => [
					'cashflow' => $eCashflow,
					'source' => Reconciliation::INVOICE,
					'invoice' => $this->createSellingInvoice(100.0),
					'paymentMethod' => $this->getMethod(),
					'amount' => 100.0,
				],

			},

		};

	}

	/**
	 * Les opérations de B qui portent le mode, la cagnotte de B qui reçoit le client, les règlements qui portent le mode,
	 * les rapprochements de B qui désignent la pièce, le règlement ou le mode.
	 */
	protected function getSecondTrace(string $key, string $field, \Element $eElement): array {

		return match($field) {
			'suggestedMethod' => [Cashflow::model()->whereSuggestedMethod($eElement)->count()],
			'customer' => [\payment\Wallet::model()->whereCustomer($eElement)->count()],
			'method' => [\payment\Payment::model()->whereMethod($eElement)->count()],
			'sale', 'others', 'creditNotes' => [Reconciliation::model()->whereSale($eElement)->count()],
			'invoice' => [Reconciliation::model()->whereInvoice($eElement)->count()],
			'documents', 'payment' => [Reconciliation::model()->wherePayment($eElement)->count()],
			'paymentMethod' => [Reconciliation::model()->wherePaymentMethod($eElement)->count()],
		};

	}

	/** Le rapprochement reçoit ses documents cochés en `kind-id`, comme les cases du panneau. */
	protected function encodeSecond(string $field, \Element $eElement): ?string {

		return in_array($field, ['documents', 'others', 'creditNotes'], TRUE) ?
			Reconciliation::getCheckboxValue($eElement) :
			($eElement->empty() ? NULL : (string)$eElement['id']);

	}

	/** Un client de la structure ouverte dont la cagnotte est ouverte (`Wallet::customer`, étape `check`). */
	private function createCustomerWallet(): \selling\Customer {

		$eCustomer = $this->getCustomer();

		\selling\Customer::model()->update($eCustomer, ['wallet' => 0.0]);

		return $eCustomer;

	}

	/**
	 * Deux routes `->post()` refusent un élément qu'elles ne trouvent pas sans lever de `\NotAction` : `doAccounted`
	 * construit l'opération par `build()`, dont l'étape `exists` refuse un identifiant absent de la base ouverte, et
	 * `doCreateForPayment` renvoie au panneau des règlements en attente quand le règlement n'est pas lisible
	 * (`ReconciliationLib::getPendingPayment()`), comme s'il venait d'être rapproché par un autre onglet, et sans
	 * message de succès.
	 */
	protected function isRefusedResponse(\Throwable $thrown): bool {

		if($thrown instanceof \FailAction) {
			return $thrown->getFailWatch()->has('Reconciliation::cashflow.exists');
		}

		// Le même panneau accueille aussi le rapprochement réussi, avec son message de succès
		if($thrown instanceof \RedirectAction) {

			$url = new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($thrown);

			return (str_contains($url, '/import/ventes:regulariser') and str_contains($url, 'success=') === FALSE);

		}

		return FALSE;

	}

	/**
	 * La facture reçue que `doAccounted` rapproche, posée par la fabrique du banc, et un moyen de F1 qui règle un achat,
	 * sans lequel le témoin s'arrêterait à l'étape `known` (`Reconciliation::acceptPurchaseMethod()`), avant les gardes
	 * d'élément. L'opération de caisse que `doReconcileCash` rapproche est fabriquée de même.
	 */
	protected function getInput(string $name, mixed $value): mixed {

		if(in_array($value, ['invoicingReceived', 'cashManual'], TRUE)) {
			return $this->fabricate($value)['id'];
		}

		if($value === 'methodPurchase') {
			return \payment\MethodLib::getForPurchase($this->eStructure)->first()['id'];
		}

		return $value;

	}

	protected function createElement(string $element): \Element {

		return match($element) {
			\structure\Structure::class => \structure\StructureLib::getById(\structure\FixtureLib::F1),
			Annotation::class => $this->createAnnotation(),
			BankAccount::class => self::createBankAccount(),
			Cashflow::class => $this->createBankCashflow(Cashflow::CREDIT, 100.0, 'Virement du banc'),
			EmptyPeriod::class => $this->createEmptyPeriod(),
			Import::class => self::createImport(self::createBankAccount()),
			Reconciliation::class => $this->createSaleReconciled(50.0),
			'bankAccountInactive' => $this->createBankAccountInactive(),
			'cashflowMissingProof' => $this->createCashflowMissingProof(),
			'cashflowDeleted' => $this->createCashflowDeleted(),
			'cashflowDebit' => $this->createBankCashflow(Cashflow::DEBIT, 100.0, 'Prélèvement du banc'),
			'cashflowAllocated' => $this->createAllocatedCashflow(-100.0),
			'cashflowAccounted' => $this->createCashflowAccounted(),
			'cashflowCashAccounting' => $this->createCashflowCashAccounting(),
			'cashManual' => $this->createCashManual(),
			'importStatement' => $this->createImportStatement(),
			'importWithoutAccount' => $this->createImportWith(['account' => new BankAccount()]),
			'importPending' => $this->createImportPending(),
			'paymentPending' => $this->getPaymentForReconciliation($this->createSale(50.0, \Clock::date())),
			'invoicingReceived' => $this->createInvoicingReconciled(100.0, 100.0, -100.0)['invoicing'],
			'importRefused' => $this->createImportWith([
				'source' => Import::PDF,
				'status' => Import::REFUSED,
				'refusal' => Import::UNREADABLE,
				'startDate' => NULL,
				'endDate' => NULL,
			]),
		};

	}

	private function createAnnotation(): Annotation {

		$eAnnotation = new Annotation([
			'cashflow' => $this->createBankCashflow(Cashflow::CREDIT, 100.0, 'Virement du banc'),
			'text' => 'Annotation du banc',
			'createdBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
		]);

		AnnotationLib::create($eAnnotation);

		return $eAnnotation;

	}

	/** Un compte désactivé : sa réactivation est le geste que `acceptUpdateStatus()` ouvre au témoin. */
	private function createBankAccountInactive(): BankAccount {

		$eBankAccount = self::createBankAccount();
		$eBankAccount['status'] = BankAccount::INACTIVE;

		BankAccountLib::update($eBankAccount, ['status']);

		return $eBankAccount;

	}

	/** Un prélèvement déclaré sans justificatif : `acceptWithoutProof()` ne s'ouvre que sur lui. */
	private function createCashflowMissingProof(): Cashflow {

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, 100.0, 'Prélèvement du banc');
		$eCashflow['proofStatus'] = Cashflow::MISSING;

		CashflowLib::update($eCashflow, ['proofStatus']);

		return $eCashflow;

	}

	/**
	 * Une opération déjà comptabilisée en trésorerie, sur une structure qui reçoit ses factures électroniques : la seule
	 * que `acceptReconciliateAccounted()` ouvre au panneau qui la règle par une facture reçue. L'exercice en trésorerie
	 * et `hasPdp` restent posés pour les routes que `testPosts()` rejoue ensuite, `tearDown()` ne les retire qu'à la fin.
	 */
	private function createCashflowAccounted(): Cashflow {

		\structure\FeatureLib::updateFeature($this->eStructure, 'hasPdp', TRUE);
		\structure\FeatureLib::forgetAll();

		$this->requalifyAsCash();

		return $this->createAllocatedCashflow(-100.0);

	}

	/**
	 * Une opération à comptabiliser sur un exercice en trésorerie, où le rattachement à des écritures est ouvert. Comme
	 * pour `createCashflowAccounted()`, l'exercice le reste pour les routes que la méthode rejoue ensuite.
	 */
	private function createCashflowCashAccounting(): Cashflow {

		$this->requalifyAsCash();

		return $this->createBankCashflow(Cashflow::CREDIT, 100.0, 'Virement du banc');

	}

	/** Le versement en banque saisi à la main au cahier de caisse, du montant de l'opération bancaire du banc. */
	private function createCashManual(): \cash\Cash {

		$eCash = new \cash\Cash([
			'register' => $this->createRegisterOpen(100.0),
			'date' => \Clock::date(),
			'type' => \cash\Cash::DEBIT,
			'source' => \cash\Cash::BANK_MANUAL,
			'description' => 'Versement du banc',
			'amountIncludingVat' => 100.0,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]);

		\cash\CashLib::create($eCash); // Sans build() : il vérifierait le type selon la source et les montants, ici cohérents

		return $eCash;

	}

	/**
	 * Un relevé PDF déposé comme par la page, dont la lecture reste en file : la tâche disparaît avec la
	 * transaction. Une lecture déclarée par le décor, jamais appelée, le fait partir en file sans dépendre du
	 * package qui déclare celle de l'installation.
	 */
	private function createImportStatement(): Import {

		$filepath = tempnam(sys_get_temp_dir(), 'pdf');
		file_put_contents($filepath, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 72 72]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");

		$property = new \ReflectionProperty(ReaderLib::class, 'reader');
		$property->setValue(NULL, array_fill_keys(ReaderLib::OPERATIONS, fn() => throw new \Exception('The reading of the decor is never called')));

		try {
			return ImportLib::importStatement($this->eStructure, self::createBankAccount(), $filepath, 'releve.pdf');
		} finally {
			$property->setValue(NULL, NULL);
			unlink($filepath);
		}

	}

	/** Une opération supprimée, que `undoDelete` rétablit. */
	private function createCashflowDeleted(): Cashflow {

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 100.0, 'Virement du banc');
		$eCashflow['status'] = Cashflow::DELETED;

		CashflowLib::update($eCashflow, ['status']);

		return $eCashflow;

	}

	/** Un relevé du décor bancaire dont le banc remplace quelques propriétés, sur un compte neuf sauf mention contraire. */
	private function createImportWith(array $properties): Import {

		$eImport = new Import($properties + [
			'filename' => 'banc-'.uniqid().'.pdf',
			'account' => self::createBankAccount(),
			'source' => Import::OFX,
			'startDate' => date('Y-m-d 00:00:00', strtotime('- 1 month')),
			'endDate' => date('Y-m-d 00:00:00'),
			'processedAt' => date('Y-m-d H:i:s'),
			'status' => Import::FULL,
			'result' => [],
		]);

		ImportLib::create($eImport);

		return $eImport;

	}

	/**
	 * Un relevé PDF lu dont un mouvement attend. Le rejeu ne poste aucun `fitid` : le geste ne touche donc aucun
	 * mouvement, mais traverse la lecture du relevé, qui lit chaque clé du résultat et les relevés de `raw` sans garde.
	 */
	private function createImportPending(): Import {

		return $this->createImportWith([
			'source' => Import::PDF,
			'result' => [
				'pending' => ['banc-'.uniqid() => ['apiOrder' => 1, 'bookingDate' => \Clock::date(), 'amount' => 10.0]],
				'coveredBy' => [],
				'frontier' => [],
				'imported' => [],
				'alreadyImported' => [],
				'ignored' => [],
			],
			'raw' => '{"releves": []}',
		]);

	}

	private function createEmptyPeriod(): EmptyPeriod {

		$eEmptyPeriod = new EmptyPeriod([
			'account' => self::createBankAccount(),
			'startDate' => '2026-02-01',
			'endDate' => '2026-02-28',
			'createdBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
		]);

		// Sans build() : son étape `gap` exige une période égale à un trou déclarable entre deux relevés du compte, et
		// la suppression que le banc rejoue ne relit pas ce trou
		EmptyPeriodLib::create($eEmptyPeriod);

		return $eEmptyPeriod;

	}

}
?>
