<?php
namespace design;

/**
 * Une liste cochée s'écrit par `\main\DesignUi::getCheckList()` : la fonction pose `util-check-list`, un point par coche
 * puis un point `util-check-list-no` par croix, sa disposition en colonnes et ses classes en plus. Un appel rend le
 * balisage écrit jusqu'ici à la main, à l'octet.
 *
 * Aucune écriture en base : tout se lit dans le balisage rendu.
 *
 * Lancement : dev/test package=design file=CheckList
 */
class CheckListTest extends \Test {

	public function testPoints(): void {

		$this->assertEquals('<ul class="util-check-list"><li>A</li><li>B</li></ul>', \main\DesignUi::getCheckList(['A', 'B']));
		$this->assertEquals('<ul class="util-check-list"><li>A <b>gras</b> <a href="/x">lien</a></li></ul>', \main\DesignUi::getCheckList(['A <b>gras</b> <a href="/x">lien</a>']), 'un point rendu entre sans être encodé');
		$this->assertEquals('<ul class="util-check-list"><li>a &amp; b</li></ul>', \main\DesignUi::getCheckList([encode('a & b')]), 'une saisie, encodée par l\'appelant');

	}

	public function testExcludedFollowPoints(): void {

		$this->assertEquals(
			'<ul class="util-check-list"><li>A</li><li>B</li><li class="util-check-list-no">X</li></ul>',
			\main\DesignUi::getCheckList(['A', 'B'], ['X'])
		);
		$this->assertEquals(
			'<ul class="util-check-list"><li class="util-check-list-no">X</li><li class="util-check-list-no">Y</li></ul>',
			\main\DesignUi::getCheckList([], ['X', 'Y']),
			'des croix seules'
		);

	}

	public function testEmptyRendersNothing(): void {

		$this->assertEquals('', \main\DesignUi::getCheckList([]));
		$this->assertEquals('', \main\DesignUi::getCheckList([], [], 'columns', 'mb-0'));

	}

	public function testLayoutAndClass(): void {

		$this->assertEquals('<ul class="util-check-list util-check-list-columns"><li>A</li></ul>', \main\DesignUi::getCheckList(['A'], layout: 'columns'));
		$this->assertEquals('<ul class="util-check-list mb-0"><li class="util-check-list-no">X</li></ul>', \main\DesignUi::getCheckList([], ['X'], class: 'mb-0'));
		$this->assertEquals('<ul class="util-check-list util-check-list-columns obligations-points"><li>A</li></ul>', \main\DesignUi::getCheckList(['A'], layout: 'columns', class: 'obligations-points'), 'la classe de l\'écran après la disposition');

	}

	public function testLayoutIsKnown(): void {

		foreach(['column', 'Columns', 'no', 'util-check-list-columns'] as $layout) {
			try {
				\main\DesignUi::getCheckList(['A'], layout: $layout);
				$this->assertTrue(FALSE, 'la disposition '.$layout.' doit lever');
			} catch(\UnhandledMatchError) {
				$this->assertTrue(TRUE);
			}
		}

		try {
			\main\DesignUi::getCheckList([], layout: 'column');
			$this->assertTrue(FALSE, 'une disposition inconnue lève, liste vide comprise');
		} catch(\UnhandledMatchError) {
			$this->assertTrue(TRUE);
		}

	}

}
?>
