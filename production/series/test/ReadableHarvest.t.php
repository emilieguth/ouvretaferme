<?php
namespace series;

/**
 * La part de la couleur d'une série dans sa bande de récolte, au Plan et à la Liste à l'écran (`SeriesUi::getReadableHarvest()`) : la
 * plus haute, de 55 % en descendant, où le nom écrit en #111111 garde un contraste de 4,5 sur la récolte. La récolte est
 * la couleur mêlée de blanc en oklab (placeGarden.css), que Chrome rend avec 80 % de la saturation de l'espèce
 * (PlaceGardenUi::SOIL_CHROMA), un gris restant gris. Les teintes attendues sont celles que Chrome a dessinées le
 * 2026-12-06 sur le Plan de la 77 (canvas, un pixel par couleur calculée), à une unité près par canal. Aucun test ne
 * touche la base.
 *
 * Lancement : dev/test package=series file=ReadableHarvest
 */
class ReadableHarvestTest extends \Test {

	public function testDarkColorsAreLightened(): void {

		// Radis rave : 4,0 de contraste à 55 %
		$this->assertEquals(51, SeriesUi::getReadableHarvest('#11161c', 55));

		// Noir, couleur de 40 familles de référence
		$this->assertEquals(41, SeriesUi::getReadableHarvest('#000000', 55));

	}

	public function testReadableColorsKeepTheirShare(): void {

		// Engrais vert, un gris : 4,7 à 55 %
		$this->assertEquals(55, SeriesUi::getReadableHarvest('#212529', 55));
		$this->assertEquals(55, SeriesUi::getReadableHarvest('#e63233', 55));
		$this->assertEquals(55, SeriesUi::getReadableHarvest('#2c264c', 55));

	}

	public function testOtherColorsKeepTheirShare(): void {

		$this->assertEquals(55, SeriesUi::getReadableHarvest('var(--primary)', 55));
		$this->assertEquals(55, SeriesUi::getReadableHarvest('#fff', 55));

	}

	public function testToneFollowsChrome(): void {

		$tone = new \ReflectionMethod(SeriesUi::class, 'getHarvestTone');

		// Couleur, part, teinte rendue par Chrome
		$expected = [
			['#e63233', 55, '#ff877c'],
			['#e63233', 36, '#ff9f93'],
			['#165226', 55, '#73a17a'],
			['#212529', 36, '#a5aaae'],
			['#212529', 55, '#7b7f83'],
			['#11161c', 51, '#797e84'],
		];

		foreach($expected as [$color, $share, $chrome]) {

			$computed = $tone->invoke(NULL, $color, $share);

			$gap = max(array_map(
				fn(int $computedChannel, int $chromeChannel) => abs($computedChannel - $chromeChannel),
				sscanf($computed, '#%2x%2x%2x'),
				sscanf($chrome, '#%2x%2x%2x')
			));

			$this->assertTrue($gap <= 1, $color.' à '.$share.' % : '.$computed.' pour '.$chrome.' dans Chrome');

		}

	}

}
