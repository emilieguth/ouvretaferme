<?php
namespace website;

/**
 * Le titre que la création d'un site propose, et le refus d'un titre trop long.
 *
 * Ce qui s'y prouve :
 * 1. le nom de la structure se propose sans ses contrôles de sens d'écriture ;
 * 2. un nom plus long que le titre ne se propose pas, au lieu d'un titre prérempli que l'envoi
 *    refuserait ;
 * 3. le refus d'un titre trop long dit sa longueur maximale, lue sur le modèle.
 *
 * Les structures sont construites en mémoire : rien n'est lu ni écrit en base.
 *
 * Lancement : dev/test package=website file=WebsiteName
 */
class WebsiteNameTest extends \Test {

	public function testTheStructureNameIsProposedWithinTheTitleLength(): void {

		$max = Website::model()->getPropertyRange('name')[1];

		$propose = fn(string $name) => WebsiteLib::getNameProposed(new \structure\Structure(['name' => $name]));

		$this->assertEquals('Les Jardins de Lucie', $propose("Les Jardins \u{202E}de Lucie\u{202C}"), 'le titre proposé garde les contrôles de sens d\'écriture du nom');
		$this->assertEquals(str_repeat('é', $max), $propose(str_repeat('é', $max)), 'un nom de la longueur exacte du titre ne se propose pas');
		$this->assertEquals(NULL, $propose(str_repeat('é', $max + 1)), 'un nom plus long que le titre se propose quand même');
		$this->assertEquals(str_repeat('a', $max), $propose(str_repeat('a', $max)."\u{2066}"), 'un nom qui ne dépasse que par ses contrôles de sens d\'écriture ne se propose pas');

	}

	public function testTheRefusalSaysTheMaximumLength(): void {

		$this->assertTrue(str_contains(AlertUi::getError('Website::name.check'), (string)Website::model()->getPropertyRange('name')[1]), 'le refus d\'un titre trop long ne dit pas sa longueur maximale');

	}

}
?>
