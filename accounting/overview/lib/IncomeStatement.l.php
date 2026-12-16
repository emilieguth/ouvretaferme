<?php
namespace overview;

/**
 * Traitements relatifs au Compte de Résultat
 */
Class IncomeStatementLib {

	const VIEW_BASIC = 'basic';
	const VIEW_DETAILED = 'detailed';

	/**
	 * L'exercice comparé porte-t-il quelque chose ?
	 *
	 * Même question que pour le bilan : un exercice précédent existe en base sans
	 * forcément porter une écriture, et une colonne vide sur toute la hauteur du
	 * document ne dit rien de plus que son absence.
	 */
	public static function hasComparison(array $resultData): bool {

		foreach(['expenses', 'incomes'] as $side) {

			foreach(['operating', 'financial', 'exceptional'] as $type) {

				foreach($resultData[$side][$type] ?? [] as $line) {

					if((int)round($line['comparison'] ?? 0) !== 0) {
						return TRUE;
					}

				}

			}

		}

		return FALSE;

	}

	/**
	 * L'exercice comparé du compte de résultat, vide quand il ne porte aucun montant : même règle que sur le bilan,
	 * pas de colonne pour un exercice qui n'apprend rien.
	 */
	public static function getComparison(array $resultData, \financialYear\FinancialYear $eFinancialYearComparison): \financialYear\FinancialYear {

		if($eFinancialYearComparison->notEmpty() and self::hasComparison($resultData) === FALSE) {
			return new \financialYear\FinancialYear();
		}

		return $eFinancialYearComparison;

	}

	/**
	 * Les classes à lire dans le plan de comptes pour nommer les lignes du compte de résultat : chaque compte à trois
	 * chiffres et son compte à deux chiffres. Rien sans ligne.
	 */
	public static function getAccountClasses(array $resultData): array {

		if(count($resultData) === 0) {
			return [];
		}

		$threeNumbersClasses = [];

		foreach(['expenses', 'incomes'] as $side) {
			foreach(['operating', 'financial', 'exceptional'] as $type) {
				$threeNumbersClasses = array_merge($threeNumbersClasses, array_map(fn($line) => (int)$line['class'], $resultData[$side][$type]));
			}
		}

		$twoNumbersClasses = array_map(fn($class) => (int)substr($class, 0, 2), $threeNumbersClasses);

		return array_unique(array_merge($threeNumbersClasses, $twoNumbersClasses));

	}

	public static function getResultOperationsByFinancialYear(\financialYear\FinancialYear $eFinancialYear, bool $isDetailed, \financialYear\FinancialYear $eFinancialYearComparison): array {

		// Une écriture appartient à l'exercice qui la porte, même datée hors de ses bornes
		if($eFinancialYearComparison->empty()) {
			\journal\Operation::model()->whereFinancialYear($eFinancialYear);
		} else {
			\journal\Operation::model()->whereFinancialYear('IN', [$eFinancialYear['id'], $eFinancialYearComparison['id']]);
		}

		$cOperation = \journal\Operation::model()
			->select([
				'financialYear',
				'class' => new \Sql('SUBSTRING(accountLabel, 1, 3)', 'int'),
				'amount' => new \Sql('SUM(IF(accountLabel LIKE "'.\account\AccountSetting::CHARGE_ACCOUNT_CLASS.'%", 1, -1) * IF(type = "debit", amount, -amount))')
			])
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::CHARGE_ACCOUNT_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_ACCOUNT_CLASS.'%'),
			)
			->group(['class', 'financialYear'])
			->sort(['class' => SORT_ASC])
			->getCollection();

		// Dotation aux amortissements théorique non encore écriturée (exercice ouvert) : on l'ajoute
		// en charge simulée (compte 681) pour que le compte de résultat reflète la même dépréciation
		// que l'actif du bilan. Vaut 0 sur un exercice clos.
		$theoretical = \asset\AssetLib::getUnbookedAmortization($eFinancialYear);
		$theoreticalComparison = $eFinancialYearComparison->notEmpty() ? \asset\AssetLib::getUnbookedAmortization($eFinancialYearComparison) : 0.0;

		if($cOperation->empty() and $theoretical === 0.0 and $theoreticalComparison === 0.0) {
			return [];
		}

		$expenses = [];
		$incomes = [];

		foreach($cOperation as $eOperation) {

			$isExpense = \account\AccountLabelLib::isChargeClass($eOperation['class']);
			$isIncome = \account\AccountLabelLib::isProductClass($eOperation['class']);

			if($isExpense) {
				self::affectResultData($expenses, $eFinancialYear, $eOperation);
			}
			if($isIncome) {
				self::affectResultData($incomes, $eFinancialYear, $eOperation);
			}

		}

		if($theoretical !== 0.0 or $theoreticalComparison !== 0.0) {

			$classAmortization = \account\AccountSetting::CHARGE_AMORTIZATION_OPERATING_ACCOUNT_CLASS; // 681

			if(isset($expenses[$classAmortization]) === FALSE) {
				$expenses[$classAmortization] = ['comparison' => 0, 'current' => 0, 'class' => $classAmortization];
			}

			$expenses[$classAmortization]['current'] += $theoretical;
			$expenses[$classAmortization]['comparison'] += $theoreticalComparison;

			ksort($expenses); // l'agrégation par classe suppose l'ordre croissant (rompu par l'injection)
		}

		$resultData = [
			'expenses' => ['operating' => [], 'financial' => [], 'exceptional' => []],
			'incomes' => ['operating' => [], 'financial' => [], 'exceptional' => []],
		];

		$currentSum = [
			'comparison' => 0,
			'current' => 0,
			'class' => NULL,
			'isSummary' => TRUE,
		];
		$currentSumClass = NULL;

		foreach(array_merge($expenses, $incomes) as $data) {

			if($currentSumClass === NULL) {
				$currentSum['class'] = (int)mb_substr((string)$data['class'], 0, 2);
			}

			if($isDetailed and $currentSumClass !== NULL and $currentSumClass !== (int)mb_substr((string)$data['class'], 0, 2)) {

				list($type, $category) = self::getTypeAndCategory($currentSumClass);
				$resultData[$type][$category][] = $currentSum;

				$currentSum = [
					'comparison' => 0,
					'current' => 0,
					'class' => (int)mb_substr((string)$data['class'], 0, 2),
					'isSummary' => TRUE,
				];

			}

			list($type, $category) = self::getTypeAndCategory($data['class']);
			$resultData[$type][$category][] = $data;
			$currentSum['comparison'] += $data['comparison'];
			$currentSum['current'] += $data['current'];

			$currentSumClass = (int)mb_substr((string)$data['class'], 0, 2);

		}

		if($isDetailed) {
			list($type, $category) = self::getTypeAndCategory($currentSumClass);
			$resultData[$type][$category][] = $currentSum;
		}

		return $resultData;

	}

	private static function getTypeAndCategory(int $class): array {

		switch((int)mb_substr((string)$class, 0, 3)) {

			case \account\AccountSetting::CHARGE_AMORTIZATION_OPERATING_ACCOUNT_CLASS:
				return ['expenses', 'operating'];

			case \account\AccountSetting::CHARGE_AMORTIZATION_FINANCIAL_ACCOUNT_CLASS:
				return ['expenses', 'financial'];

			case \account\AccountSetting::CHARGE_AMORTIZATION_EXCEPTIONAL_ACCOUNT_CLASS:
				return ['expenses', 'exceptional'];

			case \account\AccountSetting::PRODUCT_AMORTIZATION_OPERATING_ACCOUNT_CLASS:
				return ['incomes', 'operating'];

			case \account\AccountSetting::PRODUCT_AMORTIZATION_FINANCIAL_ACCOUNT_CLASS:
				return ['incomes', 'financial'];

			case \account\AccountSetting::PRODUCT_AMORTIZATION_EXCEPTIONAL_ACCOUNT_CLASS:
				return ['incomes', 'exceptional'];

		}
		switch((int)mb_substr((string)$class, 0, 2)) {

			case \account\AccountSetting::CHARGE_FINANCIAL_ACCOUNT_CLASS:
				return ['expenses', 'financial'];

			case \account\AccountSetting::CHARGE_EXCEPTIONAL_ACCOUNT_CLASS:
				return ['expenses', 'exceptional'];

			case \account\AccountSetting::PRODUCT_FINANCIAL_ACCOUNT_CLASS:
				return ['incomes', 'financial'];

			case \account\AccountSetting::PRODUCT_EXCEPTIONAL_ACCOUNT_CLASS:
				return ['incomes', 'exceptional'];

			default:
				if(\account\AccountLabelLib::isChargeClass($class)) {
					return ['expenses', 'operating'];
				} else {
					return ['incomes', 'operating'];
				}

		}

	}

	private static function affectResultData(array &$array, \financialYear\FinancialYear $eFinancialYear, \journal\Operation $eOperation) {
		if(isset($array[$eOperation['class']]) === FALSE) {
			$array[$eOperation['class']] = ['comparison' => 0, 'current' => 0, 'class' => $eOperation['class']];
		}
		if($eOperation['financialYear']->is($eFinancialYear)) {
			$array[$eOperation['class']]['current'] = $eOperation['amount'];
		} else {
			$array[$eOperation['class']]['comparison'] = $eOperation['amount'];
		}

	}

	public static function computeResult(\financialYear\FinancialYear $eFinancialYear): float {

		if($eFinancialYear->empty()) {
			return 0.0;
		}

		$operations = \journal\Operation::model()
			->select([
				'class' => new \Sql('SUBSTRING(accountLabel, 1, 1)', 'int'),
				'amount' => new \Sql('SUM(IF(accountLabel LIKE "'.\account\AccountSetting::CHARGE_ACCOUNT_CLASS.'%", 1, -1) * IF(type = "debit", amount, -amount))')
			])
			->whereFinancialYear($eFinancialYear)
			->or(
				fn() => $this->where(new \Sql('accountLabel LIKE "'.\account\AccountSetting::CHARGE_ACCOUNT_CLASS.'%"')),
				fn() => $this->where(new \Sql('accountLabel LIKE "'.\account\AccountSetting::PRODUCT_ACCOUNT_CLASS.'%"')),
			)
			->group('class')
			->getCollection(NULL, NULL, 'class');

		return round(
			($operations[\account\AccountSetting::PRODUCT_ACCOUNT_CLASS]['amount'] ?? 0)
			- ($operations[\account\AccountSetting::CHARGE_ACCOUNT_CLASS]['amount'] ?? 0)
			// Dotation aux amortissements théorique non encore écriturée (exercice ouvert) : charge
			// simulée, pour que le résultat reflète la même dépréciation que l'actif du bilan.
			- \asset\AssetLib::getUnbookedAmortization($eFinancialYear),
			2);

	}
}
