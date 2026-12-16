<?php
namespace overview;

/**
 * Traitements relatifs au Bilan Comptable
 */
Class BalanceSheetLib {

	const VIEW_BASIC = 'basic';
	const VIEW_DETAILED = 'detailed';


	/**
	 * @param \Collection $cOperationThirdParty les écritures de getThirdPartyOperations(), lues par l'appelant qui juge plusieurs exercices
	 */
	public static function getData(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, bool $isDetailed, ?string $type = NULL, \Collection $cOperationThirdParty = new \Collection()): array {

		$isOpening = in_array($type, [\financialYear\DocumentLib::OPENING, \financialYear\DocumentLib::OPENING_DETAILED]);

		// Les comptes soldés par sens se lisent une fois : le bilan les range par classe à trois chiffres, le détail par numéro
		$cOperationSplit = self::getSplitOperations($eFinancialYear, $eFinancialYearComparison, $isOpening, $cOperationThirdParty);

		$cOperation = self::getOperations($eFinancialYear, $eFinancialYearComparison, $isOpening, $cOperationSplit);

		return self::formatOperations($cOperation, $cOperationSplit, $eFinancialYear, $eFinancialYearComparison, $isDetailed, $isOpening);

	}

	/**
	 * Bilan d'ouverture PROVISOIRE : la position d'ouverture CALCULÉE à partir des écritures, quand
	 * les à-nouveau n'ont pas (encore) été générés (clôture de N-1 / ouverture de N non réalisées).
	 * Égale au bilan de clôture de l'exercice précédent — définitif si N-1 est clos, lui-même
	 * provisoire sinon (chaîne de report). Premier exercice (pas de N-1) → bilan vide.
	 *
	 * Sert à vérifier que la future clôture sera correcte sans avoir à la matérialiser. À afficher
	 * avec un badge « provisoire » (position calculée, non enregistrée en comptabilité).
	 */
	/**
	 * L'exercice comparé porte-t-il quelque chose ?
	 *
	 * Une structure entrée dans l'outil avec l'exercice courant a bien un exercice
	 * précédent en base, mais sans une écriture : la colonne de comparaison sort alors
	 * vide sur toute la hauteur du bilan, et le lecteur cherche ce qu'il a raté.
	 */
	public static function hasComparison(array $totals): bool {

		foreach(self::getCategories() as $category) {

			if((int)round($totals[$category]['comparisonNet'] ?? 0) !== 0) {
				return TRUE;
			}

		}

		return FALSE;

	}

	public static function getProvisionalOpeningData(\financialYear\FinancialYear $eFinancialYear, bool $isDetailed = FALSE): array {

		$ePrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		if($ePrevious->notEmpty()) {
			return self::getData($ePrevious, new \financialYear\FinancialYear(), $isDetailed);
		}

		// Premier exercice : aucune position antérieure à reporter.
		return self::getEmpty();
	}

	/**
	 * Les rubriques du bilan, dans l'ordre des modèles du système de base (PCG art. 821-1) et du système
	 * abrégé (PCG art. 822-1) : les provisions forment une rubrique du passif entre les capitaux propres
	 * et les dettes.
	 */
	public static function getCategories(): array {
		return ['fixedAssets', 'currentAssets', 'equity', 'provisions', 'debts'];
	}

	private static function getEmpty(): array {

		$emptyTotals = [
			'currentBrut' => 0, 'currentDepreciation' => 0, 'currentNet' => 0,
			'comparisonBrut' => 0, 'comparisonDepreciation' => 0, 'comparisonNet' => 0,
		];

		$balanceSheetData = [];
		$totals = [];

		foreach(self::getCategories() as $category) {
			$balanceSheetData[$category] = [];
			$totals[$category] = $emptyTotals;
		}

		return [$balanceSheetData, $totals, ['current' => NULL, 'comparison' => NULL]];

	}

	/**
	 * Un bilan sans aucune ligne est vide, et le calcul rend ses rubriques même quand elles n'en ont pas.
	 * Un exercice sans écriture n'a pas non plus de bilan, sauf en ouverture provisoire, qui montre la
	 * clôture de l'exercice précédent : celle-ci se juge sur ses lignes seules.
	 */
	public static function isEmpty(array $balanceSheetData, string $bilanType, int $nOperation): bool {

		if(array_filter($balanceSheetData) === []) {
			return TRUE;
		}

		return (
			$bilanType !== \financialYear\DocumentLib::OPENING_PROVISIONAL and
			$nOperation === 0
		);

	}

	/**
	 * Les classes à lire dans le plan de comptes pour nommer les lignes du bilan : chaque classe, sans ses zéros
	 * pour qu'un compte exact du détail soit trouvé, son compte à deux chiffres, et les deux comptes du résultat.
	 * Rien sans ligne, pour qu'un bilan vide ne demande aucun compte.
	 */
	public static function getAccountClasses(array $balanceSheetData): array {

		if(count($balanceSheetData) === 0) {
			return [];
		}

		$classes = [];
		foreach($balanceSheetData as $list) {
			$classes = array_unique(array_merge($classes, array_map(fn($element) => $element['class'], $list)));
		}
		$twoNumbersClasses = array_map(fn($class) => substr($class, 0, 2), $classes);
		$completeNumbersClasses = array_map(fn($class) => trim($class, '0'), $classes);

		return array_unique(array_merge(
			$twoNumbersClasses, $completeNumbersClasses,
			[\account\AccountSetting::LOSS_RESULT_CLASS, \account\AccountSetting::PROFIT_RESULT_CLASS]
		));

	}

	/**
	 * Les sous-totaux par classe à deux chiffres de chaque rubrique (PCG art. 811-5), indexés par
	 * rubrique puis par classe.
	 *
	 * Un sous-total ne vaut que s'il regroupe au moins deux comptes portant un montant : sur un seul,
	 * il répéterait la ligne au-dessus sous un autre intitulé. Les comptes détaillés (numéro à plus de
	 * trois chiffres, vue détaillée) sont déjà comptés dans le compte à trois chiffres qui les porte.
	 */
	public static function getGroups(array $balanceSheetData): array {

		$groups = [];

		foreach($balanceSheetData as $category => $lines) {

			$groups[$category] = [];

			foreach($lines as $line) {

				if(mb_strlen((string)$line['class']) > 3) {
					continue;
				}

				if(
					(int)round($line['currentBrut']) === 0 and (int)round($line['currentDepreciation']) === 0 and
					(int)round($line['currentNet']) === 0 and (int)round($line['comparisonNet']) === 0
				) {
					continue;
				}

				$class = mb_substr((string)$line['class'], 0, 2);

				$groups[$category][$class] ??= [
					'class' => $class,
					'currentBrut' => 0.0, 'currentDepreciation' => 0.0, 'currentNet' => 0.0,
					'comparisonBrut' => 0.0, 'comparisonDepreciation' => 0.0, 'comparisonNet' => 0.0,
					'lines' => 0,
				];

				foreach(['currentBrut', 'currentDepreciation', 'currentNet', 'comparisonBrut', 'comparisonDepreciation', 'comparisonNet'] as $key) {
					$groups[$category][$class][$key] += $line[$key];
				}

				$groups[$category][$class]['lines']++;

			}

			$groups[$category] = array_filter($groups[$category], fn($group) => $group['lines'] >= 2);

		}

		return $groups;

	}

	private static function formatOperations(\Collection $cOperation, \Collection $cOperationSplit, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, bool $isDetailed, bool $isOpening): array {
		
		// Les totaux sont entièrement RECALCULÉS en fin de méthode à partir de $balanceSheetData.
		// On les initialise à zéro ici uniquement pour l'ordre des catégories et l'early-return.
		[$balanceSheetData, $totals, $results] = self::getEmpty();

		if($cOperation->empty()) {
			return [$balanceSheetData, $totals, $results];
		}

		if($isDetailed) {
			$cOperationDetail = self::getDetailData($eFinancialYear, $eFinancialYearComparison, $isOpening, $cOperationSplit);
		} else {
			$cOperationDetail = new \Collection();
		}

		$cBankAccount = \bank\BankAccountLib::getList();

		foreach($cOperation as $eOperation) {

			if($eOperation['amount'] === 0.0) {
				continue;
			}

			// Recherche des détails d'opération (même exercice comptable + numéro de compte ou amortissement/dépréciation de cette classe)
			$operationsSubClasses = $cOperationDetail->find(function($e) use($eOperation): bool {

				$isSameClass = (mb_substr($e['class'], 0, 3) === $eOperation['class']);

				$classFromAmortizationOrDepreciation = rtrim(\account\AccountLabelLib::getClassFromAmortizationOrDepreciationClass($e['class']), '0');
				// On prend le plus petit nombre de chiffres significatifs
				$length = min(mb_strlen($classFromAmortizationOrDepreciation), mb_strlen(rtrim($eOperation['class'], '0')));

				$isAmortizationOrDepreciationClass = (
					$classFromAmortizationOrDepreciation !== "" and
					mb_substr($classFromAmortizationOrDepreciation, 0, $length) === mb_substr($eOperation['class'], 0, $length)
				);

				$isFinancialYear = $eOperation['financialYear']->is($e['financialYear']);

				// Un compte soldé par sens n'emporte que le détail de son côté du bilan.
				$isSameSide = (self::isSplitClass($eOperation['class']) === FALSE or ($e['amount'] > 0) === ($eOperation['amount'] > 0));

				return (($isSameClass or $isAmortizationOrDepreciationClass) and $isFinancialYear and $isSameSide);
			})->getArrayCopy();

			$generalClass = (int)substr($eOperation['class'], 0, 1);

			switch($generalClass) {

				case \account\AccountSetting::ASSET_GENERAL_CLASS:
					// Pour le bilan d'ouverture, les immos viennent des écritures OD Bilan
					// Pour le bilan courant, elles sont traitées séparément via getDataForBalanceSheet
					if($isOpening) {
						self::affectOperation(operationsSubClasses: $operationsSubClasses, balanceSheetDataCategory: $balanceSheetData['fixedAssets'], eFinancialYear: $eFinancialYear, eOperation: $eOperation);
					}
					break;

				case \account\AccountSetting::STOCK_GENERAL_CLASS:
					self::affectOperation(operationsSubClasses: $operationsSubClasses, balanceSheetDataCategory:  $balanceSheetData['currentAssets'], eFinancialYear: $eFinancialYear, eOperation: $eOperation);
					break;

				case \account\AccountSetting::FINANCIAL_GENERAL_CLASS:
					// On récupère la description du compte bancaire pour le retrouver facilement.
					if(mb_substr($eOperation['class'], 0, 3) === \account\AccountSetting::BANK_ACCOUNT_CLASS) {
						foreach($operationsSubClasses as &$operationSubClass) {
							$trimmedClass = trim($operationSubClass['class'], '0');
							$eBankAccountFound = $cBankAccount->find(fn($e) => $e['accountNumber'] === $trimmedClass, limit: 1, default: new \account\Account());
							if($eBankAccountFound->notEmpty()) {
								$operationSubClass['description'] = $eBankAccountFound['description'];
							} else {
								$operationSubClass['description'] = new \bank\BankAccountUi()->getUnknownName();
							}
						}
					}
					// Pas de break car on utilise aussi ce qui est fait en classe 4

				case \account\AccountSetting::THIRD_PARTY_GENERAL_CLASS:
					// Une dépréciation de créance ou de valeur mobilière (49, 59) diminue l'actif qu'elle couvre.
					if($eOperation['amount'] > 0 or \account\AccountLabelLib::isAmortizationOrDepreciationClass($eOperation['class'])) { // compte débiteur
						self::affectOperation(operationsSubClasses: $operationsSubClasses, balanceSheetDataCategory:  $balanceSheetData['currentAssets'], eFinancialYear: $eFinancialYear, eOperation: $eOperation);
					} else {
						$eOperation['amount'] *= -1; // compte créditeur
						foreach($operationsSubClasses as &$operationSubClass) {
							$operationSubClass['amount'] *= -1;
						}
						self::affectOperation(operationsSubClasses: $operationsSubClasses, balanceSheetDataCategory:  $balanceSheetData['debts'], eFinancialYear: $eFinancialYear, eOperation: $eOperation);
					}
					break;

				case \account\AccountSetting::CAPITAL_GENERAL_CLASS:
					// Pas d'inversion ici : la classe 1 porte déjà le facteur -1 dans le SQL
					// (getOperations ET getDetailData) → solde créditeur déjà positif. Inverser
					// les sous-classes les mettrait à l'opposé de leur ligne de synthèse.

					// Provisions pour risques et charges (15), puis dettes : emprunts (16), dettes rattachées
					// à des participations (17) et comptes de liaison (18). Les capitaux propres (10 à 14)
					// partent dans le else.
					if((int)substr($eOperation['class'], 0, 2) === \account\AccountSetting::PROVISION_CLASS) {

						self::affectOperation(
							operationsSubClasses: $operationsSubClasses,
							balanceSheetDataCategory:  $balanceSheetData['provisions'],
							eFinancialYear: $eFinancialYear,
							eOperation: $eOperation,
						);

					} else if((int)substr($eOperation['class'], 0, 2) > \account\AccountSetting::PROVISION_CLASS) {

						self::affectOperation(
							operationsSubClasses: $operationsSubClasses,
							balanceSheetDataCategory:  $balanceSheetData['debts'],
							eFinancialYear: $eFinancialYear,
							eOperation: $eOperation,
						);

					} else { // Capitaux propres = classes 10 à 14.

						self::affectOperation(
							operationsSubClasses: $operationsSubClasses,
							balanceSheetDataCategory:  $balanceSheetData['equity'],
							eFinancialYear: $eFinancialYear,
							eOperation: $eOperation,
						);

					}
			}
		}

		// Merge des données d'immobilisations depuis les assets (hors bilan d'ouverture qui utilise les écritures OD Bilan)
		if($isOpening === FALSE) {

			$assetData = \asset\AssetLib::getDataForBalanceSheet($eFinancialYear, $eFinancialYearComparison, $isOpening);
			foreach($assetData as $assetClass => $assetLine) {

				if(isset($balanceSheetData['fixedAssets'][$assetClass]) === FALSE) {
					$balanceSheetData['fixedAssets'][$assetClass] = [
						'class'                  => (string)$assetClass,
						'currentBrut'            => 0.0,
						'currentDepreciation'    => 0.0,
						'currentNet'             => 0.0,
						'comparisonBrut'         => 0.0,
						'comparisonDepreciation' => 0.0,
						'comparisonNet'          => 0.0,
					];
				}

				foreach(['currentBrut', 'currentDepreciation', 'currentNet', 'comparisonBrut', 'comparisonDepreciation', 'comparisonNet'] as $key) {
					$balanceSheetData['fixedAssets'][$assetClass][$key] = round(
						$balanceSheetData['fixedAssets'][$assetClass][$key] + $assetLine[$key],
						2
					);
				}
			}

			// On rajoute le résultat de l'exercice courant et celui de l'exercice de comparaison
			// (injecté en capitaux propres : 120/129) tant qu'il n'est pas encore enregistré effectivement dans les écritures
			// ou que l'exercice est encore ouvert.
			if(self::hasResult($balanceSheetData['equity'], 'current') === FALSE or $eFinancialYear->acceptResultUpdate()) {
				$results['current'] = \overview\IncomeStatementLib::computeResult($eFinancialYear);
				self::addResultToEquity($balanceSheetData['equity'], $results['current'], 'current');
			}

			if($eFinancialYearComparison->notEmpty() and (self::hasResult($balanceSheetData['equity'], 'comparison') === FALSE or $eFinancialYearComparison->acceptResultUpdate())) {
				$results['comparison'] = \overview\IncomeStatementLib::computeResult($eFinancialYearComparison);
				self::addResultToEquity($balanceSheetData['equity'], $results['comparison'], 'comparison');
			}
		}

		// Recalcule les totaux
		foreach($totals as $category => $values) {

			$categoryBalance = $balanceSheetData[$category];

			foreach(['currentBrut', 'currentDepreciation', 'currentNet', 'comparisonBrut', 'comparisonDepreciation', 'comparisonNet'] as $key) {

				$sum = 0;
				foreach($categoryBalance as $class => $balance) {
					// Cas où c'est du détail + cas où on ne veut pas de comparaison
					if(mb_strlen((string)$class) > 3 or isset($balance[$key]) === FALSE) {
						continue;
					}
					$sum += $balance[$key];
				}
				$totals[$category][$key] = round($sum, 2);

			}
		}

		return [$balanceSheetData, $totals, $results];

	}

	private static function getOperations(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, bool $isOpening, \Collection $cOperationSplit): \Collection {

		// On récupère toutes les entrées sur 3 chiffres
		return self::applyOpeningCondition(self::applyFinancialYearsCondition($eFinancialYear, $eFinancialYearComparison), $eFinancialYear, $eFinancialYearComparison, $isOpening)
			->select([
				'financialYear',
				'class' => new \Sql('SUBSTRING(accountLabel, 1, 3)'),
				// Attention pour les classes 4 et 5, calcul ici : débit - crédit (équivalent actif)
				'amount' => new \Sql('SUM(IF(accountLabel LIKE "1%", -1, 1) * IF(type = "debit", amount, -amount))', 'float')
			])
			->where(new \Sql('accountLabel NOT LIKE "'.\account\AccountSetting::CHARGE_ACCOUNT_CLASS.'%"'))
			->where(new \Sql('accountLabel NOT LIKE "'.\account\AccountSetting::PRODUCT_ACCOUNT_CLASS.'%"'))
			->where(new \Sql('accountLabel NOT LIKE "'.\account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'%"'))
			->where(new \Sql('accountLabel NOT LIKE "'.\account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS.'%"'))
			->where(new \Sql('accountLabel NOT LIKE "'.\account\AccountSetting::THIRD_PARTY_DEPRECIATION_CLASS.'%"'))
			->where(new \Sql('accountLabel NOT LIKE "'.\account\AccountSetting::FINANCIAL_DEPRECIATION_CLASS.'%"'))
			->where(new \Sql('NOT ('.self::getSplitCondition().')'))
			->group(['class', 'financialYear'])
			->having('amount != 0.0')
			->getCollection()
			->mergeCollection(self::getSplitBalances($cOperationSplit, 3))
			->sort(['class' => SORT_ASC])
			// On récupère également toutes les dépréciations, amortissements et provisions
			->mergeCollection(self::applyOpeningCondition(self::applyFinancialYearsCondition($eFinancialYear, $eFinancialYearComparison), $eFinancialYear, $eFinancialYearComparison, $isOpening)
				->select([
					'financialYear',
					'class' => new \Sql('SUBSTRING(accountLabel, 1, 4)'),
					// Attention pour les classes 4 et 5, calcul ici : débit - crédit (équivalent actif)
					'amount' => new \Sql('SUM(IF(accountLabel LIKE "1%", -1, 1) * IF(type = "debit", amount, -amount))', 'float')
				])
				->or(
					fn() => $this->where(new \Sql('accountLabel LIKE "'.\account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'%"')),
					fn() => $this->where(new \Sql('accountLabel LIKE "'.\account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS.'%"')),
					fn() => $this->where(new \Sql('accountLabel LIKE "'.\account\AccountSetting::THIRD_PARTY_DEPRECIATION_CLASS.'%"')),
					fn() => $this->where(new \Sql('accountLabel LIKE "'.\account\AccountSetting::FINANCIAL_DEPRECIATION_CLASS.'%"')),
				)
				->group(['class', 'financialYear'])
				->having('amount != 0.0')
				->sort(['class' => SORT_ASC])
				->getCollection()
			);
	}

	/**
	 * Injecte le résultat de l'exercice (bénéfice 120 / perte 129) dans les capitaux propres, sur la
	 * colonne $prefix ('current' ou 'comparison'). Crée la ligne si absente et la replace au bon rang
	 * par numéro de compte.
	 */
	private static function addResultToEquity(array &$equity, float $result, string $prefix): void {

		$class = ($result > 0 ? \account\AccountSetting::PROFIT_RESULT_CLASS : \account\AccountSetting::LOSS_RESULT_CLASS);

		if(isset($equity[$class]) === FALSE) {

			$equity[$class] = [
				'class' => (string)$class,
				'currentBrut' => 0,
				'currentDepreciation' => 0,
				'currentNet' => 0,
				'comparisonBrut' => 0,
				'comparisonDepreciation' => 0,
				'comparisonNet' => 0,
			];

			// Tri par clés pour insérer le résultat au bon endroit
			uasort($equity, function($line1, $line2) {
				$class1 = (int)mb_substr($line1['class'], 0, 3);
				$class2 = (int)mb_substr($line2['class'], 0, 3);
				if($class1 < $class2) {
					return -1;
				}
				if($class1 > $class2) {
					return 1;
				}
				if(mb_strlen($line1['class']) > mb_strlen($line2['class'])) {
					return -1;
				}
				return 1;
			});
		}

		$equity[$class][$prefix.'Brut'] += $result;
		$equity[$class][$prefix.'Net'] = $equity[$class][$prefix.'Brut'] - $equity[$class][$prefix.'Depreciation'];
	}

	private static function hasResult(array $equity, string $prefix): bool {

		foreach([\account\AccountSetting::PROFIT_RESULT_CLASS, \account\AccountSetting::LOSS_RESULT_CLASS] as $class) {

			if(isset($equity[$class]) and (int)round($equity[$class][$prefix.'Brut'] * 100) !== 0) {
				return TRUE;
			}

		}

		return FALSE;

	}

	private static function affectOperation(array $operationsSubClasses, array &$balanceSheetDataCategory, \financialYear\FinancialYear $eFinancialYear, \journal\Operation $eOperation): void {

		foreach($operationsSubClasses as $eOperationSub) {

			if(\account\AccountLabelLib::isAmortizationOrDepreciationClass($eOperationSub['class'])) { // On ne le visualise pas
				continue;
			}

			if(isset($balanceSheetDataCategory[$eOperationSub['class']]) === FALSE) {
				$balanceSheetDataCategory[$eOperationSub['class']] = [
					'comparisonBrut' => 0,
					'comparisonDepreciation' => 0,
					'comparisonNet' => 0,
					'currentBrut' => 0,
					'currentDepreciation' => 0,
					'currentNet' => 0,
					'class' => $eOperationSub['class'],
					'description' => $eOperationSub['description'],
				];
			}

			if($eOperationSub['financialYear']->is($eFinancialYear)) {
				// Le libellé d'un compte hors du plan est celui de l'exercice affiché, à défaut celui du comparé
				$balanceSheetDataCategory[$eOperationSub['class']]['description'] = $eOperationSub['description'];
				$balanceSheetDataCategory[$eOperationSub['class']]['currentBrut'] = $eOperationSub['amount'];
				$balanceSheetDataCategory[$eOperationSub['class']]['currentNet'] = ($balanceSheetDataCategory[$eOperationSub['class']]['currentBrut'] - $balanceSheetDataCategory[$eOperationSub['class']]['currentDepreciation']);
			} else {
				$balanceSheetDataCategory[$eOperationSub['class']]['comparisonBrut'] = $eOperationSub['amount'];
				$balanceSheetDataCategory[$eOperationSub['class']]['comparisonNet'] = ($balanceSheetDataCategory[$eOperationSub['class']]['comparisonBrut'] - $balanceSheetDataCategory[$eOperationSub['class']]['comparisonDepreciation']);
			}

		}

		if(\account\AccountLabelLib::isAmortizationOrDepreciationClass($eOperation['class'])) {
			$originClass = (int)\account\AccountLabelLib::getClassFromAmortizationOrDepreciationClass($eOperation['class']);
		} else {
			$originClass = $eOperation['class'];
		}

		if(isset($balanceSheetDataCategory[$originClass]) === FALSE) {
			$balanceSheetDataCategory[$originClass] = [
				'comparisonBrut' => 0,
				'comparisonDepreciation' => 0,
				'comparisonNet' => 0,
				'currentBrut' => 0,
				'currentDepreciation' => 0,
				'currentNet' => 0,
				'current' => 0,
				'class' => $originClass,
			];
		}

		if(\account\AccountLabelLib::isAmortizationOrDepreciationClass($eOperation['class'])) {

			// Classe à 3 chiffres
			if($eOperation['financialYear']->is($eFinancialYear)) {

				$balanceSheetDataCategory[$originClass]['currentDepreciation'] = round($balanceSheetDataCategory[$originClass]['currentDepreciation'] + abs($eOperation['amount']), 2);
				$balanceSheetDataCategory[$originClass]['currentNet'] = round($balanceSheetDataCategory[$originClass]['currentBrut'] - $balanceSheetDataCategory[$originClass]['currentDepreciation'], 2);

			} else {

				$balanceSheetDataCategory[$originClass]['comparisonDepreciation'] += abs($eOperation['amount']);
				$balanceSheetDataCategory[$originClass]['comparisonNet'] = round($balanceSheetDataCategory[$originClass]['comparisonBrut'] - $balanceSheetDataCategory[$originClass]['comparisonDepreciation'], 2);


			}

			// Classe complète (si isDetailed)
			$originClassPaded = \account\AccountLabelLib::pad($originClass);

			// Cas où ça n'est pas créé : si les amortissements ont été regroupés et qu'on a perdu les sous-comptes
			if(isset($balanceSheetDataCategory[$originClassPaded])) {

				$prefix = $eOperation['financialYear']->is($eFinancialYear) ? 'current' : 'comparison';

				$balanceSheetDataCategory[$originClassPaded][$prefix.'Depreciation'] += abs($eOperation['amount']);
				$balanceSheetDataCategory[$originClassPaded][$prefix.'Net'] = round($balanceSheetDataCategory[$originClassPaded][$prefix.'Brut'] - $balanceSheetDataCategory[$originClassPaded][$prefix.'Depreciation'], 2);
			}

		} else {

			if($eOperation['financialYear']->is($eFinancialYear)) {

				$balanceSheetDataCategory[$eOperation['class']]['currentBrut'] += $eOperation['amount'];
				$balanceSheetDataCategory[$eOperation['class']]['currentNet'] = round($balanceSheetDataCategory[$eOperation['class']]['currentBrut'] - $balanceSheetDataCategory[$eOperation['class']]['currentDepreciation'], 2);

			} else {

				$balanceSheetDataCategory[$eOperation['class']]['comparisonBrut'] += $eOperation['amount'];
				$balanceSheetDataCategory[$eOperation['class']]['comparisonNet'] = round($balanceSheetDataCategory[$eOperation['class']]['comparisonBrut'] - $balanceSheetDataCategory[$eOperation['class']]['comparisonDepreciation'], 2);
			}

		}

	}

	/**
	 * Les écritures du bilan d'ouverture se reconnaissent de deux façons, et il faut les deux.
	 *
	 * Par la date, pour un bilan d'ouverture venu d'un fichier FEC : l'import date ses à-nouveaux
	 * du premier jour de l'exercice, c'est même à cela qu'il les reconnaît (ImportLib::isANouveau),
	 * et il leur donne un hash de groupe d'import, jamais celui des à-nouveaux.
	 *
	 * Par le groupe, pour un bilan d'ouverture écrit par OpeningLib : celui-ci porte le hash des
	 * à-nouveaux, et jusqu'au 12/10/2026 il reportait sa date au lendemain de la dernière validation
	 * quand le journal était déjà figé. Ces bilans restent en base, et les filtrer sur le premier jour
	 * les rendrait vides.
	 *
	 * Le groupe porte aussi les extournes des journaux choisis à l'ouverture (OpeningLib::getReversableData()).
	 * Ce sont des mouvements du nouvel exercice et non sa position d'ouverture : leur contrepartie en
	 * charges ou en produits n'entre pas au bilan, qui se déséquilibrait de son montant. Seuls les
	 * à-nouveaux (isOpening) et le résultat de l'exercice clos, en classe 12, restent du groupe.
	 *
	 * Le journal OD_BILAN reste commun aux deux branches : les deux jambes de l'affectation du
	 * résultat portent le même dernier caractère de hash mais vivent en OD, et le bilan les exclut.
	 */
	private static function applyOpeningCondition(\journal\OperationModel $mOperation, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, bool $isOpening): \journal\OperationModel {

		if($isOpening === FALSE) {
			return $mOperation;
		}

		$dates = [$eFinancialYear['startDate']];

		if($eFinancialYearComparison->notEmpty()) {
			$dates[] = $eFinancialYearComparison['startDate'];
		}

		return $mOperation
			->or(
				fn() => $this->whereDate('IN', $dates),
				fn() => $this->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_RETAINED),
			)
			->where(new \Sql('NOT (isOpening = 0 AND hash LIKE "%'.\journal\JournalSetting::HASH_LETTER_RETAINED.'" AND accountLabel NOT LIKE "'.\account\AccountSetting::RESULT_CLASS.'%")'))
			->whereJournalCode(\journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN));

	}

	private static function getDetailData(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, bool $isOpening, \Collection $cOperationSplit): \Collection {

		return self::applyOpeningCondition(self::applyFinancialYearsCondition($eFinancialYear, $eFinancialYearComparison), $eFinancialYear, $eFinancialYearComparison, $isOpening)
			->select([
				'class' => new \Sql('accountLabel'),
				// Attention pour les classes 4 et 5, calcul ici : débit - crédit (équivalent actif)
				'amount' => new \Sql('SUM(IF(accountLabel LIKE "1%", -1, 1) * IF(type = "debit", amount, -amount))', 'float'),
				'descriptionFirst' => self::getDescriptionFirstSql(),
				'financialYear',
			])
			->where(new \Sql('accountLabel NOT LIKE "'.\account\AccountSetting::CHARGE_ACCOUNT_CLASS.'%"'))
			->where(new \Sql('accountLabel NOT LIKE "'.\account\AccountSetting::PRODUCT_ACCOUNT_CLASS.'%"'))
			->where(new \Sql('NOT ('.self::getSplitCondition().')'))
			->group(['class', 'financialYear'])
			->having('amount != 0.0')
			->getCollection()
			->map(fn(\journal\Operation $eOperation) => $eOperation['description'] = self::extractDescription($eOperation['descriptionFirst']))
			->mergeCollection(self::getSplitBalances($cOperationSplit, NULL))
			->sort(['class' => SORT_ASC]);

	}

	/**
	 * Un poste d'actif ne se compense pas avec un poste de passif (PCG art. 112-2). Un compte de tiers
	 * ou de trésorerie se solde donc par numéro de compte, et chaque solde va du côté que lui donne son
	 * sens : un 512 à découvert aux dettes même quand un autre 512 est débiteur (PCG art. 1215-51), un
	 * fournisseur débiteur à l'actif (PCG art. 1214-40). Sur les comptes collectifs de tiers, le solde se
	 * juge tiers par tiers (getThirdPartyBalances()).
	 *
	 * La TVA suit la même règle : la TVA collectée est une dette et la TVA déductible une créance, que
	 * seule l'écriture de la période solde en 4455 (PCG art. 1214-44), et aucun texte ne prévoit de les
	 * compenser au bilan (PCG art. 1011-5). Les dépréciations (49, 59) se lisent à part, avec l'actif
	 * qu'elles couvrent.
	 */
	private static function getSplitCondition(): string {

		return '(accountLabel LIKE "'.\account\AccountSetting::THIRD_PARTY_GENERAL_CLASS.'%" OR accountLabel LIKE "'.\account\AccountSetting::FINANCIAL_GENERAL_CLASS.'%")'
			.' AND accountLabel NOT LIKE "'.\account\AccountSetting::THIRD_PARTY_DEPRECIATION_CLASS.'%"'
			.' AND accountLabel NOT LIKE "'.\account\AccountSetting::FINANCIAL_DEPRECIATION_CLASS.'%"';

	}

	private static function isSplitClass(string $class): bool {

		return (
			in_array((int)mb_substr($class, 0, 1), [\account\AccountSetting::THIRD_PARTY_GENERAL_CLASS, \account\AccountSetting::FINANCIAL_GENERAL_CLASS], TRUE) and
			str_starts_with($class, (string)\account\AccountSetting::THIRD_PARTY_DEPRECIATION_CLASS) === FALSE and
			str_starts_with($class, (string)\account\AccountSetting::FINANCIAL_DEPRECIATION_CLASS) === FALSE
		);

	}

	/**
	 * Les soldes des comptes de getSplitCondition(), par numéro de compte, exercice et tiers. Les comptes
	 * collectifs de tiers ne se lisent pas par écriture mais par getThirdPartyBalances().
	 */
	private static function getSplitOperations(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, bool $isOpening, \Collection $cOperationThirdParty): \Collection {

		return self::applyOpeningCondition(self::applyFinancialYearsCondition($eFinancialYear, $eFinancialYearComparison), $eFinancialYear, $eFinancialYearComparison, $isOpening)
			->select([
				'financialYear',
				'accountLabel',
				'amount' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount))', 'float'),
				'descriptionFirst' => self::getDescriptionFirstSql(),
			])
			->where(new \Sql(self::getSplitCondition()))
			->where(new \Sql('NOT '.\journal\ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES)))
			->group(['accountLabel', 'financialYear'])
			->getCollection()
			->mergeCollection(self::getThirdPartyBalances($eFinancialYear, $eFinancialYearComparison, $isOpening, $cOperationThirdParty));

	}

	/**
	 * Les soldes de getSplitOperations(), cumulés par classe ($length chiffres, le numéro entier si NULL)
	 * et par sens : une classe peut rendre deux lignes, une débitrice et une créditrice.
	 */
	private static function getSplitBalances(\Collection $cOperationSplit, ?int $length): \Collection {

		$balances = [];

		foreach($cOperationSplit as $eOperation) {

			$amount = round($eOperation['amount'], 2);

			if($amount === 0.0) {
				continue;
			}

			$class = ($length === NULL) ? $eOperation['accountLabel'] : mb_substr($eOperation['accountLabel'], 0, $length);
			$key = $eOperation['financialYear']['id'].'-'.$class.'-'.($amount > 0 ? \journal\Operation::DEBIT : \journal\Operation::CREDIT);

			if(isset($balances[$key]) === FALSE) {
				$balances[$key] = new \journal\Operation([
					'financialYear' => $eOperation['financialYear'],
					'class' => $class,
					'amount' => 0.0,
					'descriptionFirst' => $eOperation['descriptionFirst'],
				]);
			}

			$balances[$key]['descriptionFirst'] = min($balances[$key]['descriptionFirst'], $eOperation['descriptionFirst']);
			$balances[$key]['amount'] = round($balances[$key]['amount'] + $amount, 2);

		}

		foreach($balances as $eOperation) {
			$eOperation['description'] = self::extractDescription($eOperation['descriptionFirst']);
		}

		return new \Collection(array_values($balances));

	}

	/**
	 * Les soldes des comptes fournisseurs (40) et clients (41) à la clôture de l'exercice, tels que le
	 * bilan les juge : par tiers sur les comptes collectifs (getThirdPartyBalances()), par compte
	 * ailleurs (getSplitBalances()). Chaque solde porte son tiers, vide quand il n'en a pas, et se lit
	 * débit moins crédit.
	 */
	public static function getSupplierCustomerBalances(\financialYear\FinancialYear $eFinancialYear): \Collection {

		$cOperation = self::applyFinancialYearsCondition($eFinancialYear, new \financialYear\FinancialYear())
			->select([
				'accountLabel',
				'amount' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount))', 'float'),
			])
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_CUSTOMER_CLASS.'%'),
			)
			->where(new \Sql('NOT '.\journal\ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES)))
			->group('accountLabel')
			->getCollection();

		foreach($cOperation as $eOperation) {
			$eOperation['thirdParty'] = new \thirdParty\ThirdParty();
			$eOperation['eFinancialYearLast'] = new \financialYear\FinancialYear();
		}

		return $cOperation
			->mergeCollection(self::getThirdPartyBalances($eFinancialYear, new \financialYear\FinancialYear(), FALSE))
			->find(fn(\journal\Operation $eOperation) => round($eOperation['amount'], 2) !== 0.0);

	}

	/**
	 * Les soldes des comptes collectifs de tiers (411, 401, 404), un par compte et par tiers, à la
	 * clôture de chaque exercice demandé, ou à son ouverture si $isOpening. Le sens du solde se juge
	 * tiers par tiers : deux tiers de sens opposés ne se compensent pas (PCG art. 112-2), et un
	 * fournisseur débiteur va à l'actif (PCG art. 1214-40).
	 *
	 * Un à-nouveau tenu en trésorerie se passe en une ligne par compte, sans tiers (OpeningLib) : quand
	 * un compte en porte une, chaque tiers y ouvre sur son solde de clôture de l'exercice qui précède,
	 * ce qui oblige à lire les exercices antérieurs dans l'ordre. Le même compte peut aussi porter des
	 * à-nouveaux à son nom, reportés ligne à ligne par l'engagement ou nommés par une reprise : ils font
	 * partie de ce report et ne s'y ajoutent pas, seule la ligne sans tiers fournit ce qui leur manque.
	 * Quand les à-nouveaux du compte égalent son solde de clôture et ne nomment aucun tiers inconnu de
	 * celle-ci, l'ouverture rend ainsi la clôture tiers par tiers, comme le veut le PCG art. 112-2 pour
	 * le bilan d'ouverture. Quand ils s'en écartent, dans la reprise d'un cabinet par exemple, aucun
	 * texte ne dit à quel tiers l'écart revient : il reste un solde sans tiers. Une écriture sans tiers
	 * hors à-nouveau fait de même.
	 *
	 * Chaque solde porte aussi l'exercice où il a bougé pour la dernière fois (eFinancialYearLast) : sa
	 * dernière écriture hors à-nouveau, à défaut l'exercice où un à-nouveau par tiers l'a fait entrer.
	 */
	private static function getThirdPartyBalances(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, bool $isOpening, \Collection $cOperationThirdParty = new \Collection()): \Collection {

		$targets = [$eFinancialYear['id']];
		$eFinancialYearLatest = $eFinancialYear;

		if($eFinancialYearComparison->notEmpty()) {
			$targets[] = $eFinancialYearComparison['id'];
			if($eFinancialYearComparison['startDate'] > $eFinancialYear['startDate']) {
				$eFinancialYearLatest = $eFinancialYearComparison;
			}
		}

		$cFinancialYear = \financialYear\FinancialYearLib::getAllUntil($eFinancialYearLatest);

		// Les écritures lues pour un exercice plus récent portent celles de tous les exercices jugés ici
		if($cOperationThirdParty->empty()) {
			$cOperationThirdParty = self::getThirdPartyOperations($cFinancialYear->last());
		}

		$operations = [];
		$descriptions = [];

		foreach($cOperationThirdParty as $eOperation) {
			$operations[$eOperation['financialYear']['id']][] = $eOperation;
			$descriptions[$eOperation['financialYear']['id']][$eOperation['accountLabel']] = min($descriptions[$eOperation['financialYear']['id']][$eOperation['accountLabel']] ?? $eOperation['descriptionFirst'], $eOperation['descriptionFirst']);
		}

		$cOperationBalance = new \Collection();
		$carried = [];
		$moved = [];

		foreach($cFinancialYear as $eFinancialYearRead) {

			$balances = [];
			$openingWithoutThirdParty = [];

			foreach($operations[$eFinancialYearRead['id']] ?? [] as $eOperation) {

				if($eOperation['isOpening'] === FALSE) {
					continue;
				}

				if($eOperation['thirdParty']->empty()) {
					$openingWithoutThirdParty[$eOperation['accountLabel']] = ($openingWithoutThirdParty[$eOperation['accountLabel']] ?? 0.0) + $eOperation['amount'];
				} else {
					$balances[$eOperation['accountLabel']][$eOperation['thirdParty']['id']] = ($balances[$eOperation['accountLabel']][$eOperation['thirdParty']['id']] ?? 0.0) + $eOperation['amount'];
					// Un à-nouveau par tiers date l'entrée du solde, pas un mouvement : l'engagement reporte
					// chaque année les écritures ouvertes avec leur tiers (OpeningLib::applyThirdPartyDetail())
					$moved[$eOperation['accountLabel']][$eOperation['thirdParty']['id']] ??= $eFinancialYearRead;
				}

			}

			foreach($openingWithoutThirdParty as $accountLabel => $amount) {

				$amountTaken = 0.0;

				foreach($carried[$accountLabel] ?? [] as $thirdParty => $amountCarried) {

					// La part sans tiers du report n'est pas un tiers : la ligne sans tiers de l'ouverture la reconduit
					if($thirdParty === '') {
						continue;
					}

					// Un tiers que l'à-nouveau nomme déjà n'en reçoit que ce qui manque à son report
					$amountTaken += $amountCarried - ($balances[$accountLabel][$thirdParty] ?? 0.0);
					$balances[$accountLabel][$thirdParty] = $amountCarried;

				}

				$balances[$accountLabel][''] = $amount - $amountTaken;

			}

			if($isOpening and in_array($eFinancialYearRead['id'], $targets)) {
				self::appendThirdPartyBalances($cOperationBalance, $eFinancialYearRead, $balances, $moved, $descriptions[$eFinancialYearRead['id']] ?? []);
			}

			foreach($operations[$eFinancialYearRead['id']] ?? [] as $eOperation) {

				if($eOperation['isOpening']) {
					continue;
				}

				$thirdParty = $eOperation['thirdParty']->empty() ? '' : $eOperation['thirdParty']['id'];
				$balances[$eOperation['accountLabel']][$thirdParty] = ($balances[$eOperation['accountLabel']][$thirdParty] ?? 0.0) + $eOperation['amount'];
				$moved[$eOperation['accountLabel']][$thirdParty] = $eFinancialYearRead;

			}

			if($isOpening === FALSE and in_array($eFinancialYearRead['id'], $targets)) {
				self::appendThirdPartyBalances($cOperationBalance, $eFinancialYearRead, $balances, $moved, $descriptions[$eFinancialYearRead['id']] ?? []);
			}

			$carried = $balances;

		}

		return $cOperationBalance;

	}

	/**
	 * Les écritures des comptes collectifs de tiers, par exercice, compte, tiers et à-nouveau, de tous les
	 * exercices jusqu'à celui-ci : getThirdPartyBalances() les lit dans l'ordre pour reporter les soldes.
	 * Qui juge plusieurs bilans de clôture les lit une fois, pour le plus récent, et les leur passe.
	 */
	public static function getThirdPartyOperations(\financialYear\FinancialYear $eFinancialYear): \Collection {

		return \journal\Operation::model()
			->select([
				'financialYear',
				'accountLabel',
				'thirdParty',
				'isOpening',
				'amount' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount))', 'float'),
				'descriptionFirst' => self::getDescriptionFirstSql(),
			])
			->where(new \Sql(\journal\ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES)))
			->whereFinancialYear('IN', \financialYear\FinancialYearLib::getAllUntil($eFinancialYear))
			->group(['financialYear', 'accountLabel', 'thirdParty', 'isOpening'])
			->getCollection();

	}

	/**
	 * Le libellé d'un compte que le plan ne nomme pas est celui que l'écran montrait : sa ligne
	 * d'à-nouveau, à défaut sa première écriture par date puis par identifiant. Chaque groupe rend sa
	 * première ligne précédée de sa clé d'ordre, si bien que min() départage aussi en PHP les groupes
	 * d'un même compte (tiers, à-nouveau), et extractDescription() retire la clé.
	 */
	private static function getDescriptionFirstSql(): \Sql {

		return new \Sql('MIN(CONCAT(IF(isOpening, 0, 1), date, LPAD(id, 10, "0"), description))');

	}

	private static function extractDescription(?string $descriptionFirst): ?string {

		// La clé d'ordre : un chiffre pour l'à-nouveau, la date sur 10 caractères, l'identifiant sur 10
		return ($descriptionFirst === NULL) ? NULL : substr($descriptionFirst, 21);

	}

	private static function appendThirdPartyBalances(\Collection $cOperationBalance, \financialYear\FinancialYear $eFinancialYear, array $balances, array $moved, array $descriptions): void {

		foreach($balances as $accountLabel => $amounts) {

			foreach($amounts as $thirdParty => $amount) {

				$cOperationBalance->append(new \journal\Operation([
					'financialYear' => $eFinancialYear,
					'accountLabel' => (string)$accountLabel,
					'thirdParty' => ($thirdParty === '') ? new \thirdParty\ThirdParty() : new \thirdParty\ThirdParty(['id' => $thirdParty]),
					'amount' => $amount,
					'descriptionFirst' => $descriptions[$accountLabel] ?? NULL,
					// Un solde sans mouvement ni à-nouveau à son nom : la part sans tiers d'un à-nouveau par compte
					'eFinancialYearLast' => $moved[$accountLabel][$thirdParty] ?? new \financialYear\FinancialYear(),
				]));

			}

		}

	}

	// Une écriture appartient à l'exercice qui la porte, même datée hors de ses bornes
	private static function applyFinancialYearsCondition(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison): \journal\OperationModel {

		if($eFinancialYearComparison->empty()) {
			return \journal\Operation::model()->whereFinancialYear($eFinancialYear);
		} else {
			return \journal\Operation::model()->whereFinancialYear('IN', [$eFinancialYear['id'], $eFinancialYearComparison['id']]);
		}

	}

}
