<?php
namespace series;

/**
 * Les filtres `season` et `action` de `taskList` (production/series/api/Task_0_1beta.a.php), qui lisent les semis en
 * pépinière et les plantations d'une saison comme la pépinière les lit (`NurseryLib::getWeeks()`). Une intervention
 * hors série n'a pas de saison et sort du filtre `season`.
 *
 * Lancement : dev/test package=series file=TaskListFilterApi
 */
class TaskListFilterApiTest extends SeriesFixtureTest {

	public function testSeasonAndAction(): void {

		if(
			$this->requireAction(ACTION_PLANTATION) === FALSE or
			$this->requireAction(ACTION_SEMIS_PEPINIERE) === FALSE
		) {
			return;
		}

		$season = $this->getSeason();

		$eCultivation = $this->getCultivation();
		$eTaskPlantation = $this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $season.'-W14');
		$eTaskSeedling = $this->createTask($eCultivation, ACTION_SEMIS_PEPINIERE, Task::DONE, $season.'-W10');

		$eCultivationOther = $this->createCultivation($this->createSeries('Série d\'une autre saison', $season - 1));
		$eTaskOther = $this->createTask($eCultivationOther, ACTION_PLANTATION, Task::TODO, ($season - 1).'-W14');

		$ids = [$eTaskPlantation['id'], $eTaskSeedling['id'], $eTaskOther['id']];

		$read = function(array $get) use($ids): array {

			$response = $this->callApi('GET', 'taskList', get: $get + ['ids' => $ids]);

			$this->assertEquals(200, $response['status'], json_encode($get));

			$list = array_column($response['body']['list'], 'id');
			sort($list);

			return $list;

		};

		$sorted = function(array $list): array {
			sort($list);
			return $list;
		};

		$this->assertEquals($sorted([$eTaskPlantation['id'], $eTaskSeedling['id']]), $read(['season' => $season]), 'la saison');
		$this->assertEquals($sorted([$eTaskPlantation['id'], $eTaskOther['id']]), $read(['action' => $this->getAction(ACTION_PLANTATION)['id']]), 'l\'action');
		$this->assertEquals([$eTaskPlantation['id']], $read(['season' => $season, 'action' => $this->getAction(ACTION_PLANTATION)['id']]), 'la saison et l\'action');
		$this->assertEquals($sorted($ids), $read(['season' => '', 'action' => '']), 'des filtres vides valent des filtres absents');

	}

	public function testRefused(): void {

		foreach(['season' => 'deux mille', 'action' => 'plantation'] as $name => $value) {

			$response = $this->callApi('GET', 'taskList', get: [$name => $value]);

			$this->assertEquals(400, $response['status'], $name);

		}

	}

	/** Le filtre d'action reste borné à la structure de la clé : l'intervention d'une autre structure sous la même action n'en sort pas. */
	public function testActionStaysInTheStructure(): void {

		if($this->requireStructureForeign() === FALSE) {
			return;
		}

		$eTaskForeign = $this->createTaskForeign();

		$response = $this->callApi('GET', 'taskList', get: ['action' => $eTaskForeign['action']['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertFalse(in_array($eTaskForeign['id'], array_column($response['body']['list'] ?? [], 'id'), TRUE), 'l\'intervention de l\'autre structure');

	}

}
?>
