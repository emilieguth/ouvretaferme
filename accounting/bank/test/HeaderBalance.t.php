<?php
namespace bank;

/**
 * Le solde d'un compte relié à sa banque se lit dans la fiche du compte, en tête des opérations bancaires
 * (`\account\HeaderUi::getRecord()`).
 *
 * Lancement : dev/test package=bank file=HeaderBalance
 */
class HeaderBalanceTest extends \account\AccountingTest {

	public function testBalanceInRecord(): void {

		$eStructure = \structure\Structure::getConnected();

		$account = [
			'id' => 1,
			'description' => 'Compte courant',
			'aspspName' => NULL,
			'iban' => NULL,
			'enableBankingIban' => NULL,
			'enableBankingSessionId' => NULL,
			'enableBankingAccountId' => NULL,
			'status' => BankAccount::ACTIVE,
			'hasCashflowLinked' => TRUE,
		];

		$eBankAccount = new BankAccount($account + [
			'enableBankingBalance' => 8069.75,
			'enableBankingBalanceLastUpdate' => '2026-10-29 06:00:00',
		]);

		// Le solde ne se montre qu'à une structure reliée à sa banque : la fonctionnalité est posée sur la
		// structure connectée le temps du test, puis relue en base.
		$eStructure->conf(\structure\Feature::class)['hasEnableBanking'] = TRUE;

		try {
			$h = new \account\HeaderUi()->getRecord($eBankAccount, FALSE, FALSE, FALSE);
			$hWithout = new \account\HeaderUi()->getRecord(new BankAccount($account + ['enableBankingBalance' => NULL, 'enableBankingBalanceLastUpdate' => NULL]), FALSE, FALSE, FALSE);
		} finally {
			\structure\FeatureLib::forget($eStructure);
		}

		$this->assertTrue(str_contains($h, \util\TextUi::money(8069.75)), 'le solde se lit dans la fiche : '.$h);
		$this->assertFalse(str_contains($hWithout, 'util-record-lead'), 'un compte sans solde lu n\'en montre pas : '.$hWithout);

	}

}
?>
