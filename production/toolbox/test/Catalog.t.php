<?php
namespace toolbox;

/**
 * Les produits autorisés (lot F4 de production-finir, planche pf-catalogue-phyto) : une cible réunit
 * les intitulés que le catalogue sépare, la liste ne garde que les produits autorisés hors gamme
 * amateur, se range par substance du plus fourni au moins fourni, compte une fois le produit à deux
 * substances, et reconnaît les produits que la structure a déjà.
 *
 * Isolation : la transaction de `TransactionTest`, annulée après chaque méthode. Les produits et leur cible sont
 * inventés, pour ne pas dépendre du catalogue que le cron recharge chaque semaine.
 *
 * Lancement : dev/test package=toolbox file=Catalog
 */
class CatalogTest extends \dev\TransactionTest {

	/**
	 * La structure, sa base connectée : ses espèces, ses actions et son matériel y vivent. La migration
	 * de la dev l'a déjà mise à jour, et une migration ne jouerait pas dans la transaction du cas.
	 */
	private static function connect(\structure\Structure $eStructure): \structure\Structure {

		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		return $eStructure;

	}

	protected function getTransactionModel(): \ModuleModel {
		return \reference\Phyto::model();
	}

	private function getStructure(): \structure\Structure {

		return self::connect(\structure\StructureLib::getById(
			\structure\Feature::model()
				->sort(['id' => SORT_ASC])
				->getValue('structure')
		));

	}

	/**
	 * Cinq produits sur une cible inventée : deux au soufre, un au cuivre et au soufre, un amateur et
	 * un retiré, qui ne doivent jamais paraître. Le mixte porte deux fonctions dans la même colonne,
	 * dont une inventée, pour qu'un filtre par fonction ne ramène que lui. Le premier au soufre est seul
	 * en biocontrôle, et seuls ses usages fixent une zone non traitée aquatique.
	 */
	private function createProducts(string $target, string $function = 'Fongicide'): array {

		$sulphur = ['international' => 'sulphur', 'name' => 'soufre'];
		$copper = ['international' => 'copper', 'name' => 'cuivre'];

		$products = [
			'soufreA' => [[$sulphur], TRUE, FALSE, \reference\Phyto::AUTHORIZED, [[2.0, 3, 5], [3.0, 5, 20]]],
			'soufreB' => [[$sulphur], FALSE, FALSE, \reference\Phyto::AUTHORIZED, [[1.0, NULL, NULL]]],
			'mixte' => [[$copper, $sulphur], TRUE, FALSE, \reference\Phyto::AUTHORIZED, [[4.0, 1, NULL]]],
			'amateur' => [[$sulphur], FALSE, TRUE, \reference\Phyto::AUTHORIZED, [[1.0, 1, NULL]]],
			'retire' => [[$sulphur], TRUE, FALSE, \reference\Phyto::WITHDRAWN, [[1.0, 1, NULL]]],
		];

		$created = [];

		foreach($products as $key => [$substances, $organic, $amateur, $status, $usages]) {

			$ePhyto = new \reference\Phyto([
				'amm' => 'TEST'.uniqid(),
				'name' => 'PRODUIT '.strtoupper($key).' '.uniqid(),
				'otherNames' => [],
				'functions' => ($key === 'mixte') ? 'Fongicide, '.$function : 'Fongicide',
				'organic' => $organic,
				'amateur' => $amateur,
				'substances' => $substances,
				'biocontrol' => ($key === 'soufreA'),
				'status' => $status,
			]);

			\reference\PhytoLib::create($ePhyto);

			foreach($usages as $position => [$dose, $harvestDelay, $zntWater]) {
				\reference\PhytoUsageLib::create(new \reference\PhytoUsage([
					'product' => $ePhyto,
					'crop' => 'Tomate - Aubergine',
					'treatment' => 'Trt Part.Aer.',
					// Le second usage porte l'intitulé à renvoi de note, que la cible doit réunir au premier.
					'target' => ($position === 0) ? $target.'(s)' : $target.' (1)',
					'dose' => $dose,
					'doseUnit' => 'kg/ha',
					'harvestDelay' => $harvestDelay,
					'zntWater' => $zntWater,
					'plants' => [],
				]));
			}

			$created[$key] = $ePhyto;

		}

		return $created;

	}

	public function testProducts(): void {

		$eStructure = $this->getStructure();
		$target = 'Cible de test '.uniqid();

		$products = $this->createProducts($target);

		$filters = CatalogLib::getFilters($eStructure, ['target' => $target, 'organic' => '0']);

		$this->assertEquals($target, $filters['target'], 'la cible lue sans pluriel ni renvoi de note doit être reconnue');

		$result = CatalogLib::getProducts($eStructure, $filters);

		$this->assertEquals(3, $result['count'], 'le produit à deux substances compte une fois, l\'amateur et le retiré sont écartés');
		$this->assertEquals(['soufre', 'cuivre'], array_column($result['groups'], 'name'), 'du groupe le plus fourni au moins fourni');
		$this->assertEquals(3, $result['groups'][0]['cPhyto']->count(), 'le mixte paraît aussi sous le soufre');

		$ePhytoA = $result['groups'][0]['cPhyto']->find(fn($e) => $e['id'] === $products['soufreA']['id'])->first();
		$this->assertEquals([], $ePhytoA['crops'], 'aucune culture du produit ne couvre une espèce de la structure');
		$this->assertEquals(['names' => ['Tomate, aubergine'], 'doses' => ['kg/ha' => [2.0, 3.0]], 'harvestDelays' => [3, 5], 'zntWaters' => [5, 20]], $ePhytoA['cropsOther'], 'les deux intitulés de la cible sont réunis, leurs zones non traitées en plage');
		$this->assertTrue($ePhytoA['organic']);
		$this->assertTrue($ePhytoA['biocontrol']);
		$this->assertEquals(NULL, $ePhytoA['tool']);
		$this->assertEquals(NULL, $ePhytoA['zntWaterShared'], 'deux zones non traitées différentes ne se disent pas pour le produit');

		$ePhytoB = $result['groups'][0]['cPhyto']->find(fn($e) => $e['id'] === $products['soufreB']['id'])->first();
		$this->assertEquals([], $ePhytoB['cropsOther']['harvestDelays'], 'sans délai dans le catalogue, aucun délai');
		$this->assertEquals([], $ePhytoB['cropsOther']['zntWaters'], 'sans zone non traitée dans le catalogue, aucune');
		$this->assertFalse($ePhytoB['biocontrol']);
		$this->assertEquals(NULL, $ePhytoB['zntWaterShared'], 'sans zone non traitée, rien pour le produit');

		$filters = CatalogLib::getFilters($eStructure, ['target' => $target, 'organic' => '1']);
		$this->assertEquals(2, CatalogLib::getProducts($eStructure, $filters)['count'], 'le filtre bio écarte le produit conventionnel');

		$filters = CatalogLib::getFilters($eStructure, ['target' => $target, 'product' => $products['amateur']['amm'], 'organic' => '0']);
		$this->assertTrue($filters['product']->empty(), 'un produit amateur ne peut pas être posé en critère');

	}

	/**
	 * Le chiffre annoncé sans compte est celui de la liste sans critère. Le catalogue que le cron recharge porte
	 * d'autres produits : seul l'écart se juge. Un produit sans usage n'y paraît pas plus que l'amateur et le retiré.
	 */
	public function testCountAuthorized(): void {

		$eStructure = $this->getStructure();

		$count = CatalogLib::countAuthorized();

		$this->createProducts('Cible de test '.uniqid());

		\reference\PhytoLib::create(new \reference\Phyto([
			'amm' => 'TEST'.uniqid(),
			'name' => 'PRODUIT SANS USAGE '.uniqid(),
			'otherNames' => [],
			'functions' => 'Fongicide',
			'organic' => FALSE,
			'amateur' => FALSE,
			'substances' => [],
			'status' => \reference\Phyto::AUTHORIZED,
		]));

		$this->assertEquals($count + 3, CatalogLib::countAuthorized(), 'trois produits de plus, sans l\'amateur, le retiré ni le produit sans usage');

		$filters = CatalogLib::getFilters($eStructure, ['organic' => '0']);

		$this->assertEquals(CatalogLib::getProducts($eStructure, $filters)['count'], CatalogLib::countAuthorized(), 'le même nombre que la liste sans critère');

	}

	/**
	 * Piste C de pf-catalogue-usage : une culture qui couvre une espèce de la structure prend sa ligne,
	 * avec sa dose, son délai et ses autres cibles ; une cible qui n'est pas celle posée n'entre ni dans
	 * la dose ni dans le délai ; les autres cultures se résument en plages.
	 */
	public function testProductsGrownFirst(): void {

		$eStructure = $this->getStructure();
		$target = 'Cible de test '.uniqid();

		$grown = new \ReflectionMethod(CatalogLib::class, 'getGrown')->invoke(NULL, $eStructure);
		$this->assertTrue($grown !== [], 'la structure du test doit cultiver au moins une espèce');

		$products = $this->createProducts($target);

		foreach([[$target, 5.0, 7, 50], ['Autre cible', 9.0, 30, NULL]] as [$usageTarget, $dose, $harvestDelay, $zntWater]) {
			\reference\PhytoUsageLib::create(new \reference\PhytoUsage([
				'product' => $products['soufreA'],
				'crop' => 'Oignon',
				'treatment' => 'Trt Part.Aer.',
				'target' => $usageTarget,
				'dose' => $dose,
				'doseUnit' => 'L/ha',
				'harvestDelay' => $harvestDelay,
				'zntWater' => $zntWater,
				'plants' => [$grown[0]],
			]));
		}

		$filters = CatalogLib::getFilters($eStructure, ['target' => $target, 'organic' => '0']);
		$ePhytoA = CatalogLib::getProducts($eStructure, $filters)['groups'][0]['cPhyto']->find(fn($e) => $e['id'] === $products['soufreA']['id'])->first();

		$this->assertEquals([[
			'name' => 'Oignon',
			'plant' => 'oignon',
			'targets' => ['Autre cible'],
			'doses' => ['L/ha' => [5.0, 5.0]],
			'harvestDelays' => [7, 7],
			'zntWaters' => [50, 50],
		]], $ePhytoA['crops'], 'la cible posée donne la dose, le délai et la zone non traitée, l\'autre ne fait que se nommer');
		$this->assertEquals(['Tomate, aubergine'], $ePhytoA['cropsOther']['names']);

		$filters = CatalogLib::getFilters($eStructure, ['organic' => '0']);
		$filters['product'] = $products['soufreA'];
		$ePhytoA = CatalogLib::getProducts($eStructure, $filters)['groups'][0]['cPhyto']->first();

		$this->assertEquals([$target, 'Autre cible'], $ePhytoA['crops'][0]['targets'], 'sans cible posée, la culture porte toutes les siennes');
		$this->assertEquals(['L/ha' => [5.0, 9.0]], $ePhytoA['crops'][0]['doses']);
		$this->assertEquals([7, 30], $ePhytoA['crops'][0]['harvestDelays']);

	}

	/**
	 * Une zone non traitée que tous les usages retenus d'un produit fixent à l'identique se dit une fois pour le
	 * produit, dans la liste comme dans la fiche ; un usage qui n'en fixe pas, ou en fixe une autre, l'empêche. Les
	 * applications suivent la même règle dans la fiche.
	 */
	public function testZntShared(): void {

		$eStructure = $this->getStructure();
		$target = 'Cible de test '.uniqid();
		$products = $this->createProducts($target);
		$grown = new \ReflectionMethod(CatalogLib::class, 'getGrown')->invoke(NULL, $eStructure);

		$ePhyto = new \reference\Phyto([
			'amm' => 'TEST'.uniqid(),
			'name' => 'PRODUIT ZNT '.uniqid(),
			'otherNames' => [],
			'functions' => 'Fongicide',
			'organic' => FALSE,
			'amateur' => FALSE,
			'substances' => [['international' => 'sulphur', 'name' => 'soufre']],
			'biocontrol' => FALSE,
			'status' => \reference\Phyto::AUTHORIZED,
		]);

		\reference\PhytoLib::create($ePhyto);

		foreach(['Tomate', 'Oignon'] as $crop) {
			\reference\PhytoUsageLib::create(new \reference\PhytoUsage([
				'product' => $ePhyto,
				'crop' => $crop,
				'treatment' => 'Trt Part.Aer.',
				'target' => $target,
				'dose' => 1.0,
				'doseUnit' => 'L/ha',
				'harvestDelay' => 3,
				'zntWater' => 20,
				'zntArthropods' => 5,
				'applicationMax' => 2,
				'applicationInterval' => ($crop === 'Tomate') ? 7 : 10,
				'plants' => [$grown[0]],
			]));
		}

		$filters = CatalogLib::getFilters($eStructure, ['target' => $target, 'organic' => '0']);
		$result = CatalogLib::getProducts($eStructure, $filters);

		$shared = [];
		foreach($result['groups'] as $group) {
			foreach($group['cPhyto'] as $ePhytoListed) {
				$shared[$ePhytoListed['id']] = $ePhytoListed['zntWaterShared'];
			}
		}

		$this->assertEquals(20, $shared[$ePhyto['id']], 'la même zone non traitée sur tous les usages se dit pour le produit');
		$this->assertEquals(NULL, $shared[$products['soufreA']['id']], 'deux zones différentes ne se disent pas pour le produit');

		$ePhytoProduct = CatalogLib::getProduct($eStructure, $ePhyto['amm'], new \reference\Plant());
		$ePhytoUsageShared = $ePhytoProduct['zntShared'];
		$this->assertEquals([20, 5, NULL], [$ePhytoUsageShared['zntWater'], $ePhytoUsageShared['zntArthropods'], $ePhytoUsageShared['zntPlants']], 'la fiche dit en tête les zones communes à tous ses usages');
		$this->assertTrue($ePhytoProduct['applicationsShared']->empty(), 'deux écarts entre applications différents se disent sur les rangs');

		$znt = ['zntWater', 'zntArthropods', 'zntPlants'];
		$usage = fn(?int $water, ?int $arthropods) => new \reference\PhytoUsage(['zntWater' => $water, 'zntArthropods' => $arthropods, 'zntPlants' => NULL]);

		$this->assertTrue(CatalogLib::getShared(new \Collection([$usage(20, 5), $usage(20, NULL)]), $znt)->empty(), 'une zone fixée par un usage et pas par l\'autre empêche de la dire en tête');
		$this->assertTrue(CatalogLib::getShared(new \Collection([$usage(NULL, NULL), $usage(NULL, NULL)]), $znt)->empty(), 'sans zone non traitée, rien en tête');
		$this->assertTrue(CatalogLib::getShared(new \Collection(), $znt)->empty(), 'sans usage, rien en tête');

		$applications = fn(?int $max, ?int $interval) => new \reference\PhytoUsage(['applicationMax' => $max, 'applicationInterval' => $interval]);

		$this->assertEquals(3, CatalogLib::getShared(new \Collection([$applications(3, NULL), $applications(3, NULL)]), ['applicationMax', 'applicationInterval'])['applicationMax'], 'les mêmes applications sur tous les usages se disent en tête');
		$this->assertTrue(CatalogLib::getShared(new \Collection([$applications(3, 7), $applications(3, NULL)]), ['applicationMax', 'applicationInterval'])->empty(), 'un écart fixé par un usage et pas par l\'autre se dit sur les rangs');

	}

	/**
	 * La communauté sert le catalogue sans structure (lot L5b de communaute) : ni filtre bio d'office, ni espèce
	 * cultivée, ni produit de la structure. La fiche range l'espèce cherchée en tête et les autres cultures de la
	 * structure ensuite ; celle d'un produit retiré nomme les cultures de ses usages restants ; un produit amateur
	 * n'en a pas.
	 */
	public function testWithoutStructure(): void {

		$target = 'Cible de test '.uniqid();
		$products = $this->createProducts($target);

		$filters = CatalogLib::getFilters(new \structure\Structure(), ['target' => $target]);
		$this->assertFalse($filters['organic'], 'sans structure, le filtre bio n\'est pas posé d\'office');

		$result = CatalogLib::getProducts(new \structure\Structure(), $filters);
		$this->assertEquals(3, $result['count'], 'les trois produits autorisés hors amateur');

		foreach($result['groups'] as $group) {
			foreach($group['cPhyto'] as $ePhyto) {
				$this->assertEquals(NULL, $ePhyto['tool'], 'aucun produit de structure');
				$this->assertEquals([], $ePhyto['crops'], 'aucune culture n\'est celle d\'une structure');
			}
		}

		$this->assertEquals(['Tomate, aubergine'], CatalogLib::getProduct(new \structure\Structure(), $products['retire']['amm'], new \reference\Plant())['crops'], 'un produit retiré nomme ses cultures restantes');
		$this->assertTrue(CatalogLib::getProduct(new \structure\Structure(), $products['amateur']['amm'], new \reference\Plant())->empty(), 'un produit amateur n\'a pas de fiche');

	}

	/**
	 * Les deux choix du bio se changent d'un clic, à chaque entrée du catalogue : chaque lien porte sa valeur et garde
	 * les critères posés, et seul le choix en cours est marqué. Les critères sont relus par l'adresse du lien.
	 */
	public function testOrganicChoices(): void {

		$target = 'Cible de test '.uniqid();
		$function = 'Fonction'.uniqid();
		$eStructure = $this->getStructure();

		$products = $this->createProducts($target, $function);

		$ePlant = \reference\Plant::model()
			->select('fqn')
			->whereStatus(\reference\Plant::ACTIVE)
			->get();

		$criteria = ['plant' => $ePlant['fqn'], 'target' => $target, 'function' => $function, 'product' => $products['mixte']['amm']];

		$entries = [
			[new CatalogUi(), $eStructure, CatalogUi::url($eStructure)],
			[new CatalogUi('/page', '/liste', add: FALSE), new \structure\Structure(), '/liste'],
		];

		foreach($entries as [$uiCatalog, $eStructureEntry, $path]) {

			foreach(['0', '1'] as $organic) {

				$filters = CatalogLib::getFilters($eStructureEntry, $criteria + ['organic' => $organic]);
				$html = $uiCatalog->get($eStructureEntry, $filters, CatalogLib::getProducts($eStructureEntry, $filters), 0);
				$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);

				$choices = [];

				foreach($document->querySelectorAll('a.util-filter-option') as $link) {

					$url = parse_url($link->getAttribute('href'));
					parse_str($url['query'], $query);

					$this->assertEquals($path, $url['path'], 'le choix reste sur la liste de son entrée');
					$this->assertEquals($criteria, array_intersect_key($query, $criteria), 'les critères posés restent');

					$choices[$query['organic']] = $link->classList->contains('is-selected');

				}

				$this->assertEquals(['0' => $organic === '0', '1' => $organic === '1'], $choices, 'deux choix, celui en cours marqué, sous '.$path.' avec organic='.$organic);

			}

		}

	}

	public function testProductSearchedFirst(): void {

		$eStructure = $this->getStructure();
		$products = $this->createProducts('Cible de test '.uniqid());

		$grown = new \ReflectionMethod(CatalogLib::class, 'getGrown')->invoke(NULL, $eStructure);

		$ePlant = \reference\Plant::model()
			->select('id', 'fqn', 'name')
			->whereId('NOT IN', $grown)
			->whereStatus(\reference\Plant::ACTIVE)
			->get();

		if($this->assertDecorPresent($grown !== [] and $ePlant->notEmpty(), 'une espèce cultivée par la structure et une autre qu\'elle ne cultive pas') === FALSE) {
			return;
		}

		foreach([['Oignon', $grown[0]], ['Laitue', $ePlant['id']]] as [$crop, $plant]) {
			\reference\PhytoUsageLib::create(new \reference\PhytoUsage([
				'product' => $products['soufreB'],
				'crop' => $crop,
				'treatment' => 'Trt Part.Aer.',
				'target' => 'Mildiou',
				'dose' => 1.0,
				'doseUnit' => 'L/ha',
				'harvestDelay' => 3,
				'plants' => [$plant],
			]));
		}

		$ePhyto = CatalogLib::getProduct($eStructure, $products['soufreB']['amm'], $ePlant);

		$this->assertEquals(['Laitue'], array_values($ePhyto['cPhytoUsage']->getColumn('cropName')), 'l\'espèce cherchée en tête');
		$this->assertEquals(['Oignon'], array_values($ePhyto['cPhytoUsageOther']->getColumn('cropName')), 'les cultures de la structure ensuite');

	}

	public function testFunction(): void {

		$eStructure = $this->getStructure();
		$target = 'Cible de test '.uniqid();
		$function = 'Fonction'.uniqid();

		$products = $this->createProducts($target, $function);

		$filters = CatalogLib::getFilters($eStructure, ['function' => $function, 'organic' => '0']);
		$this->assertEquals($function, $filters['function'], 'une fonction portée en seconde position de la colonne est reconnue');

		$result = CatalogLib::getProducts($eStructure, $filters);
		$this->assertEquals(1, $result['count'], 'seul le mixte porte la fonction');
		$this->assertEquals($products['mixte']['id'], $result['groups'][0]['cPhyto']->first()['id']);

		$filters = CatalogLib::getFilters($eStructure, ['function' => 'Fonction qui n\'existe pas', 'organic' => '0']);
		$this->assertEquals(NULL, $filters['function'], 'une fonction inconnue est ignorée');

		$filters = CatalogLib::getFilters($eStructure, ['organic' => '0']);
		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, mb_substr($function, 0, 12));
		$this->assertEquals([$function], $suggestions['functions'], 'la fonction se propose par le début de son nom');

		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, 'fongi');
		$this->assertTrue(in_array('Fongicide', $suggestions['functions']));

	}

	/**
	 * Sans critère, la liste porte tout le catalogue ; la page compte des produits, et un groupe coupé
	 * reprend son intertitre avec son compte entier.
	 */
	public function testPages(): void {

		$eStructure = $this->getStructure();

		$filters = CatalogLib::getFilters($eStructure, ['organic' => '0']);

		$first = CatalogLib::getProducts($eStructure, $filters);
		$this->assertTrue($first['count'] > ToolboxSetting::CATALOG_PER_PAGE, 'sans critère, tout le catalogue');
		$this->assertEquals((int)ceil($first['count'] / ToolboxSetting::CATALOG_PER_PAGE), $first['pages']);

		$ids = fn(array $result) => array_unique(array_merge(...array_map(fn($group) => $group['cPhyto']->getIds(), $result['groups'])));

		$this->assertEquals(ToolboxSetting::CATALOG_PER_PAGE, count($ids($first)), 'cent produits par page, un produit à deux substances compté une fois');

		$second = CatalogLib::getProducts($eStructure, $filters, 1);
		$this->assertEquals([], array_intersect($ids($first), $ids($second)), 'aucun produit sur deux pages');

		$last = end($first['groups']);
		$continued = $second['groups'][0];

		if($last['name'] === $continued['name']) {
			$this->assertEquals($last['count'], $continued['count'], 'un groupe coupé garde son compte entier');
			$this->assertTrue($last['cPhyto']->count() + $continued['cPhyto']->count() <= $last['count']);
		}

		$beyond = CatalogLib::getProducts($eStructure, $filters, $first['pages']);
		$this->assertEquals([], $beyond['groups'], 'au-delà de la dernière page, rien');

	}

	/**
	 * La fiche ouverte depuis une recherche sur l'ail garde l'ail, et ne le reprend pas quand la
	 * structure le cultive déjà.
	 */
	public function testProductPlant(): void {

		$eStructure = $this->getStructure();
		$target = 'Cible de test '.uniqid();

		$products = $this->createProducts($target);

		$ePlant = \reference\Plant::model()
			->select('id', 'fqn', 'name')
			->whereFqn('tomate')
			->get();

		\reference\PhytoUsage::model()
			->whereProduct($products['soufreA'])
			->update(['plants' => new \Sql('JSON_ARRAY('.(int)$ePlant['id'].')')]);

		$ePhyto = CatalogLib::getProduct($eStructure, $products['soufreA']['amm'], $ePlant);

		// Deux doses sur la même culture E-Phy font deux lignes.
		$this->assertEquals(2, $ePhyto['cPhytoUsage']->count());

		foreach($ePhyto['cPhytoUsage'] as $ePhytoUsage) {
			$this->assertEquals(['Tomate'], $ePhytoUsage['cPlant']->getColumn('name'), 'l\'espèce cherchée une seule fois, cultivée ou non');
		}

	}

	public function testStructureProduct(): void {

		$eStructure = $this->getStructure();
		$target = 'Cible de test '.uniqid();

		$products = $this->createProducts($target);

		$eTool = \work\ToolLib::createPhytoFromCatalog($eStructure, $products['mixte'], ['dose' => 4, 'unit' => 'kg/ha']);

		$filters = CatalogLib::getFilters($eStructure, ['target' => $target, 'organic' => '0']);
		$result = CatalogLib::getProducts($eStructure, $filters);

		foreach($result['groups'] as $group) {
			foreach($group['cPhyto'] as $ePhyto) {
				$this->assertEquals(($ePhyto['id'] === $products['mixte']['id']) ? $eTool['id'] : NULL, $ePhyto['tool']);
			}
		}

		$this->assertEquals('/ferme/'.$eStructure['id'].'/outil/'.$eTool['id'], new CatalogUi()->urlProduct($eStructure, $result['groups'][1]['cPhyto']->first(), ['plant' => new \reference\Plant(), 'target' => NULL]));

	}

	public function testSuggestions(): void {

		$eStructure = $this->getStructure();
		$target = 'Cible de test '.uniqid();

		$products = $this->createProducts($target);

		$filters = CatalogLib::getFilters($eStructure, ['organic' => '0']);

		// Les autres entrées ne portent qu'un mot de la saisie (« de », « produit ») et passent derrière.
		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, $target);
		$this->assertEquals($target, $suggestions['targets'][0], 'la cible qui porte tous les mots en tête');
		$this->assertEquals(1, count(array_keys($suggestions['targets'], $target)), 'une seule cible pour les deux intitulés');

		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, $products['soufreA']['name']);
		$this->assertEquals($products['soufreA']['id'], $suggestions['cPhyto']->first()['id']);

		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, $products['amateur']['name']);
		$this->assertFalse(in_array($products['amateur']['id'], $suggestions['cPhyto']->getIds()), 'un produit amateur n\'est pas proposé');

		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, 'c');
		$this->assertEquals(0, $suggestions['cPhyto']->count(), 'sous deux caractères, aucun produit');

	}

	/**
	 * Chaque mot de la saisie cherche dans chaque famille : « pucerons courgette » propose l'espèce et la
	 * cible, qu'aucun nom ne porte en entier. Une entrée qui commence par un mot passe devant celle qui le
	 * porte au milieu, cultivée ou non.
	 */
	public function testSuggestionsByWord(): void {

		$eStructure = $this->getStructure();
		$filters = CatalogLib::getFilters($eStructure, ['organic' => '0']);

		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, 'pucerons courgette');
		$this->assertEquals('Courgette', $suggestions['cPlant']->first()['name'], 'l\'espèce par son mot');
		$this->assertTrue(in_array('Pucerons', $suggestions['targets']), 'la cible par son mot');
		$this->assertTrue(str_starts_with($suggestions['targets'][0], 'Pucerons'), 'les cibles qui commencent par un mot d\'abord');

		$names = CatalogLib::getSuggestions($eStructure, $filters, 'cou')['cPlant']->getColumn('name');
		$this->assertTrue(in_array('Courge', $names) and in_array('Céleri à couper', $names), 'le référentiel de dev porte les deux espèces');
		$this->assertTrue(array_search('Courge', $names) < array_search('Céleri à couper', $names), 'Courge avant Céleri à couper');

	}

	/**
	 * Un mot court et courant ne remplit pas la liste devant le produit qui porte tous les mots : « bio »
	 * trouve des produits que le tri par nom range avant celui qu'on cherche, et la coupe les retient
	 * après lui.
	 */
	public function testSuggestionsKeepAllWordsFirst(): void {

		$eStructure = $this->getStructure();
		$code = uniqid();

		$ePhyto = new \reference\Phyto([
			'amm' => 'TEST'.$code,
			'name' => 'ZZ BIO '.$code,
			'otherNames' => [],
			'functions' => 'Fongicide',
			'organic' => TRUE,
			'amateur' => FALSE,
			'substances' => [['international' => 'sulphur', 'name' => 'soufre']],
			'biocontrol' => FALSE,
			'status' => \reference\Phyto::AUTHORIZED,
		]);

		\reference\PhytoLib::create($ePhyto);

		$filters = CatalogLib::getFilters($eStructure, ['organic' => '0']);

		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, 'bio '.$code, 2);
		$this->assertEquals($ePhyto['id'], $suggestions['cPhyto']->first()['id'], 'le produit qui porte tous les mots en tête');
		$this->assertEquals(2, $suggestions['cPhyto']->count(), 'un produit qui ne porte que « bio » complète la liste');
		$this->assertTrue($suggestions['partial']['product'], 'les autres produits à « bio » restent derrière la coupe');

		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, 'bio '.$code, 1);
		$this->assertEquals([$ePhyto['id']], $suggestions['cPhyto']->getIds(), 'à la coupe, le produit qui porte tous les mots reste');

	}

	/**
	 * Une famille qui atteint sa borne sans la dépasser est entière ; une seule entrée de plus la dit coupée.
	 */
	public function testSuggestionsPartial(): void {

		$eStructure = $this->getStructure();
		$target = 'Cible de test '.uniqid();

		$this->createProducts($target);

		$filters = CatalogLib::getFilters($eStructure, ['organic' => '0']);

		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, 'soufre', 1000);

		$counts = [
			'plant' => $suggestions['cPlant']->count(),
			'target' => count($suggestions['targets']),
			'product' => $suggestions['cPhyto']->count()
		];

		$this->assertTrue($counts['product'] > 1, 'le décor porte plusieurs produits au soufre');
		$this->assertEquals(['plant' => FALSE, 'target' => FALSE, 'product' => FALSE], $suggestions['partial'], 'sous la borne, rien n\'est coupé');

		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, 'soufre', $counts['product']);
		$this->assertEquals($counts['product'], $suggestions['cPhyto']->count());
		$this->assertFalse($suggestions['partial']['product'], 'des produits à la borne sont entiers');

		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, 'soufre', $counts['product'] - 1);
		$this->assertEquals($counts['product'] - 1, $suggestions['cPhyto']->count());
		$this->assertTrue($suggestions['partial']['product'], 'un produit de plus que la borne coupe la famille');

		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, '', 1000);
		$plants = $suggestions['cPlant']->count();
		$targets = count($suggestions['targets']);

		$this->assertTrue($plants > 1 and $targets > 1, 'à vide, le décor porte plusieurs espèces et plusieurs cibles');

		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, '', $plants);
		$this->assertFalse($suggestions['partial']['plant'], 'des espèces à la borne sont entières');

		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, '', $plants - 1);
		$this->assertTrue($suggestions['partial']['plant'], 'une espèce de plus que la borne coupe la famille');

		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, '', $targets);
		$this->assertFalse($suggestions['partial']['target'], 'des cibles à la borne sont entières');

		$suggestions = CatalogLib::getSuggestions($eStructure, $filters, '', $targets - 1);
		$this->assertEquals($targets - 1, count($suggestions['targets']));
		$this->assertTrue($suggestions['partial']['target'], 'une cible de plus que la borne coupe la famille');

	}

	/**
	 * La désignation d'une souche n'est pas le nom de la substance : « sou » trouve le soufre, et non
	 * « Ampelomyces quisqualis souche AQ10 » (retour du 29/09). Le nom international se
	 * cherche comme le nom français.
	 */
	public function testSuggestionsIgnoreStrain(): void {

		$eStructure = $this->getStructure();
		$filters = CatalogLib::getFilters($eStructure, ['organic' => '0']);

		$ePhyto = new \reference\Phyto([
			'amm' => 'TEST'.uniqid(),
			'name' => 'PRODUIT MICROBIEN '.uniqid(),
			'otherNames' => [],
			// La souche s'écrit « souche », « Souche » ou « SOUCHE: », et « strain » dans le nom international.
			'substances' => [
				['international' => 'Ampelomyces quisqualis zyx'.uniqid().' strain SOU10', 'name' => 'ampelomyces quisqualis souche AQ10'],
				['international' => 'Bacillus thuringiensis zyx'.uniqid(), 'name' => 'Bacillus thuringiensis SOUCHE: SOU-1857'],
			],
			'status' => \reference\Phyto::AUTHORIZED,
		]);

		\reference\PhytoLib::create($ePhyto);

		$found = fn(string $query) => in_array($ePhyto['id'], CatalogLib::getSuggestions($eStructure, $filters, $query, 1000)['cPhyto']->getIds());

		$this->assertFalse($found('sou'), 'la souche ne doit pas se trouver par « sou »');
		$this->assertFalse($found('aq10'), 'la désignation de la souche ne se cherche pas');
		$this->assertTrue($found('quisq'), 'le nom de la substance se trouve par le début d\'un mot');
		$this->assertTrue($found('zyx'), 'le nom international se trouve aussi');

	}

	public function testCropPlant(): void {

		$this->assertEquals('oignon', \reference\PhytoUsageLib::getCropPlant('Oignon'), 'l\'espèce que la culture nomme');
		$this->assertEquals('pomme', \reference\PhytoUsageLib::getCropPlant('Fruits à pépins'));
		$this->assertEquals(NULL, \reference\PhytoUsageLib::getCropPlant('Cultures légumières'), 'une culture qui réunit sans désigner');
		$this->assertEquals(NULL, \reference\PhytoUsageLib::getCropPlant('Traitements généraux'));
		$this->assertEquals('ble', \reference\PhytoUsageLib::getCropPlant('Blé'), 'hors du référentiel, mais dessiné');
		$this->assertEquals(NULL, \reference\PhytoUsageLib::getCropPlant('Rosier'), 'ni dans le référentiel ni dessiné');

		$missing = array_diff(\reference\PhytoUsageLib::CROPS_GROUPS, array_keys(\reference\PhytoUsageLib::CROPS));
		$this->assertEquals([], $missing, 'CROPS_GROUPS nomme une culture absente de CROPS : '.implode(', ', $missing));

	}

	public function testReadSubstances(): void {

		$this->assertEquals(
			[['soufre micronisé', 'Sulphur'], ['hydroxyde de cuivre', 'copper hydroxide']],
			\reference\PhytoLib::readSubstances('soufre micronisé (Sulphur) 80.0 %  | hydroxyde de cuivre (copper hydroxide) 300.0 g/kg')
		);

	}

}
?>
