<?php
namespace asset;

/**
 * Le prix de sortie de l'écran de clôture : la fiche chargée par `AssetLib::getAssetsByFinancialYear()` porte son motif
 * de sortie, et `Asset::acceptDisposalAmount()` dit si elle peut encore recevoir un prix. La mise au rebut n'en accepte
 * aucun, un sinistre sans indemnité en attend un.
 *
 * Sur F5, exercice 2026 ouvert : trois biens de 1 200 sortis le 30/06/2026, au rebut, par un sinistre sans indemnité,
 * par un sinistre indemnisé.
 *
 * Lancement : dev/test package=asset file=ClosingDisposalPrice
 */
class ClosingDisposalPriceTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	public function testDisposalAmountByDisposalReason(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAssetScrapped = $this->dispose($eFinancialYear, 'Bien mis au rebut', ['disposalReason' => Asset::SCRAPPING]);
		$eAssetLost = $this->dispose($eFinancialYear, 'Bien sinistré sans indemnité', ['disposalReason' => Asset::LOSS]);
		$eAssetIndemnified = $this->dispose($eFinancialYear, 'Bien sinistré indemnisé', ['disposalReason' => Asset::LOSS, 'amountSold' => 500.0]);

		\financialYear\ClosingLib::getChecksData(\structure\Structure::getConnected(), $eFinancialYear);

		// Le motif de sortie vient de Asset::getSelection() : sans lui, la fiche ne se classerait pas
		$disposed = [];

		foreach($eFinancialYear['cAssetDisposed'] as $eAssetDisposed) {
			$eAssetDisposed->expects(['amountSold', 'disposalReason']);
			$disposed[$eAssetDisposed['id']] = $eAssetDisposed;
		}

		foreach([$eAssetScrapped, $eAssetLost, $eAssetIndemnified] as $eAsset) {
			$this->assertTrue(isset($disposed[$eAsset['id']]), 'le bien '.$eAsset['id'].' est sorti dans l\'exercice');
		}

		$this->assertFalse($disposed[$eAssetScrapped['id']]->acceptDisposalAmount(), 'la mise au rebut n\'accepte aucun prix');
		$this->assertTrue($disposed[$eAssetLost['id']]->acceptDisposalAmount(), 'le sinistre attend une indemnité');
		$this->assertTrue($disposed[$eAssetIndemnified['id']]->acceptDisposalAmount(), 'le sinistre indemnisé accepte un prix');
		$this->assertEquals(500.0, (float)$disposed[$eAssetIndemnified['id']]['amountSold'], 'l\'indemnité accordée est sur la fiche');
		$this->assertEquals(NULL, $disposed[$eAssetLost['id']]['amountSold'], 'le sinistre sans indemnité n\'a pas de prix');

	}

	private function dispose(\financialYear\FinancialYear $eFinancialYear, string $description, array $input): Asset {

		$eAsset = self::asset($eFinancialYear, ['value' => 1200.0, 'description' => $description]);

		AssetLib::dispose(AssetLib::getById($eAsset['id']), $input + ['endedDate' => '2026-06-30'], simulate: FALSE);

		return $eAsset;

	}

}
?>
