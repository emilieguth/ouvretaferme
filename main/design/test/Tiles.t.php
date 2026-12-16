<?php
namespace design;

/**
 * Une grille de tuiles s'écrit par `\main\DesignUi::getTiles()`, et une tuile-lien par `\main\DesignUi::getTileLink()` :
 * la première pose `util-tiles` et ses modificateurs dans un ordre fixe, la seconde `util-tile util-tile-link` et ses
 * états, puis chacune ses classes, ses attributs et son contenu sans enveloppe. Un appel sans attribut rend le balisage
 * écrit jusqu'ici à la main, à l'octet.
 *
 * Aucune écriture en base : tout se lit dans le balisage rendu.
 *
 * Lancement : dev/test package=design file=Tiles
 */
class TilesTest extends \Test {

	public function testGrid(): void {

		$this->assertEquals('<div class="util-tiles"><div class="util-tile">T</div></div>', \main\DesignUi::getTiles('<div class="util-tile">T</div>'));
		$this->assertEquals('<div class="util-tiles util-tiles-3 util-tiles-even mt-2">T</div>', \main\DesignUi::getTiles('T', ['3', 'even'], 'mt-2'));
		$this->assertEquals('<div class="util-tiles util-tiles-columns">T</div>', \main\DesignUi::getTiles('T', ['columns']));
		$this->assertEquals('<div class="util-tiles util-tiles-links mb-2">T</div>', \main\DesignUi::getTiles('T', ['links'], 'mb-2'));

	}

	public function testModifiersKeepTheirOrder(): void {

		$this->assertEquals(
			'<div class="util-tiles util-tiles-touch util-tiles-touch-equal util-tiles-touch-large mb-2">T</div>',
			\main\DesignUi::getTiles('T', ['touch-large', 'touch', 'touch-equal'], 'mb-2')
		);
		$this->assertEquals('<div class="util-tiles util-tiles-2 util-tiles-even util-tile-wide">T</div>', \main\DesignUi::getTiles('T', ['even', '2'], 'util-tile-wide'), 'util-tile-wide suit la grille');

	}

	public function testGridAttributes(): void {

		$this->assertEquals(
			'<div class="util-tiles util-tiles-touch hide-md-up mb-1" data-scene-upload-phone="true">T</div>',
			\main\DesignUi::getTiles('T', ['touch'], 'hide-md-up mb-1', ['data-scene-upload-phone' => 'true'])
		);
		$this->assertEquals(
			'<div class="util-tiles util-tiles-links mt-2" style="max-width: 30rem;">T</div>',
			\main\DesignUi::getTiles('T', ['links'], 'mt-2', ['style' => 'max-width: 30rem;'])
		);

	}

	public function testLayoutIsChecked(): void {

		foreach([
			['5'],
			[3],
			['tiles-3'],
			['2', '3'],
			['touch', 'touch'],
			['touch-equal'],
			['touch-large'],
			['even'],
			['1', 'even'],
			['columns', 'even'],
			['columns', '1'],
			['4', 'columns'],
			['columns', 'touch'],
		] as $layout) {
			try {
				\main\DesignUi::getTiles('T', $layout);
				$this->assertTrue(FALSE, json_encode($layout).' doit lever');
			} catch(\Exception) {
				$this->assertTrue(TRUE);
			}
		}

	}

	public function testTileLink(): void {

		$this->assertEquals('<a class="util-tile util-tile-link" href="/vendre">I<div>Vendre</div></a>', \main\DesignUi::getTileLink('a', 'I<div>Vendre</div>', attributes: ['href' => '/vendre']));
		$this->assertEquals('<label class="util-tile util-tile-link">I<div>Photo</div><input type="file"></label>', \main\DesignUi::getTileLink('label', 'I<div>Photo</div><input type="file">'));
		$this->assertEquals(
			'<a class="util-tile util-tile-link util-tile-link-add selected disabled production-tile" data-action="production-select">C</a>',
			\main\DesignUi::getTileLink('a', 'C', 'production-tile', ['data-action' => 'production-select'], selected: TRUE, disabled: TRUE, add: TRUE)
		);
		$this->assertEquals('<a class="util-tile util-tile-link is-done" href="#">C</a>', \main\DesignUi::getTileLink('a', 'C', 'is-done', ['href' => '#']));
		$this->assertEquals('<a class="util-tile util-tile-link" href="/a?b=1&amp;c=2">C</a>', \main\DesignUi::getTileLink('a', 'C', attributes: ['href' => '/a?b=1&c=2']), 'attrs() encode le &');

	}

	public function testTileLinkTagIsKnown(): void {

		foreach(['', 'div', 'button', 'span'] as $tag) {
			try {
				\main\DesignUi::getTileLink($tag, 'C');
				$this->assertTrue(FALSE, 'la balise '.$tag.' doit lever');
			} catch(\UnhandledMatchError) {
				$this->assertTrue(TRUE);
			}
		}

	}

	public function testClassGoesThroughItsOwnArgument(): void {

		foreach([
			fn() => \main\DesignUi::getTiles('T', attributes: ['class' => 'mb-2']),
			fn() => \main\DesignUi::getTileLink('a', 'C', attributes: ['class' => 'hide']),
		] as $call) {
			try {
				$call();
				$this->assertTrue(FALSE, 'class dans $attributes doit lever');
			} catch(\Exception) {
				$this->assertTrue(TRUE);
			}
		}

	}

}
?>
