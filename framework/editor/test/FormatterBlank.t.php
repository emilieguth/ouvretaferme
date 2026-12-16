<?php
namespace editor;

/**
 * Une espace seule entre deux mises en forme d'un paragraphe s'affiche, les blancs entre deux blocs ne s'affichent pas.
 *
 * Le contrat est l'espace elle-même, que l'œil ne voit manquer qu'au mot collé : le contenu est lu par
 * `EditorUi::value()`, comme une page le rend, et seuls les blancs du rendu sont comparés.
 *
 * Lancement : dev/test package=editor file=FormatterBlank
 */
class FormatterBlankTest extends \Test {

	public function testSpaceBetweenInlineElementsIsKept(): void {

		$h = new EditorUi()->value('<main><p><b>un</b> <i>deux</i></p><ul><li><b>trois</b> <u>quatre</u></li></ul></main>');

		$this->assertTrue(str_contains($h, '</b> <i>'));
		$this->assertTrue(str_contains($h, '</b> <u>'));

	}

	public function testBlankBetweenBlocksIsDropped(): void {

		$h = new EditorUi()->value("<main>\n<p>un</p>\n<ul>\n<li>deux</li>\n</ul>\n</main>");

		$this->assertFalse(str_contains($h, "\n<p"));
		$this->assertFalse(str_contains($h, "\n<li"));
		$this->assertFalse(str_contains($h, "\n</ul"));

	}

}
?>
