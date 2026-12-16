<?php
namespace vat;

/**
 * L'exercice qui reçoit les écritures de liquidation d'une déclaration de TVA (VatLib::getFinancialYearForOperations()).
 *
 * Les écritures sont datées du jour de leur comptabilisation (VatLib::createOperations()) : l'exercice est l'exercice ouvert
 * qui contient ce jour. Une déclaration trimestrielle se clôt en cours d'exercice, et l'écran disait qu'aucun exercice ne
 * pouvait recevoir ses écritures tant qu'on cherchait un exercice commençant après la fin de sa période.
 *
 * Le choix ne lit ni la tenue ni l'assujettissement : les quatre régimes sont parcourus pour le vérifier.
 *
 * Les exercices sont posés en 2032, 2033 et 2034, que la structure de référence n'occupe pas.
 *
 * Lancement : dev/test package=vat file=OperationsFinancialYear
 */
class OperationsFinancialYearTest extends \account\AccountingTest {

	public function init(): void {

		parent::init();

		$this->eStructure = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(static::STRUCTURE)->get();

		\structure\Structure::setConnected(\structure\StructureLib::getById($this->eStructure['id']));

	}

	/** Le troisième trimestre se comptabilise en octobre, dans l'exercice civil qui court encore. */
	public function testAQuarterEndingInsideTheYearIsBookedInThatYear(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->reset();
			$this->setClock('2033-10-18 10:00:00');

			$eFinancialYear = $this->insertFinancialYear($accountingMode, 2033);

			$this->assertEquals($eFinancialYear['id'], VatLib::getFinancialYearForOperations()['id'], $label.' : le trimestre clos le 30/09 se comptabilise dans l\'exercice 2033, qui court encore');

		});

	}

	/** Une déclaration annuelle se comptabilise l'année suivante, dans l'exercice ouvert de cette année-là. */
	public function testAnAnnualDeclarationIsBookedInTheFollowingYear(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->reset();
			$this->setClock('2033-05-05 10:00:00');

			$this->insertFinancialYear($accountingMode, 2032);
			$eFinancialYearNext = $this->insertFinancialYear($accountingMode, 2033);

			$this->assertEquals($eFinancialYearNext['id'], VatLib::getFinancialYearForOperations()['id'], $label.' : l\'année 2032 déclarée en mai 2033 se comptabilise dans l\'exercice 2033');

		});

	}

	/** Sans exercice ouvert le jour de la comptabilisation, aucun ne reçoit les écritures, même un exercice plus tardif. */
	public function testNoOpenYearOnTheDayGivesNone(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->reset();
			$this->setClock('2033-10-18 10:00:00');

			$this->insertFinancialYear($accountingMode, 2034);

			$this->assertTrue(VatLib::getFinancialYearForOperations()->empty(), $label.' : l\'exercice 2034 ne contient pas le 18/10/2033, il ne reçoit pas des écritures datées de ce jour');

		});

	}

	private function reset(): void {

		// Écriture de masse hors Lib, sur les exercices que le régime précédent a posés : le rollback de la méthode rend la
		// table intacte.
		\financialYear\FinancialYear::model()
			->whereStartDate('IN', ['2032-01-01', '2033-01-01', '2034-01-01'])
			->delete();

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function insertFinancialYear(string $accountingMode, int $year): \financialYear\FinancialYear {

		$eFinancialYear = new \financialYear\FinancialYear([
			'startDate' => $year.'-01-01',
			'endDate' => $year.'-12-31',
			'status' => \financialYear\FinancialYear::OPEN,
			'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
			'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			'accountingMode' => $accountingMode,
			'accountingType' => \financialYear\FinancialYear::CASH,
			'vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE,
			'vatFrequency' => \financialYear\FinancialYear::QUARTERLY,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		]);

		// Hors build() et hors Lib : le cas veut des exercices voisins à la tenue qu'il parcourt, sans le contrôle de
		// chevauchement de `build()` ni ce que `FinancialYearLib::create()` y ajoute (fonctionnalité de la structure, plan
		// comptable), qu'il ne lit pas. La transaction de la méthode l'emporte.
		\financialYear\FinancialYear::model()->insert($eFinancialYear);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		return $eFinancialYear;

	}

}
?>
