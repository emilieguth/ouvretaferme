<?php
namespace proof;

/**
 * L'édition d'une dépense bancaire passée sans justificatif (lot 6, L6b, C4 et R-98b tranchés le
 * 08/10) : le traitement se change en réécrivant l'écriture en place.
 * - aller-retour charge sans TVA → 108 → charge sans TVA : la trace tombe puis revient, le cumul suit ;
 * - la réécriture garde le hash du groupe, l'identifiant de l'écriture et le justificatif rattaché à
 *   l'opération bancaire, seul rattachement qu'un groupe issu d'une opération bancaire reçoit ;
 * - un groupe corrigé que la modification recrée sous un autre hash garde sa trace.
 *
 * L'édition se joue comme `journal/operation:doUpdate` : `prepareOperations()` sur le formulaire
 * reconstruit, puis `WithoutProofLib::synchronizeTrace()`.
 *
 * Lancement : dev/test package=proof file=WithoutProofUpdate
 */
class WithoutProofUpdateTest extends ProofFixtureTest {

	const AMOUNT = -32.0;

	public function testRoundTripMovesTheTraceAndTheCumul(): void {

		$this->connectAs(\structure\Role::FULL);

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$cumulInitial = WithoutProofLib::getCumul($eFinancialYear);

		[$eCashflow, $hash, $id] = $this->createChargeWithoutProof();

		$this->assertTrue(WithoutProofLib::hasTrace($hash), 'la charge sans justificatif porte la trace');
		$this->assertEquals(round($cumulInitial + abs(self::AMOUNT), 2), WithoutProofLib::getCumul($eFinancialYear), 'et entre dans le cumul');

		$hashOwner = $this->rewrite($eCashflow, $hash, $id, (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS, WithoutProofLib::NOT_CHARGE);

		$this->assertEquals($hash, $hashOwner, 'passée au 108, l\'écriture garde son groupe');
		$this->assertFalse(WithoutProofLib::hasTrace($hashOwner), 'la trace tombe');
		$this->assertEquals($cumulInitial, WithoutProofLib::getCumul($eFinancialYear), 'le cumul revient à son point de départ');
		$this->assertEquals(WithoutProofLib::NOT_CHARGE, WithoutProofLib::getTreatment(\journal\OperationLib::getByHash($hashOwner)), 'l\'édition rouvre « Pas une charge de la structure »');

		$hashCharge = $this->rewrite($eCashflow, $hashOwner, $id, self::ACCOUNT_PURCHASE, WithoutProofLib::CHARGE);

		$this->assertEquals($hash, $hashCharge, 'revenue en charge, l\'écriture garde son groupe');
		$this->assertTrue(WithoutProofLib::hasTrace($hashCharge), 'la trace revient');
		$this->assertEquals(round($cumulInitial + abs(self::AMOUNT), 2), WithoutProofLib::getCumul($eFinancialYear), 'le cumul la compte de nouveau');
		$this->assertEquals(WithoutProofLib::CHARGE, WithoutProofLib::getTreatment(\journal\OperationLib::getByHash($hashCharge)), 'l\'édition rouvre « Une charge sans TVA déduite »');

	}

	public function testRewriteKeepsTheGroupAndItsProof(): void {

		$this->connectAs(\structure\Role::FULL);

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eCashflow, $hash, $id] = $this->createChargeWithoutProof();

		$this->assertTrue($this->attachCashflow($this->depositOk(), $eCashflow)->ok(), 'justificatif rattaché à l\'opération bancaire');

		$hashOwner = $this->rewrite($eCashflow, $hash, $id, (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS, WithoutProofLib::NOT_CHARGE);

		$this->assertEquals($hash, $hashOwner, 'le groupe garde son hash');
		$this->assertTrue(\journal\OperationLib::getByHash($hashOwner)->offsetExists($id), 'l\'écriture garde son identifiant');
		$this->assertTrue(Cashflow::model()->whereCashflow($eCashflow)->exists(), 'le justificatif reste rattaché');
		$this->assertTrue(WithoutProofLib::isProofFound($eCashflow, $hashOwner), 'l\'édition voit le justificatif retrouvé (R-98)');

	}

	public function testVatAddedInPlaceDropsTheTrace(): void {

		$this->connectAs(\structure\Role::FULL);

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$cumulInitial = WithoutProofLib::getCumul($eFinancialYear);

		[$eCashflow, $hash, $id] = $this->createChargeWithoutProof();

		// 26,67 € HT et 5,33 € de TVA à 20 % : le groupe reste équilibré sur les 32 € de l'opération
		$hashVat = $this->rewrite($eCashflow, $hash, $id, self::ACCOUNT_PURCHASE, NULL, 26.67, 20.0, 5.33);

		$this->assertEquals($hash, $hashVat, 'réécrite en place, la charge garde son groupe');
		$this->assertFalse(WithoutProofLib::hasTrace($hashVat), 'une charge qui déduit de la TVA perd la trace');
		$this->assertEquals($cumulInitial, WithoutProofLib::getCumul($eFinancialYear), 'et sort du cumul');
		$this->assertFalse(WithoutProofLib::isChargeWithoutVat(\journal\OperationLib::getByHash($hashVat)), 'le traitement « charge » la refuse en banque, comme en caisse');

	}

	public function testRebuiltGroupKeepsItsTrace(): void {

		$this->connectAs(\structure\Role::FULL);

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eCashflow, $hash] = $this->createChargeWithoutProof();

		// Sans identifiant posté, prepareOperations() supprime le groupe et le recrée sous un autre hash.
		$hashRebuilt = $this->rewrite($eCashflow, $hash, NULL, self::ACCOUNT_PURCHASE, NULL);

		$this->assertTrue($hashRebuilt !== $hash, 'le groupe est recréé sous un autre hash');
		$this->assertTrue(WithoutProofLib::hasTrace($hashRebuilt), 'il garde sa trace sans qu\'aucun traitement soit posté');

	}

	private function requireDecor(): bool {

		return (
			$this->requireAllocationDecor(self::AMOUNT, self::ACCOUNT_PURCHASE) and
			$this->requireAccount((string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS)
		);

	}

	/** Une dépense attribuée en charge sans justificatif, comme `bank/cashflow:doAllocate` la pose. Rend l'opération, le hash et l'identifiant de la charge. */
	private function createChargeWithoutProof(): array {

		$eCashflow = $this->createAllocatedCashflow(self::AMOUNT, self::ACCOUNT_PURCHASE, 'Achat sans ticket');
		$hash = $this->getAllocationHash($eCashflow);

		\journal\OperationLib::markWithoutProof($hash);

		[$eOperation] = $this->splitAllocation(\journal\OperationLib::getByHash($hash));

		return [$eCashflow, $hash, $eOperation['id']];

	}

	/** Le formulaire d'édition posté avec une seule écriture au compte donné, sans TVA par défaut. Rend le hash du groupe enregistré. */
	private function rewrite(\bank\Cashflow $eCashflow, string $hash, ?int $id, string $class, ?string $treatment, float $amount = -self::AMOUNT, float $vatRate = 0.0, float $vatValue = 0.0): string {

		$hadTrace = WithoutProofLib::hasTrace($hash);

		$input = [
			'financialYear' => $this->getFinancialYear()['id'],
			'hash' => $hash,
			'cashflow' => $eCashflow['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'journalCode' => $this->getJournalCode(self::AMOUNT)['id'],
			'paymentDate' => $eCashflow['date'],
			'date' => [0 => $eCashflow['date']],
			'accountNumber' => [0 => $class],
			'accountLabel' => [0 => \account\AccountLabelLib::pad($class)],
			'description' => [0 => 'Achat sans ticket'],
			'document' => [0 => ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => \journal\Operation::DEBIT],
			'amount' => [0 => (string)$amount],
			'vatRate' => [0 => (string)$vatRate],
			'vatValue' => [0 => (string)$vatValue],
		];

		if($id !== NULL) {
			$input['id'] = [0 => $id];
		}

		// prepareOperations() lit une partie du formulaire par POST()
		$_POST = $input;

		$cOperation = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, 'update', \bank\CashflowLib::getById($eCashflow['id']));

		$_POST = [];

		$this->assertEquals($vatRate > 0.0 ? 3 : 2, $cOperation->count(), 'le groupe enregistré porte une écriture, sa TVA s\'il y en a, et sa contrepartie de banque');

		WithoutProofLib::synchronizeTrace($cOperation->first()['hash'], $treatment, $hadTrace);

		return $cOperation->first()['hash'];

	}

}
?>
