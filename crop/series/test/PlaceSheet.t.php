<?php
namespace series;

/**
 * La fiche d'une série sur le plan d'assolement (`series/place:sheet`) et ses gestes (`doHarvest`, `doCreate`), passés
 * par les routes comme le navigateur les appelle : sa donnée, qui est celle du plan 3D pour cette série, les gestes
 * réservés à une série en place aujourd'hui, ce qui s'écrit, ce qui se refuse, et la réponse, égale à ce que la
 * fiche rechargée en montre.
 *
 * Le décor est celui des gestes du planning (`\planning\HarvestFixtureTest`), qui pose l'heure le jeudi de la
 * semaine 39 et sait exécuter une page puis sa vue. La planche est neuve à chaque cas : elle ne porte que les
 * séries que la méthode y place.
 *
 * Lancement : dev/test package=series file=PlaceSheet
 */
class PlaceSheetTest extends \planning\HarvestFixtureTest {

	/**
	 * Une série a des gestes si sa planche la porte aujourd'hui ; ni une série à venir, ni une série finie ou clôturée
	 * n'en ont, pas plus que celle d'une saison voisine qui n'est plus en terre. Une série sans dates n'en a que sur
	 * l'année en cours. Les cultures se lisent dans tous les cas : la fiche du plan de culture pose leur vignette, et
	 * « Récolter », qui les propose, reste borné aux séries en place par `PlaceSheetUi`.
	 */
	public function testGesturesOnlyInPlace(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eBed = $this->createBed();

		$eSeriesRunning = $this->createSeriesOn($eBed, 'En place', 30, 45);
		$eSeriesUpcoming = $this->createSeriesOn($eBed, 'À venir', 45, 50);
		$eSeriesFinished = $this->createSeriesOn($eBed, 'Terminée', 10, 20);
		$eSeriesClosed = $this->createSeriesOn($eBed, 'Clôturée', 30, 45);

		$this->closeSeries($eSeriesClosed);

		$inPlace = [];

		foreach([$eSeriesRunning, $eSeriesUpcoming, $eSeriesFinished, $eSeriesClosed] as $eSeries) {

			[$data] = $this->callSheet($eSeries);

			if($this->assertDecorPresent($data !== NULL, 'la fiche de la série '.$eSeries['name'].' se lit') === FALSE) {
				return;
			}

			$inPlace[$eSeries['name']] = [$data->inPlace, $data->cCultivation->count()];

		}

		$this->assertEquals([
			'En place' => [TRUE, 1],
			'À venir' => [FALSE, 1],
			'Terminée' => [FALSE, 1],
			'Clôturée' => [FALSE, 1],
		], $inPlace, 'les gestes ne suivent pas la place de la série, ou la fiche perd les cultures dont le plan de culture pose la vignette');

		// Le bloc d'une saison voisine ouvre la fiche de sa série, sur la saison de la série, et une série sans dates n'est
		// en place que sur l'année en cours
		$eSeriesPast = $this->createSeriesOn($eBed, 'Saison passée', 30, 45);
		$this->moveSeries($eSeriesPast, $this->getSeason() - 1);
		$this->setBedWeeks($eSeriesPast, 30, 45);

		$eSeriesUndated = $this->createSeriesOn($eBed, 'Sans dates', 30, 45);
		$this->setBedWeeks($eSeriesUndated, NULL, NULL);

		$eSeriesPastUndated = $this->createSeriesOn($eBed, 'Saison passée sans dates', 30, 45);
		$this->moveSeries($eSeriesPastUndated, $this->getSeason() - 1);
		$this->setBedWeeks($eSeriesPastUndated, NULL, NULL);

		$sheets = [];

		foreach([$eSeriesPast, $eSeriesUndated, $eSeriesPastUndated] as $eSeries) {

			[$data] = $this->callSheet($eSeries);

			if($this->assertDecorPresent($data !== NULL, 'la fiche de la série '.$eSeries['name'].' se lit') === FALSE) {
				return;
			}

			$sheets[$eSeries['name']] = [$data->sheet['season'], $data->inPlace];

		}

		$this->assertEquals([
			'Saison passée' => [$this->getSeason() - 1, FALSE],
			'Sans dates' => [$this->getSeason(), TRUE],
			'Saison passée sans dates' => [$this->getSeason() - 1, FALSE],
		], $sheets, 'la fiche d\'une série n\'est pas sur sa saison, ou ses gestes ne suivent pas ses dates');

	}

	/**
	 * Une série en place aujourd'hui a ses gestes quelle que soit sa saison, de part et d'autre du 1er janvier : celle de
	 * l'an prochain semée en décembre, le 28/12, et celle de l'an passé encore en terre, le 02/01. Sa récolte s'écrit sur
	 * sa culture, dans la semaine du jour.
	 */
	public function testGesturesAcrossTheNewYear(): void {

		if($this->requireDecor() === FALSE or $this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$eBed = $this->createBed();

		$this->setClock($this->getSeason().'-12-28 10:00:00');

		$eSeriesNext = $this->createSeriesOn($eBed, 'Saison prochaine', 30, 45);
		$this->moveSeries($eSeriesNext, $this->getSeason() + 1);

		// De la semaine 50 de l'année en cours, qui précède le 28/12 quelle que soit l'année, à la semaine 20 de la saison
		$this->setBedWeeks($eSeriesNext, -50, 20);

		$this->assertGestures($eSeriesNext, $this->getSeason() + 1, 'la série de l\'an prochain en place le 28/12');

		$this->setClock(($this->getSeason() + 1).'-01-02 10:00:00');

		// De la semaine 30 de la saison à la semaine 2 de l'année suivante, qui suit le 02/01 quelle que soit l'année
		$eSeriesPrevious = $this->createSeriesOn($eBed, 'Saison passée', 30, 102);

		$this->assertGestures($eSeriesPrevious, $this->getSeason(), 'la série de l\'an passé en place le 02/01');

	}

	/**
	 * La donnée de la fiche est celle que le plan 3D lit pour la série : la même série, ses places, toutes ses
	 * interventions et ses récoltes, et les planches qu'elle occupe.
	 */
	public function testSheetIsTheScene(): void {

		if($this->requireDecor() === FALSE or $this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$eBed = $this->createBed();
		$eBedOther = $this->createBed();

		$eSeries = $this->createSeriesOn($eBed, 'En place', 30, 45);
		$eSeriesNeighbour = $this->createSeriesOn($eBed, 'Voisine', 30, 45);
		$this->createPlace($eSeries, $eBedOther, 10);

		$eCultivation = $this->getCultivationOf($eSeries);

		$this->createTask($eCultivation, ACTION_PLANTATION, Task::DONE, $this->getSeason().'-W30');
		$this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $this->getSeason().'-W40');
		$this->createTask($this->getCultivationOf($eSeriesNeighbour), ACTION_PLANTATION, Task::TODO, \Clock::week());

		[, $action] = $this->callGesture('doHarvest', $this->getHarvestInput($eCultivation));

		if($this->assertTrue($action instanceof \ViewAction, 'la récolte du décor est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$sheet = SeriesLib::getSheet($this->eStructure, $eSeries, $this->getSeason());
		$scene = \map\SceneLib::getByStructure($this->eStructure, $this->getSeason());

		$bySeries = fn(array $rows, array $columns) => array_values(array_filter($rows, fn(array $row) => $row[array_search('series', $columns)] === $eSeries['id']));

		$this->assertEquals(array_values(array_filter($scene['series'], fn(array $series) => $series['id'] === $eSeries['id'])), $sheet['series'], 'la série de la fiche diffère de celle du plan 3D');
		$this->assertEquals(array_values(array_filter($scene['places'], fn(array $place) => $place['series'] === $eSeries['id'])), $sheet['places'], 'les places de la fiche diffèrent de celles du plan 3D');
		$this->assertEquals($bySeries($scene['tasks'], $scene['columns']['tasks']), $sheet['tasks'], 'les interventions de la fiche diffèrent de celles du plan 3D');
		$this->assertEquals($bySeries($scene['harvests'], $scene['columns']['harvests']), $sheet['harvests'], 'les récoltes de la fiche diffèrent de celles du plan 3D');
		$this->assertEquals([$scene['columns']['tasks'], $scene['columns']['harvests']], [$sheet['columns']['tasks'], $sheet['columns']['harvests']], 'les colonnes de la fiche diffèrent de celles du plan 3D');

		$this->assertEquals(3, count($sheet['tasks']), 'la fiche ne porte pas toutes les interventions de la série, faite, à venir et récolte');
		$this->assertEquals([$eBed['id'], $eBedOther['id']], array_column($sheet['beds'], 'id'), 'la fiche ne porte pas les deux planches de la série');

		$actions = array_column($sheet['actions'], 'id');

		foreach($sheet['tasks'] as $task) {
			$this->assertTrue(in_array($task[array_search('action', $sheet['columns']['tasks'])], $actions, TRUE), 'une intervention de la fiche a une action qu\'elle ne nomme pas');
		}

	}

	/**
	 * « Récolter » poste sur la fiche : la récolte s'écrit sur la culture, le panneau se ferme et la fiche seule se
	 * redessine, comme la fiche rechargée la montre.
	 */
	public function testHarvestRedrawsTheSheet(): void {

		if($this->requireDecor() === FALSE or $this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$eBed = $this->createBed();
		$eSeries = $this->createSeriesOn($eBed, 'En place', 30, 45);
		$eCultivation = $this->getCultivationOf($eSeries);

		[$instructions, $action] = $this->callGesture('doHarvest', $this->getHarvestInput($eCultivation));

		if($this->assertTrue($action instanceof \ViewAction, 'la récolte est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$harvested = (float)Task::model()
			->whereCultivation($eCultivation)
			->whereAction($this->getAction(ACTION_RECOLTE))
			->whereDoneWeek(\Clock::week())
			->getValue(new \Sql('SUM(harvest)', 'float'));

		$this->assertEquals(3.0, $harvested, 'la récolte saisie n\'est pas écrite sur la culture');
		$this->assertTrue(str_contains(json_encode($instructions), 'PlanningHarvestKeypad.close()'), 'le pavé de récolte reste ouvert');
		$this->assertEquals(['#place-sheet'], $this->getSelectors($instructions), 'la récolte redessine autre chose que la fiche');
		$this->assertSameAsReloaded($eSeries, $instructions, 'après la récolte');

		[$data] = $this->callSheet($eSeries);

		$this->assertEquals(3.0, (float)array_sum(array_column($data->sheet['harvests'], array_search('quantity', $data->sheet['columns']['harvests']))), 'la fiche ne porte pas la récolte saisie');

	}

	/**
	 * « Intervention » ouvre le panneau du planning rempli des cultures de la série, qui poste sur la fiche : l'intervention
	 * s'écrit faite aujourd'hui sur la culture, le panneau se ferme et la fiche se redessine, comme la fiche rechargée la
	 * montre.
	 */
	public function testCreateRedrawsTheSheet(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eBed = $this->createBed();
		$eSeries = $this->createSeriesOn($eBed, 'En place', 30, 45);
		$eCultivation = $this->getCultivationOf($eSeries);

		$action = $this->executePage('planning/taskWeek:create', ['id' => $this->eStructure['id'], 'week' => \Clock::week(), 'origin' => 'assolement', 'series' => $eSeries['id']], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'le panneau ne s\'ouvre pas depuis la fiche') === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals('placeSheet', $data->page, 'le panneau ouvert depuis la fiche ne poste pas sur elle');
		$this->assertEquals([$eCultivation['id']], $data->eTask['cCultivationChosen']->getIds(), 'le panneau ne part pas rempli des cultures de la série');
		$this->assertEquals($eSeries['id'], $data->post['series'], 'le panneau ne réémet pas la série de la fiche');

		// Le panneau se rend : la culture choisie d'office passe par la valeur par défaut d'« Espèce ou série »
		$this->runView('create', $action, 'taskDay', 'planning');

		[$instructions, $action] = $this->callGesture('doCreate', $this->getCreateInput($eSeries, $eCultivation));

		if($this->assertTrue($action instanceof \ViewAction, 'l\'intervention est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$created = Task::model()
			->whereCultivation($eCultivation)
			->whereAction($this->getAction(ACTION_PLANTATION))
			->whereStatus(Task::DONE)
			->whereDoneDate(\Clock::date())
			->count();

		$this->assertEquals(1, $created, 'l\'intervention n\'est pas écrite faite aujourd\'hui sur la culture');
		$this->assertTrue(in_array('#panel-planning-task-create', $this->getClosedPanels($instructions), TRUE), 'le panneau d\'intervention reste ouvert');
		$this->assertEquals(['#place-sheet'], $this->getSelectors($instructions), 'l\'intervention redessine autre chose que la fiche');
		$this->assertSameAsReloaded($eSeries, $instructions, 'après l\'intervention');

	}

	/** Une série ou une culture d'une autre structure ne se lit ni ne s'écrit par les routes de la structure. */
	public function testForeignStructureRefused(): void {

		if($this->requireDecor() === FALSE or $this->requireStructureForeign() === FALSE) {
			return;
		}

		// Une culture d'une autre structure et sa série vivent dans la base de celle-ci : vu de la structure du
		// décor, leurs identifiants sont absents de sa base, et le cas ne lit que ces identifiants.
		$eCultivationForeign = new Cultivation([
			'id' => 999999999,
			'series' => new Series(['id' => 999999999])
		]);

		[, , $action] = $this->callSheet($eCultivationForeign['series']);

		$this->assertFalse($action instanceof \ViewAction, 'la fiche d\'une série d\'une autre structure se lit');

		$tasks = Task::model()->whereCultivation($eCultivationForeign)->count();

		[, $action] = $this->callGesture('doHarvest', $this->getHarvestInput($eCultivationForeign));

		$this->assertFalse($action instanceof \ViewAction, 'la récolte sur une culture d\'une autre structure est acceptée');
		$this->assertEquals($tasks, Task::model()->whereCultivation($eCultivationForeign)->count(), 'la culture d\'une autre structure a reçu une récolte');

		[, $action] = $this->callGesture('doCreate', $this->getCreateInput($eCultivationForeign['series'], $eCultivationForeign));

		$this->assertFalse($action instanceof \ViewAction, 'une intervention sur une série d\'une autre structure est acceptée');
		$this->assertEquals($tasks, Task::model()->whereCultivation($eCultivationForeign)->count(), 'la culture d\'une autre structure a reçu une intervention');

	}

	/** Le conseiller d'un groupe lit la fiche sans pouvoir ouvrir le planning : il n'y a aucun geste. */
	public function testGroupReaderReadsWithoutGestures(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eBed = $this->createBed();
		$eSeries = $this->createSeriesOn($eBed, 'En place', 30, 45);

		$eUserAdvisor = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail('decor.g3.conseiller@example.org')
			->get();

		if($this->assertDecorPresent($eUserAdvisor->notEmpty(), 'Fanny, conseillère du groupe G3') === FALSE) {
			return;
		}

		$this->reconnect($eUserAdvisor);

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		if($this->assertDecorPresent($eStructure->canRead() and $eStructure->canPlanningLimited() === FALSE, 'Fanny lit la structure '.static::STRUCTURE.' par son groupe, sans le planning') === FALSE) {
			return;
		}

		[$data] = $this->callSheet($eSeries);

		if($this->assertTrue($data !== NULL, 'le conseiller du groupe ne lit pas la fiche') === FALSE) {
			return;
		}

		$this->assertEquals([FALSE, FALSE], [$data->canHarvest, $data->canTask], 'le conseiller du groupe reçoit un geste');

	}

	/** Le planning limité lit la fiche sans le geste Intervention, et aucune de ses routes d'écriture ne lui écrit. */
	public function testPlanningLimitedRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eBed = $this->createBed();
		$eSeries = $this->createSeriesOn($eBed, 'En place', 30, 45);
		$eCultivation = $this->getCultivationOf($eSeries);

		$this->reconnect($this->getMemberPlanning());

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		if($this->assertDecorPresent($eStructure->canPlanningLimited() and $eStructure->canPlanning() === FALSE, 'Bruno au planning limité sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		[$data] = $this->callSheet($eSeries);

		if($this->assertTrue($data !== NULL, 'le planning limité ne lit pas la fiche') === FALSE) {
			return;
		}

		$this->assertFalse($data->canTask, 'le planning limité reçoit le geste Intervention');

		$tasks = Task::model()->whereCultivation($eCultivation)->count();

		[, $action] = $this->callGesture('doHarvest', $this->getHarvestInput($eCultivation));
		$this->assertFalse($action instanceof \ViewAction, 'le planning limité saisit une récolte');

		[, $action] = $this->callGesture('doCreate', $this->getCreateInput($eSeries, $eCultivation));
		$this->assertFalse($action instanceof \ViewAction, 'le planning limité crée une intervention');

		$this->assertEquals($tasks, Task::model()->whereCultivation($eCultivation)->count(), 'le planning limité a écrit une intervention');

	}

	/**
	 * La fiche s'ouvre à qui ouvre le plan d'assolement (`Structure::canProduction()`) et pas à tout membre : un vendeur
	 * sans rôle de production est refusé, l'observateur de la production la lit. Le compte est le comptable du décor,
	 * dont l'adhésion reçoit tour à tour les deux rôles en mémoire : le décor n'a pas de vendeur, et un rôle écrit dans
	 * la transaction resterait dans le cache des rôles après son annulation.
	 */
	public function testSellerRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eBed = $this->createBed();
		$eSeries = $this->createSeriesOn($eBed, 'En place', 30, 45);

		$eUserAccountant = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail('decor.f1.comptable@example.org')
			->get();

		if($this->assertDecorPresent($eUserAccountant->notEmpty(), 'Claire, comptable de la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$this->reconnect($eUserAccountant);

		$eMember = $this->eStructure->getMember();

		if($this->assertDecorPresent($eMember->notEmpty(), 'Claire membre de la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$this->setRoleOnline($eUserAccountant, $eMember, ['selling' => TRUE, 'productionObserve' => FALSE]);

		[$data, , $action] = $this->callSheet($eSeries);

		$this->assertEquals([NULL, \NotAllowedAction::class], [$data, get_debug_type($action)], 'un vendeur sans rôle de production lit la fiche');

		$this->setRoleOnline($eUserAccountant, $eMember, ['selling' => FALSE, 'productionObserve' => TRUE]);

		[$data] = $this->callSheet($eSeries);

		$this->assertTrue($data !== NULL, 'l\'observateur de la production ne lit pas la fiche');

	}

	/**
	 * Les deux voisines de la fiche, la page d'une série où mène son lien « Voir la série » et le bac des séries de
	 * l'assolement, prennent la même garde : le vendeur est refusé, l'observateur de la production les lit.
	 */
	public function testSellerRefusedOnSeriesAndSelector(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eBed = $this->createBed();
		$eSeries = $this->createSeriesOn($eBed, 'En place', 30, 45);

		$eUserAccountant = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail('decor.f1.comptable@example.org')
			->get();

		if($this->assertDecorPresent($eUserAccountant->notEmpty(), 'Claire, comptable de la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$this->reconnect($eUserAccountant);

		$eMember = $this->eStructure->getMember();

		if($this->assertDecorPresent($eMember->notEmpty(), 'Claire membre de la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$call = fn() => [
			'series' => get_debug_type($this->executePage('ferme/'.$this->eStructure['id'].'/serie/'.$eSeries['id'], [], 'GET')),
			'selector' => get_debug_type($this->executePage('series/selector:index', ['id' => $this->eStructure['id'], 'season' => $this->getSeason()], 'GET')),
		];

		$this->setRoleOnline($eUserAccountant, $eMember, ['selling' => TRUE, 'productionObserve' => FALSE]);

		$this->assertEquals([
			'series' => \NotAllowedAction::class,
			'selector' => \NotAllowedAction::class,
		], $call(), 'un vendeur sans rôle de production lit la page d\'une série ou le bac de l\'assolement');

		$this->setRoleOnline($eUserAccountant, $eMember, ['selling' => FALSE, 'productionObserve' => TRUE]);

		$this->assertEquals([
			'series' => \ViewAction::class,
			'selector' => \ViewAction::class,
		], $call(), 'l\'observateur de la production ne lit pas la page d\'une série ou le bac de l\'assolement');

	}

	/**
	 * Les PDF du plan de culture et du plan d'assolement, et les formulaires de la barre de sélection des séries
	 * (clôturer, changer de saison, numéroter), prennent la garde des écrans d'où ils partent : le vendeur est refusé,
	 * l'observateur de la production les obtient.
	 */
	public function testSellerRefusedOnPdfAndClose(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eBed = $this->createBed();
		$eSeries = $this->createSeriesOn($eBed, 'En place', 30, 45);

		$eUserAccountant = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail('decor.f1.comptable@example.org')
			->get();

		if($this->assertDecorPresent($eUserAccountant->notEmpty(), 'Claire, comptable de la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$this->reconnect($eUserAccountant);

		$eMember = $this->eStructure->getMember();

		if($this->assertDecorPresent($eMember->notEmpty(), 'Claire membre de la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$call = fn() => [
			'cultivation' => get_debug_type($this->executePage('series/series:downloadCultivation', ['id' => $this->eStructure['id'], 'season' => $this->getSeason()], 'GET')),
			'soil' => get_debug_type($this->executePage('series/series:downloadSoil', ['id' => $this->eStructure['id'], 'season' => $this->getSeason()], 'GET')),
			'close' => get_debug_type($this->executePage('series/series:closeCollection', ['structure' => $this->eStructure['id'], 'ids' => [$eSeries['id']]], 'GET')),
			'season' => get_debug_type($this->executePage('series/series:updateSeasonCollection', ['structure' => $this->eStructure['id'], 'ids' => [$eSeries['id']]], 'GET')),
			'number' => get_debug_type($this->executePage('series/series:numberCollection', ['structure' => $this->eStructure['id'], 'ids' => [$eSeries['id']]], 'GET')),
		];

		$this->setRoleOnline($eUserAccountant, $eMember, ['selling' => TRUE, 'productionObserve' => FALSE]);

		$this->assertEquals([
			'cultivation' => \NotAllowedAction::class,
			'soil' => \NotAllowedAction::class,
			'close' => \NotAllowedAction::class,
			'season' => \NotAllowedAction::class,
			'number' => \NotAllowedAction::class,
		], $call(), 'un vendeur sans rôle de production obtient un PDF de production ou un formulaire de la barre de sélection');

		$this->setRoleOnline($eUserAccountant, $eMember, ['selling' => FALSE, 'productionObserve' => TRUE]);

		$this->assertEquals([
			'cultivation' => \PdfAction::class,
			'soil' => \PdfAction::class,
			'close' => \ViewAction::class,
			'season' => \ViewAction::class,
			'number' => \ViewAction::class,
		], $call(), 'l\'observateur de la production n\'obtient pas les PDF de production ou les formulaires de la barre de sélection');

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

	private function requireDecor(): bool {

		return ($this->requireMember() and $this->requireAction(ACTION_PLANTATION));

	}

	/**
	 * Une série en planches posée sur la planche, avec sa culture, et dont la place va de la semaine `$start` à la
	 * semaine `$stop` de la saison.
	 */
	private function createSeriesOn(\map\Bed $eBed, string $name, int $start, int $stop): Series {

		$eSeries = $this->createSeriesBed($name);

		$this->createCultivation($eSeries);
		$this->createPlace($eSeries, $eBed, 10);
		$this->setBedWeeks($eSeries, $start, $stop);

		return $eSeries;

	}

	private function moveSeries(Series $eSeries, int $season): void {

		// Sans `build()`, qui garde la saison d'une série dont les interventions l'ancrent : le cas veut une série d'une
		// autre saison, quelles que soient ses interventions. `oldSeason` est ce que la vérification de `build()` pose
		// pour que `SeriesLib::update()` déplace aussi les cultures, les interventions et les places
		$eSeries['oldSeason'] = $eSeries['season'];
		$eSeries['season'] = $season;
		SeriesLib::update($eSeries, ['season']);

	}

	/**
	 * La fiche d'une série en place a ses gestes et propose sa culture à « Récolter », et la récolte postée depuis elle
	 * s'écrit sur la culture.
	 */
	private function assertGestures(Series $eSeries, int $season, string $case): void {

		[$data] = $this->callSheet($eSeries);

		if($this->assertDecorPresent($data !== NULL, 'la fiche de '.$case.' se lit') === FALSE) {
			return;
		}

		$this->assertEquals([$season, TRUE, 1], [$data->sheet['season'], $data->inPlace, $data->cCultivation->count()], $case.' n\'a pas ses gestes, ou pas sur sa saison');

		$eCultivation = $this->getCultivationOf($eSeries);

		[, $action] = $this->callGesture('doHarvest', $this->getHarvestInput($eCultivation));

		if($this->assertTrue($action instanceof \ViewAction, $case.', la récolte est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$harvested = (float)Task::model()
			->whereCultivation($eCultivation)
			->whereAction($this->getAction(ACTION_RECOLTE))
			->whereDoneWeek(\Clock::week())
			->getValue(new \Sql('SUM(harvest)', 'float'));

		$this->assertEquals(3.0, $harvested, $case.', la récolte saisie n\'est pas écrite sur la culture');

	}

	private function setBedWeeks(Series $eSeries, ?int $start, ?int $stop): void {

		// Sans `build()`, qui refuse ces colonnes calculées : la place d'une série se déduit des dates de ses cultures,
		// et le cas fixe la place qu'il éprouve sans fabriquer les interventions qui y mènent.
		$eSeries['bedStartCalculated'] = $start;
		$eSeries['bedStopCalculated'] = $stop;

		SeriesLib::update($eSeries, ['bedStartCalculated', 'bedStopCalculated']);

	}

	private function getCultivationOf(Series $eSeries): Cultivation {

		return Cultivation::model()
			->select(Cultivation::getSelection())
			->whereSeries($eSeries)
			->get();

	}

	/** Ce que le pavé « Récolter » de la fiche poste : la culture, le jour, la quantité ajoutée et la case Temps laissée vide. */
	private function getHarvestInput(Cultivation $eCultivation): array {

		return [
			'week' => \Clock::week(),
			'origin' => 'assolement',
			'cultivation' => $eCultivation['id'],
			'date' => \Clock::date(),
			'mode' => 'add',
			'harvestMore' => '3',
			'harvestUnit' => Cultivation::KG,
			// La case Mon temps de travail du pavé, laissée vide
			'time' => '',
		];

	}

	/** Ce que le panneau « Nouvelle intervention » poste depuis la fiche : une plantation faite aujourd'hui sur la culture. */
	private function getCreateInput(Series $eSeries, Cultivation $eCultivation): array {

		return [
			'week' => \Clock::week(),
			'when' => \Clock::week(),
			'series' => $eSeries['id'],
			'status' => Task::DONE,
			'day' => \Clock::date(),
			'action' => $this->getAction(ACTION_PLANTATION)['id'],
			'category' => $this->getCategoryCulture()['id'],
			'cultivation' => [$eCultivation['id']],
		];

	}

	/** La fiche de la série, lue par sa route puis rendue par sa vue : ses données, son HTML, ou l'action levée. */
	private function callSheet(Series $eSeries): array {

		$action = $this->executePage('series/place:sheet', ['id' => $this->eStructure['id'], 'series' => $eSeries['id']], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			return [NULL, NULL, $action];
		}

		[$data, $template] = $this->runView('sheet', $action, 'place', 'series');

		return [$data, $this->getOuterHtml($template->formatInstructions(), '#place-sheet'), $action];

	}

	/** Un geste de la fiche posé sur la structure du décor, puis rendu par sa vue : ses instructions, et l'action levée. */
	private function callGesture(string $route, array $input): array {

		$action = $this->executePage('series/place:'.$route, $input + ['id' => $this->eStructure['id']], 'POST');

		if(($action instanceof \ViewAction) === FALSE) {
			return [[], $action];
		}

		[, $template] = $this->runView('doSheet', $action, 'place', 'series');

		return [$template->formatInstructions(), $action];

	}

	/**
	 * L'empreinte : la fiche redessinée par la réponse est celle que la fiche rechargée rend. Les deux rendus sont
	 * comparés en entier, puisque c'est leur égalité, et non leur contenu, que le cas éprouve.
	 */
	private function assertSameAsReloaded(Series $eSeries, array $instructions, string $case): void {

		$html = $this->getOuterHtml($instructions, '#place-sheet');

		[, $sheet] = $this->callSheet($eSeries);

		$this->assertTrue($html !== NULL and $html === $sheet, $case.', la fiche redessinée diffère de la fiche rechargée');

	}

	/** Les sélecteurs que les instructions de la réponse touchent, hors appels JavaScript. */
	private function getSelectors(array $instructions): array {

		return array_values(array_unique(array_column(array_filter($instructions, fn(array $instruction) => in_array($instruction[0], ['qs', 'qsa'], TRUE)), 1)));

	}

	private function getOuterHtml(array $instructions, string $selector): ?string {

		foreach($instructions as $instruction) {

			if($instruction[0] === 'qs' and $instruction[1] === $selector) {

				foreach($instruction[2] as [$method, $arguments]) {

					if($method === 'outerHtml') {
						return $arguments[0];
					}

				}

			}

		}

		return NULL;

	}

	private function getClosedPanels(array $instructions): array {

		$panels = [];

		foreach($instructions as $instruction) {

			if($instruction[0] !== 'js') {
				continue;
			}

			foreach($instruction[1] as [$method, $arguments]) {

				if($method === 'closePanel') {
					$panels[] = $arguments[0];
				}

			}

		}

		return $panels;

	}

	private function reconnect(\user\User $eUser): void {

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();
		$this->forgetAccountingYear();

	}

}
?>
