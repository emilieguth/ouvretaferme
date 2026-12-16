<?php
namespace entry;

/**
 * Une intervention créée depuis le champ (HN-B16) : l'action, l'espèce et la série, puis faite au jour dit avec
 * son temps passé, ou à faire à la semaine dite avec son temps prévu. L'état se choisit en puce, et sans elle se
 * déduit de la phrase. L'annulation retire l'intervention.
 *
 * Aucun refus éprouvé ici ne passe par un `rollBack()`, que la transaction du test emporterait
 * (`EntryAtomicity.t.php`).
 */
class InterventionIntentionTest extends EntryFixtureTest {

	/**
	 * Une fertilisation de l'espèce de la culture, sur sa série choisie en réponse.
	 */
	private function readIntervention(\series\Cultivation $eCultivation, string $rest = '', array $answers = []): array {

		$text = 'intervention '.$this->getAction(ACTION_FERTILISATION)['name'].' '.$eCultivation['plant']['name'].' '.$rest;

		return $this->read($text, $answers + ['addCultivation' => $eCultivation['id']]);

	}

	private function getTaskRead(\series\Task $eTask): \series\Task {

		return \series\Task::model()
			->select(['status', 'action', 'cultivation', 'plannedWeek', 'plannedDate', 'doneDate', 'timeExpected'])
			->whereId($eTask['id'])
			->get();

	}

	/**
	 * Une culture en phase, à la mi-juillet, vide quand le décor n'a pas la fertilisation.
	 */
	private function prepare(): \series\Cultivation {

		$this->setClockInSeason();

		if($this->requireAction(ACTION_FERTILISATION) === FALSE) {
			return new \series\Cultivation();
		}

		return $this->createCultivationInPhase(TRUE);

	}

	/**
	 * Les actions de la catégorie Culture, sans espèce, hors récolte, qui a son verbe.
	 */
	public function testObjects(): void {

		if($this->requireAction(ACTION_FERTILISATION) === FALSE or $this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$cTaskObject = InterventionIntentionLib::getObjects($this->eStructure, EntryLib::getEmptyReading());

		$this->assertTrue($cTaskObject->offsetExists($this->getAction(ACTION_FERTILISATION)['id']));
		$this->assertFalse($cTaskObject->offsetExists($this->getAction(ACTION_RECOLTE)['id']), 'la récolte a son verbe');
		$this->assertEquals([], $cTaskObject->find(fn(\series\Task $eTask) => $eTask['plant']->notEmpty())->getIds(), 'l\'espèce se demande ensuite');

	}

	/**
	 * L'action seule demande l'espèce, l'espèce demande la série.
	 */
	public function testQuestions(): void {

		$eCultivation = $this->prepare();

		if($eCultivation->empty()) {
			return;
		}

		$reading = $this->read('intervention '.$this->getAction(ACTION_FERTILISATION)['name'].' ');

		$this->assertEquals('intervention', $reading['intention']);
		$this->assertEquals('plant', $reading['question']['name'] ?? NULL, 'l\'action seule demande l\'espèce');
		$this->assertTrue($reading['question']['cPlant']->offsetExists($eCultivation['plant']['id']));

		$reading = $this->read('intervention '.$this->getAction(ACTION_FERTILISATION)['name'].' '.$eCultivation['plant']['name'].' ');

		$this->assertEquals('series', $reading['question']['name'] ?? NULL, 'l\'espèce demande la série');
		$this->assertTrue($reading['question']['cCultivation']->offsetExists($eCultivation['id']));

	}

	/**
	 * Sans jour ni état, l'intervention est faite aujourd'hui, sans temps.
	 */
	public function testDoneToday(): void {

		$eCultivation = $this->prepare();

		if($eCultivation->empty()) {
			return;
		}

		$reading = $this->readIntervention($eCultivation);

		$this->assertEquals(EntryLib::WRITE, $reading['outcome']);
		$this->assertEquals(\series\Task::DONE, $reading['confirmation']['status']);
		$this->assertEquals(\Clock::date(), $reading['date']);
		$this->assertEquals([], $reading['confirmation']['dates'], 'aucun temps');

		EntryLib::write($this->eStructure, $reading);

		$eTaskRead = $this->getTaskRead($reading['confirmation']['eTask']);

		$this->assertEquals(\series\Task::DONE, $eTaskRead['status']);
		$this->assertEquals(\Clock::date(), $eTaskRead['doneDate']);
		$this->assertEquals($this->getAction(ACTION_FERTILISATION)['id'], $eTaskRead['action']['id']);
		$this->assertEquals($eCultivation['id'], $eTaskRead['cultivation']['id']);

	}

	/**
	 * Faite hier en une heure : le temps s'écrit hier sur la fiche de qui tape, et l'annulation retire
	 * l'intervention avec lui.
	 */
	public function testDoneYesterdayTimed(): void {

		$eCultivation = $this->prepare();

		if($eCultivation->empty() or $this->assertDecorPresent($this->eStructure->hasTime(), 'la structure du décor suit le temps de travail') === FALSE) {
			return;
		}

		$yesterday = date('Y-m-d', \Clock::shift('-1 DAY'));

		$reading = $this->readIntervention($eCultivation, 'hier 1 h ');

		$this->assertEquals(EntryLib::WRITE, $reading['outcome']);
		$this->assertEquals(\series\Task::DONE, $reading['confirmation']['status']);
		$this->assertEquals($yesterday, $reading['date']);
		$this->assertEquals(60, $reading['confirmation']['minutes']);

		EntryLib::write($this->eStructure, $reading);

		$eTask = $reading['confirmation']['eTask'];

		$this->assertEquals($yesterday, $this->getTaskRead($eTask)['doneDate']);
		$this->assertEquals(1.0, \series\TimesheetLib::getTimeByDate($eTask, \user\ConnectionLib::getOnline(), $yesterday));

		$this->cancelUndo($reading['undo']);

		$this->assertTrue($this->getTaskRead($eTask)->empty(), 'l\'annulation retire l\'intervention');
		$this->assertEquals(0.0, \series\TimesheetLib::getTimeByDate($eTask, \user\ConnectionLib::getOnline(), $yesterday), 'et son temps');

	}

	/**
	 * Une puce de durée ajoute au temps déjà dit, passé comme prévu (HN-B20, 25/10) : 1 h puis « +30 min » font
	 * 1 h 30, que la phrase relit telle que le jeton la pose. Celle qui passerait la journée ne se propose pas.
	 */
	public function testDurationAdditions(): void {

		$eCultivation = $this->prepare();

		if($eCultivation->empty() or $this->assertDecorPresent($this->eStructure->hasTime(), 'la structure du décor suit le temps de travail') === FALSE) {
			return;
		}

		$reading = $this->readIntervention($eCultivation, 'hier 1 h ');

		$this->assertEquals([15 => 75, 30 => 90, 60 => 120, 120 => 180], $reading['confirmation']['additions'], 'faite, ajoutée au temps passé');
		$this->assertEquals(90, $this->readIntervention($eCultivation, 'hier '.DurationComplementUi::getDuration(90).' ')['confirmation']['minutes'], 'le jeton de la puce se relit');

		$reading = $this->readIntervention($eCultivation, 'semaine prochaine 30 min ');

		$this->assertEquals([15 => 45, 30 => 60, 60 => 90, 120 => 150], $reading['confirmation']['additions'], 'à faire, ajoutée au temps prévu');

		$reading = $this->readIntervention($eCultivation, 'hier 23 h 30 ');

		$this->assertEquals([15 => 1425, 30 => 1440], $reading['confirmation']['additions'], 'jusqu\'à la journée, pas au-delà');

		$reading = $this->readIntervention($eCultivation, 'hier ');

		$this->assertEquals([15 => 15, 30 => 30, 60 => 60, 120 => 120], $reading['confirmation']['additions'], 'sans temps dit, la puce donne ce qu\'elle ajoute');

	}

	/**
	 * La semaine prochaine dite, l'intervention est à faire cette semaine-là, sans jour, et la durée devient le temps
	 * prévu, sans rien écrire sur la fiche de temps. L'annulation la retire et redessine le début de sa semaine.
	 */
	public function testTodoWeek(): void {

		$eCultivation = $this->prepare();

		if($eCultivation->empty()) {
			return;
		}

		$week = toWeek(\Clock::shift('+7 DAYS'));

		$reading = $this->readIntervention($eCultivation, 'semaine prochaine 30 min ');

		$this->assertEquals(EntryLib::WRITE, $reading['outcome']);
		$this->assertEquals(\series\Task::TODO, $reading['confirmation']['status']);
		$this->assertEquals('next', $reading['confirmation']['weekChoice']);
		$this->assertEquals(30, $reading['confirmation']['expected']);
		$this->assertEquals(0, $reading['confirmation']['minutes']);
		$this->assertEquals([], $reading['confirmation']['dates']);

		EntryLib::write($this->eStructure, $reading);

		$eTask = $reading['confirmation']['eTask'];
		$eTaskRead = $this->getTaskRead($eTask);

		$this->assertEquals(\series\Task::TODO, $eTaskRead['status']);
		$this->assertEquals($week, $eTaskRead['plannedWeek']);
		$this->assertEquals(NULL, $eTaskRead['plannedDate']);
		$this->assertEquals(0.5, $eTaskRead['timeExpected']);

		$cancellation = $this->cancelUndo($reading['undo']);

		$this->assertEquals(week_date_starts($week), $cancellation['date']);
		$this->assertTrue($this->getTaskRead($eTask)->empty());

	}

	/**
	 * Un jour à venir rend l'intervention à faire ce jour-là.
	 */
	public function testTodoDay(): void {

		$eCultivation = $this->prepare();

		if($eCultivation->empty()) {
			return;
		}

		$tomorrow = date('Y-m-d', \Clock::shift('+1 DAY'));

		$reading = $this->readIntervention($eCultivation, 'demain ');

		$this->assertEquals(\series\Task::TODO, $reading['confirmation']['status'] ?? NULL);
		$this->assertEquals($tomorrow, $reading['confirmation']['eTask']['plannedDate']);
		$this->assertEquals(toWeek($tomorrow), $reading['confirmation']['eTask']['plannedWeek']);

	}

	/**
	 * La puce d'état l'emporte sur ce que la phrase laisse deviner : à faire sans semaine, c'est cette semaine ; faite,
	 * une semaine ou un jour à venir sont refusés, l'intervention restant posée sur la lecture.
	 */
	public function testStatusAnswer(): void {

		$eCultivation = $this->prepare();

		if($eCultivation->empty()) {
			return;
		}

		$reading = $this->readIntervention($eCultivation, '', ['status' => \series\Task::TODO]);

		$this->assertEquals(\series\Task::TODO, $reading['confirmation']['status']);
		$this->assertEquals(\Clock::week(), $reading['confirmation']['eTask']['plannedWeek']);
		$this->assertEquals('this', $reading['confirmation']['weekChoice']);

		$reading = $this->readIntervention($eCultivation, 'semaine prochaine ', ['status' => \series\Task::DONE]);

		$this->assertEquals('doneWeek', $reading['refusal']['reason'] ?? NULL);
		$this->assertTrue($reading['task']->notEmpty(), 'la série reste choisie');

		$this->assertEquals('future', $this->readIntervention($eCultivation, 'demain ', ['status' => \series\Task::DONE])['refusal']['reason'] ?? NULL);

		$this->assertEquals(\series\Task::TODO, $this->readIntervention($eCultivation, 'cette semaine ')['confirmation']['status'] ?? NULL, 'la puce Cette semaine garde l\'intervention à faire');

	}

	/**
	 * Un jour passé ne se planifie pas : à faire, « hier » est refusé, la semaine restant le moyen de dire un mois
	 * qui vient.
	 */
	public function testTodoPastDay(): void {

		$eCultivation = $this->prepare();

		if($eCultivation->empty()) {
			return;
		}

		$reading = $this->readIntervention($eCultivation, 'hier ', ['status' => \series\Task::TODO]);

		$this->assertEquals('plannedPast', $reading['refusal']['reason'] ?? NULL);
		$this->assertTrue($reading['task']->notEmpty(), 'la série reste choisie');

	}

	/**
	 * Un numéro de semaine que l'année n'a pas est refusé.
	 */
	public function testWeekInvalid(): void {

		$eCultivation = $this->prepare();

		if($eCultivation->empty()) {
			return;
		}

		$this->assertEquals('week', $this->readIntervention($eCultivation, 'semaine 60 ')['refusal']['reason'] ?? NULL);

	}

	/**
	 * Les méthodes, le matériel et la description du récapitulatif (HN-B60) : seuls ceux de l'action
	 * restent, une description vide ne s'écrit pas, et l'intervention écrite porte les trois.
	 */
	public function testMethodsToolsDescription(): void {

		$eCultivation = $this->prepare();

		if($eCultivation->empty() or $this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$eAction = $this->getAction(ACTION_FERTILISATION);

		// Sans `build()` : il ne vérifierait que le nom et l'existence de l'action, deux valeurs que le décor
		// fixe lui-même, et le cas éprouvé est justement une méthode et un matériel d'une autre action.
		$eMethod = new \work\Method(['structure' => $this->eStructure, 'action' => $eAction, 'name' => 'Méthode '.uniqid()]);
		$eMethodOther = new \work\Method(['structure' => $this->eStructure, 'action' => $this->getAction(ACTION_RECOLTE), 'name' => 'Méthode '.uniqid()]);

		\work\MethodLib::create($eMethod);
		\work\MethodLib::create($eMethodOther);

		$eTool = \work\ToolLib::getNewTool($this->eStructure, NULL);
		$eTool['name'] = 'Outil '.uniqid();
		$eTool['action'] = $eAction;

		$eToolOther = \work\ToolLib::getNewTool($this->eStructure, NULL);
		$eToolOther['name'] = 'Outil '.uniqid();
		$eToolOther['action'] = $this->getAction(ACTION_RECOLTE);

		\work\ToolLib::create($eTool);
		\work\ToolLib::create($eToolOther);

		$reading = $this->readIntervention($eCultivation);

		$this->assertTrue(in_array($eMethod['id'], $reading['confirmation']['cMethod']->getIds()), 'la méthode de l\'action se propose');
		$this->assertFalse(in_array($eMethodOther['id'], $reading['confirmation']['cMethod']->getIds()), 'celle d\'une autre action non');
		$this->assertTrue(in_array($eTool['id'], $reading['confirmation']['cTool']->getIds()), 'le matériel de l\'action se propose');
		$this->assertFalse(in_array($eToolOther['id'], $reading['confirmation']['cTool']->getIds()), 'celui d\'une autre action non');
		$this->assertEquals(NULL, $reading['confirmation']['eTask']['description'], 'sans description, rien');

		// Le matériel se replie tant qu'aucune de ses puces n'est touchée (HN-B83), et ce qui est retenu reste en vue.
		$this->assertFalse($reading['confirmation']['toolsChosen'], 'le matériel non touché se replie');

		$results = InterventionIntentionUi::getToolResults($reading['confirmation']['cTool'], [$eTool['id']], $reading['confirmation']['toolsChosen']);

		$this->assertEquals(count($results), count(array_filter($results, fn($result) => isset($result['folded']))), 'chaque puce du matériel dit sa famille repliée');
		$this->assertEquals([$eTool['name']], array_column(array_filter($results, fn($result) => $result['selected']), 'label'), 'le matériel retenu est marqué retenu, la famille repliée le gardant en vue');

		$reading = $this->readIntervention($eCultivation, '', [
			'tools' => [$eTool['id']],
			'chosen' => ['tool'],
		]);

		$this->assertTrue($reading['confirmation']['toolsChosen'], 'une puce du matériel touchée le garde déplié');
		$this->assertEquals([], array_filter(InterventionIntentionUi::getToolResults($reading['confirmation']['cTool'], [$eTool['id']], $reading['confirmation']['toolsChosen']), fn($result) => isset($result['folded'])), 'déplié, aucune puce ne dit la famille repliée');

		// Un id posté n'est borné que par `build()`. Les méthodes et le matériel d'une autre structure vivent dans
		// la base de celle-ci : vu de la structure du décor, leur id est absent de sa base.
		$reading = $this->readIntervention($eCultivation, '', [
			'methods' => [$eMethod['id'], $eMethodOther['id'], 999999999],
			'tools' => [$eTool['id'], $eToolOther['id'], 999999999],
			'description' => '   ',
		]);

		$this->assertEquals(EntryLib::WRITE, $reading['outcome']);
		$this->assertEquals([$eMethod['id']], $reading['confirmation']['eTask']['methods'], 'la méthode d\'une autre action ou d\'une autre structure tombe');
		$this->assertEquals([$eTool['id']], $reading['confirmation']['eTask']['tools'], 'le matériel d\'une autre action ou d\'une autre structure tombe');
		$this->assertEquals(NULL, $reading['confirmation']['eTask']['description'], 'une description d\'espaces ne s\'écrit pas');

		$reading = $this->readIntervention($eCultivation, '', [
			'methods' => [$eMethod['id']],
			'tools' => [$eTool['id']],
			'description' => 'Purin d\'ortie dilué',
		]);

		EntryLib::write($this->eStructure, $reading);

		$eTaskRead = \series\Task::model()
			->select(['methods', 'tools', 'description'])
			->whereId($reading['confirmation']['eTask']['id'])
			->get();

		$this->assertEquals([$eMethod['id']], $eTaskRead['methods']);
		$this->assertEquals([$eTool['id']], $eTaskRead['tools']);
		$this->assertEquals('Purin d\'ortie dilué', $eTaskRead['description']);

	}

	/**
	 * « Plus d'options » (HN-B60b) : sous la ligne qui écrit d'une fertilisation, un lien vers « Nouvelle
	 * intervention » du planning qui porte ce que la phrase a dit, et que la page reprend par `build()`
	 * (`TaskCreateLib::buildFromEntry()`). Une action dont le formulaire ne saisit rien de plus que la phrase ne le propose pas.
	 */
	public function testOptions(): void {

		$eCultivation = $this->prepare();

		if(
			$eCultivation->empty() or
			$this->requireAction(ACTION_RECOLTE) === FALSE or
			$this->requireAction(ACTION_PLANTATION) === FALSE or
			$this->assertDecorPresent($this->eStructure->hasTime(), 'la structure du décor suit le temps de travail') === FALSE
		) {
			return;
		}

		$eAction = $this->getAction(ACTION_FERTILISATION);

		// Sans `build()` : il ne vérifierait que le nom et l'existence de l'action, deux valeurs que le décor
		// fixe lui-même, et le cas éprouvé est justement une méthode d'une autre action passée par l'adresse.
		$eMethod = new \work\Method(['structure' => $this->eStructure, 'action' => $eAction, 'name' => 'Méthode '.uniqid()]);
		$eMethodOther = new \work\Method(['structure' => $this->eStructure, 'action' => $this->getAction(ACTION_RECOLTE), 'name' => 'Méthode '.uniqid()]);

		\work\MethodLib::create($eMethod);
		\work\MethodLib::create($eMethodOther);

		$yesterday = date('Y-m-d', \Clock::shift('-1 DAY'));

		$reading = $this->readIntervention($eCultivation, 'hier 1 h ', [
			'methods' => [$eMethod['id']],
			'description' => 'Purin d\'ortie dilué',
		]);

		[$query, $fill] = $this->getOptions($reading);

		$this->assertEquals('saisie', $query['origin']);
		$this->assertEquals(\series\Task::DONE, $query['status']);
		$this->assertEquals($yesterday, $query['date']);
		$this->assertEquals(toWeek($yesterday), $query['week']);
		$this->assertEquals((string)$eAction['id'], $query['action']);
		$this->assertEquals((string)$eCultivation['id'], $query['cultivation']);
		$this->assertEquals([(string)$eMethod['id']], $query['methods']);
		$this->assertFalse(isset($query['description']), 'la description ne voyage pas dans l\'adresse');
		$this->assertEquals(['description' => 'Purin d\'ortie dilué'], $fill, 'elle se pose dans le panneau une fois ouvert');
		$this->assertEquals('1', $query['time'], 'le temps passé, en heures');

		// La page reçoit aussi ce qu'on aurait pu ajouter à l'adresse : `build()` le borne à l'action.
		$query['methods'][] = $eMethodOther['id'];

		$data = $this->openOptions($query);

		if($data === NULL) {
			return;
		}

		$eTask = $data->eTask;

		$this->assertEquals([\series\Task::DONE, $yesterday], [$data->status, $data->date], 'fait, au jour de la phrase');
		$this->assertEquals([$eMethod['id']], $eTask['methods'], 'une méthode d\'une autre action tombe');
		$this->assertEquals(1.0, $eTask['timeOnline'], 'le temps passé va à la personne connectée');
		$this->assertEquals(NULL, $eTask['timeExpected']);
		$this->assertEquals([$eCultivation['id']], $eTask['cCultivationChosen']->getIds(), 'la série de la phrase est choisie');

		[$query, $fill] = $this->getOptions($this->readIntervention($eCultivation, 'semaine prochaine 30 min '));

		$this->assertEquals([], $fill, 'sans description, rien à poser');

		$this->assertEquals(\series\Task::TODO, $query['status']);
		$this->assertEquals(toWeek(\Clock::shift('+7 DAYS')), $query['week']);
		$this->assertFalse(isset($query['date']), 'à faire dans la semaine, sans jour');
		$this->assertFalse(isset($query['time']), 'ni temps passé');

		$data = $this->openOptions($query);

		if($data === NULL) {
			return;
		}

		$this->assertEquals(\series\Task::TODO, $data->status, 'à faire');
		$this->assertEquals(0.5, $data->eTask['timeExpected'], 'le temps prévu');
		$this->assertEquals(NULL, $data->eTask['timeOnline']);

		// Une description ajoutée à l'adresse n'est pas reprise : seul le panneau ouvert la reçoit.
		$dataDescription = $this->openOptions(['description' => 'Purin d\'ortie dilué'] + $query);

		if($dataDescription === NULL) {
			return;
		}

		$this->assertEquals(NULL, $dataDescription->eTask['description'], 'la description de l\'adresse tombe');

		// Un jour hors de la semaine de l'adresse n'est pas repris : le panneau s'ouvre sur son jour par défaut.
		$dataDefault = $this->openOptions(['date' => date('Y-m-d', \Clock::shift('+21 DAYS'))] + $query);
		$dataInside = $this->openOptions(['date' => date('Y-m-d', strtotime($query['week'].'-3'))] + $query);

		if($dataDefault === NULL or $dataInside === NULL) {
			return;
		}

		$this->assertEquals($data->date, $dataDefault->date, 'un jour hors de la semaine tombe');
		$this->assertEquals(date('Y-m-d', strtotime($query['week'].'-3')), $dataInside->date, 'un jour de la semaine est repris');

		// Une culture d'une autre structure ne se choisit pas par l'adresse. Elle vit dans la base de celle-ci :
		// vu de la structure du décor, son id est absent de sa base.
		$action = $this->executePageAction('planning/taskWeek:create', ['id' => $this->eStructure['id'], 'cultivation' => 999999999] + $query, 'GET');

		$this->assertFalse($action instanceof \ViewAction, 'la culture d\'une autre structure est refusée');

		$reading = $this->read('intervention '.$this->getAction(ACTION_PLANTATION)['name'].' '.$eCultivation['plant']['name'].' ', ['addCultivation' => $eCultivation['id']]);

		$this->assertEquals(EntryLib::WRITE, $reading['outcome']);
		$this->assertFalse(in_array('options', array_column(InterventionIntentionUi::getResults($this->eStructure, $reading, new \Collection(), new \Collection()), 'value'), TRUE), 'une plantation n\'a pas « Plus d\'options »');

	}

	/**
	 * L'adresse de « Plus d'options », décomposée comme la page la lit, et ce que le « + » pose dans le panneau une
	 * fois ouvert.
	 */
	private function getOptions(array $reading): array {

		$results = array_values(array_filter(
			InterventionIntentionUi::getResults($this->eStructure, $reading, new \Collection(), new \Collection()),
			fn(array $result) => $result['value'] === 'options'
		));

		$this->assertEquals(1, count($results), 'une ligne « Plus d\'options »');

		$this->assertEquals('/planning/taskWeek:create', parse_url($results[0]['url'], PHP_URL_PATH));

		parse_str(parse_url($results[0]['url'], PHP_URL_QUERY), $query);

		// `fill` n'est posé que sur une phrase qui porte une description (`InterventionIntentionUi::getOptionsResult()`).
		return [$query, $results[0]['fill'] ?? []];

	}

	/**
	 * Ce que la page `taskWeek:create` pose sur `$data` quand elle reçoit l'adresse, jouée par le routeur.
	 */
	private function openOptions(array $query): ?\stdClass {

		$action = $this->executePageAction('planning/taskWeek:create', ['id' => $this->eStructure['id']] + $query, 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'le panneau s\'ouvre') === FALSE) {
			return NULL;
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

}
?>
