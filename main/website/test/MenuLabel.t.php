<?php
namespace website;

/**
 * Chaque refus du texte d'une entrée de menu dit pourquoi sous le champ.
 *
 * Le texte d'une entrée se modifie dans la feuille de modification rapide. `build()` refuse un texte vide ou plus long
 * que la borne de `label` dans `website.yml` par `Menu::label.check`, que `AlertUi` ne connaissait pas : le champ
 * passait en rouge sans texte.
 *
 * Aucun de ces tests ne touche la base : `build()` ne fait que valider.
 *
 * Lancement : dev/test package=website file=MenuLabel
 */
class MenuLabelTest extends \Test {

	public function testRefusedLabelHasMessage(): void {

		[, $max] = Menu::model()->getPropertyRange('label');

		$this->assertRefused('', 'un texte vide');
		$this->assertRefused(str_repeat('a', $max + 1), 'un texte plus long que la borne du schéma');

	}

	public function testLabelAtBoundIsAccepted(): void {

		[, $max] = Menu::model()->getPropertyRange('label');

		$fw = new \FailWatch();
		new Menu()->build(['label'], ['label' => str_repeat('a', $max)]);

		$this->assertTrue($fw->ok(), 'un texte à la borne du schéma est accepté');

	}

	private function assertRefused(string $label, string $case): void {

		$fw = new \FailWatch();
		new Menu()->build(['label'], ['label' => $label]);

		$names = [];
		$namesWithMessage = [];

		foreach($fw->format() as [$name, $message]) {
			$names[] = $name;
			if($message !== NULL) {
				$namesWithMessage[] = $name;
			}
		}

		$this->assertTrue(in_array('Menu::label.check', $names), $case.' est refusé par Menu::label.check');
		$this->assertTrue(in_array('Menu::label.check', $namesWithMessage), $case.' rend un message sous le champ');

	}

}
?>
