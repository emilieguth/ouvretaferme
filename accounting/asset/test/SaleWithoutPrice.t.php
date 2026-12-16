<?php
namespace asset;

/**
 * Une vente sortie sans prix enregistré : l'écran de clôture compte sa sortie à zéro, soit moins sa valeur nette
 * (`ClosingLib::getChecksData()`), et la fiche dit le même résultat, avec un prix de zéro qu'elle signale comme non
 * saisi (`AssetLib::prepareSummary()`). Au livre des recettes, ni l'un ni l'autre ne montre de résultat.
 *
 * Sur F5, exercice 2026 ouvert : 1 200 sur 60 mois en service le 01/01/2026, vendu le 30/06/2026, soit 179 jours
 * d'une année commerciale de 360. Dotation 1 200 / 5 × 179 / 360 = 119,33, valeur nette 1 080,67.
 *
 * Lancement : dev/test package=asset file=SaleWithoutPrice
 */
class SaleWithoutPriceTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	public function testSaleWithoutPrice(): void {

		$this->eachDisposal(NULL, -1080.67);

	}

	/** Témoin : vendu 300, le prix saisi fonde le résultat, 300 − 1 080,67. */
	public function testSaleWithPrice(): void {

		$this->eachDisposal(300.0, -780.67);

	}

	private function eachDisposal(?float $amountSold, float $result): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear['status'] === \financialYear\FinancialYear::OPEN and $eFinancialYear->hasClosed() === FALSE, 'l\'exercice 2026 ouvert et jamais clôturé sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear, $amountSold, $result) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($eFinancialYear, \financialYear\FinancialYear::ACCOUNTING, TRUE);

			$eAsset = self::asset($this->findFinancialYearByYear('2026'), ['value' => 1200.0]);

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$eFinancialYearRegime = $this->findFinancialYearByYear('2026');

			AssetLib::dispose(AssetLib::getById($eAsset['id']), [
				'disposalReason' => Asset::SALE,
				'endedDate' => '2026-06-30',
				'amountSold' => 300.0,
			], simulate: FALSE);

			if($amountSold === NULL) {
				// Sans build() : le panneau Céder exige le prix d'une vente (`amountSold.missing`), le décor pose une
				// sortie enregistrée sans lui, comme la vente saisie avant cette règle
				Asset::model()->update($eAsset, ['amountSold' => NULL]);
			}

			\financialYear\ClosingLib::getChecksData(\structure\Structure::getConnected(), $eFinancialYearRegime);

			$eAssetClosing = $eFinancialYearRegime['cAssetDisposed']->find(fn($e) => $e->is($eAsset), limit: 1, default: new Asset());

			$eAssetSheet = AssetLib::getById($eAsset['id']);
			AssetLib::prepareSummary($eAssetSheet, AssetLib::getDisposalFinancialYear($eAssetSheet));

			$this->assertEquals($amountSold === NULL, $eAssetSheet['isPriceMissing'], $regime.' : la fiche dit si le prix manque');

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {

				$this->assertTrue($eAssetClosing->empty(), $regime.' : aucune sortie à l\'écran de clôture');
				$this->assertTrue($eAssetSheet['isDisposedAtCashReceipts'], $regime.' : la fiche ne montre pas de résultat');

			} else {

				$this->assertTrue($eAssetClosing->notEmpty(), $regime.' : la sortie est à l\'écran de clôture');
				$this->assertEquals(
					[$result, $result],
					[$eAssetClosing['disposalResult'], $eAssetSheet['disposalResult']],
					$regime.' : la clôture et la fiche disent le même résultat'
				);

			}

		});

	}

	/**
	 * Le régime ne change pas en cours d'exercice dans le produit : le cas le pose à chaque tour, comme
	 * `ClosingDisposalNetValueTest::setRegime()`. FinancialYearLib mémoïse les exercices, d'où la purge.
	 */
	private function setRegime(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, bool $hasVat): void {

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures,
		// et la porte de l'assujettissement ne se rouvre pas sur un exercice qui a sa réponse.
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) ? \financialYear\FinancialYear::CASH : \financialYear\FinancialYear::ACCRUAL,
		]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('hasVat')
			->delete();
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', $hasVat, $eFinancialYear['startDate']);

	}

}
?>
