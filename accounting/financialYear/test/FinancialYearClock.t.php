<?php
namespace financialYear;

/**
 * Le passage d'année, joué à date figée sur le décor F1, qui porte deux exercices ouverts qui se
 * suivent : 2026, et 2027 créé sans à-nouveau.
 *
 * Tout ce qui dit « l'exercice du jour » lit l'heure par `\Clock`, qu'un test règle. Une lecture par
 * `date()` rendrait le jour du serveur sous l'horloge réglée, et ces cas ne prouveraient plus que le
 * jour où ils tournent : c'est ce qu'ils gardent.
 *
 * Les jours figés se lisent sur les exercices du décor, jamais en dur. Les deux exercices, eux, sont
 * nommés par leur année : le cas éprouvé est le passage de l'un à l'autre, tous deux ouverts.
 *
 * Lancement : dev/test package=financialYear file=FinancialYearClock
 */
class FinancialYearClockTest extends \account\AccountingTest {

	/** L'exercice du jour change à minuit, et il n'y en a plus au lendemain du dernier. */
	public function testCurrentOpenFinancialYearFollowsTheClock(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYearNext = $this->financialYearByYear('2027');

		$this->setClock($eFinancialYear['endDate'].' 10:00:00');

		$this->assertEquals($eFinancialYear['id'], FinancialYearLib::getCurrentOpenFinancialYear()['id'], 'au dernier jour de 2026, l\'exercice du jour est 2026');

		$this->setClock($eFinancialYearNext['startDate'].' 10:00:00');

		$this->assertEquals($eFinancialYearNext['id'], FinancialYearLib::getCurrentOpenFinancialYear()['id'], 'au premier jour de 2027, l\'exercice du jour est 2027');

		$this->setClock($this->getDayAfter(FinancialYearLib::getLastFinancialYear()['endDate']).' 10:00:00');

		$this->assertEquals(TRUE, FinancialYearLib::getCurrentOpenFinancialYear()->empty(), 'au lendemain du dernier exercice, il n\'y a plus d\'exercice du jour');

	}

	/** La clôture s'ouvre le lendemain du dernier jour de l'exercice, pas avant. */
	public function testAcceptCloseOpensTheDayAfter(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYearNext = $this->financialYearByYear('2027');

		$this->setClock($this->getDayBefore($eFinancialYear['endDate']).' 10:00:00');

		$this->assertEquals(FALSE, $eFinancialYear->acceptClose(), 'la veille du dernier jour, 2026 ne se clôt pas');

		$this->setClock($eFinancialYear['endDate'].' 10:00:00');

		$this->assertEquals(FALSE, $eFinancialYear->acceptClose(), 'le dernier jour non plus');

		$this->setClock($eFinancialYearNext['startDate'].' 10:00:00');

		$this->assertEquals(TRUE, $eFinancialYear->acceptClose(), 'le lendemain, 2026 se clôt');

		$this->setClock($this->getDayAfter($eFinancialYearNext['endDate']).' 10:00:00');

		$this->assertEquals(FALSE, $eFinancialYearNext->acceptClose(), 'sans à-nouveau, 2027 ne se clôt pas, même au lendemain de son dernier jour');

	}

	/** Un exercice n'est plus l'exercice en cours, ni une clôture simulée, dès le lendemain de sa fin. */
	public function testFinancialYearStopsBeingCurrentTheDayAfter(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->setClock($eFinancialYear['endDate'].' 10:00:00');

		$this->assertEquals([TRUE, TRUE], [$eFinancialYear->isCurrent(), $eFinancialYear->isClosingSimulation()], 'le dernier jour, 2026 est en cours et sa clôture se simule');

		$this->setClock($this->getDayAfter($eFinancialYear['endDate']).' 10:00:00');

		$this->assertEquals([FALSE, FALSE], [$eFinancialYear->isCurrent(), $eFinancialYear->isClosingSimulation()], 'le lendemain, ni l\'un ni l\'autre');

	}

	/** L'affectation du résultat est en retard six mois après la fin de l'exercice précédent, pas le jour même. */
	public function testResultAllocationIsLateAfterSixMonths(): void {

		$eFinancialYearNext = $this->financialYearByYear('2027');

		$deadline = ResultAllocationLib::getDeadline($eFinancialYearNext);

		$this->setClock($deadline.' 10:00:00');

		$this->assertEquals(FALSE, ClosingLib::isResultAllocationLate($eFinancialYearNext), 'au jour de l\'échéance, pas encore de retard');

		$this->setClock($this->getDayAfter($deadline).' 10:00:00');

		$this->assertEquals(TRUE, ClosingLib::isResultAllocationLate($eFinancialYearNext), 'le lendemain, le retard est là');

	}

	private function getDayBefore(string $date): string {
		return date('Y-m-d', strtotime($date.' - 1 day'));
	}

	private function getDayAfter(string $date): string {
		return date('Y-m-d', strtotime($date.' + 1 day'));
	}

}
?>
