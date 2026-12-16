<?php
namespace main;

/**
 * La commune d'une ferme posée sur le tracé (`FranceUi::getPoint()`) tombe dans son département, lu sur les anneaux de
 * `france.svg`, et un point en mer ne tombe dans aucun : c'est la projection de l'en-tête du tracé, pas un calage sur
 * les bornes d'une carte.
 */
class FrancePointTest extends \Test {

	// [département, longitude, latitude] : Clermont-Ferrand, à l'intérieur ; Brest, sur la côte ; Jobourg, à la pointe
	// d'un département allongé. Le centre de chaque commune, arrondi au centième : jamais la position d'une structure.
	const COMMUNES = [
		'Clermont-Ferrand' => ['63', 3.08, 45.78],
		'Brest' => ['29', -4.49, 48.39],
		'Jobourg' => ['50', -1.91, 49.68],
	];

	public function testCommunes() {

		$rings = $this->getRings();

		foreach(self::COMMUNES as $name => [$department, $lng, $lat]) {

			[$x, $y] = FranceUi::getPoint($lng, $lat);

			$this->assertEquals([$department], $this->getDepartments($rings, $x, $y), $name.' tombe hors de son département');

		}

	}

	public function testSea() {

		$rings = $this->getRings();

		// L'Atlantique au large de la Vendée, le golfe du Lion.
		foreach([[-3.0, 46.5], [4.0, 43.0]] as [$lng, $lat]) {

			[$x, $y] = FranceUi::getPoint($lng, $lat);

			$this->assertEquals([], $this->getDepartments($rings, $x, $y), 'un point en mer tombe dans un département');

		}

	}

	/**
	 * La contre-épreuve : un calage sur les bornes du tracé, x 0 à la pointe de Corsen et 910 au Bas-Rhin, y 0 au Nord
	 * et 867 aux Pyrénées-Orientales, met Brest et Jobourg hors de leur département. Le test distingue donc la projection
	 * d'un calage vraisemblable.
	 */
	public function testBoundsFit() {

		$rings = $this->getRings();

		foreach(['Brest', 'Jobourg'] as $name) {

			[$department, $lng, $lat] = self::COMMUNES[$name];

			$x = (910 / (8.230 + 4.795)) * ($lng + 4.795);
			$y = (867 / (42.333 - 51.089)) * ($lat - 51.089);

			$this->assertDiffer([$department], $this->getDepartments($rings, $x, $y), 'le calage sur les bornes met '.$name.' dans son département');

		}

	}

	/**
	 * Les anneaux de chaque département, en commandes absolues `M` et `Z` comme `FranceUi::getOutlineViewBox()` les lit.
	 */
	private function getRings(): array {

		preg_match_all('/<path id="fr-([^"]+)" d="([^"]*)"/', FranceUi::getSvg() ?? '', $matches, PREG_SET_ORDER);

		$this->assertTrue(count($matches) > 90, 'le tracé ne porte pas les départements');

		$rings = [];

		foreach($matches as [, $department, $d]) {

			foreach(preg_split('/M/', $d, flags: PREG_SPLIT_NO_EMPTY) as $ring) {

				preg_match_all('/(-?[0-9.]+),(-?[0-9.]+)/', $ring, $points, PREG_SET_ORDER);

				if($points !== []) {
					$rings[$department][] = array_map(fn(array $point) => [(float)$point[1], (float)$point[2]], $points);
				}

			}

		}

		return $rings;

	}

	// Pair-impair : un point dans un trou d'un département croise deux anneaux.
	private function getDepartments(array $rings, float $x, float $y): array {

		$departments = [];

		foreach($rings as $department => $list) {

			$inside = FALSE;

			foreach($list as $ring) {

				$count = count($ring);

				for($i = 0; $i < $count; $i++) {

					[$x1, $y1] = $ring[$i];
					[$x2, $y2] = $ring[($i + 1) % $count];

					if(($y1 > $y) !== ($y2 > $y) and $x < ($x2 - $x1) * ($y - $y1) / ($y2 - $y1) + $x1) {
						$inside = !$inside;
					}

				}

			}

			if($inside) {
				$departments[] = (string)$department;
			}

		}

		return $departments;

	}

}
?>
