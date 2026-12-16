<?php
namespace main;

class DesignRailTest extends \Test {

	/**
	 * Une plage se place en pour cent de l'axe, à trois décimales.
	 */
	public function testRange() {

		$this->assertEquals([25.0, 50.0], DesignUi::getRailRange(4, 1, 3));
		$this->assertEquals([33.333, 33.333], DesignUi::getRailRange(3, 1, 2));

	}

	/**
	 * Une plage qui déborde de l'axe est rognée à ses bords : elle commence à 0 et finit à 100, sans glisser.
	 */
	public function testRangeClipped() {

		// Sur 52 pas, de -3 à 2 : seuls les pas 0 à 2 se dessinent
		$this->assertEquals([0.0, 3.846], DesignUi::getRailRange(52, -3, 2));

		// De 50 à 55 : la plage s'arrête au bout de l'axe
		$this->assertEquals([96.154, 3.846], DesignUi::getRailRange(52, 50, 55));

		// Plus large que l'axe des deux côtés : l'axe entier
		$this->assertEquals([0.0, 100.0], DesignUi::getRailRange(10, -5, 20));

	}

	/**
	 * Une plage courte garde un pour cent de l'axe, et reste dans l'axe quand elle le finit.
	 */
	public function testRangeMinimum() {

		$this->assertEquals([50.0, 1.0], DesignUi::getRailRange(100, 50, 50));
		$this->assertEquals([99.0, 1.0], DesignUi::getRailRange(100, 100, 100));
		$this->assertEquals([0.0, 1.0], DesignUi::getRailRange(100, -2, 0));

	}

}
?>
