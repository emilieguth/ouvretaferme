<?php
namespace series;

/**
 * Le recalcul de la surface d'une série à la saisie, `Series.updateArea()`, lit l'utilisation du sol cochée et la
 * planche du formulaire, puis met à jour les productions. Le formulaire complet de la série, à la création comme à
 * la modification (`SeriesUi::getSeriesLayout()`), le branche sur l'objectif et la planche, et lui seul.
 *
 * La bulle qui modifie l'objectif depuis la fiche de la série ou le prévisionnel (`FormUi::quick()`) ne reçoit que
 * le champ, par le même describer. Tant que le describer branchait le recalcul, chaque frappe dans la bulle levait
 * une TypeError, faute d'utilisation du sol à lire.
 *
 * Lancement : dev/test package=series file=SeriesAreaRecalculation
 */
class SeriesAreaRecalculationTest extends SeriesFixtureTest {

	const HANDLER = 'Series.updateArea(this)';

	public function testQuickTargetHasNoRecalculation(): void {

		foreach([Series::BED => 'lengthTarget', Series::BLOCK => 'areaTarget'] as $use => $property) {

			$eSeries = $this->getSeriesTarget($use);

			$h = new \util\FormUi()->quick($eSeries, $property);

			$this->assertTrue(str_contains($h, 'name="'.$property.'"'), 'la bulle ne porte pas le champ '.$property);
			$this->assertFalse(str_contains($h, self::HANDLER), 'la bulle de '.$property.' recalcule une surface sans utilisation du sol à lire');

		}

	}

	public function testFullFormRecalculatesOnEachField(): void {

		foreach([Series::BED, Series::BLOCK] as $use) {

			$h = $this->getLayout($this->getSeriesTarget($use));

			foreach(['use', 'areaTarget', 'lengthTarget', 'bedWidth', 'alleyWidth'] as $property) {
				$this->assertEquals(1, preg_match('/<input[^>]*name="'.$property.'"[^>]*>/', $h), 'le formulaire complet ne porte pas '.$property);
			}

			foreach(['areaTarget', 'lengthTarget', 'bedWidth', 'alleyWidth'] as $property) {
				$this->assertEquals(1, preg_match('/<input(?=[^>]*name="'.$property.'")[^>]*oninput="'.preg_quote(self::HANDLER, '/').'"/', $h), $property.' ne recalcule pas la surface dans le formulaire complet ('.$use.')');
			}

		}

	}

	private function getSeriesTarget(string $use): Series {

		return new Series([
			'id' => 1,
			'structure' => $this->eStructure,
			'use' => $use,
			'areaTarget' => 96,
			'lengthTarget' => ($use === Series::BED) ? 80 : NULL,
			'bedWidth' => ($use === Series::BED) ? 70 : NULL,
			'alleyWidth' => ($use === Series::BED) ? 50 : NULL,
		]);

	}

	private function getLayout(Series $eSeries): string {

		$method = new \ReflectionMethod(SeriesUi::class, 'getSeriesLayout');

		return $method->invoke(new SeriesUi(), new \util\FormUi(), $eSeries, [], []);

	}

}
?>
