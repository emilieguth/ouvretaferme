<?php
namespace overview;

/**
 * Le bilan présenté selon les postes d'un modèle réglementaire :
 * - le règlement ANC n° 2020-04, art. 121-2, pour un exercice tenu au plan comptable agricole ;
 * - le système abrégé du PCG, art. 822-1, pour un exercice tenu au plan comptable général.
 * Un exercice tenu au plan des associations garde le bilan par comptes (aucun modèle).
 *
 * Les montants viennent de BalanceSheetLib::getData(), en vue détaillée : chaque ligne à trois
 * chiffres reste la source de son montant (immobilisations lues sur le registre, dotation théorique
 * d'un exercice ouvert, résultat injecté), et ses comptes détaillés se rangent chacun dans leur
 * poste. Ce que les comptes détaillés n'expliquent pas reste sur le compte à trois chiffres.
 *
 * La correspondance des comptes avec les postes et ses arbitrages ont été validés le
 * 07/10/2026.
 */
class BalanceSheetModelLib {

	const AGRICULTURAL = 'agricultural';
	const ABRIDGED = 'abridged';

	const ASSETS = 'assets';
	const LIABILITIES = 'liabilities';

	const ANOMALY_CASH_CREDIT = 'cash-credit';
	const ANOMALY_OPERATOR_DEBIT = 'operator-debit';
	const ANOMALY_LOAN_DEBIT = 'loan-debit';
	const ANOMALY_INDIVIDUAL_EQUITY = 'individual-equity';

	const KEYS = ['currentBrut', 'currentDepreciation', 'currentNet', 'comparisonBrut', 'comparisonDepreciation', 'comparisonNet'];

	/**
	 * Les totaux du modèle et les masses qu'ils additionnent. Le total des autres fonds propres ne
	 * s'affiche que s'il porte un montant : le modèle le prévoit, aucune structure n'en a.
	 */
	const TOTALS = [
		'fixedAssets' => ['fixedAssets'],
		'currentAssets' => ['currentAssets'],
		'assets' => ['unpaidCapital', 'establishment', 'fixedAssets', 'currentAssets', 'assetsRegularisation'],
		'equity' => ['equity'],
		'otherEquity' => ['otherEquity'],
		'debts' => ['debts'],
		'liabilities' => ['equity', 'otherEquity', 'provisions', 'debts', 'liabilitiesRegularisation'],
	];

	const TOTALS_OPTIONAL = ['otherEquity'];

	/**
	 * Les comptes qui peuvent porter une dette à plus d'un an et que le bilan ne sait pas échelonner :
	 * les emprunts, et le compte courant d'associé bloqué. Sans aucun d'eux, toutes les dettes sont à
	 * moins d'un an et la part à plus d'un an vaut 0 sans rien saisir. Un compte courant libre (455)
	 * se retire à tout moment : il n'en est pas.
	 */
	const DEBT_LONG_TERM_CLASSES = [\account\AccountSetting::LOANS_CLASS, 4552];

	/**
	 * Les bilans qui portent les deux lignes de la note (1) sous le Total des dettes : ceux de clôture.
	 * À l'ouverture, les dettes sont celles de la clôture précédente, qui les montre déjà.
	 */
	const DEBT_TERM_TYPES = [
		\financialYear\DocumentLib::CLOSING,
		\financialYear\DocumentLib::CLOSING_DETAILED,
		\financialYear\DocumentLib::CLOSING_PROVISIONAL,
	];

	/**
	 * Les lignes de chaque modèle, dans l'ordre du texte : ['title', clé], ['post', clé, masse], ['total', clé].
	 * ['title', NULL] ferme la rubrique en cours : l'art. 121-2 pose les en-cours, les avances et acomptes,
	 * les charges et produits constatés d'avance, les valeurs mobilières et les disponibilités hors de toute
	 * rubrique. Le 822-1 n'a pas d'intertitres.
	 */
	const ROWS = [
		self::AGRICULTURAL => [
			self::ASSETS => [
				['post', 'subscribedCapital', 'unpaidCapital'],
				['post', 'establishmentCosts', 'establishment'],
				['post', 'intangible', 'fixedAssets'],
				['title', 'tangible'],
				['post', 'land', 'fixedAssets'],
				['post', 'landDevelopment', 'fixedAssets'],
				['post', 'soilImprovement', 'fixedAssets'],
				['post', 'buildings', 'fixedAssets'],
				['post', 'equipment', 'fixedAssets'],
				['post', 'otherTangible', 'fixedAssets'],
				['title', 'living'],
				['post', 'breedingAnimals', 'fixedAssets'],
				['post', 'serviceAnimals', 'fixedAssets'],
				['post', 'perennialPlantations', 'fixedAssets'],
				['post', 'otherPlants', 'fixedAssets'],
				['title', NULL],
				['post', 'tangibleInProgress', 'fixedAssets'],
				['post', 'fixedAssetAdvances', 'fixedAssets'],
				['title', 'financial'],
				['post', 'participations', 'fixedAssets'],
				['post', 'participationReceivables', 'fixedAssets'],
				['post', 'otherFinancial', 'fixedAssets'],
				['total', 'fixedAssets'],
				['title', 'longCycle'],
				['post', 'longAnimals', 'currentAssets'],
				['post', 'longCropAdvances', 'currentAssets'],
				['post', 'longOtherPlants', 'currentAssets'],
				['post', 'longWines', 'currentAssets'],
				['post', 'longInProgress', 'currentAssets'],
				['title', 'shortCycle'],
				['post', 'shortAnimals', 'currentAssets'],
				['post', 'shortCropAdvances', 'currentAssets'],
				['post', 'shortOtherPlants', 'currentAssets'],
				['post', 'shortInProgress', 'currentAssets'],
				['title', 'stocks'],
				['post', 'supplies', 'currentAssets'],
				['post', 'products', 'currentAssets'],
				['title', NULL],
				['post', 'advancesPaid', 'currentAssets'],
				['title', 'receivables'],
				['post', 'customers', 'currentAssets'],
				['post', 'otherCustomers', 'currentAssets'],
				['post', 'otherReceivables', 'currentAssets'],
				['title', NULL],
				['post', 'prepaidExpenses', 'currentAssets'],
				['post', 'securities', 'currentAssets'],
				['post', 'cash', 'currentAssets'],
				['total', 'currentAssets'],
				['post', 'issueCosts', 'assetsRegularisation'],
				['post', 'conversionAssets', 'assetsRegularisation'],
				['total', 'assets'],
			],
			self::LIABILITIES => [
				['post', 'capital', 'equity'],
				['post', 'premiums', 'equity'],
				['post', 'revaluation', 'equity'],
				['post', 'reserves', 'equity'],
				['post', 'retainedEarnings', 'equity'],
				['post', 'result', 'equity'],
				['post', 'investmentGrants', 'equity'],
				['post', 'regulatedProvisions', 'equity'],
				['total', 'equity'],
				['post', 'nonRepayableFunds', 'otherEquity'],
				['post', 'conditionalAdvances', 'otherEquity'],
				['post', 'grantorRights', 'otherEquity'],
				['total', 'otherEquity'],
				['post', 'riskProvisions', 'provisions'],
				['title', 'financialDebts'],
				['post', 'bankLoans', 'debts'],
				['post', 'bankOverdrafts', 'debts'],
				['post', 'otherFinancialDebts', 'debts'],
				['title', NULL],
				['post', 'advancesReceived', 'debts'],
				['title', 'otherDebtsTitle'],
				['post', 'suppliers', 'debts'],
				['post', 'otherSuppliers', 'debts'],
				['post', 'taxSocial', 'debts'],
				['post', 'fixedAssetSuppliers', 'debts'],
				['post', 'otherDebts', 'debts'],
				['title', NULL],
				['post', 'deferredIncome', 'debts'],
				['total', 'debts'],
				['post', 'conversionLiabilities', 'liabilitiesRegularisation'],
				['total', 'liabilities'],
			],
		],
		self::ABRIDGED => [
			self::ASSETS => [
				['post', 'subscribedCapital', 'unpaidCapital'],
				['post', 'establishmentCosts', 'establishment'],
				['post', 'intangible', 'fixedAssets'],
				['post', 'tangible', 'fixedAssets'],
				['post', 'financial', 'fixedAssets'],
				['total', 'fixedAssets'],
				['post', 'stocks', 'currentAssets'],
				['post', 'advancesPaid', 'currentAssets'],
				['post', 'customers', 'currentAssets'],
				['post', 'otherReceivables', 'currentAssets'],
				['post', 'prepaidExpenses', 'currentAssets'],
				['post', 'securities', 'currentAssets'],
				['post', 'cash', 'currentAssets'],
				['total', 'currentAssets'],
				['post', 'assetsAccruals', 'assetsRegularisation'],
				['total', 'assets'],
			],
			self::LIABILITIES => [
				['post', 'capital', 'equity'],
				['post', 'premiums', 'equity'],
				['post', 'revaluation', 'equity'],
				['post', 'reserves', 'equity'],
				['post', 'retainedEarnings', 'equity'],
				['post', 'result', 'equity'],
				['post', 'investmentGrants', 'equity'],
				['post', 'regulatedProvisions', 'equity'],
				['total', 'equity'],
				['post', 'otherEquity', 'otherEquity'],
				['post', 'provisions', 'provisions'],
				['post', 'loans', 'debts'],
				['post', 'advancesReceived', 'debts'],
				['post', 'suppliers', 'debts'],
				['post', 'otherDebts', 'debts'],
				['post', 'deferredIncome', 'debts'],
				['total', 'debts'],
				['post', 'liabilitiesAccruals', 'liabilitiesRegularisation'],
				['total', 'liabilities'],
			],
		],
	];

	/**
	 * Préfixe de compte → poste, par côté du bilan : les classes 4 et 5 se rangent d'après le sens
	 * de leur solde, que BalanceSheetLib a déjà jugé compte par compte et tiers par tiers.
	 * Le préfixe le plus long l'emporte.
	 */
	const PREFIXES = [
		self::AGRICULTURAL => [
			self::ASSETS => [
				'109' => 'subscribedCapital',
				'201' => 'establishmentCosts',
				'20' => 'intangible', '232' => 'intangible', '237' => 'intangible',
				'211' => 'land',
				'212' => 'landDevelopment',
				'217' => 'soilImprovement',
				'213' => 'buildings', '214' => 'buildings',
				'215' => 'equipment',
				'21' => 'otherTangible', '216' => 'otherTangible', '218' => 'otherTangible',
				'241' => 'breedingAnimals', '242' => 'breedingAnimals',
				'243' => 'serviceAnimals',
				'246' => 'perennialPlantations',
				'247' => 'otherPlants',
				'23' => 'tangibleInProgress', '231' => 'tangibleInProgress', '234' => 'tangibleInProgress',
				'238' => 'fixedAssetAdvances',
				'26' => 'participations', '261' => 'participations', '262' => 'participations', '266' => 'participations',
				'267' => 'participationReceivables', '268' => 'participationReceivables',
				'27' => 'otherFinancial',
				'3112' => 'longAnimals',
				'31141' => 'longCropAdvances',
				'3114' => 'longOtherPlants',
				'33111' => 'longWines', '33112' => 'longWines',
				'3311' => 'longInProgress',
				'3113' => 'shortAnimals',
				'31151' => 'shortCropAdvances',
				'3115' => 'shortOtherPlants',
				'33' => 'shortInProgress', '34' => 'shortInProgress',
				'3411' => 'shortCropAdvances', '3412' => 'shortCropAdvances', '3413' => 'shortCropAdvances', '3414' => 'shortCropAdvances', '3415' => 'shortCropAdvances',
				'30' => 'supplies', '31' => 'supplies', '32' => 'supplies', '36' => 'supplies', '37' => 'supplies', '38' => 'supplies',
				'35' => 'products',
				'40' => 'otherReceivables',
				'409' => 'advancesPaid',
				'41' => 'customers',
				'412' => 'otherCustomers',
				'42' => 'otherReceivables', '43' => 'otherReceivables', '44' => 'otherReceivables', '45' => 'otherReceivables', '46' => 'otherReceivables', '47' => 'otherReceivables', '48' => 'otherReceivables',
				'472' => 'otherCustomers',
				'474' => 'conversionAssets', '476' => 'conversionAssets',
				'481' => 'issueCosts',
				'486' => 'prepaidExpenses',
				'50' => 'securities', '52' => 'securities',
				'51' => 'cash', '53' => 'cash', '54' => 'cash', '58' => 'cash',
			],
			self::LIABILITIES => [
				'10' => 'capital',
				'104' => 'premiums',
				'105' => 'revaluation', '107' => 'revaluation',
				'106' => 'reserves',
				'11' => 'retainedEarnings',
				'12' => 'result',
				'13' => 'investmentGrants',
				'14' => 'regulatedProvisions',
				'1671' => 'conditionalAdvances', '1672' => 'conditionalAdvances', '1673' => 'conditionalAdvances', '1674' => 'conditionalAdvances',
				'15' => 'riskProvisions',
				'164' => 'bankLoans',
				'16' => 'otherFinancialDebts', '17' => 'otherFinancialDebts', '18' => 'otherFinancialDebts',
				'40' => 'suppliers',
				'402' => 'otherSuppliers',
				'404' => 'fixedAssetSuppliers', '405' => 'fixedAssetSuppliers',
				'41' => 'otherDebts',
				'412' => 'advancesReceived', '419' => 'advancesReceived',
				'42' => 'taxSocial', '43' => 'taxSocial', '44' => 'taxSocial',
				'45' => 'otherDebts', '46' => 'otherDebts', '47' => 'otherDebts', '48' => 'otherDebts',
				'472' => 'otherSuppliers',
				'475' => 'conversionLiabilities', '477' => 'conversionLiabilities',
				'487' => 'deferredIncome',
				'50' => 'otherDebts', '52' => 'otherDebts',
				'51' => 'bankOverdrafts', '58' => 'bankOverdrafts',
			],
		],
		self::ABRIDGED => [
			self::ASSETS => [
				'109' => 'subscribedCapital',
				'169' => 'assetsAccruals',
				'201' => 'establishmentCosts',
				'20' => 'intangible',
				'21' => 'tangible', '22' => 'tangible', '23' => 'tangible', '24' => 'tangible',
				'26' => 'financial', '27' => 'financial',
				'3' => 'stocks',
				'409' => 'advancesPaid',
				'4096' => 'otherReceivables', '4097' => 'otherReceivables', '4098' => 'otherReceivables',
				'40' => 'otherReceivables',
				'41' => 'customers',
				'42' => 'otherReceivables', '43' => 'otherReceivables', '44' => 'otherReceivables', '45' => 'otherReceivables', '46' => 'otherReceivables', '47' => 'otherReceivables', '48' => 'otherReceivables',
				'476' => 'assetsAccruals',
				'486' => 'prepaidExpenses',
				'50' => 'securities', '52' => 'securities',
				'51' => 'cash', '53' => 'cash', '54' => 'cash', '58' => 'cash',
			],
			self::LIABILITIES => [
				'10' => 'capital',
				'104' => 'premiums',
				'105' => 'revaluation', '107' => 'revaluation',
				'106' => 'reserves',
				'11' => 'retainedEarnings',
				'12' => 'result',
				'13' => 'investmentGrants',
				'14' => 'regulatedProvisions',
				'1671' => 'otherEquity', '1674' => 'otherEquity',
				'15' => 'provisions',
				'16' => 'loans', '17' => 'loans', '18' => 'loans',
				'426' => 'loans', '455' => 'loans',
				'40' => 'suppliers',
				'404' => 'otherDebts', '405' => 'otherDebts', '4084' => 'otherDebts',
				'41' => 'otherDebts',
				'4191' => 'advancesReceived',
				'42' => 'otherDebts', '43' => 'otherDebts', '44' => 'otherDebts', '45' => 'otherDebts', '46' => 'otherDebts', '47' => 'otherDebts', '48' => 'otherDebts',
				'477' => 'liabilitiesAccruals',
				'487' => 'deferredIncome',
				'50' => 'otherDebts', '52' => 'otherDebts',
				'51' => 'loans', '58' => 'loans',
			],
		],
	];

	/**
	 * Une entreprise individuelle n'a ni primes, ni réserves, ni report à nouveau : le 101 reçoit le
	 * résultat de l'exercice précédent et le 108 y est viré en fin d'exercice (PCG art. 1211-10). Ces
	 * comptes rejoignent le capital individuel, et une anomalie le signale (sauf 101 et 108).
	 */
	const INDIVIDUAL_PREFIXES = [
		self::AGRICULTURAL => [
			'104' => 'capital', '106' => 'capital', '11' => 'capital',
			'1671' => 'otherFinancialDebts', '1672' => 'otherFinancialDebts', '1673' => 'otherFinancialDebts', '1674' => 'otherFinancialDebts',
		],
		self::ABRIDGED => [
			'104' => 'capital', '106' => 'capital', '11' => 'capital',
		],
	];

	const INDIVIDUAL_ANOMALY_PREFIXES = ['104', '106', '11'];

	/**
	 * Les comptes que getData() range d'un côté et que le modèle place de l'autre, quel que soit leur
	 * solde. Au système abrégé, les versements restant à effectuer sur titres (269, 279) sont des
	 * autres dettes, et non des immobilisations financières en moins (PCG art. 822-1).
	 */
	const OTHER_SIDE_PREFIXES = [
		self::AGRICULTURAL => [
			self::ASSETS => [],
			self::LIABILITIES => [],
		],
		self::ABRIDGED => [
			self::ASSETS => [
				'269' => 'otherDebts', '279' => 'otherDebts',
			],
			self::LIABILITIES => [],
		],
	];

	/**
	 * Le « Autres » de sa masse, pour un compte qu'aucun préfixe ne range (test de balayage du plan).
	 */
	const FALLBACKS = [
		self::AGRICULTURAL => [
			self::ASSETS => ['1' => 'otherReceivables', '2' => 'otherTangible', '3' => 'supplies', '4' => 'otherReceivables', '5' => 'cash'],
			self::LIABILITIES => ['1' => 'otherFinancialDebts', '4' => 'otherDebts', '5' => 'otherDebts'],
		],
		self::ABRIDGED => [
			self::ASSETS => ['1' => 'otherReceivables', '2' => 'tangible', '3' => 'stocks', '4' => 'otherReceivables', '5' => 'cash'],
			self::LIABILITIES => ['1' => 'loans', '4' => 'otherDebts', '5' => 'otherDebts'],
		],
	];

	/**
	 * Le modèle d'un exercice, par son plan comptable. NULL au plan des associations.
	 */
	public static function getModel(\financialYear\FinancialYear $eFinancialYear): ?string {

		return match($eFinancialYear['plan']) {
			\financialYear\FinancialYear::AGRICULTURAL => self::AGRICULTURAL,
			\financialYear\FinancialYear::GENERAL => self::ABRIDGED,
			\financialYear\FinancialYear::ASSOCIATION => NULL,
		};

	}

	/**
	 * Ce que l'écran du bilan et le panneau d'un poste lisent, pour un type de bilan
	 * (DocumentLib::resolveBilanType()) : les lignes et les totaux de BalanceSheetLib, l'exercice
	 * comparé, le modèle et la répartition en postes (NULL hors modèle).
	 *
	 * Un bilan d'ouverture n'a pas de comparaison, et l'ouverture provisoire rend la clôture de
	 * l'exercice précédent. Un exercice comparé qui ne porte aucun montant ne donne pas de colonne.
	 * Un modèle lit toujours le détail : les comptes se rangent un par un.
	 */
	public static function getSheet(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, string $type, bool $isDetailed, \Collection $cOperationThirdParty = new \Collection()): array {

		$model = self::getModel($eFinancialYear);

		if($type === \financialYear\DocumentLib::OPENING_PROVISIONAL) {

			$eFinancialYearComparison = new \financialYear\FinancialYear();
			[$balanceSheetData, $totals, $results] = BalanceSheetLib::getProvisionalOpeningData($eFinancialYear, ($isDetailed or $model !== NULL));

		} else {

			if(in_array($type, [\financialYear\DocumentLib::OPENING, \financialYear\DocumentLib::OPENING_DETAILED], TRUE)) {
				$eFinancialYearComparison = new \financialYear\FinancialYear();
			}

			[$balanceSheetData, $totals, $results] = BalanceSheetLib::getData($eFinancialYear, $eFinancialYearComparison, ($isDetailed or $model !== NULL), $type, $cOperationThirdParty);

		}

		if($eFinancialYearComparison->notEmpty() and BalanceSheetLib::hasComparison($totals) === FALSE) {
			$eFinancialYearComparison = new \financialYear\FinancialYear();
		}

		if($model === NULL) {
			$sheet = NULL;
		} else {

			$sheet = self::distribute($model, $eFinancialYear, $balanceSheetData, $results);
			$sheet['debtTerm'] = in_array($type, self::DEBT_TERM_TYPES, TRUE) ? self::getDebtTerm($sheet, $eFinancialYear, $eFinancialYearComparison) : NULL;

		}

		return [
			'balanceSheetData' => $balanceSheetData,
			'totals' => $totals,
			'eFinancialYearComparison' => $eFinancialYearComparison,
			'model' => $model,
			'sheet' => $sheet,
		];

	}

	/**
	 * Range les lignes de BalanceSheetLib::getData() (vue détaillée) dans les postes du modèle.
	 *
	 * Rend, par côté, les lignes à afficher dans l'ordre du modèle :
	 * - ['type' => 'title', 'key' => …] au-dessus du premier poste non vide qu'il coiffe ;
	 * - ['type' => 'post', 'key' => …, 'mass' => …, montants, 'accounts' => [['class', 'description', montants]],
	 *   'hasDepreciation' => un compte porte des amortissements, 'hasTitle' => le poste est sous un intertitre] ;
	 * - ['type' => 'total', 'key' => …, montants].
	 * Un poste vide les deux années ne s'affiche pas, un total toujours (sauf TOTALS_OPTIONAL à zéro).
	 * Rend aussi les anomalies de l'exercice présenté.
	 *
	 * $results : le résultat que getData() a injecté sur le 120 ou le 129, par colonne (NULL sinon).
	 * Un 12 que le journal porte en plus sur un exercice dont on calcule le résultat est un résultat
	 * antérieur non affecté : il va au report à nouveau (au capital individuel d'une EI).
	 */
	public static function distribute(string $model, \financialYear\FinancialYear $eFinancialYear, array $balanceSheetData, array $results): array {

		$isIndividual = $eFinancialYear->isIndividual();

		$posts = [];
		$anomalies = [];

		foreach($balanceSheetData as $category => $lines) {

			$side = in_array($category, ['fixedAssets', 'currentAssets'], TRUE) ? self::ASSETS : self::LIABILITIES;

			foreach(self::getAccountRows($category, $lines) as $row) {

				if(str_starts_with($row['class'], (string)\account\AccountSetting::RESULT_CLASS) and $side === self::LIABILITIES) {

					foreach(self::splitResult($row, $results, $isIndividual) as [$postKey, $rowResult]) {
						self::addAccount($posts, $postKey, $rowResult);
					}

					if($isIndividual and $row['class'] !== '' and self::hasAnterior($row, $results)) {
						$anomalies[] = ['type' => self::ANOMALY_INDIVIDUAL_EQUITY, 'class' => $row['class'], 'amount' => self::getAnterior($row, $results)];
					}

					continue;

				}

				$anomaly = self::getAnomaly($row, $side, $isIndividual);

				if($anomaly !== NULL) {
					$anomalies[] = $anomaly;
				}

				[$postSide, $postKey] = self::getPostByAccount($model, $row['class'], $side, $isIndividual, $row['currentNet'] !== 0.0 ? $row['currentNet'] : $row['comparisonNet']);

				if($postSide !== $side) {
					foreach(self::KEYS as $key) {
						$row[$key] = -$row[$key];
					}
				}

				self::addAccount($posts, $postKey, $row);

			}

		}

		$sheet = [
			self::ASSETS => self::getRows(self::ROWS[$model][self::ASSETS], $posts),
			self::LIABILITIES => self::getRows(self::ROWS[$model][self::LIABILITIES], $posts),
			'anomalies' => $anomalies,
		];

		$sheet['figures'] = [
			'total' => self::getCurrentNet($sheet, self::ASSETS, 'total', 'assets'),
			'equity' => self::getCurrentNet($sheet, self::LIABILITIES, 'total', 'equity'),
			'debts' => self::getCurrentNet($sheet, self::LIABILITIES, 'total', 'debts'),
			'cash' => self::getCurrentNet($sheet, self::ASSETS, 'post', 'cash'),
		];

		return $sheet;

	}

	/**
	 * Le poste d'un compte : [côté, poste]. Un compte qui n'a pas de préfixe de son côté et en a un de
	 * l'autre passe de l'autre côté, en signe opposé (109 à l'actif, 531 créditeur dans les
	 * disponibilités, 108 débiteur d'une société dans les autres créances).
	 */
	public static function getPostByAccount(string $model, string $class, string $side, bool $isIndividual, float $amount): array {

		$found = self::findPostByAccount($model, $class, $side, $isIndividual, $amount);

		if($found !== NULL) {
			return $found;
		}

		return [$side, self::FALLBACKS[$model][$side][mb_substr($class, 0, 1)] ?? self::FALLBACKS[$model][$side]['4']];

	}

	/**
	 * Le poste d'un compte par ses seuls préfixes, NULL si aucun ne le range.
	 */
	public static function findPostByAccount(string $model, string $class, string $side, bool $isIndividual, float $amount): ?array {

		$operatorClass = (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS;

		if(str_starts_with($class, $operatorClass) and $isIndividual === FALSE and $side === self::LIABILITIES and $amount < 0) {
			return [self::ASSETS, 'otherReceivables'];
		}

		$otherSide = ($side === self::ASSETS) ? self::LIABILITIES : self::ASSETS;

		$postKey = self::matchPrefix(self::OTHER_SIDE_PREFIXES[$model][$side], $class);

		if($postKey !== NULL) {
			return [$otherSide, $postKey];
		}

		$prefixes = self::PREFIXES[$model][$side];

		if($isIndividual and $side === self::LIABILITIES) {
			$prefixes = self::INDIVIDUAL_PREFIXES[$model] + $prefixes;
		}

		$postKey = self::matchPrefix($prefixes, $class);

		if($postKey !== NULL) {
			return [$side, $postKey];
		}

		$postKey = self::matchPrefix(self::PREFIXES[$model][$otherSide], $class);

		if($postKey !== NULL) {
			return [$otherSide, $postKey];
		}

		return NULL;

	}

	private static function matchPrefix(array $prefixes, string $class): ?string {

		for($length = mb_strlen($class); $length > 0; $length--) {

			$prefix = mb_substr($class, 0, $length);

			if(array_key_exists($prefix, $prefixes)) {
				return $prefixes[$prefix];
			}

		}

		return NULL;

	}

	/**
	 * Les comptes d'une rubrique de getData(), un par ligne : chaque compte détaillé, puis, pour chaque
	 * compte à trois chiffres, ce que ses détails n'expliquent pas. Les immobilisations se lisent à
	 * trois chiffres (le registre ne les connaît pas plus finement) et le résultat aussi (il est
	 * injecté sur le compte à trois chiffres).
	 */
	private static function getAccountRows(string $category, array $lines): array {

		$summaries = [];
		$details = [];

		foreach($lines as $line) {

			$class = (string)$line['class'];

			if(mb_strlen($class) <= 3) {
				$summaries[$class] = $line;
			} else {
				$details[mb_substr($class, 0, 3)][] = $line;
			}

		}

		$rows = [];

		foreach($summaries as $summary) {

			$class = (string)$summary['class'];
			$remainder = self::getValues($summary);

			$isWhole = (
				$category === 'fixedAssets' or
				str_starts_with($class, (string)\account\AccountSetting::RESULT_CLASS)
			);

			if($isWhole === FALSE) {

				foreach($details[$class] ?? [] as $detail) {

					$values = self::getValues($detail);

					foreach(self::KEYS as $key) {
						$remainder[$key] -= $values[$key];
					}

					$rows[] = ['class' => (string)$detail['class'], 'description' => $detail['description']] + $values;

				}

			}

			if(self::isEmpty($remainder) === FALSE) {
				$rows[] = ['class' => $class, 'description' => NULL] + $remainder;
			}

		}

		return $rows;

	}

	/**
	 * Le 120 ou le 129 d'une colonne dont on a calculé le résultat porte ce résultat et, en plus, ce
	 * que le journal y garde d'un exercice antérieur. Une colonne dont le résultat vient du journal
	 * (exercice clos, bilan d'ouverture) ne porte que son résultat.
	 */
	private static function splitResult(array $row, array $results, bool $isIndividual): array {

		$result = ['class' => $row['class'], 'description' => NULL];
		$anterior = ['class' => $row['class'], 'description' => NULL];

		foreach(['current', 'comparison'] as $prefix) {

			$injected = self::getInjected($row['class'], $results[$prefix]);

			foreach(['Brut', 'Depreciation', 'Net'] as $suffix) {

				$value = $row[$prefix.$suffix];

				if($results[$prefix] === NULL or $suffix === 'Depreciation') {
					$result[$prefix.$suffix] = $value;
					$anterior[$prefix.$suffix] = 0.0;
				} else {
					$result[$prefix.$suffix] = $injected;
					$anterior[$prefix.$suffix] = round($value - $injected, 2);
				}

			}

		}

		return [
			['result', $result],
			[$isIndividual ? 'capital' : 'retainedEarnings', $anterior],
		];

	}

	private static function getInjected(string $class, ?float $result): float {

		if($result === NULL) {
			return 0.0;
		}

		$resultClass = ($result > 0) ? \account\AccountSetting::PROFIT_RESULT_CLASS : \account\AccountSetting::LOSS_RESULT_CLASS;

		return ($resultClass === $class) ? $result : 0.0;

	}

	private static function hasAnterior(array $row, array $results): bool {
		return (int)round(self::getAnterior($row, $results) * 100) !== 0;
	}

	private static function getAnterior(array $row, array $results): float {

		if($results['current'] === NULL) {
			return 0.0;
		}

		return round($row['currentNet'] - self::getInjected($row['class'], $results['current']), 2);

	}

	private static function getAnomaly(array $row, string $side, bool $isIndividual): ?array {

		$class = $row['class'];
		$amount = $row['currentNet'];

		if((int)round($amount * 100) === 0) {
			return NULL;
		}

		if(str_starts_with($class, (string)\account\AccountSetting::CASH_ACCOUNT_CLASS) and $side === self::LIABILITIES) {
			return ['type' => self::ANOMALY_CASH_CREDIT, 'class' => $class, 'amount' => abs($amount)];
		}

		if(str_starts_with($class, (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS) and $isIndividual === FALSE and $side === self::LIABILITIES and $amount < 0) {
			return ['type' => self::ANOMALY_OPERATOR_DEBIT, 'class' => $class, 'amount' => abs($amount)];
		}

		// La prime de remboursement (169) est débitrice par nature : ce n'est pas un emprunt.
		if(
			str_starts_with($class, (string)\account\AccountSetting::LOANS_CLASS) and
			str_starts_with($class, (string)\account\AccountSetting::BOND_PREMIUM_CLASS) === FALSE and
			$side === self::LIABILITIES and
			$amount < 0
		) {
			return ['type' => self::ANOMALY_LOAN_DEBIT, 'class' => $class, 'amount' => abs($amount)];
		}

		if($isIndividual and $side === self::LIABILITIES) {

			foreach(self::INDIVIDUAL_ANOMALY_PREFIXES as $prefix) {

				if(str_starts_with($class, $prefix)) {
					return ['type' => self::ANOMALY_INDIVIDUAL_EQUITY, 'class' => $class, 'amount' => $amount];
				}

			}

		}

		return NULL;

	}

	private static function addAccount(array &$posts, string $postKey, array $row): void {

		if(self::isEmpty($row)) {
			return;
		}

		$posts[$postKey] ??= ['accounts' => []] + array_fill_keys(self::KEYS, 0.0);

		foreach(self::KEYS as $key) {
			$posts[$postKey][$key] = round($posts[$postKey][$key] + $row[$key], 2);
		}

		// Un compte soldé dans un sens une année et dans l'autre l'année suivante arrive en deux
		// lignes de getData() (actif puis dettes) : quand les deux vont au même poste, c'est un seul
		// compte, sur une seule ligne.
		foreach($posts[$postKey]['accounts'] as $index => $account) {

			if($account['class'] === $row['class']) {

				foreach(self::KEYS as $key) {
					$posts[$postKey]['accounts'][$index][$key] = round($account[$key] + $row[$key], 2);
				}

				return;

			}

		}

		$posts[$postKey]['accounts'][] = $row;

	}

	private static function getRows(array $model, array $posts): array {

		$rows = [];
		$masses = [];
		$title = NULL;
		$hasTitle = FALSE;

		foreach($model as $definition) {

			switch($definition[0]) {

				case 'title':
					$hasTitle = ($definition[1] !== NULL);
					$title = $hasTitle ? ['type' => 'title', 'key' => $definition[1]] : NULL;
					break;

				case 'post':

					[, $postKey, $mass] = $definition;

					$masses[$mass] ??= array_fill_keys(self::KEYS, 0.0);

					if(array_key_exists($postKey, $posts) === FALSE or self::isEmpty($posts[$postKey])) {
						break;
					}

					foreach(self::KEYS as $key) {
						$masses[$mass][$key] = round($masses[$mass][$key] + $posts[$postKey][$key], 2);
					}

					if($title !== NULL) {
						$rows[] = $title;
						$title = NULL;
					}

					$accounts = $posts[$postKey]['accounts'];
					usort($accounts, fn($account1, $account2) => strcmp($account1['class'], $account2['class']));

					$hasDepreciation = (array_filter($accounts, fn($account) => (int)round($account['currentDepreciation']) !== 0) !== []);

					$rows[] = ['type' => 'post', 'key' => $postKey, 'mass' => $mass, 'accounts' => $accounts, 'hasDepreciation' => $hasDepreciation, 'hasTitle' => $hasTitle] + self::getValues($posts[$postKey]);
					break;

				case 'total':

					$title = NULL;
					$hasTitle = FALSE;
					$total = array_fill_keys(self::KEYS, 0.0);

					foreach(self::TOTALS[$definition[1]] as $mass) {
						foreach(self::KEYS as $key) {
							$total[$key] = round($total[$key] + ($masses[$mass][$key] ?? 0.0), 2);
						}
					}

					if(in_array($definition[1], self::TOTALS_OPTIONAL, TRUE) and self::isEmpty($total)) {
						break;
					}

					$rows[] = ['type' => 'total', 'key' => $definition[1]] + $total;
					break;

			}

		}

		return $rows;

	}

	/**
	 * Le poste et ses lignes de compte, pour le panneau d'un poste. NULL si le poste n'est pas affiché.
	 */
	public static function findPost(array $sheet, string $side, string $postKey): ?array {
		return self::findRow($sheet, $side, 'post', $postKey);
	}

	private static function findRow(array $sheet, string $side, string $type, string $key): ?array {

		foreach($sheet[$side] as $row) {

			if($row['type'] === $type and $row['key'] === $key) {
				return $row;
			}

		}

		return NULL;

	}

	/**
	 * Le net de l'exercice d'une ligne. getRows() n'en donne pas à un poste vide les deux années, qui
	 * vaut alors zéro.
	 */
	private static function getCurrentNet(array $sheet, string $side, string $type, string $key): float {

		$row = self::findRow($sheet, $side, $type, $key);

		return ($row === NULL) ? 0.0 : $row['currentNet'];

	}

	/**
	 * Les deux lignes que la note (1) de l'art. 121-2 met sous le Total des dettes, « Dont à plus d'un an »
	 * et « Dont à moins d'un an », par colonne :
	 * - 'current' et 'comparison' : ['beyond' => ?float, 'below' => ?float, 'isAuto' => bool], 'comparison'
	 *   valant NULL sans exercice comparé ;
	 * - 'isShown' : le Total des dettes porte un montant sur l'une des colonnes. À zéro les deux années, les
	 *   deux lignes n'ont rien à répartir.
	 *
	 * La part à plus d'un an est celle que l'exercice de la colonne a reçue au bilan : la colonne de
	 * l'exercice comparé reproduit son bilan tel qu'il a été arrêté, et ne se déduit de rien d'autre.
	 */
	private static function getDebtTerm(array $sheet, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison): array {

		$total = self::findRow($sheet, self::LIABILITIES, 'total', 'debts');
		[$hasLongTermCurrent, $hasLongTermComparison] = self::hasDebtLongTerm($sheet[self::LIABILITIES]);

		$hasComparison = $eFinancialYearComparison->notEmpty();

		return [
			'isShown' => ((int)round($total['currentNet']) !== 0 or ($hasComparison and (int)round($total['comparisonNet']) !== 0)),
			'current' => self::getDebtTermColumn($eFinancialYear['debtBeyondOneYear'], $total['currentNet'], $hasLongTermCurrent),
			'comparison' => $hasComparison ? self::getDebtTermColumn($eFinancialYearComparison['debtBeyondOneYear'], $total['comparisonNet'], $hasLongTermComparison) : NULL,
		];

	}

	private static function getDebtTermColumn(?float $beyond, float $total, bool $hasLongTerm): array {

		$isAuto = ($beyond === NULL and $hasLongTerm === FALSE);

		if($isAuto) {
			$beyond = 0.0;
		}

		return [
			'beyond' => $beyond,
			'below' => ($beyond === NULL) ? NULL : round($total - $beyond, 2),
			'isAuto' => $isAuto,
		];

	}

	/**
	 * Un compte de DEBT_LONG_TERM_CLASSES porte-t-il un montant dans les dettes, pour chacune des deux colonnes.
	 */
	private static function hasDebtLongTerm(array $rows): array {

		$hasCurrent = FALSE;
		$hasComparison = FALSE;

		foreach($rows as $row) {

			if($row['type'] !== 'post' or $row['mass'] !== 'debts') {
				continue;
			}

			foreach($row['accounts'] as $account) {

				if(array_filter(self::DEBT_LONG_TERM_CLASSES, fn(int $prefix) => str_starts_with($account['class'], (string)$prefix)) === []) {
					continue;
				}

				$hasCurrent = ($hasCurrent or (int)round($account['currentNet']) !== 0);
				$hasComparison = ($hasComparison or (int)round($account['comparisonNet']) !== 0);

			}

		}

		return [$hasCurrent, $hasComparison];

	}

	/**
	 * La case de l'exercice présenté, sur l'écran et dans la réponse à sa saisie : la colonne 'current' de
	 * getDebtTerm(), et ce qui préremplit le champ tant qu'il est vide ('prefill', NULL sinon).
	 *
	 * Le préremplissage vient du point de clôture de l'exercice suivant, qui demande le capital restant dû de
	 * chaque emprunt à sa propre clôture : c'est ce qui reste dû à plus d'un an de la clôture présentée. Il ne
	 * couvre que les emprunts, d'où une proposition et jamais une valeur posée d'office.
	 */
	public static function getDebtTermCurrent(\financialYear\FinancialYear $eFinancialYear, array $sheet): array {

		$debtTerm = $sheet['debtTerm']['current'] + [
			'prefill' => NULL,
			'eFinancialYearNext' => new \financialYear\FinancialYear(),
		];

		if($debtTerm['beyond'] !== NULL or $eFinancialYear->acceptDebtBeyondOneYear() === FALSE) {
			return $debtTerm;
		}

		$eFinancialYearNext = \financialYear\FinancialYearLib::getNextFinancialYear($eFinancialYear);
		$cReconciliationLoan = \financialYear\ReconciliationLib::getByCheck($eFinancialYearNext, \financialYear\ReconciliationLib::CHECK_LOAN);

		if($cReconciliationLoan->empty()) {
			return $debtTerm;
		}

		$debtTerm['prefill'] = round($cReconciliationLoan->sum('amount'), 2);
		$debtTerm['eFinancialYearNext'] = $eFinancialYearNext;

		return $debtTerm;

	}

	/**
	 * Le plafond de la part des dettes à plus d'un an : le Total des dettes du bilan de clôture, moins les
	 * avances et acomptes reçus sur commandes en cours, que la note (c) du modèle sort de la répartition.
	 * Jamais sous zéro : des dettes que des soldes débiteurs ramènent à rien ou en dessous laissent une part
	 * nulle possible, et une case à 0 ne doit jamais bloquer ni la saisie ni la clôture.
	 */
	public static function getDebtLimit(\financialYear\FinancialYear $eFinancialYear): float {

		$sheet = self::getSheet($eFinancialYear, new \financialYear\FinancialYear(), \financialYear\DocumentLib::CLOSING_PROVISIONAL, FALSE)['sheet'];

		return max(0.0, round(self::getCurrentNet($sheet, self::LIABILITIES, 'total', 'debts') - self::getCurrentNet($sheet, self::LIABILITIES, 'post', 'advancesReceived'), 2));

	}

	/**
	 * Les capitaux propres que le bilan de l'exercice affiche à sa clôture, provisoire tant qu'il court :
	 * ceux que comparent à la moitié du capital social l'article L223-42 du code de commerce pour une
	 * SARL, et l'article L225-248 du code de commerce pour une SA ou une SAS. Subventions
	 * d'investissement et provisions réglementées comprises, autres fonds propres exclus, comme au bilan.
	 */
	public static function getEquity(\financialYear\FinancialYear $eFinancialYear): float {

		return self::getSheet($eFinancialYear, new \financialYear\FinancialYear(), \financialYear\DocumentLib::CLOSING_PROVISIONAL, FALSE)['sheet']['figures']['equity'];

	}

	/**
	 * La part à plus d'un an dépasse-t-elle son plafond ? La seule comparaison, au centime, que lisent la saisie
	 * (valeur postée) et le point de clôture (valeur en base) : les deux ne peuvent pas trancher différemment.
	 */
	public static function isDebtBeyondOverLimit(float $beyond, float $limit): bool {

		return (round($beyond, 2) > round($limit, 2));

	}

	/**
	 * Ce que la clôture et la refermeture vérifient de la part à plus d'un an : NULL quand il n'y a rien à
	 * vérifier, dans les cas où acceptDebtBeyondOneYear() refuse la saisie hors exercice clos, ou quand la case
	 * est vide. Des écritures passées après la saisie peuvent faire baisser le Total des dettes sous elle, et la
	 * part à moins d'un an passerait alors sous zéro dans le bilan arrêté.
	 */
	public static function getDebtTermCheck(\financialYear\FinancialYear $eFinancialYear): ?array {

		$eFinancialYear->expects(['accountingMode', 'plan', 'debtBeyondOneYear']);

		if(
			$eFinancialYear['debtBeyondOneYear'] === NULL or
			$eFinancialYear->isAccounting() === FALSE or
			self::getModel($eFinancialYear) === NULL
		) {
			return NULL;
		}

		$limit = self::getDebtLimit($eFinancialYear);

		return [
			'beyond' => $eFinancialYear['debtBeyondOneYear'],
			'limit' => $limit,
			'isOver' => self::isDebtBeyondOverLimit($eFinancialYear['debtBeyondOneYear'], $limit),
		];

	}

	/**
	 * Le verdict de getDebtTermCheck() pour la clôture et la refermeture : rien à vérifier ne bloque rien.
	 */
	public static function isDebtTermOver(?array $debtTerm): bool {

		return ($debtTerm !== NULL and $debtTerm['isOver']);

	}

	/**
	 * Les classes à lire dans le plan de comptes pour nommer les comptes des postes : la classe
	 * elle-même, et son compte à deux chiffres quand le plan ne la porte pas.
	 */
	public static function getAccountClasses(array $rows): array {

		$classes = [];

		foreach($rows as $row) {

			if($row['type'] !== 'post') {
				continue;
			}

			foreach($row['accounts'] as $account) {
				$classes[] = trim($account['class'], '0');
				$classes[] = mb_substr($account['class'], 0, 2);
			}

		}

		return array_values(array_unique($classes));

	}

	private static function getValues(array $line): array {

		$values = [];

		foreach(self::KEYS as $key) {
			$values[$key] = round((float)$line[$key], 2);
		}

		return $values;

	}

	private static function isEmpty(array $values): bool {

		foreach(self::KEYS as $key) {

			if((int)round($values[$key] * 100) !== 0) {
				return FALSE;
			}

		}

		return TRUE;

	}

}
?>
