<?php
namespace main;

/**
 * Le chemin que le client a écrit ressort échappé dans l'en-tête de page : l'adresse à partager (`og:url`) et
 * l'adresse canonique le portent tels que `REQUEST_URI` les donne, sans décodage, et le 404 répond à tout chemin. Un
 * navigateur encode `"` et `<` avant l'envoi, un client qui n'en est pas un les envoie bruts.
 *
 * Isolation : rien n'est lu ni écrit en base.
 *
 * Lancement : dev/test package=main file=HeadEscape
 */
class HeadEscapeTest extends \Test {

	public function testEscaped(): void {

		// Le chemin de la requête est une constante du processus : la page le prolonge comme le ferait le client
		$template = new class extends \BaseTemplate {

			public const PATH = '/"x><y';

			protected function getOg(): array {

				[$ogSiteName, $ogDescription, $ogTitle, $ogType, $ogUrl, $ogImg] = parent::getOg();

				return [$ogSiteName, $ogDescription, $ogTitle, $ogType, $ogUrl.self::PATH, $ogImg];

			}

		};

		$template->canonical = $template::PATH;

		$head = new \ReflectionMethod($template, 'getHead')->invoke($template);

		$this->assertTrue(str_contains($head, '<meta property="og:url" content="'.encode(\Lime::getUrl().LIME_REQUEST_PATH.$template::PATH).'"/>'), 'l\'adresse à partager ressort échappée');
		$this->assertTrue(str_contains($head, '<link rel="canonical" href="'.encode($template::PATH).'"/>'), 'l\'adresse canonique ressort échappée');
		$this->assertFalse(str_contains($head, $template::PATH), 'le chemin écrit par le client ne ressort nulle part tel quel');

	}

}
?>
