<?php
namespace town;

/**
 * Les soldes que les lieux ne voient pas (`TownLib::getBalances()`) : l'à-nouveau d'une racine, ce que chaque mois écrit
 * sans passer par la trésorerie, et pour un exercice clos ce qu'écrit son dernier jour.
 *
 * La scène lit les racines de `TownSetting::BALANCES`, et chaque test pose sa propre liste, pour éprouver la lecture
 * générale sans dépendre de celle de la scène. Le décor de F1 porte déjà des écritures : chaque test compare ce qu'il
 * lit après ses pièces à ce qu'il lisait avant.
 *
 * Lancement : dev/test package=town file=Balances
 */
class BalancesTest extends \account\AccountingTest {

	private const array ROOTS = ['16', '421', '455', '3'];

	public function setUp(): void {

		parent::setUp();

		$this->setClock('2026-12-31 18:00:00');

	}

	private function eFinancialYear(): \financialYear\FinancialYear {
		return $this->financialYearByYear('2026');
	}

	/**
	 * Une copie close de l'exercice : l'élément que rend le Lib est celui de sa mémoïsation, et un exercice clos n'accepte
	 * plus d'écriture.
	 */
	private function eFinancialYearClosed(): \financialYear\FinancialYear {

		$eFinancialYear = clone $this->eFinancialYear();
		$eFinancialYear['status'] = \financialYear\FinancialYear::CLOSE;
		$eFinancialYear['closeDate'] = '2027-01-15';

		return $eFinancialYear;

	}

	private function getBalances(array $roots = self::ROOTS, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): array {

		if($eFinancialYear->empty()) {
			$eFinancialYear = $this->eFinancialYear();
		}

		return TownLib::getBalances($eFinancialYear, \overview\AnalysisLib::getPeriods($eFinancialYear), $roots);

	}

	/**
	 * Une pièce : ses lignes partagent un hash. Chaque ligne donne son compte, son sens et son montant.
	 */
	private function createPiece(string $date, array $lines): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as [$accountNumber, $type, $amount]) {

			\journal\OperationLib::createFromValues([
				'financialYear' => $this->eFinancialYear()['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'date' => $date,
				'paymentDate' => NULL,
				'description' => 'Test des soldes du bourg',
				'document' => 'Test des soldes du bourg',
				'amount' => $amount,
				'type' => $type,
				'vatRate' => 0,
			]);

		}

	}

	/**
	 * Une pièce d'à-nouveau, au premier jour de l'exercice.
	 */
	private function createOpening(array $lines): void {

		$eFinancialYear = $this->eFinancialYear();
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RETAINED);

		foreach($lines as [$accountNumber, $type, $amount]) {

			// Sans build() : `isOpening` n'est pas une propriété de saisie, aucun formulaire ne la construit. L'ouverture
			// de l'exercice écrit ses à-nouveaux ainsi (OpeningLib::getRetainedEarnings()), sur le premier jour
			\journal\OperationLib::create(new \journal\Operation([
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'thirdParty' => new \thirdParty\ThirdParty(),
				'date' => $eFinancialYear['startDate'],
				'paymentDate' => NULL,
				'description' => 'Test des soldes du bourg, à-nouveau',
				'amount' => $amount,
				'document' => 'Test des soldes du bourg',
				'documentDate' => $eFinancialYear['startDate'],
				'type' => $type,
				'financialYear' => $eFinancialYear,
				'hash' => $hash,
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN),
				'isOpening' => TRUE,
			]));

		}

	}

	/**
	 * Ce qui a changé d'une lecture à l'autre, racine par racine, au centime.
	 */
	private function difference(array $before, array $after): array {

		$difference = [];

		foreach($after as $root => $balance) {

			$difference[$root] = [
				'opening' => round($balance['opening'] - $before[$root]['opening'], 2),
				'months' => array_map(fn(float $a, float $b) => round($a - $b, 2), $balance['months'], $before[$root]['months']),
			];

			if(array_key_exists('lastDay', $balance)) {
				$difference[$root]['lastDay'] = round($balance['lastDay'] - $before[$root]['lastDay'], 2);
			}

		}

		return $difference;

	}

	public function testOpeningIsApart(): void {

		$before = $this->getBalances();

		// Le report de la banque est dans la même pièce que celui de l'emprunt et des associés : il ne fait pas de ces
		// lignes un mouvement de trésorerie
		$this->createOpening([
			['512', \journal\Operation::DEBIT, 9000.00],
			['164', \journal\Operation::CREDIT, 6000.00],
			['4551', \journal\Operation::CREDIT, 3000.00],
		]);

		$difference = $this->difference($before, $this->getBalances());

		$this->assertEquals(6000.00, $difference['16']['opening'], 'l\'à-nouveau de l\'emprunt, malgré le report de la banque dans sa pièce');
		$this->assertEquals(3000.00, $difference['455']['opening'], 'l\'à-nouveau des associés, au crédit');
		$this->assertEquals(array_fill(0, 12, 0.0), $difference['455']['months'], 'l\'à-nouveau n\'entre dans aucun mois');

	}

	public function testTreasuryPieceIsLeftToPlaces(): void {

		$before = $this->getBalances();

		$this->createPiece('2026-03-10', [['512', \journal\Operation::DEBIT, 2500.00], ['4551', \journal\Operation::CREDIT, 2500.00]]);
		$this->createPiece('2026-05-31', [['641', \journal\Operation::DEBIT, 1800.00], ['421', \journal\Operation::CREDIT, 1800.00]]);
		$this->createPiece('2026-06-30', [['4551', \journal\Operation::DEBIT, 400.00], ['758', \journal\Operation::CREDIT, 400.00]]);

		$difference = $this->difference($before, $this->getBalances());

		$this->assertEquals(0.0, $difference['455']['months'][2], 'un apport en banque est aux lieux, pas aux soldes');
		$this->assertEquals(1800.00, $difference['421']['months'][4], 'une paie due en mai, sans ligne de trésorerie');
		$this->assertEquals(-400.00, $difference['455']['months'][5], 'un associé qui doit, au débit');
		$this->assertEquals(0.0, $difference['16']['opening'] + array_sum($difference['16']['months']), 'une racine sans écriture reste à zéro');

	}

	public function testRootIsTheLongest(): void {

		// Les deux ordres de la liste : la racine retenue ne dépend pas de celle qui vient la première
		$beforeShortFirst = $this->getBalances(['4', '455']);
		$beforeLongFirst = $this->getBalances(['455', '4']);

		$this->createPiece('2026-02-14', [['4551', \journal\Operation::CREDIT, 700.00], ['401', \journal\Operation::DEBIT, 700.00]]);

		foreach([[['4', '455'], $beforeShortFirst], [['455', '4'], $beforeLongFirst]] as [$roots, $before]) {

			$difference = $this->difference($before, $this->getBalances($roots));

			$this->assertEquals(700.00, $difference['455']['months'][1], 'un compte d\'associé va au 455, pas au 4 ('.join(', ', $roots).')');
			$this->assertEquals(-700.00, $difference['4']['months'][1], 'un compte de tiers sans racine plus longue reste au 4 ('.join(', ', $roots).')');

		}

	}

	public function testNoAccountBelowTheRoot(): void {

		$this->createPiece('2026-04-01', [['4551', \journal\Operation::CREDIT, 100.00], ['4552', \journal\Operation::CREDIT, 50.00], ['641', \journal\Operation::DEBIT, 150.00]]);

		$balances = $this->getBalances();

		$this->assertEquals(self::ROOTS, array_map(strval(...), array_keys($balances)), 'une clé par racine lue, dans l\'ordre de la liste, ni compte ni libellé');
		$this->assertEquals(['opening', 'months'], array_keys($balances['455']), 'ni numéro, ni libellé, ni tiers');

	}

	public function testLastDayOfAClosedYear(): void {

		$beforeClosed = $this->getBalances(eFinancialYear: $this->eFinancialYearClosed());
		$before = $this->getBalances();

		$this->createPiece('2026-12-31', [['4551', \journal\Operation::CREDIT, 1200.00], ['6411', \journal\Operation::DEBIT, 1200.00]]);
		$this->createPiece('2026-12-31', [['31', \journal\Operation::DEBIT, 8000.00], ['6031', \journal\Operation::CREDIT, 8000.00]]);

		$differenceClosed = $this->difference($beforeClosed, $this->getBalances(eFinancialYear: $this->eFinancialYearClosed()));

		$this->assertEquals(1200.00, $differenceClosed['455']['lastDay'], 'le dernier jour d\'un exercice clos se lit à part');
		$this->assertEquals(0.0, $differenceClosed['455']['months'][11], 'et sort de décembre');
		$this->assertEquals(-8000.00, $differenceClosed['3']['lastDay'], 'le stock de la clôture');

		$difference = $this->difference($before, $this->getBalances());

		$this->assertFalse(array_key_exists('lastDay', $difference['455']), 'un exercice ouvert n\'a pas de dernier jour');
		$this->assertEquals(1200.00, $difference['455']['months'][11], 'ses lignes du 31 restent en décembre');

	}

	public function testNothingBeyondTheLastMonthShown(): void {

		$this->setClock('2026-06-15 12:00:00');

		$eFinancialYear = $this->eFinancialYear();
		$months = \overview\AnalysisLib::getPeriods($eFinancialYear);

		$this->assertEquals('2026-06', last($months), 'le décor montre six mois');

		$before = TownLib::getBalances($eFinancialYear, $months, self::ROOTS);

		$this->createPiece('2026-03-10', [['4551', \journal\Operation::CREDIT, 120.00], ['6411', \journal\Operation::DEBIT, 120.00]]);
		$this->createPiece('2026-09-10', [['4551', \journal\Operation::CREDIT, 300.00], ['6411', \journal\Operation::DEBIT, 300.00]]);

		$after = TownLib::getBalances($eFinancialYear, $months, self::ROOTS);

		$this->assertEquals(120.00, round(array_sum($after['455']['months']) - array_sum($before['455']['months']), 2), 'septembre n\'est pas encore montré, mars l\'est');

	}

	public function testPayloadCarriesBalances(): void {

		$payload = TownLib::getPayload($this->eStructure, $this->eFinancialYear());

		$this->assertEquals(TownSetting::BALANCES, array_map(strval(...), array_keys($payload['balances'])), 'la charge porte les racines de la liste');
		$this->assertEquals(5, TownSetting::PAYLOAD_VERSION, 'les soldes, une clé ajoutée, ne l\'ont pas montée : ce sont le rangement des lieux, le retrait de la désignation des fiches puis celui de leur modèle');

	}

	/**
	 * La lecture passe par l'index `["financialYear", "accountLabel"]`, bornée par les racines : sans leur condition,
	 * l'index de l'exercice seul rendrait un `ref` qui lit tout l'exercice.
	 *
	 * Un `EXPLAIN` ne vaut que sur un volume : sur les quelques lignes du décor, l'optimiseur préfère l'index de l'exercice,
	 * qui les rend toutes. Le test pose donc d'abord une année d'achats, hors des racines lues, comme en porte un exercice
	 * réel (la structure 7 lit son 2025 en `range` sur cet index, 202 lignes estimées pour 9 racines, mesuré le 22/10).
	 */
	public function testExplain(): void {

		foreach(range(1, 150) as $piece) {
			$this->createPiece('2026-'.sprintf('%02d', 1 + $piece % 12).'-10', [['601', \journal\Operation::DEBIT, 10.00], ['401', \journal\Operation::CREDIT, 10.00]]);
		}

		$eFinancialYear = $this->eFinancialYearClosed();
		$mOperation = TownLib::applyBalances(new \journal\OperationModel(), $eFinancialYear, \overview\AnalysisLib::getPeriods($eFinancialYear), self::ROOTS);

		// La requête nomme sa table `m1`, que `getSql()` renommerait `s1` par défaut
		$sql = (string)$mOperation->getSql('m');
		$rows = \journal\Operation::model()->pdo()->query('EXPLAIN '.$sql)->fetchAll(\PDO::FETCH_ASSOC);

		$this->assertEquals('range', $rows[0]['type'], 'la lecture borne l\'index par les racines : '.json_encode($rows));
		// Les index de la table se numérotent dans l'ordre de `journal.yml` : le troisième est `["financialYear", "accountLabel"]`
		$this->assertEquals('journalOperation_index_2', $rows[0]['key'], 'sur l\'exercice et le compte : '.json_encode($rows));
		$this->assertFalse(array_any($rows, fn($row) => $row['type'] === 'ALL'), 'aucune table entière : '.json_encode($rows));

	}

}
?>
