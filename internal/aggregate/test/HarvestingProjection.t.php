<?php
namespace aggregate;

/**
 * Les récoltes qu'une ferme donne à la carte (`HarvestingProjectionLib::getByStructure()`) : une ligne par espèce de
 * référence et par jour de récolte, lue dans `series\Harvest` de la ferme. Le décor est celui des tests du planning
 * (`\series\SeriesFixtureTest`), posé dans la transaction du cas sur la structure du décor : son espèce, sa culture,
 * son intervention de récolte et sa récolte du jour.
 *
 * La sélection des fermes (âge, consentement, ferme école, outre-mer) est commune aux deux projections et éprouvée
 * par PlantingProjection.t.php.
 *
 * Lancement : dev/test package=aggregate file=HarvestingProjection
 */
class HarvestingProjectionTest extends \series\SeriesFixtureTest {

	private const PLANT_REFERENCE = 'tomate';

	/**
	 * Une espèce de la ferme rattachée à une espèce du référentiel partagé.
	 */
	private function createPlantReferenced(): \plant\Plant {

		$ePlant = new \plant\Plant([
			'name' => 'Espèce de la carte '.uniqid(),
			'structure' => $this->eStructure,
			'cycle' => \plant\Plant::ANNUAL,
			'reference' => $this->getPlantShared(self::PLANT_REFERENCE)
		]);

		\plant\PlantLib::create($ePlant);

		return $ePlant;

	}

	/**
	 * Une intervention de récolte encore à faire : la récolte du jour s'écrit sur elle avant qu'elle soit cochée.
	 */
	private function createTaskHarvestTodo(\series\Cultivation $eCultivation): \series\Task {

		$eTask = new \series\Task([
			'structure' => $this->eStructure,
			'series' => $eCultivation['series'],
			'cultivation' => $eCultivation,
			'plant' => $eCultivation['plant'],
			'action' => $this->getAction(ACTION_RECOLTE),
			'category' => $this->getCategoryCulture(),
			'status' => \series\Task::TODO,
			'plannedWeek' => \Clock::week(),
			'harvest' => NULL,
			'harvestUnit' => $eCultivation['mainUnit'],
			'repeatMaster' => new \series\Repeat(),
		]);

		\series\TaskLib::create($eTask);

		return $eTask;

	}

	private function getRows(): array {
		return HarvestingProjectionLib::getByStructure($this->eStructure, [\Clock::week()]);
	}

	private function getDays(array $rows, int $reference): array {

		$days = [];

		foreach($rows as $row) {
			if($row['plant']['id'] === $reference) {
				$days[] = $row['date'];
			}
		}

		sort($days);

		return $days;

	}

	/**
	 * La structure du décor sert aussi aux recettes dans Chrome, où une récolte de l'espèce peut avoir été saisie :
	 * seuls comptent les jours que le cas ajoute, et un jour déjà pris ne prouverait rien, ce que le cas dit.
	 */
	private function assertSameDaysAdded(array $daysBefore, array $daysAdded, array $daysAfter, string $message): void {

		$this->assertEquals([], array_values(array_intersect($daysAdded, $daysBefore)), 'le décor n\'a pas déjà de récolte de l\'espèce ces jours-là : sinon le cas ne prouve rien');

		$daysExpected = array_values(array_unique(array_merge($daysBefore, $daysAdded)));
		sort($daysExpected);

		$this->assertEquals($daysExpected, $daysAfter, $message);

	}

	public function testHarvestOfATaskStillToDoCountsAtItsDay(): void {

		if(
			$this->requireAction(ACTION_RECOLTE) === FALSE or
			$this->requirePlantShared(self::PLANT_REFERENCE) === FALSE
		) {
			return;
		}

		$this->setClock('2026-11-25 12:00:00');

		$ePlant = $this->createPlantReferenced();
		$eCultivation = $this->createCultivation(ePlant: $ePlant);
		$eTask = $this->createTaskHarvestTodo($eCultivation);

		$reference = $this->getPlantShared(self::PLANT_REFERENCE)['id'];
		$daysBefore = $this->getDays($this->getRows(), $reference);

		$this->createHarvest($eTask, 3.0, '2026-11-24');

		$this->assertEquals(\series\Task::TODO, \series\Task::model()->select('status')->whereId($eTask)->get()['status'], 'l\'intervention de récolte est encore à faire');

		$this->assertSameDaysAdded($daysBefore, ['2026-11-24'], $this->getDays($this->getRows(), $reference), 'la récolte d\'une intervention à faire compte à son jour, sous l\'espèce de référence');

	}

	public function testHarvestOfAPlantWithoutReferenceIsLeftOut(): void {

		if($this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$this->setClock('2026-11-25 12:00:00');

		$ePlant = $this->createPlant();
		$eCultivation = $this->createCultivation(ePlant: $ePlant);
		$eTask = $this->createTaskHarvest($eCultivation, \Clock::week(), '2026-11-24');

		// La structure du décor peut avoir ses propres récoltes de la semaine : seul compte ce que celle-ci ajoute.
		$rowsBefore = $this->getRows();

		$this->createHarvest($eTask, 3.0, '2026-11-24');

		$this->assertEquals(1, \series\Harvest::model()->whereTask($eTask)->count(), 'la récolte du jour est écrite');
		$this->assertEquals($rowsBefore, $this->getRows(), 'la récolte d\'une espèce sans référence ne donne aucune ligne');

	}

	public function testThreeHarvestsTheSameDayGiveOneLine(): void {

		if(
			$this->requireAction(ACTION_RECOLTE) === FALSE or
			$this->requirePlantShared(self::PLANT_REFERENCE) === FALSE
		) {
			return;
		}

		$this->setClock('2026-11-25 12:00:00');

		$ePlant = $this->createPlantReferenced();
		$eCultivation = $this->createCultivation(ePlant: $ePlant);
		$eTask = $this->createTaskHarvest($eCultivation, \Clock::week(), '2026-11-24');

		$reference = $this->getPlantShared(self::PLANT_REFERENCE)['id'];
		$daysBefore = $this->getDays($this->getRows(), $reference);

		$this->createHarvest($eTask, 1.0, '2026-11-23');
		$this->createHarvest($eTask, 1.0, '2026-11-24');
		$this->createHarvest($eTask, 1.0, '2026-11-24');

		$this->assertSameDaysAdded($daysBefore, ['2026-11-23', '2026-11-24'], $this->getDays($this->getRows(), $reference), 'une ligne par jour de récolte, quel que soit le nombre de récoltes du jour');

	}

}
?>
