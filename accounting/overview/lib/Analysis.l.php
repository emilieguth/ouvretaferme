<?php
namespace overview;

/**
 * Données de l'onglet Analyse de la section Gestion : indicateurs et séries mensuelles d'un
 * exercice, comparables à un autre exercice.
 *
 * À ne pas confondre avec AnalyzeLib, qui porte les onglets de la page « Synthèse ».
 */
class AnalysisLib {

	const TAB_RESULT = 'resultat';
	const TAB_TREASURY = 'tresorerie';
	const TAB_VAT = 'tva';
	const TAB_ASSETS = 'patrimoine';
	const TAB_TOWN = '3d';

	const METRIC_TURNOVER = 'turnover';
	const METRIC_EBE = 'ebe';
	const METRIC_RESULT = 'result';
	const METRIC_TREASURY = 'treasury';

	// Disponibilités : banque, caisse et régies d'avance. 52 (instruments de trésorerie) et
	// 58 (virements internes, qui se neutralisent) restent dehors.
	const TREASURY_ACCOUNTS = ['51', '53', '54'];

	/**
	 * Les onglets réellement consultables pour cet exercice. Un onglet qui n'aurait rien à
	 * montrer dans le mode comptable en cours n'est pas affiché plutôt que vide.
	 */
	public static function getTabs(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearScene): array {

		if($eFinancialYear->empty()) {
			return [];
		}

		$tabs = [self::TAB_RESULT];

		if(self::hasTreasury($eFinancialYear)) {
			$tabs[] = self::TAB_TREASURY;
		}

		if($eStructure->conf()['hasVat']) {
			$tabs[] = self::TAB_VAT;
		}

		// Le livre des recettes n'a ni comptes d'immobilisation ni comptes d'emprunt
		if(self::hasTreasury($eFinancialYear)) {
			$tabs[] = self::TAB_ASSETS;
		}

		// Le bourg a sa propre page (`\town\TownUi::urlTab()`), qui ouvre `$eFinancialYearScene` : l'exercice regardé s'il a
		// un bourg à bâtir, sinon le dernier qui en a un (`\town\TownLib::getSceneFinancialYear()`). Sans lui, l'onglet mènerait
		// à une annonce ou à un bourg vide
		if($eFinancialYearScene->notEmpty()) {
			$tabs[] = self::TAB_TOWN;
		}

		return $tabs;

	}

	/**
	 * Le livre des recettes ne tient que des comptes 6, 7 et de TVA : ni trésorerie, ni tiers,
	 * ni immobilisations.
	 */
	public static function hasTreasury(\financialYear\FinancialYear $eFinancialYear): bool {
		return ($eFinancialYear->isCashReceipts() === FALSE);
	}

	/**
	 * Les quelques chiffres qui ouvrent la page, chacun avec son équivalent sur l'exercice comparé.
	 * La trésorerie n'y figure que lorsqu'elle est tenue.
	 */
	public static function getMetrics(array $values, array $valuesComparison, ?float $treasury, ?float $treasuryComparison): array {

		$amounts = [
			self::METRIC_TURNOVER => (float)($values[SigLib::CHIFFRE_AFFAIRES] ?? 0),
			self::METRIC_EBE => (float)($values[SigLib::EBE] ?? 0),
			self::METRIC_RESULT => (float)($values[SigLib::RESULTAT_NET] ?? 0),
		];

		$comparisons = [];

		if($valuesComparison) {
			$comparisons = [
				self::METRIC_TURNOVER => (float)($valuesComparison[SigLib::CHIFFRE_AFFAIRES] ?? 0),
				self::METRIC_EBE => (float)($valuesComparison[SigLib::EBE] ?? 0),
				self::METRIC_RESULT => (float)($valuesComparison[SigLib::RESULTAT_NET] ?? 0),
			];
		}

		if($treasury !== NULL) {

			$amounts[self::METRIC_TREASURY] = $treasury;

			if($treasuryComparison !== NULL) {
				$comparisons[self::METRIC_TREASURY] = $treasuryComparison;
			}

		}

		$metrics = [];

		foreach($amounts as $metric => $amount) {

			$comparison = $comparisons[$metric] ?? NULL;

			$metrics[$metric] = [
				'amount' => round($amount),
				'comparison' => ($comparison === NULL) ? NULL : round($comparison),
				'percent' => self::getVariationPercent($amount, $comparison),
			];

		}

		return $metrics;

	}

	/**
	 * Variation en pourcentage d'un exercice à l'autre, NULL dès qu'elle n'apprend rien : base
	 * nulle, changement de signe, ou écart si grand qu'il n'est plus significatif.
	 */
	private static function getVariationPercent(float $amount, ?float $comparison): ?float {

		if($comparison === NULL or round($comparison, 2) == 0) {
			return NULL;
		}

		if(($amount > 0 and $comparison < 0) or ($amount < 0 and $comparison > 0)) {
			return NULL;
		}

		$percent = round((($amount - $comparison) / abs($comparison)) * 100);

		return (abs($percent) > 999) ? NULL : $percent;

	}

	private static function getSignedAmountSql(string $type): string {
		return 'IF(type = "'.$type.'", amount, -1 * amount)';
	}

	/**
	 * Solde des comptes de disponibilités à la clôture. Les écritures d'à-nouveau sont datées du
	 * premier jour de l'exercice : la somme sur la période porte donc déjà le report d'ouverture.
	 */
	public static function getTreasury(\financialYear\FinancialYear $eFinancialYear): float {

		$conditions = array_map(
			fn($account) => 'accountLabel LIKE "'.$account.'%"',
			self::TREASURY_ACCOUNTS
		);

		$eOperation = \journal\Operation::model()
			->select([
				'balance' => new \Sql('SUM('.self::getSignedAmountSql(\journal\Operation::DEBIT).')', 'float'),
			])
			->where(new \Sql('('.join(' OR ', $conditions).')'))
			->whereFinancialYear($eFinancialYear)
			->get();

		return (float)($eOperation['balance'] ?? 0);

	}

	/**
	 * Une classe de comptes ventilée par poste à deux chiffres — 6 pour les charges, 7 pour les
	 * produits — du plus gros au plus petit. C'est la lecture « où part l'argent » que le compte
	 * de résultat, ordonné par le plan comptable, ne donne pas.
	 */
	public static function getAccountBreakdown(\financialYear\FinancialYear $eFinancialYear, string $class): array {

		$type = ($class === '6') ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;

		$account = new \Sql('LEFT(accountLabel, 2)', 'string');

		$cOperation = \journal\Operation::model()
			->select([
				'account' => $account,
				'amount' => new \Sql('SUM('.self::getSignedAmountSql($type).')', 'float'),
			])
			->where(new \Sql('accountLabel LIKE "'.$class.'%"'))
			->whereFinancialYear($eFinancialYear)
			->group($account)
			->getCollection();

		$breakdown = [];

		foreach($cOperation as $eOperation) {

			$amount = round((float)$eOperation['amount'], 2);

			// Un poste qui se solde à zéro sur l'exercice n'apprend rien
			if($amount != 0) {
				$breakdown[$eOperation['account']] = $amount;
			}

		}

		arsort($breakdown);

		return $breakdown;

	}

	/**
	 * Le solde de chaque compte de trésorerie, mois par mois. Une exploitation a couramment
	 * plusieurs comptes — courant, livret, caisse — et le total seul ne dit pas lequel est à sec.
	 *
	 * Le compte est identifié par son numéro sans les zéros de remplissage (`51210000` → `5121`),
	 * comme le fait déjà la balance.
	 */
	public static function getTreasuryByAccount(\financialYear\FinancialYear $eFinancialYear): array {

		$conditions = array_map(
			fn($account) => 'accountLabel LIKE "'.$account.'%"',
			self::TREASURY_ACCOUNTS
		);

		$account = new \Sql('TRIM(TRAILING "0" FROM accountLabel)', 'string');
		$period = new \Sql('DATE_FORMAT(date, "%Y-%m")', 'string');

		$cOperation = \journal\Operation::model()
			->select([
				'account' => $account,
				'period' => $period,
				'amount' => new \Sql('SUM('.self::getSignedAmountSql(\journal\Operation::DEBIT).')', 'float'),
			])
			->where(new \Sql('('.join(' OR ', $conditions).')'))
			->whereFinancialYear($eFinancialYear)
			// Deux appels à group() ne s'additionnent pas, le second écrase le premier
			->group([$account, $period])
			->getCollection();

		$byAccount = [];

		foreach($cOperation as $eOperation) {
			$byAccount[$eOperation['account']][$eOperation['period']] = round((float)$eOperation['amount'], 2);
		}

		$periods = self::getPeriods($eFinancialYear);
		$accounts = [];

		foreach($byAccount as $accountLabel => $amounts) {

			$balance = 0;
			$months = [];

			foreach($periods as $period) {
				$balance += $amounts[$period] ?? 0;
				$months[] = round($balance, 2);
			}

			$accounts[$accountLabel] = [
				'balance' => round($balance, 2),
				'months' => $months,
			];

		}

		uasort($accounts, fn($a, $b) => $b['balance'] <=> $a['balance']);

		return $accounts;

	}

	/**
	 * Le mouvement de trésorerie mois par mois : ce qui entre, ce qui sort, et le solde à la fin
	 * de chaque mois. Les à-nouveau étant datés du premier jour, le solde part du report.
	 */
	public static function getMonthlyTreasury(\financialYear\FinancialYear $eFinancialYear): array {

		$conditions = array_map(
			fn($account) => 'accountLabel LIKE "'.$account.'%"',
			self::TREASURY_ACCOUNTS
		);

		$period = new \Sql('DATE_FORMAT(date, "%Y-%m")', 'string');

		$cOperation = \journal\Operation::model()
			->select([
				'period' => $period,
				'in' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, 0))', 'float'),
				'out' => new \Sql('SUM(IF(type = "'.\journal\Operation::CREDIT.'", amount, 0))', 'float'),
			])
			->where(new \Sql('('.join(' OR ', $conditions).')'))
			->whereFinancialYear($eFinancialYear)
			->group($period)
			->getCollection();

		$byPeriod = [];

		foreach($cOperation as $eOperation) {
			$byPeriod[$eOperation['period']] = [
				'in' => round((float)$eOperation['in'], 2),
				'out' => round((float)$eOperation['out'], 2),
			];
		}

		$months = [];
		$balance = 0;

		foreach(self::getPeriods($eFinancialYear) as $period) {

			$in = $byPeriod[$period]['in'] ?? 0;
			$out = $byPeriod[$period]['out'] ?? 0;
			$balance += $in - $out;

			$months[] = [
				'period' => $period,
				'in' => $in,
				'out' => $out,
				'balance' => round($balance, 2),
			];

		}

		return $months;

	}

	/**
	 * Le patrimoine par poste d'immobilisation : ce qu'il a coûté, ce qui en est déjà amorti, ce
	 * qu'il vaut encore. Lu dans les écritures et non dans le registre des fiches, pour rester
	 * cohérent avec le bilan — les deux peuvent diverger (cf. AssetLib::getBrutDiscrepancies()).
	 */
	public static function getAssets(\financialYear\FinancialYear $eFinancialYear): array {

		$assets = [];

		// Trois chiffres et non deux, contrairement aux charges et produits : « Immobilisations
		// corporelles » ne dit rien, alors que Terrains, Constructions, Installations techniques
		// et Plantations pérennes se lisent tout seuls. Le plan reste assez court pour un anneau.
		$account = new \Sql('LEFT(accountLabel, 3)', 'string');

		$cOperation = \journal\Operation::model()
			->select([
				'account' => $account,
				'amount' => new \Sql('SUM('.self::getSignedAmountSql(\journal\Operation::DEBIT).')', 'float'),
			])
			->where(new \Sql('accountLabel LIKE "2%" AND accountLabel NOT LIKE "28%" AND accountLabel NOT LIKE "29%"'))
			->whereFinancialYear($eFinancialYear)
			->group($account)
			->getCollection();

		foreach($cOperation as $eOperation) {
			$assets[$eOperation['account']] = ['gross' => round((float)$eOperation['amount'], 2), 'depreciation' => 0];
		}

		// Un compte d'amortissement reprend le poste qu'il amortit après son préfixe 28 :
		// 2815 amortit 215, 2846 amortit 246
		$account = new \Sql('CONCAT("2", SUBSTRING(accountLabel, 3, 2))', 'string');

		$cOperation = \journal\Operation::model()
			->select([
				'account' => $account,
				'amount' => new \Sql('SUM('.self::getSignedAmountSql(\journal\Operation::CREDIT).')', 'float'),
			])
			->where(new \Sql('accountLabel LIKE "28%"'))
			->whereFinancialYear($eFinancialYear)
			->group($account)
			->getCollection();

		foreach($cOperation as $eOperation) {
			$assets[$eOperation['account']]['gross'] ??= 0;
			$assets[$eOperation['account']]['depreciation'] = round((float)$eOperation['amount'], 2);
		}

		foreach($assets as $account => $values) {

			// Un poste soldé à zéro des deux côtés a été cédé, il n'a plus rien à dire
			if($values['gross'] == 0 and $values['depreciation'] == 0) {
				unset($assets[$account]);
				continue;
			}

			$assets[$account]['net'] = round($values['gross'] - $values['depreciation'], 2);

		}

		uasort($assets, fn($a, $b) => $b['net'] <=> $a['net']);

		return $assets;

	}

	/**
	 * Capital restant dû sur les emprunts : le solde créditeur des comptes 16.
	 */
	public static function getLoans(\financialYear\FinancialYear $eFinancialYear): float {

		$eOperation = \journal\Operation::model()
			->select([
				'amount' => new \Sql('SUM('.self::getSignedAmountSql(\journal\Operation::CREDIT).')', 'float'),
			])
			->where(new \Sql('accountLabel LIKE "'.\account\AccountSetting::LOANS_CLASS.'%"'))
			->whereFinancialYear($eFinancialYear)
			->get();

		return round((float)($eOperation['amount'] ?? 0), 2);

	}

	/**
	 * La TVA collectée et déductible mois par mois, et le solde qui en découle : positif, c'est
	 * ce qu'il reste à décaisser ; négatif, c'est un crédit de TVA.
	 *
	 * Les comptes sont lus par préfixe (4457 et 4456) et non par compte exact, pour embarquer la
	 * TVA sur immobilisations et l'intracommunautaire.
	 */
	public static function getMonthlyVat(\financialYear\FinancialYear $eFinancialYear): array {

		$period = new \Sql('DATE_FORMAT(date, "%Y-%m")', 'string');

		$cOperation = \journal\Operation::model()
			->select([
				'period' => $period,
				'collected' => new \Sql('SUM(IF(accountLabel LIKE "'.\account\AccountSetting::VAT_SELL_CLASS_PREFIX.'%", '.self::getSignedAmountSql(\journal\Operation::CREDIT).', 0))', 'float'),
				'deductible' => new \Sql('SUM(IF(accountLabel LIKE "'.\account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%", '.self::getSignedAmountSql(\journal\Operation::DEBIT).', 0))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->group($period)
			->getCollection();

		$byPeriod = [];

		foreach($cOperation as $eOperation) {
			$byPeriod[$eOperation['period']] = [
				'collected' => round((float)$eOperation['collected'], 2),
				'deductible' => round((float)$eOperation['deductible'], 2),
			];
		}

		$months = [];

		foreach(self::getPeriods($eFinancialYear) as $period) {

			$collected = $byPeriod[$period]['collected'] ?? 0;
			$deductible = $byPeriod[$period]['deductible'] ?? 0;

			$months[] = [
				'period' => $period,
				'collected' => $collected,
				'deductible' => $deductible,
				'balance' => round($collected - $deductible, 2),
			];

		}

		return $months;

	}

	/**
	 * Les mois de l'exercice, en s'arrêtant au mois courant s'il n'est pas terminé : au-delà les
	 * séries seraient plates jusqu'à la clôture.
	 */
	public static function getPeriods(\financialYear\FinancialYear $eFinancialYear): array {

		$period = mb_substr($eFinancialYear['startDate'], 0, 7);
		$lastPeriod = max($period, min(mb_substr($eFinancialYear['endDate'], 0, 7), \Clock::month()));

		$periods = [];

		while($period <= $lastPeriod) {
			$periods[] = $period;
			$period = date('Y-m', strtotime($period.'-01 + 1 MONTH'));
		}

		return $periods;

	}

	/**
	 * Produits et charges mois par mois, et le résultat cumulé depuis l'ouverture.
	 *
	 * Un exercice ne commence pas forcément en janvier : les mois sont énumérés à partir de sa
	 * date de début, et ceux sans écriture sont conservés à zéro pour que la courbe reste continue.
	 * Un exercice en cours s'arrête au mois courant, faute de quoi la courbe du résultat cumulé
	 * se prolongerait à plat jusqu'à la clôture.
	 *
	 * Au livre des recettes, recettes et dépenses sont celles du livre, comme la carte qui les totalise au-dessus
	 * des graphiques (`\journal\CashReceiptsBookLib::getSynthesis()`). La somme des mois égale la carte, sauf sur un
	 * exercice en cours qui porte des lignes datées après le mois courant : la carte les compte, les mois s'arrêtent avant.
	 *
	 * Une écriture rattachée à l'exercice mais datée après sa clôture n'entre dans aucun mois, ici comme à la trésorerie
	 * et à la TVA mois par mois : elle compte au compte de résultat, que la courbe ne rejoint alors pas.
	 */
	public static function getMonthlyResult(\financialYear\FinancialYear $eFinancialYear): array {

		if($eFinancialYear->isCashReceipts()) {

			$synthesis = \journal\CashReceiptsBookLib::getSynthesis(
				$eFinancialYear['startDate'],
				$eFinancialYear['endDate'],
				new \Collection([$eFinancialYear['id'] => $eFinancialYear])
			);

			return self::getMonthlyResultFromBook($eFinancialYear, $synthesis['monthly']);

		}

		$period = new \Sql('DATE_FORMAT(date, "%Y-%m")', 'string');

		$cOperation = \journal\Operation::model()
			->select([
				'period' => $period,
				'income' => new \Sql('SUM(IF(accountLabel LIKE "7%", '.self::getSignedAmountSql(\journal\Operation::CREDIT).', 0))', 'float'),
				'expense' => new \Sql('SUM(IF(accountLabel LIKE "6%", '.self::getSignedAmountSql(\journal\Operation::DEBIT).', 0))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->group($period)
			->getCollection();

		$incomeByPeriod = [];
		$expenseByPeriod = [];

		foreach($cOperation as $eOperation) {
			$incomeByPeriod[$eOperation['period']] = round((float)$eOperation['income'], 2);
			$expenseByPeriod[$eOperation['period']] = round((float)$eOperation['expense'], 2);
		}

		return self::getCumulatedResult($eFinancialYear, $incomeByPeriod, $expenseByPeriod);

	}

	/**
	 * `getMonthlyResult()` d'un exercice au livre des recettes, sur les mois d'une lecture du livre déjà faite par
	 * `\journal\CashReceiptsBookLib::getSynthesis()` : la Synthèse en tire aussi sa carte, et ne lit le livre qu'une fois.
	 *
	 * @param array<string, array{income: float, expense: float}> $monthly
	 */
	public static function getMonthlyResultFromBook(\financialYear\FinancialYear $eFinancialYear, array $monthly): array {

		// array_map() et non array_column(), qui perdrait la clé du mois
		return self::getCumulatedResult(
			$eFinancialYear,
			array_map(fn(array $month) => $month['income'], $monthly),
			array_map(fn(array $month) => $month['expense'], $monthly)
		);

	}

	/**
	 * @param array<string, float> $incomeByPeriod
	 * @param array<string, float> $expenseByPeriod
	 */
	private static function getCumulatedResult(\financialYear\FinancialYear $eFinancialYear, array $incomeByPeriod, array $expenseByPeriod): array {

		$months = [];
		$cumulated = 0;

		foreach(self::getPeriods($eFinancialYear) as $period) {

			$income = $incomeByPeriod[$period] ?? 0;
			$expense = $expenseByPeriod[$period] ?? 0;
			$cumulated += $income - $expense;

			$months[] = [
				'period' => $period,
				'income' => $income,
				'expense' => $expense,
				'result' => round($cumulated, 2),
			];

		}

		return $months;

	}

}
?>
