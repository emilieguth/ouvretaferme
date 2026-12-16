<?php
namespace overview;

/**
 * Le bilan en postes des modèles (BalanceSheetModelLib) : ANC 2020-04 art. 121-2 au plan agricole,
 * PCG art. 822-1 au plan général.
 *
 * - balayage : chaque compte de bilan des deux plans génériques trouve un poste par ses préfixes,
 *   sans tomber sur le « Autres » de repli ;
 * - totaux : sur le décor F5, la répartition ne crée ni ne perd un centime par rapport à getData(),
 *   actif comme passif, exercice présenté comme exercice comparé ;
 * - formes : un 129 antérieur, un 108 débiteur, une caisse créditrice et une entreprise individuelle,
 *   sur des lignes de getData() écrites à la main, ce qui ne demande aucun décor ;
 * - archive : le bilan de clôture archivé nomme le poste de chaque compte ;
 * - colonne N : comparer à N-1 ne change aucun compte détaillé de N (un 139 de N-1 s'y retranchait).
 *
 * Lancement : dev/test package=overview file=BalanceSheetModel
 */
class BalanceSheetModelTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/**
	 * Les comptes à un ou deux chiffres sont des titres du plan : getData() lit les soldes à partir de
	 * trois chiffres.
	 *
	 * Les comptes de bilan que getData() ne présente jamais sous leur numéro : amortissements et
	 * dépréciations, portés en colonne Amort. du compte qu'ils couvrent.
	 */
	const NOT_PRESENTED = ['28', '29', '39', '49', '59'];

	public function testEveryAccountOfBothPlansHasAPost(): void {

		foreach([
			\financialYear\FinancialYear::AGRICULTURAL => BalanceSheetModelLib::AGRICULTURAL,
			\financialYear\FinancialYear::GENERAL => BalanceSheetModelLib::ABRIDGED,
		] as $plan => $model) {

			$unmatched = [];

			foreach(\company\GenericAccountLib::askAll($plan) as $eGenericAccount) {

				$class = (string)$eGenericAccount['class'];

				if(mb_strlen($class) < 3 or (int)$class[0] > \account\AccountSetting::FINANCIAL_GENERAL_CLASS or in_array(mb_substr($class, 0, 2), self::NOT_PRESENTED, TRUE)) {
					continue;
				}

				// Un tiers ou un compte financier arrive d'un côté ou de l'autre selon son solde.
				$sides = match((int)$class[0]) {
					1 => [BalanceSheetModelLib::LIABILITIES],
					2, 3 => [BalanceSheetModelLib::ASSETS],
					4, 5 => [BalanceSheetModelLib::ASSETS, BalanceSheetModelLib::LIABILITIES],
				};

				// Ne passent de l'autre côté que la caisse créditrice, qui diminue les disponibilités, et
				// les comptes que le modèle y renvoie d'office.
				foreach($sides as $side) {

					$found = BalanceSheetModelLib::findPostByAccount($model, $class, $side, FALSE, 1.0);

					$isCrossing = (
						str_starts_with($class, '531') or
						array_key_exists(mb_substr($class, 0, 3), BalanceSheetModelLib::OTHER_SIDE_PREFIXES[$model][$side])
					);

					if($found === NULL or ($found[0] !== $side and $isCrossing === FALSE)) {
						$unmatched[] = $class.' ('.$side.')';
					}

				}

			}

			$this->assertEquals([], $unmatched, 'plan '.$plan.' : comptes sans poste');

		}

	}

	public function testDistributionKeepsEveryAmount(): void {

		foreach([['2025', NULL], ['2026', '2025']] as [$year, $yearComparison]) {

			$eFinancialYear = $this->financialYearByYear($year);
			$eFinancialYearComparison = ($yearComparison === NULL) ? new \financialYear\FinancialYear() : $this->financialYearByYear($yearComparison);

			[$balanceSheetData, $totals, $results] = BalanceSheetLib::getData($eFinancialYear, $eFinancialYearComparison, isDetailed: TRUE);

			$sheet = BalanceSheetModelLib::distribute(BalanceSheetModelLib::AGRICULTURAL, $eFinancialYear, $balanceSheetData, $results);

			$assets = $this->getTotal($sheet[BalanceSheetModelLib::ASSETS], 'assets');
			$liabilities = $this->getTotal($sheet[BalanceSheetModelLib::LIABILITIES], 'liabilities');

			foreach(['current', 'comparison'] as $prefix) {

				$this->assertEquals(round($totals['fixedAssets'][$prefix.'Net'] + $totals['currentAssets'][$prefix.'Net'], 2), $assets[$prefix.'Net'], $year.' : total de l\'actif ('.$prefix.')');
				$this->assertEquals(round($totals['equity'][$prefix.'Net'] + $totals['provisions'][$prefix.'Net'] + $totals['debts'][$prefix.'Net'], 2), $liabilities[$prefix.'Net'], $year.' : total du passif ('.$prefix.')');
				$this->assertEquals($assets[$prefix.'Net'], $liabilities[$prefix.'Net'], $year.' : actif égal au passif ('.$prefix.')');

			}

			foreach([BalanceSheetModelLib::ASSETS => 'assets', BalanceSheetModelLib::LIABILITIES => 'liabilities'] as $side => $totalKey) {

				$sum = 0.0;

				foreach($sheet[$side] as $row) {
					if($row['type'] === 'post') {
						$sum += $row['currentNet'];
					}
				}

				$this->assertEquals($this->getTotal($sheet[$side], $totalKey)['currentNet'], round($sum, 2), $year.' : les postes de '.$side.' somment à leur total');

			}

		}

	}

	/**
	 * La colonne N d'un bilan comparé est celle du bilan seul, compte détaillé par compte détaillé :
	 * l'amortissement d'un exercice comparé (un 139 de N-1) ne se retranche pas du compte détaillé de N.
	 */
	public function testComparisonDoesNotLeakIntoCurrentDetail(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYearComparison = $this->financialYearByYear('2025');

		// Une subvention reçue sur les deux exercices et sa quote-part virée au résultat en 2025 seulement.
		$this->insertOperations($eFinancialYear, [
			['13100000', \journal\Operation::CREDIT, 10000.00],
			['51200000', \journal\Operation::DEBIT, 10000.00],
		]);

		$this->insertOperations($eFinancialYearComparison, [
			['13100000', \journal\Operation::CREDIT, 10000.00],
			['51200000', \journal\Operation::DEBIT, 10000.00],
			['13910000', \journal\Operation::DEBIT, 2000.00],
			['51200000', \journal\Operation::CREDIT, 2000.00],
		]);

		[$balanceSheetDataAlone] = BalanceSheetLib::getData($eFinancialYear, new \financialYear\FinancialYear(), isDetailed: TRUE);
		[$balanceSheetDataCompared] = BalanceSheetLib::getData($eFinancialYear, $eFinancialYearComparison, isDetailed: TRUE);

		foreach($balanceSheetDataCompared as $category => $lines) {

			foreach($lines as $class => $line) {

				$lineAlone = $balanceSheetDataAlone[$category][$class] ?? NULL;

				$this->assertEquals(
					round($lineAlone === NULL ? 0.0 : (float)$lineAlone['currentNet'], 2),
					round((float)$line['currentNet'], 2),
					$category.' '.$class.' : la comparaison ne change pas le net de N'
				);

			}

		}

	}

	public function testAnteriorResultGoesToRetainedEarnings(): void {

		$balanceSheetData = $this->getLines([
			'equity' => [
				['101', 50000.00],
				['129', -25000.00],
			],
			'currentAssets' => [
				['512', 20000.00],
			],
		]);

		$sheet = BalanceSheetModelLib::distribute(BalanceSheetModelLib::AGRICULTURAL, $this->getFinancialYear(isIndividual: FALSE), $balanceSheetData, ['current' => -5000.00, 'comparison' => NULL]);

		$this->assertEquals(-5000.00, $this->findPost($sheet, 'result')['currentNet'], 'le résultat calculé reste au poste Résultat');
		$this->assertEquals(-20000.00, $this->findPost($sheet, 'retainedEarnings')['currentNet'], 'le 129 du journal va au report à nouveau');
		$this->assertEquals([], $sheet['anomalies']);

	}

	public function testClosedResultStaysWhole(): void {

		$balanceSheetData = $this->getLines([
			'equity' => [
				['101', 10000.00],
				['120', 3000.00],
			],
			'currentAssets' => [
				['512', 13000.00],
			],
		]);

		$sheet = BalanceSheetModelLib::distribute(BalanceSheetModelLib::AGRICULTURAL, $this->getFinancialYear(isIndividual: FALSE), $balanceSheetData, ['current' => NULL, 'comparison' => NULL]);

		$this->assertEquals(3000.00, $this->findPost($sheet, 'result')['currentNet'], 'un 12 au journal sans résultat calculé est le résultat');
		$this->assertEquals(NULL, $this->findPost($sheet, 'retainedEarnings'));

	}

	public function testOperatorDebitAndCashCredit(): void {

		$balanceSheetData = $this->getLines([
			'equity' => [
				['101', 10000.00],
				['108', -1500.00],
			],
			'currentAssets' => [
				['512', 8715.00],
			],
			'debts' => [
				['531', 215.00],
			],
		]);

		$sheet = BalanceSheetModelLib::distribute(BalanceSheetModelLib::AGRICULTURAL, $this->getFinancialYear(isIndividual: FALSE), $balanceSheetData, ['current' => NULL, 'comparison' => NULL]);

		$this->assertEquals(1500.00, $this->findPost($sheet, 'otherReceivables')['currentNet'], 'le 108 débiteur d\'une société est une créance');
		$this->assertEquals(8500.00, $this->findPost($sheet, 'cash')['currentNet'], 'la caisse créditrice diminue les disponibilités');
		$this->assertEquals(10000.00, $this->getTotal($sheet[BalanceSheetModelLib::ASSETS], 'assets')['currentNet']);
		$this->assertEquals(10000.00, $this->getTotal($sheet[BalanceSheetModelLib::LIABILITIES], 'liabilities')['currentNet']);

		$this->assertEquals([
			['type' => BalanceSheetModelLib::ANOMALY_OPERATOR_DEBIT, 'class' => '108', 'amount' => 1500.00],
			['type' => BalanceSheetModelLib::ANOMALY_CASH_CREDIT, 'class' => '531', 'amount' => 215.00],
		], $sheet['anomalies']);

	}

	/**
	 * Un emprunt débiteur est signalé, que la structure soit une société ou une entreprise individuelle,
	 * et seulement lui : un emprunt créditeur est normal, la prime de remboursement (169) est
	 * débitrice par nature.
	 */
	public function testLoanDebit(): void {

		foreach([TRUE, FALSE] as $isIndividual) {

			$balanceSheetData = $this->getLines([
				'equity' => [
					['101', 10000.00],
				],
				'debts' => [
					['164', -807.00],
					['168', 3000.00],
					['169', -200.00],
				],
				'currentAssets' => [
					['512', 11993.00],
				],
			]);

			$sheet = BalanceSheetModelLib::distribute(BalanceSheetModelLib::AGRICULTURAL, $this->getFinancialYear(isIndividual: $isIndividual), $balanceSheetData, ['current' => NULL, 'comparison' => NULL]);

			$anomalies = array_values(array_filter($sheet['anomalies'], fn($anomaly) => $anomaly['type'] === BalanceSheetModelLib::ANOMALY_LOAN_DEBIT));

			$this->assertEquals([
				['type' => BalanceSheetModelLib::ANOMALY_LOAN_DEBIT, 'class' => '164', 'amount' => 807.00],
			], $anomalies, ($isIndividual ? 'entreprise individuelle' : 'société').' : le 164 débiteur seul, ni le 168 créditeur ni le 169');

		}

	}

	public function testAccountOnBothSidesStaysOneLine(): void {

		$balanceSheetData = $this->getLines([
			'equity' => [
				['101', 1000.00],
			],
			'currentAssets' => [
				['512', 1050.00],
			],
			'debts' => [
				['531', 50.00],
			],
		]);

		$balanceSheetData['currentAssets']['531'] = ['class' => '531', 'currentBrut' => 0.0, 'currentDepreciation' => 0.0, 'currentNet' => 0.0, 'comparisonBrut' => 120.00, 'comparisonDepreciation' => 0.0, 'comparisonNet' => 120.00];

		$sheet = BalanceSheetModelLib::distribute(BalanceSheetModelLib::AGRICULTURAL, $this->getFinancialYear(isIndividual: FALSE), $balanceSheetData, ['current' => NULL, 'comparison' => NULL]);

		$accounts = array_values(array_filter($this->findPost($sheet, 'cash')['accounts'], fn($account) => $account['class'] === '531'));

		$this->assertEquals(1, count($accounts), 'la caisse débitrice en N-1 et créditrice en N tient sur une ligne');
		$this->assertEquals(-50.00, $accounts[0]['currentNet']);
		$this->assertEquals(120.00, $accounts[0]['comparisonNet']);

	}

	public function testUnpaidSecuritiesAreOtherDebtsInAbridged(): void {

		$balanceSheetData = $this->getLines([
			'equity' => [
				['101', 1000.00],
			],
			'fixedAssets' => [
				['261', 600.00],
				['269', -200.00],
			],
			'currentAssets' => [
				['512', 600.00],
			],
		]);

		$sheet = BalanceSheetModelLib::distribute(BalanceSheetModelLib::ABRIDGED, $this->getFinancialYear(isIndividual: FALSE), $balanceSheetData, ['current' => NULL, 'comparison' => NULL]);

		$this->assertEquals(600.00, $this->findPost($sheet, 'financial')['currentNet'], 'les titres restent en immobilisations financières');
		$this->assertEquals(200.00, $this->findPost($sheet, 'otherDebts')['currentNet'], 'les versements restant à effectuer sont des autres dettes (PCG art. 822-1)');
		$this->assertEquals(1200.00, $this->getTotal($sheet[BalanceSheetModelLib::ASSETS], 'assets')['currentNet']);
		$this->assertEquals(1200.00, $this->getTotal($sheet[BalanceSheetModelLib::LIABILITIES], 'liabilities')['currentNet']);

	}

	public function testPostsOutsideTitleCloseIt(): void {

		$balanceSheetData = $this->getLines([
			'equity' => [
				['101', 1700.00],
			],
			'fixedAssets' => [
				['215', 500.00],
				['231', 400.00],
			],
			'currentAssets' => [
				['411', 300.00],
				['512', 500.00],
			],
		]);

		$sheet = BalanceSheetModelLib::distribute(BalanceSheetModelLib::AGRICULTURAL, $this->getFinancialYear(isIndividual: FALSE), $balanceSheetData, ['current' => NULL, 'comparison' => NULL]);

		$titles = array_column(array_filter($sheet[BalanceSheetModelLib::ASSETS], fn($row) => $row['type'] === 'title'), 'key');

		$this->assertEquals(['tangible', 'receivables'], array_values($titles), 'les biens vivants, vides, ne coiffent pas les immobilisations en cours');
		$this->assertTrue($this->findPost($sheet, 'equipment')['hasTitle'], 'les installations sont sous leur intertitre');
		$this->assertFalse($this->findPost($sheet, 'tangibleInProgress')['hasTitle'], 'les immobilisations en cours sont hors rubrique (art. 121-2)');
		$this->assertTrue($this->findPost($sheet, 'customers')['hasTitle'], 'les clients sont sous les créances');
		$this->assertFalse($this->findPost($sheet, 'cash')['hasTitle'], 'les disponibilités sont hors rubrique (art. 121-2)');

	}

	public function testIndividualEquity(): void {

		$balanceSheetData = $this->getLines([
			'equity' => [
				['101', 30000.00],
				['108', -4000.00],
				['110', 2000.00],
				['129', -3000.00],
			],
			'debts' => [
				['167', 5000.00],
			],
			'currentAssets' => [
				['512', 30000.00],
			],
		]);

		$sheet = BalanceSheetModelLib::distribute(BalanceSheetModelLib::AGRICULTURAL, $this->getFinancialYear(isIndividual: TRUE), $balanceSheetData, ['current' => -1000.00, 'comparison' => NULL]);

		$this->assertEquals(26000.00, $this->findPost($sheet, 'capital')['currentNet'], 'le 101, le 108, le 110 et le 129 antérieur forment le capital individuel');
		$this->assertEquals(-1000.00, $this->findPost($sheet, 'result')['currentNet']);
		$this->assertEquals(NULL, $this->findPost($sheet, 'retainedEarnings'), 'une EI n\'a pas de report à nouveau');
		$this->assertEquals(NULL, $this->findPost($sheet, 'otherReceivables'), 'le 108 débiteur d\'une EI reste au capital');
		$this->assertEquals(5000.00, $this->findPost($sheet, 'otherFinancialDebts')['currentNet']);

		$this->assertEquals([
			['type' => BalanceSheetModelLib::ANOMALY_INDIVIDUAL_EQUITY, 'class' => '110', 'amount' => 2000.00],
			['type' => BalanceSheetModelLib::ANOMALY_INDIVIDUAL_EQUITY, 'class' => '129', 'amount' => -2000.00],
		], $sheet['anomalies']);

	}

	/**
	 * L'archive du bilan de clôture garde une ligne par compte, chacune avec le poste que la
	 * répartition lui donne, et sa dernière ligne porte les deux totaux du bilan en postes.
	 */
	public function testArchiveNamesThePostOfEveryAccount(): void {

		$eFinancialYear = $this->financialYearByYear('2025');

		// Archive::model()->insert() plutôt que ArchiveLib::create() : le test ne génère que le bilan
		// de clôture, les autres documents de l'archive n'ayant rien à voir avec les postes.
		$eArchive = new \financialYear\Archive([
			'reason' => \financialYear\Archive::CLOSING,
			'financialYear' => $eFinancialYear,
			'from' => $eFinancialYear['startDate'],
			'to' => $eFinancialYear['endDate'],
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		\financialYear\Archive::model()->insert($eArchive);

		$eArchiveDocument = new \financialYear\ArchiveDocument([
			'type' => \financialYear\ArchiveSetting::CLOSING,
			'archive' => $eArchive,
		]);

		\financialYear\ArchiveDocumentLib::create($eArchiveDocument);

		$lines = array_map(fn(string $line) => str_getcsv($line, ';', '"', ''), explode("\n", $eArchiveDocument['csv']));

		$this->assertEquals('Poste actif', $lines[0][0]);
		$this->assertEquals('Poste passif', $lines[0][6]);

		$sheet = BalanceSheetModelLib::getSheet($eFinancialYear, new \financialYear\FinancialYear(), \financialYear\DocumentLib::CLOSING, FALSE)['sheet'];

		$accounts = 0;

		foreach([BalanceSheetModelLib::ASSETS, BalanceSheetModelLib::LIABILITIES] as $side) {
			foreach($sheet[$side] as $row) {
				if($row['type'] === 'post') {
					$accounts += count($row['accounts']);
				}
			}
		}

		$accountLines = 0;

		foreach(array_slice($lines, 1) as $line) {

			foreach([0, 6] as $offset) {

				if($line[$offset + 1] !== '') {
					$this->assertTrue($line[$offset] !== '', 'le compte '.$line[$offset + 1].' a un poste');
					$accountLines++;
				}

			}

		}

		$this->assertEquals($accounts, $accountLines, 'une ligne par compte de la répartition');

		$last = end($lines);

		$this->assertEquals(\util\TextUi::csvNumber($this->getTotal($sheet[BalanceSheetModelLib::ASSETS], 'assets')['currentNet'], 0), $last[5]);
		$this->assertEquals($last[5], $last[11], 'actif égal au passif');

	}

	public function testClassLabelKeepsThreeDigits(): void {

		$cases = [
			'120' => '120',
			'12000000' => '120',
			'401' => '401',
			'40100000' => '401',
			'10150000' => '1015',
			'45511000' => '45511',
			'531' => '531',
		];

		foreach($cases as $class => $expected) {
			$this->assertEquals($expected, new BalanceSheetModelUi()->getClassLabel((string)$class), (string)$class);
		}

	}

	private function insertOperations(\financialYear\FinancialYear $eFinancialYear, array $lines): void {

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);
		$hash = \journal\OperationLib::generateHash();

		foreach($lines as [$accountLabel, $type, $amount]) {

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'journalCode' => $eJournalCode,
				'accountNumber' => $accountLabel,
				'accountLabel' => $accountLabel,
				'date' => $eFinancialYear['endDate'],
				'description' => 'Subvention',
				'document' => 'SUB',
				'documentDate' => $eFinancialYear['endDate'],
				'amount' => $amount,
				'type' => $type,
				'hash' => $hash,
			]);

			// Hors de build() : le décor pose des écritures sur un exercice clos, ce que la saisie refuse,
			// et seuls leurs comptes et leurs montants comptent pour le bilan. Annulées avec la transaction.
			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

	private function getFinancialYear(bool $isIndividual): \financialYear\FinancialYear {

		return new \financialYear\FinancialYear([
			'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			'legalCategory' => $isIndividual ? \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL : 5499,
		]);

	}

	private function getLines(array $categories): array {

		$balanceSheetData = array_fill_keys(BalanceSheetLib::getCategories(), []);

		foreach($categories as $category => $lines) {

			foreach($lines as [$class, $amount]) {
				$balanceSheetData[$category][$class] = ['class' => $class, 'currentBrut' => $amount, 'currentDepreciation' => 0.0, 'currentNet' => $amount, 'comparisonBrut' => 0.0, 'comparisonDepreciation' => 0.0, 'comparisonNet' => 0.0];
			}

		}

		return $balanceSheetData;

	}

	private function findPost(array $sheet, string $postKey): ?array {
		return BalanceSheetModelLib::findPost($sheet, BalanceSheetModelLib::ASSETS, $postKey) ?? BalanceSheetModelLib::findPost($sheet, BalanceSheetModelLib::LIABILITIES, $postKey);
	}

	private function getTotal(array $rows, string $totalKey): array {

		foreach($rows as $row) {

			if($row['type'] === 'total' and $row['key'] === $totalKey) {
				return $row;
			}

		}

		throw new \Exception('Total '.$totalKey.' absent');

	}

}
?>
