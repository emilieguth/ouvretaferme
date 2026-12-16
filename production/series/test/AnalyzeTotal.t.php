<?php
namespace series;

/**
 * Les lignes Total des tableaux de l'analyse du temps de travail (`AnalyzeUi`) : une cellule par colonne de
 * l'en-tête, chacune fermée. Une colonne sans objet sur un total, la catégorie, la part, les mois et les gestes, reste
 * une cellule vide.
 *
 * Rien n'est lu ni écrit en base : les relevés sont construits à la main.
 *
 * Lancement : dev/test package=series file=AnalyzeTotal
 */
class AnalyzeTotalTest extends \Test {

	private \structure\Structure $eStructure;

	public function init(): void {

		$this->eStructure = new \structure\Structure(['id' => 1, 'name' => 'Structure A', 'vignette' => NULL, 'type' => \structure\Structure::PRODUCER, 'vatFrequency' => NULL, 'hasVat' => FALSE]);
		\structure\Structure::setConnected($this->eStructure);

	}

	public function tearDown(): void {
		\structure\Structure::resetConnected();
	}

	private function call(string $method, mixed ...$args): string {
		return new \ReflectionMethod(AnalyzeUi::class, $method)->invoke(new AnalyzeUi(), ...$args);
	}

	/**
	 * La largeur de l'en-tête et celle de la ligne Total, colspan compris, et l'intitulé de sa première cellule.
	 */
	private function getWidths(string $html): array {

		$document = new \DOMDocument();
		$document->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR);
		$xpath = new \DOMXPath($document);

		$width = function(\DOMNode $row) use($xpath): int {

			$width = 0;

			foreach($xpath->query('th|td', $row) as $cell) {
				$width += (int)($cell->getAttribute('colspan') ?: 1);
			}

			return $width;

		};

		return [
			'head' => $width($xpath->query('//thead/tr')->item(0)),
			'total' => $width($xpath->query('//tr[@class="tr-bold"]')->item(0)),
			'label' => trim($xpath->query('//tr[@class="tr-bold"]/td')->item(0)->textContent),
			'first' => trim($xpath->query('//thead/tr/th')->item(0)->textContent),
			'rows' => $xpath->query('//tbody/tr')->length,
		];

	}

	private function assertClosed(string $html, string $what): void {
		$this->assertEquals(substr_count($html, '<td'), substr_count($html, '</td>'), $what.' : chaque cellule se ferme');
	}

	private function getActions(): \Collection {

		return new \Collection([
			new Timesheet(['action' => new \work\Action(['id' => 1, 'name' => 'Semis']), 'category' => new \work\Category(['id' => 1, 'name' => 'Culture']), 'timeTotal' => 10.0]),
			new Timesheet(['action' => new \work\Action(['id' => 2, 'name' => 'Récolte']), 'category' => new \work\Category(['id' => 1, 'name' => 'Culture']), 'timeTotal' => 4.0]),
		]);

	}

	/** Par intervention : la ligne Total couvre la catégorie en vue annuelle, les douze mois en vue mensuelle. */
	public function testBestActions(): void {

		$monthly = new \Collection([1 => new \Collection([1 => new \Collection([3 => new Timesheet(['timeTotal' => 4.0])])])]);

		foreach([FALSE => 5, TRUE => 16] as $isMonthly => $columns) {

			$html = $this->call('getBestActionsTable', $this->eStructure, 2026, NULL, NULL, $this->getActions(), $monthly, (bool)$isMonthly);
			$widths = $this->getWidths($html);

			$vue = $isMonthly ? 'la vue mensuelle' : 'la vue annuelle';

			$this->assertEquals($columns, $widths['head'], $vue.' : les colonnes de l\'en-tête');
			$this->assertEquals($columns, $widths['total'], $vue.' : la ligne Total couvre l\'en-tête');
			$this->assertEquals(s("Total"), $widths['label']);
			$this->assertEquals(2, $widths['rows'] - 1, $vue.' : les deux interventions, puis le total');
			$this->assertClosed($html, $vue);
			$this->assertEquals($isMonthly ? 0 : 1, substr_count($html, '<td class="hide-xs-down"></td>'), $vue.' : la cellule de la catégorie ne se pose que si la colonne existe');

		}

	}

	/** Par série : trois colonnes, le total ne pose pas de quatrième cellule sous la part. */
	public function testSeries(): void {

		$cTimesheet = new \Collection([
			new Timesheet(['series' => new Series(['id' => 1, 'name' => 'Carotte', 'structure' => $this->eStructure, 'mode' => Series::OPEN_FIELD]), 'timeTotal' => 10.0]),
			new Timesheet(['series' => new Series(), 'timeTotal' => 2.0]),
		]);

		$html = $this->call('getSeriesTable', $cTimesheet);
		$widths = $this->getWidths($html);

		$this->assertEquals(3, $widths['head']);
		$this->assertEquals(3, $widths['total'], 'la ligne Total couvre l\'en-tête, sans cellule de trop');
		$this->assertClosed($html, 'par série');

	}

	/** Par mois : le temps total se ferme avant la cellule de la part, laissée vide. */
	public function testPeriodMonth(): void {

		$html = new AnalyzeUi()->getPeriodMonthTable(new \Collection([3 => new Timesheet(['timeTotal' => 4.0]), 5 => new Timesheet(['timeTotal' => 6.0])]));
		$widths = $this->getWidths($html);

		$this->assertEquals(3, $widths['head']);
		$this->assertEquals(3, $widths['total']);
		$this->assertClosed($html, 'par mois');

	}

	/** Les interventions d'une espèce : même tableau que par mois, avec le total du temps. */
	public function testPlantActions(): void {

		$ePlant = new \plant\Plant(['id' => 3, 'name' => 'Tomate', 'structure' => $this->eStructure]);

		$cTimesheet = new \Collection([
			new Timesheet(['action' => new \work\Action(['id' => 1, 'name' => 'Semis']), 'timeTotal' => 10.0, 'cTimesheetUser' => new \Collection()]),
			new Timesheet(['action' => new \work\Action(['id' => 2, 'name' => 'Récolte']), 'timeTotal' => 4.0, 'cTimesheetUser' => new \Collection()]),
		]);

		$html = $this->call('getPlantActionsTable', $ePlant, 2026, $cTimesheet, new \Collection());

		$widths = $this->getWidths($html);

		$this->assertEquals(s("Intervention"), $widths['first'], 'la première colonne liste des interventions');
		$this->assertEquals(3, $widths['head']);
		$this->assertEquals(3, $widths['total']);
		$this->assertClosed($html, 'les interventions d\'une espèce');

	}

}
?>
