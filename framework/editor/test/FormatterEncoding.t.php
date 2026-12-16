<?php
namespace editor;

/**
 * Un caractère non ASCII d'un texte enrichi sort en clair du rendu, et non en référence numérique (`Deuxi&#xE8;me`).
 *
 * Le texte rendu est ici le contrat : la page l'affiche pareil dans les deux cas, mais un test ou une recherche qui lit le
 * rendu ne trouve pas le mot encodé. La valeur stockée n'a pas de déclaration d'encodage, et `saveHTML()` encode en
 * entités ce qui n'est pas ASCII quand le document n'a pas d'encodage : libxml 2.9 le fait, libxml 2.15 non. Sur un
 * poste en 2.15, seul le second cas rougit quand `FormatterUi::parseXml()` ne pose plus l'encodage.
 *
 * Lancement : dev/test package=editor file=FormatterEncoding
 */
class FormatterEncodingTest extends \Test {

	public function testAccentsAreRenderedAsIs(): void {

		$value = '<main><p>Deuxième «texte» à l\'œuvre 😀</p><ul><li>Été</li></ul></main>';

		foreach([
			'lecture' => new EditorUi()->value($value),
			'éditeur' => new EditorFormatterUi()->getFromXml($value)
		] as $path => $h) {

			$this->assertTrue(str_contains($h, '<p>Deuxième «texte» à l\'œuvre 😀</p>'), $path.', le paragraphe sort en clair : '.$h);
			$this->assertTrue(str_contains($h, '<li>Été</li>'), $path.', la liste aussi : '.$h);
			$this->assertEquals(0, preg_match('/&#x?[0-9a-f]+;/i', $h), $path.', aucune référence numérique : '.$h);

		}

	}

	public function testDocumentIsUtf8(): void {

		$formatter = new class extends ReadorFormatterUi {

			public function getEncoding(): ?string {
				return $this->dom->encoding;
			}

		};

		$formatter->parseXml('<main><p>Deuxième</p></main>');

		$this->assertEquals('UTF-8', $formatter->getEncoding(), 'le document lu porte son encodage, que saveHTML() lit pour écrire en clair');

	}

}
?>
