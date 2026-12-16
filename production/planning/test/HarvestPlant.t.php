<?php
namespace planning;

/**
 * L'écran Récoltes saisi par espèce (`HarvestPlantLib`) : la saisie du jour d'une espèce se répartit entre les séries
 * qui reçoivent, le « + » d'une série du détail n'écrit que sur elle, son cadenas rend le jour à la répartition
 * automatique, une espèce sans série reçoit hors série, et « Associer » rattache le hors série à une série. Les saisies
 * passent par les vraies routes de la page.
 *
 * Lancement : dev/test package=planning file=HarvestPlant
 */
class HarvestPlantTest extends HarvestFixtureTest {

	public function setUp(): void {

		parent::setUp();

		\structure\MemberLib::setView('viewPlanningHarvestEntry', \structure\StructureLib::getById($this->eStructure['id']), \structure\Member::PLANT);

	}

	/**
	 * Le partage d'un total, au pas et au plus fort reste, des poids nuls valant des poids égaux : aucune part n'est
	 * négative et les parts font le total, même quand il compte moins de pas que de séries.
	 */
	public function testSplit(): void {

		$this->assertEquals([1 => 3.4, 2 => 3.3, 3 => 3.3], HarvestPlantLib::split(10.0, [1 => 1.0, 2 => 1.0, 3 => 1.0], 0.1), 'trois parts égales de 10 kg ne font pas le total');
		$this->assertEquals([1 => 2.0, 2 => 6.0], HarvestPlantLib::split(8.0, [1 => 100.0, 2 => 300.0], 0.1), 'le partage ne suit pas les poids');
		$this->assertEquals([1 => 3.0, 2 => 2.0], HarvestPlantLib::split(5.0, [1 => 0.0, 2 => 0.0], 1.0), 'des poids nuls ne partagent pas également, en bottes');
		$this->assertEquals([1 => 0.1, 2 => 0.1, 3 => 0.0, 4 => 0.0], HarvestPlantLib::split(0.2, [1 => 1.0, 2 => 1.0, 3 => 1.0, 4 => 1.0], 0.1), 'moins de pas que de séries donne une part négative');
		$this->assertEquals([1 => 0.3, 2 => 0.3, 3 => 0.2, 4 => 0.2], HarvestPlantLib::split(1.0, [1 => 1.0, 2 => 1.0, 3 => 1.0, 4 => 1.0], 0.1), 'l\'écart d\'arrondi va tout entier à une seule part');
		$this->assertEquals([1 => 1.0, 2 => 1.0, 3 => 0.0, 4 => 0.0], HarvestPlantLib::split(2.0, [1 => 1.0, 2 => 1.0, 3 => 1.0, 4 => 1.0], 1.0), 'deux bottes sur quatre séries donnent une part négative');
		$this->assertEquals([1 => 1.5, 2 => 1.0], HarvestPlantLib::split(2.5, [1 => 1.0, 2 => 1.0], 1.0), 'un total hors pas ne fait pas le total');

		$this->assertEquals([1 => FALSE, 2 => FALSE, 3 => FALSE], HarvestPlantLib::getSharesSet([1 => 3.4, 2 => 3.3, 3 => 3.3], [1 => 3.4, 2 => 3.3, 3 => 3.3], 0.1), 'une répartition automatique se lit réglée');
		$this->assertEquals([1 => TRUE, 2 => TRUE], HarvestPlantLib::getSharesSet([1 => 0.4, 2 => 0.6], [1 => 0.5, 2 => 0.5], 0.1), 'une part déplacée d\'un seul pas se lit automatique');

	}

	/**
	 * Deux séries de l'espèce attendues dans la semaine : la saisie se répartit selon leur surface, sans rendement
	 * attendu, puis une saisie de plus se répartit de nouveau.
	 */
	public function testSpecies(): void {

		[$ePlant, $eCultivationSmall, $eCultivationLarge] = $this->createTwoSeries();

		[, , $action] = $this->postSpecies($ePlant, '8');

		if($this->assertEquals([], $this->getFails($action), 'la saisie par espèce est refusée') === FALSE) {
			return;
		}

		$this->assertEquals(2.0, $this->getDay($eCultivationSmall), 'la petite série ne reçoit pas le quart');
		$this->assertEquals(6.0, $this->getDay($eCultivationLarge), 'la grande série ne reçoit pas les trois quarts');

		[, $instructions] = $this->postSpecies($ePlant, '4');

		$this->assertEquals([], $this->getHtmlWithSeveralRoots($instructions), 'la réponse remplace un nœud par plusieurs, ce que le navigateur refuse sans rien redessiner');

		$this->assertEquals(3.0, $this->getDay($eCultivationSmall), 'une saisie de plus ne se répartit pas de nouveau');
		$this->assertEquals(9.0, $this->getDay($eCultivationLarge), 'une saisie de plus ne se répartit pas de nouveau');

		[, , $action] = $this->postSpecies($ePlant, '-20');

		$this->assertEquals(['Task::harvestMore.day'], $this->getFails($action), 'un retrait de plus que le jour n\'est pas refusé');

	}

	/**
	 * Le « + » d'une série n'écrit que sur elle et la règle à la main, jusqu'à un retrait de sa seule part ; une saisie
	 * de plus sur l'espèce garde alors les proportions réglées, et le cadenas rend le jour entier à la répartition
	 * automatique.
	 */
	public function testSeriesByHand(): void {

		[$ePlant, $eCultivationSmall, $eCultivationLarge] = $this->createTwoSeries();

		$this->postSpecies($ePlant, '8');

		[$data, $instructions, $action] = $this->postSeries($ePlant, $eCultivationSmall, '3');

		if($this->assertEquals([], $this->getFails($action), 'la saisie sur une série est refusée') === FALSE) {
			return;
		}

		$this->assertEquals([], $this->getHtmlWithSeveralRoots($instructions), 'la réponse pose un nœud que le navigateur refuse sans rien redessiner');

		$key = $ePlant['id'].'-'.\series\Task::KG;

		$this->assertEquals(5.0, $this->getDay($eCultivationSmall), 'la série ne prend pas l\'ajout');
		$this->assertEquals(6.0, $this->getDay($eCultivationLarge), 'la saisie sur une série touche sa voisine');
		$this->assertTrue($data->rows[$key]['set'], 'le jour réglé à la main ne se lit pas comme tel');
		$this->assertTrue($data->rows[$key]['sharesSet'][$eCultivationSmall['id']], 'la série saisie ne se lit pas réglée à la main');
		// Le cadenas dit l'état du jour : la voisine s'écarte aussi de la répartition automatique du nouveau total
		$this->assertTrue($data->rows[$key]['sharesSet'][$eCultivationLarge['id']], 'la voisine d\'une série réglée ne se lit pas dans un jour réglé à la main');

		[, , $action] = $this->postSeries($ePlant, $eCultivationSmall, '-6');

		$this->assertEquals(['Task::harvestMore.day'], $this->getFails($action), 'un retrait de plus que la part de la série n\'est pas refusé');
		$this->assertEquals(5.0, $this->getDay($eCultivationSmall), 'un retrait refusé écrit');

		$eCultivationOther = $this->createCultivation($this->createSeries('Autre espèce '.uniqid()), $this->createPlant());

		[, , $action] = $this->postSeries($ePlant, $eCultivationOther, '1');

		$this->assertTrue($action instanceof \NotExpectedAction, 'une culture qui ne reçoit pas sur l\'espèce n\'est pas refusée');

		$this->postSpecies($ePlant, '11');

		$this->assertEquals(10.0, $this->getDay($eCultivationSmall), 'une saisie de plus sur l\'espèce ne garde pas les proportions réglées');
		$this->assertEquals(12.0, $this->getDay($eCultivationLarge), 'une saisie de plus sur l\'espèce ne garde pas les proportions réglées');

		[$data, , $action] = $this->postRelease($ePlant, $eCultivationSmall);

		if($this->assertEquals([], $this->getFails($action), 'le cadenas est refusé') === FALSE) {
			return;
		}

		$auto = HarvestPlantLib::split(22.0, [$eCultivationSmall['id'] => 100.0, $eCultivationLarge['id'] => 300.0], 0.1);

		$this->assertEquals($auto[$eCultivationSmall['id']], $this->getDay($eCultivationSmall), 'le cadenas ne rend pas la petite série à la répartition automatique');
		$this->assertEquals($auto[$eCultivationLarge['id']], $this->getDay($eCultivationLarge), 'le cadenas ne rend pas la grande série à la répartition automatique');
		$this->assertFalse($data->rows[$key]['set'], 'le jour rendu à la répartition automatique se lit réglé à la main');
		$this->assertEquals($ePlant['id'], $data->detail, 'le détail ouvert ne le reste pas après le cadenas');

	}

	/**
	 * La clé de « Répartition » des trois points (§4.4 du plan) : 8 kg sur 100 et 300 m² font 2 et 6 kg par la
	 * surface, 4 et 4 kg à parts égales ; une clé hors de la liste se refuse. Sur un jour réglé à la main, un ajout
	 * garde les proportions réglées quelle que soit la clé, et les cadenas ne bougent pas (C2). Le « + » d'une série
	 * ne lit pas la clé.
	 */
	public function testDistribution(): void {

		foreach(['area' => [2.0, 6.0], 'fair' => [4.0, 4.0]] as $distribution => $expected) {

			[$ePlant, $eCultivationSmall, $eCultivationLarge] = $this->createTwoSeries();

			$this->assertEquals(TRUE, in_array($distribution, HarvestPlantLib::getSpeciesOffered($this->eStructure, \Clock::week(), HarvestWeekLib::getDays(\Clock::week()), $ePlant, \series\Task::KG)['distributions'], TRUE), 'les trois points ne proposent pas la clé '.$distribution);

			[, , $action] = $this->postSpecies($ePlant, '8', input: ['distribution' => $distribution]);

			if($this->assertEquals([], $this->getFails($action), 'la saisie sous la clé '.$distribution.' est refusée') === FALSE) {
				continue;
			}

			$this->assertEquals($expected, [$this->getDay($eCultivationSmall), $this->getDay($eCultivationLarge)], 'la clé '.$distribution.' ne partage pas les 8 kg');

		}

		[$ePlant, $eCultivationSmall, $eCultivationLarge] = $this->createTwoSeries();

		[, , $action] = $this->postSpecies($ePlant, '8', input: ['distribution' => 'quantity']);

		$this->assertTrue($action instanceof \NotExpectedAction, 'une clé hors de la liste n\'est pas refusée');
		$this->assertEquals([0.0, 0.0], [$this->getDay($eCultivationSmall), $this->getDay($eCultivationLarge)], 'une clé refusée écrit');

		$this->postSpecies($ePlant, '8');
		$this->postSeries($ePlant, $eCultivationSmall, '3', input: ['distribution' => 'quantity']);

		$this->assertEquals(5.0, $this->getDay($eCultivationSmall), 'le « + » d\'une série lit la clé');

		[$data, , $action] = $this->postSpecies($ePlant, '11', input: ['distribution' => 'fair']);

		if($this->assertEquals([], $this->getFails($action), 'l\'ajout sur un jour réglé est refusé') === FALSE) {
			return;
		}

		$this->assertEquals([10.0, 12.0], [$this->getDay($eCultivationSmall), $this->getDay($eCultivationLarge)], 'une clé change les proportions réglées à la main');
		$this->assertEquals([TRUE, TRUE], array_values($data->rows[$ePlant['id'].'-'.\series\Task::KG]['sharesSet']), 'une clé rouvre un cadenas');

	}

	/**
	 * Avec trois séries, une part réglée écarte de la répartition du nouveau total une série qu'on n'a pas touchée et
	 * pas l'autre : l'état réglé à la main se lit donc sur le jour (`set`), que le cadenas de chaque série montre, et
	 * non série par série.
	 */
	public function testSetOnTheDay(): void {

		[$ePlant, $eCultivationSmall] = $this->createTwoSeries();

		$eSeries = $this->createSeries('Série 100 bis '.uniqid());
		$eCultivationThird = $this->createCultivation($eSeries, $ePlant);
		$eCultivationThird['harvestWeeksExpected'] = NULL;
		\series\CultivationLib::addHarvestWeekExpected($eCultivationThird, \Clock::week());

		$this->postSpecies($ePlant, '10');

		[$data] = $this->postSeries($ePlant, $eCultivationSmall, '0.1');

		if($this->assertDecorPresent($data !== NULL, 'la saisie sur une série') === FALSE) {
			return;
		}

		$row = $data->rows[$ePlant['id'].'-'.\series\Task::KG];

		$this->assertEquals(3, count($row['receiving']), 'les trois séries ne reçoivent pas');
		$this->assertTrue($row['set'], 'le jour réglé sur une série ne se lit pas réglé à la main');
		$this->assertTrue(in_array(FALSE, $row['sharesSet'], TRUE), 'aucune série ne suit la répartition du nouveau total : le cas des trois séries n\'est pas monté');

	}

	/**
	 * Les récoltes du jour d'une espèce se lisent dans leur feuille, au jour ouvert.
	 */
	public function testDay(): void {

		[$ePlant] = $this->createTwoSeries();

		$this->postSpecies($ePlant, '8');

		$action = $this->executePage('planning/harvestWeek:day', [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'open' => \Clock::date(),
			'plant' => $ePlant['id'],
		], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'la feuille du jour n\'est pas rendue') === FALSE) {
			return;
		}

		[$data] = $this->runView('day', $action);

		$this->assertEquals(\Clock::date(), $data->date, 'la feuille ne lit pas le jour ouvert');
		$this->assertTrue(isset($data->rows[$ePlant['id'].'-'.\series\Task::KG]), 'la feuille ne lit pas les lignes de l\'espèce');
		$this->assertTrue($data->cCultivationAssociate === NULL, 'la feuille d\'une espèce qui a des séries propose « Associer »');

	}

	/**
	 * La récolte hors série du jour se reprend par son intervention, que la ligne de la feuille du jour nomme : sans
	 * elle, la feuille de saisie qu'elle ouvre refuse l'adresse.
	 */
	public function testDayOutside(): void {

		$ePlant = $this->createPlant();

		$this->postSpecies($ePlant, '3');

		$eTaskOutside = \series\Task::model()
			->select(['id'])
			->whereStructure($this->eStructure)
			->wherePlant($ePlant)
			->whereCultivation(NULL)
			->get();

		if($this->assertDecorPresent($eTaskOutside->notEmpty(), 'la récolte hors série de la saisie') === FALSE) {
			return;
		}

		$action = $this->executePage('planning/harvestWeek:day', [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'open' => \Clock::date(),
			'plant' => $ePlant['id'],
		], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'la feuille du jour n\'est pas rendue') === FALSE) {
			return;
		}

		[$data] = $this->runView('day', $action);

		$html = new HarvestPlantUi()->getDaySheet($data->eStructure, $data->week, $data->days, $data->date, $data->ePlant, $data->rows, $data->cCultivationAssociate);

		$this->assertTrue(str_contains($html, 'outsideTask='.$eTaskOutside['id']), 'la ligne hors série de la feuille du jour n\'ouvre pas son intervention');

		// « Associer » quitte la ligne de l'espèce pour la feuille du jour, sous la récolte hors série (décidé le 2026-12-08)
		$this->assertTrue(str_contains($html, '/planning/harvestWeek:doAssociate') or str_contains($html, 'Créer une série'), 'la feuille du jour d\'une récolte hors série ne propose pas « Associer »');

		[$document] = $this->render();

		$this->assertTrue($document->getElementById('planning-harvest-plant-'.$ePlant['id']) !== NULL, 'l\'espèce hors série n\'a pas sa ligne');
		$this->assertFalse(str_contains($document->getElementById('planning-harvest-plant-'.$ePlant['id'])?->outerHTML ?? '', 'planning-harvest-associate'), 'la ligne de l\'espèce hors série porte encore « Associer »');

	}

	/**
	 * Une unité qu'aucune série de l'espèce n'attend se répartit entre ses séries qui reçoivent, dans cette unité, à
	 * côté de leurs récoltes dans la leur, qui ne changent pas, et rien ne part hors série (décidé le 2026-12-08). Une
	 * saisie de plus dans cette unité se répartit de nouveau.
	 */
	public function testUnitWithoutSeries(): void {

		[$ePlant, $eCultivationSmall, $eCultivationLarge] = $this->createTwoSeries();

		$this->postSpecies($ePlant, '8');

		[, , $action] = $this->postSpecies($ePlant, '4', \series\Task::BUNCH);

		if($this->assertEquals([], $this->getFails($action), 'une unité sans série qui l\'attend est refusée') === FALSE) {
			return;
		}

		$this->assertEquals(1.0, $this->getDay($eCultivationSmall, \series\Task::BUNCH), 'la petite série ne reçoit pas le quart des bottes');
		$this->assertEquals(3.0, $this->getDay($eCultivationLarge, \series\Task::BUNCH), 'la grande série ne reçoit pas les trois quarts des bottes');
		$this->assertEquals([2.0, 6.0], [$this->getDay($eCultivationSmall), $this->getDay($eCultivationLarge)], 'les kilos du jour changent avec les bottes');

		$this->postSpecies($ePlant, '4', \series\Task::BUNCH);

		$this->assertEquals([2.0, 6.0], [$this->getDay($eCultivationSmall, \series\Task::BUNCH), $this->getDay($eCultivationLarge, \series\Task::BUNCH)], 'des bottes de plus ne se répartissent pas de nouveau');

		$this->assertEquals(0, \series\Task::model()
			->whereStructure($this->eStructure)
			->wherePlant($ePlant)
			->whereCultivation(NULL)
			->count(), 'une unité sans série écrit hors série');

	}

	/**
	 * Une série close ne reçoit pas : sa seule voisine prend toute la saisie.
	 */
	public function testClosedSeries(): void {

		[$ePlant, $eCultivationSmall, $eCultivationLarge] = $this->createTwoSeries();

		$this->closeSeries($eCultivationLarge['series']);

		$this->postSpecies($ePlant, '8');

		$this->assertEquals(8.0, $this->getDay($eCultivationSmall), 'la série ouverte ne prend pas toute la saisie');
		$this->assertEquals(0.0, $this->getDay($eCultivationLarge), 'une série close reçoit une part');

	}

	/**
	 * Une espèce vendue dans la fenêtre, sans série ni récolte dans la semaine, n'a plus de ligne : la section
	 * « Vendues, sans série en récolte » est retirée (décidé le 2026-12-08), « Nouvelle récolte » la saisit hors série.
	 */
	public function testAbsentSold(): void {

		$ePlant = $this->createPlant();
		$eProduct = $this->createProduct('Vendu sans série '.uniqid(), $this->getUnit('kg'), ePlant: $ePlant);
		$this->createSaleWith($eProduct, 3.0, 1);

		[$document, $data] = $this->render(sales: TRUE);

		$this->assertFalse(property_exists($data, 'absent'), 'l\'écran relève encore les espèces vendues sans série');
		$this->assertTrue($document->getElementById('planning-harvest-absent-'.$ePlant['id']) === NULL, 'l\'espèce vendue sans série a encore sa ligne');
		$this->assertFalse(str_contains($document->saveHtml(), 'Vendues, sans série en récolte'), 'la section des espèces vendues sans série reste');

	}

	/**
	 * Une espèce sans série reçoit hors série ; « Associer » passe la récolte sur une série de l'espèce, qui prend la
	 * semaine dans sa récolte prévue.
	 */
	public function testOutsideThenAssociate(): void {

		$ePlant = $this->createPlant();

		[$data, , $action] = $this->postSpecies($ePlant, '3');

		if($this->assertEquals([], $this->getFails($action), 'la saisie d\'une espèce sans série est refusée') === FALSE) {
			return;
		}

		$this->assertTrue($data->list, 'la ligne hors série qui naît ne se place pas par la liste entière');

		$eTaskOutside = \series\Task::model()
			->select(['id', 'harvest', 'cultivation'])
			->whereStructure($this->eStructure)
			->wherePlant($ePlant)
			->whereCultivation(NULL)
			->get();

		if($this->assertDecorPresent($eTaskOutside->notEmpty(), 'la récolte hors série de la saisie') === FALSE) {
			return;
		}

		$this->assertEquals(3.0, (float)$eTaskOutside['harvest'], 'la saisie hors série n\'écrit pas sa quantité');

		$eTaskOutside['plant'] = $ePlant;
		$eTaskOutside['series'] = new \series\Series();
		$eTaskOutside['structure'] = $this->eStructure;

		// Sans `build()`, qui lirait le temps saisi pour la personne connectée : le décor pose le temps d'un membre.
		\series\TimesheetLib::create(new \series\Timesheet([
			'structure' => $this->eStructure,
			'user' => $this->getMemberPlanning(),
			'series' => new \series\Series(),
			'cultivation' => new \series\Cultivation(),
			'plant' => $ePlant,
			'task' => $eTaskOutside,
			'time' => 0.5,
			'date' => \Clock::date(),
			'week' => \Clock::week(),
		]));

		$eCultivation = $this->createCultivation($this->createSeries('Série associée '.uniqid()), $ePlant);

		// « Changer de série » ne rattache pas une récolte hors série : seul « Associer » le fait, et recalcule la série.
		$action = $this->executePage('series/task:doUpdateCultivation', [
			'structure' => $this->eStructure['id'],
			'id' => $eTaskOutside['id'],
			'cultivation' => $eCultivation['id'],
		], 'POST');

		$this->assertTrue($action instanceof \NotExpectedAction, '« Changer de série » rattache une récolte hors série');

		[, , $action] = $this->callPlant('doAssociate', [
			'plant' => $ePlant['id'],
			'cultivation' => $eCultivation['id'],
		], 'POST');

		if($this->assertEquals([], $this->getFails($action), '« Associer » est refusé') === FALSE) {
			return;
		}

		$eTaskAfter = \series\Task::model()
			->select(['cultivation', 'series', 'season'])
			->whereId($eTaskOutside)
			->get();

		$this->assertTrue($eTaskAfter['cultivation']->is($eCultivation), 'la récolte hors série ne passe pas sur la série associée');
		$this->assertTrue($eTaskAfter['series']->is($eCultivation['series']), 'la récolte associée ne prend pas la série');
		$this->assertEquals(\series\Series::model()->select(['season'])->whereId($eCultivation['series'])->get()['season'], $eTaskAfter['season'], 'la récolte associée ne prend pas la saison de sa série');
		$this->assertEquals(3.0, $this->getDay($eCultivation), 'la série associée ne porte pas la récolte du jour');

		$cTimesheet = \series\Timesheet::model()
			->select(['cultivation', 'series', 'time'])
			->whereTask($eTaskOutside)
			->getCollection();

		$this->assertEquals(1, $cTimesheet->count(), 'le temps de la récolte hors série ne la suit pas');

		foreach($cTimesheet as $eTimesheet) {
			$this->assertTrue($eTimesheet['cultivation']->is($eCultivation), 'le temps de la récolte associée ne passe pas sur la culture');
			$this->assertTrue($eTimesheet['series']->is($eCultivation['series']), 'le temps de la récolte associée ne passe pas sur la série');
		}

		$weeks = \series\Cultivation::model()
			->select(['harvestWeeksExpected'])
			->whereId($eCultivation)
			->get()['harvestWeeksExpected'];

		$this->assertTrue(in_array(\Clock::week(), $weeks ?? [], TRUE), 'la série associée ne prend pas la semaine dans sa récolte prévue');

	}

	/**
	 * La page par espèce : une ligne par espèce et unité, les deux séries qui reçoivent.
	 */
	public function testRender(): void {

		[$ePlant, $eCultivationSmall, $eCultivationLarge] = $this->createTwoSeries();

		$this->postSpecies($ePlant, '8');

		[$document, $data] = $this->render(quick: TRUE);

		$key = $ePlant['id'].'-'.\series\Task::KG;

		// Une espace insécable dans une balise en change le nom, et la quantité perd sa classe et son unité
		$this->assertTrue($document->querySelectorAll('#planning-harvest-plant-'.$ePlant['id'].' .util-unit .util-annotation')->length > 0, 'la quantité de l\'espèce ne porte pas son unité en annotation');

		if($this->assertTrue(isset($data->rows[$key]), 'l\'espèce n\'a pas sa ligne') === FALSE) {
			return;
		}

		$this->assertEquals([$eCultivationSmall['id'], $eCultivationLarge['id']], array_keys($data->rows[$key]['receiving']), 'les deux séries ne reçoivent pas');
		$this->assertEquals(8.0, $data->rows[$key]['total'], 'la ligne ne porte pas le jour');
		$this->assertFalse($data->rows[$key]['set'], 'la répartition automatique se lit réglée à la main');

	}

	/**
	 * La case Temps du pavé : ses minutes vont à la personne connectée, sur les récoltes du jour qu'écrit la saisie,
	 * partagées selon leur quantité, et la colonne Temps les relit. Un temps seul s'ajoute au jour sans en changer la
	 * quantité ; le « + » d'une série ne l'écrit que sur elle, celui du hors série sur sa récolte. Un temps sans
	 * récolte du jour ou sur un jour que la saisie vide, une durée qui n'est pas un nombre entier de minutes, une journée
	 * de plus de 24 heures, une culture d'une autre espèce, ou une structure qui ne suit pas le temps se refusent sans
	 * rien écrire.
	 */
	public function testTime(): void {

		[$ePlant, $eCultivationSmall, $eCultivationLarge] = $this->createTwoSeries();

		[, , $action] = $this->postSpecies($ePlant, '8', time: '30');

		if($this->assertEquals([], $this->getFails($action), 'la saisie avec son temps est refusée') === FALSE) {
			return;
		}

		$this->assertEquals(2.0, $this->getDay($eCultivationSmall), 'le temps change le partage de la quantité');
		$this->assertEquals(0.125, $this->getTimeOf($ePlant, $eCultivationSmall), 'la petite série ne prend pas le quart du temps');
		$this->assertEquals(0.375, $this->getTimeOf($ePlant, $eCultivationLarge), 'la grande série ne prend pas les trois quarts du temps');

		[$data, , $action] = $this->postSpecies($ePlant, '', time: '15');

		$this->assertEquals([], $this->getFails($action), 'un temps seul est refusé');
		$this->assertEquals(8.0, $this->getDay($eCultivationSmall) + $this->getDay($eCultivationLarge), 'un temps seul change la quantité du jour');
		$this->assertEquals(0.75, round($this->getTimeOf($ePlant, $eCultivationSmall) + $this->getTimeOf($ePlant, $eCultivationLarge), 4), 'un temps seul ne s\'ajoute pas au temps du jour');

		if($data !== NULL) {
			$this->assertEquals(0.75, round($data->rows[$ePlant['id'].'-'.\series\Task::KG]['time'], 4), 'la colonne Temps ne relit pas le temps de l\'espèce');
		}

		[, , $action] = $this->postSeries($ePlant, $eCultivationSmall, '1', '12');

		$this->assertEquals([], $this->getFails($action), 'le « + » d\'une série avec son temps est refusé');
		$this->assertEquals(0.3875, $this->getTimeOf($ePlant, $eCultivationSmall), 'le temps du « + » d\'une série ne va pas à elle');
		$this->assertEquals(0.5625, $this->getTimeOf($ePlant, $eCultivationLarge), 'le temps du « + » d\'une série va aussi à sa voisine');

		[, , $action] = $this->postSpecies($ePlant, '1', time: '1440');

		$this->assertEquals(['Timesheet::time.tooLong'], $this->getFails($action), 'une journée de plus de 24 heures n\'est pas refusée');
		$this->assertEquals(6.0, $this->getDay($eCultivationLarge), 'une journée trop longue laisse écrire la quantité');

		[, $eCultivationOther] = $this->createTwoSeries();

		[, , $action] = $this->postSeries($ePlant, $eCultivationOther, '1', '5');

		$this->assertTrue($action instanceof \NotExpectedAction, 'le « + » d\'une série écrit le temps sur une culture d\'une autre espèce');
		$this->assertEquals(0.0, $this->getTimeOf($eCultivationOther['plant'], $eCultivationOther), 'une culture d\'une autre espèce reçoit le temps');

		$ePlantOutside = $this->createPlant();

		[, , $action] = $this->postSpecies($ePlantOutside, '', time: '10');

		$this->assertEquals(['Timesheet::time.harvestless'], $this->getFails($action), 'un temps sans récolte du jour n\'est pas refusé');
		$this->assertEquals(0.0, $this->getTimeOf($ePlantOutside), 'un temps sans récolte du jour s\'écrit');

		[, , $action] = $this->postSpecies($ePlantOutside, '3', time: '20');

		$this->assertEquals([], $this->getFails($action), 'la saisie hors série avec son temps est refusée');
		$this->assertEquals(0.3333, $this->getTimeOf($ePlantOutside), 'le temps hors série ne va pas à sa récolte');

		[, , $action] = $this->postSpecies($ePlantOutside, '1', time: '-5');

		$this->assertEquals(['Timesheet::time.check'], $this->getFails($action), 'une durée négative n\'est pas refusée');
		$this->assertEquals(3.0, $this->getOutsideDay($ePlantOutside), 'une durée refusée laisse écrire la quantité');

		[, , $action] = $this->postSpecies($ePlantOutside, '-3', time: '5');

		$this->assertEquals(['Timesheet::time.harvestless'], $this->getFails($action), 'un temps sur un jour que la saisie vide n\'est pas refusé');
		$this->assertEquals(3.0, $this->getOutsideDay($ePlantOutside), 'un temps refusé sur un jour vidé laisse retirer la quantité');

		\structure\FeatureLib::updateFeature($this->eStructure, 'time', FALSE);

		try {

			[, , $action] = $this->postSpecies($ePlantOutside, '1', time: '5');

			$this->assertEquals(['Timesheet::time.untracked'], $this->getFails($action), 'un temps sur une structure qui ne le suit pas n\'est pas refusé');
			$this->assertEquals(3.0, $this->getOutsideDay($ePlantOutside), 'un temps refusé laisse écrire la quantité');

		} finally {
			\structure\FeatureLib::updateFeature($this->eStructure, 'time', TRUE);
		}

	}

	/**
	 * La saisie détaillée du « + » d'une espèce (décidé le 2026-12-08) : `open` avec `species=1` déplie dans le
	 * pavé les méthodes et le temps de chaque personne, au seul jour de la saisie, sans caisses ni stock. Le temps de
	 * chaque personne (`time[<user>]`, en heures) se partage entre les récoltes du jour qui reçoivent une part, une
	 * personne hors de l'équipe se refuse sans rien écrire, et les méthodes s'ajoutent à chacune de ces récoltes, celles
	 * d'une autre action se perdant.
	 */
	public function testDetail(): void {

		[$ePlant, $eCultivationSmall, $eCultivationLarge] = $this->createTwoSeries();

		$eMethod = new \work\Method(['structure' => $this->eStructure, 'action' => $this->getAction(ACTION_RECOLTE), 'name' => 'Détail '.uniqid()]);
		\work\MethodLib::create($eMethod);

		$eMethodOther = new \work\Method(['structure' => $this->eStructure, 'action' => $this->getAction(ACTION_PLANTATION), 'name' => 'Autre '.uniqid()]);
		\work\MethodLib::create($eMethodOther);

		$action = $this->executePage('planning/harvestWeek:open', [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'plant' => $ePlant['id'],
			'date' => \Clock::date(),
			'mode' => 'add',
			'species' => 1,
		], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'la saisie détaillée d\'une espèce ne s\'ouvre pas') === FALSE) {
			return;
		}

		[, $template] = $this->runView('openOutside', $action);

		$html = '';

		foreach($template->formatInstructions() as $instruction) {
			if($instruction[0] === 'qs' and $instruction[1] === '#planning-harvest-keypad [data-keypad-detail]') {
				$html .= $instruction[2][0][1][0];
			}
		}

		$detail = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);

		$this->assertTrue($detail->querySelector('[data-autocomplete-field="methods[]"]') !== NULL, 'la saisie détaillée d\'une espèce ne propose pas les méthodes de la récolte');
		$this->assertTrue($detail->querySelector('[name="time['.$this->getMember()['id'].']"]') !== NULL, 'la saisie détaillée d\'une espèce ne porte pas le temps de la personne connectée');
		$this->assertEquals(\Clock::date(), $detail->querySelector('input[name="timeDate"]')?->getAttribute('value'), 'le temps de la saisie détaillée d\'une espèce s\'écrit sur un autre jour que celui de la saisie');
		$this->assertTrue($detail->querySelector('[data-planning-crate]') === NULL, 'la saisie détaillée d\'une espèce propose des caisses, que porte le « + »');
		$this->assertTrue($detail->querySelector('[data-planning-harvest-stock]') !== NULL, 'la saisie détaillée d\'une espèce ne propose pas de stock');

		[, , $action] = $this->callPlant('doHarvestSpecies', [
			'plant' => $ePlant['id'],
			'harvestUnit' => \series\Task::KG,
			'date' => \Clock::date(),
			'open' => \Clock::date(),
			'harvestMore' => '8',
			'time' => $this->getTimeInput('0.5'),
			'methods' => [$eMethod['id'], $eMethodOther['id']],
		], 'POST');

		if($this->assertEquals([], $this->getFails($action), 'la saisie détaillée d\'une espèce est refusée') === FALSE) {
			return;
		}

		$this->assertEquals(0.125, $this->getTimeOf($ePlant, $eCultivationSmall), 'la petite série ne prend pas le quart du temps de la personne');
		$this->assertEquals(0.375, $this->getTimeOf($ePlant, $eCultivationLarge), 'la grande série ne prend pas les trois quarts du temps de la personne');

		$methods = \series\Task::model()
			->select('methods')
			->whereStructure($this->eStructure)
			->whereCultivation('IN', [$eCultivationSmall['id'], $eCultivationLarge['id']])
			->getColumn('methods');

		$this->assertEquals([[$eMethod['id']], [$eMethod['id']]], array_map(fn($list) => array_map(intval(...), $list), $methods), 'les méthodes ne vont pas, seules celles de la récolte, à chaque récolte qui reçoit une part');

		[, , $action] = $this->callPlant('doHarvestSpecies', [
			'plant' => $ePlant['id'],
			'harvestUnit' => \series\Task::KG,
			'date' => \Clock::date(),
			'open' => \Clock::date(),
			'harvestMore' => '',
			'time' => [0 => '1'],
		], 'POST');

		$this->assertEquals(['Timesheet::user.check'], $this->getFails($action), 'le temps d\'une personne hors de l\'équipe n\'est pas refusé');
		$this->assertEquals(0.5, round($this->getTimeOf($ePlant, $eCultivationSmall) + $this->getTimeOf($ePlant, $eCultivationLarge), 4), 'le temps d\'une personne refusée s\'écrit');

	}

	/**
	 * Les séries d'une espèce en cases à cocher dans sa saisie détaillée (retour 87) : toutes cochées à l'ouverture, une
	 * saisie réduite à une série ne donne qu'à elle, l'autre garde sa part, et une série qui ne reçoit pas se refuse sans
	 * rien écrire.
	 */
	public function testDetailSeries(): void {

		[$ePlant, $eCultivationSmall, $eCultivationLarge] = $this->createTwoSeries();

		// Une première récolte du jour fait recevoir les deux séries
		$this->postSpecies($ePlant, '4');

		$action = $this->executePage('planning/harvestWeek:open', [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'plant' => $ePlant['id'],
			'date' => \Clock::date(),
			'mode' => 'add',
			'species' => 1,
			'harvestUnit' => \series\Task::KG,
		], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'la saisie détaillée d\'une espèce ne s\'ouvre pas') === FALSE) {
			return;
		}

		[, $template] = $this->runView('openOutside', $action);

		$html = '';

		foreach($template->formatInstructions() as $instruction) {
			if($instruction[0] === 'qs' and $instruction[1] === '#planning-harvest-keypad [data-keypad-detail]') {
				$html .= $instruction[2][0][1][0];
			}
		}

		$detail = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);

		$checked = array_map(fn($input) => (int)$input->getAttribute('value'), iterator_to_array($detail->querySelectorAll('input[name="cultivations[]"][checked]')));
		sort($checked);

		$expected = [$eCultivationSmall['id'], $eCultivationLarge['id']];
		sort($expected);

		$this->assertEquals($expected, $checked, 'les séries de l\'espèce ne sont pas toutes proposées et cochées');

		$small = $this->getDay($eCultivationSmall);

		[, , $action] = $this->postSpecies($ePlant, '6', input: ['cultivations' => [(string)$eCultivationLarge['id']]]);

		if($this->assertEquals([], $this->getFails($action), 'une saisie réduite à une série est refusée') === FALSE) {
			return;
		}

		$this->assertEquals($small, $this->getDay($eCultivationSmall), 'la série décochée reçoit une part');
		$this->assertEquals(10.0, round($this->getDay($eCultivationSmall) + $this->getDay($eCultivationLarge), 1), 'la série cochée ne reçoit pas les 6 kg');

		// Une série d'une autre espèce de la structure ne reçoit pas cette saisie
		[, $eCultivationOther] = $this->createTwoSeries();

		[, , $action] = $this->postSpecies($ePlant, '3', input: ['cultivations' => [(string)$eCultivationOther['id']]]);

		$this->assertTrue($action instanceof \NotExpectedAction, 'une série qui ne reçoit pas est acceptée');

		$this->assertEquals(10.0, round($this->getDay($eCultivationSmall) + $this->getDay($eCultivationLarge), 1), 'une série refusée écrit quand même');

	}

	/**
	 * Les caisses du « + » d'une espèce (retour 23) : seulement en kilos, comme celles d'une série, sur la ligne de
	 * l'espèce et sur celle d'une série du détail. Deux caisses de 5 kg se convertissent en 10 kg avant le partage,
	 * le poids posté s'écrit sur l'espèce, et une caisse sur une série du détail lui donne 5 kg à elle seule.
	 */
	public function testCrate(): void {

		[$ePlant, $eCultivationSmall, $eCultivationLarge] = $this->createTwoSeries();

		$this->postSpecies($ePlant, '1');
		$this->postSpecies($ePlant, '1', \series\Task::BUNCH);

		[$document] = $this->render(quick: TRUE);

		$openers = iterator_to_array($document->querySelectorAll('#planning-harvest-plant-'.$ePlant['id'].' [data-keypad-url]'));
		$crates = array_map(fn($opener) => [json_decode($opener->getAttribute('data-keypad-units'), TRUE) |> array_key_first(...), $opener->hasAttribute('data-keypad-crate')], $openers);

		$this->assertTrue(in_array([\series\Task::KG, TRUE], $crates, TRUE), 'le « + » d\'une espèce en kilos ne propose pas les caisses');
		$this->assertFalse(in_array([\series\Task::BUNCH, TRUE], $crates, TRUE), 'le « + » d\'une espèce en bottes propose les caisses');
		$this->assertTrue(count(array_filter($openers, fn($opener) => $opener->getAttribute('data-keypad-url') === '/planning/harvestWeek:doHarvestSeries' and $opener->hasAttribute('data-keypad-crate'))) > 0, 'le « + » d\'une série du détail ne propose pas les caisses');

		[, , $action] = $this->postSpecies($ePlant, '2', input: ['crate' => '1', 'crateWeight' => '5']);

		if($this->assertEquals([], $this->getFails($action), 'la saisie en caisses d\'une espèce est refusée') === FALSE) {
			return;
		}

		// Le jour entier se répartit de nouveau, 1 kg puis 10 kg : 11 kg au pas de 0,1, 2,7 et 8,3 kg
		$this->assertEquals([2.7, 8.3], [round($this->getDay($eCultivationSmall), 1), round($this->getDay($eCultivationLarge), 1)], 'deux caisses de 5 kg ne donnent pas 10 kg de plus, partagés');
		$this->assertEquals(5.0, \plant\PlantLib::getById($ePlant['id'])['crateWeight'], 'le poids d\'une caisse ne s\'écrit pas sur l\'espèce');

		[, , $action] = $this->postSeries($ePlant, $eCultivationSmall, '1', input: ['crate' => '1', 'crateWeight' => '5']);

		$this->assertEquals([], $this->getFails($action), 'la saisie en caisses d\'une série du détail est refusée');
		$this->assertEquals([7.7, 8.3], [round($this->getDay($eCultivationSmall), 1), round($this->getDay($eCultivationLarge), 1)], 'une caisse sur une série du détail ne donne pas 5 kg à elle seule');

	}

	/**
	 * Le stock du pavé d'une espèce (retour 27) : la sonde est l'espèce sans culture, dans l'unité de la ligne. Un ajout
	 * partagé entre deux séries va une fois, entier, au stock choisi, et l'étoile le retient ; un retrait par le « + »
	 * le baisse d'autant ; une espèce sans série y verse sa récolte hors série. Le stock d'une autre structure se
	 * refuse sans rien écrire.
	 */
	public function testStock(): void {

		[$ePlant, $eCultivationSmall, $eCultivationLarge] = $this->createTwoSeries();

		$eProduct = $this->createProduct('Stock de l\'espèce', $this->getUnit(\series\Task::KG), 0.0, ePlant: $ePlant);
		$stock = fn(\product\Product $eProduct) => \product\ProductLib::getById($eProduct['id'])['stock'];

		[, , $action] = $this->postSpecies($ePlant, '8', input: ['stock' => (string)$eProduct['id'], 'stockRemember' => '1']);

		if($this->assertEquals([], $this->getFails($action), 'la saisie d\'une espèce avec un stock est refusée') === FALSE) {
			return;
		}

		$this->assertEquals(2.0 + 6.0, $this->getDay($eCultivationSmall) + $this->getDay($eCultivationLarge), 'la saisie ne se partage pas entre les deux séries');
		$this->assertEquals(8.0, $stock($eProduct), 'le stock ne reçoit pas la saisie entière, une fois');

		[, , $action] = $this->postSpecies($ePlant, '-2');

		$this->assertEquals([], $this->getFails($action), 'un retrait par le « + » est refusé');
		$this->assertEquals(6.0, $stock($eProduct), 'un retrait sans champ ne baisse pas le stock retenu par l\'étoile');

		$eProductOther = $this->createProductOther($ePlant);

		[, , $action] = $this->postSpecies($ePlant, '4', input: ['stock' => (string)$eProductOther['id']]);

		$this->assertEquals(['Task::stock.check'], $this->getFails($action), 'le stock d\'une autre structure n\'est pas refusé');
		$this->assertEquals(6.0, $this->getDay($eCultivationSmall) + $this->getDay($eCultivationLarge), 'une saisie refusée pour son stock écrit la récolte');
		$this->assertEquals(10.0, $stock($eProductOther), 'le stock d\'une autre structure bouge');

		$ePlantAlone = $this->createPlant();
		$eProductAlone = $this->createProduct('Stock hors série', $this->getUnit(\series\Task::KG), 0.0, ePlant: $ePlantAlone);

		[, , $action] = $this->postSpecies($ePlantAlone, '3', input: ['stock' => (string)$eProductAlone['id']]);

		$this->assertEquals([], $this->getFails($action), 'la saisie hors série d\'une espèce avec un stock est refusée');
		$this->assertEquals(3.0, $stock($eProductAlone), 'le hors série ne verse pas au stock choisi');

	}

	/**
	 * Une espèce et deux séries attendues dans la semaine, de 100 et 300 m², sans rendement attendu.
	 *
	 * @return array [l'espèce, la petite culture, la grande culture]
	 */
	protected function createTwoSeries(): array {

		$ePlant = $this->createPlant();

		$cultivations = [];

		foreach([100, 300] as $area) {

			$eSeries = $this->createSeries('Série '.$area.' '.uniqid());

			// La surface visée se pose sur la série du décor, que `createSeries()` crée à 100 m².
			$eSeries['areaTarget'] = $area;
			\series\SeriesLib::update($eSeries, ['areaTarget']);

			$eCultivation = $this->createCultivation($eSeries, $ePlant);
			$eCultivation['harvestWeeksExpected'] = NULL;

			\series\CultivationLib::addHarvestWeekExpected($eCultivation, \Clock::week());

			$cultivations[] = $eCultivation;

		}

		return [$ePlant, ...$cultivations];

	}

	protected function postSpecies(\plant\Plant $ePlant, string $more, string $unit = \series\Task::KG, ?string $time = NULL, array $input = []): array {

		return $this->callPlant('doHarvestSpecies', [
			'plant' => $ePlant['id'],
			'harvestUnit' => $unit,
			'date' => \Clock::date(),
			'open' => \Clock::date(),
			'harvestMore' => $more,
		] + ($time === NULL ? [] : ['time' => $time]) + $input, 'POST');

	}

	protected function postSeries(\plant\Plant $ePlant, \series\Cultivation $eCultivation, string $more, ?string $time = NULL, array $input = []): array {

		return $this->callPlant('doHarvestSeries', [
			'plant' => $ePlant['id'],
			'cultivation' => $eCultivation['id'],
			'harvestUnit' => \series\Task::KG,
			'date' => \Clock::date(),
			'open' => \Clock::date(),
			'harvestMore' => $more,
			'detail' => $ePlant['id'],
		] + ($time === NULL ? [] : ['time' => $time]) + $input, 'POST');

	}

	/**
	 * Le temps du jour de la personne connectée sur une culture, ou sur le hors série d'une espèce, en heures.
	 */
	protected function getTimeOf(\plant\Plant $ePlant, \series\Cultivation $eCultivation = new \series\Cultivation()): float {

		\series\Timesheet::model()
			->whereStructure($this->eStructure)
			->whereUser(\user\ConnectionLib::getOnline())
			->whereDate(\Clock::date())
			->wherePlant($ePlant);

		if($eCultivation->empty()) {
			\series\Timesheet::model()->whereCultivation(NULL);
		} else {
			\series\Timesheet::model()->whereCultivation($eCultivation);
		}

		return round((float)(\series\Timesheet::model()
			->select(['total' => new \Sql('SUM(time)', 'float')])
			->get()['total'] ?? 0.0), 4);

	}

	protected function postRelease(\plant\Plant $ePlant, \series\Cultivation $eCultivation): array {

		return $this->callPlant('doHarvestRelease', [
			'plant' => $ePlant['id'],
			'cultivation' => $eCultivation['id'],
			'harvestUnit' => \series\Task::KG,
			'date' => \Clock::date(),
			'open' => \Clock::date(),
			'detail' => $ePlant['id'],
		], 'POST');

	}

	/**
	 * Une route d'écriture de l'écran par espèce, rendue par sa vue commune (`doHarvestPlant`).
	 */
	protected function callPlant(string $route, array $input, string $method): array {

		$action = $this->executePage('planning/harvestWeek:'.$route, $input + [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
		], $method);

		if(($action instanceof \ViewAction) === FALSE) {
			return [NULL, [], $action];
		}

		[$data, $template] = $this->runView('doHarvestPlant', $action);

		return [$data, $template->formatInstructions(), $action];

	}

	/**
	 * Les sélecteurs dont le `outerHtml` ou le `insertAdjacentHtml` porte plus d'un nœud racine, ou dont le `outerHtml`
	 * pose une partie de tableau, que `renderOuter()` analyse hors d'un tableau et perd : `lime.js` refuse les deux par
	 * une exception, et la page reste telle quelle alors que la saisie est écrite.
	 */
	protected function getHtmlWithSeveralRoots(array $instructions): array {

		$selectors = [];

		foreach($instructions as $instruction) {

			if($instruction[0] !== 'qs') {
				continue;
			}

			foreach($instruction[2] as [$method, $arguments]) {

				if($method === 'outerHtml') {
					$html = $arguments[0];
				} else if($method === 'insertAdjacentHtml') {
					$html = $arguments[1];
				} else {
					continue;
				}

				if($html === '') {
					continue;
				}

				if($method === 'outerHtml' and preg_match('/^\s*<(tbody|thead|tr|td|th)[\s>]/i', $html) === 1) {
					$selectors[] = $instruction[1];
					continue;
				}

				$document = new \DOMDocument();
				@$document->loadHTML('<?xml encoding="utf-8"?><table>'.$html.'</table>');

				$roots = 0;

				foreach($document->getElementsByTagName('table')->item(0)->childNodes as $node) {
					if($node instanceof \DOMElement) {
						$roots++;
					}
				}

				if($roots !== 1) {
					$selectors[] = $instruction[1];
				}

			}

		}

		return $selectors;

	}

	/**
	 * La récolte hors série du jour d'une espèce, en kilos.
	 */
	protected function getOutsideDay(\plant\Plant $ePlant): float {

		$tasks = \series\Task::model()
			->whereStructure($this->eStructure)
			->wherePlant($ePlant)
			->whereCultivation(NULL)
			->getColumn('id');

		if($tasks === []) {
			return 0.0;
		}

		return (float)(\series\Harvest::model()
			->select(['total' => new \Sql('SUM(quantity)', 'float')])
			->whereStructure($this->eStructure)
			->whereTask('IN', $tasks)
			->whereDate(\Clock::date())
			->get()['total'] ?? 0.0);

	}

	/**
	 * Le pavé d'une espèce propose toutes les unités et s'ouvre sur celle de la plupart de ses séries qui reçoivent, à
	 * égalité sur celle de la culture créée la première (décidé le 2026-12-08).
	 */
	public function testPlantUnitsMajority(): void {

		$units = fn(array $rows) => new \ReflectionMethod(HarvestPlantUi::class, 'getPlantUnits')->invoke(NULL, $rows);
		// Une ligne, ses séries qui reçoivent et l'unité de chacune, la sienne par défaut
		$row = fn(string $unit, array $receiving, array $units = []) => [
			'unit' => $unit,
			'receiving' => array_fill_keys($receiving, 1.0),
			'cCultivation' => array_map(fn($cultivation) => ['harvestUnitWeek' => $units[$cultivation] ?? $unit], array_combine($receiving, $receiving)),
		];

		$this->assertEquals([\series\Task::BUNCH, \series\Task::KG, \series\Task::UNIT], $units([$row(\series\Task::KG, [5]), $row(\series\Task::BUNCH, [7, 9])]), 'le pavé ne s\'ouvre pas sur l\'unité de la plupart des séries');
		$this->assertEquals([\series\Task::BUNCH, \series\Task::KG, \series\Task::UNIT], $units([$row(\series\Task::KG, [7]), $row(\series\Task::BUNCH, [3])]), 'à égalité, le pavé ne s\'ouvre pas sur l\'unité de la culture créée la première');
		$this->assertEquals([\series\Task::KG, \series\Task::BUNCH, \series\Task::UNIT], $units([$row(\series\Task::KG, [7]), $row(\series\Task::BUNCH, [])]), 'une espèce en kg ne propose pas toutes les unités au pavé');
		$this->assertEquals([\series\Task::BUNCH, \series\Task::KG, \series\Task::UNIT], $units([
			$row(\series\Task::KG, [5]),
			$row(\series\Task::BUNCH, [7, 9]),
			$row(\series\Task::UNIT, [5, 7, 9], [5 => \series\Task::KG, 7 => \series\Task::BUNCH, 9 => \series\Task::BUNCH]),
		]), 'les séries qu\'une autre unité prête à une ligne comptent pour sa majorité');
		$this->assertEquals(HarvestKeypadUi::getUnits([\series\Task::UNIT]), $units([$row(\series\Task::UNIT, [])]), 'sans série qui reçoit, le pavé ne propose pas toutes les unités');

	}

	/**
	 * La récolte du jour d'une culture, en kilos ou dans `$unit`.
	 */
	protected function getDay(\series\Cultivation $eCultivation, string $unit = \series\Task::KG): float {

		return (float)(\series\Harvest::model()
			->select(['total' => new \Sql('SUM(quantity)', 'float')])
			->whereStructure($this->eStructure)
			->whereCultivation($eCultivation)
			->whereDate(\Clock::date())
			->whereUnit($unit)
			->get()['total'] ?? 0.0);

	}

}
?>
