<?php
namespace plant;

/**
 * Une espèce, une variété ou un matériel n'est unique que dans la base de sa structure : le même
 * numéro désigne une autre ligne dans chaque structure. Une table de la base commune qui cite l'un
 * d'eux se lit donc avec la structure qui le possède, sans quoi elle ramasse les lignes d'une autre
 * structure qui porte le même numéro.
 *
 * Chaque cas pose dans la base commune deux lignes qui citent le même numéro, l'une pour F1, l'autre
 * pour F2, et lit depuis l'élément de F1 : la ligne de F1 est rendue, celle de F2 non. Le numéro
 * choisi n'existe dans aucune base, l'élément n'a pas à être écrit pour être cité.
 *
 * Les lignes sont écrites par le modèle, sans `build()` : aucun formulaire ne crée une ligne qui
 * cite une espèce d'une autre structure, et c'est l'état que le cas éprouve. La transaction couvre
 * toutes les bases du serveur, la base commune comprise.
 *
 * Lancement : dev/test package=plant file=PlantIdCollision
 */
class PlantIdCollisionTest extends PlantFixtureTest {

	private const ID = 1999999991;

	private function getStructureOther(): \structure\Structure {
		return new \structure\Structure(['id' => \structure\FixtureLib::F2]);
	}

	private function getUserShared(): \user\User {
		return new \user\User(['id' => self::ID]);
	}

	private function getPlantShared(): Plant {
		return new Plant(['id' => self::ID, 'structure' => $this->eStructure]);
	}

	public function testProduct(): void {

		$cProduct = new \Collection();

		foreach([$this->getStructureOther(), $this->eStructure] as $eStructure) {

			$eProduct = new \product\Product([
				'name' => 'Collision '.uniqid(),
				'structure' => $eStructure,
				'profile' => \product\Product::PLANT,
				'plant' => new Plant(['id' => self::ID]),
				'vat' => 1,
				'organic' => \product\Product::NO,
				'qualities' => 0,
				'privatePriceSteps' => [],
				'proPriceSteps' => [],
				'variants' => 0,
				'status' => \product\Product::ACTIVE,
			]);

			\product\Product::model()->insert($eProduct);

			$cProduct[$eStructure['id']] = $eProduct;

		}

		$ids = \product\ProductLib::getByPlant($this->getPlantShared())->getIds();

		$this->assertEquals([$cProduct[$this->eStructure['id']]['id']], array_values($ids), 'seul le produit de F1 est rendu pour l\'espèce de F1');

	}

	public function testStockBookmark(): void {

		$eTask = new \series\Task([
			'structure' => $this->eStructure,
			'cultivation' => new \series\Cultivation(),
			'plant' => new Plant(['id' => self::ID]),
			'variety' => new Variety(),
			'harvestUnit' => \product\StockBookmark::KG,
			'harvestSize' => new Size(),
		]);

		$eStockBookmark = new \product\StockBookmark([
			'structure' => $this->getStructureOther(),
			'product' => new \product\Product(['id' => self::ID]),
			'plant' => new Plant(['id' => self::ID]),
			'unit' => \product\StockBookmark::KG,
			'variety' => new Variety(),
		]);

		\product\StockBookmark::model()->insert($eStockBookmark);

		$this->assertTrue(\product\StockLib::getBookmark($eTask)->empty(), 'le favori de F2 sur le même numéro n\'est pas celui de F1');

		\product\StockLib::forget($eTask);

		$this->assertEquals(1, \product\StockBookmark::model()->whereStructure($this->getStructureOther())->wherePlant(self::ID)->count(), 'oublier le favori de F1 laisse celui de F2');

	}

	public function testCultivation(): void {

		foreach([$this->getStructureOther(), $this->eStructure] as $eStructure) {

			$eCultivation = new \series\Cultivation([
				'structure' => $eStructure,
				// Une série est commune : chaque structure a la sienne, seule l'espèce porte le même numéro
				'series' => new \series\Series(['id' => self::ID + $eStructure['id']]),
				'season' => 2026,
				'plant' => new Plant(['id' => self::ID]),
				'createdBy' => $this->getUserShared(),
			]);

			\series\Cultivation::model()->insert($eCultivation);

		}

		$cCultivation = \series\AnalyzeLib::getPlantCultivations($this->getPlantShared(), 2026);

		$this->assertEquals(1, $cCultivation->count(), 'seule la culture de F1 est rendue pour l\'espèce de F1');

	}

	public function testTaskCultivationIsNotTakenFromAnotherStructure(): void {

		$cultivations = [];

		foreach([$this->getStructureOther(), $this->eStructure] as $eStructure) {

			$eCultivation = new \series\Cultivation([
				'structure' => $eStructure,
				'series' => new \series\Series(['id' => self::ID + $eStructure['id']]),
				'season' => 2026,
				'plant' => new Plant(['id' => self::ID]),
				'createdBy' => $this->getUserShared(),
			]);

			\series\Cultivation::model()->insert($eCultivation);

			$cultivations[$eStructure['id']] = $eCultivation['id'];

		}

		// Une récolte ne passe que par le premier cas de la vérification, celui de la même espèce et de la même saison
		$build = function(int $cultivation): \FailWatch {

			$eTask = new \series\Task([
				'structure' => $this->eStructure,
				'plant' => new Plant(['id' => self::ID]),
				'action' => new \work\Action(['fqn' => ACTION_RECOLTE]),
				'category' => new \work\Category(['fqn' => CATEGORIE_CULTURE]),
				'season' => 2026,
				'cultivation' => new \series\Cultivation(),
				'series' => new \series\Series(['id' => self::ID + $this->eStructure['id']]),
			]);

			$fw = new \FailWatch();

			$eTask->build(['cultivation'], ['cultivation' => $cultivation], new \PropertyList('update'));

			return $fw;

		};

		$this->assertFalse($build($cultivations[\structure\FixtureLib::F2])->ok(), 'la culture de F2 sur le même numéro d\'espèce est refusée');
		$this->assertTrue($build($cultivations[$this->eStructure['id']])->ok(), 'celle de F1 est acceptée');

	}

	public function testActionCountersStayInTheirStructure(): void {

		$eAction = \work\Action::model()
			->select('id')
			->whereStructure($this->eStructure)
			->whereFqn(ACTION_RECOLTE)
			->get();

		$eTask = new \series\Task([
			'structure' => $this->getStructureOther(),
			'series' => new \series\Series(),
			'cultivation' => new \series\Cultivation(),
			'plant' => new Plant(),
			'action' => $eAction,
			'category' => new \work\Category(['id' => self::ID]),
			'status' => \series\Task::TODO,
			'plannedWeek' => \Clock::week(),
			'createdBy' => $this->getUserShared(),
		]);

		// Par le modèle, sans `build()` : l'intervention citée n'existe pas dans F2, c'est l'état éprouvé.
		\series\Task::model()->insert($eTask);

		$cAction = \work\ActionLib::getForManage($this->eStructure);

		$this->assertEquals(0, $cAction[$eAction['id']]['tasks'] ?? 0, 'une intervention de F2 sous le même numéro ne compte pas pour F1');

	}

	public function testEquipment(): void {

		$eTool = new \work\Tool(['id' => self::ID, 'structure' => $this->eStructure]);

		$eEquipmentOther = new \toolbox\Equipment([
			'structure' => $this->getStructureOther(),
			'tool' => new \work\Tool(['id' => self::ID]),
			'meter' => \toolbox\Equipment::HOURS,
			'status' => \toolbox\Equipment::ACTIVE,
			'createdBy' => $this->getUserShared(),
		]);

		\toolbox\Equipment::model()->insert($eEquipmentOther);

		$this->assertFalse(\toolbox\EquipmentLib::isFollowed($eTool), 'le matériel suivi par F2 sous le même numéro n\'est pas celui de F1');
		$this->assertFalse(\toolbox\EquipmentLib::isRecorded($eTool), 'ni enregistré au carnet de F1');
		$this->assertTrue(\toolbox\EquipmentLib::getByTool($eTool)->empty(), 'ni rendu à F1');

		// L'unicité porte sur la structure et le matériel : F1 suit le sien sous le même numéro.
		$eEquipment = new \toolbox\Equipment([
			'structure' => $this->eStructure,
			'tool' => new \work\Tool(['id' => self::ID]),
			'meter' => \toolbox\Equipment::HOURS,
			'status' => \toolbox\Equipment::ACTIVE,
			'createdBy' => $this->getUserShared(),
		]);

		\toolbox\Equipment::model()->insert($eEquipment);

		$this->assertTrue(\toolbox\EquipmentLib::isFollowed($eTool), 'le matériel de F1 est suivi');

	}

}
?>
