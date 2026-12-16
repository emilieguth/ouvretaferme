<?php
namespace taxReturn;

/**
 * La 2150 de la 2143, état des échéances des créances et des dettes à la clôture.
 *
 * Le brut de chaque ligne détaille les cases du 2144 et du 2145 (Form2143_2026Lib::DEBTS_BY_CASE). Un emprunt qui a une
 * fiche donne ses échéances par son tableau d'amortissement, et tout le reste va par défaut à un an au plus (R5) : une
 * part au-delà se saisit, et une ligne restée au défaut le dit.
 *
 * Le calcul est pur et se teste sans base (Form2143Debt.t.php) : seul getLoans() lit les fiches d'emprunt.
 */
class Debt2143Lib {

	/**
	 * La 2150 sans ses saisies.
	 *
	 * - `lines` : par ligne, le brut, les parts des fiches d'emprunt par échéance et ce que les fiches ne couvrent pas ;
	 * - `cases` : les renvois que portent les mouvements de l'exercice ;
	 * - `loanExceeds` : les comptes dont les fiches doivent plus que le solde, avec leur ligne et les deux montants.
	 *
	 * @param array<string, array<string, float>> $accounts Les comptes de chaque case du bilan et leur solde, débit positif (TaxReturnLib::compute())
	 * @param array<string, array{opening: float, debit: float, credit: float}> $movements Les mouvements de l'exercice (TaxReturnLib::getMovements())
	 * @param array<string, array{closing: float, oneYear: float, fiveYears: float}> $loans Par compte, le capital que ses fiches doivent à la clôture, un an et cinq ans après (getLoans())
	 */
	public static function getAmounts(array $accounts, array $movements, array $loans): array {

		$lines = [];

		foreach(array_merge(Form2143_2026Lib::RECEIVABLES, Form2143_2026Lib::DEBTS) as $line) {
			$lines[$line] = ['gross' => 0.0, 'short' => 0.0, 'medium' => 0.0, 'long' => 0.0, 'uncovered' => 0.0];
		}

		$loanExceeds = [];

		foreach(Form2143_2026Lib::DEBTS_BY_CASE as $case => $refinements) {

			foreach($accounts[$case] as $accountLabel => $balance) {

				$accountLabel = (string)$accountLabel;
				$line = self::getLine($accountLabel, $refinements);

				// Une créance a un solde débiteur, une dette un solde créditeur : le brut est positif des deux côtés
				$amount = in_array($line, Form2143_2026Lib::RECEIVABLES, TRUE) ? $balance : -$balance;

				$lines[$line]['gross'] += $amount;

				if(array_key_exists($accountLabel, $loans)) {

					$loan = $loans[$accountLabel];

					// Des fiches qui doivent plus que le compte se signalent, et leur échéancier se ramène au solde : le
					// brut reste celui du bilan, et la ligne ne doit ni passer au défaut ni dépasser son brut pour un
					// écart que le contrôle nomme déjà
					if(round($amount - $loan['closing'], 2) < 0.0) {
						$loanExceeds[$accountLabel] = ['line' => $line, 'balance' => round($amount, 2), 'remaining' => $loan['closing']];
						$ratio = ($amount > 0.0) ? $amount / $loan['closing'] : 0.0;
					} else {
						$ratio = 1.0;
					}

					$lines[$line]['short'] += ($loan['closing'] - $loan['oneYear']) * $ratio;
					$lines[$line]['medium'] += ($loan['oneYear'] - $loan['fiveYears']) * $ratio;
					$lines[$line]['long'] += $loan['fiveYears'] * $ratio;
					$lines[$line]['uncovered'] += $amount - $loan['closing'] * $ratio;

				} else {
					$lines[$line]['uncovered'] += $amount;
				}

			}

		}

		// Une fiche dont le compte est soldé doit tout ce que la comptabilité ne porte plus
		foreach($loans as $accountLabel => $loan) {

			$accountLabel = (string)$accountLabel;
			$case = TaxReturnLib::getCase($accountLabel, -1.0, Form2143_2026Lib::class);

			if(array_key_exists($accountLabel, $accounts[$case]) === FALSE and round($loan['closing'], 2) > 0.0) {
				$loanExceeds[$accountLabel] = ['line' => self::getLine($accountLabel, Form2143_2026Lib::DEBTS_BY_CASE[$case]), 'balance' => 0.0, 'remaining' => $loan['closing']];
			}

		}

		return [
			'lines' => array_map(fn(array $values) => array_map(fn(float $value) => round($value, 2), $values), $lines),
			'cases' => [
				Form2143_2026Lib::DEBTS_LOANS_GRANTED => self::sumMovements($movements, Form2143_2026Lib::DEBTS_LOANS_ACCOUNTS, [], 'debit'),
				Form2143_2026Lib::DEBTS_LOANS_RECOVERED => self::sumMovements($movements, Form2143_2026Lib::DEBTS_LOANS_ACCOUNTS, [], 'credit'),
				Form2143_2026Lib::DEBTS_BORROWED => self::sumMovements($movements, Form2143_2026Lib::DEBTS_BORROWINGS_ACCOUNTS, Form2143_2026Lib::DEBTS_BORROWINGS_EXCLUDED, 'credit'),
				Form2143_2026Lib::DEBTS_REPAID => self::sumMovements($movements, Form2143_2026Lib::DEBTS_BORROWINGS_ACCOUNTS, Form2143_2026Lib::DEBTS_BORROWINGS_EXCLUDED, 'debit'),
			],
			'loanExceeds' => $loanExceeds,
		];

	}

	/**
	 * La 2150 avec ses saisies, que la page refait à chaque saisie (TaxReturnLib::refreshEntries2143()).
	 *
	 * Une part saisie répartit ce que les fiches ne couvrent pas, et s'ajoute donc à celle des fiches. La part à un an au
	 * plus est ce qui reste du brut, en euros entiers pour que chaque ligne s'additionne.
	 *
	 * - `rows` : par ligne, ses colonnes, ce que les fiches couvrent (`covered`) et ce qu'elles laissent (`uncovered`),
	 *   les codes de ses saisies (`entries`) et `isDefault`, vrai quand une part positive du brut va à un an au plus
	 *   faute de fiche et qu'aucune part au-delà n'est saisie, même à zéro : un solde de sens contraire n'a pas
	 *   d'échéance à répartir ;
	 * - `totals` : chaque colonne des deux cadres additionnée, celles du cadre B que le Cerfa laisse sans code comprises ;
	 * - `cases` : le brut de chaque ligne, les colonnes de l'actif immobilisé, les totaux, les renvois de la 2150 et ceux
	 *   du 2144 et du 2145 ;
	 * - `exceeds` : les lignes dont les parts saisies dépassent ce que les fiches ne couvrent pas, avec la somme saisie,
	 *   le brut et la part des fiches.
	 *
	 * @param array $amounts La 2150 sans ses saisies (getAmounts())
	 * @param array<string, ?int> $entered Les saisies par code, telles que les rend la case à renseigner
	 */
	public static function compute(array $amounts, array $entered): array {

		$rows = [];
		$cases = [];
		$exceeds = [];

		// Les saisies suivent l'ordre des lignes, une par ligne au cadre A, deux au cadre B
		$receivablesEntries = array_combine(Form2143_2026Lib::RECEIVABLES, Form2143_2026Lib::RECEIVABLES_ENTRIES);
		$debtsEntries = array_combine(Form2143_2026Lib::DEBTS, array_chunk(Form2143_2026Lib::DEBTS_ENTRIES, 2));

		foreach($amounts['lines'] as $line => $values) {

			$isReceivable = in_array($line, Form2143_2026Lib::RECEIVABLES, TRUE);
			$entries = $isReceivable ? ['long' => $receivablesEntries[$line]] : array_combine(['medium', 'long'], $debtsEntries[$line]);

			$gross = (int)round($values['gross']);
			$uncovered = (int)round($values['uncovered']);

			$beyond = [];
			$beyondEntered = 0;

			foreach($entries as $column => $code) {
				$beyond[$column] = (int)round($values[$column]) + (int)$entered[$code];
				$beyondEntered += (int)$entered[$code];
			}

			// Le cadre A n'a qu'une colonne au-delà d'un an, où vont aussi les parts à plus de cinq ans des fiches
			if($isReceivable) {
				$beyond['long'] += (int)round($values['medium']);
			}

			$short = $gross - array_sum($beyond);

			// Une saisie qui dépasse ce que les fiches laissent reprendrait leur part à un an au plus
			if($beyondEntered > max($uncovered, 0)) {
				$exceeds[$line] = ['beyond' => $beyondEntered, 'gross' => $gross, 'covered' => $gross - $uncovered];
			}

			$rows[$line] = ['gross' => $gross, 'short' => $short] + $beyond + [
				'covered' => $gross - $uncovered,
				'uncovered' => $uncovered,
				'entries' => $entries,
				'isDefault' => (
					round($values['uncovered'], 2) > 0.0 and
					array_filter($entries, fn(string $code) => $entered[$code] !== NULL) === []
				),
			];

			$cases[$line] = $gross;

			if(array_key_exists($line, Form2143_2026Lib::RECEIVABLES_FIXED)) {
				[$shortCode, $longCode] = Form2143_2026Lib::RECEIVABLES_FIXED[$line];
				$cases[$shortCode] = $short;
				$cases[$longCode] = $beyond['long'];
			}

		}

		$receivablesTotal = self::sumRows($rows, Form2143_2026Lib::RECEIVABLES, ['gross', 'short', 'long']);
		$debtsTotal = self::sumRows($rows, Form2143_2026Lib::DEBTS, ['gross', 'short', 'medium', 'long']);

		[$grossReceivables, $shortReceivables, $longReceivables] = Form2143_2026Lib::RECEIVABLES_TOTAL;
		[$grossDebts, $shortDebts] = Form2143_2026Lib::DEBTS_TOTAL;

		$cases[$grossReceivables] = $receivablesTotal['gross'];
		$cases[$shortReceivables] = $receivablesTotal['short'];
		$cases[$longReceivables] = $receivablesTotal['long'];
		$cases[$grossDebts] = $debtsTotal['gross'];
		$cases[$shortDebts] = $debtsTotal['short'];

		$cases += $amounts['cases'];

		foreach(Form2143_2026Lib::DEBTS_ASSOCIATES as $code) {
			$cases[$code] = (int)$entered[$code];
		}

		// Le renvoi (2) du 2144 porte sur les créances de l'actif circulant, le renvoi (1) sur les immobilisations financières
		$cases[Form2143_2026Lib::RECEIVABLES_FIXED_SHORT] = self::sumRows($rows, array_keys(Form2143_2026Lib::RECEIVABLES_FIXED), ['short'])['short'];
		$cases[Form2143_2026Lib::RECEIVABLES_LONG] = self::sumRows($rows, array_diff(Form2143_2026Lib::RECEIVABLES, array_keys(Form2143_2026Lib::RECEIVABLES_FIXED)), ['long'])['long'];
		$cases[Form2143_2026Lib::DEBTS_SHORT] = $debtsTotal['short'];
		$cases[Form2143_2026Lib::DEBTS_LONG] = $debtsTotal['gross'] - $debtsTotal['short'];

		return [
			'rows' => $rows,
			'totals' => ['receivables' => $receivablesTotal, 'debts' => $debtsTotal],
			'cases' => $cases,
			'exceeds' => $exceeds,
		];

	}

	/**
	 * Par compte d'emprunt, le capital que ses fiches doivent à la clôture, un an et cinq ans après elle. Les fiches
	 * se lisent même sans le module d'emprunts ouvert (Q-b) : ce qu'une structure y a saisi reste vrai.
	 *
	 * @return array<string, array{closing: float, oneYear: float, fiveYears: float}>
	 */
	public static function getLoans(\financialYear\FinancialYear $eFinancialYear): array {

		$endDate = $eFinancialYear['endDate'];
		$cLoan = \loan\LoanLib::getRunningAt($endDate, TRUE);

		if($cLoan->empty()) {
			return [];
		}

		// Les années se comptent du lendemain de la clôture, comme LoanLib::getRemainingBeyondOneYear()
		$nextDay = date('Y-m-d', strtotime($endDate.' +1 day'));

		$closing = \loan\LoanLib::getRemainingByAccount($cLoan, $endDate);
		$oneYear = \loan\LoanLib::getRemainingByAccount($cLoan, date('Y-m-d', strtotime($nextDay.' +1 year -1 day')));
		$fiveYears = \loan\LoanLib::getRemainingByAccount($cLoan, date('Y-m-d', strtotime($nextDay.' +5 years -1 day')));

		$loans = [];

		foreach($closing as $accountLabel => $remaining) {
			$loans[(string)$accountLabel] = [
				'closing' => $remaining['remaining'],
				'oneYear' => $oneYear[$accountLabel]['remaining'],
				'fiveYears' => $fiveYears[$accountLabel]['remaining'],
			];
		}

		return $loans;

	}

	/**
	 * L'écart entre la part des dettes à plus d'un an que la 2150 donne (ED) et celle saisie au bilan, sur le même
	 * périmètre, les avances et acomptes reçus en étant exclus des deux côtés. Rien tant que la part n'est pas saisie.
	 *
	 * @return array{computed: int, entered: int}|array{}
	 */
	public static function getBeyondGap(array $debts, ?float $debtBeyondOneYear): array {

		if($debtBeyondOneYear === NULL) {
			return [];
		}

		$computed = $debts['cases'][Form2143_2026Lib::DEBTS_LONG];
		$entered = (int)round($debtBeyondOneYear);

		return ($computed === $entered) ? [] : ['computed' => $computed, 'entered' => $entered];

	}

	/**
	 * La ligne d'un compte dans la case du bilan qui le range, au préfixe le plus long.
	 *
	 * @param array<string, string> $refinements Les lignes de la case par préfixe, '' pour la ligne par défaut
	 */
	private static function getLine(string $accountLabel, array $refinements): string {

		for($length = mb_strlen($accountLabel); $length >= 1; $length--) {

			$prefix = mb_substr($accountLabel, 0, $length);

			if(array_key_exists($prefix, $refinements)) {
				return $refinements[$prefix];
			}

		}

		return $refinements[''];

	}

	/**
	 * @param list<string> $prefixes
	 * @param list<string> $excluded
	 */
	private static function sumMovements(array $movements, array $prefixes, array $excluded, string $type): int {

		$amount = 0.0;

		foreach($movements as $accountLabel => $movement) {

			$accountLabel = (string)$accountLabel;

			if(
				array_filter($prefixes, fn(string $prefix) => str_starts_with($accountLabel, $prefix)) !== [] and
				array_filter($excluded, fn(string $prefix) => str_starts_with($accountLabel, $prefix)) === []
			) {
				$amount += $movement[$type];
			}

		}

		return (int)round($amount);

	}

	/**
	 * Des colonnes de lignes de la 2150 additionnées, sur un cadre ou une partie d'un cadre.
	 *
	 * @param array<string> $lines
	 * @param list<string> $columns
	 */
	private static function sumRows(array $rows, array $lines, array $columns): array {

		$sum = array_fill_keys($columns, 0);

		foreach($lines as $line) {
			foreach($columns as $column) {
				$sum[$column] += $rows[$line][$column];
			}
		}

		return $sum;

	}

}
?>
