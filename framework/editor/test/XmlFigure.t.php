<?php
namespace editor;

/**
 * Les figures de citation et de grille, que l'éditeur peut poster vides : une citation glissée dans
 * une autre en sort sans contenu, et le nettoyage doit la retirer au lieu de lever.
 *
 * Et les valeurs des attributs d'une figure et de ses médias. L'éditeur relit le contenu enregistré sans le
 * filtre du rendu, et concatène certaines valeurs dans son HTML : le hash d'une image (`data-xyz`) entrait
 * ainsi tel quel dans la barre du média, au survol. Une valeur que la lecture refuserait ne s'enregistre donc
 * pas, et un contenu que l'éditeur a écrit ressort de l'enregistrement puis du rendu d'édition sans perte.
 *
 * Lancement : dev/test package=editor file=XmlFigure
 */
class XmlFigureTest extends \Test {

	private function toXml(string $html): ?string {
		return new \editor\XmlLib()->fromHtml($html, ['acceptFigure' => TRUE]);
	}

	private function figure(string $media): string {
		return '<figure data-interactive="false" contenteditable="false" data-widget="figure" data-caption="true">'.$media.'<span contenteditable="false"></span></figure>';
	}

	private function quote(string $content): string {
		return '<div class="editor-media" data-type="quote" data-about="quote">'.$content.'</div>';
	}

	public function testEmptyFiguresAreRemoved(): void {

		$this->assertEquals(NULL, $this->toXml($this->figure('<div class="editor-media" data-type="quote"></div>')), 'citation vide');
		$this->assertEquals(NULL, $this->toXml($this->figure('<div class="editor-media" data-type="grid"></div>')), 'grille vide');

	}

	public function testEmptyQuoteInsideQuoteIsRemoved(): void {

		$inner = '<figure data-widget="figure" data-caption="true" data-interactive="false"><div class="editor-media" data-type="quote" data-about="quote"></div></figure>';
		$html = $this->figure($this->quote('<div class="editor-quote"><div class="editor-quote-image"></div><blockquote contenteditable="true"><p>Texte</p>'.$inner.'</blockquote></div>')).'<p>Après</p>';

		$this->assertEquals('<main><figure interactive="false"><quote about="quote"><p>Texte</p></quote></figure><p>Après</p></main>', $this->toXml($html));

	}

	public function testWhitespaceAroundFigureContentIsIgnored(): void {

		$expectedQuote = '<main><figure interactive="false"><quote about="quote"><p>Texte</p></quote></figure></main>';
		$this->assertEquals($expectedQuote, $this->toXml($this->figure($this->quote('<div class="editor-quote"><div class="editor-quote-image"></div><blockquote contenteditable="true"><p>Texte</p></blockquote></div>'))), 'citation');
		$this->assertEquals($expectedQuote, $this->toXml($this->figure($this->quote("<div class=\"editor-quote\">\n <div class=\"editor-quote-image\"></div>\n<blockquote contenteditable=\"true\"><p>Texte</p></blockquote>\n</div>"))), 'citation espacée');

		$expectedGrid = '<main><figure interactive="false"><grid columns="2"><cell><p>A</p></cell><cell><p>B</p></cell></grid></figure></main>';
		$this->assertEquals($expectedGrid, $this->toXml($this->figure('<div class="editor-media" data-type="grid"><div class="editor-grid" data-columns="2"><div contenteditable="true"><p>A</p></div><div contenteditable="true"><p>B</p></div></div></div>')), 'grille');
		$this->assertEquals($expectedGrid, $this->toXml($this->figure("<div class=\"editor-media\" data-type=\"grid\"><div class=\"editor-grid\" data-columns=\"2\">\n <div contenteditable=\"true\"><p>A</p></div>\n <div contenteditable=\"true\"><p>B</p></div>\n</div></div>")), 'grille espacée');

	}

	/**
	 * Un hash qui ferme son attribut ne s'enregistre pas : l'image garde son adresse, qui seule la rend quand le
	 * hash manque. Chaque valeur refusée part seule, comme au rendu.
	 */
	public function testHostileMediaValuesAreNotStored(): void {

		$hostile = '"><img src=jjjjjjjjj onerror=alert(1)>j';

		$xml = $this->toXml(
			'<figure data-interactive="'.htmlspecialchars($hostile).'">'.
				'<div data-type="image" data-url="https://media.exemple.org/a.jpg" data-color="'.htmlspecialchars('#fff" onmouseover="alert(2)').'" data-w="100" data-h="80" data-xyz="'.htmlspecialchars($hostile).'" data-xyz-w="3000" data-xyz-h="2000x" data-xyz-version="1 onerror=alert(3)"></div>'.
			'</figure>'.
			$this->figure('<div class="editor-media" data-type="video" data-source="youtube" data-url="https://www.youtube.com/watch?v=abcdefghijk" data-w="854" data-h="'.htmlspecialchars('480" onload="alert(4)').'"></div>').
			$this->figure('<div class="editor-media" data-type="grid" data-border="solid-grey"><div class="editor-grid" data-columns="'.htmlspecialchars('2" onmouseover="alert(5)').'"><div contenteditable="true"><p>A</p></div></div></div>')
		);

		$this->assertFalse(str_contains((string)$xml, 'alert('), 'aucune valeur hostile n\'est enregistrée : '.$xml);
		$this->assertEquals(
			'<main>'.
				'<figure interactive="false"><image url="https://media.exemple.org/a.jpg" width="100" height="80" xyz-width="3000"/></figure>'.
				'<figure interactive="false"><video source="youtube" url="https://www.youtube-nocookie.com/embed/abcdefghijk?rel=0" width="854"/></figure>'.
				'<figure interactive="false"><grid border="solid-grey" columns="1"><cell><p>A</p></cell></grid></figure>'.
			'</main>',
			$xml,
			'chaque valeur refusée part seule, la figure non interactive, la grille sur une colonne'
		);

	}

	/**
	 * Un hash qui n'a pas la forme du stockage, court, en majuscules ou d'une lettre finale inconnue, ferait lever la
	 * composition de ses adresses : il ne s'enregistre pas, et `/editor/:configureMedia` le refuse.
	 */
	public function testAMalformedMediaHashIsRefused(): void {

		foreach(['abc', 'A1B2C3D4E5F6G7H8I9KJ', 'a1b2c3d4e5f6g7h8i9kz', 'a1b2c3d4e5f6g7h8i9kjj'] as $hash) {

			$xml = (string)$this->toXml('<figure data-interactive="false"><div data-type="image" data-url="https://media.exemple.org/a.jpg" data-color="#ffffff" data-w="100" data-h="80" data-xyz="'.$hash.'" data-xyz-w="100" data-xyz-h="80" data-xyz-version="1"></div></figure>');

			$this->assertTrue(str_contains($xml, '<image '), '« '.$hash.' » : l\'image reste, sur son adresse');
			$this->assertFalse(str_contains($xml, 'xyz="'), '« '.$hash.' » : sans hash');
			$this->assertEquals(\NotExpectedAction::class, $this->configureMedia($hash), '« '.$hash.' » : la page répond 404');

		}

		$this->assertEquals(\ViewAction::class, $this->configureMedia('a1b2c3d4e5f6g7h8i9kj'), 'un hash du stockage ouvre le panneau');

	}

	/** La classe de l'action que lève `/editor/:configureMedia`, exécutée pour de vrai avec ce que poste l'éditeur. */
	private function configureMedia(string $hash): string {

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		$post = ['instanceId' => '#editor', 'url' => 'https://media.exemple.org/a.jpg', 'xyz' => $hash, 'title' => '', 'link' => '', 'figureSize' => '1'];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $post, $post];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'editor/:configureMedia'), new \stdClass());
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		return 'aucune action';

	}

	/** Une image sans dimension, que la lecture ne rend pas, ne s'enregistre pas non plus. */
	public function testAnImageWithoutSizeIsNotStored(): void {

		$this->assertEquals(NULL, $this->toXml($this->figure('<div data-type="image" data-url="https://media.exemple.org/a.jpg" data-color="#ffffff" data-w="0" data-h="80"></div>')), 'largeur nulle');
		$this->assertEquals(NULL, $this->toXml($this->figure('<div data-type="image" data-url="https://media.exemple.org/a.jpg" data-color="#ffffff" data-w="100px" data-h="80"></div>')), 'largeur qui n\'est pas un entier');

	}

	/**
	 * Tout ce que l'éditeur pose ressort identique : une mosaïque de deux images, l'une téléversée avec tous ses
	 * attributs, l'autre par adresse, une vidéo, une citation et une grille, enregistrées, rendues pour l'édition,
	 * puis enregistrées de nouveau.
	 */
	public function testALegitimateContentRoundTrips(): void {

		$hash = 'a1b2c3d4e5f6g7h8i9kj';

		// L'adresse que le rendu d'édition pose sur une image téléversée, dérivée du hash au format d'une mosaïque
		$url = new \media\EditorUi()->getUrlByHash($hash, 'm', 17);

		$html =
			'<p>Avant</p>'.
			'<figure data-interactive="true" data-size="compressed">'.
				'<div class="editor-media" data-type="image" data-url="'.$url.'" data-color="#a1b2c3" data-w="1000" data-h="750" data-title="Une photo" data-link="https://exemple.org/page" data-xyz="'.$hash.'" data-xyz-w="4000" data-xyz-h="3000" data-xyz-version="17"></div>'.
				'<div class="editor-media" data-type="image" data-url="https://media.exemple.org/b.jpg" data-color="#000000" data-w="20" data-h="30"></div>'.
				'<figcaption>Légende</figcaption>'.
				'<span contenteditable="false"></span>'.
			'</figure>'.
			'<p>Entre</p>'.
			$this->figure('<div class="editor-media" data-type="video" data-source="youtube" data-url="https://www.youtube.com/watch?v=abcdefghijk" data-w="854" data-h="480"></div>').
			$this->figure($this->quote('<div class="editor-quote"><div class="editor-quote-image"></div><blockquote contenteditable="true"><p>Citation</p></blockquote></div>')).
			$this->figure('<div class="editor-media" data-type="grid" data-border="dashed-primary"><div class="editor-grid" data-columns="3"><div contenteditable="true"><p>A</p></div><div contenteditable="true"><p>B</p></div></div></div>');

		$xml = $this->toXml($html);

		$this->assertEquals(
			'<main>'.
				'<p>Avant</p>'.
				'<figure interactive="true" size="compressed">'.
					'<image url="'.$url.'" color="#a1b2c3" width="1000" height="750" title="Une photo" link="https://exemple.org/page" xyz="'.$hash.'" xyz-width="4000" xyz-height="3000" xyz-version="17"/>'.
					'<image url="https://media.exemple.org/b.jpg" color="#000000" width="20" height="30"/>'.
					'<figcaption>Légende</figcaption>'.
				'</figure>'.
				'<p>Entre</p>'.
				'<figure interactive="false"><video source="youtube" url="https://www.youtube-nocookie.com/embed/abcdefghijk?rel=0" width="854" height="480"/></figure>'.
				'<figure interactive="false"><quote about="quote"><p>Citation</p></quote></figure>'.
				'<figure interactive="false"><grid border="dashed-primary" columns="3"><cell><p>A</p></cell><cell><p>B</p></cell></grid></figure>'.
			'</main>',
			$xml,
			'l\'enregistrement garde chaque attribut'
		);

		$edited = new EditorFormatterUi()->getFromXml($xml);

		$this->assertEquals($xml, $this->toXml($edited), 'le rendu d\'édition, enregistré de nouveau, donne le même contenu');

	}

}
?>
