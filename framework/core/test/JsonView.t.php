<?php
namespace core;

/**
 * Une réponse JSON se déclare en UTF-8 (`JsonView::getContentType()`) et y écrit ses caractères tels quels : échappés,
 * un accent prendrait trois fois sa place et un émoji la sienne quatre fois, sur chaque réponse ajax. Les séparateurs
 * U+2028 et U+2029 restent échappés.
 *
 * Lancement : dev/test package=core file=JsonView
 */
class JsonViewTest extends \Test {

	public function testCharactersAreWrittenAsIs(): void {

		$json = \JsonView::formatArray(['text' => "Récolte 😀"]);

		$this->assertTrue(str_contains($json, "Récolte 😀"), $json);
		$this->assertEquals(['text' => "Récolte 😀"], json_decode($json, TRUE));

	}

	public function testLineSeparatorsStayEscaped(): void {

		$json = \JsonView::formatArray(["a\u{2028}b\u{2029}c"]);

		$this->assertFalse(str_contains($json, "\u{2028}"), 'U+2028 échappé');
		$this->assertFalse(str_contains($json, "\u{2029}"), 'U+2029 échappé');
		$this->assertEquals(["a\u{2028}b\u{2029}c"], json_decode($json, TRUE));

	}

}
?>
