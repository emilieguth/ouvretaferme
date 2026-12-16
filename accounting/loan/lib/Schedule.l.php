<?php
namespace loan;

/**
 * Le tableau d'amortissement d'un emprunt, calculé depuis son contrat et jamais stocké (spec, règles 7 à 9).
 *
 * Les montants se comptent en centimes entiers, ce qui rend exacts l'arrondi de chaque intérêt et le
 * report du reliquat sur la dernière échéance : les seuls arrondis du calcul sont l'intérêt de chaque
 * échéance et le montant de l'échéance constante, au centime, comme sur le tableau d'une banque.
 */
class ScheduleLib {

	/**
	 * Une ligne par échéance : `position` (à partir de 1), `date`, `interest`, `principal`, `insurance`,
	 * `total`, `remaining` (capital restant dû après l'échéance), en euros, `deferral` (échéance de différé),
	 * `realigned`, ce d'où l'échéance repart s'il y en a (`date`, `remaining`, `dues` restantes à partir
	 * d'elle et `eRealignment`, vide pour la ligne connue d'un emprunt commencé), et `settlement`.
	 *
	 * Un emprunt déjà commencé (`knownAt`, `knownCapital`) puis chaque recalage valent après l'échéance de
	 * leur date : le capital restant dû y prend la valeur connue, le taux et le nombre d'échéances
	 * restantes changent s'ils sont donnés, et l'échéance se recalcule sur ce qui reste à amortir.
	 *
	 * Un emprunt soldé (`endedAt`) n'a plus d'échéance après sa date, et le capital qu'il devait encore ce
	 * jour-là se rembourse en une fois sur une dernière ligne, `settlement`, sans intérêt ni assurance : les
	 * indemnités de remboursement anticipé ne sont pas dans le contrat (spec, hors lot).
	 */
	public static function computeTable(Loan $eLoan, \Collection $cRealignment): array {

		$eLoan->expects(['capital', 'firstDueAt', 'dues', 'frequency', 'rate', 'method', 'deferral', 'deferralType', 'insurance', 'knownAt', 'knownCapital', 'endedAt']);

		$events = self::getEvents($eLoan, $cRealignment);

		$periods = LoanSetting::PERIODS_BY_YEAR[$eLoan['frequency']];
		$months = intdiv(12, $periods);
		$insurance = self::toCents($eLoan['insurance'] ?? 0.0);

		$remaining = self::toCents($eLoan['capital']);
		$rate = self::toRate($eLoan['rate']);
		$dues = $eLoan['dues'];
		$payment = NULL;

		$table = [];

		for($position = 0; $position < $dues; $position++) {

			$date = self::getDueDate($eLoan['firstDueAt'], $position * $months);
			$realigned = [];

			while($events !== [] and $events[0]['date'] < $date) {

				$event = array_shift($events);

				$remaining = self::toCents($event['capital']);

				if($event['rate'] !== NULL) {
					$rate = self::toRate($event['rate']);
				}

				if($event['dues'] !== NULL) {
					$dues = $position + $event['dues'];
				}

				$payment = NULL;
				$realigned = ['date' => $event['date'], 'remaining' => $event['capital'], 'dues' => $dues - $position, 'eRealignment' => $event['eRealignment']];

			}

			$interest = self::getInterest($remaining, $rate, $periods);
			$isDeferral = ($position < $eLoan['deferral']);

			if($isDeferral) {
				$principal = match($eLoan['deferralType']) {
					Loan::PARTIAL => 0,
					Loan::TOTAL => -$interest,
				};
			} else if($position === $dues - 1) {
				$principal = $remaining;
			} else {

				$payment ??= self::getPayment($eLoan['method'], $remaining, $rate, $periods, $dues - $position);

				$principal = match($eLoan['method']) {
					Loan::CONSTANT_PAYMENT => $payment - $interest,
					Loan::CONSTANT_PRINCIPAL => $payment,
					Loan::BULLET => 0,
				};

			}

			$remaining -= $principal;

			// Un différé total ajoute les intérêts au capital : l'échéance ne porte alors que l'assurance
			$paid = ($isDeferral and $eLoan['deferralType'] === Loan::TOTAL) ? 0 : $interest + $principal;

			$table[] = [
				'position' => $position + 1,
				'date' => $date,
				'interest' => self::toEuros($interest),
				'principal' => self::toEuros($principal),
				'insurance' => self::toEuros($insurance),
				'total' => self::toEuros($paid + $insurance),
				'remaining' => self::toEuros($remaining),
				'deferral' => $isDeferral,
				'realigned' => $realigned,
				'settlement' => FALSE,
			];

		}

		if($eLoan['endedAt'] !== NULL) {
			$table = self::settle($eLoan, $table);
		}

		return $table;

	}

	/** Les échéances jusqu'au solde, puis le capital restant dû ce jour-là, remboursé en une fois. */
	private static function settle(Loan $eLoan, array $table): array {

		$remaining = self::getRemainingOnTable($eLoan, $table, $eLoan['endedAt']);

		$table = array_values(array_filter($table, fn(array $row) => $row['date'] <= $eLoan['endedAt']));

		if($remaining !== 0.0) {

			$table[] = [
				'position' => count($table) + 1,
				'date' => $eLoan['endedAt'],
				'interest' => 0.0,
				'principal' => $remaining,
				'insurance' => 0.0,
				'total' => $remaining,
				'remaining' => 0.0,
				'deferral' => FALSE,
				'realigned' => [],
				'settlement' => TRUE,
			];

		}

		return $table;

	}

	/**
	 * Le montant qui revient à chaque échéance amortissable à partir d'ici, recalculé après un recalage :
	 * l'échéance constante pour un prêt à échéances constantes, la part de capital pour un prêt à
	 * capital constant. Un taux nul partage le capital en parts égales (CL-11).
	 */
	public static function getPayment(string $method, int $remaining, int $rate, int $periods, int $count): int {

		return match($method) {
			Loan::CONSTANT_PAYMENT => ($rate === 0) ?
				(int)round($remaining / $count) :
				(int)round($remaining * self::getPeriodicRate($rate, $periods) / (1 - (1 + self::getPeriodicRate($rate, $periods)) ** -$count)),
			Loan::CONSTANT_PRINCIPAL => (int)round($remaining / $count),
			Loan::BULLET => 0,
		};

	}

	/**
	 * Ce que les emprunts font chaque mois de `$startDate` à `$endDate`, envisagés compris (Q3) : `interest`,
	 * `principal` (capital remboursé), `insurance`, `released` (capital débloqué) et `fees` (frais de dossier,
	 * payés au déblocage), en euros, par mois `AAAA-MM`, chaque mois de la période présent même à zéro.
	 *
	 * `principal` est négatif les mois d'un différé total : les intérêts non payés s'ajoutent au capital
	 * dû. Un emprunt soldé rembourse dans le mois du solde ce qu'il devait encore (CL-08), par la dernière
	 * ligne de son tableau (`computeTable()`).
	 */
	public static function getByMonths(\Collection $cLoan, string $startDate, string $endDate): array {

		$columns = ['interest', 'principal', 'insurance', 'released', 'fees'];

		$count = ((int)substr($endDate, 0, 4) - (int)substr($startDate, 0, 4)) * 12 + (int)substr($endDate, 5, 2) - (int)substr($startDate, 5, 2) + 1;

		$months = [];

		for($index = 0; $index < $count; $index++) {
			$months[substr(self::getDueDate($startDate, $index), 0, 7)] = array_fill_keys($columns, 0);
		}

		$add = function(string $date, string $column, int $cents) use(&$months): void {

			$month = substr($date, 0, 7);

			if(array_key_exists($month, $months)) {
				$months[$month][$column] += $cents;
			}

		};

		foreach($cLoan as $eLoan) {

			$eLoan->expects(['releasedAt', 'capital', 'fees', 'cRealignment']);

			$table = self::computeTable($eLoan, $eLoan['cRealignment']);

			$add($eLoan['releasedAt'], 'released', self::toCents($eLoan['capital']));
			$add($eLoan['releasedAt'], 'fees', self::toCents($eLoan['fees'] ?? 0.0));

			foreach($table as $row) {
				$add($row['date'], 'interest', self::toCents($row['interest']));
				$add($row['date'], 'principal', self::toCents($row['principal']));
				$add($row['date'], 'insurance', self::toCents($row['insurance']));
			}

		}

		return array_map(fn(array $values) => array_map(fn(int $cents) => self::toEuros($cents), $values), $months);

	}

	/**
	 * L'échéance constante d'un contrat, après le différé : la phrase « Soit 192,27 € par échéance » de la
	 * saisie. Elle se lit sur le contrat sans son solde : un solde tombé avant la fin du différé, ou avant
	 * la première échéance, ne laisserait aucune échéance constante à lire.
	 */
	public static function getContractPayment(Loan $eLoan): float {

		$eLoanRunning = clone $eLoan;
		$eLoanRunning['endedAt'] = NULL;

		$table = self::computeTable($eLoanRunning, new \Collection());

		$row = $table[min($eLoan['deferral'], count($table) - 1)];

		return $row['total'];

	}

	/**
	 * Le capital restant dû à `$date`. À partir de son solde, l'emprunt ne doit plus rien, quel que soit
	 * le tableau qu'on lit.
	 */
	public static function getRemainingAt(Loan $eLoan, array $table, string $date): float {

		$eLoan->expects(['endedAt']);

		if($eLoan['endedAt'] !== NULL and $date >= $eLoan['endedAt']) {
			return 0.0;
		}

		return self::getRemainingOnTable($eLoan, $table, $date);

	}

	/** Ce que l'emprunt doit encore le jour d'un solde à `$endedAt`, remboursé ce jour-là en une fois. */
	public static function getRemainingAtSettlement(Loan $eLoan, \Collection $cRealignment, string $endedAt): float {

		$eLoanRunning = clone $eLoan;
		$eLoanRunning['endedAt'] = NULL;

		return self::getRemainingOnTable($eLoanRunning, self::computeTable($eLoanRunning, $cRealignment), $endedAt);

	}

	/**
	 * Le capital restant dû après la dernière échéance datée au plus tard de `$date`, ou le capital connu
	 * à une date passée depuis. Avant le déblocage, l'emprunt ne doit rien ; entre le déblocage et la
	 * première échéance, il doit son capital.
	 */
	private static function getRemainingOnTable(Loan $eLoan, array $table, string $date): float {

		$eLoan->expects(['capital', 'releasedAt']);

		if($date < $eLoan['releasedAt']) {
			return 0.0;
		}

		$remaining = $eLoan['capital'];

		foreach($table as $row) {

			if($row['date'] > $date) {

				if($row['realigned'] !== [] and $row['realigned']['date'] <= $date) {
					$remaining = $row['realigned']['remaining'];
				}

				break;

			}

			$remaining = $row['remaining'];

		}

		return $remaining;

	}

	/**
	 * Les intérêts courus à `$date` : l'intérêt de l'échéance qui suit, au prorata des jours écoulés depuis le
	 * début de sa période. C'est une fraction d'un intérêt que le tableau a déjà calculé, sans base de 360 ou de
	 * 365 jours à choisir. La première période part du déblocage, qu'il précède la première échéance de moins ou
	 * de plus d'une période : ses intérêts courent tous depuis lui.
	 */
	public static function getAccruedInterestAt(Loan $eLoan, array $table, string $date): float {

		$eLoan->expects(['releasedAt', 'endedAt']);

		if(
			$date < $eLoan['releasedAt'] or
			($eLoan['endedAt'] !== NULL and $date >= $eLoan['endedAt'])
		) {
			return 0.0;
		}

		$next = self::getNextAfter($table, $date);

		if($next === []) {
			return 0.0;
		}

		$start = ($next['position'] === 1) ? $eLoan['releasedAt'] : $table[$next['position'] - 2]['date'];

		$elapsed = new \DateTime($start)->diff(new \DateTime($date))->days;
		$period = new \DateTime($start)->diff(new \DateTime($next['date']))->days;

		return round($next['interest'] * $elapsed / $period, 2);

	}

	/** Le taux qui court à `$date` : celui du contrat, ou du dernier recalage qui l'a changé avant elle. */
	public static function getRateAt(Loan $eLoan, \Collection $cRealignment, string $date): float {

		$rate = $eLoan['rate'];

		foreach(self::getEvents($eLoan, $cRealignment) as $event) {
			if($event['date'] < $date and $event['rate'] !== NULL) {
				$rate = $event['rate'];
			}
		}

		return $rate;

	}

	/** Le nombre d'échéances datées après `$date` : celles qui restent, sans le remboursement d'un solde. */
	public static function countDuesAfter(array $table, string $date): int {
		return count(array_filter($table, fn(array $row) => ($row['date'] > $date and $row['settlement'] === FALSE)));
	}

	/** La première échéance datée après `$date`, ou un tableau vide quand toutes sont passées. */
	public static function getNextAfter(array $table, string $date): array {

		foreach($table as $row) {
			if($row['date'] > $date) {
				return $row;
			}
		}

		return [];

	}

	/**
	 * Les échéances rangées par année, avec la somme de chaque colonne et le capital restant dû au 31 décembre.
	 * Celui-ci se lit par `getRemainingAt()` et non sur la dernière échéance de l'année : un recalage ou un
	 * capital connu daté entre cette échéance et le 31 décembre fixe déjà ce que la banque dit dû ce jour-là.
	 */
	public static function groupByYear(Loan $eLoan, array $table): array {

		$years = [];

		foreach($table as $row) {

			$year = (int)substr($row['date'], 0, 4);

			$years[$year] ??= ['interest' => 0, 'principal' => 0, 'insurance' => 0, 'total' => 0, 'rows' => []];

			foreach(['interest', 'principal', 'insurance', 'total'] as $column) {
				$years[$year][$column] = round($years[$year][$column] + $row[$column], 2);
			}

			$years[$year]['rows'][] = $row;

		}

		foreach($years as $year => $values) {
			$years[$year]['remaining'] = self::getRemainingAt($eLoan, $table, $year.'-12-31');
		}

		return $years;

	}

	/**
	 * La date d'une échéance, comptée en mois depuis la première, dont elle garde le jour : une première
	 * échéance au 31 tombe au dernier jour des mois plus courts, sans dériver ensuite (CL-19).
	 */
	public static function getDueDate(string $firstDueAt, int $months): string {

		[$year, $month, $day] = array_map(intval(...), explode('-', $firstDueAt));

		$index = $year * 12 + ($month - 1) + $months;
		$year = intdiv($index, 12);
		$month = $index % 12 + 1;

		$day = min($day, (int)date('t', mktime(0, 0, 0, $month, 1, $year)));

		return sprintf('%04d-%02d-%02d', $year, $month, $day);

	}

	/**
	 * Le contrat d'un emprunt commencé, puis ses recalages, par date : chacun repart d'un capital restant dû
	 * connu. La ligne connue précède un recalage du même jour, saisi après elle.
	 */
	private static function getEvents(Loan $eLoan, \Collection $cRealignment): array {

		$events = [];

		if($eLoan['knownAt'] !== NULL) {
			$events[] = ['date' => $eLoan['knownAt'], 'capital' => $eLoan['knownCapital'], 'rate' => NULL, 'dues' => NULL, 'eRealignment' => new Realignment()];
		}

		foreach($cRealignment as $eRealignment) {
			$events[] = ['date' => $eRealignment['date'], 'capital' => $eRealignment['capital'], 'rate' => $eRealignment['rate'], 'dues' => $eRealignment['dues'], 'eRealignment' => $eRealignment];
		}

		usort($events, fn(array $event1, array $event2) => strcmp($event1['date'], $event2['date']));

		return $events;

	}

	/**
	 * L'intérêt d'une échéance, arrondi au centime le plus proche (spec, règle 7). Le taux se compte en
	 * millièmes de point, et l'intérêt vaut capital × taux / (100 000 × périodes), calculé en entiers pour
	 * un arrondi exact. Le capital se partage d'abord en multiples du dénominateur et en reste : un différé
	 * total de 60 ans à 20 % porte le capital au-delà de ce que capital × taux tient dans un entier.
	 */
	private static function getInterest(int $remaining, int $rate, int $periods): int {

		$denominator = 100000 * $periods;

		$quotient = intdiv(abs($remaining), $denominator);
		$rest = abs($remaining) % $denominator;

		$interest = $quotient * $rate + intdiv(2 * $rest * $rate + $denominator, 2 * $denominator);

		return ($remaining < 0) ? -$interest : $interest;

	}

	private static function getPeriodicRate(int $rate, int $periods): float {
		return $rate / 100000 / $periods;
	}

	private static function toCents(float $value): int {
		return (int)round($value * 100);
	}

	private static function toEuros(int $cents): float {
		return round($cents / 100, 2);
	}

	private static function toRate(float $value): int {
		return (int)round($value * 1000);
	}

}
?>
