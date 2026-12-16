<?php
namespace asset;

/**
 * Refermer un exercice ne réécrit pas les dotations déjà enregistrées.
 *
 * Un exercice peut être rouvert — pour compléter une saisie, corriger une erreur — puis refermé.
 * amortizeAll() rejouait alors l'intégralité des dotations : ni amortize() ni amortizeGrant() ne
 * vérifiaient qu'une dotation existait déjà pour l'exercice, si bien qu'une seconde clôture
 * produisait un jeu complet de doublons, en écritures comme en lignes de plan d'amortissement.
 *
 * Le test appelle amortizeAll() deux fois de suite. La première passe doit produire quelque chose,
 * sans quoi la seconde ne prouverait rien : c'est l'objet de l'assertion intermédiaire. La fiche que
 * la clôture dote est posée par le test, sur l'exercice ouvert du décor.
 *
 * Lancement : dev/test package=asset file=ClosingIdempotence
 */
class ClosingIdempotenceTest extends AssetFixtureTest {

	public function setUp(): void {

		parent::setUp();

		self::asset(\financialYear\FinancialYearLib::getCurrentOpenFinancialYear());

	}

	private function countAmortizations(\financialYear\FinancialYear $eFinancialYear): int {

		return Amortization::model()
			->whereFinancialYear($eFinancialYear)
			->count();

	}

	private function countOperations(\financialYear\FinancialYear $eFinancialYear): int {

		return \journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->count();

	}

	public function testAmortizeAllTwiceWritesNothingTheSecondTime(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure de référence #'.static::STRUCTURE);
		}

		$amortizationsBefore = $this->countAmortizations($eFinancialYear);

		AssetLib::amortizeAll($eFinancialYear);

		$amortizationsAfterFirst = $this->countAmortizations($eFinancialYear);
		$operationsAfterFirst = $this->countOperations($eFinancialYear);

		$this->assertTrue(
			$amortizationsAfterFirst > $amortizationsBefore,
			'la première clôture dote au moins une immobilisation, sinon le test ne démontre rien'
		);

		AssetLib::amortizeAll($eFinancialYear);

		$this->assertEquals($amortizationsAfterFirst, $this->countAmortizations($eFinancialYear), 'la seconde clôture n\'ajoute aucune dotation');
		$this->assertEquals($operationsAfterFirst, $this->countOperations($eFinancialYear), 'la seconde clôture n\'ajoute aucune écriture');

	}

	/** Une même immobilisation ne porte jamais deux dotations économiques sur le même exercice. */
	public function testNoAssetIsAmortizedTwiceOnTheSameFinancialYear(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		AssetLib::amortizeAll($eFinancialYear);
		AssetLib::amortizeAll($eFinancialYear);

		$seen = [];
		$duplicates = [];

		foreach(Amortization::model()
			->select(['asset', 'type'])
			->whereFinancialYear($eFinancialYear)
			->whereType(Amortization::ECONOMIC)
			->getCollection() as $eAmortization) {

			$assetId = $eAmortization['asset']['id'];

			if(array_key_exists($assetId, $seen)) {
				$duplicates[] = $assetId;
			}

			$seen[$assetId] = TRUE;

		}

		$this->assertTrue($seen !== [], 'l\'exercice porte des dotations, sinon le test ne démontre rien');
		$this->assertEquals([], $duplicates, 'aucune immobilisation n\'est dotée deux fois');

	}

}
?>
