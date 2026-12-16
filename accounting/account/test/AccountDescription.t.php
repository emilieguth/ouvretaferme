<?php
namespace account;

/**
 * Chaque refus du libellé d'un compte dit pourquoi sous le champ.
 *
 * Le libellé d'un compte se modifie dans la feuille de modification rapide. `build()` refuse un libellé vide ou plus
 * long que la borne de `description` dans `account.yml` par `Account::description.check`, que `AlertUi` ne connaissait
 * pas : le champ passait en rouge sans texte.
 *
 * Aucun de ces tests ne touche la base : `build()` ne fait que valider.
 *
 * Lancement : dev/test package=account file=AccountDescription
 */
class AccountDescriptionTest extends \Test {

	public function testRefusedDescriptionHasMessage(): void {

		[, $max] = Account::model()->getPropertyRange('description');

		$this->assertRefused('', 'un libellé vide');
		$this->assertRefused(str_repeat('a', $max + 1), 'un libellé plus long que la borne du schéma');

	}

	public function testDescriptionAtBoundIsAccepted(): void {

		[, $max] = Account::model()->getPropertyRange('description');

		$fw = new \FailWatch();
		new Account()->build(['description'], ['description' => str_repeat('a', $max)]);

		$this->assertTrue($fw->ok(), 'un libellé à la borne du schéma est accepté');

	}

	private function assertRefused(string $description, string $case): void {

		$fw = new \FailWatch();
		new Account()->build(['description'], ['description' => $description]);

		$names = [];
		$namesWithMessage = [];

		foreach($fw->format() as [$name, $message]) {
			$names[] = $name;
			if($message !== NULL) {
				$namesWithMessage[] = $name;
			}
		}

		$this->assertTrue(
			in_array('Account::description.check', $names),
			$case.' est refusé par Account::description.check'
		);
		$this->assertTrue(in_array('Account::description.check', $namesWithMessage), $case.' rend un message sous le champ');

	}

}
?>
