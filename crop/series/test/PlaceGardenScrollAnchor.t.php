<?php
namespace series;

/**
 * Au Plan, le défileur d'un jardin (.garden-scroll) ne sert pas d'ancre au défilement de la page.
 *
 * Chaque jardin fait défiler ses mois en hauteur (scrollTop de .garden-scroll, soilWindow.js). Quand Chrome prenait un
 * jardin pour ancre de la page et qu'un bloc ×n disparaissait (entrée dans « Assoler mes séries », par le bouton ou
 * par « Assoler » de la fiche d'une série), il recalait la page du défilement interne du jardin : mesuré le 2026-12-16
 * sur le Plan 2026 de la 77, la page remontait de 502 px par le bouton et de 1004 px par la fiche, un jardin entier.
 * Le saut ne venait que si un jardin défilé était à l'écran, d'où « des fois ça le fait, des fois non ».
 *
 * L'ancrage du navigateur dépend de la mise en page, que node ne calcule pas : le test lit la règle qui l'écarte.
 *
 * Lancement : dev/test package=series file=PlaceGardenScrollAnchor
 */
class PlaceGardenScrollAnchorTest extends \Test {

	public function testGardenScrollIsNoAnchor(): void {

		$css = file_get_contents(__DIR__.'/../static/css/placeGarden.css');

		$this->assertEquals(1, preg_match('/^\.garden-scroll \{([^}]*)\}/m', $css, $match), 'la règle de .garden-scroll existe au premier niveau');
		$this->assertTrue(str_contains($match[1] ?? '', 'overflow-anchor: none;'), 'le jardin ne sert pas d\'ancre au défilement de la page');

	}

}
?>
