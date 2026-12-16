<?php
namespace projection;

/**
 * La TVA du simplifié agricole annuel dans le prévisionnel (lot 3, bout 5), sur F1 du décor
 * (`ProjectionFixtureTest`), dont les exercices sont civils : le calendrier des acomptes et de l'annuelle, la
 * base des acomptes lue sur la CA12A ou sur la compta, la première année redevable, l'annuelle d'avant le
 * début, le crédit et l'excédent d'acomptes, et l'acompte saisi.
 *
 * Les versements se calculent sur des prévisionnels montés à la main, pour que chaque montant attendu se lise
 * dans le cas ; le reste passe par `prepare()` et par la page.
 *
 * Lancement : dev/test package=projection file=VatDeposit
 */
class VatDepositTest extends ProjectionFixtureTest {

	/** Le cas le plus courant du parc : le simplifié agricole annuel sur l'année civile, redevable depuis 2024. */
	private function setAnnual(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setFinancialYears(['vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, 'vatFrequency' => \financialYear\FinancialYear::ANNUALLY]);

	}

	/**
	 * Sans DeclarationLib ni build() : une déclaration se calcule et s'enregistre sur l'écran de TVA, et le cas
	 * ne veut que ses bornes, son statut et les cases que le prévisionnel lit. Les cases absentes valent zéro.
	 */
	private function insertCa12a(string $from, string $to, array $data, string $status = \vat\Declaration::DECLARED): void {

		$eDeclaration = new \vat\Declaration([
			'from' => $from,
			'to' => $to,
			'limit' => $to,
			'status' => $status,
			'cerfa' => \vat\Declaration::CA12A,
			'data' => $data + [
				'15-number' => 0, '0702' => 0, '8900' => 0,
				\vat\Ca12a_2025Lib::TOTAL_DUE_FIELD => 0,
				\vat\Ca12a_2025Lib::REFUND_MAXIMUM_FIELD => 0,
				\vat\Ca12a_2025Lib::REFUND_REQUESTED_FIELD => 0,
				\vat\Ca12a_2025Lib::CARRIED_CREDIT_FIELD => 0,
			],
			'financialYear' => $this->financialYear2025(),
		]);

		\vat\Declaration::model()->insert($eDeclaration);

	}

	/**
	 * Une écriture de vente ou d'achat contre la banque, avec sa ligne de TVA rattachée, la seule que lit la base
	 * d'après la compta. Sans OperationLib : l'exercice est clos, où le Lib refuse à raison toute écriture.
	 */
	private function writeWithVat(\financialYear\FinancialYear $eFinancialYear, string $class, string $type, float $amount, string $vatClass, float $vat): void {

		$this->write($eFinancialYear, $class, $type, $amount);

		$eOperationParent = \journal\Operation::model()
			->select('id')
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel(\account\AccountLabelLib::pad($class))
			->sort(['id' => SORT_DESC])
			->get();

		$eOperationVat = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => $vatClass,
			'accountLabel' => \account\AccountLabelLib::pad($vatClass),
			'operation' => $eOperationParent,
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'Décor du prévisionnel',
			'amount' => $vat,
			'type' => $type,
		]);

		$eOperationVat['occurredAt'] ??= $eOperationVat['date'];
		\journal\Operation::model()->insert($eOperationVat);

	}

	/** La TVA due d'après la compta d'un exercice, comme la lit le prévisionnel : collectée moins déductible. */
	private function accountingDue(\financialYear\FinancialYear $eFinancialYear): float {

		return round(-array_sum(\journal\OperationLib::getVatByAccount($eFinancialYear, '4456')) - array_sum(\journal\OperationLib::getVatByAccount($eFinancialYear, '4457')), 2);

	}

	/** La même TVA avant déduction de celle des immobilisations, base de la dispense (CGI, art. 1693 bis II). */
	private function accountingDueBeforeAssets(\financialYear\FinancialYear $eFinancialYear): float {

		return round($this->accountingDue($eFinancialYear) + array_sum(\journal\OperationLib::getVatByAccount($eFinancialYear, \account\AccountSetting::VAT_ASSET_CLASS)), 2);

	}

	/**
	 * Sans FinancialYearLib : rouvrir un exercice clos ne se fait pas dans le produit, et le cas veut une année
	 * d'avant le début sans exercice clos pour la dire.
	 */
	private function reopen(string $year): void {

		\financialYear\FinancialYear::model()->update($this->financialYearByYear($year), ['status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);
		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

	}

	/** Une année de déclaration montée à la main, civile ou sous option selon son premier jour. */
	private function year(string $from, ?float $deposit, string $depositType = 'amount'): array {

		$to = date('Y-m-d', strtotime($from.' + 1 year - 1 day'));
		$isVatFinancialYear = (substr($from, 5) !== '01-01');

		return [
			'from' => $from,
			'to' => $to,
			'limit' => \vat\VatLib::getAgriculturalAnnualLimitMonth($to, $isVatFinancialYear),
			'depositMonths' => \vat\VatLib::getAgriculturalDepositMonths($from, $to),
			'deposit' => $deposit,
			'depositType' => $depositType,
			'isEstimated' => FALSE,
		];

	}

	/**
	 * Un prévisionnel CA12A monté à la main pour `TreasuryLib::getVatPayments()`, avec ses années et, quand
	 * l'annuelle d'avant le début se règle pendant la période, la ligne qui la porte, nette de ses acomptes et
	 * sans déclaration.
	 */
	private function projection(string $startDate, array $years, ?float $previous = NULL, string $vatCredit = Projection::REFUND): Projection {

		$cProjectionLineTreasury = new \Collection();
		$previousPeriod = NULL;

		if($previous !== NULL) {
			$cProjectionLineTreasury[ProjectionLine::VAT_PREVIOUS] = new ProjectionLine(['line' => ProjectionLine::VAT_PREVIOUS, 'value' => $previous, 'isEntered' => TRUE, 'chosen' => NULL]);
			$previousPeriod = ['from' => $years[0]['from'], 'to' => $years[0]['to'], 'limit' => $years[0]['limit']];
		}

		return new Projection([
			'startDate' => $startDate,
			'endDate' => ProjectionLib::getEndDate($startDate),
			'months' => ProjectionLib::getMonths($startDate),
			'investmentVat' => array_fill_keys(ProjectionLib::getMonths($startDate), 0.0),
			'cProjectionLineTreasury' => $cProjectionLineTreasury,
			'vat' => [
				'system' => Projection::SIMPLIFIE_AGRICOLE,
				'frequency' => Projection::ANNUALLY,
				'cerfa' => \vat\Declaration::CA12A,
				'credit' => $vatCredit,
				'previous' => $previousPeriod,
				'years' => $years,
			],
		]);

	}

	/** Des flux nuls, sauf ceux donnés. */
	private function flows(Projection $eProjection, array $flows): array {
		return array_merge(array_fill_keys($eProjection['months'], 0.0), $flows);
	}

	/** L'année civile : acomptes en mai, août et novembre, le quatrième en février et l'annuelle en mai d'après (§ 30). */
	public function testTheCalendarOfTheCivilYear(): void {

		$eProjection = $this->projection(self::START, [$this->year('2025-01-01', 0.0), $this->year('2026-01-01', 100.0)]);

		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-03' => 600.0]));

		$this->assertEquals([-100.0, -100.0, -100.0], [$payments['months']['2026-05'], $payments['months']['2026-08'], $payments['months']['2026-11']], 'trois acomptes dans l\'année');
		$this->assertEquals([
			['from' => '2026-01-01', 'to' => '2026-12-31', 'month' => '2027-02', 'amount' => -100.0, 'type' => 'deposit'],
			['from' => '2026-01-01', 'to' => '2026-12-31', 'month' => '2027-05', 'amount' => -200.0, 'type' => 'due'],
		], $payments['after'], 'le quatrième en février, l\'annuelle de 600 € moins 400 € d\'acomptes en mai');
		$this->assertEquals(NULL, $payments['partial'], 'rien de laissé de côté');

	}

	/** Sous option, un exercice ouvert en octobre verse en février, mai, août et novembre (§ 40), l'annuelle au cinquième mois. */
	public function testTheCalendarUnderTheOption(): void {

		$eProjection = $this->projection('2026-10-01', [$this->year('2025-10-01', 0.0), $this->year('2026-10-01', 100.0)]);

		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, []));

		$this->assertEquals([-100.0, -100.0, -100.0], [$payments['months']['2027-02'], $payments['months']['2027-05'], $payments['months']['2027-08']], 'février, mai, août');
		$this->assertEquals('2028-02', $this->year('2026-10-01', 0.0)['limit'], 'l\'annuelle de l\'exercice clos en septembre, en février');
		$this->assertEquals(['2027-11', 'deposit'], [$payments['after'][0]['month'], $payments['after'][0]['type']], 'novembre après la fin');

	}

	/** Un acompte versé avant le début n'est ni payé ni retiré de l'annuelle, dont seuls les mois de la période comptent (CL-59). */
	public function testAYearStartedBeforeTheProjection(): void {

		$eProjection = $this->projection('2026-07-01', [$this->year('2025-01-01', 0.0), $this->year('2026-01-01', 100.0), $this->year('2027-01-01', NULL, 'flows')]);

		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-07' => 1500.0]));

		$this->assertEquals([-100.0, -100.0, -100.0], [$payments['months']['2026-08'], $payments['months']['2026-11'], $payments['months']['2027-02']], 'les acomptes d\'août, de novembre et de février');
		$this->assertEquals(-1500.0, $payments['months']['2027-05'], 'en mai 2027, l\'annuelle de 2026 (1 500 € moins 300 € d\'acomptes) et le premier acompte de 2027, un cinquième de 1 500 €');
		$this->assertEquals(['from' => '2026-01-01', 'to' => '2026-06-30'], $payments['partial'], 'le premier semestre laissé de côté');

	}

	/**
	 * La base des acomptes d'après la CA12A : la TVA due de la ligne 23 pour le montant, la TVA brute moins la
	 * ligne 18 pour la dispense (lecture retenue le 2026-10-30). L'exemple de la planche : 3 000 € de TVA brute,
	 * 400 € sur immobilisations, 1 800 € sur les autres achats, 300 € de crédit antérieur, 500 € dus. La base
	 * de dispense fait 1 200 €, sans dispense, et quatre acomptes de 100 €.
	 */
	public function testTheBaseFromTheDeclaration(): void {

		$this->setAnnual();

		$this->insertCa12a('2025-01-01', '2025-12-31', ['15-number' => 3000, '0703' => 400, '0702' => 1800, '0058' => 300, '8900' => 500, \vat\Ca12a_2025Lib::TOTAL_DUE_FIELD => 500]);

		$eProjection = $this->prepare();
		$vat = $eProjection['vat'];

		$this->assertEquals(['due' => 500.0, 'dueBeforeAssets' => 1200.0, 'source' => 'declaration'], array_intersect_key($vat['depositBase'], array_flip(['due', 'dueBeforeAssets', 'source'])), 'la base de la déclaration');
		$this->assertEquals([100.0, 100.0, 'declaration'], [$vat['computedDeposit'], $vat['deposit'], $vat['depositSource']], 'quatre acomptes de 100 €');
		$this->assertEquals(['2026-05', '2026-08', '2026-11', '2027-02'], $vat['years'][1]['depositMonths'], 'en mai, août, novembre et février');
		$this->assertEquals(['from' => '2025-01-01', 'to' => '2025-12-31', 'limit' => '2026-05'], $vat['previous'], 'l\'annuelle de 2025 en mai');

		$payments = $eProjection['treasury']['vatPayments'];

		$this->assertEquals([-600.0, -100.0, -100.0], [$payments['months']['2026-05'], $payments['months']['2026-08'], $payments['months']['2026-11']], 'mai porte l\'annuelle de 500 € et le premier acompte');

		// Les lignes 20 et 2B restent déduites de la base : sans cela, 3 000 − 1 800 − 300 ferait 900 €, et la dispense
		foreach(['0059', '0603'] as $field) {

			\vat\Declaration::model()->whereFrom('2025-01-01')->delete();
			$this->insertCa12a('2025-01-01', '2025-12-31', ['15-number' => 3000, '0702' => 1800, $field => 300, '8900' => 900]);

			$vat = $this->prepare()['vat'];

			$this->assertEquals([1200.0, 180.0], [$vat['depositBase']['dueBeforeAssets'], $vat['computedDeposit']], 'la case '.$field.' ne fait pas basculer la dispense');

		}

		// Les immobilisations ne comptent pas pour la dispense : 1 429 € de base, 315 € dus, 63 € d'acompte
		\vat\Declaration::model()->whereFrom('2025-01-01')->delete();
		$this->insertCa12a('2025-01-01', '2025-12-31', ['15-number' => 1429, '0703' => 1114, '8900' => 315]);

		$this->assertEquals(63.0, $this->prepare()['vat']['computedDeposit'], 'pas de dispense par les immobilisations');

		// Sous 1 000 €, dispensée
		\vat\Declaration::model()->whereFrom('2025-01-01')->delete();
		$this->insertCa12a('2025-01-01', '2025-12-31', ['15-number' => 2700, '0702' => 1800, '8900' => 900]);

		$this->assertEquals(0.0, $this->prepare()['vat']['computedDeposit'], 'une base de 900 € dispense');

		// Une année en crédit n'appelle aucun acompte
		\vat\Declaration::model()->whereFrom('2025-01-01')->delete();
		$this->insertCa12a('2025-01-01', '2025-12-31', ['15-number' => 1500, '0702' => 2000, '0705' => 500]);

		$vat = $this->prepare()['vat'];

		$this->assertEquals([0.0, 0.0], [$vat['depositBase']['dueBeforeAssets'], $vat['computedDeposit']], 'un crédit, aucun acompte');

		// Un brouillon ne dit rien
		\vat\Declaration::model()->whereFrom('2025-01-01')->delete();
		$this->insertCa12a('2025-01-01', '2025-12-31', ['15-number' => 3000, '8900' => 3000], \vat\Declaration::DRAFT);

		$this->assertEquals('accounting', $this->prepare()['vat']['depositSource'], 'la compta prend la place d\'un brouillon');

	}

	/**
	 * Sans déclaration, la base se lit sur la TVA rattachée aux écritures de l'exercice clos dans l'année d'avant
	 * (E1) : la TVA sur immobilisations se retire de l'impôt dû, pas de la base de dispense.
	 */
	public function testTheBaseFromTheAccounting(): void {

		$this->setAnnual();

		$eFinancialYear = $this->financialYear2025();

		$base = $this->prepare()['vat']['depositBase'];
		$due = $this->accountingDue($eFinancialYear);

		$this->assertEquals(['accounting', $due], [$base['source'], $base['due']], 'collectée moins déductible, sur l\'exercice 2025');
		$this->assertTrue($base['eFinancialYear']->is($eFinancialYear), 'l\'exercice nommé');

		$this->writeWithVat($eFinancialYear, '706', \journal\Operation::CREDIT, 10000.0, '44571', 2000.0);
		$this->writeWithVat($eFinancialYear, '2154', \journal\Operation::DEBIT, 5000.0, \account\AccountSetting::VAT_ASSET_CLASS, 1000.0);

		$vat = $this->prepare()['vat'];

		$this->assertEquals(round($due + 1000.0, 2), $vat['depositBase']['due'], '2 000 € collectés, 1 000 € déduits sur une immobilisation');
		$this->assertEquals(round($base['dueBeforeAssets'] + 2000.0, 2), $vat['depositBase']['dueBeforeAssets'], 'la dispense ne voit pas l\'immobilisation');
		$this->assertEquals(\vat\VatLib::getAgriculturalDeposit($vat['depositBase']['due'], $vat['depositBase']['dueBeforeAssets']), $vat['computedDeposit'], 'l\'acompte suit');

		// Un exercice de 2025 encore ouvert ne dit pas la base : à estimer (CL-61)
		$this->reopen('2025');

		$eProjection = $this->prepare();
		$vat = $eProjection['vat'];

		$this->assertEquals([NULL, NULL, 'unknown', 'unknown', TRUE], [$vat['depositBase'], $vat['deposit'], $vat['depositSource'], $vat['years'][1]['depositType'], $vat['isDepositAsked']], 'à estimer');
		$this->assertEquals(0.0, $eProjection['treasury']['vatPayments']['months']['2026-08'], 'aucun acompte ne sort');
		$this->assertEquals(
			$eProjection['cProjectionLineTreasury']->find(fn(ProjectionLine $e) => $e['group'] === ProjectionSetting::VAT and $e['value'] === NULL)->count() + 1,
			$eProjection['settingsGroups'][ProjectionSetting::VAT]['missing'],
			'les acomptes à saisir se comptent avec les lignes du poste TVA'
		);

	}

	/**
	 * Seul un FALSE de l'historique la veille fait une première année, qui verse la TVA de chaque trimestre et
	 * n'a pas d'annuelle avant elle (CGI, art. 1693 bis II) ; un historique qui commence après ne dit rien.
	 */
	public function testTheFirstYear(): void {

		$this->setAnnual();

		$eStructure = \structure\Structure::getConnected();

		\structure\ConfigurationHistoryLib::createForPeriod($eStructure, 'hasVat', FALSE, '2025-01-01');
		\structure\ConfigurationHistoryLib::createForPeriod($eStructure, 'hasVat', TRUE, '2026-01-01');
		\structure\ConfigurationLib::forgetAll();

		$eProjection = $this->prepare();
		$vat = $eProjection['vat'];

		$this->assertEquals(['firstYear', 'firstYear', NULL, FALSE], [$vat['depositSource'], $vat['years'][1]['depositType'], $vat['deposit'], $vat['isDepositAsked']], 'une première année');
		$this->assertEquals(NULL, $vat['previous'], 'sans annuelle avant elle');

		$flows = TreasuryLib::getVatFlows($eProjection);
		$firstQuarter = round($flows['2026-01'] + $flows['2026-02'] + $flows['2026-03'], 2);

		$this->assertEquals(min(0.0, -$firstQuarter), $eProjection['treasury']['vatPayments']['months']['2026-05'], 'la TVA du premier trimestre en mai');

		// Un historique qui commence au premier exercice : inconnu, la base se lit comme d'habitude
		\structure\ConfigurationHistoryLib::deleteHistory($eStructure, '2025-01-01', 'hasVat');
		\structure\ConfigurationHistoryLib::deleteHistory($eStructure, '2024-01-01', 'hasVat');
		\structure\ConfigurationLib::forgetAll();

		$vat = $this->prepare()['vat'];

		$this->assertEquals(NULL, $vat['hasVatBefore']['2026-01-01'], 'l\'historique ne dit rien la veille');
		$this->assertEquals('accounting', $vat['depositSource'], 'pas une première année');

		$this->reopen('2025');

		$vat = $this->prepare()['vat'];

		$this->assertEquals(['unknown', TRUE], [$vat['depositSource'], $vat['isDepositAsked']], 'sans exercice clos, à estimer (CL-61)');
		$this->assertDiffer(NULL, $vat['previous'], 'l\'annuelle d\'avant reste');

	}

	/** L'annuelle d'avant le début d'après sa CA12A enregistrée : le solde, le remboursement demandé, le report. */
	public function testThePreviousFromTheDeclaration(): void {

		$this->setAnnual();

		$this->insertCa12a('2025-01-01', '2025-12-31', ['15-number' => 3000, '0702' => 1800, '8900' => 1200, \vat\Ca12a_2025Lib::TOTAL_DUE_FIELD => 700]);

		$eProjection = $this->prepare();
		$eProjectionLine = $eProjection['cProjectionLineTreasury'][ProjectionLine::VAT_PREVIOUS];

		$this->assertEquals([700.0, SourceLib::VAT_PREVIOUS], [$eProjectionLine['value'], $eProjectionLine['chosen']['source']], 'le total de la ligne 41');
		$this->assertEquals(-700.0 - 240.0, $eProjection['treasury']['vatPayments']['months']['2026-05'], 'en mai, avec le premier acompte de 240 €');

		// Un remboursement demandé
		\vat\Declaration::model()->whereFrom('2025-01-01')->delete();
		$this->insertCa12a('2025-01-01', '2025-12-31', ['15-number' => 3000, '0702' => 1800, '8900' => 1200, \vat\Ca12a_2025Lib::REFUND_MAXIMUM_FIELD => 400, \vat\Ca12a_2025Lib::REFUND_REQUESTED_FIELD => 400]);

		$eProjection = $this->prepare();

		$this->assertEquals(-400.0, $eProjection['cProjectionLineTreasury'][ProjectionLine::VAT_PREVIOUS]['value'], 'un solde excédentaire, en négatif');
		$this->assertEquals(400.0, $eProjection['treasury']['vatPayments']['months']['2026-06'], 'remboursé en juin');

		// Un report
		\vat\Declaration::model()->whereFrom('2025-01-01')->delete();
		$this->insertCa12a('2025-01-01', '2025-12-31', ['15-number' => 3000, '0702' => 1800, '8900' => 1200, \vat\Ca12a_2025Lib::REFUND_MAXIMUM_FIELD => 400, \vat\Ca12a_2025Lib::CARRIED_CREDIT_FIELD => 400]);

		$eProjection = $this->prepare();

		$this->assertEquals(0.0, $eProjection['treasury']['vatPayments']['months']['2026-06'], 'rien ne rentre');
		$this->assertEquals([Projection::CARRY, 'declaration'], [$eProjection['vat']['credit'], $eProjection['vat']['creditSource']], 'le crédit se reporte, comme la déclaration');

	}

	/**
	 * Sans déclaration, l'annuelle d'avant le début se calcule sur la compta de son année, moins quatre acomptes
	 * lus sur l'année d'avant elle ; sans elle, pris égaux à ceux de l'année et signalés (CL-64). Une saisie
	 * passe devant.
	 */
	public function testThePreviousFromTheAccounting(): void {

		$this->setAnnual();

		$eProjection = $this->prepare();
		$vat = $eProjection['vat'];

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$deposit2024 = $vat['years'][0]['deposit'];

		$this->assertEquals(FALSE, $vat['years'][0]['isEstimated'], 'les acomptes de 2025 se lisent sur 2024');
		$this->assertEquals(\vat\VatLib::getAgriculturalDeposit($this->accountingDue($eFinancialYear2024), $this->accountingDueBeforeAssets($eFinancialYear2024)), $deposit2024, 'un cinquième de la TVA de 2024, ou la dispense que décide sa TVA avant immobilisations');

		$eProjectionLine = $eProjection['cProjectionLineTreasury'][ProjectionLine::VAT_PREVIOUS];

		$this->assertEquals(SourceLib::VAT_PREVIOUS_COMPUTED, $eProjectionLine['chosen']['source'], 'calculée');
		$this->assertEquals(round($vat['depositBase']['due'] - 4 * $deposit2024, 2), $eProjectionLine['value'], 'la TVA de 2025 moins ses quatre acomptes');

		// Sans exercice clos en 2024, les acomptes de 2025 sont ceux de 2026
		$this->reopen('2024');

		$eProjection = $this->prepare();
		$vat = $eProjection['vat'];
		$eProjectionLine = $eProjection['cProjectionLineTreasury'][ProjectionLine::VAT_PREVIOUS];

		$this->assertEquals([TRUE, $vat['deposit']], [$vat['years'][0]['isEstimated'], $vat['years'][0]['deposit']], 'estimés égaux à ceux de l\'année');
		$this->assertTrue($eProjectionLine['chosen']['isEstimated'], 'et signalés');
		$this->assertEquals(round($vat['depositBase']['due'] - 4 * $vat['deposit'], 2), $eProjectionLine['value'], 'retirés de l\'annuelle');

		// Saisie, elle passe devant le calcul
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => substr(self::START, 0, 7), 'line' => ProjectionLine::VAT_PREVIOUS, 'amount' => '500', 'variationPercent' => '', 'comment' => '']), 'l\'annuelle d\'avant se saisit');
		$this->assertEquals(500.0, $this->prepare()['cProjectionLineTreasury'][ProjectionLine::VAT_PREVIOUS]['value'], 'la saisie');

	}

	/**
	 * Le crédit de l'annuelle se rembourse le mois qui suit son mois limite dès 150 €, se reporte sinon ou quand
	 * l'hypothèse le reporte ; l'excédent d'acomptes est restitué sans seuil, à part du crédit (CL-66).
	 */
	public function testTheCredit(): void {

		$years = [$this->year('2025-01-01', 0.0), $this->year('2026-01-01', 0.0)];

		$eProjection = $this->projection(self::START, $years, -100.0);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, []));

		$this->assertEquals(0.0, $payments['months']['2026-06'], 'un crédit de 100 € ne rentre pas');
		$this->assertEquals(['amount' => 100.0, 'month' => '2026-12'], $payments['carried'], 'il se reporte jusqu\'au bout');

		$eProjection = $this->projection(self::START, $years, -150.0);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, []));

		$this->assertEquals(150.0, $payments['months']['2026-06'], '150 € remboursés en juin');

		$eProjection = $this->projection(self::START, $years, -150.0, Projection::CARRY);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-04' => 500.0]));

		$this->assertEquals(0.0, $payments['months']['2026-06'], 'tout reporter, rien ne rentre');
		$this->assertEquals([['from' => '2026-01-01', 'to' => '2026-12-31', 'month' => '2027-05', 'amount' => -350.0, 'type' => 'due']], $payments['after'], 'le crédit s\'impute sur l\'annuelle de 2026');

		// Une immobilisation en mars met l'année en crédit : l'excédent d'acomptes et le crédit rentrent ensemble
		$eProjection = $this->projection(self::START, [$this->year('2025-01-01', 0.0), $this->year('2026-01-01', 100.0)]);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-03' => -2000.0, '2026-06' => 900.0]));

		$this->assertEquals(-100.0, $payments['months']['2026-05'], 'l\'acompte de mai reste dû');
		$this->assertEquals([
			['from' => '2026-01-01', 'to' => '2026-12-31', 'month' => '2027-02', 'amount' => -100.0, 'type' => 'deposit'],
			['from' => '2026-01-01', 'to' => '2026-12-31', 'month' => '2027-06', 'amount' => 400.0, 'type' => 'excess'],
			['from' => '2026-01-01', 'to' => '2026-12-31', 'month' => '2027-06', 'amount' => 1100.0, 'type' => 'credit'],
		], $payments['after'], '400 € d\'acomptes restitués et 1 100 € de crédit remboursés en juin 2027');

		// Un excédent de 120 €, sous le seuil, restitué quand même
		$eProjection = $this->projection(self::START, [$this->year('2025-01-01', 100.0), $this->year('2026-01-01', 0.0)], -120.0);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, []));

		$this->assertEquals(-100.0, $payments['months']['2026-02'], 'le quatrième acompte de 2025 en février');
		$this->assertEquals(120.0, $payments['months']['2026-06'], 'l\'excédent de 120 € restitué en juin');

		// 400 € d'acomptes, une TVA de l'année à −100 € : l'excédent rentre, le crédit sous le seuil se reporte
		$eProjection = $this->projection(self::START, [$this->year('2025-01-01', 100.0), $this->year('2026-01-01', 0.0)], -500.0);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, []));

		$this->assertEquals(400.0, $payments['months']['2026-06'], '400 € restitués');
		$this->assertEquals(['amount' => 100.0, 'month' => '2026-12'], $payments['carried'], 'le crédit de 100 € reporté');

	}

	/**
	 * L'acompte saisi remplace ceux de l'année du début, pas ceux de l'année d'avant ; égal au calcul il revient à
	 * NULL, sans calcul il reste, à zéro il suspend les acomptes, et le panneau n'existe que pour une CA12A.
	 */
	public function testTheEnteredDeposit(): void {

		$this->setAnnual();

		$this->insertCa12a('2025-01-01', '2025-12-31', ['15-number' => 3000, '0703' => 400, '0702' => 1800, '0058' => 300, '8900' => 500, \vat\Ca12a_2025Lib::TOTAL_DUE_FIELD => 500]);

		$start = substr(self::START, 0, 7);

		$depositBefore = $this->prepare()['vat']['years'][0]['deposit'];

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => $start, 'panel' => 'deposit', 'vatDeposit' => '250']), 'l\'acompte se saisit');
		$this->assertEquals(250.0, ProjectionLib::getByStartDate(self::START)['vatDeposit'], 'et s\'enregistre');

		$eProjection = $this->prepare();
		$vat = $eProjection['vat'];

		$this->assertEquals([250.0, 100.0, TRUE], [$vat['deposit'], $vat['computedDeposit'], $vat['isDepositEntered']], 'la saisie, à côté du calcul');
		$this->assertEquals($depositBefore, $vat['years'][0]['deposit'], 'les acomptes de 2025 ne changent pas');
		$this->assertEquals(-250.0, $eProjection['treasury']['vatPayments']['months']['2026-08'], 'août verse la saisie');
		$this->assertEquals(round(-$depositBefore, 2), $eProjection['treasury']['vatPayments']['months']['2026-02'], 'février verse l\'acompte de 2025');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => $start, 'panel' => 'deposit', 'vatDeposit' => '100']), 'le calcul se saisit');
		$this->assertEquals(NULL, ProjectionLib::getByStartDate(self::START)['vatDeposit'], 'et revient à NULL');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => $start, 'panel' => 'deposit', 'vatDeposit' => '0']), 'zéro se saisit');

		$eProjection = $this->prepare();

		$this->assertEquals(0.0, $eProjection['vat']['deposit'], 'les acomptes suspendus');
		$this->assertEquals(0.0, $eProjection['treasury']['vatPayments']['months']['2026-08'], 'août ne verse rien');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doResetVat', ['start' => $start, 'panel' => 'deposit']), 'l\'acompte revient au calcul');
		$this->assertEquals(NULL, ProjectionLib::getByStartDate(self::START)['vatDeposit'], 'en NULL');

		$this->assertEquals(\FailAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => $start, 'panel' => 'deposit', 'vatDeposit' => '-5']), 'un acompte négatif se refuse');

		// Sans calcul, la saisie reste
		\vat\Declaration::model()->whereFrom('2025-01-01')->delete();
		$this->reopen('2025');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => $start, 'panel' => 'deposit', 'vatDeposit' => '100']), 'un acompte à estimer se saisit');
		$this->assertEquals(100.0, ProjectionLib::getByStartDate(self::START)['vatDeposit'], 'et reste');

		// Hors CA12A, le panneau n'existe pas
		$this->setFinancialYears(['vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, 'vatFrequency' => \financialYear\FinancialYear::QUARTERLY]);

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => $start, 'panel' => 'deposit', 'vatDeposit' => '100']), 'une CA3 n\'a pas d\'acompte');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'projection/projection:doResetVat', ['start' => $start, 'panel' => 'deposit']), 'ni de retour au calcul');

	}

}
?>
