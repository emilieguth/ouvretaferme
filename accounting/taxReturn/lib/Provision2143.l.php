<?php
namespace taxReturn;

/**
 * Le feuillet 2149 de la 2143, provisions inscrites au bilan.
 *
 * Il détaille le cadre A du 2139-E (ProvisionLib) et se calcule de même sur les mouvements des comptes : une ligne par
 * nature de provision ou de dépréciation, quatre colonnes (début, dotations, reprises, fin), trois sous-totaux et le
 * total général, que suivent les dotations et les reprises de l'exercice par nature de charge et de produit.
 *
 * Tout est pur : le calcul se teste sans base (Form2143Provision.t.php).
 */
class Provision2143Lib {

	/**
	 * Le 2149 sans ses saisies, depuis les mouvements de TaxReturnLib::getMovements().
	 *
	 * - `provisions` : le cadre A du 2139-E sur les lignes du 2149 (ProvisionLib::computeProvisions()) ;
	 * - `movements` : les « dont » des dotations et des reprises, par case, en euros entiers.
	 *
	 * @param float $excessChargeBare La dotation dérogatoire passée au 687 nu (TaxReturnLib::getExcessChargeBare())
	 */
	public static function getAmounts(array $movements, float $excessChargeBare = 0.0): array {

		return [
			'provisions' => ProvisionLib::computeProvisions($movements, Form2143_2026Lib::PROVISION_ACCOUNTS),
			'movements' => self::computeMovements($movements, $excessChargeBare),
		];

	}

	/**
	 * Le 2149 avec ses saisies, que la page refait à chaque saisie (TaxReturnLib::refreshEntries2143()).
	 *
	 * Chaque ligne saisie se retire de sa ligne de comptes (Form2143_2026Lib::PROVISIONS_ENTERED).
	 *
	 * - `provisions` : le tableau de ProvisionLib::computeProvisions(), lignes saisies comprises ;
	 * - `cases` : le montant de chaque case, sous-totaux, total et « dont » compris ;
	 * - `entries` : pour chaque ligne saisie, le code de ses trois saisies ;
	 * - `exceeds` : sous la case qu'elles rendent négative, les saisies plus grandes que ce que porte leur ligne de
	 *   comptes, avec les deux montants. Une seule case par ligne de comptes, la première colonne en défaut.
	 *
	 * @param array $amounts Le 2149 sans ses saisies (getAmounts())
	 * @param array<string, ?int> $entered Les saisies par code, telles que les rend la case à renseigner
	 */
	public static function compute(array $amounts, array $entered): array {

		$provisions = $amounts['provisions'];

		$entries = [];
		$byLine = [];

		foreach(Form2143_2026Lib::PROVISIONS_ENTERED as $line => $from) {

			$entries[$line] = [];

			foreach(ProvisionLib::COWS_COLUMNS as $position => $column) {

				$code = self::getEntryCode($line, $position);

				$entries[$line][$column] = $code;
				$byLine[$from][$line][$column] = (int)$entered[$code];

			}

		}

		$exceeds = [];

		foreach($byLine as $from => $lines) {

			$provisions = ProvisionLib::withEntered($provisions, $from, $lines);

			foreach($provisions['lines'][$from]['cases'] as $column => $value) {

				if($value < 0) {

					$sum = array_sum(array_map(fn(string $line) => $provisions['lines'][$line]['cases'][$column], array_keys($lines)));

					$exceeds[Form2143_2026Lib::PROVISIONS[$from][self::getPosition($column)]] = [
						'line' => $from,
						'entered' => $sum,
						'available' => $sum + $value,
					];

					break;

				}

			}

		}

		$cases = [];

		foreach(Form2143_2026Lib::PROVISIONS as $line => $codes) {
			$cases += self::getCases($codes, $provisions['lines'][$line]['cases']);
		}

		foreach(Form2143_2026Lib::PROVISIONS_SUBTOTALS as $subtotal => $lines) {
			$cases += self::getCases(Form2143_2026Lib::PROVISIONS_SUBTOTAL_CODES[$subtotal], self::sumLines($provisions, $lines));
		}

		$cases += self::getCases(Form2143_2026Lib::PROVISIONS_TOTAL, $provisions['total']);
		$cases += $amounts['movements'];

		return [
			'provisions' => $provisions,
			'cases' => $cases,
			'entries' => $entries,
			'exceeds' => $exceeds,
		];

	}

	/**
	 * La saisie d'une ligne du 2149 à une colonne, sous le préfixe du formulaire et le code de sa case.
	 */
	public static function getEntryCode(string $line, int $position): string {
		return '2143-'.Form2143_2026Lib::PROVISIONS[$line][$position];
	}

	/**
	 * Les « dont » du total général : une dotation se lit au solde débiteur de son compte de charge, une reprise au solde
	 * créditeur de son compte de produit, mouvements de l'exercice seuls. La dotation dérogatoire passée au 687 nu entre au
	 * 5F avec celles du 6872, le préfixe 687 entier y faisant entrer à tort l'amortissement exceptionnel.
	 *
	 * @return array<string, int>
	 */
	private static function computeMovements(array $movements, float $excessChargeBare): array {

		$cases = [];

		foreach([
			[Form2143_2026Lib::PROVISIONS_DOTATIONS, 1],
			[Form2143_2026Lib::PROVISIONS_RECOVERIES, -1],
		] as [$groups, $sign]) {

			foreach($groups as $case => $prefixes) {

				$amount = ($case === '5F') ? $excessChargeBare : 0.0;

				foreach($movements as $accountLabel => $movement) {
					if(array_filter($prefixes, fn(string $prefix) => str_starts_with((string)$accountLabel, $prefix)) !== []) {
						$amount += $sign * ($movement['debit'] - $movement['credit']);
					}
				}

				$cases[$case] = (int)round($amount);

			}

		}

		return $cases;

	}

	private static function getPosition(string $column): int {

		return match($column) {
			'start' => 0,
			'dotation' => 1,
			'recovery' => 2,
			'end' => 3,
		};

	}

	/**
	 * @param list<string> $codes Les quatre cases d'une ligne
	 * @param array<string, int> $values Les quatre montants de la ligne, par colonne
	 */
	private static function getCases(array $codes, array $values): array {

		$cases = [];

		foreach(['start', 'dotation', 'recovery', 'end'] as $position => $column) {
			$cases[$codes[$position]] = $values[$column];
		}

		return $cases;

	}

	private static function sumLines(array $provisions, array $lines): array {

		$sum = array_fill_keys(['start', 'dotation', 'recovery', 'end'], 0);

		foreach($lines as $line) {
			foreach($sum as $column => $value) {
				$sum[$column] += $provisions['lines'][$line]['cases'][$column];
			}
		}

		return $sum;

	}

}
?>
