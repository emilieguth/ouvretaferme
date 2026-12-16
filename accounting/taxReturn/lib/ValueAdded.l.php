<?php
namespace taxReturn;

/**
 * La valeur ajoutée du 2033-E de la société à l'impôt sur les sociétés au réel simplifié. Les lignes que des comptes
 * font suivent Form2033_2026Lib::VALUE_ADDED, les autres se saisissent, et les totaux se calculent depuis les unes et
 * les autres.
 *
 * Le cadre de la cotisation sur la valeur ajoutée des entreprises (117 et cadre du mono-établissement) n'est pas
 * préparé : « Les entreprises effectuant uniquement des opérations à caractère agricole n'entrant pas dans le champ
 * de la CVAE ne doivent pas compléter ce cadre » (2033-E-SD 2026). La valeur ajoutée elle-même reste due au-delà du
 * seuil, la dispense ne visant que ce cadre (S33-14).
 */
class ValueAddedLib {

	/**
	 * Les cases que fait varier chaque saisie de la valeur ajoutée, dans l'ordre du formulaire. 119 fait aussi 115 :
	 * la part des plus-values rattachée à une activité normale et courante quitte les autres produits pour le
	 * chiffre d'affaires.
	 */
	const DEPENDENTS = [
		'119' => ['106', '115', '144', '137E'],
		'143' => ['144', '137E'],
		'153' => ['144', '137E'],
		'310E' => ['152', '137E'],
		'133' => ['152', '137E'],
		'128' => ['152', '137E'],
		'135' => ['152', '137E'],
	];

	/**
	 * Le chiffre d'affaires du 2033-B ramené à douze mois, que lit le seuil du 2033-E.
	 *
	 * @param array $cases Les cases du feuillet, arrondies à l'euro
	 */
	public static function getTurnover(array $cases, int $months): int {

		$turnover = 0;

		foreach(Form2033_2026Lib::TURNOVER as $code) {
			$turnover += (int)$cases[$code];
		}

		return (int)round($turnover * 12 / $months);

	}

	public static function isRequired(int $turnover): bool {
		return ($turnover > Form2033_2026Lib::VALUE_ADDED_THRESHOLD);
	}

	/**
	 * Les cases de la valeur ajoutée, arrondies à l'euro, les totaux additionnant les cases arrondies comme au
	 * 2033-A.
	 *
	 * Une plus-value nette de cession va en 115, sans la part que la structure rattache en 119 à une activité normale
	 * et courante ; une moins-value nette va en 150. La notice compte chaque cession à part, quand les soldes de 757 et
	 * 657 compensent les cessions entre elles : 115 s'ajoutant et 150 se retranchant, la valeur ajoutée n'en change
	 * pas.
	 *
	 * @param array<string, float> $balances Les soldes de TaxReturnLib::getBalances(), débit moins crédit
	 * @param array $values La valeur de chaque case du feuillet, saisies comprises, une case vide comptant pour zéro
	 */
	public static function compute(array $balances, array $values): array {

		$amounts = array_fill_keys(array_keys(Form2033_2026Lib::VALUE_ADDED), 0.0);
		$stocks = 0.0;

		foreach($balances as $accountLabel => $balance) {

			$accountLabel = (string)$accountLabel;

			foreach(Form2033_2026Lib::VALUE_ADDED as $code => [$prefixes, $excluded]) {

				// PHP range une clé numérique en entier, et les codes se comparent en chaînes
				$code = (string)$code;

				if(
					self::startsWith($accountLabel, $prefixes) and
					self::startsWith($accountLabel, $excluded) === FALSE
				) {
					$amounts[$code] += in_array($code, Form2033_2026Lib::VALUE_ADDED_PRODUCTS, TRUE) ? -$balance : $balance;
				}

			}

			if(self::startsWith($accountLabel, Form2033_2026Lib::VALUE_ADDED_STOCKS)) {
				$stocks += $balance;
			}

		}

		$cases = array_map(fn($amount) => (int)round($amount), $amounts);

		$stocks = (int)round($stocks);
		$disposals = self::getDisposals($balances);

		$cases['111'] = max(-$stocks, 0);
		$cases['145'] = max($stocks, 0);

		$cases['115'] += max(-$disposals, 0) - (int)$values['119'];
		$cases['150'] = max($disposals, 0);

		$values = $cases + $values;

		foreach(Form2033_2026Lib::VALUE_ADDED_TOTALS as $total => $components) {

			$cases[$total] = 0;

			foreach($components as $component => $sign) {
				$cases[$total] += $sign * (int)$values[$component];
			}

			$values[$total] = $cases[$total];

		}

		return $cases;

	}

	/**
	 * La part des plus-values rattachée à une activité normale et courante (119) qui dépasse la plus-value nette de
	 * cession de l'exercice, dont elle n'est qu'une partie.
	 */
	public static function getDisposalsGap(array $balances, int $part): array {

		$gain = max(-self::getDisposals($balances), 0);

		if($part > $gain) {
			return ['value' => $part, 'gain' => $gain];
		}

		return [];

	}

	/**
	 * Le solde des cessions d'immobilisations arrondi à l'euro, débit moins crédit : négatif pour une plus-value nette.
	 */
	private static function getDisposals(array $balances): int {

		$accounts = array_merge(...Form2033_2026Lib::VALUE_ADDED_DISPOSALS);
		$disposals = 0.0;

		foreach($balances as $accountLabel => $balance) {
			if(self::startsWith((string)$accountLabel, $accounts)) {
				$disposals += $balance;
			}
		}

		return (int)round($disposals);

	}

	/**
	 * Les cases que fait varier une saisie de la valeur ajoutée : elle-même et ce qu'elle compose.
	 */
	public static function getDependents(string $code): array {
		return array_merge([$code], self::DEPENDENTS[$code]);
	}

	private static function startsWith(string $accountLabel, array $prefixes): bool {

		foreach($prefixes as $prefix) {
			if(str_starts_with($accountLabel, $prefix)) {
				return TRUE;
			}
		}

		return FALSE;

	}

}
?>
