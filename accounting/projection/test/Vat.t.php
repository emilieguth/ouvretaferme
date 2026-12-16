<?php
namespace projection;

/**
 * La TVA d'une CA3 dans le prévisionnel (lot 3, bout 4), celle de la CA12A étant dans `VatDepositTest`, sur F1 du décor (`ProjectionFixtureTest`) : les
 * hypothèses de régime, de fréquence et de crédit, le taux de chaque ligne, la TVA des flux, ce qui se verse
 * ou se rembourse, et la TVA d'avant la période.
 *
 * Les versements se calculent sur des prévisionnels montés à la main, pour que chaque montant attendu se lise
 * dans le cas ; le reste passe par `prepare()` et par la page.
 *
 * Lancement : dev/test package=projection file=Vat
 */
class VatTest extends ProjectionFixtureTest {

	private function setVat(?string $vatSystem, ?string $vatFrequency): void {
		$this->setFinancialYears(['vatSystem' => $vatSystem, 'vatFrequency' => $vatFrequency]);
	}

	/**
	 * Sans DeclarationLib ni build() : une déclaration se calcule et s'enregistre sur l'écran de TVA, et le cas
	 * ne veut que ses bornes, son statut et les cases que le prévisionnel lit.
	 */
	private function insertDeclaration(string $from, string $to, string $status, array $data): void {

		$eDeclaration = new \vat\Declaration([
			'from' => $from,
			'to' => $to,
			'limit' => $to,
			'status' => $status,
			'cerfa' => \vat\Declaration::CA3,
			'data' => $data,
			'financialYear' => $this->financialYear2025(),
		]);

		\vat\Declaration::model()->insert($eDeclaration);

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

	/**
	 * Un prévisionnel monté à la main pour `TreasuryLib::getVatPayments()`, sans TVA d'avant la période sauf
	 * `$previous`, ['from', 'to', 'limit', 'value'], et sans déclaration de cette période sauf `$decision`,
	 * ['due', 'refunded', 'carried'], qu'une ligne saisie (`$isEntered`) laisse de côté.
	 */
	private function projection(string $startDate, string $vatSystem, string $vatFrequency, string $vatCredit, ?array $previous = NULL, ?array $decision = NULL, bool $isEntered = FALSE): Projection {

		$cProjectionLineTreasury = new \Collection();

		if($previous !== NULL) {
			$cProjectionLineTreasury[ProjectionLine::VAT_PREVIOUS] = new ProjectionLine([
				'line' => ProjectionLine::VAT_PREVIOUS,
				'value' => $previous['value'],
				'isEntered' => $isEntered,
				'chosen' => ($decision === NULL) ? NULL : ['source' => SourceLib::VAT_PREVIOUS] + $decision,
			]);
			unset($previous['value']);
		}

		return new Projection([
			'startDate' => $startDate,
			'endDate' => ProjectionLib::getEndDate($startDate),
			'months' => ProjectionLib::getMonths($startDate),
			'cProjectionLineTreasury' => $cProjectionLineTreasury,
			'vat' => [
				'system' => $vatSystem,
				'frequency' => $vatFrequency,
				'cerfa' => \vat\DeclarationLib::getCerfaBySystem($vatSystem, $vatFrequency),
				'credit' => $vatCredit,
				'previous' => $previous,
			],
		]);

	}

	/** Des flux nuls, sauf ceux donnés. */
	private function flows(Projection $eProjection, array $flows): array {
		return array_merge(array_fill_keys($eProjection['months'], 0.0), $flows);
	}

	/** Les hypothèses se lisent sur l'exercice qui couvre le début, et ne se montrent qu'à un redevable (R18, CL-12). */
	public function testTheHypotheses(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setVat(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);

		$eProjection = $this->prepare();
		$vat = $eProjection['vat'];

		$this->assertTrue($vat['isShown'], 'le poste TVA se montre à un redevable');
		$this->assertEquals([Projection::SIMPLIFIE_AGRICOLE, Projection::QUARTERLY, 'financialYear'], [$vat['system'], $vat['frequency'], $vat['systemSource']], 'le régime de l\'exercice 2026');
		$this->assertEquals(\vat\Declaration::CA3, $vat['cerfa'], 'une CA3');
		$this->assertTrue($vat['isComputed'], 'que le prévisionnel calcule');
		$this->assertEquals(Projection::REFUND, $vat['credit'], 'remboursé dès le seuil sans déclaration');
		$this->assertTrue(array_key_exists(ProjectionSetting::VAT, $eProjection['settingsGroups']), 'le poste TVA');
		$this->assertDiffer(NULL, $this->row($eProjection, 'vatFlows'), 'le rang de la TVA des flux');
		$this->assertDiffer(NULL, $this->row($eProjection, 'vatPayments'), 'le rang des versements');

		// L'annuelle du simplifié agricole se calcule, celle du réel simplifié reste hors taxes
		$this->setVat(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY);

		$eProjection = $this->prepare();

		$this->assertEquals(\vat\Declaration::CA12A, $eProjection['vat']['cerfa'], 'une CA12A');
		$this->assertTrue($eProjection['vat']['isComputed'], 'qui se calcule');
		$this->assertDiffer(NULL, $this->row($eProjection, 'vatFlows'), 'avec son rang de TVA');

		$this->setVat(\financialYear\FinancialYear::REEL_SIMPLIFIE, \financialYear\FinancialYear::ANNUALLY);

		$eProjection = $this->prepare();

		$this->assertFalse($eProjection['vat']['isComputed'], 'une CA12 ne se calcule pas');
		$this->assertTrue(array_key_exists(ProjectionSetting::VAT, $eProjection['settingsGroups']), 'mais son poste se montre');
		$this->assertEquals(NULL, $this->row($eProjection, 'vatFlows'), 'sans rang de TVA');
		$this->assertEquals(NULL, $eProjection['cProjectionLine'][ProjectionLine::PURCHASES]['vatRateValue'], 'ni taux');

		// Sans réglages, le simplifié agricole annuel par défaut (CL-18)
		$this->setVat(NULL, NULL);

		$vat = $this->prepare()['vat'];

		$this->assertEquals([Projection::SIMPLIFIE_AGRICOLE, Projection::ANNUALLY, 'default'], [$vat['system'], $vat['frequency'], $vat['systemSource']], 'l\'hypothèse par défaut');

		// Un non redevable n'a ni poste, ni rang, ni taux (CL-12)
		$this->setVat(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);
		$this->setHasVat(FALSE);

		$eProjection = $this->prepare();

		$this->assertFalse($eProjection['vat']['isShown'], 'pas de poste TVA');
		$this->assertFalse(array_key_exists(ProjectionSetting::VAT, $eProjection['settingsGroups']), 'absent du paramétrage');
		$this->assertDiffer(ProjectionSetting::VAT, ProjectionLib::getSelectedGroup($eProjection, ProjectionSetting::VAT), 'ne se demande pas par l\'adresse');
		$this->assertEquals(NULL, $this->row($eProjection, 'vatFlows'), 'sans rang de TVA');

	}

	/**
	 * Le réel simplifié se lit tel quel jusqu'à l'exercice qui comprend le 31/12/2026, comme le réel normal
	 * trimestriel au-delà (CL-17).
	 */
	public function testTheSimplifiedSystemEnds(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setVat(\financialYear\FinancialYear::REEL_SIMPLIFIE, \financialYear\FinancialYear::ANNUALLY);

		$vat = $this->prepare()['vat'];

		$this->assertEquals([Projection::REEL_SIMPLIFIE, Projection::ANNUALLY, 'financialYear'], [$vat['system'], $vat['frequency'], $vat['systemSource']], 'en 2026, le réel simplifié');
		$this->assertFalse($vat['isComputed'], 'une CA12, non calculée');

		$vat = $this->prepare('2027-01-01')['vat'];

		$this->assertEquals([Projection::REEL_NORMAL, Projection::QUARTERLY, 'normal'], [$vat['system'], $vat['frequency'], $vat['systemSource']], 'en 2027, le réel normal trimestriel');
		$this->assertTrue($vat['isComputed'], 'une CA3');

		$this->assertTrue(ProjectionLib::acceptVatSystem(Projection::REEL_SIMPLIFIE, Projection::ANNUALLY, '2026-01-01', '2026-12-31'), 'le réel simplifié en 2026');
		$this->assertFalse(ProjectionLib::acceptVatSystem(Projection::REEL_SIMPLIFIE, Projection::ANNUALLY, '2027-01-01', '2026-12-31'), 'pas en 2027');
		$this->assertFalse(ProjectionLib::acceptVatSystem(Projection::REEL_SIMPLIFIE, Projection::QUARTERLY, '2026-01-01', '2026-12-31'), 'jamais trimestriel');
		$this->assertFalse(ProjectionLib::acceptVatSystem(Projection::REEL_NORMAL, Projection::ANNUALLY, '2026-01-01', '2026-12-31'), 'le réel normal jamais annuel');

	}

	/**
	 * Chaque panneau enregistre ses hypothèses sans toucher à celles de l'autre, une hypothèse égale au calcul
	 * revient à NULL, et le retour au calcul ne vide que son panneau (CL-16).
	 */
	public function testTheVatPanels(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setVat(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);

		$start = substr(self::START, 0, 7);

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => $start, 'panel' => 'system', 'vatSystem' => Projection::REEL_NORMAL, 'vatFrequency' => Projection::MONTHLY]), 'le régime s\'enregistre');
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => $start, 'panel' => 'credit', 'vatCredit' => Projection::CARRY]), 'le crédit s\'enregistre');

		$eProjection = ProjectionLib::getByStartDate(self::START);

		$this->assertEquals([Projection::REEL_NORMAL, Projection::MONTHLY, Projection::CARRY], [$eProjection['vatSystem'], $eProjection['vatFrequency'], $eProjection['vatCredit']], 'le crédit garde le régime et la fréquence');

		$vat = $this->prepare()['vat'];

		$this->assertTrue($vat['isSystemEntered'], 'une hypothèse qui diffère de l\'exercice se signale');
		$this->assertEquals([Projection::REEL_NORMAL, Projection::MONTHLY], [$vat['system'], $vat['frequency']], 'et s\'applique');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doResetVat', ['start' => $start, 'panel' => 'system']), 'le régime revient au calcul');

		$eProjection = ProjectionLib::getByStartDate(self::START);

		$this->assertEquals([NULL, NULL, Projection::CARRY], [$eProjection['vatSystem'], $eProjection['vatFrequency'], $eProjection['vatCredit']], 'le crédit reste');

		// Le crédit égal au calcul revient à NULL
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => $start, 'panel' => 'credit', 'vatCredit' => Projection::REFUND]), 'le crédit calculé s\'enregistre');
		$this->assertEquals(NULL, ProjectionLib::getByStartDate(self::START)['vatCredit'], 'en NULL');

		$this->assertEquals(\FailAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => $start, 'panel' => 'system', 'vatSystem' => Projection::REEL_NORMAL, 'vatFrequency' => Projection::ANNUALLY]), 'le réel normal annuel se refuse');
		$this->assertEquals(NULL, ProjectionLib::getByStartDate(self::START)['vatSystem'], 'sans rien écrire');

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => $start, 'panel' => 'other', 'vatCredit' => Projection::CARRY]), 'un panneau inconnu se refuse');

		$this->setHasVat(FALSE);

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'projection/projection:doUpdateVat', ['start' => $start, 'panel' => 'credit', 'vatCredit' => Projection::CARRY]), 'un non redevable n\'a pas d\'hypothèse');

	}

	/** Le taux de chaque ligne en banque, sa saisie, et la ligne qui ne porte qu'un taux (R15, CL-23, CL-24). */
	public function testTheRates(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setVat(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);

		$eProjection = $this->prepare();

		foreach($eProjection['cProjectionLine'] as $line => $eProjectionLine) {

			if($eProjectionLine['bank'] === FALSE) {
				$this->assertEquals(NULL, $eProjectionLine['vatRateValue'], $line.' : hors banque, pas de taux');
				continue;
			}

			$default = match($line) {
				ProjectionLine::SALES => $eProjection['privateVatRate'],
				ProjectionLine::PURCHASES, ProjectionLine::EXTERNAL_SERVICES => 10.0,
				default => 0.0,
			};

			$this->assertEquals($eProjection['referenceVatRates'][$line] ?? $default, $eProjectionLine['vatRateComputed'], $line.' : le taux de la référence, sinon le défaut');

		}

		$start = substr(self::START, 0, 7);

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => $start, 'line' => ProjectionLine::PURCHASES, 'vatRate' => '20']), 'un taux se choisit');

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertEquals([20.0, 20.0, 'entered'], [$eProjectionLine['vatRate'], $eProjectionLine['vatRateValue'], $eProjectionLine['vatRateSource']], 'et s\'applique');
		$this->assertTrue($eProjectionLine->exists(), 'sur une ligne qui ne porte que lui');
		$this->assertFalse($eProjectionLine['isEntered'], 'sans ressaisir la ligne');

		// Une saisie puis le retour au calcul gardent le taux
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => $start, 'line' => ProjectionLine::PURCHASES, 'amount' => '5000', 'variationPercent' => '', 'comment' => '']), 'un montant se saisit');
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doResetLine', ['start' => $start, 'line' => ProjectionLine::PURCHASES]), 'puis revient au calcul');

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertEquals([FALSE, 20.0], [$eProjectionLine['isEntered'], $eProjectionLine['vatRate']], 'le taux reste');

		// Le taux égal au calcul revient à NULL, et la ligne qui n'avait que lui disparaît
		$computed = $eProjectionLine['vatRateComputed'];

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => $start, 'line' => ProjectionLine::PURCHASES, 'vatRate' => (string)$computed]), 'le taux calculé se choisit');

		$eProjectionLine = $this->prepare()['cProjectionLine'][ProjectionLine::PURCHASES];

		$this->assertEquals([NULL, FALSE], [$eProjectionLine['vatRate'], $eProjectionLine->exists()], 'la ligne disparaît');

		$this->assertEquals(\FailAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => $start, 'line' => ProjectionLine::PURCHASES, 'vatRate' => '120']), 'un taux au-delà de 100 % se refuse');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => $start, 'line' => ProjectionLine::DEPRECIATION, 'vatRate' => '20']), 'une ligne hors banque n\'a pas de taux');

		// Une CA12 ne propose pas de taux
		$this->setVat(\financialYear\FinancialYear::REEL_SIMPLIFIE, \financialYear\FinancialYear::ANNUALLY);

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => $start, 'line' => ProjectionLine::PURCHASES, 'vatRate' => '20']), 'ni une CA12');

	}

	/**
	 * Sans exercice clos de douze mois, les taux se lisent sur les douze derniers mois par date d'écriture, comme les
	 * montants qu'ils divisent (R15) : ni le taux par défaut, ni la TVA d'une écriture hors de la fenêtre.
	 */
	public function testTheRatesOfASlidingReference(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setVat(\financialYear\FinancialYear::REEL_NORMAL, \financialYear\FinancialYear::QUARTERLY);
		$this->setFinancialYears(['status' => \financialYear\FinancialYear::OPEN]);

		$eFinancialYear = $this->financialYear2025();

		// La fenêtre court d'octobre 2025 à septembre 2026, le 15 juin 2025 en est dehors
		$this->writeWithVat($eFinancialYear, '6011', \journal\Operation::DEBIT, 1000.0, '44566', 200.0, '2025-11-15');
		$this->writeWithVat($eFinancialYear, '6011', \journal\Operation::DEBIT, 1000.0, '44566', 55.0, '2025-06-15');
		$this->writeWithVat($eFinancialYear, '701', \journal\Operation::CREDIT, 1000.0, '44571', 55.0, '2025-11-15');

		$eProjection = $this->prepare();

		$this->assertFalse($eProjection['isReferenceClosed'], 'aucun exercice clos');
		$this->assertEquals([1000.0, 1000.0], [$eProjection['referenceTotals'][ProjectionLine::SALES], $eProjection['referenceTotals'][ProjectionLine::PURCHASES]], 'les montants de la fenêtre seule');
		$this->assertEquals([5.5, 20.0], [$eProjection['referenceVatRates'][ProjectionLine::SALES], $eProjection['referenceVatRates'][ProjectionLine::PURCHASES]], 'la TVA collectée et la déductible, sur la fenêtre seule');
		$this->assertEquals(20.0, $eProjection['cProjectionLine'][ProjectionLine::PURCHASES]['vatRateComputed'], 'et la ligne la prend');

	}

	/**
	 * Une écriture contre la banque, avec sa ligne de TVA rattachée par `operation`, comme le journal l'écrit.
	 * Sans OperationLib : le cas ne veut que les montants et le rattachement, pas l'équilibre de la pièce.
	 */
	private function writeWithVat(\financialYear\FinancialYear $eFinancialYear, string $class, string $type, float $amount, string $vatClass, float $vat, string $date): void {

		$this->write($eFinancialYear, $class, $type, $amount, $date);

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
			'date' => $date,
			'paymentDate' => NULL,
			'description' => 'Décor du prévisionnel',
			'amount' => $vat,
			'type' => $type,
		]);

		$eOperationVat['occurredAt'] ??= $eOperationVat['date'];
		\journal\Operation::model()->insert($eOperationVat);

	}

	/**
	 * Une bascule entre TVA calculée et CA12 ne redessine du résultat que les lignes de
	 * `getProjectionLinesWithVatRate()` : ce sont exactement celles où le taux paraît d'un côté et disparaît de l'autre.
	 */
	public function testTheLinesRedrawnBySwitch(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setVat(\financialYear\FinancialYear::REEL_NORMAL, \financialYear\FinancialYear::QUARTERLY);

		$eProjection = $this->prepare();
		$this->assertTrue($eProjection['vat']['isComputed'], 'une CA3 se calcule');

		$linesWithRate = array_keys($eProjection['cProjectionLine']->find(fn(ProjectionLine $eProjectionLine) => $eProjectionLine['vatRateComputed'] !== NULL)->getArrayCopy());
		$this->assertTrue(count($linesWithRate) > 0, 'des lignes portent un taux');
		$this->assertEquals($linesWithRate, array_keys(ProjectionLib::getProjectionLinesWithVatRate($eProjection)->getArrayCopy()), 'ce sont les lignes redessinées');

		$this->setVat(\financialYear\FinancialYear::REEL_SIMPLIFIE, \financialYear\FinancialYear::ANNUALLY);

		$eProjection = $this->prepare();
		$this->assertFalse($eProjection['vat']['isComputed'], 'une CA12 ne se calcule pas');

		$this->assertEquals([], array_keys($eProjection['cProjectionLine']->find(fn(ProjectionLine $eProjectionLine) => $eProjectionLine['vatRateComputed'] !== NULL)->getArrayCopy()), 'aucune ligne ne porte de taux');
		$this->assertEquals($linesWithRate, array_keys(ProjectionLib::getProjectionLinesWithVatRate($eProjection)->getArrayCopy()), 'et ce sont les mêmes lignes qui le perdent');

	}

	/**
	 * Le taux de la référence : la TVA rattachée aux comptes de la ligne sur leur montant hors taxes, en
	 * sens contraire pour un produit. Une immobilisation n'en fait pas, un taux hors de 0 à 100 % non plus.
	 */
	public function testTheReferenceRates(): void {

		$partition = ProjectionLib::getPartition(array_keys(ProjectionSetting::LINES), \financialYear\FinancialYear::AGRICULTURAL);

		$rates = SourceLib::getReferenceVatRates(
			['70100000' => -55.0, '60110000' => 50.0, '61300000' => 20.0, '21540000' => 400.0, '62200000' => -10.0],
			$partition,
			array_merge(array_fill_keys(array_keys(ProjectionSetting::LINES), 0.0), [ProjectionLine::SALES => 1000.0, ProjectionLine::PURCHASES => 500.0, ProjectionLine::EXTERNAL_SERVICES => 100.0]),
			[ProjectionLine::SALES, ProjectionLine::PURCHASES, ProjectionLine::EXTERNAL_SERVICES, ProjectionLine::TAXES]
		);

		$this->assertEquals([
			ProjectionLine::SALES => 5.5,
			ProjectionLine::PURCHASES => 10.0,
			ProjectionLine::EXTERNAL_SERVICES => 10.0,
			ProjectionLine::TAXES => NULL,
		], $rates, 'collectée en négatif, déductible en positif, l\'immobilisation écartée');

		$rates = SourceLib::getReferenceVatRates(['60110000' => -50.0], $partition, array_merge(array_fill_keys(array_keys(ProjectionSetting::LINES), 0.0), [ProjectionLine::PURCHASES => 500.0]), [ProjectionLine::PURCHASES]);

		$this->assertEquals([ProjectionLine::PURCHASES => NULL], $rates, 'un taux négatif n\'en est pas un');

		// La requête sur le journal : une ligne de TVA rattachée à son écriture
		$eFinancialYear = $this->financialYear2025();

		$before = \journal\OperationLib::getVatByAccount($eFinancialYear, '4457')[\account\AccountLabelLib::pad('706')] ?? 0.0;

		$this->write($eFinancialYear, '706', \journal\Operation::CREDIT, 1000.0);

		$eOperationParent = \journal\Operation::model()
			->select('id')
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel(\account\AccountLabelLib::pad('706'))
			->sort(['id' => SORT_DESC])
			->get();

		// Sans OperationLib : l'exercice de référence est clos, et le cas ne veut que la ligne de TVA rattachée
		$eOperationVat = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => '44571',
			'accountLabel' => \account\AccountLabelLib::pad('44571'),
			'operation' => $eOperationParent,
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'Décor du prévisionnel',
			'amount' => 55.0,
			'type' => \journal\Operation::CREDIT,
		]);

		$eOperationVat['occurredAt'] ??= $eOperationVat['date'];
		\journal\Operation::model()->insert($eOperationVat);

		$after = \journal\OperationLib::getVatByAccount($eFinancialYear, '4457')[\account\AccountLabelLib::pad('706')];

		$this->assertEquals(round($before - 55.0, 2), $after, 'la TVA collectée sur le compte de l\'écriture, au crédit');

	}

	/** La TVA du mois : collectée moins déductible, sur les lignes en banque, zéro hors redevabilité (R14, R19). */
	public function testTheFlows(): void {

		$months = ProjectionLib::getMonths(self::START);

		$cProjectionLine = new \Collection([
			ProjectionLine::SALES => new ProjectionLine(['product' => TRUE, 'vatRateValue' => 5.5, 'months' => array_fill_keys($months, 1000.0)]),
			ProjectionLine::PURCHASES => new ProjectionLine(['product' => FALSE, 'vatRateValue' => 10.0, 'months' => array_fill_keys($months, 200.0)]),
			ProjectionLine::DEPRECIATION => new ProjectionLine(['product' => FALSE, 'vatRateValue' => NULL, 'months' => array_fill_keys($months, 900.0)]),
		]);

		$hasVatMonths = array_fill_keys($months, TRUE);
		$hasVatMonths['2026-01'] = FALSE;

		$flows = TreasuryLib::getVatFlows(new Projection([
			'months' => $months,
			'cProjectionLine' => $cProjectionLine,
			'investmentVat' => array_fill_keys($months, 0.0),
			'vat' => ['hasVatMonths' => $hasVatMonths],
		]));

		$this->assertEquals(0.0, $flows['2026-01'], 'un mois non redevable');
		$this->assertEquals(35.0, $flows['2026-02'], '55 collectés, 20 déductibles, rien hors banque');

	}

	/**
	 * Le simplifié agricole trimestriel verse au deuxième mois ; un crédit se rembourse le mois qui suit son mois
	 * limite à partir de 760 €, se reporte sinon, et un reste au-delà de la fin se nomme (R20, R21, R23, R25).
	 */
	public function testThePaymentsByQuarter(): void {

		$eProjection = $this->projection(self::START, Projection::SIMPLIFIE_AGRICOLE, Projection::QUARTERLY, Projection::REFUND);

		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, [
			'2026-01' => 100.0, '2026-02' => 100.0, '2026-03' => 100.0,
			'2026-05' => -800.0,
			'2026-08' => -700.0,
			'2026-11' => 1000.0,
		]));

		$this->assertEquals(-300.0, $payments['months']['2026-05'], 'le premier trimestre, le 5 mai');
		$this->assertEquals(800.0, $payments['months']['2026-09'], 'un crédit de 800 € en août, remboursé en septembre');
		$this->assertEquals(0.0, $payments['months']['2026-11'], 'un crédit de 700 € se reporte');
		$this->assertEquals([['from' => '2026-10-01', 'to' => '2026-12-31', 'month' => '2027-02', 'amount' => -300.0, 'type' => 'due']], $payments['after'], 'le quatrième trimestre, net du report, en février 2027');
		$this->assertEquals(NULL, $payments['carried'], 'rien de reporté au-delà');
		$this->assertEquals(NULL, $payments['partial'], 'aucun mois laissé de côté');

		$eProjection = $this->projection(self::START, Projection::SIMPLIFIE_AGRICOLE, Projection::QUARTERLY, Projection::CARRY);

		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-05' => -800.0]));

		$this->assertEquals(0.0, array_sum($payments['months']), 'un crédit reporté ne rentre pas');
		$this->assertEquals(['amount' => 800.0, 'month' => '2026-12'], $payments['carried'], 'il se nomme au-delà de décembre');

	}

	/** Le mensuel verse le mois qui suit, et une période à cheval sur le début ne compte que ses mois (CL-59). */
	public function testThePaymentsByMonthAndPartialQuarter(): void {

		$eProjection = $this->projection(self::START, Projection::SIMPLIFIE_AGRICOLE, Projection::MONTHLY, Projection::REFUND);

		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-01' => 100.0]));

		$this->assertEquals(-100.0, $payments['months']['2026-02'], 'janvier en février');

		$eProjection = $this->projection('2026-02-01', Projection::REEL_NORMAL, Projection::QUARTERLY, Projection::REFUND);

		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-02' => 100.0, '2026-03' => 100.0]));

		$this->assertEquals(-200.0, $payments['months']['2026-04'], 'février et mars, en avril au réel normal');
		$this->assertEquals(['from' => '2026-01-01', 'to' => '2026-01-31'], $payments['partial'], 'janvier laissé de côté');

	}

	/** La TVA d'avant la période ouvre la chaîne : une dette sort, un crédit de décembre se rembourse dès 150 €. */
	public function testThePaymentsOfThePreviousPeriod(): void {

		$previous = ['from' => '2025-10-01', 'to' => '2025-12-31', 'limit' => '2026-01'];

		$eProjection = $this->projection(self::START, Projection::REEL_NORMAL, Projection::QUARTERLY, Projection::REFUND, $previous + ['value' => 1200.0]);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, []));

		$this->assertEquals(-1200.0, $payments['months']['2026-01'], 'la dette au mois limite');

		$eProjection = $this->projection(self::START, Projection::REEL_NORMAL, Projection::QUARTERLY, Projection::REFUND, $previous + ['value' => -200.0]);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, []));

		$this->assertEquals(200.0, $payments['months']['2026-02'], 'un crédit de décembre de 200 € remboursé');

		$eProjection = $this->projection(self::START, Projection::REEL_NORMAL, Projection::QUARTERLY, Projection::REFUND, $previous + ['value' => -100.0]);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-01' => 300.0]));

		$this->assertEquals(-200.0, $payments['months']['2026-04'], 'un crédit sous 150 € se reporte sur le trimestre suivant');

		// À saisir, elle compte zéro
		$eProjection = $this->projection(self::START, Projection::REEL_NORMAL, Projection::QUARTERLY, Projection::REFUND, $previous + ['value' => NULL]);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, []));

		$this->assertEquals(0.0, array_sum($payments['months']), 'rien ne se verse');

	}

	/**
	 * La décision de la déclaration enregistrée d'avant la période prime sur l'hypothèse du crédit et sur le
	 * seuil, qui ne valent que pour ce qui reste à déclarer ; une saisie de la ligne suit l'hypothèse (CL-60).
	 */
	public function testTheDecisionOfThePreviousDeclaration(): void {

		$previous = ['from' => '2025-10-01', 'to' => '2025-12-31', 'limit' => '2026-01'];

		// Un remboursement demandé de 100 €, sous le seuil de décembre, avec l'hypothèse du report
		$eProjection = $this->projection(self::START, Projection::REEL_NORMAL, Projection::QUARTERLY, Projection::CARRY, $previous + ['value' => -100.0], ['due' => 0.0, 'refunded' => 100.0, 'carried' => 0.0]);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-01' => 300.0]));

		$this->assertEquals(100.0, $payments['months']['2026-02'], 'le remboursement demandé rentre le mois qui suit la limite');
		$this->assertEquals(-300.0, $payments['months']['2026-04'], 'le premier trimestre ne reçoit aucun report');

		// Un report de 1 000 €, avec l'hypothèse du remboursement
		$eProjection = $this->projection(self::START, Projection::REEL_NORMAL, Projection::QUARTERLY, Projection::REFUND, $previous + ['value' => -1000.0], ['due' => 0.0, 'refunded' => 0.0, 'carried' => 1000.0]);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-01' => 1200.0]));

		$this->assertEquals(0.0, $payments['months']['2026-02'], 'le crédit reporté ne rentre pas');
		$this->assertEquals(-200.0, $payments['months']['2026-04'], 'il s\'impute sur le premier trimestre');

		// Une part remboursée, l'autre reportée
		$eProjection = $this->projection(self::START, Projection::REEL_NORMAL, Projection::QUARTERLY, Projection::REFUND, $previous + ['value' => -1000.0], ['due' => 0.0, 'refunded' => 600.0, 'carried' => 400.0]);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-01' => 1000.0]));

		$this->assertEquals([600.0, -600.0], [$payments['months']['2026-02'], $payments['months']['2026-04']], 'les 600 € remboursés, les 400 € reportés');

		// Une dette, au mois limite
		$eProjection = $this->projection(self::START, Projection::REEL_NORMAL, Projection::QUARTERLY, Projection::REFUND, $previous + ['value' => 1200.0], ['due' => 1200.0, 'refunded' => 0.0, 'carried' => 0.0]);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, []));

		$this->assertEquals([-1200.0, 0.0], [$payments['months']['2026-01'], $payments['months']['2026-02']], 'la dette au mois limite, rien après');

		// Saisie, la ligne laisse la déclaration de côté et suit l'hypothèse du report
		$eProjection = $this->projection(self::START, Projection::REEL_NORMAL, Projection::QUARTERLY, Projection::CARRY, $previous + ['value' => -1000.0], ['due' => 0.0, 'refunded' => 1000.0, 'carried' => 0.0], TRUE);
		$payments = TreasuryLib::getVatPayments($eProjection, $this->flows($eProjection, ['2026-01' => 1200.0]));

		$this->assertEquals([0.0, -200.0], [$payments['months']['2026-02'], $payments['months']['2026-04']], 'rien ne rentre, le crédit s\'impute sur le premier trimestre');

	}

	/**
	 * La TVA d'avant la période vient de sa déclaration enregistrée, brouillon écarté, relue à chaque
	 * préparation ; sans déclaration elle se saisit (Q5, CL-57).
	 */
	public function testTheVatPrevious(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setVat(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);

		$eProjection = $this->prepare();

		$this->assertEquals(['from' => '2025-10-01', 'to' => '2025-12-31', 'limit' => '2026-02'], $eProjection['vat']['previous'], 'le quatrième trimestre 2025, déclaré en février');

		$eProjectionLine = $eProjection['cProjectionLineTreasury'][ProjectionLine::VAT_PREVIOUS];

		$this->assertEquals([NULL, ProjectionSetting::VAT], [$eProjectionLine['value'], $eProjectionLine['group']], 'à saisir, dans le poste TVA');
		$this->assertEquals(1, $eProjection['settingsGroups'][ProjectionSetting::VAT]['missing'], 'le poste le signale');

		$this->insertDeclaration('2025-10-01', '2025-12-31', \vat\Declaration::DRAFT, [SourceLib::DECLARATION_TOTAL_DUE_FIELD => 1200, \vat\Ca3_2025Lib::REFUND_MAXIMUM_FIELD => 0, \vat\Ca3_2025Lib::CARRIED_CREDIT_FIELD => 0, \vat\Ca3_2025Lib::REFUND_REQUESTED_FIELD => 0]);

		$this->assertEquals(NULL, $this->prepare()['cProjectionLineTreasury'][ProjectionLine::VAT_PREVIOUS]['value'], 'un brouillon ne compte pas');

		// Sans DeclarationLib : le dépôt passe par la plateforme, et le cas ne veut que le statut de la déclaration qu'il a posée
		\vat\Declaration::model()->whereFrom('2025-10-01')->update(['status' => \vat\Declaration::DECLARED]);

		$eProjection = $this->prepare();
		$eProjectionLine = $eProjection['cProjectionLineTreasury'][ProjectionLine::VAT_PREVIOUS];

		$this->assertEquals([1200.0, SourceLib::VAT_PREVIOUS], [$eProjectionLine['value'], $eProjectionLine['chosen']['source']], 'la déclaration déposée, relue sans cache');
		$this->assertEquals(NULL, $eProjectionLine['signal'], 'sans signal');
		$this->assertEquals(-1200.0, $eProjection['treasury']['vatPayments']['months']['2026-02'], 'versée en février, seule échéance du mois');

		// Un crédit reporté au-dessus du seuil fait le défaut du crédit
		// Sans DeclarationLib ni build() : une déclaration déposée ne se modifie plus, et le cas ne veut que ses cases de crédit
		\vat\Declaration::model()->whereFrom('2025-10-01')->update(['data' => [SourceLib::DECLARATION_TOTAL_DUE_FIELD => 0, \vat\Ca3_2025Lib::REFUND_MAXIMUM_FIELD => 1000, \vat\Ca3_2025Lib::CARRIED_CREDIT_FIELD => 1000, \vat\Ca3_2025Lib::REFUND_REQUESTED_FIELD => 0]]);

		$eProjection = $this->prepare();

		$this->assertEquals(-1000.0, $eProjection['cProjectionLineTreasury'][ProjectionLine::VAT_PREVIOUS]['value'], 'un crédit, en négatif');
		$this->assertEquals([Projection::CARRY, 'declaration'], [$eProjection['vat']['credit'], $eProjection['vat']['creditSource']], 'reporté, comme la déclaration');

		// Saisie, elle passe devant la déclaration
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'projection/projection:doUpdateLine', ['start' => substr(self::START, 0, 7), 'line' => ProjectionLine::VAT_PREVIOUS, 'amount' => '500', 'variationPercent' => '', 'comment' => '']), 'la TVA d\'avant la période se saisit');
		$this->assertEquals(500.0, $this->prepare()['cProjectionLineTreasury'][ProjectionLine::VAT_PREVIOUS]['value'], 'la saisie');

		// Sans période d'avant versée dans le prévisionnel, la ligne n'existe pas
		$this->setVat(\financialYear\FinancialYear::REEL_SIMPLIFIE, \financialYear\FinancialYear::ANNUALLY);

		$this->assertFalse($this->prepare()['cProjectionLineTreasury']->offsetExists(ProjectionLine::VAT_PREVIOUS), 'pas de ligne pour une CA12');

	}

	/** Le solde de fin compte la TVA, les totaux de ce qui rentre et de ce qui sort restent hors taxes (P2 A). */
	public function testTheClosingBalanceCountsTheVat(): void {

		$this->today();
		$this->setHasVat(TRUE);
		$this->setVat(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);

		$eProjection = $this->prepare();

		$opening = $eProjection['cProjectionLineTreasury'][ProjectionLine::OPENING_BALANCE]['value'] ?? 0.0;

		$expected = $opening + $this->row($eProjection, 'in')['value'] - $this->row($eProjection, 'out')['value'] + $this->row($eProjection, 'vatFlows')['value'] + $this->row($eProjection, 'vatPayments')['value'];

		$this->assertEquals(round($expected, 2), $eProjection['treasury']['end'], 'en banque à la fin');

	}

}
?>
