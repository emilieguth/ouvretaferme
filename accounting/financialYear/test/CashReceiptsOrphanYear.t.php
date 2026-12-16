<?php
namespace financialYear;

/**
 * Des mouvements importés qui précèdent le premier exercice ne créent plus aucun exercice
 * (\bank\ImportLib::afterImport()), et la plage lue par CashflowLib::getImportedPeriod().
 *
 * Le cas d'origine : un relevé bancaire dont les mouvements précèdent le premier exercice (la
 * 6138, exercice 2026 au livre, mouvements de fin 2025). L'import créait jusqu'au 14/10/2026 les
 * années civiles manquantes ; il les laisse désormais à l'utilisateur, à qui la liste des opérations
 * propose de créer l'exercice qui manque (planche exercice-auto, validée le 14/10/2026).
 * Vers l'avant, createUntilDate() reste le seul à créer, éprouvé par CreateUntilDate.
 *
 * Les décors se posent à des années lointaines : la structure de référence occupe les années
 * courantes, et la transaction du harnais est annulée après chaque test.
 *
 * Lancement : dev/test package=financialYear file=CashReceiptsOrphanYear
 */
class CashReceiptsOrphanYearTest extends \account\AccountingTest {

	const LEGAL_CATEGORY_GAEC = \structure\StructureSetting::CATEGORIE_GAEC;

	public function setUp(): void {

		parent::setUp();

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		\user\ConnectionLib::setOnline(new \user\User(['id' => 1]));

	}

	/** Le cas réel : un exercice au livre, des mouvements de l'année précédente. */
	public function testDoesNotCreateTheYearBefore(): void {

		FinancialYearLib::createCashReceiptsYear($this->eStructure, self::LEGAL_CATEGORY_GAEC, '1922-06-15');

		$before = FinancialYear::model()->count();

		$this->import(['1921-11-23', '1921-12-31']);

		$this->assertEquals($before, FinancialYear::model()->count(), 'aucun exercice créé avant le premier');
		$this->assertTrue(FinancialYearLib::getByDate('1921-12-01')->empty(), 'l\'année du mouvement reste sans exercice');

	}

	/**
	 * Un premier exercice au livre des recettes posé hors de l'année civile avant que la règle ne
	 * le refuse (une structure en dev au 07/10/2026) : ni les années pleines qui le précèdent ni les mois de
	 * son année ne se créent.
	 */
	public function testDoesNotCreateBeforeAnOffCalendarFirstYear(): void {

		// Décor sans build() : endDate.civilYear refuse aujourd'hui ce premier exercice décalé au livre des recettes, que le test reprend tel que la base le porte encore
		FinancialYearLib::create(new FinancialYear([
			'startDate' => '1952-07-01',
			'endDate' => '1953-06-30',
			'status' => FinancialYear::OPEN,
			'taxSystem' => FinancialYear::MICRO_BA,
			'accountingMode' => FinancialYear::CASH_RECEIPTS,
			'accountingType' => FinancialYear::CASH,
			'plan' => FinancialYear::AGRICULTURAL,
			'legalCategory' => self::LEGAL_CATEGORY_GAEC,
		]));

		$before = FinancialYear::model()->count();

		$this->import(['1951-08-15', '1952-03-01']);

		$this->assertEquals($before, FinancialYear::model()->count(), 'aucun exercice créé avant un premier exercice décalé');

	}

	/** Dans les quatre régimes, l'import ne crée rien vers l'arrière, et sans utilisateur connecté non plus (le chemin du cron). */
	public function testCreatesNothingBackwardInAnyRegime(): void {

		$year = 1970;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$year) {

			\user\ConnectionLib::setOnline(new \user\User(['id' => 1]));

			FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'taxSystem' => ($accountingMode === FinancialYear::CASH_RECEIPTS) ? FinancialYear::MICRO_BA : FinancialYear::BA_REEL_SIMPLIFIE,
				'accountingMode' => $accountingMode,
				'accountingType' => FinancialYear::CASH,
				'plan' => FinancialYear::AGRICULTURAL,
				'legalCategory' => self::LEGAL_CATEGORY_GAEC,
			], origin: 'onboarding');

			$before = FinancialYear::model()->count();

			\user\ConnectionLib::setOnline(new \user\User());

			$this->import([($year - 1).'-06-01', ($year - 1).'-07-01']);

			$this->assertEquals($before, FinancialYear::model()->count(), 'rien n\'est créé vers l\'arrière ('.$accountingMode.', hasVat '.(int)$hasVat.')');

			// Chaque tour de matrice repart d'un terrain vierge, son exercice devant rester le premier :
			// la transaction du harnais ne s'annule qu'entre tests, pas entre tours.
			FinancialYear::model()->whereStartDate('>=', ($year - 1).'-01-01')->whereStartDate('<', ($year + 1).'-01-01')->delete();
			FinancialYearLib::deleteCache($this->eStructure);

			$year += 4;

		});

	}

	/**
	 * La plage d'un import se lit sur les mouvements réellement insérés, pas sur l'en-tête du
	 * relevé : getImportedPeriod() restreint la collection candidate aux fitid rendus par
	 * insertMultiple(), et ne rend rien quand rien n'est entré.
	 */
	public function testImportedPeriod(): void {

		$cCashflow = new \Collection([
			new \bank\Cashflow(['fitid' => 'A1', 'date' => '2025-11-23']),
			new \bank\Cashflow(['fitid' => 'A2', 'date' => '2025-12-31']),
			new \bank\Cashflow(['fitid' => 'A3', 'date' => '2026-01-15']),
		]);

		$this->assertEquals(['from' => '2025-11-23', 'to' => '2025-12-31'], \bank\CashflowLib::getImportedPeriod($cCashflow, ['A1', 'A2']), 'min/max des seuls fitid importés');
		$this->assertEquals([], \bank\CashflowLib::getImportedPeriod($cCashflow, []), 'aucun mouvement importé : pas de plage');

	}

	/**
	 * Le chemin de l'import après l'insertion des mouvements, sans compte bancaire : afterImport()
	 * ne lit le compte que pour les périodes vides et la notification, qui n'ont rien à faire ici.
	 */
	private function import(array $dates): void {

		$cCashflow = new \Collection();
		$fitids = [];

		foreach($dates as $position => $date) {
			$fitids[] = 'ORPHAN'.$position;
			$cCashflow[] = new \bank\Cashflow(['fitid' => 'ORPHAN'.$position, 'date' => $date]);
		}

		\bank\ImportLib::afterImport($this->eStructure, new \bank\BankAccount(), $cCashflow, $fitids);

		FinancialYearLib::deleteCache($this->eStructure);

	}

}
?>
