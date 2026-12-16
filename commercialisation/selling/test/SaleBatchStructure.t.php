<?php
namespace selling;

/**
 * Un lot de ventes ne mêle pas deux structures : les routes de lot bornent ce qui est posté (un moyen
 * de paiement) à la structure de la première vente, et l'appliquent à toutes.
 *
 * Aucune base : le lot se juge sur les éléments reçus.
 *
 * Lancement : dev/test package=selling file=SaleBatchStructure
 */
class SaleBatchStructureTest extends \Test {

	public function testABatchOfOneStructurePasses(): void {

		Sale::validateBatch($this->getBatch([\structure\FixtureLib::F1, \structure\FixtureLib::F1]));

		$this->assertTrue(TRUE, 'deux ventes d\'une même structure font un lot');

	}

	public function testABatchOfTwoStructuresIsRefused(): void {

		$refused = FALSE;

		try {
			Sale::validateBatch($this->getBatch([\structure\FixtureLib::F1, \structure\FixtureLib::F2]));
		} catch(\NotExpectedAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'un lot qui mêle deux structures est refusé');

	}

	private function getBatch(array $structures): \Collection {

		$cSale = new \Collection();

		foreach($structures as $position => $structure) {
			$cSale[] = new Sale(['id' => $position + 1, 'structure' => new \structure\Structure(['id' => $structure])]);
		}

		return $cSale;

	}

}
?>
