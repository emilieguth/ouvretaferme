<?php
namespace map;

/**
 * Les dimensions qu'un abri tracé tire de son contour (MapLib::getDimensions()) : un rectangle se mesure sur ses côtés, un autre
 * contour sur le plus petit rectangle qui l'englobe. Le navigateur fait le même calcul (MapDrawingPolygon.getDimensions()), dont
 * les valeurs ont été relevées dans Chrome sur les mêmes points. Un jardin ne se rouvre en rectangle, avec ses dimensions, que
 * resté rectangle sans qu'un sommet bouge seul (MapLib::isGardenRectangleRing()).
 *
 * Lancement : dev/test package=map file=Dimensions
 */
class DimensionsTest extends \Test {

	const array RECTANGLE = [[3.1000, 45.6000], [3.1003, 45.6000], [3.1003, 45.6001], [3.1000, 45.6001]];
	const array TRIANGLE = [[3.128768, 45.664010], [3.128903, 45.663964], [3.129082, 45.663926]];
	const array L_SHAPE = [[3.1000, 45.6000], [3.1004, 45.6000], [3.1004, 45.6001], [3.1001, 45.6001], [3.1001, 45.6003], [3.1000, 45.6003]];
	const array PARALLELOGRAM = [[3.1000, 45.6000], [3.1003, 45.6000], [3.10035, 45.6001], [3.10005, 45.6001]];

	public function testRectangleIsMeasuredOnItsSides(): void {

		$this->assertEquals([23.3, 11.1], MapLib::getDimensions(self::RECTANGLE), 'la longueur d\'abord');
		$this->assertEquals([23.3, 11.1], MapLib::getDimensions([...self::RECTANGLE, self::RECTANGLE[0]]), 'la base referme l\'anneau');
		$this->assertEquals([23.3, 11.1], MapLib::getDimensions(array_reverse(self::RECTANGLE)), 'dans un sens comme dans l\'autre');

	}

	/** Un abri tracé de biais garde ses dimensions : le rectangle tourné reste un rectangle dans le plan local */
	public function testTurnedRectangleKeepsItsDimensions(): void {

		$turned = MapLib::getTransformed(self::RECTANGLE, MapLib::getOrigin(self::RECTANGLE), [0, 0], 30);

		$this->assertEquals([23.3, 11.1], MapLib::getDimensions($turned));

	}

	/**
	 * Un jardin se rouvre en rectangle tant qu'aucun sommet n'a bougé seul : tiré d'un bloc en degrés, un rectangle tourné s'écarte de
	 * l'angle droit, pas du parallélogramme, et l'arrondi de l'enregistrement ne l'en écarte pas. Un sommet tiré d'un millimètre l'en sort.
	 */
	public function testOnlyAnUntouchedGardenOpensAsARectangle(): void {

		// Le rectangle de 30 m sur 10 tourné de 30°, posé dans le plan de 45,6° puis tiré de 500 m vers le nord en degrés
		$turn = M_PI / 6;
		$scale = MapSetting::PLANE_METERS * cos(deg2rad(45.6));
		$shifted = array_map(fn(array $corner) => [
			3.1 + ($corner[0] * 15 * cos($turn) - $corner[1] * 5 * sin($turn)) / $scale,
			45.6 + 500 / MapSetting::PLANE_METERS + ($corner[0] * 15 * sin($turn) + $corner[1] * 5 * cos($turn)) / MapSetting::PLANE_METERS
		], [[-1, -1], [1, -1], [1, 1], [-1, 1]]);

		// Enregistré comme MySQLApi::encodePolygon() l'écrit, à quatorze chiffres significatifs
		$stored = array_map(fn(array $point) => array_map(fn(float $value) => (float)(string)$value, $point), $shifted);

		$this->assertTrue(MapLib::isGardenRectangleRing([...$stored, $stored[0]]), 'un rectangle tourné, tiré puis enregistré');

		$pulled = $stored;
		$pulled[1][1] += 0.001 / MapSetting::PLANE_METERS;

		$this->assertTrue(MapLib::isRectangleRing($pulled), 'un sommet tiré d\'un millimètre garde l\'angle droit d\'un abri');
		$this->assertFalse(MapLib::isGardenRectangleRing($pulled), 'mais sort le jardin du rectangle');

		$parallelogram = [[3.1000, 45.6000], [3.1003, 45.6000], [3.1004, 45.6001], [3.1001, 45.6001]];

		$this->assertFalse(MapLib::isGardenRectangleRing($parallelogram), 'un parallélogramme garde sa forme');

	}

	public function testOtherShapeIsMeasuredOnItsBoundingRectangle(): void {

		$this->assertEquals([26.2, 1.0], MapLib::getDimensions(self::TRIANGLE), 'un triangle se couche sur son plus long côté');
		$this->assertEquals([33.4, 31.2], MapLib::getDimensions(self::L_SHAPE), 'un L prend le rectangle de ses deux branches');
		$this->assertEquals([27.3, 11.1], MapLib::getDimensions(self::PARALLELOGRAM), 'quatre sommets sans angle droit ne font pas un rectangle');

	}

	/** Le panneau d'un abri tracé dans une parcelle non tracée n'a pas de carte, donc pas de contour à envoyer : il offre la saisie */
	public function testUndrawnZoneOffersTypedDimensions(): void {

		$this->assertEquals(MapLib::getDimensions(self::RECTANGLE), PlotLib::getDimensionsDrawn(new Plot([
			'coordinates' => self::RECTANGLE,
			'length' => NULL,
			'width' => NULL,
			'zone' => new Zone(['coordinates' => self::L_SHAPE])
		])), 'parcelle tracée');

		$this->assertEquals(NULL, PlotLib::getDimensionsDrawn(new Plot([
			'coordinates' => self::RECTANGLE,
			'length' => NULL,
			'width' => NULL,
			'zone' => new Zone(['coordinates' => NULL])
		])), 'parcelle non tracée');

	}

}
?>
