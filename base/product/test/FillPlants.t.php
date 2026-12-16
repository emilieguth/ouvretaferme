<?php
namespace product;

/**
 * `ProductLib::fillPlants()` complète l'espèce de produits de plusieurs structures comme le ferait la
 * sous-sélection `'plant' => […]`, en lisant chaque structure dans sa base : une espèce n'est rendue
 * qu'au produit de sa structure, un produit sans espèce reste tel quel, et une espèce introuvable garde
 * son seul identifiant.
 *
 * Les produits sont montés en mémoire : seule l'espèce est lue en base, et elle est posée dans la
 * transaction, dans trois structures du décor.
 *
 * Lancement : dev/test package=product file=FillPlants
 */
class FillPlantsTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return new \plant\PlantModel();
	}

	/**
	 * Les espèces vivent dans la base de chaque structure : les trois se migrent ici, une migration ne
	 * jouant pas dans une transaction, et F1 reste connectée pour la transaction.
	 */
	public function init(): void {

		\structure\StructureLib::keepConnection(function() {
			\structure\StructureLib::connectDatabase(\structure\StructureLib::getById(\structure\FixtureLib::F2), migrate: TRUE);
			\structure\StructureLib::connectDatabase(\structure\StructureLib::getById(\structure\FixtureLib::F3), migrate: TRUE);
		});

		\structure\StructureLib::connectDatabase(\structure\StructureLib::getById(\structure\FixtureLib::F1), migrate: TRUE);

	}

	/** Joue `$callback` dans la base de la structure, et rend ce qu'il rend. */
	private function runIn(int $structureId, \Closure $callback): mixed {

		return \structure\StructureLib::runByStructures(new \Collection([new \structure\Structure(['id' => $structureId])]), $callback)[$structureId];

	}

	private function createPlant(int $structureId, string $name): \plant\Plant {

		$ePlant = new \plant\Plant([
			'name' => $name.' '.uniqid(),
			'structure' => new \structure\Structure(['id' => $structureId]),
			'cycle' => \plant\Plant::ANNUAL,
		]);

		$this->runIn($structureId, fn() => \plant\PlantLib::create($ePlant));

		return $ePlant;

	}

	private function newProduct(int $structureId, \plant\Plant $ePlant): Product {

		return new Product([
			'structure' => new \structure\Structure(['id' => $structureId]),
			'plant' => $ePlant->empty() ? new \plant\Plant() : new \plant\Plant(['id' => $ePlant['id']]),
		]);

	}

	public function testFillsLikeTheSubSelection(): void {

		$structures = [\structure\FixtureLib::F1, \structure\FixtureLib::F2, \structure\FixtureLib::F3];

		$cProduct = new \Collection();
		$expected = [];

		foreach($structures as $structureId) {

			$ePlant = $this->createPlant($structureId, 'zz Espèce');

			// Deux produits de la même espèce : chacun porte son propre élément, et les deux se complètent
			$cProduct[] = $this->newProduct($structureId, $ePlant);
			$cProduct[] = $this->newProduct($structureId, $ePlant);

			$eReference = $this->runIn($structureId, fn() => \plant\Plant::model()
				->select(Product::PLANT_SELECTION)
				->whereId($ePlant['id'])
				->get());

			$expected[] = ['id' => $ePlant['id']] + $eReference->extracts(Product::PLANT_SELECTION);
			$expected[] = ['id' => $ePlant['id']] + $eReference->extracts(Product::PLANT_SELECTION);

		}

		$cProduct[] = $this->newProduct(\structure\FixtureLib::F1, new \plant\Plant());
		$cProduct[] = new Product();

		ProductLib::fillPlants($cProduct, Product::PLANT_SELECTION);

		$filled = [];

		foreach($cProduct as $eProduct) {
			if($eProduct->notEmpty() and $eProduct['plant']->notEmpty()) {
				$filled[] = $eProduct['plant']->getArrayCopy();
			}
		}

		$this->assertEquals($expected, $filled, 'chaque produit reçoit le nom, le fqn et la vignette de son espèce, et rien d\'autre');
		$this->assertTrue($cProduct[6]['plant']->empty(), 'un produit sans espèce reste sans espèce');

	}

	public function testKeepsTheCouple(): void {

		$ePlantOther = $this->createPlant(\structure\FixtureLib::F2, 'zz Autre');

		// L'espèce de F2 attachée à un produit de F1 : la lecture de F1 ne la trouve pas
		$eProduct = $this->newProduct(\structure\FixtureLib::F1, $ePlantOther);

		ProductLib::fillPlants(new \Collection([$eProduct]), Product::PLANT_SELECTION);

		$this->assertEquals(['id' => $ePlantOther['id']], $eProduct['plant']->getArrayCopy(), 'une espèce d\'une autre structure n\'est pas lue, elle garde son identifiant');

	}

	public function testNestedSelection(): void {

		$ePlant = $this->createPlant(\structure\FixtureLib::F3, 'zz Imbriquée');
		$eProduct = $this->newProduct(\structure\FixtureLib::F3, $ePlant);

		ProductLib::fillPlants(new \Collection([$eProduct]), ['name', 'reference' => ['name']]);

		$this->assertEquals(['id', 'name', 'reference'], array_keys($eProduct['plant']->getArrayCopy()), 'une sous-sélection se recopie sous son nom');
		$this->assertTrue($eProduct['plant']['reference']->empty(), 'une espèce créée à la main n\'a pas de référence');

	}

	public function testReadsUnderEachStructure(): void {

		$cProduct = new \Collection();

		foreach([\structure\FixtureLib::F1, \structure\FixtureLib::F2] as $structureId) {
			$cProduct[] = $this->newProduct($structureId, $this->createPlant($structureId, 'zz Connexion'));
		}

		// La structure connectée au moment où chaque espèce se lit
		ProductLib::fillPlants($cProduct, ['connected' => fn() => \structure\Structure::getConnected()['id']]);

		foreach($cProduct as $eProduct) {
			$this->assertEquals($eProduct['structure']['id'], $eProduct['plant']['connected'], 'l\'espèce se lit sous la structure de son produit');
		}

	}

	public function testEmptyCollectionReadsNothing(): void {

		$cProduct = new \Collection([new Product(), $this->newProduct(\structure\FixtureLib::F1, new \plant\Plant())]);

		ProductLib::fillPlants($cProduct, Product::PLANT_SELECTION);

		$this->assertTrue($cProduct[1]['plant']->empty(), 'aucune espèce, aucune lecture');

	}

}
?>
