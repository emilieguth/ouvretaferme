<?php
namespace design;

/**
 * Une image et son texte s'écrivent par `\main\DesignUi::getVignette()` : la fonction pose `util-vignette` sur la
 * balise que nomme `$tag`, `util-vignette-truncate`, ses classes en plus et ses attributs, puis l'image et le texte
 * sans enveloppe. Un appel sans attribut rend le balisage écrit jusqu'ici à la main, à l'octet.
 *
 * Aucune écriture en base : tout se lit dans le balisage rendu.
 *
 * Lancement : dev/test package=design file=Vignette
 */
class VignetteTest extends \Test {

	public function testImageAndContent(): void {

		$this->assertEquals('<div class="util-vignette"><img src="/a.png"><b>Les Jardins du Pré</b></div>', \main\DesignUi::getVignette('div', '<img src="/a.png">', '<b>Les Jardins du Pré</b>'));
		$this->assertEquals('<span class="util-vignette"><span>Le Fournil</span></span>', \main\DesignUi::getVignette('span', '', '<span>Le Fournil</span>'), 'sans image, le texte reste seul');
		$this->assertEquals('<div class="util-vignette"><i>A</i><span>a</span><i>B</i><span>b</span></div>', \main\DesignUi::getVignette('div', '', '<i>A</i><span>a</span><i>B</i><span>b</span>'), 'plusieurs paires dans une cellule');

	}

	public function testTags(): void {

		foreach(['div', 'span', 'a', 'b', 'label', 'h2', 'h3'] as $tag) {
			$this->assertEquals('<'.$tag.' class="util-vignette">IT</'.$tag.'>', \main\DesignUi::getVignette($tag, 'I', 'T'));
		}

	}

	public function testTruncateClassAndAttributes(): void {

		$this->assertEquals('<div class="util-vignette util-vignette-truncate">IT</div>', \main\DesignUi::getVignette('div', 'I', 'T', truncate: TRUE));
		$this->assertEquals('<div class="util-vignette util-vignette-truncate mb-1">IT</div>', \main\DesignUi::getVignette('div', 'I', 'T', 'mb-1', truncate: TRUE));
		$this->assertEquals('<div class="util-vignette util-card">IT</div>', \main\DesignUi::getVignette('div', 'I', 'T', 'util-card'));
		$this->assertEquals(
			'<a class="util-vignette toolbox-composition-species-link" href="/especes?id=1&amp;page=2">IT</a>',
			\main\DesignUi::getVignette('a', 'I', 'T', 'toolbox-composition-species-link', ['href' => '/especes?id=1&page=2'])
		);
		$this->assertEquals('<label class="util-vignette" for="choix" data-ref="3">IT</label>', \main\DesignUi::getVignette('label', 'I', 'T', attributes: ['for' => 'choix', 'data-ref' => '3']));

	}

	public function testStackAndShareKeepTheirVignette(): void {

		$this->assertTrue(
			str_contains(\main\DesignUi::getStackRow('Ail', lead: '<img src="/ail.png">'), '<div class="util-vignette"><img src="/ail.png"><strong>Ail</strong></div>'),
			'getStackRow() pose sa vignette comme à la main'
		);

		$this->assertTrue(
			str_contains(\main\DesignUi::getShareRow('Ail', '12', lead: '<img src="/ail.png">'), '<div class="util-vignette"><img src="/ail.png"><div class="util-share-label">Ail</div></div>'),
			'getShareRow() pose sa vignette comme à la main'
		);

	}

	public function testTagIsKnown(): void {

		foreach(['', 'p', 'h4', 'strong'] as $tag) {
			try {
				\main\DesignUi::getVignette($tag, 'I', 'T');
				$this->assertTrue(FALSE, 'la balise '.$tag.' doit lever');
			} catch(\UnhandledMatchError) {
				$this->assertTrue(TRUE);
			}
		}

	}

	public function testClassGoesThroughItsOwnArgument(): void {

		try {
			\main\DesignUi::getVignette('div', 'I', 'T', attributes: ['class' => 'mb-1']);
			$this->assertTrue(FALSE, 'class dans $attributes doit lever');
		} catch(\Exception) {
			$this->assertTrue(TRUE);
		}

	}

}
?>
