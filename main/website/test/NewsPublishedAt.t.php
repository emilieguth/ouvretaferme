<?php
namespace website;

/**
 * Chaque refus de la date de publication d'une actualité dit pourquoi sous le champ.
 *
 * La date de publication se modifie dans la feuille de modification rapide, en date et heure. `build()` refuse une date
 * vide ou illisible par `News::publishedAt.check`, que `AlertUi` ne connaissait pas : le champ passait en rouge sans
 * texte.
 *
 * Aucun de ces tests ne touche la base : `build()` ne fait que valider.
 *
 * Lancement : dev/test package=website file=NewsPublishedAt
 */
class NewsPublishedAtTest extends \Test {

	public function testRefusedDateHasMessage(): void {

		$this->assertRefused('', 'une date vide');
		$this->assertRefused('2026-13-45T10:00', 'une date qui n\'existe pas');

	}

	/**
	 * La valeur que poste le champ date et heure du navigateur.
	 */
	public function testDateAndTimeOfTheFieldIsAccepted(): void {

		$fw = new \FailWatch();
		new News()->build(['publishedAt'], ['publishedAt' => '2026-12-09T10:00']);

		$this->assertTrue($fw->ok(), 'la date et l\'heure du champ sont acceptées');

	}

	private function assertRefused(string $publishedAt, string $case): void {

		$fw = new \FailWatch();
		new News()->build(['publishedAt'], ['publishedAt' => $publishedAt]);

		$names = [];
		$namesWithMessage = [];

		foreach($fw->format() as [$name, $message]) {
			$names[] = $name;
			if($message !== NULL) {
				$namesWithMessage[] = $name;
			}
		}

		$this->assertTrue(in_array('News::publishedAt.check', $names), $case.' est refusée par News::publishedAt.check');
		$this->assertTrue(in_array('News::publishedAt.check', $namesWithMessage), $case.' rend un message sous le champ');

	}

}
?>
