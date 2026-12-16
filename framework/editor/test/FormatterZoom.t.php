<?php
namespace editor;

/**
 * Une image d'un texte enrichi s'agrandit par zoom.js, qui ne lit que des attributs : `data-zoom` sur l'image,
 * qui porte l'adresse de l'agrandie, et `data-zoom-neighbours` sur la figure, qui borne les voisines. Une image
 * porteuse d'un lien suit son lien, et un e-mail ou l'éditeur ne s'agrandissent pas.
 *
 * Le contrat est l'attribut, que l'œil ne voit pas : sans lui, le clic ne fait plus rien.
 *
 * Lancement : dev/test package=editor file=FormatterZoom
 */
class FormatterZoomTest extends \Test {

	const HASH = 'zztestzoomimage0001j';

	private function figure(string $attributes): string {
		return '<main><figure interactive="true"><image xyz="'.self::HASH.'" xyz-version="2" width="1000" height="750" '.$attributes.'/><image xyz="'.self::HASH.'" xyz-version="2" width="1000" height="750"/></figure></main>';
	}

	private function read(string $html): \DOMXPath {

		$dom = new \DOMDocument();
		$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR);

		return new \DOMXPath($dom);

	}

	public function testAnImageOpensTheZoomOnItsLargestFormat(): void {

		$xpath = $this->read(new EditorUi()->value($this->figure('title="La serre en mai"')));

		$images = $xpath->query('//figure[@data-zoom-neighbours]//div[contains(concat(" ", @class, " "), " editor-image ")]');

		$this->assertEquals(2, $images->length, 'les deux images sont dans une figure qui borne leurs voisines');

		$image = $images->item(0);

		$this->assertEquals(new \media\EditorUi()->getUrlByHash(self::HASH, 'l', 2), $image->getAttribute('data-zoom'), 'l\'image agrandie est la variante l');
		$this->assertEquals('La serre en mai', $image->getAttribute('data-zoom-label'), 'le titre de l\'image est le libellé de l\'agrandi');
		$this->assertEquals('0', $image->getAttribute('tabindex'), 'l\'image se prend au clavier, et le focus lui revient à la fermeture');

		$this->assertFalse($images->item(1)->hasAttribute('data-zoom-label'), 'une image sans titre n\'a pas de libellé');

	}

	public function testAnImageWithALinkFollowsIt(): void {

		$xpath = $this->read(new EditorUi()->value($this->figure('link="https://www.example.org/"')));

		$link = $xpath->query('//a[contains(concat(" ", @class, " "), " editor-image ")]')->item(0);

		$this->assertTrue($link !== NULL and $link->getAttribute('href') === 'https://www.example.org/', 'l\'image porte son lien');
		$this->assertFalse($link->hasAttribute('data-zoom'), 'et ne s\'agrandit pas');
		$this->assertFalse($link->hasAttribute('tabindex'), 'un lien se prend au clavier sans tabindex');

		$this->assertEquals(1, $xpath->query('//*[@data-zoom]')->length, 'sa voisine sans lien s\'agrandit');

	}

	public function testAnEmailAndTheEditorDoNotZoom(): void {

		$email = new ReadorFormatterUi()->getFromXml($this->figure('title="La serre en mai"'), ['isEmail' => TRUE]);

		$this->assertFalse(str_contains($email, 'data-zoom'), 'un e-mail ne porte aucun attribut d\'agrandissement : '.$email);

		$editor = new EditorFormatterUi()->getFromXml($this->figure('title="La serre en mai"'));

		$this->assertFalse(str_contains($editor, 'data-zoom'), 'l\'éditeur non plus : '.$editor);

	}

}
?>
