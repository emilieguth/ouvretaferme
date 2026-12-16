<?php
namespace planning;

/**
 * « Nouvelle intervention » faite sur plusieurs séries de la même espèce : depuis le 2026-12-08, une récolte faite
 * se crée sans quantité, que le pavé saisit (« + Récolté »), et le temps de chaque personne se partage à parts
 * égales.
 *
 * Lancement : dev/test package=planning file=TaskCreateHarvest
 */
class TaskCreateHarvestTest extends HarvestFixtureTest {

	// Un refus ne laisse aucune transaction ouverte (`\dev\TransactionTest`), et l'écart se lit en échec.
	const STRICT = TRUE;

	/**
	 * « + Fait » sur deux séries de la même espèce, 10 et 30 m², avec 2 h de la personne : deux récoltes faites, sans
	 * quantité, et le temps à parts égales (décidé le 2026-12-08), une quantité, une clé et un stock postés comme
	 * l'ancien bloc « Récolter » du panneau ne changeant rien. La quantité se saisit au pavé, par « + Récolté ».
	 */
	public function testDoneWithoutQuantity(): void {

		$tuesday = week_date_day(\Clock::week(), 2);
		$eUser = $this->getMember();

		$ePlant = $this->createPlant();
		$eProduct = $this->createProduct('Stock', $this->getUnit(\series\Task::KG), 10.0, ePlant: $ePlant);

		$cCultivation = $this->createCultivationsByArea($ePlant, [10, 30]);

		[$data, , $action] = $this->callCreate([
			'status' => \series\Task::DONE,
			'day' => $tuesday,
			'cultivation' => $cCultivation->getIds(),
			'distribution' => 'area',
			'harvestMore' => '8',
			'stock' => $eProduct['id'],
			'time' => [$eUser['id'] => '2'],
		]);

		if($this->assertTrue($action instanceof \ViewAction, 'la récolte faite de deux séries est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals(2, $data->cTaskCreated->count(), 'les deux récoltes faites ne sont pas créées');

		$harvested = [];
		$written = [];

		foreach($cCultivation as $eCultivation) {

			$eTask = $data->cTaskCreated->find(fn(\series\Task $eTask) => $eTask['cultivation']->is($eCultivation))->first();

			$harvested[] = $this->getHarvested($eCultivation);
			$written[] = $this->getTimeWritten($eTask, $eUser, $tuesday);

		}

		$this->assertEquals([[], []], $harvested, '« + Fait » écrit une quantité');
		$this->assertEquals([1.0, 1.0], $written, 'les 2 h ne se partagent pas à parts égales');
		$this->assertEquals(10.0, \product\ProductLib::getById($eProduct['id'])['stock'], '« + Fait » change le stock');

	}

	/**
	 * Une culture par surface, chacune sur sa série et sur l'espèce donnée, avec sa densité quand elle est donnée.
	 */
	private function createCultivationsByArea(\plant\Plant $ePlant, array $areas, array $densities = []): \Collection {

		$cCultivation = new \Collection();

		foreach($areas as $position => $area) {

			$eCultivation = $this->createCultivation($this->createSeries('Série de '.$area.' m² '.uniqid()), $ePlant);

			// La surface d'une série se calcule de ses emplacements, que le décor ne pose pas : elle s'écrit
			// ici telle que le calcul l'aurait laissée, seule base que lit le partage.
			$eCultivation['series']['area'] = $area;
			\series\SeriesLib::update($eCultivation['series'], ['area']);

			if(isset($densities[$position])) {

				$eCultivation['series'] = \series\SeriesLib::getById($eCultivation['series']['id']);
				$eCultivation['distance'] = \series\Cultivation::DENSITY;
				$eCultivation['density'] = $densities[$position];
				\series\CultivationLib::update($eCultivation, ['distance', 'density', 'rows', 'rowSpacing', 'plantSpacing']);

			}

			$cCultivation[$eCultivation['id']] = $eCultivation;

		}

		return $cCultivation;

	}

	/**
	 * `taskWeek:doCreate` d'une récolte, rendu par sa vue.
	 */
	private function callCreate(array $input): array {

		// « Quand » s'ouvre sur la semaine de l'écran : sans `when`, l'intervention part pour elle, comme du panneau tel qu'il s'ouvre.
		$input += ['when' => $input['week'] ?? \Clock::week()];

		$action = $this->executePage('planning/taskWeek:doCreate', $input + [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'category' => $this->getCategoryCulture()['id'],
			'action' => $this->getAction(ACTION_RECOLTE)['id'],
			'description' => '',
		], 'POST');

		if(($action instanceof \ViewAction) === FALSE) {
			return [NULL, [], $action];
		}

		[$data, $template] = $this->runView('doCreate', $action, 'taskWeek');

		return [$data, $template->formatInstructions(), $action];

	}

	/**
	 * Le temps écrit pour une personne un jour sur une intervention, arrondi au dix-millième : la répartition
	 * écrit des parts à six décimales.
	 */
	private function getTimeWritten(\series\Task $eTask, \user\User $eUser, string $date): float {

		$cTimesheet = \series\Timesheet::model()
			->select('time')
			->whereTask($eTask)
			->whereUser($eUser)
			->whereDate($date)
			->getCollection();

		return round($cTimesheet->sum('time'), 4);

	}

	/** Le récolté de la culture, par jour puis par unité. */
	private function getHarvested(\series\Cultivation $eCultivation): array {

		$cHarvest = \series\Harvest::model()
			->select(['date', 'unit', 'quantity'])
			->whereCultivation($eCultivation)
			->getCollection();

		$harvested = [];

		foreach($cHarvest as $eHarvest) {
			$harvested[$eHarvest['date']][$eHarvest['unit']] = ($harvested[$eHarvest['date']][$eHarvest['unit']] ?? 0.0) + $eHarvest['quantity'];
		}

		return $harvested;

	}

}
?>
