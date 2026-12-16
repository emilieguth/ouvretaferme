<?php
namespace series;
/**
 * Le matériel des étapes d'implantation de la frise du formulaire de série (retour 141) : `actionsTools` n'est pas une
 * colonne, le build le contrôle (Cultivation.e.php), puis CultivationLib::createTasks() et writeTasks() l'écrivent dans
 * les interventions. Les autres interventions de la série n'ont pas de tuile (décidé le 2026-12-04) : la frise ne les
 * crée ni ne les supprime, et elles suivent l'implantation déplacée (CultivationLib::shiftTasks()).
 *
 * Lancement : dev/test package=series file=SeriesFrise
 */
class SeriesFriseTest extends SeriesFixtureTest {

	/** Une action de culture de la structure, qui sert aux séries ou non. */
	private function createActionCulture(bool $series = TRUE): \work\Action {

		$this->stopOnClosedTransaction('avant createActionCulture()');

		$eAction = new \work\Action([
			'name' => 'Action de la frise '.uniqid(),
			'structure' => $this->eStructure,
			'categories' => [$this->getCategoryCulture()['id']],
			'series' => $series,
			'soil' => FALSE,
		]);

		\work\ActionLib::create($eAction);

		return $eAction;

	}

	/** Du matériel de la structure, rattaché à une action ou à aucune. */
	private function createTool(\work\Action $eAction = new \work\Action()): \work\Tool {

		$this->stopOnClosedTransaction('avant createTool()');

		$eTool = new \work\Tool([
			'name' => 'Matériel de la frise '.uniqid(),
			'structure' => $this->eStructure,
			'action' => $eAction,
			'stock' => NULL,
			'comment' => NULL,
			'routineName' => NULL,
			'routineValue' => NULL,
		]);

		\work\ToolLib::create($eTool);

		return $eTool;

	}

	/** Le témoin d'une autre structure, posé par le modèle : seule compte la structure que la borne doit écarter. */
	private function createToolForeign(): \work\Tool {

		$this->stopOnClosedTransaction('avant createToolForeign()');

		$eTool = new \work\Tool([
			'name' => 'Matériel témoin '.uniqid(),
			'structure' => $this->getStructureForeign(),
			'action' => new \work\Action(),
			'stock' => NULL,
			'comment' => NULL,
			'routineName' => NULL,
			'routineValue' => NULL,
			'status' => \work\Tool::ACTIVE,
		]);

		\work\Tool::model()->insert($eTool);

		return $eTool;

	}

	/** La saisie d'une production comme la frise la poste, au rang `$index`. */
	private function getProduction(\plant\Plant $ePlant, array $fields = []): array {

		return $fields + [
			'plant' => (string)$ePlant['id'],
			'varietiesUnit' => Cultivation::PERCENT,
			'varietiesTool' => '',
			'varieties' => ['variety' => [''], 'varietyCreate' => [''], 'varietyPartPercent' => ['100']],
			'distance' => Cultivation::SPACING,
			'density' => '',
			'rows' => '',
			'plantSpacing' => '',
			'rowSpacing' => '',
			'seedling' => Cultivation::YOUNG_PLANT_BOUGHT,
			'seedlingSeeds' => '',
			'yieldExpected' => '',
			'mainUnit' => Cultivation::KG,
			'actions' => [ACTION_PLANTATION => $this->getSeason().'-W15'],
			'actionsTools' => [],
			'harvestWeeksExpected' => [],
		];

	}

	private function getCreateInput(array $productions, array $series = []): array {

		$input = $series + [
			'structure' => (string)$this->eStructure['id'],
			'season' => (string)$this->getSeason(),
			'name' => 'Série de la frise',
			'cycle' => Series::ANNUAL,
			'mode' => Series::OPEN_FIELD,
			'use' => Series::BLOCK,
			'sequence' => '',
			'areaTarget' => '100',
			'lengthTarget' => '',
			'bedWidth' => '',
			'alleyWidth' => '',
		];

		foreach($productions as $index => $production) {
			foreach($production as $property => $value) {
				$input[$property][$index] = $value;
			}
		}

		return $input;

	}

	// Comme series:doCreate
	private function create(array $input): array {

		$fw = new \FailWatch();

		$prepare = SeriesLib::prepareCreate($input, $this->eStructure, harvestFromInput: TRUE, harvestFromForm: TRUE);

		if($fw->ko()) {
			return [$fw, new Series()];
		}

		[$eSeries, $cCultivation] = $prepare;

		$cFlow = new \Collection();

		if($eSeries['sequence']->notEmpty()) {

			$cFlow = \sequence\FlowLib::getBySequence($eSeries['sequence'], NULL, ['plant' => ['name']]);
			SeriesLib::prepareFlows($eSeries, $cCultivation, $cFlow);

			if($fw->ko()) {
				return [$fw, new Series()];
			}

		}

		SeriesLib::createWithCultivations($eSeries, $cCultivation, $cFlow, 0, harvestsFromFlows: FALSE);

		return [$fw, $eSeries];

	}

	private function getTasks(Series $eSeries, \work\Action $eAction): \Collection {

		return Task::model()
			->select(['id', 'cultivation', 'plannedWeek', 'tools', 'status'])
			->whereSeries($eSeries)
			->whereAction($eAction)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	private function getSeriesForUpdate(Series $eSeries): Series {

		$eSeriesUpdate = SeriesLib::getById($eSeries['id']);
		$eSeriesUpdate['structure'] = $this->eStructure;

		return $eSeriesUpdate;

	}

	/** La saisie de la modification d'une série d'une production, comme l'écran la poste. */
	private function getUpdateInput(Series $eSeries, array $productions): array {

		$input = [
			'name' => $eSeries['name'],
			'season' => (string)$eSeries['season'],
			'mode' => $eSeries['mode'],
			'use' => $eSeries['use'],
			'sequence' => '',
			'areaTarget' => (string)$eSeries['areaTarget'],
			'lengthTarget' => '',
			'bedWidth' => '',
			'alleyWidth' => '',
		];

		foreach($productions as $index => [$eCultivation, $fields]) {

			$production = $this->getProduction($eCultivation['plant'], $fields);
			$production['cultivation'] = (string)$eCultivation['id'];

			foreach($production as $property => $value) {
				$input[$property][$index] = $value;
			}

		}

		return $input;

	}

	private function update(Series $eSeries, array $input): \FailWatch {

		$fw = new \FailWatch();

		$prepare = SeriesLib::prepareUpdate($eSeries, $input, harvestFromForm: TRUE);

		if($fw->ok()) {
			SeriesLib::updateWithCultivations($eSeries, ...$prepare);
		}

		return $fw;

	}

	public function testCreateWritesToolsAndIgnoresTasks(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		if($this->assertDecorPresent($this->getStructureForeign()->notEmpty(), 'la base porte une autre structure que la '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eAction = $this->createActionCulture();
		$eToolAction = $this->createTool($eAction);
		$eToolFree = $this->createTool();
		$eToolPlantation = $this->createTool($this->getAction(ACTION_PLANTATION));
		$eToolForeign = $this->createToolForeign();

		[$fw, $eSeries] = $this->create($this->getCreateInput([
			$this->getProduction($this->getPlant(), [
				'actionsTools' => [
					ACTION_PLANTATION => [(string)$eToolPlantation['id'], (string)$eToolForeign['id'], (string)$eToolAction['id']],
					// Le mode « plant acheté » n'a pas de semis en pépinière : la clé tombe
					ACTION_SEMIS_PEPINIERE => [(string)$eToolFree['id']],
				],
				// Ce que le « + » de la frise postait avant le 2026-12-04 ne crée plus rien
				'tasks' => [
					'a1' => ['action' => (string)$eAction['id'], 'week' => $this->getSeason().'-W20', 'tools' => [(string)$eToolAction['id']]],
				],
			]),
		]));

		$this->assertTrue($fw->ok(), 'la série se crée : '.$fw);

		$cTaskPlantation = $this->getTasks($eSeries, $this->getAction(ACTION_PLANTATION));

		$this->assertEquals(1, $cTaskPlantation->count(), 'une plantation');
		$this->assertEquals([$eToolPlantation['id']], $cTaskPlantation->first()['tools'], 'la plantation garde son matériel, sans celui d\'une autre structure ni d\'une autre action');

		$this->assertEquals(0, $this->getTasks($eSeries, $this->getAction(ACTION_SEMIS_PEPINIERE))->count(), 'aucun semis en pépinière n\'est créé pour son matériel');

		$this->assertEquals(0, $this->getTasks($eSeries, $eAction)->count(), 'une intervention postée sous `tasks` n\'est pas créée');

	}

	public function testVarietiesToolJoinsTheNurseryTools(): void {

		foreach([ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION] as $fqn) {
			if($this->requireAction($fqn) === FALSE) {
				return;
			}
		}

		$eToolTray = $this->createTool();
		\work\Tool::model()->update($eToolTray, ['routineName' => 'tray', 'routineValue' => ['value' => 77, 'length' => 53, 'width' => 31]]);

		$eToolNursery = $this->createTool($this->getAction(ACTION_SEMIS_PEPINIERE));

		[$fw, $eSeries] = $this->create($this->getCreateInput([
			$this->getProduction($this->getPlant(), [
				'seedling' => Cultivation::YOUNG_PLANT,
				'varietiesUnit' => Cultivation::TRAY,
				'varietiesTool' => (string)$eToolTray['id'],
				'varieties' => ['variety' => [''], 'varietyCreate' => [''], 'varietyPartTray' => [$eToolTray['id'] => ['1']]],
				'seedlingSeeds' => '1',
				'actions' => [ACTION_SEMIS_PEPINIERE => $this->getSeason().'-W10', ACTION_PLANTATION => $this->getSeason().'-W15'],
				'actionsTools' => [ACTION_SEMIS_PEPINIERE => [(string)$eToolNursery['id']]],
			]),
		]));

		$this->assertTrue($fw->ok(), 'la série se crée : '.$fw);

		$tools = $this->getTasks($eSeries, $this->getAction(ACTION_SEMIS_PEPINIERE))->first()['tools'] ?? NULL;

		if($tools !== NULL) {
			sort($tools);
		}

		$expected = [$eToolNursery['id'], $eToolTray['id']];
		sort($expected);

		$this->assertEquals($expected, $tools, 'le semis en pépinière porte le matériel choisi et la plaque des variétés, une fois chacun');

	}

	// Le refus d'une production nomme son rang, d'où l'écran tire la tuile en faute
	public function testRefusalIsWrappedByProductionIndex(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		[$fw] = $this->create($this->getCreateInput([
			$this->getProduction($this->getPlant(), ['actionsTools' => [ACTION_PLANTATION => [\work\Tool::getCreateReference('Semoir '.uniqid())]]]),
			$this->getProduction($this->createPlant(), ['actionsTools' => [ACTION_PLANTATION => [\work\Tool::getCreateReference('')]]]),
		]));

		$this->assertTrue($fw->has('Tool::name.check'), 'le nom vide est refusé : '.$fw);
		$wrappers = array_column($fw->get(), 3);

		$this->assertEquals(['actionsTools[1]['.ACTION_PLANTATION.']'], $wrappers, 'le refus nomme la seconde production et sa tuile, et elle seule');

	}

	/**
	 * Depuis un itinéraire, la tuile d'implantation remplace le matériel de l'intervention de l'itinéraire, et ses autres
	 * interventions, qui n'ont pas de tuile, sont créées avec la série.
	 */
	public function testSequenceFlowToolsAreReplacedAndFlowsKept(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eAction = $this->createActionCulture();
		$eToolFlow = $this->createTool();
		$eToolPosted = $this->createTool();

		$eSequence = $this->createSequence(1);
		$eCrop = $this->getCrops($eSequence)->first();

		$eFlowPlantation = $this->createFlow($eSequence, $eCrop, ACTION_PLANTATION, 15);
		\sequence\Flow::model()->update($eFlowPlantation, ['tools' => [$eToolFlow['id']]]);

		// L'action de la frise ne se lit pas par un fqn : l'intervention de l'itinéraire est posée sur la plantation, puis rattachée à elle
		$eFlowAction = $this->createFlow($eSequence, $eCrop, ACTION_PLANTATION, 20);
		\sequence\Flow::model()->update($eFlowAction, ['action' => $eAction]);

		[$fw, $eSeries] = $this->create($this->getCreateInput([
			$this->getProduction($eCrop['plant'], [
				'crop' => (string)$eCrop['id'],
				'actionsTools' => [ACTION_PLANTATION => [(string)$eToolPosted['id']]],
			]),
		], ['sequence' => (string)$eSequence['id'], 'use' => Series::BED, 'bedWidth' => '80', 'alleyWidth' => '40', 'lengthTarget' => '20', 'areaTarget' => '']));

		$this->assertTrue($fw->ok(), 'la série se crée depuis l\'itinéraire : '.$fw);

		$cTaskPlantation = $this->getTasks($eSeries, $this->getAction(ACTION_PLANTATION));

		$this->assertEquals(1, $cTaskPlantation->count(), 'une seule plantation, celle de l\'itinéraire');
		$this->assertEquals([$eToolPosted['id']], $cTaskPlantation->first()['tools'], 'le matériel de la tuile remplace celui de l\'itinéraire');

		$cTask = $this->getTasks($eSeries, $eAction);

		$this->assertEquals(1, $cTask->count(), 'l\'intervention de l\'itinéraire est créée');
		$this->assertEquals($this->getSeason().'-W20', $cTask->first()['plannedWeek'], 'à la semaine de l\'itinéraire');

	}

	/**
	 * Une autre intervention de la production n'a pas de tuile, mais elle suit l'implantation déplacée du même nombre de
	 * semaines, son matériel gardé, jusque dans la saison suivante. Une intervention faite ou sans semaine ne bouge pas, et
	 * `tasks` posté ne déplace ni ne crée rien.
	 */
	public function testUpdateShiftsOtherTasksWithTheImplantation(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eAction = $this->createActionCulture();
		$eTool = $this->createTool($eAction);
		$eToolPlantation = $this->createTool();

		$eCultivation = $this->getCultivation();
		$eSeries = $this->getSeriesForUpdate($eCultivation['series']);

		$eTaskPlantation = $this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $this->getSeason().'-W15');

		// Un outil d'une autre action déjà posé sur la plantation reste quand la frise le reposte, comme dans une intervention modifiée
		$eToolKept = $this->createTool($this->createActionCulture());
		Task::model()->update($eTaskPlantation, ['tools' => [$eToolKept['id']]]);

		$eTask = $this->createTaskOf($eCultivation, $eAction, $this->getSeason().'-W20');
		Task::model()->update($eTask, ['tools' => [$eTool['id']]]);

		$eTaskLate = $this->createTaskOf($eCultivation, $eAction, $this->getSeason().'-W52');
		$eTaskDone = $this->createTaskOf($eCultivation, $eAction, $this->getSeason().'-W18', Task::DONE);
		$eTaskUnplanned = $this->createTaskOf($eCultivation, $eAction, NULL);

		$fw = $this->update($eSeries, $this->getUpdateInput($eSeries, [
			[$eCultivation, [
				'actions' => [ACTION_PLANTATION => $this->getSeason().'-W17'],
				'actionsTools' => [ACTION_PLANTATION => [(string)$eToolPlantation['id'], (string)$eToolKept['id']]],
				// Ce que la frise postait avant le 2026-12-04 : un déplacement de l'intervention et une intervention neuve
				'tasks' => [
					0 => ['task' => (string)$eTask['id'], 'action' => '', 'week' => $this->getSeason().'-W30', 'tools' => []],
					'a1' => ['action' => (string)$eAction['id'], 'week' => $this->getSeason().'-W30'],
				],
			]],
		]));

		$this->assertTrue($fw->ok(), 'la modification s\'enregistre : '.$fw);

		$cTask = Task::model()
			->select('id', 'plannedWeek', 'doneWeek', 'tools', 'status')
			->whereSeries($eSeries)
			->whereAction($eAction)
			->getCollection(index: 'id');

		$this->assertEquals(4, $cTask->count(), 'aucune intervention créée à côté');
		$this->assertEquals([$this->getSeason().'-W22', [$eTool['id']]], [$cTask[$eTask['id']]['plannedWeek'], $cTask[$eTask['id']]['tools']], 'l\'intervention à faire suit la plantation de deux semaines, matériel gardé, sans tenir compte de `tasks`');
		// La semaine 52 décalée de deux tombe sur la semaine 1 ou 2 de l'année suivante, selon que l'année compte 52 ou 53 semaines
		$this->assertEquals((string)($this->getSeason() + 1), substr($cTask[$eTaskLate['id']]['plannedWeek'], 0, 4), 'la saison ne borne pas le décalage');
		$this->assertEquals([$this->getSeason().'-W18', $this->getSeason().'-W18'], [$cTask[$eTaskDone['id']]['plannedWeek'], $cTask[$eTaskDone['id']]['doneWeek']], 'l\'intervention faite ne bouge pas');
		$this->assertEquals(NULL, $cTask[$eTaskUnplanned['id']]['plannedWeek'], 'l\'intervention sans semaine reste sans semaine');

		$eTaskPlantationAfter = Task::model()->select('plannedWeek', 'tools')->whereId($eTaskPlantation['id'])->get();

		$this->assertEquals($this->getSeason().'-W17', $eTaskPlantationAfter['plannedWeek'], 'la plantation se déplace');
		$this->assertEquals([$eToolPlantation['id'], $eToolKept['id']], $eTaskPlantationAfter['tools'], 'la plantation à faire prend son matériel et garde l\'outil déjà posé d\'une autre action');

	}

	/** La pépinière déplacée seule ne déplace pas les autres interventions : elles suivent l'implantation. */
	public function testNurseryMoveDoesNotShiftOtherTasks(): void {

		foreach([ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION] as $fqn) {
			if($this->requireAction($fqn) === FALSE) {
				return;
			}
		}

		$eAction = $this->createActionCulture();

		$eCultivation = $this->getCultivation();
		$eSeries = $this->getSeriesForUpdate($eCultivation['series']);

		$eTaskNursery = $this->createTask($eCultivation, ACTION_SEMIS_PEPINIERE, Task::TODO, $this->getSeason().'-W10');
		$this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $this->getSeason().'-W15');
		$eTask = $this->createTaskOf($eCultivation, $eAction, $this->getSeason().'-W20');

		$fw = $this->update($eSeries, $this->getUpdateInput($eSeries, [
			[$eCultivation, [
				// Sans plant élevé, le build retire la pépinière des étapes postées
				'seedling' => Cultivation::YOUNG_PLANT,
				'seedlingSeeds' => '1',
				'actions' => [ACTION_SEMIS_PEPINIERE => $this->getSeason().'-W08', ACTION_PLANTATION => $this->getSeason().'-W15'],
			]],
		]));

		$this->assertTrue($fw->ok(), 'la modification s\'enregistre : '.$fw);
		$this->assertEquals($this->getSeason().'-W08', Task::model()->select('plannedWeek')->whereId($eTaskNursery['id'])->get()['plannedWeek'], 'la pépinière se déplace');
		$this->assertEquals($this->getSeason().'-W20', Task::model()->select('plannedWeek')->whereId($eTask['id'])->get()['plannedWeek'], 'l\'intervention reste à sa semaine');

	}

	/**
	 * Une série de deux productions, A puis B par espèce, sa plantation posée sur la série en semaine 15, et une autre
	 * intervention en semaine 20 sur A, sur B et sur la série.
	 */
	private function createSharedImplantation(): array {

		$eAction = $this->createActionCulture();

		$eSeries = $this->createSeries('Série de deux productions');

		$ePlantFirst = $this->createPlant();
		$ePlantSecond = $this->createPlant();
		// Le nom du décor se préfixe en base pour fixer l'ordre par espèce, que build() n'a pas à éprouver ici
		\plant\Plant::model()->update($ePlantFirst, ['name' => 'A '.$ePlantFirst['name']]);
		\plant\Plant::model()->update($ePlantSecond, ['name' => 'B '.$ePlantSecond['name']]);

		$eCultivationFirst = $this->createCultivation($eSeries, $ePlantFirst);
		$eCultivationSecond = $this->createCultivation($eSeries, $ePlantSecond);

		// Une intervention posée sur la série n'a ni production ni espèce, que le décor retire en base après coup
		$eTaskPlantation = $this->createTask($eCultivationFirst, ACTION_PLANTATION, Task::TODO, $this->getSeason().'-W15');
		Task::model()->update($eTaskPlantation, ['cultivation' => new Cultivation(), 'plant' => new \plant\Plant()]);

		$eTaskSeries = $this->createTaskOf($eCultivationFirst, $eAction, $this->getSeason().'-W20');
		Task::model()->update($eTaskSeries, ['cultivation' => new Cultivation(), 'plant' => new \plant\Plant()]);

		return [
			$this->getSeriesForUpdate($eSeries),
			$eCultivationFirst,
			$eCultivationSecond,
			[
				'plantation' => $eTaskPlantation,
				'first' => $this->createTaskOf($eCultivationFirst, $eAction, $this->getSeason().'-W20'),
				'second' => $this->createTaskOf($eCultivationSecond, $eAction, $this->getSeason().'-W20'),
				'series' => $eTaskSeries,
			],
		];

	}

	/** Les semaines des interventions `$tasks` de la série, sous leurs clés. */
	private function getWeeks(Series $eSeries, array $tasks): array {

		$weeks = Task::model()
			->select('id', 'plannedWeek')
			->whereSeries($eSeries)
			->getCollection()
			->getColumn('plannedWeek', 'id');

		return array_map(fn(Task $eTask) => $weeks[$eTask['id']] ?? NULL, $tasks);

	}

	/**
	 * Une plantation posée sur la série, sans production, arrive dans la saisie de chaque production. Seule la première
	 * du formulaire la déplace et décale ses interventions et celles de la série : la suivante, qui reposte la semaine
	 * chargée, ne la remet pas en place et ne décale pas les siennes en sens inverse.
	 */
	public function testSharedImplantationShiftsOnce(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		[$eSeries, $eCultivationFirst, $eCultivationSecond, $tasks] = $this->createSharedImplantation();

		// La seconde production s'écrit après la première et reposte la semaine chargée
		$fw = $this->update($eSeries, $this->getUpdateInput($eSeries, [
			[$eCultivationFirst, ['actions' => [ACTION_PLANTATION => $this->getSeason().'-W17']]],
			[$eCultivationSecond, ['actions' => [ACTION_PLANTATION => $this->getSeason().'-W15']]],
		]));

		$this->assertTrue($fw->ok(), 'la modification s\'enregistre : '.$fw);

		$this->assertEquals([
			'plantation' => $this->getSeason().'-W17',
			'first' => $this->getSeason().'-W22',
			'second' => $this->getSeason().'-W20',
			'series' => $this->getSeason().'-W22',
		], $this->getWeeks($eSeries, $tasks), 'la plantation de la série suit la première production, qui décale les siennes et celles de la série, la seconde garde les siennes');

	}

	/**
	 * La première production qui change d'espèce dans le même enregistrement reste la première : son rang suit l'ordre
	 * du formulaire, pas celui que la base prend en cours d'écriture.
	 */
	public function testSharedImplantationFollowsTheFormOrderWhenThePlantChanges(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		[$eSeries, $eCultivationFirst, $eCultivationSecond, $tasks] = $this->createSharedImplantation();

		$ePlantLast = $this->createPlant();
		// Comme plus haut, le préfixe range l'espèce après celle de B
		\plant\Plant::model()->update($ePlantLast, ['name' => 'Z '.$ePlantLast['name']]);

		$fw = $this->update($eSeries, $this->getUpdateInput($eSeries, [
			[$eCultivationFirst, ['plant' => (string)$ePlantLast['id'], 'actions' => [ACTION_PLANTATION => $this->getSeason().'-W17']]],
			[$eCultivationSecond, ['actions' => [ACTION_PLANTATION => $this->getSeason().'-W15']]],
		]));

		$this->assertTrue($fw->ok(), 'la modification s\'enregistre : '.$fw);

		$this->assertEquals([
			'plantation' => $this->getSeason().'-W17',
			'first' => $this->getSeason().'-W22',
			'second' => $this->getSeason().'-W20',
			'series' => $this->getSeason().'-W22',
		], $this->getWeeks($eSeries, $tasks), 'la production passée en Z garde la plantation de la série');

	}

	/** La première production retirée, la suivante porte la plantation de la série et la déplace. */
	public function testSharedImplantationPassesToTheNextProductionWhenTheFirstIsRemoved(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		[$eSeries, , $eCultivationSecond, $tasks] = $this->createSharedImplantation();

		$fw = $this->update($eSeries, $this->getUpdateInput($eSeries, [
			[$eCultivationSecond, ['actions' => [ACTION_PLANTATION => $this->getSeason().'-W17']]],
		]));

		$this->assertTrue($fw->ok(), 'la modification s\'enregistre : '.$fw);

		unset($tasks['first']);

		$this->assertEquals([
			'plantation' => $this->getSeason().'-W17',
			'second' => $this->getSeason().'-W22',
			'series' => $this->getSeason().'-W22',
		], $this->getWeeks($eSeries, $tasks), 'la production restante déplace la plantation de la série et décale les siennes et celles de la série');

	}

	/**
	 * Le matériel que la saisie d'une tuile propose de créer (retour 159) arrive sous \work\Tool::getCreateReference() :
	 * il se crée une fois avec la série, même nommé par deux tuiles, et rejoint le matériel de chacune ; le nom d'un
	 * matériel actif reprend ce matériel.
	 */
	public function testCreateNamesNewTools(): void {

		foreach([ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION] as $fqn) {
			if($this->requireAction($fqn) === FALSE) {
				return;
			}
		}

		$eToolExisting = $this->createTool($this->createActionCulture());

		$name = 'Planteuse « neuve » & co '.uniqid();
		$nameOther = 'Bineuse '.uniqid();

		[$fw, $eSeries] = $this->create($this->getCreateInput([
			$this->getProduction($this->getPlant(), [
				'seedling' => Cultivation::YOUNG_PLANT,
				'seedlingSeeds' => '1',
				'actions' => [ACTION_SEMIS_PEPINIERE => $this->getSeason().'-W10', ACTION_PLANTATION => $this->getSeason().'-W15'],
				'actionsTools' => [
					ACTION_SEMIS_PEPINIERE => [
						\work\Tool::getCreateReference($name),
						\work\Tool::getCreateReference($nameOther),
						\work\Tool::getCreateReference($eToolExisting['name'])
					],
					ACTION_PLANTATION => [\work\Tool::getCreateReference(mb_strtoupper($name))],
				],
			]),
		]));

		$this->assertTrue($fw->ok(), 'la série se crée : '.$fw);

		$cTool = \work\Tool::model()
			->select(['id', 'name', 'action', 'routineName', 'status'])
			->whereStructure($this->eStructure)
			->whereName('IN', [$name, $nameOther])
			->getCollection(index: 'name');

		$this->assertEquals(2, $cTool->count(), 'deux matériels créés, le nom tapé dans deux tuiles une seule fois : '.implode(', ', array_keys($cTool->getArrayCopy())));

		if($this->assertDecorPresent($cTool->offsetExists($name), 'le matériel « '.$name.' » est créé sous le nom tapé dans la première tuile') === FALSE) {
			return;
		}

		$eTool = $cTool[$name];

		$this->assertTrue($eTool['action']->empty(), 'le matériel créé ne se rattache à aucune action');
		$this->assertEquals(NULL, $eTool['routineName'], 'ni à une routine');
		$this->assertEquals(\work\Tool::ACTIVE, $eTool['status'], 'il est actif');

		$this->assertEquals([$eTool['id']], $this->getTasks($eSeries, $this->getAction(ACTION_PLANTATION))->first()['tools'], 'la plantation porte le matériel créé par l\'autre tuile');

		$tools = $this->getTasks($eSeries, $this->getAction(ACTION_SEMIS_PEPINIERE))->first()['tools'];
		sort($tools);
		$expected = [$eTool['id'], $cTool[$nameOther]['id'], $eToolExisting['id']];
		sort($expected);

		$this->assertEquals($expected, $tools, 'le semis en pépinière porte les deux matériels créés et le matériel actif de même nom');

	}

	/** En modification, le matériel créé rejoint l'intervention d'implantation que la tuile déplace. */
	public function testUpdateNamesNewTools(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eCultivation = $this->getCultivation();
		$eSeries = $this->getSeriesForUpdate($eCultivation['series']);

		$eTask = $this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $this->getSeason().'-W15');

		$name = 'Herse '.uniqid();

		$fw = $this->update($eSeries, $this->getUpdateInput($eSeries, [
			[$eCultivation, [
				'actionsTools' => [ACTION_PLANTATION => [\work\Tool::getCreateReference($name)]],
			]],
		]));

		$this->assertTrue($fw->ok(), 'la modification s\'enregistre : '.$fw);

		$eTool = \work\ToolLib::getActiveByName($this->eStructure, $name);

		$this->assertTrue($eTool->notEmpty(), 'le matériel est créé');
		$this->assertEquals([$eTool['id']], Task::model()->select('tools')->whereId($eTask['id'])->get()['tools'], 'la plantation le porte');

	}

	public function testNewToolRefusals(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$this->stopOnClosedTransaction('avant le produit');

		$routineName = \work\RoutineLib::getProducts()[0];

		// Le produit en concurrence de nom, posé par le modèle : seuls comptent son nom et sa routine de produit, que build() n'éprouve pas ici
		$eToolProduct = new \work\Tool([
			'name' => 'Produit de la frise '.uniqid(),
			'structure' => $this->eStructure,
			'action' => new \work\Action(),
			'stock' => NULL,
			'comment' => NULL,
			'routineName' => $routineName,
			'routineValue' => [],
			'status' => \work\Tool::ACTIVE,
		]);

		\work\Tool::model()->insert($eToolProduct);

		$cases = [
			'le nom d\'un produit' => [\work\Tool::getCreateReference($eToolProduct['name']), 'Cultivation::tools.product'],
			'un nom vide' => [\work\Tool::getCreateReference(''), 'Tool::name.check'],
			'un nom trop long' => [\work\Tool::getCreateReference(str_repeat('a', 200)), 'Tool::name.check'],
		];

		foreach($cases as $case => [$reference, $error]) {

			[$fw] = $this->create($this->getCreateInput([
				$this->getProduction($this->getPlant(), [
					'actionsTools' => [ACTION_PLANTATION => [$reference]],
				]),
			]));

			$this->assertTrue($fw->has($error), $case.' est refusé par '.$error.' : '.$fw);

		}

		// Un membre qui planifie écrit la série (Cultivation::canWrite()) sans gérer la structure : buildToolsNew() est sa seule barrière
		$memberCache = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
		$cMemberOnlineInitial = $memberCache->getValue();
		$eUserInitial = \user\ConnectionLib::getOnline();

		$eUser = new \user\User(['id' => 940000]);
		\user\ConnectionLib::setOnline($eUser);

		// Les propriétés que le chargement d'une structure lit sur son membre, que le produit pose toujours en base
		$memberCache->setValue(NULL, $cMemberOnlineInitial + [
			$eUser['id'] => new \Collection([$this->eStructure['id'] => new \structure\Member([
				'structure' => $this->eStructure['id'],
				'viewSellingSales' => \structure\Member::SALE,
				'viewToolboxFavorites' => NULL,
				'visitedAt' => \Clock::datetime(),
				'role' => new \structure\Role([
					'admin' => FALSE,
					'accounting' => \structure\Role::DENIED,
					'accountingAnalyze' => FALSE,
					'selling' => FALSE,
					'planning' => \structure\Role::FULL,
					'productionAnalyze' => FALSE,
					'productionObserve' => FALSE,
					'commercialisation' => FALSE,
					'commercialisationAnalyze' => FALSE,
				]),
			])]),
		]);

		try {

			[$fw] = $this->create($this->getCreateInput([
				$this->getProduction($this->getPlant(), [
					'actionsTools' => [ACTION_PLANTATION => [\work\Tool::getCreateReference('Matériel du membre '.uniqid())]],
				]),
			]));

			$this->assertTrue($fw->has('Cultivation::tools.create'), 'un membre qui ne gère pas la structure ne crée pas de matériel : '.$fw);

		} finally {
			$memberCache->setValue(NULL, $cMemberOnlineInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

		$this->assertTrue(AlertUi::getError('Cultivation::tools.create') !== NULL, 'le refus des droits a son message');
		$this->assertTrue(AlertUi::getError('Cultivation::tools.product') !== NULL, 'le refus du nom d\'un produit a son message');

	}

	/** Une intervention de la série d'une action donnée, sur une production ou sur la série seule. */
	private function createTaskOf(Cultivation $eCultivation, \work\Action $eAction, ?string $week, string $status = Task::TODO): Task {

		$this->stopOnClosedTransaction('avant createTaskOf()');

		$eTask = new Task([
			'structure' => $this->eStructure,
			'series' => $eCultivation['series'],
			'cultivation' => $eCultivation->exists() ? $eCultivation : new Cultivation(),
			'plant' => $eCultivation['plant'],
			'action' => $eAction,
			'category' => $this->getCategoryCulture(),
			'status' => $status,
			'repeatMaster' => new Repeat(),
		]);

		if($status === Task::DONE) {
			$eTask['doneWeek'] = $week;
			$eTask['doneDate'] = NULL;
		} else {
			$eTask['plannedWeek'] = $week;
			$eTask['plannedDate'] = NULL;
		}

		TaskLib::create($eTask);

		return $eTask;

	}

}
?>
