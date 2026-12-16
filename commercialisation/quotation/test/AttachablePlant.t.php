<?php
namespace quotation;

/**
 * Les espèces qu'une cotation accepte se lisent dans la base de la structure, alors que la page de
 * la mercuriale ne travaille que dans la base commune : `SuggestionLib::getAttachablePlants()` ouvre
 * donc cette base elle-même.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=quotation file=AttachablePlant
 */
class AttachablePlantTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ProductModel();
	}

	public function testThePlantsAreReadWithoutAStructureBase(): void {

		if($this->requireQuotation() === FALSE) {
			return;
		}

		$eQuotation = $this->getQuotation();

		$packages = \Database::getPackages();
		\structure\StructureLib::disconnectDatabase(array_diff_key($packages, array_flip(\structure\StructureSetting::getPackages())));

		try {

			$cPlant = SuggestionLib::getAttachablePlants($this->eStructure, $eQuotation);

			$this->assertTrue($cPlant->notEmpty(), 'la structure du décor a au moins une espèce que la cotation accepte');

			foreach($cPlant as $ePlant) {
				$this->assertTrue($ePlant['reference']->empty() or $ePlant['reference']->is($eQuotation['plant']), 'l\'espèce '.$ePlant['id'].' se ramène à une autre référence que celle de la cotation');
			}

		} finally {
			\structure\StructureLib::disconnectDatabase($packages);
		}

	}

}
?>
