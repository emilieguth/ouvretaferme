<?php
namespace planning;

/**
 * La récolte hors série dans « Nouvelle récolte » et sur la grille des Récoltes (M-HorsSerie-2a), puis dans le
 * pavé de sa ligne (M-HorsSerie-2b) : une espèce
 * choisie sous « Hors série » rejoint la récolte hors série de l'espèce dans la semaine aux mêmes méthodes, ou en
 * crée une (règle du 2026-11-06), et la grille la montre sur une ligne à elle, sous les séries de l'espèce. Les
 * saisies passent par la vraie route (`harvestWeek:doHarvest`), avec ses `build()`.
 *
 * Lancement : dev/test package=planning file=HarvestOutside
 */
class HarvestOutsideTest extends HarvestFixtureTest {

	/**
	 * La première saisie crée la récolte et place sa ligne par la liste entière ; la seconde la rejoint et ne
	 * redessine que la ligne.
	 */
	public function testCreateThenJoin(): void {

		$ePlant = $this->createPlant();

		[$data, $instructions] = $this->post($ePlant, ['harvestMore' => '2']);

		$cTask = $this->getTasks($ePlant);

		if($this->assertEquals(1, $cTask->count(), 'la saisie ne crée pas de récolte hors série') === FALSE) {
			return;
		}

		$eTask = $cTask->first();

		$this->assertTrue($eTask['cultivation']->empty() and $eTask['series']->empty(), 'la récolte créée est rattachée à une série');
		$this->assertEquals(\series\Task::KG, $eTask['harvestUnit'], 'la récolte d\'une espèce sans récolte dans la semaine n\'est pas en kilos');
		$this->assertFalse($data->outsideShown, 'une ligne qui naît se croit déjà à l\'écran');
		$this->assertTrue($this->hasList($instructions), 'une ligne qui naît ne se place pas par la liste entière');

		[$data, $instructions] = $this->post($ePlant, ['harvestMore' => '3']);

		$cTask = $this->getTasks($ePlant);

		$this->assertEquals(1, $cTask->count(), 'la seconde saisie ouvre une récolte de plus');
		$this->assertEquals(5.0, (float)$cTask->first()['harvest'], 'la seconde saisie ne rejoint pas la récolte de la semaine');
		$this->assertTrue($data->outsideShown, 'une ligne à l\'écran ne se redessine pas seule');
		$this->assertTrue($this->hasOuterHtml($instructions, '#planning-harvest-outside-'.$ePlant['id']), 'la réponse ne redessine pas la ligne hors série');
		$this->assertFalse($this->hasList($instructions), 'la réponse redessine la liste entière pour une ligne déjà à l\'écran');

	}

	/**
	 * Une saisie dans d'autres méthodes ouvre une récolte de plus, la même méthode rejoint la sienne.
	 */
	public function testMethods(): void {

		$eMethod = new \work\Method(['structure' => $this->eStructure, 'action' => $this->getAction(ACTION_RECOLTE), 'name' => 'Caisse '.uniqid()]);
		\work\MethodLib::create($eMethod);

		$ePlant = $this->createPlant();

		$this->post($ePlant, ['harvestMore' => '1']);
		$this->post($ePlant, ['harvestMore' => '2', 'methods' => [$eMethod['id']]]);
		$this->post($ePlant, ['harvestMore' => '3', 'methods' => [$eMethod['id']]]);
		$this->post($ePlant, ['harvestMore' => '4']);

		$cTask = $this->getTasks($ePlant);

		$this->assertEquals(2, $cTask->count(), 'les méthodes ne séparent pas les récoltes hors série');
		$this->assertEquals([[], [$eMethod['id']]], array_values($cTask->getColumn('methods')), 'les récoltes ne portent pas leurs méthodes');
		$this->assertEquals([5.0, 5.0], array_values(array_map(floatval(...), $cTask->getColumn('harvest'))), 'une saisie ne rejoint pas la récolte de ses méthodes');

	}

	/**
	 * Une autre unité ouvre sa récolte, et devient l'unité que la semaine propose ensuite : une saisie sans unité
	 * rejoint la récolte de la semaine.
	 */
	public function testUnit(): void {

		$ePlant = $this->createPlant();

		$this->post($ePlant, ['harvestMore' => '2', 'harvestUnit' => \series\Task::BUNCH]);
		$this->post($ePlant, ['harvestMore' => '3']);

		$cTask = $this->getTasks($ePlant);

		$this->assertEquals(1, $cTask->count(), 'une saisie sans unité n\'écrit pas dans l\'unité de la semaine');
		$this->assertEquals(\series\Task::BUNCH, $cTask->first()['harvestUnit'], 'l\'unité choisie n\'est pas celle de la récolte');
		$this->assertEquals(5.0, (float)$cTask->first()['harvest'], 'la saisie sans unité ne rejoint pas la récolte en bottes');

		$this->post($ePlant, ['harvestMore' => '1', 'harvestUnit' => \series\Task::KG]);

		$this->assertEquals(2, $this->getTasks($ePlant)->count(), 'une saisie en kilos écrit sur la récolte en bottes');

	}

	/**
	 * Un retrait sur un jour vide, une saisie vide, ou d'une espèce d'une autre structure se refuse, et n'écrit rien.
	 */
	public function testRefused(): void {

		$ePlant = $this->createPlant();

		$this->assertEquals(['Task::harvestMore.day'], $this->getFails($this->send($ePlant, ['harvestMore' => '-1'])), 'un retrait sur un jour vide ne se refuse pas');
		$this->assertEquals(['Task::harvestMore.empty'], $this->getFails($this->send($ePlant, ['harvestMore' => ''])), 'une saisie vide ne se refuse pas');
		$this->assertEquals(0, $this->getTasks($ePlant)->count(), 'une saisie refusée écrit une récolte');

		if($this->requireStructureForeign() === FALSE) {
			return;
		}

		$ePlantForeign = new \plant\Plant(['name' => 'Espèce étrangère '.uniqid(), 'structure' => $this->getStructureForeign(), 'cycle' => \plant\Plant::ANNUAL]);
		\plant\PlantLib::create($ePlantForeign);

		$action = $this->send($ePlantForeign, ['harvestMore' => '1']);

		$this->assertFalse($action instanceof \ViewAction, 'une espèce d\'une autre structure reçoit une récolte');
		$this->assertEquals(0, $this->getTasks($ePlantForeign)->count(), 'une espèce d\'une autre structure reçoit une récolte');

	}

	/**
	 * La ligne d'une espèce se place après la dernière série de l'espèce, ou en tête sous son intertitre quand
	 * l'espèce n'a pas de série dans la semaine, rangée parmi les intertitres par son nom.
	 */
	public function testPlace(): void {

		$eCultivation = $this->createCultivation();
		$eTask = $this->createTaskHarvest($eCultivation);
		$this->createHarvest($eTask, 1.0);

		$ePlantAlone = $this->createPlant();

		$this->post($eCultivation['plant'], ['harvestMore' => '1']);
		$this->post($ePlantAlone, ['harvestMore' => '2']);

		$cCultivation = HarvestWeekLib::get($this->eStructure, \Clock::week(), previous: TRUE);
		$cPlantOutside = HarvestWeekLib::getOutside($this->eStructure, \Clock::week());

		$outside = HarvestWeekLib::prepareOutside($cCultivation, $cPlantOutside);

		$placed = [];

		foreach($outside['head'] as $ePlant) {
			$placed[$ePlant['id']] = ['head', $ePlant['outsideSection']];
		}

		foreach($outside['after'] as $cultivation => $plants) {
			foreach($plants as $ePlant) {
				$placed[$ePlant['id']] = [$cultivation, $ePlant['outsideSection']];
			}
		}

		$this->assertEquals([$eCultivation['id'], FALSE], $placed[$eCultivation['plant']['id']], 'la ligne d\'une espèce qui a une série ne suit pas sa série');
		$this->assertTrue($placed[$ePlantAlone['id']][1], 'l\'espèce sans série n\'a pas son intertitre');
		$this->assertEquals([\series\Task::KG => 2.0], $cPlantOutside[$ePlantAlone['id']]['outsideWeek'], 'la ligne hors série ne totalise pas la semaine');

	}

	/**
	 * Une réponse ciblée passe à la liste entière quand une ligne qu'elle ajoute ou retire peut déplacer une ligne
	 * hors série.
	 */
	public function testHasChangeOutside(): void {

		$eCultivation = $this->createCultivation();
		$cCultivation = new \Collection([$eCultivation['id'] => $eCultivation]);

		$ePlant = $eCultivation['plant'];
		$cPlantOutside = new \Collection([$ePlant['id'] => $ePlant]);

		$change = ['sections' => ['removed' => []], 'inserted' => []];

		$this->assertFalse(HarvestWeekLib::hasChangeOutside($change, $cCultivation, new \Collection()), 'une semaine sans ligne hors série change la liste');
		$this->assertFalse(HarvestWeekLib::hasChangeOutside($change, $cCultivation, $cPlantOutside), 'une réponse sans ajout change la liste');

		$this->assertTrue(HarvestWeekLib::hasChangeOutside(['sections' => ['removed' => [$ePlant['id']]], 'inserted' => []], $cCultivation, $cPlantOutside), 'l\'intertitre retiré d\'une espèce hors série ne change pas la liste');
		$this->assertFalse(HarvestWeekLib::hasChangeOutside(['sections' => ['removed' => [$ePlant['id'] + 1]], 'inserted' => []], $cCultivation, $cPlantOutside), 'l\'intertitre retiré d\'une autre espèce change la liste');
		$this->assertTrue(HarvestWeekLib::hasChangeOutside(['sections' => ['removed' => []], 'inserted' => [$eCultivation['id'] => ['section' => FALSE]]], $cCultivation, $cPlantOutside), 'une série ajoutée à une espèce hors série ne change pas la liste');

		$cPlantOther = new \Collection([$ePlant['id'] + 1 => new \plant\Plant(['id' => $ePlant['id'] + 1])]);

		$this->assertFalse(HarvestWeekLib::hasChangeOutside(['sections' => ['removed' => []], 'inserted' => [$eCultivation['id'] => ['section' => FALSE]]], $cCultivation, $cPlantOther), 'une série ajoutée à une autre espèce change la liste');

	}

	/**
	 * La recherche de « Nouvelle récolte » propose l'espèce sous « Hors série », sauf ouverte depuis la fiche d'une
	 * série du plan d'assolement, et la suggestion, sans frappe, ne la propose pas (écart h, accepté le 2026-11-07).
	 */
	public function testQuery(): void {

		$ePlant = $this->createPlant();

		[$data] = $this->call('query', ['query' => $ePlant['name'], 'screen' => TaskQueryLib::HARVEST], 'POST');

		$this->assertTrue(in_array($ePlant['id'], $data->query['cPlant']->getIds(), TRUE), 'la recherche ne propose pas l\'espèce : '.implode(', ', $data->query['cPlant']->getColumn('name')));

		[$data] = $this->call('query', ['query' => '', 'screen' => TaskQueryLib::HARVEST], 'POST');

		$this->assertTrue($data->query['cPlant'] === NULL, 'la suggestion propose les espèces');

		// La fiche d'une série du plan d'assolement poste sur `series/place:doHarvest`, qui n'écrit que sur une série.
		[$data] = $this->call('query', ['query' => $ePlant['name'], 'screen' => TaskQueryLib::SERIES], 'POST');

		$this->assertTrue($data->query['cPlant'] === NULL, 'la recherche ouverte depuis l\'assolement propose les espèces');

	}

	/**
	 * Le pavé de « Nouvelle récolte » ouvert sur une espèce choisie sous « Hors série » la propose dans l'unité de la
	 * récolte de la semaine.
	 */
	public function testCreatePanel(): void {

		$ePlant = $this->createPlant();

		$this->post($ePlant, ['harvestMore' => '2', 'harvestUnit' => \series\Task::BUNCH]);

		$action = $this->executePage('planning/harvestWeek:opener', [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'screen' => \Clock::week(),
			'origin' => 'recoltes',
			'plant' => $ePlant['id'],
		], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'le pavé ne s\'ouvre pas sur l\'espèce : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue($data->ePlant->is($ePlant), 'le pavé ne s\'ouvre pas sur l\'espèce');
		$this->assertEquals(\series\Task::BUNCH, $data->unit, 'le pavé ne propose pas l\'unité de la semaine');

	}

	/**
	 * Un retrait corrige le jour de la récolte rejointe, comme sur une série, et ne descend pas sous lui.
	 */
	public function testRemove(): void {

		$ePlant = $this->createPlant();
		$ePlantOther = $this->createPlant();

		$this->post($ePlant, ['harvestMore' => '3']);
		$this->post($ePlantOther, ['harvestMore' => '5']);
		$this->post($ePlant, ['harvestMore' => '-1']);

		$this->assertEquals(2.0, (float)$this->getTasks($ePlant)->first()['harvest'], 'un retrait ne corrige pas le jour');
		$this->assertEquals(['Task::harvestMore.day'], $this->getFails($this->send($ePlant, ['harvestMore' => '-4'])), 'un retrait qui compte le jour d\'une autre espèce passe sous le jour');
		$this->assertEquals(2.0, (float)$this->getTasks($ePlant)->first()['harvest'], 'un retrait refusé écrit');

	}

	/**
	 * Le pavé de la ligne (M-HorsSerie-2b) remplace le jour de la récolte que sa case désigne, et d'elle seule :
	 * ni l'autre récolte de l'espèce ce jour-là, ni celle d'une autre espèce hors série.
	 */
	public function testReplace(): void {

		$eMethod = new \work\Method(['structure' => $this->eStructure, 'action' => $this->getAction(ACTION_RECOLTE), 'name' => 'Caisse '.uniqid()]);
		\work\MethodLib::create($eMethod);

		$ePlant = $this->createPlant();
		$ePlantOther = $this->createPlant();

		$this->post($ePlant, ['harvestMore' => '2']);
		$this->post($ePlant, ['harvestMore' => '4', 'methods' => [$eMethod['id']]]);
		$this->post($ePlantOther, ['harvestMore' => '5']);

		$cTask = $this->getTasks($ePlant);
		$eTaskFirst = $cTask->first();

		$entries = HarvestWeekLib::getOutside($this->eStructure, \Clock::week(), cPlant: new \Collection([$ePlant['id'] => $ePlant]))[$ePlant['id']]['outsideEntries'][\Clock::date()];

		$this->assertEquals([2.0, 4.0], array_map(fn($entry) => $entry['quantities'][\series\Task::KG], $entries), 'la case ne désigne pas chaque récolte du jour');

		$this->post($ePlant, ['mode' => 'replace', 'harvestDay' => '3', 'outsideTask' => $eTaskFirst['id']]);

		$this->assertEquals([3.0, 4.0], array_values(array_map(floatval(...), $this->getTasks($ePlant)->getColumn('harvest'))), 'le remplacement n\'écrit pas sur la seule récolte désignée');
		$this->assertEquals(5.0, (float)$this->getTasks($ePlantOther)->first()['harvest'], 'le remplacement touche une autre espèce hors série');

		$action = $this->send($ePlantOther, ['mode' => 'replace', 'harvestDay' => '1', 'outsideTask' => $eTaskFirst['id']]);

		$this->assertTrue($action instanceof \NotExpectedAction, 'une récolte d\'une autre espèce se remplace');
		$this->assertEquals(3.0, (float)$this->getTasks($ePlant)->first()['harvest'], 'une récolte d\'une autre espèce est remplacée');

	}

	/**
	 * « Supprimer » vide le jour de la récolte désignée : la ligne ne le montre plus, et la récolte qu'il laisse
	 * vide part, avec sa ligne, que seule la liste entière sait retirer. Ses méthodes ne la retiennent pas.
	 */
	public function testDelete(): void {

		$eMethod = new \work\Method(['structure' => $this->eStructure, 'action' => $this->getAction(ACTION_RECOLTE), 'name' => 'Caisse '.uniqid()]);
		\work\MethodLib::create($eMethod);

		$ePlant = $this->createPlant();

		$this->post($ePlant, ['harvestMore' => '2', 'methods' => [$eMethod['id']]]);

		$eTask = $this->getTasks($ePlant)->first();

		$action = $this->executePage('planning/harvestWeek:doHarvestDelete', [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'plant' => $ePlant['id'],
			'outsideTask' => $eTask['id'],
			'date' => \Clock::date(),
			'origin' => 'list',
		], 'POST');

		if($this->assertTrue($action instanceof \ViewAction, 'la suppression est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		[$data, $template] = $this->runView('doHarvestOutside', $action);

		$this->assertEquals(0, $this->getTasks($ePlant)->count(), 'la récolte vidée reste au planning');
		$this->assertFalse($data->outsideShown, 'une ligne qui part se croit encore à l\'écran');
		$this->assertTrue($this->hasList($template->formatInstructions()), 'une ligne qui part ne se retire pas par la liste entière');

	}

	/**
	 * La saisie détaillée du pavé s'ouvre en ajout sans récolte désignée, en remplacement sur la quantité de la
	 * sienne, et la suppression ne s'offre que sur un jour qui porte quelque chose.
	 */
	public function testOpen(): void {

		$ePlant = $this->createPlant();

		$this->post($ePlant, ['harvestMore' => '2']);

		$eTask = $this->getTasks($ePlant)->first();

		$data = $this->open($ePlant, ['mode' => 'replace', 'outsideTask' => $eTask['id']]);

		if($data !== NULL) {
			$this->assertTrue($data->eTaskChosen->is($eTask), 'la saisie ne s\'ouvre pas sur la récolte de la case');
			$this->assertEquals(2.0, $data->detail['current'], 'le remplacement ne part pas de la quantité du jour');
			$this->assertTrue($data->detail['deletable'], 'un jour récolté ne s\'offre pas à la suppression');
			$this->assertEquals([], $data->eTaskChosen['cMethod']->getIds(), 'une récolte sans méthode en nomme');
		}

		$data = $this->open($ePlant, ['mode' => 'add']);

		if($data !== NULL) {
			$this->assertTrue($data->eTaskChosen->empty(), 'l\'ajout désigne une récolte');
			$this->assertEquals(0.0, $data->detail['current'], 'l\'ajout part d\'une quantité');
			$this->assertFalse($data->detail['deletable'], 'l\'ajout s\'offre à la suppression');
		}

	}

	/**
	 * Une case ne désigne que la récolte qui porte son jour : un jour vidé n'a plus rien à remplacer, supprimer
	 * ni ouvrir.
	 */
	public function testEmptyDay(): void {

		$ePlant = $this->createPlant();

		$this->post($ePlant, ['harvestMore' => '2']);

		$eTask = $this->getTasks($ePlant)->first();

		$this->post($ePlant, ['mode' => 'replace', 'harvestDay' => '0', 'outsideTask' => $eTask['id']]);

		$input = [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'plant' => $ePlant['id'],
			'outsideTask' => $eTask['id'],
			'date' => \Clock::date(),
			'origin' => 'list',
		];

		$this->assertTrue($this->executePage('planning/harvestWeek:doHarvestDelete', $input, 'POST') instanceof \NotExpectedAction, 'un jour vide se supprime');
		$this->assertTrue($this->send($ePlant, ['mode' => 'replace', 'harvestDay' => '1', 'outsideTask' => $eTask['id']]) instanceof \NotExpectedAction, 'un jour vide se remplace');
		$this->assertTrue($this->executePage('planning/harvestWeek:open', ['mode' => 'replace'] + $input, 'GET') instanceof \NotExpectedAction, 'un jour vide s\'ouvre en remplacement');

	}

	/**
	 * Chaque case de la ligne porte l'adresse de sa saisie détaillée, que `PlanningHarvestKeypad` interroge : vide,
	 * la demande chargerait la racine du site à la place de la saisie.
	 */
	public function testOpenAddress(): void {

		$ePlant = $this->createPlant();

		[, $instructions] = $this->post($ePlant, ['harvestMore' => '2']);
		[, $instructions] = $this->post($ePlant, ['harvestMore' => '1']);

		$html = NULL;

		foreach($instructions as $instruction) {
			if($instruction[0] === 'qs' and str_contains($instruction[1], '#planning-harvest-outside-'.$ePlant['id']) and $instruction[2][0][0] === 'outerHtml') {
				$html = $instruction[2][0][1][0];
			}
		}

		if($this->assertTrue($html !== NULL, 'la ligne n\'est pas redessinée') === FALSE) {
			return;
		}

		// Une quantité ouvre le pavé en remplacement, le « + » en ajout, et leur saisie détaillée lit la même route
		preg_match_all('/data-keypad-detail="([^"]*)"/', $html, $matches);

		$this->assertTrue(count($matches[1]) >= 2, 'la ligne n\'a ni « + » ni quantité qui ouvre la saisie');

		foreach($matches[1] as $url) {
			$this->assertTrue(str_starts_with(html_entity_decode($url), '/planning/harvestWeek:open?'), 'une case de la ligne n\'ouvre pas la saisie : '.$url);
		}

	}

	/**
	 * La quantité d'un jour ouvre le pavé en remplacement sur la récolte qu'elle désigne (décidé le 2026-12-08) : la
	 * saisie détaillée porte la suppression, cachée, et la saisie comme la suppression referment le pavé.
	 */
	public function testKeypadReplace(): void {

		$ePlant = $this->createPlant();

		$this->post($ePlant, ['harvestMore' => '2']);

		$eTask = $this->getTasks($ePlant)->first();

		$action = $this->executePage('planning/harvestWeek:open', [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'plant' => $ePlant['id'],
			'date' => \Clock::date(),
			'mode' => 'replace',
			'outsideTask' => $eTask['id'],
		], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'le pavé ne s\'ouvre pas en remplacement : '.implode(', ', $this->getFails($action)))) {

			[, $template] = $this->runView('openOutside', $action);

			$html = '';

			foreach($template->formatInstructions() as $instruction) {
				if($instruction[0] === 'qs' and $instruction[1] === '#planning-harvest-keypad [data-keypad-detail]') {
					$html .= $instruction[2][0][1][0];
				}
			}

			$this->assertTrue(str_contains($html, 'data-keypad-delete'), 'la saisie détaillée ne porte pas la suppression');
			$this->assertTrue(str_contains($html, 'post-outside-task="'.$eTask['id'].'"'), 'la suppression ne vise pas la récolte de la case');

		}

		[$data] = $this->post($ePlant, ['mode' => 'replace', 'harvestDay' => '3', 'outsideTask' => $eTask['id'], 'keypad' => '1']);

		if($data !== NULL) {
			$this->assertTrue($data->keypad, 'la saisie ne referme pas le pavé');
		}

		$this->assertEquals(3.0, (float)$this->getTasks($ePlant)->first()['harvest'], 'le pavé n\'écrit pas sur la récolte de la case');

		$action = $this->executePage('planning/harvestWeek:doHarvestDelete', [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'plant' => $ePlant['id'],
			'outsideTask' => $eTask['id'],
			'date' => \Clock::date(),
			'keypad' => '1',
		], 'POST');

		if($this->assertTrue($action instanceof \ViewAction, 'la suppression est refusée : '.implode(', ', $this->getFails($action)))) {
			$this->assertTrue(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->keypad, 'la suppression ne referme pas le pavé');
		}

	}

	private function open(\plant\Plant $ePlant, array $input): ?\stdClass {

		$action = $this->executePage('planning/harvestWeek:open', $input + [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'plant' => $ePlant['id'],
			'date' => \Clock::date(),
		], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'le pavé ne s\'ouvre pas : '.implode(', ', $this->getFails($action))) === FALSE) {
			return NULL;
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/**
	 * Une espèce récoltée hors série la semaine précédente seulement a sa ligne, qui montre cette semaine-là et
	 * dont aucun jour ne porte encore rien (07/11).
	 */
	public function testWeekPrevious(): void {

		$ePlant = $this->createPlant();

		$today = \Clock::date();

		$this->setClock(date('Y-m-d', strtotime($today.' - 7 days')).' 10:00:00');
		$this->post($ePlant, ['harvestMore' => '2']);
		$this->setClock($today.' 10:00:00');

		$cPlantOutside = HarvestWeekLib::getOutside($this->eStructure, \Clock::week(), cPlant: new \Collection([$ePlant['id'] => $ePlant]));

		if($this->assertTrue($cPlantOutside->offsetExists($ePlant['id']), 'la semaine précédente seule ne fait pas la ligne') === FALSE) {
			return;
		}

		$this->assertEquals([\series\Task::KG => 2.0], $cPlantOutside[$ePlant['id']]['outsideWeekPrevious'], 'la ligne ne montre pas la semaine précédente');
		$this->assertEquals([], $cPlantOutside[$ePlant['id']]['outsideDays'], 'un jour de la semaine porte la récolte de la précédente');

	}

	/**
	 * La case Temps du pavé, sur une ligne hors série, poste les minutes de la personne connectée en un seul nombre
	 * (`HarvestWeekLib::getKeypadInput()`), écrites en heures sur la récolte ; une durée qui n'est pas un nombre
	 * entier de minutes entre 0 et 1440 est refusée, et rien ne s'écrit.
	 */
	public function testKeypadMinutes(): void {

		$ePlant = $this->createPlant();

		$this->post($ePlant, ['harvestMore' => '2', 'time' => '30']);

		$cTask = $this->getTasks($ePlant);

		if($this->assertEquals(1, $cTask->count(), 'la saisie avec minutes ne crée pas de récolte hors série') === FALSE) {
			return;
		}

		$this->assertEquals(0.5, $this->getTime($cTask->first()), 'les minutes du pavé ne s\'écrivent pas en heures sur la récolte hors série');

		foreach(['-5', '12.5', '1441'] as $minutes) {

			$action = $this->send($ePlant, ['harvestMore' => '1', 'time' => $minutes]);
			$this->assertEquals(['Timesheet::time.check'], $this->getFails($action), $minutes.' minutes ne sont pas refusées');

		}

		$this->assertEquals(0.5, $this->getTime($cTask->first()), 'une durée refusée écrit un temps');
		$this->assertEquals(2.0, (float)$this->getTasks($ePlant)->first()['harvest'], 'une durée refusée écrit une récolte');

	}

	private function getTime(\series\Task $eTask): float {

		return round((float)\series\Timesheet::model()
			->whereTask($eTask)
			->getValue(new \Sql('SUM(time)', 'float')), 4);

	}

	private function post(\plant\Plant $ePlant, array $input): array {

		$action = $this->send($ePlant, $input);

		if($this->assertTrue($action instanceof \ViewAction, 'la saisie est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
			return [NULL, []];
		}

		[$data, $template] = $this->runView('doHarvestOutside', $action);

		return [$data, $template->formatInstructions()];

	}

	private function send(\plant\Plant $ePlant, array $input): ?\Action {

		return $this->executePage('planning/harvestWeek:doHarvest', $input + [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'plant' => $ePlant['id'],
			'date' => \Clock::date(),
			'origin' => 'list',
		], 'POST');

	}

	/**
	 * Une instruction `outerHtml` sur un sélecteur qui contient `$selector`.
	 */
	private function hasOuterHtml(array $instructions, string $selector): bool {

		foreach($instructions as $instruction) {

			if(
				$instruction[0] === 'qs' and
				str_contains($instruction[1], $selector) and
				$instruction[2][0][0] === 'outerHtml'
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * La liste entière redessinée, sous le seul sélecteur de la liste (`planningHarvestWeekList()`).
	 */
	private function hasList(array $instructions): bool {

		foreach($instructions as $instruction) {

			if(
				$instruction[0] === 'qs' and
				preg_match('/^#planning-harvest-list(\[[^\]]+\])*$/', $instruction[1]) === 1 and
				$instruction[2][0][0] === 'outerHtml'
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	private function getTasks(\plant\Plant $ePlant): \Collection {

		return \series\Task::model()
			->select(['id', 'series', 'cultivation', 'harvest', 'harvestUnit', 'methods'])
			->whereStructure($ePlant['structure'])
			->wherePlant($ePlant)
			->whereCultivation(NULL)
			->whereAction(\work\ActionLib::getByStructure($ePlant['structure'], fqn: ACTION_RECOLTE))
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

	}

}
?>
