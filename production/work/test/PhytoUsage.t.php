<?php
namespace work;

/**
 * La fiche d'un produit de traitement (lot L4' de production-finir, planche pf-l4-v3) : la recherche
 * trouve un second nom quelle que soit la casse, et les usages E-Phy se lisent un par culture et par
 * dose, cibles réunies, tant que leur délai avant récolte, leurs zones non traitées et leurs
 * applications ne diffèrent pas (lot L5b-ephy de communaute).
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). Le produit est inventé, pour ne
 * pas dépendre du catalogue que le cron recharge chaque semaine.
 *
 * Lancement : dev/test package=work file=\reference\PhytoUsage
 */
class PhytoUsageTest extends \Test {

	// Les outils vivent dans la base de la structure : elle se connecte avant la première requête, et
	// avant la transaction, dans laquelle une migration ne jouerait pas.
	public function init(): void {

		\structure\StructureLib::connectDatabase(\structure\StructureLib::getById(\structure\FixtureLib::F1), migrate: TRUE);

	}

	public function setUp(): void {
		\reference\Phyto::model()->beginTransaction();
	}

	public function tearDown(): void {
		\reference\Phyto::model()->rollBack();
	}

	private function createProduct(): \reference\Phyto {

		$ePhyto = new \reference\Phyto([
			'amm' => 'TEST'.uniqid(),
			'name' => 'Produit de test '.uniqid(),
			'otherNames' => ['SECOND NOM '.uniqid()],
		]);

		\reference\PhytoLib::create($ePhyto);

		$usages = [
			['Tomate - Aubergine', 'Bactériose(s)', 2.0, 7],
			['Tomate - Aubergine', 'Mildiou(s)', 2.0, 7],
			['Tomate - Aubergine', 'Mildiou(s)', 2.0, 3],
			['Tomate - Aubergine', 'Mildiou(s)', 1.5, 14],
			['Traitements généraux', 'Limaces et escargots', 7.0, NULL],
			['Blé', 'Rouille(s)', 2.0, 30],
		];

		$plantsByCrop = \reference\PhytoUsageLib::getPlantsByCrop();

		foreach($usages as [$crop, $target, $dose, $harvestDelay]) {
			\reference\PhytoUsageLib::create(new \reference\PhytoUsage([
				'product' => $ePhyto,
				'crop' => $crop,
				'treatment' => 'Trt Part.Aer.',
				'target' => $target,
				'dose' => $dose,
				'doseUnit' => 'kg/ha',
				'harvestDelay' => $harvestDelay,
				'plants' => $plantsByCrop[\reference\PhytoUsageLib::getCropKey($crop)] ?? [],
			]));
		}

		return $ePhyto;

	}

	public function testSearch(): void {

		$ePhyto = $this->createProduct();

		$otherName = $ePhyto['otherNames'][0];

		$this->assertEquals([$ePhyto['id']], \reference\PhytoLib::search(mb_strtolower($otherName))->getIds(), 'un second nom en minuscules');
		$this->assertEquals([$ePhyto['id']], \reference\PhytoLib::search($otherName)->getIds());
		$this->assertEquals([], \reference\PhytoLib::search($otherName, organic: TRUE)->getIds(), 'une structure bio ne voit pas un produit que le catalogue ne dit pas utilisable en bio');

		\reference\Phyto::model()->update($ePhyto, ['organic' => TRUE]);

		$this->assertEquals([$ePhyto['id']], \reference\PhytoLib::search($otherName, organic: TRUE)->getIds());

		$this->assertEquals([$ePhyto['id']], \reference\PhytoLib::search($ePhyto['amm'])->getIds(), 'par son AMM');
		$this->assertTrue(\reference\PhytoLib::search('matériel noté à la main')->empty(), 'une saisie accentuée ne se compare pas à l\'AMM, qui est en ascii');

	}

	/**
	 * Signalé en production le 29/09/2026 : « Essenciel » ne trouvait pas ESSEN'CIEL, et l'utilisateur
	 * lisait le lien de saisie manuelle placé sous le champ comme un refus.
	 */
	public function testSearchIgnoresPunctuation(): void {

		$suffix = strtoupper(uniqid());

		$ePhyto = new \reference\Phyto([
			'amm' => 'TEST'.uniqid(),
			'name' => 'ESSEN\'CIEL '.$suffix,
			'otherNames' => ['AURAN-CIEL '.$suffix, 'LIMOIL'],
		]);

		\reference\PhytoLib::create($ePhyto);

		$this->assertEquals([$ePhyto['id']], \reference\PhytoLib::search('Essenciel '.$suffix)->getIds(), 'sans l\'apostrophe');
		$this->assertEquals([$ePhyto['id']], \reference\PhytoLib::search('essen ciel'.$suffix)->getIds(), 'une espace à la place de l\'apostrophe');
		$this->assertEquals([$ePhyto['id']], \reference\PhytoLib::search('auranciel '.mb_strtolower($suffix))->getIds(), 'un second nom sans son tiret, en minuscules');
		$this->assertEquals([], \reference\PhytoLib::search($suffix.'LIMOIL')->getIds(), 'une saisie n\'enjambe pas deux seconds noms');

	}

	/**
	 * La même tolérance vaut pour les produits de la structure : sans elle, « Essenciel » ne trouvait
	 * pas le Essen'ciel déjà noté et le champ ne proposait que de le créer une seconde fois.
	 */
	public function testStructureProductIgnoresPunctuation(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		$suffix = strtoupper(uniqid());

		$eTool = new Tool([
			'structure' => $eStructure,
			'name' => 'Essen\'ciel '.$suffix,
			'action' => new Action(),
			'routineName' => 'phyto',
			'routineValue' => [],
		]);

		ToolLib::create($eTool);

		$this->assertEquals([$eTool['id']], ToolLib::getProductsFromQuery('Essenciel '.$suffix, $eStructure, 'phyto')->getIds(), 'sans l\'apostrophe');
		$this->assertEquals([$eTool['id']], ToolLib::getProductsFromQuery('essen ciel'.mb_strtolower($suffix), $eStructure, 'phyto')->getIds(), 'une espace à la place de l\'apostrophe, en minuscules');
		$this->assertEquals([$eTool['id']], ToolLib::getProductsFromQuery('Essen\'ciel '.$suffix, $eStructure, 'phyto')->getIds(), 'telle qu\'écrite');
		$this->assertEquals([], ToolLib::getProductsFromQuery('Essencielle '.$suffix, $eStructure, 'phyto')->getIds());

	}

	/**
	 * Les espèces partagées tomate et carotte, deux espèces d'une structure, l'une copiée de la tomate
	 * et l'autre sans référence, et la culture « Blé », écartée par CROPS_OUTSIDE.
	 */
	private function getPlants(): \Collection {

		$cPlantShared = \reference\Plant::model()
			->select('id', 'fqn')
			->whereFqn('IN', ['tomate', 'carotte'])
			->getCollection(index: 'fqn');

		$eStructure = new \structure\Structure(['id' => \structure\FixtureLib::F1]);

		return new \Collection([
			1 => $cPlantShared['tomate'],
			2 => $cPlantShared['carotte'],
			3 => new \plant\Plant(['id' => -3, 'fqn' => NULL, 'reference' => $cPlantShared['tomate'], 'structure' => $eStructure]),
			4 => new \plant\Plant(['id' => -4, 'fqn' => NULL, 'reference' => new \reference\Plant(), 'structure' => $eStructure]),
		]);

	}

	public function testGroup(): void {

		$ePhyto = $this->createProduct();

		$cPlant = $this->getPlants();
		$tomato = $cPlant[1]['id'];
		$carrot = $cPlant[2]['id'];

		$usages = [];

		foreach(\reference\PhytoUsageLib::getByProductForPlants($ePhyto, $cPlant) as $ePhytoUsage) {
			$usages[] = [$ePhytoUsage['cropName'], $ePhytoUsage['targets'], $ePhytoUsage['dose'], $ePhytoUsage['harvestDelay'], $ePhytoUsage['cPlant']->getColumn('id')];
		}

		$this->assertEquals([
			['Tomate, aubergine', ['Bactériose', 'mildiou'], 2.0, 7, [$tomato, -3]],
			['Tomate, aubergine', ['Mildiou'], 2.0, 3, [$tomato, -3]],
			['Tomate, aubergine', ['Mildiou'], 1.5, 14, [$tomato, -3]],
			['Traitements généraux', ['Limaces et escargots'], 7.0, NULL, [$tomato, $carrot, -3, -4]],
		], $usages, 'une ligne par culture, par dose et par délai, une copie couverte par son espèce de référence, une espèce sans référence par les seuls traitements généraux, et rien pour une culture hors maraîchage');

	}

	/**
	 * Une zone non traitée, un nombre d'applications ou un écart entre elles qui diffère ne se réunit
	 * pas : chaque usage garde sa ligne et ses valeurs. Les usages qui ne diffèrent que par la cible se
	 * réunissent encore.
	 */
	public function testGroupConditions(): void {

		$ePhyto = new \reference\Phyto(['amm' => 'TEST'.uniqid(), 'name' => 'Produit de test '.uniqid(), 'otherNames' => []]);
		\reference\PhytoLib::create($ePhyto);

		$plants = \reference\PhytoUsageLib::getPlantsByCrop()['tomate, aubergine'];

		$usages = [
			['Bactériose(s)', 5, NULL, NULL, 4, 7],
			['Mildiou(s)', 5, NULL, NULL, 4, 7],
			['Oïdium(s)', 20, NULL, NULL, 4, 7],
			['Pucerons', 5, 5, 20, 4, 7],
			['Acariens', 5, NULL, NULL, 2, 7],
			['Thrips', 5, NULL, NULL, 4, 14],
		];

		foreach($usages as [$target, $zntWater, $zntArthropods, $zntPlants, $applicationMax, $applicationInterval]) {
			\reference\PhytoUsageLib::create(new \reference\PhytoUsage([
				'product' => $ePhyto,
				'crop' => 'Tomate - Aubergine',
				'treatment' => 'Trt Part.Aer.',
				'target' => $target,
				'dose' => 2.0,
				'doseUnit' => 'L/ha',
				'harvestDelay' => 3,
				'zntWater' => $zntWater,
				'zntArthropods' => $zntArthropods,
				'zntPlants' => $zntPlants,
				'applicationMax' => $applicationMax,
				'applicationInterval' => $applicationInterval,
				'plants' => $plants,
			]));
		}

		$rows = [];

		foreach(\reference\PhytoUsageLib::getByProductForPlants($ePhyto, $this->getPlants()) as $ePhytoUsage) {
			$rows[] = [$ePhytoUsage['targets'], $ePhytoUsage['zntWater'], $ePhytoUsage['zntArthropods'], $ePhytoUsage['zntPlants'], $ePhytoUsage['applicationMax'], $ePhytoUsage['applicationInterval']];
		}

		$this->assertEquals([
			[['Acariens'], 5, NULL, NULL, 2, 7],
			[['Bactériose', 'mildiou'], 5, NULL, NULL, 4, 7],
			[['Oïdium'], 20, NULL, NULL, 4, 7],
			[['Pucerons'], 5, 5, 20, 4, 7],
			[['Thrips'], 5, NULL, NULL, 4, 14],
		], $rows, 'cinq lignes, une par jeu de conditions, les cibles réunies sur la seule ligne qu\'elles partagent');

	}

	/**
	 * La dose proposée compte une fois chaque culture : deux lignes de la même culture et de la même dose,
	 * séparées par leur zone non traitée, ne la font pas gagner sur une dose d'une autre culture.
	 */
	public function testDefaultDose(): void {

		$ePhyto = new \reference\Phyto(['amm' => 'TEST'.uniqid(), 'name' => 'Produit de test '.uniqid(), 'otherNames' => []]);
		\reference\PhytoLib::create($ePhyto);

		$plantsByCrop = \reference\PhytoUsageLib::getPlantsByCrop();

		foreach([['Tomate - Aubergine', 2.0, 5], ['Tomate - Aubergine', 2.0, 20], ['Traitements généraux', 1.0, NULL]] as [$crop, $dose, $zntWater]) {
			\reference\PhytoUsageLib::create(new \reference\PhytoUsage([
				'product' => $ePhyto,
				'crop' => $crop,
				'treatment' => 'Trt Part.Aer.',
				'target' => 'Mildiou(s)',
				'dose' => $dose,
				'doseUnit' => 'L/ha',
				'harvestDelay' => NULL,
				'zntWater' => $zntWater,
				'plants' => $plantsByCrop[\reference\PhytoUsageLib::getCropKey($crop)],
			]));
		}

		$cPhytoUsage = \reference\PhytoUsageLib::getByProductForPlants($ePhyto, $this->getPlants());

		$this->assertEquals(3, $cPhytoUsage->count(), 'les deux zones non traitées font deux lignes');
		$this->assertEquals(['dose' => 1.0, 'unit' => 'L/ha'], \reference\PhytoUsageLib::getDefaultDose($cPhytoUsage), 'une dose par culture, la plus basse à égalité');

		$this->assertEquals(['dose' => 1.5, 'unit' => 'kg/ha'], \reference\PhytoUsageLib::getDefaultDose(\reference\PhytoUsageLib::getByProductForPlants($this->createProduct(), $this->getPlants())), 'la dose d\'avant la séparation des délais');

	}

	public function testPlantsByCrop(): void {

		$plantsByCrop = \reference\PhytoUsageLib::getPlantsByCrop();

		$ids = \reference\Plant::model()
			->select('id')
			->whereFqn('IN', ['tomate', 'aubergine'])
			->sort(['id' => SORT_ASC])
			->getColumn('id');

		$this->assertEquals(2, count($ids));
		$this->assertEquals($ids, $plantsByCrop['tomate, aubergine'], 'les espèces de la table, en ids triés');
		$this->assertEquals(\reference\Plant::model()->count(), count($plantsByCrop['traitements généraux']), 'toutes les espèces partagées');
		$this->assertFalse(array_key_exists('blé', $plantsByCrop), 'une culture écartée ne reçoit rien');

	}

	public function testUpdatePlants(): void {

		$ePhyto = new \reference\Phyto(['amm' => 'TEST'.uniqid(), 'name' => 'Produit de test '.uniqid(), 'otherNames' => []]);
		\reference\PhytoLib::create($ePhyto);

		$crop = 'Culture inventée '.uniqid();

		foreach(['Tomate - Aubergine', $crop] as $usageCrop) {
			\reference\PhytoUsageLib::create(new \reference\PhytoUsage([
				'product' => $ePhyto,
				'crop' => $usageCrop,
				'treatment' => 'Trt Part.Aer.',
				'target' => 'Mildiou(s)',
				'dose' => 1.0,
				'doseUnit' => 'kg/ha',
				'harvestDelay' => NULL,
			]));
		}

		$this->assertEquals([$crop], \reference\PhytoUsageLib::updatePlants(), 'la culture que la table ne déclare pas est rendue');

		$plants = \reference\PhytoUsage::model()
			->select('crop', 'plants')
			->whereProduct($ePhyto)
			->getColumn('plants', index: 'crop');

		$this->assertEquals(\reference\PhytoUsageLib::getPlantsByCrop()['tomate, aubergine'], $plants['Tomate - Aubergine'], 'le recalcul pose les espèces de la table');
		$this->assertEquals([], $plants[$crop], 'une culture non déclarée reste sans espèce');

	}

	public function testDefaultUnit(): void {

		$ePhyto = $this->createProduct();

		$this->assertEquals('kg/ha', \reference\PhytoUsageLib::getDefaultUnit($ePhyto));

		foreach(['L/ha', 'L/ha', 'L/ha', 'L/ha', 'L/ha', 'L/ha', 'L/ha', 'g/hL'] as $unit) {
			\reference\PhytoUsageLib::create(new \reference\PhytoUsage([
				'product' => $ePhyto,
				'crop' => 'Vigne',
				'treatment' => 'Trt Part.Aer.',
				'target' => 'Mildiou(s)',
				'dose' => 1.0,
				'doseUnit' => $unit,
				'harvestDelay' => NULL,
			]));
		}

		$this->assertEquals('L/ha', \reference\PhytoUsageLib::getDefaultUnit($ePhyto), 'l\'unité la plus fréquente, toutes cultures confondues');

		$ePhytoEmpty = new \reference\Phyto(['amm' => 'TEST'.uniqid(), 'name' => 'Sans usage '.uniqid(), 'otherNames' => []]);
		\reference\PhytoLib::create($ePhytoEmpty);

		$this->assertEquals(NULL, \reference\PhytoUsageLib::getDefaultUnit($ePhytoEmpty));

	}

	public function testWithdrawn(): void {

		$products = implode("\n", [
			'type produit;numero AMM;nom produit;seconds noms commerciaux;titulaire;type commercial;gamme usage;mentions autorisees;restrictions usage;restrictions usage libelle;Substances actives;fonctions;formulations;Etat d’autorisation;Date de retrait du produit;Date de première autorisation;Numéro AMM du produit de référence;Nom du produit de référence;',
			'PPP;1000001;AUTORISE;;;;;Utilisable en agriculture biologique;;;;Fongicide;;AUTORISE;;;;;',
			'PPP;1000002;RETIRE UTILISABLE;;;;;;;;;Fongicide;;RETIRE;15/07/2025;;;;',
			'PPP;1000003;RETIRE PASSE;;;;;;;;;Fongicide;;RETIRE;01/02/2016;;;;',
			'PPP;1000004;RETIRE SANS DATE;;;;;;;;;Fongicide;;RETIRE;01/02/2016;;;;',
			'ADJUVANT;1000005;HORS TYPE;;;;;;;;;;;AUTORISE;;;;;',
		]);

		$usages = implode("\n", [
			'numero AMM;nom produit;identifiant usage; date decision;stade cultural min (BBCH);tade cultural max (BBCH);etat usage;dose retenue;dose retenue unite;delai avant recolte jour;delai avant recolte bbch;nombre max d\'application;date fin distribution;date fin utilisation;condition emploi;ZNT aquatique (en m);ZNT arthropodes non cibles (en m);ZNT plantes non cibles (en m);mentions autorisees;intervalle minimum entre applications (jour);',
			'1000001;AUTORISE;Tomate*Trt Part.Aer.*Mildiou(s);;;;Autorisé;2;kg/ha;3;;;;;;;;;;;',
			'1000001;AUTORISE;Blé*Trt Part.Aer.*Rouille(s);;;;Retrait;2;kg/ha;3;;;;;;;;;;;',
			'1000002;RETIRE UTILISABLE;Tomate*Trt Part.Aer.*Mildiou(s);;;;Retrait;2;kg/ha;3;;;15/01/2026;15/01/2027;;;;;;;',
			'1000002;RETIRE UTILISABLE;Vigne*Trt Part.Aer.*Mildiou(s);;;;Retrait;2;kg/ha;3;;;15/01/2026;15/03/2027;;;;;;;',
			'1000002;RETIRE UTILISABLE;Blé*Trt Part.Aer.*Rouille(s);;;;Retrait;2;kg/ha;3;;;15/01/2020;15/01/2021;;;;;;;',
			'1000003;RETIRE PASSE;Tomate*Trt Part.Aer.*Mildiou(s);;;;Retrait;2;kg/ha;3;;;01/02/2016;01/02/2017;;;;;;;',
			'1000004;RETIRE SANS DATE;Tomate*Trt Part.Aer.*Mildiou(s);;;;Retrait;2;kg/ha;3;;;;;;;;;;;',
		]);

		$read = fn(string $method, ...$arguments) => new \ReflectionMethod(\reference\PhytoLib::class, $method)->invoke(NULL, ...$arguments);

		$cataloguedProducts = $read('readProducts', $products);

		$this->assertEquals(['1000001', '1000002', '1000003', '1000004'], array_map(strval(...), array_keys($cataloguedProducts)), 'les retirés sont lus, pas ce qui sort des types');
		$this->assertEquals([\reference\Phyto::AUTHORIZED, \reference\Phyto::WITHDRAWN], [$cataloguedProducts['1000001']['status'], $cataloguedProducts['1000002']['status']]);

		[$cataloguedUsages, $usableUntil] = $read('readUsages', $usages, $cataloguedProducts, '2026-09-27');

		$this->assertEquals(['1000002' => '2027-03-15'], $usableUntil, 'la plus tardive des fins d\'utilisation, et rien pour un retiré dont les usages sont passés ou sans date');
		$this->assertEquals(['Tomate', 'Vigne'], array_column($cataloguedUsages['1000002'], 'crop'), 'un retiré ne garde que ses usages encore utilisables');
		$this->assertEquals(['Tomate'], array_column($cataloguedUsages['1000001'], 'crop'), 'un autorisé ne garde que ses usages autorisés');

		$this->assertEquals('AMM retirée, utilisable jusqu\'au 15/03/2027', RoutineUi::getPhytoWithdrawn('1000002', new \reference\Phyto(['status' => \reference\Phyto::WITHDRAWN, 'usableUntil' => '2027-03-15'])));
		$this->assertEquals('AMM retirée', RoutineUi::getPhytoWithdrawn('1000003', new \reference\Phyto()), 'une AMM qui n\'est plus au catalogue');
		$this->assertEquals(NULL, RoutineUi::getPhytoWithdrawn(NULL, new \reference\Phyto()), 'un produit saisi hors catalogue');
		$this->assertEquals(NULL, RoutineUi::getPhytoWithdrawn('1000001', new \reference\Phyto(['status' => \reference\Phyto::AUTHORIZED, 'usableUntil' => NULL])));

	}

	/**
	 * Ce que la fiche affiche en plus des doses, lu dans trois fichiers de la publication : les mentions
	 * du produit, les zones non traitées et les applications d'un usage, et le délai de rentrée écrit en
	 * texte libre dans les conditions d'emploi. Les lignes sont celles du catalogue du 01/12/2026.
	 */
	public function testReadConditions(): void {

		$products = implode("\n", [
			'type produit;numero AMM;nom produit;seconds noms commerciaux;titulaire;type commercial;gamme usage;mentions autorisees;restrictions usage;restrictions usage libelle;Substances actives;fonctions;formulations;Etat d’autorisation;Date de retrait du produit;Date de première autorisation;Numéro AMM du produit de référence;Nom du produit de référence;',
			'PPP;1000001;BIOCONTROLE;;;;;Liste biocontrôle | Produit à faible risque article 47 | Utilisable en agriculture biologique;;;;Fongicide;;AUTORISE;;;;;',
			'PPP;1000002;SANS MENTION;;;;;;;;;Fongicide;;AUTORISE;;;;;',
		]);

		$usages = implode("\n", [
			'numero AMM;nom produit;identifiant usage; date decision;stade cultural min (BBCH);tade cultural max (BBCH);etat usage;dose retenue;dose retenue unite;delai avant recolte jour;delai avant recolte bbch;nombre max d\'application;date fin distribution;date fin utilisation;condition emploi;ZNT aquatique (en m);ZNT arthropodes non cibles (en m);ZNT plantes non cibles (en m);mentions autorisees;intervalle minimum entre applications (jour);',
			'1000001;BIOCONTROLE;Tomate*Trt Part.Aer.*Mildiou(s);;;;Autorisé;2;kg/ha;3;;4;;;;5.0;20.0;50.0;;7.0;',
			'1000002;SANS MENTION;Tomate*Trt Part.Aer.*Mildiou(s);;;;Autorisé;2;kg/ha;3;;;;;;;;;;;',
		]);

		$conditions = implode("\n", [
			'type produit;numero AMM;nom produit;catégorie de condition d’emploi;condition d’emploi libelle;',
			'PPP;2000001;SIMPLE;Délai de rentrée;Condition: - 48 heures;',
			'PPP;2000001;SIMPLE;Protection de l\'opérateur;Condition: Porter des gants.;',
			'PPP;2000002;DOUBLE;Délai de rentrée;Condition: - 6 heures pour les usages en plein champ et 8 heures pour les applications en milieu fermé;',
			'PPP;2000003;SECHAGE;Délai de rentrée;Condition: Délai de rentrée : attendre Le séchage complet de la zone traitée.;',
			'PPP;2000004;MEME DELAI;Délai de rentrée;Condition: - Délai de rentrée : 48 heures en application de l\'arrêté du 12 septembre 2006.;',
			'PPP;2000004;MEME DELAI;Délai de rentrée;Condition:  - Délai de rentrée de 48 heures;',
			'PPP;2000005;DEUX DELAIS;Délai de rentrée;Condition: - 48 heures;',
			'PPP;2000005;DEUX DELAIS;Délai de rentrée;Condition: - 6 heures;',
			'PPP;2000006;ASSOCIE;Délai de rentrée;Condition: - Selon le produit phytopharmaceutique associé, mais au minimum 24 heures.;',
		]);

		$read = fn(string $method, ...$arguments) => new \ReflectionMethod(\reference\PhytoLib::class, $method)->invoke(NULL, ...$arguments);

		$cataloguedProducts = $read('readProducts', $products);

		$this->assertEquals([TRUE, TRUE, TRUE], [$cataloguedProducts['1000001']['biocontrol'], $cataloguedProducts['1000001']['lowRisk'], $cataloguedProducts['1000001']['organic']], 'trois mentions de la même colonne');
		$this->assertEquals([FALSE, FALSE], [$cataloguedProducts['1000002']['biocontrol'], $cataloguedProducts['1000002']['lowRisk']]);

		[$cataloguedUsages] = $read('readUsages', $usages, $cataloguedProducts, '2026-12-01');

		$columns = ['zntWater', 'zntArthropods', 'zntPlants', 'applicationMax', 'applicationInterval'];

		$this->assertEquals([5, 20, 50, 4, 7], array_values(array_intersect_key($cataloguedUsages['1000001'][0], array_flip($columns))), 'les décimaux du catalogue en entiers');
		$this->assertEquals([NULL, NULL, NULL, NULL, NULL], array_values(array_intersect_key($cataloguedUsages['1000002'][0], array_flip($columns))), 'une valeur absente reste vide, jamais 0');

		$reentries = $read('readReentries', $conditions);

		$this->assertEquals([
			'2000001' => ['reentryDelay' => 48, 'reentryDelayClosed' => NULL, 'reentryCondition' => NULL],
			'2000002' => ['reentryDelay' => 6, 'reentryDelayClosed' => 8, 'reentryCondition' => NULL],
			'2000003' => ['reentryDelay' => NULL, 'reentryDelayClosed' => NULL, 'reentryCondition' => 'Attendre Le séchage complet de la zone traitée.'],
			'2000004' => ['reentryDelay' => 48, 'reentryDelayClosed' => NULL, 'reentryCondition' => NULL],
			'2000005' => ['reentryDelay' => NULL, 'reentryDelayClosed' => NULL, 'reentryCondition' => '48 heures. 6 heures.'],
			'2000006' => ['reentryDelay' => NULL, 'reentryDelayClosed' => NULL, 'reentryCondition' => 'Selon le produit phytopharmaceutique associé, mais au minimum 24 heures.'],
		], $reentries, 'en heures quand le texte ne dit qu\'elles, sinon le texte, et deux lignes qui se contredisent gardent leurs deux textes');

	}

	public function testLabel(): void {

		$this->assertEquals('Tomate, aubergine', \reference\PhytoUsageLib::getLabel('Tomate - Aubergine'));
		$this->assertEquals('Mildiou', \reference\PhytoUsageLib::getLabel('Mildiou(s)'));
		$this->assertEquals('Mousses, lichens, algues', \reference\PhytoUsageLib::getLabel('Mousses, lichens, algues (1)'));
		$this->assertEquals('Locx Struct. Matér. (POV...)', \reference\PhytoUsageLib::getLabel('Locx Struct. Matér. (POV...)'), 'une parenthèse qui n\'est ni un pluriel ni un renvoi reste');

	}

}
?>
