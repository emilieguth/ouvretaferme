<?php
namespace design;

/**
 * Une rangée de jetons s'écrit par `\main\DesignUi::getChips()`, et un jeton qui ne déplie rien par
 * `\main\DesignUi::getChip()` : la première pose `util-chips` et son modificateur, la seconde `util-chip` et ses états
 * dans un ordre fixe, puis chacune ses classes et son contenu sans enveloppe, le jeton ses attributs. Un appel sans
 * attribut rend le balisage écrit jusqu'ici à la main, à l'octet.
 *
 * Aucune écriture en base : tout se lit dans le balisage rendu.
 *
 * Lancement : dev/test package=design file=Chips
 */
class ChipsTest extends \Test {

	public function testRow(): void {

		$this->assertEquals('<div class="util-chips"><a class="util-chip">C</a></div>', \main\DesignUi::getChips('<a class="util-chip">C</a>'));
		$this->assertEquals('<div class="util-chips mb-1">C</div>', \main\DesignUi::getChips('C', class: 'mb-1'));
		$this->assertEquals('<div class="util-chips util-chips-lg">C</div>', \main\DesignUi::getChips('C', 'lg'));
		$this->assertEquals('<div class="util-chips util-chips-scroll-md-down util-scroll-fade-md-down mb-1">C</div>', \main\DesignUi::getChips('C', 'scroll', 'mb-1'));

	}

	public function testLayoutIsKnown(): void {

		foreach(['large', 'util-chips-lg', 'lg scroll', 'scroll-md-down'] as $layout) {
			try {
				\main\DesignUi::getChips('C', $layout);
				$this->assertTrue(FALSE, 'la disposition '.$layout.' doit lever');
			} catch(\UnhandledMatchError) {
				$this->assertTrue(TRUE);
			}
		}

	}

	public function testChip(): void {

		$this->assertEquals('<span class="util-chip is-active">C</span>', \main\DesignUi::getChip('span', 'C', TRUE));
		$this->assertEquals('<button class="util-chip" type="button" data-series-plan-console>C</button>', \main\DesignUi::getChip('button', 'C', attributes: ['type' => 'button', 'data-series-plan-console']), 'un attribut sans valeur passe par une clé numérique');
		$this->assertEquals('<a class="util-chip is-link is-active" href="/aides">C</a>', \main\DesignUi::getChip('a', 'C', TRUE, ['link'], attributes: ['href' => '/aides']));
		$this->assertEquals('<a class="util-chip is-solid mine">C</a>', \main\DesignUi::getChip('a', 'C', states: ['solid'], class: 'mine'));
		$this->assertEquals('<a class="util-chip is-link" href="/a?b=1&amp;c=2">C</a>', \main\DesignUi::getChip('a', 'C', states: ['link'], attributes: ['href' => '/a?b=1&c=2']), 'attrs() encode le &');

	}

	public function testStatesKeepTheirOrder(): void {

		$this->assertEquals(
			'<a class="util-chip is-link is-off is-active" data-chart="1">C</a>',
			\main\DesignUi::getChip('a', 'C', TRUE, ['off', 'link'], attributes: ['data-chart' => 1])
		);
		$this->assertEquals('<a class="util-chip is-link is-active is-shrink">C</a>', \main\DesignUi::getChip('a', 'C', TRUE, ['shrink', 'link']), 'is-active passe devant is-shrink');
		$this->assertEquals('<a class="util-chip is-link is-active hide-sm-down">C</a>', \main\DesignUi::getChip('a', 'C', TRUE, ['link'], 'hide-sm-down'), 'la classe de l\'écran suit les états');
		$this->assertEquals('<a class="util-chip is-solid is-inverted is-inline">C</a>', \main\DesignUi::getChip('a', 'C', states: ['inline', 'inverted', 'solid']));

	}

	public function testStatesAreChecked(): void {

		foreach([
			['active'],
			['is-link'],
			['field'],
			['link', 'link'],
			[TRUE],
		] as $states) {
			try {
				\main\DesignUi::getChip('a', 'C', states: $states);
				$this->assertTrue(FALSE, json_encode($states).' doit lever');
			} catch(\Exception) {
				$this->assertTrue(TRUE);
			}
		}

	}

	public function testChipTagIsKnown(): void {

		foreach(['', 'div', 'label', 'select'] as $tag) {
			try {
				\main\DesignUi::getChip($tag, 'C');
				$this->assertTrue(FALSE, 'la balise '.$tag.' doit lever');
			} catch(\UnhandledMatchError) {
				$this->assertTrue(TRUE);
			}
		}

	}

	public function testClassGoesThroughItsOwnArgument(): void {

		try {
			\main\DesignUi::getChip('a', 'C', attributes: ['class' => 'hide']);
			$this->assertTrue(FALSE, 'class dans $attributes doit lever');
		} catch(\Exception) {
			$this->assertTrue(TRUE);
		}

	}

}
?>
