<?php
namespace account;

/**
 * Le compte 44585 « TVA déduite sur facture non réglée », au plan de tout exercice agricole ou général.
 *
 * Il porte, en trésorerie, la contrepartie de la TVA d'une facture de biens qu'une déclaration déduit avant son
 * règlement. Il est posé partout, quelle que soit la configuration, pour qu'une structure qui en change le trouve
 * déjà là (décidé le 2026-11-23).
 *
 * Ce que le test garantit :
 *  - le compte est sous le 4458, hors des préfixes que la déclaration lit et des sous-comptes déjà affectés ;
 *  - les plans génériques agricole et général le portent, et un exercice neuf le reçoit ;
 *  - un exercice existant qui ne l'a pas le reçoit par `MigrateLib::do324` ;
 *  - un 44585 créé à la main par la structure est gardé tel quel.
 *
 * Décor dans la transaction du harnais, annulée après chaque cas, et dans une année lointaine pour l'exercice neuf.
 *
 * Lancement : dev/test package=account file=VatUnpaidDeductedAccount
 */
class VatUnpaidDeductedAccountTest extends AccountingTest {

	const YEAR = 1943;

	public function testClassIsUnderToRegulateOnly(): void {

		$class = AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS;

		$this->assertTrue(str_starts_with($class, AccountSetting::VAT_TO_REGULATE_CLASS), $class.' est un sous-compte du 4458');

		$taken = [
			AccountSetting::VAT_DEPOSIT_CLASS,
			AccountSetting::VAT_REIMBURSE_CLASS,
			AccountSetting::VAT_CHARGES_TO_PAY_CLASS,
			AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS,
			AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS,
			AccountSetting::VAT_SELL_PENDING_CLASS,
			AccountSetting::VAT_BUY_PENDING_CLASS,
		];

		$this->assertFalse(in_array($class, $taken, TRUE), $class.' ne reprend pas un sous-compte déjà affecté');

		foreach([
			AccountSetting::VAT_BUY_CLASS_PREFIX,
			AccountSetting::VAT_SELL_CLASS_PREFIX,
			AccountSetting::VAT_TO_PAY_INTRACOM_CLASS,
			AccountSetting::VAT_ASSET_CLASS,
			AccountSetting::VAT_DEBIT_CLASS,
			AccountSetting::VAT_CREDIT_CLASS,
		] as $prefix) {
			$this->assertFalse(str_starts_with($class, $prefix), $class.' est hors du préfixe '.$prefix.' que la déclaration lit');
		}

	}

	public function testGenericPlansCarryTheAccount(): void {

		foreach([\company\Plan::AGRICULTURAL, \company\Plan::GENERAL] as $type) {

			$cGenericAccount = \company\GenericAccountLib::deferred($type);

			$this->assertTrue($cGenericAccount->offsetExists(AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS), 'plan '.$type.' : le 44585 existe (migration/2026-11-23-compte-tva-deduite-non-reglee.md le crée)');

		}

	}

	public function testNewFinancialYearCarriesTheAccount(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::initializeFirst($this->eStructure, [
			'startDate' => self::YEAR.'-01-01',
			'endDate' => self::YEAR.'-12-31',
			'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
			'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
			'accountingType' => \financialYear\FinancialYear::CASH,
			'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC,
		], origin: 'onboarding');

		$eAccount = $this->getAccount($eFinancialYear);

		$this->assertTrue($eAccount->notEmpty(), 'l\'exercice neuf reçoit le 44585 du plan générique');
		$this->assertEquals('TVA déduite sur facture non réglée', $eAccount['description'] ?? NULL, 'sous le libellé du plan générique');

	}

	public function testExistingFinancialYearReceivesTheAccount(): void {

		$eFinancialYear = $this->getFinancialYearWithAccount();

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice de la structure de référence dont le plan porte le 44585, posé par do324 à la connexion') === FALSE) {
			return;
		}

		// Hors AccountLib::delete() : le cas retire le compte que la migration doit reposer, la transaction de la méthode le rend
		Account::model()
			->whereFinancialYear($eFinancialYear)
			->whereClass(AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS)
			->delete();

		$this->assertTrue($this->getAccount($eFinancialYear)->empty(), 'le décor retire le compte');

		$this->migrate();

		$eAccount = $this->getAccount($eFinancialYear);

		$this->assertTrue($eAccount->notEmpty(), 'do324 repose le compte dans l\'exercice existant');
		$this->assertEquals('TVA déduite sur facture non réglée', $eAccount['description'] ?? NULL, 'sous son libellé');
		$this->assertFalse($eAccount['custom'] ?? NULL, 'comme un compte livré par le plan');

	}

	public function testManualAccountIsKept(): void {

		$eFinancialYear = $this->getFinancialYearWithAccount();

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice de la structure de référence dont le plan porte le 44585, posé par do324 à la connexion') === FALSE) {
			return;
		}

		// Hors AccountLib::update() : le cas imite un compte que la structure a créé elle-même, la transaction de la méthode le rend
		Account::model()
			->whereFinancialYear($eFinancialYear)
			->whereClass(AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS)
			->update(['description' => 'Ma TVA en attente', 'custom' => TRUE]);

		$this->migrate();

		$this->assertEquals(1, Account::model()->whereFinancialYear($eFinancialYear)->whereClass(AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS)->count(), 'un seul 44585 au plan');

		$eAccount = $this->getAccount($eFinancialYear);

		$this->assertEquals('Ma TVA en attente', $eAccount['description'] ?? NULL, 'le libellé de la structure reste');
		$this->assertTrue($eAccount['custom'] ?? NULL, 'le compte reste celui de la structure');

	}

	private function migrate(): void {

		\data\MigrateLib::do324($this->eStructure, \structure\Structure::model()->getDatabase(), \structure\StructureSetting::getDatabaseName($this->eStructure));

	}

	private function getFinancialYearWithAccount(): \financialYear\FinancialYear {

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {

			if($eFinancialYear['plan'] !== \financialYear\FinancialYear::ASSOCIATION and $this->getAccount($eFinancialYear)->notEmpty()) {
				return $eFinancialYear;
			}

		}

		return new \financialYear\FinancialYear();

	}

	private function getAccount(\financialYear\FinancialYear $eFinancialYear): Account {

		return Account::model()
			->select(['description', 'custom'])
			->whereFinancialYear($eFinancialYear)
			->whereClass(AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS)
			->get();

	}

}
?>
