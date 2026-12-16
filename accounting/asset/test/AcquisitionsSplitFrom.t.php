<?php
namespace asset;

/**
 * L'état des acquisitions (`AssetLib::getAcquisitions()`, écran et PDF) liste un bien une fois, à sa valeur
 * d'achat. La part conservée d'une cession partielle redit la date d'achat de la fiche d'origine, qui compte
 * seule, quelle que soit la date de la cession.
 */
class AcquisitionsSplitFromTest extends SaleFixtureTest {

	private const VALUE = 6000.0;
	private const DISPOSED_VALUE = 5500.0;

	public function testPartialDisposalInTheYearKeepsOneLine(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(TRUE, ['value' => self::VALUE]);

		AssetLib::disposeFromInput($eAsset, $this->input(['disposedValue' => (string)self::DISPOSED_VALUE]), sale: FALSE);

		$this->assertEquals([self::VALUE], $this->getAcquired($eAsset, $this->eFinancialYear()), 'une ligne, à la valeur d\'achat');

	}

	public function testPartialDisposalTheNextYearKeepsOneLine(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYearNext = \financialYear\FinancialYearLib::getOpenFinancialYearByDate('2027-03-31');

		if($this->assertDecorPresent($eFinancialYearNext->notEmpty(), 'un exercice ouvert au 2027-03-31 sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(TRUE, ['value' => self::VALUE]);

		$this->assertEquals(NULL, $this->getRefusal(fn() => AssetLib::disposeFromInput($eAsset, $this->input(['disposedValue' => (string)self::DISPOSED_VALUE, 'endedDate' => '2027-03-31']), sale: FALSE)), 'la cession de l\'année suivante passe');

		$this->assertEquals([self::VALUE], $this->getAcquired($eAsset, $this->eFinancialYear()), 'l\'état de l\'année d\'achat ne gagne pas de ligne après coup');
		$this->assertEquals([], $this->getAcquired($eAsset, $eFinancialYearNext), 'ni celui de l\'année de la cession');

	}

	/** Les valeurs listées pour la fiche et ses parts conservées, le décor portant d'autres fiches. */
	private function getAcquired(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): array {

		return array_values(
			AssetLib::getAcquisitions($eFinancialYear, 'asset')
				->find(fn($eAssetAcquired) => ($eAssetAcquired->is($eAsset) or $eAssetAcquired['splitFrom']->is($eAsset)))
				->getColumn('value')
		);

	}

}
?>
