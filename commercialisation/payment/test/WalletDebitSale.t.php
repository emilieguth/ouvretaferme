<?php
namespace payment;

/**
 * La primitive de débit d'une vente par la cagnotte (`WalletLib::debitSale()`), sur la souscription d'un abonnement
 * réglé par la cagnotte : ses bornes de montant, d'état et de marche refusent sans rien écrire et sans lever.
 *
 * Lancement : dev/test package=payment file=WalletDebitSale
 */
class WalletDebitSaleTest extends \pass\WalletFixtureTest {

	public function testAmountBounds(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(50.0);

		$eSale = $this->getSale($ePass);

		$this->assertFalse(WalletLib::debitSale($eSale, 0.0), 'un montant nul');
		$this->assertFalse(WalletLib::debitSale($eSale, -5.0), 'un montant négatif');
		$this->assertFalse(WalletLib::debitSale($eSale, 35.0), 'au-delà du prix');
		$this->assertEquals([0.0, 50.0], [$this->paid($ePass), $this->balance()], 'rien n\'est écrit');

		$this->assertTrue(WalletLib::debitSale($eSale, 25.0), 'cinq parts');
		$this->assertFalse(WalletLib::debitSale($eSale, 10.0), 'au-delà de ce qui reste dû, relu sous verrou');
		$this->assertTrue(WalletLib::debitSale($eSale, 5.0), 'la dernière part, sur une vente réglée en partie');
		$this->assertEquals([30.0, 20.0], [$this->paid($ePass), $this->balance()]);

	}

	public function testStepRefusedWithoutThrowing(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(50.0);

		// 7 € ne tombe sur aucune marche de parts entières (5, 10, 15…) : la garde de la souscription le refuse
		$this->assertFalse(WalletLib::debitSale($this->getSale($ePass), 7.0), 'une marche refusée rend faux');
		$this->assertEquals([0.0, 50.0], [$this->paid($ePass), $this->balance()], 'sans rien écrire');

	}

	public function testWholeSaleOnlyWhenUnpaid(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(50.0);

		$eSale = $this->getSale($ePass);

		$this->assertTrue(WalletLib::debitSale($eSale, 5.0));
		$this->assertFalse(WalletLib::debitSale($eSale), 'sans montant, une vente réglée en partie est refusée');
		$this->assertEquals(5.0, $this->paid($ePass));

	}

	public function testOtherCustomerRefused(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(50.0, $this->getCustomerOther());

		$eSale = $this->getSale($ePass);
		$eSale['customer'] = $this->getCustomerOther();

		$this->assertFalse(WalletLib::debitSale($eSale, 5.0), 'la cagnotte d\'un autre client ne règle pas la vente');
		$this->assertEquals([0.0, 50.0], [$this->paid($ePass), $this->balance($this->getCustomerOther())]);

	}

	public function testShortBalance(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(4.99);

		$this->assertFalse(WalletLib::debitSale($this->getSale($ePass), 5.0, TRUE), 'un centime manque');
		$this->assertEquals([0.0, 4.99], [$this->paid($ePass), $this->balance()]);
		$this->assertEquals(0.0, WalletLib::getReserved($this->getCustomer()), 'sans échéancier d\'AMAP, rien n\'est retenu');

	}

}
?>
