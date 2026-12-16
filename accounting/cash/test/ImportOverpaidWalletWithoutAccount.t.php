<?php
namespace cash;

/**
 * Une vente encaissée au cahier dont le trop-perçu est versé dans la cagnotte du client, chez une structure qui n'a
 * pas renseigné le compte des cagnottes (`selling\Configuration::walletCustomerAccountNumber`, facultatif) : l'import
 * est refusé par un message qui renvoie au réglage, et n'écrit rien. Avant, il levait une TypeError au milieu de sa
 * transaction (`SuggestionLib::getOverpaidAccountNumber()`, relevé à la relecture le 16/12).
 *
 * Le refus défait la transaction de l'import par `rollBack()`, qui remet la pile du serveur à 0 : la transaction du
 * test et son décor partent avec elle. Le cas lève en dernier et ne lit plus que ce qui aurait dû ne pas survivre,
 * d'où `CLOSED_BY_TEST` (précédent : `accounting/financialYear/test/EntryBalanceBookRollBack.t.php`).
 *
 * Lancement : dev/test package=cash file=ImportOverpaidWalletWithoutAccount
 */
class ImportOverpaidWalletWithoutAccountTest extends \preaccounting\FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	const CLOSED_BY_TEST = TRUE;

	public function testImportIsRefused(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eConfiguration = $this->eStructure->conf(\selling\Configuration::class);
		$accountNumberBefore = $eConfiguration['walletCustomerAccountNumber'];

		\selling\ConfigurationLib::updateProperty($this->eStructure, 'walletCustomerAccountNumber', NULL);
		$eConfiguration['walletCustomerAccountNumber'] = NULL;

		try {

			$eSale = $this->createSaleWithItems([[30.0, 0.0]], withPayment: FALSE);
			\payment\WalletLib::enable(\selling\CustomerLib::getById($eSale['customer']['id']), 0.0);
			$ePayment = $this->createPayment($eSale, 32.70, $this->getMethodCheck());

			\payment\OverpaidLib::update(\selling\SaleLib::getById($eSale['id']), \selling\Sale::WALLET);

			$eSale = \selling\SaleLib::getById($eSale['id']);
			$eSale['cItem'] = \selling\ItemLib::getBySale($eSale);
			$ePayment = \payment\PaymentLib::getById($ePayment['id']);

			$fail = NULL;

			try {

				SuggestionLib::importCreateFromRatios(new Cash([
					'register' => RegisterLib::getById($this->getRegister()['id']),
					'date' => \Clock::date(),
					'source' => Cash::SELL_SALE,
					'description' => 'Vente du décor',
					'sale' => $eSale,
					'payment' => $ePayment,
					'customer' => $eSale['customer'],
				]), $eSale, $ePayment, $this->getFinancialYear());

			} catch(\FailAction $e) {
				$fail = $e->getFailWatch();
			}

			$this->assertTrue($fail !== NULL and $fail->has('Cash::importOverpaidWallet'), 'l\'import est refusé par le message du compte des cagnottes');
			$this->assertEquals(0, array_sum(array_column(\ModuleModel::getTransactionStates(), 'stack')), 'aucune transaction ne reste ouverte');
			$this->assertEquals(0, Cash::model()->wherePayment($ePayment)->count(), 'aucune ligne de caisse n\'est écrite');

		} finally {

			$eConfiguration['walletCustomerAccountNumber'] = $accountNumberBefore;

		}

	}

}
?>
