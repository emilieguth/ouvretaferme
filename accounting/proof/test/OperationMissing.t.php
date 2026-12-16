<?php
namespace proof;

/**
 * La marque « justificatif manquant » d'un groupe d'écritures saisi à la main (lot 6, L6f du chantier
 * pieces-justificatives) :
 * - le motif « Autre » exige sa raison, les autres la vident ;
 * - seul se marque un groupe qui pourrait recevoir un justificatif, n'en a aucun, n'est pas déjà
 *   marqué et qu'aucune facture électronique reçue ne justifie (R-61, R-101, R-102, R-106) ;
 * - un justificatif rattaché retire la marque (R-61) ;
 * - la trace du cumul ne se pose que sur un groupe qui ne déduit aucune TVA (R-103) ;
 * - la marque suit le groupe recréé et part avec le groupe supprimé (CL-71, CL-72) ;
 * - rattaché à une opération bancaire, le groupe lui passe sa marque, sauf si l'opération en porte
 *   déjà une ou porte un justificatif (CL-73) ;
 * - sur un exercice clos, elle ne se change ni ne se retire (CL-74).
 *
 * Lancement : dev/test package=proof file=OperationMissing
 */
class OperationMissingTest extends ProofFixtureTest {

	const ACCOUNT_VAT_DEDUCTIBLE = '44566';

	public function setUp(): void {

		parent::setUp();

		$this->connectAs(\structure\Role::FULL);

	}

	public function testReasonOtherNeedsItsText(): void {

		$hash = $this->createPurchaseGroup(20.0);

		$this->assertTrue($this->build($hash, OperationMissing::OTHER, '')->has('OperationMissing::reasonText.required'), 'Autre sans raison est refusé');

		$eOperationMissing = $this->mark($hash, OperationMissing::OTHER, 'Ticket illisible');

		$this->assertEquals(OperationMissing::OTHER, $eOperationMissing['reason'], 'le motif est posé');
		$this->assertEquals('Ticket illisible', $eOperationMissing['reasonText'], 'avec sa raison');

		$fw = new \FailWatch();

		$eOperationMissing->build(OperationMissingLib::getPropertiesUpdate(), [
			'reason' => OperationMissing::LOST,
			'reasonText' => 'Reste du motif précédent',
		]);

		$this->assertTrue($fw->ok(), 'le motif change : '.json_encode($fw->get()));

		OperationMissingLib::update($eOperationMissing, OperationMissingLib::getPropertiesUpdate());

		$eOperationMissing = OperationMissingLib::getByHash($hash);

		$this->assertEquals(OperationMissing::LOST, $eOperationMissing['reason'], 'Perdu remplace Autre');
		$this->assertEquals(NULL, $eOperationMissing['reasonText'], 'et la raison part avec lui');

		foreach(['OperationMissing::reason.check', 'OperationMissing::reasonText.check', 'OperationMissing::reasonText.required'] as $fail) {
			$this->assertTrue(AlertUi::getError($fail) !== NULL, $fail.' a son message');
		}

		foreach(['OperationMissing::created', 'OperationMissing::updated', 'OperationMissing::deleted'] as $success) {
			$this->assertTrue(AlertUi::getSuccess($success) !== NULL, $success.' a son message');
		}

	}

	public function testOnlyAMarkableGroupIsMarked(): void {

		$this->assertFalse(OperationMissingLib::isMarkable(\journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE)), 'un hash sans écriture ne se marque pas');

		$hash = $this->createPurchaseGroup(21.0);
		$this->assertTrue(OperationMissingLib::isMarkable($hash), 'un groupe saisi à la main se marque');

		$this->mark($hash, OperationMissing::LOST);
		$this->assertFalse(new OperationMissing(['hash' => $hash])->acceptCreate(), 'un groupe déjà marqué ne se marque pas deux fois');

		$hashJustified = $this->createPurchaseGroup(22.0);
		$this->assertTrue($this->attachOperation($this->depositOk(), $hashJustified)->ok(), 'le justificatif se rattache au groupe');
		$this->assertFalse(OperationMissingLib::isMarkable($hashJustified), 'un groupe justifié ne se marque pas (R-61)');

		$hashInvoicing = $this->createPurchaseGroup(23.0);
		$this->createInvoicingReceived($hashInvoicing, 23.0);
		$this->assertFalse(OperationMissingLib::isMarkable($hashInvoicing), 'un groupe issu d\'une facture électronique reçue ne se marque pas (R-106)');

		if($this->requireAllocationDecor(-24.0) === FALSE) {
			return;
		}

		$hashCashflow = $this->getAllocationHash($this->createAllocatedCashflow(-24.0));
		$this->assertFalse(OperationMissingLib::isMarkable($hashCashflow), 'un groupe issu d\'une opération bancaire se marque sur elle (R-102)');

		$hashFree = $this->createPurchaseGroup(24.5);

		$hashSelfConsumption = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_SELF_CONSUMPTION);
		\journal\OperationLib::replaceHash($this->createPurchaseGroup(24.75), $hashSelfConsumption);
		$this->assertFalse(OperationMissingLib::isMarkable($hashSelfConsumption), 'un groupe que OTF génère ne se marque pas (R-107)');

		foreach([$hashFree, $hash, $hashJustified, $hashInvoicing, $hashCashflow, $hashSelfConsumption] as $hashCompared) {
			$this->assertSameMarkable($hashCompared);
		}

	}

	public function testAttachedProofRemovesTheMark(): void {

		$hash = $this->createPurchaseGroup(25.0);

		$this->mark($hash, OperationMissing::NOT_RECEIVED);
		$this->assertTrue($this->hasTrace($hash), 'le groupe sans TVA porte la trace');

		$this->assertTrue($this->attachOperation($this->depositOk(), $hash)->ok(), 'le justificatif arrive');

		$this->assertTrue(OperationMissingLib::getByHash($hash)->empty(), 'la marque tombe (R-61)');
		$this->assertFalse($this->hasTrace($hash), 'avec sa trace');

	}

	public function testTraceOnlyWithoutDeductibleVat(): void {

		$hash = $this->createPurchaseGroup(26.0);

		$eOperationMissing = $this->mark($hash, OperationMissing::LOST);

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'isWithoutProof'])
			->whereHash($hash)
			->getCollection();

		foreach($cOperation as $eOperation) {
			$isCharge = \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], self::ACCOUNT_PURCHASE);
			$this->assertEquals($isCharge, $eOperation['isWithoutProof'], 'sans TVA, la trace sur la seule charge, écriture '.$eOperation['accountLabel']);
		}

		$eOperationMissing = OperationMissingLib::getByHash($hash);
		OperationMissingLib::delete($eOperationMissing);

		$this->assertFalse($this->hasTrace($hash), 'la marque retirée emporte la trace');

		$hashVat = $this->createOperationGroup(27.0, 'Achat avec TVA', lines: [
			[self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT],
			[self::ACCOUNT_VAT_DEDUCTIBLE, \journal\Operation::DEBIT],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
		]);

		$this->mark($hashVat, OperationMissing::LOST);

		$this->assertTrue(OperationMissingLib::getByHash($hashVat)->notEmpty(), 'un groupe qui déduit de la TVA se marque');
		$this->assertFalse($this->hasTrace($hashVat), 'mais n\'entre pas dans le cumul (R-103)');

	}

	public function testTheDeductibleVatNamesTheOperationThatCarriesIt(): void {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -54.0, 'Deux achats');

		$hashPlain = $this->createPurchaseGroup(27.0);
		$hashVat = $this->createOperationGroup(27.0, 'Achat avec TVA', lines: [
			[self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT],
			[self::ACCOUNT_VAT_DEDUCTIBLE, \journal\Operation::DEBIT],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
		]);

		$this->linkCashflow($eCashflow, $hashPlain);
		$this->linkCashflow($eCashflow, $hashVat);

		$cOperation = WithoutProofLib::getOperationsByElement($eCashflow);
		$eOperationVat = WithoutProofLib::getDeductibleVatOperation($cOperation);

		$this->assertEquals(27.0, WithoutProofLib::getDeductibleVat($cOperation), 'la TVA du second groupe');
		$this->assertEquals($hashVat, $eOperationVat['hash'], 'le bouton ouvre le groupe qui porte la TVA (Q2)');
		$this->assertTrue(\account\AccountLabelLib::isFromClass($eOperationVat['accountLabel'], self::ACCOUNT_VAT_DEDUCTIBLE), 'par sa ligne de TVA');
		$this->assertTrue($eOperationVat->offsetExists('cOperationHash'), 'avec ce que demande assertUpdateFromRead()');

		$this->assertTrue(WithoutProofLib::getDeductibleVatOperation(\journal\OperationLib::getByHash($hashPlain))->empty(), 'un groupe sans TVA n\'en désigne aucune');

	}

	public function testMarkFollowsTheGroup(): void {

		$hash = $this->createPurchaseGroup(28.0);
		$hashNew = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		$this->mark($hash, OperationMissing::LOST);

		OperationMissingLib::replaceHash($hash, $hashNew);

		$this->assertTrue(OperationMissingLib::getByHash($hash)->empty(), 'l\'ancien hash n\'a plus de marque');
		$this->assertEquals(OperationMissing::LOST, OperationMissingLib::getByHash($hashNew)['reason'], 'le groupe recréé la garde (CL-71)');

		OperationMissingLib::replaceHash($hashNew, NULL);

		$this->assertTrue(OperationMissingLib::getByHash($hashNew)->empty(), 'le groupe supprimé l\'emporte (CL-72)');

	}

	public function testAttachToCashflowMovesTheMark(): void {

		$hash = $this->createPurchaseGroup(29.0);
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -29.0, 'Opération sans marque');

		$this->mark($hash, OperationMissing::OTHER, 'Fournisseur fermé');

		OperationMissingLib::moveToCashflow($hash, $hash, $eCashflow);

		$eCashflow = \bank\CashflowLib::getById($eCashflow['id']);

		$this->assertTrue(OperationMissingLib::getByHash($hash)->empty(), 'le groupe n\'a plus de marque');
		$this->assertEquals(\bank\Cashflow::MISSING, $eCashflow['proofStatus'], 'l\'opération la reçoit');
		$this->assertEquals(\bank\Cashflow::OTHER, $eCashflow['proofReason'], 'avec son motif');
		$this->assertEquals('Fournisseur fermé', $eCashflow['proofReasonText'], 'et sa raison');
		$this->assertTrue($this->hasTrace($hash), 'la trace reste, le justificatif manque toujours');

		$hashMarked = $this->createPurchaseGroup(30.0);
		$eCashflowMarked = $this->createBankCashflow(\bank\Cashflow::DEBIT, -30.0, 'Opération déjà marquée');

		$this->assertTrue($this->markCashflowWithReason($eCashflowMarked, \bank\Cashflow::NOT_RECEIVED)->ok(), 'l\'opération porte sa propre marque');

		$this->mark($hashMarked, OperationMissing::LOST);

		OperationMissingLib::moveToCashflow($hashMarked, $hashMarked, $eCashflowMarked);

		$this->assertTrue(OperationMissingLib::getByHash($hashMarked)->empty(), 'le groupe n\'a plus de marque');
		$this->assertEquals(\bank\Cashflow::NOT_RECEIVED, \bank\CashflowLib::getById($eCashflowMarked['id'])['proofReason'], 'l\'opération garde son motif');

		$hashProof = $this->createPurchaseGroup(31.0);
		$eCashflowProof = $this->createBankCashflow(\bank\Cashflow::DEBIT, -31.0, 'Opération justifiée');

		$this->assertTrue($this->attachCashflow($this->depositOk(), $eCashflowProof)->ok(), 'l\'opération a un justificatif');

		$this->mark($hashProof, OperationMissing::LOST);

		OperationMissingLib::moveToCashflow($hashProof, $hashProof, $eCashflowProof);

		$this->assertTrue(OperationMissingLib::getByHash($hashProof)->empty(), 'le groupe n\'a plus de marque');
		$this->assertEquals(NULL, \bank\CashflowLib::getById($eCashflowProof['id'])['proofStatus'], 'l\'opération justifiée n\'est pas marquée');
		$this->assertFalse($this->hasTrace($hashProof), 'et la trace tombe (R-61)');

	}

	/**
	 * Une opération qui ne peut pas porter la marque la laisse tomber, et la trace avec elle : une
	 * recette (`acceptProofStatus()` n'admet qu'une dépense), une dépense dispensée de justificatif.
	 */
	public function testMarkFallsWhereTheCashflowTakesNone(): void {

		$hashCredit = $this->createPurchaseGroup(37.0);
		$eCashflowCredit = $this->createBankCashflow(\bank\Cashflow::CREDIT, 37.0, 'Remboursement d\'un fournisseur');

		$this->mark($hashCredit, OperationMissing::LOST);

		OperationMissingLib::moveToCashflow($hashCredit, $hashCredit, $eCashflowCredit);

		$this->assertTrue(OperationMissingLib::getByHash($hashCredit)->empty(), 'le groupe n\'a plus de marque');
		$this->assertEquals(NULL, \bank\CashflowLib::getById($eCashflowCredit['id'])['proofStatus'], 'une recette ne se marque pas');
		$this->assertFalse($this->hasTrace($hashCredit), 'et la trace tombe');

		$hashNotRequired = $this->createPurchaseGroup(38.0);
		$eCashflowNotRequired = $this->createBankCashflow(\bank\Cashflow::DEBIT, -38.0, 'Prélèvement dispensé');

		$this->assertTrue($this->markCashflow($eCashflowNotRequired, \bank\Cashflow::NOT_REQUIRED)->ok(), 'l\'opération est dispensée de justificatif');

		$this->mark($hashNotRequired, OperationMissing::LOST);

		OperationMissingLib::moveToCashflow($hashNotRequired, $hashNotRequired, $eCashflowNotRequired);

		$this->assertTrue(OperationMissingLib::getByHash($hashNotRequired)->empty(), 'le groupe n\'a plus de marque');
		$this->assertEquals(\bank\Cashflow::NOT_REQUIRED, \bank\CashflowLib::getById($eCashflowNotRequired['id'])['proofStatus'], 'l\'opération garde sa dispense');
		$this->assertFalse($this->hasTrace($hashNotRequired), 'et la trace tombe');

	}

	/**
	 * La correction d'un groupe marqué, jouée comme `journal/operation:doUpdate` : `prepareOperations()`
	 * sans identifiant posté supprime le groupe et le recrée, la marque suit (CL-71) ; une TVA ajoutée
	 * fait tomber la trace et garde la marque (R-103).
	 */
	public function testRebuiltGroupKeepsItsMark(): void {

		$hash = $this->createPurchaseGroup(39.0);

		$this->mark($hash, OperationMissing::NOT_RECEIVED);

		$hashRebuilt = $this->rewrite($hash, 39.0, 0.0);

		$this->assertTrue($hashRebuilt !== $hash, 'le groupe est recréé sous un autre hash');
		$this->assertEquals(OperationMissing::NOT_RECEIVED, OperationMissingLib::getByHash($hashRebuilt)['reason'], 'la marque le suit');
		$this->assertTrue($this->hasTrace($hashRebuilt), 'avec sa trace');

		$hashVat = $this->rewrite($hashRebuilt, 39.0, 20.0);

		$this->assertTrue(OperationMissingLib::getByHash($hashVat)->notEmpty(), 'une TVA ajoutée garde la marque');
		$this->assertFalse($this->hasTrace($hashVat), 'et fait tomber la trace');

	}

	/**
	 * Le chemin du produit : deux groupes rattachés d'un geste à une opération bancaire. Le premier suit
	 * le hash recréé par le rattachement, le second garde le sien jusqu'au transfert ; l'opération prend
	 * la première marque et la seconde tombe, l'opération étant déjà marquée (CL-73).
	 */
	public function testAttachTwoMarkedGroups(): void {

		// `\bank\CashflowLib::attach()` refuse tout rattachement à l'engagement
		$this->requalifyAsCash();

		$hashFirst = $this->createOperationGroup(34.0, 'Premier groupe rattaché', lines: [[self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT]]);
		$hashSecond = $this->createOperationGroup(35.0, 'Second groupe rattaché', lines: [[self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT]]);

		$this->mark($hashFirst, OperationMissing::OTHER, 'Fournisseur fermé');
		$this->mark($hashSecond, OperationMissing::LOST);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -69.0, 'Deux groupes d\'un geste');

		$operationIds = \journal\Operation::model()
			->whereHash('IN', [$hashFirst, $hashSecond])
			->sort(['id' => SORT_ASC])
			->getColumn('id');

		\bank\CashflowLib::attach(\bank\CashflowLib::getById($eCashflow['id']), \journal\OperationLib::getOperationsForAttach($operationIds), new \thirdParty\ThirdParty());

		$hashAttach = \journal\Operation::model()
			->whereId($operationIds[0])
			->getValue('hash');

		$eCashflow = \bank\CashflowLib::getById($eCashflow['id']);

		$this->assertTrue($hashAttach !== $hashFirst, 'le rattachement recrée le hash du groupe');
		$this->assertEquals(0, OperationMissing::model()->whereHash('IN', [$hashFirst, $hashSecond, $hashAttach])->count(), 'aucun groupe ne garde de marque');
		$this->assertEquals(\bank\Cashflow::MISSING, $eCashflow['proofStatus'], 'l\'opération est marquée');
		$this->assertEquals(\bank\Cashflow::OTHER, $eCashflow['proofReason'], 'du motif du premier groupe');
		$this->assertEquals('Fournisseur fermé', $eCashflow['proofReasonText'], 'avec sa raison');

	}

	public function testClosedYearFreezesTheMark(): void {

		$hash = $this->createPurchaseGroup(32.0);
		$hashOther = $this->createPurchaseGroup(33.0);

		$this->mark($hash, OperationMissing::LOST);

		$this->assertTrue(OperationMissingLib::getByHash($hash)->acceptUpdate(), 'sur un exercice ouvert, le motif se change');

		// Sans FinancialYearLib : la clôture réelle passe par une dizaine de contrôles qui ne sont pas
		// l'objet du cas, seul compte l'état clos de l'exercice, annulé avec la transaction.
		\financialYear\FinancialYear::model()->update($this->getFinancialYear(), [
			'status' => \financialYear\FinancialYear::CLOSE,
			'closeDate' => \Clock::date(),
		]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eOperationMissing = OperationMissingLib::getByHash($hash);

		$this->assertFalse($eOperationMissing->acceptUpdate(), 'sur un exercice clos, le motif ne se change plus (CL-74)');
		$this->assertFalse($eOperationMissing->acceptDelete(), 'ni la marque ne se retire');
		$this->assertFalse(OperationMissingLib::isMarkable($hashOther), 'ni un autre groupe ne se marque');

	}

	/**
	 * La marque construite comme la page la pose : le hash vient de l'élément que juge `acceptCreate()`,
	 * le motif et sa raison du formulaire.
	 */
	private function build(string $hash, string $reason, ?string $reasonText = NULL): \FailWatch {

		$fw = new \FailWatch();

		$eOperationMissing = new OperationMissing(['hash' => $hash]);

		$this->assertTrue($eOperationMissing->acceptCreate(), 'le groupe '.$hash.' se marque');

		$eOperationMissing->build(OperationMissingLib::getPropertiesCreate(), [
			'reason' => $reason,
			'reasonText' => $reasonText ?? '',
		]);

		if($fw->ok()) {
			OperationMissingLib::create($eOperationMissing);
		}

		return $fw;

	}

	private function mark(string $hash, string $reason, ?string $reasonText = NULL): OperationMissing {

		$fw = $this->build($hash, $reason, $reasonText);

		$this->assertTrue($fw->ok(), 'le groupe se marque : '.json_encode($fw->get()));

		return OperationMissingLib::getByHash($hash);

	}

	/**
	 * Le livre journal précalcule le geste de la roue (`OperationLib::fillOperations()`) sans
	 * appeler `isMarkable()` : les deux doivent rendre la même réponse sur chaque ligne du groupe.
	 */
	private function assertSameMarkable(string $hash): void {

		$cOperation = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereHash($hash)
			->getCollection();

		OperationLib::fillOperations($cOperation);

		$isMarkable = OperationMissingLib::isMarkable($hash);

		foreach($cOperation as $eOperation) {
			$this->assertEquals($isMarkable, $eOperation['isMissingMarkable'], 'le livre journal et la marque jugent pareil le groupe '.$hash);
		}

	}

	/**
	 * Le formulaire d'édition d'un groupe saisi à la main, posté sans identifiant : une charge au débit,
	 * sa TVA si un taux est donné, et la banque au crédit. Rend le hash du groupe enregistré.
	 */
	private function rewrite(string $hash, float $amount, float $vatRate): string {

		$vatValue = round($amount * $vatRate / 100, 2);
		$date = \journal\OperationLib::getByHash($hash)->first()['date'];

		$input = [
			'financialYear' => $this->getFinancialYear()['id'],
			'hash' => $hash,
			'paymentMethod' => $this->getMethod()['id'],
			'journalCode' => $this->getJournalCode(-$amount)['id'],
			'date' => [0 => $date, 1 => $date],
			'accountNumber' => [0 => self::ACCOUNT_PURCHASE, 1 => \account\AccountSetting::BANK_ACCOUNT_CLASS],
			'accountLabel' => [0 => \account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE), 1 => \account\AccountLabelLib::pad(\account\AccountSetting::BANK_ACCOUNT_CLASS)],
			'description' => [0 => 'Achat corrigé', 1 => 'Achat corrigé'],
			'document' => [0 => '', 1 => ''],
			'thirdParty' => [0 => '', 1 => ''],
			'type' => [0 => \journal\Operation::DEBIT, 1 => \journal\Operation::CREDIT],
			'amount' => [0 => (string)$amount, 1 => (string)($amount + $vatValue)],
			'vatRate' => [0 => (string)$vatRate, 1 => '0'],
			'vatValue' => [0 => (string)$vatValue, 1 => '0'],
		];

		$hadTrace = WithoutProofLib::hasTrace($hash);

		// prepareOperations() lit une partie du formulaire par POST()
		$_POST = $input;

		$cOperation = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, 'update', new \bank\Cashflow());

		$_POST = [];

		$this->assertEquals($vatRate > 0.0 ? 3 : 2, $cOperation->count(), 'le groupe enregistré porte la charge, sa TVA s\'il y en a, et la banque');

		WithoutProofLib::synchronizeTrace($cOperation->first()['hash'], NULL, $hadTrace);

		return $cOperation->first()['hash'];

	}

	private function hasTrace(string $hash): bool {

		return \journal\Operation::model()
			->whereHash($hash)
			->whereIsWithoutProof(TRUE)
			->exists();

	}

	/** La marque d'une opération bancaire posée comme sa page la pose, avec son motif. */
	private function markCashflowWithReason(\bank\Cashflow $eCashflow, string $reason): \FailWatch {

		$fw = new \FailWatch();

		$eCashflow = \bank\CashflowLib::getById($eCashflow['id']);
		$eCashflow->build(['proofStatus', 'proofReason'], ['proofStatus' => \bank\Cashflow::MISSING, 'proofReason' => $reason]);

		if($fw->ok()) {
			\bank\CashflowLib::update($eCashflow, ['proofStatus']);
		}

		return $fw;

	}

}
?>
