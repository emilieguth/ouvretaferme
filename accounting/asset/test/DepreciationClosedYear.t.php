<?php
namespace asset;

/**
 * Une dotation ou une reprise de dépréciation ne s'écrit que sur un exercice ouvert (chantier
 * cession-immo, lot L19).
 *
 * Un mouvement du compte 29 ne passe au journal qu'à la clôture de son exercice : enregistré sur un
 * exercice déjà clos, il n'y passerait jamais. Les deux pages, dotation et reprise, posent l'exercice
 * affiché sur l'élément et valident `acceptCreate()`, qui est donc la seule porte à éprouver. La règle ne
 * lit que le statut : l'exercice précédent, encore ouvert pendant son inventaire, se dote donc comme
 * l'exercice en cours.
 *
 * Aucune base.
 *
 * Lancement : dev/test package=asset file=DepreciationClosedYear
 */
class DepreciationClosedYearTest extends \Test {

	public function testClosedFinancialYearRefusesBothWays(): void {

		$eFinancialYear = new \financialYear\FinancialYear(['status' => \financialYear\FinancialYear::CLOSE]);

		$this->assertFalse($this->getDepreciation($eFinancialYear, Depreciation::DOTATION)->acceptCreate(), 'une dotation sur un exercice clos se refuse');
		$this->assertFalse($this->getDepreciation($eFinancialYear, Depreciation::RECOVERY)->acceptCreate(), 'une reprise aussi');

	}

	public function testOpenFinancialYearAcceptsBothWays(): void {

		$eFinancialYear = new \financialYear\FinancialYear(['status' => \financialYear\FinancialYear::OPEN]);

		$this->assertTrue($this->getDepreciation($eFinancialYear, Depreciation::DOTATION)->acceptCreate(), 'une dotation sur un exercice ouvert passe');
		$this->assertTrue($this->getDepreciation($eFinancialYear, Depreciation::RECOVERY)->acceptCreate(), 'une reprise aussi');

	}

	private function getDepreciation(\financialYear\FinancialYear $eFinancialYear, string $way): Depreciation {

		return new Depreciation([
			'asset' => new Asset(['status' => Asset::ONGOING]),
			'financialYear' => $eFinancialYear,
			'way' => $way,
		]);

	}

}
?>
