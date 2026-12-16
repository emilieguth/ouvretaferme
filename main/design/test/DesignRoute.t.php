<?php
namespace design;

/**
 * L'adresse de la page design system, avec ou sans barre finale.
 *
 * La page déclare la route `/design/` : c'est la déclaration qui donne à `/design` la redirection vers
 * `/design/` (`Route::getCompatiblePages()`), là où une page jointe par la seule convention
 * `package/index` répond 404 sans barre finale. Le sous-domaine `design.` réécrit sa racine en
 * `/design/` (`main/conf/rewrite/dev.cfg`), qui doit continuer de tomber sur la route sans détour.
 *
 * Lancement : dev/test package=design file=DesignRoute
 */
class DesignRouteTest extends \Test {

	public function testWithoutTrailingSlash(): void {

		$pages = \Route::getCompatiblePages('design', TRUE);

		$this->assertEquals(1, count($pages), '/design trouve une route');

		$page = current($pages);

		$this->assertEquals('design/index', $page[0], '/design mène à la page design system');
		$this->assertEquals('/design/', $page[1], 'par la route déclarée avec barre finale');
		$this->assertTrue($page[3] !== NULL, '/design est redirigé vers l\'adresse avec barre finale');

	}

	public function testWithTrailingSlash(): void {

		$pages = \Route::getCompatiblePages('design/', TRUE);

		$this->assertEquals(1, count($pages), '/design/ trouve une route');

		$page = current($pages);

		$this->assertEquals('design/index', $page[0], '/design/ mène à la page design system');
		$this->assertEquals(NULL, $page[3], 'sans redirection, ce que la racine du sous-domaine demande');

	}

	/**
	 * Le sous-domaine réécrit `/web-mobile` en `/design/web-mobile`, comme `/abonnements`.
	 */
	public function testWebMobile(): void {

		$pages = \Route::getCompatiblePages('design/web-mobile', TRUE);

		$this->assertEquals(1, count($pages), '/design/web-mobile trouve une route');

		$page = current($pages);

		$this->assertEquals('design/index', $page[0], '/design/web-mobile est servie par la page design system');
		$this->assertEquals('/design/web-mobile', $page[1], 'par sa route déclarée');
		$this->assertEquals(NULL, $page[3], 'sans redirection');

		// La vue de lecture demande à chaque rendu l'adresse de la vue pour les agents : une page oubliée dans getAgentsUrl() ferait tomber la page elle-même.
		$this->assertTrue(is_string(\design\NavigationUi::getHeader(s("Web mobile"), \design\NavigationUi::WEB_MOBILE, FALSE)), 'la tête de la vue de lecture se rend');

	}

	/**
	 * Chaque page s'ouvre sous son onglet : Web mobile et Abonnements sous Ui, chaque image sous Images. Sous un autre
	 * onglet, la page serait atteinte sans que rien ne dise où elle se range, et une page sans onglet ne rendrait pas sa
	 * tête.
	 */
	public function testTabs(): void {

		$tabs = [
			'/' => '/',
			NavigationUi::WEB_MOBILE => '/',
			NavigationUi::SUBSCRIPTIONS => '/',
			NavigationUi::PLANTS => NavigationUi::PLANTS,
			NavigationUi::CATEGORIES => NavigationUi::PLANTS,
			NavigationUi::FRIENDS => NavigationUi::PLANTS,
			NavigationUi::PDF => NavigationUi::PDF,
			NavigationUi::DEV => NavigationUi::DEV,
			NavigationUi::TESTS => NavigationUi::TESTS,
		];

		// Un onglet de package fermé est sa propre page
		foreach(array_keys(DesignUi::getExtraTabs()) as $key) {
			$tabs['/?'.$key] = '/?'.$key;
		}

		foreach($tabs as $page => $tab) {
			$this->assertEquals($tab, NavigationUi::getTab($page), $page.' s\'ouvre sous son onglet');
			$this->assertTrue(is_string(NavigationUi::getHeader('Titre', $page)), $page.' rend sa tête');
		}

	}

	/**
	 * Une adresse `?section=` qui vise le tableau en cartes, citée par les skills et les écrans, est redirigée
	 * vers la page qui le montre (`index.p.php`) : sans quoi elle tomberait sur une section absente.
	 */
	public function testWebMobileSections(): void {

		$designUi = new DesignUi();

		foreach(['tableStack', 'tableDates'] as $section) {
			$this->assertEquals(NavigationUi::WEB_MOBILE, $designUi->getSectionPage($section), $section.' vit sur la page Web mobile');
		}

		$this->assertEquals('/', $designUi->getSectionPage('grids'), 'util-table reste sur la page des composants');
		$this->assertEquals('/', $designUi->getSectionPage('rulesMobile'), 'les règles mobiles restent sur la page des composants, sans copie');

	}

	/**
	 * Le sous-domaine réécrit `/abonnements` en `/design/abonnements`, que la page des composants déclare
	 * à côté de la sienne : sans cette route, l'adresse de la page des offres répondrait 404.
	 */
	public function testSubscriptions(): void {

		$pages = \Route::getCompatiblePages('design/abonnements', TRUE);

		$this->assertEquals(1, count($pages), '/design/abonnements trouve une route');

		$page = current($pages);

		$this->assertEquals('design/index', $page[0], '/design/abonnements est servie par la page design system');
		$this->assertEquals('/design/abonnements', $page[1], 'par sa route déclarée');
		$this->assertEquals(NULL, $page[3], 'sans redirection');

	}

}
?>
