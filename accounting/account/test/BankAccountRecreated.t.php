<?php
namespace account;

/**
 * Les numéros des banques que le plan générique ne porte pas, recréés quand un plan repart du générique
 * (`bank\BankAccountLib::getAccountsRecreated()`) : à l'ouverture d'un exercice sur un autre plan que son
 * précédent (`AccountLib::duplicateForFinancialYear()`), et au changement de plan d'un exercice
 * (`AccountLib::replacePlan()`).
 *
 * Le 5121 n'existe qu'au plan général. Une banque qui le cite perdait son compte au passage au plan agricole,
 * et chaque opération bancaire enregistrée levait ensuite dans `OperationLib::createBankOperationFromCashflow()`
 * (signalé le 2026-11-09 sur une structure).
 *
 * Décor : F1, exercices 2026 et 2027 ouverts au plan agricole.
 *
 * Lancement : dev/test package=account file=BankAccountRecreated
 */
class BankAccountRecreatedTest extends \bank\BankFixtureTest {

	const CLASS_BANK = '5121';

	/**
	 * Un compte porte son auteur, que `SPECIAL(user)` ne peuple qu'avec un utilisateur connecté : la recopie
	 * se joue dans le produit à l'ouverture d'un exercice, par un membre de la structure.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->setAdminOnline();

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	public function testAFinancialYearOpenedFromTheGenericPlanKeepsTheBankNumber(): void {

		$eBankAccount = $this->createBankAccountOn(self::CLASS_BANK);

		$eFinancialYear2026 = $this->financialYearByYear('2026');
		$eFinancialYear2027 = $this->financialYearByYear('2027');

		// Sans `build()` : le plan d'un exercice se choisit à son ouverture, et seul compte ici que celui de
		// 2026 diffère de celui de 2027, pour que 2027 reparte du générique agricole
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear2026['id'])
			->update(['plan' => \financialYear\FinancialYear::GENERAL]);

		// Écrit hors du Lib : la recopie ne se joue que sur un exercice sans compte, état que seul l'effacement
		// du plan pose, et le cas ne regarde que ce qu'elle écrit
		Account::model()
			->whereFinancialYear($eFinancialYear2027)
			->delete();

		AccountLib::duplicateForFinancialYear(\financialYear\FinancialYearLib::getById($eFinancialYear2027['id']));

		$this->assertBankAccountRecreated($eFinancialYear2027, $eBankAccount, 'ouverture depuis le générique');

	}

	public function testAPlanChangeKeepsTheBankNumber(): void {

		$eBankAccount = $this->createBankAccountOn(self::CLASS_BANK);

		$eFinancialYear2027 = $this->financialYearByYear('2027');

		$this->replacePlan($eFinancialYear2027, \financialYear\FinancialYear::GENERAL);

		$eAccountGeneral = $this->getAccount($eFinancialYear2027, self::CLASS_BANK);

		$this->assertTrue($eAccountGeneral->notEmpty() and $eAccountGeneral['custom'] === FALSE, 'au plan général, le 5121 est celui du générique');

		$this->replacePlan($eFinancialYear2027, \financialYear\FinancialYear::AGRICULTURAL);

		$this->assertBankAccountRecreated($eFinancialYear2027, $eBankAccount, 'passage du plan général au plan agricole');

	}

	public function testANumberThatThePlanCarriesIsNotRecreated(): void {

		$this->createBankAccountOn(\account\AccountSetting::BANK_ACCOUNT_CLASS);

		$eFinancialYear2027 = $this->financialYearByYear('2027');

		$this->replacePlan($eFinancialYear2027, \financialYear\FinancialYear::AGRICULTURAL);

		$eAccount = $this->getAccount($eFinancialYear2027, \account\AccountSetting::BANK_ACCOUNT_CLASS);

		$this->assertEquals(['Banques', FALSE], [$eAccount['description'], $eAccount['custom']], 'le 512 reste celui du générique');
		$this->assertEquals(1, Account::model()->whereFinancialYear($eFinancialYear2027)->whereClass(\account\AccountSetting::BANK_ACCOUNT_CLASS)->count(), 'une seule fois');

	}

	private function assertBankAccountRecreated(\financialYear\FinancialYear $eFinancialYear, \bank\BankAccount $eBankAccount, string $label): void {

		$eAccount = $this->getAccount($eFinancialYear, self::CLASS_BANK);

		if($this->assertTrue($eAccount->notEmpty(), $label.' : le 5121 cité par la banque est dans le plan') === FALSE) {
			return;
		}

		$this->assertEquals(
			['Banques '.$eBankAccount['description'], TRUE, TRUE],
			[$eAccount['description'], $eAccount['custom'], $eAccount['visible']],
			$label.' : personnalisé, visible, et nommé d\'après sa banque'
		);

	}

	private function createBankAccountOn(string $accountNumber): \bank\BankAccount {

		$eBankAccount = new \bank\BankAccount([
			'description' => 'Banque du décor '.uniqid(),
			'accountNumber' => $accountNumber,
		]);

		// Sans `build()` : le formulaire refuse un numéro absent du plan de l'exercice, et le cas éprouve un numéro
		// que le plan agricole ne porte pas, posé quand la structure tenait le plan général
		\bank\BankAccountLib::create($eBankAccount);

		return $eBankAccount;

	}

	private function replacePlan(\financialYear\FinancialYear $eFinancialYear, string $plan): void {

		// Sans `build()` : `FinancialYearLib::update()` ne change le plan que d'un exercice sans écriture, et le cas
		// ne regarde que le plan reconstruit
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['plan' => $plan]);

		AccountLib::replacePlan(\financialYear\FinancialYearLib::getById($eFinancialYear['id']));

	}

	private function getAccount(\financialYear\FinancialYear $eFinancialYear, string $class): Account {

		return Account::model()
			->select(['description', 'custom', 'visible'])
			->whereFinancialYear($eFinancialYear)
			->whereClass($class)
			->get();

	}

}
?>
