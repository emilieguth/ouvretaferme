<?php
namespace preaccounting;

/**
 * Une recharge de cagnotte au cahier, chez une structure qui n'a pas renseigné le compte des cagnottes : le réglage
 * est facultatif (`selling\Configuration::walletCustomerAccountNumber`, nullable), et la ligne attend que la
 * structure le renseigne (`FecLib::MISSING_WALLET_CONF`). Avant, le numéro absent servait de clé dans le plan,
 * et chaque génération levait « Using null as an array offset is deprecated » (constaté en production le 16/12).
 *
 * Lancement : dev/test package=preaccounting file=FecCashWalletWithoutAccount
 */
class FecCashWalletWithoutAccountTest extends FecFixtureTest {

	const ACCOUNTING_TYPE = \financialYear\FinancialYear::CASH;

	public function testWalletWithoutAccountIsMissing(): void {

		$eConfiguration = $this->eStructure->conf(\selling\Configuration::class);
		$accountNumberBefore = $eConfiguration['walletCustomerAccountNumber'];

		$eConfiguration['walletCustomerAccountNumber'] = NULL;

		$deprecations = [];

		set_error_handler(function(int $code, string $message, string $file, int $line) use(&$deprecations) {
			$deprecations[] = $message.' ('.basename($file).':'.$line.')';
			return TRUE;
		}, E_DEPRECATED);

		try {

			// Sans WalletLib : son écriture recalcule le solde du client, et le cas ne lit que la recharge
			$eWallet = new \payment\Wallet([
				'customer' => $this->getCustomer(),
				'structure' => $this->eStructure,
				'balance' => 14.0,
				'amount' => 14.0,
				'source' => \payment\Wallet::IN_PAYMENT,
			]);
			\payment\Wallet::model()->insert($eWallet);

			$eCash = $this->createCash(\cash\Cash::WALLET, \cash\Cash::CREDIT, 14.0, ['wallet' => $eWallet]);

			$fecCashLib = new FecCashLib(
				$this->getAccounts(),
				eStructure: $this->eStructure,
				search: $this->getSearch(),
				cCash: new \Collection([$eCash]),
			);

			$fecCashLib->generate();

		} finally {

			restore_error_handler();
			$eConfiguration['walletCustomerAccountNumber'] = $accountNumberBefore;

		}

		$this->assertEquals([], $deprecations, 'le compte absent ne sert pas de clé dans le plan');
		$this->assertTrue(isset($fecCashLib->getMissingByCash()[$eCash['id']]['reasons'][FecLib::MISSING_WALLET_CONF]), 'la ligne attend le compte des cagnottes');

	}

}
?>
