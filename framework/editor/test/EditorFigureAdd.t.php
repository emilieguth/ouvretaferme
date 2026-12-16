<?php
namespace editor;

/**
 * Le bouton Photo de l'en-tête de l'éditeur (`figureAdd`) ajoute une photo sans curseur posé dans le texte. Il n'existe
 * que sur demande, dans un éditeur qui accepte les figures et qui a son en-tête.
 *
 * Lancement : dev/test package=editor file=EditorFigureAdd
 */
class EditorFigureAddTest extends \Test {

	const BUTTON = 'data-action="line-image"';

	public function testAbsentByDefault(): void {

		$h = new EditorUi()->field('content', ['acceptFigure' => TRUE]);

		$this->assertFalse(str_contains($h, self::BUTTON), "sans l'option, aucun bouton Photo");

	}

	public function testPresentWithTheOption(): void {

		$h = new EditorUi()->field('content', ['acceptFigure' => TRUE, 'figureAdd' => TRUE], attributes: ['id' => 'editor-test-photo']);

		// Le délégué de clic d'editor.js lit ces trois attributs : sans eux, le bouton ne fait rien sans rien dire
		$this->assertTrue(str_contains($h, 'data-action-run="1" data-action="line-image" data-instance="#editor-test-photo"'), "le bouton vise son propre éditeur");
		$this->assertTrue(str_contains($h, 'id="editor-test-photo"'), "qui porte bien cet id");

		$h = new EditorUi()->field('content', ['acceptFigure' => TRUE, 'figureAdd' => TRUE, 'help' => NULL]);

		$this->assertTrue(str_contains($h, self::BUTTON), "sans « ? », le bouton reste");

	}

	public function testAbsentWithoutFigures(): void {

		$h = new EditorUi()->field('content', ['acceptFigure' => FALSE, 'figureAdd' => TRUE]);

		$this->assertFalse(str_contains($h, self::BUTTON), "un éditeur sans figures n'a pas de bouton Photo");

	}

	public function testAbsentWithoutIntro(): void {

		$h = new EditorUi()->field('content', ['acceptFigure' => TRUE, 'figureAdd' => TRUE, 'intro' => FALSE]);

		$this->assertFalse(str_contains($h, self::BUTTON), "sans en-tête, pas de bouton Photo");

	}

}
?>
