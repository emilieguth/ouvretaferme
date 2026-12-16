<?php
namespace website;

/**
 * Chaque refus de l'adresse d'une page dit pourquoi sous le champ.
 *
 * À la création d'une page, l'adresse se déduit du titre (`WebsiteManage.updateUrlAuto()`), et un titre
 * long la faisait dépasser la borne de `url` dans `website.yml`. `build()` refusait alors par
 * `Webpage::url.check`, que `AlertUi` ne connaissait pas : le champ passait en rouge sans texte. Une
 * adresse saisie à la main avec une espace ou un accent tombait de même sur `Webpage::url.format`.
 *
 * Aucun de ces tests ne touche la base : `build()` ne fait que valider.
 *
 * Lancement : dev/test package=website file=WebpageUrl
 */
class WebpageUrlTest extends \Test {

	public function testRefusedUrlHasMessage(): void {

		[, $max] = Webpage::model()->getPropertyRange('url');

		$this->assertRefused(str_repeat('a', $max + 1), 'Webpage::url.check', 'une adresse plus longue que la borne du schéma');
		$this->assertRefused('ma page', 'Webpage::url.format', 'une adresse qui porte une espace');
		$this->assertRefused('récolte', 'Webpage::url.format', 'une adresse qui porte un accent');

	}

	public function testUrlAtBoundIsAccepted(): void {

		[, $max] = Webpage::model()->getPropertyRange('url');

		$fw = new \FailWatch();
		new Webpage()->build(['url'], ['url' => str_repeat('a', $max)]);

		$this->assertTrue($fw->ok(), 'une adresse à la borne du schéma est acceptée');

	}

	private function assertRefused(string $url, string $failName, string $case): void {

		$fw = new \FailWatch();
		new Webpage()->build(['url'], ['url' => $url]);

		$names = [];
		$namesWithMessage = [];

		foreach($fw->format() as [$name, $message]) {
			$names[] = $name;
			if($message !== NULL) {
				$namesWithMessage[] = $name;
			}
		}

		$this->assertTrue(in_array($failName, $names), $case.' est refusée par '.$failName);
		$this->assertTrue(in_array($failName, $namesWithMessage), $case.' rend un message sous le champ');

	}

}
?>
