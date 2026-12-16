<?php
namespace asset;

/**
 * Cohérence de la reprise des amortissements (contrôle A à l'import des immos) :
 * AmortizationLib::getTheoreticalAmortizationBefore calcule ce que la reprise
 * (economicAmortization) DEVRAIT valoir à la borne de reprise pour une immo amortie
 * selon la méthode et la durée saisies.
 *
 * Lancement : dev/test package=asset file=Amortization
 */
class AmortizationTest extends \account\AccountingTest {

	/** Immo « matériel de transport » : 3500 € linéaire 60 mois, mise en service le 08/11/2024. */
	private function eAssetSample(float $economicAmortization = 0.0): Asset {

		return new Asset([
			'accountLabel' => '21820000',
			'value' => 3500.0,
			'residualValue' => 0.0,
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 60,
			'economicDurationScale' => 'month',
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 60,
			'fiscalDurationScale' => 'month',
			'startDate' => '2024-11-08',
			'acquisitionDate' => '2024-11-08',
			'economicAmortization' => $economicAmortization,
			'resumeDate' => NULL,
			'endedDate' => NULL,
			'isExcess' => FALSE,
			'cRevision' => new \Collection(),
		]);
	}

	/** Théorique cumulé avant 2025 d'une immo mise en service le 08/11/2024 ≈ 103,06 (prorata ~1,77 mois). */
	public function testTheoreticalBeforeBoundary(): void {

		$theoretical = AmortizationLib::getTheoreticalAmortizationBefore($this->eAssetSample(), '2025-01-01');

		$this->assertEquals(103.06, round($theoretical, 2), 'théorique de reprise au 31/12/2024');
	}

	/** Une immo mise en service DANS l'exercice courant n'a aucune reprise théorique. */
	public function testNoneIfStartsInCurrentYear(): void {

		$eAsset = $this->eAssetSample();
		$eAsset['startDate'] = '2025-03-01';
		$eAsset['acquisitionDate'] = '2025-03-01';

		$this->assertEquals(0.0, AmortizationLib::getTheoreticalAmortizationBefore($eAsset, '2025-01-01'), 'pas de reprise si mise en service dans l\'exercice');
	}

	/** Mode « sans amortissement » → pas de reprise théorique. */
	public function testNoneIfWithout(): void {

		$eAsset = $this->eAssetSample();
		$eAsset['economicMode'] = Asset::WITHOUT;

		$this->assertEquals(0.0, AmortizationLib::getTheoreticalAmortizationBefore($eAsset, '2025-01-01'), 'pas de reprise si mode WITHOUT');
	}

}
?>
