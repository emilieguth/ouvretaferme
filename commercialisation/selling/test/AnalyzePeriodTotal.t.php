<?php
namespace selling;

/**
 * La ligne de total de la synthèse mensuelle des ventes ne porte pas de part.
 *
 * Chaque mois écrit sa part du chiffre de l'année. La ligne de total en écrivait une aussi, calculée
 * sur le dernier mois parcouru : décembre. Elle affichait « 3 330 € 35 % », un chiffre faux. Une part
 * du total sur lui-même n'apprend rien, donc la cellule reste vide (décidé le 2026-12-14).
 *
 * Le décor est choisi pour que décembre ne fasse pas tout le chiffre : une part écrite dans la ligne
 * de total, quelle qu'en soit la source, s'y verrait.
 *
 * La synthèse d'une espèce écrit aussi sa ligne de total quand aucun mois de l'année n'est vendu.
 *
 * Rien ne se lit en base : les mois sont posés à la main.
 *
 * Lancement : dev/test package=selling file=AnalyzePeriodTotal
 */
class AnalyzePeriodTotalTest extends \Test {

	public function testTotalRowCarriesNoShare(): void {

		$cItemMonth = new \Collection([
			3 => new Item(['turnover' => 200.0, 'turnoverPrivate' => 200.0, 'turnoverPro' => 0.0]),
			12 => new Item(['turnover' => 100.0, 'turnoverPrivate' => 0.0, 'turnoverPro' => 100.0]),
		]);

		$html = (fn() => $this->getPeriodMonthTable($cItemMonth))->call(new AnalyzeUi());

		$rows = $this->getRows($html);

		// La part de décembre, un tiers de l'année : le décor atteint bien la cellule de part
		$this->assertTrue(array_key_exists('Décembre', $rows));
		$this->assertDiffer('', $rows['Décembre'][2]);
		$this->assertEquals('', $rows['Total'][2]);

	}

	/**
	 * La synthèse mensuelle d'une espèce écrit sa ligne de total sans aucun mois vendu.
	 *
	 * La synthèse ne posait la vue mensuelle qu'elle passe à getMonthlyQuantity() et getMonthlyAverage()
	 * que dans la ligne d'un mois vendu : sans mois vendu, la ligne de total lisait une variable jamais
	 * posée.
	 */
	public function testPlantTotalRowWithoutSoldMonth(): void {

		$ePlant = new \plant\Plant([
			'id' => 1,
			'cItem' => new \Collection([
				new Item(['unit' => new \product\Unit(), 'quantity' => 4.0, 'average' => 2.5]),
			]),
		]);

		$warnings = [];

		set_error_handler(function(int $level, string $message) use(&$warnings) {
			$warnings[] = $message;
			return TRUE;
		});

		try {
			$html = (fn() => $this->getPeriodMonthTable(new \Collection(), $ePlant))->call(new AnalyzeUi());
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $warnings, 'la synthèse ne lit aucune variable jamais posée');

		$rows = $this->getRows($html);

		$this->assertEquals('4', $rows['Total'][3], 'la ligne de total écrit le volume de l\'espèce');

	}

	/**
	 * Le texte de chaque cellule, ligne par ligne, rangé par le libellé de la première cellule.
	 */
	private function getRows(string $html): array {

		$document = new \DOMDocument();
		$document->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR);

		$rows = [];

		foreach($document->getElementsByTagName('tr') as $row) {

			$cells = [];

			foreach($row->getElementsByTagName('td') as $cell) {
				$cells[] = trim($cell->textContent);
			}

			if($cells !== []) {
				$rows[$cells[0]] = $cells;
			}

		}

		return $rows;

	}

}
