<?php
namespace asset;

/**
 * Chaque refus du libellé d'une immobilisation dit pourquoi sous le champ.
 *
 * Le libellé d'une immobilisation se modifie dans la feuille de modification rapide. `build()` refuse un libellé
 * vide ou plus long que la borne de `description` dans `asset.yml` par `Asset::description.check`, que `AlertUi` ne
 * connaissait pas : le champ passait en rouge sans texte.
 *
 * Aucun de ces tests ne touche la base : `build()` ne fait que valider.
 *
 * Lancement : dev/test package=asset file=AssetDescription
 */
class AssetDescriptionTest extends \Test {

	public function testRefusedDescriptionHasMessage(): void {

		[, $max] = Asset::model()->getPropertyRange('description');

		$this->assertRefused('', 'un libellé vide');
		$this->assertRefused(str_repeat('a', $max + 1), 'un libellé plus long que la borne du schéma');

	}

	public function testDescriptionAtBoundIsAccepted(): void {

		[, $max] = Asset::model()->getPropertyRange('description');

		$fw = new \FailWatch();
		new Asset()->build(['description'], ['description' => str_repeat('a', $max)]);

		$this->assertTrue($fw->ok(), 'un libellé à la borne du schéma est accepté');

	}

	private function assertRefused(string $description, string $case): void {

		$fw = new \FailWatch();
		new Asset()->build(['description'], ['description' => $description]);

		$names = [];
		$namesWithMessage = [];

		foreach($fw->format() as [$name, $message]) {
			$names[] = $name;
			if($message !== NULL) {
				$namesWithMessage[] = $name;
			}
		}

		$this->assertTrue(in_array('Asset::description.check', $names), $case.' est refusé par Asset::description.check');
		$this->assertTrue(in_array('Asset::description.check', $namesWithMessage), $case.' rend un message sous le champ');

	}

}
?>
