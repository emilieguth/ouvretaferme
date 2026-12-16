<?php
namespace preaccounting;

/**
 * Export de la précomptabilité d'une structure sans exercice : `AccountLib::askAll()` rend alors le plan
 * générique (`company\GenericAccount`), et non le plan de la structure (`account\Account`). Chaque ligne
 * de l'export doit s'écrire sur l'un comme sur l'autre.
 *
 * Constaté le 12/11/2026 en production sur une structure sans exercice : l'onglet de la
 * précomptabilité levait sur le type de retour de `FecLib::getThirdAccount()`, déclaré `account\Account`.
 *
 * Lancement : dev/test package=preaccounting file=FecGenericPlan
 */
class FecGenericPlanTest extends FecFixtureTest {

	public function testSaleExportsOnGenericPlan(): void {

		$eSale = $this->getSaleForFec($this->createSaleWithItems([[48.70, 5.5]])['id']);

		$cAccount = \company\GenericAccountLib::askAll(\company\CompanySetting::DEFAULT_PLAN);

		[$fec, ] = new FecSaleLib(
			$cAccount,
			eStructure: $this->getStructureAccounting(),
			search: $this->getSearch(),
			eSale: $eSale,
		)->generate(NULL);

		$this->assertSelfConsistent($fec, $eSale['priceIncludingVat'], $eSale['vat'] ?? 0, 'vente sur le plan générique');

	}

}
?>
