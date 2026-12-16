<?php
namespace series;

/**
 * La page d'une série (`/ferme/{structure}/serie/{id}`) et les gestes de son bloc Interventions (R-FicheSerie), passés par les routes
 * comme le navigateur les appelle : ce que chaque geste écrit, la réponse, égale à ce que la page rechargée montre,
 * passages d'un bloc vide à un bloc rempli compris, et la semaine où s'ouvrent Temps et Récolte.
 *
 * Le décor est celui des gestes du planning (`\planning\HarvestFixtureTest`), qui pose l'heure le jeudi de la
 * semaine 39 et sait exécuter une page puis sa vue. Chaque cas part d'une série neuve.
 *
 * Lancement : dev/test package=series file=SeriesSheet
 */
class SeriesSheetTest extends \planning\HarvestFixtureTest {

	private const BLOCKS = ['#series-sheet-cultivation', '#series-sheet-note', '#series-sheet-task', '#series-sheet-time'];

	/** La coche passe l'intervention faite dans sa semaine prévue, et la page se redessine. */
	public function testDoneRedrawsTheSheet(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation($this->createSeries('Série '.uniqid()));
		$week = $this->getWeekBefore(2);
		$eTask = $this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $week);

		[$instructions, $action] = $this->callGesture('series/task:doUpdateDoneCollection', $eCultivation['series'], [
			'ids' => [$eTask['id']],
			'doneWeek' => $week,
		]);

		if($this->assertTrue($action instanceof \ViewAction, 'la coche est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$eTaskDone = $this->reloadTask($eTask);

		$this->assertEquals([Task::DONE, $week], [$eTaskDone['status'], $eTaskDone['doneWeek']], 'la coche ne passe pas l\'intervention faite dans sa semaine prévue');
		$this->assertEquals(self::BLOCKS, $this->getSelectors($instructions), 'la coche redessine autre chose que les blocs de la page');
		$this->assertSameAsReloaded($eCultivation['series'], $instructions, 'après la coche');

	}

	/**
	 * « Décaler davantage » ouvre son panneau depuis la page, qui réémet la série : le décalage se redessine sur la
	 * page au lieu de la recharger.
	 */
	public function testIncrementRedrawsTheSheet(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation($this->createSeries('Série '.uniqid()));
		$week = $this->getWeekBefore(2);
		$eTask = $this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $week);

		$action = $this->executePage('series/task:incrementPlannedCollection', [
			'structure' => $this->eStructure['id'],
			'ids' => [$eTask['id']],
			'origin' => 'serie',
			'series' => $eCultivation['series']['id'],
		], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'le panneau « Décaler davantage » ne s\'ouvre pas depuis la page') === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals($eCultivation['series']['id'], $data->eSeries['id'], 'le panneau « Décaler davantage » ne réémet pas la série de la page');

		[$instructions, $action] = $this->callGesture('series/task:doIncrementPlannedCollection', $eCultivation['series'], [
			'ids' => [$eTask['id']],
			'increment' => 2,
		], 'panel-task-increment');

		if($this->assertTrue($action instanceof \ViewAction, 'le décalage est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals(toWeek(week_date_day($week, 1).' + 14 DAYS'), Task::model()->select(['plannedWeek'])->whereId($eTask['id'])->get()['plannedWeek'], 'le décalage n\'écrit pas la semaine prévue');
		$this->assertSameAsReloaded($eCultivation['series'], $instructions, 'après le décalage');

	}

	/**
	 * La première intervention d'une série qui n'en a aucune, créée par le panneau du planning ouvert depuis la page : le
	 * panneau poste sur la page, qui se redessine. Le bloc du temps de travail passe de vide à rempli.
	 */
	public function testFirstCreateRedrawsTheSheet(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eSeries = $this->createSeries('Série '.uniqid());
		$eCultivation = $this->createCultivation($eSeries);

		$action = $this->executePage('planning/taskWeek:create', ['id' => $this->eStructure['id'], 'week' => \Clock::week(), 'origin' => 'serie', 'series' => $eSeries['id']], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'le panneau ne s\'ouvre pas depuis la page') === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals(['seriesSheet', $eSeries['id']], [$data->page, $data->post['series']], 'le panneau ouvert depuis la page ne poste pas sur elle');
		$this->assertEquals($eSeries['id'], $data->eTask['series']['id'], 'le panneau ouvert depuis la page ne porte pas sa série en tête');

		$action = $this->executePage('planning/taskWeek:create', ['id' => $this->eStructure['id'], 'week' => \Clock::week(), 'origin' => 'assolement', 'series' => $eSeries['id']], 'GET');
		$dataPlace = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue($dataPlace->eTask['series']->empty(), 'le panneau ouvert depuis le plan d\'assolement perd le choix de l\'état et de la série');

		[$instructions, $action] = $this->callGesture('series/task:doCreateSheet', $eSeries, [
			'week' => \Clock::week(),
			'when' => \Clock::week(),
			'status' => Task::DONE,
			'day' => \Clock::date(),
			'action' => $this->getAction(ACTION_PLANTATION)['id'],
			'category' => $this->getCategoryCulture()['id'],
			'cultivation' => [$eCultivation['id']],
			'time' => [$this->getMember()['id'] => '1'],
		], 'panel-planning-task-create');

		if($this->assertTrue($action instanceof \ViewAction, 'l\'intervention est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals(1, Task::model()->whereCultivation($eCultivation)->whereStatus(Task::DONE)->whereDoneDate(\Clock::date())->count(), 'l\'intervention n\'est pas écrite faite aujourd\'hui sur la culture');
		$this->assertTrue(in_array('#panel-planning-task-create', $this->getClosedPanels($instructions), TRUE), 'le panneau d\'intervention reste ouvert');
		$this->assertEquals(self::BLOCKS, $this->getSelectors($instructions), 'l\'intervention redessine autre chose que les blocs de la page');
		$this->assertSameAsReloaded($eSeries, $instructions, 'après la première intervention');

	}

	/**
	 * Le menu d'une culture ouvre le panneau sur elle seule, parmi les cultures de la série, et refuse une culture qui
	 * n'appartient pas à la série.
	 */
	public function testCultivationMenuChoosesItsCultivation(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eSeries = $this->createSeries('Série '.uniqid());
		$eCultivation = $this->createCultivation($eSeries);
		$this->createCultivation($eSeries, $this->createPlant());

		$input = ['id' => $this->eStructure['id'], 'week' => \Clock::week(), 'origin' => 'serie', 'series' => $eSeries['id']];

		$action = $this->executePage('planning/taskWeek:create', $input + ['cultivation' => $eCultivation['id']], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'le panneau ne s\'ouvre pas depuis le menu d\'une culture') === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals([$eCultivation['id']], $data->eTask['cCultivationChosen']->getIds(), 'le menu d\'une culture ne choisit pas cette culture seule');

		$action = $this->executePage('planning/taskWeek:create', $input, 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals(2, $data->eTask['cCultivationChosen']->count(), 'sans culture, le panneau ne choisit pas toutes les cultures de la série');

		$eCultivationOther = $this->createCultivation($this->createSeries('Série '.uniqid()));

		$action = $this->executePage('planning/taskWeek:create', $input + ['cultivation' => $eCultivationOther['id']], 'GET');

		$this->assertFalse($action instanceof \ViewAction, 'le panneau s\'ouvre sur une culture d\'une autre série');

	}

	/** La suppression de la dernière intervention vide le bloc, comme la page rechargée le montre. */
	public function testLastDeleteRedrawsTheSheet(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation($this->createSeries('Série '.uniqid()));
		$eTask = $this->createTask($eCultivation, ACTION_PLANTATION, Task::DONE);
		$this->createTimesheet($eTask, 0.5, \Clock::date());

		[$instructions, $action] = $this->callGesture('series/task:doDeleteCollection', $eCultivation['series'], [
			'ids' => [$eTask['id']],
		]);

		if($this->assertTrue($action instanceof \ViewAction, 'la suppression est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals(0, Task::model()->whereSeries($eCultivation['series'])->count(), 'la dernière intervention n\'est pas supprimée');
		$this->assertSameAsReloaded($eCultivation['series'], $instructions, 'après la dernière suppression');

	}

	/** Le temps de la sélection s'écrit au jour choisi, le panneau se ferme et la page se redessine. */
	public function testBatchTimeRedrawsTheSheet(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation($this->createSeries('Série '.uniqid()));
		$eTask = $this->createTask($eCultivation, ACTION_PLANTATION, Task::DONE);

		[$instructions, $action] = $this->callGesture('series/task:doBatchTimeSheet', $eCultivation['series'], [
			'week' => \Clock::week(),
			'ids' => [$eTask['id']],
			'date' => \Clock::date(),
			'time' => $this->getTimeInput('1.5'),
		], 'panel-planning-batch-time');

		if($this->assertTrue($action instanceof \ViewAction, 'le temps est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals(1.5, (float)Timesheet::model()->whereTask($eTask)->whereDate(\Clock::date())->getValue(new \Sql('SUM(time)', 'float')), 'le temps n\'est pas écrit au jour choisi');
		$this->assertTrue(in_array('#panel-planning-batch-time', $this->getClosedPanels($instructions), TRUE), 'le panneau de temps reste ouvert');
		$this->assertSameAsReloaded($eCultivation['series'], $instructions, 'après le temps');

	}

	/**
	 * La récolte de la sélection, postée par le pavé, s'ajoute à l'intervention avec les minutes de la case Temps, le pavé
	 * se ferme et la page se redessine.
	 */
	public function testBatchHarvestRedrawsTheSheet(): void {

		if($this->requireDecor() === FALSE or $this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation($this->createSeries('Série '.uniqid()));
		$eTask = $this->createTask($eCultivation, ACTION_RECOLTE, Task::TODO, \Clock::week());

		[$instructions, $action] = $this->callGesture('series/task:doBatchHarvestSheet', $eCultivation['series'], [
			'week' => \Clock::week(),
			'ids' => [$eTask['id']],
			'date' => \Clock::date(),
			'harvestMore' => '4',
			'harvestUnit' => Task::KG,
			'keypad' => '1',
			'time' => '30',
		], 'planning-harvest-keypad');

		if($this->assertTrue($action instanceof \ViewAction, 'la récolte est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals(4.0, (float)$this->reloadTask($eTask)['harvest'], 'la récolte n\'est pas écrite sur l\'intervention');
		$this->assertTrue(str_contains(json_encode($instructions), 'PlanningHarvestKeypad.close()'), 'le pavé de récolte reste ouvert');

		if($this->assertDecorPresent(\structure\StructureLib::getById($this->eStructure['id'])->hasTime(), 'une structure qui suit le temps') !== FALSE) {
			$this->assertEquals(0.5, round((float)\series\Timesheet::model()->whereTask($eTask)->whereUser(\user\ConnectionLib::getOnline())->getValue(new \Sql('SUM(time)', 'float')), 6), 'les 30 minutes de la case Temps ne sont pas écrites en une demi-heure');
		}
		$this->assertSameAsReloaded($eCultivation['series'], $instructions, 'après la récolte');

	}

	/**
	 * Temps et Récolte ouverts depuis la page s'ouvrent sur la semaine prévue que partagent les interventions, sur la
	 * semaine en cours quand elles n'en partagent pas, ou quand celle qu'elles partagent est à venir.
	 */
	public function testOpeningWeek(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation($this->createSeries('Série '.uniqid()));

		$weekPast = $this->getWeekBefore(3);
		$weekOther = $this->getWeekBefore(5);
		$weekFuture = toWeek(week_date_day(\Clock::week(), 1).' + 14 DAYS');

		$cases = [
			'semaine commune' => [[$weekPast, $weekPast], $weekPast],
			'semaines différentes' => [[$weekPast, $weekOther], \Clock::week()],
			'semaine à venir' => [[$weekFuture, $weekFuture], \Clock::week()],
		];

		foreach($cases as $case => [$weeks, $expected]) {

			$ids = array_map(fn(string $week) => $this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $week)['id'], $weeks);

			$action = $this->executePage('planning/taskWeek:batchTime', [
				'id' => $this->eStructure['id'],
				'ids' => $ids,
				'origin' => 'serie',
				'series' => $eCultivation['series']['id'],
			], 'GET');

			if($this->assertTrue($action instanceof \ViewAction, $case.', le panneau de temps ne s\'ouvre pas : '.implode(', ', $this->getFails($action))) === FALSE) {
				continue;
			}

			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

			$this->assertEquals([$expected, 'seriesSheet'], [$data->week, $data->page], $case.', le panneau ne s\'ouvre pas sur la semaine attendue ou ne poste pas sur la page');

		}

	}

	/** Une série d'une autre structure ne se redessine pas, et les envois de la page n'écrivent rien en son nom. */
	public function testForeignSeriesRefused(): void {

		if($this->requireDecor() === FALSE or $this->requireStructureForeign() === FALSE) {
			return;
		}

		// Une série d'une autre structure vit dans la base de celle-ci : vu de la structure du décor, son
		// identifiant est absent de sa base.
		$eSeriesForeign = new Series(['id' => 999999999]);

		$eCultivation = $this->createCultivation($this->createSeries('Série '.uniqid()));
		$eTask = $this->createTask($eCultivation, ACTION_PLANTATION, Task::DONE);

		[, $action] = $this->callGesture('series/task:doBatchTimeSheet', $eSeriesForeign, [
			'week' => \Clock::week(),
			'ids' => [$eTask['id']],
			'date' => \Clock::date(),
			'time' => $this->getTimeInput('1'),
		], 'panel-planning-batch-time');

		$this->assertFalse($action instanceof \ViewAction, 'la page d\'une série d\'une autre structure se redessine');
		$this->assertEquals(0, Timesheet::model()->whereTask($eTask)->count(), 'un temps est écrit sous la série d\'une autre structure');

		// Une route de la barre de sélection lit la série avant d'écrire
		$eTaskTodo = $this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $this->getWeekBefore(2));

		[, $action] = $this->callGesture('series/task:doUpdateDoneCollection', $eSeriesForeign, [
			'ids' => [$eTaskTodo['id']],
			'doneWeek' => $this->getWeekBefore(2),
		]);

		$this->assertFalse($action instanceof \ViewAction, 'la coche redessine la page d\'une série d\'une autre structure');
		$this->assertEquals(Task::TODO, $this->reloadTask($eTaskTodo)['status'], 'la coche écrit avant de refuser la série d\'une autre structure');

	}

	private function requireDecor(): bool {

		return ($this->requireMember() and $this->requireAction(ACTION_PLANTATION));

	}

	/** La semaine qui précède la semaine en cours de `$weeks` semaines. */
	private function getWeekBefore(int $weeks): string {

		return toWeek(week_date_day(\Clock::week(), 1).' - '.(7 * $weeks).' DAYS');

	}

	private function reloadTask(Task $eTask): Task {

		return Task::model()
			->select(['status', 'doneWeek', 'harvest'])
			->whereId($eTask['id'])
			->get();

	}

	/**
	 * Un geste de la page posé sur la structure du décor, puis rendu par la vue de la page : ses instructions, et
	 * l'action levée. `origin` et `series` sont ce que la barre de sélection et les panneaux réémettent.
	 */
	private function callGesture(string $path, Series $eSeries, array $input, ?string $panel = NULL): array {

		$action = $this->executePage($path, $input + [
			'structure' => $this->eStructure['id'],
			'id' => $this->eStructure['id'],
			'origin' => 'serie',
			'series' => $eSeries['id'],
		], 'POST');

		if(($action instanceof \ViewAction) === FALSE) {
			return [[], $action];
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals($panel, $data->panel, 'la réponse ne ferme pas le panneau d\'où part le geste');

		[, $template] = $this->runView('doSheet', $action, 'series', 'series');

		return [$template->formatInstructions(), $action];

	}

	/**
	 * L'empreinte : chaque bloc redessiné par la réponse est celui que la page rechargée rend. Les identifiants tirés
	 * au hasard à chaque rendu (champs de formulaire, filtres du dessin de densité) se neutralisent, le reste se
	 * compare en entier, puisque c'est l'égalité des deux rendus, et non leur contenu, que le cas éprouve.
	 */
	private function assertSameAsReloaded(Series $eSeries, array $instructions, string $case): void {

		// Le routeur reçoit le chemin sans sa barre de tête, comme `Page::getPages()` le reçoit en HTTP.
		$action = $this->executePage('ferme/'.$eSeries['structure']['id'].'/serie/'.$eSeries['id'], [], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, $case.', la page de la série ne se recharge pas') === FALSE) {
			return;
		}

		[, , $html] = $this->runView('/ferme/{structure}/serie/{id@int}', $action, 'series', 'series');

		$page = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html.'</body>', LIBXML_NOERROR);

		foreach(self::BLOCKS as $selector) {

			$response = $this->getOuterHtml($instructions, $selector);
			$fragment = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$response.'</body>', LIBXML_NOERROR);

			$redrawn = $this->normalize($fragment->querySelector($selector));
			$reloaded = $this->normalize($page->querySelector($selector));

			$this->assertTrue($redrawn !== NULL and $redrawn === $reloaded, $case.', le bloc '.$selector.' redessiné diffère de la page rechargée');

		}

	}

	private function normalize(?\Dom\Element $node): ?string {

		if($node === NULL) {
			return NULL;
		}

		return preg_replace(['/field-[0-9a-f]+/', '/density-view-rough-[0-9a-f]+/'], ['field', 'density-view-rough'], $node->ownerDocument->saveHtml($node));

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

}
?>
