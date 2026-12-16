<?php
namespace cash;

/**
 * Une ligne de caisse déjà en comptabilité, rapprochée ensuite d'une opération bancaire : ses écritures
 * deviennent celles de l'opération, qui passe attribuée, comme lorsque le rapprochement précède l'import
 * (`preaccounting\ImportLib::importCash()`).
 *
 * Signalé le 10/11/2026 sur une structure : quatre versements d'espèces, comptabilisés au 512 et au
 * 531, rapprochés de leur opération bancaire par « Importer dans un cahier de caisse ». L'opération
 * restait sans écriture, et son menu ne proposait plus rien.
 *
 * Aucun cas ne parcourt les quatre régimes : le lien ne lit que la pièce de la ligne, jamais le mode de
 * l'exercice ni la TVA.
 *
 * Lancement : dev/test package=cash file=ReconcileAccounted
 */
class ReconcileAccountedTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testAnAccountedLineGivesItsOperationsToTheCashflow(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$eCash = $this->createDeposit($eRegister, 30.0);

		$hash = $this->account($eCash);

		$eCashflow = $this->createCashflow(\bank\Cashflow::CREDIT, 30.0, 'Versement d\'espèces');

		SuggestionLib::associateExisting(CashLib::getById($eCash['id']), \bank\CashflowLib::getById($eCashflow['id']));

		$this->assertEquals(\bank\Cashflow::ALLOCATED, \bank\CashflowLib::getById($eCashflow['id'])['status'], 'l\'opération bancaire est attribuée');
		$this->assertEquals(
			\journal\Operation::model()->whereHash($hash)->getColumn('id'),
			\journal\OperationCashflow::model()->whereCashflow($eCashflow)->whereHash($hash)->getColumn('operation')->getIds(),
			'et porte les écritures de la ligne'
		);

	}

	/** Le contrôle du cas précédent : une ligne qui n'est pas encore en comptabilité laisse l'opération en attente de son import. */
	public function testALineNotYetAccountedLeavesTheCashflowWaiting(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$eCash = $this->createDeposit($eRegister, 30.0);

		$eCashflow = $this->createCashflow(\bank\Cashflow::CREDIT, 30.0, 'Versement d\'espèces');

		SuggestionLib::associateExisting(CashLib::getById($eCash['id']), \bank\CashflowLib::getById($eCashflow['id']));

		$this->assertEquals(\bank\Cashflow::WAITING, \bank\CashflowLib::getById($eCashflow['id'])['status'], 'l\'opération attend l\'import de la ligne');
		$this->assertEquals(0, \journal\OperationLib::countByCashflow($eCashflow), 'sans écriture');

	}

	/** Un versement à la banque, validé comme ceux du signalement. */
	private function createDeposit(Register $eRegister, float $amount): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => CashUi::getFirstDate(),
			'type' => Cash::DEBIT,
			'source' => Cash::BANK_MANUAL,
			'description' => 'Versement du décor',
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]);

		CashLib::create($eCash); // Sans build() : le décor veut une ligne précise, que le formulaire n'a pas à juger ici.

		CashLib::validateUntilDate($eCash['register'], $eCash['date']);

		return CashLib::getById($eCash['id']);

	}

	/**
	 * La pièce que l'import des cahiers écrit pour un versement, 512 au débit et 531 au crédit, et le
	 * hash que la ligne en garde.
	 */
	private function account(Cash $eCash): string {

		// La pièce se date du jour, dans l'exercice ouvert : le lien à l'opération bancaire ne lit pas sa date
		$eFinancialYear = \financialYear\FinancialYearLib::getByDate(\Clock::date());

		$this->assertTrue($eFinancialYear->notEmpty(), 'le décor porte un exercice à la date du jour');

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);

		foreach([['512', \journal\Operation::DEBIT], ['531', \journal\Operation::CREDIT]] as [$accountNumber, $type]) {

			\journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'date' => \Clock::date(),
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'description' => 'Versement du décor',
				'type' => $type,
				'amount' => $eCash['amountIncludingVat'],
			]);

		}

		Cash::model()->update($eCash, ['accountingHash' => $hash]); // Sans CashLib : la ligne reçoit le hash que l'import lui pose, sans rien d'autre de l'import, que ce test n'éprouve pas.

		return $hash;

	}

}
?>
