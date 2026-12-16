<?php
namespace cash;

/**
 * La clôture qu'un cahier de caisse propose s'arrête à la fin de l'exercice où commence sa période
 * ouverte.
 *
 * Signalé le 10/11/2026 sur une structure : la synthèse de l'exercice 2025 demandait de clôturer
 * ses deux cahiers au 31/12/2025, positifs à cette date, et leur bouton menait au cahier, dont la
 * carte proposait la veille du dernier brouillon, en juillet 2026. Le cahier passant en négatif en
 * 2026, la carte refusait la clôture, et le menu d'une opération clôt la veille de sa date, donc au
 * 30/12 au mieux : aucun écran ne menait au 31/12/2025.
 *
 * Seule la date se teste ici : le titre du mois et son panneau la lisent par `getClosingDate()`, le refus de la route
 * par `acceptCloseDate()`, tous deux sur `getMonthCloseDate()`, et le refus pour solde négatif ne regarde que les
 * brouillons jusqu'à elle.
 *
 * Lancement : dev/test package=cash file=ClosingFinancialYearEnd
 */
class ClosingFinancialYearEndTest extends \account\AccountingTest {

	/**
	 * Un mois fini après la fin de l'exercice : la validation proposée s'arrête à cette fin.
	 */
	public function testClosingStopsAtTheFinancialYearEnd(): void {

		$endDate = $this->getFinancialYear()['endDate'];

		$this->setClock(date('Y-m-d', strtotime($endDate.' + 60 DAY')).' 10:00:00');

		$eRegister = new Register(['closedAt' => date('Y-m-t', strtotime($endDate.' - 2 MONTH'))]);

		$closeDate = CashLib::getClosingDate($eRegister, ['month' => date('Y-m', strtotime($endDate.' + 30 DAY'))]);

		$this->assertEquals($endDate, $closeDate, 'la validation s\'arrête au dernier jour de l\'exercice');
		$this->assertTrue(CashLib::acceptCloseDate($eRegister, $endDate), 'la route accepte cette date');

	}

	/**
	 * Le contrôle du cas précédent : un mois de l'exercice se valide jusqu'à son dernier jour.
	 */
	public function testClosingInsideTheFinancialYearIsUntouched(): void {

		$endDate = $this->getFinancialYear()['endDate'];

		$this->setClock(date('Y-m-d', strtotime($endDate.' + 60 DAY')).' 10:00:00');

		$month = date('Y-m', strtotime(substr($endDate, 0, 7).'-01 - 1 MONTH'));
		$eRegister = new Register(['closedAt' => date('Y-m-t', strtotime($month.'-01 - 1 MONTH'))]);

		$this->assertEquals(date('Y-m-t', strtotime($month.'-01')), CashLib::getClosingDate($eRegister, ['month' => $month]), 'la fin du mois, dans l\'exercice');

	}

	/**
	 * Un cahier validé au dernier jour d'un exercice commence le suivant : sa validation n'est pas
	 * ramenée en arrière.
	 */
	public function testClosedOnTheLastDayStartsTheNextFinancialYear(): void {

		$endDate = $this->getFinancialYear()['endDate'];

		$this->setClock(date('Y-m-d', strtotime($endDate.' + 60 DAY')).' 10:00:00');

		$eRegister = new Register(['closedAt' => $endDate]);
		$month = date('Y-m', strtotime($endDate.' + 30 DAY'));

		$this->assertEquals(date('Y-m-t', strtotime($month.'-01')), CashLib::getClosingDate($eRegister, ['month' => $month]), 'la validation va au bout du mois, après la fin de l\'exercice déjà atteinte');

	}

	private function getFinancialYear(): \financialYear\FinancialYear {

		$eFinancialYear = \financialYear\FinancialYearLib::getByDate(\Clock::date());

		$this->assertTrue($eFinancialYear->notEmpty(), 'le décor porte un exercice à la date du jour');

		return $eFinancialYear;

	}

}
?>
