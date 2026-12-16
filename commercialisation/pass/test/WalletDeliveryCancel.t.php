<?php
namespace pass;

/**
 * « Annuler une livraison » d'un abonnement réglé par la cagnotte (`DeliveryLib::cancel()`) : la livraison sort du
 * décompte des parts, comme à la résiliation (`PassLib::cancel()`). Elle n'avait rien coûté, donc ni avoir, ni
 * échéance, ni crédit de la cagnotte. Sans livraison faite ni à faire après elle, l'abonnement est résilié et sa vente
 * de souscription s'annule. La fiche ne compte ni le nombre ni les parts des livraisons annulées.
 * Le débit d'une part suit les positions faites, comme la clôture (`DeliveryLib::getSharesAt()`).
 *
 * Lancement : dev/test package=pass file=WalletDeliveryCancel
 */
class WalletDeliveryCancelTest extends WalletFixtureTest {

	public function testCancelOpenedOnWallet(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());

		$this->assertTrue($this->getDeliveries($ePass)->first()->acceptCancel(), 'une livraison à faire s\'annule sans facture de souscription');

	}

	public function testCancelWritesNoCreditNoteNorDebit(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(25.0);

		$this->assertTrue($this->done($ePass, 1));
		$this->assertEquals([5.0, 20.0], [$this->paid($ePass), $this->balance()]);

		$this->assertTrue($this->cancel($ePass, 3), 'annulée');

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 3)->first();
		$eSale = $this->getSale($ePass);

		$this->assertEquals(Delivery::CANCELED, $eDelivery['status']);
		$this->assertTrue($eDelivery['creditNote']->empty(), 'aucun avoir sur la livraison');
		$this->assertEquals(0, \selling\Sale::model()->whereDuplicateOf($ePass['sale'])->count(), 'aucun avoir sur la souscription');
		$this->assertEquals(0, \selling\Invoice::model()->whereCustomer($this->getCustomer())->count(), 'aucune facture');
		$this->assertEquals([5.0, 20.0], [$this->paid($ePass), $this->balance()], 'ni débit ni crédit de la cagnotte');
		$this->assertEquals(30.0, $eSale['priceIncludingVat'], 'le prix de la souscription ne change pas, comme à la résiliation');
		$this->assertTrue($eSale['preparationStatus'] !== \selling\Sale::CANCELED, 'la souscription reste vendue');
		$this->assertEquals(Pass::ACTIVE, PassLib::getById($ePass['id'])['status']);

		$this->credit(30.0);
		$this->assertEquals([5.0, 50.0], [$this->paid($ePass), $this->balance()], 'un crédit ne débite rien de la livraison annulée');

	}

	// La règle du 06/12 : annuler une livraison puis résilier laisse le client au même solde que résilier seul
	public function testCancelThenTerminateSameBalanceAsTerminate(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createWalletOffer();

		$eCustomerCancel = $this->getCustomer();
		$eCustomerAlone = $this->createCustomer();

		$ePassCancel = $this->subscribeWallet($eOffer, $eCustomerCancel);
		$ePassAlone = $this->subscribeWallet($eOffer, $eCustomerAlone);

		$this->credit(25.0, $eCustomerCancel);
		$this->credit(25.0, $eCustomerAlone);

		$this->assertTrue($this->done($ePassCancel, 1));
		$this->assertTrue($this->done($ePassAlone, 1));

		$this->assertTrue($this->cancel($ePassCancel, 3), 'annulée avant la résiliation');

		$this->assertTrue($this->runOpen(fn() => PassLib::cancel($this->getReason($ePassCancel))), 'résilié après l\'annulation');
		$this->assertTrue($this->runOpen(fn() => PassLib::cancel($this->getReason($ePassAlone))), 'résilié seul');

		$this->assertEquals(
			[$this->paid($ePassAlone), $this->balance($eCustomerAlone)],
			[$this->paid($ePassCancel), $this->balance($eCustomerCancel)],
			'même réglé et même solde'
		);
		$this->assertEquals([5.0, 20.0], [$this->paid($ePassCancel), $this->balance($eCustomerCancel)]);
		$this->assertEquals(PassLib::getById($ePassAlone['id'])['status'], PassLib::getById($ePassCancel['id'])['status']);

	}

	public function testCancelLastWithoutDeliveryCancelsSale(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer(['deliveries' => 2]));
		$this->credit(25.0);

		$this->assertTrue($this->cancel($ePass, 1));
		$this->assertTrue($this->getSale($ePass)['preparationStatus'] !== \selling\Sale::CANCELED, 'une livraison reste à faire');

		$this->assertTrue($this->cancel($ePass, 2));
		$this->assertEquals(\selling\Sale::CANCELED, $this->getSale($ePass)['preparationStatus'], 'rien de fait ni à faire : la souscription s\'annule, comme à la résiliation');
		$this->assertEquals(25.0, $this->balance(), 'le solde ne change pas');

		$ePassCanceled = PassLib::getById($ePass['id'], ['status', 'canceledAt']);
		$this->assertEquals(Pass::CANCELED, $ePassCanceled['status'], 'résilié comme à la résiliation, et non terminé');
		$this->assertTrue($ePassCanceled['canceledAt'] !== NULL, 'avec sa date de résiliation');

	}

	/**
	 * 100 € en 6 livraisons, la 2e et la 5e annulées : la fiche dit ce que la cagnotte débitera, les parts des quatre
	 * livraisons restantes (16,66 € les 1re, 3e et 4e, 16,70 € la 6e), sur 4 livraisons. La vente garde son prix.
	 */
	public function testRecordExcludesCanceledDeliveries(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer(['price' => 100.0, 'deliveries' => 6]));

		$this->assertTrue($this->cancel($ePass, 2));
		$this->assertTrue($this->cancel($ePass, 5));

		$ePassRecord = $this->getRecordData($ePass);

		$this->assertEquals([4, 66.68], [$ePassRecord['deliveriesKept'], $ePassRecord['walletTotal']], 'les livraisons annulées sortent du nombre et du montant');
		$this->assertEquals(round(DeliveryLib::getCumulatedByPositions($ePass, [1, 3, 4, 6]), 2), round($ePassRecord['walletTotal'], 2), 'le montant est la lecture unique des parts');
		$this->assertEquals(100.0, $this->getSale($ePass)['priceIncludingVat'], 'la vente garde son prix');

	}

	/**
	 * Toutes les livraisons annulées, la fiche ne compte plus aucune livraison : elle ne dit ni « À venir 0 sur 0 » ni
	 * « Réglé 0,00 € sur 0,00 € » (`PassUi::getRecord()`). Une livraison faite reste comptée. Une part débitée puis
	 * remise à livrer avant l'annulation revient à la cagnotte (`PassLib::refundWallet()`).
	 */
	public function testRecordWithoutDeliveryKept(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer(['deliveries' => 2]));

		$this->assertEquals(2, $this->getRecordData($ePass)['deliveriesKept'], 'témoin, aucune annulée');

		$this->assertTrue($this->cancel($ePass, 1));
		$this->assertTrue($this->cancel($ePass, 2));

		$ePassRecord = $this->getRecordData($ePass);
		$this->assertEquals([0, 0.0], [$ePassRecord['deliveriesKept'], $ePassRecord['walletTotal']], 'toutes annulées, aucune livraison comptée');

		$ePassDone = $this->subscribeWallet($this->createWalletOffer(['deliveries' => 2]), $this->createCustomer());

		$this->assertTrue($this->done($ePassDone, 1));
		$this->assertTrue($this->cancel($ePassDone, 2));

		$this->assertEquals(1, $this->getRecordData($ePassDone)['deliveriesKept'], 'témoin, la livraison faite reste comptée');

		$eCustomerUndone = $this->createCustomer();
		$this->credit(25.0, $eCustomerUndone);

		$ePassUndone = $this->subscribeWallet($this->createWalletOffer(['deliveries' => 2]), $eCustomerUndone);

		$this->assertTrue($this->done($ePassUndone, 1));
		$this->assertTrue($this->undo($ePassUndone, 1));
		$this->assertTrue($this->cancel($ePassUndone, 1));
		$this->assertTrue($this->cancel($ePassUndone, 2));

		$ePassRecord = $this->getRecordData($ePassUndone);
		$this->assertEquals([0, 0.0, 25.0], [$ePassRecord['deliveriesKept'], $ePassRecord['paid'], $this->balance($eCustomerUndone)], 'toutes annulées, la part débitée avant « Remettre à livrer » revient à la cagnotte');

	}

	// Témoin : une livraison faite garde la vente de souscription, que sa part a réglée
	public function testCancelLastAfterDeliveryKeepsSale(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer(['deliveries' => 2]));
		$this->credit(25.0);

		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->cancel($ePass, 2));

		$this->assertTrue($this->getSale($ePass)['preparationStatus'] !== \selling\Sale::CANCELED, 'la souscription reste vendue');
		$this->assertEquals(Pass::CLOSED, PassLib::getById($ePass['id'])['status']);
		$this->assertEquals([15.0, 10.0], [$this->paid($ePass), $this->balance()]);

	}

	public function testRoute(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$eDelivery = $this->getDeliveries($ePass)->first();

		$this->runOpen(function() use($eDelivery) {

			$this->assertTrue($this->runPage('pass/delivery', 'doCancel', 'POST', ['id' => $eDelivery['id']]) instanceof \ReloadAction);
			$action = $this->runPage('pass/delivery', 'doCancel', 'POST', ['id' => $eDelivery['id']]);
			$this->assertTrue($action instanceof \FailAction, 'annulée, la livraison ne s\'annule plus : '.get_class($action));

		});

	}

	/**
	 * 100 € en 3 livraisons : 33,33 €, 33,33 € et 33,34 €, la dernière prenant le reste. La 2e annulée, la 1re et la 3e
	 * faites : la cagnotte débite 66,67 €, ce que la clôture lit livré, et non 66,66 €, le prix de deux livraisons
	 * comptées depuis la première.
	 */
	public function testDebitMatchesClosingWithCanceledMiddle(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer(['price' => 100.0, 'deliveries' => 3]));
		$this->credit(100.0);

		$this->assertTrue($this->cancel($ePass, 2));
		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->done($ePass, 3));

		$shares = DeliveryLib::getSharesAt($this->eStructure, [$ePass['id']], self::TODAY);

		$this->assertEquals(66.67, $shares[$ePass['id']]['deliveredTtc'], 'la clôture lit 33,33 € et 33,34 € livrés');
		$this->assertEquals(66.67, $this->paid($ePass), 'la cagnotte débite les parts des positions faites');
		$this->assertEquals(0.0, round($shares[$ePass['id']]['deliveredTtc'] - $this->paid($ePass), 2), 'aucun écart entre le débit et la clôture');

	}

	// Témoin : sans annulation, le débit reste le cumul des premières livraisons
	public function testDebitUnchangedWithoutCancel(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer(['price' => 100.0, 'deliveries' => 3]));
		$this->credit(100.0);

		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->done($ePass, 2));
		$this->assertEquals(66.66, $this->paid($ePass));

		$this->assertTrue($this->done($ePass, 3));
		$this->assertEquals(100.0, $this->paid($ePass));

		$this->assertEquals(100.0, DeliveryLib::getSharesAt($this->eStructure, [$ePass['id']], self::TODAY)[$ePass['id']]['deliveredTtc']);

	}

	/**
	 * 100 € en 6 livraisons : 16,66 € les cinq premières, 16,70 € la dernière. La 2e annulée, la 1re puis la 6e faites,
	 * la 3e, la 4e et la 5e à faire. La cagnotte couvre la 1re seulement : la 6e doit 16,70 €, sa part, et non 16,66 €,
	 * celle d'une deuxième livraison. Les paliers, le débit, la clôture, le panneau « Résilier », la fiche et le dû
	 * après résiliation lisent tous 33,36 €.
	 */
	public function testEveryReadingAgreesWithClosing(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer(['price' => 100.0, 'deliveries' => 6]));
		$this->credit(16.66);

		$this->assertTrue($this->cancel($ePass, 2));
		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->done($ePass, 6));

		$this->assertEquals([16.66, 0.0], [$this->paid($ePass), $this->balance()], 'la part de la 1re débitée, la 6e attend un crédit');

		$ePassPanel = PassLib::getById($ePass['id'], Pass::getSelection());
		PaymentLib::fill($ePassPanel);
		PassLib::fillCancel($ePassPanel);

		$this->assertEquals(16.70, $ePassPanel['cCancelEnd']->first()['effects']['walletDue'], 'le panneau « Résilier » annonce la part de la 6e');
		$this->assertEquals(16.70, $this->getRecordData($ePass)['walletDue'], 'la fiche aussi');

		$eSale = $this->getSale($ePass);
		$this->assertTrue(PaymentLib::acceptPaidAmount($eSale, 33.36), 'le palier des deux livraisons faites est celui du débit');
		$this->assertFalse(PaymentLib::acceptPaidAmount($eSale, 33.32), 'pas celui de deux livraisons comptées depuis la première');

		$this->credit(16.70);

		$shares = DeliveryLib::getSharesAt($this->eStructure, [$ePass['id']], self::TODAY);

		$this->assertEquals([33.36, 0.0], [$this->paid($ePass), $this->balance()], 'le crédit débite la part de la 6e');
		$this->assertEquals(0.0, round($shares[$ePass['id']]['deliveredTtc'] - $this->paid($ePass), 2), 'aucun écart entre le débit et la clôture');

		$this->assertTrue($this->runOpen(fn() => PassLib::cancel($this->getReason($ePass))), 'résilié');

		$eSale = $this->getSale($ePass);
		$this->assertTrue(PaymentLib::acceptPaidAmount($eSale, 33.36), 'résilié, l\'abonnement doit les parts de ses positions faites');
		$this->assertFalse(PaymentLib::acceptPaidAmount($eSale, 33.37), 'et rien au-delà');
		$this->assertEquals([33.36, 0.0], [$this->paid($ePass), $this->balance()], 'la résiliation ne débite ni ne rend rien');

	}

	public function testCumulatedByPositions(): void {

		$ePass = new Pass(['price' => 100.0, 'deliveries' => 3]);

		$this->assertEquals(0.0, DeliveryLib::getCumulatedByPositions($ePass, []));
		$this->assertEquals(66.66, DeliveryLib::getCumulatedByPositions($ePass, [1, 2]));
		$this->assertEquals(66.67, DeliveryLib::getCumulatedByPositions($ePass, [1, 3]));
		$this->assertEquals(100.0, DeliveryLib::getCumulatedByPositions($ePass, [1, 2, 3]));
		$this->assertEquals(DeliveryLib::getCumulated($ePass, 2), DeliveryLib::getCumulatedByPositions($ePass, [1, 2]), 'de 1 à n, la somme vaut le cumul');

	}

	private function cancel(Pass $ePass, int $position): bool {
		return $this->runOpen(fn() => DeliveryLib::cancel($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first()));
	}

	private function getReason(Pass $ePass): Pass {

		$cDeliveryDone = DeliveryLib::getByPass($ePass)->find(fn(Delivery $e) => $e['status'] === Delivery::DONE);

		return new Pass([
			'id' => $ePass['id'],
			'canceledReason' => 'Déménagement',
			'cancelEnd' => $cDeliveryDone->empty() ? 0 : $cDeliveryDone->last()['id'],
		]);

	}

	private function createCustomer(): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'firstName' => 'Lina',
			'lastName' => 'Roche',
			'email' => 'pass-wallet-delivery-cancel-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

}
?>
