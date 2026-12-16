<?php
namespace series;

/**
 * La dose et la bouillie d'une intervention de traitement (lot L4' de production-finir) : `build()`
 * ne les garde que sur une intervention de traitement, avec l'unité de la dose, et un champ vide
 * reprend la valeur du produit. Le produit a son propre champ (`products`) : un produit de la
 * structure, ou un produit du catalogue pris sous son AMM, qui devient un produit de la structure à
 * l'enregistrement avec la dose de l'intervention. Le jour proposé dans le carnet à un traitement
 * noté à la semaine vient de la première source qui en donne un dans la semaine faite.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=series file=TaskTreatment
 */
class TaskTreatmentTest extends \Test {

	// Les actions et le matériel vivent dans la base de la structure : celle de la scène se connecte
	// avant la transaction, dans laquelle une migration ne jouerait pas.
	public function init(): void {

		\structure\StructureLib::connectDatabase(\structure\StructureLib::getById(\structure\FixtureLib::F1), migrate: TRUE);

	}

	public function setUp(): void {
		Task::model()->beginTransaction();
	}

	/**
	 * Le premier élément non vide que `$read` rend dans la base d'une structure. Les séries vivent dans
	 * la base de leur structure : elles se cherchent structure par structure, parmi celles qui portent
	 * des cultures (`structureFeature.hasCultivations`) et ont une base, la dev n'ayant la base que
	 * d'une partie d'entre elles. La connexion d'avant est rendue ensuite.
	 */
	private function findInStructures(\Closure $read, \Element $eElement): \Element {

		$cStructure = \structure\Feature::model()
			->select('structure')
			->whereHasCultivations(TRUE)
			->sort(['structure' => SORT_DESC])
			->getColumn('structure');

		return \structure\StructureLib::keepConnection(function() use($cStructure, $read, $eElement) {

			foreach($cStructure as $eStructure) {

				if(\data\SchemaLib::hasDatabase(\structure\StructureSetting::getDatabaseName($eStructure)) === FALSE) {
					continue;
				}

				\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

				$e = $read($eStructure);

				if($e->notEmpty()) {
					return $e;
				}

			}

			return $eElement;

		});

	}

	public function tearDown(): void {
		Task::model()->rollBack();
	}

	private function build(string $fqn, array $treatment, Series $eSeries = new Series()): array {

		$eTask = new Task([
			'action' => new \work\Action(['fqn' => $fqn]),
			'series' => $eSeries
		]);

		$fw = new \FailWatch();
		$eTask->build(['treatment'], ['treatment' => $treatment]);

		return [$eTask['treatment'] ?? NULL, array_map(fn($fail) => $fail[1], $fw->get())];

	}

	public function testBuild(): void {

		$this->assertEquals([['dose' => 2.5, 'unit' => 'L/ha', 'water' => 400, 'part' => NULL, 'area' => NULL], []], $this->build(ACTION_TRAITEMENT, ['dose' => '2.5', 'unit' => 'L/ha', 'water' => '400']));
		$this->assertEquals([['dose' => NULL, 'unit' => NULL, 'water' => 300, 'part' => NULL, 'area' => NULL], []], $this->build(ACTION_TRAITEMENT, ['dose' => '', 'unit' => 'kg/ha', 'water' => '300']), 'une dose vide reste vide, et son unité avec');
		$this->assertEquals([NULL, []], $this->build(ACTION_TRAITEMENT, ['dose' => '', 'unit' => 'kg/ha', 'water' => '']), 'deux champs vides ne font pas de traitement');
		$this->assertEquals([NULL, []], $this->build(ACTION_RECOLTE, ['dose' => '2.5', 'unit' => 'kg/ha', 'water' => '400']), 'une autre action ne garde rien');

		[, $fails] = $this->build(ACTION_TRAITEMENT, ['dose' => '0', 'unit' => 'kg/ha', 'water' => '400']);
		$this->assertEquals(['Task::treatment.dose'], $fails);

		[, $fails] = $this->build(ACTION_TRAITEMENT, ['dose' => '2', 'unit' => 'kg', 'water' => '400']);
		$this->assertEquals(['Task::treatment.unit'], $fails, 'une unité hors de celles des produits');

		[, $fails] = $this->build(ACTION_TRAITEMENT, ['dose' => '1', 'unit' => 'kg/ha', 'water' => '-3']);
		$this->assertEquals(['Task::treatment.water'], $fails);

	}

	/**
	 * La surface traitée : une part de la série en %, ou une surface en m² hors série. 100 % est la série
	 * entière et ne s'enregistre pas. Chaque intervention ne garde que la clé qui la concerne, ce qui laisse
	 * un même traitement partir sur les séries et les espèces hors série d'un panneau.
	 */
	public function testSurface(): void {

		$eSeries = new Series(['id' => 1]);

		$this->assertEquals([['dose' => 2.0, 'unit' => 'kg/ha', 'water' => NULL, 'part' => 50.0, 'area' => NULL], []], $this->build(ACTION_TRAITEMENT, ['dose' => '2', 'unit' => 'kg/ha', 'water' => '', 'part' => '50', 'area' => '120'], $eSeries), 'dans une série, la part, sans surface');
		$this->assertEquals([['dose' => 2.0, 'unit' => 'kg/ha', 'water' => NULL, 'part' => 12.5, 'area' => NULL], []], $this->build(ACTION_TRAITEMENT, ['dose' => '2', 'unit' => 'kg/ha', 'water' => '', 'part' => '12.5'], $eSeries), 'une part au dixième');
		$this->assertEquals([['dose' => 2.0, 'unit' => 'kg/ha', 'water' => NULL, 'part' => NULL, 'area' => 120.5], []], $this->build(ACTION_TRAITEMENT, ['dose' => '2', 'unit' => 'kg/ha', 'water' => '', 'part' => '50', 'area' => '120.5']), 'hors série, la surface, sans part');
		$this->assertEquals([['dose' => 2.0, 'unit' => 'kg/ha', 'water' => NULL, 'part' => NULL, 'area' => NULL], []], $this->build(ACTION_TRAITEMENT, ['dose' => '2', 'unit' => 'kg/ha', 'water' => '', 'part' => '100'], $eSeries), '100 % ne s\'enregistre pas');
		$this->assertEquals([['dose' => NULL, 'unit' => NULL, 'water' => NULL, 'part' => 30.0, 'area' => NULL], []], $this->build(ACTION_TRAITEMENT, ['dose' => '', 'unit' => 'kg/ha', 'water' => '', 'part' => '30'], $eSeries), 'une part seule fait un traitement, qui prendra la dose de son produit');
		$this->assertEquals([NULL, []], $this->build(ACTION_TRAITEMENT, ['dose' => '', 'unit' => 'kg/ha', 'water' => '', 'part' => '100'], $eSeries), 'une part de 100 % seule ne fait pas de traitement');

		foreach(['0', '0.5', '101', '100.5', 'abc'] as $part) {
			[, $fails] = $this->build(ACTION_TRAITEMENT, ['dose' => '2', 'unit' => 'kg/ha', 'part' => $part], $eSeries);
			$this->assertEquals(['Task::treatment.part'], $fails, 'une part de '.$part);
		}

		foreach(['0', '-5', 'abc'] as $area) {
			[, $fails] = $this->build(ACTION_TRAITEMENT, ['dose' => '2', 'unit' => 'kg/ha', 'area' => $area]);
			$this->assertEquals(['Task::treatment.area'], $fails, 'une surface de '.$area);
		}

	}

	/**
	 * Un formulaire qui ne montre pas la surface (le panneau du registre) ne la poste pas : elle garde sa valeur.
	 * Un champ posté vide la retire.
	 */
	public function testSurfaceKept(): void {

		$build = function(array $current, array $treatment): ?array {

			$eTask = new Task([
				'id' => 1,
				'action' => new \work\Action(['fqn' => ACTION_TRAITEMENT]),
				'series' => new Series(['id' => 1]),
				'treatment' => $current
			]);

			$eTask->build(['treatment'], ['treatment' => $treatment]);

			return $eTask['treatment'];

		};

		$current = ['dose' => 1.0, 'unit' => 'kg/ha', 'water' => NULL, 'part' => 40, 'area' => NULL];

		$this->assertEquals(['dose' => 3.0, 'unit' => 'L/ha', 'water' => NULL, 'part' => 40.0, 'area' => NULL], $build($current, ['dose' => '3', 'unit' => 'L/ha', 'water' => '']), 'la part non postée est gardée');
		$this->assertEquals(['dose' => 3.0, 'unit' => 'L/ha', 'water' => NULL, 'part' => NULL, 'area' => NULL], $build($current, ['dose' => '3', 'unit' => 'L/ha', 'water' => '', 'part' => '']), 'la part postée vide revient à 100 %');

	}

	/**
	 * Un traitement sans dose prend celle de son produit et garde sa part : c'est le cas d'une part saisie
	 * seule, et d'un produit changé sur le matériel (`TaskLib::moveTool()`).
	 */
	public function testFillTreatmentFromProducts(): void {

		$cTool = new \Collection([
			new \work\Tool(['id' => 10, 'routineName' => 'phyto', 'routineValue' => ['amm' => NULL, 'dose' => 2.5, 'unit' => 'L/ha', 'water' => 300, 'functions' => [], 'formulation' => NULL, 'organic' => FALSE, 'readyToUse' => FALSE]])
		]);

		$eTask = new Task(['treatment' => ['dose' => NULL, 'unit' => NULL, 'water' => NULL, 'part' => 50, 'area' => NULL]]);
		TaskLib::fillTreatmentFromProducts($eTask, $cTool);
		$this->assertEquals(['dose' => 2.5, 'unit' => 'L/ha', 'water' => 300, 'part' => 50, 'area' => NULL], $eTask['treatment'], 'la dose du produit, la part de l\'intervention');

		$eTask = new Task(['treatment' => NULL]);
		TaskLib::fillTreatmentFromProducts($eTask, $cTool);
		$this->assertEquals(['dose' => 2.5, 'unit' => 'L/ha', 'water' => 300, 'part' => NULL, 'area' => NULL], $eTask['treatment'], 'sans traitement, celui du produit');

		$eTask = new Task(['treatment' => ['dose' => 1.0, 'unit' => 'kg/ha', 'water' => NULL, 'part' => 50, 'area' => NULL]]);
		TaskLib::fillTreatmentFromProducts($eTask, $cTool);
		$this->assertEquals(1.0, $eTask['treatment']['dose'], 'une dose saisie reste');

	}

	/**
	 * Une structure qui porte l'action de traitement, un de ses produits de traitement et un de ses
	 * matériels ordinaires, et un produit du catalogue qu'elle n'a pas.
	 */
	private function getScene(): array {

		// Un cas précédent a pu connecter une autre structure ; celle-ci a été migrée par init()
		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		$eAction = \work\ActionLib::getByStructure($eStructure, fqn: ACTION_TRAITEMENT);

		$eToolPhyto = \work\ToolLib::getNewTool($eStructure, 'phyto');
		$eToolPhyto->merge([
			'name' => 'Produit '.uniqid(),
			'routineValue' => ['amm' => NULL, 'dose' => 1.0, 'unit' => 'kg/ha', 'water' => NULL, 'functions' => NULL, 'formulation' => NULL, 'organic' => FALSE, 'readyToUse' => FALSE]
		]);
		\work\ToolLib::create($eToolPhyto);

		$eTool = new \work\Tool([
			'structure' => $eStructure,
			'name' => 'Pulvérisateur '.uniqid(),
			'action' => new \work\Action(),
			'routineName' => NULL,
			'routineValue' => []
		]);
		\work\ToolLib::create($eTool);

		$amms = \work\Tool::model()
			->whereStructure($eStructure)
			->whereRoutineName('phyto')
			->getColumn(new \Sql('JSON_UNQUOTE(JSON_EXTRACT(routineValue, "$.amm"))', 'string'));

		$ePhyto = \reference\Phyto::model()
			->select(\reference\Phyto::getSelection())
			->whereAmm('NOT IN', array_filter($amms) ?: ['-'])
			->sort(['amm' => SORT_ASC])
			->get();

		return [$eStructure, $eAction, $eToolPhyto, $eTool, $ePhyto];

	}

	private function buildProducts(\structure\Structure $eStructure, \work\Action $eAction, array $input): Task {

		$eTask = new Task([
			'structure' => $eStructure,
			'action' => $eAction,
			'series' => new Series()
		]);

		$eTask->build(['products', 'treatment', 'tools'], $input);

		return $eTask;

	}

	public function testProducts(): void {

		[$eStructure, $eAction, $eToolPhyto, $eTool, $ePhyto] = $this->getScene();

		$fw = new \FailWatch();

		$eTask = $this->buildProducts($eStructure, $eAction, ['products' => $eToolPhyto['id'], 'tools' => [$eTool['id'], $eToolPhyto['id']]]);

		$this->assertEquals([$eToolPhyto['id']], $eTask['products'], 'le produit de la structure');
		$this->assertEquals([$eTool['id']], $eTask['tools'], 'le matériel ne garde pas les produits');
		$this->assertTrue($eTask['ePhytoNew']->empty());

		$eTask = $this->buildProducts($eStructure, $eAction, ['products' => $eTool['id']]);
		$this->assertEquals([], $eTask['products'], 'un matériel ordinaire n\'est pas un produit');

		$eTask = $this->buildProducts($eStructure, \work\ActionLib::getByStructure($eStructure, fqn: ACTION_RECOLTE), ['products' => $eToolPhyto['id']]);
		$this->assertEquals([], $eTask['products'], 'une récolte ne prend pas de produit');

		$this->assertTrue($fw->ok());

		// Un produit du catalogue : la dose est exigée, puisqu'elle devient celle du produit.
		$eTask = $this->buildProducts($eStructure, $eAction, ['products' => 'amm-'.$ePhyto['amm'], 'treatment' => ['dose' => '', 'unit' => 'kg/ha', 'water' => '']]);

		$this->assertEquals([], $eTask['products']);
		$this->assertEquals($ePhyto['amm'], $eTask['ePhytoNew']['amm']);
		$this->assertEquals(['Task::treatment.newProduct'], array_map(fn($fail) => $fail[1], $fw->get()));

		$fw = new \FailWatch();

		$eTask = $this->buildProducts($eStructure, $eAction, ['products' => 'amm-INCONNUE', 'treatment' => ['dose' => '2', 'unit' => 'kg/ha', 'water' => '']]);
		$this->assertEquals(['Task::products.action'], array_map(fn($fail) => $fail[1], $fw->get()), 'une AMM absente du catalogue');

		// L'enregistrement crée le produit de la structure, une seule fois.
		$treatment = ['dose' => 3.5, 'unit' => 'L/ha', 'water' => 250];

		$eToolCreated = \work\ToolLib::createPhytoFromCatalog($eStructure, $ePhyto, $treatment);

		$this->assertEquals('phyto', $eToolCreated['routineName']);
		$this->assertEquals([$ePhyto['amm'], 3.5, 'L/ha'], [$eToolCreated['routineValue']['amm'], $eToolCreated['routineValue']['dose'], $eToolCreated['routineValue']['unit']]);
		$this->assertEquals($eAction['id'], $eToolCreated['action']['id']);

		$this->assertEquals($eToolCreated['id'], \work\ToolLib::createPhytoFromCatalog($eStructure, $ePhyto, $treatment)['id'], 'un second choix reprend le produit créé');

		$eTask = $this->buildProducts($eStructure, $eAction, ['products' => 'amm-'.$ePhyto['amm']]);
		$this->assertEquals([$eToolCreated['id']], $eTask['products'], 'l\'AMM d\'un produit de la structure désigne ce produit');

	}

	/**
	 * Sans intervention choisie, seule l'action se refuse : le produit dépend d'elle et n'a pas à
	 * ajouter l'erreur du catalogue E-Phy (signalé par Alain B le 2026-10-04).
	 */
	public function testProductsWithoutAction(): void {

		[$eStructure] = $this->getScene();

		$eTask = new Task([
			'structure' => $eStructure,
			'category' => \work\CategoryLib::getByStructure($eStructure, fqn: CATEGORIE_CULTURE)
		]);

		$fw = new \FailWatch();
		$eTask->build(['action', 'products', 'treatment'], ['action' => '', 'products' => '', 'treatment' => ['dose' => '', 'unit' => '', 'water' => '']]);

		$this->assertEquals(['Task::action.check'], array_map(fn($fail) => $fail[1], $fw->get()));

	}

	/**
	 * Un produit créé depuis la recherche (« Créer « cvbc » ») arrive sous la valeur `new`, avec son
	 * seul nom dans `productNew` : la ligne Traitement de l'intervention devient sa dose et sa bouillie
	 * par défaut, comme pour un produit du catalogue, et rien ne s'écrit avant l'enregistrement. Un
	 * texte saisi sans rien choisir ensuite (`productQuery`) est refusé, l'intervention partirait sans
	 * produit.
	 */
	public function testProductsNew(): void {

		[$eStructure, $eAction, $eToolPhyto] = $this->getScene();

		$name = 'Nouveau '.uniqid();
		$treatment = ['dose' => '1.5', 'unit' => 'L/ha', 'water' => '200'];

		$fails = function(array $input) use($eStructure, $eAction): array {
			$fw = new \FailWatch();
			$this->buildProducts($eStructure, $eAction, $input);
			return array_map(fn($fail) => $fail[1], $fw->get());
		};

		$fw = new \FailWatch();

		$eTask = $this->buildProducts($eStructure, $eAction, ['products' => 'new', 'productNew' => ['name' => $name], 'treatment' => $treatment]);

		$this->assertTrue($fw->ok());
		$this->assertEquals([], $eTask['products'], 'le produit n\'existe pas encore');
		$this->assertEquals($name, $eTask['eToolNew']['name']);
		$this->assertFalse(\work\Tool::model()->whereStructure($eStructure)->whereName($name)->exists(), 'rien ne s\'écrit à la construction');

		$this->assertEquals(['Task::treatment.newProduct'], $fails(['products' => 'new', 'productNew' => ['name' => $name], 'treatment' => ['dose' => '', 'unit' => 'L/ha', 'water' => '200']]), 'la dose est exigée sur la ligne Traitement, puisqu\'elle devient celle du produit');
		$this->assertEquals(['Task::treatment.newProduct'], $fails(['products' => 'new', 'productNew' => ['name' => $name]]), 'sans ligne Traitement');
		$this->assertEquals(['Tool::name.check'], $fails(['products' => 'new', 'productNew' => ['name' => ''], 'treatment' => $treatment]), 'sans nom');
		$this->assertEquals(['Tool::name.check'], $fails(['products' => 'new', 'productNew' => 'x', 'treatment' => $treatment]), 'un nom posté hors de productNew[name]');
		$this->assertEquals([], $fails(['products' => $eToolPhyto['id'], 'productQuery' => ['cvbc'], 'treatment' => $treatment]), 'une recherche postée en tableau ne porte aucune saisie');
		$this->assertEquals(['Tool::name.duplicate'], $fails(['products' => 'new', 'productNew' => ['name' => $eToolPhyto['name']], 'treatment' => $treatment]), 'le nom d\'un produit de la structure');
		$this->assertEquals(['Task::products.unknown'], $fails(['products' => '', 'productQuery' => 'cvbc']), 'un produit saisi sans être choisi');
		$this->assertEquals(['Task::products.unknown'], $fails(['products' => $eToolPhyto['id'], 'productQuery' => 'cvbc']), 'un texte saisi après un choix ne garde pas le choix');

		// L'enregistrement crée le produit avec la dose de l'intervention, une seule fois pour deux interventions construites ensemble.
		$eTaskOther = $this->buildProducts($eStructure, $eAction, ['products' => 'new', 'productNew' => ['name' => $name], 'treatment' => ['dose' => '4', 'unit' => 'kg/ha', 'water' => '']]);

		$eToolCreated = \work\ToolLib::createPhytoNew($eTask['eToolNew'], $eTask['treatment']);

		$this->assertEquals([$eAction['id'], 'phyto'], [$eToolCreated['action']['id'], $eToolCreated['routineName']]);
		$this->assertEquals([1.5, 'L/ha', 200, NULL], [$eToolCreated['routineValue']['dose'], $eToolCreated['routineValue']['unit'], $eToolCreated['routineValue']['water'], $eToolCreated['routineValue']['amm']]);

		$eToolAgain = \work\ToolLib::createPhytoNew($eTaskOther['eToolNew'], $eTaskOther['treatment']);

		$this->assertEquals($eToolCreated['id'], $eToolAgain['id']);
		$this->assertEquals(1.5, $eToolAgain['routineValue']['dose'], 'la seconde intervention ne réécrit pas la dose du produit');
		$this->assertEquals(1, \work\Tool::model()->whereStructure($eStructure)->whereName($name)->count());

	}

	/**
	 * Un produit sans bouillie prend celle de l'intervention qui l'emploie, qu'elle soit créée, que sa
	 * ligne Traitement change, ou que son produit change dans le registre. Une bouillie déjà posée sur
	 * le produit reste, un produit prêt à l'emploi n'en prend pas, une intervention sans bouillie ne
	 * donne rien, et un produit dont l'AMM est sortie du catalogue reste tel quel.
	 */
	public function testProductWater(): void {

		[$eStructure, $eAction] = $this->getScene();

		$eCategory = \work\CategoryLib::getByStructure($eStructure, fqn: CATEGORIE_CULTURE);

		// L'auteur d'une intervention est l'utilisateur connecté, qu'un test n'a pas : l'auteur du décor en tient lieu.
		$eUserAuthor = \user\User::model()
			->select(['id'])
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get();

		if($this->assertDecorPresent($eUserAuthor->notEmpty(), 'l\'auteur du décor') === FALSE) {
			return;
		}

		// Le produit se pose sans `build()`, qui contrôlerait la dose, l'unité et l'AMM et le réalignerait
		// sur le catalogue : le test veut l'état exact de chaque produit avant l'intervention, et c'est le
		// `build()` de `ToolLib::updatePhytoWater()` qu'il éprouve.
		$createProduct = function(array $routineValue) use($eStructure): \work\Tool {

			$eTool = \work\ToolLib::getNewTool($eStructure, 'phyto');
			$eTool->merge([
				'name' => 'Bouillie '.uniqid(),
				'routineValue' => $routineValue + ['amm' => NULL, 'dose' => 1.0, 'unit' => 'kg/ha', 'water' => NULL, 'functions' => NULL, 'formulation' => NULL, 'organic' => FALSE, 'readyToUse' => FALSE]
			]);
			\work\ToolLib::create($eTool);

			return $eTool;

		};

		// La ligne Traitement telle que `build()` la rend, posée telle quelle : c'est son passage au produit qu'on éprouve ici.
		$treatment = fn(?int $water): array => ['dose' => 1.0, 'unit' => 'kg/ha', 'water' => $water, 'part' => NULL, 'area' => NULL];

		// L'intervention se pose sans `build()`, qui lirait la semaine, la catégorie et les produits d'un
		// formulaire : ces contrôles ont leurs tests, celui-ci éprouve ce que `TaskLib` fait du produit.
		$createTask = function(\work\Tool $eTool, ?int $water) use($eStructure, $eAction, $eCategory, $eUserAuthor, $treatment): Task {

			$eTask = new Task([
				'structure' => $eStructure,
				'action' => $eAction,
				'category' => $eCategory,
				'series' => new Series(),
				'cultivation' => new Cultivation(),
				'plant' => new \plant\Plant(),
				'status' => Task::DONE,
				'doneWeek' => '2026-W20',
				'doneDate' => '2026-05-12',
				'repeatMaster' => new Repeat(),
				'products' => [$eTool['id']],
				'treatment' => $treatment($water),
				'createdBy' => $eUserAuthor,
			]);

			TaskLib::create($eTask);

			return $eTask;

		};

		// Un produit du catalogue à diluer que la structure n'a pas, pour constater ce que `checkPhyto()` réaligne.
		$amms = \work\Tool::model()
			->whereStructure($eStructure)
			->whereRoutineName('phyto')
			->getColumn(new \Sql('JSON_UNQUOTE(JSON_EXTRACT(routineValue, "$.amm"))', 'string'));

		$ePhyto = \reference\Phyto::model()
			->select(\reference\Phyto::getSelection())
			->whereAmm('NOT IN', $amms, if: $amms)
			->where('formulation IS NOT NULL')
			->whereFormulation('NOT IN', \reference\Phyto::READY_TO_USE)
			->whereFormulation('NOT LIKE', '%prêt à l\'emploi%')
			->sort(['amm' => SORT_ASC])
			->get();

		if($this->assertDecorPresent($ePhyto->notEmpty(), 'un produit du catalogue à diluer que la structure n\'a pas') === FALSE) {
			return;
		}

		// Un produit prêt à l'emploi du catalogue, seul état que `checkPhyto()` pose, puisqu'il lit `readyToUse` du catalogue.
		$ePhytoReady = \reference\Phyto::model()
			->select(['amm'])
			->whereAmm('!=', $ePhyto['amm'])
			->whereFormulation('IN', \reference\Phyto::READY_TO_USE)
			->sort(['amm' => SORT_ASC])
			->get();

		if($this->assertDecorPresent($ePhytoReady->notEmpty(), 'un produit du catalogue prêt à l\'emploi') === FALSE) {
			return;
		}

		$paths = [
			'à la création' => function(\work\Tool $eTool, ?int $water) use($createTask): void {
				$createTask($eTool, $water);
			},
			'quand la ligne Traitement change' => function(\work\Tool $eTool, ?int $water) use($createTask, $treatment): void {
				$eTask = $createTask($eTool, NULL);
				$eTask['treatment'] = $treatment($water);
				TaskLib::update($eTask, ['treatment']);
			},
			'quand le registre change le produit' => function(\work\Tool $eTool, ?int $water, \work\Tool $eToolBefore) use($createTask, $treatment): void {
				$eTask = $createTask($eToolBefore, NULL);
				$eTask['products'] = [$eTool['id']];
				$eTask['treatment'] = $treatment($water);
				TaskLib::update($eTask, ['products', 'treatment']);
			},
		];

		// Les produits se créent tous avant la première intervention : `ToolLib::deferred()` lit les matériels
		// de la structure une fois par processus, et un produit créé ensuite n'y serait pas.
		$eToolBefore = $createProduct(['water' => 100]);
		$eToolCatalog = $createProduct(['amm' => $ePhyto['amm'], 'dose' => 2.5, 'unit' => 'L/ha', 'functions' => NULL, 'organic' => !$ePhyto['organic']]);

		$tools = [];

		foreach($paths as $path => $write) {
			$tools[$path] = [
				'empty' => $createProduct([]),
				'watered' => $createProduct(['water' => 200]),
				'readyToUse' => $createProduct(['amm' => $ePhytoReady['amm'], 'readyToUse' => TRUE]),
				'dry' => $createProduct([]),
				'outside' => $createProduct(['amm' => 'SORTIE-'.uniqid()]),
			];
		}

		$getWater = fn(\work\Tool $eTool): ?int => \work\ToolLib::getById($eTool['id'])['routineValue']['water'];

		foreach($paths as $path => $write) {

			$eTool = $tools[$path]['empty'];
			$write($eTool, 300, $eToolBefore);
			$this->assertEquals(300, $getWater($eTool), 'le produit sans bouillie prend celle de l\'intervention '.$path);

			$write($eTool, 500, $eToolBefore);
			$this->assertEquals(300, $getWater($eTool), 'une seconde intervention ne remplace pas la bouillie prise '.$path);

			$eTool = $tools[$path]['watered'];
			$write($eTool, 300, $eToolBefore);
			$this->assertEquals(200, $getWater($eTool), 'la bouillie du produit reste '.$path);

			$eTool = $tools[$path]['readyToUse'];
			$write($eTool, 300, $eToolBefore);
			$this->assertEquals(NULL, $getWater($eTool), 'un produit prêt à l\'emploi ne prend pas de bouillie '.$path);

			$eTool = $tools[$path]['dry'];
			$write($eTool, NULL, $eToolBefore);
			$this->assertEquals(NULL, $getWater($eTool), 'une intervention sans bouillie ne donne rien '.$path);

			$eTool = $tools[$path]['outside'];
			$write($eTool, 300, $eToolBefore);
			$this->assertEquals(NULL, $getWater($eTool), 'un produit sorti du catalogue reste tel quel '.$path);

		}

		// Un produit du catalogue garde son AMM, sa dose et son unité, et se réaligne sur le catalogue comme à l'enregistrement de sa fiche.
		$eTool = $eToolCatalog;
		$createTask($eTool, 300);

		$product = \work\ToolLib::getById($eTool['id'])['routineValue'];

		$this->assertEquals([$ePhyto['amm'], 2.5, 'L/ha', 300], [$product['amm'], $product['dose'], $product['unit'], $product['water']], 'l\'AMM, la dose et l\'unité restent');
		$this->assertEquals([$ePhyto['functions'], $ePhyto['organic'], FALSE], [$product['functions'], $product['organic'], $product['readyToUse']], 'le reste vient du catalogue');

	}

	/**
	 * Une intervention notée semaine 20 de 2026 (du lundi 11 au dimanche 17 mai), créée et modifiée
	 * hors de cette semaine, sans temps de travail : aucune source ne répond tant qu'un test n'en pose
	 * pas une.
	 */
	private static function getTaskWeek(array $properties = []): Task {

		return new Task($properties + [
			'doneWeek' => '2026-W20',
			'timesheetStart' => NULL,
			'timesheetStop' => NULL,
			'createdAt' => '2026-04-02 10:00:00',
			'updatedAt' => '2026-06-20 10:00:00'
		]);

	}

	public function testDoneProposedNone(): void {

		$this->assertEquals(NULL, TaskLib::getDoneProposed(self::getTaskWeek(), [], []));
		$this->assertEquals(NULL, TaskLib::getDoneProposed(self::getTaskWeek(), ['2026-05-12', '2026-05-14'], []), 'des traitements faits deux jours différents ne disent pas lequel');

	}

	public function testDoneProposedTimesheet(): void {

		$this->assertEquals(['date' => '2026-05-12', 'source' => TaskLib::PROPOSED_TIMESHEET], TaskLib::getDoneProposed(self::getTaskWeek(['timesheetStart' => '2026-05-12', 'timesheetStop' => '2026-05-12']), [], []));
		$this->assertEquals(NULL, TaskLib::getDoneProposed(self::getTaskWeek(['timesheetStart' => '2026-05-20', 'timesheetStop' => '2026-05-20']), [], []), 'du temps saisi une autre semaine ne date pas l\'intervention');

	}

	public function testDoneProposedTimesheets(): void {

		$this->assertEquals(['date' => '2026-05-12', 'source' => TaskLib::PROPOSED_TIMESHEETS], TaskLib::getDoneProposed(self::getTaskWeek(['timesheetStart' => '2026-05-12', 'timesheetStop' => '2026-05-14']), [], []), 'le premier jour');
		$this->assertEquals(['date' => '2026-05-11', 'source' => TaskLib::PROPOSED_TIMESHEETS], TaskLib::getDoneProposed(self::getTaskWeek(['timesheetStart' => '2026-05-08', 'timesheetStop' => '2026-05-12']), [], []), 'le premier jour de la semaine faite, quand le temps commence avant elle');
		$this->assertEquals(NULL, TaskLib::getDoneProposed(self::getTaskWeek(['timesheetStart' => '2026-05-18', 'timesheetStop' => '2026-05-20']), [], []), 'du temps saisi après la semaine faite');

	}

	public function testDoneProposedDone(): void {
		$this->assertEquals(['date' => '2026-05-13', 'source' => TaskLib::PROPOSED_DONE], TaskLib::getDoneProposed(self::getTaskWeek(), ['2026-05-13'], []));
	}

	public function testDoneProposedUpdated(): void {
		$this->assertEquals(['date' => '2026-05-15', 'source' => TaskLib::PROPOSED_UPDATED], TaskLib::getDoneProposed(self::getTaskWeek(['updatedAt' => '2026-05-15 18:30:00']), [], []));
	}

	public function testDoneProposedCreated(): void {
		$this->assertEquals(['date' => '2026-05-11', 'source' => TaskLib::PROPOSED_CREATED], TaskLib::getDoneProposed(self::getTaskWeek(['createdAt' => '2026-05-11 07:00:00']), [], []));
	}

	public function testDoneProposedComment(): void {
		$this->assertEquals(['date' => '2026-05-16', 'source' => TaskLib::PROPOSED_COMMENT], TaskLib::getDoneProposed(self::getTaskWeek(), [], ['2026-05-02', '2026-05-16', '2026-05-17']), 'le premier commentaire de la semaine faite');
	}

	/**
	 * Toutes les sources répondent, chacune par un jour différent : chaque retrait laisse passer la
	 * suivante, dans l'ordre arrêté le 27/09/2026.
	 */
	public function testDoneProposedOrder(): void {

		$properties = [
			'timesheetStart' => '2026-05-11',
			'timesheetStop' => '2026-05-11',
			'updatedAt' => '2026-05-13 10:00:00',
			'createdAt' => '2026-05-14 10:00:00'
		];
		$datesDone = ['2026-05-12'];
		$datesComment = ['2026-05-15'];

		$sources = [];

		$sources[] = TaskLib::getDoneProposed(self::getTaskWeek($properties), $datesDone, $datesComment);

		$properties['timesheetStop'] = '2026-05-15';
		$sources[] = TaskLib::getDoneProposed(self::getTaskWeek($properties), $datesDone, $datesComment);

		$properties['timesheetStart'] = NULL;
		$properties['timesheetStop'] = NULL;
		$sources[] = TaskLib::getDoneProposed(self::getTaskWeek($properties), $datesDone, $datesComment);

		$sources[] = TaskLib::getDoneProposed(self::getTaskWeek($properties), [], $datesComment);

		unset($properties['updatedAt']);
		$sources[] = TaskLib::getDoneProposed(self::getTaskWeek($properties), [], $datesComment);

		unset($properties['createdAt']);
		$sources[] = TaskLib::getDoneProposed(self::getTaskWeek($properties), [], $datesComment);

		$this->assertEquals([
			['date' => '2026-05-11', 'source' => TaskLib::PROPOSED_TIMESHEET],
			['date' => '2026-05-11', 'source' => TaskLib::PROPOSED_TIMESHEETS],
			['date' => '2026-05-12', 'source' => TaskLib::PROPOSED_DONE],
			['date' => '2026-05-13', 'source' => TaskLib::PROPOSED_UPDATED],
			['date' => '2026-05-14', 'source' => TaskLib::PROPOSED_CREATED],
			['date' => '2026-05-15', 'source' => TaskLib::PROPOSED_COMMENT],
		], $sources);

	}

	/**
	 * Le carnet lit la proposition sur ses propres interventions : elle se pose sur les éléments de la
	 * collection reçue, et une semaine où rien n'est daté laisse répondre l'intervention elle-même. Les
	 * ids et la semaine de 2031 ne portent ni commentaire ni intervention en base.
	 */
	public function testFillDoneProposed(): void {

		[$eStructure, $eAction] = $this->getScene();

		$cTask = new \Collection([
			2000000001 => self::getTaskWeek(['id' => 2000000001, 'doneWeek' => '2031-W10', 'doneDate' => NULL, 'updatedAt' => '2031-03-05 09:00:00']),
			2000000002 => self::getTaskWeek(['id' => 2000000002, 'doneWeek' => '2031-W10', 'doneDate' => '2031-03-04']),
		]);

		TaskLib::fillDoneProposed($eStructure, $eAction, $cTask);

		$this->assertEquals(['date' => '2031-03-05', 'source' => TaskLib::PROPOSED_UPDATED], $cTask[2000000001]['doneProposed']);
		$this->assertFalse($cTask[2000000002]->offsetExists('doneProposed'), 'une intervention datée n\'a rien à proposer');

	}

	/**
	 * Le planning crée les interventions des répétitions de la semaine affichée
	 * (`RepeatLib::createForWeek()`), et chacune passe par `prepareTreatment()`, qui lit l'action de la
	 * répétition : une sélection qui ne charge pas son fqn lève « Property action[fqn] is not set » à
	 * l'ouverture du planning. Rejoue l'appel de la page sur une répétition hebdomadaire ouverte, pour
	 * la semaine qui suit son dernier passage.
	 */
	public function testCreateForWeekReadsAction(): void {

		// La semaine visée doit rester avant la fin de la répétition, que le planning ne dépasse pas. Le
		// dernier passage n'a pas de borne haute : les répétitions des bases de structure de la dev ont
		// déjà leurs interventions posées jusqu'à fin 2027, et la semaine qui suit reste à créer.
		$eRepeat = $this->findInStructures(fn(\structure\Structure $eStructure) => Repeat::model()
			->select(['id', 'structure', 'current', 'stop'])
			->whereStructure($eStructure)
			->whereCompleted(FALSE)
			->whereFrequency(Repeat::W1)
			->where('current >= '.Repeat::model()->format((\Clock::year() - 1).'-01-01'))
			->sort(['id' => SORT_DESC])
			->getCollection()
			->find(fn(Repeat $e) => $e['stop'] === NULL or $e['stop'] >= toWeek(strtotime($e['current'].' + 7 DAY')), limit: 1, default: new Repeat()), new Repeat());

		$this->assertTrue($eRepeat->notEmpty(), 'aucune répétition hebdomadaire ouverte en base');

		$week = toWeek(strtotime($eRepeat['current'].' + 7 DAY'));

		// Une intervention créée porte son auteur, que le planning prend à l'utilisateur connecté.
		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select('id')->sort(['id' => SORT_ASC])->get());

		// L'action de la répétition vit dans la base de sa structure, que la migration de la dev a déjà mise à jour
		\structure\StructureLib::connectDatabase(\structure\StructureLib::getById($eRepeat['structure']['id']), migrate: FALSE);

		RepeatLib::createForWeek($eRepeat['structure'], $week);

		\user\ConnectionLib::setOnline($eUserInitial);

		$this->assertEquals(1, Task::model()
			->whereRepeat($eRepeat)
			->wherePlannedWeek($week)
			->count(), 'l\'intervention de la semaine est créée');

	}

	/**
	 * L'assolement cherche aussi dans les produits des interventions, qu'il lit sur les tâches
	 * chargées par `PlotLib::putFromZoneWithSeries()`, pas par `getTasksForSearch()` : une sélection
	 * oubliée là lève « Undefined array key products » sur toutes les structures. Rejoue l'appel de
	 * la page (`series/page/index.p.php`) sur une série placée dont une intervention porte un
	 * produit, sans rien écrire.
	 */
	public function testSoilSearchReadsProducts(): void {

		$ePlace = $this->findInStructures(fn(\structure\Structure $eStructure) => Place::model()
			->select(['structure', 'season', 'series'])
			->whereStructure($eStructure)
			->where('m1.series IS NOT NULL')
			->where(new TaskModel()
				->where('s1.series', new \Sql('m1.series'))
				->where('s1.cultivation IS NOT NULL')
				->where('JSON_LENGTH(s1.products) > 0')
				->existsSql())
			->sort(['id' => SORT_DESC])
			->get(), new Place());

		$this->assertTrue($ePlace->notEmpty(), 'aucune série placée ne porte de produit en dev');

		// L'intervention et ses produits vivent dans la base de la structure de la série, déjà migrée : rien ne s'écrit ici
		$eStructure = \structure\StructureLib::getById($ePlace['structure']['id']);
		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		$eTask = Task::model()
			->select(['products'])
			->whereSeries($ePlace['series'])
			->where('m1.cultivation IS NOT NULL')
			->where('JSON_LENGTH(m1.products) > 0')
			->get();

		$productNames = \work\Tool::model()
			->whereId('IN', $eTask['products'])
			->getColumn('name');
		$cZone = \map\ZoneLib::getByStructure($eStructure, season: $ePlace['season']);

		\map\PlotLib::putFromZoneWithSeries($eStructure, $cZone, $ePlace['season'], [$ePlace['season']], onlySeries: TRUE);
		CultivationLib::putSearchVocabulary($eStructure, $cZone);

		$toolNames = [];

		foreach($cZone as $eZone) {
			foreach($eZone['cPlot'] as $ePlot) {
				foreach($ePlot['cBed'] as $eBed) {
					foreach($eBed['cPlace'] as $ePlaceBed) {
						if($ePlaceBed['series']->notEmpty() and $ePlaceBed['series']->is($ePlace['series'])) {
							foreach($ePlaceBed['series']['cCultivation'] as $eCultivation) {
								$toolNames = array_merge($toolNames, $eCultivation['toolNames'] ?? []);
							}
						}
					}
				}
			}
		}

		$this->assertEquals([], array_values(array_diff($productNames, $toolNames)), 'produits absents du vocabulaire de recherche de l\'assolement');

	}

	public function testTanks(): void {

		$this->assertEquals([15.0, 15.0, 6.0], \work\RoutineLib::getTanks(36.0, 15.0));
		$this->assertEquals([15.0], \work\RoutineLib::getTanks(15.04, 15.0), 'un reste sous 50 mL ne fait pas une cuve');
		$this->assertEquals([], \work\RoutineLib::getTanks(0.0, 15.0));

	}

}
?>
