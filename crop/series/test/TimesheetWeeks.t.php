<?php
namespace series;

/**
 * Le temps de travail de la structure par semaine (`TimesheetLib::getTimeByWeeks()`), que l'avancement d'un projet de
 * la communauté lit le jour et la nuit.
 *
 * La requête impose l'index (structure, date) : dans la base d'une structure, MySQL lui préfère la clé
 * (structure, plant), qui lit toute la table. Le plan qu'il choisirait sans l'option ne se juge que sur un volume
 * réel, que ce décor n'a pas ; le test vérifie donc que la requête jouée porte l'option, que le nom qu'elle impose
 * désigne bien (structure, date) dans la base connectée, et que l'`EXPLAIN` lit une plage de cet index.
 *
 * Les temps du décor tombent en 2091, où la structure hôte n'a rien saisi : les totaux ne sont que les siens.
 *
 * Lancement : dev/test package=series file=TimesheetWeeks
 */
class TimesheetWeeksTest extends SeriesFixtureTest {

	const FROM = '2091-03-01';
	const TO = '2091-03-31';

	const INDEX = 'seriesTimesheet_index_0';

	private function requireDecor(): bool {

		return ($this->requireMember() and $this->requireAction(ACTION_PLANTATION));

	}

	/**
	 * Une semaine somme ses jours, une semaine au total nul n'est pas rendue, un jour hors de la plage n'est pas
	 * compté.
	 */
	public function testWeeksSumTheirDays(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->createTask();

		$this->createTimesheet($eTask, 1.5, '2091-03-05');
		$this->createTimesheet($eTask, 2.0, '2091-03-06');
		$this->createTimesheet($eTask, 1.0, '2091-03-14');
		$this->createTimesheet($eTask, 0.0, '2091-03-21');
		$this->createTimesheet($eTask, 4.0, '2091-04-02');

		$expected = [];

		foreach(['2091-03-05' => 1.5, '2091-03-06' => 2.0, '2091-03-14' => 1.0] as $date => $time) {
			$expected[toWeek($date)] = ($expected[toWeek($date)] ?? 0.0) + $time;
		}

		$times = TimesheetLib::getTimeByWeeks($this->eStructure, self::FROM, self::TO);

		ksort($times);

		// La semaine du 21, au total nul, n'y est pas
		$this->assertEquals($expected, $times, 'les semaines de mars 2091 et leurs totaux');

	}

	/**
	 * La requête jouée impose `seriesTimesheet_index_0`, ce nom désigne (structure, date) dans la base connectée, et
	 * l'`EXPLAIN` de la requête jouée lit une plage de cet index.
	 */
	public function testQueryForcesTheDateIndex(): void {

		$mTimesheet = Timesheet::model();

		$columns = [];

		foreach($mTimesheet->pdo()->query('SHOW INDEX FROM `'.$mTimesheet->getDatabase().'`.`'.$mTimesheet->getTable().'`')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
			if($row['Key_name'] === self::INDEX) {
				$columns[(int)$row['Seq_in_index']] = $row['Column_name'];
			}
		}

		ksort($columns);

		$this->assertEquals(['structure', 'date'], array_values($columns), self::INDEX.' porte (structure, date) dans '.$mTimesheet->getDatabase());

		// Le relevé des requêtes ne garde une requête rapide qu'à sa deuxième exécution
		\Database::setServerTiming(TRUE);

		try {
			TimesheetLib::getTimeByWeeks($this->eStructure, self::FROM, self::TO);
			TimesheetLib::getTimeByWeeks($this->eStructure, self::FROM, self::TO);
			$statements = \Database::getStatements();
		} finally {
			\Database::setServerTiming(FALSE);
		}

		$played = array_values(array_filter(
			array_column($statements, 'statement'),
			fn(string $sql) => (str_contains($sql, '`seriesTimesheet`') and str_contains($sql, "'".self::FROM."'") and str_contains($sql, 'GROUP BY'))
		));

		if($this->assertEquals(1, count($played), 'la requête de getTimeByWeeks() est au relevé des requêtes') === FALSE) {
			return;
		}

		$sql = $played[0];

		$this->assertTrue(str_contains($sql, 'FORCE INDEX(`'.self::INDEX.'`)'), 'la requête impose '.self::INDEX.' : '.$sql);

		$rows = $mTimesheet->pdo()->query('EXPLAIN '.$sql)->fetchAll(\PDO::FETCH_ASSOC);

		$this->assertEquals(self::INDEX, $rows[0]['key'], 'la lecture passe par '.self::INDEX.' : '.json_encode($rows));
		$this->assertEquals('range', $rows[0]['type'], 'la lecture est une plage de dates : '.json_encode($rows));

	}

}
