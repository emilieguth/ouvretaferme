<?php
namespace plant;

/**
 * Les lectures d'espèces sur plusieurs structures (`PlantLib::getByStructures()`,
 * `getWithoutReferenceByStructures()`) lisent chaque structure dans sa base, par
 * `StructureLib::runByStructures()` : la réponse garde la forme `[id de structure => Collection]`,
 * ne rend une espèce qu'à la structure qui la porte, et la connexion de départ revient après.
 *
 * Décor : deux espèces de F1 (la structure de `ApiTest`) et une de F2, chacune posée dans la base de sa
 * structure, dans la transaction, qui couvre toutes les bases du serveur. La base de F2 se migre dans
 * `init()` : une migration ne joue pas dans une transaction.
 *
 * Lancement : dev/test package=plant file=PlantByStructures
 */
class PlantByStructuresTest extends PlantFixtureTest {

	public function init(): void {

		parent::init();

		\structure\StructureLib::keepConnection(fn() => \structure\StructureLib::connectDatabase(\structure\StructureLib::getById(\structure\FixtureLib::F2)));

	}

	private function createPlantIn(\structure\Structure $eStructure, string $name): Plant {

		$ePlant = new Plant([
			'name' => $name.' '.uniqid(),
			'structure' => $eStructure,
			'cycle' => Plant::ANNUAL,
		]);

		\structure\StructureLib::runByStructures(new \Collection([$eStructure]), fn() => PlantLib::create($ePlant));

		return $ePlant;

	}

	public function testGetByStructuresKeepsTheCouple(): void {

		$eStructureOther = new \structure\Structure(['id' => \structure\FixtureLib::F2]);

		$ePlantB = $this->createPlantIn($this->eStructure, 'zz B');
		$ePlantA = $this->createPlantIn($this->eStructure, 'zz A');
		$ePlantOther = $this->createPlantIn($eStructureOther, 'zz Autre');

		$cPlantByStructure = PlantLib::getByStructures([
			$this->eStructure['id'] => [$ePlantB['id'], $ePlantA['id'], $ePlantOther['id']],
			$eStructureOther['id'] => [$ePlantOther['id'], $ePlantA['id']],
			\structure\FixtureLib::F3 => [],
		], ['name']);

		$this->assertEquals([$this->eStructure['id'], $eStructureOther['id'], \structure\FixtureLib::F3], array_keys($cPlantByStructure), 'une entrée par structure demandée, vide comprise');
		$this->assertEquals([$ePlantA['id'], $ePlantB['id']], array_keys($cPlantByStructure[$this->eStructure['id']]->getArrayCopy()), 'les espèces de F1, par nom, sans celle de F2');
		$this->assertEquals([$ePlantOther['id']], array_keys($cPlantByStructure[$eStructureOther['id']]->getArrayCopy()), 'F2 ne reçoit que la sienne');
		$this->assertTrue($cPlantByStructure[\structure\FixtureLib::F3]->empty(), 'aucun id, aucune espèce');
		$this->assertEquals($ePlantA['name'], $cPlantByStructure[$this->eStructure['id']][$ePlantA['id']]['name'], 'les propriétés demandées sont lues');

		$this->assertTrue(\structure\Structure::isConnected($this->eStructure), 'la structure du test reste connectée après le parcours');

	}

	public function testWithoutReferenceByStructures(): void {

		$eStructureOther = new \structure\Structure(['id' => \structure\FixtureLib::F2]);

		$ePlant = $this->createPlantIn($this->eStructure, 'zz Sans référence');
		$ePlantOther = $this->createPlantIn($eStructureOther, 'zz Autre');

		$cPlantByStructure = PlantLib::getWithoutReferenceByStructures(new \Collection([$this->eStructure, $eStructureOther]));

		$this->assertTrue($cPlantByStructure[$this->eStructure['id']]->offsetExists($ePlant['id']), 'l\'espèce sans référence de F1 est rendue à F1');
		$this->assertFalse($cPlantByStructure[$this->eStructure['id']]->offsetExists($ePlantOther['id']), 'pas celle de F2');
		$this->assertTrue($cPlantByStructure[$eStructureOther['id']]->offsetExists($ePlantOther['id']), 'qui est rendue à F2');

		$referencedIds = Plant::model()
			->whereStructure($this->eStructure)
			->where('reference IS NOT NULL')
			->getColumn('id');

		$this->assertEquals([], array_values(array_intersect($referencedIds, $cPlantByStructure[$this->eStructure['id']]->getIds())), 'aucune copie d\'une espèce de référence');

		$this->assertEquals([], PlantLib::getWithoutReferenceByStructures(new \Collection()), 'aucune structure, aucune entrée');

	}

}
?>
