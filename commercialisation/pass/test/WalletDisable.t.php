<?php
namespace pass;

/**
 * « Désactiver la cagnotte » d'un client abonné à une offre réglée par la cagnotte : refusé tant que l'abonnement a des
 * livraisons à faire ou des parts dues, chaque livraison faite en débitant une part, et permis quand toutes sont faites
 * et réglées. Désactivée, la cagnotte ferme « Remettre à livrer » sur cet abonnement, qui rouvrirait une part à régler.
 *
 * Lancement : dev/test package=pass file=WalletDisable
 */
class WalletDisableTest extends WalletFixtureTest {

	public function testRunningPassRefusesDisable(): void {

		$this->setClock(self::TODAY);

		$eCustomer = $this->getCustomer();
		$this->subscribeWallet($this->createWalletOffer());

		$this->assertEquals(0.0, $this->balance(), 'témoin : cagnotte ouverte à zéro, que le solde ne retient pas');

		$this->assertTrue($this->disable($eCustomer)->has('Wallet::disable.pass'), 'le refus nomme l\'abonnement');
		$this->assertTrue($this->isEnabled($eCustomer), 'la cagnotte reste active');

		$this->assertTrue(PassLib::isWalletHeldByCustomer($eCustomer));

	}

	public function testLastDeliveryDoneAllowsDisable(): void {

		$this->setClock(self::TODAY);

		$eCustomer = $this->getCustomer();
		$ePass = $this->subscribeWallet($this->createWalletOffer());

		// Cinq parts de 5 € couvertes : le solde est à zéro et une livraison reste à faire
		$this->credit(25.0);

		foreach([1, 2, 3, 4, 5] as $position) {
			$this->done($ePass, $position);
		}

		$this->assertEquals(0.0, $this->balance(), 'témoin : cinq parts débitées');
		$this->assertTrue($this->disable($eCustomer)->has('Wallet::disable.pass'), 'une livraison reste à faire');

		// La sixième part, due faute de solde, se débite au crédit suivant
		$this->done($ePass, 6);
		$this->credit(5.0);

		$this->assertEquals(30.0, $this->paid($ePass), 'témoin : les six parts sont débitées');
		$this->assertEquals(0.0, $this->balance(), 'témoin : à zéro');
		$this->assertEquals(Pass::CLOSED, PassLib::getById($ePass['id'])['status'], 'témoin : l\'abonnement est terminé');

		$this->assertTrue($this->disable($eCustomer)->ok(), 'aucun refus');
		$this->assertFalse($this->isEnabled($eCustomer), 'la cagnotte est désactivée');

	}

	// Terminé, l'abonnement retient la cagnotte tant que ses parts restent dues, solde à zéro compris
	public function testClosedPassWithDuePartsRefusesDisable(): void {

		$this->setClock(self::TODAY);

		$eCustomer = $this->getCustomer();
		$ePass = $this->subscribeWallet($this->createWalletOffer());

		foreach([1, 2, 3, 4, 5, 6] as $position) {
			$this->done($ePass, $position);
		}

		$this->assertEquals(Pass::CLOSED, PassLib::getById($ePass['id'])['status'], 'témoin : l\'abonnement est terminé');
		$this->assertEquals([0.0, 0.0], [$this->paid($ePass), $this->balance()], 'témoin : six parts dues, cagnotte à zéro');

		$this->assertTrue($this->disable($eCustomer)->has('Wallet::disable.pass'), 'six parts restent dues');
		$this->assertTrue($this->isEnabled($eCustomer), 'la cagnotte reste active');

		$this->credit(25.0);
		$this->assertTrue($this->disable($eCustomer)->has('Wallet::disable.pass'), 'une part reste due');

		$this->credit(5.0);
		$this->assertEquals(30.0, $this->paid($ePass), 'témoin : réglé');

		$this->assertTrue($this->disable($eCustomer)->ok(), 'aucun refus');
		$this->assertFalse($this->isEnabled($eCustomer), 'la cagnotte est désactivée');

	}

	// Résilié, l'abonnement retient la cagnotte pour les parts de ses livraisons faites
	public function testCanceledPassWithDuePartsRefusesDisable(): void {

		$this->setClock(self::TODAY);

		$eCustomer = $this->getCustomer();
		$ePass = $this->subscribeWallet($this->createWalletOffer());

		$this->done($ePass, 1);
		$this->done($ePass, 2);

		$this->assertTrue($this->runOpen(fn() => PassLib::cancel($this->getReason($ePass))), 'témoin : résilié avec deux parts dues');
		$this->assertEquals(Pass::CANCELED, PassLib::getById($ePass['id'])['status'], 'témoin : résilié');

		$this->assertTrue($this->disable($eCustomer)->has('Wallet::disable.pass'), 'deux parts restent dues');

		$this->credit(10.0);
		$this->assertEquals([10.0, 0.0], [$this->paid($ePass), $this->balance()], 'témoin : réglé');

		$this->assertTrue($this->disable($eCustomer)->ok(), 'aucun refus');
		$this->assertFalse($this->isEnabled($eCustomer), 'la cagnotte est désactivée');

	}

	// Désactivée, la cagnotte ferme « Remettre à livrer », que sa réactivation rouvre
	public function testDisabledWalletRefusesUndo(): void {

		$this->setClock(self::TODAY);

		$eCustomer = $this->getCustomer();
		$ePass = $this->subscribeWallet($this->createWalletOffer());

		$this->credit(30.0);

		foreach([1, 2, 3, 4, 5, 6] as $position) {
			$this->done($ePass, $position);
		}

		$this->assertTrue($this->disable($eCustomer)->ok(), 'témoin : toutes les parts réglées, la cagnotte se désactive');

		$eDelivery = $this->getDelivery($ePass, 6);

		$this->assertFalse($eDelivery->acceptUndo(), 'le geste ne s\'offre pas');
		$this->assertFalse($this->undo($ePass, 6), 'refusé');

		$this->setAdminOnline();

		$action = $this->runOpen(fn() => $this->runPage('pass/delivery', 'doUndo', 'POST', ['id' => $eDelivery['id']]));

		$this->assertTrue($action instanceof \FailAction and $action->getFailWatch()->has('Delivery::undo.wallet'), get_class($action));
		$this->assertEquals(Delivery::DONE, $this->getDelivery($ePass, 6)['status'], 'la livraison reste faite');
		$this->assertEquals(Pass::CLOSED, PassLib::getById($ePass['id'])['status'], 'l\'abonnement reste terminé');
		$this->assertFalse($this->isEnabled($eCustomer), 'la cagnotte reste désactivée');

		$this->runOpen(fn() => \payment\WalletLib::enable(\selling\CustomerLib::getById($eCustomer['id']), 0.0));

		$this->assertTrue($this->getDelivery($ePass, 6)->acceptUndo(), 'réactivée, le geste s\'offre');
		$this->assertTrue($this->undo($ePass, 6), 'accepté');
		$this->assertEquals(Pass::ACTIVE, PassLib::getById($ePass['id'])['status'], 'l\'abonnement court de nouveau');

	}

	// Une offre réglée à la souscription ne ferme pas « Remettre à livrer » quand la cagnotte est désactivée
	public function testSubscriptionOfferUndoIgnoresWallet(): void {

		$this->setClock(self::TODAY);

		$eCustomer = $this->getCustomer();
		$ePass = $this->runOpen(fn() => $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL]));

		$this->done($ePass, 1);

		$this->assertFalse($this->isEnabled($eCustomer), 'témoin : pas de cagnotte');
		$this->assertTrue($this->getDelivery($ePass, 1)->acceptUndo(), 'le geste s\'offre');

	}

	// Une offre réglée à la souscription ne retient pas la cagnotte du client, qu'elle ne débite jamais
	public function testSubscriptionOfferDoesNotHold(): void {

		$this->setClock(self::TODAY);

		$eCustomer = $this->getCustomer();

		$this->runOpen(fn() => \payment\WalletLib::enable(\selling\CustomerLib::getById($eCustomer['id']), 0.0));
		$ePass = $this->runOpen(fn() => $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL]));

		$this->assertEquals(Pass::ACTIVE, $ePass['status'], 'témoin : un abonnement en cours');
		$this->assertFalse(PassLib::isWalletHeldByCustomer($eCustomer));

		$this->assertTrue($this->disable($eCustomer)->ok(), 'aucun refus');
		$this->assertFalse($this->isEnabled($eCustomer), 'la cagnotte est désactivée');

	}

	// Les écrans qui offrent le geste lisent le drapeau posé par leur page
	public function testPagesFillTheFlag(): void {

		$this->setClock(self::TODAY);

		$eCustomer = $this->getCustomer();
		$eCustomerOther = $this->createCustomer();

		$this->subscribeWallet($this->createWalletOffer());
		$this->runOpen(fn() => \payment\WalletLib::enable(\selling\CustomerLib::getById($eCustomerOther['id']), 0.0));

		$this->setAdminOnline();

		// La liste des cagnottes comme `payment/page/index.p.php` la prépare : la page lit `$data->eUserOnline`, que `runPage()` ne pose pas
		$cCustomer = \payment\WalletLib::getCustomersByStructure($this->eStructure, new \Search([], 'name'));
		PassLib::fillWalletHeld($cCustomer);

		$this->assertFalse($this->listed($cCustomer, $eCustomer)->acceptDisableWalletPass(), 'l\'abonné ne se voit pas offrir le geste');
		$this->assertTrue($this->listed($cCustomer, $eCustomerOther)->acceptDisableWalletPass(), 'l\'autre client se le voit offrir');

		$data = $this->getViewData($this->runPage('selling/customer', '/client/{id}', 'GET', ['id' => (string)$eCustomer['id']]));
		$this->assertFalse($data->e->acceptDisableWalletPass(), 'la fiche de l\'abonné ne l\'offre pas');

		$data = $this->getViewData($this->runPage('selling/index', '/ferme/{id}/clients', 'GET', ['id' => (string)$this->eStructure['id']]));
		$this->assertFalse($this->listed($data->cCustomer, $eCustomer)->acceptDisableWalletPass(), 'la liste des clients ne l\'offre pas à l\'abonné');
		$this->assertTrue($this->listed($data->cCustomer, $eCustomerOther)->acceptDisableWalletPass(), 'ni ne le retire à l\'autre client');

	}

	// La route refuse avec le message, sans rien écrire
	public function testRouteRefuses(): void {

		$this->setClock(self::TODAY);

		$eCustomer = $this->getCustomer();
		$this->subscribeWallet($this->createWalletOffer());

		$this->setAdminOnline();

		$action = $this->runPage('payment/wallet', 'doDisable', 'POST', ['id' => $eCustomer['id']]);

		$this->assertTrue($action instanceof \FailAction, get_class($action));
		$this->assertTrue($this->isEnabled($eCustomer), 'la cagnotte reste active');

	}

	// La désactivation comme la route l'appelle, sous sa propre chaîne d'erreur
	private function disable(\selling\Customer $eCustomer): \FailWatch {

		$fw = new \FailWatch();

		\payment\WalletLib::disable(\selling\CustomerLib::getById($eCustomer['id']));

		return $fw;

	}

	// La livraison relue avec son abonnement, comme la page de la livraison la charge
	private function getDelivery(Pass $ePass, int $position): Delivery {

		$eDelivery = Delivery::model()
			->select(Delivery::getSelection())
			->wherePass($ePass)
			->wherePosition($position)
			->get();

		$eDelivery['pass'] = PassLib::getById($ePass['id'], Pass::getSelection());
		PassLib::fillRenew($eDelivery['pass']);

		return $eDelivery;

	}

	private function getReason(Pass $ePass): Pass {

		$cDeliveryDone = DeliveryLib::getByPass($ePass)->find(fn(Delivery $e) => $e['status'] === Delivery::DONE);

		return new Pass([
			'id' => $ePass['id'],
			'canceledReason' => 'Déménagement',
			'cancelEnd' => $cDeliveryDone->last()['id'],
		]);

	}

	private function createCustomer(): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'firstName' => 'Mathis',
			'lastName' => 'Lac',
			'email' => 'pass-wallet-disable-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	// Les listes ne s'indexent pas par client : la ligne se cherche, et son absence échoue en la nommant
	private function listed(\Collection $cCustomer, \selling\Customer $eCustomer): \selling\Customer {

		$eCustomerListed = $cCustomer->find(fn(\selling\Customer $e) => $e->is($eCustomer))->first() ?? new \selling\Customer();

		if($eCustomerListed->empty()) {
			throw new \Exception('client #'.$eCustomer['id'].' absent de la liste');
		}

		return $eCustomerListed;

	}

	private function isEnabled(\selling\Customer $eCustomer): bool {
		return \selling\CustomerLib::getById($eCustomer['id'], ['id', 'wallet'])->acceptWallet();
	}

}
?>
