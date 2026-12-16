<?php
namespace asset;

/**
 * La suppression d'un exercice emporte ses dépréciations par `DepreciationLib::delete()` (chantier
 * cession-immo, lot L17) : avec chacune la révision de plan qu'elle a ouverte. Une suppression en masse
 * laissait le segment de plan. Une dépréciation ne fait plus entrer la fiche dans le dérogatoire depuis le
 * transfert annuel au 28 (avis CNC 2006-12) : `isExcess` reste à 0 avant comme après la suppression.
 *
 * Le cas existe dans le produit : un exercice ouvert sans écriture se supprime
 * (`FinancialYear::acceptDelete()`), et une dépréciation saisie ne s'écrit au journal qu'à la clôture.
 *
 * Décor : F1, celui de `SaleFixtureTest`, plus un exercice suivant posé par le test.
 *
 * Lancement : dev/test package=asset file=FinancialYearDeleteDepreciation
 */
class FinancialYearDeleteDepreciationTest extends SaleFixtureTest {

	private const DEPRECIATION = 100.0;

	public function testDeletionCarriesTheRevisionAndTheExcess(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYearNext = $this->createFinancialYearNext();

		$eAsset = $this->createAsset();
		$this->createDepreciation($eAsset, $eFinancialYearNext);

		$this->assertEquals(1, $this->countDepreciationRevisions($eAsset), 'la dotation de l\'exercice suivant ouvre un segment de plan');
		$this->assertEquals(FALSE, AssetLib::getById($eAsset['id'])['isExcess'], 'sans faire entrer la fiche dans le dérogatoire');

		\financialYear\FinancialYearLib::delete($eFinancialYearNext);

		$this->assertEquals(0, DepreciationLib::countByAsset($eAsset), 'la suppression de l\'exercice emporte sa dotation');
		$this->assertEquals(0, $this->countDepreciationRevisions($eAsset), 'avec le segment qu\'elle avait ouvert');
		$this->assertEquals(FALSE, AssetLib::getById($eAsset['id'])['isExcess'], 'et la fiche n\'est plus en dérogatoire');

	}

	/** La dotation d'un exercice conservé garde son segment de plan, et la fiche reste hors du dérogatoire. */
	public function testDeletionKeepsTheDepreciationOfAnotherYear(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYearNext = $this->createFinancialYearNext();

		$eAsset = $this->createAsset();
		$this->createDepreciation($eAsset, $this->eFinancialYear());
		$this->createDepreciation($eAsset, $eFinancialYearNext);

		$this->assertEquals(2, $this->countDepreciationRevisions($eAsset), 'chaque dotation ouvre son segment de plan');

		\financialYear\FinancialYearLib::delete($eFinancialYearNext);

		$this->assertEquals(1, DepreciationLib::countByAsset($eAsset), 'la dotation de l\'exercice conservé reste');
		$this->assertEquals(1, $this->countDepreciationRevisions($eAsset), 'avec son segment');
		$this->assertEquals(FALSE, AssetLib::getById($eAsset['id'])['isExcess'], 'et la fiche reste hors du dérogatoire');

	}

	private function createFinancialYearNext(): \financialYear\FinancialYear {

		$eFinancialYearLast = \financialYear\FinancialYearLib::getLastFinancialYear();

		$startDate = date('Y-m-d', strtotime($eFinancialYearLast['endDate'].' + 1 DAY'));

		$eFinancialYearNext = new \financialYear\FinancialYear(
			[
				'startDate' => $startDate,
				'endDate' => date('Y-m-d', strtotime($startDate.' + 1 YEAR - 1 DAY')),
				'status' => \financialYear\FinancialYear::OPEN,
			]
			+ $eFinancialYearLast->extracts(['accountingType', 'accountingMode', 'taxSystem', 'plan', 'legalCategory'])
			+ ['createdBy' => $this->getUser()]
		);

		// Hors Lib et hors build() : FinancialYearLib::create() dupliquerait le plan comptable et écrirait au journal de sécurité, que la suppression d'une dépréciation ne lit pas. build() refuserait un chevauchement, un début hors du 1er du mois, une fin hors d'une fin de mois et une durée hors de 1 à 24 mois : l'exercice commence le lendemain du dernier et dure un an, et son régime est recopié d'un exercice qui a déjà passé build().
		\financialYear\FinancialYear::model()->insert($eFinancialYearNext);

		// Les exercices sont mémoïsés par structure : sans la purge, la suppression relirait la liste d'avant.
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		return \financialYear\FinancialYearLib::getById($eFinancialYearNext['id']);

	}

	private function createDepreciation(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): void {

		// Sans build() : le formulaire de dépréciation borne le montant par la valeur à la clôture, que le décor
		// ne pose pas, et le cas porte sur la suppression du mouvement, pas sur sa saisie.
		DepreciationLib::create(new Depreciation([
			'asset' => AssetLib::getById($eAsset['id']),
			'financialYear' => $eFinancialYear,
			'amount' => self::DEPRECIATION,
			'type' => Depreciation::NORMAL,
			'way' => Depreciation::DOTATION,
			'reason' => 'Décor',
		]));

	}

	private function countDepreciationRevisions(Asset $eAsset): int {

		return Revision::model()
			->whereAsset($eAsset)
			->whereType(Revision::DEPRECIATION)
			->count();

	}

}
?>
