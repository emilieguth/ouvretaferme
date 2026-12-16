<?php
namespace taxReturn;

/**
 * La quote-part des frais financiers d'une entreprise individuelle que son compte de l'exploitant
 * débiteur rend non déductible, réintégrée en FP (BOI-BIC-CHG-50-40-20120912, lu mot pour mot le
 * 10/10/2026 ; règle rendue applicable au bénéfice agricole par l'article 72 du CGI, et pour les
 * intérêts par BOI-BA-BASE-20-30-50-20160907 § 1, qui les déduit « dans les conditions de droit
 * commun »). Le compte de
 * l'exploitant est l'ensemble du 101 et du 108 (§ 1).
 *
 * Quote-part = charges × min(solde débiteur moyen, prélèvements nets moyens) ÷ prêts moyens (§ 30).
 * Le solde au jour le jour et le solde moyen par périodes donnent le même nombre quand chaque période
 * pèse sa durée : le calcul se fait une fois, sur des périodes qui changent à chaque mouvement.
 *
 * Le calcul est pur (compute()), la lecture des écritures est à part (getByFinancialYear()).
 */
class OperatorDebitLib {

	/**
	 * Les intérêts des emprunts et des découverts (§ 10), par racine, sur les mêmes dettes que les prêts
	 * moyens. Un numéro n'a pas le même sens d'un plan à l'autre.
	 * Au plan agricole, 6616 porte les dettes rattachées à des participations et 6617 les crédits
	 * fournisseurs, qui ne sont pas des prêts.
	 * Au plan général, 6612 porte la fiducie et 6617 les obligations cautionnées, un crédit de paiement
	 * de l'impôt ; 6615 (comptes courants) n'est, chez une entreprise individuelle sans associé, qu'un
	 * découvert ou un dépôt reçu, et 6616 mêle aux agios l'escompte, que le § 10 écarte mais qu'aucun
	 * compte ne permet d'en séparer : la ligne le dit et reste surchargeable. Les sous-comptes 66117
	 * (participations) et 66181 (dettes commerciales) sortent pour la même raison que 6616 et 6617 au
	 * plan agricole.
	 * Dans les deux plans, une charge d'intérêts passée au 661 sans subdivision, ou à un 6610 que la
	 * structure a ouvert, est une charge d'intérêts au sens du § 10. La racine 6610 couvre les deux,
	 * le numéro écrit du 661 nu étant 66100000.
	 */
	const CHARGE_CLASSES_AGRICULTURAL_PLAN = ['6610', '6611', '6612', '6613', '6614', '6618'];
	const CHARGE_CLASSES_GENERAL_PLAN = ['6610', '6611', '6615', '6616', '6618'];
	const CHARGE_EXCLUDED_GENERAL_PLAN = ['66117', '66181'];
	const CHARGE_DISCOUNT_GENERAL_PLAN = '6616';

	/**
	 * Les emprunts, tous retenus quelle que soit leur affectation (§ 10), et les concours bancaires.
	 * 165, 166 et 169 ne sont pas des emprunts, 1688 et 5198 sont des intérêts courus, et 5191 la
	 * mobilisation de créances, assimilée à l'escompte.
	 */
	const LOAN_CLASSES = ['161', '163', '164', '167', '168', '519'];
	const LOAN_EXCLUDED = ['1688', '5191', '5198'];

	/**
	 * @param array $periods Les périodes de l'exercice, chacune `weight` (sa durée), `balance` (le solde
	 *   du compte de l'exploitant, crédit positif), `withdrawals` (les prélèvements nets cumulés depuis
	 *   l'ouverture, fraction d'ouverture comprise) et `loans` (les prêts et avances en cours)
	 * @param float $charges Les intérêts retenus de l'exercice
	 *
	 * Chaque moyenne s'arrondit à l'euro avant le rapport, comme le font les deux exemples du § 40 et du
	 * § 50 : sans cela, l'exemple 1 rend 603,495 au lieu des 604 du texte.
	 */
	public static function compute(array $periods, float $charges): array {

		$weight = array_sum(array_column($periods, 'weight'));

		$average = fn(string $key) => ($weight > 0)
			? round(array_sum(array_map(fn(array $period) => $period[$key] * $period['weight'], $periods)) / $weight)
			: 0.0;

		$balance = $average('balance');
		$withdrawals = $average('withdrawals');
		$loans = $average('loans');

		// Un solde moyen créditeur ne rend rien non déductible, même débiteur une partie de l'exercice (§ 40)
		$debit = min(max(0.0, -$balance), max(0.0, $withdrawals));

		// Des charges nettes créditrices, des intérêts remboursés plus qu'il n'en est payé, n'ont rien de
		// non déductible : la quote-part et la ligne valent 0
		$share = ($charges > 0 and $loans > 0 and $debit > 0) ? $charges * $debit / $loans : 0.0;

		return [
			'charges' => round($charges, 2),
			'balance' => $balance,
			'withdrawals' => $withdrawals,
			'base' => $debit,
			'loans' => $loans,
			'amount' => (int)round(min(max(0.0, $charges), $share)),
			'isCapped' => ($share > max(0.0, $charges)),
		];

	}

	/**
	 * Le montant de la ligne en FP, NULL quand il n'y a rien à réintégrer : FP reste alors vide au lieu
	 * de valoir 0 (notice 2139, FP). Une ouverture inconnue garde la ligne même à 0, c'est elle qui dit
	 * que le solde d'ouverture manque au calcul et qu'on peut corriger le montant.
	 *
	 * @param array $operatorDebit Le calcul de l'exercice (getByFinancialYear())
	 */
	public static function getLineAmount(array $operatorDebit): ?int {

		if($operatorDebit['amount'] === 0 and $operatorDebit['isOpeningUnknown'] === FALSE) {
			return NULL;
		}

		return $operatorDebit['amount'];

	}

	/**
	 * Le calcul d'un exercice, sur les écritures du 101, du 108, des emprunts et de la banque, avec ce
	 * que le détail de la ligne en montre : les charges compte par compte et les périodes.
	 */
	public static function getByFinancialYear(\financialYear\FinancialYear $eFinancialYear): array {

		$movements = self::getMovements($eFinancialYear);
		$openingWithdrawals = self::getOpeningWithdrawals($eFinancialYear, $movements);

		$accounts = self::getCharges($eFinancialYear);
		$periods = self::getPeriods($eFinancialYear, $movements, $openingWithdrawals['value']);

		return self::compute($periods, array_sum(array_column($accounts, 'amount'))) + [
			'openingWithdrawals' => $openingWithdrawals['value'],
			'isOpeningUnknown' => $openingWithdrawals['isOpeningUnknown'],
			// Le premier exercice tenu, quand c'est un autre que celui-ci et que sa part inconnue y compte encore
			'eFinancialYearFirst' => ($openingWithdrawals['eFinancialYearUnknown']->is($eFinancialYear)) ? new \financialYear\FinancialYear() : $openingWithdrawals['eFinancialYearUnknown'],
			'accounts' => $accounts,
			'periods' => $periods,
		];

	}

	/**
	 * Les périodes de l'exercice, une par date de mouvement. Un mouvement compte dès son jour, le solde
	 * au jour le jour étant celui du soir.
	 */
	private static function getPeriods(\financialYear\FinancialYear $eFinancialYear, array $movements, float $openingWithdrawals): array {

		$dates = array_unique(array_merge([$eFinancialYear['startDate']], array_keys($movements['days'])));
		sort($dates, SORT_STRING);

		$end = strtotime($eFinancialYear['endDate'].' + 1 day');

		$balance = $movements['opening']['operator'];
		$withdrawals = $openingWithdrawals;
		$loans = $movements['opening']['loans'];
		$banks = $movements['opening']['banks'];

		$periods = [];

		foreach($dates as $position => $date) {

			$day = $movements['days'][$date] ?? ['operator' => 0.0, 'loans' => 0.0, 'banks' => []];

			$balance += $day['operator'];
			$withdrawals -= $day['operator'];
			$loans += $day['loans'];

			foreach($day['banks'] as $accountLabel => $amount) {
				$banks[$accountLabel] = ($banks[$accountLabel] ?? 0.0) + $amount;
			}

			$next = isset($dates[$position + 1]) ? strtotime($dates[$position + 1]) : $end;

			$periods[] = [
				'from' => $date,
				'to' => date('Y-m-d', strtotime(date('Y-m-d', $next).' - 1 day')),
				'weight' => (int)round(($next - strtotime($date)) / 86400),
				'balance' => $balance,
				'withdrawals' => $withdrawals,
				// Le découvert se lit compte par compte : un compte créditeur ne compense pas un autre à découvert
				'loans' => $loans + array_sum(array_map(fn(float $bank) => max(0.0, $bank), $banks)),
			];

		}

		return $periods;

	}

	/**
	 * Les mouvements de l'exercice, crédit positif, séparés entre l'ouverture et les jours qui suivent.
	 * L'ouverture est celle de `OperationLib::applyOpening()`, report, reprise de FEC ou saisie au premier
	 * jour dans un journal de bilan : elle se lit à part, puis se retire du premier jour, où elle tombe
	 * toujours. Le virement du 108 au 101 de la clôture s'annule dans la somme des deux comptes.
	 */
	private static function getMovements(\financialYear\FinancialYear $eFinancialYear): array {

		$accountsSql = self::getAccountsSql(array_merge(
			[(string)\account\AccountSetting::CAPITAL_CLASS, (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS, \account\AccountSetting::BANK_ACCOUNT_CLASS],
			self::LOAN_CLASSES
		), self::LOAN_EXCLUDED);

		$amount = new \Sql('SUM(IF(m1.type = '.\journal\Operation::model()->format(\journal\Operation::CREDIT).', m1.amount, -m1.amount))', 'float');

		$opening = \journal\OperationLib::applyOpening(
			\journal\Operation::model()
				->select(['accountLabel', 'amount' => $amount])
				->whereFinancialYear($eFinancialYear)
				->where($accountsSql)
				->group('accountLabel'),
			$eFinancialYear
		)
			->getCollection()
			->getColumn('amount', 'accountLabel');

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'date', 'amount' => $amount])
			->whereFinancialYear($eFinancialYear)
			->where($accountsSql)
			->group(['accountLabel', 'date'])
			->getCollection();

		$movements = [
			'opening' => ['operator' => 0.0, 'loans' => 0.0, 'banks' => []],
			'days' => [],
		];

		foreach($opening as $accountLabel => $value) {
			self::addMovement($movements['opening'], (string)$accountLabel, $value);
		}

		foreach($cOperation as $eOperation) {

			$accountLabel = (string)$eOperation['accountLabel'];
			$value = $eOperation['amount'];

			if($eOperation['date'] === $eFinancialYear['startDate']) {
				$value -= $opening[$accountLabel] ?? 0.0;
			}

			$movements['days'][$eOperation['date']] ??= ['operator' => 0.0, 'loans' => 0.0, 'banks' => []];
			self::addMovement($movements['days'][$eOperation['date']], $accountLabel, $value);

		}

		return $movements;

	}

	private static function addMovement(array &$target, string $accountLabel, float $value): void {

		if(str_starts_with($accountLabel, \account\AccountSetting::BANK_ACCOUNT_CLASS)) {
			$target['banks'][$accountLabel] = ($target['banks'][$accountLabel] ?? 0.0) + $value;
		} else if(self::isOperatorAccount($accountLabel)) {
			$target['operator'] += $value;
		} else {
			$target['loans'] += $value;
		}

	}

	/**
	 * La part du solde débiteur d'ouverture due aux prélèvements nets (§ 30), qui ne compte pas un
	 * solde débiteur dû aux seuls déficits reportés. Elle se reprend d'un exercice sur l'autre, comme
	 * la remarque du § 50 : part de N = min(débit d'ouverture de N, part de N−1 + prélèvements nets de
	 * N−1). Le premier exercice tenu dans le logiciel n'a pas cet historique : son débit d'ouverture
	 * compte pour 0, et `isOpeningUnknown` le dit quand il y en a un, puis sur les exercices suivants
	 * tant que cette part inconnue peut encore changer le montant ; `eFinancialYearUnknown` est alors
	 * ce premier exercice.
	 */
	private static function getOpeningWithdrawals(\financialYear\FinancialYear $eFinancialYear, array $movements): array {

		$openingDebit = max(0.0, -$movements['opening']['operator']);

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		if($eFinancialYearPrevious->empty()) {
			return [
				'value' => 0.0,
				'isOpeningUnknown' => ($openingDebit > 0),
				'eFinancialYearUnknown' => ($openingDebit > 0) ? $eFinancialYear : new \financialYear\FinancialYear(),
			];
		}

		$movementsPrevious = self::getMovements($eFinancialYearPrevious);
		$withdrawalsPrevious = -array_sum(array_column($movementsPrevious['days'], 'operator'));
		$openingWithdrawalsPrevious = self::getOpeningWithdrawals($eFinancialYearPrevious, $movementsPrevious);
		$known = max(0.0, $openingWithdrawalsPrevious['value'] + $withdrawalsPrevious);

		// La part comptée à 0 ne fait que relever ce qui est connu : elle ne change plus rien dès
		// que ce qui est connu couvre le débit d'ouverture
		$isOpeningUnknown = (
			$openingWithdrawalsPrevious['isOpeningUnknown'] and
			round($openingDebit - $known, 2) > 0.0
		);

		return [
			'value' => round(min($openingDebit, $known), 2),
			'isOpeningUnknown' => $isOpeningUnknown,
			'eFinancialYearUnknown' => $isOpeningUnknown ? $openingWithdrawalsPrevious['eFinancialYearUnknown'] : new \financialYear\FinancialYear(),
		];

	}

	/**
	 * Les intérêts retenus de l'exercice, au débit, à-nouveaux exclus, indexés par numéro de compte :
	 * `amount`, et `hasDiscount` pour le compte qui mêle l'escompte aux agios.
	 */
	private static function getCharges(\financialYear\FinancialYear $eFinancialYear): array {

		if($eFinancialYear->isAgriculturalPlan()) {
			$accountsSql = self::getAccountsSql(self::CHARGE_CLASSES_AGRICULTURAL_PLAN, []);
		} else {
			$accountsSql = self::getAccountsSql(self::CHARGE_CLASSES_GENERAL_PLAN, self::CHARGE_EXCLUDED_GENERAL_PLAN);
		}

		$amounts = \journal\Operation::model()
			->select([
				'accountLabel',
				'amount' => new \Sql('ROUND(SUM(IF(m1.type = '.\journal\Operation::model()->format(\journal\Operation::DEBIT).', m1.amount, -m1.amount)), 2)', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereHash('NOT LIKE', '%'.\journal\JournalSetting::HASH_LETTER_RETAINED)
			->where($accountsSql)
			->group('accountLabel')
			->sort('accountLabel')
			->getCollection()
			->getColumn('amount', 'accountLabel');

		$accounts = [];

		foreach($amounts as $accountLabel => $amount) {
			$accounts[$accountLabel] = [
				'amount' => $amount,
				'hasDiscount' => (
					$eFinancialYear->isAgriculturalPlan() === FALSE and
					str_starts_with((string)$accountLabel, self::CHARGE_DISCOUNT_GENERAL_PLAN)
				),
			];
		}

		return $accounts;

	}

	private static function isOperatorAccount(string $accountLabel): bool {

		return (
			str_starts_with($accountLabel, (string)\account\AccountSetting::CAPITAL_CLASS) or
			str_starts_with($accountLabel, (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS)
		);

	}

	private static function getAccountsSql(array $classes, array $excluded): string {

		$included = array_map(fn(string $class) => 'm1.accountLabel LIKE '.\journal\Operation::model()->format($class.'%'), $classes);
		$sql = '('.implode(' OR ', $included).')';

		foreach($excluded as $class) {
			$sql .= ' AND m1.accountLabel NOT LIKE '.\journal\Operation::model()->format($class.'%');
		}

		return $sql;

	}

}
