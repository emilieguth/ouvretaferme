<?php
namespace projection;

/**
 * Les investissements prévus (lot 3, bout 6), sur F1 du décor (`ProjectionFixtureTest`) : leur saisie par la
 * page, leur sortie en trésorerie, la TVA qu'ils déduisent d'une CA3 ou d'une CA12A, et la base des acomptes
 * du simplifié agricole, qui se juge sans eux (CGI, art. 1693 bis I).
 *
 * Les versements se calculent sur des prévisionnels montés à la main, pour que chaque montant attendu se lise
 * dans le cas ; le reste passe par `prepare()` et par la page.
 *
 * Lancement : dev/test package=projection file=Investment
 */
class InvestmentTest extends ProjectionFixtureTest {

	/**
	 * Les investissements que les essais en dev ont pu saisir sur F1 s'effacent dans la transaction : chaque cas
	 * part sans investissement.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->today();

		foreach(ProjectionInvestment::model()->select(ProjectionInvestment::getSelection())->getCollection() as $eProjectionInvestment) {
			ProjectionInvestmentLib::delete($eProjectionInvestment);
		}

	}

	private function setQuarterly(): void {

		$this->setHasVat(TRUE);
		$this->setFinancialYears(['vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, 'vatFrequency' => \financialYear\FinancialYear::QUARTERLY]);

	}

	/** Un investissement posté comme le panneau le poste, sur la période de 2026. */
	private function create(array $input, \stdClass &$dataView = new \stdClass()): string {
		return $this->executePage('POST', 'projection/investment:doCreate', $input + ['start' => substr(self::START, 0, 7)], $dataView);
	}

	/** Le rang d'un type dans la trésorerie, NULL quand il n'y est pas. */
	private function row(Projection $eProjection, string $type): ?array {

		foreach($eProjection['treasury']['rows'] as $row) {
			if($row['type'] === $type) {
				return $row;
			}
		}

		return NULL;

	}

	/** Une année du simplifié agricole montée à la main, civile. */
	private function year(string $from, ?float $deposit, string $depositType = 'amount'): array {

		$to = date('Y-m-d', strtotime($from.' + 1 year - 1 day'));

		return [
			'from' => $from,
			'to' => $to,
			'limit' => \vat\VatLib::getAgriculturalAnnualLimitMonth($to, FALSE),
			'depositMonths' => \vat\VatLib::getAgriculturalDepositMonths($from, $to),
			'deposit' => $deposit,
			'depositType' => $depositType,
			'isEstimated' => FALSE,
		];

	}

	/** Un prévisionnel CA12A monté à la main pour `TreasuryLib::getVatPayments()`, avec la TVA de ses investissements. */
	private function projectionAnnual(string $startDate, array $years, array $investmentVat): Projection {

		$months = ProjectionLib::getMonths($startDate);

		return new Projection([
			'startDate' => $startDate,
			'endDate' => ProjectionLib::getEndDate($startDate),
			'months' => $months,
			'cProjectionLineTreasury' => new \Collection(),
			'investmentVat' => array_merge(array_fill_keys($months, 0.0), $investmentVat),
			'vat' => [
				'system' => Projection::SIMPLIFIE_AGRICOLE,
				'frequency' => Projection::ANNUALLY,
				'cerfa' => \vat\Declaration::CA12A,
				'credit' => Projection::REFUND,
				'previous' => NULL,
				'years' => $years,
			],
		]);

	}

	/** Des flux nuls, sauf ceux donnés. */
	private function flows(Projection $eProjection, array $flows): array {
		return array_merge(array_fill_keys($eProjection['months'], 0.0), $flows);
	}

	/**
	 * Le taux d'un investissement neuf est le taux normal de la zone, le plus haut de ses taux : la clé 4 de
	 * `getVatRatesByZone()` manque en Belgique et dans une zone exonérée.
	 */
	public function testTheDefaultRate(): void {

		$rates = [
			\product\ProductSetting::VAT_ZONE_FR => 20.0,
			\product\ProductSetting::VAT_ZONE_DOM => 8.5,
			\product\ProductSetting::VAT_ZONE_BE => 21.0,
			\product\ProductSetting::VAT_ZONE_DOM_EXEMPT => 0.0,
		];

		foreach($rates as $vatZone => $vatRate) {
			$this->assertEquals($vatRate, ProjectionInvestmentLib::getNew(new Projection(['vatRates' => ProjectionLib::getVatRates($vatZone)]))['vatRate'], 'zone '.$vatZone);
		}

		$this->setQuarterly();

		$this->assertEquals(20.0, ProjectionInvestmentLib::getNew($this->prepare())['vatRate'], 'F1, en métropole');

	}

	/**
	 * Une CA3 : 40 000 € HT à 20 % en mars sortent en mars, leur TVA déduite le même mois, si bien que le compte
	 * perd 48 000 € à la fin de mars. Rien d'autre ne bouge avant mai, où se déclare le premier trimestre.
	 */
	public function testTheQuarterlyDeclaration(): void {

		$this->setQuarterly();

		$eProjectionBefore = $this->prepare();

		$this->assertEquals(NULL, $this->row($eProjectionBefore, 'investments'), 'sans investissement, aucun rang');
		$this->assertFalse(\projection\ProjectionUi::hasGroupMenuValue($eProjectionBefore, ProjectionSetting::INVESTMENT), 'ni montant au menu');

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->create(['name' => 'Tracteur', 'amount' => '40000', 'month' => '3', 'vatRate' => '20'], $dataView), 'l\'investissement s\'ajoute');
		$this->assertEquals(1, $dataView->eProjection['cProjectionInvestment']->count(), 'la réponse le relit');
		$this->assertTrue($dataView->eProjectionLineDepreciation->notEmpty(), 'la ligne des dotations reçoit sa note avec le premier');

		$eProjection = $this->prepare();
		$eProjectionInvestment = $eProjection['cProjectionInvestment']->first();

		$this->assertEquals(['Tracteur', 40000.0, 3, 20.0], [$eProjectionInvestment['name'], $eProjectionInvestment['amount'], $eProjectionInvestment['month'], $eProjectionInvestment['vatRate']], 'tel que saisi');
		$this->assertEquals(['2026-03', 8000.0, 48000.0], [$eProjectionInvestment['monthKey'], $eProjectionInvestment['vat'], $eProjectionInvestment['amountIncludingVat']], 'son mois, sa TVA et ce qu\'il coûte TTC');
		$this->assertEquals(40000.0, $eProjection['settingsGroups'][ProjectionSetting::INVESTMENT]['value'], 'le poste vaut le montant HT');
		$this->assertTrue(\projection\ProjectionUi::hasGroupMenuValue($eProjection, ProjectionSetting::INVESTMENT), 'le menu le montre');

		$row = $this->row($eProjection, 'investments');

		$this->assertEquals([40000.0, 40000.0], [$row['value'], $row['months']['2026-03']], 'le rang sort 40 000 € en mars');
		$this->assertEquals(-8000.0, round(TreasuryLib::getVatFlows($eProjection)['2026-03'] - TreasuryLib::getVatFlows($eProjectionBefore)['2026-03'], 2), 'la TVA de mars en déduit 8 000 €');
		$this->assertEquals(-48000.0, round($eProjection['treasury']['endByMonth']['2026-03'] - $eProjectionBefore['treasury']['endByMonth']['2026-03'], 2), 'le compte perd 48 000 € fin mars');
		$this->assertEquals($eProjectionBefore['result'], $eProjection['result'], 'le résultat ne bouge pas');
		$this->assertEquals($eProjectionBefore['cProjectionLine'][ProjectionLine::DEPRECIATION]['value'], $eProjection['cProjectionLine'][ProjectionLine::DEPRECIATION]['value'], 'ni la dotation (Q4)');

		foreach(['2026-01', '2026-02', '2026-03', '2026-04'] as $month) {
			$this->assertEquals($eProjectionBefore['treasury']['vatPayments']['months'][$month], $eProjection['treasury']['vatPayments']['months'][$month], 'rien ne se verse autrement en '.$month);
		}

	}

	/** Le crédit d'une CA3 suit R25 sans retouche : remboursé le mois qui suit le mois limite dès le seuil, ou reporté (CL-36). */
	public function testTheQuarterlyCredit(): void {

		$months = ProjectionLib::getMonths(self::START);

		$flows = array_merge(array_fill_keys($months, 0.0), ['2026-01' => 100.0, '2026-02' => 100.0, '2026-03' => 100.0 - 8000.0]);

		foreach([Projection::REFUND => 7700.0, Projection::CARRY => 0.0] as $vatCredit => $refunded) {

			$eProjection = new Projection([
				'startDate' => self::START,
				'endDate' => ProjectionLib::getEndDate(self::START),
				'months' => $months,
				'cProjectionLineTreasury' => new \Collection(),
				'vat' => [
					'system' => Projection::SIMPLIFIE_AGRICOLE,
					'frequency' => Projection::QUARTERLY,
					'cerfa' => \vat\Declaration::CA3,
					'credit' => $vatCredit,
					'previous' => NULL,
				],
			]);

			$payments = TreasuryLib::getVatPayments($eProjection, $flows);

			$this->assertEquals([0.0, $refunded], [$payments['months']['2026-05'], $payments['months']['2026-06']], $vatCredit.' : rien à verser en mai, le crédit de 7 700 € en juin s\'il est remboursé');

		}

	}

	/** Une CA12A : le crédit attend l'annuelle, sans remboursement en cours d'année (CL-21). */
	public function testTheAnnualCredit(): void {

		$eProjection = $this->projectionAnnual(self::START, [$this->year('2025-01-01', 0.0), $this->year('2026-01-01', 100.0)], ['2026-03' => 8000.0]);

		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-01' => 1000.0, '2026-03' => -8000.0]));

		$this->assertEquals([], array_filter($payments['months'], fn(float $amount) => $amount > 0), 'rien ne rentre pendant l\'année');
		$this->assertEquals([-100.0, -100.0, -100.0], [$payments['months']['2026-05'], $payments['months']['2026-08'], $payments['months']['2026-11']], 'les acomptes restent dus');
		$this->assertEquals([
			['from' => '2026-01-01', 'to' => '2026-12-31', 'month' => '2027-02', 'amount' => -100.0, 'type' => 'deposit'],
			['from' => '2026-01-01', 'to' => '2026-12-31', 'month' => '2027-06', 'amount' => 400.0, 'type' => 'excess'],
			['from' => '2026-01-01', 'to' => '2026-12-31', 'month' => '2027-06', 'amount' => 7000.0, 'type' => 'credit'],
		], $payments['after'], 'l\'annuelle de mai 2027 restitue les 400 € d\'acomptes et rembourse le crédit de 7 000 € en juin');

	}

	/**
	 * Une année calculée par le prévisionnel (cas `flows`) porte 600 € de TVA nette après 900 € de TVA
	 * d'investissement : la dispense se juge sur 1 500 €, sans dispense, et l'acompte vaut un cinquième de
	 * 600 € (CGI, art. 1693 bis I, CL-71). Sans investissement, les mêmes 600 € seraient dispensés.
	 */
	public function testTheDepositBaseWithoutInvestments(): void {

		$years = [$this->year('2025-01-01', 0.0), $this->year('2026-01-01', 100.0), $this->year('2027-01-01', NULL, 'flows')];

		$eProjection = $this->projectionAnnual('2026-07-01', $years, ['2026-08' => 900.0]);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-07' => 1500.0, '2026-08' => -900.0]));

		$this->assertEquals(-420.0, $payments['months']['2027-05'], 'en mai 2027, l\'annuelle de 2026 (600 € moins 300 € d\'acomptes) et un acompte de 120 €');

		$eProjection = $this->projectionAnnual('2026-07-01', $years, []);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-07' => 600.0]));

		$this->assertEquals(-300.0, $payments['months']['2027-05'], 'sans investissement, 600 € restent sous 1 000 € : pas d\'acompte');

	}

	/** La première année redevable, l'acompte du trimestre vaut sa TVA nette, investissement compris, à zéro au plancher (CL-72). */
	public function testTheFirstYear(): void {

		$eProjection = $this->projectionAnnual(self::START, [$this->year('2025-01-01', 0.0), $this->year('2026-01-01', NULL, 'firstYear')], ['2026-03' => 8000.0]);

		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-01' => 300.0, '2026-03' => -8000.0, '2026-04' => 500.0]));

		$this->assertEquals([0.0, -500.0], [$payments['months']['2026-05'], $payments['months']['2026-08']], 'rien en mai, la TVA du deuxième trimestre en août');

	}

	/** Deux achats le même mois : deux rangées au poste, une seule somme en trésorerie, les deux nommés (CL-68). */
	public function testTwoInvestmentsTheSameMonth(): void {

		$this->setQuarterly();

		$this->assertEquals(\ViewAction::class, $this->create(['name' => 'Tracteur', 'amount' => '40000', 'month' => '3', 'vatRate' => '20']), 'un tracteur');

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->create(['name' => 'Remorque', 'amount' => '6500', 'month' => '3', 'vatRate' => '20'], $dataView), 'et sa remorque');
		$this->assertTrue($dataView->eProjectionLineDepreciation->empty(), 'la note des dotations est déjà là');

		$eProjection = $this->prepare();

		$this->assertEquals(['Tracteur', 'Remorque'], $eProjection['cProjectionInvestment']->getColumn('name'), 'deux rangées, dans l\'ordre de leur saisie');
		$this->assertEquals(46500.0, $this->row($eProjection, 'investments')['months']['2026-03'], 'une somme en mars');
		$this->assertEquals(9300.0, $eProjection['investmentVat']['2026-03'], 'et leur TVA');

	}

	/**
	 * Un achat dans un mois où la structure n'est plus redevable sort pour son montant, sans TVA déduite (CL-69).
	 * Une structure qui le devient en cours de période se prévoit non redevable, d'après le premier jour.
	 */
	public function testAMonthWithoutVat(): void {

		$this->setQuarterly();

		$eStructure = \structure\Structure::getConnected();

		\structure\ConfigurationHistoryLib::createForPeriod($eStructure, 'hasVat', TRUE, '2026-01-01');
		\structure\ConfigurationHistoryLib::createForPeriod($eStructure, 'hasVat', FALSE, '2026-06-01');
		\structure\ConfigurationLib::forgetAll();

		$this->assertEquals(\ViewAction::class, $this->create(['name' => 'Tracteur', 'amount' => '40000', 'month' => '3', 'vatRate' => '20']), 'avant juin');
		$this->assertEquals(\ViewAction::class, $this->create(['name' => 'Remorque', 'amount' => '6500', 'month' => '7', 'vatRate' => '20']), 'après juin');

		$eProjection = $this->prepare();

		$this->assertTrue($eProjection['vat']['isComputed'], 'la déclaration se calcule');
		$this->assertEquals([8000.0, 0.0], [$eProjection['investmentVat']['2026-03'], $eProjection['investmentVat']['2026-07']], 'seul l\'achat de mars déduit sa TVA');
		$this->assertEquals([8000.0, NULL], $eProjection['cProjectionInvestment']->makeArray(fn(ProjectionInvestment $e) => $e['vat']), 'la rangée de juillet ne dit pas de TVA');
		$this->assertEquals(6500.0, $this->row($eProjection, 'investments')['months']['2026-07'], 'et sort pour son montant');

	}

	/** Un non redevable ne saisit pas de taux : celui de la création reste, sans être lu, et aucun rang de TVA ne paraît (A1). */
	public function testWithoutVat(): void {

		$this->setHasVat(FALSE);

		$this->assertEquals(\ViewAction::class, $this->create(['name' => 'Tracteur', 'amount' => '40000', 'month' => '3', 'vatRate' => '10']), 'l\'investissement s\'ajoute');

		$eProjection = $this->prepare();
		$eProjectionInvestment = $eProjection['cProjectionInvestment']->first();

		$this->assertEquals([20.0, NULL], [$eProjectionInvestment['vatRate'], $eProjectionInvestment['vat']], 'le taux posté n\'est pas construit, le taux normal reste et ne se lit pas');
		$this->assertEquals(40000.0, $this->row($eProjection, 'investments')['months']['2026-03'], 'il sort pour son montant');
		$this->assertEquals([NULL, NULL], [$this->row($eProjection, 'vatFlows'), $this->row($eProjection, 'vatPayments')], 'sans rang de TVA');

	}

	/** Ce que `build()` refuse, le taux hors de la zone compris, et la modification puis la suppression par la page. */
	public function testTheWrites(): void {

		$this->setQuarterly();

		$this->assertEquals(\FailAction::class, $this->create(['name' => '', 'amount' => '40000', 'month' => '3', 'vatRate' => '20']), 'un nom vide');
		$this->assertEquals(\FailAction::class, $this->create(['name' => 'Tracteur', 'amount' => '0', 'month' => '3', 'vatRate' => '20']), 'un montant nul');
		$this->assertEquals(\FailAction::class, $this->create(['name' => 'Tracteur', 'amount' => '40000', 'month' => '13', 'vatRate' => '20']), 'un treizième mois');
		$this->assertEquals(\FailAction::class, $this->create(['name' => 'Tracteur', 'amount' => '40000', 'month' => '3', 'vatRate' => '7']), 'un taux hors de la zone');
		$this->assertEquals(\NotExpectedAction::class, $this->create(['name' => 'Tracteur', 'amount' => '40000', 'month' => '3', 'vatRate' => '20', 'start' => '2030-01']), 'une période qu\'on ne peut pas ouvrir');
		$this->assertEquals(0, ProjectionInvestment::model()->count(), 'rien ne s\'écrit');

		$this->assertEquals(\ViewAction::class, $this->create(['name' => 'Tracteur', 'amount' => '40000', 'month' => '3', 'vatRate' => '20']), 'un tracteur');

		$eProjectionInvestment = ProjectionInvestment::model()->select(ProjectionInvestment::getSelection())->get();

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/investment:doUpdate', ['id' => $eProjectionInvestment['id'], 'name' => 'Tracteur', 'amount' => '38000', 'month' => '4', 'vatRate' => '10']), 'se modifie');
		$eProjectionInvestmentUpdated = ProjectionInvestmentLib::getById($eProjectionInvestment['id']);

		$this->assertEquals([38000.0, 4, 10.0], [$eProjectionInvestmentUpdated['amount'], $eProjectionInvestmentUpdated['month'], $eProjectionInvestmentUpdated['vatRate']], 'tel que modifié');
		$this->assertEquals(\FailAction::class, $this->executePage('POST', 'projection/investment:doUpdate', ['id' => $eProjectionInvestment['id'], 'name' => 'Tracteur', 'amount' => '38000', 'month' => '4', 'vatRate' => '21']), 'un taux hors de la zone se refuse aussi à la modification');

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/investment:doDelete', ['id' => $eProjectionInvestment['id']], $dataView), 'se supprime');
		$this->assertEquals(0, ProjectionInvestment::model()->count(), 'plus rien');
		$this->assertTrue($dataView->eProjectionLineDepreciation->notEmpty(), 'la note des dotations part avec le dernier');

	}

	/** Une période qu'on ne peut plus écrire se lit sans s'écrire : l'investissement d'une période passée ne se modifie pas (CL-74). */
	public function testAClosedPeriod(): void {

		$this->setQuarterly();

		$this->assertEquals(\ViewAction::class, $this->create(['name' => 'Tracteur', 'amount' => '40000', 'month' => '3', 'vatRate' => '20']), 'un tracteur en 2026');

		$eProjectionInvestment = ProjectionInvestment::model()->select(ProjectionInvestment::getSelection())->get();

		// Un an plus tard, 2026 est passée
		$this->setClock('2028-03-01 12:00:00');

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'projection/investment:doUpdate', ['id' => $eProjectionInvestment['id'], 'name' => 'Tracteur', 'amount' => '1', 'month' => '3', 'vatRate' => '20']), 'ne se modifie plus');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'projection/investment:doDelete', ['id' => $eProjectionInvestment['id']]), 'ni ne se supprime');
		$this->assertEquals(40000.0, ProjectionInvestmentLib::getById($eProjectionInvestment['id'])['amount'], 'il reste tel quel');

	}

}
?>
