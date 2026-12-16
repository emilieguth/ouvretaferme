<?php
namespace bank;

/**
 * Chaque banque a son compte au grand livre (PCG, art. 1215-51) : un numéro déjà porté par une autre banque,
 * ou dont il est une subdivision, se refuse. Un numéro inchangé passe, pour que les banques qui partagent déjà
 * le leur se modifient encore, et 512 n'écarte pas ses subdivisions, pour qu'elles puissent en sortir.
 *
 * Lancement : dev/test package=bank file=BankAccountNumberTaken
 */
class BankAccountNumberTakenTest extends BankFixtureTest {

	public function testGenericNumberRefused(): void {

		// 5121 suit la même règle, mais le plan du décor ne porte que 512 : `exists` refuserait d'abord tout autre numéro
		foreach([\account\AccountSetting::BANK_ACCOUNT_CLASS] as $accountNumber) {

			$fw = new \FailWatch();

			new BankAccount()->build(['accountNumber'], ['accountNumber' => $accountNumber]);

			$this->assertTrue($fw->has('BankAccount::accountNumber.generic'), $accountNumber.' regroupe les banques, refusé pour une banque neuve, lu : '.json_encode($fw->get()));

		}

	}

	public function testGenericNumberAcceptedForReprise(): void {

		$fw = new \FailWatch();

		new BankAccount()->build(['accountNumber'], ['accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS], new \PropertyList('update', 'reprise'));

		$this->assertFalse($fw->has('BankAccount::accountNumber.generic'), 'la reprise d\'un FEC garde le 512 du cabinet, lu : '.json_encode($fw->get()));

	}

	public function testSubdivisionRefused(): void {

		// Sans build() : seul compte ici le numéro que porte la banque, pas le compte du plan
		$eBankAccount = new BankAccount(['description' => 'Banque du test sur 51211 '.uniqid(), 'accountNumber' => '51211', 'status' => BankAccount::ACTIVE]);
		BankAccount::model()->insert($eBankAccount);

		// Par le Lib : build() s'arrête d'abord sur `exists`, ces comptes n'étant pas au plan du décor
		foreach(['51211', '512111', '51211000', '5121'] as $accountNumber) {
			$this->assertTrue(BankAccountLib::isAccountNumberTaken($accountNumber), $accountNumber.' se confond avec 51211');
		}

		$this->assertFalse(BankAccountLib::isAccountNumberTaken('51212'), '51212 est libre');

	}

	public function testLegacyNumberDoesNotBlockSubdivision(): void {

		$this->getBankAccount();

		$this->assertFalse(BankAccountLib::isAccountNumberTaken('51212'), 'une banque sur 512 n\'écarte pas 51212');
		$this->assertTrue(BankAccountLib::isAccountNumberTaken('51200000'), '51200000 est le 512 écrit sur huit chiffres');

	}

	public function testUnchangedSharedNumberAccepted(): void {

		$eBankAccount = $this->getBankAccount();

		// Sans build() : une seconde banque sur le même 512, comme en portent des structures d'avant le refus
		$eBankAccountShared = new BankAccount(['description' => 'Banque partagée du test '.uniqid(), 'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS, 'status' => BankAccount::ACTIVE]);
		BankAccount::model()->insert($eBankAccountShared);

		$fw = new \FailWatch();

		$eBankAccount->build(['accountNumber'], ['accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS]);

		$this->assertFalse($fw->has('BankAccount::accountNumber.taken') or $fw->has('BankAccount::accountNumber.generic'), 'un numéro inchangé passe, même partagé et sur 512, lu : '.json_encode($fw->get()));

	}

}
?>
