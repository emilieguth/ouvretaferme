<?php
namespace series;

/**
 * La reprise des pérennes de la saison précédente, en tête du plan de culture (lot L106, 2026-12-12) : chaque pérenne en
 * culture sur sa ligne du plan de culture, dans l'ordre du plan, et sa frise sur la saison que « Continuer cette
 * saison » écrirait, avec ou sans itinéraire. La fenêtre n'écrit rien.
 *
 * Lancement : dev/test package=series file=ImportPerennial
 */
class ImportPerennialTest extends \planning\HarvestFixtureTest {

	public function testWindowShowsWhatContinueWrites(): void {

		if($this->assertDecorPresent($this->requireAction(ACTION_PLANTATION) and $this->requireAction(ACTION_RECOLTE), 'les actions plantation et récolte de la structure du décor') === FALSE) {
			return;
		}

		$origin = $this->getSeason();
		$season = $origin + 1;

		// La saison de destination, que la fenêtre exige ouverte, l'est le temps de la transaction
		\map\Configuration::model()->update($this->eStructure->conf(\map\Configuration::class), [
			'seasonFirst' => $origin,
			'seasonLast' => $season,
		]);

		\map\ConfigurationLib::forget($this->eStructure);

		try {
			$this->checkWindow($origin, $season);
		} finally {
			// La transaction du test s'annule en tearDown(), le réglage gardé en mémoire avec elle
			\map\ConfigurationLib::forget($this->eStructure);
		}

	}

	private function checkWindow(int $origin, int $season): void {

		// Sans itinéraire : la suite ne reçoit aucune intervention, et sa culture garde sa récolte attendue
		$ePlantAlone = $this->createPlant();
		$eSeriesAlone = $this->createSeriesPerennial('Zz pérenne sans itinéraire');
		$eCultivationAlone = $this->createCultivation($eSeriesAlone, $ePlantAlone);
		$this->createTask($eCultivationAlone, ACTION_PLANTATION, Task::DONE, $origin.'-W15');

		// Avec itinéraire : la suite reçoit les interventions de l'année qui vient, et elles seules
		$eSequence = $this->createSequence(1);
		$eCrop = $this->getCrops($eSequence)->first();

		$flows = [
			[ACTION_PLANTATION, 12, 1],
			[ACTION_PLANTATION, 18, 2],
			[ACTION_RECOLTE, 30, 2],
		];

		foreach($flows as [$fqn, $week, $year]) {
			$eFlow = $this->createFlow($eSequence, $eCrop, $fqn, $week);
			// Sans build() : l'année de culture d'une intervention modèle ne se pose que dans l'éditeur d'itinéraire
			\sequence\Flow::model()->update($eFlow, ['seasonOnly' => $year]);
		}

		$eSeriesFlow = $this->createSeriesPerennial('Aa pérenne avec itinéraire');
		// Sans build() : le décor rattache la série et sa culture à l'itinéraire comme la création depuis un itinéraire
		Series::model()->update($eSeriesFlow, ['sequence' => $eSequence]);
		$eCultivationFlow = $this->createCultivation($eSeriesFlow, $eCrop['plant']);
		Cultivation::model()->update($eCultivationFlow, ['sequence' => $eSequence, 'crop' => $eCrop]);

		$action = $this->executePage('series/series:importPerennial', ['structure' => $this->eStructure['id'], 'season' => $season], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'la fenêtre s\'ouvre sur la saison '.$season.', '.get_class($action)) === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$cCultivationShown = $data->ccCultivation->linearize();
		$seriesShown = array_values(array_unique($cCultivationShown->makeArray(fn($eCultivation) => $eCultivation['series']['id'])));

		// L'ordre du plan de culture de la saison d'origine, et non celui des noms
		$seriesPlan = array_values(array_unique(
			CultivationLib::getForArea($this->eStructure, $origin, \structure\Member::PLANT, $seriesShown)
				->linearize()
				->makeArray(fn($eCultivation) => $eCultivation['series']['id'])
		));

		$this->assertEquals($seriesPlan, $seriesShown, 'la fenêtre range les pérennes dans l\'ordre du plan');
		$this->assertEquals([$eSeriesAlone['id'], $eSeriesFlow['id']], array_values(array_intersect($seriesShown, [$eSeriesAlone['id'], $eSeriesFlow['id']])), 'l\'espèce créée la première vient en tête, quel que soit le nom de la série');

		foreach([$eSeriesAlone, $eSeriesFlow] as $eSeries) {
			$this->assertEquals(Series::GROWING, Series::model()->select('perennialStatus')->whereId($eSeries['id'])->get()['perennialStatus'], 'la fenêtre n\'écrit rien sur '.$eSeries['name']);
		}

		$shown = [];

		foreach([$eSeriesAlone, $eSeriesFlow] as $eSeries) {

			$eCultivationShown = $cCultivationShown->find(fn($eCultivation) => $eCultivation['series']->is($eSeries), limit: 1);

			if($this->assertTrue($eCultivationShown->notEmpty(), $eSeries['name'].' est dans la fenêtre') === FALSE) {
				return;
			}

			$this->assertEquals([$season, 2], [$eCultivationShown['series']['season'], $eCultivationShown['series']['perennialSeason']], 'la ligne de '.$eSeries['name'].' montre sa deuxième année, en '.$season);

			$shown[$eSeries['id']] = $this->describe($eCultivationShown, $eCultivationShown['cTask']);

		}

		$this->assertEquals([[], NULL], [$shown[$eSeriesAlone['id']]['tasks'], $shown[$eSeriesAlone['id']]['startWeek']], 'sans itinéraire, la frise de la suite n\'a aucune intervention');
		$this->assertEquals([[ACTION_PLANTATION.' '.$season.'-W18'], 18], [$shown[$eSeriesFlow['id']]['tasks'], $shown[$eSeriesFlow['id']]['startWeek']], 'avec itinéraire, la plantation de la deuxième année, à faire');
		$this->assertEquals([$season.'-W30'], $shown[$eSeriesFlow['id']]['harvestWeeksExpected'], 'avec itinéraire, la récolte attendue de la deuxième année');

		// Ce que « Continuer cette saison » écrit, relu en base : la fenêtre l'a montré à l'identique
		foreach([$eSeriesAlone, $eSeriesFlow] as $eSeries) {

			$eSeriesRead = Series::model()->select(Series::getSelection())->whereId($eSeries['id'])->get();
			$eSeriesNew = SeriesLib::updatePerennialContinued($eSeriesRead);

			if($this->assertTrue($eSeriesNew->notEmpty(), 'Continuer écrit la suite de '.$eSeries['name']) === FALSE) {
				return;
			}

			$eCultivationNew = Cultivation::model()
				->select(['id', 'startWeek', 'startAction', 'harvestWeeksExpected'])
				->whereSeries($eSeriesNew)
				->get();

			$cTaskNew = Task::model()
				->select(['cultivation', 'plannedWeek', 'action' => ['fqn']])
				->whereSeries($eSeriesNew)
				->whereAction('IN', \work\ActionLib::getByStructure($this->eStructure, fqn: [ACTION_SEMIS_DIRECT, ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION]))
				->getCollection();

			$this->assertEquals($this->describe($eCultivationNew, $cTaskNew), $shown[$eSeries['id']], 'la frise de '.$eSeries['name'].' est celle de la suite écrite');

			// L'intervention écrite tient la culture écrite, et non une culture sans identifiant
			foreach($cTaskNew as $eTaskNew) {
				$this->assertTrue($eTaskNew['cultivation']->is($eCultivationNew), 'l\'intervention '.$eTaskNew['plannedWeek'].' de la suite de '.$eSeries['name'].' tient sa culture');
			}

		}

	}

	/**
	 * La fenêtre lit toutes ses pérennes d'un coup : le nombre de requêtes ne change pas entre 4 et 20 pérennes, chacune
	 * sur son itinéraire, en première ou en deuxième année.
	 */
	public function testReadsDoNotGrowWithSeries(): void {

		if($this->assertDecorPresent($this->requireAction(ACTION_PLANTATION) and $this->requireAction(ACTION_RECOLTE), 'les actions plantation et récolte de la structure du décor') === FALSE) {
			return;
		}

		$season = $this->getSeason() + 1;

		$queries = [];

		foreach([4, 16] as $added) {

			for($position = 0; $position < $added; $position++) {
				$this->createSeriesPerennialWithFlow('Pérenne comptée '.$position, 1 + $position % 2);
			}

			// Une première lecture remplit ce que le processus garde en mémoire (réglages de la structure, que la création
			// d'une série oublie), relu une fois par requête HTTP quel que soit le nombre de pérennes
			SeriesLib::getImportPerennialCultivations($this->eStructure, $season);

			$queries[] = $this->countQueries(fn() => SeriesLib::getImportPerennialCultivations($this->eStructure, $season));

		}

		$this->assertEquals($queries[0], $queries[1], 'autant de requêtes pour 4 pérennes que pour 20');

	}

	/**
	 * Une pérenne sur son propre itinéraire, à l'année de culture `$perennialSeason`, avec une plantation et une
	 * récolte chaque année.
	 */
	private function createSeriesPerennialWithFlow(string $name, int $perennialSeason): Series {

		$eSequence = $this->createSequence(1);
		$eCrop = $this->getCrops($eSequence)->first();

		foreach([[ACTION_PLANTATION, 12], [ACTION_RECOLTE, 30]] as [$fqn, $week]) {
			$eFlow = $this->createFlow($eSequence, $eCrop, $fqn, $week);
			// Sans build() : l'année de culture d'une intervention modèle ne se pose que dans l'éditeur d'itinéraire
			\sequence\Flow::model()->update($eFlow, ['seasonOnly' => NULL, 'seasonStart' => 1, 'seasonStop' => NULL]);
		}

		$eSeries = $this->createSeriesPerennial($name);
		// Sans build() : le décor rattache la série à l'itinéraire comme la création depuis un itinéraire, et l'année de
		// culture ne se change par aucun formulaire
		Series::model()->update($eSeries, ['sequence' => $eSequence, 'perennialSeason' => $perennialSeason]);
		$eCultivation = $this->createCultivation($eSeries, $eCrop['plant']);
		Cultivation::model()->update($eCultivation, ['sequence' => $eSequence, 'crop' => $eCrop]);

		return $eSeries;

	}

	/**
	 * Un geste de la fenêtre la laisse ouverte, redessinée sans la série traitée ; le dernier recharge le plan
	 * (décidé le 2026-12-12).
	 */
	public function testGestureKeepsWindowOpen(): void {

		$origin = $this->getSeason();
		$season = $origin + 1;

		\map\Configuration::model()->update($this->eStructure->conf(\map\Configuration::class), [
			'seasonFirst' => $origin,
			'seasonLast' => $season,
		]);

		\map\ConfigurationLib::forget($this->eStructure);

		try {

			// Les pérennes de la structure du décor sont arrêtées le temps de la transaction : la fenêtre ne porte que celles du cas
			foreach(SeriesLib::getImportPerennial($this->eStructure, $season) as $eSeriesOther) {
				// Sans build() : l'arrêt n'a pas de champ saisi, le décor pose l'état que le geste Arrêter écrirait
				Series::model()->update($eSeriesOther, ['perennialStatus' => Series::FINISHED]);
			}

			$eSeriesStopped = $this->createSeriesPerennial('Pérenne arrêtée depuis la fenêtre');
			$this->createCultivation($eSeriesStopped, $this->createPlant());

			$eSeriesContinued = $this->createSeriesPerennial('Pérenne continuée depuis la fenêtre');
			$this->createCultivation($eSeriesContinued, $this->createPlant());

			$action = $this->executePage('series/series:perennialFinished', ['structure' => $this->eStructure['id'], 'id' => $eSeriesStopped['id']], 'POST');

			if($this->assertTrue($action instanceof \ViewAction, 'Arrêter redessine la fenêtre, '.get_class($action)) === FALSE) {
				return;
			}

			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			$seriesShown = array_values(array_unique($data->ccCultivation->linearize()->makeArray(fn($eCultivation) => $eCultivation['series']['id'])));

			$this->assertEquals([$season, [$eSeriesContinued['id']]], [$data->season, $seriesShown], 'la fenêtre redessinée ne porte plus la série arrêtée');

			$action = $this->executePage('series/series:perennialContinued', ['structure' => $this->eStructure['id'], 'id' => $eSeriesContinued['id']], 'POST');

			$this->assertTrue($action instanceof \ReloadAction, 'le dernier geste recharge le plan, '.get_class($action));

		} finally {
			\map\ConfigurationLib::forget($this->eStructure);
		}

	}

	/**
	 * Continuer et arrêter sont réservés à qui gère la structure (`canWrite` sur la série, posé par `applyElement()`) : un
	 * membre qui observe la production lit le plan, et ne les écrit pas par un envoi forgé. Le compte est la comptable du décor, dont
	 * l'adhésion reçoit le rôle d'observation en mémoire : un rôle écrit dans la transaction resterait dans le cache des
	 * rôles après son annulation.
	 */
	public function testGestureRefusedToObserver(): void {

		$eSeries = $this->createSeriesPerennial('Pérenne hors de portée de l\'observateur');

		$eUserAccountant = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail('decor.f1.comptable@example.org')
			->get();

		if($this->assertDecorPresent($eUserAccountant->notEmpty(), 'Claire, comptable de la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eUserInitial = \user\ConnectionLib::getOnline();

		try {

			$this->reconnect($eUserAccountant);

			$eMember = $this->eStructure->getMember();

			if($this->assertDecorPresent($eMember->notEmpty(), 'Claire membre de la structure '.static::STRUCTURE) === FALSE) {
				return;
			}

			$this->setRoleOnline($eUserAccountant, $eMember, ['productionObserve' => TRUE]);

			$this->assertEquals([TRUE, FALSE], [$this->eStructure->canRead(), $this->eStructure->canManage()], 'l\'observatrice lit la structure sans la gérer');

			foreach(['perennialContinued', 'perennialFinished'] as $page) {

				try {
					$action = get_debug_type($this->executePage('series/series:'.$page, ['structure' => $this->eStructure['id'], 'id' => $eSeries['id']], 'POST'));
				} catch(\Action $action) {
					$action = get_debug_type($action);
				}

				$this->assertEquals(\NotAllowedAction::class, $action, $page.' refusé à l\'observatrice');

			}

		} finally {
			$this->reconnect($eUserInitial);
		}

		$this->assertEquals(Series::GROWING, Series::model()->select('perennialStatus')->whereId($eSeries['id'])->get()['perennialStatus'], 'la pérenne reste en culture');

	}

	/** L'adhésion de la personne en ligne, sous un rôle sans administration ni planning dont `$rights` donne le reste. */
	private function setRoleOnline(\user\User $eUser, \structure\Member $eMember, array $rights): void {

		$eRole = clone $eMember['role'];

		foreach($rights + [
			'admin' => FALSE,
			'planning' => \structure\Role::DENIED,
			'accounting' => \structure\Role::DENIED,
			'productionAnalyze' => FALSE,
		] as $property => $value) {
			$eRole[$property] = $value;
		}

		$eMemberRole = clone $eMember;
		$eMemberRole['role'] = $eRole;

		\structure\MemberLib::clearCache();

		new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline')->setValue(NULL, [
			$eUser['id'] => new \Collection([$this->eStructure['id'] => $eMemberRole])
		]);

	}

	private function reconnect(\user\User $eUser): void {

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

	}

	private function describe(Cultivation $eCultivation, \Collection $cTask): array {

		$tasks = array_values($cTask->makeArray(fn(Task $eTask) => $eTask['action']['fqn'].' '.$eTask['plannedWeek']));
		sort($tasks);

		return [
			'tasks' => $tasks,
			'startWeek' => $eCultivation['startWeek'],
			'startAction' => $eCultivation['startAction'],
			'harvestWeeksExpected' => $eCultivation['harvestWeeksExpected'],
		];

	}

}
