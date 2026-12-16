<?php
namespace financialYear;

/**
 * Le millésime d'une reprise est l'année de clôture de l'exercice (`RepriseLib::getByClosingYear()`),
 * celle que porte le nom du FEC. Les étapes retrouvaient un exercice par le 30 juin de son millésime :
 * un premier exercice du 1er juillet au 31 décembre ne le couvre pas, et l'import levait « Aucun
 * exercice ne couvre ». Constat du chantier données locales, lot 5c3, sur le cas médian de la planche.
 *
 * Les exercices sont posés dans des années que le décor F1 ne porte pas (2090 et suivantes) : le test
 * ne dépend pas des exercices de la structure, et la transaction les retire.
 *
 * Lancement : dev/test package=financialYear file=RepriseVintage
 */
class RepriseVintageTest extends \account\AccountingTest {

	/**
	 * Écriture par le modèle et non par FinancialYearLib::create() : build() vérifierait que
	 * l'exercice suit le précédent et qu'un seul est ouvert, ce que ces exercices posés en 2090 pour
	 * ne croiser aucun exercice du décor ne respectent pas, et create() écrirait en base commune
	 * (fonctionnalité, plan) pour rien.
	 */
	private function createYear(string $startDate, string $endDate): FinancialYear {

		$eFinancialYear = new FinancialYear([
			'startDate' => $startDate,
			'endDate' => $endDate,
			'status' => FinancialYear::CLOSE,
			'accountingType' => FinancialYear::ACCRUAL,
			'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
			'legalCategory' => 1000,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'associates' => 1,
		]);

		FinancialYear::model()->insert($eFinancialYear);

		return $eFinancialYear;

	}

	private function getMessage(\Closure $callback): string {

		try {
			$callback();
			return 'accepté';
		} catch(\Exception $e) {
			return $e->getMessage();
		}

	}

	public function testShortFirstYearIsFoundByItsClosing(): void {

		$eFinancialYear = $this->createYear('2091-07-01', '2091-12-31');

		$this->assertTrue(FinancialYearLib::getByDate('2091-06-30')->empty(), 'le 30 juin ne désigne pas un premier exercice du 1er juillet au 31 décembre');
		$this->assertEquals($eFinancialYear['id'], RepriseLib::getByClosingYear('2091')['id'], 'son année de clôture le désigne');
		$this->assertTrue(RepriseLib::getByClosingYear('2092')->empty(), 'un millésime sans exercice rend un exercice vide');

	}

	public function testTwoClosingsTheSameYearAreRefused(): void {

		$eFinancialYearFirst = $this->createYear('2089-04-01', '2090-03-31');
		$eFinancialYearSecond = $this->createYear('2090-04-01', '2090-12-31');

		$message = $this->getMessage(fn() => RepriseLib::getByClosingYear('2090'));

		$this->assertTrue(str_starts_with($message, 'Deux exercices se clôturent en 2090'), 'le millésime ambigu se refuse, rendu : '.$message);
		$this->assertTrue(str_contains($message, '#'.$eFinancialYearFirst['id'].' ') and str_contains($message, '#'.$eFinancialYearSecond['id'].' '), 'le refus nomme les deux exercices, rendu : '.$message);

		$this->assertEquals($eFinancialYearSecond['id'], RepriseLib::getByClosingYear('2090', '2090-12-31')['id'], 'endDate départage les deux');
		$this->assertEquals('endDate=2091-12-31 ne clôt pas le millésime 2090', $this->getMessage(fn() => RepriseLib::getByClosingYear('2090', '2091-12-31')));

	}

	public function testIdenticalYearsAreRefusedEvenWithEndDate(): void {

		$eFinancialYearFirst = $this->createYear('2094-01-01', '2094-12-31');
		$this->createYear('2094-01-01', '2094-12-31');

		$message = $this->getMessage(fn() => RepriseLib::getByClosingYear('2094', '2094-12-31'));

		$this->assertTrue(str_starts_with($message, 'Deux exercices identiques se clôturent le 2094-12-31'), 'endDate ne départage pas deux exercices identiques, rendu : '.$message);
		$this->assertTrue(str_contains($message, '#'.$eFinancialYearFirst['id'].' '), 'le refus nomme les exercices, rendu : '.$message);

	}

	public function testFecNamedAtItsExtractionFindsItsYear(): void {

		$eFinancialYear = $this->createYear('2095-01-01', '2095-12-31');

		$this->assertEquals($eFinancialYear['id'], RepriseLib::getForFec('2095', '/tmp/help-1/123456789FEC20950618.txt', NULL)['id'], 'la date d\'extraction d\'un exercice en cours n\'est pas une clôture : le millésime désigne l\'exercice');
		$this->assertEquals($eFinancialYear['id'], RepriseLib::getForFec('2095', '/tmp/help-1/123456789FEC20951231.txt', NULL)['id'], 'la date de clôture désigne l\'exercice');

	}

	public function testClosingDateFromName(): void {

		$this->assertEquals('2025-03-31', RepriseLib::getClosingDateFromName('/tmp/help-1/123456789FEC20250331.txt'));
		$this->assertEquals('2025-03-31', RepriseLib::getClosingDateFromName('123456789fec20250331.csv'), 'la casse de FEC est libre, comme pour le contrôle du nom');
		$this->assertEquals(NULL, RepriseLib::getClosingDateFromName('123456789FEC20250231.txt'), 'une date impossible ne désigne rien');
		$this->assertEquals(NULL, RepriseLib::getClosingDateFromName('grand-livre-2025.txt'), 'un nom hors norme retombe sur le millésime');

	}

	public function testYearsSkipsTheSamePeriodAndRefusesAnOverlap(): void {

		$eFinancialYear = $this->createYear('2093-04-01', '2093-12-31');

		$lines = [];
		$out = function(string $line) use(&$lines) {
			$lines[] = $line;
		};

		RepriseLib::years($this->eStructure, ['years' => '2093', 'startDate' => '2093-04-01', 'endDate' => '2093-12-31'], FALSE, $out);

		$this->assertTrue(in_array('2093  déjà présent (#'.$eFinancialYear['id'].'), ignoré', $lines, TRUE), 'la même période se saute, rendu : '.implode(' | ', $lines));

		$message = $this->getMessage(fn() => RepriseLib::years($this->eStructure, ['years' => '2093'], FALSE, $out));

		$this->assertEquals('Le millésime 2093 du 2093-01-01 au 2093-12-31 chevauche un exercice existant (#'.$eFinancialYear['id'].' du 2093-04-01 au 2093-12-31)', $message, 'une période qui en chevauche une autre se refuse au lieu de se sauter');

	}

}
?>
