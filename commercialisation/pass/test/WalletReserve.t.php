<?php
namespace pass {

/**
 * La part d'un abonnement réglé par la cagnotte ne prend pas l'argent que l'AMAP réserve à ses échéances
 * (`WalletLib::getReserved()`), ni à la livraison faite ni au rattrapage d'un crédit, et un débit refusé n'annule pas
 * le crédit qui l'a tenté.
 *
 * La réserve vient ici d'un observateur de test (`reserve\PaymentObserverLib`, en bas du fichier), branché à la place
 * de celui de l'AMAP le temps de la méthode : monter un contrat de l'AMAP et sa cagnotte chez le producteur
 * demanderait le décor entier de `amap\BalanceFixtureTest`, et ce qui s'éprouve ici est la soustraction de la réserve,
 * pas son calcul, que les témoins de l'AMAP (`WalletCoverage`, `ScheduleWallet`) couvrent.
 *
 * Lancement : dev/test package=pass file=WalletReserve
 */
class WalletReserveTest extends WalletFixtureTest {

	private array $observers;

	public function setUp(): void {

		parent::setUp();

		$this->observers = \Package::getObservers();

		$observers = $this->observers;
		$observers['lib']['payment']['getWalletReserved'] = ['pass\reserve'];
		\Package::setObservers($observers);

		reserve\PaymentObserverLib::$reserved = 0.0;

	}

	public function tearDown(): void {

		\Package::setObservers($this->observers);

		parent::tearDown();

	}

	public function testDoneLeavesTheReserve(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(8.0);

		reserve\PaymentObserverLib::$reserved = 4.0;

		$this->assertEquals(4.0, \payment\WalletLib::getReserved($this->getCustomer()));

		$this->assertTrue($this->done($ePass, 1), 'la livraison est faite');
		$this->assertEquals([0.0, 8.0], [$this->paid($ePass), $this->balance()], 'le solde couvre la part, pas la part et la réserve');

		reserve\PaymentObserverLib::$reserved = 3.0;

		$this->assertTrue($this->done($ePass, 2));
		$this->assertEquals([5.0, 3.0], [$this->paid($ePass), $this->balance()], 'la réserve baissée libre une part, la réserve reste entière');

	}

	public function testCatchUpLeavesTheReserve(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->assertTrue($this->done($ePass, 1));

		reserve\PaymentObserverLib::$reserved = 10.0;

		$this->credit(12.0);
		$this->assertEquals([0.0, 12.0], [$this->paid($ePass), $this->balance()], 'le crédit est écrit, la part attend : le débit refusé ne l\'annule pas');

		$this->credit(3.0);
		$this->assertEquals([5.0, 10.0], [$this->paid($ePass), $this->balance()], 'le crédit suivant libère la part au-delà de la réserve');

	}

	public function testNegativeReserveCountsAsZero(): void {

		$this->setClock(self::TODAY);

		reserve\PaymentObserverLib::$reserved = -20.0;

		$this->assertEquals(0.0, \payment\WalletLib::getReserved($this->getCustomer()), 'une réserve négative ne gonfle pas le solde libre');

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(4.0);

		$this->assertTrue($this->done($ePass, 1));
		$this->assertEquals([0.0, 4.0], [$this->paid($ePass), $this->balance()]);

	}

	// Sur une fiche qui a les deux, l'AMAP rattrape ses ventes avant les parts d'abonnement
	public function testCatchUpOrder(): void {

		$packages = $this->observers['lib']['payment']['walletCreated'];

		$this->assertTrue(array_search('amap', $packages, TRUE) < array_search('pass', $packages, TRUE), 'l\'AMAP avant l\'abonnement');

	}

}

}

namespace pass\reserve {

	/** L'observateur de test qui tient la réserve de l'AMAP à la valeur que la méthode pose. */
	class PaymentObserverLib {

		public static float $reserved = 0.0;

		public static function getWalletReserved(\selling\Customer $eCustomer): float {
			return self::$reserved;
		}

	}

}
?>
