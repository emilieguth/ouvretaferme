<?php
namespace cash;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';
require_once __DIR__.'/../../../base/structure/test/AttackBenchSecondFixture.php';

/**
 * Le banc d'attaque des cahiers de caisse (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) :
 * chaque route d'écriture ou de lecture de `cash` qui désigne un élément, contre un élément de F1 joué par
 * l'administrateur de F2 et par un lecteur qui n'est pas membre de F1.
 *
 * Lancement : dev/test package=cash file=AttackBench
 */
class AttackBenchTest extends RegisterFixtureTest {

	use \structure\AttackBenchFixture;
	use \structure\AttackBenchSecondFixture;

	const PAGES = ['accounting/cash/page'];

	const MODULES = [
		Archive::class,
		Cash::class,
		Register::class,
		Transaction::class,
	];

	const UNCOVERED = [];

	const ELEMENTS = [
		'cash/cash:doUpdateBalance' => 'registerCash',
		'cash/transaction:doReconciliateProposed' => 'registerLinked',
		'cash/transaction:doCancelReconciliation' => 'transactionReconciled',
		'cash/transaction:doReconciliateGroup' => 'transactionGroupable',
		'cash/transaction:doReconciliateCashflow' => 'transactionPayout',
		'cash/cash:doUpdateProofStatus' => 'cashDebit',
		'cash/cash:updateBalance' => 'registerCash',
		'cash/transaction:reconciliateTransaction' => 'registerLinked',
		'cash/transaction:reconciliateCashflow' => 'transactionPayout',
		'cash/cash:updateProofStatus' => 'cashDebit',
		'cash/cash:withoutProof' => 'cashMissingProof',
		'cash/cash:withoutProofTreatment' => 'cashMissingProof',
		'cash/register:doClose' => 'registerWithCash',
		'cash/register:doImportAndClose' => 'registerWithSale',
		'cash/suggestion:doIgnoreByMethod' => 'registerWithSale',
		'cash/suggestion:doImportByMethod' => 'registerWithSale',
	];

	/**
	 * Ce que le témoin poste pour aller au bout : le dernier jour du mois fini à valider, la suggestion à importer ou à écarter, et ce qui se
	 * rapproche d'une transaction, un règlement de vente ou un mouvement bancaire de F1 du même montant (`getInput()`).
	 * `reconciliateTransaction` redemande le droit de lire ce règlement, qui est celui des ventes : sans les gardes de la
	 * comptabilité, B y resterait refusé, et le banc ne verrait pas qu'elles manquent. La borne du règlement se joue à part,
	 * sur un cahier de B (`getSecondElements()`).
	 */
	const INPUTS = [
		'cash/suggestion:doIgnore' => ['source' => Cash::SELL_SALE],
		'cash/suggestion:doCancelIgnore' => ['source' => Cash::SELL_SALE],
		'cash/cash:doCreate' => ['source' => Cash::OTHER, 'type' => Cash::CREDIT, 'date' => 'day'],
		'cash/register:doClose' => ['date' => 'monthEnd'],
		'cash/register:doImportAndClose' => ['date' => 'monthEnd'],
		'cash/suggestion:doIgnoreByMethod' => ['filter' => 'suggestions'],
		'cash/suggestion:doImportByMethod' => ['filter' => 'suggestions'],
		'cash/suggestion:doImport' => ['source' => Cash::SELL_SALE, 'reference' => 'paymentSale'],
		'cash/transaction:doReconciliateCashflow' => ['cashflow' => 'cashflowPayout'],
		'cash/transaction:doReconciliateManually' => ['payment' => 'paymentSale'],
		'cash/transaction:reconciliateTransaction' => ['payment' => 'paymentSale'],
		'cash/transaction:doReconciliateGroup' => ['payment' => 'paymentGroup', 'transactions' => 'transactionsGroup'],
	];

	/**
	 * Les routes `->post()` rejouées, route => [élément, champ qui le désigne] : la suggestion s'écarte ou revient par
	 * sa source et l'identifiant de la pièce, ici le règlement d'une vente de F1. Quatre sources sur cinq lisent
	 * `payment\Payment`, dans la base commune, où l'identifiant posté désigne aussi bien le règlement d'une autre
	 * structure : c'est la frontière que le rejeu éprouve. Une opération bancaire vit dans la base de la structure.
	 */
	const POSTS = [
		'cash/suggestion:doIgnore' => ['paymentWaiting', 'reference'],
		'cash/suggestion:doCancelIgnore' => ['paymentIgnored', 'reference'],
	];

	/**
	 * Une archive et un cahier se créent dans la structure postée : avec `structure` à B, B crée chez lui.
	 * Des pages de lecture de la structure postée y figurent aussi : avec `structure` à B, B lirait la sienne.
	 */
	const ATTACK_A_ONLY = [
		'cash/archives:doCreate' => 'l\'archive se crée dans la structure postée, que la garde du constructeur (canObserveAccounting) et canCreate bornent',
		'cash/register:doCreate' => 'le cahier se crée dans la structure postée, que la garde du constructeur (canObserveAccounting) et canCreate bornent',
		'cash/archives:index' => 'la page ne désigne que la structure postée, la liste des archives de la structure ouverte, bornée dans la route (validateConnected(\'canManageAccounting\')) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'cash/csv:exportCashes' => 'la page ne désigne que la structure postée, les opérations d\'une année de la structure ouverte, bornées dans la route (canPersonalData) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
	];

	const EXCEPTIONS = [
		'cash/index:/@/journal-de-caisse' => 'ne désigne aucun élément et ne lit rien : la redirection permanente de l\'ancienne adresse vers /@/cahier-de-caisse, qui garde sa garde',
	];

	const OUTSIDE = [];

	const BREACHES = [];

	const UNJUDGED = [
		'cash/register:link' => 'acceptLinkPartner : un cahier sur le mode d\'un partenaire que la structure peut relier, dont le formulaire lit la reprise chez le partenaire (`RegisterLib::getPartnerReprise()`), un service que le banc n\'appelle pas',
		'cash/register:doLink' => 'acceptLinkPartner : un cahier sur le mode d\'un partenaire que la structure peut relier, dont la liaison relit le solde chez le partenaire (`PartnerLib::prepareLink()`), un service que le banc n\'appelle pas',
		'cash/transaction:doRefresh' => 'acceptPartnerImport : un cahier relié, dont l\'actualisation importe depuis le service du partenaire (`TransactionLib::importFrom()`), que le banc n\'appelle pas',
	];

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/** Les créations d'une archive et d'un cahier, dans la structure postée, et celle d'une écriture, sur le cahier de `register`. */
	protected static function getCreateRoutes(): array {
		return [
			'cash/archives:doCreate' => [\structure\Structure::class, 'structure'],
			'cash/register:doCreate' => [\structure\Structure::class, 'structure'],
			'cash/cash:doCreate' => [Register::class, 'register'],
		];
	}

	/**
	 * Les routes `->get()` rejouées : la page d'un cahier, et son panneau d'import, qui ne s'ouvre que sur un cahier qui
	 * a des opérations.
	 */
	protected static function getGetRoutes(): array {
		return [
			'cash/index:/@/cahier-de-caisse' => [Register::class, 'register'],
			'cash/index:/@/cahier-de-caisse/panneau' => ['registerWithCash', 'register'],
			// Les pages de la structure postée, rejouées sur F1 elle-même (ATTACK_A_ONLY)
			'cash/archives:index' => [\structure\Structure::class, 'structure'],
			'cash/csv:exportCashes' => [\structure\Structure::class, 'structure'],
		];
	}

	/** Les témoins arrêtés dans l'action, avec ce qui leur manque pour aller au bout. */
	protected static function getWitnessStopped(): array {
		return [
			'cash/archives:get' => 'rejeu : une archive signée se rend par `readfile()` après avoir vidé les tampons de sortie, dans la sortie du lanceur de tests ; celle du décor n\'est pas signée',
		];
	}

	public function setUp(): void {

		parent::setUp();

		$this->setUpAttackers();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testArchive(): void {
		$this->attackModule(Archive::class);
	}

	public function testCash(): void {
		$this->attackModule(Cash::class);
	}

	public function testRegister(): void {
		$this->attackModule(Register::class);
	}

	public function testTransaction(): void {
		$this->attackModule(Transaction::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected static function getSecondElements(): array {
		return [
			'cash/transaction:doReconciliateManually' => [
				'payment' => ['accounting/cash/page/transaction.p.php', '->validate(\'canWrite\', \'acceptReconciliate\')'],
				// La vente se cherche parmi les documents que la transaction peut solder, ceux de la structure ouverte
				'element' => ['accounting/cash/page/transaction.p.php', '$eElement = \cash\TransactionLib::getReconciliableElement(', 3],
				// La facture se cherche dans la même fonction que la vente, par sa propre sous-requête (`TransactionLib::getElementCandidates()`)
				'element#facture' => ['accounting/cash/page/transaction.p.php', '$eElement = \cash\TransactionLib::getReconciliableElement(', 3],
			],
			'cash/transaction:reconciliateTransaction' => ['payment' => ['accounting/cash/page/transaction.p.php', '$ePayment[\'structure\'][\'id\'] !== $data->eStructure[\'id\']', 1]],
			// Le règlement proposé se choisit parmi ceux que la transaction peut solder, ceux de la structure ouverte
			'cash/transaction:reconciliate' => ['payment' => [self::SECOND_IGNORED, TransactionLib::class.'::getReconciliablePaymentModel', '->where(\'m1.structure\', \structure\Structure::getConnected())']],
			// Le règlement se choisit parmi ceux des ventes de caisse que les transactions du jour peuvent payer, ceux de la
			// structure ouverte (`getGroupCandidates()`), à l'ouverture du panneau depuis la ligne de la vente comme à l'envoi
			'cash/transaction:reconciliateGroup' => ['payment' => [self::SECOND_IGNORED, TransactionLib::class.'::getReconciliablePaymentModel', '->where(\'m1.structure\', \structure\Structure::getConnected())']],
			'cash/transaction:doReconciliateGroup' => ['payment' => ['accounting/cash/lib/Transaction.l.php', ' cannot be grouped with the posted payment and transactions']],
			'cash/register:doCreate' => ['paymentMethod' => 'Register::paymentMethod.check'],
			// Le mode proposé se choisit parmi ceux que la structure ouverte peut donner à un cahier
			'cash/register:create' => ['paymentMethod' => [self::SECOND_IGNORED, 'accounting/cash/page/register.p.php', '\cash\RegisterLib::getPaymentMethods($data->eStructure)']],
		];
	}

	/**
	 * Le règlement, la vente et la facture de A se comparent à la structure ouverte, B : devenu membre de A, B les lit et
	 * les écrit, et seule cette comparaison l'arrête encore.
	 */
	protected static function getSecondElementsMemberOfBoth(): array {
		return [
			'cash/transaction:doReconciliateManually' => ['payment', 'element', 'element#facture'],
			'cash/transaction:reconciliateTransaction' => ['payment'],
		];
	}

	/**
	 * Le règlement de A porte le mode du cahier de B, ce que le produit n'écrit pas : avec le sien, la recherche l'écarterait
	 * déjà par son mode, et le banc resterait vert sans la borne de structure.
	 *
	 * Un cahier neuf se crée sur un mode neuf de la structure, qu'aucun cahier ne tient encore, dans une structure qui a
	 * une existence juridique (`Register::acceptCreate()`) : le décor ne la pose pas à F2, la copie de production qu'est
	 * la base de dev la porte ou non, et la transaction la pose quand elle manque.
	 */
	protected function createSecondInput(string $key, string $field): array {

		// Le mode que `getMethod()` rendra ensuite au cahier, au règlement et à la vente
		$this->once('method', fn() => \payment\MethodLib::getByFqn(\structure\StructureLib::getById(\structure\FixtureLib::F2), \payment\MethodLib::CARD));

		// Le cahier crée son compte au nom de qui est connecté (`RegisterLib::buildAccount()`) : l'administrateur de la structure
		$this->setAdminOnline();

		if(in_array($key, ['cash/register:create', 'cash/register:doCreate'], TRUE)) {
			$this->setUpLegal();
		}

		return match($key) {
			'cash/transaction:doReconciliateManually' => match($field) {
				'payment' => ['id' => $this->createTransaction(), 'payment' => $this->createPaymentSale()],
				// Une vente du montant de la transaction, sans règlement : le rapprochement crée celui qui manque
				'element' => ['id' => $this->createTransaction(), 'source' => Cash::SELL_SALE, 'element' => $this->createSale(10.0, \Clock::date(), withPayment: FALSE)],
				'element#facture' => ['id' => $this->createTransaction(), 'source' => Cash::SELL_INVOICE, 'element' => $this->createInvoiceGenerated()],
			},
			'cash/transaction:reconciliateTransaction' => ['id' => $this->createRegisterLinked(), 'payment' => $this->createPaymentSale()],
			'cash/transaction:reconciliate' => ['id' => $this->createTransaction(), 'payment' => $this->createPaymentSale()],
			'cash/transaction:reconciliateGroup' => $this->createGroupInput(FALSE),
			'cash/transaction:doReconciliateGroup' => $this->createGroupInput(TRUE),
			'cash/register:create' => ['paymentMethod' => $this->createMethod()],
			'cash/register:doCreate' => ['paymentMethod' => $this->createMethod(), 'color' => '#336699'],
		};

	}

	/** La transaction d'un groupe et son règlement (`createTransactionGroupable()`), et pour l'envoi l'autre transaction du jour. */
	private function createGroupInput(bool $write): array {

		// Le marché se règle par un mode de la structure ouverte : celui que `createSecondInput()` pose est celui de B, que le
		// marché de A refuserait
		$eTransaction = $this->createTransactionGroupable(\payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CARD));

		$input = ['id' => $eTransaction, 'payment' => $this->group['ePayment']];

		if($write) {
			$input['transactions'] = [$this->group['eTransactionSecond']['id']];
		}

		return $input;

	}

	/** Une facture générée, sans règlement, d'une vente du montant de la transaction : celles que le panneau propose. */
	private function createInvoiceGenerated(): \selling\Invoice {

		$eSale = $this->createSale(10.0, \Clock::date(), withPayment: FALSE);

		$eInvoice = \selling\InvoiceLib::getNew($this->getStructureFull(), \selling\Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $eSale['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'cSale' => new \Collection([$eSale]),
			'sales' => [$eSale['id']],
		]);

		// Sans build() : il jugerait la saisie du formulaire de facture, que le banc pose déjà complète
		\selling\InvoiceLib::create($eInvoice);

		// Sans le Lib : la génération écrit le PDF de la facture sur le disque
		\selling\Invoice::model()->update($eInvoice, ['status' => \selling\Invoice::GENERATED]);

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	/** L'existence juridique de la structure ouverte, posée par la Lib de la route `doEnableLegal` quand elle manque. */
	private function setUpLegal(): void {

		if($this->eStructure->isLegal() === FALSE) {
			\structure\StructureLib::updateLegal($this->eStructure);
		}

		$this->assertTrue(\structure\StructureLib::getById($this->eStructure['id'])->isLegal(), $this->eStructure['name'].' a une existence juridique');

	}

	/** Les transactions de B rapprochées du règlement, les règlements de la vente, les cahiers de B tenus sur le mode. */
	protected function getSecondTrace(string $key, string $field, \Element $eElement): array {

		return match($field) {
			'payment' => [Transaction::model()->wherePayment($eElement)->count()],
			'element' => [\payment\Payment::model()->whereSale($eElement)->count()],
			'element#facture' => [\payment\Payment::model()->whereInvoice($eElement)->count()],
			'paymentMethod' => [Register::model()->wherePaymentMethod($eElement)->count()],
		};

	}

	/**
	 * Les suggestions s'écartent et reviennent par un `UPDATE` borné à la structure postée (`SuggestionLib::ignore()`,
	 * `cancelIgnore()`), qui ne lève rien quand il ne trouve rien. La page d'un cahier le cherche parmi ceux de la
	 * structure ouverte, et montre la liste quand il n'y est pas : seules (a) et (c) l'éprouvent, par la garde du
	 * constructeur (`canObserveAccounting`).
	 */
	protected function getBoundedInAttackB(): array {

		return [
			'cash/index:/@/cahier-de-caisse' => 'le cahier se cherche dans ceux de la structure ouverte, ceux de B en (b), où celui de A n\'est pas : la page montre la liste des cahiers de B, ou son seul cahier',
			'cash/suggestion:doIgnore' => 'le règlement se cherche sur la structure postée, sans refus quand il n\'y est pas',
			'cash/suggestion:doCancelIgnore' => 'le règlement se cherche sur la structure postée, sans refus quand il n\'y est pas',
		];

	}

	/** Un mode neuf plutôt que celui d'un partenaire : le banc ne lit aucun règlement réel. */
	protected function getMethod(): \payment\Method {

		return $this->once('method', fn() => $this->createMethod());

	}

	/**
	 * Le jour du test, dans l'exercice ouvert de F1 : sans date, la page refuse l'écriture à sa construction, avant que
	 * la création ne valide canCreate et acceptCreate. Un règlement et un mouvement bancaire de F1 sont fabriqués neufs
	 * pour la route qui les poste.
	 */
	protected function getInput(string $name, mixed $value): mixed {

		if($value === 'day') {
			return \Clock::date();
		}

		// Une validation ne va qu'au dernier jour d'un mois fini (`CashLib::acceptCloseDate()`)
		if($value === 'monthEnd') {
			return date('Y-m-d', strtotime(\Clock::month().'-01 - 1 DAY'));
		}

		if(in_array($value, ['paymentSale', 'cashflowPayout', 'paymentGroup'], TRUE)) {
			return $this->fabricate($value)['id'];
		}

		if($value === 'transactionsGroup') {
			return [$this->fabricate('transactionGroupSecond')['id']];
		}

		return $value;

	}

	protected function createElement(string $element): \Element {

		return match($element) {
			\structure\Structure::class => \structure\StructureLib::getById(\structure\FixtureLib::F1),
			Archive::class => $this->createArchiveUnsigned(),
			Cash::class => $this->createCash(),
			Register::class => $this->createRegisterOpen(),
			Transaction::class => $this->createTransaction(),
			'registerCash' => $this->createRegisterOpen(0.0, \bank\BankFixtureTest::createMethodByFqn($this->eStructure, \payment\MethodLib::CASH, 'Espèces')),
			'registerLinked' => $this->createRegisterLinked(),
			'transactionReconciled' => $this->createTransactionReconciled(),
			'transactionPayout' => $this->createTransaction(['type' => Transaction::DEBIT, 'source' => Transaction::BANK_CASHFLOW]),
			'cashDebit' => $this->createCash(Cash::DEBIT),
			'registerWithCash' => RegisterLib::getById($this->createCash()['register']['id']),
			'cashMissingProof' => $this->createCashMissingProof(),
			'registerWithSale' => $this->createRegisterWithSale(),
			'paymentSale' => $this->createPaymentSale(),
			'cashflowPayout' => self::createCashflow(\bank\Cashflow::CREDIT, 10.0, 'Versement du banc'),
			'paymentWaiting' => $this->createPayment(\payment\Payment::WAITING),
			'paymentIgnored' => $this->createPayment(\payment\Payment::IGNORED),
			'transactionGroupable' => $this->createTransactionGroupable(),
			'paymentGroup' => $this->group['ePayment'],
			'transactionGroupSecond' => $this->group['eTransactionSecond'],
		};

	}

	/** Un cahier à qui la vente du jour, payée par son mode, est proposée à l'import. */
	private function createRegisterWithSale(): Register {

		$eRegister = $this->createRegisterOpen();

		$this->createPaymentSale();

		return $eRegister;

	}

	/** Le règlement d'une vente du jour de F1, du mode des cahiers et du montant des transactions du banc. */
	private function createPaymentSale(): \payment\Payment {

		$eSale = $this->createSale(10.0, \Clock::date());

		return \payment\PaymentTransactionLib::getAll($eSale)->first();

	}

	/**
	 * Le règlement payé d'une vente de F1, sans vente liée ni mouvement bancaire : la suggestion l'écarte quand il attend,
	 * le rend quand il est écarté (`SuggestionLib::getModule()`, source `SELL_SALE`).
	 */
	private function createPayment(string $cashStatus): \payment\Payment {

		$eMethod = $this->getMethod();

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::SALE,
			'sale' => new \selling\Sale(),
			'structure' => $this->eStructure,
			'amountIncludingVat' => 10.0,
			'method' => $eMethod,
			'methodName' => $eMethod['name'],
			'status' => \payment\Payment::PAID,
			'paidAt' => \Clock::date(),
			'cashStatus' => $cashStatus,
		]);

		// Sans le Lib : `cashStatus` ne s'écrit que par la suggestion, celle que le banc rejoue
		\payment\Payment::model()->insert($ePayment);

		return $ePayment;

	}

	/**
	 * Une archive sans signature : le témoin passe les contrôles de `archives:get` et s'arrête sur la branche de
	 * l'archive non signée (`NotExistsAction`), avant `buildZip()` et `readfile()`, qui écriraient le zip dans la
	 * sortie du lanceur de tests en vidant ses tampons.
	 */
	private function createArchiveUnsigned(): Archive {

		$eArchive = new Archive([
			'from' => \Clock::date(),
			'to' => \Clock::date(),
			'sha256' => str_repeat('0', 64),
			'csv' => '',
			'createdBy' => $this->eUserWitness,
		]);

		// Sans le Lib : ArchiveLib::create() signe l'archive, et c'est l'absence de signature qui arrête le témoin avant le zip
		Archive::model()->insert($eArchive);

		return $eArchive;

	}

	/** Une dépense en brouillon d'un cahier tenu en comptes, que la structure dit sans justificatif (`acceptWithoutProof()`). */
	private function createCashMissingProof(): Cash {

		$eCash = $this->createCash(Cash::DEBIT, $this->createRegisterOpen(hasAccounts: TRUE));
		$eCash['proofStatus'] = Cash::MISSING;

		// Sans le Lib : la marque ne s'écrit que par le geste « sans justificatif », celui que le banc rejoue
		Cash::model()->select('proofStatus')->update($eCash);

		return $eCash;

	}

	private function createCash(string $type = Cash::CREDIT, Register $eRegister = new Register()): Cash {

		$eCash = new Cash([
			'register' => $eRegister->empty() ? $this->createRegisterOpen() : $eRegister,
			'date' => \Clock::date(),
			'type' => $type,
			'source' => Cash::OTHER,
			'amountIncludingVat' => 10.0,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
			'description' => 'Écriture du banc',
		]);

		CashLib::create($eCash); // Sans build() : il vérifierait le type selon la source et les montants, ici cohérents, et le compte de contrepartie, qu'aucun geste rejoué ne relit avant son propre contrôle

		return $eCash;

	}

	/**
	 * Un cahier relié à SumUp par sa seule colonne : `acceptRefresh()` ne lit qu'elle, et rapprocher les transactions
	 * proposées ne parle pas au partenaire. Le numéro est tiré au hasard, la colonne étant unique sur la base de F1.
	 */
	private function createRegisterLinked(): Register {

		$eRegister = $this->createRegisterOpen();
		$eRegister['sumup'] = random_int(1000000, 9999999);

		// Sans le Lib : aucun geste du produit n'écrit `sumup` hors de la liaison, qui passe par le partenaire
		Register::model()->select('sumup')->update($eRegister);

		return $eRegister;

	}

	/**
	 * Ce que le rapprochement de plusieurs transactions poste avec la transaction de la route : le règlement de la vente de
	 * caisse et l'autre transaction du jour, nés avec elle (`createTransactionGroupable()`).
	 *
	 * @var array{ePayment: \payment\Payment, eTransactionSecond: Transaction}
	 */
	private array $group = [];

	/**
	 * Deux transactions de 10 € d'un cahier relié, face à une vente de caisse de 20 € d'un marché clos du jour, payée
	 * par le mode du cahier : `reconciliateGroup()` les rapproche ensemble. La seconde et le règlement attendent dans
	 * `$group` que le rejeu les poste.
	 */
	private function createTransactionGroupable(\payment\Method $eMethod = new \payment\Method()): Transaction {

		$eRegister = $this->createRegisterLinked();

		$eSale = $this->createMarketSale(20.0, \Clock::date().' 10:00:00', $eMethod);

		$eTransactionFirst = $this->createTransaction(['register' => $eRegister, 'partner' => Transaction::SUMUP]);

		$this->group = [
			'ePayment' => \payment\PaymentTransactionLib::getAll($eSale)->first(),
			'eTransactionSecond' => $this->createTransaction(['register' => $eRegister, 'partner' => Transaction::SUMUP]),
		];

		return $eTransactionFirst;

	}

	/** Une transaction rapprochée par l'heure sans écriture au cahier : `acceptCancelReconciliation()` l'accepte. */
	private function createTransactionReconciled(): Transaction {

		return $this->createTransaction([
			'status' => Transaction::RECONCILED,
			'reconciliation' => Transaction::TIME,
		]);

	}

	private function createTransaction(array $properties = []): Transaction {

		$eRegister = $this->createRegisterOpen();

		$eImport = new Import([
			'register' => $eRegister,
			'partner' => Import::SUMUP,
			'startDate' => \Clock::date().' 00:00:00',
			'endDate' => \Clock::date().' 23:59:59',
			'result' => [],
			'status' => Import::FULL,
		]);

		ImportLib::create($eImport);

		$eTransaction = new Transaction($properties + [
			'register' => $eRegister,
			'partner' => Transaction::SUMUP,
			'import' => $eImport,
			'externalId' => 'banc_'.uniqid(),
			'date' => \Clock::date().' 12:00:00',
			'amount' => 10.0,
			'type' => Transaction::CREDIT,
			'source' => NULL,
			'status' => Transaction::WAITING,
			'payment' => new \payment\Payment(),
			'paymentExternalId' => NULL,
		]);

		// Insertion directe : une transaction naît de l'import d'un partenaire et n'a pas de Lib d'écriture hors de lui
		Transaction::model()->insert($eTransaction);

		return $eTransaction;

	}

}
?>
