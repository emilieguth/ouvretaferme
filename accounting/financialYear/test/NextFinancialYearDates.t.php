<?php
namespace financialYear;

/**
 * Les dates de l'exercice qui suit (`FinancialYearLib::getNextFinancialYearDates()`), quand la structure n'en a aucun.
 *
 * L'exercice reçu vide est, sans argument, celui que `getLastFinancialYear()` garde pour toute la requête. La page de
 * création le relit juste après comme voisin (`financialYear/page/index.p.php`, `create`) : une date écrite dedans le
 * rendait non vide sans aucun réglage, le formulaire ne recopiait rien, et `proposeTaxSystem()` levait sur la clé
 * `taxSystem` absente. Constaté en production le 2026-11-14 à la création du premier exercice d'une structure.
 *
 * Test unitaire, sans base de données : l'exercice vide se passe en argument, comme la mémoïsation le rend.
 *
 * Lancement : dev/test package=financialYear file=NextFinancialYearDates
 */
class NextFinancialYearDatesTest extends \Test {

	public function testWithoutFinancialYearTheFirstFollowsLastYear(): void {

		$this->setClock('2026-11-14 10:00:00');

		$eFinancialYear = new FinancialYear();

		$dates = FinancialYearLib::getNextFinancialYearDates($eFinancialYear);

		$this->assertEquals(['startDate' => '2026-01-01', 'endDate' => '2026-12-31'], $dates, 'le premier exercice suit l\'année dernière');
		$this->assertEquals(TRUE, $eFinancialYear->empty(), 'l\'exercice vide reçu reste vide');

	}

	public function testAfterAFinancialYearTheNextFollowsIt(): void {

		$eFinancialYear = new FinancialYear(['id' => 1, 'endDate' => '2026-06-30', 'accountingMode' => FinancialYear::ACCOUNTING]);

		$this->assertEquals(
			['startDate' => '2026-07-01', 'endDate' => '2027-06-30'],
			FinancialYearLib::getNextFinancialYearDates($eFinancialYear),
			'un exercice décalé est suivi d\'un exercice décalé'
		);

	}

}
?>
