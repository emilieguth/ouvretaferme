<?php
namespace account;

/**
 * Un compte créé par la structure appartient à un exercice. La colonne `financialYear` est nullable, et un
 * formulaire de création ouvert sans exercice ne postait rien : `build()` laissait passer NULL, la ligne entrait
 * en base, puis `AccountLib::create()` levait sur le cache de l'exercice absent.
 *
 * Lancement : dev/test package=account file=AccountWithoutFinancialYear
 */
class AccountWithoutFinancialYearTest extends AccountingTest {

	public function testCreateWithoutFinancialYearIsRefused(): void {

		$fw = $this->buildCreate([]);

		$this->assertTrue($fw->has('Account::financialYear.check'), 'un compte sans exercice ne se crée pas');

	}

	public function testCreateWithUnknownFinancialYearIsRefused(): void {

		$fw = $this->buildCreate(['financialYear' => 999999999]);

		$this->assertTrue($fw->has('Account::financialYear.check'), 'un exercice qui n\'existe pas dans la structure est refusé');

	}

	public function testCreateWithFinancialYearIsAccepted(): void {

		$fw = $this->buildCreate(['financialYear' => $this->financialYearByYear('2026')['id']]);

		$this->assertFalse($fw->has('Account::financialYear.check'), 'un exercice de la structure est accepté');

	}

	private function buildCreate(array $input): \FailWatch {

		$fw = new \FailWatch();

		$eAccount = new Account();

		$eAccount->build(AccountLib::getPropertiesCreate()($eAccount), $input + [
			'class' => '70131',
			'description' => 'Compte de test sans exercice',
		], new \PropertyList('create'));

		return $fw;

	}

}
?>
