<?php
namespace design;

/**
 * Une case qu'une zone entière coche s'écrit par `\main\DesignUi::getCheckbox()` : la fonction pose `util-checkbox` sur
 * le div d'une cellule ou sur le label qui coche lui-même, ses classes en plus et ses attributs, puis le contenu sans
 * enveloppe. Un appel sans attribut rend le balisage écrit jusqu'ici à la main, à l'octet.
 *
 * Aucune écriture en base : tout se lit dans le balisage rendu.
 *
 * Lancement : dev/test package=design file=Checkbox
 */
class CheckboxTest extends \Test {

	public function testCellAndLabel(): void {

		$this->assertEquals('<div class="util-checkbox"><label><input type="checkbox"></label></div>', \main\DesignUi::getCheckbox('div', '<label><input type="checkbox"></label>'));
		$this->assertEquals('<div class="util-checkbox"><label>Mar.<input type="checkbox"></label></div>', \main\DesignUi::getCheckbox('div', '<label>Mar.<input type="checkbox"></label>'), 'la case de tête sous son intitulé');
		$this->assertEquals('<label class="util-checkbox"><input type="checkbox" name="batch[]"></label>', \main\DesignUi::getCheckbox('label', '<input type="checkbox" name="batch[]">'));
		$this->assertEquals('<div class="util-checkbox"></div>', \main\DesignUi::getCheckbox('div', ''), 'la place d\'une case que le rang ne peut pas cocher');

	}

	public function testClassAndAttributes(): void {

		$this->assertEquals('<div class="util-checkbox planning-grid-box">L</div>', \main\DesignUi::getCheckbox('div', 'L', 'planning-grid-box'));
		$this->assertEquals('<div class="util-checkbox util-table-header">L</div>', \main\DesignUi::getCheckbox('div', 'L', 'util-table-header'));
		$this->assertEquals(
			'<div class="util-checkbox hide" data-points-day="3">L</div>',
			\main\DesignUi::getCheckbox('div', 'L', 'hide', ['data-points-day' => 3])
		);
		$this->assertEquals(
			'<label class="util-checkbox" for="tout" data-ref="a&amp;b">C</label>',
			\main\DesignUi::getCheckbox('label', 'C', attributes: ['for' => 'tout', 'data-ref' => 'a&b'])
		);

	}

	public function testTagIsKnown(): void {

		foreach(['', 'span', 'td', 'a'] as $tag) {
			try {
				\main\DesignUi::getCheckbox($tag, 'C');
				$this->assertTrue(FALSE, 'la balise '.$tag.' doit lever');
			} catch(\UnhandledMatchError) {
				$this->assertTrue(TRUE);
			}
		}

	}

	public function testClassGoesThroughItsOwnArgument(): void {

		try {
			\main\DesignUi::getCheckbox('div', 'C', attributes: ['class' => 'hide']);
			$this->assertTrue(FALSE, 'class dans $attributes doit lever');
		} catch(\Exception) {
			$this->assertTrue(TRUE);
		}

	}

}
?>
