<?php
namespace projection;

/**
 * Le prévisionnel financier, du compte de résultat au Paramétrage, sur F1 du décor
 * (`ProjectionFixtureTest`).
 *
 * Lancement : dev/test package=projection file=Projection
 */
class ProjectionTest extends ProjectionFixtureTest {

	/**
	 * Une saisie telle que la page la construit : la source ou le découpage seul quand il est posté, sinon
	 * le montant et l'évolution ensemble. Rend le nom des refus.
	 */
	private function enter(string $line, array $input): array {

		$eProjection = $this->prepare();
		$eProjectionLine = $eProjection['cProjectionLine'][$line];

		if(array_key_exists('source', $input)) {
			$properties = ['source'];
		} else if(array_key_exists('isSplitEqual', $input)) {
			$properties = ['isSplitEqual'];
		} else {
			$properties = ['amount', 'variationPercent'];
		}

		$fw = new \FailWatch();

		$eProjectionLine->build($properties, $input);

		if($fw->ko()) {
			return array_column($fw->get(), 1);
		}

		ProjectionLib::prepareLine($eProjection, $eProjectionLine, $eProjectionLine['sources']);
		ProjectionLineLib::save($eProjectionLine, $properties);

		return [];

	}

	/**
	 * Une saisie mois par mois telle que la page la construit : la note sur la ligne de l'année, chaque
	 * mois sur la sienne. Rend chaque refus avec la case qui le montre.
	 *
	 * @param array $amounts [1..12 => montant], tels que postés
	 */
	private function enterMonths(string $line, array $amounts, string $comment = ''): array {

		$eProjection = $this->prepare();
		$eProjectionLine = $eProjection['cProjectionLine'][$line];

		$input = ['amount' => $amounts, 'comment' => $comment];

		$fw = new \FailWatch();

		$eProjectionLine->build(['comment'], $input);

		$cProjectionLineMonth = new \Collection();

		foreach(range(1, ProjectionSetting::MONTHS) as $month) {

			$eProjectionLineMonth = new ProjectionLine(['month' => $month]);
			$eProjectionLineMonth->buildIndex(['amount'], $input, $month);

			$cProjectionLineMonth[$month] = $eProjectionLineMonth;

		}

		if($fw->ko()) {
			return array_map(fn(array $fail) => $fail[1].' '.$fail[3], $fw->get());
		}

		ProjectionLineLib::saveMonths($eProjectionLine, $cProjectionLineMonth);

		return [];

	}

	/** Les mois de la ligne tels que la répartition les donne, rangés de 1 à 12 comme la grille les poste. */
	private function monthsOf(Projection $eProjection, string $line): array {
		return array_combine(range(1, ProjectionSetting::MONTHS), array_values($eProjection['cProjectionLine'][$line]['months']));
	}

	/**
	 * Tout compte de charge ou de produit du plan tombe dans une ligne affichée, quels que soient la
	 * redevabilité et le plan : une ligne réservée qui ne s'affiche pas donne ses comptes à son repli, et
	 * un compte que le plan redéfinit va dans la ligne de son sens dans ce plan.
	 */
	public function testPartitionCoversThePlan(): void {

		$classes = \account\Account::model()
			->select('class')
			->whereFinancialYear($this->financialYear2025())
			->getColumn('class');

		$classes = array_values(array_filter($classes, fn(string $class) => in_array($class[0], ProjectionSetting::CLASSES)));

		$this->assertTrue(count($classes) > 100, 'le plan du décor porte ses comptes de charges et de produits');

		$plans = [\financialYear\FinancialYear::AGRICULTURAL, \financialYear\FinancialYear::GENERAL, \financialYear\FinancialYear::ASSOCIATION];

		foreach([TRUE, FALSE, NULL] as $hasVat) {

			foreach($plans as $plan) {

				$isAssociation = ($plan === \financialYear\FinancialYear::ASSOCIATION);

				$lines = ProjectionLib::getLines($hasVat, $plan);
				$partition = ProjectionLib::getPartition($lines, $plan);
				$label = var_export($hasVat, TRUE).', '.$plan;

				foreach($classes as $class) {
					$this->assertTrue(in_array(ProjectionLib::getLineForAccount($class, $partition), $lines, TRUE), $label.' : '.$class.' tombe dans une ligne affichée');
				}

				$isFlatRateRefund = ($hasVat === FALSE and $plan === \financialYear\FinancialYear::AGRICULTURAL);

				$this->assertEquals($isFlatRateRefund ? ProjectionLine::FLAT_RATE_REFUND : ProjectionLine::GRANTS, ProjectionLib::getLineForAccount('7411', $partition), $label.' : 741 est le remboursement forfaitaire au plan agricole seulement');
				$this->assertEquals($isAssociation ? ProjectionLine::DEDICATED_FUNDS_USE : ProjectionLine::GRANT_SHARE_AND_REVERSALS, ProjectionLib::getLineForAccount('7894', $partition), $label.' : l\'utilisation des fonds dédiés');
				$this->assertEquals($isAssociation ? ProjectionLine::DEDICATED_FUNDS_REPORT : ProjectionLine::DEPRECIATION, ProjectionLib::getLineForAccount('6894', $partition), $label.' : le report en fonds dédiés');
				$this->assertEquals($isAssociation ? ProjectionLine::GRANTS : ProjectionLine::PRODUCTION_STORED, ProjectionLib::getLineForAccount('7311', $partition), $label.' : 73, les concours publics d\'une association');
				$this->assertEquals($isAssociation ? ProjectionLine::OTHER_INCOME : ProjectionLine::JOINT_PROFIT_SHARE, ProjectionLib::getLineForAccount('7551', $partition), $label.' : 755, les contributions financières reçues par une association');
				$this->assertEquals($isAssociation ? ProjectionLine::OTHER_EXPENSES : ProjectionLine::LIVESTOCK_SOLD_VALUE, ProjectionLib::getLineForAccount('6571', $partition), $label.' : 657, les aides versées par une association');

			}

		}

		$partition = ProjectionLib::getPartition(ProjectionLib::getLines(TRUE, \financialYear\FinancialYear::AGRICULTURAL), \financialYear\FinancialYear::AGRICULTURAL);

		$this->assertEquals(ProjectionLine::PURCHASES_STOCK_VARIATION, ProjectionLib::getLineForAccount('6031', $partition), 'le plus long préfixe l\'emporte sur les achats');
		$this->assertEquals(ProjectionLine::OPERATOR_REMUNERATION, ProjectionLib::getLineForAccount('6461', $partition), 'les cotisations de l\'exploitant sortent des salaires');
		$this->assertEquals(ProjectionLine::GRANT_SHARE_AND_REVERSALS, ProjectionLib::getLineForAccount('747', $partition), 'la quote-part de subvention sort des aides');
		$this->assertEquals(ProjectionLine::EXCEPTIONAL_REVERSALS, ProjectionLib::getLineForAccount('777', $partition), 'la quote-part de subvention d\'avant 2025 ne passe pas en banque');
		$this->assertEquals(ProjectionLine::SALES, ProjectionLib::getLineForAccount('709', $partition), 'les rabais restent des ventes');

		$partition = ProjectionLib::getPartition(ProjectionLib::getLines(TRUE, \financialYear\FinancialYear::AGRICULTURAL), \financialYear\FinancialYear::AGRICULTURAL, ['7541']);
		$this->assertEquals(ProjectionLine::SALES, ProjectionLib::getLineForAccount('7541', $partition), 'un compte d\'article vendu reste une vente');

	}

	/**
	 * Un exercice au plan général chez un non redevable : 741 y désigne les subventions d'exploitation,
	 * pas le remboursement forfaitaire agricole, qui ne s'affiche pas.
	 */
	public function testTheGeneralPlanWithoutVat(): void {

		$this->today();
		$this->setHasVat(FALSE);
		$this->setFinancialYears(['plan' => \financialYear\FinancialYear::GENERAL]);

		$before = $this->prepare()['cProjectionLine'][ProjectionLine::GRANTS]['reference'];

		$this->write($this->financialYear2025(), '7411', \journal\Operation::CREDIT, 700.0, '2025-06-15');

		$eProjection = $this->prepare();

		$this->assertFalse(in_array(ProjectionLine::FLAT_RATE_REFUND, $eProjection['lines']), 'pas de remboursement forfaitaire hors du plan agricole');
		$this->assertEquals(round($before + 700.0, 2), $eProjection['cProjectionLine'][ProjectionLine::GRANTS]['reference'], 'la subvention de 2025 nourrit les aides');

	}

	/**
	 * Un exercice associatif range dans le sens de son plan les comptes que le plan agricole donne à
	 * d'autres lignes (ANC 2018-06, articles 320-2 et 422-1).
	 */
	public function testTheAssociationPlan(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setFinancialYears(['plan' => \financialYear\FinancialYear::ASSOCIATION]);

		$eProjection = $this->prepare();

		$before = [
			ProjectionLine::GRANTS => $eProjection['cProjectionLine'][ProjectionLine::GRANTS]['reference'],
			ProjectionLine::OTHER_INCOME => $eProjection['cProjectionLine'][ProjectionLine::OTHER_INCOME]['reference'],
			ProjectionLine::OTHER_EXPENSES => $eProjection['cProjectionLine'][ProjectionLine::OTHER_EXPENSES]['reference'],
		];

		$this->write($this->financialYear2025(), '731', \journal\Operation::CREDIT, 100.0, '2025-06-15');
		$this->write($this->financialYear2025(), '7551', \journal\Operation::CREDIT, 200.0, '2025-06-15');
		$this->write($this->financialYear2025(), '6571', \journal\Operation::DEBIT, 300.0, '2025-06-15');

		$eProjection = $this->prepare();

		$this->assertEquals(round($before[ProjectionLine::GRANTS] + 100.0, 2), $eProjection['cProjectionLine'][ProjectionLine::GRANTS]['reference'], '73, les concours publics, dans les aides');
		$this->assertEquals(round($before[ProjectionLine::OTHER_INCOME] + 200.0, 2), $eProjection['cProjectionLine'][ProjectionLine::OTHER_INCOME]['reference'], '755, les contributions financières reçues, dans les autres produits');
		$this->assertEquals(round($before[ProjectionLine::OTHER_EXPENSES] + 300.0, 2), $eProjection['cProjectionLine'][ProjectionLine::OTHER_EXPENSES]['reference'], '657, les aides versées, dans les autres charges');

	}

	/**
	 * Dans les quatre régimes, une charge de la référence nourrit sa ligne, la ligne reprend la
	 * comptabilité, et les soldes intermédiaires finissent sur le résultat.
	 */
	public function testEachRegime(): void {

		$this->today();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', redevable' : ', non redevable');

			$this->setFinancialYears(['accountingMode' => $accountingMode]);
			$this->setHasVat($hasVat);

			$before = $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES]['reference'];

			$this->write($this->financialYear2025(), '6061', \journal\Operation::DEBIT, 1000.0, '2025-06-15');

			$eProjection = $this->prepare();
			$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::PURCHASES];

			$this->assertEquals(round($before + 1000.0, 2), $eProjectionLine['reference'], $label.' : la charge de 2025 nourrit les achats');
			$this->assertEquals($eProjectionLine['reference'], $eProjectionLine['value'], $label.' : la ligne reprend la comptabilité');
			$this->assertEquals(SourceLib::ACCOUNTING, $eProjectionLine['chosen']['source'], $label.' : d\'après la comptabilité');
			$this->assertEquals($hasVat === FALSE, in_array(ProjectionLine::FLAT_RATE_REFUND, $eProjection['lines']), $label.' : le remboursement forfaitaire ne vaut que pour un non redevable');
			$this->assertEquals($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS, $eProjection['isCashReceipts'], $label.' : le vocabulaire suit le régime');
			$this->assertEquals(0, $eProjection['missing'], $label.' : avec une comptabilité, aucune ligne ne manque');
			$this->assertEquals(round($eProjection['products'] - $eProjection['charges'], 2), $eProjection['result'], $label.' : le résultat');
			$this->assertEquals($eProjection['result'], $eProjection['balances'][ProjectionSetting::RESULT], $label.' : le dernier solde est le résultat');

			foreach($eProjection['cProjectionLine'] as $line => $eProjectionLineMonths) {
				if($eProjectionLineMonths['value'] !== NULL) {
					$this->assertEquals(round($eProjectionLineMonths['value'], 2), round(array_sum($eProjectionLineMonths['months']), 2), $label.' : '.$line.', la somme des mois est la ligne');
				}
			}

			foreach($eProjection['balances'] as $balance => $amount) {
				$this->assertEquals(round($amount, 2), round(array_sum($eProjection['balancesByMonth'][$balance]), 2), $label.' : '.$balance.', la somme des mois est le solde');
			}

		});

	}

	/**
	 * Sans aucune charge connue, le résultat reste à estimer : il ne serait que les produits (décidé le
	 * 2026-11-01), en tête d'onglet comme sur le compte de résultat. Une première charge saisie le calcule.
	 */
	public function testTheResultWaitsForACharge(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->deleteLoans();

		\structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting'] = FALSE;

		try {

			$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::SALES, 'amount' => '5000', 'variationPercent' => '', 'comment' => '']), 'des ventes se saisissent');

			$eProjection = $this->prepare();

			$this->assertEquals(5000.0, $eProjection['products'], 'les ventes sont connues');
			$this->assertEquals(NULL, $eProjection['charges'], 'sans comptabilité, aucune charge n\'est connue');
			$this->assertEquals(NULL, $eProjection['result'], 'le résultat reste à estimer');
			$this->assertEquals(NULL, $eProjection['balances'][ProjectionSetting::RESULT], 'le compte de résultat le laisse à estimer aussi, sans répéter les produits');
			$this->assertEquals([NULL], array_values(array_unique($eProjection['balancesByMonth'][ProjectionSetting::RESULT])), 'mois par mois de même');
			$this->assertEquals([5000.0, NULL, FALSE], [$eProjection['share']['in'], $eProjection['share']['result'], $eProjection['share']['isProfit']], 'l\'en-tête dit ce qui rentre, sans bénéfice ni perte');

			$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::PURCHASES, 'amount' => '1000', 'variationPercent' => '', 'comment' => '']), 'une charge se saisit');

			$eProjection = $this->prepare();

			$this->assertEquals(1000.0, $eProjection['charges'], 'la charge est connue');
			$this->assertEquals(4000.0, $eProjection['result'], 'le résultat se calcule');
			$this->assertEquals(4000.0, $eProjection['balances'][ProjectionSetting::RESULT], 'et le compte de résultat le porte');

		} finally {
			\structure\FeatureLib::forget(\structure\Structure::getConnected());
		}

	}

	/**
	 * Une ligne saisie garde son montant quand le calcul change, et le dit ; revenir au calcul efface la
	 * saisie.
	 */
	public function testAnEntryKeepsItsValueAndSignalsTheChange(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$this->write($this->financialYear2025(), '6061', \journal\Operation::DEBIT, 1000.0, '2025-06-15');

		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['amount' => '5000']), 'la saisie est reçue');

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertEquals(5000.0, $eProjectionLine['value'], 'la saisie l\'emporte sur le calcul');
		$this->assertTrue($eProjectionLine['isEntered'], 'la ligne est saisie');
		$this->assertFalse($eProjectionLine['isChanged'], 'le calcul n\'a pas bougé');

		$this->write($this->financialYear2025(), '6061', \journal\Operation::DEBIT, 500.0, '2025-06-15');

		$eProjection = $this->prepare();
		$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertEquals(5000.0, $eProjectionLine['value'], 'la saisie ne bouge pas');
		$this->assertTrue($eProjectionLine['isChanged'], 'la ligne signale le changement');
		$this->assertEquals(round($eProjectionLine['calculated'] - 500.0, 2), $eProjectionLine['computed'], 'elle retient ce que valait le calcul');
		$this->assertEquals(1, $eProjection['changed'], 'une ligne à reprendre');
		$this->assertEquals(1, $eProjection['groups'][ProjectionSetting::PURCHASES]['changed'], 'sur son poste');

		ProjectionLineLib::reset(ProjectionLineLib::getByProjection($eProjection)[ProjectionLine::PURCHASES]);

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertFalse($eProjectionLine['isEntered'], 'revenir au calcul efface la saisie');
		$this->assertEquals($eProjectionLine['calculated'], $eProjectionLine['value'], 'la ligne reprend le calcul');
		$this->assertEquals(0, ProjectionLineLib::getByProjection($eProjection)->count(), 'la ligne sans choix de source disparaît');

	}

	/** Une évolution se mesure à la référence close : 10 % de plus que 2025. */
	public function testAVariationOnTheReference(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$this->write($this->financialYear2025(), '6061', \journal\Operation::DEBIT, 1000.0, '2025-06-15');

		$reference = $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES]['reference'];

		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['variationPercent' => '10']), 'l\'évolution est reçue');

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertEquals(round($reference * 1.1, 2), $eProjectionLine['value'], 'la référence augmentée de 10 %');
		$this->assertEquals(NULL, $eProjectionLine['amount'], 'aucun montant n\'est retenu');

		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['amount' => '800']), 'un montant remplace l\'évolution');

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertEquals(NULL, $eProjectionLine['variationPercent'], 'l\'évolution est effacée');
		$this->assertEquals(800.0, $eProjectionLine['value'], 'le montant fait foi');

	}

	/** Sur une ligne qui propose l'évolution, un montant ou une évolution, jamais les deux ni aucun. */
	public function testAmountOrPercent(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$this->write($this->financialYear2025(), '6061', \journal\Operation::DEBIT, 1000.0, '2025-06-15');

		$this->assertEquals(['ProjectionLine::variationPercent.amountOrPercent'], $this->enter(ProjectionLine::PURCHASES, ['amount' => '800', 'variationPercent' => '10']), 'les deux ensemble');
		$this->assertEquals(['ProjectionLine::variationPercent.amountOrPercent'], $this->enter(ProjectionLine::PURCHASES, []), 'aucun des deux');
		$this->assertEquals(['ProjectionLine::source.unknown'], $this->enter(ProjectionLine::PURCHASES, ['source' => SourceLib::FORECAST]), 'une source que la ligne n\'a pas');
		$this->assertEquals(['ProjectionLine::source.check'], $this->enter(ProjectionLine::PURCHASES, ['source' => str_repeat('a', \Filter::MAX_TEXT8_SIZE + 1)]), 'une source plus longue que la colonne');

	}

	/**
	 * Sans exercice clos de douze mois, la référence est faite des douze derniers mois, qui ne se
	 * comparent pas : l'évolution est refusée, et la ligne ne demande qu'un montant.
	 */
	public function testAVariationNeedsAClosedYear(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setFinancialYears(['status' => \financialYear\FinancialYear::OPEN]);

		$eProjection = $this->prepare();

		$this->assertFalse($eProjection['isReferenceClosed'], 'aucun exercice clos');
		$this->assertFalse($eProjection['cProjectionLine'][ProjectionLine::PURCHASES]['acceptPercent'], 'la ligne ne se saisit qu\'en montant');
		$this->assertEquals(['ProjectionLine::amount.required', 'ProjectionLine::variationPercent.percentReference'], $this->enter(ProjectionLine::PURCHASES, ['variationPercent' => '10']), 'l\'évolution est refusée, et le montant manque');
		$this->assertEquals(['ProjectionLine::amount.required'], $this->enter(ProjectionLine::PURCHASES, []), 'le refus ne parle que du montant');

	}

	/**
	 * Une ligne sans écriture dans la référence vaut zéro : une comptabilité tenue qui ne porte rien sur
	 * un compte dit zéro, elle ne laisse pas la ligne à estimer. Une référence sans aucune écriture de
	 * charge ni de produit n'est pas une source : tout reste à estimer.
	 */
	public function testALineWithoutWritingIsZero(): void {

		$this->today();
		$this->setHasVat(TRUE);

		if($this->prepare()['referenceTotals'] === NULL) {
			$this->assertEquals(0, count(array_filter(iterator_to_array($this->prepare()['cProjectionLine']), fn(ProjectionLine $e) => $e['chosen'] !== NULL and $e['chosen']['source'] === SourceLib::ACCOUNTING)), 'une comptabilité vide ne préremplit rien');
		}

		$this->write($this->financialYear2025(), '6061', \journal\Operation::DEBIT, 1000.0, '2025-06-15');

		$eProjection = $this->prepare();

		foreach($eProjection['cProjectionLine'] as $line => $eProjectionLine) {
			$this->assertTrue($eProjectionLine['value'] !== NULL, $line.' a une valeur');
		}

		$this->assertEquals(0.0, $eProjection['cProjectionLine'][ProjectionLine::EMPLOYEE_PROFIT_SHARING]['value'] ?? NULL, 'la participation des salariés, que le décor ne porte pas, vaut zéro');

	}

	/**
	 * Les fonds dédiés se lisent sur le seul exercice qui contient la veille de la période, à-nouveau
	 * compris : sommer 2024 et 2025 compterait deux fois ce que l'à-nouveau a reporté.
	 */
	public function testDedicatedFundsReadTheOpeningBalance(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setFinancialYears(['plan' => \financialYear\FinancialYear::ASSOCIATION]);

		$before = $this->prepare()['dedicatedFundsSource']['amount'];

		$this->operations($this->financialYearByYear('2024'), [
			['194', \journal\Operation::CREDIT, 3000.0],
			['6894', \journal\Operation::DEBIT, 3000.0],
		], '2024-12-31');

		// L'à-nouveau de 2025 reporte le solde de 2024
		$this->operations($this->financialYear2025(), [
			['194', \journal\Operation::CREDIT, 3000.0],
			['890', \journal\Operation::DEBIT, 3000.0],
		], '2025-01-01');

		$this->operations($this->financialYear2025(), [
			['194', \journal\Operation::DEBIT, 1000.0],
			['7894', \journal\Operation::CREDIT, 1000.0],
		], '2025-09-01');

		$eProjection = $this->prepare();

		$this->assertTrue(in_array(ProjectionLine::DEDICATED_FUNDS_USE, $eProjection['lines']), 'le plan associatif montre les fonds dédiés');
		$this->assertEquals(round($before + 2000.0, 2), $eProjection['dedicatedFundsSource']['amount'], 'le solde du 19 au 31/12/2025, à-nouveau compris, une seule fois');
		$this->assertEquals(SourceLib::DEDICATED_FUNDS, $eProjection['cProjectionLine'][ProjectionLine::DEDICATED_FUNDS_USE]['chosen']['source'], 'l\'utilisation des fonds dédiés part du solde');
		$this->assertEquals(0.0, $eProjection['cProjectionLine'][ProjectionLine::DEDICATED_FUNDS_REPORT]['value'], 'le report est à zéro tant qu\'il n\'est pas saisi');

	}

	/**
	 * Le prévisionnel des ventes de la production, à la quantité prévue, d'après la saison de la période.
	 * Une fois Ventes saisie, un changement du prévisionnel ne la bouge plus : la ligne le signale (critère
	 * 2 du besoin, mot pour mot).
	 */
	public function testTheProductionForecast(): void {

		$this->today();
		$this->setHasVat(FALSE);

		$ePlant = new \plant\Plant([
			'name' => 'Espèce du prévisionnel '.uniqid(),
			'structure' => \structure\Structure::getConnected(),
			'cycle' => \plant\Plant::ANNUAL,
		]);

		\plant\PlantLib::create($ePlant);

		$before = $this->prepare()['forecastSource']['amount'] ?? 0.0;

		// Sans build() : le prévisionnel de production se saisit ligne à ligne à l'écran, le cas veut d'un
		// coup la quantité, les prix et les parts qu'une saisie aurait posés
		$eForecast = new \plant\Forecast([
			'structure' => \structure\Structure::getConnected(),
			'season' => 2026,
			'plant' => $ePlant,
			'unit' => \plant\Forecast::KG,
			'quantity' => 100,
			'proPart' => 50,
			'proPrice' => 2.0,
			'privatePart' => 50,
			'privatePrice' => 4.0,
		]);

		\plant\ForecastLib::create($eForecast);

		$eProjection = $this->prepare();

		$this->assertEquals(round($before + 300.0, 2), $eProjection['forecastSource']['amount'], '100 kg, moitié à 2 €, moitié à 4 €');
		$this->assertEquals(SourceLib::FORECAST, $eProjection['cProjectionLine'][ProjectionLine::SALES]['chosen']['source'], 'les ventes partent du prévisionnel de production');

		$this->assertEquals([], $this->enter(ProjectionLine::SALES, ['amount' => '1000']), 'Ventes se saisit');

		// Sans build() : la quantité se saisit à l'écran de production, case par case ; le cas ne veut que la nouvelle
		$eForecast['quantity'] = 200;
		\plant\ForecastLib::update($eForecast, ['quantity']);

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::SALES];

		$this->assertEquals(1000.0, $eProjectionLine['value'], 'la saisie ne suit pas le prévisionnel');
		$this->assertEquals(round($before + 600.0, 2), $eProjectionLine['calculated'], 'le calcul suit les 200 kg');
		$this->assertTrue($eProjectionLine['isChanged'], 'la ligne signale le changement');

	}

	/**
	 * Un prévisionnel des ventes qui ne porte aucune quantité ne prévoit aucune vente : il compte comme
	 * absent, et Ventes prend la source suivante (décision du 2026-10-20). Une seule quantité le rend.
	 */
	public function testAForecastWithoutQuantity(): void {

		$this->today();
		$this->setHasVat(FALSE);

		if($this->assertDecorPresent($this->prepare()['forecastSource'] === NULL, 'aucun prévisionnel des ventes chiffré sur 2026 chez F1') === FALSE) {
			return;
		}

		$ePlant = new \plant\Plant([
			'name' => 'Espèce sans quantité '.uniqid(),
			'structure' => \structure\Structure::getConnected(),
			'cycle' => \plant\Plant::ANNUAL,
		]);

		\plant\PlantLib::create($ePlant);

		// Sans build() : le prévisionnel des ventes se saisit case par case, le cas veut des prix sans quantité
		$eForecast = new \plant\Forecast([
			'structure' => \structure\Structure::getConnected(),
			'season' => 2026,
			'plant' => $ePlant,
			'unit' => \plant\Forecast::KG,
			'quantity' => NULL,
			'proPart' => 50,
			'proPrice' => 2.0,
			'privatePart' => 50,
			'privatePrice' => 4.0,
		]);

		\plant\ForecastLib::create($eForecast);

		$eProjection = $this->prepare();

		$chosen = $eProjection['cProjectionLine'][ProjectionLine::SALES]['chosen'];

		$this->assertEquals(NULL, $eProjection['forecastSource'], 'des prix sans quantité ne font pas un prévisionnel des ventes');
		$this->assertTrue($chosen === NULL or $chosen['source'] !== SourceLib::FORECAST, 'Ventes passe à la source suivante');
		$this->assertFalse(array_key_exists(SourceLib::FORECAST, $eProjection['cProjectionLine'][ProjectionLine::SALES]['sources']), 'et ne le propose pas dans « Changer »');

		// Sans build() : la quantité se saisit à l'écran de production ; le cas ne veut qu'elle
		$eForecast['quantity'] = 10;
		\plant\ForecastLib::update($eForecast, ['quantity']);

		$this->assertEquals(SourceLib::FORECAST, $this->prepare()['cProjectionLine'][ProjectionLine::SALES]['chosen']['source'], 'une quantité le rend à Ventes');

	}

	/**
	 * Des quantités sans prix ne prévoient pas davantage de vente : un total à 0 € compte comme absent, et
	 * Ventes prend la source suivante. Un prix le rend, et 0 € reste possible en saisie.
	 */
	public function testAForecastWithoutPrice(): void {

		$this->today();
		$this->setHasVat(FALSE);

		if($this->assertDecorPresent($this->prepare()['forecastSource'] === NULL, 'aucun prévisionnel des ventes chiffré sur 2026 chez F1') === FALSE) {
			return;
		}

		$ePlant = new \plant\Plant([
			'name' => 'Espèce sans prix '.uniqid(),
			'structure' => \structure\Structure::getConnected(),
			'cycle' => \plant\Plant::ANNUAL,
		]);

		// Sans build() : une espèce se crée à l'écran de la bibliothèque, le cas ne veut qu'une espèce neuve que rien ne prévoit
		\plant\PlantLib::create($ePlant);

		// Sans build() : le prévisionnel des ventes se saisit case par case, le cas veut une quantité sans prix
		$eForecast = new \plant\Forecast([
			'structure' => \structure\Structure::getConnected(),
			'season' => 2026,
			'plant' => $ePlant,
			'unit' => \plant\Forecast::KG,
			'quantity' => 100,
			'proPart' => 50,
			'proPrice' => NULL,
			'privatePart' => 50,
			'privatePrice' => NULL,
		]);

		\plant\ForecastLib::create($eForecast);

		$eProjection = $this->prepare();

		$chosen = $eProjection['cProjectionLine'][ProjectionLine::SALES]['chosen'];

		$this->assertEquals(NULL, $eProjection['forecastSource'], 'des quantités sans prix ne font pas un prévisionnel des ventes');
		$this->assertTrue($chosen === NULL or $chosen['source'] !== SourceLib::FORECAST, 'Ventes passe à la source suivante');
		$this->assertFalse(array_key_exists(SourceLib::FORECAST, $eProjection['cProjectionLine'][ProjectionLine::SALES]['sources']), 'et ne le propose pas dans « Changer »');

		$this->assertEquals([], $this->enter(ProjectionLine::SALES, ['amount' => 0, 'variationPercent' => '']), 'une structure qui ne prévoit aucune vente saisit 0 €');
		$this->assertEquals(0.0, $this->prepare()['cProjectionLine'][ProjectionLine::SALES]['amount'], 'et la saisie garde 0 €');

		// Sans build() : le prix se saisit à l'écran de production ; le cas ne veut que lui
		$eForecast['proPrice'] = 2.0;
		\plant\ForecastLib::update($eForecast, ['proPrice']);

		$eProjection = $this->prepare();

		// Seul le prix professionnel est renseigné : les 100 kg lui sont vendus, quelle que soit la part enregistrée
		// (`Forecast::getSalesPart()`)
		$this->assertEquals(200.0, $eProjection['forecastSource']['amount'], '100 kg aux professionnels à 2 €');

	}

	/**
	 * Le prix aux particuliers du prévisionnel des ventes se saisit TVA comprise : chez une structure
	 * redevable, la part aux particuliers se ramène hors taxes au taux réduit français, quel que soit le taux par
	 * défaut de ses ventes (décidé le 2026-12-02), et la part aux professionnels, saisie hors taxes, ne bouge pas.
	 */
	public function testTheProductionForecastExcludesVat(): void {

		$this->today();
		$eStructure = \structure\Structure::getConnected();

		// Sans build() : le taux par défaut se règle à l'écran des ventes, qui l'aligne sur les produits ; le cas veut un taux
		// par défaut qui n'est pas le réduit, pour montrer qu'il ne compte pas
		\selling\Configuration::model()->whereStructure($eStructure)->update(['defaultVat' => 4]);
		\selling\ConfigurationLib::forget($eStructure);

		$this->assertEquals(5.5, \plant\ForecastLib::getPrivateVatRate($eStructure, TRUE), 'le taux réduit, et non les 20 % par défaut des ventes');
		$this->assertEquals(0.0, \plant\ForecastLib::getPrivateVatRate($eStructure, FALSE), 'rien à retirer chez un non redevable');
		$this->assertEquals(0.0, \plant\ForecastLib::getPrivateVatRate($eStructure, NULL), 'ni sans réponse');

		$this->setHasVat(TRUE);

		$ePlant = new \plant\Plant([
			'name' => 'Espèce du prévisionnel '.uniqid(),
			'structure' => $eStructure,
			'cycle' => \plant\Plant::ANNUAL,
		]);

		\plant\PlantLib::create($ePlant);

		$before = $this->prepare()['forecastSource']['amount'] ?? 0.0;

		// Sans build() : comme au cas précédent, la quantité, les prix et les parts d'un coup
		$eForecast = new \plant\Forecast([
			'structure' => $eStructure,
			'season' => 2026,
			'plant' => $ePlant,
			'unit' => \plant\Forecast::KG,
			'quantity' => 100,
			'proPart' => 50,
			'proPrice' => 2.0,
			'privatePart' => 50,
			'privatePrice' => 4.22,
		]);

		\plant\ForecastLib::create($eForecast);

		$this->assertEquals(round($before + 100.0 + 200.0, 2), $this->prepare()['forecastSource']['amount'], '50 kg à 2 € HT aux professionnels, 50 kg à 4,22 € TTC, soit 4 € HT, aux particuliers');

		\selling\ConfigurationLib::forgetAll();

	}

	/**
	 * Sans réponse sur la redevabilité, rien ne se calcule : la page pose la question. Une période qui
	 * commence avant le premier changement daté est aussi sans réponse, sauf quand le premier exercice
	 * commence dans la période : la redevabilité se lit alors à son début.
	 */
	public function testTheVatQuestion(): void {

		$this->today();
		$eStructure = \structure\Structure::getConnected();
		$cFinancialYear = \financialYear\FinancialYearLib::getAll();

		$this->setHasVat(NULL);
		$cConfigurationHistory = \structure\ConfigurationHistoryLib::getByField($eStructure, 'hasVat');

		$this->assertEquals(NULL, ProjectionLib::getHasVat($eStructure, self::START, '2026-12-31', $cFinancialYear, $cConfigurationHistory), 'pas encore répondu');

		$this->setHasVat(TRUE);

		// Sans build() : l'historique se pose daté, ce que seul l'écran de la TVA fait, une modification après l'autre
		$eConfigurationHistory = new \structure\ConfigurationHistory([
			'structure' => $eStructure,
			'field' => 'hasVat',
			'value' => ['hasVat' => TRUE],
			'effectiveAt' => '2026-03-01',
		]);

		\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);
		$cConfigurationHistory = \structure\ConfigurationHistoryLib::getByField($eStructure, 'hasVat');

		$this->assertEquals(NULL, ProjectionLib::getHasVat($eStructure, self::START, '2026-12-31', $cFinancialYear, $cConfigurationHistory), 'avant le premier changement daté, en cours d\'un exercice déjà tenu');
		$this->assertEquals(TRUE, ProjectionLib::getHasVat($eStructure, '2027-01-01', '2027-12-31', $cFinancialYear, $cConfigurationHistory), 'après');

		$firstFrom = fn(string $startDate) => new \Collection([new \financialYear\FinancialYear(['startDate' => $startDate])]);

		$this->assertEquals(TRUE, ProjectionLib::getHasVat($eStructure, self::START, '2026-12-31', $firstFrom('2026-03-01'), $cConfigurationHistory), 'le premier exercice commence avec la réponse, dans la période');
		$this->assertEquals(NULL, ProjectionLib::getHasVat($eStructure, self::START, '2026-12-31', $firstFrom(self::START), $cConfigurationHistory), 'le premier exercice commence avec la période, avant la réponse');
		$this->assertEquals(NULL, ProjectionLib::getHasVat($eStructure, self::START, '2026-12-31', $firstFrom('2027-03-01'), $cConfigurationHistory), 'le premier exercice commence après la période');
		$this->assertEquals(NULL, ProjectionLib::getHasVat($eStructure, self::START, '2026-12-31', new \Collection(), $cConfigurationHistory), 'sans exercice');

	}

	/** L'écart se lit en pourcentage, en euros quand un pourcentage ne se lit plus ou quand on le demande. */
	public function testTheVariation(): void {

		$this->assertEquals(['type' => 'percent', 'value' => 10.0, 'good' => TRUE], ProjectionLib::getVariation(1100.0, 1000.0), 'en pourcentage');
		$this->assertEquals(['type' => 'percent', 'value' => 10.0, 'good' => FALSE], ProjectionLib::getVariation(1100.0, 1000.0, FALSE), 'une charge qui monte');
		$this->assertEquals(['type' => 'amount', 'value' => 100.0, 'good' => TRUE], ProjectionLib::getVariation(1100.0, 1000.0, inAmount: TRUE), 'en euros sur demande');
		$this->assertEquals(['type' => 'amount', 'value' => 300.0, 'good' => TRUE], ProjectionLib::getVariation(200.0, -100.0), 'en euros depuis un montant négatif');
		$this->assertEquals(['type' => 'amount', 'value' => 1.0, 'good' => TRUE], ProjectionLib::getVariation(0.6, 0.4, inAmount: TRUE), 'entre les montants arrondis, jamais nul');
		$this->assertEquals(['type' => 'amount', 'value' => 0.0, 'good' => NULL], ProjectionLib::getVariation(1000.4, 1000.0), 'un écart nul quand les deux s\'affichent pareil');
		$this->assertEquals(['type' => 'amount', 'value' => 0.0, 'good' => NULL], ProjectionLib::getVariation(1.0, 1.4), 'un écart nul entre deux montants qui s\'affichent pareil, jamais un pourcentage');
		$this->assertEquals(['type' => 'percent', 'value' => 0.0, 'good' => NULL], ProjectionLib::getVariation(10000.0, 10001.0), 'un pourcentage arrondi à zéro, ni bon ni mauvais');
		$this->assertEquals(['type' => 'percent', 'value' => 0.0, 'good' => NULL], ProjectionLib::getVariation(1000000.0, 1004000.0), 'un pourcentage arrondi à zéro, quel que soit l\'écart en euros');
		$this->assertEquals(['type' => 'percent', 'value' => 0.0, 'good' => NULL], ProjectionLib::getVariation(10001.0, 10000.0, FALSE), 'un écart nul dans l\'autre sens, sans -0');
		$this->assertEquals(NULL, ProjectionLib::getVariation(0.0, 0.0), 'rien à comparer sur une ligne à zéro des deux côtés');
		$this->assertEquals(NULL, ProjectionLib::getVariation(0.4, -0.3), 'rien à comparer sur deux montants qui s\'affichent à zéro');

		// La colonne Écart : la case vide, « = » et « 0 % » sans ton se distinguent à l'œil, et chacun dit un cas différent
		$ui = new class extends \projection\ProjectionUi {
			public function variation(?array $variation): string {
				return $this->getVariation($variation);
			}
		};

		$this->assertEquals('', $ui->variation(ProjectionLib::getVariation(0.0, 0.0)), 'une ligne à zéro des deux côtés garde sa case vide');
		$this->assertEquals('<span class="util-variation">=</span>', $ui->variation(ProjectionLib::getVariation(10000.0, 10000.0)), 'deux montants égaux écrivent « = »');
		$this->assertEquals('<span class="util-variation">0&nbsp;%</span>', $ui->variation(ProjectionLib::getVariation(1000000.0, 1004000.0)), 'un pourcentage arrondi à zéro écrit « 0 % » sans ton');
		$this->assertEquals(NULL, ProjectionLib::getVariation(NULL, 1000.0), 'rien sans montant');

	}

	/**
	 * Le poste que montre Paramétrage : celui que l'adresse demande, sinon le premier dont un calcul a
	 * changé, même placé après un poste qui attend une saisie, sinon celui-ci, sinon les ventes. Les
	 * postes se posent en mémoire : la règle ne lit que leurs compteurs.
	 */
	public function testTheSelectedGroup(): void {

		$groups = array_fill_keys(ProjectionSetting::SETTINGS_GROUPS, ['changed' => 0, 'missing' => 0]);

		$eProjection = new Projection([
			'settingsGroups' => $groups,
			'missingGroup' => NULL,
		]);

		$this->assertEquals(ProjectionSetting::SELL, ProjectionLib::getSelectedGroup($eProjection, NULL), 'rien à reprendre : les ventes');
		$this->assertEquals(ProjectionSetting::COSTS, ProjectionLib::getSelectedGroup($eProjection, ProjectionSetting::COSTS), 'le poste demandé');

		$eProjection['settingsGroups'][ProjectionSetting::GRANTS]['missing'] = 1;
		$eProjection['missingGroup'] = ProjectionSetting::GRANTS;

		$this->assertEquals(ProjectionSetting::GRANTS, ProjectionLib::getSelectedGroup($eProjection, NULL), 'le premier poste qui attend une saisie');

		$eProjection['settingsGroups'][ProjectionSetting::LABOUR]['changed'] = 2;

		$this->assertEquals(ProjectionSetting::LABOUR, ProjectionLib::getSelectedGroup($eProjection, NULL), 'un calcul changé passe avant une saisie qui attend');
		$this->assertEquals(ProjectionSetting::OTHER, ProjectionLib::getSelectedGroup($eProjection, ProjectionSetting::OTHER), 'la demande passe avant tout');

		$eProjection['settingsGroups'][ProjectionSetting::LABOUR]['changed'] = 0;
		$eProjection['settingsGroups'][ProjectionSetting::TREASURY]['changed'] = 1;

		$this->assertEquals(ProjectionSetting::TREASURY, ProjectionLib::getSelectedGroup($eProjection, NULL), 'un solde d\'ouverture au calcul changé ouvre la trésorerie');

	}

	/**
	 * Le menu dit « à estimer » pour tout poste qui n'a pas de valeur, et un montant pour les autres, sauf
	 * pour le dernier, qui se lit en solde signé dans sa tête. Le décor F1 n'écrit rien sur les comptes du
	 * dernier poste : les deux actions y passent de « à estimer » à une saisie, puis reviennent. Les autres
	 * cas se posent en mémoire.
	 */
	public function testTheGroupMenuValue(): void {

		$eProjection = new Projection([
			'settingsGroups' => array_fill_keys(ProjectionSetting::SETTINGS_GROUPS, ['value' => NULL, 'isTreasury' => FALSE, 'isInvestment' => FALSE, 'missing' => 0]),
		]);

		$this->assertTrue(ProjectionUi::hasGroupMenuValue($eProjection, ProjectionSetting::SELL), 'un poste sans valeur est à estimer');
		$this->assertTrue(ProjectionUi::hasGroupMenuValue($eProjection, ProjectionSetting::OTHER), 'le dernier aussi');

		$eProjection['settingsGroups'][ProjectionSetting::SELL]['value'] = 1000.0;
		$eProjection['settingsGroups'][ProjectionSetting::OTHER]['value'] = 5435.0;

		$this->assertTrue(ProjectionUi::hasGroupMenuValue($eProjection, ProjectionSetting::SELL), 'un poste estimé montre son montant');
		$this->assertFalse(ProjectionUi::hasGroupMenuValue($eProjection, ProjectionSetting::OTHER), 'le dernier, estimé, n\'en montre pas');

		$eProjection['settingsGroups'][ProjectionSetting::OTHER]['value'] = 0.0;

		$this->assertFalse(ProjectionUi::hasGroupMenuValue($eProjection, ProjectionSetting::OTHER), 'zéro est une valeur, pas une estimation qui manque');

		$eProjection['settingsGroups'][ProjectionSetting::OTHER]['value'] = NULL;

		$this->assertTrue(ProjectionUi::hasGroupMenuValue($eProjection, ProjectionSetting::OTHER), 'remis sans valeur, il redevient à estimer');

		$eProjection['settingsGroups'][ProjectionSetting::TREASURY]['isTreasury'] = TRUE;

		$this->assertFalse(ProjectionUi::hasGroupMenuValue($eProjection, ProjectionSetting::TREASURY), 'la trésorerie n\'a pas de total à montrer');

		$eProjection['settingsGroups'][ProjectionSetting::TREASURY]['missing'] = 1;

		$this->assertTrue(ProjectionUi::hasGroupMenuValue($eProjection, ProjectionSetting::TREASURY), 'elle dit seulement qu\'une ligne attend sa saisie');

		$this->today();
		$this->setHasVat(TRUE);

		$this->assertTrue(ProjectionUi::hasGroupMenuValue($this->prepare(), ProjectionSetting::OTHER), 'sans écriture sur ses comptes, le dernier poste de F1 est à estimer');

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::OTHER_INCOME, 'amount' => '5435'], $dataView), 'la saisie du dernier poste part');
		$this->assertFalse(ProjectionUi::hasGroupMenuValue($dataView->eProjection, ProjectionSetting::OTHER), 'la réponse retire sa valeur du menu');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doResetLine', ['start' => '2026-01', 'line' => ProjectionLine::OTHER_INCOME], $dataView), 'le retour au calcul part');
		$this->assertTrue(ProjectionUi::hasGroupMenuValue($dataView->eProjection, ProjectionSetting::OTHER), 'la réponse remet « à estimer »');

	}

	/**
	 * L'en-tête de Résultat sur F1, dont la période de 2026 n'a aucune valeur avant les saisies du cas : ce
	 * qui sort se lit par poste, le travail séparé entre ses deux lignes, et les parts gardées font ce qui
	 * sort à l'euro près, le reste des charges à 0,30 € en moins.
	 */
	public function testTheShare(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$entries = [
			ProjectionLine::SALES => '10000',
			ProjectionLine::GRANTS => '500',
			ProjectionLine::PURCHASES => '3000',
			ProjectionLine::SALARIES => '2000',
			ProjectionLine::OPERATOR_REMUNERATION => '1500',
			ProjectionLine::OTHER_EXPENSES => '0.30',
		];

		foreach($entries as $line => $amount) {
			$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => $line, 'amount' => $amount]), 'la saisie part');
		}

		$eProjection = $this->prepare();

		$this->assertEquals([ProjectionSetting::PURCHASES, ProjectionSetting::LABOUR, ProjectionSetting::LABOUR], array_column($eProjection['share']['outParts'], 'group'), 'les achats, puis les deux lignes du travail, sans le reste des charges à 0,30 €');
		$share = $eProjection['share'];

		$this->assertEquals(round($eProjection['products'], 2), $share['in'], 'ce qui rentre, ce sont les produits');
		$this->assertEquals(round($eProjection['charges'], 2), $share['out'], 'ce qui sort, ce sont les charges');

		$cProjectionLine = $eProjection['cProjectionLine'];

		$labour = array_sum(array_column(array_filter($share['outParts'], fn(array $part) => $part['group'] === ProjectionSetting::LABOUR), 'value'));
		$this->assertEquals(round($eProjection['groups'][ProjectionSetting::LABOUR]['value']), round($labour), 'les salaires et l\'exploitant font le travail');
		$this->assertEquals(round($cProjectionLine[ProjectionLine::SALARIES]['value'] + $cProjectionLine[ProjectionLine::OPERATOR_REMUNERATION]['value']), round($eProjection['groups'][ProjectionSetting::LABOUR]['value']), 'et le travail n\'a pas d\'autre ligne');

		$this->assertEquals(round($share['out']), round(array_sum(array_column($share['outParts'], 'value'))), 'les parts gardées font ce qui sort');

		$scale = max($share['in'], $share['out']);

		foreach($share['outParts'] as $part) {
			$this->assertEquals(round($part['value'] / $scale * 100, 2), $part['width'], 'une part se rapporte au plus grand des deux montants');
		}

		$this->assertEquals(round($share['in'] / $scale * 100, 2), $share['inWidth'], 'ce qui rentre aussi');
		$this->assertTrue($share['hasOperator'], 'la part de l\'exploitant est dans la barre');

	}

	/**
	 * Les règles de l'en-tête, sur un prévisionnel posé en mémoire : une part qui s'affiche « 0 € » ne se
	 * dessine pas, une part négative non plus, et le bénéfice se décide sur le montant affiché.
	 */
	public function testTheShareRules(): void {

		$prepareShare = new \ReflectionMethod(ProjectionLib::class, 'prepareShare');

		$build = function(array $groups, array $lines, float $products, float $charges): Projection {

			$cProjectionLine = new \Collection();

			foreach([ProjectionLine::SALARIES, ProjectionLine::OPERATOR_REMUNERATION] as $line) {
				$cProjectionLine[$line] = new ProjectionLine(['line' => $line, 'value' => $lines[$line] ?? NULL]);
			}

			return new Projection([
				'products' => $products,
				'charges' => $charges,
				'result' => round($products - $charges, 2),
				'groups' => array_map(fn(?float $value) => ['value' => $value], $groups + array_fill_keys(ProjectionSetting::GROUPS, NULL)),
				'cProjectionLine' => $cProjectionLine,
			]);

		};

		$eProjection = $build(
			[ProjectionSetting::SELL => 1000.0, ProjectionSetting::GRANTS => 0.4, ProjectionSetting::PURCHASES => 600.0, ProjectionSetting::COSTS => 0.3, ProjectionSetting::LABOUR => 300.0],
			[ProjectionLine::SALARIES => 0.2, ProjectionLine::OPERATOR_REMUNERATION => 299.8],
			1000.4,
			900.5
		);
		$prepareShare->invoke(NULL, $eProjection);
		$share = $eProjection['share'];

		$this->assertEquals([ProjectionSetting::SELL => 1000.0], $share['inParts'], 'des aides qui s\'affichent « 0 € » et aucun autre produit ne se détaillent pas');
		$this->assertEquals([[ProjectionSetting::PURCHASES, NULL], [ProjectionSetting::LABOUR, ProjectionLine::OPERATOR_REMUNERATION]], array_map(fn(array $part) => [$part['group'], $part['line']], $share['outParts']), 'les frais et les salaires à « 0 € » ne se dessinent pas, ni un reste des charges à 0,20 €');
		$this->assertEquals(60.0, $share['outParts'][0]['width'], 'les largeurs se rapportent aux parts dessinées de ce qui rentre, la plus grande somme');
		$this->assertTrue($share['hasCharges'], 'des charges sont connues');
		$this->assertTrue($share['hasOperator'], 'dont celle de l\'exploitant');

		$eProjection = $build([ProjectionSetting::SELL => 100.0, ProjectionSetting::GRANTS => 5000.0], [], 5100.0, 0.0);
		$prepareShare->invoke(NULL, $eProjection);

		$this->assertFalse($eProjection['share']['hasCharges'], 'sans aucune charge');
		$this->assertEquals([], $eProjection['share']['outParts'], 'rien ne sort');

		$eProjection = $build([ProjectionSetting::SELL => 100.0, ProjectionSetting::PURCHASES => 100.4], [], 100.0, 100.4);
		$prepareShare->invoke(NULL, $eProjection);

		$this->assertTrue($eProjection['share']['isProfit'], 'une perte de 0,40 € s\'affiche « 0 € » : ce n\'est pas une perte');

		$eProjection = $build([ProjectionSetting::SELL => 100.0, ProjectionSetting::PURCHASES => 100.6], [], 100.0, 100.6);
		$prepareShare->invoke(NULL, $eProjection);

		$this->assertFalse($eProjection['share']['isProfit'], 'une perte de 0,60 € s\'affiche « 1 € »');

		// Des achats négatifs par une variation de stock : 29 100 € sortent, mais la barre en dessine 41 100 €
		$eProjection = $build(
			[ProjectionSetting::SELL => 34000.0, ProjectionSetting::PURCHASES => -12000.0, ProjectionSetting::COSTS => 20000.0, ProjectionSetting::LABOUR => 21100.0],
			[ProjectionLine::SALARIES => 21100.0],
			34000.0,
			29100.0
		);
		$prepareShare->invoke(NULL, $eProjection);
		$share = $eProjection['share'];

		$this->assertEquals([-12000.0, NULL], [$share['outParts'][0]['value'], $share['outParts'][0]['width']], 'la part négative reste avec son signe, sans largeur');
		$this->assertEquals(29100.0, $share['out'], 'le montant de la rangée reste le net');
		$this->assertEquals(48.66, $share['outParts'][1]['width'], 'l\'échelle est la somme des parts positives de ce qui sort, plus grande que ce qui rentre');
		$this->assertEquals(100.0, array_sum(array_filter(array_column($share['outParts'], 'width'))), 'les parts dessinées remplissent la barre sans la dépasser');
		$this->assertEquals(82.73, $share['inWidth'], 'ce qui rentre se rapporte à la même échelle');
		$this->assertFalse($share['hasOperator'], 'sans part de l\'exploitant');
		$this->assertTrue($share['hasOutBar'], 'ce qui sort a une barre tant qu\'une part est positive');

		// Une production stockée négative rend ce qui rentre négatif
		$eProjection = $build(
			[ProjectionSetting::SELL => -131620.0, ProjectionSetting::GRANTS => 1876.0, ProjectionSetting::PURCHASES => 10000.0],
			[],
			-129744.0,
			10000.0
		);
		$prepareShare->invoke(NULL, $eProjection);
		$share = $eProjection['share'];

		$this->assertEquals(NULL, $share['inWidth'], 'ce qui rentre négatif n\'a pas de barre');
		$this->assertEquals([ProjectionSetting::SELL => -131620.0, ProjectionSetting::GRANTS => 1876.0], $share['inParts'], 'et se détaille avec son signe');
		$this->assertEquals(100.0, $share['outParts'][0]['width'], 'ce qui rentre sans barre ne compte pas dans l\'échelle : les achats, seule barre dessinée, font toute la piste');

		// Des aides plus grandes que ce qui sort, sous une entrée négative qui n'a pas de barre
		$eProjection = $build(
			[ProjectionSetting::SELL => -6000.0, ProjectionSetting::GRANTS => 5000.0],
			[],
			-1000.0,
			600.0
		);
		$prepareShare->invoke(NULL, $eProjection);
		$share = $eProjection['share'];

		$this->assertEquals(NULL, $share['inWidth'], 'ce qui rentre à -1 000 € n\'a pas de barre');
		$this->assertEquals(100.0, $share['outParts'][0]['width'], 'les 5 000 € d\'aides ne réduisent pas la seule barre dessinée');

		// Ce qui sort sans aucune part positive
		$eProjection = $build([ProjectionSetting::SELL => 34000.0, ProjectionSetting::PURCHASES => -1000.0], [], 34000.0, -1000.0);
		$prepareShare->invoke(NULL, $eProjection);
		$share = $eProjection['share'];

		$this->assertEquals([[-1000.0, NULL]], array_map(fn(array $part) => [$part['value'], $part['width']], $share['outParts']), 'les achats négatifs se lisent dans la légende, sans largeur');
		$this->assertFalse($share['hasOutBar'], 'ce qui sort n\'a pas de barre, comme ce qui rentre dans le même cas');
		$this->assertTrue($share['hasCharges'], 'mais une charge est connue');

		// Une part de 1 € pour 34 000 € de ventes s'arrondit à une largeur nulle
		$eProjection = $build([ProjectionSetting::SELL => 34000.0], [], 34000.0, 1.0);
		$prepareShare->invoke(NULL, $eProjection);
		$share = $eProjection['share'];

		$this->assertEquals([[ProjectionSetting::OTHER, 1.0, NULL]], array_map(fn(array $part) => [$part['group'], $part['value'], $part['width']], $share['outParts']), 'la part garde son montant, sans largeur');
		$this->assertFalse($share['hasOutBar'], 'et ce qui sort n\'a pas de barre');

		// Une entrée de 1 € face à 34 000 € de charges, de même
		$eProjection = $build([ProjectionSetting::SELL => 1.0, ProjectionSetting::PURCHASES => 34000.0], [], 1.0, 34000.0);
		$prepareShare->invoke(NULL, $eProjection);

		$this->assertEquals(NULL, $eProjection['share']['inWidth'], 'ce qui rentre dont la largeur s\'arrondit à zéro n\'a pas de barre');

		// Le reste des charges seul
		$eProjection = $build([ProjectionSetting::SELL => 34000.0], [], 34000.0, 600.0);
		$prepareShare->invoke(NULL, $eProjection);
		$share = $eProjection['share'];

		$this->assertEquals([ProjectionSetting::OTHER], array_column($share['outParts'], 'group'), 'le reste des charges est la seule part');
		$this->assertTrue($share['hasCharges'], 'et c\'est une charge');

	}

	/**
	 * Les actions pour l'administrateur ; une ligne saisie par l'action se relit. La page entière ne
	 * s'ouvre pas en CLI : sa vue initialise la session, qui répond par l'enveloppe d'onglet.
	 */
	public function testThePage(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::PURCHASES, 'amount' => '1234'], $dataView), 'la saisie part');
		$this->assertEquals(1234.0, $dataView->eProjection['cProjectionLine'][ProjectionLine::PURCHASES]['value'], 'la réponse porte la saisie');
		$this->assertTrue($dataView->eProjection['canUpdate'], 'l\'administrateur écrit');
		$this->assertEquals(NULL, $dataView->eProjection['monthly'], 'sans le détail mois par mois');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::PURCHASES, 'amount' => '1234', 'monthly' => 'result'], $dataView), 'une saisie depuis le détail mois par mois part');
		$this->assertEquals('result', $dataView->eProjection['monthly'], 'et la réponse y reste');
		$this->assertEquals(ProjectionSetting::PURCHASES, $dataView->eProjection['selectedGroup'], 'sur le poste de la ligne');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::PURCHASES, 'amount' => '1234', 'monthly' => 'charges'], $dataView), 'un détail inconnu');
		$this->assertEquals(NULL, $dataView->eProjection['monthly'], 'ne s\'ouvre pas');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::PURCHASES, 'amount' => '1500'], $dataView), 'une seconde saisie de la même ligne part');
		$this->assertEquals(1500.0, $dataView->eProjection['cProjectionLine'][ProjectionLine::PURCHASES]['value'], 'et remplace la première');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doResetLine', ['start' => '2026-01', 'line' => ProjectionLine::PURCHASES], $dataView), 'le retour au calcul part');
		$this->assertFalse($dataView->eProjection['cProjectionLine'][ProjectionLine::PURCHASES]['isEntered'], 'la réponse porte le calcul');

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::FLAT_RATE_REFUND, 'amount' => '10']), 'une ligne qui ne s\'affiche pas pour un redevable');

		// Un onglet resté ouvert sur une ligne saisie avant que la structure devienne redevable
		$this->setHasVat(FALSE);
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::FLAT_RATE_REFUND, 'amount' => '800']), 'le remboursement forfaitaire se saisit sans TVA');

		$this->setHasVat(TRUE);
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'projection/projection:doResetLine', ['start' => '2026-01', 'line' => ProjectionLine::FLAT_RATE_REFUND]), 'une ligne enregistrée que la période n\'affiche plus ne se rétablit pas');

		$eProjection = ProjectionLib::getByStartDate(self::START);
		$this->assertTrue(ProjectionLineLib::getByProjection($eProjection)->offsetExists(ProjectionLine::FLAT_RATE_REFUND), 'et sa saisie reste en base');

		// Une période qui n'est pas ouvrable ne retombe pas sur la première, comme le fait l'affichage
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2030-01', 'line' => ProjectionLine::PURCHASES, 'amount' => '999']), 'une saisie sur une période inconnue est refusée');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'projection/projection:doResetLine', ['start' => '2030-01', 'line' => ProjectionLine::FLAT_RATE_REFUND]), 'un retour au calcul aussi');

		$cProjectionLine = ProjectionLineLib::getByProjection(ProjectionLib::getByStartDate(self::START));
		$this->assertFalse($cProjectionLine->offsetExists(ProjectionLine::PURCHASES), 'rien n\'est saisi sur la première période, où le retour au calcul a effacé la ligne');
		$this->assertTrue($cProjectionLine->offsetExists(ProjectionLine::FLAT_RATE_REFUND), 'rien n\'y est rétabli');

	}

	/**
	 * La note d'une ligne se saisit dans la case du montant. Seule, elle laisse la ligne calculée ; avec
	 * un montant, elle l'accompagne, et vider ce montant se refuse comme sur une ligne sans note ; revenir
	 * au calcul la garde, et l'effacer d'une ligne qui ne portait qu'elle efface la ligne.
	 */
	public function testTheComment(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$this->write($this->financialYear2025(), '6061', \journal\Operation::DEBIT, 1000.0, '2025-06-15');

		$eProjectionLineBefore = $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES];

		$dataView = new \stdClass();
		$start = ['start' => '2026-01', 'line' => ProjectionLine::PURCHASES];

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', $start + ['amount' => '', 'comment' => 'Hausse des semences'], $dataView), 'une note seule part');

		$eProjectionLine = $dataView->eProjection['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertEquals('Hausse des semences', $eProjectionLine['comment'], 'la note se relit');
		$this->assertFalse($eProjectionLine['isEntered'], 'une note seule n\'est pas une saisie');
		$this->assertEquals($eProjectionLineBefore['value'], $eProjectionLine['value'], 'la ligne garde son calcul');
		$this->assertEquals(SourceLib::ACCOUNTING, $eProjectionLine['chosen']['source'], 'et son origine');
		$this->assertFalse($eProjectionLine['isChanged'], 'sans signal de changement');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', $start + ['amount' => '1234', 'comment' => 'Hausse des semences, 10 %'], $dataView), 'une note avec un montant part');

		$eProjectionLine = $dataView->eProjection['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertEquals(1234.0, $eProjectionLine['value'], 'le montant est saisi');
		$this->assertTrue($eProjectionLine['isEntered'], 'la ligne est saisie');
		$this->assertEquals('Hausse des semences, 10 %', $eProjectionLine['comment'], 'avec sa note');

		$this->assertEquals(\FailAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', $start + ['amount' => '', 'comment' => 'Hausse des semences, 10 %'], $dataView), 'vider le montant d\'une ligne saisie se refuse, même quand elle porte une note');
		$this->assertEquals(1234.0, ProjectionLineLib::getByProjection(ProjectionLib::getByStartDate(self::START))[ProjectionLine::PURCHASES]['amount'], 'et la saisie reste');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doResetLine', $start, $dataView), 'le retour au calcul part');

		$eProjectionLine = $dataView->eProjection['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertFalse($eProjectionLine['isEntered'], 'la saisie s\'efface');
		$this->assertEquals('Hausse des semences, 10 %', $eProjectionLine['comment'], 'la note reste');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', $start + ['amount' => '', 'comment' => ''], $dataView), 'la note s\'efface');
		$this->assertFalse(ProjectionLineLib::getByProjection(ProjectionLib::getByStartDate(self::START))->offsetExists(ProjectionLine::PURCHASES), 'une ligne qui ne porte plus rien disparaît');

		$this->assertEquals(\FailAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', $start + ['amount' => '', 'comment' => ''], $dataView), 'une case vide sur une ligne sans note demande un montant');

	}

	/**
	 * Saisir un mois fait passer la ligne en mois par mois : les onze autres gardent la valeur que la
	 * répartition leur donnait, et la ligne vaut leur somme (R10, R2). Elle garde le calcul du moment et
	 * signale qu'il a changé (CL-44) ; un montant de l'année remplace les mois (CL-42), une saisie au mois
	 * remplace une évolution (CL-43), et revenir au calcul efface les mois et le découpage choisi, en
	 * gardant la note (CL-45).
	 */
	public function testTheMonthsEntry(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$this->write($this->financialYear2025(), '6061', \journal\Operation::DEBIT, 1000.0, '2025-06-15');
		$this->write($this->financialYear2025(), '6061', \journal\Operation::DEBIT, 200.0, '2025-09-15');

		$eProjection = $this->prepare();
		$eProjectionLineBefore = $eProjection['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertEquals('reference', $eProjectionLineBefore['split']['type'], 'la ligne suit sa référence');

		$amounts = $this->monthsOf($eProjection, ProjectionLine::PURCHASES);
		$amounts[6] = round($amounts[6] + 500.0, 2);

		$this->assertEquals([], $this->enterMonths(ProjectionLine::PURCHASES, $amounts, 'Juin chargé'), 'les douze mois sont reçus');

		$eProjection = $this->prepare();
		$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertTrue($eProjectionLine['isMonthly'], 'la ligne passe en mois par mois');
		$this->assertTrue($eProjectionLine['isEntered'], 'elle est saisie');
		$this->assertFalse($eProjectionLine['isChanged'], 'le calcul n\'a pas bougé');
		$this->assertEquals('months', $eProjectionLine['split']['type'], 'elle se découpe comme elle a été saisie');
		$this->assertFalse($eProjectionLine['acceptSplitEqual'], 'sans choix de découpage');
		$this->assertEquals(round($eProjectionLineBefore['value'] + 500.0, 2), $eProjectionLine['value'], 'elle vaut la somme de ses mois');
		$this->assertEquals(round($eProjectionLineBefore['months']['2026-06'] + 500.0, 2), $eProjectionLine['months']['2026-06'], 'juin porte la saisie');
		$this->assertEquals($eProjectionLineBefore['months']['2026-09'], $eProjectionLine['months']['2026-09'], 'septembre garde sa répartition');
		$this->assertEquals(NULL, $eProjectionLine['amount'], 'aucun montant de l\'année');
		$this->assertEquals('Juin chargé', $eProjectionLine['comment'], 'la note accompagne les mois');
		$this->assertEquals(12, count(ProjectionLineLib::getMonthsByProjection($eProjection)[ProjectionLine::PURCHASES]), 'douze mois en base');

		// CL-44
		$this->write($this->financialYear2025(), '6061', \journal\Operation::DEBIT, 300.0, '2025-06-15');

		$eProjection = $this->prepare();
		$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertEquals(round($eProjectionLineBefore['value'] + 500.0, 2), $eProjectionLine['value'], 'la ligne ne bouge pas quand la source change');
		$this->assertTrue($eProjectionLine['isChanged'], 'elle signale le changement');
		$this->assertEquals(1, $eProjection['changed'], 'une ligne à reprendre');

		// CL-42
		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['amount' => '800']), 'un montant de l\'année est reçu');

		$eProjection = $this->prepare();
		$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertFalse($eProjectionLine['isMonthly'], 'la ligne quitte le mois par mois');
		$this->assertEquals(800.0, $eProjectionLine['value'], 'le montant fait foi');
		$this->assertEquals([], ProjectionLineLib::getMonthsByProjection($eProjection), 'les mois sont effacés');

		// CL-43
		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['variationPercent' => '10']), 'une évolution est reçue');
		$this->assertEquals([], $this->enterMonths(ProjectionLine::PURCHASES, $this->monthsOf($this->prepare(), ProjectionLine::PURCHASES), 'Juin chargé'), 'puis les mois qu\'elle donne');

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertTrue($eProjectionLine['isMonthly'], 'la ligne est mois par mois');
		$this->assertEquals(NULL, $eProjectionLine['variationPercent'], 'l\'évolution est effacée');

		// Une note effacée ne laisse pas la ligne sans sa ligne de l'année, qui porte les mois
		$eProjectionLine['comment'] = NULL;
		ProjectionLineLib::save($eProjectionLine, ['comment']);

		$eProjection = $this->prepare();

		$this->assertTrue(ProjectionLineLib::getByProjection($eProjection)->offsetExists(ProjectionLine::PURCHASES), 'la ligne de l\'année reste avec ses mois');
		$this->assertTrue($eProjection['cProjectionLine'][ProjectionLine::PURCHASES]['isMonthly'], 'et la ligne mois par mois');

		// CL-45
		$this->assertEquals([], $this->enterMonths(ProjectionLine::PURCHASES, $this->monthsOf($eProjection, ProjectionLine::PURCHASES), 'Juin chargé'), 'la note revient');

		$eProjection = $this->prepare();
		ProjectionLineLib::reset(ProjectionLineLib::getByProjection($eProjection)[ProjectionLine::PURCHASES]);

		$eProjection = $this->prepare();
		$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertFalse($eProjectionLine['isEntered'], 'revenir au calcul efface la saisie');
		$this->assertFalse($eProjectionLine['isMonthly'], 'et les mois');
		$this->assertEquals([], ProjectionLineLib::getMonthsByProjection($eProjection), 'aucun mois ne reste en base');
		$this->assertEquals('Juin chargé', $eProjectionLine['comment'], 'la note reste');

		$eProjectionLine['comment'] = NULL;
		ProjectionLineLib::save($eProjectionLine, ['comment']);

		$this->assertEquals(0, ProjectionLineLib::getByProjection($eProjection)->count(), 'la note effacée, la ligne disparaît sans laisser de mois');

	}

	/**
	 * Chaque mois exige son montant, et son refus se montre sous sa case ; un mois négatif se saisit
	 * (CL-47), et un mois que la période n'a pas ne s'enregistre pas.
	 */
	public function testTheMonthsRefusals(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$amounts = array_fill(1, ProjectionSetting::MONTHS, '100');

		$this->assertEquals(['ProjectionLine::amount.required amount[3]'], $this->enterMonths(ProjectionLine::PURCHASES, [3 => ''] + $amounts), 'un mois vidé est refusé sous sa case');

		unset($amounts[5]);
		$this->assertEquals(['ProjectionLine::amount.required amount[5]'], $this->enterMonths(ProjectionLine::PURCHASES, $amounts), 'un mois absent aussi');

		$amounts[5] = '-40';
		$this->assertEquals([], $this->enterMonths(ProjectionLine::PURCHASES, $amounts), 'un mois négatif se saisit');
		$this->assertEquals(1060.0, $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES]['value'], 'et compte dans l\'année');

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::PURCHASES, 'mode' => 'months', 'amount' => array_fill(1, 13, '50')], $dataView), 'les mois partent par la page');
		$this->assertEquals(600.0, $dataView->eProjection['cProjectionLine'][ProjectionLine::PURCHASES]['value'], 'douze mois, pas treize');
		$this->assertEquals(12, count(ProjectionLineLib::getMonthsByProjection($dataView->eProjection)[ProjectionLine::PURCHASES]), 'le treizième n\'est pas enregistré');

		$this->assertEquals(\FailAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::PURCHASES, 'mode' => 'months', 'amount' => [1 => '50']], $dataView), 'onze mois manquants se refusent');

	}

	/**
	 * Une ligne au profil de sa référence se répartit aussi à parts égales, au choix de la structure (R13),
	 * avec son calcul comme avec un montant saisi. Le choix ne se propose pas ailleurs : hors banque, sur
	 * l'échéancier des emprunts, sans profil. Choisir un découpage ou une source sur une ligne saisie ne la
	 * ressaisit pas : « le calcul a changé » reste.
	 */
	public function testTheSplitChoice(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$this->write($this->financialYear2025(), '6061', \journal\Operation::DEBIT, 1200.0, '2025-06-15');

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertTrue($eProjectionLine['acceptSplitEqual'], 'une ligne au profil de sa référence propose les parts égales');

		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['isSplitEqual' => '1']), 'le choix est reçu');

		$eProjection = $this->prepare();
		$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertEquals('equal', $eProjectionLine['split']['type'], 'la ligne se répartit à parts égales');
		$this->assertEquals('reference', $eProjectionLine['splitDefault']['type'], 'le découpage par défaut reste celui de la référence');
		$this->assertEquals(ProjectionLib::split($eProjectionLine['value'], NULL, $eProjection['months']), $eProjectionLine['months'], 'chaque mois un douzième');
		$this->assertFalse($eProjectionLine['isEntered'], 'un choix n\'est pas une saisie');

		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['amount' => '2400']), 'un montant est reçu');

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertEquals(200.0, $eProjectionLine['months']['2026-06'], 'le montant saisi se répartit aussi à parts égales');

		// Choisir n'efface pas le signal d'une saisie dont le calcul a changé
		$this->write($this->financialYear2025(), '6061', \journal\Operation::DEBIT, 300.0, '2025-06-15');

		$this->assertTrue($this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES]['isChanged'], 'le calcul a changé');

		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['isSplitEqual' => '0']), 'revenir au découpage de la référence');

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertEquals('reference', $eProjectionLine['split']['type'], 'la ligne suit de nouveau sa référence');
		$this->assertTrue($eProjectionLine['isChanged'], 'et signale toujours le changement');

		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['source' => SourceLib::ACCOUNTING]), 'choisir une source');
		$this->assertTrue($this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES]['isChanged'], 'ne ressaisit pas la ligne');

		// Ailleurs, rien à choisir
		$this->write($this->financialYear2025(), '6811', \journal\Operation::DEBIT, 1200.0, '2025-12-31');

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::DEPRECIATION];

		$this->assertFalse($eProjectionLine['acceptSplitEqual'], 'une ligne hors banque est déjà à parts égales');
		$this->assertEquals(['ProjectionLine::isSplitEqual.splitReference'], $this->enter(ProjectionLine::DEPRECIATION, ['isSplitEqual' => '1']), 'le choix y est refusé');
		$this->assertEquals([], $this->enter(ProjectionLine::DEPRECIATION, ['isSplitEqual' => '0']), 'le découpage par défaut se choisit toujours');

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::EXCEPTIONAL_PROVISIONS];

		$this->assertEquals('equal', $eProjectionLine['splitDefault']['type'], 'une ligne sans profil');
		$this->assertFalse($eProjectionLine['acceptSplitEqual'], 'ne propose pas les parts égales');

		$this->deleteLoans();
		$this->writeBankCharges();
		$this->createLoan();

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::FINANCIAL_EXPENSES];

		$this->assertEquals('loans', $eProjectionLine['split']['type'], 'les charges financières suivent l\'échéancier');
		$this->assertFalse($eProjectionLine['acceptSplitEqual'], 'qui ne se remplace pas par des parts égales');

	}

	/**
	 * Revenir au découpage par défaut d'une ligne qui ne portait que le choix des parts égales ne laisse
	 * rien en base, et le choisir sans rien d'autre n'y crée rien. Les mois saisis sont le découpage : le
	 * choix des parts égales ne leur survit pas.
	 */
	public function testTheSplitChoiceLeavesNothing(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$this->write($this->financialYear2025(), '6061', \journal\Operation::DEBIT, 1200.0, '2025-06-15');

		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['isSplitEqual' => '0']), 'le découpage par défaut, déjà le sien');
		$this->assertEquals(0, ProjectionLineLib::getByProjection(ProjectionLib::getByStartDate(self::START))->count(), 'ne crée aucune ligne');

		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['isSplitEqual' => '1']), 'les parts égales');
		$this->assertEquals(1, ProjectionLineLib::getByProjection(ProjectionLib::getByStartDate(self::START))->count(), 'créent la ligne qui les porte');

		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['isSplitEqual' => '0']), 'revenir au découpage par défaut');
		$this->assertEquals(0, ProjectionLineLib::getByProjection(ProjectionLib::getByStartDate(self::START))->count(), 'efface la ligne qui ne portait que le choix');

		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['isSplitEqual' => '1']), 'les parts égales de nouveau');
		$this->assertEquals([], $this->enterMonths(ProjectionLine::PURCHASES, array_fill(1, ProjectionSetting::MONTHS, '100')), 'puis les mois');
		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['amount' => '2400']), 'puis un montant de l\'année');

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertFalse($eProjectionLine['isSplitEqual'], 'le choix des parts égales est tombé avec les mois');
		$this->assertEquals('reference', $eProjectionLine['split']['type'], 'la ligne suit sa référence');

	}

	/** Les douze mois de la période dans son ordre, et les mois civils qu'une lecture couvre (CL-01, CL-02). */
	public function testTheMonthsOfThePeriod(): void {

		$this->assertEquals(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'], ProjectionLib::getMonths('2026-01-01'), 'une période civile');
		$this->assertEquals(['2026-10', '2026-11', '2026-12', '2027-01', '2027-02', '2027-03', '2027-04', '2027-05', '2027-06', '2027-07', '2027-08', '2027-09'], ProjectionLib::getMonths('2026-10-01'), 'une période décalée passe l\'année');

		$this->assertEquals([], ProjectionLib::getCovered(NULL, '2026-09-30'), 'sans lecture, aucun mois couvert');
		$this->assertEquals([10, 11, 12, 1, 2, 3, 4, 5, 6, 7, 8, 9], ProjectionLib::getCovered('2025-10-01', '2026-09-30'), 'douze mois');
		$this->assertEquals([4, 5, 6, 7, 8, 9], ProjectionLib::getCovered('2026-04-01', '2026-09-30'), 'une lecture commencée en avril');
		$this->assertEquals([4, 5, 6, 7, 8, 9], ProjectionLib::getCovered('2026-04-17', '2026-09-30'), 'un premier jour en cours de mois couvre son mois');
		$this->assertEquals(12, count(ProjectionLib::getCovered('2024-01-01', '2026-09-30')), 'jamais plus de douze mois');

	}

	/** Le plus long montant du compte de résultat au mois, compté comme il s'affiche, à l'euro. */
	public function testTheMonthsWidth(): void {

		$this->assertEquals(1, ProjectionLib::getMonthsWidth(new \Collection(), [], [ProjectionSetting::RESULT => -0.4]), 'un montant qui s\'arrondit à zéro s\'écrit « 0 », sans signe');
		$this->assertEquals(5, ProjectionLib::getMonthsWidth(new \Collection(), [], [ProjectionSetting::RESULT => 999.5]), 'l\'arrondi passe au millier, « 1 000 »');
		$this->assertEquals(10, ProjectionLib::getMonthsWidth(new \Collection(), [], [ProjectionSetting::RESULT => -1234567.0]), 'un séparateur par millier et le signe moins');
		$this->assertEquals(7, ProjectionLib::getMonthsWidth(new \Collection(), [ProjectionSetting::RESULT => ['2026-01' => 12.0, '2026-02' => -12345.0]], [ProjectionSetting::RESULT => 100.0]), 'un solde du mois compte autant que celui de l\'année');

		$this->today();
		$this->setHasVat(TRUE);

		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['amount' => '9996']), 'la saisie est reçue');

		$eProjection = $this->prepare();

		$this->assertEquals(6, $eProjection['monthsWidth'], 'le résultat de l\'année, « -9 996 », est le plus long');
		$this->assertFalse($eProjection['isMonthsWide'], 'six caractères tiennent sans défiler au-dessus de 992 px');

		$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['amount' => '99996']), 'la saisie est reçue');

		$eProjection = $this->prepare();

		$this->assertEquals(7, $eProjection['monthsWidth'], '« -99 996 »');
		$this->assertTrue($eProjection['isMonthsWide'], 'sept caractères défilent sous 1200 px');

	}

	/** Douze montants au centime dont la somme est la valeur, le reste au dernier mois de la période (CL-07). */
	public function testTheSplit(): void {

		$months = ProjectionLib::getMonths('2026-10-01');

		$split = ProjectionLib::split(1000.0, NULL, $months);

		$this->assertEquals(array_fill_keys(array_slice($months, 0, 11), 83.33) + ['2027-09' => 83.37], $split, '1 000 € à parts égales');
		$this->assertEquals(1000.0, round(array_sum($split), 2), 'au centime');

		$this->assertEquals(array_fill_keys(array_slice($months, 0, 11), -83.33) + ['2027-09' => -83.37], ProjectionLib::split(-1000.0, NULL, $months), 'une valeur négative, symétrique');
		$this->assertEquals(NULL, ProjectionLib::split(NULL, NULL, $months), 'sans valeur, rien');

		$weights = array_fill_keys($months, 0.0);
		$weights['2026-12'] = 0.25;
		$weights['2027-06'] = 0.75;

		$split = ProjectionLib::split(1200.0, $weights, $months);

		$this->assertEquals(300.0, $split['2026-12'], 'le quart en décembre');
		$this->assertEquals(900.0, $split['2027-06'], 'les trois quarts en juin');
		$this->assertEquals(1200.0, round(array_sum($split), 2), 'rien d\'autre');

	}

	/**
	 * Le poids de chaque mois d'après un profil civil : un mois couvert garde son montant, zéro compris,
	 * un mois absent prend la moyenne des mois couverts (Q-B1), et un profil nul ou de sens opposé rend
	 * la main aux parts égales (CL-05, CL-06).
	 */
	public function testTheWeights(): void {

		$months = ProjectionLib::getMonths('2026-01-01');
		$all = range(1, 12);

		$amounts = array_fill(1, 12, 0.0);
		$amounts[5] = 700.0;

		$weights = ProjectionLib::getWeights(ProjectionLib::getProfile($amounts, $all, $months), 700.0);

		$this->assertEquals(1.0, $weights['2026-05'], 'un seul mois porte tout');
		$this->assertEquals(0.0, array_sum($weights) - $weights['2026-05'], 'les onze autres rien');

		$amounts = array_fill(1, 12, 0.0);
		$amounts[1] = -100.0;
		$amounts[2] = 300.0;

		$weights = ProjectionLib::getWeights(ProjectionLib::getProfile($amounts, $all, $months), 200.0);

		$this->assertEquals(-0.5, $weights['2026-01'], 'un mois d\'avoirs pèse en moins');
		$this->assertEquals(1.5, $weights['2026-02'], 'et l\'autre au-delà du tout');

		$amounts = array_fill(1, 12, 0.0);
		$amounts[1] = -100.0;
		$amounts[2] = 100.0;

		$this->assertEquals(NULL, ProjectionLib::getWeights(ProjectionLib::getProfile($amounts, $all, $months), 500.0), 'un total nul, parts égales');
		$this->assertEquals(NULL, ProjectionLib::getWeights(ProjectionLib::getProfile(array_fill(1, 12, 10.0), $all, $months), -500.0), 'un profil de sens opposé, parts égales');
		$this->assertEquals(NULL, ProjectionLib::getWeights(ProjectionLib::getProfile(array_fill(1, 12, 10.0), [], $months), 500.0), 'aucun mois couvert, parts égales');

		$amounts = array_fill(1, 12, 0.0);
		$amounts[10] = 100.0;

		$weights = ProjectionLib::getWeights(ProjectionLib::getProfile($amounts, $all, ProjectionLib::getMonths('2026-10-01')), 100.0);

		$this->assertEquals(1.0, $weights['2026-10'], 'octobre sur octobre, premier mois d\'une période décalée');

		// Une référence courte : six mois couverts, d'avril à septembre, et 600 € en avril seul
		$amounts = array_fill(1, 12, 0.0);
		$amounts[4] = 600.0;

		$profile = ProjectionLib::getProfile($amounts, [4, 5, 6, 7, 8, 9], $months);

		$this->assertEquals(100.0, $profile['2026-01'], 'un mois absent prend la moyenne des six mois couverts');
		$this->assertEquals(0.0, $profile['2026-05'], 'un mois couvert sans écriture reste à zéro');

		$weights = ProjectionLib::getWeights($profile, 1200.0);

		$this->assertEquals(0.5, $weights['2026-04'], 'avril, la moitié');
		$this->assertEquals(0.0, $weights['2026-07'], 'juillet, rien');
		$this->assertEquals(round(1 / 12, 6), round($weights['2026-11'], 6), 'novembre, absent, un douzième');

		$this->assertEquals(
			['2026-01' => 100.0, '2026-02' => 100.0, '2026-03' => 100.0, '2026-04' => 600.0, '2026-05' => 0.0, '2026-06' => 0.0, '2026-07' => 0.0, '2026-08' => 0.0, '2026-09' => 0.0, '2026-10' => 100.0, '2026-11' => 100.0, '2026-12' => 100.0],
			ProjectionLib::split(1200.0, $weights, $months),
			'1 200 € sur ce profil'
		);

	}

	/**
	 * Un profil dont les mois se compensent ne sert pas de modèle : au-delà de trois fois le net en valeur
	 * absolue, la ligne passe à parts égales et le dit. Le cas est celui des achats de la 1608 mesuré le
	 * 2026-10-29 : 251 € à l'année, mais −10 458 € en avril et +11 719 € en octobre au profil.
	 */
	public function testACompensatedProfile(): void {

		$months = ProjectionLib::getMonths(self::START);

		$profile = array_fill_keys($months, 0.0);
		$profile['2026-04'] = -10458.0;
		$profile['2026-10'] = 11719.0;

		$this->assertTrue(ProjectionLib::isCompensated($profile), 'les achats de la 1608 se compensent');
		$this->assertEquals(NULL, ProjectionLib::getWeights($profile, 5000.0), 'et ne donnent pas de poids');

		$profile['2026-04'] = -100.0;
		$profile['2026-10'] = 300.0;

		$this->assertFalse(ProjectionLib::isCompensated($profile), 'un mois d\'avoirs modéré, 400 pour un net de 200, reste un modèle');

		$profile['2026-04'] = -100.0;
		$profile['2026-10'] = 150.0;

		$this->assertTrue(ProjectionLib::isCompensated($profile), '250 pour un net de 50, au-delà de trois fois');

		$this->assertFalse(ProjectionLib::isCompensated(array_fill_keys($months, 0.0)), 'un profil nul n\'est pas compensé, il est vide');

		$this->today();
		$this->setHasVat(TRUE);

		if($this->assertDecorPresent($this->prepare()['cProjectionLine'][ProjectionLine::JOINT_LOSS_SHARE]['reference'] == 0, 'aucune quote-part de perte (655) sur 2025 chez F1') === FALSE) {
			return;
		}

		$this->write($this->financialYear2025(), '655', \journal\Operation::CREDIT, 10458.0, '2025-04-15');
		$this->write($this->financialYear2025(), '655', \journal\Operation::DEBIT, 11719.0, '2025-10-15');

		$eProjection = $this->prepare();
		$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::JOINT_LOSS_SHARE];

		$this->assertEquals(1261.0, $eProjectionLine['value'], 'la ligne reprend le net de 2025');
		$this->assertEquals('compensated', $eProjectionLine['split']['type'], 'un profil compensé');
		$this->assertEquals(ProjectionLib::split(1261.0, NULL, $eProjection['months']), $eProjectionLine['months'], 'à parts égales');

	}

	/**
	 * Une ligne Ventes dont la référence se compense essaie encore le profil des ventes livrées (E1), et
	 * ne passe à parts égales que s'il se compense aussi ou s'il manque, en disant lequel des deux.
	 */
	public function testACompensatedSalesReference(): void {

		$calendar = range(1, 12);

		$compensated = array_fill_keys($calendar, 0.0);
		$compensated[4] = -10458.0;
		$compensated[10] = 11719.0;

		$delivered = array_fill_keys($calendar, 100.0);
		$delivered[7] = 1300.0;

		$split = fn(?array $salesAmounts) => ProjectionLib::getSplit(
			new Projection([
				'months' => ProjectionLib::getMonths(self::START),
				'covered' => $calendar,
				'isReferenceInvoiceDate' => FALSE,
				'referenceProfiles' => ['lines' => [ProjectionLine::SALES => $compensated]],
				'salesProfile' => ($salesAmounts === NULL) ? NULL : ['amounts' => $salesAmounts, 'covered' => $calendar],
			]),
			new ProjectionLine([
				'line' => ProjectionLine::SALES,
				'group' => ProjectionSetting::SELL,
				'value' => 2400.0,
				'chosen' => NULL,
				'bank' => TRUE,
			])
		);

		$this->assertEquals('sales', $split($delivered)['type'], 'la référence compensée cède au profil des ventes livrées');
		$this->assertEquals(1300.0, round($split($delivered)['weights']['2026-07'] * 2400.0, 2), 'et en garde le poids de juillet');

		$this->assertEquals('compensatedSales', $split($compensated)['type'], 'des ventes livrées qui se compensent aussi');
		$this->assertEquals(NULL, $split($compensated)['weights'], 'à parts égales');

		$this->assertEquals('compensated', $split(NULL)['type'], 'sans ventes livrées, la référence compensée le dit');
		$this->assertEquals(NULL, $split(NULL)['weights'], 'à parts égales');

	}

	/**
	 * Une fenêtre commencée en cours de période (réserve 1) : sans exercice clos de douze mois, la
	 * référence est la fenêtre des douze derniers mois, et elle ne couvre que ce que la comptabilité
	 * couvre. Un exercice ouvert le 01/04/2026, sans exercice avant lui, en couvre six : la mesure part de
	 * ce que la base rend pour ces six mois, et les six autres prennent leur moyenne.
	 */
	public function testAShortReference(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$eFinancialYear2026 = $this->financialYearByYear('2026');

		// La comptabilité qu'aurait une structure arrivée en avril : l'exercice de 2026 seul, ouvert le 01/04
		$eFinancialYearApril = clone $eFinancialYear2026;
		$eFinancialYearApril['startDate'] = '2026-04-01';

		$reference = ProjectionLib::getReference(new \Collection([$eFinancialYearApril['id'] => $eFinancialYearApril]), '2027-01-01');

		$this->assertEquals('2026-04-01', $reference['firstDate'], 'la référence part du premier exercice');
		$this->assertEquals(6, $reference['months'], 'six mois de comptabilité');
		$this->assertEquals([4, 5, 6, 7, 8, 9], ProjectionLib::getCovered($reference['firstDate'], $reference['endDate']), 'd\'avril à septembre');

		$cFinancialYearReference = new \Collection([$eFinancialYear2026['id'] => $eFinancialYear2026]);
		$partition = ProjectionLib::getPartition(array_keys(ProjectionSetting::LINES), \financialYear\FinancialYear::AGRICULTURAL);

		$before = SourceLib::getReferenceProfiles(SourceLib::getReferenceMonths($reference, $cFinancialYearReference), $partition, \financialYear\FinancialYear::AGRICULTURAL)['lines'][ProjectionLine::JOINT_LOSS_SHARE];

		if($this->assertDecorPresent(array_sum(array_map(abs(...), $before)) === 0.0, 'aucune quote-part de perte (655) sur 2026 chez F1') === FALSE) {
			return;
		}

		$this->write($eFinancialYear2026, '655', \journal\Operation::DEBIT, 600.0, '2026-04-10');

		$amounts = SourceLib::getReferenceProfiles(SourceLib::getReferenceMonths($reference, $cFinancialYearReference), $partition, \financialYear\FinancialYear::AGRICULTURAL)['lines'][ProjectionLine::JOINT_LOSS_SHARE];

		$this->assertEquals(600.0, $amounts[4], 'avril se lit dans la base');

		$months = ProjectionLib::getMonths('2027-01-01');
		$split = ProjectionLib::split(1200.0, ProjectionLib::getWeights(ProjectionLib::getProfile($amounts, ProjectionLib::getCovered($reference['firstDate'], $reference['endDate']), $months), 1200.0), $months);

		$this->assertEquals(600.0, $split['2027-04'], 'avril sur avril');
		$this->assertEquals([0.0, 0.0, 0.0, 0.0, 0.0], [$split['2027-05'], $split['2027-06'], $split['2027-07'], $split['2027-08'], $split['2027-09']], 'mai à septembre, couverts et vides');
		$this->assertEquals([100.0, 100.0, 100.0, 100.0, 100.0, 100.0], [$split['2027-01'], $split['2027-02'], $split['2027-03'], $split['2027-10'], $split['2027-11'], $split['2027-12']], 'les six mois absents à la moyenne');

	}

	/**
	 * Dans les quatre régimes, une ligne d'après la comptabilité se découpe comme sa référence, mois civil
	 * sur mois civil ; saisie, elle garde ce découpage. Les écritures s'ajoutent d'un régime à l'autre, la
	 * transaction étant celle de la méthode : le profil reste 300 et 900, multiplié.
	 */
	public function testTheReferenceByMonth(): void {

		$this->today();

		$this->setHasVat(TRUE);

		if($this->assertDecorPresent($this->prepare()['cProjectionLine'][ProjectionLine::JOINT_LOSS_SHARE]['reference'] == 0, 'aucune quote-part de perte (655) sur 2025 chez F1') === FALSE) {
			return;
		}

		$iteration = 0;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$iteration) {

			$label = $accountingMode.($hasVat ? ', redevable' : ', non redevable');
			$iteration++;

			$this->setFinancialYears(['accountingMode' => $accountingMode]);
			$this->setHasVat($hasVat);

			$this->write($this->financialYear2025(), '655', \journal\Operation::DEBIT, 300.0, '2025-03-12');
			$this->write($this->financialYear2025(), '655', \journal\Operation::DEBIT, 900.0, '2025-09-02');

			$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::JOINT_LOSS_SHARE];

			$expected = array_fill_keys(ProjectionLib::getMonths(self::START), 0.0);
			$expected['2026-03'] = 300.0 * $iteration;
			$expected['2026-09'] = 900.0 * $iteration;

			$this->assertEquals('reference', $eProjectionLine['split']['type'], $label.' : au profil de la référence');
			$this->assertEquals(12, $eProjectionLine['split']['covered'], $label.' : sur douze mois');
			$this->assertEquals($expected, $eProjectionLine['months'], $label.' : mars et septembre, dix mois à zéro');

		});

		$this->assertEquals([], $this->enter(ProjectionLine::JOINT_LOSS_SHARE, ['amount' => '2400']), 'la saisie est reçue');

		$months = $this->prepare()['cProjectionLine'][ProjectionLine::JOINT_LOSS_SHARE]['months'];

		$this->assertEquals([600.0, 1800.0], [$months['2026-03'], $months['2026-09']], 'une saisie à l\'année prend les poids de la référence');
		$this->assertEquals(2400.0, round(array_sum($months), 2), 'et rien ailleurs');

	}

	/**
	 * Sans exercice clos de douze mois, la référence est la fenêtre des douze derniers mois, lue à cheval
	 * sur deux exercices (CL-02).
	 */
	public function testTheReferenceWindow(): void {

		$this->today();

		$eFinancialYear2025 = $this->financialYear2025();
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		// Le même 2025 encore ouvert : aucun exercice clos ne fait alors la référence
		$eFinancialYear2025Open = clone $eFinancialYear2025;
		$eFinancialYear2025Open['status'] = \financialYear\FinancialYear::OPEN;

		$cFinancialYear = new \Collection([$eFinancialYear2026['id'] => $eFinancialYear2026, $eFinancialYear2025Open['id'] => $eFinancialYear2025Open]);

		$reference = ProjectionLib::getReference($cFinancialYear, '2027-01-01');

		$this->assertEquals(['2025-10-01', '2026-09-30', 12], [$reference['startDate'], $reference['endDate'], $reference['months']], 'la fenêtre de 2025-10 à 2026-09');

		$partition = ProjectionLib::getPartition(array_keys(ProjectionSetting::LINES), \financialYear\FinancialYear::AGRICULTURAL);
		$read = fn() => SourceLib::getReferenceProfiles(SourceLib::getReferenceMonths($reference, $cFinancialYear), $partition, \financialYear\FinancialYear::AGRICULTURAL)['lines'][ProjectionLine::JOINT_LOSS_SHARE];

		$before = $read();

		$this->write($eFinancialYear2025, '655', \journal\Operation::DEBIT, 400.0, '2025-11-05');
		$this->write($eFinancialYear2026, '655', \journal\Operation::DEBIT, 400.0, '2026-02-05');
		$this->write($eFinancialYear2025, '655', \journal\Operation::DEBIT, 999.0, '2025-08-05');

		$after = $read();

		$this->assertEquals(round($before[11] + 400.0, 2), round($after[11], 2), 'novembre 2025, sur l\'exercice 2025');
		$this->assertEquals(round($before[2] + 400.0, 2), round($after[2], 2), 'février 2026, sur l\'exercice 2026');
		$this->assertEquals(round($before[8], 2), round($after[8], 2), 'août 2025 est avant la fenêtre');

	}

	/** Une période décalée prend octobre de la référence pour son premier mois (CL-01). */
	public function testAShiftedPeriod(): void {

		$this->today();
		$this->setHasVat(TRUE);

		if($this->assertDecorPresent($this->prepare('2026-10-01')['cProjectionLine'][ProjectionLine::JOINT_LOSS_SHARE]['reference'] == 0, 'aucune quote-part de perte (655) sur 2025 chez F1') === FALSE) {
			return;
		}

		$this->write($this->financialYear2025(), '655', \journal\Operation::DEBIT, 500.0, '2025-10-20');

		$months = $this->prepare('2026-10-01')['cProjectionLine'][ProjectionLine::JOINT_LOSS_SHARE]['months'];

		$this->assertEquals('2026-10', array_key_first($months), 'la période commence en octobre');
		$this->assertEquals('2027-09', array_key_last($months), 'et finit en septembre');
		$this->assertEquals(500.0, $months['2026-10'], 'octobre de la référence sur octobre de la période');

	}

	/** Une ligne hors banque se découpe à parts égales, quelle que soit sa référence (R7, CL-31). */
	public function testTheBankFlag(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$this->write($this->financialYear2025(), '6811', \journal\Operation::DEBIT, 1200.0, '2025-12-31');

		$eProjection = $this->prepare();
		$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::DEPRECIATION];

		$this->assertEquals('equal', $eProjectionLine['split']['type'], 'les dotations, à parts égales');
		$this->assertEquals(ProjectionLib::split($eProjectionLine['value'], NULL, $eProjection['months']), $eProjectionLine['months'], 'chaque mois un douzième');

	}

	/**
	 * Dans les quatre régimes, les intérêts d'un emprunt tombent au mois de leur échéance, et le reste des
	 * charges financières au profil de la référence hors intérêts (R6).
	 */
	public function testTheLoansByMonth(): void {

		$this->today();
		$this->deleteLoans();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', redevable' : ', non redevable');

			$this->setFinancialYears(['accountingMode' => $accountingMode, 'plan' => \financialYear\FinancialYear::AGRICULTURAL]);
			$this->setHasVat($hasVat);
			$this->writeBankCharges();

			$eLoan = $this->createLoan();

			$eProjection = $this->prepare();
			$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::FINANCIAL_EXPENSES];
			$rest = $eProjection['loansSource']['accounting']['amount'];

			$outsideLoans = $eProjection['referenceProfiles']['financialExpensesOutsideLoans'];

			// Sur douze mois couverts, le reste tombe tel que la référence l'a écrit : chaque mois son montant
			if($this->assertDecorPresent(round(array_sum($outsideLoans), 2) === $rest and $outsideLoans[3] > 0, 'les charges financières hors intérêts de 2025, agios de mars compris, font le reste chez F1') === FALSE) {
				\loan\LoanLib::delete($eLoan);
				return;
			}

			$this->assertEquals('loans', $eProjectionLine['split']['type'], $label.' : au découpage de l\'échéancier');
			$this->assertEquals(77.0, round(array_sum(array_column($eProjection['loansSource']['byMonth'], 'interest')), 2), $label.' : 77 € d\'intérêts sur 2026');

			foreach($eProjection['months'] as $month) {

				$expected = $eProjection['loansSource']['byMonth'][$month]['interest'] + $outsideLoans[(int)substr($month, 5, 2)];

				$this->assertEquals(round($expected, 2), $eProjectionLine['months'][$month], $label.' : '.$month.', l\'intérêt de son échéance et les agios du même mois de 2025');

			}

			$june = $eProjectionLine['months']['2026-06'];

			$this->write($this->financialYear2025(), '6615', \journal\Operation::DEBIT, 30.0, '2025-06-15');

			$eProjection = $this->prepare();
			$months = $eProjection['cProjectionLine'][ProjectionLine::FINANCIAL_EXPENSES]['months'];

			$this->assertEquals(round($june + 30.0, 2), $months['2026-06'], $label.' : 30 € d\'agios de plus en juin 2025, en juin');
			$this->assertEquals($eProjection['cProjectionLine'][ProjectionLine::FINANCIAL_EXPENSES]['value'], round(array_sum($months), 2), $label.' : la somme des mois est la ligne');

			\loan\LoanLib::delete($eLoan);

		});

	}

	/**
	 * Sans comptabilité, une ligne saisie se découpe à parts égales, et les charges financières suivent
	 * l'échéancier.
	 */
	public function testWithoutAccounting(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->deleteLoans();

		$eLoan = $this->createLoan();

		\structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting'] = FALSE;

		try {

			$this->assertEquals([], $this->enter(ProjectionLine::PURCHASES, ['amount' => '1200']), 'la saisie est reçue');

			$eProjection = $this->prepare();

			$this->assertEquals(NULL, $eProjection['referenceProfiles'], 'aucune référence comptable');
			$this->assertEquals(array_fill_keys($eProjection['months'], 100.0), $eProjection['cProjectionLine'][ProjectionLine::PURCHASES]['months'], 'les achats, à parts égales');

			$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::FINANCIAL_EXPENSES];

			$this->assertEquals('loans', $eProjectionLine['split']['type'], 'les charges financières à l\'échéancier');
			$this->assertEquals(round($eProjection['loansSource']['byMonth']['2026-03']['interest'], 2), $eProjectionLine['months']['2026-03'], 'l\'intérêt de mars en mars');

		} finally {
			\structure\FeatureLib::forget(\structure\Structure::getConnected());
		}

		\loan\LoanLib::delete($eLoan);

	}

	/**
	 * Une référence tenue à l'engagement découpe par date de facture et le dit, sur les mêmes mois que la
	 * même référence en trésorerie : le mois d'une écriture est celui de sa date (CL-40).
	 */
	public function testTheInvoiceDate(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setFinancialYears(['accountingMode' => \financialYear\FinancialYear::ACCOUNTING, 'accountingType' => \financialYear\FinancialYear::CASH]);

		$this->write($this->financialYear2025(), '655', \journal\Operation::DEBIT, 300.0, '2025-03-12');

		$eProjectionCash = $this->prepare();

		$this->assertFalse($eProjectionCash['isReferenceInvoiceDate'], 'en trésorerie, la date de règlement');

		// Sans build() : le type de comptabilité ne se change dans le produit qu'à l'ouverture d'un exercice
		\financialYear\FinancialYear::model()->update($this->financialYear2025(), ['accountingType' => \financialYear\FinancialYear::ACCRUAL]);
		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		if($this->assertDecorPresent($this->financialYear2025()->isAccrualEnabled(), 'la porte de l\'engagement ouverte sur F1') === FALSE) {
			return;
		}

		$eProjectionAccrual = $this->prepare();
		$eProjectionLine = $eProjectionAccrual['cProjectionLine'][ProjectionLine::JOINT_LOSS_SHARE];

		$this->assertTrue($eProjectionAccrual['isReferenceInvoiceDate'], 'à l\'engagement, la date de facture');
		$this->assertTrue($eProjectionLine['split']['isInvoiceDate'], 'la ligne le dit');
		$this->assertEquals($eProjectionCash['cProjectionLine'][ProjectionLine::JOINT_LOSS_SHARE]['months'], $eProjectionLine['months'], 'les mêmes écritures, les mêmes mois');

	}

	/** Le décor ne porte aucun compte 66 sur 2025 : 40 € d'agios donnent à la ligne une source comptable, et à l'échéancier un reste. */
	private function writeBankCharges(): void {
		$this->write($this->financialYear2025(), '6615', \journal\Operation::DEBIT, 40.0, '2025-03-15');
	}

	/**
	 * Dans les quatre régimes, la ligne Charges financières part de l'échéancier dès qu'un emprunt est
	 * saisi : les intérêts de ses échéances de la période, plus les autres comptes 66 de la référence (Q2).
	 * Sans emprunt, la source n'existe pas et la ligne garde la comptabilité.
	 */
	public function testTheLoansSource(): void {

		$this->today();
		$this->deleteLoans();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', redevable' : ', non redevable');

			$this->setFinancialYears(['accountingMode' => $accountingMode, 'plan' => \financialYear\FinancialYear::AGRICULTURAL]);
			$this->setHasVat($hasVat);
			$this->writeBankCharges();

			$eProjection = $this->prepare();
			$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::FINANCIAL_EXPENSES];

			$this->assertEquals(NULL, $eProjection['loansSource'], $label.' : aucun emprunt, aucune source échéancier');
			$this->assertEquals([SourceLib::ACCOUNTING], array_keys($eProjectionLine['sources']), $label.' : la ligne n\'a que la comptabilité');

			$eLoan = $this->createLoan();

			$eProjection = $this->prepare();
			$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::FINANCIAL_EXPENSES];
			$accountingBefore = $eProjection['loansSource']['accounting']['amount'];
			$referenceBefore = $eProjectionLine['reference'];

			$this->assertEquals(77.0, $eProjection['loansSource']['interest'], $label.' : les intérêts des onze échéances de 2026');
			$this->assertEquals([SourceLib::LOANS, SourceLib::ACCOUNTING], array_keys($eProjectionLine['sources']), $label.' : l\'échéancier passe avant la comptabilité');
			$this->assertEquals(SourceLib::LOANS, $eProjectionLine['chosen']['source'], $label.' : la ligne part de l\'échéancier');
			$this->assertEquals(round(77.0 + $accountingBefore, 2), $eProjectionLine['value'], $label.' : les intérêts et le reste des charges financières');
			$this->assertEquals(12, count($eProjection['loansSource']['byMonth']), $label.' : le découpage par mois couvre la période');

			$this->write($this->financialYear2025(), '6612', \journal\Operation::DEBIT, 200.0, '2025-06-15');
			$this->write($this->financialYear2025(), '6615', \journal\Operation::DEBIT, 30.0, '2025-06-15');

			$eProjection = $this->prepare();
			$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::FINANCIAL_EXPENSES];

			$this->assertEquals(round($referenceBefore + 230.0, 2), $eProjectionLine['reference'], $label.' : la référence garde tous les comptes 66');
			$this->assertEquals(round($accountingBefore + 30.0, 2), $eProjection['loansSource']['accounting']['amount'], $label.' : les agios de 2025 dans le reste, pas les intérêts d\'emprunt, que l\'échéancier remplace');
			$this->assertEquals(round(77.0 + $accountingBefore + 30.0, 2), $eProjectionLine['value'], $label.' : la ligne suit');
			$this->assertEquals(round($referenceBefore + 230.0, 2), $eProjectionLine['sources'][SourceLib::ACCOUNTING]['amount'], $label.' : le second choix reste la comptabilité entière');

			\loan\LoanLib::delete($eLoan);

		});

	}

	/**
	 * Les comptes d'intérêts que l'échéancier remplace suivent le plan de la référence : 6611, 6612 et 6613
	 * en plan agricole, 6611 hors 66117 en plan général (`AccountSetting::LOAN_INTEREST_CLASSES_*`).
	 */
	public function testTheLoansSourceByPlan(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->deleteLoans();
		$this->writeBankCharges();
		$this->createLoan();

		$cases = [
			\financialYear\FinancialYear::AGRICULTURAL => [[['6611', 100.0], ['6613', 50.0], ['6615', 30.0]], 30.0],
			\financialYear\FinancialYear::GENERAL => [[['6611', 100.0], ['66117', 40.0], ['6612', 25.0]], 65.0],
		];

		foreach($cases as $plan => [$writes, $rest]) {

			$this->setFinancialYears(['plan' => $plan]);

			$before = $this->prepare()['loansSource']['accounting']['amount'];

			foreach($writes as [$class, $amount]) {
				$this->write($this->financialYear2025(), $class, \journal\Operation::DEBIT, $amount, '2025-06-15');
			}

			$this->assertEquals(round($before + $rest, 2), $this->prepare()['loansSource']['accounting']['amount'], 'plan '.$plan.' : seuls les comptes hors intérêts d\'emprunt restent tirés de la comptabilité');

		}

		$cLoan = \loan\LoanLib::getAll();

		$this->assertEquals(12, SourceLib::getLoans($cLoan, '2026-01-01', '2026-12-31', NULL)['months'], 'l\'échéancier seul couvre la période');
		$this->assertEquals(9, SourceLib::getLoans($cLoan, '2026-01-01', '2026-12-31', ['source' => SourceLib::ACCOUNTING, 'amount' => 30.0, 'months' => 9])['months'], 'une part comptable lue sur neuf mois se signale sur la ligne');

	}

	/**
	 * Un emprunt envisagé compte comme un signé (Q3), un emprunt soldé ne compte que ses échéances jusqu'au
	 * solde (CL-08), et des emprunts sans échéance dans la période donnent une source à zéro, prise telle
	 * quelle (CL-06).
	 */
	public function testPlannedSettledAndRepaidLoans(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->deleteLoans();
		$this->writeBankCharges();

		$eLoanRepaid = $this->createLoan(['releasedAt' => '2024-01-15', 'firstDueAt' => '2024-02-15']);

		$eProjection = $this->prepare();
		$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::FINANCIAL_EXPENSES];

		$this->assertEquals(0.0, $eProjection['loansSource']['interest'], 'un emprunt remboursé en janvier 2025 n\'a pas d\'échéance en 2026');
		$this->assertEquals(SourceLib::LOANS, $eProjectionLine['chosen']['source'], 'la source à zéro reste la première');
		$this->assertEquals($eProjection['loansSource']['accounting']['amount'], $eProjectionLine['value'], 'la ligne ne vaut plus que le reste des charges financières');

		\loan\LoanLib::delete($eLoanRepaid);

		$this->createLoan(['name' => 'Prêt serre', 'status' => \loan\Loan::PLANNED]);

		$eLoanSettled = $this->createLoan(['name' => 'Prêt tracteur']);

		$fw = new \FailWatch();

		$eLoanSettled = \loan\LoanLib::getById($eLoanSettled['id']);
		$eLoanSettled->build(['endedAt'], ['endedAt' => '2026-06-20']);
		$this->assertTrue($fw->ok(), 'l\'emprunt se solde');
		\loan\LoanLib::update($eLoanSettled, ['endedAt']);

		$this->assertEquals(127.0, $this->prepare()['loansSource']['interest'], 'les 77 € de l\'envisagé et les cinq échéances du soldé jusqu\'au 20/06, 12 + 11 + 10 + 9 + 8');

		// Recalé au 15/06 sur 6 000 € en six échéances, l'emprunt paie 6 + 5 + 4 + 3 + 2 + 1 d'intérêts sur les échéances qui suivent
		$eLoanRealigned = $this->createLoan(['name' => 'Prêt pailleuse']);

		$eRealignment = new \loan\Realignment([
			'id' => NULL,
			'loan' => \loan\LoanLib::getById($eLoanRealigned['id']),
		]);
		$eRealignment->build(\loan\RealignmentLib::getPropertiesCreate(), ['date' => '2026-06-15', 'capital' => '6000', 'rate' => '', 'dues' => '6']);
		$this->assertTrue($fw->ok(), 'l\'emprunt se recale');
		\loan\RealignmentLib::create($eRealignment);

		$this->assertEquals(198.0, $this->prepare()['loansSource']['interest'], 'les 127 € des deux premiers, puis 12 + 11 + 10 + 9 + 8 avant le recalage et 21 après');

	}

	/**
	 * CL-02 : sans emprunt saisi, un solde créditeur des 164 au 31/12/2025 se dit sur la ligne Charges
	 * financières, qui garde la comptabilité. Le solde du décor se ramène d'abord à zéro, pour que le cas
	 * mesure l'écriture qu'il pose.
	 */
	public function testTheLoansMissing(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->deleteLoans();
		$this->writeBankCharges();

		$eFinancialYear = $this->financialYear2025();

		$balance = round(-1 * \journal\OperationLib::getTotalsByAccount($eFinancialYear, [\account\AccountSetting::BANK_LOANS_CLASS])->sum('total'), 2);

		if($balance !== 0.0) {
			$this->write($eFinancialYear, '164', ($balance > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT, abs($balance), '2025-06-15');
		}

		$eProjection = $this->prepare();

		$this->assertFalse($eProjection['isLoansMissing'], 'aucun solde 164, rien à dire');
		$this->assertTrue($eProjection['cProjectionLine'][ProjectionLine::FINANCIAL_EXPENSES]['isLoansEmpty'], 'sans emprunt ni solde 164, la ligne mène tout de même aux emprunts (F2)');

		$this->write($eFinancialYear, '164', \journal\Operation::CREDIT, 5000.0, '2025-06-15');

		$eProjection = $this->prepare();
		$eProjectionLine = $eProjection['cProjectionLine'][ProjectionLine::FINANCIAL_EXPENSES];

		$this->assertTrue($eProjection['isLoansMissing'], 'un emprunt en comptabilité, aucun de saisi');
		$this->assertTrue($eProjectionLine['isLoansMissing'], 'la ligne Charges financières le dit');
		$this->assertFalse($eProjectionLine['isLoansEmpty'], 'le constat CL-02 porte déjà le lien');
		$this->assertFalse($eProjection['cProjectionLine'][ProjectionLine::PURCHASES]['isLoansMissing'], 'les autres lignes non');
		$this->assertEquals(SourceLib::ACCOUNTING, $eProjectionLine['chosen']['source'], 'la ligne garde la comptabilité');
		$this->assertEquals($eProjectionLine['reference'], $eProjectionLine['value'], 'sans chiffre déduit du solde');

		$this->createLoan();

		$eProjection = $this->prepare();

		$this->assertFalse($eProjection['isLoansMissing'], 'un emprunt saisi, plus rien à dire');
		$this->assertFalse($eProjection['isLoansEmpty'], 'la source échéancier porte le lien');

	}

	/**
	 * CL-02 sur un exercice sans à-nouveaux : l'emprunt reçu en 2025 n'a pas été reporté sur 2026, qui ne
	 * porte que ses remboursements. Le solde de fin 2025 compte comme l'aurait fait le report.
	 */
	public function testTheLoansMissingWithoutOpening(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->deleteLoans();

		$eFinancialYear2025 = $this->financialYear2025();
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$this->assertFalse(\financialYear\FinancialYearLib::hasOpeningOperations($eFinancialYear2026), 'le décor n\'a pas d\'à-nouveaux sur 2026');

		foreach([$eFinancialYear2025, $eFinancialYear2026] as $eFinancialYear) {

			$balance = round(-1 * \journal\OperationLib::getTotalsByAccount($eFinancialYear, [\account\AccountSetting::BANK_LOANS_CLASS])->sum('total'), 2);

			if($balance !== 0.0) {
				$this->write($eFinancialYear, '164', ($balance > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT, abs($balance), $eFinancialYear['startDate']);
			}

		}

		$this->write($eFinancialYear2025, '164', \journal\Operation::CREDIT, 5000.0, '2025-06-15');
		$this->write($eFinancialYear2026, '164', \journal\Operation::DEBIT, 1000.0, '2026-03-15');

		$this->assertTrue(SourceLib::hasLoansInAccounting(SourceLib::getBalanceYears(\financialYear\FinancialYearLib::getAll(), '2026-07-01')), 'les 5 000 € reçus en 2025, moins les 1 000 € remboursés en 2026');

		$this->write($eFinancialYear2026, '164', \journal\Operation::DEBIT, 4000.0, '2026-05-15');

		$this->assertFalse(SourceLib::hasLoansInAccounting(SourceLib::getBalanceYears(\financialYear\FinancialYearLib::getAll(), '2026-07-01')), 'l\'emprunt est remboursé au 30/06/2026');

	}

}
?>
