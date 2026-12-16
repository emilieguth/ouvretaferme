<?php
namespace main;

class DesignCalendarTest extends \Test {

	/**
	 * Le lien d'un jour est échappé : l'adresse qui charge la fiche d'une date au calendrier du producteur porte
	 * plusieurs paramètres.
	 */
	public function testDayEscapesItsLink() {

		$h = DesignUi::getCalendarSheets(DesignUi::getCalendarMonths(['2026-11-12' => TRUE], FALSE), fn(int $day, bool $held) => $held ? ['state' => 'held', 'attributes' => ['data-ajax' => '/amap/index:heldDeck?id=1&producer=2']] : NULL);

		$this->assertTrue(str_contains($h, 'data-ajax="/amap/index:heldDeck?id=1&amp;producer=2"'), 'le lien du jour n\'est pas échappé');

	}

	/**
	 * Un état que la feuille ne dessine pas, ou une clé que le jour ne connaît pas, est une erreur de l'appelant, pas
	 * un jour sans état.
	 */
	public function testDayRefusesWhatItDoesNotDraw() {

		$calendar = DesignUi::getCalendarMonths(['2026-11-12' => TRUE], FALSE);

		foreach([
			'état inconnu' => ['state' => 'late'],
			'clé inconnue' => ['state' => 'held', 'tone' => 'warning'],
			'classe passée en attribut' => ['state' => 'held', 'attributes' => ['href' => '/', 'class' => 'util-calendar-sheet-warning']],
			'anneau sur une date neutre' => ['state' => 'muted', 'selected' => TRUE],
		] as $case => $day) {

			try {
				DesignUi::getCalendarSheets($calendar, fn(int $number, bool $held) => $held ? $day : NULL);
				$this->assertTrue(FALSE, $case.' accepté');
			} catch(\Throwable) {
				$this->assertTrue(TRUE);
			}

		}

	}

	/**
	 * L'anneau du jour que la page montre se pose sur une date retenue et sur chacune de ses formes : l'onglet
	 * Distributions d'un contrat ouvre aussi une date dont le panier est absent (`out`).
	 */
	public function testHeldFormsCarryTheRing() {

		$calendar = DesignUi::getCalendarMonths(['2026-11-12' => TRUE], FALSE);

		foreach(['held', 'plain', 'out', 'postponed'] as $state) {
			$h = DesignUi::getCalendarSheets($calendar, fn(int $number, bool $held) => $held ? ['state' => $state, 'selected' => TRUE, 'attributes' => ['href' => '/']] : NULL);
			$this->assertTrue(str_contains($h, 'util-calendar-sheet-'.$state.' util-calendar-sheet-selected'), $state.' sans son anneau');
		}

	}

	/**
	 * La feuille n'arrondit que la marque d'une date retenue : une autre marque sortirait carrée, ou vide pour
	 * `plain`, dans une légende qui la dit ronde.
	 */
	public function testMarkRefusesWhatItDoesNotDraw() {

		$this->assertTrue(str_contains(DesignUi::getCalendarSheetMark('out'), 'util-calendar-sheet-held util-calendar-sheet-out'));

		foreach(['plain', 'muted', 'skipped'] as $state) {

			try {
				DesignUi::getCalendarSheetMark($state);
				$this->assertTrue(FALSE, $state.' accepté');
			} catch(\Throwable) {
				$this->assertTrue(TRUE);
			}

		}

	}

}
?>
