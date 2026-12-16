<?php
namespace proof;

/**
 * L'avoir payé de sa poche saisi depuis le justificatif (revue des justificatifs, avoir Heliogreen) :
 * - le sens vient du signe du montant : la charge d'un avoir passe au crédit, sa contrepartie au débit,
 *   à l'inverse d'une facture ;
 * - à l'engagement, « Pas encore remboursé » vient en tête et se coche d'office, au 401 du tiers lu ;
 * - en trésorerie, aucun 401 : l'avoir propose les mêmes comptes qu'une facture ;
 * - une ligne de charge sans compte est refusée sur sa ligne par `build()`, comme pour une facture :
 *   aucun compte n'est deviné.
 *
 * Les deux tenues se parcourent ensemble : la saisie depuis un justificatif n'existe pas au livre des
 * recettes (`WritingLib::isWritable()`).
 *
 * Lancement : dev/test package=proof file=WritingCreditNote
 */
class WritingCreditNoteTest extends ProofFixtureTest {

	const ACCOUNT_CHARGE = '606';
	const SUPPLIER = \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS;

	const AMOUNT = 144.66;

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	public function testTheSignGivesTheDirection(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->createThirdPartyByName('Fournisseur de l\'avoir');

		foreach([\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH] as $accountingType) {

			$this->setAccountingType($accountingType);

			$payers = [];

			foreach([[self::AMOUNT, \journal\Operation::DEBIT], [-self::AMOUNT, \journal\Operation::CREDIT]] as [$amount, $type]) {

				$case = $accountingType.', '.(($amount > 0) ? 'facture' : 'avoir');

				$proofWriting = $this->prepareJournal($this->createReadProof($amount, $eThirdParty));
				$eOperationPayer = $proofWriting['cOperation']->first();

				$this->assertEquals($amount < 0, $proofWriting['credit'], $case.', l\'avoir se repère au signe');
				$this->assertEquals([$type], array_values(array_unique($proofWriting['cOperationCharge']->getColumn('type'))), $case.', sens de la charge');
				$this->assertTrue($eOperationPayer['type'] !== $type, $case.', la contrepartie en sens inverse');
				$this->assertEquals(self::AMOUNT, $eOperationPayer['amount'], $case.', pour le TTC sans signe');

				$payers[] = array_map('strval', $proofWriting['cAccountPayer']->getKeys());

				if($accountingType === \financialYear\FinancialYear::ACCRUAL) {
					$this->assertEquals(self::SUPPLIER, $proofWriting['payer'], $case.', « Pas encore remboursé » coché d\'office');
					$this->assertEquals($eThirdParty['id'], $eOperationPayer['thirdParty']['id'], $case.', au tiers lu');
				} else {
					$this->assertFalse(in_array(self::SUPPLIER, $payers[count($payers) - 1], TRUE), $case.', aucun 401');
				}

			}

			$this->assertEquals($payers[0], $payers[1], $accountingType.', l\'avoir propose les comptes de la facture');

		}

	}

	public function testAnAccrualCreditNoteIsWritten(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

		$eThirdParty = $this->createThirdPartyByName('Fournisseur de l\'avoir écrit');
		$eProof = $this->createReadProof(-self::AMOUNT, $eThirdParty);

		$action = $this->runPage('doCreate', 'POST', $this->getCreateInput($eProof, self::ACCOUNT_CHARGE, $eThirdParty));

		$this->assertTrue($action instanceof \RedirectAction, 'l\'avoir s\'enregistre');

		$hash = Operation::model()
			->select(['hash'])
			->whereProof($eProof)
			->get()['hash'];

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'type', 'thirdParty'])
			->whereHash($hash)
			->getCollection();

		$eOperationCharge = $cOperation->find(fn($eOperation) => $eOperation['accountLabel'] === \account\AccountLabelLib::pad(self::ACCOUNT_CHARGE))->first();
		$eOperationSupplier = $cOperation->find(fn($eOperation) => $eOperation['accountLabel'] === $eThirdParty->getSupplierAccountLabel())->first();

		$this->assertEquals(\journal\Operation::CREDIT, $eOperationCharge['type'], 'la charge au crédit');
		$this->assertEquals(\journal\Operation::DEBIT, $eOperationSupplier['type'], 'le fournisseur au débit');
		$this->assertEquals($eThirdParty['id'], $eOperationSupplier['thirdParty']['id'], 'à son tiers');

	}

	public function testAChargeWithoutAccountIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach([self::AMOUNT, -self::AMOUNT] as $amount) {

			$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

			$eThirdParty = $this->createThirdPartyByName('Fournisseur sans compte '.$amount);
			$eProof = $this->createReadProof($amount, $eThirdParty);
			$action = $this->runPage('doCreate', 'POST', $this->getCreateInput($eProof, '', $eThirdParty));

			$this->assertTrue($action instanceof \FailAction, ($amount > 0 ? 'une facture' : 'un avoir').' sans compte de charge est refusé');
			// Le refus part de `OperationLib::checkAccountNumbers()`, avant la transaction de la page
			$this->assertEquals([['Operation::accountNumber.chosen', 'accountNumber[0]']], $this->getFails($action), 'sur le compte de la ligne de charge');

		}

	}

	private function requireDecor(): bool {

		return (
			$this->requireAccount(self::ACCOUNT_CHARGE) and
			$this->requireAccount(self::SUPPLIER) and
			$this->assertFalse($this->getFinancialYear()->isCashReceipts(), 'l\'exercice du décor n\'est pas au livre des recettes')
		);

	}

	private function prepareJournal(Proof $eProof): array {
		return WritingLib::prepareJournal($this->getStructureFull(), WritingLib::getProof($eProof['id']), $this->getFinancialYear());
	}

	/**
	 * Un ticket de 144,66 € TTC à 20 %, facture ou avoir selon le signe, tel que la lecture le laisse,
	 * posé par `ProofLib::update()` comme `ReadLib::write()` écrit ce qu'elle a relevé.
	 */
	private function createReadProof(float $amount, \thirdParty\ThirdParty $eThirdParty): Proof {

		$sign = ($amount < 0) ? -1 : 1;

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['date'] = $this->getFinancialYear()['startDate'];
		$eProof['nature'] = ($sign < 0) ? Proof::CREDIT_NOTE : Proof::INVOICE;
		$eProof['amount'] = $amount;
		$eProof['vatByRate'] = [['rate' => 20, 'base' => $sign * 120.55, 'amount' => $sign * 24.11]];
		$eProof['currency'] = 'EUR';
		$eProof['thirdParty'] = $eThirdParty;

		ProofLib::update($eProof, ['reading', 'date', 'nature', 'amount', 'vatByRate', 'currency', 'thirdParty']);

		return $this->reload($eProof);

	}

	/** La grille telle que la saisie la poste, en sens inverse pour un avoir : la charge, puis le 401 du tiers. */
	private function getCreateInput(Proof $eProof, string $accountCharge, \thirdParty\ThirdParty $eThirdParty): array {

		$date = $this->getFinancialYear()['startDate'];
		[$typeCharge, $typePayer] = ($eProof['amount'] < 0) ? [\journal\Operation::CREDIT, \journal\Operation::DEBIT] : [\journal\Operation::DEBIT, \journal\Operation::CREDIT];

		return [
			'proof' => (string)$eProof['id'],
			'paidBy' => self::SUPPLIER,
			'financialYear' => (string)$this->getFinancialYear()['id'],
			'journalCode' => (string)$this->getJournalCode(-self::AMOUNT)['id'],
			'date' => [0 => $date, 1 => $date],
			'accountNumber' => [0 => $accountCharge, 1 => self::SUPPLIER],
			'accountLabel' => [0 => ($accountCharge === '') ? '' : \account\AccountLabelLib::pad($accountCharge), 1 => $eThirdParty->getSupplierAccountLabel()],
			'description' => [0 => 'Avoir du décor', 1 => 'Avoir du décor'],
			'document' => [0 => '', 1 => ''],
			'thirdParty' => [0 => '', 1 => (string)$eThirdParty['id']],
			'type' => [0 => $typeCharge, 1 => $typePayer],
			'amount' => [0 => (string)self::AMOUNT, 1 => (string)self::AMOUNT],
			'vatRate' => [0 => '0', 1 => '0'],
			'vatValue' => [0 => '0', 1 => '0'],
		];

	}

	/** @return array[] Chaque refus et le champ qui le porte. */
	private function getFails(\FailAction $action): array {

		$fw = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

		return array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get());

	}

}
?>
