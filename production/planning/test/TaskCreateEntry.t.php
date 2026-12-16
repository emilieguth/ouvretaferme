<?php
namespace planning;

/**
 * « + Récolté » ouvre le pavé (`harvestWeek:opener`) en Semaine, au Jour et à l'Année, et `doHarvestCreate` écrit
 * comme lui. Une saisie crée l'intervention quand la semaine n'en a pas, et s'ajoute ensuite
 * à celle qu'elle a créée, quantité et temps compris.
 *
 * Lancement : dev/test package=planning file=TaskCreateEntry
 */
class TaskCreateEntryTest extends HarvestFixtureTest {

	const STRICT = TRUE;

	/**
	 * Sur chacune des trois pages : 3 kg et 1 h créent la récolte du jour, puis 2 kg et 1 h s'y ajoutent, sur la
	 * même intervention. La réponse redessine l'intervention écrite et ferme le panneau.
	 */
	public function testWrite(): void {

		$today = \Clock::date();
		$eUser = $this->getMember();

		foreach(['taskWeek', 'taskDay', 'taskYear'] as $page) {

			$eCultivation = $this->createCultivation($this->createSeries('Série '.$page.' '.uniqid()));

			[$data, $action] = $this->callEntry($page, $eCultivation, ['harvestMore' => '3', 'time' => [$eUser['id'] => '1']]);

			if($this->assertTrue($action instanceof \ViewAction, $page.' : la première saisie est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
				continue;
			}

			$this->assertEquals([$today => 3.0], $this->getHarvested($eCultivation), $page.' : la première saisie n\'écrit pas 3 kg');
			$this->assertEquals($page === 'taskWeek' ? 'harvestCreate' : 'create', $data->gesture, $page.' : la réponse ne ferme pas le panneau');

			[$data, $action] = $this->callEntry($page, $eCultivation, ['harvestMore' => '2', 'time' => [$eUser['id'] => '1']]);

			if($this->assertTrue($action instanceof \ViewAction, $page.' : la seconde saisie est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
				continue;
			}

			$cTask = $this->getTasksHarvest($eCultivation);

			$this->assertEquals(1, $cTask->count(), $page.' : la seconde saisie crée une autre intervention');
			$this->assertEquals($cTask->first()['id'], $data->eTask['id'], $page.' : la réponse ne redessine pas l\'intervention écrite');
			$this->assertEquals([$today => 5.0], $this->getHarvested($eCultivation), $page.' : la seconde saisie ne s\'ajoute pas');
			$this->assertEquals(2.0, $this->getTimeWritten($cTask->first(), $eUser, $today), $page.' : le temps ne s\'ajoute pas');

		}

	}

	/**
	 * La case Mon temps de travail du pavé poste des minutes, `time` seul : les trois routes les écrivent en heures à la
	 * personne connectée, et une case vide n'écrit aucun temps (`HarvestWeekLib::getKeypadInput()`).
	 */
	public function testKeypadMinutes(): void {

		$today = \Clock::date();
		$eUser = $this->getMember();

		foreach(['taskWeek', 'taskDay', 'taskYear'] as $page) {

			$eCultivation = $this->createCultivation($this->createSeries('Série minutes '.$page.' '.uniqid()));

			[, $action] = $this->callEntry($page, $eCultivation, ['harvestMore' => '1', 'keypad' => '1', 'time' => '']);

			if($this->assertTrue($action instanceof \ViewAction, $page.' : une case Temps vide est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
				continue;
			}

			[$data, $action] = $this->callEntry($page, $eCultivation, ['harvestMore' => '1', 'keypad' => '1', 'time' => '30']);

			if($this->assertTrue($action instanceof \ViewAction, $page.' : 30 minutes sont refusées : '.implode(', ', $this->getFails($action))) === FALSE) {
				continue;
			}

			$this->assertEquals([$today => 2.0], $this->getHarvested($eCultivation), $page.' : les deux pesées ne s\'écrivent pas');
			$this->assertEquals(0.5, $this->getTimeWritten($data->eTask, $eUser, $today), $page.' : les 30 minutes ne s\'écrivent pas en une demi-heure');

		}

	}

	/**
	 * « + Récolté » sur une espèce écrit par `writeSpecies()` et répond par la réponse de « Nouvelle intervention »
	 * (`doCreate` en Semaine, `doTask` au Jour et à l'Année), qui ferme aussi le pavé : sans cela, la récolte
	 * s'écrivait et le pavé restait ouvert en Semaine.
	 */
	public function testSpeciesClosesTheKeypad(): void {

		foreach(['taskWeek' => 'doCreate', 'taskDay' => 'doTask', 'taskYear' => 'doTask'] as $page => $view) {

			$eCultivation = $this->createCultivation($this->createSeries('Série espèce '.$page.' '.uniqid()));

			$before = $this->getHarvestedSpecies($eCultivation);

			$input = $this->getEntryInput($page, $eCultivation, ['cultivation' => '', 'plant' => $eCultivation['plant']['id'], 'harvestUnit' => \series\Task::KG, 'harvestMore' => '2', 'keypad' => '1']);
			$action = $this->executePage('planning/'.$page.':doHarvestCreate', $input, 'POST');

			if($this->assertTrue($action instanceof \ViewAction, $page.' : la récolte sur une espèce est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
				continue;
			}

			$this->assertEquals($before + 2.0, $this->getHarvestedSpecies($eCultivation), $page.' : la récolte sur une espèce n\'est pas écrite');

			[, $template] = $this->runView($view, $action, $page);

			$this->assertTrue(str_contains(json_encode($template->formatInstructions()), 'PlanningHarvestKeypad.close()'), $page.' : la réponse ne ferme pas le pavé');

		}

	}

	/**
	 * Le jour et la semaine de « Quand » sont ceux de la récolte (décidé le 2026-11-04) : un lundi de la semaine
	 * passée y écrit, sur une intervention de cette semaine, depuis chacune des trois pages.
	 */
	public function testWhen(): void {

		$weekPrevious = toWeek(\Clock::date().' - 7 DAYS');
		$monday = week_date_day($weekPrevious, 1);

		foreach(['taskWeek', 'taskDay', 'taskYear'] as $page) {

			$eCultivation = $this->createCultivation($this->createSeries('Série quand '.$page.' '.uniqid()));

			$input = $this->getEntryInput($page, $eCultivation, ['harvestMore' => '3', 'when' => $weekPrevious, 'date' => $monday]);
			$action = $this->executePage('planning/'.$page.':doHarvestCreate', $input, 'POST');

			if($this->assertTrue($action instanceof \ViewAction, $page.' : la saisie de la semaine passée est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
				continue;
			}

			$this->assertEquals([$monday => 3.0], $this->getHarvested($eCultivation), $page.' : la récolte n\'est pas écrite au jour de « Quand »');
			$this->assertEquals([$weekPrevious], \series\Task::model()->whereCultivation($eCultivation)->getColumn('doneWeek'), $page.' : l\'intervention n\'est pas dans la semaine de « Quand »');

		}

	}

	/**
	 * Une semaine de « Quand » hors des saisons de la structure est refusée sur les trois pages, sans rien écrire,
	 * comme les routes des Récoltes (`HarvestWeekLib::getWeekDays()`) : le constructeur ne borne que la semaine de
	 * l'écran (`week`), et une semaine passée hors saison s'écrivait (relevé par l'architecte le 2026-12-08).
	 */
	public function testWhenOutOfSeason(): void {

		$eConfiguration = $this->eStructure->conf(\map\Configuration::class);
		$weekOut = toWeek(($eConfiguration->getFirstValidSeason() - 1).'-06-15');
		$monday = week_date_day($weekOut, 1);

		foreach(['taskWeek', 'taskDay', 'taskYear'] as $page) {

			$eCultivation = $this->createCultivation($this->createSeries('Série hors saison '.$page.' '.uniqid()));

			$input = $this->getEntryInput($page, $eCultivation, ['harvestMore' => '3', 'when' => $weekOut, 'date' => $monday]);
			$action = $this->executePage('planning/'.$page.':doHarvestCreate', $input, 'POST');

			$this->assertTrue($action instanceof \NotExpectedAction, $page.' : une semaine hors saison n\'est pas refusée');
			$this->assertEquals([], $this->getHarvested($eCultivation), $page.' : une semaine hors saison a écrit une récolte');

		}

	}

	/**
	 * Ce que les trois routes refusent sans rien écrire : une culture ou une espèce d'une autre structure, et une
	 * espèce hors des saisons de la structure (`HarvestPlantLib::getInput()`), comme une culture (`testWhenOutOfSeason()`).
	 */
	public function testRefused(): void {

		$eCultivation = $this->createCultivation($this->createSeries('Série refusée '.uniqid()));

		$eCultivationForeign = new \series\Cultivation([
			'structure' => $this->getStructureForeign(),
			'season' => $this->getSeason(),
			'series' => $this->getSeries(),
			'sequence' => new \sequence\Sequence(),
			'crop' => new \sequence\Crop(),
			'plant' => $this->createPlant(),
			'distance' => \series\Cultivation::SPACING,
			'varietiesUnit' => \series\Cultivation::PERCENT,
			'varietiesTool' => new \work\Tool(),
			'mainUnit' => \series\Cultivation::KG,
			'harvestPeriodExpected' => \series\Cultivation::MONTH,
		]);

		// Sans `build()` ni `CultivationLib::create()`, qui bornent la série et l'espèce à la structure connectée :
		// le cas veut justement une culture d'une autre structure.
		\series\Cultivation::model()->insert($eCultivationForeign);

		// Sans `PlantLib::create()`, qui borne l'espèce à la structure connectée : le cas veut une espèce d'ailleurs.
		$ePlantForeign = new \plant\Plant([
			'name' => 'Espèce d\'ailleurs '.uniqid(),
			'structure' => $this->getStructureForeign(),
			'cycle' => \plant\Plant::ANNUAL,
		]);

		\plant\Plant::model()->insert($ePlantForeign);

		$weekOut = toWeek(($this->eStructure->conf(\map\Configuration::class)->getFirstValidSeason() - 1).'-06-15');

		$cases = [
			'une culture d\'une autre structure' => ['cultivation' => $eCultivationForeign['id']],
			'une espèce d\'une autre structure' => ['cultivation' => '', 'plant' => $ePlantForeign['id'], 'harvestUnit' => \series\Task::KG],
			'une espèce hors saison' => ['cultivation' => '', 'plant' => $eCultivation['plant']['id'], 'harvestUnit' => \series\Task::KG, 'when' => $weekOut, 'date' => week_date_day($weekOut, 1)],
		];

		foreach(['taskWeek', 'taskDay', 'taskYear'] as $page) {

			foreach($cases as $case => $input) {

				[, $action] = $this->callEntry($page, $eCultivation, $input + ['harvestMore' => '3']);

				$this->assertTrue($action instanceof \NotExpectedAction or $action instanceof \NotExistsAction or $action instanceof \NotAllowedAction, $page.' : '.$case.' n\'est pas refusé');

			}

		}

		// Le pavé ne s'ouvre pas non plus sur la culture d'une autre structure
		$action = $this->executePage('planning/harvestWeek:opener', [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'screen' => \Clock::week(),
			'origin' => 'taskWeek',
			'cultivation' => $eCultivationForeign['id'],
		], 'GET');

		$this->assertTrue($action instanceof \NotExpectedAction or $action instanceof \NotExistsAction or $action instanceof \NotAllowedAction, 'le pavé s\'ouvre sur une culture d\'une autre structure');

		$this->assertEquals([], $this->getHarvested($eCultivation), 'une saisie refusée a écrit une récolte');
		$this->assertEquals([], $this->getHarvested($eCultivationForeign), 'une saisie refusée a écrit sur une autre structure');

	}

	/**
	 * Le planning limité ne récolte pas : les trois routes refusent sans rien écrire, comme « Nouvelle récolte ».
	 */
	public function testLimited(): void {

		$eCultivation = $this->createCultivation($this->createSeries('Série limitée '.uniqid()));

		\user\ConnectionLib::setOnline($this->getMemberPlanning());

		foreach(['taskWeek', 'taskDay', 'taskYear'] as $page) {

			[, $action] = $this->callEntry($page, $eCultivation, ['harvestMore' => '3']);

			$this->assertTrue($action instanceof \NotAllowedAction, $page.' : le planning limité récolte');

		}

		$this->assertEquals([], $this->getHarvested($eCultivation), 'le planning limité a écrit une récolte');

	}

	/**
	 * « + Récolté » ouvre le pavé par `harvestWeek:opener` : la route d'envoi est celle de la page qui l'ouvre, et la
	 * semaine choisie part en `when`, celle de l'écran en `week` (C1, S1). Une origine hors liste est refusée, et
	 * « + Récolté » n'existe pas sur une page qui ne l'a pas (S1).
	 */
	public function testOpener(): void {

		$eCultivation = $this->createCultivation($this->createSeries('Série ouverte '.uniqid()));

		foreach(['taskWeek', 'taskDay', 'taskYear'] as $page) {

			$action = $this->executePage('planning/harvestWeek:opener', [
				'id' => $this->eStructure['id'],
				'week' => \Clock::week(),
				'screen' => \Clock::week(),
				'origin' => $page,
				'cultivation' => $eCultivation['id'],
			], 'GET');

			if($this->assertTrue($action instanceof \ViewAction, $page.' : l\'ouvreur est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
				continue;
			}

			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

			$this->assertEquals('/planning/'.$page.':doHarvestCreate', $data->url, $page.' : le pavé ne poste pas sur la page qui l\'ouvre');
			$this->assertEquals([\Clock::week(), \Clock::week()], [$data->post['week'], $data->post['when']], $page.' : le pavé ne poste pas la semaine de l\'écran et la sienne');
			$this->assertEquals('week', $data->pick, $page.' : la tête du pavé ne choisit pas la semaine');

		}

		foreach(['timeDay', 'placeSheet', 'https://example.org'] as $origin) {

			$action = $this->executePage('planning/harvestWeek:opener', [
				'id' => $this->eStructure['id'],
				'week' => \Clock::week(),
				'screen' => \Clock::week(),
				'origin' => $origin,
				'cultivation' => $eCultivation['id'],
			], 'GET');

			$this->assertTrue($action instanceof \NotExpectedAction, 'l\'origine '.$origin.' ouvre un pavé');

		}

	}

	/**
	 * `doHarvestCreate` de la page, posté comme le pavé : une culture, la récolte, la semaine choisie (`when`) et son
	 * jour.
	 */
	private function getEntryInput(string $page, \series\Cultivation $eCultivation, array $input): array {

		$input += [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'cultivation' => $eCultivation['id'],
			'when' => \Clock::week(),
			'date' => \Clock::date(),
		];

		if($page === 'taskYear') {
			$input += ['current' => \Clock::week()];
		}

		return $input;

	}

	private function callEntry(string $page, \series\Cultivation $eCultivation, array $input): array {

		$action = $this->executePage('planning/'.$page.':doHarvestCreate', $this->getEntryInput($page, $eCultivation, $input), 'POST');

		if(($action instanceof \ViewAction) === FALSE) {
			return [NULL, $action];
		}

		[$data] = $this->runView('doTask', $action, $page);

		return [$data, $action];

	}

	/** Ce que l'espèce de la culture a récolté aujourd'hui, toutes cultures, sur les interventions. */
	private function getHarvestedSpecies(\series\Cultivation $eCultivation): float {

		return (float)\series\Task::model()
			->wherePlant($eCultivation['plant'])
			->whereAction($this->getAction(ACTION_RECOLTE))
			->whereDoneDate(\Clock::date())
			->getValue(new \Sql('SUM(harvest)', 'float'));

	}

	/** Le récolté de la culture en kilos, par jour. */
	private function getHarvested(\series\Cultivation $eCultivation): array {

		$cHarvest = \series\Harvest::model()
			->select(['date', 'quantity'])
			->whereCultivation($eCultivation)
			->whereUnit(\series\Task::KG)
			->getCollection();

		$harvested = [];

		foreach($cHarvest as $eHarvest) {
			$harvested[$eHarvest['date']] = ($harvested[$eHarvest['date']] ?? 0.0) + $eHarvest['quantity'];
		}

		return $harvested;

	}

	private function getTasksHarvest(\series\Cultivation $eCultivation): \Collection {

		return \series\Task::model()
			->select('id')
			->whereCultivation($eCultivation)
			->whereAction($this->getAction(ACTION_RECOLTE))
			->getCollection();

	}

	private function getTimeWritten(\series\Task $eTask, \user\User $eUser, string $date): float {

		$cTimesheet = \series\Timesheet::model()
			->select('time')
			->whereTask($eTask)
			->whereUser($eUser)
			->whereDate($date)
			->getCollection();

		return round($cTimesheet->sum('time'), 4);

	}

}
?>
