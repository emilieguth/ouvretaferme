<?php
namespace cash;

/**
 * Le seuil qui déplie d'office une liste courte, partagé par les résumés de la comptabilité
 * (`RegisterLib::isSummaryStackOpen()`).
 *
 * Lancement : dev/test package=cash file=StackOpenByDefault
 */
class StackOpenByDefaultTest extends \Test {

	/**
	 * Ses deux bords se lisent depuis la constante :
	 * le cas rejoué reste juste si elle bouge, et ce qu'il tient est la forme de la règle, non sa
	 * valeur.
	 */
	public function testShortStacksOpenAndLongOnesDoNot(): void {

		$this->assertEquals(FALSE, RegisterLib::isSummaryStackOpen(0), 'une pile vide ne s\'ouvre pas, elle ne s\'affiche pas');
		$this->assertTrue(RegisterLib::isSummaryStackOpen(1), 'une ligne se déplie d\'office');
		$this->assertTrue(RegisterLib::isSummaryStackOpen(CashSetting::SUMMARY_OPEN_LIMIT - 1), 'le dernier compte sous le seuil se déplie encore');
		$this->assertEquals(FALSE, RegisterLib::isSummaryStackOpen(CashSetting::SUMMARY_OPEN_LIMIT), 'le seuil lui-même attend un clic');

	}

}
?>
