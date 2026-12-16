<?php
namespace design;

/**
 * Le compteur s'écrit par `\main\DesignUi::getCounter()` : la fonction pose toujours un span `util-counter`, sa
 * teinte `util-counter-solid` ou `util-counter-danger` sous `$tone`, ses classes en plus et ses attributs, puis
 * `$count` tel quel. Un appel rend le balisage écrit jusqu'ici à la main, à l'octet, et les fonctions de DesignUi
 * qui posaient un compteur le rendent toujours pareil, sauf getFilterOption() à 'warning', qui pose un b sans compteur.
 *
 * Aucune écriture en base : tout se lit dans le balisage rendu.
 *
 * Lancement : dev/test package=design file=Counter
 */
class CounterTest extends \Test {

	public function testCountAndTone(): void {

		$this->assertEquals('<span class="util-counter">42</span>', \main\DesignUi::getCounter(42));
		$this->assertEquals('<span class="util-counter">0</span>', \main\DesignUi::getCounter(0), 'zéro se rend, l\'appelant décide de le cacher');
		$this->assertEquals('<span class="util-counter">12 / 30</span>', \main\DesignUi::getCounter('12 / 30'));
		$this->assertEquals('<span class="util-counter util-counter-solid">7</span>', \main\DesignUi::getCounter(7, 'solid'));
		$this->assertEquals('<span class="util-counter util-counter-danger">2</span>', \main\DesignUi::getCounter(2, 'danger'));

	}

	public function testClassAndAttributes(): void {

		$this->assertEquals(
			'<span class="util-counter batch-item-count" data-batch-test="accept-send" data-batch-contains="count" data-batch-only="hide"></span>',
			\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => 'accept-send', 'data-batch-contains' => 'count', 'data-batch-only' => 'hide']),
			'la barre de lot : un compteur vide, sa classe après util-counter'
		);

		$this->assertEquals(
			'<span class="util-counter util-counter-solid hide-md-up" id="compte" hidden>3</span>',
			\main\DesignUi::getCounter(3, 'solid', 'hide-md-up', ['id' => 'compte', 'hidden']),
			'la teinte suit util-counter, avant la classe de l\'écran, et un attribut sans valeur se pose seul'
		);

		$this->assertEquals(
			'<span class="util-counter" data-label="l&#039;offre">5</span>',
			\main\DesignUi::getCounter(5, attributes: ['data-label' => 'l\'offre']),
			'les attributs passent par attrs(), qui encode l\'apostrophe'
		);

	}

	public function testDesignFunctionsKeepTheirCounter(): void {

		$this->assertEquals(
			'<div class="util-table-title util-table-group">Mardi <span class="util-counter">2</span></div>',
			\main\DesignUi::getStackGroup('Mardi', 2, layout: 'title')
		);

		$this->assertEquals(
			'<div class="util-table-row util-table-group util-table-group-full"><div>Serre</div><div class="util-table-stack-action"><span class="util-counter">4</span></div></div>',
			\main\DesignUi::getStackGroup('Serre', 4)
		);

		$this->assertEquals('<a class="util-filter-option">Semaine <span class="util-counter">12</span></a>', \main\DesignUi::getFilterOption('Semaine', count: '12'));
		$this->assertEquals('<a class="util-filter-option is-selected">Semaine <span class="util-counter util-counter-solid">12</span></a>', \main\DesignUi::getFilterOption('Semaine', selected: TRUE, count: '12', countTone: 'solid'));

	}

	public function testLateCountLeavesTheCounter(): void {

		$this->assertEquals(
			'<a class="util-filter-option">En retard <b class="util-text-state util-deck-accent-warning">3</b></a>',
			\main\DesignUi::getFilterOption('En retard', count: '3', countTone: 'warning'),
			'le nombre en retard prend la forme de tout retard du produit, en gras à l\'encre d\'alerte, sans compteur'
		);

	}

	public function testToneIsKnown(): void {

		foreach(['warning', 'Solid', 'util-counter-solid', ' '] as $tone) {

			try {
				\main\DesignUi::getCounter(1, $tone);
				$this->assertTrue(FALSE, 'la teinte « '.$tone.' » doit lever');
			} catch(\UnhandledMatchError) {
				$this->assertTrue(TRUE);
			}

		}

	}

	public function testClassGoesThroughItsOwnArgument(): void {

		try {
			\main\DesignUi::getCounter(1, attributes: ['class' => 'mt-1']);
			$this->assertTrue(FALSE, 'class dans $attributes doit lever');
		} catch(\Exception) {
			$this->assertTrue(TRUE);
		}

	}

}
?>
