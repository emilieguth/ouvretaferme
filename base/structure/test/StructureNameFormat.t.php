<?php
namespace structure;

/**
 * Le nom d'une structure perd ses contrôles de sens d'écriture, U+202A à U+202E et U+2066 à U+2069,
 * sans message : invisibles, ils retournent l'affichage de ce qui les suit partout où le nom se lit,
 * et personne ne pourrait les voir pour les retirer.
 *
 * Ce qui s'y prouve :
 * 1. `build()` écrit le nom sans eux, et ne touche à rien d'autre, ni aux liants qui composent les
 *    emojis, ni aux espaces insécables ;
 * 2. un nom qui n'est pas de l'UTF-8 se refuse par `Structure::name.format`, au lieu de s'écrire.
 *
 * Les structures sont construites en mémoire : rien n'est lu ni écrit en base.
 *
 * Lancement : dev/test package=structure file=StructureNameFormat
 */
class StructureNameFormatTest extends \Test {

	public function testTheDirectionControlsLeaveTheName(): void {

		foreach([
			"\u{202E}nidraJ eL" => 'nidraJ eL',
			"Jardin\u{202A} \u{202B}des \u{202C}\u{202D}Prés" => 'Jardin des Prés',
			"\u{2066}Jardin\u{2067} \u{2068}du\u{2069} Lac" => 'Jardin du Lac',
			"Les jardiniers \u{1F468}\u{200D}\u{1F33E}\u{00A0}associés" => "Les jardiniers \u{1F468}\u{200D}\u{1F33E}\u{00A0}associés"
		] as $posted => $expected) {

			[$fw, $eStructure] = $this->build($posted);

			$this->assertTrue($fw->ok(), json_encode($posted).' est refusé');
			$this->assertEquals($expected, $eStructure['name'], json_encode($posted).' ne s\'écrit pas sans ses contrôles de sens d\'écriture, ou perd autre chose');

		}

	}

	public function testANameThatIsNotUtf8IsRefused(): void {

		[$fw, $eStructure] = $this->build("Jardin \xff du Lac");

		$this->assertTrue($fw->has('Structure::name.format'), 'un nom qui n\'est pas de l\'UTF-8 n\'est pas refusé par son format');
		$this->assertFalse($eStructure->offsetExists('name'), 'un nom qui n\'est pas de l\'UTF-8 s\'écrit');

	}

	/** Le nom posté, construit seul. */
	private function build(string $name): array {

		$eStructure = new Structure();

		$fw = new \FailWatch();

		$eStructure->build(['name'], ['name' => $name]);

		return [$fw, $eStructure];

	}

}
?>
