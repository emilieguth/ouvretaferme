<?php
namespace selling;

/**
 * Le libellé d'un article copié dans la démonstration ne garde aucun numéro de facture de la structure
 * d'origine (`ItemLib::getNameRenumbered()`, appelé par l'anonymisation de la démonstration), sans base.
 *
 * Lancement : dev/test package=selling file=DemoItemNumber
 */
class DemoItemNumberTest extends \Test {

	const NUMBERS = [
		'FA-2025-1' => 'FA-20261114-1-7',
		'FA-2025-12' => 'FA-20261114-1-8',
		'2024-1' => 'FA-20261114-1-9',
		'FA9' => 'FA-20261114-1-10',
	];

	public function testOriginNumberDoesNotSurvive(): void {

		$name = ItemLib::getNameRenumbered('Avoir sur FA-2025-12 et FA-2025-1, reprise de FA9', self::NUMBERS);

		foreach(self::NUMBERS as $numberOrigin => $number) {
			$this->assertEquals(0, preg_match('/(?<![0-9A-Za-z])'.preg_quote($numberOrigin, '/').'(?![0-9A-Za-z])/', $name), 'Le numéro d\'origine '.$numberOrigin.' survit dans le libellé de l\'article');
		}

		$this->assertEquals('Avoir sur FA-20261114-1-8 et FA-20261114-1-7, reprise de FA-20261114-1-10', $name, 'Un numéro d\'origine ne devient pas le numéro de la même facture dans la démonstration');

	}

	public function testNumberInsideAnotherValueIsKept(): void {

		$name = 'Panier du 2024-11-05, lot FA91';

		$this->assertEquals($name, ItemLib::getNameRenumbered($name, self::NUMBERS), 'Un numéro se lit dans une date ou un code plus long que lui');

	}

}
?>
