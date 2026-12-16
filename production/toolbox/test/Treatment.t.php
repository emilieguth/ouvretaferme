<?php
namespace toolbox;

/**
 * Le carnet de traitement (lot L4' de production-finir, planche pf-l4-v3) : chaque traitement est
 * rangé par année civile et par mois avec la quantité que sa dose donne sur la surface de sa série,
 * dans l'unité de sa dose, et le matériel noté sur les traitements sans produit est proposé à la reprise tant que
 * la question n'a pas reçu « Non ». Le matériel qui devient un produit passe dans les produits des
 * interventions qui le portaient.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). Les matériels se créent sur une
 * structure qui porte l'action de traitement.
 *
 * Lancement : dev/test package=toolbox file=Treatment
 */
class TreatmentTest extends \Test {

	/**
	 * La structure, sa base connectée : ses espèces, ses actions et son matériel y vivent. La migration
	 * de la dev l'a déjà mise à jour, et une migration ne jouerait pas dans la transaction du cas.
	 */
	private static function connect(\structure\Structure $eStructure): \structure\Structure {

		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		return $eStructure;

	}

	// La transaction se pose sur un modèle de travail : la base de F1 doit être connectée avant le premier cas
	public function init(): void {

		\structure\StructureLib::connectDatabase(\structure\StructureLib::getById(\structure\FixtureLib::F1), migrate: TRUE);

	}

	public function setUp(): void {
		\work\Tool::model()->beginTransaction();
	}

	public function tearDown(): void {
		\work\Tool::model()->rollBack();
	}

	private static function getProduct(int $id, float $dose): \work\Tool {

		return new \work\Tool([
			'id' => $id,
			'name' => 'Produit '.$id,
			'routineName' => 'phyto',
			'routineValue' => ['amm' => NULL, 'dose' => $dose, 'unit' => 'kg/ha', 'water' => NULL, 'functions' => [], 'formulation' => NULL, 'organic' => FALSE, 'readyToUse' => FALSE]
		]);

	}

	private static function getTask(int $id, array $products, ?int $area, ?array $treatment = NULL, ?string $doneDate = '2026-05-12', array $tools = [], ?int $areaTarget = NULL): \series\Task {

		return new \series\Task([
			'id' => $id,
			'tools' => $tools,
			'products' => $products,
			'treatment' => $treatment,
			'doneDate' => $doneDate,
			'doneWeek' => '2026-W20',
			'treatmentStart' => NULL,
			'treatmentStop' => NULL,
			'treatmentReentry' => NULL,
			'treatmentBbch' => NULL,
			'series' => ($area === NULL and $areaTarget === NULL) ? new \series\Series() : new \series\Series(['id' => $id, 'area' => $area, 'areaTarget' => $areaTarget])
		]);

	}

	public function testFill(): void {

		$cToolPhyto = new \Collection([
			10 => self::getProduct(10, 2.5),
			11 => self::getProduct(11, 1.0),
			12 => self::getProduct(12, 4.0),
		]);

		$cTask = new \Collection([
			1 => self::getTask(1, [10], 2000, tools: [99]),
			2 => self::getTask(2, [10], 400, ['dose' => 5.0, 'unit' => 'kg/ha', 'water' => NULL], doneDate: NULL),
			3 => self::getTask(3, [11], NULL),
			4 => self::getTask(4, [], 1000, doneDate: NULL, tools: [99]),
			5 => self::getTask(5, [10], 1000, ['dose' => 3.0, 'unit' => 'L/ha', 'water' => NULL]),
			6 => self::getTask(6, [10], NULL, ['dose' => 5.0, 'unit' => 'kg/ha', 'water' => NULL], areaTarget: 300),
		]);

		$fill = TreatmentLib::fill($cTask, $cToolPhyto);

		$this->assertEquals(10, $cTask[1]['eToolPhyto']['id']);
		$this->assertEquals([NULL, 'kg/ha'], [$cTask[1]['quantity'], $cTask[1]['unit']], 'sans dose, pas de quantité : celle du produit ne s\'emprunte pas');
		$this->assertEquals(0.2, $cTask[2]['quantity'], 'surface × dose de l\'intervention');
		$this->assertEquals([0.3, 'L/ha'], [$cTask[5]['quantity'], $cTask[5]['unit']], 'dans l\'unité de l\'intervention');
		$this->assertEquals(NULL, $cTask[3]['quantity'], 'hors série, pas de surface donc pas de quantité');
		$this->assertEquals(NULL, $cTask[3]['area']);
		$this->assertEquals([300.0, TRUE, 0.15], [$cTask[6]['area'], $cTask[6]['areaPlanned'], $cTask[6]['quantity']], 'série pas encore placée : sa surface prévue, pour un ordre de grandeur');
		$this->assertFalse($cTask[2]['areaPlanned']);

		$this->assertEquals([4], $fill['cTaskWithout']->getIds(), 'du matériel seul ne fait pas un produit');

	}

	/**
	 * La part traitée réduit la surface de la série, et la quantité avec elle. Hors série, la surface est
	 * celle que l'intervention porte. Le CSV donne la surface traitée au centième de m².
	 */
	public function testFillPart(): void {

		$cToolPhyto = new \Collection([
			10 => self::getProduct(10, 2.0),
		]);

		$cTask = new \Collection([
			1 => self::getTask(1, [10], 1000, ['dose' => 2.0, 'unit' => 'kg/ha', 'water' => NULL, 'part' => 25, 'area' => NULL]),
			2 => self::getTask(2, [10], 1000, ['dose' => 2.0, 'unit' => 'kg/ha', 'water' => NULL]),
			3 => self::getTask(3, [10], NULL, ['dose' => 2.0, 'unit' => 'kg/ha', 'water' => NULL, 'part' => NULL, 'area' => 150.5]),
			4 => self::getTask(4, [10], 333, ['dose' => 2.0, 'unit' => 'kg/ha', 'water' => NULL, 'part' => 50, 'area' => NULL]),
		]);

		TreatmentLib::fill($cTask, $cToolPhyto);

		$this->assertEquals([25.0, 1000, 250.0, TRUE, 0.05], [$cTask[1]['part'], $cTask[1]['areaSeries'], $cTask[1]['area'], $cTask[1]['areaPartial'], $cTask[1]['quantity']], 'le quart de la série');
		$this->assertEquals([100.0, 1000.0, FALSE], [$cTask[2]['part'], $cTask[2]['area'], $cTask[2]['areaPartial']], 'un traitement saisi sans part vaut pour la série entière');
		$this->assertEquals([150.5, FALSE, 0.0301], [$cTask[3]['area'], $cTask[3]['areaPartial'], $cTask[3]['quantity']], 'hors série, la surface saisie');

		foreach($cTask as $eTask) {
			self::prepareExport($eTask);
		}

		$export = array_column(new TreatmentUi()->getExport(new \structure\Structure(['siret' => NULL]), $cTask), NULL, 22);

		$this->assertEquals(['250', 'm2'], [$export['Espèce 1'][16], $export['Espèce 1'][17]], 'le quart de la série, en m²');
		$this->assertEquals('166.5', $export['Espèce 4'][16], 'la surface garde ses décimales, au point');
		$this->assertEquals('150.5', $export[''][16], 'hors série, la surface saisie');

	}

	/**
	 * Le filtre « Produit à renseigner » : les mois ne rangent que les traitements sans produit, et
	 * les deux comptes des chiffres restent ceux de l'année.
	 */
	public function testFillWithout(): void {

		$cToolPhyto = new \Collection([
			10 => self::getProduct(10, 2.5),
		]);

		$cTask = new \Collection([
			1 => self::getTask(1, [10], 1000, ['dose' => 2.5, 'unit' => 'kg/ha', 'water' => NULL]),
			2 => self::getTask(2, [], 1000, doneDate: '2026-04-02'),
			3 => self::getTask(3, [], NULL),
		]);

		$fill = TreatmentLib::fill($cTask, $cToolPhyto, without: TRUE);

		$this->assertEquals(['2026-05', '2026-04'], array_keys($fill['tasksByMonth']));
		$this->assertEquals([3], $fill['tasksByMonth']['2026-05']->getIds(), 'le traitement avec produit du même mois ne se range pas');
		$this->assertEquals([2, 3], $fill['cTaskWithout']->getIds());
		$this->assertEquals(0.25, $cTask[1]['quantity'], 'un traitement écarté des mois garde sa quantité');

		$fill = TreatmentLib::fill($cTask, $cToolPhyto);

		$this->assertEquals([1, 3], $fill['tasksByMonth']['2026-05']->getIds(), 'sans le filtre, tous les traitements');

	}

	public function testFillByMonth(): void {

		$eTaskWeek = self::getTask(2, [], NULL, doneDate: NULL);
		$eTaskWeek['doneWeek'] = '2026-W01';

		$eTaskDay = self::getTask(1, [], NULL, doneDate: '2025-12-30');
		$eTaskDay['doneWeek'] = '2026-W01';

		$cTask = new \Collection([
			3 => self::getTask(3, [], NULL),
			2 => $eTaskWeek,
			1 => $eTaskDay,
		]);

		$tasksByMonth = TreatmentLib::fill($cTask, new \Collection())['tasksByMonth'];

		$this->assertEquals(['2026-05', '2026-01', '2025-12'], array_keys($tasksByMonth), 'du plus récent au plus ancien');
		$this->assertEquals([1], $tasksByMonth['2025-12']->getIds(), 'un jour exact dans son mois');
		$this->assertEquals([2], $tasksByMonth['2026-01']->getIds(), 'une semaine dans le mois de son jeudi, le 1er janvier, et non de son lundi, le 29 décembre, qui est de l\'année d\'avant');

	}

	/**
	 * Le registre en PDF : du plus ancien au plus récent, comme il se lit. `getTasks()` rend le carnet
	 * dans l'ordre inverse, par semaine puis par jour, un traitement sans jour après les jours de sa
	 * semaine : le registre le porte donc avant eux, dans le mois de son jeudi (2026-W20, le 14 mai).
	 */
	public function testRegister(): void {

		$cTask = new \Collection([
			3 => self::getTask(3, [], NULL, doneDate: '2026-09-02'),
			1 => self::getTask(1, [], NULL, doneDate: '2026-05-12'),
			4 => self::getTask(4, [], NULL, doneDate: '2026-05-11'),
			2 => self::getTask(2, [], NULL, doneDate: NULL),
		]);

		$tasksByMonth = TreatmentLib::getRegister($cTask);

		$this->assertEquals(['2026-05', '2026-09'], array_keys($tasksByMonth), 'du plus ancien au plus récent');
		$this->assertEquals([2, 4, 1], $tasksByMonth['2026-05']->getIds(), 'un traitement noté à la semaine entre au registre, avant les jours de sa semaine');
		$this->assertEquals([3], $tasksByMonth['2026-09']->getIds());

	}

	/**
	 * Ce que `fillExport()` pose et que `getExport()` lit, sur un traitement monté à la main : aucun lieu tracé, aucune conduite
	 * connue, ni matériel ni description.
	 */
	private static function prepareExport(\series\Task $eTask): void {

		$eTask['plant'] = new \plant\Plant();
		$eTask['description'] = NULL;
		$eTask['cTool'] = new \Collection();
		$eTask['point'] = NULL;
		$eTask['organic'] = NULL;
		$eTask['cPlantCrop'] = new \Collection();

		if($eTask['series']->notEmpty()) {
			$eTask['series']['name'] = 'Série '.$eTask['id'];
			$eTask['cPlantCrop'] = new \Collection([new \plant\Plant(['id' => $eTask['id'], 'name' => 'Espèce '.$eTask['id']])]);
		}

	}

	/**
	 * Le CSV du registre (notice du ministère, partie A) : les colonnes standard, une date JJ/MM/AAAA, des nombres au point, des
	 * unités en colonnes. Une date ou un lieu qui manque laisse sa cellule vide et se signale en tête du commentaire. La surface
	 * d'une série pas encore placée reste vide : un tableur ne montrerait pas qu'elle n'est qu'un ordre de grandeur.
	 */
	public function testExport(): void {

		$eToolPhyto = self::getProduct(10, 2.0);
		$eToolPhyto['routineValue'] = ['amm' => '2100030', 'water' => 200] + $eToolPhyto['routineValue'];

		$cTask = new \Collection([
			2 => self::getTask(2, [10], NULL, ['dose' => 2.5, 'unit' => 'L/ha', 'water' => NULL], doneDate: NULL, areaTarget: 500),
			1 => self::getTask(1, [10], 1000, ['dose' => 0.12345, 'unit' => 'kg/ha', 'water' => 300]),
			3 => self::getTask(3, [], NULL),
			4 => self::getTask(4, [11], NULL, ['dose' => NULL, 'unit' => 'kg/ha', 'water' => NULL]),
		]);

		foreach($cTask as $eTask) {
			self::prepareExport($eTask);
		}

		$cTask[3]['cPlantCrop'] = new \Collection([new \plant\Plant(['id' => 5, 'name' => 'Tomate'])]);
		$cTask[2]['cPlantCrop'] = new \Collection([new \plant\Plant(['id' => 6, 'name' => 'Poireau'])]);
		$cTask[1]['cPlantCrop'] = new \Collection([new \plant\Plant(['id' => 7, 'name' => 'Laitue']), new \plant\Plant(['id' => 8, 'name' => 'Chicorée'])]);
		$cTask[1]['description'] = 'Contre le mildiou';
		$cTask[1]['cTool'] = new \Collection([new \work\Tool(['id' => 99, 'name' => 'Pulvérisateur'])]);
		$cTask[1]['point'] = [45.663702, 3.113961];
		$cTask[1]['organic'] = TRUE;
		$cTask[2]['description'] = 'Pucerons';
		$cTask[2]['organic'] = FALSE;

		TreatmentLib::fill($cTask, new \Collection([10 => $eToolPhyto, 11 => self::getProduct(11, 1.0)]));

		$eStructure = new \structure\Structure(['siret' => '12345678901234']);

		$header = new TreatmentUi()->getExportHeader();
		$export = new TreatmentUi()->getExport($eStructure, $cTask);

		$this->assertEquals(26, count($header), 'les 26 colonnes de la partie A');
		$this->assertEquals(['idTraitement', 'siretApplicateur', 'dateIntervention', 'coordonneesGps', 'modeDeConduite', 'commentaire'], [$header[0], $header[2], $header[6], $header[21], $header[24], $header[25]]);

		foreach($export as $line) {
			$this->assertEquals(count($header), count($line), 'chaque ligne porte autant de cellules que l\'en-tête');
		}

		$this->assertEquals(['', 'Tomate', 'Laitue / Chicorée', 'Poireau'], array_column($export, 22), 'tous les traitements, avec ou sans jour, dans l\'ordre inverse du carnet ; les espèces, jamais le nom de la série');

		$this->assertEquals([
			'1', '1', '12345678901234', '', 'Produit 10', '2100030', '12/05/2026', '', '', '',
			'0.1235', 'kg/ha', '300', 'L/ha', '', 'Pulvérisateur', '1000', 'm2', '', '', '',
			'45.66370 ; 3.11396', 'Laitue / Chicorée', '', 'Oui', 'Contre le mildiou'
		], $export[2], 'dose à quatre décimales au point, date JJ/MM/AAAA, GPS latitude d\'abord');

		$this->assertEquals(['', '2.5', 'L/ha', NULL, '', NULL, '', '', 'Non'], [$export[3][6], $export[3][10], $export[3][11], $export[3][12], $export[3][13], $export[3][16], $export[3][17], $export[3][21], $export[3][24]], 'sans jour ni lieu, les cellules restent vides ; surface prévue, pas de surface ; sans bouillie, pas d\'unité');
		$this->assertEquals('Date à compléter, semaine 20. Lieu à dessiner. Pucerons', $export[3][25], 'les signalements en tête du commentaire');

		$this->assertEquals(['', '', NULL, '', ''], [$export[1][4], $export[1][5], $export[1][10], $export[1][11], $export[1][24]], 'sans produit ni conduite connue : ni nom, ni AMM, ni dose, ni mode de conduite');
		$this->assertEquals('Lieu à dessiner. Produit à compléter.', $export[1][25], 'sans produit, le produit se signale, pas l\'AMM');

		$this->assertEquals(['Produit 11', '', ''], [$export[0][4], $export[0][5], $export[0][22]], 'un produit sans AMM, un traitement hors série sans espèce');
		$this->assertEquals('Lieu à dessiner. Culture à compléter. AMM à compléter.', $export[0][25], 'la culture et l\'AMM manquantes se signalent comme le reste');

		$eStructure['siret'] = NULL;
		$this->assertEquals('', new TreatmentUi()->getExport($eStructure, $cTask)[0][2], 'sans SIRET, la colonne reste vide et l\'export sort');

	}

	/**
	 * Une latitude sud ou une longitude ouest porte un signe moins, que la protection des tableurs contre les formules
	 * (`\util\CsvLib::neutralizeFormulas()`) laisse passer : un point GPS n'est fait que de nombres.
	 */
	public function testExportSouth(): void {

		$cTask = new \Collection([1 => self::getTask(1, [], 1000)]);
		self::prepareExport($cTask[1]);
		$cTask[1]['point'] = [-21.115141, 55.536384];

		TreatmentLib::fill($cTask, new \Collection());

		$line = new TreatmentUi()->getExport(new \structure\Structure(['siret' => NULL]), $cTask)[0];

		$this->assertEquals('-21.11514 ; 55.53638', $line[21]);
		$this->assertEquals('-21.11514 ; 55.53638', \util\CsvLib::neutralizeFormulas($line)[21], 'des nombres ne prennent pas l\'apostrophe des formules');

		$cTask[1]['point'] = [45.663702, -1.113961];
		$this->assertEquals('45.66370 ; -1.11396', \util\CsvLib::neutralizeFormulas(new TreatmentUi()->getExport(new \structure\Structure(['siret' => NULL]), $cTask)[0])[21], 'une longitude ouest non plus');

	}

	private static function getPlace(int $plotId, bool $zoneFill, int $zoneId): \series\Place {

		return new \series\Place([
			'plot' => new \map\Plot(['id' => $plotId, 'zoneFill' => $zoneFill]),
			'zone' => new \map\Zone(['id' => $zoneId]),
		]);

	}

	/**
	 * Le point d'un traitement : le centre du premier jardin tracé, sinon de la première parcelle tracée, en
	 * [latitude, longitude]. Les contours se lisent en [longitude, latitude], anneau refermé.
	 */
	public function testPoint(): void {

		$square = fn(float $lng, float $lat) => [[$lng, $lat], [$lng + 0.2, $lat], [$lng + 0.2, $lat + 0.2], [$lng, $lat + 0.2], [$lng, $lat]];

		$cPlot = new \Collection([
			1 => new \map\Plot(['id' => 1, 'coordinates' => NULL]),
			2 => new \map\Plot(['id' => 2, 'coordinates' => $square(3.0, 45.0)]),
			3 => new \map\Plot(['id' => 3, 'coordinates' => $square(5.0, 47.0)]),
		]);

		$cZone = new \Collection([
			10 => new \map\Zone(['id' => 10, 'coordinates' => $square(1.0, 43.0)]),
			11 => new \map\Zone(['id' => 11, 'coordinates' => NULL]),
		]);

		$this->assertEquals([45.1, 3.1], array_map(fn($value) => round($value, 6), TreatmentLib::getPoint([self::getPlace(2, FALSE, 10)], $cPlot, $cZone)), 'le jardin tracé, latitude d\'abord');
		$this->assertEquals([43.1, 1.1], array_map(fn($value) => round($value, 6), TreatmentLib::getPoint([self::getPlace(1, FALSE, 10)], $cPlot, $cZone)), 'jardin non tracé : sa parcelle');
		$this->assertEquals([43.1, 1.1], array_map(fn($value) => round($value, 6), TreatmentLib::getPoint([self::getPlace(3, TRUE, 10)], $cPlot, $cZone)), 'un jardin qui couvre sa parcelle : la parcelle');
		$this->assertEquals([45.1, 3.1], array_map(fn($value) => round($value, 6), TreatmentLib::getPoint([self::getPlace(1, FALSE, 10), self::getPlace(2, FALSE, 11)], $cPlot, $cZone)), 'un jardin tracé plus loin passe avant la parcelle du premier lieu');
		$this->assertEquals(NULL, TreatmentLib::getPoint([self::getPlace(1, FALSE, 11)], $cPlot, $cZone), 'rien de tracé : pas de point');
		$this->assertEquals(NULL, TreatmentLib::getPoint([], $cPlot, $cZone), 'sans lieu : pas de point');

	}

	private static function getPlant(array $usages): \plant\Plant {

		return new \plant\Plant([
			'id' => 1,
			'usageVegetable' => in_array('usageVegetable', $usages, TRUE),
			'usageFruit' => in_array('usageFruit', $usages, TRUE),
			'usageSmallFruit' => in_array('usageSmallFruit', $usages, TRUE),
			'usageFlower' => in_array('usageFlower', $usages, TRUE),
			'usageAromatic' => in_array('usageAromatic', $usages, TRUE),
			'usageMushroom' => in_array('usageMushroom', $usages, TRUE),
			'usageField' => in_array('usageField', $usages, TRUE),
		]);

	}

	/**
	 * La conduite bio d'un traitement : celle des ateliers végétaux actifs où l'espèce se cultive, sinon de tous, et le profil
	 * quand ils ne s'accordent pas ou qu'il n'y en a pas. Une conversion compte pour bio.
	 */
	public function testOrganic(): void {

		$production = fn(string $fqn, string $organic, string $status = \structure\Production::ACTIVE) => new \structure\Production(['fqn' => $fqn, 'organic' => $organic, 'status' => $status]);

		$cProduction = new \Collection([
			$production('maraichage', \structure\Production::YES),
			$production('arboriculture', \structure\Production::NO),
			$production('bovin', \structure\Production::NO),
			$production('ppam', \structure\Production::NO, \structure\Production::INACTIVE),
		]);

		$this->assertTrue(TreatmentLib::getOrganic($cProduction, \structure\Structure::NO, self::getPlant(['usageVegetable'])), 'un légume relève du maraîchage, bio, quoi que dise le profil');
		$this->assertFalse(TreatmentLib::getOrganic($cProduction, \structure\Structure::YES, self::getPlant(['usageFruit'])), 'un fruitier relève de l\'arboriculture, conventionnelle');
		$this->assertFalse(TreatmentLib::getOrganic($cProduction, \structure\Structure::NO, new \plant\Plant()), 'sans espèce, les ateliers végétaux ne s\'accordent pas : le profil');
		$this->assertEquals(NULL, TreatmentLib::getOrganic($cProduction, NULL, self::getPlant(['usageVegetable', 'usageFruit'])), 'une espèce des deux ateliers, profil muet : rien');
		$this->assertTrue(TreatmentLib::getOrganic($cProduction, \structure\Structure::NO, self::getPlant(['usageAromatic', 'usageVegetable'])), 'un atelier inactif ne compte pas');

		$cProduction = new \Collection([
			$production('maraichage', \structure\Production::CONVERSION),
			$production('bovin', \structure\Production::NO),
		]);

		$this->assertTrue(TreatmentLib::getOrganic($cProduction, \structure\Structure::NO, self::getPlant(['usageMushroom'])), 'une espèce d\'aucun atelier déclaré : tous les ateliers végétaux, et la conversion compte pour bio');

		$this->assertTrue(TreatmentLib::getOrganic(new \Collection([$production('bovin', \structure\Production::NO)]), \structure\Structure::CONVERSION, self::getPlant(['usageVegetable'])), 'sans atelier végétal : le profil');

	}

	/**
	 * Le lieu d'un traitement hors série se lit dans ses propres emplacements (`series\Place.task`), que `getTasks()` ne charge
	 * pas. Le traitement hors série du décor est posé sur un jardin sans tracé, dans une parcelle tracée : son point est le
	 * centre de la parcelle.
	 */
	public function testFillExport(): void {

		if(($decor = $this->seed()) === NULL) {
			return;
		}

		['taskOutside' => $eTask, 'structure' => $eStructure, 'action' => $eAction, 'zone' => $eZone] = $decor;

		$cTask = TreatmentLib::getBook($eStructure, $eAction, 2026, new \Search())['cTask'];

		$this->assertTrue($cTask->offsetExists($eTask['id']), 'le traitement hors série dans le carnet de son année');

		TreatmentLib::fillExport($eStructure, $cTask);

		$expected = array_reverse(\map\MapLib::getOrigin(\map\MapLib::getVertices($eZone['coordinates'])));

		$this->assertEquals($expected, $cTask[$eTask['id']]['point'], 'le centre de la parcelle, latitude d\'abord');

		// Les lieux d'une série viennent de `getTasks()` : le point du traitement de série placé se recalcule ici
		// depuis ses jardins et parcelles relus en base.
		$eTaskSeries = $cTask[$decor['task']['id']];

		$this->assertTrue($eTaskSeries['series']['cccPlace']->notEmpty(), 'la série du traitement est placée');

		$places = [];

		foreach($eTaskSeries['series']['cccPlace'] as $ccPlace) {
			foreach($ccPlace as $cPlace) {
				foreach($cPlace as $ePlaceSeries) {
					$places[] = $ePlaceSeries;
				}
			}
		}

		$cPlot = \map\Plot::model()->select(['id', 'coordinates'])->whereId('IN', array_map(fn($ePlaceSeries) => $ePlaceSeries['plot']['id'], $places))->getCollection(index: 'id');
		$cZone = \map\Zone::model()->select(['id', 'coordinates'])->whereId('IN', array_map(fn($ePlaceSeries) => $ePlaceSeries['zone']['id'], $places))->getCollection(index: 'id');

		$this->assertEquals($expected, TreatmentLib::getPoint($places, $cPlot, $cZone), 'la série placée dans la parcelle tracée');
		$this->assertEquals($expected, $eTaskSeries['point'], 'le traitement de série reçoit le point de ses lieux');

		foreach($cTask as $eTaskBook) {
			$this->assertTrue($eTaskBook->offsetExists('organic'), 'chaque traitement reçoit sa conduite');
		}

	}

	/**
	 * La culture d'un traitement de série sans espèce : les espèces des cultures de la série, dans l'ordre où elles ont été
	 * ajoutées.
	 */
	public function testFillExportCrop(): void {

		if(($decor = $this->seed()) === NULL) {
			return;
		}

		['taskWithoutPlant' => $eTask, 'structure' => $eStructure, 'action' => $eAction] = $decor;

		$cTask = TreatmentLib::getBook($eStructure, $eAction, 2026, new \Search())['cTask'];

		$this->assertTrue($cTask->offsetExists($eTask['id']), 'le traitement sans espèce dans le carnet de son année');

		TreatmentLib::fillExport($eStructure, $cTask);

		$this->assertEquals($decor['plants'], $cTask[$eTask['id']]['cPlantCrop']->getColumn('name'), 'les espèces des cultures de la série');

	}

	public function testDone(): void {

		$this->assertEquals('12 mai', TreatmentUi::getDone(new \series\Task(['doneDate' => '2026-05-12', 'doneWeek' => '2026-W20'])));
		$this->assertEquals('23 décembre', TreatmentUi::getDone(new \series\Task(['doneDate' => '2025-12-23', 'doneWeek' => '2025-W52'])), 'l\'onglet dit l\'année');
		$this->assertEquals('semaine 20', TreatmentUi::getDone(new \series\Task(['doneDate' => NULL, 'doneWeek' => '2026-W20'])));

	}

	public function testSynchronizeProduct(): void {

		if(($decor = $this->seed()) === NULL) {
			return;
		}

		['task' => $eTask, 'action' => $eAction] = $decor;

		$eTool = $this->createTool($eTask['structure'], $eAction, 'Devient un produit');

		\series\Task::model()->update($eTask, ['tools' => [$eTool['id']], 'products' => []]);

		// Un produit porte toutes les clés de sa routine, ici sans dose ni bouillie : le cas ne lit que les colonnes de l'intervention.
		$eTool['routineName'] = 'phyto';
		$eTool['routineValue'] = ['amm' => NULL, 'dose' => NULL, 'unit' => NULL, 'water' => NULL, 'functions' => [], 'formulation' => NULL, 'organic' => FALSE, 'readyToUse' => FALSE];
		\series\TaskLib::synchronizeProduct($eTool);

		$this->assertEquals([[], [$eTool['id']]], $this->getColumns($eTask), 'du matériel aux produits');

		\series\TaskLib::synchronizeProduct($eTool);

		$this->assertEquals([[], [$eTool['id']]], $this->getColumns($eTask), 'un second passage ne change rien');

		$eTool['routineName'] = NULL;
		\series\TaskLib::synchronizeProduct($eTool);

		$this->assertEquals([[$eTool['id']], []], $this->getColumns($eTask), 'et retour');

	}

	/**
	 * Un produit de traitement n'a de place dans les produits que sur un traitement : ailleurs, il
	 * reste du matériel.
	 */
	public function testSynchronizeProductOutsideTreatment(): void {

		if(($decor = $this->seed()) === NULL) {
			return;
		}

		['taskOther' => $eTask, 'action' => $eAction] = $decor;

		$eTool = $this->createTool($eTask['structure'], $eAction, 'Reste du matériel');

		// Sans build() : le matériel de traitement posé sur une autre intervention est l'état que la
		// fusion et l'ancien rangement laissent, et que le formulaire de cette action refuserait.
		\series\Task::model()->update($eTask, ['tools' => [$eTool['id']], 'products' => []]);

		$eTool['routineName'] = 'phyto';
		\series\TaskLib::synchronizeProduct($eTool);

		$this->assertEquals([[$eTool['id']], []], $this->getColumns($eTask), 'hors traitement, le produit reste du matériel');

	}

	public function testProductChangeKeepsTask(): void {

		if(($decor = $this->seed()) === NULL) {
			return;
		}

		$eTask = $decor['task'];

		$eTool = $this->createTool($eTask['structure'], $eTask['action'], 'Change de dose');

		\series\Task::model()->update($eTask, ['tools' => [$eTool['id']], 'products' => [], 'treatment' => NULL]);

		$eTool['routineName'] = 'phyto';
		$eTool['routineValue'] = ['amm' => NULL, 'dose' => 2.0, 'unit' => 'kg/ha', 'water' => 300, 'functions' => [], 'formulation' => NULL, 'organic' => FALSE, 'readyToUse' => FALSE];
		\work\ToolLib::update($eTool, ['routineName', 'routineValue']);

		$treatment = ['area' => NULL, 'dose' => 2.0, 'part' => NULL, 'unit' => 'kg/ha', 'water' => 300];

		$this->assertEquals($treatment, $this->getTreatment($eTask), 'le matériel devenu produit donne sa dose au traitement qui n\'en portait pas');

		$eTool['routineValue'] = ['dose' => 5.0, 'unit' => 'L/ha', 'water' => 800] + $eTool['routineValue'];
		\work\ToolLib::update($eTool, ['routineValue']);

		$this->assertEquals($treatment, $this->getTreatment($eTask), 'la dose du produit change, pas celle de l\'intervention');

		$cTask = \series\Task::model()
			->select(['id', 'products', 'treatment', 'doneDate', 'doneWeek', 'series' => ['area', 'areaTarget']])
			->whereId($eTask['id'])
			->getCollection();

		TreatmentLib::fill($cTask, new \Collection([$eTool['id'] => $eTool]));

		$eTaskFilled = $cTask->first();

		$this->assertEquals('kg/ha', $eTaskFilled['unit'], 'le carnet garde l\'unité de l\'intervention');
		$this->assertEquals($eTaskFilled['series']['area'] * 2.0 / 10000, $eTaskFilled['quantity'], 'et sa dose');

	}

	// MySQL rend les clés d'un JSON dans son ordre de stockage, alphabétique : les attentes l'emploient.
	private function getTreatment(\series\Task $eTask): ?array {

		return \series\Task::model()
			->select(['treatment'])
			->whereId($eTask['id'])
			->get()['treatment'];

	}

	private function getColumns(\series\Task $eTask): array {

		$eTaskRead = \series\Task::model()
			->select(['tools', 'products'])
			->whereId($eTask['id'])
			->get();

		return [$eTaskRead['tools'], $eTaskRead['products']];

	}

	public function testToolReprise(): void {

		$eStructure = self::connect(\structure\StructureLib::getById(\structure\FixtureLib::F1));
		$eAction = \work\ActionLib::getByStructure($eStructure, fqn: ACTION_TRAITEMENT);

		$eToolOnce = $this->createTool($eStructure, $eAction, 'Reprise une fois');
		$eToolTwice = $this->createTool($eStructure, $eAction, 'Reprise deux fois');
		$eToolOther = $this->createTool($eStructure, new \work\Action(), 'Reprise sans action');

		$cTaskWithout = new \Collection([
			1 => self::getTask(1, [], 100, tools: [$eToolOnce['id'], $eToolTwice['id']]),
			2 => self::getTask(2, [], 100, tools: [$eToolTwice['id'], $eToolOther['id']]),
			3 => self::getTask(3, [], 100, tools: [$eToolOther['id']]),
		]);

		$eToolReprise = TreatmentLib::getToolReprise($eStructure, $eAction, $cTaskWithout);

		$this->assertEquals($eToolTwice['id'], $eToolReprise['id'], 'le matériel le plus noté, et seulement s\'il est lié au traitement');
		$this->assertEquals(2, $eToolReprise['tasks']);

		// « Non » répondu : la question passe au suivant.
		$eToolTwice['phytoRefused'] = TRUE;
		\work\ToolLib::update($eToolTwice, ['phytoRefused']);

		$this->assertEquals($eToolOnce['id'], TreatmentLib::getToolReprise($eStructure, $eAction, $cTaskWithout)['id']);

		$eToolOnce['phytoRefused'] = TRUE;
		\work\ToolLib::update($eToolOnce, ['phytoRefused']);

		$this->assertTrue(TreatmentLib::getToolReprise($eStructure, $eAction, $cTaskWithout)->empty());
		$this->assertTrue(TreatmentLib::getToolReprise($eStructure, $eAction, new \Collection())->empty());

	}

	/**
	 * Le décor des cas qui lisent des traitements faits, posé sur F1 dans la transaction du cas. Les
	 * interventions vivent dans la base de leur structure, et F1, la ferme du décor, n'en a aucune.
	 *
	 * - une parcelle tracée, et un jardin sans tracé qui porte une planche ;
	 * - une série de 2026 à deux cultures, la carotte puis le poireau, placée sur 200 m² de cette planche ;
	 * - `task`, un traitement fait sur la série et sur la carotte, le 12 mai 2026 ;
	 * - `taskWithoutPlant`, un traitement fait sur la série, sans espèce ;
	 * - `taskOutside`, un traitement fait hors série, placé sur la même planche ;
	 * - `taskOther`, une plantation faite sur la série, ni matériel ni produit.
	 *
	 * Rend aussi `structure`, `action`, `zone` et `plants`, les noms des espèces des cultures dans leur ordre.
	 * NULL, avec un échec qui le dit, quand F1 n'a pas l'action, la catégorie ou les espèces que le décor emploie.
	 *
	 * Sans `build()` : l'écran crée une série avec son itinéraire et une intervention par sa saisie, et
	 * les cas ne lisent que l'action, la série, l'espèce, la date et le lieu de chaque intervention.
	 * Parcelle, jardin, série et intervention portent un `createdBy` `SPECIAL(user)` non nul : le décor
	 * s'écrit sous le compte qui le monte.
	 */
	private function seed(): ?array {

		$eStructure = self::connect(\structure\StructureLib::getById(\structure\FixtureLib::F1));

		$eAction = TreatmentLib::getAction($eStructure);
		$eActionOther = \work\ActionLib::getByStructure($eStructure, fqn: ACTION_PLANTATION);
		$eCategory = \work\CategoryLib::getByStructure($eStructure, fqn: CATEGORIE_CULTURE);

		$cPlant = \plant\Plant::model()
			->select(['id', 'name'])
			->whereStructure($eStructure)
			->whereFqn('IN', ['carotte', 'poireau'])
			->sort(['fqn' => SORT_ASC])
			->getCollection(index: 'id');

		if($this->assertDecorPresent($eAction->notEmpty() and $eActionOther->notEmpty() and $eCategory->notEmpty() and $cPlant->count() === 2, 'F1 avec les actions de traitement et de plantation, la catégorie des cultures, la carotte et le poireau') === FALSE) {
			return NULL;
		}

		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR, \user\User::getSelection()));

		try {

			$eZone = new \map\Zone([
				'name' => 'Parcelle des traitements',
				'structure' => $eStructure,
				'area' => 10000,
				'coordinates' => [[3.0994, 45.5996], [3.1006, 45.5996], [3.1006, 45.6004], [3.0994, 45.6004], [3.0994, 45.5996]],
				'seasonFirst' => NULL,
				'seasonLast' => NULL,
			]);

			\map\ZoneLib::create($eZone);

			$ePlot = new \map\Plot([
				'name' => 'Jardin des traitements',
				'zone' => $eZone,
				'area' => 1000,
			]);

			\map\PlotLib::create($ePlot);

			$eBed = \map\Bed::model()
				->select('id')
				->wherePlot($ePlot)
				->get();

			$eSeries = CompositionFixtureTest::createSeries($eStructure, 2026, $cPlant);

			$cCultivation = \series\Cultivation::model()
				->select(['id', 'plant'])
				->whereSeries($eSeries)
				->sort(['id' => SORT_ASC])
				->getCollection();

			\series\PlaceLib::replaceForSeries($eSeries, \series\PlaceLib::buildFromBeds('series', $eSeries, [$eBed['id']], [$eBed['id'] => 200]));

			$create = function(\work\Action $eAction, \series\Series $eSeries, \series\Cultivation $eCultivation) use($eStructure, $eCategory): \series\Task {

				$eTask = new \series\Task([
					'structure' => $eStructure,
					'series' => $eSeries,
					'cultivation' => $eCultivation,
					'plant' => $eCultivation->empty() ? new \plant\Plant() : $eCultivation['plant'],
					'action' => $eAction,
					'category' => $eCategory,
					'description' => NULL,
					'status' => \series\Task::DONE,
					'doneWeek' => '2026-W20',
					'doneDate' => '2026-05-12',
					'tools' => [],
					'products' => [],
					'treatment' => NULL,
					'variety' => new \plant\Variety(),
					'harvestSize' => new \plant\Size(),
					'repeatMaster' => new \series\Repeat(),
				]);

				\series\TaskLib::create($eTask);

				return $eTask;

			};

			$eTaskOutside = $create($eAction, new \series\Series(), new \series\Cultivation());
			// Les emplacements d'une intervention hors série portent la saison de son année, et ne lisent pas l'usage de la série.
			$eTaskOutside['season'] = 2026;
			$eTaskOutside['use'] = NULL;

			\series\PlaceLib::replaceForTask($eTaskOutside, \series\PlaceLib::buildFromBeds('task', $eTaskOutside, [$eBed['id']], []));

			return [
				'structure' => $eStructure,
				'action' => $eAction,
				'zone' => $eZone,
				'plants' => $cCultivation->getColumnCollection('plant')->makeArray(fn(\plant\Plant $ePlant) => $cPlant[$ePlant['id']]['name']),
				'task' => $create($eAction, $eSeries, $cCultivation->first()),
				'taskWithoutPlant' => $create($eAction, $eSeries, new \series\Cultivation()),
				'taskOutside' => $eTaskOutside,
				'taskOther' => $create($eActionOther, $eSeries, $cCultivation->first()),
			];

		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

	public function testGetTasksSearch(): void {

		if(($decor = $this->seed()) === NULL) {
			return;
		}

		['task' => $eTask, 'structure' => $eStructure, 'action' => $eAction] = $decor;

		// Le carnet se découpe par année civile : une série de la saison 2027 se traite dès l'automne 2026.
		$year = (int)substr($eTask['doneDate'] ?? $eTask['doneWeek'], 0, 4);

		$eTool = $this->createTool($eStructure, $eAction, 'Filtre');
		\series\Task::model()->update($eTask, ['products' => [$eTool['id']]]);

		$cTask = TreatmentLib::getTasks($eStructure, $eAction, $year, new \Search(['tool' => $eTool]));
		$this->assertEquals([$eTask['id']], $cTask->getIds(), 'le filtre produit ne garde que ses traitements');

		$cTask = TreatmentLib::getTasks($eStructure, $eAction, $year, new \Search(['plant' => $eTask['plant']]));
		$this->assertTrue($cTask->offsetExists($eTask['id']));
		$this->assertEquals([$eTask['plant']['id']], array_values(array_unique($cTask->getColumnCollection('plant')->getIds())), 'le filtre espèce ne garde que son espèce');

		$this->assertTrue(TreatmentLib::getTasks($eStructure, $eAction, $year)->count() >= $cTask->count(), 'sans filtre, rien ne manque');

	}

	/**
	 * Le carnet se découpe par année civile, jamais par la saison de la série (retour du
	 * 27/09) : un jour exact se range par son année, une semaine par son année ISO, avec ou sans série.
	 */
	public function testGetTasksByYear(): void {

		if(($decor = $this->seed()) === NULL) {
			return;
		}

		['task' => $eTask, 'structure' => $eStructure, 'action' => $eAction] = $decor;
		$season = $eTask['season'];

		\series\Task::model()->update($eTask, ['doneDate' => ($season - 1).'-12-30', 'doneWeek' => $season.'-W01']);

		$this->assertTrue(TreatmentLib::getTasks($eStructure, $eAction, $season - 1)->offsetExists($eTask['id']), 'un jour de décembre dans son année, pas dans la saison de sa série');
		$this->assertFalse(TreatmentLib::getTasks($eStructure, $eAction, $season)->offsetExists($eTask['id']));
		$this->assertTrue(in_array($season - 1, TreatmentLib::getYears($eStructure, $eAction), TRUE), 'son année a un onglet');

		\series\Task::model()->update($eTask, ['doneDate' => NULL]);

		$this->assertTrue(TreatmentLib::getTasks($eStructure, $eAction, $season)->offsetExists($eTask['id']), 'noté à la semaine, dans l\'année ISO de sa semaine');
		$this->assertFalse(TreatmentLib::getTasks($eStructure, $eAction, $season - 1)->offsetExists($eTask['id']));

		\series\Task::model()->update($eTask, ['series' => NULL, 'cultivation' => NULL, 'season' => NULL, 'doneWeek' => ($season - 1).'-W10']);

		$this->assertTrue(TreatmentLib::getTasks($eStructure, $eAction, $season - 1)->offsetExists($eTask['id']), 'hors série, rangé par l\'année de sa semaine');
		$this->assertFalse(TreatmentLib::getTasks($eStructure, $eAction, $season)->offsetExists($eTask['id']));

	}

	public function testGetYears(): void {

		if(($decor = $this->seed()) === NULL) {
			return;
		}

		['task' => $eTask, 'structure' => $eStructure, 'action' => $eAction] = $decor;

		$years = TreatmentLib::getYears($eStructure, $eAction);

		$this->assertTrue(in_array(\Clock::year(), $years, TRUE), 'l\'année en cours, même sans traitement');
		$this->assertEquals($years, array_values(array_unique($years)));
		$this->assertEquals([\Clock::year()], TreatmentLib::getYears($eStructure, new \work\Action()), 'sans action, l\'année en cours seule');

		$sorted = $years;
		rsort($sorted);
		$this->assertEquals($sorted, $years, 'la plus récente en tête');

	}

	public function testGetProductTask(): void {

		if(($decor = $this->seed()) === NULL) {
			return;
		}

		['task' => $eTask, 'structure' => $eStructure, 'action' => $eAction] = $decor;

		$cTaskOne = TreatmentLib::getTasksByIds($eStructure, $eAction, [$eTask['id']]);
		$eTaskOne = TreatmentLib::getProductTask($eStructure, $eAction, $cTaskOne);

		$this->assertEquals($eTask['id'], $eTaskOne['id'], 'un seul traitement : le panneau le reprend tel qu\'il est');

		$eTaskOther = \series\Task::model()
			->select(['id'])
			->whereStructure($eStructure)
			->whereAction($eAction)
			->whereId('!=', $eTask['id'])
			->get();

		$cTaskMany = TreatmentLib::getTasksByIds($eStructure, $eAction, [$eTask['id'], $eTaskOther['id']]);
		$eTaskMany = TreatmentLib::getProductTask($eStructure, $eAction, $cTaskMany);

		$this->assertEquals(2, $cTaskMany->count());
		$this->assertTrue($eTaskMany->offsetExists('id') === FALSE, 'plusieurs traitements : un panneau vierge');
		$this->assertEquals([], $eTaskMany['products']);

		$this->assertTrue(TreatmentLib::getTasksByIds($eStructure, new \work\Action(), [$eTask['id']])->empty());
		$this->assertTrue(TreatmentLib::getTasksByIds($eStructure, $eAction, [])->empty());

	}

	public function testCatalogProductOnce(): void {

		if(($decor = $this->seed()) === NULL) {
			return;
		}

		['task' => $eTask, 'structure' => $eStructure, 'action' => $eAction] = $decor;

		// Un produit du catalogue que la structure n'a pas encore.
		$amms = \work\Tool::model()
			->select(['routineValue'])
			->whereStructure($eStructure)
			->whereRoutineName('phyto')
			->getCollection()
			->makeArray(fn($eTool) => $eTool['routineValue']['amm'] ?? NULL);

		$amms = array_values(array_filter($amms));

		$ePhyto = \reference\Phyto::model()
			->select(['amm'])
			->whereAmm('NOT IN', $amms, if: $amms !== [])
			->sort(['amm' => SORT_ASC])
			->get();

		$eTaskOther = \series\Task::model()
			->select(['id'])
			->whereStructure($eStructure)
			->whereAction($eAction)
			->whereId('!=', $eTask['id'])
			->get();

		$cTask = TreatmentLib::getTasksByIds($eStructure, $eAction, [$eTask['id'], $eTaskOther['id']]);

		$input = [
			'products' => ['amm-'.$ePhyto['amm']],
			'treatment' => ['dose' => '2', 'unit' => 'kg/ha', 'water' => '300'],
		];

		// La boucle de `doUpdateProduct`.
		foreach($cTask as $eTaskSelected) {

			$fw = new \FailWatch();

			$eTaskSelected['structure'] = $eStructure;
			$eTaskSelected->build(['products', 'treatment'], $input);

			$this->assertTrue($fw->ok());

			\series\TaskLib::update($eTaskSelected, ['products', 'treatment']);

		}

		$eTool = \work\ToolLib::getPhytoByAmm($eStructure, $ePhyto['amm']);
		$this->assertTrue($eTool->notEmpty());

		$count = \work\Tool::model()
			->whereStructure($eStructure)
			->whereRoutineName('phyto')
			->where('JSON_UNQUOTE(JSON_EXTRACT(routineValue, "$.amm")) = '.\work\Tool::model()->format($ePhyto['amm']))
			->count();

		$this->assertEquals(1, $count, 'un seul produit créé pour tous les traitements cochés');
		$this->assertEquals([$eTool['id']], $this->getColumns($eTask)[1]);
		$this->assertEquals([$eTool['id']], $this->getColumns($eTaskOther)[1]);

	}

	/**
	 * Le panneau « + Produit » sur plusieurs traitements arrive vierge : une dose ou une bouillie
	 * laissée vide garde celle de chaque traitement, et l'unité suit sa dose. Une valeur tapée
	 * s'applique à tous. Une bouillie non postée, parce qu'un produit prêt à l'emploi désactive son
	 * champ, ne laisse pas de bouillie. Sur un seul traitement, vider un champ le vide.
	 */
	public function testProductManyKeepsTreatment(): void {

		if(($decor = $this->seed()) === NULL) {
			return;
		}

		['task' => $eTask, 'structure' => $eStructure, 'action' => $eAction] = $decor;

		$eTaskOther = \series\Task::model()
			->select(['id'])
			->whereStructure($eStructure)
			->whereAction($eAction)
			->whereId('!=', $eTask['id'])
			->get();

		if($this->assertDecorPresent($eTaskOther->notEmpty(), 'deux traitements réalisés dans la même structure') === FALSE) {
			return;
		}

		// Les produits se posent sans `build()`, qui contrôlerait leur dose et leur AMM : le test veut un
		// produit qui a une bouillie et un qui n'en a pas, et c'est le traitement qu'il éprouve. Ils se créent
		// avant la première écriture, `ToolLib::deferred()` lisant les matériels une fois par processus.
		$createProduct = function(?int $water) use($eStructure, $eAction): \work\Tool {

			$eTool = new \work\Tool([
				'structure' => $eStructure,
				'name' => 'Panneau '.uniqid(),
				'action' => $eAction,
				'routineName' => 'phyto',
				'routineValue' => ['amm' => NULL, 'dose' => 1.0, 'unit' => 'kg/ha', 'water' => $water, 'functions' => [], 'formulation' => NULL, 'organic' => FALSE, 'readyToUse' => FALSE],
			]);

			\work\ToolLib::create($eTool);

			return $eTool;

		};

		$eToolWatered = $createProduct(100);
		$eToolDry = $createProduct(NULL);

		// Le décor des deux traitements se pose sans `build()`, qui demanderait une saisie : chacun garde une
		// dose, une unité et une bouillie différentes, pour qu'une valeur passée de l'un à l'autre se voie.
		$reset = function(\work\Tool $eTool) use($eTask, $eTaskOther): void {
			\series\Task::model()->update($eTask, ['products' => [$eTool['id']], 'treatment' => ['dose' => 2.0, 'unit' => 'kg/ha', 'water' => 150, 'part' => NULL, 'area' => NULL]]);
			\series\Task::model()->update($eTaskOther, ['products' => [$eTool['id']], 'treatment' => ['dose' => 3.0, 'unit' => 'L/ha', 'water' => 250, 'part' => NULL, 'area' => NULL]]);
		};

		// La boucle de `doUpdateProduct`, rendue avec l'ordre des traitements écrits.
		$write = function(array $ids, array $input) use($eStructure, $eAction): array {

			$cTask = TreatmentLib::getTasksByIds($eStructure, $eAction, $ids);
			$many = ($cTask->count() > 1);
			$written = [];

			foreach($cTask as $eTaskSelected) {

				$inputTask = $many ? TreatmentLib::getTreatmentInput($eTaskSelected, $input) : $input;

				$fw = new \FailWatch();

				$eTaskSelected['structure'] = $eStructure;
				$eTaskSelected->build(['products', 'treatment'], $inputTask);

				$this->assertTrue($fw->ok());

				\series\TaskLib::update($eTaskSelected, ['products', 'treatment']);

				$input['products'] = $eTaskSelected['products'];
				$written[] = $eTaskSelected['id'];

			}

			return $written;

		};

		$get = function(\series\Task $eTask): array {
			$treatment = $this->getTreatment($eTask);
			return [$treatment['dose'], $treatment['unit'], $treatment['water']];
		};

		$ids = [$eTask['id'], $eTaskOther['id']];

		$reset($eToolWatered);
		$write($ids, ['products' => [$eToolWatered['id']], 'treatment' => ['dose' => '', 'unit' => 'kg/ha', 'water' => '']]);

		$this->assertEquals([2.0, 'kg/ha', 150], $get($eTask), 'dose et bouillie laissées vides : le premier traitement garde les siennes');
		$this->assertEquals([3.0, 'L/ha', 250], $get($eTaskOther), 'et le second les siennes, sans recevoir celles du premier');

		$reset($eToolWatered);
		$write($ids, ['products' => [$eToolWatered['id']], 'treatment' => ['dose' => '', 'unit' => 'kg/ha', 'water' => '400']]);

		$this->assertEquals([2.0, 'kg/ha', 400], $get($eTask), 'une bouillie tapée s\'applique au premier');
		$this->assertEquals([3.0, 'L/ha', 400], $get($eTaskOther), 'et au second, chacun gardant sa dose');

		$reset($eToolWatered);
		$write($ids, ['products' => [$eToolWatered['id']], 'treatment' => ['dose' => '5', 'unit' => 'L/ha', 'water' => '']]);

		$this->assertEquals([5.0, 'L/ha', 150], $get($eTask), 'une dose tapée s\'applique avec son unité');
		$this->assertEquals([5.0, 'L/ha', 250], $get($eTaskOther));

		$reset($eToolWatered);
		$write($ids, ['products' => [$eToolWatered['id']], 'treatment' => ['dose' => '', 'unit' => 'kg/ha']]);

		$this->assertEquals([2.0, 'kg/ha', NULL], $get($eTask), 'une bouillie non postée, prêt à l\'emploi, n\'est pas reprise');
		$this->assertEquals([3.0, 'L/ha', NULL], $get($eTaskOther));

		$reset($eToolDry);
		$written = $write($ids, ['products' => [$eToolDry['id']], 'treatment' => ['dose' => '', 'unit' => 'kg/ha', 'water' => '']]);

		$waterFirst = ($written[0] === $eTask['id']) ? 150 : 250;

		$this->assertEquals($waterFirst, \work\ToolLib::getById($eToolDry['id'])['routineValue']['water'], 'le produit sans bouillie prend celle du premier traitement écrit');

		$reset($eToolWatered);
		$write([$eTask['id']], ['products' => [$eToolWatered['id']], 'treatment' => ['dose' => '2', 'unit' => 'kg/ha', 'water' => '']]);

		$this->assertEquals([2.0, 'kg/ha', NULL], $get($eTask), 'sur un seul traitement, vider la bouillie la vide');

		// À plusieurs traitements, l'unité part sur une option vide : une dose tapée sans unité se refuse.
		// `getTreatmentInput()` est ce que la boucle passe à chaque ligne quand le panneau en porte plusieurs.
		$reset($eToolWatered);

		$eTaskSelected = TreatmentLib::getTasksByIds($eStructure, $eAction, [$eTask['id']])->first();

		$fw = new \FailWatch();

		$eTaskSelected['structure'] = $eStructure;
		$eTaskSelected->build(['products', 'treatment'], TreatmentLib::getTreatmentInput($eTaskSelected, ['products' => [$eToolWatered['id']], 'treatment' => ['dose' => '5', 'unit' => '', 'water' => '']]));

		$this->assertTrue($fw->has('Task::treatment.unit'), 'une dose tapée sans unité est refusée');

	}

	/**
	 * « Oui, c'est un produit » sur un matériel dont le produit choisi est déjà enregistré sous la
	 * même AMM : rien n'est créé ni renommé, les traitements reçoivent ce produit et sa dose, et le
	 * matériel qui ne sert plus s'efface.
	 */
	public function testRepriseSameProduct(): void {

		if(($decor = $this->seed()) === NULL) {
			return;
		}

		[$eStructure, $eAction, $eTask, $ePhyto] = $this->getReprise($decor);

		$eToolProduct = \work\ToolLib::createPhytoFromCatalog($eStructure, $ePhyto, ['dose' => 7.0, 'unit' => 'kg/ha', 'water' => NULL]);
		$eToolMaterial = $this->createTool($eStructure, $eAction, 'Matériel en double');

		\series\Task::model()->update($eTask, ['tools' => [$eToolMaterial['id']], 'products' => [], 'treatment' => NULL]);

		$eToolForm = \work\ToolLib::getById($eToolMaterial['id']);
		\work\ToolLib::loadPhytoReprise($eToolForm, $ePhyto['amm']);

		$this->assertEquals($eToolProduct['id'], $eToolForm['eToolPhytoSame']['id'], 'le formulaire annonce le produit déjà enregistré');
		$this->assertEquals(1, $eToolForm['phytoTasks']);

		$this->updateReprise($eToolMaterial, $eAction, $ePhyto, $eToolProduct['routineValue']);

		$this->assertEquals([[], [$eToolProduct['id']]], $this->getColumns($eTask), 'le traitement reçoit le produit déjà enregistré');
		$this->assertEquals(['area' => NULL, 'dose' => 7.0, 'part' => NULL, 'unit' => 'kg/ha', 'water' => NULL], $this->getTreatment($eTask), 'avec sa dose');
		$this->assertFalse(\work\Tool::model()->whereId($eToolMaterial['id'])->exists(), 'le matériel qui ne sert plus est supprimé');
		$this->assertEquals($eToolProduct['name'], \work\ToolLib::getById($eToolProduct['id'])['name'], 'le produit n\'est pas renommé');

	}

	/**
	 * Sans produit enregistré sous la même AMM, le matériel devient le produit.
	 */
	public function testRepriseNewProduct(): void {

		if(($decor = $this->seed()) === NULL) {
			return;
		}

		[$eStructure, $eAction, $eTask, $ePhyto] = $this->getReprise($decor);

		$eToolMaterial = $this->createTool($eStructure, $eAction, 'Matériel seul');

		\series\Task::model()->update($eTask, ['tools' => [$eToolMaterial['id']], 'products' => [], 'treatment' => NULL]);

		$eToolForm = \work\ToolLib::getById($eToolMaterial['id']);
		\work\ToolLib::loadPhytoReprise($eToolForm, $ePhyto['amm']);

		$this->assertTrue($eToolForm['eToolPhytoSame']->empty());

		$this->updateReprise($eToolMaterial, $eAction, $ePhyto, ['dose' => 3.0, 'unit' => 'L/ha', 'water' => 200]);

		$this->assertEquals([[], [$eToolMaterial['id']]], $this->getColumns($eTask), 'le matériel devient le produit du traitement');
		$this->assertEquals(['area' => NULL, 'dose' => 3.0, 'part' => NULL, 'unit' => 'L/ha', 'water' => $ePhyto->isReadyToUse() ? NULL : 200], $this->getTreatment($eTask));
		$this->assertEquals('phyto', \work\ToolLib::getById($eToolMaterial['id'])['routineName']);

	}

	/**
	 * Le traitement fait du décor `$decor` (`seed()`), sa structure, son action, et un produit du catalogue que la
	 * structure n'a pas encore.
	 */
	private function getReprise(array $decor): array {

		['task' => $eTask, 'structure' => $eStructure, 'action' => $eAction] = $decor;

		$amms = \work\Tool::model()
			->select(['routineValue'])
			->whereStructure($eStructure)
			->whereRoutineName('phyto')
			->getCollection()
			->makeArray(fn($eTool) => $eTool['routineValue']['amm'] ?? NULL);

		$amms = array_values(array_filter($amms));

		$ePhyto = \reference\Phyto::model()
			->select(\reference\Phyto::getSelection())
			->whereAmm('NOT IN', $amms, if: $amms !== [])
			->sort(['amm' => SORT_ASC])
			->get();

		return [$eStructure, $eAction, $eTask, $ePhyto];

	}

	/**
	 * Ce que poste le formulaire de la carte de reprise, construit et écrit comme `doUpdate`.
	 */
	private function updateReprise(\work\Tool $eToolMaterial, \work\Action $eAction, \reference\Phyto $ePhyto, array $treatment): void {

		$eTool = \work\ToolLib::getById($eToolMaterial['id']);

		$properties = \work\ToolLib::getPropertiesUpdate()($eTool);

		$fw = new \FailWatch();

		$eTool->build($properties, [
			'name' => $eTool['name'],
			'action' => $eAction['id'],
			'routineName' => 'phyto',
			'routineValue' => ['amm' => $ePhyto['amm']] + $treatment,
		]);

		$this->assertTrue($fw->ok(), 'le formulaire se construit');

		\work\ToolLib::update($eTool, $properties);

		$this->assertTrue($fw->ok(), 'et s\'écrit sans erreur');

	}

	private function createTool(\structure\Structure $eStructure, \work\Action $eAction, string $name): \work\Tool {

		$eTool = new \work\Tool([
			'structure' => $eStructure,
			'name' => $name.' '.uniqid(),
			'action' => $eAction,
			'routineName' => NULL,
			'routineValue' => [],
		]);

		\work\ToolLib::create($eTool);

		return $eTool;

	}

	/**
	 * Une structure qui n'a plus d'action de traitement (16 en production le 28/09) ouvre
	 * son registre sans rien à saisir ni produit à chercher : les deux se construisent sur l'action.
	 */
	public function testWithoutActionOpens(): void {

		$eStructure = self::connect(\structure\StructureLib::getById(\structure\FixtureLib::F1));

		// L'action de F1 se retire dans la transaction du cas, sans `ActionLib::delete()`, qui refuse une action protégée :
		// le cas reproduit l'état de ces structures, sans en chercher une dans la dev.
		\work\Action::model()->delete(TreatmentLib::getAction($eStructure));

		$eAction = TreatmentLib::getAction($eStructure);
		$this->assertTrue($eAction->empty());

		$search = new \Search(['plant' => new \plant\Plant(), 'tool' => new \work\Tool(), 'without' => FALSE]);

		// L'écran se construit sur l'action : il se rend sans elle, et ce qu'il montre se regarde dans Chrome.
		new TreatmentUi()->getYears($eStructure, $eAction, [\Clock::year()], \Clock::year(), $search);

		$this->assertPass();

	}

	/**
	 * Les compléments saisis sur un traitement (heures, délai de rentrée anticipée, stade BBCH) remplissent leurs colonnes du
	 * registre, au format de la notice : HH:MM pour les heures et le délai, deux chiffres pour le stade. Un complément absent
	 * laisse sa cellule vide. Le traitement de série du décor (`seed()`) est relu par le carnet de son année comme le fait l'export.
	 */
	public function testExportComplements(): void {

		if(($decor = $this->seed()) === NULL) {
			return;
		}

		['task' => $eTask, 'structure' => $eStructure, 'action' => $eAction] = $decor;
		$year = (int)substr($eTask['doneDate'] ?? $eTask['doneWeek'], 0, 4);

		// Le décor se pose sans `build()` : le test veut exactement ces valeurs, que le formulaire accepte aussi.
		\series\Task::model()->update($eTask, ['treatmentStart' => '07:05', 'treatmentStop' => '08:30', 'treatmentReentry' => 6, 'treatmentBbch' => 5]);

		$export = $this->getExportLine($eStructure, $eAction, $year, $eTask);

		if($export === NULL) {
			return;
		}

		$this->assertEquals(['07:05', '08:30', '06:00', '05'], [$export[7], $export[8], $export[9], $export[23]], 'heures sans secondes, délai en HH:MM, stade sur deux chiffres');

		// Même dispense : le décor vide trois compléments sur quatre, ce que le formulaire accepte aussi.
		\series\Task::model()->update($eTask, ['treatmentStart' => NULL, 'treatmentStop' => NULL, 'treatmentReentry' => 48, 'treatmentBbch' => NULL]);

		$export = $this->getExportLine($eStructure, $eAction, $year, $eTask);

		if($export === NULL) {
			return;
		}

		$this->assertEquals(['', '', '48:00', ''], [$export[7], $export[8], $export[9], $export[23]], 'sans complément, la cellule reste vide');

	}

	private function getExportLine(\structure\Structure $eStructure, \work\Action $eAction, int $year, \series\Task $eTask): ?array {

		$cTask = TreatmentLib::getBook($eStructure, $eAction, $year, new \Search())['cTask'];

		if($this->assertDecorPresent($cTask->offsetExists($eTask['id']), 'le traitement dans le carnet de son année') === FALSE) {
			return NULL;
		}

		TreatmentLib::fillExport($eStructure, $cTask);

		$lines = array_values(array_filter(new TreatmentUi()->getExport($eStructure, $cTask), fn(array $line) => $line[0] === (string)$eTask['id']));

		// Un traitement du carnet que l'export perdrait est une faute de l'export, pas un décor absent.
		$this->assertEquals(1, count($lines), 'le traitement a sa ligne dans l\'export');

		return $lines[0] ?? NULL;

	}

}
?>
