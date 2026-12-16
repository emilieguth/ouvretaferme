<?php
namespace bank;

/**
 * La case de R-21 (compte déclaré dans l'espace professionnel, mandat remis à la banque) et le BIC
 * d'un compte (chantier partenaire-edi, bouts B et C). La case atteste un IBAN : elle se décoche
 * quand l'IBAN change de valeur (CL-57), et seulement alors. Une reconnexion bancaire qui réécrit le
 * même IBAN la laisse cochée, un BIC corrigé aussi.
 *
 * Lancement : dev/test package=bank file=BankAccountPayment
 */
class BankAccountPaymentTest extends \account\AccountingTest {

	const IBAN = 'FR7530004000031234567890143';
	const IBAN_OTHER = 'FR7510107001011234567890129';
	const BIC = 'BNPAFRPPXXX';

	public function testOtherIbanUnchecks(): void {

		$eBankAccount = $this->createConfirmed(self::IBAN);

		if($eBankAccount->empty()) {
			return;
		}

		$eBankAccount['iban'] = self::IBAN_OTHER;
		BankAccountLib::update($eBankAccount, ['iban']);

		$this->assertEquals([NULL, NULL], $this->readConfirmation($eBankAccount), 'un autre IBAN décoche la case en base');
		$this->assertEquals(NULL, $eBankAccount['paymentConfirmedAt'], 'et sur l\'élément de l\'appelant');

	}

	public function testSameIbanKeepsChecked(): void {

		$eBankAccount = $this->createConfirmed(self::IBAN);

		if($eBankAccount->empty()) {
			return;
		}

		$eBankAccount['iban'] = self::IBAN;
		BankAccountLib::update($eBankAccount, ['iban', 'enableBankingIban']);

		$this->assertDiffer(NULL, $this->readConfirmation($eBankAccount)[0], 'le même IBAN réécrit laisse la case cochée');

	}

	public function testBicKeepsChecked(): void {

		$eBankAccount = $this->createConfirmed(self::IBAN);

		if($eBankAccount->empty()) {
			return;
		}

		$eBankAccount['bic'] = 'CEPAFRPP';
		BankAccountLib::update($eBankAccount, ['bic']);

		$this->assertDiffer(NULL, $this->readConfirmation($eBankAccount)[0], 'un BIC corrigé laisse la case cochée');

	}

	public function testFirstIbanUnchecks(): void {

		$eBankAccount = $this->createConfirmed(NULL);

		if($eBankAccount->empty()) {
			return;
		}

		$eBankAccount['iban'] = self::IBAN;
		BankAccountLib::update($eBankAccount, ['iban']);

		$this->assertEquals([NULL, NULL], $this->readConfirmation($eBankAccount), 'un IBAN posé sur un compte qui n\'en avait pas décoche la case');

	}

	public function testBicIsChecked(): void {

		foreach([
			'BNPAFRPP' => 'BNPAFRPP',
			'bnpa fr pp xxx' => 'BNPAFRPPXXX',
			'CEPAFRPP751' => 'CEPAFRPP751',
			'1NPAFRPP' => '1NPAFRPP',
		] as $posted => $expected) {

			$eBankAccount = new BankAccount();
			$fw = new \FailWatch();

			$eBankAccount->build(['bic'], ['bic' => $posted]);

			$this->assertTrue($fw->ok(), $posted.' est un BIC, lu : '.json_encode($fw->get()));
			$this->assertEquals($expected, $eBankAccount['bic'], $posted.' se range en majuscules sans espace');

		}

		foreach([
			'BNPAFRP',
			'BNPAFRPPX',
			'BNPAFRPPXX',
			'BNPA12PP',
			'BNPA1RPP',
			'BNPAFRP_',
		] as $posted) {

			$eBankAccount = new BankAccount();
			$fw = new \FailWatch();

			$eBankAccount->build(['bic'], ['bic' => $posted]);

			$this->assertTrue($fw->has('BankAccount::bic.check'), $posted.' est refusé, lu : '.json_encode($fw->get()));

		}

	}

	/**
	 * Sans `build()` : la case ne se coche encore par aucun écran (planche 1-envoi), et ces cas ne
	 * portent que sur ce qui la décoche. `build()` aurait vérifié l'IBAN et le BIC, qui sont valides ici.
	 */
	private function createConfirmed(?string $iban): BankAccount {

		$eUser = \user\User::model()
			->select('id')
			->whereEmail('decor.f1.admin@example.org')
			->get();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte decor.f1.admin@example.org du décor') === FALSE) {
			return new BankAccount();
		}

		$eBankAccount = new BankAccount([
			'description' => 'Compte de test R-21',
			// Un numéro posé : sans lui, la banque recevrait sa subdivision de 5121, créée au plan, hors du sujet du test
			'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
			'iban' => $iban,
			'bic' => self::BIC,
			'paymentConfirmedAt' => \Clock::datetime(),
			'paymentConfirmedBy' => $eUser,
			'status' => BankAccount::ACTIVE,
		]);

		BankAccountLib::create($eBankAccount);

		$this->assertDiffer(NULL, $this->readConfirmation($eBankAccount)[0], 'la case est cochée avant le geste');

		return $eBankAccount;

	}

	private function readConfirmation(BankAccount $eBankAccount): array {

		$eBankAccountRead = BankAccount::model()
			->select(['paymentConfirmedAt', 'paymentConfirmedBy'])
			->whereId($eBankAccount['id'])
			->get();

		return [
			$eBankAccountRead['paymentConfirmedAt'],
			$eBankAccountRead['paymentConfirmedBy']->empty() ? NULL : $eBankAccountRead['paymentConfirmedBy']['id'],
		];

	}

}
?>
