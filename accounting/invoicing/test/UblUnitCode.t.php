<?php
namespace invoicing;

/**
 * Les codes d'unité UN/ECE qu'écrivent l'UBL et le Factur-X de OTF, et leur lecture dans l'autre sens
 * par une vente importée (R-46b) : une seule table, `UblBuilderLib::UNIT_CODES`.
 *
 * Lancement : dev/test package=invoicing file=UblUnitCode
 */
class UblUnitCodeTest extends \Test {

	public function testEachCodeReadsBackItsUnit(): void {

		foreach(UblBuilderLib::UNIT_CODES as $fqn => $code) {

			$expected = in_array($code, ['CTG', 'C62'], TRUE) ? NULL : $fqn;

			$this->assertEquals($code, UblBuilderLib::getUnitCode(new \product\Unit(['fqn' => $fqn])), 'l\'unité '.$fqn.' s\'écrit '.$code);
			$this->assertEquals($expected, UblBuilderLib::getUnitFqn($code), 'le code '.$code.' se relit');

		}

	}

	public function testAnAmbiguousOrUnknownCodeHasNoUnit(): void {

		$this->assertEquals(NULL, UblBuilderLib::getUnitFqn('CTG'), 'trois barquettes partagent CTG');
		$this->assertEquals(NULL, UblBuilderLib::getUnitFqn('C62'), 'C62 s\'écrit aussi pour toute unité absente de la table');
		$this->assertEquals(NULL, UblBuilderLib::getUnitFqn('H87'), 'un code que OTF n\'écrit pas');
		$this->assertEquals('C62', UblBuilderLib::getUnitCode(new \product\Unit()), 'sans unité, l\'unité générique');

	}

}
?>
