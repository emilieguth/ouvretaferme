<?php
namespace main;

/**
 * Inventaire des pages du site de présentation que le code nomme en clair, par `SiteUi::getSitePage()` ou
 * `Root::getSitePageLinks()`, comparé aux pages que l'observateur connaît (SitePageTest::EXPECTED, que le code fait foi
 * de tenir). Une page inconnue lèverait une UnhandledMatchError au rendu, avec le package de la présentation.
 */
class SitePageSentinelTest extends \Test {

	public function testLiteralsKnown(): void {

		$found = 0;
		$unknown = [];

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			// Le test de la façade nomme une page inconnue pour éprouver le refus.
			if($file === 'main/main/test/SitePage.t.php') {
				continue;
			}

			preg_match_all("/(?:getSitePage\\(|getSitePageLinks\\([^,]+, )'([a-zA-Z]+)'/", file_get_contents($path), $matches);

			foreach($matches[1] as $page) {

				$found++;

				if(array_key_exists($page, SitePageTest::EXPECTED) === FALSE) {
					$unknown[] = $file.' : '.$page;
				}

			}

		}

		$this->assertEquals([], $unknown, 'page du site de présentation inconnue de main/presentation/ui/Main.o.php, à y ajouter avec son adresse et dans SitePageTest::EXPECTED : '.implode(', ', $unknown));

		// Le relevé doit trouver les liens du code, sans quoi il ne prouve rien.
		$this->assertTrue($found > 10, 'relevé : '.$found.' page(s)');

	}

}
?>
