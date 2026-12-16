<?php
namespace selling;

/**
 * Le dernier mois qu'une recherche par date sait nommer (`SaleUi::getSearchMonths()`) est le troisième après le mois
 * courant, quel que soit le jour. Compté depuis la date du jour, `+3 months` déborde sur le mois suivant dès que ce
 * jour n'existe pas trois mois plus loin : un 29 novembre donnait mars au lieu de février, et rien ne l'a vu jusqu'à
 * d1580194f2, qui compte depuis le premier du mois.
 *
 * Les sept jours sont les fins de novembre et de janvier, où trois mois plus loin tombent un février et un avril plus
 * courts, et le dernier jour d'un février.
 *
 * Lancement : dev/test package=selling file=SaleSearchMonths
 */
class SaleSearchMonthsTest extends \Test {

	const LAST_MONTH = [
		'2026-11-28' => '2027-02',
		'2026-11-29' => '2027-02',
		'2026-11-30' => '2027-02',
		'2027-01-29' => '2027-04',
		'2027-01-30' => '2027-04',
		'2027-01-31' => '2027-04',
		'2027-02-28' => '2027-05',
	];

	public function testLastMonthIsThreeMonthsAhead(): void {

		// La méthode ne lit que la date de création, d'où part la liste : une structure montée en mémoire suffit.
		$eStructure = new \structure\Structure([
			'createdAt' => '2025-03-10 09:00:00',
		]);

		foreach(self::LAST_MONTH as $day => $lastMonth) {

			$this->setClock($day.' 12:00:00');

			[$months] = SaleUi::getSearchMonths($eStructure);

			$this->assertEquals($lastMonth, array_key_first($months), 'le '.$day.', le dernier mois proposé est '.$lastMonth);

		}

		\Clock::reset();

	}

}
?>
