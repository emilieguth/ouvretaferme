<?php
namespace pass;

/**
 * Le moyen que la souscription d'un abonnement réglé par la cagnotte attend avant son premier débit
 * (`\selling\SaleLib::fillPaymentMethodAwaited()`) : la cagnotte de la structure, que sa zone de règlement nomme non
 * payée, sur la fiche (`fillPaymentMode()`) comme dans les listes (`PassLib::fillBySales()`). Une fois débitée, annulée,
 * réglée à la souscription ou hors abonnement, la vente n'attend aucun moyen.
 *
 * Lancement : dev/test package=pass file=WalletMethodAwaited
 */
class WalletMethodAwaitedTest extends WalletFixtureTest {

	public function testWalletSubscriptionAwaitsWalletBeforeDebit(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());

		$eSale = $this->getSaleAsSheet($ePass);
		$this->assertTrue($eSale['cPayment']->empty(), 'témoin : aucun règlement avant la première livraison');

		$eMethodWallet = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::WALLET);
		$this->assertTrue($eMethodWallet->notEmpty(), 'témoin : la structure du décor a un moyen cagnotte');

		$this->assertTrue($eSale['eMethodAwaited']->is($eMethodWallet), 'la fiche attend la cagnotte');
		$this->assertTrue($this->getSaleAsList($ePass)['eMethodAwaited']->is($eMethodWallet), 'la liste attend la cagnotte');

	}

	public function testDebitedSubscriptionAwaitsNothing(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());

		$this->credit(30.0);
		$this->done($ePass, 1);

		$eSale = $this->getSaleAsSheet($ePass);
		$this->assertEquals(1, $eSale['cPayment']->count(), 'témoin : la première livraison a débité une part');

		$this->assertTrue($eSale['eMethodAwaited']->empty(), 'le règlement noté dit son moyen');

	}

	public function testCanceledSubscriptionAwaitsNothing(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());

		// Sans `SaleLib::update()`, qui refuserait d'annuler la souscription d'un abonnement en cours : le cas éprouvé est
		// la vente annulée, qu'elle le soit par la résiliation ou autrement
		\selling\Sale::model()->update($ePass['sale'], ['preparationStatus' => \selling\Sale::CANCELED]);

		$this->assertTrue($this->getSaleAsSheet($ePass)['eMethodAwaited']->empty(), 'une annulée ne doit rien');

	}

	public function testOtherSalesAwaitNothing(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->runOpen(fn() => $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6, 'paymentMode' => Offer::SUBSCRIPTION]), ['startAt' => NULL]));

		$eSale = $this->getSaleAsSheet($ePass);
		$this->assertTrue($eSale['cPayment']->empty(), 'témoin : souscription sans règlement noté');
		$this->assertTrue($eSale['eMethodAwaited']->empty(), 'réglée à la souscription, elle reçoit son règlement à la main');

		// Une vente hors abonnement, sans règlement ni facture, telle que sa fiche la lit
		$eSaleOrdinary = new \selling\Sale([
			'structure' => $this->eStructure,
			'pass' => new Pass(),
			'cPayment' => new \Collection(),
			'invoice' => new \selling\Invoice(),
			'preparationStatus' => \selling\Sale::DELIVERED,
		]);

		\selling\SaleLib::fillPaymentMethodAwaited(new \Collection([$eSaleOrdinary]));
		$this->assertTrue($eSaleOrdinary['eMethodAwaited']->empty(), 'une vente hors abonnement n\'attend aucun moyen');

	}

	// Le client lit sur sa commande ce que la structure lit sur sa fiche, et la commande reste à lui seul
	public function testCustomerOrderAwaitsWallet(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$eMethodWallet = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::WALLET);

		$eUserOnline = \user\ConnectionLib::getOnline();

		try {

			\user\ConnectionLib::setOnline($this->getUser());

			$action = $this->runPage('selling/order', '/commande/{id}', 'GET', ['id' => (string)$ePass['sale']['id']]);
			$this->assertTrue($this->getViewData($action)->e['eMethodAwaited']->is($eMethodWallet), 'la commande du client attend la cagnotte');

			// Un autre utilisateur connecté, fictif comme celui du décor (`getUser()`), dans la transaction de la méthode
			$eUserOther = new \user\User([
				'type' => \user\User::PRIVATE,
				'firstName' => 'Autre',
				'lastName' => 'Client',
				'email' => 'wallet-awaited-other-'.uniqid().'@example.org',
				'visibility' => \user\User::PRIVATE,
				'roleCustomer' => TRUE,
			]);

			\user\UserLib::create($eUserOther);

			\user\ConnectionLib::setOnline(\user\UserLib::getById($eUserOther['id']));

			$action = $this->runPage('selling/order', '/commande/{id}', 'GET', ['id' => (string)$ePass['sale']['id']]);
			$this->assertTrue($action instanceof \NotAllowedAction, 'un autre client n\'ouvre pas la commande : '.get_class($action));

		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

	// La vente comme la fiche la lit (`selling/page/sale.p.php`)
	private function getSaleAsSheet(Pass $ePass): \selling\Sale {

		$eSale = $this->getSale($ePass);
		$cSale = new \Collection([$eSale['id'] => $eSale]);

		PaymentLib::fillPaymentMode($cSale);
		\selling\SaleLib::fillPaymentMethodAwaited($cSale);

		return $eSale;

	}

	// La vente comme la liste des ventes la lit (`selling/page/index.p.php`)
	private function getSaleAsList(Pass $ePass): \selling\Sale {

		$eSale = $this->getSale($ePass);
		$cSale = new \Collection([$eSale['id'] => $eSale]);

		PassLib::fillBySales($cSale);
		\selling\SaleLib::fillPaymentMethodAwaited($cSale);

		return $eSale;

	}

}
?>
