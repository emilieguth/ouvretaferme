<?php
namespace help;

/**
 * Le texte d'un message, tel que le fil le montre à la structure et à l'équipe et que les e-mails le
 * citent : ses adresses web deviennent des liens, et rien d'autre du texte ne devient du HTML.
 * Aucune base n'est lue.
 *
 * Lancement : dev/test package=help file=Message
 */
class MessageTest extends \Test {

	private function getContent(string $content): string {
		return MessageUi::getContent(new Message(['content' => $content]));
	}

	public function testLinksTheAddresses(): void {

		$this->assertEquals(
			'Ici : <a href="https://www.ouvretaferme.org/doc/accounting:start#istea" target="_blank">https://www.ouvretaferme.org/doc/accounting:start#istea</a><br />'."\n".'bon courage !',
			$this->getContent("Ici : https://www.ouvretaferme.org/doc/accounting:start#istea\nbon courage !"),
			'une adresse suivie d\'un saut de ligne'
		);

		$this->assertEquals(
			'Voir <a href="https://a.fr/x?a=1&amp;b=2" target="_blank">https://a.fr/x?a=1&amp;b=2</a>.',
			$this->getContent('Voir https://a.fr/x?a=1&b=2.'),
			'le point final reste hors du lien, l\'esperluette est encodée'
		);

		$this->assertEquals(
			'(<a href="https://a.fr/y" target="_blank">https://a.fr/y</a>)',
			$this->getContent('(https://a.fr/y)'),
			'la parenthèse fermante reste hors du lien'
		);

		$this->assertEquals(2, substr_count($this->getContent('https://a.fr et https://b.fr'), '<a '), 'deux adresses, deux liens');

	}

	public function testEncodesEverythingElse(): void {

		$this->assertEquals(
			'<a href="https://a.fr" target="_blank">https://a.fr</a>&lt;b&gt;&quot;x',
			$this->getContent('https://a.fr<b>"x'),
			'une balise collée à l\'adresse n\'entre pas dans le lien et reste encodée'
		);

		$this->assertEquals('pas de lien &lt;script&gt;', $this->getContent('pas de lien <script>'), 'un texte sans adresse est seulement encodé');
		$this->assertEquals('javascript:alert(1)', $this->getContent('javascript:alert(1)'), 'seules http et https deviennent des liens');

	}

}
?>
