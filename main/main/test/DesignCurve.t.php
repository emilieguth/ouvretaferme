<?php
namespace main;

class DesignCurveTest extends \Test {

	/**
	 * Sans icône, la courbe reste le seul svg : aucun cadre ne réserve de place à gauche.
	 */
	public function testWithoutIcon() {

		$h = DesignUi::getCurve([0.0, 50.0, NULL], [['value' => 100.0, 'dashed' => FALSE]]);

		$this->assertEquals([], $this->getIcons($h));
		$this->assertFalse($this->hasFrame($h), 'un cadre est posé sans icône');

		// Avec frame, le cadre est posé sans icône, pour que la courbe parte du même bord que ses voisines
		$h = DesignUi::getCurve([0.0, 50.0, NULL], [['value' => 100.0, 'dashed' => FALSE]], frame: TRUE);

		$this->assertEquals([], $this->getIcons($h));
		$this->assertTrue($this->hasFrame($h), 'frame ne pose pas le cadre');

	}

	/**
	 * Une icône se pose à la hauteur du trait de son repère, dans l'ordre des repères ; un repère sans icône n'en pose
	 * pas. Toutes sont dans le cadre qui leur réserve une colonne.
	 */
	public function testIcons() {

		$h = DesignUi::getCurve([0.0, 50.0, 100.0], [
			['value' => 200.0, 'dashed' => FALSE, 'icon' => '<i>A</i>'],
			['value' => 100.0, 'dashed' => TRUE],
			['value' => 50.0, 'dashed' => TRUE, 'icon' => '<i>B</i>'],
		]);

		$dom = new \DOMDocument();
		$dom->loadXML($h);

		$limits = [];

		foreach($dom->getElementsByTagName('line') as $line) {
			if(str_contains($line->getAttribute('class'), 'util-curve-limit')) {
				$limits[] = (float)$line->getAttribute('y1');
			}
		}

		$this->assertEquals(3, count($limits));

		$this->assertEquals([
			['text' => 'A', 'y' => round($limits[0] / 40 * 100, 2)],
			['text' => 'B', 'y' => round($limits[2] / 40 * 100, 2)],
		], $this->getIcons($h));

		$this->assertTrue($this->hasFrame($h), 'les icônes sont posées sans cadre');

	}

	private function hasFrame(string $h): bool {

		$dom = new \DOMDocument();
		$dom->loadXML($h);

		return ($dom->documentElement->getAttribute('class') === 'util-curve-frame');

	}

	private function getIcons(string $h): array {

		$dom = new \DOMDocument();
		$dom->loadXML($h);

		$icons = [];

		foreach($dom->getElementsByTagName('span') as $span) {

			if($span->getAttribute('class') !== 'util-curve-limit-icon') {
				continue;
			}

			preg_match('/--curve-limit-y: ([\d.]+)%/', $span->getAttribute('style'), $match);

			$icons[] = ['text' => $span->textContent, 'y' => (float)$match[1]];

		}

		return $icons;

	}

}
