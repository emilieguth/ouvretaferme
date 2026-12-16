<?php
namespace work;

/**
 * Les lectures d'interventions et de catégories sur plusieurs structures
 * (`ActionLib::getByStructuresAndFqns()`, `CategoryLib::getByStructures()`) lisent chaque structure
 * dans sa base, par `StructureLib::runByStructures()` : la réponse garde la forme
 * `[id de structure => Collection]`, ne rend une ligne qu'à la structure qui la porte, et la
 * connexion de départ revient après. Avec elles, la vignette d'un outil, qui se cherche dans la base
 * de la structure postée après le droit.
 *
 * Décor : les interventions et catégories que F1 et F2 reçoivent à leur création, le compte
 * administrateur de F1.
 *
 * Lancement : dev/test package=work file=ByStructures
 */
class ByStructuresTest extends WorkFixtureTest {

	const EMAIL_ADMIN = 'decor.f1.admin@example.org';

	private \structure\Structure $eStructureOther;

	public function setUp(): void {

		parent::setUp();

		$this->eStructureOther = new \structure\Structure(['id' => \structure\FixtureLib::F2]);

	}

	public function tearDown(): void {

		$_POST = [];

		parent::tearDown();

	}

	public function testActionsByStructuresAndFqns(): void {

		$cActionByStructure = ActionLib::getByStructuresAndFqns(new \Collection([$this->eStructure, $this->eStructureOther]), [ACTION_SEMIS_DIRECT]);

		$this->assertEquals([$this->eStructure['id'], $this->eStructureOther['id']], array_keys($cActionByStructure), 'une entrée par structure');

		foreach([$this->eStructure, $this->eStructureOther] as $eStructure) {

			$cAction = $cActionByStructure[$eStructure['id']];

			if($this->assertDecorPresent($cAction->notEmpty(), 'une intervention de semis direct sur la structure '.$eStructure['id']) === FALSE) {
				return;
			}

			$this->assertTrue($cAction->find(fn(Action $eAction) => $eAction['structure']->is($eStructure) === FALSE)->empty(), 'la structure '.$eStructure['id'].' ne reçoit que les siennes');
			$this->assertEquals([ACTION_SEMIS_DIRECT], array_values(array_unique($cAction->getColumn('fqn'))), 'seul le fqn demandé');

		}

		$this->assertTrue(\structure\Structure::isConnected($this->eStructure), 'la structure du test reste connectée après le parcours');

	}

	public function testCategoriesByStructuresKeepTheCouple(): void {

		$categoryIdsAbsent = $this->getCategoryIdsAbsentFromOther();

		$categoryIds = Category::model()
			->whereStructure($this->eStructure)
			->getColumn('id');

		if($this->assertDecorPresent($categoryIdsAbsent !== [], 'une catégorie de F1 dont la base de F2 ne porte pas le numéro') === FALSE) {
			return;
		}

		$cCategoryByStructure = CategoryLib::getByStructures([
			$this->eStructure['id'] => $categoryIds,
			$this->eStructureOther['id'] => $categoryIdsAbsent,
		], ['name', 'position']);

		$this->assertEquals(count($categoryIds), $cCategoryByStructure[$this->eStructure['id']]->count(), 'toutes les catégories de F1');
		$this->assertTrue($cCategoryByStructure[$this->eStructureOther['id']]->empty(), 'les ids de F1 ne rendent rien à F2');

		$positions = $cCategoryByStructure[$this->eStructure['id']]->getColumn('position');
		$sorted = $positions;
		sort($sorted);

		$this->assertEquals($sorted, array_values($positions), 'rangées par position');

	}

	public function testToolVignetteOfAnotherStructureIsRefused(): void {

		$eUserInitial = \user\ConnectionLib::getOnline();

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_ADMIN)
			->get();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_ADMIN.' du décor') === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($eUser);

		$eTool = $this->getTool();

		try {

			$_POST = ['id' => $eTool['id'], 'structure' => $this->eStructure['id']];
			$this->assertTrue(new \media\ToolVignetteLib()->buildElement()->is($eTool), 'l\'outil de la structure postée est trouvé');

			$_POST = ['id' => $eTool['id'], 'structure' => $this->eStructureOther['id']];

			try {
				new \media\ToolVignetteLib()->buildElement();
				$this->assertFail('une structure que le compte ne gère pas est refusée');
			} catch(\NotAllowedAction) {
				$this->assertPass();
			}

		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	/**
	 * Les numéros des catégories de F1 que la base de F2 ne porte pas.
	 *
	 * Un numéro n'est unique que dans sa base : deux structures créées le même jour reçoivent leurs catégories sous les
	 * mêmes numéros, que F2 porterait alors pour les siennes. Quand aucune catégorie de F1 n'a un numéro absent de F2,
	 * une catégorie se crée dans F1, dans la transaction de la méthode, autant de fois qu'il le faut pour que son numéro
	 * y manque.
	 *
	 * @return list<int>
	 */
	private function getCategoryIdsAbsentFromOther(): array {

		for($attempt = 1; $attempt <= 10; $attempt++) {

			$categoryIds = Category::model()
				->whereStructure($this->eStructure)
				->getColumn('id');

			$categoryIdsOther = \structure\StructureLib::keepConnection(function() use($categoryIds) {

				\structure\StructureLib::connectDatabase(\structure\StructureLib::getById(\structure\FixtureLib::F2), migrate: FALSE);

				return Category::model()
					->whereId('IN', $categoryIds)
					->getColumn('id');

			});

			$categoryIdsAbsent = array_values(array_diff($categoryIds, $categoryIdsOther));

			if($categoryIdsAbsent !== []) {
				return $categoryIdsAbsent;
			}

			$eCategory = new Category([
				'structure' => $this->eStructure,
			]);

			$fw = new \FailWatch();

			$eCategory->build(CategoryLib::getPropertiesCreate(), [
				'name' => 'Catégorie du décor '.uniqid(),
			]);

			// La création refuse au-delà du plafond de catégories, par un échec que `validate()` lève comme ceux de `build()`
			CategoryLib::create($eCategory);

			$fw->validate();

		}

		return [];

	}

}
?>
