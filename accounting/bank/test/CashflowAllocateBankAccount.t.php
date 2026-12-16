<?php
namespace bank;

/**
 * Une écriture saisie depuis une seule opération bancaire ne prend pas le compte de sa banque : la contrepartie
 * que `prepareOperations()` pose le porte déjà, et l'écriture 512 contre 512 ne déplacerait rien. La saisie
 * groupée et le rattachement depuis le livre journal refusaient déjà ce compte (`CashflowAllocateGroup`) ; ce
 * chemin le laissait passer.
 *
 * Quand une autre banque active porte le même compte, l'utilisateur notait un virement entre ses banques : le
 * refus le dit et nomme le 58.
 *
 * Données : les autres banques de la structure hôte sont désactivées dans la transaction du test, pour que le
 * partage du compte ne dépende que de ce que chaque cas pose.
 *
 * Lancement : dev/test package=bank file=CashflowAllocateBankAccount
 */
class CashflowAllocateBankAccountTest extends BankFixtureTest {

	private const AMOUNT = -150.00;

	/** Un compte bancaire distinct du compte de la banque de l'opération, sous la même classe. */
	private const ACCOUNT_LABEL_OTHER_BANK = '51230000';

	public function setUp(): void {

		parent::setUp();

		// Sans build() : le cas isole les banques qu'il pose, la désactivation n'a rien à valider ici
		BankAccount::model()
			->whereStatus(BankAccount::ACTIVE)
			->update(['status' => BankAccount::INACTIVE]);

	}

	public function testLineOnTheBankAccountIsRefused(): void {

		if($this->requireAllocationDecor(self::AMOUNT) === FALSE) {
			return;
		}

		[$eCashflow, $fw, $cOperation] = $this->allocate(\account\AccountSetting::BANK_ACCOUNT_CLASS);

		$this->assertTrue($fw->has('Operation::attach.bankAccount'), 'une ligne sur le compte de la banque de l\'opération est refusée');
		$this->assertTrue($cOperation->empty(), 'aucune écriture n\'est rendue');
		$this->assertEquals(Cashflow::WAITING, CashflowLib::getById($eCashflow['id'])['status'], 'l\'opération bancaire reste à attribuer');

	}

	public function testLineOnABankAccountSharedWithAnotherBankNamesTheTransfer(): void {

		if($this->requireAllocationDecor(self::AMOUNT) === FALSE) {
			return;
		}

		BankFixtureTest::createBankAccount();

		[, $fw] = $this->allocate(\account\AccountSetting::BANK_ACCOUNT_CLASS);

		$this->assertTrue($fw->has('Operation::attach.bankAccountShared'), 'le compte partagé avec une autre banque est refusé en nommant le virement interne');
		$this->assertFalse($fw->has('Operation::attach.bankAccount'), 'un seul refus');

	}

	/** Le refus ne vise que le compte de la banque de l'opération : le 58 et un autre compte bancaire passent. */
	public function testTransferAccountsAreAccepted(): void {

		if(
			$this->requireAllocationDecor(self::AMOUNT) === FALSE or
			$this->requireAccount((string)\account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS) === FALSE
		) {
			return;
		}

		BankFixtureTest::createBankAccount();

		foreach([
			(string)\account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS => NULL,
			\account\AccountSetting::BANK_ACCOUNT_CLASS => self::ACCOUNT_LABEL_OTHER_BANK,
		] as $class => $accountLabel) {

			[$eCashflow, $fw, $cOperation] = $this->allocate((string)$class, $accountLabel);

			$label = 'une ligne au '.($accountLabel ?? $class);

			$this->assertTrue($fw->ok(), $label.' est acceptée');
			$this->assertEquals(2, $cOperation->count(), $label.' et sa contrepartie de banque');
			$this->assertEquals(Cashflow::ALLOCATED, CashflowLib::getById($eCashflow['id'])['status'], $label.' attribue l\'opération bancaire');

		}

	}

	/**
	 * Au livre, le 512 n'a aucune section : sur une banque qui a sa subdivision, une ligne en 512 ne compterait
	 * rien et doublerait la contrepartie. En comptabilité, le 512 reste le compte d'une autre banque possible, et
	 * passe comme avant.
	 */
	public function testBankClassOnSubdivisionIsRefusedInCashReceiptsOnly(): void {

		if($this->requireAllocationDecor(self::AMOUNT) === FALSE) {
			return;
		}

		$eBankAccount = new BankAccount([
			'description' => 'Compte du décor bancaire '.uniqid(),
			'accountNumber' => NULL,
			'status' => BankAccount::ACTIVE,
		]);

		// createdBy du compte que la banque reçoit au plan est un SPECIAL(user), lu sur l'utilisateur connecté
		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

		try {
			BankAccountLib::create($eBankAccount);
		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

		$this->assertTrue(str_starts_with($eBankAccount['accountNumber'], \account\AccountSetting::DEFAULT_BANK_ACCOUNT_LABEL), 'la banque du cas a sa subdivision de 5121');

		$this->once('bankAccount', fn() => $eBankAccount);

		[, $fw, $cOperation] = $this->allocate(\account\AccountSetting::BANK_ACCOUNT_CLASS);

		$this->assertTrue($fw->ok(), 'en comptabilité, une ligne en 512 sur une banque en subdivision est acceptée');
		$this->assertEquals(2, $cOperation->count(), 'en comptabilité, la ligne en 512 et sa contrepartie de banque');

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($this->getFinancialYear(), [
			'accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS,
			'accountingType' => \financialYear\FinancialYear::CASH,
		]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		[$eCashflow, $fw, $cOperation] = $this->allocate(\account\AccountSetting::BANK_ACCOUNT_CLASS);

		$this->assertTrue($fw->has('Operation::attach.bankAccount'), 'au livre, une ligne en 512 sur une banque en subdivision est refusée');
		$this->assertTrue($cOperation->empty(), 'au livre, aucune écriture n\'est rendue');
		$this->assertEquals(Cashflow::WAITING, CashflowLib::getById($eCashflow['id'])['status'], 'au livre, l\'opération bancaire reste à attribuer');

	}

	/**
	 * Une opération bancaire neuve, saisie d'une seule ligne par le chemin de `doAllocate`.
	 *
	 * @return array{Cashflow, \FailWatch, \Collection}
	 */
	private function allocate(string $class, ?string $accountLabel = NULL): array {

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, self::AMOUNT, 'Virement vers une autre banque');
		$eMethod = $this->getMethod();

		$_POST = [
			'journalCode' => $this->getJournalCode(self::AMOUNT)['id'],
			'paymentMethod' => $eMethod['id'],
		];

		$fw = new \FailWatch();

		$cOperation = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $this->getFinancialYear()['id'],
			'cashflow' => $eCashflow['id'],
			'paymentMethod' => $eMethod['id'],
			'paymentDate' => $eCashflow['date'],
			'date' => [0 => $eCashflow['date']],
			'accountNumber' => [0 => $class],
			'accountLabel' => [0 => $accountLabel ?? \account\AccountLabelLib::pad($class)],
			'description' => [0 => 'Virement vers une autre banque'],
			'document' => [0 => ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => \journal\Operation::DEBIT],
			'amount' => [0 => abs(self::AMOUNT)],
			'vatRate' => [0 => '0'],
			'vatValue' => [0 => '0'],
		], 'create', $eCashflow, manualFrom: \journal\CashReceiptsBookLib::FROM_BANK);

		$_POST = [];

		return [$eCashflow, $fw, $cOperation];

	}

}
