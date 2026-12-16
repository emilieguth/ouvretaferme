<?php
namespace cash;

/**
 * Un dépôt ou un retrait bancaire du cahier se passe sur un compte de banque (512) ou de virements internes (58),
 * et sur aucun autre.
 *
 * Cas réel d'une structure, en septembre 2026 : ses versements SumUp sont partis de juillet à septembre sur
 * un compte SumUp Business, que la comptabilité ne tient pas, puis elle a viré ce compte vers sa banque en une
 * fois. Chaque versement s'écrit 58 / 53 au cahier, le virement reçu 512 / 58 à la banque, et le 58 se solde.
 * Le champ ne proposait que les 512, alors que la validation, elle, acceptait n'importe quel compte : le 58 ne se
 * choisissait pas, un 627 posté à la main passait.
 *
 * Lancement : dev/test package=cash file=BankTransferAccount
 */
class BankTransferAccountTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	/** Un cahier à comptes : c'est sur lui que la saisie d'un dépôt réclame un compte. */
	private function getRegister(): Register {
		return $this->once('register', fn() => $this->createRegister(hasAccounts: TRUE));
	}

	/** Rejoue le POST du panneau de création sur le cahier du décor, et rend les refus du numéro de compte. */
	private function getAccountFails(string $source, string $accountNumber): array {

		$eCash = new Cash([
			'register' => $this->getRegister(),
			'source' => $source,
			'type' => Cash::DEBIT,
			'date' => \Clock::date(),
		]);

		CashLib::fill($eCash);

		$fw = new \FailWatch();

		$eCash->build(CashLib::getPropertiesCreate()($eCash), [
			'type' => Cash::DEBIT,
			'amountIncludingVat' => 83.01,
			'description' => 'Versement SumUp',
			'accountNumber' => $accountNumber,
		]);

		// Les refus des autres champs ne comptent pas : le formulaire des montants dépend de la TVA de la structure
		return array_values(array_filter(array_column($fw->get(), 1), fn($fqn) => str_starts_with($fqn, 'Cash::accountNumber.')));

	}

	private function getRegisterFails(string $bankAccountNumber): array {

		$fw = new \FailWatch();

		new Register()->build(['hasAccounts', 'bankAccountNumber'], [
			'hasAccounts' => 1,
			'bankAccountNumber' => $bankAccountNumber,
		]);

		return array_values(array_filter(array_column($fw->get(), 1), fn($fqn) => str_starts_with($fqn, 'Register::bankAccountNumber.')));

	}

	public function testBankManualAcceptsBankAndTransfer(): void {

		$this->assertEquals([], $this->getAccountFails(Cash::BANK_MANUAL, '512'), 'un versement se passe au 512');
		$this->assertEquals([], $this->getAccountFails(Cash::BANK_MANUAL, '58'), 'un versement se passe au 58');

	}

	public function testBankManualRefusesOtherAccounts(): void {

		foreach(['627', '471', '5'] as $accountNumber) {
			$this->assertEquals(['Cash::accountNumber.bank'], $this->getAccountFails(Cash::BANK_MANUAL, $accountNumber), 'un versement refuse le '.$accountNumber);
		}

	}

	/** La règle ne vaut que pour la banque : une autre opération garde ses comptes. */
	public function testOtherSourcesAreUnchanged(): void {

		$this->assertEquals([], $this->getAccountFails(Cash::OTHER, '627'), 'une autre opération accepte le 627');
		$this->assertEquals([], $this->getAccountFails(Cash::OTHER, '58'), 'une autre opération accepte le 58');

	}

	/** Le formulaire propose ce que la validation accepte. */
	public function testFormOffersBankAndTransfer(): void {

		$eCash = new Cash([
			'register' => $this->getRegister(),
			'source' => Cash::BANK_MANUAL,
			'type' => Cash::DEBIT,
			'date' => \Clock::date(),
		]);

		$body = (CashUi::p('accountNumber')->autocompleteBody)(new \util\FormUi(), $eCash);

		$this->assertEquals('512', (string)$body['classPrefixes[0]'], 'le champ d\'un versement cherche dans les 512');
		$this->assertEquals('58', (string)$body['classPrefixes[1]'], 'et dans les 58');
		$this->assertTrue(array_key_exists('classPrefix', $body) === FALSE, 'sans plus se borner aux seuls 512');

		$body = (RegisterUi::p('bankAccountNumber')->autocompleteBody)();

		$this->assertEquals('512', (string)$body['classPrefixes[0]'], 'le compte par défaut du cahier se cherche dans les 512');
		$this->assertEquals('58', (string)$body['classPrefixes[1]'], 'et dans les 58');

		$eFinancialYear = \financialYear\FinancialYearLib::getByDate(\Clock::date());

		$classes = \account\AccountLib::getAll(new \Search(['financialYear' => $eFinancialYear, 'status' => \account\Account::ACTIVE, 'classPrefixes' => CashSetting::BANK_CLASSES]), '58')->getColumn('class');
		$this->assertTrue(in_array('58', $classes, TRUE), 'la recherche de « 58 » rend le 58, lu : '.implode(', ', $classes));

	}

	public function testRegisterDefaultAcceptsTransfer(): void {

		$this->assertEquals([], $this->getRegisterFails('512'), 'le compte par défaut du cahier peut être le 512');
		$this->assertEquals([], $this->getRegisterFails('58'), 'ou le 58');
		$this->assertEquals(['Register::bankAccountNumber.accounts'], $this->getRegisterFails('627'), 'et rien d\'autre');

	}

	public function testRefusalsHaveAMessage(): void {

		foreach(['Cash::accountNumber.bank', 'Register::bankAccountNumber.accounts'] as $fqn) {

			$message = AlertUi::getError($fqn);

			$this->assertTrue(is_string($message) and $message !== '', 'le fail '.$fqn.' a un message, lu : '.json_encode($message));
			$this->assertTrue(str_contains($message, '58'), 'qui nomme le 58, lu : '.$message);

		}

	}

}
?>
