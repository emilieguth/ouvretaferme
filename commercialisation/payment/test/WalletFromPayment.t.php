<?php
namespace payment;

/**
 * L'écriture de cagnotte d'un règlement par la cagnotte (`WalletLib::createFromPayment()`) : une vente et une facture
 * en ont une, une facture électronique et la cagnotte elle-même n'en ont pas. Le rapprochement bancaire d'une facture
 * électronique par la cagnotte y arrivait et levait un avertissement de variable non définie : il lève désormais
 * `UnsupportedException`, sans rien écrire, et le rapprochement ne propose plus la cagnotte
 * (`bank/ReconciliationWalletMethod`).
 *
 * Lancement : dev/test package=payment file=WalletFromPayment
 */
class WalletFromPaymentTest extends \pass\WalletFixtureTest {

	public function testSaleWritesItsLine(): void {

		$this->setClock(self::TODAY);
		$this->credit(20.0);

		$ePass = $this->subscribeWallet($this->createWalletOffer());

		$eWallet = $this->runOpen(fn() => WalletLib::createFromPayment(new Payment([
			'source' => Payment::SALE,
			'customer' => $this->getCustomer(),
			'sale' => $ePass['sale'],
			'invoice' => new \selling\Invoice(),
			'amountIncludingVat' => 5.0,
		])));

		$this->assertEquals([Wallet::OUT_SALE, -5.0], [$eWallet['source'], (float)$eWallet['amount']]);
		$this->assertEquals(15.0, $this->balance());

	}

	public function testUnsupportedSourcesWriteNothing(): void {

		$this->setClock(self::TODAY);
		$this->credit(20.0);

		$lines = Wallet::model()->whereCustomer($this->getCustomer())->count();
		$states = \ModuleModel::getTransactionStates();

		foreach([Payment::INVOICING, Payment::WALLET] as $source) {

			$thrown = FALSE;

			try {
				WalletLib::createFromPayment(new Payment([
					'source' => $source,
					'customer' => $this->getCustomer(),
					'sale' => new \selling\Sale(),
					'invoice' => new \selling\Invoice(),
					'amountIncludingVat' => 5.0,
				]));
			} catch(\UnsupportedException) {
				$thrown = TRUE;
			}

			$this->assertTrue($thrown, $source.' lève UnsupportedException');
			$this->assertEquals($states, \ModuleModel::getTransactionStates(), $source.' ne laisse aucune transaction ouverte');

		}

		$this->assertEquals($lines, Wallet::model()->whereCustomer($this->getCustomer())->count(), 'aucune ligne de cagnotte');
		$this->assertEquals(20.0, $this->balance(), 'le solde ne change pas');

	}

}
?>
