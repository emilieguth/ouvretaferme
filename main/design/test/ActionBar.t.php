<?php
namespace design;

/**
 * Une rangée d'un nom et de ses gestes s'écrit par `\main\DesignUi::getActionBar()` : la fonction pose
 * `util-action`, ses classes en plus et ses attributs, met `$start` puis `$end` sans enveloppe, et sous `$fold` la
 * structure du pli. Un appel sans `$end` rend le balisage écrit jusqu'ici à la main, à l'octet.
 *
 * Aucune écriture en base : tout se lit dans le balisage rendu.
 *
 * Lancement : dev/test package=design file=ActionBar
 */
class ActionBarTest extends \Test {

	public function testStartAndEnd(): void {

		$this->assertEquals('<div class="util-action"><h1>Titre</h1></div>', \main\DesignUi::getActionBar('<h1>Titre</h1>'));
		$this->assertEquals('<div class="util-action"><h3>Titre</h3><a class="btn">Modifier</a></div>', \main\DesignUi::getActionBar('<h3>Titre</h3>', '<a class="btn">Modifier</a>'));

	}

	public function testClassAndAttributes(): void {

		$this->assertEquals(
			'<div class="util-action mb-1 dropdown-block" id="barre" onrender="start()">A</div>',
			\main\DesignUi::getActionBar('A', class: 'mb-1 dropdown-block', attributes: ['id' => 'barre', 'onrender' => 'start()'])
		);

	}

	public function testFold(): void {

		$this->assertEquals(
			'<div class="util-action util-action-fold mt-2"><div><h1>Titre</h1></div><div class="util-action-fold-aside"><a class="btn">Gérer</a></div></div>',
			\main\DesignUi::getActionBar('<h1>Titre</h1>', '<a class="btn">Gérer</a>', 'mt-2', fold: TRUE)
		);

		$this->assertEquals(
			'<div class="util-action util-action-fold"><div><h1>Titre</h1></div></div>',
			\main\DesignUi::getActionBar('<h1>Titre</h1>', fold: TRUE),
			'sans $end, le pli ne rend pas d\'aside vide'
		);

	}

	public function testClassGoesThroughItsOwnArgument(): void {

		try {
			\main\DesignUi::getActionBar('A', attributes: ['class' => 'mt-1']);
			$this->assertTrue(FALSE, 'class dans $attributes doit lever');
		} catch(\Exception) {
			$this->assertTrue(TRUE);
		}

	}

}
?>
