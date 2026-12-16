<?php
namespace plant;

/**
 * Les espèces du référentiel vivent dans `reference\Plant`, et les copies des structures dans `plant\Plant` :
 *
 * - un modèle neuf part du plancher d'ids, parce que plusieurs lecteurs prennent un même id dans l'une ou l'autre table ;
 * - une lecture mêlée rend chaque id dans la table qui le porte ;
 * - le cron des critères écrit le modèle, jamais une copie ;
 * - une note s'accroche à une espèce de la structure comme à un modèle.
 *
 * Lancement : dev/test package=plant file=PlantReference
 */
class PlantReferenceTest extends PlantFixtureTest {

	public function testNewModelTakesItsIdAboveTheFloor(): void {

		$this->assertTrue($this->getPlantGlobal()['id'] >= \reference\PlantLib::ID_FLOOR, 'un modèle neuf part du plancher');

		$plantId = $this->getPlant()['id'];

		$this->assertTrue($plantId < \reference\PlantLib::ID_FLOOR or $plantId >= \reference\PlantLib::ID_FLOOR_OWNED, 'une copie reste hors de la plage des modèles');

	}

	public function testMixedReadTakesEachIdFromItsTable(): void {

		$ePlant = $this->getPlant();
		$ePlantReference = $this->getPlantGlobal();

		$cPlant = \reference\PlantLib::getMixedByIds($this->eStructure, [$ePlantReference['id'], $ePlant['id']], ['id', 'name']);

		$this->assertEquals(2, $cPlant->count());
		$this->assertTrue($cPlant[$ePlant['id']] instanceof Plant);
		$this->assertTrue($cPlant[$ePlantReference['id']] instanceof \reference\Plant);
		$this->assertEquals($ePlantReference['name'], $cPlant[$ePlantReference['id']]['name']);

		$this->assertEquals(0, \reference\PlantLib::getMixedByIds($this->eStructure, [], ['id'])->count());

	}

	/**
	 * Le cron lit `reference\Plant` et y écrit : resté sur `plant\Plant`, il ne trouverait plus aucune espèce sans structure et
	 * laisserait le classement figé, sans lever d'erreur.
	 */
	public function testCriteriaCronWritesTheModelOnly(): void {

		$ePlantReference = $this->getPlantGlobal();

		$ePlantCopy = new Plant([
			'name' => 'Copie du décor '.uniqid(),
			'structure' => $this->eStructure,
			'reference' => $ePlantReference,
			'fqn' => $ePlantReference['fqn'],
			'cycle' => Plant::ANNUAL,
		]);

		PlantLib::create($ePlantCopy);

		$criterionId = \reference\PlantCriterion::model()->select(['id' => new \Sql('MAX(id)', 'int')])->get()['id'] + 1000;

		// Hors de build() : un critère que le formulaire refuserait, parce qu'aucune structure ne peut avoir voté pour lui.
		\reference\Plant::model()->update($ePlantReference, ['criteria' => [$criterionId]]);
		Plant::model()->update($ePlantCopy, ['criteria' => [$criterionId]]);

		\reference\PlantCriterionLib::synchronizeReference();

		$this->assertEquals([], \reference\Plant::model()->whereId($ePlantReference['id'])->getValue('criteria'), 'le modèle est réécrit');
		$this->assertEquals([$criterionId], Plant::model()->whereId($ePlantCopy['id'])->getValue('criteria'), 'la copie garde son choix');

	}

	public function testNoteTargetsReadBothTables(): void {

		$ePlant = $this->getPlant();
		$ePlantReference = $this->getPlantGlobal();

		$targets = NoteTargetLib::getByIds($this->eStructure, [$ePlant['id'], $ePlantReference['id']]);

		$this->assertTrue($targets[$ePlant['id']] instanceof Plant);
		$this->assertTrue($targets[$ePlantReference['id']] instanceof \reference\Plant);

	}

}
?>
