<?php
namespace design;

/**
 * Des rangs s'écrivent par `\main\DesignUi::getRows()` et `\main\DesignUi::getRow()` : la liste pose `util-rows`, son
 * modificateur, ses classes en plus et ses attributs autour de `$rows` ; le rang pose `util-row` sur la balise que
 * nomme `$tag`, `util-row-selected`, ses classes et ses attributs autour de `$cells`. Un appel sans attribut rend le
 * balisage écrit jusqu'ici à la main, à l'octet.
 *
 * Aucune écriture en base : tout se lit dans le balisage rendu.
 *
 * Lancement : dev/test package=design file=Rows
 */
class RowsTest extends \Test {

	public function testRows(): void {

		$this->assertEquals('<div class="util-rows"><div class="util-row">A</div></div>', \main\DesignUi::getRows('<div class="util-row">A</div>'));
		$this->assertEquals('<div class="util-rows"></div>', \main\DesignUi::getRows(''));

		foreach(['flush', 'nav', 'truncate', 'columns'] as $layout) {
			$this->assertEquals('<div class="util-rows util-rows-'.$layout.'">A</div>', \main\DesignUi::getRows('A', $layout));
		}

	}

	public function testRowsClassAndAttributes(): void {

		$this->assertEquals(
			'<div class="util-rows util-rows-nav mt-2" style="max-width: 22rem">A</div>',
			\main\DesignUi::getRows('A', 'nav', 'mt-2', ['style' => 'max-width: 22rem'])
		);

		$this->assertEquals(
			'<div class="util-rows selling-dashboard-unpaid" id="liste" data-sort="1">A</div>',
			\main\DesignUi::getRows('A', class: 'selling-dashboard-unpaid', attributes: ['id' => 'liste', 'data-sort' => '1'])
		);

	}

	public function testRow(): void {

		$this->assertEquals('<div class="util-row"><span>Ventes</span><b>12</b></div>', \main\DesignUi::getRow('div', '<span>Ventes</span><b>12</b>'));
		$this->assertEquals('<summary class="util-row" id="tete">A</summary>', \main\DesignUi::getRow('summary', 'A', attributes: ['id' => 'tete']));
		$this->assertEquals('<label class="util-row">A</label>', \main\DesignUi::getRow('label', 'A'));

	}

	public function testRowLinkSelectedAndClass(): void {

		$this->assertEquals('<a class="util-row" href="/vente?id=1&amp;page=2">A</a>', \main\DesignUi::getRow('a', 'A', attributes: ['href' => '/vente?id=1&page=2']));
		$this->assertEquals('<a class="util-row util-row-selected" href="#">A</a>', \main\DesignUi::getRow('a', 'A', attributes: ['href' => '#'], selected: TRUE));
		$this->assertEquals('<div class="util-row util-row-selected is-off">A</div>', \main\DesignUi::getRow('div', 'A', 'is-off', selected: TRUE));
		$this->assertEquals('<div class="util-row util-deck-accent-todo">A</div>', \main\DesignUi::getRow('div', 'A', 'util-deck-accent-todo'));

	}

	public function testSlateKeepsItsRows(): void {

		$poster = \main\DesignUi::getStartPoster(
			title: 'Ventes',
			word: 'Ventes',
			content: '',
			slate: ['title' => 'T', 'subtitle' => 'S', 'rows' => [['Ventes', '312'], ['Montant', '8 420 €']]]
		);

		$this->assertTrue(
			str_contains($poster, '<div class="util-start-slate"><div class="util-start-slate-title">T</div><div class="util-start-slate-sub">S</div><div class="util-rows"><div class="util-row"><span>Ventes</span><span>312</span></div><div class="util-row"><span>Montant</span><span>8 420 €</span></div></div></div>'),
			'l\'ardoise rend ses rangs comme à la main'
		);

	}

	public function testLayoutAndTagAreKnown(): void {

		foreach([
			fn() => \main\DesignUi::getRows('A', 'flush truncate'),
			fn() => \main\DesignUi::getRows('A', 'util-rows-flush'),
			fn() => \main\DesignUi::getRow('span', 'A'),
			fn() => \main\DesignUi::getRow('', 'A'),
		] as $call) {
			try {
				$call();
				$this->assertTrue(FALSE, 'un modificateur ou une balise inconnus doivent lever');
			} catch(\UnhandledMatchError) {
				$this->assertTrue(TRUE);
			}
		}

	}

	public function testClassGoesThroughItsOwnArgument(): void {

		foreach([
			fn() => \main\DesignUi::getRows('A', attributes: ['class' => 'mt-1']),
			fn() => \main\DesignUi::getRow('div', 'A', attributes: ['class' => 'is-off']),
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
