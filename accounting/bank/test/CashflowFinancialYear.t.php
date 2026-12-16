<?php
namespace bank;

/**
 * Une opération bancaire s'écrit dans l'exercice ouvert qui contient sa date, quel que soit celui que
 * la page des opérations bancaires affiche. À l'engagement, la liste laisse ouvrir une opération hors
 * de l'exercice affiché, et le formulaire borne ses dates à l'exercice qu'il reçoit : constat de la
 * production le 02/11/2026, une opération du 08/01/2026 ouverte depuis l'exercice 2025, deux exercices
 * ouverts à l'engagement, et une date de paiement refusée car « supérieure au 2025-12-31 ».
 *
 * Les exercices se construisent en mémoire : le choix ne lit que leurs dates et leur statut.
 *
 * Lancement : dev/test package=bank file=CashflowFinancialYear
 */
class CashflowFinancialYearTest extends \Test {

	public function testTheFinancialYearOfTheDateWins(): void {

		[$eFinancialYear2025, $eFinancialYear2026, $cFinancialYear] = $this->getFinancialYears(\financialYear\FinancialYear::OPEN);

		$eCashflow = new Cashflow(['date' => '2026-01-08']);

		$this->assertEquals($eFinancialYear2026['id'], CashflowLib::getFinancialYear($eCashflow, $eFinancialYear2025, $cFinancialYear)['id'], 'l\'opération de janvier s\'écrit en 2026 depuis 2025');
		$this->assertEquals($eFinancialYear2026['id'], CashflowLib::getFinancialYear($eCashflow, $eFinancialYear2026, $cFinancialYear)['id'], 'et en 2026 depuis 2026');
		$this->assertEquals($eFinancialYear2025['id'], CashflowLib::getFinancialYear(new Cashflow(['date' => '2025-12-31']), $eFinancialYear2026, $cFinancialYear)['id'], 'celle du 31 décembre en 2025 depuis 2026');

	}

	/** Un exercice clos ne reçoit rien : l'affiché reste, et la page refuse ce qu'il ne couvre pas. */
	public function testAClosedFinancialYearLeavesTheViewedOne(): void {

		[$eFinancialYear2025, $eFinancialYear2026, $cFinancialYear] = $this->getFinancialYears(\financialYear\FinancialYear::CLOSE);

		$this->assertEquals($eFinancialYear2026['id'], CashflowLib::getFinancialYear(new Cashflow(['date' => '2025-06-30']), $eFinancialYear2026, $cFinancialYear)['id'], 'l\'exercice 2025 clos laisse l\'exercice affiché');
		$this->assertEquals($eFinancialYear2026['id'], CashflowLib::getFinancialYear(new Cashflow(['date' => '2027-01-04']), $eFinancialYear2026, $cFinancialYear)['id'], 'une date hors de tout exercice aussi');

	}

	/** Deux exercices civils à l'engagement, 2026 ouvert, 2025 au statut donné. */
	private function getFinancialYears(string $status2025): array {

		$eFinancialYear2025 = new \financialYear\FinancialYear(['id' => 1, 'startDate' => '2025-01-01', 'endDate' => '2025-12-31', 'status' => $status2025, 'accountingType' => \financialYear\FinancialYear::ACCRUAL]);
		$eFinancialYear2026 = new \financialYear\FinancialYear(['id' => 3, 'startDate' => '2026-01-01', 'endDate' => '2026-12-31', 'status' => \financialYear\FinancialYear::OPEN, 'accountingType' => \financialYear\FinancialYear::ACCRUAL]);

		return [$eFinancialYear2025, $eFinancialYear2026, new \Collection([1 => $eFinancialYear2025, 3 => $eFinancialYear2026])];

	}

}
?>
