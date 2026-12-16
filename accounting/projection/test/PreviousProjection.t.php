<?php
namespace projection;

/**
 * La période qui s'enchaîne sur la précédente (lot 3, bout 10), sur F1 du décor (`ProjectionFixtureTest`) vu
 * du 19/10/2026 : la période de 2027 commence après la veille d'aujourd'hui, elle ouvre donc sur la fin du
 * prévisionnel de 2026, en reprend la TVA laissée à régler et, à défaut d'exercice qui le dise, le régime.
 *
 * Lancement : dev/test package=projection file=PreviousProjection
 */
class PreviousProjectionTest extends ProjectionFixtureTest {

	const NEXT = '2027-01-01';

	private function setVat(?string $vatSystem, ?string $vatFrequency): void {
		$this->setFinancialYears(['vatSystem' => $vatSystem, 'vatFrequency' => $vatFrequency]);
	}

	/** Le trésor qui fait foi : recalé sur la comptabilité quand il y a du réalisé, prévu sinon. */
	private function treasury(Projection $eProjection): array {
		return $eProjection['treasury']['actual'] ?? $eProjection['treasury'];
	}

	private function line(Projection $eProjection, string $line): ProjectionLine {
		return $eProjection['cProjectionLineTreasury'][$line];
	}

	/** Les sources d'ouverture tirées d'un prévisionnel. */
	private function openingProjection(Projection $eProjection): array {
		return array_values(array_filter($this->line($eProjection, ProjectionLine::OPENING_BALANCE)['sources'], fn(array $source) => $source['source'] === SourceLib::OPENING_PROJECTION));
	}

	/**
	 * Un trésor sans les lignes que portent ses rangs : la lecture réduite ne prépare pas les lignes qui ne
	 * passent pas en banque, dont la source diffère donc, et seuls les montants se comparent.
	 */
	private function numbers(mixed $value): mixed {

		if(is_array($value)) {
			return array_map(fn($item) => $this->numbers($item), array_filter($value, fn($item) => ($item instanceof \Element) === FALSE));
		}

		return $value;

	}

	/** Les règlements que le prévisionnel laisse après sa fin pour une période, sommés par mois. */
	private function after(Projection $eProjection, array $period): array {

		$months = [];

		foreach($this->treasury($eProjection)['vatPayments']['after'] as $after) {
			if($after['from'] === $period['from'] and $after['to'] === $period['to']) {
				$months[$after['month']] = round(($months[$after['month']] ?? 0.0) + $after['amount'], 2);
			}
		}

		return $months;

	}

	/** Une ligne de TVA d'avant le début montée à la main, avec la décision que le prévisionnel précédent laisse. */
	private function projectionWithDecision(array $vat, array $previous, array $settlements, float $carried, array $deposits): Projection {

		$eProjectionLine = new ProjectionLine([
			'line' => ProjectionLine::VAT_PREVIOUS,
			'value' => round(-array_sum(array_column($settlements, 1)) - $carried, 2),
			'isEntered' => FALSE,
			'chosen' => [
				'source' => SourceLib::VAT_PREVIOUS_PROJECTION,
				'settlements' => $settlements,
				'carried' => $carried,
				'deposits' => $deposits,
			],
		]);

		return new Projection([
			'startDate' => self::START,
			'endDate' => ProjectionLib::getEndDate(self::START),
			'months' => ProjectionLib::getMonths(self::START),
			'investmentVat' => array_fill_keys(ProjectionLib::getMonths(self::START), 0.0),
			'cProjectionLineTreasury' => new \Collection([ProjectionLine::VAT_PREVIOUS => $eProjectionLine]),
			'vat' => $vat + ['previous' => $previous],
		]);

	}

	private function flows(array $flows): array {
		return array_merge(array_fill_keys(ProjectionLib::getMonths(self::START), 0.0), $flows);
	}

	/** Des ventes saisies sur 2026, réparties sur l'année : chaque trimestre collecte de la TVA. */
	private function enterSales(): void {
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::SALES, 'amount' => '120000', 'variationPercent' => '', 'comment' => '']), 'les ventes de 2026 se saisissent');
	}

	/** La borne : seule la période qui commence après la veille d'aujourd'hui s'enchaîne, et sur une seule. */
	public function testTheBound(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$eProjection = $this->prepare();
		$eProjectionNext = $this->prepare(self::NEXT);

		$this->assertTrue($eProjection['eProjectionPrevious']->empty(), 'la période en cours ne s\'enchaîne pas, sa veille est passée');
		$this->assertEquals(self::START, $eProjectionNext['eProjectionPrevious']['startDate'], 'la suivante s\'enchaîne sur elle');
		$this->assertTrue($eProjectionNext['eProjectionPrevious']['eProjectionPrevious']->empty(), 'et l\'enchaînement s\'arrête là');
		$this->assertEquals([], $this->openingProjection($eProjection), 'la période en cours n\'ouvre pas sur un prévisionnel');

		// Une rangée de 2025 aberrante ne change rien : 2026 n'enchaîne sur rien, 2027 sur 2026 seulement
		$before = [$this->treasury($eProjectionNext)['end'], $this->treasury($eProjectionNext)['vatPayments']['months']];

		// Sans ProjectionLib ni build() : la période de 2025 n'est plus ouvrable dans le produit, et le cas veut une
		// rangée qu'aucun écran ne fabrique plus, avec une ouverture d'un million
		$eProjectionOld = new Projection(['startDate' => '2025-01-01', 'endDate' => '2025-12-31', 'vatSystem' => Projection::REEL_NORMAL, 'vatFrequency' => Projection::MONTHLY, 'vatCredit' => NULL, 'vatDeposit' => 99999.0, 'createdAt' => new \Sql('NOW()'), 'createdBy' => \user\ConnectionLib::getOnline()]);
		Projection::model()->insert($eProjectionOld);
		$eProjectionLineOld = new ProjectionLine(['projection' => $eProjectionOld, 'line' => ProjectionLine::OPENING_BALANCE, 'month' => 0, 'amount' => 1000000.0, 'variationPercent' => NULL, 'computed' => NULL, 'source' => NULL, 'isSplitEqual' => FALSE, 'vatRate' => NULL, 'comment' => NULL, 'updatedAt' => new \Sql('NOW()')]);
		ProjectionLine::model()->insert($eProjectionLineOld);

		$eProjectionNext = $this->prepare(self::NEXT);

		$this->assertEquals($before, [$this->treasury($eProjectionNext)['end'], $this->treasury($eProjectionNext)['vatPayments']['months']], 'la trésorerie de 2027 ne bouge pas');

		// Le lendemain de la veille, la période de 2027 est en cours et ouvre sur la comptabilité
		$this->setClock('2027-01-01 12:00:00');

		$eProjectionNext = $this->prepare(self::NEXT);

		$this->assertTrue($eProjectionNext['eProjectionPrevious']->empty(), 'le 01/01/2027, 2027 ne s\'enchaîne plus');
		$this->assertEquals([], $this->openingProjection($eProjectionNext), 'elle n\'ouvre plus sur la fin de 2026');

	}

	/** La lecture réduite de la période précédente rend le même trésor que son prévisionnel complet. */
	public function testTheReducedReading(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->enterSales();

		// Une vente encaissée en mars donne du réalisé, que la période suivante lit recalé
		$this->write($this->financialYearByYear('2026'), '706', \journal\Operation::CREDIT, 800.0, '2026-03-15');

		foreach([
			'CA3' => [\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY],
			'CA12A' => [\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY],
		] as $label => [$vatSystem, $vatFrequency]) {

			$this->setVat($vatSystem, $vatFrequency);

			if($label === 'CA12A') {
				$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => '2026-01', 'panel' => 'deposit', 'vatDeposit' => '250']), 'l\'acompte de 2026 se saisit');
			}

			$eProjection = $this->prepare();

			$this->assertTrue($eProjection['treasury']['actual'] !== NULL, $label.' : 2026 a du réalisé');

			if($label === 'CA12A') {
				$this->assertTrue(in_array('deposit', array_column($this->treasury($eProjection)['vatPayments']['after'], 'type'), TRUE), 'CA12A : un acompte de 2026 se verse après la fin');
			}

			$eProjectionPrevious = $this->prepare(self::NEXT)['eProjectionPrevious'];

			$this->assertEquals($eProjection['treasury']['end'], $eProjectionPrevious['treasury']['end'], $label.' : la même fin prévue');
			$this->assertEquals($this->numbers($eProjection['treasury']['actual']), $this->numbers($eProjectionPrevious['treasury']['actual']), $label.' : le même réalisé');
			$this->assertEquals($this->treasury($eProjection)['vatPayments'], $this->treasury($eProjectionPrevious)['vatPayments'], $label.' : les mêmes versements de TVA');

		}

		\structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting'] = FALSE;

		try {

			$eProjection = $this->prepare();
			$eProjectionNext = $this->prepare(self::NEXT);

			$this->assertEquals([$eProjection['treasury']['end'], $eProjection['treasury']['vatPayments']], [$eProjectionNext['eProjectionPrevious']['treasury']['end'], $eProjectionNext['eProjectionPrevious']['treasury']['vatPayments']], 'sans comptabilité : la même trésorerie');
			$this->assertEquals($eProjection['treasury']['end'], $this->line($eProjectionNext, ProjectionLine::OPENING_BALANCE)['value'], 'sans comptabilité : l\'ouverture de 2027 est la fin prévue');

		} finally {
			\structure\FeatureLib::forget(\structure\Structure::getConnected());
		}

	}

	/** La période ouvre sur la fin de la précédente, recalée quand elle a du réalisé ; une saisie prime. */
	public function testTheOpening(): void {

		$this->today();
		$this->setHasVat(TRUE);

		$eProjection = $this->prepare();
		$eProjectionLine = $this->line($this->prepare(self::NEXT), ProjectionLine::OPENING_BALANCE);

		$this->assertEquals(SourceLib::OPENING_PROJECTION, $eProjectionLine['chosen']['source'], 'la fin de 2026, devant le solde des comptes');
		$this->assertEquals($this->treasury($eProjection)['end'], $eProjectionLine['value'], 'elle vaut la fin qui fait foi');
		$this->assertEquals($eProjection['treasury']['actual'] !== NULL, $eProjectionLine['chosen']['isActual'], 'et dit si elle est recalée');

		// Une ouverture saisie sur 2026 déplace la fin, et l'ouverture de 2027 avec elle
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2026-01', 'line' => ProjectionLine::OPENING_BALANCE, 'amount' => '100000', 'comment' => '']), 'la saisie sur 2026 part');

		$end = $this->treasury($this->prepare())['end'];

		$this->assertDiffer($this->treasury($eProjection)['end'], $end, 'la fin de 2026 a bougé');
		$this->assertEquals($end, $this->line($this->prepare(self::NEXT), ProjectionLine::OPENING_BALANCE)['value'], 'l\'ouverture de 2027 la suit');

		// Une ouverture saisie sur 2027 tient
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2027-01', 'line' => ProjectionLine::OPENING_BALANCE, 'amount' => '2500', 'comment' => '']), 'la saisie sur 2027 part');

		$eProjectionLine = $this->line($this->prepare(self::NEXT), ProjectionLine::OPENING_BALANCE);

		$this->assertEquals([2500.0, TRUE], [$eProjectionLine['value'], $eProjectionLine['isEntered']], 'la saisie prime');
		$this->assertEquals($end, $eProjectionLine['calculated'], 'le calcul reste la fin de 2026');

	}

	/** Le régime : l'exercice qui couvre le début d'abord, puis celui que suppose la précédente, s'il vaut encore (R18). */
	public function testTheVatSystem(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setVat(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY);

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => '2026-01', 'panel' => 'system', 'vatSystem' => Projection::REEL_NORMAL, 'vatFrequency' => Projection::MONTHLY]), 'le régime de 2026 se saisit');

		$vat = $this->prepare(self::NEXT)['vat'];

		$this->assertEquals([Projection::SIMPLIFIE_AGRICOLE, Projection::ANNUALLY, 'financialYear'], [$vat['system'], $vat['frequency'], $vat['systemSource']], 'l\'exercice 2027 qui couvre le début prime');

		// Sans réglages sur l'exercice 2027, le régime saisi sur 2026 passe avant le dernier exercice
		// Sans build() : le régime d'un exercice ne se vide pas dans le produit, et le cas veut 2027 sans réglages
		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2027'), ['vatSystem' => NULL, 'vatFrequency' => NULL]);
		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		$vat = $this->prepare(self::NEXT)['vat'];

		$this->assertEquals([Projection::REEL_NORMAL, Projection::MONTHLY, 'projection'], [$vat['system'], $vat['frequency'], $vat['systemSource']], 'le régime saisi sur 2026');

		// Le réel simplifié saisi sur 2026 ne vaut plus en 2027
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => '2026-01', 'panel' => 'system', 'vatSystem' => Projection::REEL_SIMPLIFIE, 'vatFrequency' => Projection::ANNUALLY]), 'le réel simplifié se saisit sur 2026');

		$vat = $this->prepare(self::NEXT)['vat'];

		$this->assertDiffer('projection', $vat['systemSource'], 'il n\'est pas repris en 2027');

	}

	/** Un exercice ouvert avant que son régime soit choisi laisse le régime au dernier exercice qui en porte un (R18). */
	public function testTheLastFinancialYearWithASystem(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setVat(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);

		// Sans build() : le régime d'un exercice ne se vide pas dans le produit, et le cas veut 2027 ouvert sans réglages
		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2027'), ['vatSystem' => NULL, 'vatFrequency' => NULL]);
		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		$vat = $this->prepare(self::NEXT)['vat'];

		$this->assertEquals([Projection::SIMPLIFIE_AGRICOLE, Projection::QUARTERLY, 'financialYear'], [$vat['system'], $vat['frequency'], $vat['systemSource']], 'le régime de l\'exercice 2026, et non l\'hypothèse par défaut');
		$this->assertTrue($vat['eFinancialYear']->is($this->financialYearByYear('2026')), 'le libellé cite l\'exercice 2026');
		$this->assertEquals(['2026-10-01', '2026-12-31'], [$vat['previous']['from'], $vat['previous']['to']], 'la TVA d\'avant le début est celle du quatrième trimestre 2026');

		// Sans aucun exercice qui porte un régime, l'hypothèse par défaut cite encore l'exercice qui couvre le début
		$this->setVat(NULL, NULL);

		$vat = $this->prepare(self::NEXT)['vat'];

		$this->assertEquals([Projection::SIMPLIFIE_AGRICOLE, Projection::ANNUALLY, 'default'], [$vat['system'], $vat['frequency'], $vat['systemSource']], 'l\'hypothèse par défaut');
		$this->assertTrue($vat['eFinancialYear']->is($this->financialYearByYear('2027')), 'son libellé dit que l\'exercice ne porte pas de régime');

	}

	/** Le régime repris de la saisie de 2026 garde l'option CA 12 AE de l'exercice qui couvre le début de 2026 (R18). */
	public function testTheOptionOfTheVatSystemEntered(): void {

		$this->today();
		$this->setHasVat(TRUE);
		// Un régime saisi égal au calcul ne s'enregistre pas : le décor en porte un autre
		$this->setVat(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => '2026-01', 'panel' => 'system', 'vatSystem' => Projection::SIMPLIFIE_AGRICOLE, 'vatFrequency' => Projection::ANNUALLY]), 'le régime de 2026 se saisit');

		$eProjection = $this->prepare(self::NEXT);

		// Les exercices de F1 sont civils, l'option ne s'y demande pas : deux exercices d'octobre à septembre, le premier
		// sous option, le second ouvert sans régime, se passent à prepareVat() sans toucher au décor
		$financialYear = fn(int $id, string $startDate, string $endDate, ?string $vatSystem, ?string $vatFrequency, ?bool $option) => new \financialYear\FinancialYear([
			'id' => $id,
			'startDate' => $startDate,
			'endDate' => $endDate,
			'vatSystem' => $vatSystem,
			'vatFrequency' => $vatFrequency,
			'vatOptionFinancialYear' => $option,
			'status' => \financialYear\FinancialYear::OPEN,
			'closeDate' => NULL,
		]);

		$cFinancialYear = new \Collection([
			2 => $financialYear(2, '2026-10-01', '2027-09-30', NULL, NULL, NULL),
			1 => $financialYear(1, '2025-10-01', '2026-09-30', \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY, TRUE),
		]);

		ProjectionLib::prepareVat(\structure\Structure::getConnected(), $eProjection, $cFinancialYear, $eProjection['cConfigurationHistory']);

		$vat = $eProjection['vat'];

		$this->assertEquals([Projection::SIMPLIFIE_AGRICOLE, Projection::ANNUALLY, 'projection'], [$vat['system'], $vat['frequency'], $vat['systemSource']], 'le régime saisi sur 2026');
		$this->assertTrue($vat['isVatFinancialYear'], 'l\'option de l\'exercice qui couvre le début de 2026');
		$this->assertEquals([['2025-10-01', '2026-09-30'], ['2026-10-01', '2027-09-30'], ['2027-10-01', '2028-09-30']], array_map(fn(array $year) => [$year['from'], $year['to']], $vat['years']), 'les années de déclaration suivent les exercices');

	}

	/** Le quatrième trimestre d'une CA3 que 2026 laisse à régler se règle en 2027, à son mois. */
	public function testTheQuarterLeftToSettle(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setVat(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);
		$this->enterSales();

		$eProjection = $this->prepare();
		$eProjectionNext = $this->prepare(self::NEXT);

		$previous = $eProjectionNext['vat']['previous'];
		$this->assertEquals(['from' => '2026-10-01', 'to' => '2026-12-31'], array_intersect_key($previous, ['from' => TRUE, 'to' => TRUE]), 'le quatrième trimestre 2026');

		$eProjectionLine = $this->line($eProjectionNext, ProjectionLine::VAT_PREVIOUS);
		$after = $this->after($eProjection, $previous);

		$this->assertTrue($after !== [], 'le décor laisse une TVA du quatrième trimestre à régler en 2027');
		$this->assertEquals(SourceLib::VAT_PREVIOUS_PROJECTION, $eProjectionLine['chosen']['source'], 'lu sur le prévisionnel de 2026');
		$this->assertEquals(round(-array_sum($after), 2), $eProjectionLine['value'], 'ce qu\'il laisse à régler');

		$months = $this->treasury($eProjectionNext)['vatPayments']['months'];

		foreach($after as $month => $amount) {
			$this->assertEquals($amount, $months[$month], 'réglé en '.$month);
		}

	}

	/**
	 * En CA12A, l'acompte de février que 2026 laisse se verse en 2027 tel que 2026 l'a calculé. Une déclaration
	 * enregistrée de 2026 prime et garde ses acomptes estimés, comme une ligne saisie (CL-64).
	 */
	public function testTheDepositsOfTheYearBefore(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setVat(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY);
		$this->enterSales();

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => '2026-01', 'panel' => 'deposit', 'vatDeposit' => '250']), 'l\'acompte de 2026 se saisit');

		$eProjectionNext = $this->prepare(self::NEXT);
		$estimated = round(-$eProjectionNext['vat']['years'][0]['deposit'], 2);

		$this->assertEquals(SourceLib::VAT_PREVIOUS_PROJECTION, $this->line($eProjectionNext, ProjectionLine::VAT_PREVIOUS)['chosen']['source'], 'lu sur le prévisionnel de 2026');
		$this->assertEquals(-250.0, $this->treasury($eProjectionNext)['vatPayments']['months']['2027-02'], 'février verse une fois l\'acompte saisi sur 2026');
		$this->assertDiffer(-250.0, $estimated, 'que l\'estimation n\'aurait pas donné');

		// Une saisie de la ligne n'a pas de décision : l'acompte s'estime
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => '2027-01', 'line' => ProjectionLine::VAT_PREVIOUS, 'amount' => '1000', 'comment' => '']), 'la ligne de 2027 se saisit');

		$this->assertEquals($estimated, $this->treasury($this->prepare(self::NEXT))['vatPayments']['months']['2027-02'], 'saisie, février verse l\'acompte estimé');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doResetLine', ['start' => '2027-01', 'line' => ProjectionLine::VAT_PREVIOUS]), 'la ligne revient au calcul');

		// Sans DeclarationLib ni build() : une déclaration se calcule sur l'écran de TVA, le cas ne veut que son total
		$eDeclaration = new \vat\Declaration([
			'from' => '2026-01-01',
			'to' => '2026-12-31',
			'limit' => '2026-12-31',
			'status' => \vat\Declaration::DECLARED,
			'cerfa' => \vat\Declaration::CA12A,
			'data' => [
				'15-number' => 0, '0702' => 0, '8900' => 0,
				\vat\Ca12a_2025Lib::TOTAL_DUE_FIELD => 700,
				\vat\Ca12a_2025Lib::REFUND_MAXIMUM_FIELD => 0,
				\vat\Ca12a_2025Lib::REFUND_REQUESTED_FIELD => 0,
				\vat\Ca12a_2025Lib::CARRIED_CREDIT_FIELD => 0,
			],
			'financialYear' => $this->financialYearByYear('2026'),
		]);

		\vat\Declaration::model()->insert($eDeclaration);

		$eProjectionNext = $this->prepare(self::NEXT);
		$eProjectionLine = $this->line($eProjectionNext, ProjectionLine::VAT_PREVIOUS);

		$this->assertEquals([SourceLib::VAT_PREVIOUS, SourceLib::VAT_PREVIOUS_PROJECTION], array_slice(array_column($eProjectionLine['sources'], 'source'), 0, 2), 'la déclaration, puis le prévisionnel de 2026');
		$this->assertEquals(SourceLib::VAT_PREVIOUS, $eProjectionLine['chosen']['source'], 'la déclaration d\'abord');
		$this->assertEquals(round(-$eProjectionNext['vat']['years'][0]['deposit'], 2), $this->treasury($eProjectionNext)['vatPayments']['months']['2027-02'], 'avec ses acomptes estimés');

	}

	/** Ce que la source reprend de la fin du prévisionnel précédent, sur un trésor monté à la main. */
	public function testTheSourceOfTheYearBefore(): void {

		$previous = ['from' => '2026-10-01', 'to' => '2026-12-31', 'limit' => '2027-01'];

		$source = fn(?array $vatPayments) => SourceLib::getVatPreviousProjection(new Projection([
			'startDate' => self::START,
			'endDate' => '2026-12-31',
			'treasury' => ['actual' => NULL, 'vatPayments' => $vatPayments],
		]), $previous);

		$after = [
			['from' => '2026-07-01', 'to' => '2026-09-30', 'month' => '2027-01', 'amount' => 50.0, 'type' => 'credit'],
			['from' => '2026-10-01', 'to' => '2026-12-31', 'month' => '2027-01', 'amount' => -400.0, 'type' => 'due'],
		];

		$chosen = $source(['after' => $after, 'carried' => NULL, 'periods' => [['from' => '2026-07-01', 'to' => '2026-09-30'], ['from' => '2026-10-01', 'to' => '2026-12-31']]]);

		$this->assertEquals([['2027-01', -400.0, 'due']], $chosen['settlements'], 'seule la dernière période se reprend');
		$this->assertEquals(400.0, $chosen['amount'], 'la ligne vaut sa dette');

		$chosen = $source(['after' => [], 'carried' => ['amount' => 120.0, 'month' => '2026-12'], 'periods' => [['from' => '2026-07-01', 'to' => '2026-09-30'], ['from' => '2026-10-01', 'to' => '2026-12-31']]]);

		$this->assertEquals([0.0, 120.0, -120.0], [(float)array_sum(array_column($chosen['settlements'], 1)), $chosen['carried'], $chosen['amount']], 'un crédit reporté se reprend');

		$chosen = $source(['after' => [], 'carried' => NULL, 'periods' => [['from' => '2026-07-01', 'to' => '2026-09-30'], ['from' => '2026-10-01', 'to' => '2026-12-31']]]);

		$this->assertEquals([0.0, []], [$chosen['amount'], $chosen['settlements']], 'un trimestre à zéro est une source à zéro');

		// Un prévisionnel décalé calcule encore la période à cheval sur le début de la suivante, qui garde le report
		$chosen = $source(['after' => $after, 'carried' => ['amount' => 120.0, 'month' => '2027-02'], 'periods' => [['from' => '2026-10-01', 'to' => '2026-12-31'], ['from' => '2027-01-01', 'to' => '2027-03-31']]]);

		$this->assertEquals([[['2027-01', -400.0, 'due']], 0.0, 400.0], [$chosen['settlements'], $chosen['carried'], $chosen['amount']], 'la période d\'avant le début se reprend sans le report de la dernière');

		$this->assertEquals(NULL, $source(['after' => [], 'carried' => NULL, 'periods' => [['from' => '2026-11-01', 'to' => '2026-11-30'], ['from' => '2026-12-01', 'to' => '2026-12-31']]]), 'un régime changé ne se reprend pas');
		$this->assertEquals(NULL, $source(NULL), 'une période sans TVA non plus');

	}

	/** Ce que décide le prévisionnel précédent : la dette, le crédit remboursé, le report et une période à zéro. */
	public function testTheDecisionOfThePreviousProjection(): void {

		$vat = ['system' => Projection::REEL_NORMAL, 'frequency' => Projection::QUARTERLY, 'cerfa' => \vat\Declaration::CA3, 'credit' => Projection::REFUND];
		$previous = ['from' => '2025-10-01', 'to' => '2025-12-31', 'limit' => '2026-01'];

		$payments = TreasuryLib::getVatPayments($this->projectionWithDecision($vat, $previous, [['2026-01', -500.0, 'due']], 0.0, []), $this->flows([]));
		$this->assertEquals(-500.0, $payments['months']['2026-01'], 'la dette à son mois');

		$payments = TreasuryLib::getVatPayments($this->projectionWithDecision($vat, $previous, [['2026-02', 600.0, 'credit']], 0.0, []), $this->flows([]));
		$this->assertEquals(600.0, $payments['months']['2026-02'], 'le crédit remboursé à son mois');

		// Un report de 1 000 € s'impute sur le premier trimestre, même sous l'hypothèse du remboursement
		$payments = TreasuryLib::getVatPayments($this->projectionWithDecision($vat, $previous, [], 1000.0, []), $this->flows(['2026-01' => 1200.0]));
		$this->assertEquals([0.0, -200.0], [$payments['months']['2026-02'], $payments['months']['2026-04']], 'le report s\'impute');

		$payments = TreasuryLib::getVatPayments($this->projectionWithDecision($vat, $previous, [], 0.0, []), $this->flows([]));
		$this->assertEquals(0.0, array_sum($payments['months']), 'un trimestre à zéro ne règle rien');

	}

	/** En CA12A, les acomptes que le prévisionnel précédent a calculés remplacent l'estimation, et sortent une fois. */
	public function testTheDepositsOfThePreviousProjection(): void {

		$from = '2025-01-01';
		$to = '2025-12-31';

		$year = fn(string $from, string $to, float $deposit) => [
			'from' => $from,
			'to' => $to,
			'limit' => \vat\VatLib::getAgriculturalAnnualLimitMonth($to, FALSE),
			'depositMonths' => \vat\VatLib::getAgriculturalDepositMonths($from, $to),
			'deposit' => $deposit,
			'depositType' => 'amount',
			'isEstimated' => FALSE,
		];

		// Les acomptes de 2026 à zéro, pour lire seuls ceux de 2025
		$years = [$year($from, $to, 500.0), $year('2026-01-01', '2026-12-31', 0.0)];
		$vat = ['system' => Projection::SIMPLIFIE_AGRICOLE, 'frequency' => Projection::ANNUALLY, 'cerfa' => \vat\Declaration::CA12A, 'credit' => Projection::REFUND, 'years' => $years];
		$previous = ['from' => $from, 'to' => $to, 'limit' => $years[0]['limit']];

		$depositMonths = array_values(array_filter($years[0]['depositMonths'], fn(string $month) => $month >= '2026-01'));
		$this->assertTrue($depositMonths !== [], 'l\'année 2025 a un acompte en 2026');
		$month = $depositMonths[0];

		$estimated = TreasuryLib::getVatPayments($this->projectionWithDecision($vat, $previous, [], 0.0, []), $this->flows([]));
		$this->assertEquals(0.0, $estimated['months'][$month], 'sans acompte calculé, aucun ne sort en '.$month);

		$payments = TreasuryLib::getVatPayments($this->projectionWithDecision($vat, $previous, [[$previous['limit'], -300.57, 'due']], 0.0, [$month => 63.01]), $this->flows([]));
		$this->assertEquals(-63.01, $payments['months'][$month], 'l\'acompte calculé sort une fois en '.$month);
		$this->assertEquals(-300.57, $payments['months'][$previous['limit']], 'et l\'annuelle à son mois');

	}

}
?>
