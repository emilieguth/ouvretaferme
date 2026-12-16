<?php
namespace bank;

/**
 * Une opération bancaire ne se rapproche pas d'une pièce par la cagnotte.
 *
 * L'argent d'un virement qui alimente une cagnotte entre au crédit de la cagnotte, que la ligne de banque rapproche
 * seul (`ReconciliationLib::createForWallet()`). Le panneau « Rapprocher une opération bancaire » proposait pourtant le
 * mode « Cagnotte » et les règlements par la cagnotte des ventes : choisi sur une vente qui restait à payer, il créait
 * un règlement « Cagnotte », donc un débit de plus (une structure, nuit du 2026-12-05).
 *
 * Lancement : dev/test package=bank file=ReconciliationWalletMethod
 */
class ReconciliationWalletMethodTest extends BankFixtureTest {

	const AMOUNT = 11.0;

	public function init(): void {

		parent::init();

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	private function getMethodWallet(): \payment\Method {
		return \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::WALLET);
	}

	/** Le client des ventes du décor, crédité de quoi les régler. */
	private function creditCustomer(\selling\Sale $eSale): void {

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

	}

	public function testPanelDoesNotOfferTheWalletMethod(): void {

		$this->assertTrue($this->getMethodWallet()->notEmpty(), 'témoin : la structure du décor a le mode « Cagnotte »');

		$cMethod = ReconciliationLib::getMethodsForSale($this->eStructure);

		$this->assertTrue($cMethod->notEmpty(), 'témoin : le panneau propose des modes');
		$this->assertFalse($cMethod->offsetExists($this->getMethodWallet()['id']), 'le panneau ne propose pas « Cagnotte »');

	}

	public function testPanelDoesNotOfferAWalletPayment(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);
		$this->creditCustomer($eSale);

		$this->assertTrue(\payment\WalletLib::debitSale($eSale), 'témoin : la cagnotte règle la vente');

		$ePayment = $this->getPaymentForReconciliation($eSale);

		// Témoin : une vente du même client réglée par le mode du décor est proposée
		$ePaymentOther = $this->getPaymentForReconciliation($this->createSaleForExport(self::AMOUNT, \Clock::date()));

		// La liste cherche par le client du règlement, que les règlements du décor ne portent pas toujours
		\payment\Payment::model()
			->whereId('IN', [$ePayment['id'], $ePaymentOther['id']])
			->update(['customer' => $eSale['customer']]);

		$paymentIds = ReconciliationLib::getPaymentCollectionForReconciliation(
			\selling\CustomerLib::getById($eSale['customer']['id']),
			new \thirdParty\ThirdParty(),
			new Reconciliation([
				'cashflow' => $this->buildCashflow(Cashflow::CREDIT, self::AMOUNT),
				'amount' => self::AMOUNT,
				'source' => Reconciliation::SALE,
			]),
		)->getIds();

		$this->assertTrue(in_array($ePaymentOther['id'], $paymentIds), 'témoin : le règlement par le mode du décor est proposé');
		$this->assertFalse(in_array($ePayment['id'], $paymentIds), 'le règlement par la cagnotte n\'est pas proposé');

	}

	public function testCreateRefusesANewWalletPayment(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);
		$this->creditCustomer($eSale);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement du décor', \Clock::date());

		$eReconciliation = new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => Reconciliation::SALE,
			'sale' => $eSale,
			'paymentMethod' => $this->getMethodWallet(),
			'amount' => self::AMOUNT,
		]);

		$refused = FALSE;

		try {
			ReconciliationLib::create($eReconciliation);
		} catch(\NotExpectedAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'le rapprochement refuse de créer un règlement « Cagnotte »');

		$debits = \payment\Wallet::model()
			->whereSale($eSale)
			->whereSource(\payment\Wallet::OUT_SALE)
			->count();

		$this->assertEquals(0, $debits, 'et la cagnotte n\'est pas débitée');

	}

}
?>
