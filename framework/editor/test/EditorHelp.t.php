<?php
namespace editor;

/**
 * Le « ? » de l'éditeur mène par défaut à la documentation du site principal, dans un nouvel onglet. Un écran lui donne
 * sa propre adresse par l'option `help`, ou le retire par `help => NULL`. Une adresse relative s'ouvre comme les autres
 * liens de l'écran, une adresse absolue dans un nouvel onglet, pour ne pas quitter le texte en cours d'écriture. La
 * tabulation ne s'y arrête pas : elle va du champ précédent au texte.
 *
 * Lancement : dev/test package=editor file=EditorHelp
 */
class EditorHelpTest extends \Test {

	public function testTheDefaultLeadsToTheDocumentation(): void {

		$h = new EditorUi()->field('content', []);

		$this->assertTrue(str_contains($h, '<a href="'.\Lime::getUrl().'/doc/editor" class="btn btn-only-icon btn-color-primary btn-xs" tabindex="-1" target="_blank">'), "par défaut, la documentation du site principal dans un nouvel onglet");

	}

	public function testAScreenGivesItsOwnHelp(): void {

		$h = new EditorUi()->field('content', ['help' => '/aide?a=1&b="2"']);

		$this->assertTrue(str_contains($h, '<a href="/aide?a=1&amp;b=&quot;2&quot;" class="btn btn-only-icon btn-color-primary btn-xs" tabindex="-1">'), "l'adresse de l'écran, encodée, sans nouvel onglet");
		$this->assertFalse(str_contains($h, '/doc/editor'), "à la place de la documentation");

		$h = new EditorUi()->field('content', ['help' => 'https://example.org/formation/lecon/98']);

		$this->assertTrue(str_contains($h, '<a href="https://example.org/formation/lecon/98" class="btn btn-only-icon btn-color-primary btn-xs" tabindex="-1" target="_blank">'), "une adresse absolue, dans un nouvel onglet");

		$h = new EditorUi()->field('content', ['help' => '//example.org/formation/lecon/98']);

		$this->assertTrue(str_contains($h, '<a href="//example.org/formation/lecon/98" class="btn btn-only-icon btn-color-primary btn-xs" tabindex="-1" target="_blank">'), "une adresse sans protocole mène aussi à un autre site, dans un nouvel onglet");

		$h = new EditorUi()->field('content', ['help' => NULL]);

		$this->assertFalse(str_contains($h, 'editor-intro-help'), "help à NULL retire le bouton");
		$this->assertTrue(str_contains($h, 'editor-intro'), "et garde l'en-tête du champ");

	}

}
?>
