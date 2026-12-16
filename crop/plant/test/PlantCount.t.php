<?php
namespace plant;

/**
 * Les compteurs des onglets d'espèces (`PlantLib::countByStructure()`) : un entier par statut, 0 compris. Un SUM()
 * sur aucune ligne vaut NULL, que la garde `=== 0` de `PlantUi::getTabs()` laisserait passer et que
 * `\main\DesignUi::getCounter()` refuse.
 *
 * Décor : les espèces de F1 retirées, puis une espèce active et une désactivée posées, dans la transaction de la
 * méthode, que le `tearDown()` rend.
 *
 * Lancement : dev/test package=plant file=PlantCount
 */
class PlantCountTest extends PlantFixtureTest {

	private function deletePlants(): void {

		Plant::model()
			->whereStructure($this->eStructure)
			->delete();

	}

	public function testWithoutPlant(): void {

		$this->deletePlants();

		$this->assertEquals([Plant::ACTIVE => 0, Plant::INACTIVE => 0], PlantLib::countByStructure($this->eStructure), 'une structure sans espèce compte 0 à chaque statut, en entier');

	}

	public function testWithPlants(): void {

		$this->deletePlants();

		$this->createPlant();
		$ePlantInactive = $this->createPlant();

		Plant::model()->update($ePlantInactive, ['status' => Plant::INACTIVE]);

		$this->assertEquals([Plant::ACTIVE => 1, Plant::INACTIVE => 1], PlantLib::countByStructure($this->eStructure), 'une espèce active et une désactivée comptent 1 chacune, en entier');

	}

}
?>
