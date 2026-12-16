<?php
namespace cash;

/**
 * Le compte du cahier de caisse ne peut pas servir de contrepartie à l'une de ses opérations.
 *
 * L'export écrit la ligne du cahier sur `Register.accountNumber` et la contrepartie sur
 * `Cash.accountNumber` (`preaccounting\FecCashLib::generateLines()`). Quand les deux comptes sont le même,
 * la pièce importée est déséquilibrée : trouvé en recette du lot 4 de l'engagement sur une structure,
 * une opération de 475,00 au 531 sur un cahier tenu au 531 donnait une seule ligne de 950,00 au crédit.
 * Mesuré en dev le 21/09/2026 : 8 opérations sur 7 structures, toutes de source « autre ».
 * Décision du 21/09/2026 : ne pas permettre ce choix.
 *
 * La comparaison porte sur le compte complété à huit chiffres, la forme sous laquelle il est écrit au
 * journal : 531 et 53100000 sont le même compte.
 *
 * Lancement : dev/test package=cash file=CounterpartAccount
 */
class CounterpartAccountTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	/** Un cahier à comptes, dont chaque cas réécrit le compte sur une copie. */
	private function getRegister(): Register {
		return $this->once('register', fn() => $this->createRegister(hasAccounts: TRUE));
	}

	/** Rejoue le POST du panneau de création sur un cahier tenu au compte donné, et rend les refus du numéro de compte. */
	private function getAccountFails(?string $registerAccountNumber, string $source, string $accountNumber): array {

		$eRegister = clone $this->getRegister();
		$eRegister['accountNumber'] = $registerAccountNumber;

		$eCash = new Cash([
			'register' => $eRegister,
			'source' => $source,
			'type' => Cash::DEBIT,
			'date' => \Clock::date(),
		]);

		CashLib::fill($eCash);

		$fw = new \FailWatch();

		$eCash->build(CashLib::getPropertiesCreate()($eCash), [
			'type' => Cash::DEBIT,
			'amountIncludingVat' => 475.00,
			'description' => 'Erreur de dépôt en banque',
			'accountNumber' => $accountNumber,
		]);

		// Les refus des autres champs ne comptent pas : le formulaire des montants dépend de la TVA de la structure
		return array_values(array_filter(array_column($fw->get(), 1), fn($fqn) => str_starts_with($fqn, 'Cash::accountNumber.')));

	}

	public function testRegisterAccountIsRefused(): void {

		foreach([Cash::OTHER, Cash::BANK_MANUAL, Cash::BUY_MANUAL, Cash::SELL_MANUAL] as $source) {

			$this->assertEquals(['Cash::accountNumber.register'], $this->getAccountFails('531', $source, '531'), $source.' : le 531 est refusé sur un cahier tenu au 531');

		}

	}

	public function testPaddedFormsAreTheSameAccount(): void {

		$this->assertEquals(['Cash::accountNumber.register'], $this->getAccountFails('531', Cash::OTHER, '53100000'), 'le 53100000 est le compte d\'un cahier tenu au 531');
		$this->assertEquals(['Cash::accountNumber.register'], $this->getAccountFails('53100000', Cash::OTHER, '531'), 'le 531 est le compte d\'un cahier tenu au 53100000');

	}

	public function testOtherAccountsAreAccepted(): void {

		$this->assertEquals([], $this->getAccountFails('531', Cash::OTHER, '658'), 'le 658 est accepté sur un cahier tenu au 531');
		$this->assertEquals([], $this->getAccountFails('531', Cash::BANK_MANUAL, '512'), 'le 512 est accepté en dépôt sur un cahier tenu au 531');
		$this->assertEquals([], $this->getAccountFails('5312', Cash::OTHER, '531'), 'le 531 n\'est pas le compte d\'un cahier tenu au 5312');

	}

	/** Un cahier sans compte n'a rien à comparer. */
	public function testRegisterWithoutAccountRefusesNothing(): void {

		$this->assertEquals([], $this->getAccountFails(NULL, Cash::OTHER, '531'), 'le 531 est accepté sur un cahier sans compte');

	}

	/**
	 * Le formulaire ne propose pas ce que la validation refuse : le champ passe le compte du cahier à la
	 * recherche de comptes (`classExclude`), qui l'écarte de ses deux listes.
	 */
	public function testFormDoesNotOfferRegisterAccount(): void {

		$eRegister = clone $this->getRegister();
		$eRegister['accountNumber'] = '531';

		$eCash = new Cash([
			'register' => $eRegister,
			'source' => Cash::OTHER,
			'type' => Cash::DEBIT,
			'date' => \Clock::date(),
		]);

		$body = (CashUi::p('accountNumber')->autocompleteBody)(new \util\FormUi(), $eCash);

		$this->assertEquals('531', $body['classExclude[0]'], 'le champ passe le compte du cahier à la recherche');

		$eFinancialYear = \financialYear\FinancialYearLib::getByDate(\Clock::date());

		$classes = \account\AccountLib::getAll(new \Search(['financialYear' => $eFinancialYear, 'status' => \account\Account::ACTIVE]), '531')->getColumn('class');
		$this->assertTrue(in_array('531', $classes, TRUE), 'sans exclusion, la recherche de « 531 » rend le 531, lu : '.implode(', ', $classes));

		$classes = \account\AccountLib::getAll(new \Search(['financialYear' => $eFinancialYear, 'status' => \account\Account::ACTIVE, 'classExclude' => ['531']]), '531')->getColumn('class');
		$this->assertTrue(in_array('531', $classes, TRUE) === FALSE, 'avec l\'exclusion, elle ne le rend plus, lu : '.implode(', ', $classes));

		$eRegister['accountNumber'] = NULL;

		$body = (CashUi::p('accountNumber')->autocompleteBody)(new \util\FormUi(), $eCash);

		$this->assertTrue(array_key_exists('classExclude[0]', $body) === FALSE, 'un cahier sans compte n\'exclut rien');

	}

	public function testRefusalHasAMessage(): void {

		$message = AlertUi::getError('Cash::accountNumber.register');

		if($message instanceof \Closure) {
			$message = $message(new Cash(), NULL);
		}

		$this->assertTrue(is_string($message) and $message !== '', 'le fail Cash::accountNumber.register a un message, lu : '.json_encode($message));

	}

}
?>
