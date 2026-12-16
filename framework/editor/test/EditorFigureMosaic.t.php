<?php
namespace editor;

/**
 * Une mosaïque garde plusieurs images dans une figure (`data-figure-mosaic`), que lisent le bouton « + Photo » de la
 * figure, la barre d'une photo et le collage dans une figure. Un éditeur à images seules (`figureOnlyImage`) n'en fait
 * que sur demande (`figureMosaic`) ; un éditeur à figures libres en fait toujours.
 *
 * Lancement : dev/test package=editor file=EditorFigureMosaic
 */
class EditorFigureMosaicTest extends \Test {

	public function testAbsentUnderOnlyImage(): void {

		$h = new EditorUi()->field('content', ['acceptFigure' => TRUE, 'figureOnlyImage' => TRUE]);

		$this->assertTrue(str_contains($h, 'data-figure-mosaic="0"'), "images seules : une image par figure");

	}

	public function testPresentWithTheOption(): void {

		$h = new EditorUi()->field('content', ['acceptFigure' => TRUE, 'figureOnlyImage' => TRUE, 'figureMosaic' => TRUE]);

		$this->assertTrue(str_contains($h, 'data-figure-only-image="1"'), "toujours des images seules");
		$this->assertTrue(str_contains($h, 'data-figure-mosaic="1"'), "mais plusieurs par figure");

	}

	public function testPresentWithFreeFigures(): void {

		$h = new EditorUi()->field('content', ['acceptFigure' => TRUE]);

		$this->assertTrue(str_contains($h, 'data-figure-mosaic="1"'), "des figures libres font des mosaïques, comme avant l'option");

	}

	public function testAbsentWithoutFigures(): void {

		$h = new EditorUi()->field('content', ['acceptFigure' => FALSE, 'figureMosaic' => TRUE]);

		$this->assertFalse(str_contains($h, 'data-figure-mosaic'), "un éditeur sans figures ne porte pas l'attribut");

	}

}
?>
