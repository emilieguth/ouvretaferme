<?php
namespace series;

/**
 * Les totaux de la structure sur une période, par espèce de référence (`HarvestLib::getKilosByReferences()`) et par
 * catégorie de travail (`TimesheetLib::getTimeByCategories()`), que les repères d'un projet de la communauté lisent le
 * jour et la nuit.
 *
 * Les deux requêtes imposent l'index (structure, date), pour la raison de `TimesheetWeeksTest` : le test vérifie que la
 * requête jouée porte l'option, que le nom imposé désigne bien (structure, date) dans la base connectée, et que
 * l'`EXPLAIN` lit une plage de cet index.
 *
 * Les saisies du décor tombent en 2037, où la structure hôte n'a rien saisi : les totaux ne sont que les siens.
 *
 * Lancement : dev/test package=series file=SeriesTotals
 */
class SeriesTotalsTest extends SeriesFixtureTest {

	const FROM = '2037-03-01';
	const TO = '2037-03-31';

	private function requireDecor(): bool {

		return (
			$this->requireMember() and
			$this->requireAction(ACTION_PLANTATION) and
			$this->requireAction(ACTION_RECOLTE) and
			$this->requirePlantShared('tomate')
		);

	}

	// Une copie de l'espèce partagée, comme la structure en crée une en choisissant une espèce du référentiel.
	private function createPlantCopy(): \plant\Plant {

		$ePlantReference = $this->getPlantShared('tomate');

		$ePlant = new \plant\Plant([
			'name' => $ePlantReference['name'].' du décor '.uniqid(),
			'structure' => $this->eStructure,
			'reference' => $ePlantReference,
			'family' => $ePlantReference['family'],
			'cycle' => \plant\Plant::ANNUAL,
		]);

		\plant\PlantLib::create($ePlant);

		return $ePlant;

	}

	/**
	 * Les kilos se rangent sous l'espèce de référence de l'intervention ; une espèce propre, une autre unité, un jour hors
	 * de la plage et un total ramené à zéro ne comptent pas.
	 */
	public function testKilosByReferences(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		// Une récolte ne se saisit pas dans le futur : le cas se tient au lendemain de la période.
		$this->setClock('2037-04-15 12:00:00');

		$eCultivationCopy = $this->createCultivation($this->createSeries(), $this->createPlantCopy());
		$eTaskCopy = $this->createTaskHarvest($eCultivationCopy, '2037-W10', '2037-03-05');

		$this->createHarvest($eTaskCopy, 12.5, '2037-03-05');
		$this->createHarvest($eTaskCopy, 3.0, '2037-03-20');
		$this->createHarvest($eTaskCopy, 40.0, '2037-04-02');

		// Sans build() : une récolte en bottes sur la même intervention, que l'écran n'écrit qu'en changeant son unité.
		$eHarvestBunch = new Harvest(['structure' => $this->eStructure, 'series' => $eTaskCopy['series'], 'cultivation' => $eTaskCopy['cultivation'], 'task' => $eTaskCopy, 'quantity' => 9.0, 'unit' => Harvest::BUNCH, 'date' => '2037-03-06', 'week' => toWeek('2037-03-06'), 'createdBy' => $this->getMember()]);
		Harvest::model()->insert($eHarvestBunch);

		// L'espèce propre du décor, sans référence
		$eTaskOwn = $this->createTaskHarvest(week: '2037-W10', date: '2037-03-05');
		$this->createHarvest($eTaskOwn, 7.0, '2037-03-05');

		$this->assertEquals(
			[$this->getPlantShared('tomate')['id'] => 15.5],
			HarvestLib::getKilosByReferences($this->eStructure, self::FROM, self::TO),
			'les kilos de mars 2037 sous l\'espèce de référence, sans l\'espèce propre ni le jour d\'avril'
		);

		// Deux corrections négatives, chacune sur son jour, ramènent le total à zéro : l'espèce n'est plus rendue
		$this->createHarvest($eTaskCopy, -12.5, '2037-03-05');
		$this->createHarvest($eTaskCopy, -3.0, '2037-03-20');

		$this->assertEquals([], HarvestLib::getKilosByReferences($this->eStructure, self::FROM, self::TO), 'un total nul n\'est pas rendu');

	}

	/**
	 * Le temps se range sous le `fqn` de la catégorie de l'intervention, celui d'une catégorie propre sous `''` ; un temps
	 * nul et un jour hors de la plage ne comptent pas.
	 */
	public function testTimeByCategories(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eTask = $this->createTask();

		$this->createTimesheet($eTask, 1.5, '2037-03-05');
		$this->createTimesheet($eTask, 2.0, '2037-03-12');
		$this->createTimesheet($eTask, 0.0, '2037-03-13');
		$this->createTimesheet($eTask, 4.0, '2037-04-02');

		$expected = [CATEGORIE_CULTURE => 3.5];

		if(\work\Category::model()->whereStructure($this->eStructure)->count() < \work\WorkSetting::CATEGORIES_LIMIT) {

			// Sans build() : le nom suffit au cas, et la catégorie propre est celle que l'écran crée, sans `fqn`.
			$eCategory = new \work\Category(['structure' => $this->eStructure, 'name' => 'Catégorie du décor '.uniqid(), 'fqn' => NULL]);
			\work\CategoryLib::create($eCategory);

			$eTaskOwn = $this->createTask();
			$eTaskOwn['category'] = $eCategory;
			TaskLib::update($eTaskOwn, ['category']);

			$this->createTimesheet($eTaskOwn, 2.0, '2037-03-06');

			$expected[''] = 2.0;

		}

		$this->assertEquals($expected, TimesheetLib::getTimeByCategories($this->eStructure, self::FROM, self::TO), 'le temps de mars 2037 sous la catégorie de culture, et sous \'\' celui de la catégorie propre');

	}

	public function testKilosQueryForcesTheDateIndex(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->assertForcedIndex(Harvest::model(), '`seriesHarvest`', 'seriesHarvest_index_0', fn() => HarvestLib::getKilosByReferences($this->eStructure, self::FROM, self::TO));

	}

	public function testTimeQueryForcesTheDateIndex(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->assertForcedIndex(Timesheet::model(), '`seriesTimesheet`', 'seriesTimesheet_index_0', fn() => TimesheetLib::getTimeByCategories($this->eStructure, self::FROM, self::TO));

	}

	/**
	 * La requête jouée impose `$index`, ce nom désigne (structure, date) dans la base connectée, et l'`EXPLAIN` de la
	 * requête jouée lit une plage de cet index. Forme de `TimesheetWeeksTest::testQueryForcesTheDateIndex()`.
	 */
	private function assertForcedIndex(\ModuleModel $mModule, string $table, string $index, \Closure $read): void {

		$columns = [];

		foreach($mModule->pdo()->query('SHOW INDEX FROM `'.$mModule->getDatabase().'`.`'.$mModule->getTable().'`')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
			if($row['Key_name'] === $index) {
				$columns[(int)$row['Seq_in_index']] = $row['Column_name'];
			}
		}

		ksort($columns);

		$this->assertEquals(['structure', 'date'], array_values($columns), $index.' porte (structure, date) dans '.$mModule->getDatabase());

		// Le relevé des requêtes ne garde une requête rapide qu'à sa deuxième exécution
		\Database::setServerTiming(TRUE);

		try {
			$read();
			$read();
			$statements = \Database::getStatements();
		} finally {
			\Database::setServerTiming(FALSE);
		}

		$played = array_values(array_filter(
			array_column($statements, 'statement'),
			fn(string $sql) => (str_contains($sql, $table) and str_contains($sql, "'".self::FROM."'") and str_contains($sql, 'GROUP BY'))
		));

		if($this->assertEquals(1, count($played), 'la requête est au relevé des requêtes') === FALSE) {
			return;
		}

		$sql = $played[0];

		$this->assertTrue(str_contains($sql, 'FORCE INDEX(`'.$index.'`)'), 'la requête impose '.$index.' : '.$sql);

		$rows = $mModule->pdo()->query('EXPLAIN '.$sql)->fetchAll(\PDO::FETCH_ASSOC);

		$this->assertEquals($index, $rows[0]['key'], 'la lecture passe par '.$index.' : '.json_encode($rows));
		$this->assertEquals('range', $rows[0]['type'], 'la lecture est une plage de dates : '.json_encode($rows));

	}

}
?>
