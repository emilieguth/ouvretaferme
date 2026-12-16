<?php
namespace financialYear;

/**
 * Le retour des écrans qui traitent un exercice : clôturer, refermer, ouvrir, et la liasse fiscale.
 *
 * Ces écrans portent sur un exercice qui n'est pas forcément celui que la structure a choisi dans la
 * comptabilité : on clôture 2025 alors qu'on tient déjà 2026. Leur retour mène à la synthèse de
 * l'exercice traité, et la tête ne nomme pas l'exercice choisi (tranché sous mandat le
 * 2026-10-05, question 8 du lot B3 L8). Avant, les trois écrans de clôture ramenaient à l'exercice choisi,
 * et la liasse à l'exercice traité : deux destinations pour le même geste.
 *
 * Tout se rend en mémoire, sans base : la structure porte l'exercice choisi, l'écran reçoit l'autre.
 *
 * Lancement : dev/test package=financialYear file=OverviewBack
 */
class OverviewBackTest extends \Test {

	private \structure\Structure $eStructure;
	private FinancialYear $eFinancialYearChosen;
	private FinancialYear $eFinancialYearTreated;

	public function init() {

		$this->eFinancialYearChosen = new FinancialYear([
			'id' => 202,
			'startDate' => '2026-01-01',
			'endDate' => '2026-12-31',
			'closeDate' => NULL,
		]);

		$this->eFinancialYearTreated = new FinancialYear([
			'id' => 201,
			'startDate' => '2025-01-01',
			'endDate' => '2025-12-31',
			'closeDate' => NULL,
		]);

		$this->eStructure = new \structure\Structure([
			'id' => 1,
			'type' => \structure\Structure::PRODUCER,
			'eFinancialYear' => $this->eFinancialYearChosen,
		]);

	}

	/**
	 * L'adresse du disque de retour, telle que `DesignUi::getPageHeader()` la rend.
	 */
	private function getBackUrl(string $header): ?string {

		if(preg_match('/<a href="([^"]*)" class="util-page-header-back"/', $header, $match) !== 1) {
			return NULL;
		}

		return $match[1];

	}

	private function getExpectedUrl(): string {
		return \structure\StructureUi::urlOverview($this->eStructure, eFinancialYear: $this->eFinancialYearTreated);
	}

	private function assertBack(string $header, string $screen): void {

		$this->assertEquals($this->getExpectedUrl(), $this->getBackUrl($header), '« '.$screen.' » ramène à la synthèse de l\'exercice traité');

	}

	public function testExpectationTellsTheTwoYearsApart(): void {

		$url = $this->getExpectedUrl();

		$this->assertEquals('/1/exercice/201/etats-financiers/', $url, 'l\'adresse attendue est celle de l\'exercice traité');
		$this->assertDiffer(\structure\StructureUi::urlOverview($this->eStructure), $url, 'et diffère de celle de l\'exercice choisi, sans quoi le test ne prouverait rien');
		$this->assertDiffer(\overview\HeaderUi::getOverviewName($this->eFinancialYearTreated), \overview\HeaderUi::getOverviewName($this->eFinancialYearChosen), 'les deux exercices ne portent pas le même nom');

	}

	public function testClosingScreensGoBackToTheTreatedYear(): void {

		$ui = new FinancialYearUi();

		$headers = [
			'clôturer' => $ui->getCloseTitle($this->eStructure, $this->eFinancialYearTreated),
			'refermer' => $ui->getRecloseTitle($this->eStructure, $this->eFinancialYearTreated),
			'ouvrir' => $ui->getOpenTitle($this->eStructure, $this->eFinancialYearTreated),
		];

		foreach($headers as $screen => $header) {
			$this->assertBack($header, $screen);
		}

	}

	public function testTaxReturnGoesBackToTheTreatedYear(): void {

		$header = new \taxReturn\TaxReturnUi()->getTitle($this->eStructure, $this->eFinancialYearTreated, '');

		$this->assertBack($header, 'liasse fiscale');

	}

}
?>
