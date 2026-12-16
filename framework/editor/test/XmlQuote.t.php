<?php
namespace editor;

/**
 * Un guillemet français ne se sépare pas de son mot en fin de ligne : à la lecture, les espaces qui suivent « et
 * celles qui précèdent » deviennent une espace insécable (`FormatterUi::bindQuotes()`). Le texte rendu est ici le
 * contrat : c'est un échappement typographique, que l'œil ne voit qu'au hasard d'une fin de ligne.
 *
 * Le rendu est relu décodé (`html_entity_decode()`), pour que la comparaison ne dépende pas de ce que la sérialisation du DOM
 * écrit en référence numérique.
 *
 * Lancement : dev/test package=editor file=XmlQuote
 */
class XmlQuoteTest extends \Test {

	const NBSP = "\u{a0}";
	const THIN = "\u{202f}";

	private function decode(string $html): string {
		return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}

	private function toReador(string $paragraph, array $options = []): string {
		return $this->decode(new ReadorFormatterUi()->getFromXml('<main><p>'.$paragraph.'</p></main>', $options));
	}

	public function testSpacesAroundQuotesAreBound(): void {

		$nbsp = self::NBSP;

		$this->assertEquals('<p>Cliquez sur «'.$nbsp.'Tracer la parcelle'.$nbsp.'».</p>', $this->toReador('Cliquez sur « Tracer la parcelle ».'), 'une espace ordinaire de chaque côté');
		$this->assertEquals('<p>«'.$nbsp.'mot'.$nbsp.'»</p>', $this->toReador('«   mot   »'), 'plusieurs espaces, rendues par une seule insécable');
		$this->assertEquals('<p>«'.$nbsp.'mot'.$nbsp.'» et «'.$nbsp.'autre'.$nbsp.'»</p>', $this->toReador('« mot » et « autre »'), 'deux paires dans le même texte');
		$this->assertEquals('<p>«'.$nbsp.'mot'.$nbsp.'»</p>', $this->toReador('«'.$nbsp.'mot'.$nbsp.'»'), 'une insécable déjà présente reste seule');
		$this->assertEquals('<p>«'.self::THIN.'mot'.self::THIN.'»</p>', $this->toReador('«'.self::THIN.'mot'.self::THIN.'»'), 'une fine insécable garde sa largeur');
		$this->assertEquals('<p>«'."\u{2007}".'mot</p>', $this->toReador('«'."\u{2007}".'mot'), 'une espace tabulaire, insécable elle aussi, garde sa largeur');
		$this->assertEquals('<p>«'.$nbsp.'mot'.$nbsp.'»</p>', $this->toReador('« '.$nbsp.'mot'.$nbsp.' »'), 'une insécable mêlée à une espace ordinaire');

	}

	public function testOtherSpacesAreLeftAlone(): void {

		$this->assertEquals('<p>«mot»</p>', $this->toReador('«mot»'), 'un guillemet collé à son mot ne reçoit pas d\'espace');
		$this->assertEquals('<p>Un texte sans guillemet, ni ? ni !</p>', $this->toReador('Un texte sans guillemet, ni ? ni !'), 'les autres espaces restent sécables');
		$this->assertEquals('<p>»Zitat«'.self::NBSP.'und mehr</p>', $this->toReador('»Zitat« und mehr'), 'un guillemet à l\'allemande se lit comme en français : « garde le mot qui le suit, une limite admise');

	}

	public function testFormattedText(): void {

		$nbsp = self::NBSP;

		$this->assertEquals('<p>Laissez «'.$nbsp.'<b>depuis la nuit des temps</b>'.$nbsp.'»</p>', $this->toReador('Laissez « <b>depuis la nuit des temps</b> »'), 'des guillemets autour d\'une mise en forme');
		$this->assertEquals('<p><b>Laissez «'.$nbsp.'depuis'.$nbsp.'» ici</b></p>', $this->toReador('<b>Laissez « depuis » ici</b>'), 'des guillemets dans une mise en forme');
		$this->assertEquals('<p>«<b> mot</b>'.$nbsp.'»</p>', $this->toReador('«<b> mot</b> »'), 'une espace de l\'autre côté d\'une mise en forme reste sécable, comme le dit bindQuotes()');

	}

	public function testLinkAttributesAreLeftAlone(): void {

		$nbsp = self::NBSP;

		$html = $this->toReador('Voir <a url="https://exemple.org/?q=« a »">« la page »</a>', ['domain' => 'exemple.org']);

		// Comparé décodé : la sérialisation encode l'adresse, et libxml 2.15 y encode aussi les guillemets, que la 2.9 laissait
		$this->assertEquals('<p>Voir <a href="https://exemple.org/?q=« a »">«'.$nbsp.'la page'.$nbsp.'»</a></p>', rawurldecode($html), 'le texte du lien est traité, son adresse garde ses espaces ordinaires, que la sérialisation encode');

	}

	public function testEveryReadingPath(): void {

		$nbsp = self::NBSP;
		$this->assertEquals('<h2>«'.$nbsp.'Titre'.$nbsp.'»</h2><ul><li>«'.$nbsp.'item'.$nbsp.'»</li></ul>', $this->decode(new ReadorFormatterUi()->getFromXml('<main><header size="0">« Titre »</header><ul><li>« item »</li></ul></main>')), 'un titre et une liste');
		$this->assertEquals('<p>«'.$nbsp.'courriel'.$nbsp.'»</p>', $this->toReador('« courriel »', ['isEmail' => TRUE]), 'un courriel');
		$this->assertTrue(str_contains($this->decode(new EditorUi()->value('<main><p>« valeur »</p></main>')), '<p>«'.$nbsp.'valeur'.$nbsp.'»</p>'), 'EditorUi::value() passe par la lecture');

	}

	public function testEditorAndStorageAreUnchanged(): void {

		$this->assertEquals('<p>« dans l\'éditeur »</p>', $this->decode(new EditorFormatterUi()->getFromXml('<main><p>« dans l\'éditeur »</p></main>')), 'l\'éditeur montre à l\'auteur les espaces qu\'il a tapées');
		$this->assertEquals('<main><p>« en base »</p></main>', (string)new XmlLib()->fromHtml('<p>« en base »</p>'), 'le contenu enregistré garde ses espaces ordinaires');

	}

}
?>
