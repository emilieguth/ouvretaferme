<?php
namespace pass;

/**
 * Une date d'abonnement porte son année dès qu'elle n'est pas dans l'année en cours : une livraison redatée peut
 * tomber dans l'année d'avant, et une offre à dates peut finir l'année suivante (`PassUi::getDateFormat()`).
 *
 * Lancement : dev/test package=pass file=DateYear
 */
class DateYearTest extends \Test {

	public function testDateFormat(): void {

		$this->setClock('2026-11-29 10:00:00');

		$this->assertEquals(\util\DateUi::DAY_MONTH, PassUi::getDateFormat('2026-01-01'), 'le premier jour de l\'année en cours, sans l\'année');
		$this->assertEquals(\util\DateUi::DAY_MONTH, PassUi::getDateFormat('2026-12-31'), 'le dernier jour de l\'année en cours, sans l\'année');
		$this->assertEquals(\util\DateUi::DATE, PassUi::getDateFormat('2025-12-20'), 'l\'année d\'avant, avec l\'année');
		$this->assertEquals(\util\DateUi::DATE, PassUi::getDateFormat('2027-01-05'), 'l\'année d\'après, avec l\'année');

	}

	public function testDate(): void {

		$this->setClock('2026-11-29 10:00:00');

		// Le contrat est l'année, que la fiche et le titre du panneau taisaient pour une date de l'année d'avant
		$this->assertTrue(str_contains(PassUi::getDate('2025-12-20'), '2025'), PassUi::getDate('2025-12-20'));
		$this->assertFalse(str_contains(PassUi::getDate('2026-11-20'), '2026'), PassUi::getDate('2026-11-20'));

	}

}
?>
