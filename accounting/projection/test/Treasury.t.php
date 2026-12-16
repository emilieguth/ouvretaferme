<?php
namespace projection;

/**
 * La trésorerie du prévisionnel, mois par mois et hors TVA (lot 3, bout 3), sur F1 du décor
 * (`ProjectionFixtureTest`) : le solde d'ouverture lu à la veille, les prélèvements et les apports lus en
 * banque, les échéances des emprunts, et les soldes de chaque mois.
 *
 * Lancement : dev/test package=projection file=Treasury
 */
class TreasuryTest extends ProjectionFixtureTest {

	/** Le solde d'ouverture que lit le prévisionnel d'une période, 0 sans source. */
	private function openingBalance(string $startDate = self::START): float {

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();
		$source = SourceLib::getOpeningBalance($cFinancialYear, $startDate, SourceLib::getBalanceYears($cFinancialYear, $startDate));

		return ($source === NULL) ? 0.0 : $source['amount'];

	}

	/** Le rang d'une ligne dans la trésorerie, NULL quand elle n'y est pas. */
	private function row(Projection $eProjection, string $type, ?string $line = NULL): ?array {

		foreach($eProjection['treasury']['rows'] as $row) {

			if($row['type'] === $type and ($line === NULL or $row['eProjectionLine']['line'] === $line)) {
				return $row;
			}

		}

		return NULL;

	}

	/**
	 * Sans OperationLib : l'exercice de référence est clos, où le Lib refuse toute suppression, et le cas veut
	 * une référence sans aucune ligne 108 ni 455, quelles que soient celles que le décor porte.
	 */
	private function deleteOwnerOperations(): void {

		\journal\Operation::model()
			->whereFinancialYear('IN', \financialYear\FinancialYearLib::getAll())
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::OWNER_S_ACCOUNT_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS.'%')
			)
			->delete();

	}

	/**
	 * Une veille qui tombe dans un exercice déjà ouvert mais qui commence après aujourd'hui se lit, comme toute
	 * veille à venir, sur l'exercice qui contient aujourd'hui (CL-56) : un mouvement daté après aujourd'hui n'y
	 * entre pas. Aujourd'hui est mis au 15/06/2025, ce qui fait de l'exercice 2026 du décor un exercice futur.
	 */
	public function testTheOpeningBalanceInAFutureFinancialYear(): void {

		$this->setClock('2025-06-15 12:00:00');
		$this->setHasVat(TRUE);

		$before = $this->openingBalance('2027-01-01');

		$this->write($this->financialYear2025(), '706', \journal\Operation::CREDIT, 300.0, '2025-03-15');
		$this->write($this->financialYear2025(), '706', \journal\Operation::CREDIT, 500.0, '2025-09-15');

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();
		$source = SourceLib::getOpeningBalance($cFinancialYear, '2027-01-01', SourceLib::getBalanceYears($cFinancialYear, '2027-01-01'));

		$this->assertEquals('2025-06-15', $source['date'], 'le solde d\'aujourd\'hui');
		$this->assertEquals(round($before + 300.0, 2), $source['amount'], 'les mouvements jusqu\'à aujourd\'hui, sans celui de septembre');

	}

	/**
	 * Le solde d'ouverture se lit en 51, 53 et 54 à la veille de la période, à-nouveaux compris (R27) : un
	 * mouvement de banque de l'exercice précédent le change, un mouvement de la période non. Un découvert se
	 * garde tel quel, sans signal (CL-29).
	 */
	public function testTheOpeningBalance(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$eFinancialYear2025 = $this->financialYear2025();

		$before = $this->openingBalance();

		$this->write($eFinancialYear2025, '706', \journal\Operation::CREDIT, 1000.0, '2025-06-15');
		$this->write($this->financialYearByYear('2026'), '706', \journal\Operation::CREDIT, 400.0, '2026-02-15');

		$eProjection = $this->prepare();
		$eProjectionLine = $eProjection['cProjectionLineTreasury'][ProjectionLine::OPENING_BALANCE];

		$this->assertEquals(round($before + 1000.0, 2), $eProjectionLine['value'], 'la vente de juin 2025 encaissée en banque, pas celle de février 2026');
		$this->assertEquals(SourceLib::OPENING_BALANCE, $eProjectionLine['chosen']['source'], 'la ligne part du solde lu');
		$this->assertEquals('2025-12-31', $eProjectionLine['chosen']['date'], 'à la veille de la période');
		$this->assertEquals('stock', $eProjectionLine['split']['type'], 'un solde ne se répartit pas');
		$this->assertEquals(NULL, $eProjectionLine['months'], 'il n\'a pas de mois');
		$this->assertEquals($eProjectionLine['value'], $eProjection['treasury']['startByMonth']['2026-01'], 'le premier mois commence sur lui');

		// Un découvert de 5 000 € : un achat payé par la banque ramène le solde au-dessous de zéro
		$this->write($eFinancialYear2025, '606', \journal\Operation::DEBIT, round($before + 1000.0 + 5000.0, 2), '2025-07-15');

		$eProjectionLine = $this->prepare()['cProjectionLineTreasury'][ProjectionLine::OPENING_BALANCE];

		$this->assertEquals(-5000.0, $eProjectionLine['value'], 'le découvert pris tel quel');
		$this->assertEquals(NULL, $eProjectionLine['signal'], 'sans le signal d\'un montant à vérifier');

	}

	/**
	 * Une veille à venir se lit à aujourd'hui, et le solde le dit par sa date (CL-28). L'exercice 2026 du
	 * décor n'a pas d'à-nouveaux : la fin de 2025 s'y ajoute, comme l'aurait fait le report (CL-27).
	 */
	public function testTheOpeningBalanceAfterToday(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$eFinancialYear2026 = $this->financialYearByYear('2026');

		if($this->assertDecorPresent(\financialYear\FinancialYearLib::hasOpeningOperations($eFinancialYear2026) === FALSE, 'le décor n\'a pas d\'à-nouveaux sur 2026') === FALSE) {
			return;
		}

		$before = $this->openingBalance('2027-01-01');

		$this->write($this->financialYear2025(), '706', \journal\Operation::CREDIT, 300.0, '2025-06-15');
		$this->write($eFinancialYear2026, '706', \journal\Operation::CREDIT, 500.0, '2026-03-15');
		$this->write($eFinancialYear2026, '706', \journal\Operation::CREDIT, 700.0, '2026-11-15');

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();
		$source = SourceLib::getOpeningBalance($cFinancialYear, '2027-01-01', SourceLib::getBalanceYears($cFinancialYear, '2027-01-01'));

		$this->assertEquals('2026-10-19', $source['date'], 'le solde d\'aujourd\'hui, pas celui du 31/12/2026');
		$this->assertEquals(round($before + 300.0 + 500.0, 2), $source['amount'], 'la fin de 2025 et les mouvements de 2026 jusqu\'à aujourd\'hui, sans celui de novembre');

	}

	/**
	 * Sans comptabilité, le solde d'ouverture se saisit : il compte zéro tant qu'il ne l'est pas, et son poste
	 * de Paramétrage attend une saisie (CL-26).
	 */
	public function testTheOpeningBalanceWithoutAccounting(): void {

		$this->today();
		$this->setHasVat(TRUE);

		\structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting'] = FALSE;

		try {

			$eProjection = $this->prepare();
			$eProjectionLine = $eProjection['cProjectionLineTreasury'][ProjectionLine::OPENING_BALANCE];

			$this->assertEquals(NULL, $eProjectionLine['value'], 'à estimer');
			$this->assertEquals(0.0, $eProjection['treasury']['startByMonth']['2026-01'], 'compté zéro dans les soldes');
			$this->assertEquals(NULL, $this->row($eProjection, 'opening')['value'], 'le rang le dit sans montant');
			$this->assertEquals(0.0, $eProjection['cProjectionLineTreasury'][ProjectionLine::OPERATOR_CONTRIBUTIONS]['value'], 'les apports valent zéro sans comptabilité à lire');
			$this->assertTrue($eProjection['settingsGroups'][ProjectionSetting::TREASURY]['missing'] > 0, 'le poste Trésorerie attend une saisie');

		} finally {
			\structure\FeatureLib::forget(\structure\Structure::getConnected());
		}

	}

	/**
	 * Les prélèvements et les apports se lisent sur les écritures 108 et 455 qui passent en banque ou en
	 * caisse, chacun de son côté (R31, CL-35) : ni la part privée d'une charge ni une charge payée de la
	 * poche de l'exploitant n'y entrent.
	 */
	public function testTheOwnerBank(): void {

		$this->today();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', redevable' : ', non redevable');

			$this->setFinancialYears(['accountingMode' => $accountingMode, 'plan' => \financialYear\FinancialYear::AGRICULTURAL]);
			$this->setHasVat($hasVat);

			$eFinancialYear2025 = $this->financialYear2025();

			$this->deleteOwnerOperations();

			$this->operations($eFinancialYear2025, [['108', \journal\Operation::DEBIT, 300.0], [\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT, 300.0]], '2025-04-10');
			$this->operations($eFinancialYear2025, [['455', \journal\Operation::DEBIT, 120.0], ['530', \journal\Operation::CREDIT, 120.0]], '2025-04-20');
			$this->operations($eFinancialYear2025, [[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::DEBIT, 200.0], ['108', \journal\Operation::CREDIT, 200.0]], '2025-05-10');
			$this->operations($eFinancialYear2025, [['108', \journal\Operation::DEBIT, 50.0], ['606', \journal\Operation::CREDIT, 50.0]], '2025-06-10');
			$this->operations($eFinancialYear2025, [['606', \journal\Operation::DEBIT, 70.0], ['108', \journal\Operation::CREDIT, 70.0]], '2025-06-10');

			$eProjection = $this->prepare();
			$sources = $eProjection['ownerBankSource'];

			$drawings = $sources[ProjectionLine::OPERATOR_DRAWINGS];
			$contributions = $sources[ProjectionLine::OPERATOR_CONTRIBUTIONS];

			$this->assertEquals(420.0, $drawings['amount'], $label.' : 300 € par la banque et 120 € par la caisse, sans la part privée de 50 €');
			$this->assertEquals(420.0, round($drawings['profile'][4], 2), $label.' : en avril');
			$this->assertEquals(200.0, $contributions['amount'], $label.' : 200 € apportés en banque, sans la charge de 70 € payée de sa poche');
			$this->assertEquals(200.0, round($contributions['profile'][5], 2), $label.' : en mai');

			$eProjectionLine = $eProjection['cProjectionLineTreasury'][ProjectionLine::OPERATOR_DRAWINGS];

			$this->assertEquals($drawings['amount'], $eProjectionLine['value'], $label.' : la ligne des prélèvements part de ce qu\'elle lit');
			$this->assertEquals('reference', $eProjectionLine['split']['type'], $label.' : répartie au profil de ses mois');
			$this->assertFalse($eProjectionLine['split']['isInvoiceDate'], $label.' : à la date du paiement');
			$this->assertEquals($eProjectionLine['value'], round(array_sum($eProjectionLine['months']), 2), $label.' : la somme des mois est la ligne');

		});

	}

	/**
	 * Une référence sans aucune écriture 108 ni 455 passée en banque ne dit rien des prélèvements, elle ne dit
	 * pas zéro : une structure individuelle les a à saisir (R31). Puis une rémunération passée en 644 contre le
	 * 455 et payée par la banque ne sort qu'une fois, par sa ligne du résultat (CL-55), et une rémunération
	 * portée au 455 sans être payée ne fait pas descendre les prélèvements sous zéro.
	 */
	public function testTheOwnerBankWithoutOperations(): void {

		$this->today();

		$eStructure = \structure\Structure::getConnected();
		$legalCategory = $eStructure['legalCategory'];

		try {

			$eStructure['legalCategory'] = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

			$eFinancialYear2025 = $this->financialYear2025();

			$this->deleteOwnerOperations();

			$eProjection = $this->prepare();

			$this->assertEquals(NULL, $eProjection['ownerBankSource'][ProjectionLine::OPERATOR_DRAWINGS], 'aucun prélèvement en banque, aucune source');
			$this->assertEquals(NULL, $eProjection['ownerBankSource'][ProjectionLine::OPERATOR_CONTRIBUTIONS], 'aucun apport en banque, aucune source');
			$this->assertEquals(NULL, $eProjection['cProjectionLineTreasury'][ProjectionLine::OPERATOR_DRAWINGS]['value'], 'les prélèvements d\'une structure individuelle restent à saisir');
			$this->assertEquals(0.0, $eProjection['cProjectionLineTreasury'][ProjectionLine::OPERATOR_CONTRIBUTIONS]['value'], 'les apports valent zéro sans être demandés');

			$this->operations($eFinancialYear2025, [['644', \journal\Operation::DEBIT, 1000.0], ['455', \journal\Operation::CREDIT, 1000.0]], '2025-03-31');
			$this->operations($eFinancialYear2025, [['455', \journal\Operation::DEBIT, 1000.0], [\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT, 1000.0]], '2025-04-05');
			$this->operations($eFinancialYear2025, [['455', \journal\Operation::DEBIT, 300.0], [\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT, 300.0]], '2025-04-10');

			$drawings = $this->prepare()['ownerBankSource'][ProjectionLine::OPERATOR_DRAWINGS];

			$this->assertEquals(300.0, $drawings['amount'], 'la rémunération payée par le 455 ne compte pas une seconde fois en prélèvements');
			$this->assertEquals(1300.0, round($drawings['profile'][4], 2), 'le profil reste celui de ce qui sort de la banque');

			$this->operations($eFinancialYear2025, [['644', \journal\Operation::DEBIT, 2000.0], ['455', \journal\Operation::CREDIT, 2000.0]], '2025-12-31');

			$this->assertEquals(0.0, $this->prepare()['ownerBankSource'][ProjectionLine::OPERATOR_DRAWINGS]['amount'], 'une rémunération restée due ne fait pas descendre les prélèvements sous zéro');

			$this->operations($eFinancialYear2025, [['455', \journal\Operation::DEBIT, 2000.0], ['644', \journal\Operation::CREDIT, 2000.0]], '2025-12-31');

			$this->assertEquals(300.0, $this->prepare()['ownerBankSource'][ProjectionLine::OPERATOR_DRAWINGS]['amount'], 'l\'extourne de la rémunération se retranche');

		} finally {
			$eStructure['legalCategory'] = $legalCategory;
		}

	}

	/**
	 * Une ligne de trésorerie que l'écran demande même sans source : le solde d'ouverture toujours, les
	 * prélèvements d'une structure individuelle (R31).
	 */
	public function testTheAskedLines(): void {

		$eProjectionIndividual = new Projection(['isIndividual' => TRUE]);
		$eProjectionCompany = new Projection(['isIndividual' => FALSE]);

		$this->assertTrue(ProjectionLib::isAsked($eProjectionCompany, ProjectionLine::OPENING_BALANCE), 'le solde d\'ouverture, toujours');
		$this->assertTrue(ProjectionLib::isAsked($eProjectionIndividual, ProjectionLine::OPERATOR_DRAWINGS), 'les prélèvements d\'une structure individuelle');
		$this->assertFalse(ProjectionLib::isAsked($eProjectionCompany, ProjectionLine::OPERATOR_DRAWINGS), 'pas ceux d\'une société');
		$this->assertFalse(ProjectionLib::isAsked($eProjectionIndividual, ProjectionLine::OPERATOR_CONTRIBUTIONS), 'jamais les apports');
		$this->assertFalse(ProjectionLib::isAsked($eProjectionIndividual, ProjectionLine::INVESTMENT_GRANTS), 'jamais les subventions d\'investissement');

	}

	/**
	 * Chaque mois finit sur ce qu'il avait au début, plus ce qui rentre, moins ce qui sort, et le suivant
	 * commence là (R30). Un prélèvement saisi en mars fait passer le solde sous zéro : mars est le premier
	 * mois au plus bas, et chaque mois qui finit sous zéro se signale (CL-30). Un plus bas atteint en fin de
	 * période ne se répète pas.
	 */
	public function testTheBalances(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->deleteLoans();

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::OPENING_BALANCE, 'amount' => '1000']), 'le solde d\'ouverture se saisit');

		$eProjection = $this->prepare();
		$treasury = $eProjection['treasury'];

		$this->assertEquals(1000.0, $treasury['startByMonth']['2026-01'], 'le premier mois commence sur le solde saisi');

		$in = $this->row($eProjection, 'in')['months'];
		$out = $this->row($eProjection, 'out')['months'];

		$previous = NULL;

		foreach($eProjection['months'] as $month) {

			$this->assertEquals(round($treasury['startByMonth'][$month] + $in[$month] - $out[$month], 2), $treasury['endByMonth'][$month], $month.' : début, plus ce qui rentre, moins ce qui sort');

			if($previous !== NULL) {
				$this->assertEquals($treasury['endByMonth'][$previous], $treasury['startByMonth'][$month], $month.' : commence où le mois précédent finit');
			}

			$previous = $month;

		}

		$this->assertEquals($treasury['endByMonth']['2026-12'], $this->row($eProjection, 'closing')['value'], 'le solde de fin d\'année est celui de décembre');

		// Un prélèvement qui dépasse tout ce que l'année fait entrer, en mars
		$drawing = round(array_sum($in) + 1000.0 + 50000.0, 2);
		$amounts = array_fill(1, 12, '0');
		$amounts[3] = (string)$drawing;

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::OPERATOR_DRAWINGS, 'mode' => 'months', 'amount' => $amounts, 'comment' => '']), 'les prélèvements se saisissent mois par mois');

		// Des ventes du double en avril, pour que l'année remonte au-dessus de mars
		$sales = array_fill(1, 12, '0');
		$sales[4] = (string)(2 * $drawing);

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::SALES, 'mode' => 'months', 'amount' => $sales, 'comment' => '']), 'les ventes se saisissent mois par mois');

		$eProjection = $this->prepare();
		$treasury = $eProjection['treasury'];

		$this->assertTrue($treasury['endByMonth']['2026-03'] < 0, 'mars finit sous zéro');
		$this->assertEquals('2026-03', $treasury['negativeMonths'][0], 'premier mois signalé');

		$lowest = min($treasury['endByMonth']);

		$this->assertTrue($lowest < $treasury['end'], 'l\'année finit au-dessus de son plus bas');
		$this->assertEquals($lowest, $treasury['lowest']['amount'], 'le plus bas des soldes de fin de mois');
		$this->assertEquals('2026-03', $treasury['lowest']['month'], 'au premier mois qui l\'atteint');
		$this->assertEquals(array_keys(array_filter($treasury['endByMonth'], fn(float $amount) => round($amount) < 0)), $treasury['negativeMonths'], 'chaque mois sous zéro, et eux seuls');
		$this->assertEquals(1.0, max([...array_column($treasury['bars']['months'], 'up'), ...array_column($treasury['bars']['months'], 'down')]), 'les barres à l\'échelle du mois le plus éloigné de zéro');

		// Quatre fois le prélèvement en décembre : le plus bas est la fin de période, qui le dit déjà
		$amounts[12] = (string)(4 * $drawing);

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::OPERATOR_DRAWINGS, 'mode' => 'months', 'amount' => $amounts, 'comment' => '']), 'décembre prélève à son tour');

		$treasury = $this->prepare()['treasury'];

		$this->assertEquals(min($treasury['endByMonth']), $treasury['end'], 'décembre est le plus bas');
		$this->assertEquals(NULL, $treasury['lowest'], 'et ne se répète pas');

	}

	/**
	 * Une ligne hors banque n'entre jamais dans la trésorerie (R7, CL-31), et une ligne de flux à zéro sur
	 * l'année, sans saisie, ne s'y montre pas, jusqu'à ce qu'elle soit saisie.
	 */
	public function testTheRows(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$eProjection = $this->prepare();

		foreach($eProjection['treasury']['rows'] as $row) {

			if($row['type'] === 'line') {
				$this->assertTrue($row['eProjectionLine']['bank'], $row['eProjectionLine']['line'].' : passe en banque');
			}

		}

		$this->assertEquals(NULL, $this->row($eProjection, 'line', ProjectionLine::DEPRECIATION), 'les dotations restent au résultat');
		$this->assertEquals(NULL, $this->row($eProjection, 'line', ProjectionLine::INVESTMENT_GRANTS), 'une subvention d\'investissement non saisie ne se montre pas');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::INVESTMENT_GRANTS, 'amount' => '6000']), 'une subvention d\'investissement se saisit');

		$eProjection = $this->prepare();
		$row = $this->row($eProjection, 'line', ProjectionLine::INVESTMENT_GRANTS);

		$this->assertEquals(6000.0, $row['value'], 'saisie, elle entre');
		$this->assertEquals(500.0, $row['months']['2026-06'], 'à parts égales, sans profil à suivre');
		$this->assertEquals(round(array_sum(array_column(array_filter($eProjection['treasury']['rows'], fn(array $row) => in_array($row['type'], ['line', 'released']) and ($row['type'] === 'released' or $row['eProjectionLine']['product'])), 'value')), 2), $this->row($eProjection, 'in')['value'], 'ce qui rentre est la somme de ses rangs');

	}

	/**
	 * Les échéances sortent capital et intérêts compris, le capital emprunté entre au mois de son déblocage,
	 * et les intérêts quittent les charges financières, qui n'en gardent que le reste (R29, CL-32). Pendant
	 * un différé total, l'intérêt s'ajoute au capital et rien ne sort (CL-33).
	 */
	public function testTheLoans(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->deleteLoans();
		$this->write($this->financialYear2025(), '6615', \journal\Operation::DEBIT, 40.0, '2025-03-15');

		$eLoan = $this->createLoan(['releasedAt' => '2026-03-15', 'firstDueAt' => '2026-04-15']);

		$eProjection = $this->prepare();
		$byMonth = $eProjection['loansSource']['byMonth'];

		$this->assertEquals(12000.0, $this->row($eProjection, 'released')['months']['2026-03'], 'les 12 000 € entrent en mars');
		$this->assertEquals(12000.0, $this->row($eProjection, 'released')['value'], 'et seulement en mars');

		$loans = $this->row($eProjection, 'loans');

		$this->assertEquals(round(1000.0 + $byMonth['2026-04']['interest'], 2), $loans['months']['2026-04'], 'la première échéance d\'avril, capital et intérêts');
		$this->assertEquals(0.0, $loans['months']['2026-03'], 'rien ne sort avant elle');

		$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::FINANCIAL_EXPENSES];
		$financial = $this->row($eProjection, 'line', ProjectionLine::FINANCIAL_EXPENSES);

		$this->assertTrue($financial['isOutsideLoans'], 'les charges financières le disent');

		foreach($eProjection['months'] as $month) {
			$this->assertEquals(round($eProjectionLine['months'][$month] - $byMonth[$month]['interest'], 2), $financial['months'][$month], $month.' : les charges financières sans les intérêts des échéances');
		}

		\loan\LoanLib::delete($eLoan);

		$eLoan = $this->createLoan(['deferral' => '6', 'deferralType' => \loan\Loan::TOTAL]);

		$eProjection = $this->prepare();
		$loans = $this->row($eProjection, 'loans');

		if($this->assertDecorPresent($eProjection['loansSource']['byMonth']['2026-03']['interest'] > 0, 'le différé porte des intérêts') === FALSE) {
			\loan\LoanLib::delete($eLoan);
			return;
		}

		$this->assertEquals(0.0, $loans['months']['2026-03'], 'pendant le différé total, rien ne sort');

		\loan\LoanLib::delete($eLoan);

		$eProjection = $this->prepare();

		$this->assertEquals(NULL, $this->row($eProjection, 'loans'), 'sans emprunt, pas d\'échéances');
		$this->assertFalse($this->row($eProjection, 'line', ProjectionLine::FINANCIAL_EXPENSES)['isOutsideLoans'], 'et les charges financières passent telles quelles');

	}

	/**
	 * Le solde d'ouverture se saisit comme une ligne du résultat, et signale le calcul qui change ensuite
	 * (R27). « Revenir au calcul » le rend au solde lu. Il n'a pas de mois : l'écran ne les propose pas, et
	 * la page les refuse.
	 */
	public function testTheOpeningBalanceEntry(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::OPENING_BALANCE, 'amount' => '2500', 'comment' => 'Relevé du 31/12'], $dataView), 'la saisie part');
		$this->assertEquals(ProjectionSetting::TREASURY, $dataView->eProjection['selectedGroup'], 'la réponse garde le poste Trésorerie');

		$eProjectionLine = $this->prepare()['cProjectionLineTreasury'][ProjectionLine::OPENING_BALANCE];

		$this->assertEquals(2500.0, $eProjectionLine['value'], 'le solde saisi');
		$this->assertTrue($eProjectionLine['isEntered'], 'et dit saisi');
		$this->assertFalse($eProjectionLine['isChanged'], 'le calcul n\'a pas changé');

		$this->write($this->financialYear2025(), '706', \journal\Operation::CREDIT, 800.0, '2025-09-15');

		$eProjectionLine = $this->prepare()['cProjectionLineTreasury'][ProjectionLine::OPENING_BALANCE];

		$this->assertTrue($eProjectionLine['isChanged'], 'une recette de 2025 change le solde lu');
		$this->assertEquals(2500.0, $eProjectionLine['value'], 'la saisie tient');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doResetLine', ['start' => '2026-01', 'line' => ProjectionLine::OPENING_BALANCE]), 'le retour au calcul part');

		$eProjectionLine = $this->prepare()['cProjectionLineTreasury'][ProjectionLine::OPENING_BALANCE];

		$this->assertEquals($eProjectionLine['calculated'], $eProjectionLine['value'], 'le solde lu revient');
		$this->assertEquals('Relevé du 31/12', $eProjectionLine['comment'], 'la note reste');

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::OPENING_BALANCE, 'mode' => 'months', 'amount' => array_fill(1, 12, '100'), 'comment' => '']), 'un solde n\'a pas de mois');

	}

}
?>
