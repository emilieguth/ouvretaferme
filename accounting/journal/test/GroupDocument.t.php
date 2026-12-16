<?php
namespace journal;

/**
 * La pièce comptable des lignes que le produit écrit lui-même dans un groupe : la contrepartie de
 * banque et la TVA.
 *
 * Signalé le 10/11/2026 : des écritures saisies depuis la banque, dont chaque ligne de la saisie
 * portait sa pièce, restaient sous le filtre « Sans pièce comptable ni justificatif », qui juge
 * chaque ligne : la contrepartie de banque n'en avait pas. La pièce posée en place sur une ligne,
 * depuis le panneau de l'écriture, n'allait que sur elle, et ni la TVA ni la banque, que le panneau
 * n'affiche pas, ne la recevaient.
 *
 * Lancement : dev/test package=journal file=GroupDocument
 */
class GroupDocumentTest extends \bank\BankFixtureTest {

	private const AMOUNT = -120.00;

	public function testBankLineTakesTheDocumentOfItsLine(): void {

		$cOperation = $this->allocate([['FA-1', 120.00]]);

		$this->assertEquals('FA-1', $this->getBankLine($cOperation)['document'], 'la contrepartie de banque porte la pièce de la ligne');

	}

	public function testBankLineTakesTheDocumentWhenALineHasNone(): void {

		$cOperation = $this->allocate([['FA-2', 100.00], ['', 20.00]]);

		$this->assertEquals('FA-2', $this->getBankLine($cOperation)['document'], 'la contrepartie de banque porte la pièce du groupe');

	}

	/**
	 * La pièce posée en place sur une ligne, depuis le panneau de l'écriture, qui n'affiche que la ligne
	 * choisie : elle comble les lignes du groupe qui n'en ont pas, et ne remplace jamais une pièce.
	 */
	public function testDocumentSetOnALineFillsTheGroup(): void {

		if(
			$this->requireAccount(self::ACCOUNT_SALARY) === FALSE or
			$this->requireAccount(\account\AccountSetting::BANK_ACCOUNT_CLASS) === FALSE
		) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$labelSalary = \account\AccountLabelLib::pad(self::ACCOUNT_SALARY);
		$labelBank = \account\AccountLabelLib::pad(\account\AccountSetting::BANK_ACCOUNT_CLASS);

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		$cOperationCreated = OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $eFinancialYear['id'],
			'date' => array_fill(0, 3, $eFinancialYear['startDate']),
			'accountNumber' => [0 => self::ACCOUNT_SALARY, 1 => self::ACCOUNT_SALARY, 2 => \account\AccountSetting::BANK_ACCOUNT_CLASS],
			'accountLabel' => [0 => $labelSalary, 1 => $labelSalary, 2 => $labelBank],
			'description' => array_fill(0, 3, 'Salaires du décor'),
			'document' => [0 => '', 1 => '', 2 => 'FA-3'],
			'thirdParty' => array_fill(0, 3, ''),
			'type' => [0 => Operation::DEBIT, 1 => Operation::DEBIT, 2 => Operation::CREDIT],
			'amount' => [0 => 100.00, 1 => 20.00, 2 => 120.00],
			'vatRate' => array_fill(0, 3, 0),
			'vatValue' => array_fill(0, 3, 0),
		]);

		$_POST = [];

		$cOperation = OperationLib::getByHash($cOperationCreated->first()['hash']);

		$eOperation = $cOperation->find(fn($e) => $e['amount'] === 100.00)->first();
		$eOperation['document'] = 'FA-4';

		OperationLib::update($eOperation, ['document']);

		$cOperation = OperationLib::getByHash($eOperation['hash']);

		$this->assertEquals('FA-4', $cOperation->find(fn($e) => $e['amount'] === 20.00)->first()['document'], 'l\'autre ligne sans pièce la reçoit');
		$this->assertEquals('FA-3', $this->getBankLine($cOperation)['document'], 'une pièce déjà posée ne change pas');

	}

	public function testDocumentSetOnALineFillsTheBankLine(): void {

		$cOperation = $this->allocate([['', 120.00]]);

		if($cOperation->empty()) {
			return;
		}

		$eOperation = $cOperation->find(fn($e) => $e['document'] === NULL and $e->is($this->getBankLine($cOperation)) === FALSE)->first();
		$eOperation['document'] = 'FA-5';

		OperationLib::update($eOperation, ['document']);

		$this->assertEquals('FA-5', $this->getBankLine(OperationLib::getByHash($eOperation['hash']))['document'], 'la contrepartie de banque la reçoit');

	}

	/**
	 * Un mouvement alloué par le formulaire du journal, une ligne de salaire par entrée de $lines,
	 * chacune avec sa pièce et son montant.
	 */
	private function allocate(array $lines): \Collection {

		if($this->requireAllocationDecor(self::AMOUNT) === FALSE) {
			return new \Collection();
		}

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, self::AMOUNT, 'Virement du décor bancaire');
		$eMethod = $this->getMethod();

		$_POST = [
			'journalCode' => $this->getJournalCode(self::AMOUNT)['id'],
			'paymentMethod' => $eMethod['id'],
		];

		$input = [
			'financialYear' => $this->getFinancialYear()['id'],
			'cashflow' => $eCashflow['id'],
			'paymentMethod' => $eMethod['id'],
			'paymentDate' => $eCashflow['date'],
		];

		foreach($lines as $index => [$document, $amount]) {
			$input['date'][$index] = $eCashflow['date'];
			$input['accountNumber'][$index] = self::ACCOUNT_SALARY;
			$input['accountLabel'][$index] = \account\AccountLabelLib::pad(self::ACCOUNT_SALARY);
			$input['description'][$index] = 'Salaire du décor bancaire';
			$input['document'][$index] = $document;
			$input['thirdParty'][$index] = '';
			$input['type'][$index] = Operation::DEBIT;
			$input['amount'][$index] = $amount;
			$input['vatRate'][$index] = '0';
			$input['vatValue'][$index] = '0';
		}

		$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, 'create', $eCashflow);

		$_POST = [];

		return OperationLib::getByHash($cOperation->first()['hash']);

	}

	private function getBankLine(\Collection $cOperation): Operation {

		return $cOperation->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS))->first();

	}

}
?>
