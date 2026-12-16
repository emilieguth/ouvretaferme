<?php
namespace financialYear;

/**
 * L'exercice qu'on propose de créer pour une date qu'aucun exercice ne couvre :
 * FinancialYearLib::getMissingNearest(), qui préremplit le panneau de création ouvert depuis la
 * liste des opérations bancaires (planche exercice-auto, validée le 14/10/2026).
 *
 * L'exercice proposé touche toujours un exercice existant, du côté de la date : avant le premier,
 * celui qui le précède ; après le dernier, celui qui le suit ; dans un trou, celui qui suit
 * l'exercice d'avant, borné à la veille de l'exercice d'après.
 *
 * Les décors se posent à des années lointaines, sous les exercices de la structure de référence,
 * et la transaction du harnais est annulée après chaque test.
 *
 * Lancement : dev/test package=financialYear file=FinancialYearMissingNearest
 */
class FinancialYearMissingNearestTest extends \account\AccountingTest {

	public function setUp(): void {

		parent::setUp();

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		\user\ConnectionLib::setOnline(new \user\User(['id' => 1]));

	}

	public function testBeforeTheFirstYear(): void {

		$eFinancialYear = $this->createYear('1950-01-01', '1950-12-31');

		$missing = FinancialYearLib::getMissingNearest('1949-06-01');

		$this->assertMissing('1949-01-01', '1949-12-31', $eFinancialYear, $missing, 'l\'année qui précède le premier exercice');
		$this->assertTrue($missing['isCreatable'], 'en comptabilité complète, elle se propose');

	}

	/** Plusieurs années manquent : la plus proche des exercices existants vient d'abord, pas celle de la date. */
	public function testSeveralYearsBeforeTheFirstYear(): void {

		$eFinancialYear = $this->createYear('1950-01-01', '1950-12-31');

		$this->assertMissing('1949-01-01', '1949-12-31', $eFinancialYear, FinancialYearLib::getMissingNearest('1945-06-01'), 'la chronologie se remplit de proche en proche');

	}

	/**
	 * Un premier exercice au livre des recettes qui ne commence pas un 1er janvier (deux cas réels) :
	 * l'année voisine finit la veille et non un 31 décembre, `endDate.civilYear` la refuserait, donc
	 * la création ne se propose pas (décidé le 14/10/2026).
	 */
	public function testBeforeAnOffCalendarFirstYear(): void {

		$eFinancialYear = $this->createYear('1950-03-01', '1951-02-28', FinancialYear::CASH_RECEIPTS);

		$missing = FinancialYearLib::getMissingNearest('1950-01-15');

		$this->assertMissing('1949-03-01', '1950-02-28', $eFinancialYear, $missing, 'l\'année voisine telle quelle, rien n\'est forcé');
		$this->assertFalse($missing['isCreatable'], 'elle ne finit pas un 31 décembre, elle ne se propose pas');

	}

	/**
	 * L'utilisateur a créé l'année civile d'avant à la main : le trou qui reste jusqu'au premier
	 * exercice décalé ne peut se combler par aucun exercice qui finisse un 31 décembre (décidé le
	 * 14/10/2026 : on cesse de proposer la création).
	 */
	public function testGapBeforeAnOffCalendarFirstYear(): void {

		$eFinancialYearBefore = $this->createYear('1949-01-01', '1949-12-31', FinancialYear::CASH_RECEIPTS);
		$this->createYear('1950-03-01', '1950-12-31', FinancialYear::CASH_RECEIPTS);

		$missing = FinancialYearLib::getMissingNearest('1950-01-15');

		$this->assertMissing('1950-01-01', '1950-02-28', $eFinancialYearBefore, $missing, 'le trou, borné à la veille de l\'exercice décalé');
		$this->assertFalse($missing['isCreatable'], 'la création ne se propose pas');

	}

	/** Au livre des recettes, une année civile se propose. */
	public function testCivilYearIsCreatable(): void {

		$this->createYear('1950-01-01', '1950-12-31', FinancialYear::CASH_RECEIPTS);

		$this->assertTrue(FinancialYearLib::getMissingNearest('1949-06-01')['isCreatable'], 'l\'année civile qui précède');

	}

	public function testAfterTheLastYear(): void {

		$eFinancialYearLast = FinancialYearLib::getLastFinancialYear();

		if($this->assertDecorPresent($eFinancialYearLast->notEmpty(), 'la structure de référence porte au moins un exercice') === FALSE) {
			return;
		}

		$dates = FinancialYearLib::getNextFinancialYearDates($eFinancialYearLast);

		$this->assertMissing($dates['startDate'], $dates['endDate'], $eFinancialYearLast, FinancialYearLib::getMissingNearest(date('Y-m-d', strtotime($eFinancialYearLast['endDate'].' +10 days'))), 'l\'exercice qui suit le dernier');

	}

	public function testInAGap(): void {

		$eFinancialYearBefore = $this->createYear('1950-01-01', '1950-12-31');
		$this->createYear('1953-01-01', '1953-12-31');

		$this->assertMissing('1951-01-01', '1951-12-31', $eFinancialYearBefore, FinancialYearLib::getMissingNearest('1952-05-01'), 'l\'exercice qui suit celui d\'avant');

	}

	/** Le trou est plus court qu'un exercice : la fin se borne à la veille de l'exercice d'après. */
	public function testInAShortGap(): void {

		$eFinancialYearBefore = $this->createYear('1950-01-01', '1950-12-31');
		$this->createYear('1951-07-01', '1952-06-30');

		$this->assertMissing('1951-01-01', '1951-06-30', $eFinancialYearBefore, FinancialYearLib::getMissingNearest('1951-03-01'), 'borné à la veille de l\'exercice d\'après');

	}

	/** Clos ou ouvert, un exercice qui contient la date la couvre. */
	public function testCoveredDate(): void {

		$this->createYear('1950-01-01', '1950-12-31');
		$this->createYear('1951-01-01', '1951-12-31', status: FinancialYear::CLOSE);

		$this->assertEquals([], FinancialYearLib::getMissingNearest('1950-06-01'), 'un exercice ouvert couvre la date');
		$this->assertEquals([], FinancialYearLib::getMissingNearest('1951-06-01'), 'un exercice clos aussi');

	}

	/** Les bornes d'un exercice lui appartiennent. */
	public function testBoundaries(): void {

		$this->createYear('1950-01-01', '1950-12-31');

		$this->assertEquals([], FinancialYearLib::getMissingNearest('1950-01-01'), 'le premier jour');
		$this->assertEquals([], FinancialYearLib::getMissingNearest('1950-12-31'), 'le dernier jour');
		$this->assertEquals('1949-01-01', FinancialYearLib::getMissingNearest('1949-12-31')['startDate'] ?? NULL, 'la veille du premier jour');

	}

	/** Le voisin rendu est l'exercice existant, dont la proposition copie les réglages sans l'écrire. */
	public function testNeighbourIsNotChanged(): void {

		$eFinancialYear = $this->createYear('1950-01-01', '1950-12-31');

		$missing = FinancialYearLib::getMissingNearest('1949-06-01');

		$this->assertEquals('1950-01-01', $missing['eFinancialYearNeighbour']['startDate'], 'le voisin garde son début');
		$this->assertEquals('1950-12-31', FinancialYearLib::getById($eFinancialYear['id'])['endDate'], 'et sa fin en base');

	}

	private function createYear(string $startDate, string $endDate, string $accountingMode = FinancialYear::ACCOUNTING, string $status = FinancialYear::OPEN): FinancialYear {

		// Décor sans build() : les exercices se posent à des dates que le formulaire refuserait (un exercice décalé au livre des recettes) et sans le plafond d'exercices ouverts, que la page seule vérifie
		$eFinancialYear = new FinancialYear([
			'startDate' => $startDate,
			'endDate' => $endDate,
			'status' => $status,
			'taxSystem' => ($accountingMode === FinancialYear::CASH_RECEIPTS) ? FinancialYear::MICRO_BA : FinancialYear::BA_REEL_SIMPLIFIE,
			'accountingMode' => $accountingMode,
			'accountingType' => FinancialYear::CASH,
			'plan' => FinancialYear::AGRICULTURAL,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC,
		]);

		FinancialYearLib::create($eFinancialYear);

		return $eFinancialYear;

	}

	private function assertMissing(string $startDate, string $endDate, FinancialYear $eFinancialYearNeighbour, array $missing, string $message): void {

		$this->assertEquals($startDate, $missing['startDate'] ?? NULL, $message.' : début');
		$this->assertEquals($endDate, $missing['endDate'] ?? NULL, $message.' : fin');
		$this->assertEquals($eFinancialYearNeighbour['id'], ($missing['eFinancialYearNeighbour'] ?? new FinancialYear())['id'] ?? NULL, $message.' : voisin');

	}

}
?>
