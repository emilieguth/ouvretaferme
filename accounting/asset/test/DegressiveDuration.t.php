<?php
namespace asset;

/**
 * Le dégressif ne s'applique qu'aux biens d'une durée d'au moins trois ans (CGI, art. 39 A, 1) : la fiche saisie
 * comme le formulaire la poste refuse une durée plus courte, en durée économique comme en durée fiscale, et le
 * linéaire reste libre sur la même durée.
 *
 * Lancement : dev/test package=asset file=DegressiveDuration
 */
class DegressiveDurationTest extends AssetFixtureTest {

	public function testEconomicDurationUnderThreeYearsIsRefused(): void {

		$this->assertEquals(TRUE, $this->build(['economicMode' => Asset::DEGRESSIVE, 'fiscalMode' => Asset::DEGRESSIVE, 'economicDuration' => 24, 'fiscalDuration' => 36])->has('Asset::economicDuration.degressive'), 'dégressif sur 24 mois refusé');
		$this->assertEquals(FALSE, $this->build(['economicMode' => Asset::DEGRESSIVE, 'fiscalMode' => Asset::DEGRESSIVE, 'economicDuration' => 36, 'fiscalDuration' => 36])->has('Asset::economicDuration.degressive'), 'dégressif sur 36 mois accepté');
		$this->assertEquals(FALSE, $this->build(['economicMode' => Asset::LINEAR, 'fiscalMode' => Asset::LINEAR, 'economicDuration' => 24, 'fiscalDuration' => 24])->has('Asset::economicDuration.degressive'), 'linéaire sur 24 mois accepté');

	}

	public function testFiscalDurationUnderThreeYearsIsRefused(): void {

		$this->assertEquals(TRUE, $this->build(['economicMode' => Asset::LINEAR, 'fiscalMode' => Asset::DEGRESSIVE, 'economicDuration' => 36, 'fiscalDuration' => 24])->has('Asset::fiscalDuration.degressive'), 'dégressif fiscal sur 24 mois refusé');
		$this->assertEquals(FALSE, $this->build(['economicMode' => Asset::LINEAR, 'fiscalMode' => Asset::DEGRESSIVE, 'economicDuration' => 36, 'fiscalDuration' => 36])->has('Asset::fiscalDuration.degressive'), 'dégressif fiscal sur 36 mois accepté');

	}

	public function testDurationInYearsUnderThreeIsRefused(): void {

		foreach([1, 2] as $years) {
			$this->assertEquals(TRUE, $this->build(['economicMode' => Asset::DEGRESSIVE, 'fiscalMode' => Asset::DEGRESSIVE, 'economicDuration' => $years, 'economicDurationScale' => 'year', 'fiscalDuration' => 3, 'fiscalDurationScale' => 'year'])->has('Asset::economicDuration.degressive'), 'dégressif sur '.$years.' an(s) saisi en années refusé');
			$this->assertEquals(TRUE, $this->build(['economicMode' => Asset::LINEAR, 'fiscalMode' => Asset::DEGRESSIVE, 'economicDuration' => 3, 'economicDurationScale' => 'year', 'fiscalDuration' => $years, 'fiscalDurationScale' => 'year'])->has('Asset::fiscalDuration.degressive'), 'dégressif fiscal sur '.$years.' an(s) saisi en années refusé');
		}

		$fw = $this->build(['economicMode' => Asset::DEGRESSIVE, 'fiscalMode' => Asset::DEGRESSIVE, 'economicDuration' => 3, 'economicDurationScale' => 'year', 'fiscalDuration' => 3, 'fiscalDurationScale' => 'year']);
		$this->assertEquals(FALSE, $fw->has('Asset::economicDuration.degressive'), 'dégressif sur 3 ans saisi en années accepté');
		$this->assertEquals(FALSE, $fw->has('Asset::fiscalDuration.degressive'), 'dégressif fiscal sur 3 ans saisi en années accepté');

	}

	/**
	 * La fiche du décor, saisie avec les modes et les durées du cas, l'unité de durée postée explicitement.
	 */
	private function build(array $input): \FailWatch {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Les contrôles de la fiche lisent l'exercice du contexte, que StructureLib::load() pose sur le web
		\structure\Structure::getConnected()['eFinancialYear'] = $eFinancialYear;

		$fw = new \FailWatch();

		new Asset()->build(AssetLib::getPropertiesCreate(), $input + [
			'accountNumber' => '215',
			'accountLabel' => '21540000',
			'acquisitionDate' => $eFinancialYear['startDate'],
			'acquisitionVat' => TRUE,
			'value' => 1200.0,
			'residualValue' => 0.0,
			'startDate' => $eFinancialYear['startDate'],
			'description' => 'Durée du dégressif',
			'economicDurationScale' => 'month',
			'fiscalDurationScale' => 'month',
			'isExcess' => FALSE,
			'economicAmortization' => 0.0,
		]);

		return $fw;

	}

}
?>
