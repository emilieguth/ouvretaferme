<?php
namespace editor;

/**
 * Le trait horizontal d'un texte enrichi s'affiche en trois points U+2022. Le code 149, celui du point dans l'encodage
 * Windows, est en Unicode le caractère de contrôle U+0095 : un navigateur ne le change en point que reçu en référence
 * numérique, et selon sa version libxml l'écrit en référence ou brut, ce qui laisse alors un blanc à la place du trait.
 *
 * Lancement : dev/test package=editor file=FormatterHr
 */
class FormatterHrTest extends \Test {

	public function testTheHrIsRenderedWithUnicodeBullets(): void {

		$h = new EditorUi()->value('<main><p>Avant</p><figure interactive="false"><hr/></figure><p>Après</p></main>');

		$this->assertEquals(1, preg_match('/<div class="editor-hr">(.*?)<\/div>/su', $h, $match), 'le trait est rendu : '.$h);

		$text = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

		$this->assertEquals(0, preg_match('/[\x{80}-\x{9F}]/u', $text), 'aucun caractère de contrôle C1 dans le trait : '.bin2hex($match[1]));
		$this->assertEquals(3, mb_substr_count($text, '•'), 'trois points U+2022 : '.bin2hex($match[1]));

	}

}
?>
