<?php
namespace asset;

/**
 * Le contrôle de reprise à l'import des immobilisations.
 *
 * Un écart entre le montant déjà amorti saisi et l'amortissement théorique reste un avertissement :
 * il peut venir d'une méthode antérieure différente ou d'arrondis, et l'utilisateur tranche.
 *
 * Sauf quand le plan est DÉJÀ ACHEVÉ à la date de reprise : plus aucune période ne restera à courir,
 * et ce qui manque au cumul ne s'amortira jamais. Cet écart-là bloque, parce qu'aucun écran ne
 * permet de corriger le montant déjà amorti après l'import.
 *
 * Lancement : dev/test package=asset file=CsvResume
 */
class CsvResumeTest extends \account\AccountingTest {

	private function ligne(string $startDate, int $duration, float $value, float $amortization): array {

		return [
			'account' => '215',
			'accountId' => 1,
			'accountLabel' => '21540000',
			'description' => 'Fiche de test',
			'value' => $value,
			'residualValue' => 0.0,
			'economicMode' => Asset::LINEAR,
			'economicDuration' => $duration,
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => $duration,
			'acquisitionDate' => $startDate,
			'startDate' => $startDate,
			'economicAmortization' => $amortization,
		];

	}

	/**
	 * Le cas de la brouette : 264,15 € sur 36 mois depuis le 01/07/2021, donc soldée le 01/07/2024,
	 * reprise au 01/01/2025 avec 222,02 € seulement. Les 42,13 € manquants ne s'amortiraient jamais.
	 */
	public function testEndedPlanWithMissingAmortizationBlocks(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		$asset = $this->ligne('2021-07-01', 36, 264.15, 222.02);

		$errors = CsvLib::getResumeErrors($asset, $eFinancialYear);

		$this->assertEquals(TRUE, in_array('economicAmortizationEnded', $errors['errors']), 'le plan achevé et le cumul incomplet bloquent');
		$this->assertEquals(NULL, $errors['warning'], 'et ne se contentent pas d\'un avertissement');

	}

	/**
	 * Le même plan achevé, mais le cumul complet : rien à signaler, c'est une reprise correcte.
	 */
	public function testEndedPlanFullyAmortizedPasses(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		$errors = CsvLib::getResumeErrors($this->ligne('2021-07-01', 36, 264.15, 264.15), $eFinancialYear);

		$this->assertEquals([], $errors['errors'], 'une reprise soldée passe');
		$this->assertEquals(NULL, $errors['warning'], '');

	}

	/**
	 * Un cumul nul sur un bien en service depuis des années bloque, même si son plan court encore :
	 * zéro n'est pas une méthode d'amortissement, c'est une omission, et l'importer ainsi ré-amortit
	 * le bien en entier. C'est le défaut qui a produit 41 fiches et 19 165 € sur le parc.
	 */
	public function testZeroAmortizationOnAnOldAssetBlocks(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		// 15 000 € sur 84 mois depuis 2023 : au 01/01/2025 le théorique dépasse largement la tolérance.
		$errors = CsvLib::getResumeErrors($this->ligne('2023-01-01', 84, 15000.0, 0.0), $eFinancialYear);

		$this->assertEquals(TRUE, in_array('economicAmortizationMissing', $errors['errors']), 'un cumul nul bloque');
		$this->assertEquals(NULL, $errors['warning'], 'et ne se contente pas d\'un avertissement');

	}

	/**
	 * La contrepartie : un cumul nul reste acceptable quand le théorique l'est aussi, par exemple un
	 * bien mis en service quelques jours avant la reprise. C'est la tolérance qui tranche.
	 */
	public function testZeroAmortizationOnARecentAssetPasses(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		// Mis en service quinze jours avant la reprise : le théorique reste sous la tolérance.
		$errors = CsvLib::getResumeErrors($this->ligne('2024-12-16', 120, 1200.0, 0.0), $eFinancialYear);

		$this->assertEquals([], $errors['errors'], 'un bien tout juste mis en service ne bloque pas');

	}

	/**
	 * Un plan encore en cours reste un simple avertissement : l'écart pourra se résorber, les
	 * périodes suivantes restant à courir.
	 */
	public function testRunningPlanOnlyWarns(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		// 1 200 € sur 120 mois depuis 2021 : le plan court jusqu'en 2031.
		$errors = CsvLib::getResumeErrors($this->ligne('2021-01-01', 120, 1200.0, 100.0), $eFinancialYear);

		$this->assertEquals([], $errors['errors'], 'un plan en cours ne bloque pas');
		$this->assertDiffer(NULL, $errors['warning'], 'il avertit');

	}

	/**
	 * La tolérance vaut dans les deux cas : trois centimes d'arrondi ne bloquent ni n'avertissent.
	 * Une fiche du parc traîne exactement cet écart.
	 */
	public function testRoundingStaysSilent(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		$errors = CsvLib::getResumeErrors($this->ligne('2021-07-01', 36, 264.15, 264.12), $eFinancialYear);

		$this->assertEquals([], $errors['errors'], 'trois centimes ne bloquent pas');
		$this->assertEquals(NULL, $errors['warning'], 'et n\'avertissent pas non plus');

	}

}
?>
