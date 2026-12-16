<?php
namespace main;

/**
 * Un formulaire ouvert en pleine page prend les couleurs de l'univers que sa vue pose dans `$section`, par
 * le jeton `structure-<univers>` de `data-template`, que `reboot.css` lit. Sans univers, le gabarit reste
 * `panel` seul, et une vue qui n'en demande pas garde ses couleurs.
 *
 * Non joué ici : la couleur rendue, mesurée dans Chrome.
 *
 * Lancement : dev/test package=main file=PanelSection
 */
class PanelSectionTest extends \Test {

	public function testWithoutSection(): void {

		$this->assertEquals('panel', $this->getTemplate(new \PanelTemplate()), 'sans univers, le gabarit reste panel seul');

	}

	public function testWithSection(): void {

		$t = new \PanelTemplate();
		$t->section = 'production';

		$this->assertEquals('panel structure-production', $this->getTemplate($t), 'avec un univers, le gabarit porte le jeton que reboot.css lit');

	}

	private function getTemplate(\PanelTemplate $t): string {
		return new \ReflectionMethod(\PanelTemplate::class, 'getTemplate')->invoke($t);
	}

}
?>
