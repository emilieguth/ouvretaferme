<?php
namespace journal;

/**
 * Le groupe qu'un cahier de caisse actif a importé se corrige comme celui d'une opération bancaire
 * (`Operation::cashflow.unbalanced`) : montants, sens, comptes, TVA et nombre de lignes changent librement,
 * le total reste le montant de l'opération de caisse, sens compris (`Operation::cash.unbalanced`).
 *
 * Défaut relevé le 2026-12-16 : la vente d'un cahier passée de 15,85 € à 20 €, la ligne de caisse avec elle, était
 * acceptée, et le compte du cahier s'écartait du cahier sans que le cahier bouge.
 *
 * Le groupe importé est posé sans l'import : ses lignes par le Lib, l'opération de caisse par le modèle, seul l'import
 * posant `accountingHash`. La modification passe par le chemin du formulaire (`OperationLib::prepareOperations()`).
 *
 * Lancement : dev/test package=journal file=CashOperationTotal
 */
class CashOperationTotalTest extends \bank\BankFixtureTest {

	const AMOUNT = 15.85;

	/** Une vente au plan agricole, que la saisie refuse sur 701 seul (`Operation::accountNumber.breakdown`). */
	const ACCOUNT_SALE = '7011';

	public function setUp(): void {

		parent::setUp();

		// Le compte d'un cahier se crée au plan au nom de qui crée le cahier
		$this->setAdminOnline();

	}

	public function testEachRegimeKeepsTheTotalOfTheCashOperation(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

			$this->setRegime($accountingMode, $hasVat);

			if($this->requireAccount(self::ACCOUNT_SALE) === FALSE) {
				return;
			}

			$withVat = ($hasVat and $accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$accountNumber = \cash\RegisterLib::getAccountNumberFree('531', new \cash\Register());
			$eRegister = $this->createRegisterOn($accountNumber);

			// Accepté : le libellé
			[$eOperationSale, $eOperationRegister] = $this->createImported($eRegister, $withVat);

			$input = $this->buildInput($eOperationSale, $eOperationRegister, $withVat);
			$input['description'] = [0 => 'TEST libellé corrigé', 1 => 'TEST libellé corrigé'];

			$this->assertEquals(NULL, $this->update($input), $regime.'un libellé changé passe');
			$this->assertEquals('TEST libellé corrigé', OperationLib::getById($eOperationSale['id'])['description'], $regime.'et s\'écrit');

			// Accepté : la vente scindée en deux lignes au même total
			[$eOperationSale, $eOperationRegister] = $this->createImported($eRegister, $withVat);

			$input = $this->buildInput($eOperationSale, $eOperationRegister, $withVat);
			$input = $this->addLine($input, 5.00);
			$input['amount'][0] = round($input['amount'][0] - 5.00, 2);

			$this->assertEquals(NULL, $this->update($input), $regime.'une vente scindée en deux lignes au même total passe');
			$this->assertEquals($withVat ? 4 : 3, OperationLib::getByHash($eOperationSale['hash'])->count(), $regime.'le groupe porte la ligne ajoutée');

			// Accepté : la TVA changée au même total
			if($withVat) {

				[$eOperationSale, $eOperationRegister] = $this->createImported($eRegister, $withVat);

				$input = $this->buildInput($eOperationSale, $eOperationRegister, $withVat);
				$input['amount'][0] = 14.85;
				$input['vatValue'][0] = 1.00;

				$this->assertEquals(NULL, $this->update($input), $regime.'une TVA changée au même total passe');

			}

			// Refusé : le total, la vente et la caisse à 20 € en équilibre
			[$eOperationSale, $eOperationRegister] = $this->createImported($eRegister, $withVat);

			$input = $this->buildInput($eOperationSale, $eOperationRegister, $withVat);
			$input['amount'][0] = round($input['amount'][0] + 20.00 - self::AMOUNT, 2);
			$input['amount'][1] = 20.00;

			$this->assertEquals('Operation::cash.unbalanced', $this->update($input), $regime.'un total changé est refusé');

			// Refusé : le total au sens inverse, une vente contre une sortie de caisse. Inverser les lignes d'une vente
			// changerait aussi sa règle de TVA, que le livre des recettes refuse avant (`Operation::vatRule.cashReceipts`)
			[$eOperationSale, $eOperationRegister] = $this->createImported($eRegister, $withVat, cashType: \cash\Cash::DEBIT);

			$input = $this->buildInput($eOperationSale, $eOperationRegister, $withVat);

			$this->assertEquals('Operation::cash.unbalanced', $this->update($input), $regime.'un total au sens inverse de l\'opération de caisse est refusé');

			// Refusé : la ligne de caisse seule
			[$eOperationSale, $eOperationRegister] = $this->createImported($eRegister, $withVat);

			$input = $this->buildInput($eOperationSale, $eOperationRegister, $withVat);
			$input['amount'][1] = 20.00;

			$this->assertEquals('Operation::cash.unbalanced', $this->update($input), $regime.'la ligne de caisse seule changée est refusée');

			// Refusé : la vente seule, la caisse gardant son montant
			[$eOperationSale, $eOperationRegister] = $this->createImported($eRegister, $withVat);

			$input = $this->buildInput($eOperationSale, $eOperationRegister, $withVat);
			$input['amount'][0] = round($input['amount'][0] + 20.00 - self::AMOUNT, 2);

			$this->assertEquals('Operation::cash.unbalanced', $this->update($input), $regime.'la vente seule changée est refusée');

			// Refusé de même : l'écriture d'un second cahier du même compte
			$eRegisterSecond = $this->createRegisterOn($accountNumber);

			[$eOperationSale, $eOperationRegister] = $this->createImported($eRegisterSecond, $withVat);

			$input = $this->buildInput($eOperationSale, $eOperationRegister, $withVat);
			$input['amount'][0] = round($input['amount'][0] + 20.00 - self::AMOUNT, 2);
			$input['amount'][1] = 20.00;

			$this->assertEquals('Operation::cash.unbalanced', $this->update($input), $regime.'le total d\'une écriture du second cahier est refusé de même');

			[$eOperationSale, $eOperationRegister] = $this->createImported($eRegisterSecond, $withVat);

			$input = $this->buildInput($eOperationSale, $eOperationRegister, $withVat);
			$input['description'] = [0 => 'TEST second cahier', 1 => 'TEST second cahier'];

			$this->assertEquals(NULL, $this->update($input), $regime.'et son libellé se corrige');

			// Un virement entre deux cahiers de comptes différents, importé par celui qui reçoit : la ligne de l'autre
			// cahier est une contrepartie pour le total, mais la saisie sur son compte, qu'il n'a pas écrite, se refuse avant
			// (`Operation::accountLabel.register`), libellé compris
			$eRegisterOther = $this->createRegisterOn(\cash\RegisterLib::getAccountNumberFree('531', new \cash\Register()));

			[$eOperationIn, $eOperationOut] = $this->createTransfer($eRegister, $eRegisterOther);

			$input = $this->buildInput($eOperationOut, $eOperationIn, FALSE);
			$input['description'] = [0 => 'TEST virement', 1 => 'TEST virement'];

			$this->assertEquals('Operation::accountLabel.register', $this->update($input), $regime.'un virement entre deux cahiers se refuse au compte de l\'autre cahier');

			[$eOperationIn, $eOperationOut] = $this->createTransfer($eRegister, $eRegisterOther);

			$input = $this->buildInput($eOperationOut, $eOperationIn, FALSE);
			$input['amount'] = [0 => 20.00, 1 => 20.00];

			$this->assertEquals('Operation::accountLabel.register', $this->update($input), $regime.'son total aussi');

			// Une écriture sans ligne de caisse se juge sur sa contrepartie
			[$eOperationSale, $eOperationRegister] = $this->createImported($eRegister, $withVat, withRegisterLine: FALSE);

			$input = $this->buildInput($eOperationSale, $eOperationRegister, $withVat);
			$input['description'] = [0 => 'TEST sans caisse'];

			$this->assertEquals(NULL, $this->update($input), $regime.'une écriture sans ligne de caisse garde son libellé modifiable');

			[$eOperationSale, $eOperationRegister] = $this->createImported($eRegister, $withVat, withRegisterLine: FALSE);

			$input = $this->buildInput($eOperationSale, $eOperationRegister, $withVat);
			$input['amount'][0] = round($input['amount'][0] + 20.00 - self::AMOUNT, 2);

			$this->assertEquals('Operation::cash.unbalanced', $this->update($input), $regime.'mais pas son total');

			// Une écriture qui regroupe plusieurs opérations de caisse se juge sur leur total
			[$eOperationSale, $eOperationRegister] = $this->createImported($eRegister, $withVat, [10.00, 5.85]);

			$input = $this->buildInput($eOperationSale, $eOperationRegister, $withVat);
			$input['description'] = [0 => 'TEST groupé', 1 => 'TEST groupé'];

			$this->assertEquals(NULL, $this->update($input), $regime.'une écriture de deux opérations de caisse passe à leur total');

			[$eOperationSale, $eOperationRegister] = $this->createImported($eRegister, $withVat, [10.00]);

			$input = $this->buildInput($eOperationSale, $eOperationRegister, $withVat);

			$this->assertEquals('Operation::cash.unbalanced', $this->update($input), $regime.'et non au montant d\'une seule');

		});

	}

	public function testEachRegimeLeavesOtherEntriesAlone(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

			$this->setRegime($accountingMode, $hasVat);

			if($this->requireAccount(self::ACCOUNT_SALE) === FALSE) {
				return;
			}

			// Une écriture saisie, qu'aucun cahier n'a importée
			$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), $this->buildEntry(), 'create');
			$eOperationSale = $cOperation->find(fn(Operation $e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], self::ACCOUNT_SALE), limit: 1);
			$eOperationBank = $cOperation->find(fn(Operation $e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS), limit: 1);

			$input = $this->buildInput($eOperationSale, $eOperationBank, FALSE);
			$input['amount'] = [0 => 20.00, 1 => 20.00];

			$this->assertEquals(NULL, $this->update($input), $regime.'le total d\'une écriture non importée se change');

			// L'écriture d'un cahier désactivé
			$eRegisterInactive = $this->createRegisterOn(\cash\RegisterLib::getAccountNumberFree('531', new \cash\Register()), \cash\Register::INACTIVE);

			[$eOperationSale, $eOperationRegister] = $this->createImported($eRegisterInactive, FALSE);

			$input = $this->buildInput($eOperationSale, $eOperationRegister, FALSE);
			$input['amount'] = [0 => 20.00, 1 => 20.00];

			$this->assertEquals(NULL, $this->update($input), $regime.'un cahier désactivé ne tient plus le total de ses écritures');

			// Une écriture liée à une opération bancaire, qu'un cahier a aussi importée : le refus bancaire la juge
			$eCashflow = $this->createAllocatedCashflow(self::AMOUNT, self::ACCOUNT_SALE, 'Vente du décor bancaire');
			$hash = $this->getAllocationHash($eCashflow);

			$this->insertCash($this->createRegisterOn(\cash\RegisterLib::getAccountNumberFree('531', new \cash\Register())), self::AMOUNT, $hash);

			[$eOperationLine] = $this->splitAllocation(OperationLib::getByHash($hash));

			$input = $this->buildBankInput($eCashflow, $eOperationLine, 'TEST bancaire corrigé');

			$this->assertEquals(NULL, $this->update($input, $eCashflow), $regime.'le libellé d\'une écriture bancaire se corrige');

			$input['amount'][0] = 20.00;

			$this->assertEquals('Operation::cashflow.unbalanced', $this->update($input, $eCashflow), $regime.'son total est refusé par le refus bancaire');

		});

	}

	/**
	 * Le régime de l'exercice du décor et l'assujettissement. Sans `build()` : l'écran de l'exercice refuse de changer
	 * la tenue d'un exercice qui porte des écritures, et l'assujettissement se choisit dans la configuration.
	 */
	private function setRegime(string $accountingMode, bool $hasVat): void {

		\financialYear\FinancialYear::model()->update($this->getFinancialYear(), [
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			},
		]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getById($this->getFinancialYear()['id']);
		\structure\Structure::getConnected()['eFinancialYear'] = $this->eStructure['eFinancialYear'];

	}

	/** Sans `build()`, qui refuserait un compte déjà tenu : c'est l'état que laissent les cahiers d'avant la règle. */
	private function createRegisterOn(string $accountNumber, string $status = \cash\Register::ACTIVE): \cash\Register {

		$eRegister = new \cash\Register([
			'paymentMethod' => $this->getMethod(),
			'hasAccounts' => TRUE,
			'accountNumber' => $accountNumber,
			'bankAccountNumber' => self::ACCOUNT_REGISTER_BANK,
			'status' => $status,
		]);

		\cash\RegisterLib::create($eRegister);

		return \cash\RegisterLib::getById($eRegister['id']);

	}

	/** Une opération de caisse importée, insérée sans le Lib : seul l'import pose `accountingHash`. */
	private function insertCash(\cash\Register $eRegister, float $amount, string $hash, string $type = \cash\Cash::CREDIT): void {

		$eCash = new \cash\Cash([
			'register' => $eRegister,
			'date' => \Clock::date(),
			'type' => $type,
			'source' => \cash\Cash::OTHER,
			'amountIncludingVat' => $amount,
			'status' => \cash\Cash::VALID,
			'accountingHash' => $hash,
		]);

		\cash\Cash::model()->insert($eCash);

	}

	/**
	 * Le groupe qu'un import de vente écrit : la vente, sa TVA, la caisse au débit sur le compte du cahier, que l'import
	 * prend au plan (`preaccounting\ImportLib::createOperations()`). Les opérations de caisse importées
	 * sous son hash, une par montant, totalisent la vente quand `$cashes` est vide. Sans ligne de caisse, le groupe est celui
	 * d'une vente importée au livre des recettes, qui n'écrit pas de trésorerie (`preaccounting\FecLib`).
	 *
	 * @return array{0: Operation, 1: Operation} La vente et la ligne de caisse, vide sans elle
	 */
	private function createImported(\cash\Register $eRegister, bool $withVat, array $cashes = [], string $cashType = \cash\Cash::CREDIT, bool $withRegisterLine = TRUE): array {

		$hash = OperationLib::generateHash(JournalSetting::HASH_LETTER_IMPORT_SELLING);
		$vat = $withVat ? 0.83 : 0.0;

		$eOperationSale = $this->insertOperation($hash, self::ACCOUNT_SALE, \account\AccountLabelLib::pad(self::ACCOUNT_SALE), Operation::CREDIT, round(self::AMOUNT - $vat, 2), $withVat ? self::VAT_RATE : 0.0);

		if($withVat) {
			$this->insertOperation($hash, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, \account\AccountLabelLib::pad(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), Operation::CREDIT, $vat, 0.0, $eOperationSale);
		}

		$eOperationRegister = $withRegisterLine ?
			$this->insertOperation($hash, $eRegister['accountNumber'], \account\AccountLabelLib::pad($eRegister['accountNumber']), Operation::DEBIT, self::AMOUNT, 0.0) :
			new Operation();

		foreach(($cashes === []) ? [self::AMOUNT] : $cashes as $amount) {
			$this->insertCash($eRegister, $amount, $hash, $cashType);
		}

		return [OperationLib::getById($eOperationSale['id']), $withRegisterLine ? OperationLib::getById($eOperationRegister['id']) : new Operation()];

	}

	/**
	 * Un virement de `$eRegisterOut` vers `$eRegister`, importé par `$eRegister` seul : l'entrée au débit de son compte,
	 * la sortie au crédit du compte de l'autre cahier.
	 *
	 * @return array{0: Operation, 1: Operation} La ligne du cahier qui importe, puis celle de l'autre
	 */
	private function createTransfer(\cash\Register $eRegister, \cash\Register $eRegisterOut): array {

		$hash = OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE);

		$eOperationIn = $this->insertOperation($hash, $eRegister['accountNumber'], \account\AccountLabelLib::pad($eRegister['accountNumber']), Operation::DEBIT, self::AMOUNT, 0.0);
		$eOperationOut = $this->insertOperation($hash, $eRegisterOut['accountNumber'], \account\AccountLabelLib::pad($eRegisterOut['accountNumber']), Operation::CREDIT, self::AMOUNT, 0.0);

		$this->insertCash($eRegister, self::AMOUNT, $hash);

		return [OperationLib::getById($eOperationIn['id']), OperationLib::getById($eOperationOut['id'])];

	}

	/**
	 * Une ligne de l'import. Sans `build()` : un import écrit ses lignes sans formulaire (`preaccounting\ImportLib`), et
	 * la saisie refuserait la ligne de caisse que seul le cahier écrit.
	 */
	private function insertOperation(string $hash, string $accountNumber, string $accountLabel, string $type, float $amount, float $vatRate, Operation $eOperationParent = new Operation()): Operation {

		$eOperation = new Operation([
			'financialYear' => $this->getFinancialYear(),
			'journalCode' => $this->getJournalCode(self::AMOUNT),
			'accountNumber' => $accountNumber,
			'accountLabel' => $accountLabel,
			'date' => \Clock::date(),
			'paymentDate' => \Clock::date(),
			'paymentMethod' => $this->getMethod(),
			'description' => 'Vente du décor de caisse',
			'document' => NULL,
			'documentDate' => NULL,
			'amount' => $amount,
			'type' => $type,
			'vatRate' => $vatRate,
			'operation' => $eOperationParent,
			'hash' => $hash,
		]);

		OperationLib::create($eOperation);

		return $eOperation;

	}

	/** Le POST du formulaire de modification : la vente, sa TVA portée par elle, puis l'autre ligne. */
	private function buildInput(Operation $eOperationSale, Operation $eOperationOther, bool $withVat): array {

		$_POST = [
			'journalCode' => $eOperationSale['journalCode']['id'],
			'paymentMethod' => $this->getMethod()['id'],
		];

		$input = [
			'hash' => $eOperationSale['hash'],
			'financialYear' => $eOperationSale['financialYear']['id'],
			'paymentMethod' => $this->getMethod()['id'],
		];

		foreach(new \Collection([$eOperationSale, $eOperationOther])->find(fn(Operation $e) => $e->notEmpty()) as $index => $eOperation) {

			$input['id'][$index] = $eOperation['id'];
			$input['date'][$index] = $eOperation['date'];
			$input['accountNumber'][$index] = $eOperation['accountNumber'];
			$input['accountLabel'][$index] = $eOperation['accountLabel'];
			$input['description'][$index] = $eOperation['description'];
			$input['document'][$index] = '';
			$input['thirdParty'][$index] = '';
			$input['type'][$index] = $eOperation['type'];
			$input['amount'][$index] = (float)$eOperation['amount'];
			$input['vatRate'][$index] = ($index === 0 and $withVat) ? self::VAT_RATE : 0.0;
			$input['vatValue'][$index] = ($index === 0 and $withVat) ? 0.83 : 0.0;

		}

		return $input;

	}

	/** Une ligne de vente de plus, sans identifiant : celle que « Ajouter une autre écriture » pose. */
	private function addLine(array $input, float $amount): array {

		foreach(['date', 'accountNumber', 'accountLabel', 'description', 'document', 'thirdParty', 'type'] as $property) {
			$input[$property][2] = $input[$property][0];
		}

		$input['amount'][2] = $amount;
		$input['vatRate'][2] = 0.0;
		$input['vatValue'][2] = 0.0;

		return $input;

	}

	/** Une vente saisie au journal contre la banque, comme le formulaire la poste. */
	private function buildEntry(): array {

		$_POST = [
			'journalCode' => $this->getJournalCode(self::AMOUNT)['id'],
			'paymentMethod' => $this->getMethod()['id'],
		];

		$input = [
			'financialYear' => $this->getFinancialYear()['id'],
			'paymentMethod' => $this->getMethod()['id'],
		];

		foreach([
			[self::ACCOUNT_SALE, Operation::CREDIT],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, Operation::DEBIT],
		] as $index => [$accountNumber, $type]) {

			$input['date'][$index] = \Clock::date();
			$input['accountNumber'][$index] = $accountNumber;
			$input['accountLabel'][$index] = \account\AccountLabelLib::pad($accountNumber);
			$input['description'][$index] = 'TEST vente saisie';
			$input['document'][$index] = '';
			$input['thirdParty'][$index] = '';
			$input['type'][$index] = $type;
			$input['amount'][$index] = self::AMOUNT;
			$input['vatRate'][$index] = 0.0;
			$input['vatValue'][$index] = 0.0;

		}

		return $input;

	}

	/** Le POST du formulaire d'une opération bancaire, qui tait la contrepartie de banque. */
	private function buildBankInput(\bank\Cashflow $eCashflow, Operation $eOperationLine, string $description): array {

		$_POST = [
			'journalCode' => $eOperationLine['journalCode']['id'],
			'paymentMethod' => $this->getMethod()['id'],
		];

		return [
			'hash' => $eOperationLine['hash'],
			'financialYear' => $eOperationLine['financialYear']['id'],
			'cashflow' => $eCashflow['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'paymentDate' => $eOperationLine['paymentDate'] ?? $eOperationLine['date'],
			'id' => [0 => $eOperationLine['id']],
			'date' => [0 => $eOperationLine['date']],
			'accountNumber' => [0 => $eOperationLine['accountNumber']],
			'accountLabel' => [0 => $eOperationLine['accountLabel']],
			'description' => [0 => $description],
			'document' => [0 => ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => $eOperationLine['type']],
			'amount' => [0 => (float)$eOperationLine['amount']],
			'vatRate' => [0 => '0'],
			'vatValue' => [0 => '0'],
		];

	}

	/**
	 * La modification comme la page la joue (`operation:doUpdate`). La page annule les lignes déjà réécrites d'un groupe
	 * refusé avec sa transaction, que le test laisse ouverte : chaque cas pose donc son propre groupe. Rend le refus
	 * levé, ou NULL.
	 */
	private function update(array $input, \bank\Cashflow $eCashflow = new \bank\Cashflow()): ?string {

		$fw = new \FailWatch();

		try {
			OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, 'update', $eCashflow, manualFrom: $eCashflow->empty() ? CashReceiptsBookLib::FROM_JOURNAL : CashReceiptsBookLib::FROM_BANK);
		} catch(\FailAction) {
		}

		$_POST = [];

		foreach(['Operation::cash.unbalanced', 'Operation::cashflow.unbalanced'] as $refusal) {
			if($fw->has($refusal)) {
				return $refusal;
			}
		}

		return $fw->ko() ? ($fw->get()[0][1] ?? 'autre refus') : NULL;

	}

}
?>
