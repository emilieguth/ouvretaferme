<?php
namespace preaccounting;

/**
 * Le décor des tests d'export FEC du paquet, monté par le test et non emprunté à la base.
 *
 * Neuf fichiers lisaient des lignes de la copie de production de la structure 7 : quinze opérations de
 * caisse, huit ventes, huit factures, un client, un produit, une facture électronique. Un rechargement
 * depuis la production ou un essai manuel dans le produit les déplaçait, et le test rougissait sans
 * qu'aucun code n'ait changé. Chaque cas pose désormais ici ce qu'il exporte, dans la transaction de la
 * méthode, avec exactement les propriétés que ses assertions lisent.
 *
 * Ce qui ne tient pas au FEC (le sac des couches, le cahier, le client, la vente, le marché, le mouvement
 * bancaire) est dans `\cash\RegisterFixtureTest`. Ce qui suit est propre à l'export : une ligne de
 * caisse par source et par taux, une vente à plusieurs taux, une facture générée depuis une vente, un
 * acompte, un client associé pour l'autoconsommation, un produit, la bascule de régime, et l'import au
 * livre journal qui donne à une ligne posée son `accountingHash`.
 *
 * Le mode de règlement du décor est celui des espèces de la structure, lu par son `fqn` quand il existe
 * et créé sinon : c'est un mode de la structure au même titre que son plan de comptes. Un cahier en
 * espèces n'est relié à aucun partenaire, donc `CashLib::create()` n'exige de lui aucune transaction.
 *
 * L'article d'une vente se construit ici et non par `RegisterFixtureTest::createItem()`, qui est
 * privé et fixe le taux à 5,5 % : l'export ventile par taux, et ses cas demandent du 20 %, du 0 % et
 * des ventes à deux taux. Le jour où le décor de caisse ouvre son constructeur d'article à un taux,
 * celui-ci disparaît.
 *
 * Les écritures se datent du jour, dans l'exercice ouvert de la structure hôte, et le cahier n'est
 * jamais clôturé : aucune borne ne dépend de ce que porte la production.
 */
abstract class FecFixtureTest extends \cash\RegisterFixtureTest {

	/** Un solde initial non nul : un cahier vide ne prouverait rien sur une sortie d'argent. */
	const INITIAL_BALANCE = 1000.00;

	/** Comptes du plan de la structure hôte : une vente de marchandises, un achat de marchandises. */
	const ACCOUNT_SALE = '707';
	const ACCOUNT_PURCHASE = '607';

	/**
	 * La tenue que supposent tous les cas d'un fichier, posée sur l'exercice du jour avant chacun, ou NULL
	 * pour celle du décor. Un cas en trésorerie ventile les règlements d'une pièce et la contrepartie
	 * choisie, quand l'engagement sort la pièce sans ses règlements et porte tout le dû au tiers (`FecLib`,
	 * `isAccrual`) : écrit pour l'un, il ne lit rien de ce qu'il cherche sous l'autre.
	 */
	const ACCOUNTING_TYPE = NULL;

	/**
	 * `AccountingTest` connecte la structure par son identifiant et sa version seulement, quand
	 * `CashLib::createPrivate()` lit sa forme juridique et `ProductSetting::getVatRates()` son pays sur
	 * `Structure::getConnected()`. La structure entière est reposée comme connectée, ce que fait aussi
	 * `\dev\ApiTest::init()` ; `isConnected()` compare par identifiant, la connexion à la base ne bouge pas.
	 */
	public function init(): void {

		parent::init();

		\structure\Structure::setConnected(\structure\StructureLib::getById($this->eStructure['id']));

	}

	/**
	 * L'export d'un exercice à l'engagement écrit la TVA d'une vente ou d'un achat non réglé sur 44588 ou
	 * 44589, et `FecLib` lit ces comptes sans repli : leur absence lève une `TypeError` dans
	 * `getFecLine()`. Le décor les pose au plan de l'exercice du jour de F1 (`FixtureLib`), et
	 * son relevé nomme celui qui manque.
	 */
	public function setUp(): void {

		parent::setUp();

		if(static::ACCOUNTING_TYPE !== NULL) {
			$this->setAccountingType(static::ACCOUNTING_TYPE);
		}

	}

	/**
	 * Un compte du plan de l'exercice du jour, ouvert dans la transaction s'il n'y est pas : le plan d'une
	 * structure ne porte que les sous-comptes qu'elle a créés, quand un cas en suppose un. Le compte porte
	 * `createdBy`, d'où l'administrateur mis en ligne le temps de l'ouvrir.
	 */
	protected function openAccount(string $class, string $description, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty()): \account\Account {

		$eFinancialYear = $this->getFinancialYear();

		$eAccount = \account\AccountLib::askByClass($class, $eFinancialYear);

		if($eAccount->notEmpty()) {
			return $eAccount;
		}

		$eUserOnline = \user\ConnectionLib::getOnline();
		$this->setAdminOnline();

		$eAccount = \journal\HistoryFixtureTest::account($eFinancialYear, $class, $description, $eThirdParty);

		\user\ConnectionLib::setOnline($eUserOnline);

		return $eAccount;

	}

	/**
	 * Le mode espèces de la structure, lu quand il existe, créé sinon. `MethodLib` le mémoïse par
	 * structure et `RegisterFixtureTest::tearDown()` purge ce cache.
	 */
	protected function getMethod(): \payment\Method {

		return $this->once('method', fn() => $this->getMethodByFqn(\payment\MethodLib::CASH, 'Espèces'));

	}

	/** Un second mode de la structure, pour les cas qui filtrent par mode et doivent en avoir deux. */
	protected function getMethodCheck(): \payment\Method {

		return $this->once('methodCheck', fn() => $this->getMethodByFqn(\payment\MethodLib::CHECK, 'Chèque'));

	}

	/** Le virement de la structure : un règlement rapproché d'un mouvement bancaire n'arrive pas en espèces. */
	protected function getMethodTransfer(): \payment\Method {

		return $this->once('methodTransfer', fn() => $this->getMethodByFqn(\payment\MethodLib::TRANSFER, 'Virement'));

	}

	/** La cagnotte de la structure : `PaymentLib::create()` fait naître la cagnotte du client sur ce seul `fqn`. */
	protected function getMethodWallet(): \payment\Method {

		return $this->once('methodWallet', fn() => $this->getMethodByFqn(\payment\MethodLib::WALLET, 'Cagnotte'));

	}

	private function getMethodByFqn(string $fqn, string $name): \payment\Method {

		$eMethod = \payment\MethodLib::getByFqn($this->eStructure, $fqn);

		if($eMethod->empty()) {

			$eMethod = new \payment\Method([
				'structure' => $this->eStructure,
				'fqn' => $fqn,
				'name' => $name,
				'online' => FALSE,
				'status' => \payment\Method::ACTIVE,
			]);

			\payment\MethodLib::create($eMethod);

		}

		return $eMethod;

	}

	/**
	 * L'exercice qui porte le jour : c'est lui que l'export lit pour dater et régir une écriture, et le
	 * plan de comptes du décor est le sien. Lu par le cache de `FinancialYearLib`, que `setAccountingMode()`
	 * purge après avoir écrit.
	 */
	protected function getFinancialYear(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getFinancialYearForDate(\Clock::date(), \financialYear\FinancialYearLib::getAll());

	}

	protected function requireFinancialYear(): bool {

		return $this->assertTrue($this->getFinancialYear()->notEmpty(), 'la structure '.static::STRUCTURE.' porte un exercice qui contient le jour, où l\'export date ses écritures');

	}

	/**
	 * Un compte courant d'associé, celui que le produit demande sur un prélèvement privé d'une société avant
	 * de l'importer : le premier du plan, ouvert sous 4551 s'il n'y en a aucun.
	 */
	protected function getAssociateAccount(): \account\Account {

		return $this->once('associateAccount', function() {

			$cAccount = \account\AccountLib::getAssociates(\financialYear\FinancialYearLib::getLastFinancialYear());

			return $cAccount->empty() ?
				$this->openAccount(\account\AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS.'1', 'Compte courant de l\'associé du décor', $this->getThirdParty()) :
				$cAccount->first();

		});

	}

	protected function requireAssociateAccount(): bool {

		return $this->assertTrue($this->getAssociateAccount()->notEmpty(), 'le plan de la structure '.static::STRUCTURE.' porte un compte courant d\'associé sous '.\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS);

	}

	/** Le plan de comptes de l'exercice du jour, tel que l'export le reçoit. */
	protected function getAccounts(): \Collection {

		return \account\AccountLib::askAll($this->eStructure, $this->getFinancialYear());

	}

	/**
	 * La structure telle que `ResumeLib` et `ImportLib` l'attendent : `AccountingTest` ne sélectionne que
	 * l'identifiant et la version, et l'import exige ses exercices.
	 */
	protected function getStructureAccounting(): \structure\Structure {

		$eStructure = $this->getStructureFull();

		$eStructure['cFinancialYear'] = \financialYear\FinancialYearLib::getAll();
		$eStructure['eFinancialYear'] = $this->getFinancialYear();

		return $eStructure;

	}

	/**
	 * Les filtres de l'export tels que l'écran les pose : tous les cahiers de la structure, dont celui du
	 * décor, et tous ses modes, plus le mode fictif des marchés. Montés à la demande et non dans `init()`,
	 * le cahier du décor n'existant qu'une fois la méthode ouverte.
	 */
	protected function getSearch(): \Search {

		return $this->once('search', function() {

			$cMethod = \payment\MethodLib::getByStructure($this->eStructure, NULL, FALSE);
			$cMethod->offsetSet(SaleLib::MARKET_PAYMENT_METHOD_FAKE_ID, new \payment\Method([
				'id' => SaleLib::MARKET_PAYMENT_METHOD_FAKE_ID,
				'name' => 'Caisse',
			]));

			$search = new \Search();
			$search->set('cRegister', \cash\RegisterLib::getAll());
			$search->set('cMethod', $cMethod);
			$search->set('accountNumber', NULL);

			return $search;

		});

	}

	/**
	 * Le cahier de la méthode, en espèces, ouvert par son solde initial et porteur de ses comptes : sans
	 * `hasAccounts`, un écart de caisse n'aurait pas de contrepartie et l'export ne saurait le loger.
	 */
	protected function getRegister(): \cash\Register {

		return $this->once('register', function() {

			$this->openAccount(self::ACCOUNT_REGISTER, 'Caisse du décor à l\'encaissement');
			$this->openAccount(self::ACCOUNT_REGISTER_BANK, 'Banque du décor');

			return $this->createRegisterOpen(self::INITIAL_BALANCE, $this->getMethod(), TRUE);

		});

	}

	/**
	 * Une ligne de caisse du cahier, datée du jour et validée : l'export et l'import ne lisent que les
	 * lignes valides. `CashLib::create()` pose toute ligne en brouillon, c'est la validation du cahier
	 * jusqu'au jour qui la valide, comme le geste du produit.
	 */
	protected function createCash(string $source, string $type, float $amountIncludingVat, array $properties = []): \cash\Cash {

		$eRegister = $this->getRegister();

		$eCash = new \cash\Cash($properties + [
			'register' => $eRegister,
			'date' => \Clock::date(),
			'source' => $source,
			'type' => $type,
			'amountIncludingVat' => $amountIncludingVat,
			'description' => 'Ligne du décor FEC ('.$source.')',
		]);

		// Sans build(), qui borne le compte à la source et les montants à la TVA : le décor fixe les écritures
		// d'une ligne donnée, et la saisie qui la refuserait s'éprouve dans cash/test (BankTransferAccount)
		\cash\CashLib::create($eCash);
		\cash\CashLib::validateUntilDate($eRegister, \Clock::date());

		return $this->getCashForFec($eCash['id']);

	}

	/**
	 * Une ligne de caisse à TVA, saisie à la main (achat, vente, autre) : `CashLib::createWithVat()` prend
	 * les montants tels quels quand la structure est assujettie, et les ramène au TTC sinon.
	 */
	protected function createCashWithVat(string $source, string $type, float $amountIncludingVat, float $vatRate, string $accountNumber, array $properties = []): \cash\Cash {

		return $this->createCash($source, $type, $amountIncludingVat, $properties + $this->splitVat($amountIncludingVat, $vatRate) + [
			'accountNumber' => $accountNumber,
		]);

	}

	/**
	 * Une ligne d'encaissement d'une vente ou d'une facture, telle que l'import en caisse la pose depuis un
	 * règlement : un taux par ligne, le règlement et le document qu'elle solde, le client pour le tiers
	 * de l'écriture. Par le chemin de l'écran des suggestions (`SuggestionLib::importCreate()`), qui
	 * rattache le règlement à sa ligne (`Payment.cash`) : c'est ce lien que l'import à l'engagement lit
	 * pour laisser au cahier un document réglé en caisse (D7), et `CashLib::create()` seul ne le pose pas.
	 */
	protected function createCashSelling(\selling\Sale|\selling\Invoice $eDocument, \payment\Payment $ePayment, float $amountIncludingVat, float $vatRate, array $properties = []): \cash\Cash {

		$source = ($eDocument instanceof \selling\Sale) ? \cash\Cash::SELL_SALE : \cash\Cash::SELL_INVOICE;
		$field = ($eDocument instanceof \selling\Sale) ? 'sale' : 'invoice';

		$eRegister = \cash\RegisterLib::getById($this->getRegister()['id']);

		$eCash = new \cash\Cash($properties + $this->splitVat($amountIncludingVat, $vatRate) + [
			'register' => $eRegister,
			'date' => \Clock::date(),
			'source' => $source,
			'type' => \cash\Cash::CREDIT,
			'amountIncludingVat' => $amountIncludingVat,
			'description' => 'Ligne du décor FEC ('.$source.')',
			$field => $eDocument,
			'payment' => $ePayment,
			'customer' => $eDocument['customer'],
		]);

		\cash\SuggestionLib::importCreate($eCash);
		\cash\CashLib::validateUntilDate($eRegister, \Clock::date());

		return $this->getCashForFec($eCash['id']);

	}

	/** Le TTC ventilé en HT et TVA au centime, comme l'import en caisse le calcule pour un taux. */
	protected function splitVat(float $amountIncludingVat, float $vatRate): array {

		$amountExcludingVat = round($amountIncludingVat / (1 + $vatRate / 100), 2);

		return [
			'amountExcludingVat' => $amountExcludingVat,
			'vat' => round($amountIncludingVat - $amountExcludingVat, 2),
			'vatRate' => $vatRate,
			'hasVat' => ($vatRate > 0),
		];

	}

	/** La ligne telle que l'export la lit : `CashLib::getForAccountingCheck()` charge ces délégués. */
	protected function getCashForFec(int $id): \cash\Cash {

		return \cash\Cash::model()
			->select(\cash\CashElement::getSelection() + [
				'payment' => \payment\PaymentElement::getSelection(),
				'cashflow' => ['id', 'amount', 'account' => ['accountNumber']],
				'sale' => \selling\SaleElement::getSelection() + [
					'customer' => ['name', 'accountingNature', 'accountingIgnoredAt', 'accountingAccountNumber'],
					'cItem' => ResumeLib::selectSaleItems(),
					'cPayment' => new \payment\PaymentModel()
						->select(\payment\Payment::getSelection())
						->delegateCollection('sale', 'id'),
				],
				'invoice' => \selling\InvoiceElement::getSelection() + [
					'cSale' => new \selling\SaleModel()
						->select(['id', 'shipping', 'shippingVatRate', 'structure', 'cItem' => ResumeLib::selectSaleItems()])
						->delegateCollection('invoice'),
					'cPayment' => new \payment\PaymentModel()
						->select(\payment\Payment::getSelection())
						->delegateCollection('invoice', 'id'),
				],
				'wallet' => ['id', 'source', 'amount', 'customer' => ['name', 'type', 'destination']],
			])
			->whereId($id)
			->get();

	}

	/**
	 * Le compte bancaire de la structure sur lequel un mouvement du décor est constaté : l'export prend
	 * sa contrepartie sur le compte du mouvement, et le cahier de caisse n'en connaît aucun de lui-même.
	 * Le compte 512 est celui du plan.
	 */
	protected function getBankAccount(): \bank\BankAccount {

		return $this->once('bankAccount', function() {

			$eBankAccount = new \bank\BankAccount([
				'description' => 'Compte bancaire du décor FEC '.uniqid(),
				'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
			]);

			\bank\BankAccountLib::create($eBankAccount);

			return $eBankAccount;

		});

	}

	/** Un mouvement bancaire porté par le compte du décor : c'est lui que la ligne de caisse rapproche. */
	protected function createCashflowOnBankAccount(string $type, float $amount, string $memo, string $date = ''): \bank\Cashflow {

		$eCashflow = $this->createCashflow($type, $amount, $memo, $date);

		$eCashflow['account'] = $this->getBankAccount();

		\bank\CashflowLib::update($eCashflow, ['account']);

		// Relu et non rendu tel quel : `Cashflow::acceptReconciliate()` lit `cReconciliation`, que seule
		// la sélection complète charge, et un rapprochement posé sur l'élément neuf échouerait à la
		// validation sans que le cas sache pourquoi.
		return \bank\CashflowLib::getById($eCashflow['id']);

	}

	/**
	 * Une vente livrée du jour dont les articles sont donnés un par un, chacun avec son taux : c'est la
	 * seule couche qui manque au décor de caisse pour l'export, qui ventile par taux.
	 *
	 * `$items` est une liste de `[montant TTC, taux]`, un produit du décor en troisième position quand
	 * le cas en veut un, et sinon le compte de vente du plan est posé sur l'article : l'export ne sait
	 * ventiler un article que par son compte, ou par celui de son produit, et l'écarte sans l'un des
	 * deux. Le règlement, quand il y en a un, solde la vente sur le mode du décor.
	 */
	protected function createSaleWithItems(array $items, array $properties = [], bool $withPayment = TRUE, \payment\Method $eMethod = new \payment\Method()): \selling\Sale {

		$eSale = $this->createSale(0.0, \Clock::date(), \selling\Sale::SALE, $properties, withPayment: FALSE, withItem: FALSE);

		$this->createItems($eSale, $items);

		$eSale = \selling\SaleLib::getById($eSale['id']);

		if($withPayment) {
			$this->createPayment($eSale, $eSale['priceIncludingVat'], $eMethod);
		}

		return \selling\SaleLib::getById($eSale['id']);

	}

	/** Un règlement encaissé sur une vente ou une facture, du jour, sur le mode du décor sauf à en donner un. */
	protected function createPayment(\selling\Sale|\selling\Invoice $eDocument, float $amount, \payment\Method $eMethod = new \payment\Method()): \payment\Payment {

		$ePayment = new \payment\Payment([
			'method' => $eMethod->notEmpty() ? $eMethod : $this->getMethod(),
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => $amount,
			'paidAt' => \Clock::date(),
		]);

		\payment\PaymentTransactionLib::createForTransaction($eDocument, $ePayment);

		return \payment\PaymentLib::getById($ePayment['id']);

	}

	/**
	 * Les articles d'une vente, construits comme le formulaire les poste : `ItemLib::buildFromInput()` est
	 * le seul chemin qui calcule les prix et la TVA de la vente. Le prix est verrouillé sur le montant
	 * donné, l'unité est celle du produit quand il y en a un.
	 */
	protected function createItems(\selling\Sale $eSale, array $items): \Collection {

		$input = [];

		foreach($items as $position => $item) {

			[$amount, $vatRate] = $item;
			$eProduct = $item[2] ?? new \product\Product();

			$properties = [
				'product' => $eProduct->notEmpty() ? $eProduct['id'] : '',
				'nature' => \selling\Item::GOOD,
				'organic' => \product\Product::NO,
				'qualities' => [],
				'name' => 'Article du décor FEC à '.$vatRate.' %',
				'packaging' => '',
				'locked' => \selling\Item::PRICE,
				'unit' => '',
				'unitPrice' => $amount,
				'unitPriceDiscount' => '',
				'number' => 1,
				'price' => '',
				'vatRate' => $vatRate,
			];

			foreach($properties as $property => $value) {
				$input[$property][$position] = $value;
			}

		}

		$fw = new \FailWatch();
		$cItem = \selling\ItemLib::buildFromInput($eSale, $input, TRUE);
		$this->assertTrue($fw->ok(), 'articles de la vente refusés : '.json_encode($fw->get()));

		\selling\ItemLib::createCollection($eSale, $cItem);

		// Le compte se pose après coup, comme depuis l'écran de précomptabilité : le formulaire d'ajout ne le
		// lit pas au livre des recettes (`ItemLib::getPropertiesCreate()`), et ce décor sert tous les régimes
		foreach($cItem as $position => $eItem) {

			if($eItem['product']->empty()) {

				$eItem['accountNumber'] = $items[$position][3] ?? self::ACCOUNT_SALE;

				\selling\ItemLib::update($eItem, ['accountNumber']);

			}

		}

		return $cItem;

	}

	/**
	 * Le compte de vente posé sur tous les articles d'un marché, le sien et ceux de ses ventes de caisse :
	 * `RegisterFixtureTest::createMarket()` les crée sans produit ni compte, et l'export les écarterait.
	 */
	protected function setMarketItemsAccount(\selling\Sale $eSaleMarket): void {

		$cSale = \selling\SaleLib::getByParent($eSaleMarket, FALSE);
		$cSale[] = $eSaleMarket;

		foreach($cSale as $eSale) {

			foreach(\selling\ItemLib::getBySale($eSale) as $eItem) {

				$eItem['sale'] = $eSale;
				$eItem['accountNumber'] = self::ACCOUNT_SALE;

				\selling\ItemLib::update($eItem, ['accountNumber']);

			}

		}

	}

	/**
	 * La facture finale d'une vente du décor, confirmée, par le chemin du produit : c'est
	 * `InvoiceLib::createFinal()` qui reporte sur elle les règlements de la vente et lie la vente à sa
	 * facture. La vente est relue avant, la facture lisant sur elle ses taux et sa nature.
	 */
	protected function createInvoice(\selling\Sale $eSale): \selling\Invoice {

		$eStructure = $this->getStructureFull();
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$eInvoice = \selling\InvoiceLib::getNew($eStructure, \selling\Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $eSale['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'cSale' => new \Collection([$eSale]),
			'sales' => [$eSale['id']],
		]);

		\selling\InvoiceLib::create($eInvoice);

		// Le numéro et le document d'une facture ne sont posés qu'à la génération du PDF
		// (`InvoiceLib::generate()`), dont c'est le seul morceau qui n'imprime rien. Sans lui la facture
		// existe sans numéro, et tout ce qui la désigne par son numéro en FEC compare NULL à NULL.
		\selling\InvoiceLib::associateDocument($eInvoice);

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	/**
	 * La facture passée à l'état généré, sans passer par `InvoiceLib::generate()`, qui construit un PDF et
	 * ouvre sa propre transaction.
	 *
	 * `InvoiceLib::update()` exige `oldStatus` : c'est lui qui dit d'où vient la facture, et la règle de
	 * transition le lit avant d'écrire.
	 */
	protected function setInvoiceGenerated(\selling\Invoice $eInvoice): \selling\Invoice {

		$eInvoice['oldStatus'] = $eInvoice['status'];
		$eInvoice['status'] = \selling\Invoice::GENERATED;
		$eInvoice['generation'] = \selling\Invoice::SUCCESS;

		\selling\InvoiceLib::update($eInvoice, ['status', 'generation']);

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	/**
	 * Le rapprochement du dernier règlement non rapproché d'une facture avec un mouvement bancaire.
	 *
	 * C'est lui qui pose `payment.cashflow`, et c'est cette colonne qui fait entrer un règlement dans les
	 * écrans de précomptabilité : un règlement que rien ne rapproche n'y est jamais servi.
	 *
	 * Le règlement est relu avec sa facture entière parce que `ReconciliationLib::create()` fait
	 * recalculer le document par `PaymentTransactionLib::recalculate()`, qui en exige `profile` et
	 * `sales` : la sélection par défaut du règlement ne charge la sienne que par son identifiant.
	 */
	protected function reconcileInvoicePayment(\selling\Invoice $eInvoice, float $amount): \bank\Reconciliation {

		$ePayment = \payment\PaymentTransactionLib::getAll(
			$eInvoice,
			\payment\Payment::getSelection() + ['invoice' => \selling\Invoice::getSelection()]
		)->find(fn($ePayment) => $ePayment['cashflow']->empty(), limit: 1, default: new \payment\Payment());

		$eReconciliation = new \bank\Reconciliation([
			'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, $amount, 'Virement du décor FEC'),
			'source' => \bank\Reconciliation::INVOICE,
			'payment' => $ePayment,
			'invoice' => \selling\InvoiceLib::getById($eInvoice['id']),
			'amount' => $amount,
		]);

		\bank\ReconciliationLib::create($eReconciliation);

		return \bank\ReconciliationLib::getById($eReconciliation['id']);

	}

	/**
	 * La facture électronique sortante d'une facture du décor : même numéro, mêmes montants, rattachée à
	 * elle par le geste du produit (`InvoiceLib::associateInvoicing()`).
	 *
	 * `pdpStatus` vaut RECEIVED et pas NULL : `InvoicingLib::getExcludedIds()` écarte des écrans de
	 * précomptabilité toute facture électronique sans statut de plateforme ou approuvée partiellement,
	 * et une facture posée sans statut ne serait jamais servie à l'import.
	 */
	protected function createInvoicing(\selling\Invoice $eInvoice): \invoicing\Invoicing {

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => 990000000 + mt_rand(0, 9999999),
			'partner' => $this->getPartner(),
			'direction' => \invoicing\Invoicing::OUT,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => $eInvoice['number'],
			'type' => 380,
			'date' => $eInvoice['date'],
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'invoice' => $eInvoice,
			'priceExcludingVat' => $eInvoice['priceExcludingVat'],
			'priceIncludingVat' => $eInvoice['priceIncludingVat'],
			'netPriceIncludingVat' => $eInvoice['netPriceIncludingVat'],
			'hasVat' => $eInvoice['hasVat'],
			'vat' => $eInvoice['vat'],
			'vatByRate' => $eInvoice['vatByRate'],
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_RECEIVED,
			'createdAt' => \Clock::datetime(),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		$this->createInvoicingLines($eInvoicing);

		\selling\InvoiceLib::associateInvoicing($eInvoicing);

		return $eInvoicing;

	}

	/**
	 * Une facture reçue dont l'émetteur dit sa TVA exigible à l'encaissement (BT-8 à 432) : sa TVA attend
	 * le paiement quel que soit le compte de ses lignes. Sans ce code, le compte d'achat du décor étant
	 * un bien, la TVA se déduit dès la facture (D15).
	 */
	protected const VAT_DUE_ON_PAYMENT = ['vatDueDateCode' => \invoicing\InvoicingSetting::VAT_DUE_DATE_UBL_PAID];

	/**
	 * Une facture électronique reçue, d'un montant et d'un taux donnés : c'est le sens achat, qui n'a
	 * aucune facture de vente derrière lui. Les montants sont ceux que la synchronisation pose, `paymentAmount`
	 * compris, et non le résultat d'un geste du produit. `$properties` porte ce qu'un cas
	 * veut autrement : la date du document, ou le type 381 d'un avoir aux totaux positifs.
	 */
	protected function createInvoicingIn(float $amountIncludingVat, float $vatRate, array $properties = []): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$priceExcludingVat = round($amountIncludingVat / (1 + $vatRate / 100), 2);
		$vat = round($amountIncludingVat - $priceExcludingVat, 2);

		$eInvoicing = new \invoicing\Invoicing($properties + [
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => \invoicing\Invoicing::IN,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'ACH-'.$partnerId,
			'type' => 380,
			'date' => \Clock::date(),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => $this->getThirdParty(),
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => $priceExcludingVat,
			'priceIncludingVat' => $amountIncludingVat,
			'netPriceIncludingVat' => $amountIncludingVat,
			'paymentAmount' => $amountIncludingVat,
			'hasVat' => TRUE,
			'vat' => $vat,
			'vatByRate' => [['vatRate' => $vatRate, 'amount' => $priceExcludingVat, 'vat' => $vat]],
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_RECEIVED,
			'createdAt' => \Clock::datetime(),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		$this->createInvoicingLines($eInvoicing, self::ACCOUNT_PURCHASE);

		return $eInvoicing;

	}

	/**
	 * Une ligne par taux annoncé par `vatByRate`.
	 *
	 * La ventilation d'une facture électronique passe par les comptes de ses lignes
	 * (`RatioTransactionLib::getAccounts()`) et lève dès qu'un taux n'a aucune ligne à quoi se rattacher :
	 * une facture électronique sans ligne n'est pas un cas limite, c'est une facture que rien ne peut
	 * comptabiliser. Le montant se lit en HT, `taxes` valant toujours `Sale::EXCLUDING` pour elles.
	 */
	private function createInvoicingLines(\invoicing\Invoicing $eInvoicing, string $accountNumber = self::ACCOUNT_SALE): void {

		foreach($eInvoicing['vatByRate'] as $position => ['vatRate' => $vatRate, 'amount' => $amount, 'vat' => $vat]) {

			$eLine = new \invoicing\Line([
				'invoicing' => $eInvoicing,
				'identifier' => (string)($position + 1),
				'name' => 'Ligne à '.$vatRate.' % du décor FEC',
				'description' => '',
				'netPriceExcludingVat' => $amount,
				'netPriceIncludingVat' => round($amount + $vat, 2),
				'vatRate' => $vatRate,
				'accountNumber' => $accountNumber,
			]);

			\invoicing\LineLib::createIgnore($eLine);

		}

	}

	/**
	 * Le règlement encaissé d'une facture électronique, rapproché d'un mouvement bancaire.
	 *
	 * `PaymentTransactionLib::createForTransaction()` pose la source et la structure ; le mouvement et la
	 * facture de vente restent à la charge de l'appelant, ce sont les deux liens que
	 * `associateInvoicing()` pose ensemble en production.
	 */
	protected function createPaymentOnInvoicing(\invoicing\Invoicing $eInvoicing, float $amount, \bank\Cashflow $eCashflow, array $properties = []): \payment\Payment {

		$ePayment = new \payment\Payment($properties + [
			'method' => $this->getMethodTransfer(),
			'methodName' => 'Virement',
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => $amount,
			'paidAt' => \Clock::date(),
			'invoice' => $eInvoicing['invoice'],
			'cashflow' => $eCashflow,
		]);

		\payment\PaymentTransactionLib::createForTransaction($eInvoicing, $ePayment);

		return \payment\PaymentLib::getById($ePayment['id']);

	}

	/**
	 * Une facture d'acompte sur une vente du décor, portée par un règlement déjà encaissé sur elle : c'est
	 * ce que `InvoiceLib::createDeposit()` attend, et c'est lui qui fait passer le règlement à la facture.
	 */
	protected function createInvoiceDeposit(\selling\Sale $eSale, \payment\Payment $ePayment): \selling\Invoice {

		$eStructure = $this->getStructureFull();
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$eInvoice = \selling\InvoiceLib::getNew($eStructure, \selling\Invoice::DEPOSIT);

		$eInvoice->merge([
			'customer' => $eSale['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'depositSale' => $eSale,
			'depositPayment' => $ePayment,
		]);

		\selling\InvoiceLib::create($eInvoice);

		// Même numérotation que `createInvoice()` : la pièce d'une facture à l'engagement se libelle par
		// son numéro, et le journal refuse une écriture sans libellé
		\selling\InvoiceLib::associateDocument($eInvoice);

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	/**
	 * Une vente de souscription livrée le jour même, son abonnement de `$deliveries` livraisons dont `$done` faites ce
	 * jour, les autres prévues après la clôture. `$items` est une liste de `[montant TTC, taux]` comme pour
	 * `createSaleWithItems()`, et le prix de l'offre et de l'abonnement en est la somme. Sans TVA, les articles n'ont pas
	 * de taux. `$properties` l'emporte sur les valeurs de la vente, comme pour `createSaleWithItems()`.
	 *
	 * L'abonnement est écrit directement en base : la comptabilité ne lit que `Pass.sale`, `Pass.price`,
	 * `Pass.deliveries`, `Sale.pass`, le contenu figé, un produit par article, et l'état et la date des livraisons, et la
	 * souscription par `PassLib::subscribe()` exige le catalogue et l'offre d'une structure ouverte aux abonnements
	 * (`PassSetting::isActive()`), que le décor de la comptabilité n'a pas.
	 */
	protected function createPassSale(int $deliveries, int $done, bool $hasVat = TRUE, array $items = [[110.00, 5.5]], array $properties = []): \selling\Sale {

		// Une structure non assujettie vend sans TVA : sa vente le porte, ses articles n'ont pas de taux
		if($hasVat === FALSE) {
			$items = array_map(fn(array $item) => [$item[0], 0.0], $items);
		}

		$price = array_sum(array_column($items, 0));

		$eSale = $this->createSaleWithItems($items, $properties + ['deliveredAt' => \Clock::date(), 'hasVat' => $hasVat], withPayment: FALSE);

		// L'offre et l'abonnement portent `createdBy`, d'où l'administrateur mis en ligne le temps de les poser
		$eUserOnline = \user\ConnectionLib::getOnline();
		$this->setAdminOnline();

		$eOffer = new \pass\Offer([
			'structure' => $this->eStructure,
			'name' => 'Panier du test',
			'type' => \pass\Offer::COUNT,
			'deliveries' => $deliveries,
			'price' => $price,
			'product' => $this->createProduct('Panier du test'),
		]);

		// Sans build() : l'offre n'est lue que pour exister, et OfferLib demande un catalogue que le décor n'a pas
		\pass\Offer::model()->insert($eOffer);

		$ePass = new \pass\Pass([
			'structure' => $this->eStructure,
			'offer' => $eOffer,
			'customer' => $eSale['customer'],
			'sale' => $eSale,
			'price' => $price,
			'deliveries' => $deliveries,
		]);

		// Sans build() : PassLib::subscribe() créerait sa propre vente et générerait le PDF de sa facture, quand le cas
		// veut celle du décor FEC
		\pass\Pass::model()->insert($ePass);

		\user\ConnectionLib::setOnline($eUserOnline);

		// Ce que PassLib::subscribe() pose sur sa vente de souscription
		\selling\Sale::model()->update($eSale, ['pass' => $ePass]);

		foreach($items as [$amount, $vatRate]) {

			$ePassProduct = new \pass\PassProduct([
				'pass' => $ePass,
				'structure' => $this->eStructure,
				'product' => $eOffer['product'],
				'name' => 'Panier du test',
				'number' => 1,
				'unitPrice' => $amount,
				'vatRate' => $vatRate,
			]);

			// Sans build() : le contenu figé que PassLib::subscribe() copie de l'offre, un produit par article de la vente, d'où la clôture tire la part de chaque livraison (`DeliveryLib::getSharesAt()`)
			\pass\PassProduct::model()->insert($ePassProduct);

		}

		for($position = 1; $position <= $deliveries; $position++) {

			$isDone = ($position <= $done);

			$eDelivery = new \pass\Delivery([
				'pass' => $ePass,
				'structure' => $this->eStructure,
				'position' => $position,
				'date' => $isDone ? \Clock::date() : NULL,
				'status' => $isDone ? \pass\Delivery::DONE : \pass\Delivery::PLANNED,
			]);

			// Sans build() ni DeliveryLib::done() : le cas pose l'état fait à une date, que done() daterait du jour du geste
			\pass\Delivery::model()->insert($eDelivery);

		}

		return \selling\SaleLib::getById($eSale['id']);

	}

	/**
	 * Une souscription telle que `\pass\PassLib::subscribe()` l'écrit : sa vente porte une ligne par taux, `$items` comme
	 * pour `createPassSale()`, au produit de l'offre, de profil `PASS`, sans compte, et son contenu figé est `$content`,
	 * une liste de `[produit, prix unitaire, taux]` à une unité chacun, dans l'ordre de ses rangs. Sans TVA, ni les
	 * lignes ni le contenu n'ont de taux. Le règlement reste à poser. `$properties` l'emporte sur les valeurs de la vente.
	 */
	protected function createPassSaleWithContent(array $items, array $content, bool $hasVat = TRUE, string $type = \selling\Item::PRIVATE, array $properties = []): \selling\Sale {

		$eSale = $this->createPassSale(6, 0, $hasVat, $items, $properties);

		$ePass = \pass\Pass::model()
			->select(['id', 'offer' => ['product']])
			->whereId($eSale['pass'])
			->get();

		$eProduct = $ePass['offer']['product'];

		// Sans build() : ce que `\pass\OfferLib::create()` pose sur le produit de l'offre, que le formulaire refuse
		\product\Product::model()->update($eProduct, ['profile' => \product\Product::PASS, 'status' => \product\Product::SPECIAL]);

		// Sans build() : le décor pose ses lignes sans produit et avec un compte, la souscription l'inverse
		\selling\Item::model()
			->whereSale($eSale)
			->update(['product' => $eProduct, 'accountNumber' => NULL, 'type' => $type, 'name' => 'Abonnement du décor']);

		\pass\PassProduct::model()
			->wherePass($ePass)
			->delete();

		foreach($content as [$eProductContent, $unitPrice, $vatRate]) {

			$ePassProduct = new \pass\PassProduct([
				'pass' => $ePass,
				'structure' => $this->eStructure,
				'product' => $eProductContent,
				'name' => $eProductContent['name'],
				'number' => 1,
				'unitPrice' => $unitPrice,
				'vatRate' => $hasVat ? $vatRate : 0.0,
			]);

			// Sans build() : le contenu figé que `\pass\PassLib::subscribe()` copie de l'offre
			\pass\PassProduct::model()->insert($ePassProduct);

		}

		// La vente a pu être lue pour ses comptes avant que son contenu change
		\pass\PassLib::clearCache();

		return \selling\SaleLib::getById($eSale['id']);

	}

	/**
	 * Un client rattaché à un tiers, ce que la nature d'autoconsommation exige : le tiers vit dans la base
	 * de la structure et se crée par son Lib, le lien se pose par celui du client. Le nom est neuf à chaque
	 * appel : le tiers prend celui que le client compose de son prénom et de son nom, et deux tiers de
	 * même nom se refusent.
	 */
	protected function createCustomerWithThirdParty(): \selling\Customer {

		$suffix = uniqid();

		$eCustomer = new \selling\Customer([
			'structure' => $this->getStructureFull(),
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'name' => 'Associé du décor FEC '.$suffix,
			'firstName' => 'Décor',
			'lastName' => 'Associé '.$suffix,
			'email' => 'fec-fixture-ai-'.$suffix.'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\CustomerLib::create($eCustomer);

		$eThirdParty = new \thirdParty\ThirdParty([
			'name' => $eCustomer['name'],
		]);

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);

		\selling\CustomerLib::associateThirdParty($eCustomer, $eThirdParty);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	/**
	 * L'unité des produits du décor, propre à la structure : un produit se crée par son Lib avec une unité
	 * réelle, et non par l'identifiant d'une unité que la base porterait par hasard.
	 */
	protected function getUnit(): \product\Unit {

		return $this->once('unit', function() {

			$eUnit = new \product\Unit([
				'structure' => $this->getStructureFull(),
				'singular' => 'lot '.substr(uniqid(), -8),
				'plural' => 'lots '.substr(uniqid(), -8),
				'short' => 'lot',
				'type' => \product\Unit::INTEGER,
				'approximate' => FALSE,
			]);

			\product\UnitLib::create($eUnit);

			return $eUnit;

		});

	}

	/**
	 * Un produit de la structure, vendable. `ProductLib::create()` ne pose aucun compte sur le produit,
	 * celui du profil se lit à l'export : `$withAccount` ne lui en donne donc pas, et `FALSE` remet les
	 * comptes à NULL pour qu'un cas qui demande un produit sans compte le reste, quelle que soit la création.
	 */
	protected function createProduct(string $name, string $profile = \product\Product::PLANT, bool $withAccount = TRUE): \product\Product {

		$eProduct = new \product\Product([
			'structure' => $this->getStructureFull(),
			'status' => \product\Product::ACTIVE,
			'profile' => $profile,
			'name' => $name,
			'unit' => $this->getUnit(),
			'plant' => new \plant\Plant(),
			'duplicateOf' => new \product\Product(),
			'vat' => 2,
			'organic' => \product\Product::NO,
			'qualities' => new \Set([]),
			'private' => TRUE,
			'privatePrice' => 3.0,
			'pro' => TRUE,
			'proPrice' => 2.0,
		]);

		\product\ProductLib::create($eProduct);

		$eProduct = \product\ProductLib::getById($eProduct['id']);

		if($withAccount === FALSE) {

			$eProduct['privateAccountNumber'] = NULL;
			$eProduct['proAccountNumber'] = NULL;

			\product\ProductLib::update($eProduct, ['privateAccountNumber', 'proAccountNumber']);

		}

		return \product\ProductLib::getById($eProduct['id']);

	}

	/**
	 * Le régime de l'exercice du jour, écrit en base pour la durée de la transaction : c'est ce que
	 * l'export lit (`FinancialYear::isCashReceipts()`), et non un drapeau en mémoire.
	 *
	 * L'écriture porte un **tableau** et non l'élément : `getUpdateCondition()` (`framework/core/Module.php`)
	 * borne à `id = <id>` dès que l'argument porte un id, ce qui n'écrirait qu'un exercice si la période
	 * en chevauchait deux. Le cache de `FinancialYearLib` ne participe pas au rollback, il est purgé ici
	 * et `AccountingTest::tearDown()` le purge de nouveau après le rollback.
	 */
	protected function setAccountingMode(string $accountingMode): void {

		\financialYear\FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update(['accountingMode' => $accountingMode]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * La tenue de l'exercice du jour, écrite en base comme `setAccountingMode()`. Le produit impose CASH au
	 * livre des recettes (`FinancialYear::properties()`, étape `cashReceipts`) : un scénario qui parcourt les
	 * quatre régimes pose le type que le régime autorise, jamais ACCRUAL sur un livre des recettes.
	 */
	protected function setAccountingType(string $accountingType): void {

		\financialYear\FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update(['accountingType' => $accountingType]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Le régime d'un cas : le mode, et la tenue que le produit autorise avec lui. La comptabilité
	 * complète est posée à l'engagement, le livre des recettes reste en trésorerie.
	 */
	protected function setRegime(string $accountingMode): void {

		$this->setAccountingMode($accountingMode);
		$this->setAccountingType(match($accountingMode) {
			\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
			\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
		});

	}

	/**
	 * Une facture datée du premier jour de l'exercice, réglée par virement et rapprochée d'un mouvement
	 * du jour, relue telle que `FecInvoiceLib` la ventile.
	 *
	 * @return array{0: \selling\Invoice, 1: \payment\Payment}
	 */
	protected function createInvoiceReconciled(array $items, float $paid): array {

		$eSale = $this->createSaleWithItems($items, withPayment: FALSE);
		$eInvoice = $this->createInvoice($eSale);

		\selling\Invoice::model()->update($eInvoice, ['date' => $this->getFinancialYear()['startDate']]);

		$ePayment = $this->addPaymentReconciled($eInvoice, $paid);

		return [$this->getInvoiceForFec($eInvoice['id']), $ePayment];

	}

	/**
	 * Un règlement de plus sur la facture, par virement, rapproché d'un mouvement du jour de son montant.
	 * Le règlement naît dans la limite de ce que la facture attend encore, et n'est porté au-delà qu'une
	 * fois le rapprochement écrit : `Invoice::acceptReconciliate()` refuse le rapprochement d'une facture
	 * déjà surpayée, alors que le trop-perçu est l'un des écarts que les tests mesurent.
	 */
	protected function addPaymentReconciled(\selling\Invoice $eInvoice, float $paid): \payment\Payment {

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);

		$this->createPayment($eInvoice, min($paid, round($eInvoice['priceIncludingVat'] - (float)$eInvoice['paymentAmount'], 2)), $this->getMethodTransfer());

		$paymentId = $this->reconcileInvoicePayment($eInvoice, $paid)['payment']['id'];

		// Relu avec sa facture entière : `PaymentLib::update()` la fait recalculer, ce qui en exige `profile` et `sales`
		$ePayment = \payment\PaymentTransactionLib::getAll($eInvoice, \payment\Payment::getSelection() + ['invoice' => \selling\Invoice::getSelection()])
			->find(fn($e) => $e['id'] === $paymentId, limit: 1, default: new \payment\Payment());

		if($ePayment['amountIncludingVat'] !== $paid) {
			$ePayment['amountIncludingVat'] = $paid;
			\payment\PaymentLib::update($ePayment, ['amountIncludingVat']);
		}

		return \payment\PaymentLib::getById($paymentId);

	}

	/** Le solde signé (débit moins crédit) des lignes agrégées dont le compte part de cette classe. */
	protected function sumFromClass(array $aggregated, string $class): float {

		$sum = 0.0;

		foreach($aggregated as $accountLabel => $amount) {
			if(\account\AccountLabelLib::isFromClass((string)$accountLabel, $class)) {
				$sum += $amount;
			}
		}

		return round($sum, 2);

	}

	/**
	 * L'exigibilité de la TVA de la structure (`structureConfiguration.vatChargeability`), écrite en base
	 * et relue par la structure connectée, qui la mémoïse par structure (`Structure::conf()`).
	 */
	protected function setVatChargeability(string $vatChargeability): void {

		$this->setConfiguration('vatChargeability', $vatChargeability);

	}

	/**
	 * Le compte des encaissements par cagnotte, que la structure de référence n'a pas posé, écrit dans
	 * la configuration commerciale de la structure, où l'export le lit.
	 */
	protected function setWalletCustomerAccountNumber(string $accountNumber): void {

		\selling\ConfigurationLib::updateProperty($this->eStructure, 'walletCustomerAccountNumber', $accountNumber);

	}

	private function setConfiguration(string $property, string $value): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update([$property => $value]);

		\structure\Structure::getConnected()->conf()[$property] = $value;

	}

	/**
	 * L'import au livre journal des lignes du cahier du décor pour le mois du jour, par le chemin de
	 * l'écran de précomptabilité : c'est lui qui donne à une ligne son `accountingHash`, et les écritures
	 * qu'il écrit sont ce que l'export doit retrouver compte par compte.
	 */
	protected function importCash(): void {

		$this->setAdminOnline();

		ImportLib::do($this->getStructureAccounting(), 'cash', substr(\Clock::date(), 0, 7).'-01', $this->getRegister());

	}

	/** Une vente relue avec ses règlements encaissés et ses articles, telle que `FecSaleLib` la ventile. */
	protected function getSaleForFec(int $id): \selling\Sale {

		return \selling\Sale::model()
			->select([
				'id', 'customer' => ['name', 'type', 'destination', 'user', 'document', 'accountingNature', 'accountingIgnoredAt', 'accountingAccountNumber'], 'preparationStatus',
				'deliveredAt', 'document', 'structure', 'profile', 'type', 'accountingIgnoredAt', 'createdAt', 'taxes',
				'hasVat', 'priceExcludingVat', 'priceIncludingVat', 'vat', 'vatByRate', 'paymentAmount',
				'shipping', 'shippingVatRate',
				'paymentStatus', 'overpaidAllocation', 'overpaidAllocationAmount', 'closed', 'invoice', 'accountingHash',
				'cPayment' => \payment\Payment::model()
					->select(PaymentLib::getSelectionForDocument())
					->whereStatus(\payment\Payment::PAID)
					->delegateCollection('sale', 'id'),
				'cItem' => \selling\Item::model()
					->select([
						'id', 'price', 'netPriceExcludingVat', 'vatRate', 'structure',
						'account?' => fn($e) => \account\Account::delegate($e, 'accountNumber'),
						'accountNumber', 'type', 'deliveredAt',
						'product' => ['id',
							'proAccount?' => fn($e) => \account\Account::delegate($e, 'proAccountNumber'),
							'proAccountNumber',
							'privateAccount?' => fn($e) => \account\Account::delegate($e, 'privateAccountNumber'),
							'privateAccountNumber', 'profile',
						],
					])
					->whereIngredientOf(NULL)
					->delegateCollection('sale'),
			])
			->whereId($id)
			->whereStructure($this->eStructure)
			->get();

	}

	/** Une facture relue avec ses règlements, ses ventes et leurs articles, telle que `FecInvoiceLib` la ventile. */
	protected function getInvoiceForFec(int $id): \selling\Invoice {

		return \selling\Invoice::model()
			->select(InvoiceLib::getExportSelect())
			->whereId($id)
			->whereStructure($this->eStructure)
			->get();

	}

	/** Les lignes FEC d'une seule vente, sur la contrepartie demandée (471 sans choix). */
	protected function generateSale(\selling\Sale $eSale, ?string $counterpart = NULL): array {

		[$fec, ] = new FecSaleLib(
			$this->getAccounts(),
			eStructure: $this->getStructureAccounting(),
			search: $this->getSearch(),
			eSale: $eSale,
		)->generate($counterpart);

		return $fec;

	}

	/** Les lignes FEC d'une seule facture, le trop-perçu soldé comme à l'export quand on le demande. */
	protected function generateInvoice(\selling\Invoice $eInvoice, bool $settleOverpayment = FALSE): array {

		[$fec, ] = new FecInvoiceLib(
			$this->getAccounts(),
			eStructure: $this->getStructureAccounting(),
			search: $this->getSearch(),
			eInvoice: $eInvoice,
		)->generate(settleOverpayment: $settleOverpayment);

		return $fec;

	}

	/**
	 * L'auto-cohérence des lignes FEC d'une pièce à l'engagement : équilibrées, chaque côté vaut le TTC,
	 * et les comptes 445* portent la TVA de la pièce. Une vente ou une facture n'a pas de hash comptable,
	 * c'est le seul contrôle possible sur elle.
	 */
	protected function assertSelfConsistent(array $fec, float $priceIncludingVat, float $vat, string $label): void {

		$this->assertTrue(count($fec) > 0, $label.' génère des lignes');

		$ttc = round($priceIncludingVat, 2);
		$totals = $this->totals($fec);

		$this->assertTrue(abs($totals['debit'] - $totals['credit']) <= 0.005, $label.' équilibrée (D='.$totals['debit'].' C='.$totals['credit'].')');
		$this->assertEquals($ttc, $totals['debit'], $label.' total débit = TTC');
		$this->assertEquals($ttc, $totals['credit'], $label.' total crédit = TTC');
		$this->assertEquals(round($vat, 2), $this->vatTotal($fec), $label.' TVA = pièce.vat');

	}

	/**
	 * Les jeux d'articles que les cas d'auto-cohérence déroulent : un taux par article (chacun des taux
	 * français, le 0 % compris), deux taux, trois articles du même taux, trois taux, et un centime.
	 */
	protected function getItemSets(): array {

		return [
			'5,5 %' => [[48.70, 5.5]],
			'20 %' => [[36.00, 20.0]],
			'10 %' => [[22.00, 10.0]],
			'2,1 %' => [[13.00, 2.1]],
			'0 %' => [[15.00, 0.0]],
			'deux taux' => [[60.00, 5.5], [40.00, 20.0]],
			'même taux' => [[10.00, 5.5], [20.00, 5.5], [30.00, 5.5]],
			'trois taux' => [[12.34, 5.5], [56.78, 20.0], [9.99, 10.0]],
			'un centime' => [[0.01, 20.0]],
		];

	}

	/** Les lignes FEC d'une seule ligne de caisse. */
	protected function generateCash(\cash\Cash $eCash): array {

		[$fec, ] = new FecCashLib(
			$this->getAccounts(),
			eStructure: $this->eStructure,
			search: $this->getSearch(),
			cCash: new \Collection([$eCash]),
		)->generate();

		return $fec;

	}

	/** Total débit / total crédit des lignes FEC. */
	protected function totals(array $fec): array {

		return [
			'debit' => round(array_sum(array_column($fec, FecLib::FEC_COLUMN_DEBIT)), 2),
			'credit' => round(array_sum(array_column($fec, FecLib::FEC_COLUMN_CREDIT)), 2),
		];

	}

	/** Somme des montants portés par les comptes de TVA (445*). */
	protected function vatTotal(array $fec): float {

		$vat = 0.0;

		foreach($fec as $line) {

			if(str_starts_with((string)$line[FecLib::FEC_COLUMN_ACCOUNT_LABEL], '445')) {
				$vat += $line[FecLib::FEC_COLUMN_DEBIT] + $line[FecLib::FEC_COLUMN_CREDIT];
			}

		}

		return round($vat, 2);

	}

	/** Les lignes FEC agrégées par libellé de compte, en solde signé (débit moins crédit). */
	protected function aggregateFec(array $fec): array {

		$aggregated = [];

		foreach($fec as $line) {
			$label = $line[FecLib::FEC_COLUMN_ACCOUNT_LABEL];
			$aggregated[$label] = round(($aggregated[$label] ?? 0) + $line[FecLib::FEC_COLUMN_DEBIT] - $line[FecLib::FEC_COLUMN_CREDIT], 2);
		}

		return array_filter($aggregated, fn($amount) => abs($amount) > 0.0001);

	}

	/** Les écritures du journal de même hash, agrégées par libellé de compte, en solde signé. */
	protected function aggregateOperations(string $hash): array {

		$aggregated = [];

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'amount', 'type'])
			->whereHash($hash)
			->getCollection();

		foreach($cOperation as $eOperation) {
			$signed = ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];
			$aggregated[$eOperation['accountLabel']] = round(($aggregated[$eOperation['accountLabel']] ?? 0) + $signed, 2);
		}

		return array_filter($aggregated, fn($amount) => abs($amount) > 0.0001);

	}

	/** L'export d'une ligne de caisse retrouve, compte par compte, ce que son import a écrit au journal. */
	protected function assertMatchesJournal(\cash\Cash $eCash, array $fec): void {

		$this->assertTrue($eCash['accountingHash'] !== NULL, 'ligne de caisse #'.$eCash['id'].' importée au journal');

		$fecAggregated = $this->aggregateFec($fec);
		$operationAggregated = $this->aggregateOperations((string)$eCash['accountingHash']);

		$labels = array_unique(array_merge(array_keys($fecAggregated), array_keys($operationAggregated)));

		foreach($labels as $label) {

			$fecAmount = $fecAggregated[$label] ?? 0.0;
			$operationAmount = $operationAggregated[$label] ?? 0.0;

			$this->assertTrue(
				abs($fecAmount - $operationAmount) <= 0.005,
				'ligne de caisse #'.$eCash['id'].' compte '.$label.' : FEC '.$fecAmount.' vs journal '.$operationAmount.' (écart '.round($fecAmount - $operationAmount, 2).')'
			);

		}

	}

	/**
	 * Exécute une action de la page comme le navigateur, sous l'auteur du décor, et rend la classe de ce
	 * qu'elle lève. Le modèle est `accounting/account/test/AncillaryRoute.t.php`. `$data` reçoit ce que
	 * la page y pose, pour le cas qui lit ce qu'elle a décidé.
	 */
	protected function executePageAction(string $path, array $input, string $method = 'POST', \stdClass $data = new \stdClass()): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		$input = array_map(fn($value) => (string)$value, $input);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		// L'exercice du décor, que le navigateur passe par la vue de l'utilisateur ; sans lui, la page lit le dernier
		$financialYear = ['financialYear' => (string)$this->getFinancialYear()['id']];
		[$_GET, $_POST, $_REQUEST] = match($method) {
			'GET' => [$input + $financialYear, [], $input + ['structure' => (string)static::STRUCTURE]],
			'POST' => [$financialYear, $input, $input + ['structure' => (string)static::STRUCTURE]],
		};

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), $data);
			return 'aucune action';
		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return \FailAction::class.' '.(is_string($fail) ? $fail : $fail->getLast());
		} catch(\NotAction $action) {
			// Le cadriciel ne garde le motif d'un refus que dans son rapport de débogage : c'est lui qui dit
			// laquelle des gardes de la page a refusé, toutes levant la même classe
			preg_match('/Data [^:\n]+: ([^\e\n]+)/', (string)new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($action), $matches);
			return get_class($action).' '.($matches[1] ?? '');
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

}
?>
