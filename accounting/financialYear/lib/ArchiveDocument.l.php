<?php
namespace financialYear;

Class ArchiveDocumentLib extends ArchiveDocumentCrud {

	public static function create(ArchiveDocument $e): void {

		$csv = self::generate($e);

		$e['csv'] = $csv;
		$e['sha256'] = hash('sha256', $csv);

		parent::create($e);

	}

	/**
	 * Le contenu d'un document, sans rien écrire : la réinitialisation de la comptabilité en sert une
	 * archive à télécharger avant le geste, d'un exercice qui n'en garde aucune trace ensuite.
	 */
	public static function generate(ArchiveDocument $e): string {

		// Un livre annuel porte son année civile dans son type (`income-book-2025`) : le genre choisit
		// le générateur, l'année le borne.
		$document = match(Document::getKind($e['type'])) {
			DocumentLib::INCOME_BOOK => self::generateIncomeBook(Document::getYear($e['type'])),
			DocumentLib::PURCHASE_BOOK => self::generatePurchaseBook(Document::getYear($e['type'])),
			ArchiveSetting::ACCOUNTING_PLAN => self::generateAccountingPlan($e['archive']['financialYear']),
			ArchiveSetting::VAT_TABLE => self::generateVatTable(),
			ArchiveSetting::FEC => FecLib::generate($e['archive']['financialYear'], withZeroLines: TRUE, from: $e['archive']['from'], to: $e['archive']['to']),
			ArchiveSetting::JOURNAL => self::generateJournal($e['archive']['financialYear'], $e['archive']['from'], $e['archive']['to']),
			ArchiveSetting::BALANCE => self::generateBalance($e['archive']['financialYear'], $e['archive']['from'], $e['archive']['to']),
			ArchiveSetting::ASSETS => self::generateAssets($e['archive']['financialYear'], $e['archive']['from'], $e['archive']['to']),
			ArchiveSetting::BALANCE_SHEET => self::generateBalanceSheet($e['archive']['financialYear']),
			ArchiveSetting::OPENING => self::generateBalanceSheet($e['archive']['financialYear'], \financialYear\DocumentLib::OPENING),
			ArchiveSetting::CLOSING => self::generateBalanceSheet($e['archive']['financialYear'], 'closing'),
			ArchiveSetting::SIG => self::generateSig($e['archive']['financialYear']),
			ArchiveSetting::INCOME_STATEMENT => self::generateIncomeStatement($e['archive']['financialYear']),
		};

		return trim(\util\CsvLib::toCsv($document));

	}

	private static function generateIncomeStatement(FinancialYear $eFinancialYear): array {

		$cAccount = \account\AccountLib::getAll(new \Search(['financialYear' => $eFinancialYear]));
		$values = \overview\IncomeStatementLib::getResultOperationsByFinancialYear($eFinancialYear, FALSE, new FinancialYear());

		// Un exercice sans écriture rend un tableau vide, et son archive un compte de résultat sans ligne.
		if($values === []) {
			$values = [
				'expenses' => ['operating' => [], 'financial' => [], 'exceptional' => []],
				'incomes' => ['operating' => [], 'financial' => [], 'exceptional' => []],
			];
		}

		$document = [
			new ArchiveDocumentUi()->getCsvHeader(ArchiveSetting::INCOME_STATEMENT, ['financialYear' => $eFinancialYear]),
		];

		$totalsIncomes = [
			'operating' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['current'], $values['incomes']['operating'])),
			'financial' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['current'], $values['incomes']['financial'])),
			'exceptional' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['current'], $values['incomes']['exceptional'])),
		];
		$totalsExpenses = [
			'operating' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['current'], $values['expenses']['operating'])),
			'financial' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['current'], $values['expenses']['financial'])),
			'exceptional' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['current'], $values['expenses']['exceptional'])),
		];

		self::getIncomeStatementSubLine($document, $values['incomes']['operating'], $values['expenses']['operating'], $cAccount);
		self::getIncomeStatementSubTotal($document, $totalsIncomes['operating'], $totalsExpenses['operating'], 'operating');
		self::getIncomeStatementSubLine($document, $values['incomes']['financial'], $values['expenses']['financial'], $cAccount);
		self::getIncomeStatementSubTotal($document, $totalsIncomes['financial'], $totalsExpenses['financial'], 'financial');
		self::getIncomeStatementSubLine($document, $values['incomes']['exceptional'], $values['expenses']['exceptional'], $cAccount);
		self::getIncomeStatementSubTotal($document, $totalsIncomes['exceptional'], $totalsExpenses['exceptional'], 'financial');

		return $document;

	}

	private static function getIncomeStatementSubTotal(array &$document, float $totalIncomes, float $totalExpenses, string $type): void {

		$document[] = [
			'',
			new \overview\IncomeStatementUi()->getTitle('incomes', $type),
			\util\TextUi::csvNumber($totalIncomes, 0),
			'',
			new \overview\IncomeStatementUi()->getTitle('expenses', $type),
			\util\TextUi::csvNumber($totalExpenses, 0),
		];
	}

	private static function getIncomeStatementSubLine(array &$document, array $valuesIncomes, array $valuesExpenses, \Collection $cAccount): void {

		while(count($valuesIncomes) > 0 or count($valuesExpenses) > 0) {

			$incomes = array_shift($valuesIncomes);
			$expenses = array_shift($valuesExpenses);

			$eAccountIncomes = new \account\Account();
			$eAccountExpenses = new \account\Account();

			if($incomes) {
				$eAccountIncomes = $cAccount->find(fn($e) => $e['class'] === (string)$incomes['class'], limit: 1, default: new \account\Account());
				if($eAccountIncomes->empty()) {
					$eAccountIncomes = $cAccount->find(fn($e) => $e['class'] === substr($incomes['class'], 0, 2), limit: 1, default: new \account\Account());
				}
			}

			if($expenses) {
				$eAccountExpenses = $cAccount->find(fn($e) => $e['class'] === (string)$expenses['class'], limit: 1, default: new \account\Account());
				if($eAccountExpenses->empty()) {
					$eAccountExpenses = $cAccount->find(fn($e) => $e['class'] === substr($expenses['class'], 0, 2), limit: 1, default: new \account\Account());
				}
			}

			$document[] = [
				$incomes['class'] ?? '',
				$eAccountIncomes['description'] ?? '',
				$incomes ? \util\TextUi::csvNumber($incomes['current'], 0) : '',
				$expenses['class'] ?? '',
				$eAccountExpenses['description'] ?? '',
				$expenses ? \util\TextUi::csvNumber($expenses['current'], 0) : '',
			];
		}

	}

	private static function generateSig(FinancialYear $eFinancialYear): array {
		return self::getSigDocument(\overview\SigLib::compute($eFinancialYear));
	}

	/**
	 * Les lignes du document des SIG, depuis les soldes que SigLib::compute() rend : le rejeu des archives
	 * (RejeuLib) les écrit aussi depuis des soldes qu'il a remis dans le classement d'une archive plus ancienne.
	 */
	public static function getSigDocument(array $values): array {

		// Un exercice sans écriture rend un tableau vide, et son archive des soldes nuls.
		if($values === []) {
			$values = array_fill_keys(\overview\SigLib::ACCOUNTS_ORDER, 0.0);
		}

		$document = [
			new ArchiveDocumentUi()->getCsvHeader(ArchiveSetting::SIG),
		];

		foreach(\overview\SigLib::ACCOUNTS_ORDER as $account) {

			$isCategory = in_array($account, \overview\SigLib::ACCOUNTS_TITLES);
			$isPercentedCategory = ($isCategory and array_search($account, \overview\SigLib::ACCOUNTS_ORDER) >= array_search(\overview\SigLib::PRODUCTION_EXERCICE_NET_ACHAT_ANIMAUX, \overview\SigLib::ACCOUNTS_ORDER));

			if($values[$account] > 0 and $isPercentedCategory and $values[\overview\SigLib::PRODUCTION_EXERCICE_NET_ACHAT_ANIMAUX] !== 0.0) {
				$repartition = round(($values[$account] / $values[\overview\SigLib::PRODUCTION_EXERCICE_NET_ACHAT_ANIMAUX]) * 100).'%';
			} else {
				$repartition = '';
			}

			$document[] = [
				new \overview\SigUi()->name($account, '='),
				\util\TextUi::csvNumber($values[$account], 0),
				$repartition,
			];

		}

		return $document;

	}

	private static function generateBalanceSheet(FinancialYear $eFinancialYear, string $type = DocumentLib::CLOSING_PROVISIONAL): array {

		[
			'balanceSheetData' => $balanceSheetData,
			'totals' => $totals,
			'model' => $model,
			'sheet' => $sheet,
		] = \overview\BalanceSheetModelLib::getSheet($eFinancialYear, new FinancialYear(), $type, FALSE);

		if($model !== NULL) {
			return self::generateBalanceSheetModel($eFinancialYear, $model, $sheet);
		}

		$cAccount = \account\AccountLib::getAll(new \Search(['financialYear' => $eFinancialYear]));

		$document = [
			new ArchiveDocumentUi()->getCsvHeader(ArchiveSetting::BALANCE_SHEET, ['hasPost' => FALSE]),
		];

		$assets = $balanceSheetData['fixedAssets'];
		$liabilities = $balanceSheetData['equity'];

		self::getBalanceSheetSubLines($document, $assets, $liabilities, $cAccount);

		$document[] = [
			'',
			new \overview\BalanceSheetUi()->totalTranslation('fixedAssets'),
			\util\TextUi::csvNumber($totals['fixedAssets']['currentBrut'], 0),
			\util\TextUi::csvNumber($totals['fixedAssets']['currentDepreciation'], 0),
			\util\TextUi::csvNumber($totals['fixedAssets']['currentNet'], 0),
			'',
			new \overview\BalanceSheetUi()->totalTranslation('equity'),
			\util\TextUi::csvNumber($totals['equity']['currentBrut'], 0),
			\util\TextUi::csvNumber($totals['equity']['currentDepreciation'], 0),
			\util\TextUi::csvNumber($totals['equity']['currentNet'], 0),
		];

		if($balanceSheetData['provisions'] !== []) {

			self::getBalanceSheetSubLines($document, [], $balanceSheetData['provisions'], $cAccount);

			$document[] = [
				'', '', '', '', '',
				'',
				new \overview\BalanceSheetUi()->totalTranslation('provisions'),
				\util\TextUi::csvNumber($totals['provisions']['currentBrut'], 0),
				\util\TextUi::csvNumber($totals['provisions']['currentDepreciation'], 0),
				\util\TextUi::csvNumber($totals['provisions']['currentNet'], 0),
			];

		}

		$assets = $balanceSheetData['currentAssets'];
		$liabilities = $balanceSheetData['debts'];

		self::getBalanceSheetSubLines($document, $assets, $liabilities, $cAccount);

		$document[] = [
			'',
			new \overview\BalanceSheetUi()->totalTranslation('currentAssets'),
			\util\TextUi::csvNumber($totals['currentAssets']['currentBrut'], 0),
			\util\TextUi::csvNumber($totals['currentAssets']['currentDepreciation'], 0),
			\util\TextUi::csvNumber($totals['currentAssets']['currentNet'], 0),
			'',
			new \overview\BalanceSheetUi()->totalTranslation('debts'),
			\util\TextUi::csvNumber($totals['debts']['currentBrut'], 0),
			\util\TextUi::csvNumber($totals['debts']['currentDepreciation'], 0),
			\util\TextUi::csvNumber($totals['debts']['currentNet'], 0),
		];
		$document[] = [
			'',
			new \overview\BalanceSheetUi()->totalTranslation('assets'),
			\util\TextUi::csvNumber($totals['fixedAssets']['currentBrut'] + $totals['currentAssets']['currentBrut'], 0),
			\util\TextUi::csvNumber($totals['fixedAssets']['currentDepreciation'] + $totals['currentAssets']['currentDepreciation'], 0),
			\util\TextUi::csvNumber($totals['fixedAssets']['currentNet'] + $totals['currentAssets']['currentNet'], 0),
			'',
			new \overview\BalanceSheetUi()->totalTranslation('liabilities'),
			\util\TextUi::csvNumber($totals['equity']['currentBrut'] + $totals['provisions']['currentBrut'] + $totals['debts']['currentBrut'], 0),
			\util\TextUi::csvNumber($totals['equity']['currentDepreciation'] + $totals['provisions']['currentDepreciation'] + $totals['debts']['currentDepreciation'], 0),
			\util\TextUi::csvNumber($totals['equity']['currentNet'] + $totals['provisions']['currentNet'] + $totals['debts']['currentNet'], 0),
		];

		return $document;

	}

	private static function generateBalanceSheetModel(FinancialYear $eFinancialYear, string $model, array $sheet): array {

		$uiBalanceSheetModel = new \overview\BalanceSheetModelUi();
		$isIndividual = $eFinancialYear->isIndividual();

		$classes = \overview\BalanceSheetModelLib::getAccountClasses(array_merge(
			$sheet[\overview\BalanceSheetModelLib::ASSETS],
			$sheet[\overview\BalanceSheetModelLib::LIABILITIES]
		));

		// Le libellé du plan de l'exercice archivé, et à défaut celui du plan du dernier exercice : un exercice
		// repris ou ancien peut porter au bilan un compte que son plan n'a pas
		$cAccount = \account\AccountLib::deferred(\structure\Structure::getConnected(), $eFinancialYear)
			->find(fn($e) => in_array($e['class'], $classes));

		$classesMissing = array_filter($classes, fn($class) => $cAccount->offsetExists($class) === FALSE);

		if($classesMissing !== []) {
			$cAccount->appendCollection(\account\AccountLib::askByClasses($classesMissing));
		}

		$lines = [];
		$totals = [];

		foreach([\overview\BalanceSheetModelLib::ASSETS => 'assets', \overview\BalanceSheetModelLib::LIABILITIES => 'liabilities'] as $side => $totalKey) {

			$lines[$side] = [];

			foreach($sheet[$side] as $row) {

				if($row['type'] === 'post') {

					foreach($row['accounts'] as $account) {
						$lines[$side][] = array_merge([
							$uiBalanceSheetModel->getPostLabel($model, $row['key'], $isIndividual),
							$account['class'],
							$uiBalanceSheetModel->getAccountDescription($account, $cAccount),
						], self::getBalanceSheetModelAmounts($account));
					}

				} else if($row['type'] === 'total') {

					$line = array_merge(['', '', $uiBalanceSheetModel->getTotalLabel($model, $row['key'])], self::getBalanceSheetModelAmounts($row));

					if($row['key'] === $totalKey) {
						$totals[$side] = $line;
					} else {
						$lines[$side][] = $line;
					}

					if($row['key'] === 'debts' and $sheet['debtTerm'] !== NULL and $sheet['debtTerm']['isShown']) {
						foreach(['beyond', 'below'] as $key) {
							$amount = $sheet['debtTerm']['current'][$key];
							$lines[$side][] = array_merge(
								['', '', $uiBalanceSheetModel->getDebtTermLabel($key)],
								($amount === NULL) ? ['', '', ''] : self::getBalanceSheetModelAmounts(['currentBrut' => $amount, 'currentDepreciation' => 0.0, 'currentNet' => $amount])
							);
						}
					}

				}

			}

		}

		$document = [
			new ArchiveDocumentUi()->getCsvHeader(ArchiveSetting::BALANCE_SHEET, ['hasPost' => TRUE]),
		];

		$empty = array_fill(0, 6, '');

		for($index = 0; $index < max(count($lines[\overview\BalanceSheetModelLib::ASSETS]), count($lines[\overview\BalanceSheetModelLib::LIABILITIES])); $index++) {
			$document[] = array_merge(
				$lines[\overview\BalanceSheetModelLib::ASSETS][$index] ?? $empty,
				$lines[\overview\BalanceSheetModelLib::LIABILITIES][$index] ?? $empty
			);
		}

		$document[] = array_merge($totals[\overview\BalanceSheetModelLib::ASSETS], $totals[\overview\BalanceSheetModelLib::LIABILITIES]);

		return $document;

	}

	private static function getBalanceSheetModelAmounts(array $row): array {

		return [
			\util\TextUi::csvNumber($row['currentBrut'], 0),
			\util\TextUi::csvNumber($row['currentDepreciation'], 0),
			\util\TextUi::csvNumber($row['currentNet'], 0),
		];

	}

	protected static function getBalanceSheetSubLines(array &$document, array $assets, array $liabilities, \Collection $cAccount): void {

		while(count($assets) > 0 or count($liabilities) > 0) {

			$asset = array_shift($assets);
			$liability = array_shift($liabilities);
			$currentLine = [];

			if($asset !== null) {

				if($asset['description'] ?? NULL) {

					if($cAccount->offsetExists((int)trim($asset['class'], '0'))) {
						$class = encode(ucfirst(mb_strtolower($cAccount[(int)trim($asset['class'], '0')]['description'], 'UTF-8')));
					} else {
						$libelle = encode(ucfirst(mb_strtolower($asset['description'], 'UTF-8')));
					}

				} else {

					$eAccount = $cAccount->find(fn($e) => $e['class'] === $asset['class'], limit: 1, default: new \account\Account());
					if($eAccount->empty()) {
						$eAccount = $cAccount->find(fn($e) => $e['class'] === substr($asset['class'], 0, 2), limit: 1, default: new \account\Account());
					}

					$class = $eAccount['class'];
					$libelle = encode(ucfirst(mb_strtolower($eAccount['description'], 'UTF-8')));

				}

				$currentLine[] = $asset['class'];
				$currentLine[] = $libelle;
				$currentLine[] = \util\TextUi::csvNumber($asset['currentBrut'], 0);
				$currentLine[] = \util\TextUi::csvNumber($asset['currentDepreciation'] ?? 0, 0);
				$currentLine[] = \util\TextUi::csvNumber($asset['currentNet'], 0);

			} else {

				$currentLine[] = '';
				$currentLine[] = '';
				$currentLine[] = '';
				$currentLine[] = '';
				$currentLine[] = '';

			}

			if($liability !== null) {

				if($liability['description'] ?? NULL) {
					if($cAccount->offsetExists((int)trim($liability['class'], '0'))) {
						$class = encode(ucfirst(mb_strtolower($cAccount[(int)trim($liability['class'], '0')]['description'], 'UTF-8')));
					} else {
						$libelle = encode(ucfirst(mb_strtolower($liability['description'], 'UTF-8')));
					}
				} else {

					$eAccount = $cAccount->find(fn($e) => $e['class'] === $liability['class'], limit: 1, default: new \account\Account());
					if($eAccount->empty()) {
						$eAccount = $cAccount->find(fn($e) => $e['class'] === substr($liability['class'], 0, 2), limit: 1, default: new \account\Account());
					}

					$class = $eAccount['class'];
					$libelle = encode(ucfirst(mb_strtolower($eAccount['description'], 'UTF-8')));

				}

				$currentLine[] = $class;
				$currentLine[] = $libelle;
				$currentLine[] = \util\TextUi::csvNumber($liability['currentBrut'], 0);
				$currentLine[] = \util\TextUi::csvNumber($liability['currentDepreciation'] ?? 0, 0);
				$currentLine[] = \util\TextUi::csvNumber($liability['currentNet'], 0);

			} else {

				$currentLine[] = '';
				$currentLine[] = '';
				$currentLine[] = '';
				$currentLine[] = '';
				$currentLine[] = '';
			}

			$document[] = $currentLine;

		}
	}

	private static function generateAssets(FinancialYear $eFinancialYear, string $from, string $to): array {

		$document = [
			new ArchiveDocumentUi()->getCsvHeader(ArchiveSetting::ASSETS)
		];

		foreach(['asset', 'grant'] as $type) {

			$amortizations = \asset\AmortizationLib::getByFinancialYear($eFinancialYear, $type);

			foreach($amortizations as $amortization) {

				$document[] = [
					$amortization['accountLabel'],
					$amortization['description'],
					date('d/m/Y', strtotime($amortization['acquisitionDate'])),
					date('d/m/Y', strtotime($amortization['startDate'])),
					mb_substr($amortization['economicMode'], 0, 1).'/'.mb_substr($amortization['fiscalMode'], 0, 1),
					\util\TextUi::csvNumber($amortization['duration']),
					\util\TextUi::csvNumber($amortization['acquisitionValue']),
					\util\TextUi::csvNumber($amortization['economic']['startFinancialYearValue']),
					\util\TextUi::csvNumber($amortization['economic']['currentFinancialYearAmortization']),
					\util\TextUi::csvNumber($amortization['economic']['endFinancialYearValue']),
					\util\TextUi::csvNumber($amortization['grossValueDiminution']),
					\util\TextUi::csvNumber($amortization['netFinancialValue']),
					\util\TextUi::csvNumber($amortization['excess']['startFinancialYearValue']),
					\util\TextUi::csvNumber($amortization['excess']['currentFinancialYearAmortization']),
					\util\TextUi::csvNumber($amortization['excess']['currentFinancialYearRecovery']),
					\util\TextUi::csvNumber($amortization['excess']['endFinancialYearValue']),
					\util\TextUi::csvNumber($amortization['fiscalNetValue']),
				];
			}

		}

		return $document;

	}

	private static function generateBalance(FinancialYear $eFinancialYear, string $from, string $to): array {

		$cOperation = \journal\TrialBalanceLib::extractByAccounts(new \Search(['from' => $from, 'to' => $to]), $eFinancialYear);

		$document = [
			new ArchiveDocumentUi()->getCsvHeader(ArchiveSetting::BALANCE)
		];

		foreach($cOperation as $eOperation) {

			$solde = $eOperation['debit'] - $eOperation['credit'];

			$document[] = [
				$eOperation['account'],
				$eOperation['accountLabel'],
				\util\TextUi::csvNumber($eOperation['debit']),
				\util\TextUi::csvNumber($eOperation['credit']),
				$solde > 0 ? \util\TextUi::csvNumber($solde) : '',
				$solde < 0 ? \util\TextUi::csvNumber(abs($solde)) : '',
			];
		}

		return $document;

	}

	/**
	 * Le livre journal tel que l'écran le montre, une ligne par écriture.
	 *
	 * Le FEC couvrait déjà les écritures, mais il obéit à un format imposé et il est fermé au
	 * livre des recettes, où toutes n'ont pas de contrepartie : un exercice dans ce mode n'avait
	 * plus aucune sortie fichier de ses écritures, alors que le régime oblige à tenir un livre
	 * des recettes et un registre des achats et à pouvoir les présenter.
	 *
	 * Les colonnes sont celles de `journal\JournalUi::list()`, dans leur ordre, plus la date que
	 * l'écran porte en intertitre de groupe et le numéro qu'il réduit à un cadenas. Le libellé du
	 * compte accompagne son numéro : un tableur se lit sans le plan comptable à côté.
	 */
	private static function generateJournal(FinancialYear $eFinancialYear, string $from, string $to): array {

		$eStructure = \structure\Structure::getConnected();

		$cOperation = \journal\Operation::model()
			->select(\journal\Operation::getSelection() + ['journalCode' => ['code'], 'thirdParty' => ['name']])
			->where(new \Sql('date BETWEEN "'.$from.'" AND "'.$to.'"'))
			->sort(['date' => SORT_ASC, 'm1.id' => SORT_ASC])
			->getCollection();

		// Le même retrait qu'à l'écran : au livre des recettes, la contrepartie de trésorerie des
		// journaux d'achat et de vente ne répète que le montant déjà porté par sa ligne de produit
		// ou de charge, et elle n'est pas générée partout.
		$cOperation = \journal\OperationLib::withoutTreasuryLines($cOperation, $eFinancialYear);

		$document = [
			new ArchiveDocumentUi()->getCsvHeader(ArchiveSetting::JOURNAL),
		];

		foreach($cOperation as $eOperation) {

			// Le numéro de compte tel qu'il est saisi, et sur huit chiffres à défaut : la règle de
			// l'écran, pour que deux comptes qui s'y lisent pareil se lisent pareil ici.
			if($eOperation['accountLabel'] !== NULL) {
				$accountLabel = $eOperation['accountLabel'];
			} else {
				$accountLabel = str_pad($eOperation['accountNumber'], 8, '0');
			}

			// Le libellé du plan de l'exercice archivé, et à défaut celui du dernier exercice ouvert ou, sans
			// exercice ouvert, du plan générique : un exercice repris ou ancien peut porter une écriture sur un
			// compte que son plan n'a pas
			if($eOperation['accountNumber']) {

				$eAccount = $eOperation['account?']()->fetch($eStructure, $eFinancialYear);

				if($eAccount->empty()) {
					$eAccount = $eOperation['account?']()->fetch($eStructure);
				}

				$accountDescription = $eAccount->empty() ? '' : $eAccount['description'];

			} else {
				$accountDescription = '';
			}

			$document[] = [
				\util\DateUi::numeric($eOperation['date']),
				$eOperation['journalCode']['code'] ?? '',
				$eOperation['number'],
				$accountLabel,
				$accountDescription,
				$eOperation['document'],
				$eOperation['description'],
				$eOperation['thirdParty']->notEmpty() ? $eOperation['thirdParty']['name'] : '',
				$eOperation['type'] === \journal\Operation::DEBIT ? \util\TextUi::csvNumber($eOperation['amount']) : '',
				$eOperation['type'] === \journal\Operation::CREDIT ? \util\TextUi::csvNumber($eOperation['amount']) : '',
			];

		}

		return $document;

	}

	/**
	 * Le livre-journal des recettes d'une année civile, une ligne par recette, les sections de
	 * l'écran mises bout à bout : la catégorie de revenu ouvre chaque ligne, et le mode de règlement
	 * n'y est jamais vide, alors que le PDF ne le montre qu'en non commercial.
	 */
	private static function generateIncomeBook(int $year): array {

		$book = \journal\IncomeBookLib::getBook($year);

		$document = [
			new ArchiveDocumentUi()->getCsvHeader(DocumentLib::INCOME_BOOK),
		];

		foreach($book['sections'] as $section) {

			foreach($section['cOperation'] as $eOperation) {

				$document[] = [
					\journal\IncomeBookUi::getCategoryName($section['category']),
					\util\DateUi::numeric($eOperation['date']),
					$eOperation['document'],
					$eOperation['description'],
					$eOperation['thirdParty']->notEmpty() ? $eOperation['thirdParty']['name'] : '',
					$eOperation['paymentMethod']->notEmpty() ? $eOperation['paymentMethod']['name'] : '',
					\util\TextUi::csvNumber($eOperation['income']),
				];

			}

		}

		return $document;

	}

	/** Le registre des achats d'une année civile, dans les colonnes de son PDF. */
	private static function generatePurchaseBook(int $year): array {

		$book = \journal\PurchaseBookLib::getBook($year);

		$document = [
			new ArchiveDocumentUi()->getCsvHeader(DocumentLib::PURCHASE_BOOK),
		];

		foreach($book['cOperation'] as $eOperation) {

			$document[] = [
				\util\DateUi::numeric($eOperation['date']),
				$eOperation['document'],
				$eOperation['description'],
				$eOperation['thirdParty']->notEmpty() ? $eOperation['thirdParty']['name'] : '',
				$eOperation['paymentMethod']->notEmpty() ? $eOperation['paymentMethod']['name'] : '',
				\util\TextUi::csvNumber($eOperation['purchase']),
			];

		}

		return $document;

	}

	private static function generateVatTable(): array {

		$eStructure = \structure\Structure::getConnected();
		$vatRates = \product\ProductSetting::getVatRates($eStructure);

		$document = [
			new ArchiveDocumentUi()->getCsvHeader(ArchiveSetting::VAT_TABLE)
		];

		foreach($vatRates as $vatRate) {
			$document[] = [\util\TextUi::csvNumber($vatRate)];
		}

		return $document;

	}

	private static function generateAccountingPlan(FinancialYear $eFinancialYear): array {

		$cAccount = \account\AccountLib::getAll(new \Search(['financialYear' => $eFinancialYear]));

		$lines = [];

		foreach($cAccount as $eAccount) {

			$lines[] = [
				$eAccount['class'],
				$eAccount['description'],
				$eAccount['visible'],
				$eAccount['custom'],
				$eAccount['journalCode']['code'] ?? '',
				$eAccount['vatClass'],
				$eAccount['vatRate'],
			];

		}

		// Les numéros de tiers mouvementés dans l'exercice, avec le libellé que leur donne le FEC : un
		// numéro n'est pas un compte du plan, il n'a ni visibilité, ni journal, ni TVA
		foreach(FecLib::getThirdPartyAccountNames($eFinancialYear, FecLib::getDescriptions($eFinancialYear, $cAccount)) as $accountLabel => $name) {
			$lines[] = [(string)$accountLabel, $name, '', '', '', '', ''];
		}

		usort($lines, fn(array $line1, array $line2) => strcmp((string)$line1[0], (string)$line2[0]));

		return [
			new ArchiveDocumentUi()->getCsvHeader(ArchiveSetting::ACCOUNTING_PLAN),
			...$lines,
		];

	}


}
