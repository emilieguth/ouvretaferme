<?php
namespace bank;

/**
 * Les trous entre les imports d'un compte bancaire (R-26).
 *
 * Un trou va du début de l'exercice ouvert le plus ancien à la fin du dernier import qui couvre : tout
 * jour qu'aucun import FULL, PARTIAL ou NONE n'a lu en est un, quelle que soit la source de l'import.
 * Depuis le dépôt des relevés PDF, l'écart entre deux relevés déposés à la main n'est plus un choix
 * qu'on tait : c'est le relevé qui manque, et l'écran des opérations propose de le déposer. Après le
 * dernier import, rien ne se signale (R-29) : c'est la période que la prochaine synchronisation ou le
 * prochain relevé couvrira.
 *
 * Aucune base ici : getGaps() ne lit que la collection et la date qu'on lui donne.
 *
 * Lancement : dev/test package=bank file=ImportGap
 */
class ImportGapTest extends \Test {

	private function getImport(string $startDate, string $endDate, string $status = Import::FULL, string $source = Import::ENABLE_BANKING): Import {

		return new Import([
			'startDate' => $startDate.' 00:00:00',
			'endDate' => $endDate.' 23:59:59',
			'status' => $status,
			'source' => $source,
		]);

	}

	/**
	 * L'ancienne règle taisait les trous d'un compte qui n'avait jamais connu l'import automatique. Elle
	 * tombe avec R-26 : un compte tenu par relevés est celui qui en a le plus besoin.
	 */
	public function testAGapBetweenManualStatementsIsNamed(): void {

		$cImport = new \Collection([
			$this->getImport('2026-01-01', '2026-03-01', source: Import::OFX),
			$this->getImport('2026-06-15', '2026-09-12', source: Import::PDF),
		]);

		$this->assertEquals(
			[['from' => '2026-03-02', 'to' => '2026-06-14']],
			ImportLib::getGaps($cImport),
			'entre deux relevés déposés à la main, le relevé qui manque se signale'
		);

	}

	/**
	 * Un relevé mensuel déposé du 2 au 30 puis du 1er au 27 laisse un jour que personne n'a lu : il peut
	 * porter des opérations, il se signale comme un autre.
	 */
	public function testADayBetweenTwoMonthlyStatementsIsAGap(): void {

		$cImport = new \Collection([
			$this->getImport('2026-01-02', '2026-01-31', source: Import::PDF),
			$this->getImport('2026-02-02', '2026-02-27', source: Import::PDF),
			$this->getImport('2026-06-15', '2026-09-12'),
		]);

		$this->assertEquals(
			[['from' => '2026-02-01', 'to' => '2026-02-01'], ['from' => '2026-02-28', 'to' => '2026-06-14']],
			ImportLib::getGaps($cImport),
			'le jour entre deux relevés et l\'écart avant la synchronisation se signalent tous deux'
		);

	}

	public function testTheGapStartsAtTheOldestOpenFinancialYear(): void {

		$cImport = new \Collection([
			$this->getImport('2026-03-10', '2026-04-30', source: Import::PDF),
		]);

		$this->assertEquals(
			[['from' => '2026-01-01', 'to' => '2026-03-09']],
			ImportLib::getGaps($cImport, '2026-01-01'),
			'du début de l\'exercice ouvert au premier jour importé'
		);

		$this->assertEquals([], ImportLib::getGaps($cImport, '2026-03-10'), 'un import qui commence le premier jour de l\'exercice ne laisse rien devant lui');

	}

	public function testAnImportBeforeTheFinancialYearCoversItsOverlapOnly(): void {

		$cImport = new \Collection([
			$this->getImport('2025-11-01', '2026-01-15', source: Import::OFX),
			$this->getImport('2026-02-01', '2026-02-28', source: Import::OFX),
		]);

		$this->assertEquals(
			[['from' => '2026-01-16', 'to' => '2026-01-31']],
			ImportLib::getGaps($cImport, '2026-01-01'),
			'un relevé à cheval sur l\'exercice précédent couvre le début de l\'exercice'
		);

	}

	public function testWithoutAnyCoveringImportNothingIsNamed(): void {

		$cImport = new \Collection([
			$this->getImport('2026-03-01', '2026-03-31', Import::REFUSED, Import::PDF),
			$this->getImport('2026-04-01', '2026-04-30', Import::PROCESSING, Import::PDF),
		]);

		$this->assertEquals([], ImportLib::getGaps($cImport, '2026-01-01'), 'sans import qui couvre, aucune fin de période à signaler (R-29)');

	}

	public function testARefusedOrReadingStatementFillsNothing(): void {

		$cImport = new \Collection([
			$this->getImport('2026-01-01', '2026-01-31', source: Import::PDF),
			$this->getImport('2026-02-01', '2026-02-28', Import::REFUSED, Import::PDF),
			$this->getImport('2026-03-01', '2026-03-31', Import::PROCESSING, Import::PDF),
			$this->getImport('2026-04-01', '2026-04-30', source: Import::PDF),
		]);

		$this->assertEquals(
			[['from' => '2026-02-01', 'to' => '2026-03-31']],
			ImportLib::getGaps($cImport),
			'un relevé refusé ou en lecture n\'a rien importé'
		);

	}

	public function testAGapOpenedByAnAutomaticImportIsNamed(): void {

		$cImport = new \Collection([
			$this->getImport('2026-03-01', '2026-03-31', source: Import::OFX),
			$this->getImport('2026-04-02', '2026-06-30'),
		]);

		$this->assertEquals(
			[['from' => '2026-04-01', 'to' => '2026-04-01']],
			ImportLib::getGaps($cImport),
			'le jour qui s\'intercale entre le dernier relevé et la connexion n\'a été importé par personne'
		);

	}

	public function testConsecutiveImportsLeaveNoGap(): void {

		$cImport = new \Collection([
			$this->getImport('2026-01-01', '2026-01-31'),
			$this->getImport('2026-02-01', '2026-02-28'),
		]);

		$this->assertEquals([], ImportLib::getGaps($cImport), 'un relevé qui commence le lendemain du précédent ne laisse rien');

	}

	public function testOverlappingImportsLeaveNoGap(): void {

		$cImport = new \Collection([
			$this->getImport('2026-01-01', '2026-01-10'),
			$this->getImport('2026-01-04', '2026-01-11'),
			$this->getImport('2026-01-05', '2026-01-12'),
		]);

		$this->assertEquals([], ImportLib::getGaps($cImport), 'les imports quotidiens se recouvrent de sept jours');

	}

	public function testAGapBetweenTwoImportsIsNamed(): void {

		$cImport = new \Collection([
			$this->getImport('2026-01-01', '2026-03-01'),
			$this->getImport('2026-06-15', '2026-09-12'),
		]);

		$this->assertEquals(
			[['from' => '2026-03-02', 'to' => '2026-06-14']],
			ImportLib::getGaps($cImport),
			'le trou va du lendemain du dernier jour couvert à la veille du premier jour repris'
		);

	}

	public function testASingleMissingDayIsAGap(): void {

		$cImport = new \Collection([
			$this->getImport('2026-01-01', '2026-01-31'),
			$this->getImport('2026-02-02', '2026-02-28'),
		]);

		$this->assertEquals([['from' => '2026-02-01', 'to' => '2026-02-01']], ImportLib::getGaps($cImport), 'un seul jour manquant peut porter des opérations');

	}

	public function testAnImportThatFillsTheGapRemovesIt(): void {

		$cImport = new \Collection([
			$this->getImport('2026-01-01', '2026-03-01'),
			$this->getImport('2026-06-15', '2026-09-12'),
			$this->getImport('2026-03-02', '2026-06-14'),
		]);

		$this->assertEquals([], ImportLib::getGaps($cImport), 'un relevé OFX déposé après coup comble le trou, quel que soit son ordre d\'arrivée');

	}

	public function testAnImportInErrorFillsNothing(): void {

		$cImport = new \Collection([
			$this->getImport('2026-01-01', '2026-03-01'),
			$this->getImport('2026-03-02', '2026-06-14', Import::ERROR),
			$this->getImport('2026-06-15', '2026-09-12'),
		]);

		$this->assertEquals(
			[['from' => '2026-03-02', 'to' => '2026-06-14']],
			ImportLib::getGaps($cImport),
			'un import en erreur n\'a rien lu'
		);

	}

	/**
	 * Le cas qui faisait annoncer un trou d'une journée à des comptes que le cron importait tous les
	 * matins : chaque jour sans nouveauté pose un import NONE, et le FULL suivant repart de
	 * DELAY_FROM_DATE jours avant le dernier import, quel que soit son statut.
	 */
	public function testAnImportWithoutNewOperationsStillCovers(): void {

		$cImport = new \Collection([
			$this->getImport('2026-06-10', '2026-06-18'),
			$this->getImport('2026-06-11', '2026-06-19', Import::NONE),
			$this->getImport('2026-06-20', '2026-06-24'),
		]);

		$this->assertEquals([], ImportLib::getGaps($cImport), 'la banque a répondu, les opérations étaient déjà en base');

	}

	public function testSeveralGapsAreAllNamed(): void {

		$cImport = new \Collection([
			$this->getImport('2026-01-01', '2026-01-31'),
			$this->getImport('2026-03-01', '2026-03-31'),
			$this->getImport('2026-05-01', '2026-05-31'),
		]);

		$this->assertEquals(
			[['from' => '2026-02-01', 'to' => '2026-02-28'], ['from' => '2026-04-01', 'to' => '2026-04-30']],
			ImportLib::getGaps($cImport),
			'chaque trou est nommé, dans l\'ordre des dates'
		);

	}

	public function testNothingBeforeTheFirstOrAfterTheLast(): void {

		$cImport = new \Collection([
			$this->getImport('2026-03-01', '2026-03-31'),
		]);

		$this->assertEquals([], ImportLib::getGaps($cImport), 'sans début d\'exercice, rien avant le premier import ; après le dernier, c\'est demain');
		$this->assertEquals([], ImportLib::getGaps(new \Collection()), 'sans import, rien à combler');

	}

	/** R-26, CL-78 : hors d'un exercice ouvert rien ne se rapproche, donc aucun trou, pas même entre deux imports. */
	public function testNoGapWithoutAnOpenFinancialYear(): void {

		$cImport = new \Collection([
			$this->getImport('2026-01-01', '2026-01-31'),
			$this->getImport('2026-03-01', '2026-03-31'),
		]);

		$this->assertEquals([['from' => '2026-02-01', 'to' => '2026-02-28', 'declarable' => TRUE]], ImportLib::getGapsDeclarable($cImport, new \Collection(), '2026-01-01'), 'avec un exercice ouvert, février manque');
		$this->assertEquals([], ImportLib::getGapsDeclarable($cImport, new \Collection(), NULL), 'sans exercice ouvert, il ne se signale plus');

	}


	/** CL-93 : sur une ferme de formation, la couverture commence au premier import, et un trou entre deux imports reste un trou. */
	public function testTrainingCoverageStartsAtFirstImport(): void {

		$cImport = new \Collection([
			$this->getImport('2026-02-01', '2026-02-28', status: Import::REFUSED, source: Import::PDF),
			$this->getImport('2026-08-01', '2026-08-31', source: Import::PDF),
			$this->getImport('2026-10-01', '2026-10-31', source: Import::PDF),
		]);

		$start = ImportLib::getCoverageStartFrom('2026-01-01', $cImport, TRUE);

		$this->assertEquals('2026-08-01', $start, 'le premier import qui couvre, et non le refus de février');
		$this->assertEquals([['from' => '2026-09-01', 'to' => '2026-09-30']], ImportLib::getGaps($cImport, $start), 'septembre reste un trou');

		$this->assertEquals('2026-01-01', ImportLib::getCoverageStartFrom('2026-01-01', $cImport, FALSE), 'une structure réelle part de l\'exercice');
		$this->assertEquals('2026-01-01', ImportLib::getCoverageStartFrom('2026-01-01', new \Collection(), TRUE), 'sans import, l\'exercice');
		$this->assertEquals(NULL, ImportLib::getCoverageStartFrom(NULL, $cImport, TRUE), 'sans exercice ouvert, rien');
		$this->assertEquals('2026-01-01', ImportLib::getCoverageStartFrom('2026-01-01', new \Collection([$this->getImport('2025-12-01', '2026-01-31', source: Import::PDF)]), TRUE), 'un import d\'avant l\'exercice ne recule pas le début');

	}

}
?>
