<?php
namespace projection;

/**
 * Le réalisé de la trésorerie en face du prévu (R33, lot 3, bout 7a), sur F1 du décor (`ProjectionFixtureTest`),
 * qui ne porte aucune écriture : chaque cas pose les siennes. Aujourd'hui est le 15/10/2026, si bien que
 * janvier à septembre sont finis et octobre en cours.
 *
 * Le décor commun (`writeYear()`) a 10 000 € en banque à la clôture de 2025, reportés en à-nouveau au
 * 01/01/2026, puis une écriture par sorte de contrepartie : une vente, un achat et sa TVA, un virement vers la
 * caisse, un passage par 58, une échéance d'emprunt, un prélèvement d'associé, une immobilisation, un compte
 * d'attente et une seconde vente en septembre.
 *
 * Lancement : dev/test package=projection file=Actual
 */
class ActualTest extends ProjectionFixtureTest {

	protected function today(): void {
		$this->setClock('2026-10-15 12:00:00');
	}

	public function setUp(): void {

		parent::setUp();

		$this->today();
		$this->deleteLoans();

	}

	/**
	 * @param array<array{0: string, 1: string, 2: float, 3: array}> $lines Le compte, le sens, le montant et les
	 * colonnes en plus (lettering, letteredAt, isOpening)
	 */
	private function entry(\financialYear\FinancialYear $eFinancialYear, string $date, array $lines): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		foreach($lines as $line) {

			[$class, $type, $amount, $more] = $line;

			$eOperation = new \journal\Operation($more + [
				'financialYear' => $eFinancialYear,
				'journalCode' => $eJournalCode,
				'hash' => $hash,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => $date,
				'paymentDate' => NULL,
				'description' => 'Décor du réalisé',
				'amount' => $amount,
				'type' => $type,
			]);

			// Sans OperationLib ni build(), qui vérifieraient l'exercice ouvert, l'équilibre et les comptes : 2025
			// est clos, où le Lib refuse toute écriture, et les cas veulent des à-nouveaux et des lettres posés tels
			// qu'un import les laisse, ce qu'aucune saisie ne fait
			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

	private function debit(string $class, float $amount, array $more = []): array {
		return [$class, \journal\Operation::DEBIT, $amount, $more];
	}

	private function credit(string $class, float $amount, array $more = []): array {
		return [$class, \journal\Operation::CREDIT, $amount, $more];
	}

	private function bank(): string {
		return \account\AccountSetting::BANK_ACCOUNT_CLASS;
	}

	/** Le décor commun, jusqu'au mois `$lastMonth` inclus. */
	private function writeYear(string $lastMonth = '2026-09'): void {

		$eFinancialYear2025 = $this->financialYear2025();
		$eFinancialYear = $this->financialYearByYear('2026');

		$this->entry($eFinancialYear2025, '2025-06-01', [$this->debit($this->bank(), 10000), $this->credit('101', 10000)]);
		$this->entry($eFinancialYear, '2026-01-01', [$this->debit($this->bank(), 10000, ['isOpening' => TRUE]), $this->credit('101', 10000, ['isOpening' => TRUE])]);

		$entries = [
			'2026-01-10' => [$this->credit('706', 1200), $this->debit($this->bank(), 1200)],
			'2026-02-10' => [$this->debit('601', 100), $this->debit('44566', 20), $this->credit($this->bank(), 120)],
			'2026-03-10' => [$this->debit('531', 300), $this->credit($this->bank(), 300)],
			'2026-03-11' => [$this->debit('58', 200), $this->credit($this->bank(), 200)],
			'2026-03-12' => [$this->debit('531', 200), $this->credit('58', 200)],
			'2026-04-10' => [$this->debit('164', 900), $this->debit('661', 50), $this->credit($this->bank(), 950)],
			'2026-05-10' => [$this->debit('455', 400), $this->credit($this->bank(), 400)],
			'2026-06-10' => [$this->debit('2154', 2000), $this->debit('44562', 400), $this->credit($this->bank(), 2400)],
			'2026-06-11' => [$this->debit('471', 70), $this->credit($this->bank(), 70)],
			'2026-09-10' => [$this->credit('706', 500), $this->debit($this->bank(), 500)],
		];

		foreach($entries as $date => $lines) {

			if(substr($date, 0, 7) <= $lastMonth) {
				$this->entry($eFinancialYear, $date, $lines);
			}

		}

	}

	/** Des ventes et des achats en juin 2025, qui donnent leur prévu aux deux lignes. */
	private function writeReference(): void {
		$this->write($this->financialYear2025(), '706', \journal\Operation::CREDIT, 2400.0, '2025-06-15');
		$this->write($this->financialYear2025(), '601', \journal\Operation::DEBIT, 600.0, '2025-06-15');
	}

	/** Un rang du réalisé, NULL quand il n'y est pas. */
	private function row(Projection $eProjection, string $type, ?string $line = NULL): ?array {

		foreach($eProjection['treasury']['actual']['rows'] as $row) {

			if($row['type'] === $type and ($line === NULL or $row['eProjectionLine']['line'] === $line)) {
				return $row;
			}

		}

		return NULL;

	}

	/** Le réalisé d'un rang sur un mois, 0 quand le rang n'y est pas. */
	private function amount(Projection $eProjection, string $month, string $type, ?string $line = NULL): float {

		$row = $this->row($eProjection, $type, $line);

		return ($row === NULL) ? 0.0 : $row['months'][$month];

	}

	/** Le solde des comptes de trésorerie au dernier jour d'un mois, comme le lit le prévisionnel à une veille. */
	private function balanceAtEndOf(string $month): float {
		return SourceLib::getBalanceAtEve(SourceLib::getBalanceYears(\financialYear\FinancialYearLib::getAll(), ProjectionLib::shiftMonths($month.'-01', 1)), \overview\AnalysisLib::TREASURY_ACCOUNTS)['amount'];
	}

	/** Les cas posent leurs écritures dans les exercices 2025 et 2026 du décor. */
	private function hasFinancialYears(): bool {
		return $this->assertDecorPresent($this->findFinancialYearByYear('2025')->notEmpty() and $this->findFinancialYearByYear('2026')->notEmpty(), 'les exercices 2025 et 2026');
	}

	/**
	 * Chaque contrepartie va dans son rang, mois par mois, et le solde réel de chaque mois fini est celui des
	 * comptes de trésorerie : l'à-nouveau ne se compte pas deux fois, le virement vers la caisse et le passage
	 * par 58 ne font rien, et le compte d'attente tombe dans « Autres mouvements ».
	 */
	public function testEachCounterpartGoesToItsRow(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$this->writeYear();

		$eProjection = $this->prepare();
		$actual = $eProjection['treasury']['actual'];

		$this->assertTrue($actual !== NULL, 'des mois sont finis');
		$this->assertEquals(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09'], $actual['months'], 'janvier à septembre');
		$this->assertEquals('2026-10', $eProjection['treasury']['currentMonth'], 'octobre est en cours');
		$this->assertEquals('2026-09', $actual['lastClosed']);
		$this->assertEquals('2026-09-30', $actual['endRealDate']);

		$this->assertEquals(1200.0, $this->amount($eProjection, '2026-01', 'line', ProjectionLine::SALES), 'la vente de janvier');
		$this->assertEquals(500.0, $this->amount($eProjection, '2026-09', 'line', ProjectionLine::SALES), 'la vente de septembre');
		$this->assertEquals(100.0, $this->amount($eProjection, '2026-02', 'line', ProjectionLine::PURCHASES), 'l\'achat, hors taxes');
		$this->assertEquals(-20.0, $this->amount($eProjection, '2026-02', 'vatFlows'), 'sa TVA, dans les flux de TVA');
		$this->assertEquals(-400.0, $this->amount($eProjection, '2026-06', 'vatFlows'), 'la TVA de l\'immobilisation');
		$this->assertEquals(900.0, $this->amount($eProjection, '2026-04', 'loans'), 'le capital de l\'échéance');
		$this->assertEquals(50.0, $this->amount($eProjection, '2026-04', 'line', ProjectionLine::FINANCIAL_EXPENSES), 'sans échéancier, les intérêts restent aux charges financières');
		$this->assertEquals(400.0, $this->amount($eProjection, '2026-05', 'line', ProjectionLine::OPERATOR_DRAWINGS), 'le prélèvement d\'associé');
		$this->assertEquals(2000.0, $this->amount($eProjection, '2026-06', 'investments'), 'l\'immobilisation');
		$this->assertEquals(-70.0, $this->amount($eProjection, '2026-06', 'others'), 'le compte d\'attente');
		$this->assertEquals(0.0, $this->amount($eProjection, '2026-03', 'others'), 'la caisse et 58 ne sortent pas de la trésorerie');

		$this->assertEquals(10000.0, $actual['startByMonth']['2026-01'], 'le premier mois part du report');

		foreach($actual['months'] as $month) {

			$this->assertEquals($this->balanceAtEndOf($month), $actual['endByMonth'][$month], 'fin '.$month.', le solde des comptes de trésorerie');

			$flows = $this->amount($eProjection, $month, 'in') - $this->amount($eProjection, $month, 'out') + $this->amount($eProjection, $month, 'vatFlows') + $this->amount($eProjection, $month, 'vatPayments') + $this->amount($eProjection, $month, 'others');
			$this->assertEquals(round($actual['endByMonth'][$month] - $actual['startByMonth'][$month], 2), round($flows, 2), 'fin '.$month.', les rangs font le mouvement de la banque');

		}

		$this->assertEquals(7760.0, $actual['endReal']);

	}

	/** Avec l'échéancier au prévu, les intérêts payés avec l'échéance vont dans l'échéance, comme au prévu. */
	public function testTheInterestGoesToTheDueWithASchedule(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$this->writeYear();
		$this->createLoan();

		$eProjection = $this->prepare();

		$this->assertTrue($eProjection['loansSource'] !== NULL, 'le prévu a son échéancier');
		$this->assertEquals(950.0, $this->amount($eProjection, '2026-04', 'loans'), 'capital et intérêts dans l\'échéance');
		$this->assertEquals(0.0, $this->amount($eProjection, '2026-04', 'line', ProjectionLine::FINANCIAL_EXPENSES), 'rien aux charges financières');

	}

	/**
	 * Le mois en cours et ceux d'après sont au prévu, et le solde y repart du réel de septembre (CL-08). Le prévu
	 * garde ses clés : le recalage vit à côté.
	 */
	public function testTheRemainingMonthsStartFromTheRealBalance(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$this->writeYear();

		$eProjection = $this->prepare();
		$treasury = $eProjection['treasury'];
		$actual = $treasury['actual'];

		$running = $actual['endReal'];

		foreach(['2026-10', '2026-11', '2026-12'] as $month) {

			$this->assertEquals($running, $actual['startByMonth'][$month], $month.' repart de la fin du mois d\'avant');

			$planFlows = $treasury['endByMonth'][$month] - $treasury['startByMonth'][$month];
			$running = round($running + $planFlows, 2);

			$this->assertEquals($running, $actual['endByMonth'][$month], $month.' avec les flux prévus');

			foreach($treasury['rows'] as $rowPlan) {

				if($rowPlan['type'] === 'line' and $rowPlan['value'] !== NULL) {
					$this->assertEquals($rowPlan['months'][$month], $this->amount($eProjection, $month, 'line', $rowPlan['eProjectionLine']['line']), $month.', '.$rowPlan['eProjectionLine']['line'].' au prévu');
				}

			}

			$this->assertTrue($actual['bars']['months'][$month]['isFuture'], $month.' pâlit');

		}

		$this->assertFalse($actual['bars']['months']['2026-09']['isFuture'], 'septembre est réalisé');
		$this->assertEquals($running, $actual['end'], 'la fin de période recalée');
		$this->assertEquals(round($actual['endReal'] - $treasury['endByMonth']['2026-09'], 2), $actual['endGap'], 'l\'écart à fin septembre');

		if($actual['lowest'] !== NULL) {
			$this->assertTrue($actual['lowest']['month'] >= '2026-10', 'le plus bas se cherche à partir du mois en cours');
			$this->assertTrue($actual['lowest']['amount'] < $actual['endReal'], 'et ne se montre que sous la banque d\'aujourd\'hui');
			$this->assertTrue($actual['lowest']['month'] !== '2026-12', 'ni au dernier mois, que dit déjà la fin de période');
		}

		$this->assertFalse(array_key_exists('actual', $treasury['rows'][0]), 'le prévu ne porte rien du réalisé');

	}

	/**
	 * Le cumul de la vue annuelle, à fin septembre. Chaque rang y a son réalisé, son prévu et le prévu des mois
	 * qui restent, dont la somme est l'année. Le prévu cumulé d'un total est celui de ses lignes, si bien que
	 * l'écart du total est la somme de leurs écarts. Les écarts des totaux, de la TVA et des autres mouvements font
	 * celui de la banque. Les ventes et les achats de 2025 donnent un prévu aux deux lignes, les autres un prévu nul.
	 */
	public function testTheCumulAddsUpToTheRealBalance(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$this->writeYear();
		$this->writeReference();

		$eProjection = $this->prepare();
		$treasury = $eProjection['treasury'];
		$actual = $treasury['actual'];

		$this->assertEquals(['2026-10', '2026-11', '2026-12'], $actual['monthsPlanned']);

		$opening = $this->row($eProjection, 'opening')['cumul'];
		$closing = $this->row($eProjection, 'closing')['cumul'];

		$this->assertEquals($actual['startByMonth']['2026-01'], $opening['actual'], 'l\'ouverture réelle');
		$this->assertEquals($treasury['startByMonth']['2026-01'], $opening['plan'], 'l\'ouverture prévue');
		$this->assertEquals($actual['startByMonth']['2026-10'], $opening['remaining'], 'les mois qui restent partent de la banque de fin septembre');
		$this->assertEquals($actual['endReal'], $closing['actual'], 'la banque de fin septembre');
		$this->assertEquals($treasury['endByMonth']['2026-09'], $closing['plan'], 'le prévu de fin septembre');
		$this->assertEquals($actual['endGap'], $closing['effect'], 'l\'écart de la tête');
		$this->assertEquals($actual['end'], $closing['remaining'], 'la fin de période recalée');

		$this->assertEquals(1700.0, $this->row($eProjection, 'line', ProjectionLine::SALES)['cumul']['actual'], 'les deux ventes');

		$sales = $this->row($eProjection, 'line', ProjectionLine::SALES)['cumul'];
		$this->assertEquals(2400.0, $sales['plan'], 'les ventes de 2025, toutes en juin');
		$this->assertEquals(-700.0, $sales['effect'], 'moins que prévu');
		$this->assertFalse($sales['gap']['good'], 'une mauvaise nouvelle');

		$purchases = $this->row($eProjection, 'line', ProjectionLine::PURCHASES)['cumul'];
		$this->assertEquals(500.0, $purchases['effect'], 'un achat de 100 € contre 600 € prévus');
		$this->assertTrue($purchases['gap']['good'], 'une bonne nouvelle');

		$lines = ['in' => [], 'out' => []];
		$section = 'in';
		$effects = 0.0;

		foreach($actual['rows'] as $row) {

			$cumul = $row['cumul'];

			if(in_array($row['type'], ['opening', 'closing'])) {
				continue;
			}

			if($row['type'] === 'in' or $row['type'] === 'out') {

				$plans = array_sum(array_map(fn(array $rowLine) => $rowLine['cumul']['plan'], $lines[$row['type']]));
				$this->assertEquals(round($plans, 2), $cumul['plan'], $row['type'].', le prévu cumulé de ses lignes');

				$actuals = array_sum(array_map(fn(array $rowLine) => $rowLine['cumul']['actual'], $lines[$row['type']]));
				$this->assertEquals(round($actuals, 2), $cumul['actual'], $row['type'].', le réalisé cumulé de ses lignes');

				$lineEffects = array_sum(array_map(fn(array $rowLine) => $rowLine['cumul']['effect'], $lines[$row['type']]));
				$this->assertEquals(round($lineEffects, 2), $cumul['effect'], $row['type'].', l\'écart cumulé de ses lignes');

				$effects += $cumul['effect'];
				$section = 'out';
				continue;

			}

			$lines[$section][] = $row;

			$this->assertEquals($row['value'], round($cumul['actual'] + $cumul['remaining'], 2), $row['type'].', l\'année est le cumul et le reste');

			if(in_array($row['type'], ['vatFlows', 'vatPayments', 'others'])) {
				$effects += $cumul['effect'];
			}

		}

		$this->assertEquals(round($closing['actual'] - $closing['plan'] - ($opening['actual'] - $opening['plan']), 2), round($effects, 2), 'les écarts font celui de la banque');

	}

	/**
	 * Sans exercice clos pour référence, les lignes du prévu sont à estimer. Leur réalisé est tout entier un
	 * écart, contre un prévu qui ne les compte pas : sans quoi l'écart de « Ce qui sort » porterait les 50 € de
	 * charges financières d'avril sans qu'aucune ligne ne les montre.
	 */
	public function testAnEstimatedLineWeighsItsActual(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$this->writeYear();

		$eProjection = $this->prepare();

		$row = $this->row($eProjection, 'line', ProjectionLine::FINANCIAL_EXPENSES);
		$this->assertEquals(NULL, $row['value'], 'une ligne à estimer');
		$this->assertEquals([50.0, 0.0, NULL, -50.0], [$row['cumul']['actual'], $row['cumul']['plan'], $row['cumul']['remaining'], $row['cumul']['effect']], 'son réalisé est son écart');

		$lineEffects = 0.0;

		foreach($eProjection['treasury']['actual']['rows'] as $rowActual) {

			if($rowActual['type'] === 'out') {
				$this->assertEquals(round($lineEffects, 2), $rowActual['cumul']['effect'], 'l\'écart de ce qui sort est celui de ses lignes');
				break;
			} else if($rowActual['type'] === 'in') {
				$lineEffects = 0.0;
			} else if($rowActual['type'] !== 'opening') {
				$lineEffects += $rowActual['cumul']['effect'];
			}

		}

	}

	/**
	 * « Ce qui a le plus pesé » trie les lignes par l'effet de leur écart sur le solde, quel qu'en soit le sens :
	 * une vente bien au-dessus du prévu passe devant tout le reste. La TVA et « Autres mouvements » n'y sont pas.
	 */
	public function testTheDriversWeighBothWays(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$this->writeYear();
		$this->writeReference();
		$this->entry($this->financialYearByYear('2026'), '2026-07-10', [$this->credit('706', 90000), $this->debit($this->bank(), 90000)]);

		$eProjection = $this->prepare();
		$drivers = $eProjection['treasury']['actual']['drivers'];

		$this->assertTrue(count($drivers) <= ProjectionSetting::ACTUAL_DRIVERS, 'quatre lignes au plus');
		$this->assertEquals(ProjectionLine::SALES, $drivers[0]['eProjectionLine']['line'], 'la vente au-dessus du prévu en tête');
		$this->assertTrue($drivers[0]['cumul']['effect'] > 0 and $drivers[0]['cumul']['gap']['good'], 'un écart favorable');

		$weights = array_map(fn(array $row) => abs($row['cumul']['effect']), $drivers);
		$weightsSorted = $weights;
		rsort($weightsSorted);

		$this->assertEquals($weightsSorted, $weights, 'du plus lourd au plus léger');

		foreach($drivers as $row) {
			$this->assertTrue(in_array($row['type'], ['vatFlows', 'vatPayments', 'others']) === FALSE, $row['type'].' n\'est pas une ligne prévue');
			$this->assertTrue($row['cumul']['gap'] !== NULL and $row['cumul']['gap']['good'] !== NULL, 'une ligne sans écart ne pèse rien');
		}

		$lightest = end($weights);

		foreach($eProjection['treasury']['actual']['rows'] as $row) {

			if($row['type'] === 'line' and in_array($row, $drivers, TRUE) === FALSE) {
				$this->assertTrue(abs($row['cumul']['effect']) <= $lightest, $row['eProjectionLine']['line'].' pèse moins que la dernière retenue');
			}

		}

	}

	/**
	 * L'écart du cumul s'écrit comme la colonne Écart du Résultat : « = » sur deux montants égaux à l'euro, rien sur
	 * une ligne à zéro des deux côtés, et toujours en euros, même sur un petit écart à un gros montant. Un écart nul
	 * ne pèse pas dans « Ce qui a le plus pesé ».
	 */
	public function testANullGapWritesEqual(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$this->writeYear();
		$this->write($this->financialYear2025(), '706', \journal\Operation::CREDIT, 1000000.0, '2025-06-15');
		$this->write($this->financialYear2025(), '601', \journal\Operation::DEBIT, 100.0, '2025-06-15');
		$this->entry($this->financialYearByYear('2026'), '2026-07-10', [$this->credit('706', 1002300), $this->debit($this->bank(), 1002300)]);

		$eProjection = $this->prepare();

		$ui = new class extends TreasuryUi {
			public function variation(?array $variation): string {
				return $this->getVariation($variation);
			}
		};

		$purchases = $this->row($eProjection, 'line', ProjectionLine::PURCHASES)['cumul'];
		$this->assertEquals([100.0, 100.0], [$purchases['actual'], $purchases['plan']], 'l\'achat de février, celui de 2025');
		$this->assertEquals(['type' => 'amount', 'value' => 0.0, 'good' => NULL], $purchases['gap'], 'un écart nul à l\'euro');
		$this->assertEquals('<span class="util-variation">=</span>', $ui->variation($purchases['gap']), 'deux montants égaux écrivent « = »');

		$opening = $this->row($eProjection, 'opening')['cumul'];
		$this->assertEquals(['type' => 'amount', 'value' => 0.0, 'good' => NULL], $opening['gap'], 'le prévu part du report, comme le réalisé');

		$sales = $this->row($eProjection, 'line', ProjectionLine::SALES)['cumul'];
		$this->assertEquals([1004000.0, 1000000.0], [$sales['actual'], $sales['plan']], 'les ventes de 2026 et celle de 2025');
		$this->assertEquals(['type' => 'amount', 'value' => 4000.0, 'good' => TRUE], $sales['gap'], 'un petit écart sur un gros montant reste en euros');

		$empty = array_values(array_filter($eProjection['treasury']['actual']['rows'], fn(array $row) => round($row['cumul']['actual']) === 0.0 and round($row['cumul']['plan']) === 0.0));

		if($this->assertDecorPresent($empty !== [], 'un rang sans réalisé ni prévu, comme les versements de TVA du décor') === FALSE) {
			return;
		}

		$this->assertEquals(NULL, $empty[0]['cumul']['gap'], 'rien à comparer sur un rang à zéro des deux côtés');
		$this->assertEquals('', $ui->variation($empty[0]['cumul']['gap']), 'sa case reste vide');

		// Cinq autres lignes du décor ont un écart, plus lourd que celui de l'achat, et quatre seulement sont retenues :
		// l'achat n'y entrerait pas même sans le filtre, que getDrivers() éprouve donc sur deux rangs
		$rowNull = ['type' => 'line', 'cumul' => ['gap' => $purchases['gap'], 'effect' => 0.0]];
		$rowGap = ['type' => 'line', 'cumul' => ['gap' => $sales['gap'], 'effect' => 4000.0]];
		$this->assertEquals([$rowGap], new \ReflectionMethod(TreasuryLib::class, 'getDrivers')->invoke(NULL, [$rowNull, $rowGap]), 'une ligne égale au prévu à l\'euro ne pèse rien');

	}

	/**
	 * À l'engagement, un règlement lettré se range dans les comptes de sa facture. Ce qui ne se suit pas tombe dans
	 * « Autres mouvements » (CL-75) : un règlement non lettré, une lettre partielle, une facture de l'exercice
	 * d'avant reprise en à-nouveau. La lettre AA de 2025, d'un exercice hors de la période, n'y entre pas.
	 */
	public function testALetteredPaymentFollowsItsInvoice(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$this->writeYear();

		$this->assertTrue($this->financialYearByYear('2026')->isAccrualEnabled(), 'F1 est à l\'engagement');

		$eFinancialYear2025 = $this->financialYear2025();
		$eFinancialYear = $this->financialYearByYear('2026');

		$lettered2025 = ['lettering' => 'AA', 'letteredAt' => '2025-05-20'];
		$this->entry($eFinancialYear2025, '2025-05-01', [$this->debit('615', 999), $this->credit('401', 999, $lettered2025)]);
		$this->entry($eFinancialYear2025, '2025-05-20', [$this->debit('401', 999, $lettered2025), $this->credit($this->bank(), 999)]);
		// Le report de 2025 reste celui de l'à-nouveau de 2026
		$this->entry($eFinancialYear2025, '2025-05-21', [$this->debit($this->bank(), 999), $this->credit('101', 999)]);

		$lettered = ['lettering' => 'AA', 'letteredAt' => '2026-07-20'];
		$this->entry($eFinancialYear, '2026-07-01', [$this->debit('602', 300), $this->debit('44566', 60), $this->credit('401', 360, $lettered)]);
		$this->entry($eFinancialYear, '2026-07-20', [$this->debit('401', 360, $lettered), $this->credit($this->bank(), 360)]);

		$this->entry($eFinancialYear, '2026-08-05', [$this->debit('401', 150), $this->credit($this->bank(), 150)]);

		$partial = ['lettering' => 'ab'];
		$this->entry($eFinancialYear, '2026-08-01', [$this->debit('606', 500), $this->credit('401', 500, $partial)]);
		$this->entry($eFinancialYear, '2026-08-10', [$this->debit('401', 200, $partial), $this->credit($this->bank(), 200)]);

		$opening = ['lettering' => 'AC', 'letteredAt' => '2026-09-15'];
		$this->entry($eFinancialYear, '2026-01-01', [$this->credit('401', 250, $opening + ['isOpening' => TRUE]), $this->debit('2154', 250, ['isOpening' => TRUE])]);
		$this->entry($eFinancialYear, '2026-09-15', [$this->debit('401', 250, $opening), $this->credit($this->bank(), 250)]);

		$eProjection = $this->prepare();

		$this->assertEquals(300.0, $this->amount($eProjection, '2026-07', 'line', ProjectionLine::PURCHASES), 'le règlement lettré, aux achats de sa facture');
		$this->assertEquals(-60.0, $this->amount($eProjection, '2026-07', 'vatFlows'), 'et à sa TVA');
		$this->assertEquals(0.0, $this->amount($eProjection, '2026-07', 'line', ProjectionLine::EXTERNAL_SERVICES), 'rien de la lettre AA de 2025');
		$this->assertEquals(0.0, $this->amount($eProjection, '2026-07', 'others'), 'rien ne reste en juillet');
		$this->assertEquals(-350.0, $this->amount($eProjection, '2026-08', 'others'), 'le non lettré et la lettre partielle');
		$this->assertEquals(0.0, $this->amount($eProjection, '2026-08', 'line', ProjectionLine::PURCHASES), 'la facture d\'une lettre partielle ne se suit pas');
		$this->assertEquals(-250.0, $this->amount($eProjection, '2026-09', 'others'), 'la facture reprise en à-nouveau ne se suit pas');
		$this->assertEquals(0.0, $this->amount($eProjection, '2026-09', 'investments'), 'ni les comptes de l\'à-nouveau qui la porte');

		foreach(['2026-07', '2026-08', '2026-09'] as $month) {
			$this->assertEquals($this->balanceAtEndOf($month), $eProjection['treasury']['actual']['endByMonth'][$month], 'fin '.$month.', le solde reste celui de la banque');
		}

	}

	/**
	 * Une période à cheval sur deux exercices : la lettre AA, reprise d'un exercice à l'autre sur le même compte
	 * et le même tiers, fait deux groupes, et chaque règlement suit sa propre facture (CL-75).
	 */
	public function testALetterReusedInTheNextYearIsAnotherGroup(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$this->assertTrue($this->financialYear2025()->isAccrualEnabled(), '2025 est à l\'engagement');

		$eFinancialYear2025 = $this->financialYear2025();
		$eFinancialYear = $this->financialYearByYear('2026');

		$lettered2025 = ['lettering' => 'AA', 'letteredAt' => '2025-09-20'];
		$this->entry($eFinancialYear2025, '2025-09-01', [$this->debit('602', 300), $this->credit('401', 300, $lettered2025)]);
		$this->entry($eFinancialYear2025, '2025-09-20', [$this->debit('401', 300, $lettered2025), $this->credit($this->bank(), 300)]);

		$lettered = ['lettering' => 'AA', 'letteredAt' => '2026-03-20'];
		$this->entry($eFinancialYear, '2026-03-01', [$this->debit('615', 500), $this->credit('401', 500, $lettered)]);
		$this->entry($eFinancialYear, '2026-03-20', [$this->debit('401', 500, $lettered), $this->credit($this->bank(), 500)]);

		$eProjection = $this->prepare('2025-07-01');

		$this->assertTrue($eProjection['treasury']['actual'] !== NULL, 'juillet 2025 à mars 2026 sont finis');
		$this->assertEquals(300.0, $this->amount($eProjection, '2025-09', 'line', ProjectionLine::PURCHASES), 'le règlement de 2025, aux achats de sa facture');
		$this->assertEquals(0.0, $this->amount($eProjection, '2025-09', 'line', ProjectionLine::EXTERNAL_SERVICES), 'rien de la facture de 2026');
		$this->assertEquals(500.0, $this->amount($eProjection, '2026-03', 'line', ProjectionLine::EXTERNAL_SERVICES), 'le règlement de 2026, aux services de sa facture');
		$this->assertEquals(0.0, $this->amount($eProjection, '2026-03', 'line', ProjectionLine::PURCHASES), 'rien de la facture de 2025');

	}

	/** Un règlement d'une facture qui en porte deux tiers se partage au prorata de ce que le groupe y porte. */
	public function testASharedInvoiceIsProrated(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$this->writeYear();

		$eFinancialYear = $this->financialYearByYear('2026');

		$lettered = ['lettering' => 'AD', 'letteredAt' => '2026-07-20'];
		$this->entry($eFinancialYear, '2026-07-01', [$this->debit('602', 400), $this->debit('615', 200), $this->credit('401', 300, $lettered), $this->credit('401', 300)]);
		$this->entry($eFinancialYear, '2026-07-20', [$this->debit('401', 300, $lettered), $this->credit($this->bank(), 300)]);

		$eProjection = $this->prepare();

		$this->assertEquals(200.0, $this->amount($eProjection, '2026-07', 'line', ProjectionLine::PURCHASES), 'la moitié des achats');
		$this->assertEquals(100.0, $this->amount($eProjection, '2026-07', 'line', ProjectionLine::EXTERNAL_SERVICES), 'la moitié des services');
		$this->assertEquals(0.0, $this->amount($eProjection, '2026-07', 'others'), 'rien ne reste');

	}

	/** En trésorerie, le lettrage ne se suit pas : le règlement reste un mouvement de tiers. */
	public function testCashAccountingDoesNotFollowLettering(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$this->setFinancialYears(['accountingType' => \financialYear\FinancialYear::CASH]);
		$this->writeYear();

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->assertFalse($eFinancialYear->isAccrualEnabled(), 'l\'exercice est en trésorerie');

		$lettered = ['lettering' => 'AA', 'letteredAt' => '2026-07-20'];
		$this->entry($eFinancialYear, '2026-07-01', [$this->debit('602', 300), $this->credit('401', 300, $lettered)]);
		$this->entry($eFinancialYear, '2026-07-20', [$this->debit('401', 300, $lettered), $this->credit($this->bank(), 300)]);

		$eProjection = $this->prepare();

		$this->assertEquals(1200.0, $this->amount($eProjection, '2026-01', 'line', ProjectionLine::SALES), 'les rangs se lisent comme à l\'engagement');
		$this->assertEquals(-70.0, $this->amount($eProjection, '2026-06', 'others'));
		$this->assertEquals(0.0, $this->amount($eProjection, '2026-07', 'line', ProjectionLine::PURCHASES), 'la facture ne se suit pas');
		$this->assertEquals(-300.0, $this->amount($eProjection, '2026-07', 'others'), 'le règlement reste dans les autres mouvements');
		$this->assertEquals($this->balanceAtEndOf('2026-09'), $eProjection['treasury']['actual']['endReal'], 'le solde reste celui de la banque');

	}

	/** Un solde d'ouverture saisi qui diffère du report : le réalisé part du report, l'écart entre dans l'écart de fin (CL-76). */
	public function testAnEnteredOpeningBalanceDiffersFromTheReport(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$this->writeYear();

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::OPENING_BALANCE, 'amount' => '12000']), 'le solde d\'ouverture se saisit');

		$eProjection = $this->prepare();
		$treasury = $eProjection['treasury'];
		$actual = $treasury['actual'];

		$this->assertEquals(12000.0, $treasury['startByMonth']['2026-01'], 'le prévu part de la saisie');
		$this->assertEquals(10000.0, $actual['startByMonth']['2026-01'], 'le réalisé part du report');
		$this->assertEquals(round($actual['endReal'] - $treasury['endByMonth']['2026-09'], 2), $actual['endGap'], 'l\'écart de fin compte celui d\'ouverture');
		$flowsReal = $actual['endReal'] - $actual['startByMonth']['2026-01'];
		$flowsPlan = $treasury['endByMonth']['2026-09'] - $treasury['startByMonth']['2026-01'];

		$this->assertEquals(round($flowsReal - $flowsPlan - 2000, 2), $actual['endGap'], 'l\'écart des flux, moins les 2 000 € d\'ouverture');

	}

	/**
	 * Sans écriture dans l'exercice précédent, rien ne se reporte : le prévu et le réalisé partent tous deux des
	 * à-nouveaux en banque de l'exercice, si bien qu'aucun faux écart d'ouverture n'apparaît (R27, CL-76).
	 */
	public function testAFirstYearStartsFromItsOpeningEntries(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->entry($eFinancialYear, '2026-01-01', [$this->debit($this->bank(), 10000, ['isOpening' => TRUE]), $this->credit('101', 10000, ['isOpening' => TRUE])]);
		$this->entry($eFinancialYear, '2026-09-10', [$this->credit('706', 500), $this->debit($this->bank(), 500)]);

		$eProjection = $this->prepare();
		$actual = $eProjection['treasury']['actual'];

		$eProjectionLine = $eProjection['cProjectionLineTreasury'][ProjectionLine::OPENING_BALANCE];

		$this->assertEquals(SourceLib::OPENING_BALANCE, $eProjectionLine['chosen']['source'], 'le prévu part du solde des livres, sans saisie');
		$this->assertEquals(['amount' => 10000.0, 'date' => '2025-12-31'], array_intersect_key($eProjection['openingBalanceSource'], ['amount' => TRUE, 'date' => TRUE]), 'les à-nouveaux, à la veille');
		$this->assertEquals(10000.0, $eProjection['treasury']['startByMonth']['2026-01'], 'le prévu part des à-nouveaux');
		$this->assertEquals(10000.0, $actual['startByMonth']['2026-01'], 'le réalisé aussi');
		$this->assertEquals(10500.0, $actual['endReal']);
		$this->assertEquals(NULL, $this->row($eProjection, 'others'), 'sans montant, « Autres mouvements » ne se montre pas');

	}

	/** Sans report ni à-nouveau en banque, le réalisé part du solde saisi, le seul chiffre qu'on ait. */
	public function testWithoutBooksTheOpeningIsTheEnteredOne(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$this->entry($this->financialYearByYear('2026'), '2026-09-10', [$this->credit('706', 500), $this->debit($this->bank(), 500)]);

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::OPENING_BALANCE, 'amount' => '12000']), 'le solde d\'ouverture se saisit');

		$eProjection = $this->prepare();
		$actual = $eProjection['treasury']['actual'];

		$this->assertEquals(NULL, $eProjection['openingBalanceSource'], 'le prévu n\'a pas de report');
		$this->assertEquals(12000.0, $actual['startByMonth']['2026-01'], 'le réalisé part de la saisie');
		$this->assertEquals(12500.0, $actual['endReal']);

	}

	/** Un premier exercice ouvert en avril sur une période de janvier : aucun mois n'est réalisé, l'écran reste au prévu (CL-78). */
	public function testAFirstYearOpeningAfterThePeriodStartGivesNoActual(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$eFinancialYear2025 = $this->financialYear2025();

		// Sans FinancialYearLib ni build(), qui refuseraient de déplacer le début d'un exercice qui porte des
		// écritures : le cas veut un premier exercice qui commence après la période, dans la transaction du test
		\financialYear\FinancialYear::model()->update($eFinancialYear2025, ['startDate' => '2025-04-01']);
		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		$this->entry($eFinancialYear2025, '2025-04-01', [$this->debit($this->bank(), 10000, ['isOpening' => TRUE]), $this->credit('101', 10000, ['isOpening' => TRUE])]);
		$this->entry($eFinancialYear2025, '2025-05-10', [$this->credit('706', 1200), $this->debit($this->bank(), 1200)]);
		$this->entry($eFinancialYear2025, '2025-09-10', [$this->debit('601', 300), $this->credit($this->bank(), 300)]);

		$eProjection = $this->prepare('2025-01-01');

		$this->assertEquals(NULL, $eProjection['treasury']['actual'], 'janvier à mars ne sont couverts par aucun exercice');

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

	}

	/** Des livres arrêtés en juin laissent juillet à septembre au prévu (CL-77). */
	public function testLateBooksStopAtTheLastBankMonth(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$this->writeYear('2026-06');

		$eProjection = $this->prepare();
		$treasury = $eProjection['treasury'];
		$actual = $treasury['actual'];

		$this->assertEquals(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06'], $actual['months'], 'janvier à juin');
		$this->assertEquals('2026-06', $actual['lastClosed']);
		$this->assertEquals($this->balanceAtEndOf('2026-06'), $actual['endReal']);
		$this->assertEquals(round($actual['endReal'] + $treasury['endByMonth']['2026-07'] - $treasury['startByMonth']['2026-07'], 2), $actual['endByMonth']['2026-07'], 'juillet repart de juin avec ses flux prévus');
		$this->assertTrue($actual['bars']['months']['2026-07']['isFuture'], 'juillet pâlit');

	}

	/**
	 * Ce qui part à l'État sur les mois à venir se règle sur la TVA réellement encaissée et payée, et non sur celle
	 * que le prévu attendait. Au réel normal trimestriel, 12 000 € de ventes prévues à 20 % font 200 € de TVA par
	 * mois, que le prévu verse chaque trimestre, celui de juillet à septembre en octobre. Le réel n'a encaissé
	 * aucune TVA, et en a payé 20 € en février et 400 € en juin : le crédit de 420 €, sous le seuil de
	 * remboursement, se reporte, octobre ne verse rien, et les 600 € du dernier trimestre se règlent après la fin,
	 * nets du report.
	 */
	public function testTheVatPaymentsFollowTheActualFlows(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setFinancialYears(['vatSystem' => \financialYear\FinancialYear::REEL_NORMAL, 'vatFrequency' => \financialYear\FinancialYear::QUARTERLY]);

		$this->writeYear();

		$start = ['start' => substr(self::START, 0, 7)];

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', $start + ['line' => ProjectionLine::SALES, 'mode' => 'months', 'amount' => array_fill(1, ProjectionSetting::MONTHS, '1000'), 'comment' => '']), 'les ventes prévues, 1 000 € par mois');
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', $start + ['line' => ProjectionLine::SALES, 'vatRate' => '20']), 'à 20 %');
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', $start + ['panel' => 'credit', 'vatCredit' => Projection::REFUND]), 'un crédit remboursé dès le seuil');

		$eProjection = $this->prepare();
		$treasury = $eProjection['treasury'];
		$actual = $treasury['actual'];

		$this->assertEquals(-600.0, $treasury['vatPayments']['months']['2026-10'], 'le prévu verse le troisième trimestre en octobre');
		$this->assertEquals(0.0, $this->amount($eProjection, '2026-10', 'vatPayments'), 'le réalisé ne le verse plus');

		$this->assertEquals(NULL, $actual['vatPayments']['carried'], 'aucun crédit ne passe la fin');
		$this->assertEquals([['from' => '2026-10-01', 'to' => '2026-12-31', 'month' => '2027-01', 'amount' => -180.0, 'type' => 'due']], $actual['vatPayments']['after'], 'le dernier trimestre se règle en janvier, net des 420 € reportés');
		$this->assertEquals([['from' => '2026-10-01', 'to' => '2026-12-31', 'month' => '2027-01', 'amount' => -600.0, 'type' => 'due']], $treasury['vatPayments']['after'], 'le prévu ne change pas');

		$plan = 0.0;

		foreach(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09'] as $month) {
			$plan += $treasury['vatPayments']['months'][$month];
		}

		$this->assertEquals(round($plan, 2), $this->row($eProjection, 'vatPayments')['cumul']['plan'], 'le cumul compare au prévu d\'origine');

		$running = $actual['endReal'];

		foreach(['2026-10', '2026-11', '2026-12'] as $month) {
			$running = round($running + $treasury['endByMonth'][$month] - $treasury['startByMonth'][$month] - $treasury['vatPayments']['months'][$month] + $actual['vatPayments']['months'][$month], 2);
		}

		$this->assertEquals($running, $actual['end'], 'la fin de période recalée ne verse plus le troisième trimestre');

	}

	/** Sans écriture en banque dans la période, sans comptabilité ou sur la seconde période, rien n'est réalisé. */
	public function testNoActualWithoutClosedMonth(): void {

		if($this->hasFinancialYears() === FALSE) {
			return;
		}

		$eProjection = $this->prepare();

		$this->assertEquals(NULL, $eProjection['treasury']['actual'], 'sans écriture en banque, l\'écran reste au prévu');
		$this->assertEquals('2026-10', $eProjection['treasury']['currentMonth'], 'octobre reste marqué');

		$this->writeYear();

		$eProjectionNext = $this->prepare('2027-01-01');

		$this->assertEquals(NULL, $eProjectionNext['treasury']['actual'], 'la seconde période est à venir');
		$this->assertEquals(NULL, $eProjectionNext['treasury']['currentMonth'], 'elle n\'a pas de mois en cours');

		$eProjection = $this->prepare();
		$eProjection['hasAccounting'] = FALSE;

		$eProjection['actualSource'] = TreasuryLib::getActualSource($eProjection, \financialYear\FinancialYearLib::getAll(), []);
		TreasuryLib::prepareActual($eProjection);

		$this->assertEquals(NULL, $eProjection['treasury']['actual'], 'sans comptabilité');
		$this->assertEquals(NULL, $eProjection['treasury']['currentMonth'], 'ni mois en cours marqué');

	}

}
?>
