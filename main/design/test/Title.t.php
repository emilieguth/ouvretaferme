<?php
namespace design;

/**
 * Le titre d'une section et ce qui le suit sur sa rangée s'écrivent par `\main\DesignUi::getTitle()` : la fonction
 * pose `util-title`, `util-title-nowrap` sous `$nowrap`, ses classes en plus et ses attributs, met `$title` dans la
 * balise `$tag`, ou tel quel quand `$tag` vaut NULL, puis `$end` sans enveloppe. Un appel rend le balisage écrit
 * jusqu'ici à la main, à l'octet.
 *
 * Aucune écriture en base : tout se lit dans le balisage rendu.
 *
 * Lancement : dev/test package=design file=Title
 */
class TitleTest extends \Test {

	public function testTagAndEnd(): void {

		$this->assertEquals('<div class="util-title"><h2>Titre</h2></div>', \main\DesignUi::getTitle('h2', 'Titre'));
		$this->assertEquals('<div class="util-title"><h1>Titre</h1></div>', \main\DesignUi::getTitle('h1', 'Titre'));
		$this->assertEquals('<div class="util-title"><h4>Titre</h4></div>', \main\DesignUi::getTitle('h4', 'Titre'));
		$this->assertEquals('<div class="util-title"><h5>Titre</h5></div>', \main\DesignUi::getTitle('h5', 'Titre'));
		$this->assertEquals('<div class="util-title"><h6>Titre</h6></div>', \main\DesignUi::getTitle('h6', 'Titre'));
		$this->assertEquals(
			'<div class="util-title"><h3>Contrats <span class="util-counter">14</span></h3><a class="btn">Nouveau contrat</a></div>',
			\main\DesignUi::getTitle('h3', 'Contrats <span class="util-counter">14</span>', '<a class="btn">Nouveau contrat</a>')
		);

	}

	public function testTitleAlreadyRendered(): void {

		$this->assertEquals(
			'<div class="util-title mt-2"><h4 class="mb-0">Titre</h4><a class="btn">Ajouter</a></div>',
			\main\DesignUi::getTitle(NULL, '<h4 class="mb-0">Titre</h4>', '<a class="btn">Ajouter</a>', 'mt-2'),
			'sous NULL, le titre se pose tel quel en premier enfant'
		);

		$this->assertEquals('<div class="util-title"><div>Texte</div></div>', \main\DesignUi::getTitle(NULL, '<div>Texte</div>'));

	}

	public function testClassAttributesAndNowrap(): void {

		$this->assertEquals(
			'<div class="util-title mt-2 market-checkout-title" id="titre" onrender="start()"><h3>Nom</h3></div>',
			\main\DesignUi::getTitle('h3', 'Nom', class: 'mt-2 market-checkout-title', attributes: ['id' => 'titre', 'onrender' => 'start()'])
		);

		$this->assertEquals(
			'<div class="util-title util-title-nowrap market-checkout-title"><div>Nom</div><a class="btn">Encaisser</a></div>',
			\main\DesignUi::getTitle(NULL, '<div>Nom</div>', '<a class="btn">Encaisser</a>', 'market-checkout-title', nowrap: TRUE),
			'util-title-nowrap suit util-title, avant la classe de l\'écran'
		);

		$this->assertEquals(
			'<div class="util-title" data-label="l&#039;offre"><h2>Titre</h2></div>',
			\main\DesignUi::getTitle('h2', 'Titre', attributes: ['data-label' => 'l\'offre']),
			'les attributs passent par attrs(), qui encode l\'apostrophe'
		);

	}

	public function testTagIsAHeading(): void {

		foreach(['p', 'div', 'H2', 'h7', ''] as $tag) {

			try {
				\main\DesignUi::getTitle($tag, 'Titre');
				$this->assertTrue(FALSE, 'la balise « '.$tag.' » doit lever');
			} catch(\UnhandledMatchError) {
				$this->assertTrue(TRUE);
			}

		}

	}

	public function testClassGoesThroughItsOwnArgument(): void {

		try {
			\main\DesignUi::getTitle('h2', 'Titre', attributes: ['class' => 'mt-1']);
			$this->assertTrue(FALSE, 'class dans $attributes doit lever');
		} catch(\Exception) {
			$this->assertTrue(TRUE);
		}

	}

}
?>
