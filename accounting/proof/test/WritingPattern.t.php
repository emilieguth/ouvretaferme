<?php
namespace proof;

/**
 * Une trame choisie dans « Créer les écritures comptables » ouvert depuis un justificatif (chantier
 * pieces-justificatives, lot trame-justificatif). La pièce garde son TTC, sa TVA par taux, son tiers, sa
 * date et son payeur ; la trame ne donne que les comptes, les libellés et le coefficient de TVA non
 * déductible :
 * - une trame d'une ligne s'applique à chaque taux lu, et son coefficient se prend sur la TVA lue ;
 * - une trame qui répartit est refusée sur deux taux, et sur une pièce autoliquidée, comme, chez une
 *   structure assujettie, une trame d'une ligne dont la TVA n'est pas déductible en entier ;
 * - une trame sans TVA est refusée sur une pièce qui en porte, une trame sans ligne partout ;
 * - un écart de TVA de 0,05 € au plus applique la trame et bloque l'enregistrement tant qu'il reste,
 *   un écart plus grand la refuse ;
 * - une pièce dont les montants ne tombent pas juste, ou déjà écrite, refuse toute trame ;
 * - sans trame, la grille reste celle de la pièce, et un refus y ramène la grille d'une trame appliquée avant.
 *
 * Chaque cas se joue dans les quatre régimes : au livre des recettes, le justificatif ne s'écrit pas, et
 * une structure non assujettie ne lit aucun taux.
 *
 * Lancement : dev/test package=proof file=WritingPattern
 */
class WritingPatternTest extends ProofFixtureTest {

	const ACCOUNT_CHARGE = '606';
	const ACCOUNT_SPLIT = '6063';

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	public function testOneLineAppliesToEachRate(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(112.75, [
				['rate' => 5.5, 'base' => 50.0, 'amount' => 2.75],
				['rate' => 20, 'base' => 50.0, 'amount' => 10.0],
			]);

			$ePattern = $this->createPattern([$this->getLineFull(self::ACCOUNT_SPLIT, 100)]);

			[$applied, $fails] = $this->apply($eProof, $ePattern, $eFinancialYear);

			$this->assertEquals([], $fails, $regime.' : la trame s\'applique');
			$this->assertEquals(NULL, $applied['vatGap'], $regime.' : sans écart de TVA');

			$cOperation = $applied['cOperationCharge'];

			$this->assertEquals([self::ACCOUNT_SPLIT], array_values(array_unique($this->getAccounts($cOperation))), $regime.' : le compte de la trame');
			$this->assertEquals(112.75, $this->getTotal($cOperation), $regime.' : le TTC de la pièce');

			if($hasVat) {
				$this->assertEquals([[50.0, 2.75, 5.5], [50.0, 10.0, 20.0]], $this->getAmounts($cOperation), $regime.' : une écriture par taux lu, HT et TVA de la pièce');
			} else {
				$this->assertEquals([[112.75, 0.0, 0.0]], $this->getAmounts($cOperation), $regime.' : une écriture au TTC, sans TVA');
			}

		});

	}

	/** Le coefficient de la ligne se prend sur la TVA lue, et la part non déduite va au complément de TVA. */
	public function testCoefficientAppliesToTheVatRead(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(144.66, [['rate' => 20, 'base' => 120.55, 'amount' => 24.11]]);
			$ePattern = $this->createPattern([
				$this->getLineFull(self::ACCOUNT_CHARGE, 80),
				$this->getLineComplement(self::ACCOUNT_SPLIT),
			]);

			[$applied, $fails] = $this->apply($eProof, $ePattern, $eFinancialYear);

			$this->assertEquals([], $fails, $regime.' : la trame s\'applique');
			$this->assertEquals(144.66, $this->getTotal($applied['cOperationCharge']), $regime.' : le TTC de la pièce');

			if($hasVat) {
				$this->assertEquals([[120.55, 19.29, 20.0], [4.82, 0.0, 0.0]], $this->getAmounts($applied['cOperationCharge']), $regime.' : 80 % de la TVA lue déduits, le reste au complément');
				$this->assertEquals([self::ACCOUNT_CHARGE, self::ACCOUNT_SPLIT], $this->getAccounts($applied['cOperationCharge']), $regime.' : le complément sur son compte');
			} else {
				$this->assertEquals([[144.66, 0.0, 0.0]], $this->getAmounts($applied['cOperationCharge']), $regime.' : rien à déduire');
			}

		});

	}

	public function testSplitIsRefusedOnSeveralRates(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(112.75, [
				['rate' => 5.5, 'base' => 50.0, 'amount' => 2.75],
				['rate' => 20, 'base' => 50.0, 'amount' => 10.0],
			]);

			[$applied, $fails] = $this->apply($eProof, $this->createSplitPattern(), $eFinancialYear);

			if($hasVat) {
				$this->assertEquals(['Pattern::patternSeveralRates'], $fails, $regime.' : une trame qui répartit ne s\'applique pas à deux taux');
				$this->assertEquals(2, $applied['cOperationCharge']->count(), $regime.' : la grille reste celle de la pièce');
			} else {
				$this->assertEquals([], $fails, $regime.' : sans taux lu, la trame répartit le TTC');
				$this->assertEquals([self::ACCOUNT_CHARGE, self::ACCOUNT_SPLIT], $this->getAccounts($applied['cOperationCharge']), $regime.' : sur ses deux comptes');
				$this->assertEquals(112.75, $this->getTotal($applied['cOperationCharge']), $regime.' : le TTC de la pièce');
			}

		});

	}

	/**
	 * Le fournisseur a arrondi sa TVA ligne à ligne : 245,00 € TTC à 20 % en portent 40,85 € sur la pièce,
	 * quand la trame en tire 40,83 € du TTC. La trame s'applique, et l'enregistrement attend que la grille
	 * revienne aux 40,85 € de la pièce.
	 */
	public function testSmallGapAppliesAndBlocksTheSave(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(245.0, [['rate' => 20, 'base' => 204.15, 'amount' => 40.85]]);
			$ePattern = $this->createSplitPattern();

			[$applied, $fails] = $this->apply($eProof, $ePattern, $eFinancialYear);

			$this->assertEquals([], $fails, $regime.' : la trame s\'applique');
			$this->assertEquals(245.0, $this->getTotal($applied['cOperationCharge']), $regime.' : le TTC de la pièce');

			if($hasVat === FALSE) {
				$this->assertEquals(NULL, $applied['vatGap'], $regime.' : sans TVA, pas d\'écart');
				return;
			}

			$this->assertEquals(['vat' => 40.83, 'read' => 40.85], $applied['vatGap'], $regime.' : l\'écart se dit');
			$this->assertEquals([[102.08, 20.42, 20.0], [102.09, 20.41, 20.0]], $this->getAmounts($applied['cOperationCharge']), $regime.' : les deux moitiés de la trame');

			$this->assertEquals(['Pattern::patternVatGapUnsolved'], $this->checkVat($eProof, $ePattern, $eFinancialYear, ['0', '20.42', '20.41']), $regime.' : la grille non corrigée ne s\'enregistre pas');
			$this->assertEquals([], $this->checkVat($eProof, $ePattern, $eFinancialYear, ['0', '20.43', '20.42']), $regime.' : corrigée de deux centimes, elle s\'enregistre');
			$this->assertEquals([], $this->checkVat($eProof, new \journal\Pattern(), $eFinancialYear, ['0', '20.42', '20.41']), $regime.' : sans trame, rien ne se compare');

			$action = $this->runPageRolledBack('doCreate', 'POST', $this->getCreateInput($eProof, $ePattern, ['20.42', '20.41']));

			$this->assertTrue($action instanceof \FailAction, $regime.' : l\'enregistrement est refusé');
			$this->assertTrue(in_array('Pattern::patternVatGapUnsolved', $this->getFails($action), TRUE), $regime.' : pour l\'écart de TVA');

			// Le refus a annulé la transaction du test, régime, justificatif et trame compris (`runPageRolledBack()`)
			\journal\Operation::model()->beginTransaction();

			$this->setRegime($eFinancialYear, $eFinancialYear['accountingMode'], $hasVat);

			$eProof = $this->createProof(245.0, [['rate' => 20, 'base' => 204.15, 'amount' => 40.85]]);

			$action = $this->runPage('doCreate', 'POST', $this->getCreateInput($eProof, $this->createSplitPattern(), ['20.43', '20.42']));

			$this->assertTrue($action instanceof \RedirectAction, $regime.' : corrigée, l\'écriture s\'enregistre');

		});

	}

	/** Une part privée ne porte pas de TVA : la trame en tire bien moins que la pièce. */
	public function testLargeGapIsRefused(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(144.66, [['rate' => 20, 'base' => 120.55, 'amount' => 24.11]]);

			[$applied, $fails] = $this->apply($eProof, $this->createSplitPattern(20.0), $eFinancialYear);

			if($hasVat) {
				$this->assertEquals(['Pattern::patternVatGap'], $fails, $regime.' : au-delà de 0,05 €, la trame est refusée');
				$this->assertEquals([[120.55, 24.11, 20.0]], $this->getAmounts($applied['cOperationCharge']), $regime.' : la grille reste celle de la pièce');
			} else {
				$this->assertEquals([], $fails, $regime.' : sans TVA, rien à comparer');
			}

		});

	}

	public function testWithoutPatternNothingChanges(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(144.66, [['rate' => 20, 'base' => 120.55, 'amount' => 24.11]]);
			$proofWriting = WritingLib::prepareJournal($this->getStructureFull(), WritingLib::getProof($eProof['id']), $eFinancialYear);

			[$applied, $fails] = $this->apply($eProof, new \journal\Pattern(), $eFinancialYear);

			$this->assertEquals([], $fails, $regime.' : rien n\'est refusé');
			$this->assertEquals($this->getAmounts($proofWriting['cOperationCharge']), $this->getAmounts($applied['cOperationCharge']), $regime.' : la grille de la pièce');

		});

	}

	/** Une trame d'achat se lit au débit : sur un avoir, toutes ses écritures passent au crédit. */
	public function testCreditNoteTurnsThePattern(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(-245.0, [['rate' => 20, 'base' => -204.17, 'amount' => -40.83]]);

			[$applied, $fails] = $this->apply($eProof, $this->createSplitPattern(), $eFinancialYear);

			$this->assertEquals([], $fails, $regime.' : la trame s\'applique à l\'avoir');
			$this->assertEquals([\journal\Operation::CREDIT], array_values(array_unique($applied['cOperationCharge']->getColumn('type'))), $regime.' : au crédit');

		});

	}

	public function testPatternWithoutVatIsRefusedOnAProofWithVat(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(144.66, [['rate' => 20, 'base' => 120.55, 'amount' => 24.11]]);

			[, $fails] = $this->apply($eProof, $this->createPattern([$this->getLineFull(self::ACCOUNT_CHARGE, NULL)]), $eFinancialYear);

			$this->assertEquals($hasVat ? ['Pattern::patternWithoutVat'] : [], $fails, $regime.' : une trame sans TVA ne s\'applique qu\'à une pièce qui n\'en porte pas');

			$ePatternSplit = $this->createPattern([
				['accountNumber' => self::ACCOUNT_CHARGE, 'amountMode' => \journal\PatternLine::PERCENTAGE, 'amountValue' => '50'],
				['accountNumber' => self::ACCOUNT_SPLIT, 'amountMode' => \journal\PatternLine::REMAINING],
			]);

			[, $fails] = $this->apply($eProof, $ePatternSplit, $eFinancialYear);

			$this->assertEquals($hasVat ? ['Pattern::patternWithoutVat'] : [], $fails, $regime.' : une trame qui répartit sans TVA non plus');

		});

	}

	public function testEmptyPatternIsRefused(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(144.66, [['rate' => 20, 'base' => 120.55, 'amount' => 24.11]]);

			$ePattern = $this->createPattern([$this->getLineFull(self::ACCOUNT_CHARGE, 100)]);

			// `build()` refuse une trame sans ligne, que la base porte pourtant : le décor retire les lignes par le Lib
			$ePattern['cPatternLineBuilt'] = new \Collection();
			\journal\PatternLib::update($ePattern, []);

			$cOperationCharge = WritingLib::prepareJournal($this->getStructureFull(), WritingLib::getProof($eProof['id']), $eFinancialYear)['cOperationCharge'];

			[$applied, $fails] = $this->apply($eProof, \journal\PatternLib::getById($ePattern['id']), $eFinancialYear);

			$this->assertEquals(['Pattern::patternEmpty'], $fails, $regime.' : une trame sans ligne est refusée');
			$this->assertEquals($cOperationCharge->count(), $applied['cOperationCharge']->count(), $regime.' : les écritures de la pièce restent');

		});

	}

	public function testSplitIsRefusedOnAnAutoLiquidatedProof(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(100.0, []);
			$eProof['vatAutoLiquidation'] = TRUE;
			ProofLib::update($eProof, ['vatAutoLiquidation']);

			$cOperationCharge = WritingLib::prepareJournal($this->getStructureFull(), WritingLib::getProof($eProof['id']), $eFinancialYear)['cOperationCharge'];

			[, $fails] = $this->apply($eProof, $this->createSplitPattern(), $eFinancialYear);

			$this->assertEquals(['Pattern::patternAutoLiquidation'], $fails, $regime.' : une trame qui répartit ne s\'applique pas à une pièce autoliquidée');

			[$applied, $fails] = $this->apply($eProof, $this->createPattern([$this->getLineFull(self::ACCOUNT_SPLIT, 100)]), $eFinancialYear);

			$this->assertEquals([], $fails, $regime.' : une trame d\'une ligne s\'y applique');
			$this->assertEquals(self::ACCOUNT_SPLIT, $applied['cOperationCharge']->first()['accountNumber'], $regime.' : sur son compte');
			$this->assertEquals($cOperationCharge->getColumn('amountIncludingVAT'), $applied['cOperationCharge']->getColumn('amountIncludingVAT'), $regime.' : avec le TTC de la pièce');

			[, $fails] = $this->apply($eProof, $this->createPattern([$this->getLineFull(self::ACCOUNT_SPLIT, 80), $this->getLineComplement(self::ACCOUNT_CHARGE)]), $eFinancialYear);

			$this->assertEquals($hasVat ? ['Pattern::patternAutoLiquidationCoefficient'] : [], $fails, $regime.' : une trame d\'une ligne à TVA en partie non déductible ne s\'y applique qu\'en franchise');

		});

	}

	/**
	 * Un achat à 0 % que la lecture n'a pas dit autoliquidé, et une trame d'une ligne qui autoliquide : la
	 * trame vaut l'interrupteur de la fiche (décidé le 2026-12-14). La pièce passe autoliquidée en base, et
	 * l'écriture suit `getOperationsAutoLiquidation()` : assujettie, une ligne en autoliquidation dont
	 * l'enregistrement tire 4452 et 445662 ; en franchise, la TVA s'ajoute à la charge et 4452 la porte
	 * en sens contraire (CGI, art. 293 E, I).
	 */
	public function testAutoLiquidationPatternSwitchesTheProof(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(100.0, [['rate' => 0, 'base' => 100.0, 'amount' => 0.0]]);

			$data = $this->selectPattern($eProof, $this->createPattern([$this->getLineAutoLiquidation(self::ACCOUNT_CHARGE)]));

			$this->assertEquals([], $this->getPatternRefusals($data), $regime.' : la trame s\'applique');
			$this->assertTrue(WritingLib::getProof($eProof['id'])->isAutoLiquidated(), $regime.' : la pièce est autoliquidée en base');
			$this->assertTrue(WritingLib::getProof($eProof['id'])['edited']->value(Proof::VAT), $regime.' : comme une correction de la fiche, qu\'une relecture ne réécrit pas');

			$cOperation = $data->cPatternOperation;

			if($hasVat) {
				$this->assertEquals([self::ACCOUNT_CHARGE], $this->getAccounts($cOperation), $regime.' : une ligne sur le compte de la trame');
				$this->assertEquals([[100.0, 20.0, 20.0]], $this->getAmounts($cOperation), $regime.' : HT payé, TVA due à 20 %');
				$this->assertEquals(\journal\Operation::VAT_AUTO_LIQUIDATION, $cOperation->first()['vatRule'], $regime.' : en autoliquidation, qui tire 4452 et 445662');
				$this->assertEquals(100.0, $this->getTotal($cOperation), $regime.' : le montant payé');
			} else {
				$this->assertEquals([self::ACCOUNT_CHARGE, \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS], $this->getAccounts($cOperation), $regime.' : la charge, puis la TVA due');
				$this->assertEquals([\journal\Operation::DEBIT, \journal\Operation::CREDIT], array_values($cOperation->getColumn('type')), $regime.' : la TVA due en sens contraire');
				$this->assertEquals([[120.0, 0.0, 0.0], [20.0, 0.0, 0.0]], $this->getAmounts($cOperation), $regime.' : la TVA due s\'ajoute à la charge, sans déduction');
			}

			// Choisie de nouveau, la trame trouve la pièce déjà autoliquidée et ne la change plus
			$data = $this->selectPattern($eProof, $this->createPattern([$this->getLineAutoLiquidation(self::ACCOUNT_SPLIT)]));

			$this->assertEquals([], $this->getPatternRefusals($data), $regime.' : la seconde trame s\'applique');
			$this->assertEquals($hasVat ? 1 : 2, $data->cPatternOperation->count(), $regime.' : avec la même écriture');

		});

	}

	/** Une pièce qui porte une TVA facturée, ou une trame qui répartit, ne bascule pas la pièce. */
	public function testAutoLiquidationPatternKeepsTheOtherProofs(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]]);

			$data = $this->selectPattern($eProof, $this->createPattern([$this->getLineAutoLiquidation(self::ACCOUNT_CHARGE)]));

			$this->assertFalse(WritingLib::getProof($eProof['id'])['vatAutoLiquidation'], $regime.' : une TVA facturée garde la pièce');
			$this->assertEquals([], $this->getPatternRefusals($data), $regime.' : la trame s\'applique comme avant');
			$this->assertEquals($hasVat ? [[100.0, 20.0, 20.0]] : [[120.0, 0.0, 0.0]], $this->getAmounts($data->cPatternOperation), $regime.' : avec la TVA de la pièce');

			$eProof = $this->createProof(100.0, [['rate' => 0, 'base' => 100.0, 'amount' => 0.0]]);

			$this->selectPattern($eProof, $this->createPattern([
				['accountNumber' => self::ACCOUNT_CHARGE, 'amountMode' => \journal\PatternLine::PERCENTAGE, 'amountValue' => '50', 'vatRate' => '20', 'vatCoefficient' => '100', 'vatRule' => \journal\PatternLine::VAT_AUTO_LIQUIDATION],
				['accountNumber' => self::ACCOUNT_SPLIT, 'amountMode' => \journal\PatternLine::REMAINING, 'vatRate' => '0', 'vatCoefficient' => '100', 'vatRule' => \journal\PatternLine::VAT_STD],
			]));

			$this->assertFalse(WritingLib::getProof($eProof['id'])['vatAutoLiquidation'], $regime.' : une trame qui répartit garde la pièce');

		});

	}

	/**
	 * La bascule écrit sur la pièce depuis la page de la trame, qui demande d'écrire la comptabilité
	 * (`canManageAccounting`) : un rôle qui ne fait que la voir est refusé avant tout calcul. Une facture
	 * payée avant d'être reçue se saisit depuis sa fiche (`isAttachedBeforeInvoice()`) et bascule comme une autre.
	 */
	public function testAutoLiquidationPatternNeedsTheRightToWrite(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(100.0, [['rate' => 0, 'base' => 100.0, 'amount' => 0.0]]);
			$eProof['nature'] = Proof::INVOICE;
			$eProof['direction'] = Proof::IN;
			$eProof['thirdParty'] = $this->createThirdPartyByName('Fournisseur du décor '.uniqid());
			ProofLib::update($eProof, ['nature', 'direction', 'thirdParty']);

			$this->assertEquals([], array_column($this->attachCashflow($eProof, $this->createBankCashflow(\bank\Cashflow::DEBIT, -100.0, 'Paiement du décor '.uniqid()))->get(), 1), $regime.' : le décor se rattache');

			$ePattern = $this->createPattern([$this->getLineAutoLiquidation(self::ACCOUNT_CHARGE)]);

			if($this->assertDecorPresent(WritingLib::isWritable($this->getStructureFull(), WritingLib::getProof($eProof['id']), $eFinancialYear), $regime.' : la facture rattachée se saisit depuis sa fiche') === FALSE) {
				return;
			}

			$this->connectAs(\structure\Role::LIMITED);

			$action = $this->runPage('selectPattern', 'POST', [
				'proof' => (string)$eProof['id'],
				'pattern' => (string)$ePattern['id'],
				'patternNext' => '1',
			]);

			$this->connectAuthor();

			$this->assertTrue($action instanceof \NotAllowedAction, $regime.' : la page refuse un rôle qui ne fait que voir la comptabilité');
			$this->assertFalse(WritingLib::getProof($eProof['id'])['vatAutoLiquidation'], $regime.' : un rôle qui ne fait que voir la comptabilité ne bascule pas la pièce');

			$this->selectPattern($eProof, $ePattern);

			$this->assertTrue(WritingLib::getProof($eProof['id'])->isAutoLiquidated(), $regime.' : qui écrit la comptabilité la bascule, rattachée comprise');

		});

	}

	public function testProofNotReliableIsRefused(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			// Le HT et la TVA lus ne font pas le TTC
			$eProof = $this->createProof(144.66, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]]);

			[, $fails] = $this->apply($eProof, $this->createPattern([$this->getLineFull(self::ACCOUNT_CHARGE, 100)]), $eFinancialYear);

			$this->assertEquals(['Pattern::patternProofUnreliable'], $fails, $regime.' : la pièce doit tomber juste');

		});

	}

	public function testProofWrittenIsRefused(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(144.66, [['rate' => 20, 'base' => 120.55, 'amount' => 24.11]]);

			$action = $this->runPage('doCreate', 'POST', $this->getCreateInput($eProof, new \journal\Pattern(), $hasVat ? ['24.11'] : ['0'], 120.55));

			$this->assertTrue($action instanceof \RedirectAction, $regime.' : la première écriture s\'enregistre');

			[, $fails] = $this->apply($eProof, $this->createPattern([$this->getLineFull(self::ACCOUNT_CHARGE, 100)]), $eFinancialYear);

			$this->assertEquals(['Pattern::patternProofWritten'], $fails, $regime.' : la trame ne s\'applique pas à un justificatif déjà écrit');

			// Le panneau resté ouvert pendant l'écriture, la page refuse comme le calcul
			$action = $this->runPage('selectPattern', 'POST', [
				'proof' => (string)$eProof['id'],
				'pattern' => (string)$this->createPattern([$this->getLineFull(self::ACCOUNT_CHARGE, 100)])['id'],
				'patternNext' => '1',
			]);

			$this->assertTrue($action instanceof \FailAction, $regime.' : la page refuse par la chaîne d\'erreur');
			$this->assertEquals(['Pattern::patternProofWritten'], $this->getFails($action), $regime.' : sous le champ de la trame');

		});

	}

	/** La page tire le montant, la date et l'exercice du justificatif, sans rien lire de la grille. */
	public function testSelectPatternReadsTheProof(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(245.0, [['rate' => 20, 'base' => 204.15, 'amount' => 40.85]]);

			$action = $this->runPage('selectPattern', 'POST', [
				'proof' => (string)$eProof['id'],
				'pattern' => (string)$this->createSplitPattern()['id'],
				'patternNext' => '1',
				'amount' => '1',
				'date' => '2000-01-01',
			]);

			$this->assertTrue($action instanceof \ViewAction, $regime.' : la trame s\'applique');

			$data = \Closure::bind(fn() => $this->data, $action, \ViewAction::class)();

			$this->assertEquals(245.0, $this->getTotal($data->cPatternOperation), $regime.' : au TTC de la pièce, pas au montant posté');
			$this->assertEquals([$eProof['date']], array_values(array_unique($data->cPatternOperation->getColumn('date'))), $regime.' : à la date de la pièce');
			$this->assertEquals($hasVat ? ['vat' => 40.83, 'read' => 40.85] : NULL, $data->patternVatGap, $regime.' : l\'écart va à la vue');

			$action = $this->runPage('selectPattern', 'POST', [
				'proof' => (string)$this->createProof(112.75, [
					['rate' => 5.5, 'base' => 50.0, 'amount' => 2.75],
					['rate' => 20, 'base' => 50.0, 'amount' => 10.0],
				])['id'],
				'pattern' => (string)$this->createSplitPattern()['id'],
				'patternNext' => '1',
			]);

			$this->assertTrue($action instanceof \ViewAction, $regime.' : la grille se rend, refus compris');

			$data = \Closure::bind(fn() => $this->data, $action, \ViewAction::class)();

			$this->assertEquals($hasVat ? ['Pattern::patternSeveralRates'] : [], $this->getPatternRefusals($data), $regime.($hasVat ? ' : refusée pour deux taux' : ' : sans taux lu, la trame s\'applique'));

		});

	}

	/**
	 * Une trame A appliquée avec un écart de TVA, puis une trame B refusée : la grille revient à la pièce
	 * seule et le champ caché de la trame se vide, donc l'enregistrement ne rejoue ni ne compte aucune des deux.
	 */
	public function testRefusalUndoesThePreviousPattern(): void {

		$this->eachWritableRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear) {

			$eProof = $this->createProof(245.0, [['rate' => 20, 'base' => 204.15, 'amount' => 40.85]]);
			$cOperationCharge = WritingLib::prepareJournal($this->getStructureFull(), WritingLib::getProof($eProof['id']), $eFinancialYear)['cOperationCharge'];

			$ePatternApplied = $this->createSplitPattern();

			$ePatternRefused = $this->createPattern([$this->getLineFull(self::ACCOUNT_CHARGE, 100)]);

			// `build()` refuse une trame sans ligne, que la base porte pourtant : le décor retire les lignes par le Lib
			$ePatternRefused['cPatternLineBuilt'] = new \Collection();
			\journal\PatternLib::update($ePatternRefused, []);

			$action = $this->runPage('selectPattern', 'POST', [
				'proof' => (string)$eProof['id'],
				'pattern' => (string)$ePatternApplied['id'],
				'patternNext' => '1',
			]);

			$data = \Closure::bind(fn() => $this->data, $action, \ViewAction::class)();

			$this->assertTrue($data->ePatternSelected->is($ePatternApplied), $regime.' : la trame A s\'applique');

			$action = $this->runPage('selectPattern', 'POST', [
				'proof' => (string)$eProof['id'],
				'pattern' => (string)$ePatternRefused['id'],
				'patternNext' => '1',
				'patternRemove' => '1,2',
			]);

			$this->assertTrue($action instanceof \ViewAction, $regime.' : le refus rend la grille');

			$data = \Closure::bind(fn() => $this->data, $action, \ViewAction::class)();

			$this->assertEquals(['Pattern::patternEmpty'], $this->getPatternRefusals($data), $regime.' : la trame B est refusée sous le champ');
			$this->assertTrue($data->ePatternSelected->empty(), $regime.' : aucune trame ne reste posée');
			$this->assertEquals(NULL, $data->patternVatGap, $regime.' : l\'écart de A ne se dit plus');
			$this->assertEquals($this->getAmounts($cOperationCharge), $this->getAmounts($data->cPatternOperation), $regime.' : la grille de la pièce seule');

			// L'enregistrement poste ce que l'écran porte après le refus : la grille rendue et le champ de trame vide
			$vatValues = array_values($data->cPatternOperation->makeArray(fn(\journal\Operation $e) => (string)(float)($e['vatAmount'] ?? 0.0)));

			$action = $this->runPage('doCreate', 'POST', $this->getCreateInput($eProof, $data->ePatternSelected, $vatValues));

			$this->assertTrue($action instanceof \RedirectAction, $regime.' : l\'écriture s\'enregistre, sans refus pour l\'écart de A');
			$this->assertEquals(0, \journal\PatternLib::getById($ePatternApplied['id'])['used'], $regime.' : l\'usage de A n\'est pas compté');
			$this->assertEquals(0, \journal\PatternLib::getById($ePatternRefused['id'])['used'], $regime.' : ni celui de B');

		});

	}

	/**
	 * Le cas dans chaque régime où le justificatif s'écrit. Au livre des recettes, il ne s'écrit pas, ce
	 * que le cas constate puis laisse.
	 */
	private function eachWritableRegime(\Closure $scenario): void {

		if(
			$this->requireAccount(self::ACCOUNT_CHARGE) === FALSE or
			$this->requireAccount(self::ACCOUNT_SPLIT) === FALSE or
			$this->requireAccount(WritingLib::EMPLOYEE_CLASS) === FALSE
		) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear, $scenario) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$eFinancialYearRegime = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertFalse(WritingLib::isWritable($this->getStructureFull(), WritingLib::getProof($this->createProof(144.66, [])['id']), $eFinancialYearRegime), $regime.' : le livre des recettes ne propose pas d\'écriture');
				return;
			}

			$scenario($regime, $hasVat, $eFinancialYearRegime);

		});

	}

	/** @return array{0: array, 1: string[]} */
	private function apply(Proof $eProof, \journal\Pattern $ePattern, \financialYear\FinancialYear $eFinancialYear): array {

		$fw = new \FailWatch();

		$applied = WritingLib::applyPattern(WritingLib::prepareJournal($this->getStructureFull(), WritingLib::getProof($eProof['id']), $eFinancialYear), $ePattern, $eFinancialYear);

		return [$applied, array_column($fw->get(), 1)];

	}

	/** @return string[] */
	private function checkVat(Proof $eProof, \journal\Pattern $ePattern, \financialYear\FinancialYear $eFinancialYear, array $vatValues): array {

		$fw = new \FailWatch();

		WritingLib::checkPatternVat($this->getStructureFull(), WritingLib::getProof($eProof['id']), $ePattern, $eFinancialYear, ['vatValue' => $vatValues]);

		return array_column($fw->get(), 1);

	}

	/**
	 * Un justificatif tel que la lecture le laisse, posé par `ProofLib::update()` comme `ReadLib::write()`
	 * écrit ce qu'elle a relevé : la lecture n'est pas l'objet de ces cas.
	 */
	private function createProof(float $amount, array $vatByRate): Proof {

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['date'] = $this->getFinancialYear()['startDate'];
		$eProof['amount'] = $amount;
		$eProof['vatByRate'] = $vatByRate;
		$eProof['currency'] = 'EUR';

		ProofLib::update($eProof, ['reading', 'date', 'amount', 'vatByRate', 'currency']);

		return $eProof;

	}

	/** La moitié du montant sur un compte, le reste sur un autre, à 20 % ; et une part privée, au besoin. */
	private function createSplitPattern(?float $privateShare = NULL): \journal\Pattern {

		return $this->createPattern([
			['accountNumber' => self::ACCOUNT_CHARGE, 'amountMode' => \journal\PatternLine::PERCENTAGE, 'amountValue' => '50', 'vatRate' => '20', 'vatCoefficient' => '100', 'vatRule' => \journal\PatternLine::VAT_STD],
			['accountNumber' => self::ACCOUNT_SPLIT, 'amountMode' => \journal\PatternLine::REMAINING, 'vatRate' => '20', 'vatCoefficient' => '100', 'vatRule' => \journal\PatternLine::VAT_STD],
		], $privateShare);

	}

	private function getLineFull(string $accountNumber, ?int $vatCoefficient): array {

		return [
			'accountNumber' => $accountNumber,
			'amountMode' => \journal\PatternLine::FULL,
			'vatRate' => ($vatCoefficient === NULL) ? NULL : '20',
			'vatCoefficient' => ($vatCoefficient === NULL) ? NULL : (string)$vatCoefficient,
			'vatRule' => ($vatCoefficient === NULL) ? NULL : \journal\PatternLine::VAT_STD,
		];

	}

	private function getLineAutoLiquidation(string $accountNumber): array {
		return ['vatRule' => \journal\PatternLine::VAT_AUTO_LIQUIDATION] + $this->getLineFull($accountNumber, 100);
	}

	private function selectPattern(Proof $eProof, \journal\Pattern $ePattern): \stdClass {

		$action = $this->runPage('selectPattern', 'POST', [
			'proof' => (string)$eProof['id'],
			'pattern' => (string)$ePattern['id'],
			'patternNext' => '1',
		]);

		$this->assertTrue($action instanceof \ViewAction, 'la grille se rend');

		return \Closure::bind(fn() => $this->data, $action, \ViewAction::class)();

	}

	private function getLineComplement(string $accountNumber): array {
		return ['accountNumber' => $accountNumber, 'amountMode' => \journal\PatternLine::VAT_COMPLEMENT];
	}

	/** Une trame d'achat comme l'écran la crée, chaque ligne au débit. */
	private function createPattern(array $lines, ?float $privateShare = NULL): \journal\Pattern {

		$input = [
			'name' => 'Trame du décor '.uniqid(),
			'privateShare' => ($privateShare === NULL) ? NULL : (string)$privateShare,
			'privateAccountNumber' => ($privateShare === NULL) ? NULL : '108',
			'privateAccountLabel' => ($privateShare === NULL) ? NULL : \account\AccountLabelLib::pad('108'),
		];

		foreach($lines as $index => $line) {

			$line += [
				'accountLabel' => \account\AccountLabelLib::pad($line['accountNumber']),
				'type' => \journal\Operation::DEBIT,
			];

			foreach(['accountNumber', 'accountLabel', 'description', 'type', 'amountMode', 'amountValue', 'amountFixed', 'vatRate', 'vatCoefficient', 'vatRule'] as $property) {
				$input[$property][$index] = $line[$property] ?? NULL;
			}

			$input['lineId'][$index] = '';

		}

		$fw = new \FailWatch();

		$ePattern = new \journal\Pattern();
		$ePattern->build(\journal\PatternLib::getPropertiesCreate('fromOperations'), $input);

		$this->assertEquals([], array_column($fw->get(), 1), 'la trame du décor est acceptée');

		\journal\PatternLib::create($ePattern);

		return \journal\PatternLib::getById($ePattern['id']);

	}

	/**
	 * La grille telle que la saisie la poste : la contrepartie au 421 d'un salarié, puis une charge par
	 * TVA de `$vatValues`, le HT partagé à parts égales, la dernière prenant l'arrondi.
	 */
	private function getCreateInput(Proof $eProof, \journal\Pattern $ePattern, array $vatValues, ?float $base = NULL): array {

		$date = $this->getFinancialYear()['startDate'];
		$total = abs($eProof['amount']);
		$charges = count($vatValues);
		$base ??= round(($total - array_sum(array_map(floatval(...), $vatValues))) / $charges, 2);

		$input = [
			'proof' => (string)$eProof['id'],
			'paidBy' => WritingLib::EMPLOYEE_CLASS,
			'pattern' => $ePattern->empty() ? '' : (string)$ePattern['id'],
			'financialYear' => (string)$this->getFinancialYear()['id'],
			'journalCode' => (string)$this->getJournalCode(-$total)['id'],
		];

		$rows = [[WritingLib::EMPLOYEE_CLASS, \journal\Operation::CREDIT, $total, '0', '0', (string)$this->createThirdPartyByName('Salarié du décor '.uniqid())['id']]];
		$allocated = 0.0;

		foreach($vatValues as $index => $vat) {

			$amount = ($index === $charges - 1) ? round($total - $allocated - (float)$vat, 2) : $base;
			$allocated = round($allocated + $amount + (float)$vat, 2);

			$rows[] = [self::ACCOUNT_CHARGE, \journal\Operation::DEBIT, $amount, ((float)$vat === 0.0) ? '0' : '20', $vat, ''];

		}

		foreach($rows as $index => [$account, $type, $amount, $vatRate, $vatValue, $thirdParty]) {

			$input['date'][$index] = $date;
			$input['accountNumber'][$index] = $account;
			$input['accountLabel'][$index] = \account\AccountLabelLib::pad($account);
			$input['description'][$index] = 'Achat du décor';
			$input['document'][$index] = '';
			$input['thirdParty'][$index] = $thirdParty;
			$input['type'][$index] = $type;
			$input['amount'][$index] = (string)$amount;
			$input['vatRate'][$index] = $vatRate;
			$input['vatValue'][$index] = $vatValue;

		}

		return $input;

	}

	private function getAccounts(\Collection $cOperation): array {
		return array_values($cOperation->getColumn('accountNumber'));
	}

	/** @return array<array{float, float, float}> HT, TVA et taux de chaque écriture */
	private function getAmounts(\Collection $cOperation): array {
		return array_values($cOperation->makeArray(fn(\journal\Operation $e) => [(float)$e['amount'], (float)($e['vatAmount'] ?? 0.0), (float)($e['vatRate'] ?? 0.0)]));
	}

	private function getTotal(\Collection $cOperation): float {
		return round($cOperation->sum(fn(\journal\Operation $e) => $e['amountIncludingVAT'] ?? $e['amount']), 2);
	}

	/** @return string[] Les refus que la page rend avec la grille, sous le champ de la trame */
	private function getPatternRefusals(\stdClass $data): array {
		return ($data->patternRefusal === NULL) ? [] : array_map(fn(array $fail) => $fail[1], $data->patternRefusal->get());
	}

	/** @return string[] */
	private function getFails(\FailAction $action): array {

		$fw = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

		return array_map(fn(array $fail) => $fail[1], $fw->get());

	}

	private function setRegime(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, bool $hasVat): void {

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) ? \financialYear\FinancialYear::CASH : \financialYear\FinancialYear::ACCRUAL,
		]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('hasVat')
			->delete();
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', $hasVat, $eFinancialYear['startDate']);

	}

}
?>
