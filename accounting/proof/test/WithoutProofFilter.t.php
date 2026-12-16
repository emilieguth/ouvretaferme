<?php
namespace proof;

/**
 * Les écritures sans justificatif et le contrôle par compte (lot 6, L6c du chantier
 * pieces-justificatives) :
 * - un groupe est justifié par un justificatif rattaché au groupe, à l'opération bancaire qu'il
 *   alloue ou à sa ligne de caisse, par la marque « sans justificatif requis » de l'une ou de
 *   l'autre, ou par la facture électronique reçue dont il est issu (R-83, R-106) ;
 * - une marque d'attente, « pas reçu », ne justifie pas (R-83) ; « perdu » justifie, sans valoir pièce,
 *   et s'éprouve dans `MissingDocument` (R-51) ;
 * - un numéro de pièce sur une ligne du groupe le justifie, sans valoir pièce, et un numéro vide ou fait
 *   d'espaces non (décidé le 2026-11-13) ; il justifie aussi l'opération bancaire ou la ligne de caisse
 *   dont le groupe est issu ;
 * - seules les opérations bancaires datées dans un exercice ouvert sont à justifier (R-83) ;
 * - une opération bancaire est à justifier sauf si elle porte un justificatif, la marque « sans
 *   justificatif requis », un rapprochement de facture électronique reçue (R-106), ou une écriture
 *   qui ne touche que le 401, le 404, le 455, le 108 ou le 58 (R-86) ;
 * - seuls comptent les débits des comptes 60 à 67, hors 603 (R-76, R-80) ;
 * - un compte se signale au-delà des deux seuils à la fois, jamais sur l'un seul (R-68) ;
 * - la colonne de la balance est le total du livre journal filtré, et l'étiquette d'une écriture
 *   dit ce que dit le filtre.
 *
 * Lancement : dev/test package=proof file=WithoutProofFilter
 */
class WithoutProofFilterTest extends ProofFixtureTest {

	public function setUp(): void {

		parent::setUp();

		$this->connectAs(\structure\Role::FULL);

	}

	public function testGroupWithoutAnythingIsToJustify(): void {

		$hash = $this->createPurchaseGroup(41.0);

		$this->assertFalse($this->isJustified($hash), 'un groupe sans rien est à justifier');
		$this->assertEquals([41.0], $this->getChargeDebits($hash), 'seul son débit de charge compte, pas la contrepartie de banque');

	}

	public function testProofOnTheGroupJustifies(): void {

		$hash = $this->createPurchaseGroup(42.0);

		$this->assertTrue($this->attachOperation($this->depositOk(), $hash)->ok(), 'le justificatif se rattache au groupe');
		$this->assertTrue($this->isJustified($hash), 'un justificatif sur le groupe le justifie');

	}

	public function testReceivedInvoiceJustifies(): void {

		$hash = $this->createPurchaseGroup(43.0);
		$this->createInvoicingReceived($hash, 43.0);

		$this->assertTrue($this->isJustified($hash), 'la facture électronique reçue justifie son groupe (R-106)');

	}

	public function testDocumentNumberJustifies(): void {

		$hash = $this->createPurchaseGroup(44.0);

		$this->assertTrue(OperationMissingLib::isMarkable($hash), 'sans numéro, le groupe se marque « justificatif manquant »');

		$this->setDocument($hash, \account\AccountSetting::BANK_ACCOUNT_CLASS, 'FA-CLASSEUR-12');

		$this->assertTrue($this->isJustified($hash), 'un numéro de pièce, même porté par la seule ligne de banque, justifie le groupe (décidé le 2026-11-13)');
		$this->assertEquals([], $this->getChargeDebits($hash), 'sa charge sort du non justifié de la balance');
		$this->assertFalse($this->isMissingDocument($hash), 'la clôture et la validation ne comptent plus sa ligne de charge sans pièce');
		$this->assertFalse(OperationMissingLib::isMarkable($hash), 'il ne se marque plus « justificatif manquant »');
		$this->assertEquals([], OperationLib::getHashesWithProof([$hash]), 'le numéro ne vaut pas pièce (R-117)');

	}

	public function testBlankDocumentDoesNotJustify(): void {

		foreach(['' => 'vide', '   ' => 'fait d\'espaces'] as $document => $case) {

			$hash = $this->createPurchaseGroup(45.0);

			$this->setDocument($hash, self::ACCOUNT_PURCHASE, $document);
			$this->setDocument($hash, \account\AccountSetting::BANK_ACCOUNT_CLASS, $document);

			$this->assertFalse($this->isJustified($hash), 'un numéro '.$case.' ne justifie pas le groupe');
			$this->assertEquals([45.0], $this->getChargeDebits($hash), 'un numéro '.$case.' laisse la charge dans le non justifié');
			$this->assertTrue(OperationMissingLib::isMarkable($hash), 'un numéro '.$case.' laisse le groupe se marquer « justificatif manquant »');

		}

	}

	public function testCashflowJustifiesItsGroup(): void {

		$eCashflow = $this->createAllocatedCashflow(-44.0, self::ACCOUNT_PURCHASE, 'Achat alloué du décor');
		$hash = $this->getAllocationHash($eCashflow);

		$this->assertFalse($this->isJustified($hash), 'le groupe d\'une opération bancaire sans justificatif est à justifier');

		$this->assertTrue($this->markMissing($eCashflow, \bank\Cashflow::NOT_RECEIVED)->ok(), 'l\'opération se marque « justificatif manquant »');
		$this->assertFalse($this->isJustified($hash), 'la marque d\'attente « pas reçu » ne justifie pas (R-83)');

		$this->assertTrue($this->markCashflow($eCashflow, \bank\Cashflow::NOT_REQUIRED)->ok(), 'l\'opération se marque « sans justificatif requis »');
		$this->assertTrue($this->isJustified($hash), 'la marque « sans justificatif requis » de l\'opération justifie le groupe');

		$eCashflowProof = $this->createAllocatedCashflow(-45.0, self::ACCOUNT_PURCHASE, 'Achat alloué et justifié');
		$hashProof = $this->getAllocationHash($eCashflowProof);

		$this->assertTrue($this->attachCashflow($this->depositOk(), $eCashflowProof)->ok(), 'le justificatif se rattache à l\'opération');
		$this->assertTrue($this->isJustified($hashProof), 'un justificatif sur l\'opération justifie le groupe qu\'elle alloue');

	}

	public function testCashLineJustifiesItsGroup(): void {

		$eRegister = $this->createRegisterOpen(100.0, hasAccounts: TRUE);

		$hash = $this->createPurchaseGroup(46.0);
		$eCash = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, 46.0);
		$this->linkCash($eCash, $hash);

		$this->assertFalse($this->isJustified($hash), 'le groupe d\'une ligne de caisse sans justificatif est à justifier');

		$this->assertTrue($this->attachCash($this->depositOk(), $eCash)->ok(), 'le justificatif se rattache à la ligne');
		$this->assertTrue($this->isJustified($hash), 'un justificatif sur la ligne de caisse justifie son groupe');

		$hashNotRequired = $this->createPurchaseGroup(47.0);
		$eCashNotRequired = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, 47.0);
		$this->linkCash($eCashNotRequired, $hashNotRequired);

		$this->assertTrue($this->markCash($eCashNotRequired, \cash\Cash::NOT_REQUIRED)->ok(), 'la ligne se marque « sans justificatif requis »');
		$this->assertTrue($this->isJustified($hashNotRequired), 'la marque de la ligne de caisse justifie son groupe');

	}

	public function testCashflowToJustify(): void {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -60.0, 'Débit du décor sans écriture');

		$this->assertTrue($this->isToJustify($eCashflow), 'un débit sans écriture est à justifier');

		$this->assertTrue($this->markMissing($eCashflow, \bank\Cashflow::NOT_RECEIVED)->ok(), 'l\'opération se marque « justificatif manquant »');
		$this->assertTrue($this->isToJustify($eCashflow), 'la marque « justificatif manquant » la laisse à justifier (R-83)');

		$this->assertTrue($this->markCashflow($eCashflow, \bank\Cashflow::NOT_REQUIRED)->ok(), 'l\'opération se marque « sans justificatif requis »');
		$this->assertFalse($this->isToJustify($eCashflow), 'la marque « sans justificatif requis » la sort');

		$eCashflowProof = $this->createBankCashflow(\bank\Cashflow::DEBIT, -61.0, 'Débit du décor justifié');

		$this->assertTrue($this->attachCashflow($this->depositOk(), $eCashflowProof)->ok(), 'le justificatif se rattache à l\'opération');
		$this->assertFalse($this->isToJustify($eCashflowProof), 'un justificatif la sort');

		$eCashflowCredit = $this->createBankCashflow(\bank\Cashflow::CREDIT, 62.0, 'Crédit du décor');

		$this->assertFalse($this->isToJustify($eCashflowCredit), 'un crédit n\'est jamais à justifier');

	}

	public function testNumberedCashflowLeavesTheListToJustify(): void {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -63.0, 'Débit du décor en deux saisies');
		$hash = $this->createPurchaseGroup(40.0);
		$hashOther = $this->createPurchaseGroup(23.0);

		$this->linkCashflow($eCashflow, $hash);
		$this->linkCashflow($eCashflow, $hashOther);

		$this->setDocument($hash, \account\AccountSetting::BANK_ACCOUNT_CLASS, '   ');

		$this->assertTrue($this->isToJustify($eCashflow), 'un numéro fait d\'espaces laisse l\'opération à justifier');

		$this->setDocument($hash, \account\AccountSetting::BANK_ACCOUNT_CLASS, 'FA-CLASSEUR-63');

		$this->assertFalse($this->isToJustify($eCashflow), 'l\'opération dont une saisie est numérotée sort de la liste à justifier, comme de la balance (décidé le 2026-11-13)');
		$this->assertTrue($this->isJustified($hashOther), 'justifiée, elle justifie aussi son autre saisie, sans numéro');
		$this->assertEquals([], $this->getChargeDebits($hashOther), 'dont la charge sort du non justifié');

	}

	public function testNumberedCashLineIsJustified(): void {

		$eRegister = $this->createRegisterOpen(100.0, hasAccounts: TRUE);

		$hash = $this->createPurchaseGroup(48.0);
		$eCash = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, 48.0);
		$this->linkCash($eCash, $hash);

		$this->assertFalse($this->isCashJustified($eCash), 'une ligne de caisse sans rien est à justifier');

		$this->setDocument($hash, self::ACCOUNT_PURCHASE, 'TICKET-48');

		$this->assertTrue($this->isCashJustified($eCash), 'la ligne de caisse dont le groupe est numéroté est justifiée (décidé le 2026-11-13)');

	}

	/** Une opération datée hors des exercices ouverts n'est pas à justifier (R-83). */
	public function testCashflowOutsideOpenFinancialYears(): void {

		$date = date('Y-m-d', strtotime($this->getFinancialYear()['startDate'].' - 1 day'));

		$this->assertTrue(\financialYear\FinancialYearLib::getOpenFinancialYearByDate($date)->empty(), 'la veille de l\'exercice du décor n\'est dans aucun exercice ouvert');

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -59.0, 'Débit du décor avant l\'exercice', $date);

		$this->assertFalse($this->isToJustify($eCashflow), 'un débit hors des exercices ouverts n\'est pas à justifier');

	}

	public function testCashflowWithoutProofClasses(): void {

		$classes = [
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS,
			\account\AccountSetting::THIRD_ACCOUNT_ASSET_SUPPLIER_DEBT_CLASS,
			\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS,
			(string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS,
			(string)\account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS,
		];

		foreach($classes as $class) {

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -63.0, 'Débit du décor au '.$class);
			$this->linkCashflow($eCashflow, $this->createOperationGroup(63.0, 'Écriture du décor au '.$class, lines: [
				[$class, \journal\Operation::DEBIT],
				[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
			]));

			$this->assertFalse($this->isToJustify($eCashflow), 'une écriture qui ne touche que le '.$class.' n\'appelle pas de pièce (R-86)');

		}

		$eCashflowMixed = $this->createBankCashflow(\bank\Cashflow::DEBIT, -64.0, 'Débit du décor mêlé');
		$this->linkCashflow($eCashflowMixed, $this->createOperationGroup(64.0, 'Écriture du décor mêlée', lines: [
			[\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS, \journal\Operation::DEBIT],
			[self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
		]));

		$this->assertTrue($this->isToJustify($eCashflowMixed), 'une charge à côté du 455 appelle une pièce');

	}

	/**
	 * Une facture électronique reçue rapprochée d'un débit le justifie sans être versée en comptabilité
	 * sous le hash de ses écritures : à la banque, au livre journal et dans la balance (R-106).
	 */
	public function testReconciledInvoicingJustifies(): void {

		$eReconciliation = $this->createInvoicingReconciled(65.0, 65.0, -65.0);
		$eCashflow = $eReconciliation['cashflow'];

		$this->assertFalse($this->isToJustify($eCashflow), 'le débit rapproché d\'une facture reçue n\'est pas à justifier');

		$hash = $this->createPurchaseGroup(65.0);
		$this->linkCashflow($eCashflow, $hash);

		$this->assertTrue($this->isJustified($hash), 'son groupe d\'écritures est justifié');
		$this->assertEquals([], $this->getChargeDebits($hash), 'et sort du non justifié de la balance');

	}

	/** Le groupe d'une ligne de caisse rapprochée en banque suit le justificatif de l'opération bancaire. */
	public function testCashReconciliationJustifiesItsGroup(): void {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -66.0, 'Dépôt du décor en caisse');
		$hash = $this->createPurchaseGroup(66.0);

		// Par le modèle : seul compte ici le lien du rapprochement vers le groupe, que le versement de la
		// caisse en comptabilité pose, et non le parcours du rapprochement.
		$eReconciliation = new \bank\Reconciliation([
			'cashflow' => $eCashflow,
			'source' => \bank\Reconciliation::CASH,
			'amount' => -66.0,
			'paidAt' => $eCashflow['date'],
			'accountingHash' => $hash,
		]);

		\bank\Reconciliation::model()->insert($eReconciliation);

		$this->assertFalse($this->isJustified($hash), 'sans justificatif sur l\'opération, le groupe est à justifier');

		$this->assertTrue($this->attachCashflow($this->depositOk(), $eCashflow)->ok(), 'le justificatif se rattache à l\'opération');
		$this->assertTrue($this->isJustified($hash), 'il justifie le groupe rapproché');

	}

	public function testOnlyChargeDebitsAreControlled(): void {

		foreach(['601', '6011', '606', '641', '671', '67'] as $class) {
			$this->assertTrue(OperationLib::isControlledAccount($class), $class.' est contrôlé (R-76)');
		}

		foreach(['603', '6031', '6037', '681', '695', '701', '512', '445', '58'] as $class) {
			$this->assertFalse(OperationLib::isControlledAccount($class), $class.' n\'est pas contrôlé (R-76)');
		}

		$hashCredit = $this->createOperationGroup(48.0, 'Avoir du décor', lines: [
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::DEBIT],
			[self::ACCOUNT_PURCHASE, \journal\Operation::CREDIT],
		]);

		$this->assertEquals([], $this->getChargeDebits($hashCredit), 'un crédit de charge ne compte pas (R-80)');

		$hashStock = $this->createOperationGroup(49.0, 'Variation de stock du décor', lines: [
			['6031', \journal\Operation::DEBIT],
			['31', \journal\Operation::CREDIT],
		]);

		$this->assertEquals([], $this->getChargeDebits($hashStock), 'une variation de stock ne compte pas');

	}

	public function testThresholdNeedsBothBounds(): void {

		$eConfiguration = new \account\Configuration([
			'proofAccountShare' => 10,
			'proofAccountAmount' => 500,
		]);

		$this->assertTrue(OperationLib::isAboveThreshold($eConfiguration, 500.01, 10.1), 'au-delà des deux, le compte se signale (R-68)');
		$this->assertFalse(OperationLib::isAboveThreshold($eConfiguration, 500.0, 50.0), 'le montant au seuil ne suffit pas');
		$this->assertFalse(OperationLib::isAboveThreshold($eConfiguration, 5000.0, 10.0), 'la part au seuil ne suffit pas');
		$this->assertFalse(OperationLib::isAboveThreshold($eConfiguration, 400.0, 80.0), 'la part seule ne suffit pas');
		$this->assertFalse(OperationLib::isAboveThreshold($eConfiguration, 9000.0, 5.0), 'le montant seul ne suffit pas');

		$eConfiguration['proofAccountShare'] = 0;
		$this->assertFalse(OperationLib::isAboveThreshold($eConfiguration, 9000.0, 80.0), 'une part à 0 ne signale rien');

		$eConfiguration['proofAccountShare'] = 10;
		$eConfiguration['proofAccountAmount'] = 0;
		$this->assertFalse(OperationLib::isAboveThreshold($eConfiguration, 9000.0, 80.0), 'un montant à 0 ne signale rien');

		$this->assertEquals(22.9, OperationLib::getShare(1380.0, 6026.49), 'la part se lit à une décimale');
		$this->assertEquals(0.0, OperationLib::getShare(0.0, 0.0), 'un compte sans débit n\'a pas de part');

	}

	/**
	 * La balance et le livre journal lisent le même filtre : la colonne d'un compte est le total de
	 * ses écritures sans justificatif, et l'étiquette posée par `fillOperations()` dit la même chose
	 * que le filtre, écriture par écriture.
	 */
	public function testBalanceAndJournalAgree(): void {

		$this->createPurchaseGroup(51.0);
		$this->createInvoicingReceived($this->createPurchaseGroup(52.0), 52.0);
		$this->assertTrue($this->attachOperation($this->depositOk(), $this->createPurchaseGroup(53.0))->ok(), 'le décor rattache un justificatif');

		$eFinancialYear = $this->getFinancialYear();
		$search = new \Search(['precision' => 3]);

		$trialBalance = \journal\TrialBalanceLib::fillWithoutProof(
			\journal\TrialBalanceLib::extractByAccounts($search, $eFinancialYear),
			$search,
			$eFinancialYear,
			\structure\Structure::getConnected()->conf(\account\Configuration::class)
		);

		$journal = OperationLib::applyControlledWithoutProof(new \journal\OperationModel())
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', self::ACCOUNT_PURCHASE.'%')
			->getValue(new \Sql('SUM(m1.amount)', 'float'));

		$this->assertTrue($trialBalance[self::ACCOUNT_PURCHASE]['isControlled'], 'le compte d\'achat est contrôlé');
		$this->assertEquals(round($journal, 2), round($trialBalance[self::ACCOUNT_PURCHASE]['nonJustified'], 2), 'la colonne de la balance est le total du livre journal filtré');

		foreach($trialBalance as $label => $line) {
			if($line['isControlled'] === FALSE) {
				$this->assertEquals(0.0, $line['nonJustified'], $label.' hors du contrôle n\'a pas de non justifié');
			}
		}

		$cOperation = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', self::ACCOUNT_PURCHASE.'%')
			->getCollection();

		OperationLib::fillOperations($cOperation);

		$hashesWithoutProof = OperationLib::applyWithoutProof(new \journal\OperationModel())
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', self::ACCOUNT_PURCHASE.'%')
			->getColumn('hash');

		foreach($cOperation as $eOperation) {
			$this->assertEquals(in_array($eOperation['hash'], $hashesWithoutProof, TRUE) === FALSE, $eOperation['isJustified'], 'l\'étiquette de l\'écriture '.$eOperation['id'].' suit le filtre');
		}

	}

	private function isJustified(string $hash): bool {

		$isJustified = (OperationLib::applyWithoutProof(new \journal\OperationModel())->whereHash($hash)->exists() === FALSE);

		$cOperation = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereHash($hash)
			->getCollection();

		OperationLib::fillOperations($cOperation);

		foreach($cOperation as $eOperation) {
			$this->assertEquals($isJustified, $eOperation['isJustified'], 'l\'étiquette de l\'écriture dit ce que dit le filtre');
		}

		return $isJustified;

	}

	/**
	 * Sans OperationLib : une pièce vide ou faite d'espaces, que `build()` refuserait à la saisie, est le cas
	 * éprouvé, telle que l'import d'un FEC l'écrit, et seule compte ici la ligne qui la porte.
	 */
	private function setDocument(string $hash, string $class, string $document): void {

		\journal\Operation::model()
			->whereHash($hash)
			->whereAccountLabel('LIKE', $class.'%')
			->update(['document' => $document]);

	}

	private function isMissingDocument(string $hash): bool {

		return \journal\Operation::model()
			->whereHash($hash)
			->where(\journal\OperationLib::getMissingDocumentSql(\structure\Structure::getConnected()))
			->exists();

	}

	/** Ce que le livre journal rend sous hasDocument=1, par le même chemin que l'écran. */
	private function countWithDocument(string $hash): int {

		return \journal\OperationLib::applySearch(new \Search(['financialYear' => $this->getFinancialYear(), 'hasDocument' => 1]))
			->whereHash($hash)
			->count();

	}

	private function countLines(string $hash): int {

		return \journal\Operation::model()
			->whereHash($hash)
			->count();

	}

	private function isCashJustified(\cash\Cash $eCash): bool {

		return \cash\Cash::model()
			->whereId($eCash)
			->where(CashLib::getJustifiedSql('m1.id', 's'))
			->exists();

	}

	private function isToJustify(\bank\Cashflow $eCashflow): bool {

		return CashflowLib::applyToJustify(new \bank\CashflowModel())
			->whereId($eCashflow)
			->exists();

	}

	private function getChargeDebits(string $hash): array {

		return OperationLib::applyControlledWithoutProof(new \journal\OperationModel())
			->select('amount')
			->whereHash($hash)
			->getColumn('amount');

	}

}
?>
