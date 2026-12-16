<?php
namespace preaccounting;

/**
 * La ligne « Cagnotte » d'un marché clos n'est pas un règlement sans trace.
 *
 * À la clôture, `PaymentMarketLib::calculateAggregation()` écrit sur le marché un règlement groupé par
 * mode, la cagnotte comprise. Ce groupé ne porte pas `methodWallet` : seul le règlement de la vente de
 * caisse le porte, et c'est lui qui passe en comptabilité par l'import des cagnottes. Le groupé
 * « Cagnotte » ne dit donc aucun encaissement, et aucun cahier ni relevé ne pourrait le reprendre :
 * le lister parmi les règlements sans trace ne laissait que « Ignorer » à la structure.
 *
 * Lancement : dev/test package=preaccounting file=MarketWalletPending
 */
class MarketWalletPendingTest extends FecFixtureTest {

	const ACCOUNTING_TYPE = \financialYear\FinancialYear::CASH;

	const CHECK = 12.00;
	const WALLET = 7.05;

	/** Le chèque, mode hors de `MethodLib::BANK` : son groupé reste entier et sort comme règlement sans trace. */
	protected function getMethod(): \payment\Method {

		return $this->getMethodCheck();

	}

	/**
	 * Un marché clos de deux ventes de caisse, l'une par chèque, l'autre par cagnotte. La seconde porte le
	 * client du décor avant son règlement : une cagnotte se débite sur un client qui en a une
	 * (`Customer::acceptWallet()`), alimentée ici à la main, et `createMarketOpen()` crée ses ventes sans client.
	 */
	private function createMarketWithWallet(): \selling\Sale {

		\payment\WalletLib::create(new \payment\Wallet([
			'customer' => $this->getCustomer(),
			'structure' => $this->getStructureFull(),
			'source' => \payment\Wallet::IN_MANUAL,
			'amount' => 20.00,
		]));

		$eSaleMarket = $this->createMarketOpen([self::CHECK], \Clock::date());

		$eItemMarket = \selling\Item::model()
			->select('id')
			->whereSale($eSaleMarket)
			->get();

		$eSale = \selling\MarketLib::createFromMarket(\selling\SaleLib::getById($eSaleMarket['id']));

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$eSale['customer'] = \selling\CustomerLib::getById($this->getCustomer()['id']);
		\selling\SaleLib::update($eSale, ['customer']);

		$this->createItem(\selling\SaleLib::getById($eSale['id']), self::WALLET, $eItemMarket);

		\payment\PaymentMarketLib::fillMethod(\selling\SaleLib::getById($eSale['id']), $this->getMethodWallet());

		\selling\MarketLib::doPaidMarketSale(\selling\SaleLib::getById($eSale['id']));

		\selling\MarketLib::close(\selling\SaleLib::getById($eSaleMarket['id']));

		$this->setMarketItemsAccount($eSaleMarket);

		return \selling\SaleLib::getById($eSaleMarket['id']);

	}

	private function getGroup(\selling\Sale $eSaleMarket, \payment\Method $eMethod): \payment\Payment {

		return \payment\Payment::model()
			->select(['id', 'amountIncludingVat', 'methodWallet'])
			->whereSale($eSaleMarket)
			->whereMethod($eMethod)
			->get();

	}

	public function testWalletGroupIsNotPending(): void {

		$eSaleMarket = $this->createMarketWithWallet();

		$ePaymentGroupWallet = $this->getGroup($eSaleMarket, $this->getMethodWallet());
		$ePaymentGroupCheck = $this->getGroup($eSaleMarket, $this->getMethodCheck());

		if(
			$this->assertTrue($ePaymentGroupWallet->notEmpty(), 'la clôture écrit le groupé « Cagnotte » du marché') === FALSE or
			$this->assertTrue($ePaymentGroupCheck->notEmpty(), 'la clôture écrit le groupé par chèque du marché') === FALSE
		) {
			return;
		}

		$this->assertEquals(self::WALLET, $ePaymentGroupWallet['amountIncludingVat'], 'le groupé « Cagnotte » porte la vente par cagnotte');
		$this->assertTrue($ePaymentGroupWallet['methodWallet']->empty(), 'le groupé ne porte pas le lien vers la cagnotte');

		$ePaymentWallet = \payment\Payment::model()
			->select(['id', 'methodWallet'])
			->join(\selling\Sale::model(), 'm1.sale = m2.id')
			->where('m2.marketParent', $eSaleMarket['id'])
			->where('m1.method', $this->getMethodWallet())
			->get();

		$this->assertTrue($ePaymentWallet['methodWallet']->notEmpty(), 'le règlement de la vente de caisse porte le lien vers la cagnotte');

		$pending = ResumeLib::getPendingPayments($this->eStructure, \Clock::date(), \Clock::date())->getIds();

		$this->assertTrue(in_array($ePaymentGroupWallet['id'], $pending, TRUE) === FALSE, 'le groupé « Cagnotte » n\'est pas un règlement sans trace');
		$this->assertTrue(in_array($ePaymentWallet['id'], $pending, TRUE) === FALSE, 'le règlement par cagnotte de la vente de caisse non plus');
		$this->assertTrue(in_array($ePaymentGroupCheck['id'], $pending, TRUE), 'le groupé par chèque du même marché en reste un');


	}

}
?>
