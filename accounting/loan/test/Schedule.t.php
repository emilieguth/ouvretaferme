<?php
namespace loan;

/**
 * Le tableau d'amortissement calculé depuis le contrat (spec, règles 7 à 9). Les valeurs attendues sont
 * posées à la main depuis les formules de la spec, ou lues sur la comptabilité d'une structure : ses
 * trois prêts y portent leurs à-nouveaux au 1er janvier 2026 (16421000, 16422000, 16423000) et leurs
 * intérêts de 2025 (6612, 198,56 €), que le tableau doit retrouver au centime.
 *
 * Fonction pure, aucune requête : les emprunts sont construits en mémoire.
 *
 * Lancement : dev/test package=loan file=Schedule
 */
class ScheduleTest extends \Test {

	private function loan(array $values): Loan {

		return new Loan($values + [
			'releasedAt' => '2026-01-01',
			'frequency' => Loan::MONTHLY,
			'method' => Loan::CONSTANT_PAYMENT,
			'deferral' => 0,
			'deferralType' => NULL,
			'insurance' => NULL,
			'knownAt' => NULL,
			'knownCapital' => NULL,
			'endedAt' => NULL,
		]);

	}

	/** Le Prêt utilitaire de cette structure : un avenant de mars 2023 l'a recalé à 5 084,69 € sur 36 échéances. */
	private function utilitaire(): array {

		$eLoan = $this->loan(['capital' => 3700.0, 'rate' => 0.70, 'dues' => 48, 'releasedAt' => '2022-03-15', 'firstDueAt' => '2022-04-15']);

		$cRealignment = new \Collection([
			new Realignment(['date' => '2023-03-15', 'capital' => 5084.69, 'rate' => NULL, 'dues' => 36]),
		]);

		return [$eLoan, ScheduleLib::computeTable($eLoan, $cRealignment)];

	}

	private function tracteur(): array {

		$eLoan = $this->loan(['capital' => 12000.0, 'rate' => 0.75, 'dues' => 84, 'releasedAt' => '2022-01-15', 'firstDueAt' => '2022-02-15', 'deferral' => 6, 'deferralType' => Loan::PARTIAL]);

		return [$eLoan, ScheduleLib::computeTable($eLoan, new \Collection())];

	}

	private function principal(): array {

		$eLoan = $this->loan(['capital' => 21000.0, 'rate' => 0.90, 'dues' => 120, 'releasedAt' => '2022-04-15', 'firstDueAt' => '2022-05-15', 'deferral' => 6, 'deferralType' => Loan::PARTIAL]);

		return [$eLoan, ScheduleLib::computeTable($eLoan, new \Collection())];

	}

	private function interestBetween(array $table, string $start, string $end): float {

		$interest = 0.0;

		foreach($table as $row) {
			if($row['date'] >= $start and $row['date'] <= $end) {
				$interest += $row['interest'];
			}
		}

		return round($interest, 2);

	}

	/** Les à-nouveaux 2026 des trois prêts de cette structure : le capital restant dû au 31/12/2025. */
	public function testRemainingMatchesOpeningBalances(): void {

		[$eLoan, $table] = $this->utilitaire();
		$this->assertEquals(427.84, ScheduleLib::getRemainingAt($eLoan, $table, '2025-12-31'));

		[$eLoan, $table] = $this->tracteur();
		$this->assertEquals(5765.46, ScheduleLib::getRemainingAt($eLoan, $table, '2025-12-31'));

		[$eLoan, $table] = $this->principal();
		$this->assertEquals(14198.32, ScheduleLib::getRemainingAt($eLoan, $table, '2025-12-31'));

	}

	/** Les intérêts de 2025 des trois prêts, contre le 6612 de cette structure. */
	public function testInterestMatchesAccounting(): void {

		$interest = 0.0;

		foreach([$this->utilitaire(), $this->tracteur(), $this->principal()] as [, $table]) {
			$interest += $this->interestBetween($table, '2025-01-01', '2025-12-31');
		}

		$this->assertEquals(198.56, round($interest, 2));

	}

	/**
	 * Un différé partiel ne paie que les intérêts, puis l'échéance constante se calcule sur les échéances
	 * restantes : 192,27 € pour le Prêt principal, la phrase « Soit 192,27 € par échéance » de la saisie.
	 */
	public function testPartialDeferral(): void {

		[$eLoan, $table] = $this->principal();

		$this->assertEquals(120, count($table));
		$this->assertEquals(TRUE, $table[5]['deferral']);
		$this->assertEquals(0.0, $table[5]['principal']);
		$this->assertEquals(21000.0, $table[5]['remaining']);
		$this->assertEquals($table[5]['interest'], $table[5]['total']);
		$this->assertEquals(FALSE, $table[6]['deferral']);
		$this->assertEquals(192.27, $table[6]['total']);
		$this->assertEquals(192.27, ScheduleLib::getContractPayment($eLoan));
		$this->assertEquals('2032-04-15', $table[119]['date']);
		$this->assertEquals(191.87, $table[119]['total']);
		$this->assertEquals(0.0, $table[119]['remaining']);

	}

	/**
	 * Le recalage vaut après l'échéance de sa date : la treizième repart du capital recalé, et l'échéance
	 * se recalcule sur les 36 restantes.
	 */
	public function testRealignment(): void {

		[, $table] = $this->utilitaire();

		$this->assertEquals(48, count($table));
		$this->assertEquals('2023-03-15', $table[11]['date']);
		$this->assertEquals(2784.69, $table[11]['remaining']);
		$this->assertEquals(78.19, $table[0]['total']);
		$this->assertEquals(142.77, $table[12]['total']);
		$this->assertEquals('2026-03-15', $table[47]['date']);
		$this->assertEquals(142.80, $table[47]['total']);
		$this->assertEquals(0.0, $table[47]['remaining']);

	}

	/**
	 * Un emprunt déjà commencé garde son contrat et repart de son capital connu après l'échéance de sa date,
	 * comme un recalage qui ne change ni le taux ni le nombre d'échéances.
	 */
	public function testKnownCapital(): void {

		$eLoan = $this->loan(['capital' => 21000.0, 'rate' => 0.90, 'dues' => 120, 'releasedAt' => '2022-04-15', 'firstDueAt' => '2022-05-15', 'deferral' => 6, 'deferralType' => Loan::PARTIAL, 'knownAt' => '2025-12-15', 'knownCapital' => 14000.0]);

		$table = ScheduleLib::computeTable($eLoan, new \Collection());

		$this->assertEquals(120, count($table));
		$this->assertEquals('2025-12-15', $table[43]['date']);
		$this->assertEquals(14000.0, ScheduleLib::getRemainingAt($eLoan, $table, '2025-12-31'));
		$this->assertEquals(10.50, $table[44]['interest']);
		$this->assertEquals(0.0, $table[119]['remaining']);

		// L'année du capital connu se ferme sur lui, et non sur l'échéance calculée depuis le contrat
		$this->assertEquals(14000.0, ScheduleLib::groupByYear($eLoan, $table)[2025]['remaining']);

	}

	/** CL-11 : à taux nul, le capital se partage en parts égales et la dernière échéance solde le reliquat. */
	public function testZeroRate(): void {

		$eLoan = $this->loan(['capital' => 10000.0, 'rate' => 0.0, 'dues' => 60, 'firstDueAt' => '2026-02-01']);

		$table = ScheduleLib::computeTable($eLoan, new \Collection());

		$this->assertEquals(60, count($table));

		foreach(array_slice($table, 0, 59) as $row) {
			$this->assertEquals(166.67, $row['total']);
			$this->assertEquals(0.0, $row['interest']);
		}

		$this->assertEquals(166.47, $table[59]['total']);
		$this->assertEquals(0.0, $table[59]['remaining']);

	}

	public function testConstantPrincipal(): void {

		$eLoan = $this->loan(['capital' => 12000.0, 'rate' => 2.0, 'dues' => 12, 'firstDueAt' => '2026-01-15', 'method' => Loan::CONSTANT_PRINCIPAL]);

		$table = ScheduleLib::computeTable($eLoan, new \Collection());

		$this->assertEquals(20.0, $table[0]['interest']);
		$this->assertEquals(1000.0, $table[0]['principal']);
		$this->assertEquals(1000.0, $table[11]['principal']);
		$this->assertEquals(1001.67, $table[11]['total']);
		$this->assertEquals(0.0, $table[11]['remaining']);

	}

	/** In fine, trimestriel : les intérêts à chaque échéance, le capital à la dernière ; une échéance au 31 tombe au 30 juin. */
	public function testBullet(): void {

		$eLoan = $this->loan(['capital' => 10000.0, 'rate' => 3.0, 'dues' => 4, 'firstDueAt' => '2026-03-31', 'frequency' => Loan::QUARTERLY, 'method' => Loan::BULLET]);

		$table = ScheduleLib::computeTable($eLoan, new \Collection());

		$this->assertEquals(['2026-03-31', '2026-06-30', '2026-09-30', '2026-12-31'], array_column($table, 'date'));
		$this->assertEquals([75.0, 75.0, 75.0, 75.0], array_column($table, 'interest'));
		$this->assertEquals([0.0, 0.0, 0.0, 10000.0], array_column($table, 'principal'));
		$this->assertEquals(10000.0, $table[2]['remaining']);

	}

	/**
	 * CL-21 : un différé total ajoute les intérêts au capital, l'échéance n'est alors que l'assurance ; le
	 * capital grossi s'amortit ensuite sur les échéances restantes.
	 */
	public function testTotalDeferral(): void {

		$eLoan = $this->loan(['capital' => 10000.0, 'rate' => 1.2, 'dues' => 12, 'firstDueAt' => '2026-01-10', 'deferral' => 2, 'deferralType' => Loan::TOTAL, 'insurance' => 4.5]);

		$table = ScheduleLib::computeTable($eLoan, new \Collection());

		$this->assertEquals(10.0, $table[0]['interest']);
		$this->assertEquals(-10.0, $table[0]['principal']);
		$this->assertEquals(4.5, $table[0]['total']);
		$this->assertEquals(10010.0, $table[0]['remaining']);
		$this->assertEquals(10.01, $table[1]['interest']);
		$this->assertEquals(10020.01, $table[1]['remaining']);
		$this->assertEquals(10.02, $table[2]['interest']);
		$this->assertEquals(997.50, $table[2]['principal']);
		$this->assertEquals(1012.02, $table[2]['total']);
		$this->assertEquals(9022.51, $table[2]['remaining']);
		$this->assertEquals(1006.50, $table[11]['principal']);
		$this->assertEquals(0.0, $table[11]['remaining']);

	}

	/** CL-19 : une première échéance au 31 garde son jour quand le mois le permet, sans dériver. */
	public function testEndOfMonth(): void {

		$this->assertEquals('2026-02-28', ScheduleLib::getDueDate('2026-01-31', 1));
		$this->assertEquals('2026-03-31', ScheduleLib::getDueDate('2026-01-31', 2));
		$this->assertEquals('2026-04-30', ScheduleLib::getDueDate('2026-01-31', 3));
		$this->assertEquals('2028-02-29', ScheduleLib::getDueDate('2026-01-31', 25));
		$this->assertEquals('2027-01-31', ScheduleLib::getDueDate('2026-01-31', 12));

	}

	/** CL-16 : 300 échéances, soit 25 ans, se calculent jusqu'au bout et soldent le capital. */
	public function testLongLoan(): void {

		$eLoan = $this->loan(['capital' => 150000.0, 'rate' => 2.5, 'dues' => 300, 'firstDueAt' => '2026-01-05']);

		$table = ScheduleLib::computeTable($eLoan, new \Collection());

		$this->assertEquals(300, count($table));
		$this->assertEquals(672.93, $table[0]['total']);
		$this->assertEquals('2050-12-05', $table[299]['date']);
		$this->assertEquals(670.91, $table[299]['total']);
		$this->assertEquals(0.0, $table[299]['remaining']);

	}

	public function testRemainingAroundRelease(): void {

		[$eLoan, $table] = $this->principal();

		$this->assertEquals(0.0, ScheduleLib::getRemainingAt($eLoan, $table, '2022-04-14'));
		$this->assertEquals(21000.0, ScheduleLib::getRemainingAt($eLoan, $table, '2022-04-15'));
		$this->assertEquals(0.0, ScheduleLib::getRemainingAt($eLoan, $table, '2040-01-01'));
		$this->assertEquals([], ScheduleLib::getNextAfter($table, '2032-04-15'));
		$this->assertEquals('2026-11-15', ScheduleLib::getNextAfter($table, '2026-10-22')['date']);

	}

	public function testGroupByYear(): void {

		[$eLoan, $table] = $this->utilitaire();

		$years = ScheduleLib::groupByYear($eLoan, $table);

		$this->assertEquals([2022, 2023, 2024, 2025, 2026], array_keys($years));
		$this->assertEquals(9, count($years[2022]['rows']));
		$this->assertEquals(3, count($years[2026]['rows']));
		$this->assertEquals(427.84, $years[2025]['remaining']);
		$this->assertEquals(0.0, $years[2026]['remaining']);

	}

	/**
	 * Le prêt des cas du recalage et du solde : 12 000 € à 3 % sur 24 mensualités constantes, débloqué le
	 * 01/01/2026. L'échéance vaut 12 000 × 0,25 % / (1 − 1,0025^−24) = 515,77 € (spec, règle 8), et le
	 * capital restant dû après la sixième, le 15/06/2026, 9 067,11 €.
	 */
	private function revised(): Loan {
		return $this->loan(['capital' => 12000.0, 'rate' => 3.0, 'dues' => 24, 'firstDueAt' => '2026-01-15']);
	}

	/**
	 * CL-09 : le taux variable se recale à sa date de révision. Avant, le taux du contrat vaut ; après,
	 * l'intérêt se compte au nouveau taux, 9 067,11 × 4 % / 12 = 30,22 €, et l'échéance se recalcule sur les
	 * dix-huit qui restent : 9 067,11 × 0,333 % / (1 − 1,00333^−18) = 519,83 €.
	 */
	public function testRateRevised(): void {

		$eLoan = $this->revised();

		$table = ScheduleLib::computeTable($eLoan, new \Collection());

		$this->assertEquals(515.77, $table[0]['total'], 'l\'échéance du contrat à 3 %');
		$this->assertEquals(9067.11, $table[5]['remaining'], 'le capital restant dû au 15/06/2026');

		$cRealignment = new \Collection([
			new Realignment(['date' => '2026-06-15', 'capital' => 9067.11, 'rate' => 4.0, 'dues' => NULL]),
		]);

		$table = ScheduleLib::computeTable($eLoan, $cRealignment);

		$this->assertEquals(24, count($table), 'le nombre d\'échéances ne change pas');
		$this->assertEquals(23.90, $table[5]['interest'], 'la sixième échéance reste à 3 %');
		$this->assertEquals(30.22, $table[6]['interest'], 'la septième passe à 4 %');
		$this->assertEquals(519.83, $table[6]['total'], 'l\'échéance se recalcule sur les dix-huit qui restent');
		$this->assertEquals(18, $table[6]['realigned']['dues'], 'la ligne du recalage dit combien d\'échéances restent');
		$this->assertEquals(0.0, $table[23]['remaining'], 'la dernière solde l\'emprunt');

		$this->assertEquals(3.0, ScheduleLib::getRateAt($eLoan, $cRealignment, '2026-06-15'), 'le jour du recalage, le taux du contrat court encore');
		$this->assertEquals(4.0, ScheduleLib::getRateAt($eLoan, $cRealignment, '2026-06-16'), 'le lendemain, le nouveau');

	}

	/**
	 * CL-07 : un remboursement anticipé partiel se recale sur le capital qui reste après le versement, ici
	 * 6 000 € sur douze échéances : 6 000 × 0,25 % / (1 − 1,0025^−12) = 508,16 €, la dernière le 15/06/2027.
	 */
	public function testPartialRepayment(): void {

		$table = ScheduleLib::computeTable($this->revised(), new \Collection([
			new Realignment(['date' => '2026-06-15', 'capital' => 6000.0, 'rate' => NULL, 'dues' => 12]),
		]));

		$this->assertEquals(18, count($table), 'six échéances passées et douze qui restent');
		$this->assertEquals(15.0, $table[6]['interest'], 'l\'intérêt repart du capital recalé');
		$this->assertEquals(508.16, $table[6]['total'], 'l\'échéance se recalcule');
		$this->assertEquals('2027-06-15', $table[17]['date'], 'la dernière échéance avance');
		$this->assertEquals(0.0, $table[17]['remaining'], 'et solde l\'emprunt');

	}

	/**
	 * CL-08 : soldé le 20/06/2026, l'emprunt n'a plus d'échéance ensuite, et rembourse ce jour-là en une
	 * fois les 9 067,11 € qu'il devait encore, sans intérêt ni assurance.
	 */
	public function testSettlement(): void {

		$eLoan = $this->revised();
		$eLoan['insurance'] = 5.0;
		$eLoan['endedAt'] = '2026-06-20';

		$table = ScheduleLib::computeTable($eLoan, new \Collection());

		$this->assertEquals(7, count($table), 'six échéances et le solde');
		$this->assertEquals(['position' => 7, 'date' => '2026-06-20', 'interest' => 0.0, 'principal' => 9067.11, 'insurance' => 0.0, 'total' => 9067.11, 'remaining' => 0.0, 'deferral' => FALSE, 'realigned' => [], 'settlement' => TRUE], $table[6], 'la ligne du solde');
		$this->assertEquals(12000.0, round(array_sum(array_column($table, 'principal')), 2), 'tout le capital est remboursé');
		$this->assertEquals(9067.11, ScheduleLib::getRemainingAt($eLoan, $table, '2026-06-19'), 'la veille, l\'emprunt doit encore');
		$this->assertEquals(0.0, ScheduleLib::getRemainingAt($eLoan, $table, '2026-06-20'), 'le jour du solde, plus rien');
		$this->assertEquals(0.0, ScheduleLib::getRemainingAt($eLoan, ScheduleLib::computeTable($this->revised(), new \Collection()), '2026-07-01'), 'même lu sur le tableau du contrat');
		$this->assertEquals(9067.11, ScheduleLib::getRemainingAtSettlement($eLoan, new \Collection(), '2026-06-20'), 'ce que le panneau du solde annonce');
		$this->assertEquals(520.77, ScheduleLib::getContractPayment($eLoan), 'l\'échéance du contrat, assurance comprise, ignore le solde');

		// Soldé le jour d'une échéance, l'emprunt la paie puis rembourse le reste ; soldé avant la première, il rend son capital
		$eLoan['endedAt'] = '2026-06-15';
		$this->assertEquals(9067.11, ScheduleLib::computeTable($eLoan, new \Collection())[6]['principal'], 'le jour d\'une échéance');

		$eLoan['endedAt'] = '2026-01-10';
		$table = ScheduleLib::computeTable($eLoan, new \Collection());
		$this->assertEquals(1, count($table), 'avant la première échéance');
		$this->assertEquals(12000.0, $table[0]['principal'], 'tout le capital');
		$this->assertEquals(520.77, ScheduleLib::getContractPayment($eLoan), 'l\'échéance du contrat, même soldé avant la première');

		// Soldé pendant son différé, le Prêt principal garde l'échéance de son contrat, celle d'après le différé
		[$eLoanDeferral] = $this->principal();
		$eLoanDeferral['endedAt'] = $eLoanDeferral['firstDueAt'];
		$this->assertEquals(192.27, ScheduleLib::getContractPayment($eLoanDeferral), 'soldé pendant le différé');

		$this->assertEquals(18, ScheduleLib::countDuesAfter(ScheduleLib::computeTable($this->revised(), new \Collection()), '2026-06-15'), 'les échéances qui restent après une date, la ligne du solde à part');
		$this->assertEquals(0, ScheduleLib::countDuesAfter($table, '2026-01-10'), 'aucune échéance après un solde');

	}

	/**
	 * Le prêt des cas mois par mois : 12 000 € à 1,2 % en capital constant sur douze mensualités, débloqué le
	 * 15/01/2026. Chaque échéance rembourse 1 000 € (A / n, spec, règle 8) et porte un intérêt de capital
	 * restant dû × 1,2 % / 12 (règle 7) : 12 € à la première, puis un euro de moins à chacune.
	 */
	private function monthly(array $values = []): Loan {

		return $this->loan($values + [
			'capital' => 12000.0,
			'rate' => 1.2,
			'dues' => 12,
			'method' => Loan::CONSTANT_PRINCIPAL,
			'releasedAt' => '2026-01-15',
			'firstDueAt' => '2026-02-15',
			'insurance' => 3.0,
			'fees' => 150.0,
			'endedAt' => NULL,
			'cRealignment' => new \Collection(),
		]);

	}

	public function testByMonths(): void {

		$months = ScheduleLib::getByMonths(new \Collection([$this->monthly()]), '2026-01-01', '2026-12-31');

		$this->assertEquals(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'], array_keys($months), 'chaque mois de la période');
		$this->assertEquals(['interest' => 0.0, 'principal' => 0.0, 'insurance' => 0.0, 'released' => 12000.0, 'fees' => 150.0], $months['2026-01'], 'janvier : le déblocage et ses frais de dossier, aucune échéance');
		$this->assertEquals(['interest' => 12.0, 'principal' => 1000.0, 'insurance' => 3.0, 'released' => 0.0, 'fees' => 0.0], $months['2026-02'], 'février : la première échéance');
		$this->assertEquals(2.0, $months['2026-12']['interest'], 'décembre : la onzième échéance, sur 2 000 € restant dus');
		$this->assertEquals(77.0, round(array_sum(array_column($months, 'interest')), 2), 'les onze échéances de 2026 : 12 + 11 + … + 2');
		$this->assertEquals(11000.0, round(array_sum(array_column($months, 'principal')), 2), 'onze fois 1 000 €');
		$this->assertEquals(33.0, round(array_sum(array_column($months, 'insurance')), 2), 'onze fois l\'assurance');

	}

	/** Une période à cheval sur deux années : la dernière échéance de janvier 2027 y tombe, le déblocage non. */
	public function testByMonthsAcrossYears(): void {

		$months = ScheduleLib::getByMonths(new \Collection([$this->monthly()]), '2026-07-01', '2027-06-30');

		$this->assertEquals(12, count($months), 'douze mois');
		$this->assertEquals('2027-06', array_key_last($months), 'jusqu\'en juin 2027');
		$this->assertEquals(28.0, round(array_sum(array_column($months, 'interest')), 2), 'de juillet 2026 à janvier 2027 : 7 + 6 + … + 1');
		$this->assertEquals(0.0, round(array_sum(array_column($months, 'released')), 2), 'le déblocage est hors de la période');
		$this->assertEquals(['interest' => 0.0, 'principal' => 0.0, 'insurance' => 0.0, 'released' => 0.0, 'fees' => 0.0], $months['2027-02'], 'plus rien après la dernière échéance');

	}

	/** CL-08 : un emprunt soldé le 20/06 n'a plus d'échéance ensuite, et rembourse ce jour-là ce qu'il devait encore. */
	public function testByMonthsSettled(): void {

		$months = ScheduleLib::getByMonths(new \Collection([$this->monthly(['endedAt' => '2026-06-20'])]), '2026-01-01', '2026-12-31');

		$this->assertEquals(50.0, round(array_sum(array_column($months, 'interest')), 2), 'les cinq échéances jusqu\'en juin : 12 + 11 + 10 + 9 + 8');
		$this->assertEquals(8000.0, $months['2026-06']['principal'], 'juin : l\'échéance et les 7 000 € restant dus au solde');
		$this->assertEquals(12000.0, round(array_sum(array_column($months, 'principal')), 2), 'tout le capital est remboursé');
		$this->assertEquals(['interest' => 0.0, 'principal' => 0.0, 'insurance' => 0.0, 'released' => 0.0, 'fees' => 0.0], $months['2026-07'], 'plus rien après le solde');

	}

	/** Deux emprunts s'additionnent mois par mois ; un emprunt remboursé avant la période laisse des mois à zéro. */
	public function testByMonthsSum(): void {

		$cLoan = new \Collection([
			$this->monthly(),
			$this->monthly(['releasedAt' => '2024-01-15', 'firstDueAt' => '2024-02-15', 'fees' => NULL]),
		]);

		$months = ScheduleLib::getByMonths($cLoan, '2026-01-01', '2026-12-31');

		$this->assertEquals(77.0, round(array_sum(array_column($months, 'interest')), 2), 'seul le premier prêt a des échéances en 2026');
		$this->assertEquals(150.0, round(array_sum(array_column($months, 'fees')), 2), 'seul le premier prêt a des frais en 2026');

		$months = ScheduleLib::getByMonths(new \Collection([$this->monthly(), $this->monthly()]), '2026-01-01', '2026-12-31');

		$this->assertEquals(24.0, $months['2026-02']['interest'], 'deux premières échéances le même mois');
		$this->assertEquals(24000.0, $months['2026-01']['released'], 'deux déblocages le même mois');

	}

}
?>
