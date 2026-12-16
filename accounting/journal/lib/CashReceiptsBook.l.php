<?php
namespace journal;

/**
 * Ce qui entre et ce qui sort d'un exercice au livre des recettes, sur une période : la seule définition
 * que lisent l'écran du livre journal, la Synthèse, sa courbe mensuelle et les téléchargements.
 *
 * Une écriture se range par son compte, quel que soit son journal : la classe 7 entre, la classe 6 sort,
 * les comptes 20 à 24 sortent en achats d'investissement. Les apports et prélèvements (101, 108, 455),
 * les sommes reçues pour un tiers (467, dont le dépôt-vente) et les emprunts, parts, prêts et cautions (16, 26,
 * 27), qui se récupèrent ou se remboursent, ne sont ni l'un ni l'autre : ils forment une section à part, hors
 * des totaux. Une dotation, une reprise ou une variation de stock (68, 78, 603, 713) n'a pas de place. La
 * trésorerie n'est jamais lue, elle ne répète que le montant d'une recette ou d'une dépense, et la TVA est
 * celle des lignes 445 rattachées à l'écriture, le taux étant porté par l'écriture elle-même.
 *
 * Le livre-journal annuel (`IncomeBookLib`) est un document fiscal, celui des cases de la 2042-C-PRO : il
 * ne lit que les recettes imposables (70, 74, 754, 7587, hors 747). Il diffère donc de ce qui entre ici
 * dès qu'un exercice porte une quote-part de subvention d'investissement (747), un produit de gestion hors
 * 754 et 7587, un produit financier (76) ou exceptionnel (77).
 */
class CashReceiptsBookLib {

	const RECEIPTS = 'receipts';
	const PURCHASES = 'purchases';
	const ASSETS = 'assets';
	const OTHERS = 'others';

	/** L'ordre des onglets du livre journal. */
	const SECTIONS = [self::RECEIPTS, self::PURCHASES, self::ASSETS, self::OTHERS];

	/** Les natures de la section hors recettes et dépenses. */
	const CONTRIBUTIONS = 'contributions';
	const DEPOSITS = 'deposits';
	const LOANS = 'loans';

	/** L'ordre des groupes de la section hors recettes et dépenses. */
	const NATURES = [self::CONTRIBUTIONS, self::DEPOSITS, self::LOANS];

	/** Les comptes hors recettes et dépenses, par préfixe : 4551 est compris dans 455. */
	const OTHERS_PREFIXES = [
		\account\AccountSetting::CAPITAL_CLASS => self::CONTRIBUTIONS,
		\account\AccountSetting::OWNER_S_ACCOUNT_CLASS => self::CONTRIBUTIONS,
		\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS => self::CONTRIBUTIONS,
		\account\AccountSetting::OTHER_DEBTORS_CREDITORS_ACCOUNT_SUBCLASS => self::DEPOSITS,
		\account\AccountSetting::LOANS_CLASS => self::LOANS,
		\account\AccountSetting::FINANCIAL_ASSETS_CLASSES[0] => self::LOANS,
		\account\AccountSetting::FINANCIAL_ASSETS_CLASSES[1] => self::LOANS,
	];

	/**
	 * Les comptes que les classes 6 et 7 portent sans être ni une recette ni une dépense : une dotation,
	 * une reprise, une variation de stock ne se paient pas, et le livre ne les reçoit pas.
	 */
	const REFUSED_PREFIXES = [
		\account\AccountSetting::CHARGE_DEPRECIATION_PROVISION_ACCOUNT_CLASS,
		'78',
		\account\AccountSetting::STOCK_VARIATION_SUPPLIES_CLASS,
		\account\AccountSetting::STOCK_VARIATION_PRODUCTS_CLASS,
	];

	/**
	 * La banque et la caisse se lisent au compte exact : leurs sous-comptes sont les comptes bancaires et les
	 * cahiers de caisse, que le produit écrit lui-même.
	 */
	const TREASURY_ACCOUNTS = [\account\AccountSetting::BANK_ACCOUNT_CLASS, \account\AccountSetting::CASH_SUB_ACCOUNT_CLASS];

	/** Les comptes qu'une opération bancaire propose d'office au livre : un achat ou une vente. */
	const DEFAULT_ACCOUNTS = [\account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS, \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS];

	/**
	 * Les règles de TVA qu'une ligne du livre propose selon son sens : une recette collecte, une dépense
	 * déduit ou s'autoliquide, et seule une recette est exportée, livrée dans l'Union ou hors chiffre d'affaires.
	 */
	const VAT_RULES = [
		Operation::CREDIT => [Operation::VAT_STD, Operation::VAT_STD_COLLECTED, Operation::VAT_0, Operation::VAT_0_EXPORT, Operation::VAT_0_INTRACOM, Operation::VAT_HC, Operation::VAT_HCA],
		Operation::DEBIT => [Operation::VAT_STD, Operation::VAT_STD_DEDUCTIBLE, Operation::VAT_NON_DEDUCTIBLE, Operation::VAT_AUTO_LIQUIDATION, Operation::VAT_0, Operation::VAT_HC],
	];

	/** Le chemin d'une saisie à la main : le panneau du livre journal, ou une opération bancaire. */
	const FROM_JOURNAL = 'journal';
	const FROM_BANK = 'bank';

	/**
	 * Les critères de recherche du livre journal qui ne s'appliquent pas au livre : un compte, un sens, un
	 * règlement, une fiche d'immobilisation, un groupe ou une opération bancaire désignent une écriture de la
	 * comptabilité, quand le livre range les siennes par section et lit leur TVA à part. La pièce, le
	 * justificatif et le contrôle des taux sont des questions de tenue, que le livre ne pose pas. Un lien venu
	 * de l'onglet Général les porte encore.
	 */
	const SEARCH_EXCLUDED = ['accountLabel', 'type', 'paymentMethod', 'cashflowFilter', 'cashflow', 'needsAsset', 'unbalanced', 'hash', 'document', 'hasDocument', 'withoutProof', 'vatRate'];

	/** Les critères de recherche que seul le livre applique : un taux ne range que ses recettes et ses dépenses. */
	const SEARCH_ONLY = ['rate'];

	/** Les critères de l'omnibox que l'onglet n'applique pas, pour l'écran et pour ses suggestions. */
	public static function getSearchExcluded(\financialYear\FinancialYear $eFinancialYear, ?string $journalCode, bool $unbalanced): array {

		return (self::readSection($eFinancialYear, $journalCode, $unbalanced) === NULL) ? self::SEARCH_ONLY : self::SEARCH_EXCLUDED;

	}

	/**
	 * La section que vise l'onglet demandé au livre journal, ou NULL hors du livre. Les journaux de vente et
	 * d'achat se visent aussi par leur code, que porte un lien écrit hors de la structure (une leçon de
	 * formation) : au livre des recettes, ce code mène à la section qui a pris la place de leur onglet.
	 *
	 * Les écritures déséquilibrées se cherchent dans la comptabilité, pas dans le livre : sous ce filtre,
	 * l'onglet affiché est Général.
	 */
	public static function readSection(\financialYear\FinancialYear $eFinancialYear, ?string $journalCode, bool $unbalanced = FALSE): ?string {

		if($unbalanced or $eFinancialYear->isCashReceipts() === FALSE) {
			return NULL;
		}

		$section = match($journalCode) {
			JournalSetting::JOURNAL_CODE_SELL => self::RECEIPTS,
			JournalSetting::JOURNAL_CODE_BUY => self::PURCHASES,
			default => $journalCode,
		};

		return in_array($section, self::SECTIONS, TRUE) ? $section : NULL;

	}

	/**
	 * Ce qu'une saisie ouverte depuis un onglet du livre propose : les comptes de sa section, et le sens de
	 * ses lignes, NULL hors recettes et dépenses où l'apport et le prélèvement se valent.
	 *
	 * @return array{prefixes: string[], type: ?string}
	 */
	public static function getSectionEntry(string $section): array {

		return match($section) {
			self::RECEIPTS => ['prefixes' => [(string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS], 'type' => Operation::CREDIT],
			self::PURCHASES => ['prefixes' => [(string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS], 'type' => Operation::DEBIT],
			self::ASSETS => ['prefixes' => array_map(strval(...), \account\AccountSetting::ASSET_PURCHASE_CLASSES), 'type' => Operation::DEBIT],
			self::OTHERS => ['prefixes' => array_map(strval(...), array_keys(self::OTHERS_PREFIXES)), 'type' => NULL],
		};

	}

	/**
	 * Les comptes que tient le livre, seule définition que lisent la saisie, la recherche de compte, le
	 * rangement en sections et la lecture du livre. `prefixes` et `refused` se lisent par préfixe, `refused`
	 * l'emportant ; `accounts` au compte exact. Sur les débits, la cession d'une immobilisation s'écrit à la
	 * livraison contre le 462, que solde ensuite l'encaissement du prix. Depuis la banque, un versement se
	 * rapproche au virement interne (58) ou à l'encaissement en cours (511), comme le fait un cahier Stripe.
	 * Un apport ou un retrait de l'exploitant s'écrit au compte que porte sa forme, comme dans le cahier de
	 * caisse (`Cash::getPrivateAccount()`) : le 108 pour une entreprise individuelle, le capital ou un compte
	 * courant d'associé pour une société.
	 *
	 * @return array{prefixes: string[], refused: string[], accounts: string[]}
	 */
	public static function getClasses(bool $vatOnDebits, bool $fromBank, bool $individual): array {

		$prefixes = [
			(string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS,
			(string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS,
			...array_map(strval(...), \account\AccountSetting::ASSET_PURCHASE_CLASSES),
			...array_map(strval(...), array_keys(self::OTHERS_PREFIXES)),
		];

		if($vatOnDebits) {
			$prefixes[] = \account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS;
		}

		if($fromBank) {
			$prefixes[] = (string)\account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS;
			$prefixes[] = '511';
		}

		$refused = array_map(strval(...), self::REFUSED_PREFIXES);

		if($individual) {
			$refused[] = (string)\account\AccountSetting::CAPITAL_CLASS;
			$refused[] = \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS;
		} else {
			$refused[] = (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS;
		}

		return [
			'prefixes' => $prefixes,
			'refused' => $refused,
			'accounts' => self::TREASURY_ACCOUNTS,
		];

	}

	/** Un compte que le livre reçoit, selon `getClasses()`. */
	public static function acceptAccount(string $accountNumber, bool $vatOnDebits, bool $fromBank, bool $individual): bool {

		$classes = self::getClasses($vatOnDebits, $fromBank, $individual);

		if(in_array($accountNumber, $classes['accounts'], TRUE)) {
			return TRUE;
		}

		return (
			\account\AccountLabelLib::isFromClasses($accountNumber, $classes['prefixes']) and
			\account\AccountLabelLib::isFromClasses($accountNumber, $classes['refused']) === FALSE
		);

	}

	/**
	 * La section d'un compte, ou NULL pour un compte que le livre ne lit pas. Seul point qui range un
	 * compte : l'écran, la Synthèse et les téléchargements passent tous par lui.
	 */
	public static function getSection(string $accountLabel): ?string {

		if(\account\AccountLabelLib::isFromClasses($accountLabel, array_map(strval(...), self::REFUSED_PREFIXES))) {
			return NULL;
		}

		if(self::getOtherNature($accountLabel) !== NULL) {
			return self::OTHERS;
		}

		if(\account\AccountLabelLib::isFromClasses($accountLabel, \account\AccountSetting::ASSET_PURCHASE_CLASSES)) {
			return self::ASSETS;
		}

		return match(mb_substr($accountLabel, 0, 1)) {
			(string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS => self::RECEIPTS,
			(string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS => self::PURCHASES,
			default => NULL,
		};

	}

	/**
	 * Au livre, la nature de chaque écriture proposée au rattachement d'une opération bancaire, à la place de son
	 * numéro de compte : sa section, ou pour Hors recettes et dépenses le groupe du livre. NULL au réel, et pour un
	 * compte que le livre ne lit pas.
	 */
	public static function fillAttachNature(\Collection $cOperation, bool $isCashReceipts): void {

		foreach($cOperation as $eOperation) {
			$eOperation['cashReceiptsNature'] = $isCashReceipts ?
				(self::getOtherNature($eOperation['accountLabel']) ?? self::getSection($eOperation['accountLabel'])) :
				NULL;
		}

	}

	/** La nature d'un compte hors recettes et dépenses, ou NULL pour un autre compte. */
	public static function getOtherNature(string $accountLabel): ?string {

		foreach(self::OTHERS_PREFIXES as $prefix => $nature) {
			if(\account\AccountLabelLib::isFromClass($accountLabel, (string)$prefix)) {
				return $nature;
			}
		}

		return NULL;

	}

	/**
	 * La recherche du livre, depuis les critères que l'omnibox a normalisés (`JournalUi::readOmniboxQuery()`),
	 * bornée à l'exercice : l'écran et les téléchargements la construisent ici, pour lire le même livre.
	 */
	public static function buildSearch(\financialYear\FinancialYear $eFinancialYear, array $filters, float $margin = 1.0): \Search {

		$filters = array_diff_key($filters, array_flip(self::SEARCH_EXCLUDED));

		$search = new \Search([
			'financialYear' => $eFinancialYear,
			'description' => $filters['description'] ?? NULL,
			'thirdParty' => \thirdParty\ThirdPartyLib::getById($filters['thirdParty'] ?? NULL),
			'minDate' => $filters['periodStart'] ?? NULL,
			'maxDate' => $filters['periodEnd'] ?? NULL,
			'rate' => isset($filters['rate']) ? (float)$filters['rate'] : NULL,
		]);

		if(isset($filters['amount'])) {
			$search->set('amountMin', (float)$filters['amount'] - abs($margin));
			$search->set('amountMax', (float)$filters['amount'] + abs($margin));
		}

		return $search;

	}

	/**
	 * Les quatre sections sur la période, dans l'ordre des dates. Chaque écriture porte, dans le sens de sa
	 * section, `amountExcludingVat`, `vatAmount` et `amountIncludingVat` : une recette au crédit et une
	 * dépense au débit sont positives, un avoir vient en moins. Hors recettes et dépenses, le montant est
	 * celui qui entre, négatif pour ce qui sort.
	 *
	 * @return array{receipts: array, purchases: array, assets: array, others: array}
	 */
	public static function getBook(string $startDate, string $endDate, \Collection $cFinancialYear, \Search $search, bool $withActions = FALSE): array {

		$cOperation = self::getOperations($startDate, $endDate, $cFinancialYear, $search, withThirdParty: TRUE, withActions: $withActions);
		$vatByOperation = self::getVatByOperation($cFinancialYear, $cOperation);

		$book = [];

		foreach(self::SECTIONS as $section) {
			$book[$section] = new \Collection();
		}

		foreach($cOperation as $eOperation) {

			$section = $eOperation['section'];

			$eOperation['amountExcludingVat'] = round(self::getSigned($eOperation), 2);
			$eOperation['vatAmount'] = round(self::getSignedAmount($eOperation, $vatByOperation[$eOperation['id']] ?? 0.0), 2);
			$eOperation['amountIncludingVat'] = round($eOperation['amountExcludingVat'] + $eOperation['vatAmount'], 2);

			if($section === self::OTHERS) {
				$eOperation['nature'] = self::getOtherNature($eOperation['accountLabel']);
			}

			$book[$section][$eOperation['id']] = $eOperation;

		}

		$book = array_map(function(\Collection $cOperationSection) {

			$byRate = self::getTotalsByRate($cOperationSection);

			return [
				'cOperation' => $cOperationSection,
				'byRate' => $byRate,
				// Un seul taux redirait le total : le détail par taux ne se lit qu'à partir de deux
				'hasSeveralRates' => (count($byRate) > 1),
				'total' => self::getTotal($cOperationSection),
			];

		}, $book);

		$book[self::OTHERS]['byNature'] = self::getByNature($book[self::OTHERS]['cOperation']);

		return $book;

	}

	/**
	 * Le livre d'un exercice, sur toute sa durée : l'écran du livre journal et son PDF le lisent ici, pour
	 * que leurs totaux portent sur les mêmes bornes. La recherche vient de `buildSearch()`. Seul l'écran porte
	 * une roue par ligne, d'où `$withActions`.
	 */
	public static function getBookByFinancialYear(\financialYear\FinancialYear $eFinancialYear, \Search $search, bool $withActions = FALSE): array {

		return self::getBook(
			$eFinancialYear['startDate'],
			$eFinancialYear['endDate'],
			new \Collection([$eFinancialYear['id'] => $eFinancialYear]),
			$search,
			$withActions
		);

	}

	/**
	 * Le PDF du livre, rendu par node depuis `journal/page/pdf/cashReceiptsBook.p.php`, qui ne lit que
	 * l'adresse signée : `$arguments` y est écrit en clair, et rien ne s'y ajoute après la signature.
	 * `http_build_query()` l'encode, sans quoi un libellé cherché avec une esperluette y ajouterait un paramètre.
	 * `structure` n'y a pas sa place : posée après celle de `urlConnected()`, elle la remplacerait.
	 * `$page` désigne le document : le livre, ou les écritures de l'onglet Général (`/journal/pdf/cashReceiptsBook:general`).
	 */
	public static function generatePdf(\structure\Structure $eStructure, array $arguments, string $title, string $page = '/journal/pdf/cashReceiptsBook'): string {

		$url = \Lime::getUrl().\structure\StructureUi::urlConnected($page, $eStructure).'&'.http_build_query($arguments);

		return \overview\PdfLib::build($url, $title, \financialYear\PdfUi::getFooter(), NULL);

	}

	/**
	 * Les écritures de l'onglet Général se téléchargent au livre des recettes seulement, et pas sous le filtre des
	 * écritures déséquilibrées, qui lit la comptabilité et non la liste de l'onglet. À l'engagement, le grand livre et
	 * la balance tiennent déjà ce rôle.
	 */
	public static function acceptGeneral(\financialYear\FinancialYear $eFinancialYear, bool $unbalanced): bool {

		return (
			$eFinancialYear->notEmpty() and
			$eFinancialYear->isCashReceipts() and
			$unbalanced === FALSE
		);

	}

	/**
	 * La recherche de l'onglet Général, depuis les critères que l'omnibox a normalisés (`JournalUi::readOmniboxQuery()`),
	 * bornée à l'exercice. Chaque critère s'y lit comme `page/operations.p.php` le lit dans la requête, sauf ceux que
	 * l'onglet n'applique pas (`SEARCH_ONLY`) et le filtre des écritures déséquilibrées, que `acceptGeneral()` écarte.
	 * Le tableur la construit ici depuis la session, le PDF depuis l'adresse signée que lit node.
	 *
	 * L'ordre est celui des dates, la plus ancienne en tête, et l'ordre de saisie à date égale. `getGeneral()` y
	 * regroupe ensuite les lignes d'une même écriture.
	 */
	public static function buildGeneralSearch(\financialYear\FinancialYear $eFinancialYear, array $filters, float $margin = 1.0): \Search {

		$filters = array_diff_key($filters, array_flip(self::SEARCH_ONLY));

		$cPaymentMethod = \payment\MethodLib::getByStructure(\structure\Structure::getConnected(), NULL, FALSE);

		$search = new \Search([
			'financialYear' => $eFinancialYear,
			'accountLabel' => $filters['accountLabel'] ?? NULL,
			'description' => $filters['description'] ?? NULL,
			'type' => $filters['type'] ?? NULL,
			'document' => $filters['document'] ?? NULL,
			'thirdParty' => \thirdParty\ThirdPartyLib::getById($filters['thirdParty'] ?? NULL),
			'paymentMethod' => $cPaymentMethod->offsetExists($filters['paymentMethod'] ?? '') ? $cPaymentMethod[$filters['paymentMethod']] : new \payment\Method(),
			'cashflow' => \bank\CashflowLib::getById($filters['cashflow'] ?? NULL),
			'cashflowFilter' => isset($filters['cashflowFilter']) ? ($filters['cashflowFilter'] === '1') : NULL,
			'hasDocument' => isset($filters['hasDocument']) ? (int)$filters['hasDocument'] : NULL,
			'withoutProof' => isset($filters['withoutProof']),
			'needsAsset' => isset($filters['needsAsset']) ? (int)$filters['needsAsset'] : NULL,
			'vatRate' => isset($filters['vatRate']) ? TRUE : NULL,
			'minDate' => $filters['periodStart'] ?? NULL,
			'maxDate' => $filters['periodEnd'] ?? NULL,
			'hash' => $filters['hash'] ?? NULL,
		], new \Sql('m1.date ASC, m1.id ASC'));

		if(isset($filters['amount'])) {
			$search->set('amountMin', (float)$filters['amount'] - abs($margin));
			$search->set('amountMax', (float)$filters['amount'] + abs($margin));
		}

		return $search;

	}

	/**
	 * Les écritures de l'onglet Général, toutes et sans pages, sans la contrepartie de trésorerie que l'écran retire
	 * aussi (`OperationLib::withoutTreasuryLines()`). La recherche vient de `buildGeneralSearch()`.
	 *
	 * Les lignes d'une même écriture se suivent, à la place de sa première ligne, comme à l'écran : une écriture
	 * saisie après une autre à la même date, ou qui porte deux dates, se lirait sinon en morceaux. Le regroupement
	 * de l'écran (`OperationLib::groupByHash()`) juge aussi les droits du membre, que node n'a pas.
	 *
	 * La sélection se borne aux colonnes du document : celle de l'écran (`Operation::getSelection()`) charge aussi les
	 * immobilisations, les opérations bancaires et les ventes de chaque ligne, que l'export n'imprime pas.
	 */
	public static function getGeneral(\financialYear\FinancialYear $eFinancialYear, \Search $search): \Collection {

		$cOperation = OperationLib::applySearch($search)
			->select([
				'id', 'date', 'document', 'accountNumber', 'accountLabel', 'description', 'type', 'amount', 'hash',
				'account?' => fn($e) => \account\Account::delegate($e, 'accountNumber'),
				'journalCode' => fn($e) => $e->notEmpty() ? JournalCodeLib::ask($e['journalCode'], \structure\Structure::getConnected()) : new JournalCode(),
				'thirdParty' => ['name'],
			])
			->sort($search->buildSort())
			->getCollection();

		$groups = [];

		foreach(OperationLib::withoutTreasuryLines($cOperation, $eFinancialYear) as $key => $eOperation) {
			$groups[$eOperation['hash'] ?? '#'.$eOperation['id']][$key] = $eOperation;
		}

		$cOperationGrouped = new \Collection();

		foreach($groups as $group) {
			foreach($group as $key => $eOperation) {
				$cOperationGrouped[$key] = $eOperation;
			}
		}

		return $cOperationGrouped;

	}

	/**
	 * Le libellé du compte de chaque écriture, par écriture, dans le plan de son exercice et à défaut dans celui que
	 * `AccountLib::askByClass()` lit sans exercice : le dernier exercice ouvert, sinon le dernier exercice, sinon le
	 * plan générique. L'archive le lit de même (`ArchiveDocumentLib::generateJournal()`) : une écriture reprise peut
	 * porter un compte que le plan de l'exercice n'a pas. NULL pour un compte qu'aucun plan ne connaît.
	 *
	 * @return array<int, ?string>
	 */
	public static function getGeneralAccounts(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Collection $cOperation): array {

		$accounts = [];

		foreach($cOperation as $eOperation) {

			if($eOperation['accountNumber'] === NULL) {
				$accounts[$eOperation['id']] = NULL;
				continue;
			}

			$eAccount = $eOperation['account?']()->fetch($eStructure, $eFinancialYear);

			if($eAccount->empty()) {
				$eAccount = $eOperation['account?']()->fetch($eStructure);
			}

			$accounts[$eOperation['id']] = $eAccount->empty() ? NULL : $eAccount['description'];

		}

		return $accounts;

	}

	/**
	 * Ce qui est entré, ce qui est sorti, les investissements à part, et la différence, sur le livre tel que l'écran
	 * le filtre : hors taxe pour une structure assujettie, toutes taxes sinon, faute de TVA à séparer.
	 *
	 * @return array{receipts: float, expenses: float, assets: float, hasAssets: bool, result: float}
	 */
	public static function summarizeBook(array $book, bool $hasVat): array {

		$property = $hasVat ? 'amountExcludingVat' : 'amountIncludingVat';

		return self::getResult(
			$book[self::RECEIPTS]['total'][$property],
			$book[self::PURCHASES]['total'][$property],
			$book[self::ASSETS]['total'][$property]
		) + [
			'hasAssets' => ($book[self::ASSETS]['total']['count'] > 0),
		];

	}

	/**
	 * La carte et les graphiques de la Synthèse, d'une seule lecture du livre. La carte dit ce qui est entré, ce
	 * qui est sorti, les investissements à part, et la différence, hors taxe ; les mois portent les mêmes recettes
	 * et les mêmes dépenses, si bien que leur somme égale la carte. Un investissement ne compte pas dans les
	 * dépenses, et hors recettes et dépenses ne compte ni dans l'une ni dans les autres.
	 *
	 * @return array{
	 *     summary: array{receipts: float, expenses: float, assets: float, hasAssets: bool, result: float},
	 *     monthly: array<string, array{income: float, expense: float}>
	 * }
	 */
	public static function getSynthesis(string $startDate, string $endDate, \Collection $cFinancialYear): array {

		$totals = array_fill_keys(self::SECTIONS, 0.0);
		$hasAssets = FALSE;
		$months = [];

		foreach(self::getOperations($startDate, $endDate, $cFinancialYear, self::getSearchEmpty()) as $eOperation) {

			$signed = self::getSigned($eOperation);
			$totals[$eOperation['section']] += $signed;

			if($eOperation['section'] === self::ASSETS) {
				$hasAssets = TRUE;
			}

			if(in_array($eOperation['section'], [self::OTHERS, self::ASSETS])) {
				continue;
			}

			$period = mb_substr($eOperation['date'], 0, 7);
			$months[$period] ??= ['income' => 0.0, 'expense' => 0.0];
			$side = match($eOperation['section']) {
				self::RECEIPTS => 'income',
				self::PURCHASES => 'expense',
			};

			$months[$period][$side] += $signed;

		}

		return [
			'summary' => self::getResult($totals[self::RECEIPTS], $totals[self::PURCHASES], $totals[self::ASSETS]) + [
				'hasAssets' => $hasAssets,
			],
			'monthly' => array_map(fn(array $month) => array_map(fn(float $value) => round($value, 2), $month), $months),
		];

	}

	/**
	 * Chaque total est arrondi avant la différence, pour que la différence affichée soit celle des deux
	 * totaux affichés. Un investissement s'amortit et ne fait pas le résultat de l'année : il reste à part
	 * (décidé le 2026-11-09).
	 *
	 * @return array{receipts: float, expenses: float, assets: float, result: float}
	 */
	private static function getResult(float $receipts, float $purchases, float $assets): array {

		$receipts = round($receipts, 2);
		$expenses = round($purchases, 2);

		return [
			'receipts' => $receipts,
			'expenses' => $expenses,
			'assets' => round($assets, 2),
			'result' => round($receipts - $expenses, 2),
		];

	}

	/** Le sens où une écriture de la section est positive : une recette et un apport entrent au crédit. */
	private static function getSide(string $section): string {

		return match($section) {
			self::RECEIPTS, self::OTHERS => Operation::CREDIT,
			self::PURCHASES, self::ASSETS => Operation::DEBIT,
		};

	}

	private static function getSigned(Operation $eOperation): float {
		return self::getSignedAmount($eOperation, $eOperation['amount']);
	}

	/** Un montant porté dans le sens de l'écriture, ramené au sens de sa section. */
	private static function getSignedAmount(Operation $eOperation, float $amount): float {
		return ($eOperation['type'] === self::getSide($eOperation['section'])) ? $amount : -1 * $amount;
	}

	/** `applySearch()` lit l'exercice de la recherche : la Synthèse n'en pose aucun, ses bornes suffisent. */
	private static function getSearchEmpty(): \Search {
		return new \Search(['financialYear' => new \financialYear\FinancialYear()]);
	}

	/**
	 * Les écritures que le livre range, chacune avec sa section. Les filtres de la recherche sont ceux de
	 * l'onglet Général (`OperationLib::applySearch()`), posés sur l'écriture et non sur sa TVA. Les
	 * exercices tenus en comptabilité sont écartés : leurs comptes ne se rangent pas ainsi.
	 */
	private static function getOperations(string $startDate, string $endDate, \Collection $cFinancialYear, \Search $search, bool $withThirdParty = FALSE, bool $withActions = FALSE): \Collection {

		$cFinancialYear = $cFinancialYear->find(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear->isCashReceipts());

		if($cFinancialYear->empty()) {
			return new \Collection();
		}

		// La trésorerie, la cession sur les débits et les comptes de la banque ne se rangent dans aucune
		// section : seuls les préfixes que `getSection()` range sont lus, et les refusés y sont écartés.
		$classes = self::getClasses(FALSE, FALSE, FALSE)['prefixes'];

		// La roue de chaque ligne demande ce que demande celle de l'onglet Général (`JournalUi::displayActions()`)
		if($withActions) {
			$selection = Operation::getSelection();
		} else {

			$selection = ['id', 'date', 'accountLabel', 'amount', 'type'];

			if($withThirdParty) {
				$selection = array_merge($selection, ['document', 'description', 'vatRate', 'thirdParty' => ['name']]);
			}

		}

		$cOperation = OperationLib::applySearch($search)
			->select($selection)
			->whereFinancialYear('IN', $cFinancialYear)
			->whereDate('BETWEEN', new \Sql(Operation::model()->format($startDate).' AND '.Operation::model()->format($endDate)))
			->whereIsOpening(FALSE)
			->whereVatRate($search->get('rate'), if: $search->get('rate') !== NULL)
			// La créance constatée à la clôture n'est ni une recette ni une dépense, ni son extourne à
			// l'ouverture : elle se reconnaît à la lettre de son groupe, comme au livre-journal annuel.
			// Qualifiée : le filtre d'opération bancaire de applySearch() joint OperationCashflow, qui a
			// aussi un hash.
			->or(
				fn() => $this->where('m1.hash IS NULL'),
				fn() => $this
					->where('m1.hash', 'NOT LIKE', '%'.JournalSetting::HASH_LETTER_ACCRUAL)
					->where('m1.hash', 'NOT LIKE', '%'.JournalSetting::HASH_LETTER_ACCRUAL.JournalSetting::HASH_LETTER_RETAINED),
			)
			->or(...array_map(fn($class) => fn() => $this->whereAccountLabel('LIKE', $class.'%'), $classes))
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$cOperationBook = new \Collection();

		foreach($cOperation as $eOperation) {

			$section = self::getSection($eOperation['accountLabel']);

			if($section !== NULL) {
				$eOperation['section'] = $section;
				$cOperationBook[$eOperation['id']] = $eOperation;
			}

		}

		return $cOperationBook;

	}

	/**
	 * La TVA de chaque écriture, somme de ses 445 dans le sens de l'écriture. Les 445 se lisent par
	 * l'index de l'exercice et du compte, et se rattachent ici : `operation` n'a pas d'index. Une 445
	 * rattachée à aucune écriture n'est la TVA de rien et ne se lit pas.
	 *
	 * @return array<int, float>
	 */
	private static function getVatByOperation(\Collection $cFinancialYear, \Collection $cOperation): array {

		if($cOperation->empty()) {
			return [];
		}

		$cOperationVat = Operation::model()
			->select(['operation', 'amount', 'type'])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_CLASS.'%')
			->whereOperation('!=', NULL)
			->getCollection();

		$vatByOperation = [];

		foreach($cOperationVat as $eOperationVat) {

			$operation = $eOperationVat['operation']['id'];

			if($cOperation->offsetExists($operation) === FALSE) {
				continue;
			}

			$eOperation = $cOperation[$operation];
			$sign = ($eOperationVat['type'] === $eOperation['type']) ? 1 : -1;

			$vatByOperation[$operation] = ($vatByOperation[$operation] ?? 0.0) + $sign * $eOperationVat['amount'];

		}

		return $vatByOperation;

	}

	/** Les écritures hors recettes et dépenses par nature, dans l'ordre de `NATURES`. */
	private static function getByNature(\Collection $cOperation): array {

		$byNature = [];

		foreach(self::NATURES as $nature) {
			$byNature[$nature] = $cOperation->find(fn(Operation $eOperation) => $eOperation['nature'] === $nature);
		}

		return $byNature;

	}

	/** Le total de chaque taux, du plus fort au plus faible ; « sans TVA » est le taux 0. */
	private static function getTotalsByRate(\Collection $cOperation): array {

		$byRate = [];

		foreach($cOperation as $eOperation) {
			$rate = (string)(float)$eOperation['vatRate'];
			$byRate[$rate] ??= new \Collection();
			$byRate[$rate][$eOperation['id']] = $eOperation;
		}

		krsort($byRate, SORT_NUMERIC);

		return array_map(fn(\Collection $cOperationRate) => self::getTotal($cOperationRate), $byRate);

	}

	/** @return array{amountExcludingVat: float, vatAmount: float, amountIncludingVat: float, count: int} */
	private static function getTotal(\Collection $cOperation): array {

		$total = ['amountExcludingVat' => 0.0, 'vatAmount' => 0.0, 'amountIncludingVat' => 0.0];

		foreach($cOperation as $eOperation) {
			foreach(array_keys($total) as $property) {
				$total[$property] += $eOperation[$property];
			}
		}

		return array_map(fn(float $value) => round($value, 2), $total) + ['count' => $cOperation->count()];

	}

}
?>
