<?php
namespace pass;

/**
 * La cagnotte d'un client abonné à une offre réglée par la cagnotte : la souscription l'active à zéro quand il n'en a
 * pas, pour que « Créditer » s'ouvre sur sa fiche, et laisse telle quelle celle qu'il a déjà.
 *
 * Lancement : dev/test package=pass file=WalletEnable
 */
class WalletEnableTest extends WalletFixtureTest {

	public function testSubscribeEnablesWallet(): void {

		$this->setClock(self::TODAY);

		$eCustomer = $this->getCustomer();

		$this->assertFalse($this->getWalletCustomer($eCustomer)->acceptWallet(), 'témoin : le client du décor n\'a pas de cagnotte');

		$this->subscribeWallet($this->createWalletOffer());

		$this->assertTrue($this->getWalletCustomer($eCustomer)->acceptWallet(), 'la souscription active la cagnotte');
		$this->assertEquals(0.0, $this->balance(), 'à zéro');
		$this->assertEquals([\payment\Wallet::INITIAL], $this->getWalletSources($eCustomer), 'une ligne d\'ouverture');

		// « Créditer » de la rangée Règlement (`PassUi::getRecordWallet()`)
		$action = $this->runPage('payment/wallet', 'create', 'GET', ['customer' => $eCustomer['id'], 'source' => \payment\Wallet::IN_PAYMENT]);
		$this->assertTrue($action instanceof \ViewAction, 'le panneau de crédit s\'ouvre');

	}

	public function testWalletAlreadyEnabledUntouched(): void {

		$this->setClock(self::TODAY);

		$eCustomer = $this->getCustomer();
		$this->credit(12.0);

		$sources = $this->getWalletSources($eCustomer);

		$this->subscribeWallet($this->createWalletOffer());

		$this->assertEquals(12.0, $this->balance(), 'le solde ne change pas');
		$this->assertEquals($sources, $this->getWalletSources($eCustomer), 'aucune ligne de plus');

	}

	public function testSubscriptionOfferLeavesNoWallet(): void {

		$this->setClock(self::TODAY);

		$this->runOpen(fn() => $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL]));

		$this->assertFalse($this->getWalletCustomer($this->getCustomer())->acceptWallet(), 'une offre réglée à la souscription n\'active rien');

	}

	// Un point de vente n'a pas de cagnotte (`\selling\Customer::acceptHasWallet()`)
	public function testPointOfSaleRefused(): void {

		$this->setClock(self::TODAY);

		$eCustomer = $this->getCustomerOther();

		try {
			$this->subscribeWallet($this->createWalletOffer(), $eCustomer);
			$this->assertTrue(FALSE, 'un point de vente s\'abonne à une offre réglée par la cagnotte');
		} catch(\Exception $e) {
			$this->assertTrue(str_contains($e->getMessage(), 'Pass::customer.wallet'), 'le refus nomme la cagnotte : '.$e->getMessage());
		}

		$this->assertFalse($this->getWalletCustomer($eCustomer)->acceptWallet(), 'aucune cagnotte');

		// Témoin : le même client s'abonne à une offre réglée à la souscription
		$ePass = $this->runOpen(fn() => $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL], $eCustomer));
		$this->assertTrue($ePass->notEmpty(), 'témoin : abonné à une offre réglée à la souscription');

	}

	// La recherche des clients du panneau d'ajout écarte les points de vente d'une offre réglée par la cagnotte
	public function testCustomerQueryKeepsIndividuals(): void {

		$this->setClock(self::TODAY);

		$query = fn(Offer $eOffer) => \selling\CustomerLib::getFromQuery('', $this->eStructure, \selling\Customer::PRIVATE, PassUi::getCustomerQuery(new Pass(['structure' => $this->eStructure, 'offer' => $eOffer]))['destination'] ?? NULL)->getIds();

		$eCustomer = $this->getCustomer();
		$eCustomerOther = $this->getCustomerOther();

		$customers = $query($this->createWalletOffer());
		$this->assertTrue(in_array($eCustomer['id'], $customers), 'un particulier se propose');
		$this->assertFalse(in_array($eCustomerOther['id'], $customers), 'un point de vente ne se propose pas');

		$this->assertTrue(in_array($eCustomerOther['id'], $query($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]))), 'témoin : une offre réglée à la souscription le propose');

	}

	private function getWalletCustomer(\selling\Customer $eCustomer): \selling\Customer {
		return \selling\CustomerLib::getById($eCustomer['id'], ['id', 'wallet']);
	}

	private function getWalletSources(\selling\Customer $eCustomer): array {

		return \payment\Wallet::model()
			->select('source')
			->whereCustomer($eCustomer)
			->sort('id')
			->getColumn('source');

	}

}
?>
