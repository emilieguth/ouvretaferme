<?php
namespace bank;

/**
 * Un crédit de cagnotte saisi depuis la fiche du client, par un règlement, se rattache ensuite à l'opération bancaire
 * qui a apporté l'argent, comme le règlement d'une vente.
 *
 * Jusqu'au 2026-12-06, seul un crédit né de l'opération bancaire (« Créditer la cagnotte d'un client ») se rapprochait :
 * une structure qui avait d'abord crédité la cagnotte à la main gardait l'opération sans rapprochement, et la créditer
 * de nouveau depuis la banque doublait la cagnotte.
 *
 * Lancement : dev/test package=bank file=ReconciliationWalletCredit
 */
class ReconciliationWalletCreditTest extends BankFixtureTest {

	const AMOUNT = 33.0;

	public function init(): void {

		parent::init();

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	private function getWalletCustomer(): \selling\Customer {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);
		$eCustomer = \selling\CustomerLib::getById($eSale['customer']['id']);

		if($eCustomer['wallet'] === NULL) {
			\payment\WalletLib::enable($eCustomer, 0.0);
		}

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	/** Le crédit tel que la fiche du client le saisit : un règlement par virement, sans opération bancaire. */
	private function creditByTransfer(\selling\Customer $eCustomer, float $amount): \payment\Wallet {

		$eWallet = new \payment\Wallet([
			'structure' => $this->eStructure,
			'customer' => $eCustomer,
			'source' => \payment\Wallet::IN_PAYMENT,
			'amount' => $amount,
			'payment' => new \payment\Payment([
				'method' => \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::TRANSFER),
				'paidAt' => \Clock::date(),
			]),
		]);

		\payment\WalletLib::create($eWallet);

		return $eWallet;

	}

	private function getProposedIds(\selling\Customer $eCustomer, string $type): array {

		return ReconciliationLib::getPaymentCollectionForReconciliation(
			$eCustomer,
			new \thirdParty\ThirdParty(),
			new Reconciliation([
				'cashflow' => $this->buildCashflow($type, self::AMOUNT),
				'amount' => self::AMOUNT,
				'source' => Reconciliation::SALE,
			]),
		)->getIds();

	}

	public function testPanelOffersTheManualCredit(): void {

		$eCustomer = $this->getWalletCustomer();
		$eWallet = $this->creditByTransfer($eCustomer, self::AMOUNT);

		$this->assertTrue(in_array($eWallet['payment']['id'], $this->getProposedIds($eCustomer, Cashflow::CREDIT)), 'une entrée propose le crédit saisi à la main');
		$this->assertFalse(in_array($eWallet['payment']['id'], $this->getProposedIds($eCustomer, Cashflow::DEBIT)), 'une sortie ne le propose pas');

	}

	public function testReconciliationAttachesTheCredit(): void {

		$eCustomer = $this->getWalletCustomer();
		$eWallet = $this->creditByTransfer($eCustomer, self::AMOUNT);
		$balance = \selling\CustomerLib::getById($eCustomer['id'])['wallet'];

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement du décor', \Clock::date());

		$fw = new \FailWatch();

		$eReconciliation = new Reconciliation(['source' => Reconciliation::WALLET]);
		$eReconciliation->build(['cashflow', 'payment', 'paymentMethod'], [
			'cashflow' => $eCashflow['id'],
			'payment' => $eWallet['payment']['id'],
			'paymentMethod' => $eWallet['payment']['method']['id'],
		]);

		$this->assertTrue($fw->ok(), 'le rapprochement se construit sur le crédit');

		$eReconciliation['amount'] = self::AMOUNT;

		ReconciliationLib::create($eReconciliation);

		$eWalletRead = \payment\Wallet::model()
			->select(['cashflow', 'payment' => ['cashflow']])
			->whereId($eWallet['id'])
			->get();

		$this->assertTrue($eWalletRead['cashflow']->is($eCashflow), 'le crédit porte l\'opération');
		$this->assertTrue($eWalletRead['payment']['cashflow']->is($eCashflow), 'son règlement aussi, comme un crédit né de l\'opération');
		$this->assertTrue(Reconciliation::model()->whereCashflow($eCashflow)->whereWallet($eWallet)->whereSource(Reconciliation::WALLET)->exists(), 'le rapprochement désigne le crédit');
		$this->assertEquals(Cashflow::TOTAL, CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], 'l\'opération est rapprochée en entier');
		$this->assertEquals($balance, \selling\CustomerLib::getById($eCustomer['id'])['wallet'], 'la cagnotte n\'est pas créditée une seconde fois');

		$this->assertFalse(in_array($eWallet['payment']['id'], $this->getProposedIds($eCustomer, Cashflow::CREDIT)), 'le crédit rattaché ne se propose plus');

	}

	public function testCreditFromTheBankIsNotOffered(): void {

		$eCustomer = $this->getWalletCustomer();
		$eWallet = $this->creditByTransfer($eCustomer, self::AMOUNT);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement du décor', \Clock::date());

		// Un crédit né de l'opération porte déjà son opération sur son règlement
		\payment\Payment::model()
			->whereId($eWallet['payment']['id'])
			->update(['cashflow' => $eCashflow]);

		$this->assertFalse(in_array($eWallet['payment']['id'], $this->getProposedIds($eCustomer, Cashflow::CREDIT)), 'un crédit qui porte une opération ne se propose pas');

	}

}
?>
