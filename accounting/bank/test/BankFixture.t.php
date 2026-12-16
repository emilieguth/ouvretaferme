<?php
namespace bank;

/**
 * Le décor bancaire des tests : compte, mouvement, allocation par le journal, facture et facture
 * électronique rapprochées, posés dans la transaction de la méthode et emportés par le `tearDown()`.
 *
 * Demandé le 16/09 : « corrige tout pour que ça ne dépende pas du contenu ». Les tests de la banque
 * et du journal empruntaient à la structure 7 une allocation réelle (mouvement 1496 et son groupe), une
 * facture réglée par virement (FA-2026-353) et une facture électronique reçue : chaque rechargement
 * depuis la production et chaque essai manuel les déplaçaient. Ils posent désormais leurs pièces ici.
 *
 * Il étend le décor de caisse plutôt que de le recopier : le sac `once()`, la remise à zéro dans
 * `setUp()`, la purge des modes de règlement, le client, la vente et le mouvement bancaire y sont
 * déjà. Ce que la banque ajoute tient au compte bancaire, à l'allocation et au rapprochement. Le mode
 * de règlement du décor est le virement, seul mode dont un mouvement bancaire rapproche une facture
 * sans passer par un partenaire.
 *
 * Le journal et la facturation électronique héritent d'ici aussi, faute d'un décor propre : leurs cas
 * portent sur l'allocation d'un mouvement et sur une facture électronique, qui sont des pièces de la
 * banque. L'autoload traverse les paquets.
 *
 * Ce qui se lit sans être posé reste le décor de la structure hôte : son exercice ouvert, son plan de
 * comptes et ses codes de journal, que chaque cas déclare par un `require*()` avant de s'en servir.
 */
abstract class BankFixtureTest extends \cash\RegisterFixtureTest {

	/** Le compte de charge d'une allocation du décor, un salaire : ni TVA ni tiers à en déduire. */
	const ACCOUNT_SALARY = '64111';

	/** Le compte de produit des articles vendus, quand l'export lit le compte de chaque article. */
	const ACCOUNT_SALE = '701';

	/** Le compte de charge de la ligne d'une facture électronique reçue. */
	const ACCOUNT_PURCHASE = '601';

	/** Le taux de TVA des pièces du décor : celui des produits alimentaires, majoritaire sur le parc. */
	const VAT_RATE = 5.5;

	/**
	 * `prepareOperations()` lit le code de journal et le mode de règlement dans la superglobale, pas
	 * dans son entrée : ce qu'une méthode y pose ne doit pas survivre à la suivante.
	 */
	public function setUp(): void {

		parent::setUp();

		$_POST = [];

		// Ce que StructureLib::load() pose sur la structure d'une page : les écrans et les messages de la
		// banque y lisent la tenue de l'année.
		$this->eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

	}

	public function tearDown(): void {

		$_POST = [];

		parent::tearDown();

	}

	/** Le virement, mode que toute structure porte à sa création, lu par son fqn et monté s'il manque. */
	protected function getMethod(): \payment\Method {

		return $this->once('method', fn() => self::createTransferMethod($this->eStructure));

	}

	/** La même pose, pour les tests du paquet qui étendent une autre base que celle-ci. */
	public static function createTransferMethod(\structure\Structure $eStructure): \payment\Method {

		return self::createMethodByFqn($eStructure, \payment\MethodLib::TRANSFER, 'Virement bancaire');

	}

	/** Un mode de la structure, lu par son fqn et monté s'il manque ; `createMethod()` de la base pose un mode sans fqn. */
	public static function createMethodByFqn(\structure\Structure $eStructure, string $fqn, string $name): \payment\Method {

		$eMethod = \payment\MethodLib::getByFqn($eStructure, $fqn);

		if($eMethod->empty()) {

			$eMethod = new \payment\Method([
				'structure' => $eStructure,
				'fqn' => $fqn,
				'name' => $name,
				'online' => FALSE,
				'status' => \payment\Method::ACTIVE,
			]);

			\payment\MethodLib::create($eMethod);

		}

		return $eMethod;

	}

	/** L'exercice ouvert qui contient le jour du test : toutes les pièces du décor y sont datées. */
	protected function getFinancialYear(): \financialYear\FinancialYear {

		return $this->once('financialYear', fn() => \financialYear\FinancialYearLib::getCurrentOpenFinancialYear());

	}

	/**
	 * L'exercice du décor en tenue de trésorerie, pour la durée de la transaction : un cas qui éprouve un
	 * geste que l'engagement ferme (`Operation::acceptCashflowLinkEdit()`) l'appelle dans son `setUp()`,
	 * où la transaction du harnais est déjà ouverte. `AccountingTypeLib::requalify()` passe par `build()`,
	 * qui refuserait la trésorerie à un réel normal, puis par `FinancialYearLib::update()`. L'élément
	 * mémorisé par `getFinancialYear()` est celui qu'il modifie.
	 */
	protected function requalifyAsCash(): void {

		if(\financialYear\AccountingTypeLib::requalify($this->getFinancialYear(), \financialYear\FinancialYear::CASH) === FALSE) {
			throw new \Exception('l\'exercice du décor reste à l\'engagement');
		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	protected function requireFinancialYear(): bool {

		return $this->assertTrue($this->getFinancialYear()->notEmpty(), 'la structure '.static::STRUCTURE.' porte un exercice ouvert qui contient le jour du test');

	}

	/** Le compte `$class` au plan de l'exercice du décor : le plan n'est pas le même d'une structure à l'autre. */
	protected function requireAccount(string $class): bool {

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		return $this->assertTrue(\account\AccountLib::askByClass($class, $this->getFinancialYear())->notEmpty(), 'le plan de la structure '.static::STRUCTURE.' porte le compte '.$class);

	}

	/**
	 * Le journal d'une allocation : celui des achats pour un débit, celui des ventes pour un crédit. Le
	 * formulaire laisse le choix, sans défaut, et l'export de la précomptabilité range de même ; ce sont
	 * aussi les deux journaux que toute structure comptable porte, quand le journal de banque n'existe
	 * pas partout.
	 */
	protected function getJournalCode(float $amount): \journal\JournalCode {

		return \journal\JournalCodeLib::askByCode(($amount < 0) ? \journal\JournalSetting::JOURNAL_CODE_BUY : \journal\JournalSetting::JOURNAL_CODE_SELL);

	}

	/**
	 * Ce qu'une allocation bancaire lit sans le poser : l'exercice, le journal, le compte de banque et
	 * le compte de la ligne.
	 */
	protected function requireAllocationDecor(float $amount, string $class = self::ACCOUNT_SALARY): bool {

		return (
			$this->requireAccount(\account\AccountSetting::BANK_ACCOUNT_CLASS) and
			$this->requireAccount($class) and
			$this->assertTrue($this->getJournalCode($amount)->notEmpty(), 'la structure '.static::STRUCTURE.' porte le journal des achats et celui des ventes')
		);

	}

	/**
	 * Un compte bancaire neuf sur la classe de banque du plan. Il porte la classe et non le compte :
	 * c'est `createBankOperationFromCashflow()` qui la résout au plan de l'exercice de l'écriture.
	 */
	protected function getBankAccount(): BankAccount {

		return $this->once('bankAccount', fn() => self::createBankAccount());

	}

	/** La même pose, pour les tests du paquet qui étendent une autre base que celle-ci. */
	public static function createBankAccount(): BankAccount {

		$eBankAccount = new BankAccount([
			'description' => 'Compte du décor bancaire '.uniqid(),
			'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
		]);

		BankAccountLib::create($eBankAccount);

		return $eBankAccount;

	}

	/**
	 * Le relevé auquel se rattachent les mouvements posés, sur le compte du décor.
	 *
	 * `importBankStatement()` part d'un fichier déposé dans `$_FILES` et le fait analyser par
	 * `OfxParserLib` : un test qui veut seulement rattacher ses mouvements pose la ligne par `create()`.
	 */
	protected function getImport(): Import {

		return $this->once('import', fn() => self::createImport($this->getBankAccount()));

	}

	/** La même pose, pour les tests du paquet qui étendent une autre base que celle-ci. */
	public static function createImport(BankAccount $eBankAccount): Import {

		$eImport = new Import([
			'filename' => 'decor-bancaire-'.uniqid().'.ofx',
			'account' => $eBankAccount,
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
	 * Un mouvement bancaire sur le compte du décor, rechargé avec ses rapprochements et ses écritures.
	 *
	 * Le décor de caisse pose ses mouvements sans compte, ce qu'un import réel ne fait jamais, et la
	 * contrepartie de banque d'une allocation lit le compte du mouvement. Le compte se pose par le
	 * modèle : aucun geste du produit n'écrit le compte d'un mouvement, il vient de l'import.
	 */
	protected function createBankCashflow(string $type, float $amount, string $memo, string $date = ''): Cashflow {

		$eCashflow = $this->createCashflow($type, $amount, $memo, $date);
		$eCashflow['account'] = $this->getBankAccount();

		Cashflow::model()->select('account')->update($eCashflow);

		return CashflowLib::getById($eCashflow['id']);

	}

	/**
	 * Un mouvement non persisté, que rien n'a encore rapproché ni alloué, pour interroger les listes du
	 * panneau : elles lisent son type, sa date et le plus gros règlement qu'il accepte
	 * (`Cashflow::getReconciliationPaymentMax()`), donc son montant, ses rapprochements et la commission
	 * qu'un justificatif d'achat rattaché dirait retenue (`proof\CashflowLib::fillCommission()`), aucune
	 * pour un mouvement que rien n'a encore justifié.
	 */
	protected function buildCashflow(string $type, float $amount, string $date = ''): Cashflow {

		return new Cashflow([
			'type' => $type,
			'date' => $date ?: \Clock::date(),
			'amount' => match($type) {
				Cashflow::DEBIT => -1 * abs($amount),
				Cashflow::CREDIT => abs($amount),
			},
			'cReconciliation' => new \Collection(),
			'cOperationCashflow' => new \Collection(),
			'eProofCommission' => new \proof\Proof(),
		]);

	}

	/**
	 * Un mouvement alloué par le formulaire du journal, et non par `createFromValues()` : c'est
	 * `prepareOperations()` qui déduit la contrepartie de banque, lie les écritures au mouvement et le
	 * passe à ALLOCATED, et c'est ce chemin que les cas de modification rejouent ensuite.
	 *
	 * Un montant négatif est un débit : la ligne est débitée du montant, la banque créditée.
	 */
	protected function createAllocatedCashflow(float $amount, string $class = self::ACCOUNT_SALARY, string $description = 'Salaire du décor bancaire'): Cashflow {

		$eCashflow = $this->createBankCashflow(($amount < 0) ? Cashflow::DEBIT : Cashflow::CREDIT, $amount, 'Virement du décor bancaire');
		$eMethod = $this->getMethod();

		$_POST = [
			'journalCode' => $this->getJournalCode($amount)['id'],
			'paymentMethod' => $eMethod['id'],
		];

		$cOperation = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $this->getFinancialYear()['id'],
			'cashflow' => $eCashflow['id'],
			'paymentMethod' => $eMethod['id'],
			'paymentDate' => $eCashflow['date'],
			'date' => [0 => $eCashflow['date']],
			'accountNumber' => [0 => $class],
			'accountLabel' => [0 => \account\AccountLabelLib::pad($class)],
			'description' => [0 => $description],
			'document' => [0 => ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => ($amount < 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT],
			'amount' => [0 => abs($amount)],
			'vatRate' => [0 => '0'],
			'vatValue' => [0 => '0'],
		], 'create', $eCashflow);

		$_POST = [];

		$this->assertEquals(2, $cOperation->count(), 'l\'allocation du décor porte une ligne et sa contrepartie de banque');

		return CashflowLib::getById($eCashflow['id']);

	}

	/** Le hash du groupe d'écritures d'un mouvement alloué. */
	protected function getAllocationHash(Cashflow $eCashflow): string {

		return $eCashflow['cOperationCashflow']->first()['operation']['hash'];

	}

	/** La ligne du groupe qui n'est pas la contrepartie de banque, et la contrepartie. */
	protected function splitAllocation(\Collection $cOperation): array {

		$isBank = fn(\journal\Operation $e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS);

		return [
			$cOperation->find(fn($e) => $isBank($e) === FALSE)->first(),
			$cOperation->find($isBank)->first(),
		];

	}

	/**
	 * Une vente du décor de caisse dont les articles portent un compte : l'export lit le compte de
	 * chaque article, et l'article du décor n'a pas de produit qui le lui donnerait. Le compte se pose
	 * par le modèle sur les articles de la vente, l'article ne l'acceptant du formulaire qu'en
	 * comptabilité et `ItemLib::buildFromInput()` du décor de caisse ne le postant pas.
	 */
	protected function createSaleForExport(float $amount, string $paidAt, bool $withPayment = TRUE): \selling\Sale {

		$eSale = $this->createSale($amount, $paidAt, withPayment: $withPayment);

		\selling\Item::model()
			->whereSale($eSale)
			->update(['accountNumber' => self::ACCOUNT_SALE]);

		return \selling\SaleLib::getById($eSale['id']);

	}

	/** Une facture de commercialisation du montant demandé, faite d'une vente : un montant négatif en fait un avoir. */
	protected function createSellingInvoice(float $amount): \selling\Invoice {

		$eStructure = $this->getStructureFull();

		$eSale = $this->createSaleForExport($amount, \Clock::date(), withPayment: FALSE);

		$eInvoiceBase = \selling\InvoiceLib::getNew($eStructure, \selling\Invoice::FINAL);
		$eInvoiceBase['status'] = \selling\Invoice::CONFIRMED;

		$cInvoice = \selling\InvoiceLib::buildCollectionForInvoice($eStructure, $eInvoiceBase, [(string)$eSale['id']]);

		\selling\InvoiceLib::createCollection($cInvoice);

		return \selling\InvoiceLib::getById($cInvoice->first()['id']);

	}

	/**
	 * Le règlement d'une vente ou d'une facture, chargé avec le document que le rapprochement recalcule.
	 *
	 * `ReconciliationLib::create()` fait recalculer le document par `PaymentTransactionLib::recalculate()`,
	 * qui exige `profile`, `secured`, `closed` sur une vente et `profile`, `sales` sur une facture : la
	 * sélection par défaut du règlement ne charge sa vente que par son identifiant. C'est la sélection que
	 * pose déjà `ReconciliationLib::getPaymentCollectionForReconciliation()` pour proposer le règlement à
	 * l'écran de rapprochement.
	 */
	protected function getPaymentForReconciliation(\selling\Sale|\selling\Invoice $eElement): \payment\Payment {

		$selection = \payment\Payment::getSelection() + [
			'sale' => \selling\Sale::getSelection(),
			'invoice' => \selling\Invoice::getSelection(),
		];

		return \payment\PaymentTransactionLib::getAll($eElement, $selection)->first();

	}

	/**
	 * Une facture de vente confirmée, réglée par virement et rapprochée d'un mouvement bancaire, par les
	 * chemins du produit : la facture prend les règlements de sa vente, le rapprochement pose le mouvement
	 * sur le règlement. Rendu le rapprochement, d'où se lisent le mouvement, le règlement et la facture.
	 *
	 * `$invoiced` est le montant de la facture, `$paid` celui du règlement, `$bank` celui du mouvement :
	 * les écarts entre les trois sont ce que les cas mesurent.
	 */
	protected function createInvoiceReconciled(float $invoiced, float $paid, float $bank): Reconciliation {

		$eStructure = $this->getStructureFull();
		$date = \Clock::date();

		$eSale = $this->createSaleForExport($invoiced, $date, withPayment: FALSE);

		$eInvoiceBase = \selling\InvoiceLib::getNew($eStructure, \selling\Invoice::FINAL);
		$eInvoiceBase['status'] = \selling\Invoice::CONFIRMED;

		$cInvoice = \selling\InvoiceLib::buildCollectionForInvoice($eStructure, $eInvoiceBase, [(string)$eSale['id']]);

		\selling\InvoiceLib::createCollection($cInvoice);

		$eInvoice = \selling\InvoiceLib::getById($cInvoice->first()['id']);

		// Le règlement naît à hauteur de la facture, et n'est porté au-delà qu'une fois le rapprochement
		// écrit : `Invoice::acceptReconciliate()` ferme le rapprochement d'une facture déjà surpayée,
		// alors que le trop-perçu est justement l'un des écarts que ces cas mesurent.
		\payment\PaymentTransactionLib::createForTransaction($eInvoice, new \payment\Payment([
			'method' => $this->getMethod(),
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => min($paid, $invoiced),
			'paidAt' => $date,
		]));

		$ePayment = $this->getPaymentForReconciliation($eInvoice);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, $bank, 'Virement du décor bancaire', $date);

		$eReconciliation = new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => Reconciliation::INVOICE,
			'payment' => $ePayment,
			'invoice' => \selling\InvoiceLib::getById($eInvoice['id']),
			'amount' => min($paid, $bank),
		]);

		ReconciliationLib::create($eReconciliation);

		if($paid > $invoiced) {

			$ePaymentOverpaid = $this->getPaymentForReconciliation($eInvoice);
			$ePaymentOverpaid['amountIncludingVat'] = $paid;

			\payment\PaymentLib::update($ePaymentOverpaid, ['amountIncludingVat']);

		}

		return $this->getReconciliation($eReconciliation['id']);

	}

	/**
	 * Une vente réglée par virement et rapprochée d'un mouvement du même montant.
	 */
	protected function createSaleReconciled(float $amount): Reconciliation {

		$date = \Clock::date();

		$eSale = $this->createSaleForExport($amount, $date);
		$ePayment = $this->getPaymentForReconciliation($eSale);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, $amount, 'Virement du décor bancaire', $date);

		$eReconciliation = new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => Reconciliation::SALE,
			'payment' => $ePayment,
			'sale' => $eSale,
			'amount' => $amount,
		]);

		ReconciliationLib::create($eReconciliation);

		return $this->getReconciliation($eReconciliation['id']);

	}

	/**
	 * Une facture électronique reçue, une ligne à `VAT_RATE`, réglée et rapprochée d'un débit.
	 *
	 * Le règlement et le rapprochement s'écrivent par le modèle, comme dans les autres tests du paquet :
	 * `ReconciliationLib::create()` déclare le règlement d'une facture électronique à la plateforme, ce
	 * qu'aucun cas d'export ne lit. Le règlement est positif quel que soit le sens, comme la production
	 * les stocke, et le rapprochement négatif face au débit. La facture porte `paymentAmount` dès sa
	 * création : c'est la synchronisation qui le pose en production, pas un geste du produit.
	 */
	protected function createInvoicingReconciled(float $invoiced, float $paid, float $bank): Reconciliation {

		$date = \Clock::date();
		$eMethod = $this->getMethod();

		$priceExcludingVat = round($invoiced / (1 + self::VAT_RATE / 100), 2);
		$vat = round($invoiced - $priceExcludingVat, 2);

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => \invoicing\Invoicing::IN,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => 380,
			'date' => $date,
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => $this->getThirdParty(),
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => $priceExcludingVat,
			'priceIncludingVat' => $invoiced,
			'netPriceIncludingVat' => $invoiced,
			'paymentAmount' => $paid,
			'hasVat' => TRUE,
			'vat' => $vat,
			'vatByRate' => [['vatRate' => self::VAT_RATE, 'amount' => $priceExcludingVat, 'vat' => $vat]],
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_APPROVED,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		$eLine = new \invoicing\Line([
			'invoicing' => $eInvoicing,
			'identifier' => '1',
			'name' => 'Fournitures du décor bancaire',
			'description' => '',
			'netPriceExcludingVat' => $priceExcludingVat,
			'netPriceIncludingVat' => $invoiced,
			'vatRate' => self::VAT_RATE,
			'accountNumber' => self::ACCOUNT_PURCHASE,
		]);

		\invoicing\LineLib::createIgnore($eLine);

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, $bank, 'Prélèvement du décor bancaire', $date);

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::INVOICING,
			'invoicing' => $eInvoicing,
			'structure' => $this->eStructure,
			'amountIncludingVat' => $paid,
			'method' => $eMethod,
			'methodName' => $eMethod['name'],
			'status' => \payment\Payment::PAID,
			'paidAt' => $date,
			'cashflow' => $eCashflow,
			'updatable' => FALSE,
		]);

		\payment\Payment::model()->insert($ePayment);

		$eReconciliation = new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => Reconciliation::INVOICING,
			'payment' => $ePayment,
			'paymentMethod' => $eMethod,
			'invoicing' => $eInvoicing,
			'amount' => -1 * min($paid, abs($bank)),
			'paidAt' => $date,
		]);

		Reconciliation::model()->insert($eReconciliation);

		return $this->getReconciliation($eReconciliation['id']);

	}

	/** Un rapprochement du décor rechargé avec son mouvement, son règlement et sa pièce. */
	protected function getReconciliation(int $id): Reconciliation {

		return Reconciliation::model()
			->select(Reconciliation::getSelection())
			->whereId($id)
			->get();

	}

}
?>
