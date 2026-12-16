<?php
namespace series;

/**
 * Les trois requêtes seriesTask du plan d'assolement (récolte par série, semis et
 * plantation par culture, outils pour le filtre) sont devenues une seule, répartie
 * en PHP par TaskLib::spreadForSoil(). Ce test compare la répartition à la base.
 *
 * Le plan est celui du décor (`SeriesFixtureTest`), posé dans la transaction de la méthode : une
 * parcelle à lui, une planche, une série placée à deux cultures. Le test ne lit que cette parcelle,
 * et ce que les autres classes du paquet laissent sur la structure hôte n'y entre pas.
 *
 * Lancement : dev/test package=series file=SoilTaskSpread
 */
class SoilTaskSpreadTest extends SeriesFixtureTest {

	public function testSpread(): void {

		if($this->requireAction(ACTION_SEMIS_DIRECT) === FALSE or $this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$season = $this->getSeason();

		$eZone = $this->createZone();
		$eBed = $this->createBed($this->createPlot($eZone));

		$eSeries = $this->createSeriesBed();
		$this->createPlace($eSeries, $eBed, 10);

		// Une intervention faite passe devant une intervention à faire plus tardive, et seules les deux
		// actions d'implantation comptent : la récolte reste hors de la culture.
		$eCultivationDone = $this->createCultivation($eSeries);
		$this->createTask($eCultivationDone, ACTION_SEMIS_DIRECT, Task::DONE, $season.'-W10');
		$this->createTask($eCultivationDone, ACTION_PLANTATION, Task::TODO, $season.'-W15');
		$this->createTaskHarvest($eCultivationDone, $season.'-W08');

		$eCultivationTodo = $this->createCultivation($eSeries, $this->createPlant());
		$this->createTask($eCultivationTodo, ACTION_PLANTATION, Task::TODO, $season.'-W20');
		$this->createTask($eCultivationTodo, ACTION_PLANTATION, Task::TODO, $season.'-W18');

		$cZone = \map\ZoneLib::getByStructure($this->eStructure, season: $season)->find(fn(\map\Zone $eZoneFound) => $eZoneFound->is($eZone));
		\map\PlotLib::putFromZoneWithSeries($this->eStructure, $cZone, $season, [$season + 1, $season, $season - 1], onlySeries: TRUE);

		$weeks = [];

		foreach($cZone as $eZoneFound) {
			foreach($eZoneFound['cPlot'] as $ePlot) {
				foreach($ePlot['cBed'] as $eBedFound) {
					foreach($eBedFound['cPlace'] as $ePlace) {

						$eSeriesFound = $ePlace['series'];

						if($eSeriesFound->empty()) {
							continue;
						}

						$this->assertTrue($eSeriesFound['cTask'] instanceof \Collection);
						$this->assertTrue($eSeriesFound['cTaskSoil'] instanceof \Collection);

						foreach($eSeriesFound['cCultivation'] as $eCultivation) {

							$this->assertTrue($eCultivation['cTask'] instanceof \Collection);

							$expected = Task::model()
								->select(['plannedWeek', 'doneWeek', 'status'])
								->whereCultivation($eCultivation)
								->whereAction('IN', \work\ActionLib::getByStructure($this->eStructure, fqn: [ACTION_SEMIS_DIRECT, ACTION_PLANTATION]))
								->sort(new \Sql('IF(status="'.Task::TODO.'", plannedWeek, doneWeek)'))
								->getCollection();

							$expectedWeek = $expected->empty() ? NULL : (($expected->first()['status'] === Task::TODO) ? $expected->first()['plannedWeek'] : $expected->first()['doneWeek']);

							$this->assertEquals($expectedWeek, $eCultivation['firstTaskWeek'], 'cultivation '.$eCultivation['id']);
							$this->assertEquals($expected->count(), $eCultivation['cTask']->count());

							$weeks[$eCultivation['id']] = [$eCultivation['firstTaskWeek'], $eCultivation['cTask']->count()];

						}

					}
				}
			}
		}

		// La comparaison à la base ne vaut que si la base dit ce que le décor a posé.
		$this->assertEquals([$season.'-W10', 2], $weeks[$eCultivationDone['id']] ?? NULL);
		$this->assertEquals([$season.'-W18', 2], $weeks[$eCultivationTodo['id']] ?? NULL);

	}

}
?>
