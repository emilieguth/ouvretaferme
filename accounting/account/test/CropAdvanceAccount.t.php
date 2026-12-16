<?php
namespace account;

/**
 * Le compte « Végétaux (cycle court) » porte le numéro 713554 du règlement ANC 2020-04, et non plus
 * 713754 : dans le plan générique agricole (migration/2026-10-14-comptabilite-compte-713554.md), dans
 * les exercices existants (do218, retirée depuis au plancher de MigrateLib), et dans tout
 * exercice créé ensuite, par l'une ou l'autre voie de AccountLib::duplicateForFinancialYear().
 *
 * Lancement : dev/test package=account file=CropAdvanceAccount
 */
class CropAdvanceAccountTest extends \account\AccountingTest {

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// createdBy est un SPECIAL(user), lu sur l'utilisateur connecté quand un compte naît du plan générique
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	public function testGenericAgriculturalPlan(): void {

		$ePlan = \company\PlanLib::getLastByType(\company\Plan::AGRICULTURAL);

		$this->assertTrue(\company\GenericAccount::model()->wherePlan($ePlan)->whereClass('713554')->exists(), 'le plan générique agricole porte 713554');
		$this->assertFalse(\company\GenericAccount::model()->wherePlan($ePlan)->whereClass('713754')->exists(), 'le plan générique agricole ne porte plus 713754');

	}

	/**
	 * La base de la structure de référence est migrée au lancement du test, donc par do218 : son
	 * exercice ouvert porte le numéro corrigé.
	 */
	public function testOpenFinancialYear(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->assertEquals(\financialYear\FinancialYear::OPEN, $eFinancialYear['status'], 'l\'exercice 2026 de la structure de référence est ouvert');
		$this->assertEquals(['713554'], $this->getClasses($eFinancialYear), 'l\'exercice ouvert porte 713554 et plus 713754');

	}

	/**
	 * La voie de toutes les structures après leur premier exercice : le plan de l'exercice précédent
	 * est recopié.
	 */
	public function testDuplicateFromPreviousFinancialYear(): void {

		$eFinancialYear2027 = $this->financialYearByYear('2027');

		$this->assertEquals(['713554'], $this->getClasses($this->financialYearByYear('2026')), 'l\'exercice recopié porte 713554');

		$this->emptyPlan($eFinancialYear2027);

		AccountLib::duplicateForFinancialYear($eFinancialYear2027);

		$this->assertEquals(['713554'], $this->getClasses($eFinancialYear2027), 'l\'exercice suivant hérite de 713554');

	}

	/**
	 * La voie d'un premier exercice, ou d'un exercice qui change de plan : le plan générique est recopié.
	 */
	public function testDuplicateFromGenericPlan(): void {

		$eFinancialYear2026 = $this->financialYearByYear('2026');
		$eFinancialYear2027 = $this->financialYearByYear('2027');

		// Écrit hors du Lib : le décor veut un exercice précédent à un autre plan, ce qui fait repartir
		// la recopie du générique, et aucun écran ne change le plan d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($eFinancialYear2026, ['plan' => \financialYear\FinancialYear::GENERAL]);

		$this->emptyPlan($eFinancialYear2027);

		AccountLib::duplicateForFinancialYear($eFinancialYear2027);

		$this->assertEquals(['713554'], $this->getClasses($eFinancialYear2027), 'le plan tiré du générique porte 713554');

	}

	private function emptyPlan(\financialYear\FinancialYear $eFinancialYear): void {

		// Écrit hors du Lib : le décor veut un exercice sans plan, l'état d'un exercice qui naît, et
		// Account::acceptDelete() refuse la suppression d'un compte que le plan livre
		Account::model()
			->whereFinancialYear($eFinancialYear)
			->delete();

	}

	/** @return array les numéros 713554 et 713754 que porte le plan de l'exercice. */
	private function getClasses(\financialYear\FinancialYear $eFinancialYear): array {

		return Account::model()
			->select(['class'])
			->whereFinancialYear($eFinancialYear)
			->whereClass('IN', ['713554', '713754'])
			->sort(['class' => SORT_ASC])
			->getCollection()
			->getColumn('class');

	}

}
?>
