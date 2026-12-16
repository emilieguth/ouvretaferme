<?php
namespace plant;

/**
 * La routine `plant/cron/plantCriteria` réécrit les critères d'une espèce de référence quand son
 * classement a bougé (`reference\PlantCriterionLib::synchronizeReference()`).
 *
 * Lancement : dev/test package=plant file=PlantCriterionReference
 */
class PlantCriterionReferenceTest extends PlantFixtureTest {

	public function testSynchronizeRewritesAMovedRanking(): void {

		$criterionId = \reference\PlantCriterion::model()->select(['id' => new \Sql('MAX(id)', 'int')])->get()['id'] + 1000;

		$ePlantReference = \reference\Plant::model()
			->select(['id', 'criteria'])
			->whereFqn('!=', NULL)
			->get();

		// Hors de build() : un critère que le formulaire refuserait, parce qu'aucune structure ne
		// peut avoir voté pour lui, et que le classement doit donc retirer.
		$ePlantReference['criteria'] = [$criterionId];
		\reference\Plant::model()->update($ePlantReference, $ePlantReference->extracts(['criteria']));

		\reference\PlantCriterionLib::synchronizeReference();

		$criteria = \reference\Plant::model()
			->select('criteria')
			->whereId($ePlantReference['id'])
			->getValue('criteria');

		$this->assertFalse(in_array($criterionId, $criteria), 'le critère sans vote quitte l\'espèce de référence');

	}

}
?>
