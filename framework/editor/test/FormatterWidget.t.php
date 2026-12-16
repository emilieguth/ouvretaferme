<?php
namespace editor;

/**
 * Un code de widget écrit dans un contenu (`@shop=12`) est remplacé par le rendu du widget dans le texte, et seulement
 * dans le texte : dans un attribut, le HTML du widget fermerait la valeur, et la coupe d'une figure, sérialisée avant
 * le remplacement, voyage en JSON dans le script de la page.
 *
 * Lancement : dev/test package=editor file=FormatterWidget
 */
class FormatterWidgetTest extends \Test {

	const IMAGE = 'https://media.exemple.org/photo.jpg';

	public function tearDown(): void {
		new \ReflectionProperty(FormatterUi::class, 'cut')->setValue(NULL, []);
	}

	private function widgets(): array {

		return [
			'@shop=1' => fn() => '<div class="widget-un">Boutique 1</div>',
			'@shop=12' => fn() => '<div class="widget-douze">Boutique 12</div>',
			'@contactForm' => fn() => '<form class="widget-contact"></form>',
			'@Événement' => fn() => '<div class="widget-evenement"></div>',
			'@inconnu' => '@inconnu'
		];

	}

	private function render(string $xml): string {
		return new EditorUi()->value('<main>'.$xml.'</main>', ['widgets' => $this->widgets()]);
	}

	public function testCodeInTextIsReplaced(): void {

		$h = $this->render('<p>@shop=12</p><p>Écrivez-nous par @ContactForm, ou passez nous voir.</p><p>@SHOP=1</p><p>@événement</p><p>@ſhop=12</p>');

		$this->assertEquals(1, substr_count($h, 'widget-douze'), 'un code seul dans son paragraphe est remplacé');
		$this->assertTrue(str_contains(html_entity_decode($h), '@ſhop=12'), 'une lettre que seul Unicode tient pour un s laisse le code en texte');
		$this->assertEquals(1, substr_count($h, 'widget-contact'), 'un code au milieu d\'une phrase est remplacé, quelle que soit sa casse');
		$this->assertEquals(1, substr_count($h, 'widget-un'), 'le code le plus court reste le sien');
		$this->assertEquals(0, substr_count($h, 'widget-evenement'), 'un nom de widget s\'écrit en lettres sans accent, une clé accentuée ne prend rien');
		$this->assertFalse(str_contains($h, 'otf-widget-'), 'aucun jeton ne reste');

	}

	public function testShorterCodeDoesNotTakeTheLonger(): void {

		$h = $this->render('<p>@shop=1 puis @shop=12, mais pas @shop=123 ni @contactformulaire</p>');

		$this->assertEquals(1, substr_count($h, 'widget-un'), '@shop=1 est rendu une fois');
		$this->assertEquals(1, substr_count($h, 'widget-douze'), '@shop=12 n\'est pas lu comme @shop=1 suivi de 2');
		$this->assertFalse(str_contains($h, 'Boutique 1</div>2'), 'aucun chiffre ne reste derrière le widget');
		$this->assertTrue(str_contains($h, '@shop=123 ni @contactformulaire'), 'un code plus long qu\'une clé reste du texte');

	}

	public function testCodeInAttributeStaysText(): void {

		$h = $this->render(
			'<figure interactive="false"><image url="'.self::IMAGE.'" width="100" height="80" color="#ffffff" title="@shop=12"/></figure>'.
			'<p><a url="https://exemple.org/@contactform">Lien</a></p>'
		);

		$this->assertTrue(str_contains($h, 'alt="@shop=12"'), 'un code dans un attribut reste du texte');
		$this->assertEquals(1, substr_count($h, 'widget-douze'), 'seul le titre affiché sous la photo, qui est du texte, reçoit le widget');
		$this->assertFalse(str_contains($h, 'widget-contact'), 'un code dans une adresse n\'est pas remplacé');
		$this->assertTrue(str_contains($h, 'href="https://exemple.org/@contactform"'), 'et l\'adresse reste entière');

	}

	public function testManyCodesCostTheirText(): void {

		$codes = '';

		for($i = 0; $i < 5000; $i++) {
			$codes .= '@shop='.$i.' ';
		}

		$widgets = ['@shop=12' => fn() => '<div class="widget-douze"></div>'];

		for($i = 0; $i < 5000; $i++) {
			$widgets['@shop='.str_pad('', $i % 7, '0').$i] = fn() => '';
		}

		$h = new EditorUi()->value('<main><p>'.$codes.'</p></main>', ['widgets' => $widgets]);

		$this->assertEquals(1, substr_count($h, 'widget-douze'), 'des milliers de codes écrits se rendent, sans motif qui les énumère');

	}

	public function testUnknownWidgetStaysText(): void {

		$h = $this->render('<p>@inconnu</p>');

		$this->assertTrue(str_contains($h, '<p>@inconnu</p>'), 'un widget sans rendu laisse son code en texte');

	}

	public function testCutFigureKeepsItsCode(): void {

		$images = '';

		for($i = 0; $i < 20; $i++) {
			$images .= '<image url="'.self::IMAGE.'" width="100" height="80" color="#ffffff" title="'.($i === 17 ? '@shop=12' : 'Photo '.$i).'"/>';
		}

		$h = $this->render('<figure interactive="false">'.$images.'</figure><p>@shop=12</p>');

		$this->assertEquals(1, substr_count($h, 'widget-douze'), 'seul le code du texte est remplacé, pas celui de la coupe');
		$this->assertFalse(str_contains($h, 'otf-widget-'), 'aucun jeton ne reste dans la coupe');

	}

}
?>
