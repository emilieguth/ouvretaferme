<?php
namespace bank;

/**
 * Le rapprochement bancaire d'un règlement par la cagnotte ne débite pas la cagnotte une fois de plus.
 *
 * Un règlement « Cagnotte » écrit son débit en naissant payé (`PaymentLib::writeWallet()`), qui le clôt. Clos, il ne
 * reçoit plus que son rattachement bancaire (`PaymentLib::update()`, propriété `cashflow` seule). `update()` réécrivait
 * pourtant le débit à chaque écriture d'un règlement « Cagnotte », rattachement compris : chaque rapprochement, puis
 * chaque annulation de ce rapprochement, débitait la vente une fois de plus (une structure, nuit du 2026-12-05, trois
 * ventes rapprochées d'un virement à 21:22:31 et trois débits de cagnotte à la même seconde).
 *
 * Lancement : dev/test package=bank file=ReconciliationWalletPayment
 */
class ReconciliationWalletPaymentTest extends BankFixtureTest {

	const AMOUNT = 11.0;

	public function init(): void {

		parent::init();

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	/** Une vente débitée de la cagnotte de son client, crédité avant de quoi la régler. */
	private function createSaleDebited(): \selling\Sale {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);

		$eCustomer = \selling\CustomerLib::getById($eSale['customer']['id']);

		if($eCustomer['wallet'] === NULL) {
			\payment\WalletLib::enable($eCustomer, 0.0);
		}

		\payment\WalletLib::create(new \payment\Wallet([
			'structure' => $this->eStructure,
			'customer' => $eCustomer,
			'source' => \payment\Wallet::IN_MANUAL,
			'amount' => 100.0,
		]));

		$this->assertTrue(\payment\WalletLib::debitSale($eSale), 'témoin : la cagnotte règle la vente');

		return \selling\SaleLib::getById($eSale['id']);

	}

	private function countDebits(\selling\Sale $eSale): int {

		return \payment\Wallet::model()
			->whereSale($eSale)
			->whereSource(\payment\Wallet::OUT_SALE)
			->count();

	}

	private function reconciliate(\selling\Sale $eSale): Reconciliation {

		$ePayment = $this->getPaymentForReconciliation($eSale);

		$this->assertEquals(\payment\MethodLib::WALLET, $ePayment['method']['fqn'], 'témoin : le règlement est « Cagnotte »');
		$this->assertTrue($ePayment['closed'], 'témoin : le débit écrit, le règlement est clos');

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement du décor', \Clock::date());

		$eReconciliation = new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => Reconciliation::SALE,
			'payment' => $ePayment,
			'sale' => $eSale,
			'paymentMethod' => $ePayment['method'],
			'amount' => self::AMOUNT,
		]);

		ReconciliationLib::create($eReconciliation);

		return $eReconciliation;

	}

	public function testReconciliationDoesNotDebitAgain(): void {

		$eSale = $this->createSaleDebited();

		$this->assertEquals(1, $this->countDebits($eSale), 'témoin : un débit avant le rapprochement');

		$this->reconciliate($eSale);

		$this->assertEquals(1, $this->countDebits($eSale), 'le rapprochement ne débite pas la vente une seconde fois');

	}

	public function testCancelDoesNotDebitAgain(): void {

		$eSale = $this->createSaleDebited();

		$eReconciliation = $this->reconciliate($eSale);

		$eReconciliation = Reconciliation::model()
			->select(Reconciliation::getSelection())
			->whereId($eReconciliation['id'])
			->get();

		ReconciliationLib::delete($eReconciliation);

		$this->assertEquals(1, $this->countDebits($eSale), 'l\'annulation du rapprochement ne débite pas la vente non plus');

	}

}
?>
