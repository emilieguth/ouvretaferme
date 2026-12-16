<?php
namespace pass;

require_once __DIR__.'/CardProviderFixture.php';

/**
 * « Remettre à livrer » sur un abonnement résilié (lot S4-c3) : seulement la livraison dont le marquage l'a clos, la
 * dernière faite, gardée par la résiliation (`Delivery::acceptUndoCanceled()`). L'abonnement revient en cours, résilié,
 * cette livraison à faire ; la facture finale, l'avoir des livraisons annulées et la carte arrêtée ne bougent pas, et
 * la cagnotte retrouve son solde d'avant le marquage.
 *
 * La résiliation et le marquage datent tous deux de `NOW()` en base : dans un test, ils tombent dans la même seconde, et
 * la résiliation se recule d'un jour par `cancelBefore()`, comme elle l'est dans la vie, avant le marquage.
 *
 * Lancement : dev/test package=pass file=UndoCanceled
 */
class UndoCanceledTest extends WalletFixtureTest {

	const SUBSCRIBED = '2026-12-01';
	const CANCELED_AT = '2026-12-04 10:00:00';

	// Le geste ouvert remet l'abonnement en cours, résilié, la livraison à faire, et rien d'autre ne bouge
	public function testUndo(): void {

		$ePass = $this->createCanceledCount();

		$invoices = $this->getInvoices();
		$this->assertTrue($invoices !== [], 'décor : la facture et l\'avoir de la résiliation');

		$this->assertTrue($this->done($ePass, 1), 'décor : la dernière livraison prise, marquée');
		$this->assertEquals(Pass::CANCELED, PassLib::getById($ePass['id'])['status'], 'décor : son marquage clôt le résilié');

		$eDelivery = $this->getUndoable($ePass, 1);
		$this->assertEquals([TRUE, FALSE], [$eDelivery->acceptUndo(), $eDelivery->acceptUpdateDate()], 'ouvert, et « Corriger la date » reste fermée');

		$this->assertTrue($this->undo($ePass, 1), 'remise à livrer');

		$ePassRead = PassLib::getById($ePass['id']);
		$eDeliveryRead = $this->getPosition($ePass, 1);

		$this->assertEquals([Pass::ACTIVE, self::CANCELED_AT], [$ePassRead['status'], $ePassRead['canceledAt']], 'en cours, résiliation gardée');
		$this->assertEquals([Delivery::PLANNED, \selling\Sale::CONFIRMED], [$eDeliveryRead['status'], \selling\SaleLib::getById($eDeliveryRead['sale']['id'])['preparationStatus']], 'la livraison à faire, sa vente confirmée');
		$this->assertEquals($invoices, $this->getInvoices(), 'facture finale et avoir inchangés');

		$this->assertTrue($this->done($ePass, 1), 'refaite');
		$this->assertEquals(Pass::CANCELED, PassLib::getById($ePass['id'])['status'], 'elle le ramène à résilié');

	}

	// Cagnotte : le solde mesuré avant le marquage, après, après la remise ; remise rejouée, part rendue une fois
	public function testWallet(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(30.0);

		$this->assertTrue($this->done($ePass, 1));
		$this->cancelAfter($ePass, 2);

		$before = $this->balance();

		$this->assertTrue($this->done($ePass, 2), 'décor : la dernière livraison prise, marquée');
		$this->assertEquals([Pass::CANCELED, round($before - 5.0, 2)], [PassLib::getById($ePass['id'])['status'], $this->balance()], 'résilié, sa part débitée');

		$this->assertTrue($this->undo($ePass, 2), 'remise à livrer');
		$this->assertEquals([Pass::ACTIVE, $before], [PassLib::getById($ePass['id'])['status'], $this->balance()], 'en cours, la part revenue au centime');

		$this->assertFalse($this->undo($ePass, 2), 'rejouée : la livraison est à faire');
		$this->assertEquals($before, $this->balance(), 'la part ne revient qu\'une fois');

	}

	// La carte arrêtée par la résiliation le reste, et la passe de nuit ne retire pas celle d'un abonnement remis
	public function testCard(): void {

		$ePass = $this->createCanceledCount(card: TRUE);

		$card = $this->getCard($ePass);
		$this->assertTrue($card['cardStoppedAt'] !== NULL, 'décor : la résiliation a arrêté la carte');

		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->undo($ePass, 1));
		$this->assertEquals($card, $this->getCard($ePass), 'la carte telle qu\'avant le marquage');

		// Une carte posée après la résiliation (`Pass::acceptCard()`), encore active : la passe de nuit l'a lue résiliée.
		// Sans PassLib : la pose passe par le prestataire, que ce test n'appelle pas, et `build()` n'a rien à juger ici
		Pass::model()->update($ePass, ['cardStoppedAt' => NULL]);

		$this->assertFalse(PassLib::stopCard(PassLib::getById($ePass['id'], Pass::getSelection()), ifCanceled: TRUE), 'remis en cours : rien d\'arrêté');
		$this->assertEquals(NULL, $this->getCard($ePass)['cardStoppedAt'], 'la carte reste');

		$this->assertTrue($this->done($ePass, 1), 'refaite, il redevient résilié');
		$this->assertTrue(PassLib::stopCard(PassLib::getById($ePass['id'], Pass::getSelection()), ifCanceled: TRUE), 'témoin : résilié, la carte s\'arrête');

	}

	/**
	 * La passe de nuit retire toujours la carte d'un abonnement en cours dont toutes les échéances sont réglées : la
	 * relecture du statut ne vaut que pour celui qu'elle a lu résilié avec une échéance non réglée (`stopCard()`).
	 */
	public function testForgetCardsPaid(): void {

		CardProviderFixture::install();

		try {

			$this->setClock(self::TODAY);

			$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 4]), ['startAt' => NULL] + $this->getPaid(self::TODAY));

			// Sans PassLib : la carte enregistrée chez le prestataire de test, sans formulaire à vérifier
			Pass::model()->update($ePass, ['cardExternalId' => 'seti_carte'.$ePass['id']]);

			$this->runOpen(fn() => PassLib::forgetCards());

			$this->assertEquals([Pass::ACTIVE, NULL], [PassLib::getById($ePass['id'])['status'], $this->getCard($ePass)['cardExternalId']], 'en cours, tout réglé : la carte retirée chez le prestataire');

		} finally {
			CardProviderFixture::uninstall();
		}

	}

	/**
	 * Ce qui reste fermé, sur un carnet réglé par la cagnotte, dont le réglé ne ferme rien (`paidAcceptedActive`) :
	 * chaque refus tient à sa seule condition.
	 */
	public function testRefused(): void {

		// Résilié tout de suite : aucune livraison faite après la résiliation
		$ePass = $this->createCanceledWallet(0);
		$this->assertEquals(Pass::CANCELED, PassLib::getById($ePass['id'])['status'], 'décor : résilié tout de suite');
		$this->assertFalse($this->getUndoable($ePass, 1)->acceptUndo(), 'résilié tout de suite : fermé');

		// La livraison qui n'est pas la dernière faite, et la résiliation à la seconde du marquage
		$ePass = $this->createCanceledWallet(2);
		$this->assertTrue($this->done($ePass, 2));
		$this->assertEquals([FALSE, TRUE], [$this->getUndoable($ePass, 1)->acceptUndo(), $this->getUndoable($ePass, 2)->acceptUndo()], 'seule la dernière faite s\'ouvre');

		$doneAt = $this->getPosition($ePass, 2)['doneAt'];

		// Sans PassLib : une résiliation datée à la seconde du marquage, que `NOW()` seul écrit et qu'aucun formulaire ne pose
		Pass::model()->update($ePass, ['canceledAt' => $doneAt]);
		$this->assertFalse($this->getUndoable($ePass, 2)->acceptUndo(), 'résilié à la seconde du marquage : fermé');
		Pass::model()->update($ePass, ['canceledAt' => self::CANCELED_AT]);

		// Deux marquages à la même seconde : la position départage. Sans DeliveryLib : `doneAt` vient de `NOW()`, aucun
		// formulaire ne le pose
		Delivery::model()->update($this->getPosition($ePass, 1), ['doneAt' => $doneAt]);
		$this->assertEquals([FALSE, TRUE], [$this->getUndoable($ePass, 1)->acceptUndo(), $this->getUndoable($ePass, 2)->acceptUndo()], 'même seconde : la plus grande position');

		// Sans CustomerLib : la fiche passée pro, ce que l'étape `category.pass` laisse faire sur un abonnement clos
		\selling\Customer::model()->update($this->getCustomer(), ['type' => \selling\Customer::PRO]);
		$this->assertFalse($this->getUndoable($ePass, 2)->acceptUndo(), 'client devenu pro : fermé');
		\selling\Customer::model()->update($this->getCustomer(), ['type' => \selling\Customer::PRIVATE]);

		// Le carnet suivant pris, deux livraisons faites : la formule d'`acceptUndoState()` l'admettrait
		$ePassNext = $this->subscribeWallet($this->loadOffer($ePass['offer']));
		$this->assertTrue($ePassNext['id'] > $ePass['id'], 'décor : le carnet suivant');
		$this->assertFalse($this->getUndoable($ePass, 2)->acceptUndo(), 'carnet suivant pris : fermé');

	}

	// Hors cagnotte, un réglé que la règle d'un abonnement en cours refuse ferme le geste
	public function testPaidRefused(): void {

		$ePass = $this->createCanceledCount();
		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->getUndoable($ePass, 1)->acceptUndo(), 'témoin : ouvert');

		$ePayment = \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereSale($ePass['sale'])
			->whereStatus(\payment\Payment::PAID)
			->get();

		// Sans PaymentLib : un règlement modifié en place, que la règle d'un abonnement en cours refuse
		\payment\Payment::model()->update($ePayment, ['amountIncludingVat' => 1.23]);
		$this->assertFalse($this->getUndoable($ePass, 1)->acceptUndo(), 'réglé modifié : fermé');

		// Sans PaymentLib : le montant d'origine reposé
		\payment\Payment::model()->update($ePayment, ['amountIncludingVat' => $ePayment['amountIncludingVat']]);

		// Sans PaymentLib : le règlement de la souscription attend son paiement, rien de réglé, ce qu'un abonnement en
		// cours admet ; puis un règlement en ligne arrive payé après le marquage, d'un montant qu'il refuse
		\payment\Payment::model()->update($ePayment, ['status' => \payment\Payment::NOT_PAID]);
		$this->assertTrue($this->getUndoable($ePass, 1)->acceptUndo(), 'rien de réglé : ouvert');

		$ePaymentAfter = clone $ePayment;
		unset($ePaymentAfter['id']);
		$ePaymentAfter['amountIncludingVat'] = 1.23;
		$ePaymentAfter['status'] = \payment\Payment::PAID;

		// Sans PaymentLib : le prestataire écrit ce règlement, que le test pose tel quel, sans formulaire à vérifier
		\payment\Payment::model()->insert($ePaymentAfter);
		$this->assertFalse($this->getUndoable($ePass, 1)->acceptUndo(), 'règlement payé après : fermé');

	}

	/**
	 * Le cas admis le 08/12 : résilié en gardant A et B, A faite, puis B annulée. Rien ne le distingue
	 * du marquage de la dernière : la remise de A le rend en cours, résilié, A à faire, B toujours annulée, et l'avoir ne
	 * bouge pas.
	 */
	public function testDoneThenCanceled(): void {

		$ePass = $this->createCanceledCount(end: 2);

		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->runOpen(fn() => DeliveryLib::cancel($this->getPosition($ePass, 2))), 'décor : B annulée');
		$this->assertEquals(Pass::CANCELED, PassLib::getById($ePass['id'])['status'], 'décor : résilié');

		$invoices = $this->getInvoices();

		$this->assertTrue($this->undo($ePass, 1), 'A remise à livrer');
		$this->assertEquals(
			[Pass::ACTIVE, self::CANCELED_AT, Delivery::PLANNED, Delivery::CANCELED],
			[PassLib::getById($ePass['id'])['status'], PassLib::getById($ePass['id'])['canceledAt'], $this->getPosition($ePass, 1)['status'], $this->getPosition($ePass, 2)['status']],
			'en cours, résilié, A à faire, B annulée'
		);
		$this->assertEquals($invoices, $this->getInvoices(), 'l\'avoir de B ne bouge pas');

	}

	/**
	 * Résilié sans `canceledAt`, avec des livraisons à faire : aucun chemin du produit ne l'écrit, la base de dev en
	 * garde un reste de relecture. Le marquage d'une livraison ne le rouvre pas : seule la remise passe un résilié en
	 * cours (`PassLib::updateStatus()`). Son annulation, fermée à un résilié avant toute écriture (`acceptCancel()`),
	 * reste ici en non-régression.
	 */
	public function testCanceledWithoutDate(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 4]), $this->getPaid(self::TODAY));

		// Sans PassLib : l'état que la résiliation n'écrit jamais, `canceledAt` posé avec le statut (`PassLib::cancel()`)
		Pass::model()->update($ePass, ['status' => Pass::CANCELED]);

		$this->assertTrue($this->done($ePass, 1), 'décor : livraison marquée');
		$this->assertEquals(Pass::CANCELED, PassLib::getById($ePass['id'])['status'], 'marquée, il reste résilié');

		$this->assertFalse($this->runOpen(fn() => DeliveryLib::cancel($this->getPosition($ePass, 2))), 'l\'annulation, réservée à un abonnement en cours, ne passe pas');
		$this->assertEquals(Pass::CANCELED, PassLib::getById($ePass['id'])['status'], 'il reste résilié');

	}

	// La fiche, la liste d'une date et la page de la vente se rendent sur le résilié, et la vente ouvre le geste
	public function testPages(): void {

		$ePass = $this->createCanceledCount();
		$this->assertTrue($this->done($ePass, 1));

		$this->setAdminOnline();

		$ePassRecord = $this->getRecordData($ePass);
		$this->assertEquals(Pass::CANCELED, $ePassRecord['status'], 'la fiche se prépare');

		$eDelivery = $this->getPosition($ePass, 1);

		$data = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'date', 'GET', ['structure' => (string)$this->eStructure['id'], 'date' => $eDelivery['date']])));
		$eDeliveryList = $data->cDelivery->find(fn(Delivery $e) => $e->is($eDelivery))->first();
		$this->assertTrue($eDeliveryList !== NULL and $eDeliveryList->acceptUndo(), 'la liste de la date ouvre le geste');

		$eDeliverySale = $this->runOpen(fn() => DeliveryLib::getForSale(\selling\SaleLib::getById($eDelivery['sale']['id'])));
		$this->assertTrue($eDeliverySale->acceptUndo(), 'la page de la vente ouvre le geste');

	}

	/**
	 * Le panneau de « Remettre à livrer » dit que l'abonnement reprend quand il est résilié, d'après le statut que sa
	 * page lit, et ne le dit pas sur un abonnement en cours.
	 */
	public function testPanel(): void {

		$ePassCanceled = $this->createCanceledCount();
		$this->assertTrue($this->done($ePassCanceled, 1));

		$ePassActive = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 4]), $this->getPaid(self::TODAY));
		$this->assertTrue($this->done($ePassActive, 1));

		$this->setAdminOnline();

		$statuses = [];

		foreach([$ePassCanceled, $ePassActive] as $ePass) {
			$data = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'undo', 'GET', ['id' => (string)$this->getPosition($ePass, 1)['id']])));
			$statuses[] = $data->e['pass']['status'];
		}

		$this->assertEquals([Pass::CANCELED, Pass::ACTIVE], $statuses, 'le panneau lit le résilié et l\'abonnement en cours');

	}

	/**
	 * Un carnet de quatre paniers réglé à la souscription le 1er, résilié après la livraison `$end` la veille du jour,
	 * et qui garde ses livraisons jusqu'à elle. `$card` pose une carte avant la résiliation.
	 */
	private function createCanceledCount(int $end = 1, bool $card = FALSE): Pass {

		// Souscrit avant le jour du marquage : « Corriger la date » aurait une autre date à proposer
		$this->setClock(self::SUBSCRIBED);

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 4]), ['startAt' => NULL] + $this->getPaid(self::SUBSCRIBED));

		$this->setClock(self::TODAY);

		if($card) {
			// Sans PassLib : la carte enregistrée chez le prestataire, que ce test n'appelle pas
			Pass::model()->update($ePass, ['cardExternalId' => 'seti_carte'.$ePass['id']]);
		}

		$this->cancelAfter($ePass, $end);

		return $ePass;

	}

	/**
	 * Un carnet de six paniers réglé par la cagnotte, sa première livraison faite, résilié après la livraison `$end` la
	 * veille du jour : après la première, il est résilié tout de suite.
	 */
	private function createCanceledWallet(int $end): Pass {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(30.0);

		$this->assertTrue($this->done($ePass, 1));

		if($end === 0) {
			$this->assertTrue($this->runOpen(fn() => PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => NULL, 'cancelEnd' => $this->getPosition($ePass, 1)['id']]))));
		} else {
			$this->cancelAfter($ePass, $end);
		}

		return $ePass;

	}

	private function cancelAfter(Pass $ePass, int $end): void {

		$this->assertTrue($this->runOpen(fn() => PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => NULL, 'cancelEnd' => $this->getPosition($ePass, $end)['id']]))), 'décor : résilié après la livraison '.$end);
		$this->assertEquals(Pass::ACTIVE, PassLib::getById($ePass['id'])['status'], 'décor : il garde des livraisons');

		// Sans PassLib : la résiliation date de `NOW()`, reculée avant le marquage qui suit (voir l'en-tête)
		Pass::model()->update($ePass, ['canceledAt' => self::CANCELED_AT]);

	}

	// La livraison comme la fiche la lit pour « Remettre à livrer » (`PassLib::fillRenew()`)
	private function getUndoable(Pass $ePass, int $position): Delivery {

		$eDelivery = $this->getPosition($ePass, $position);
		$this->runOpen(fn() => PassLib::fillRenew($eDelivery['pass']));

		return $eDelivery;

	}

	private function getPosition(Pass $ePass, int $position): Delivery {
		return $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first();
	}

	private function getCard(Pass $ePass): array {
		return PassLib::getById($ePass['id'], ['cardExternalId', 'cardStoppedAt'])->extracts(['cardExternalId', 'cardStoppedAt']);
	}

	// Les factures et avoirs du client du décor, montants compris
	private function getInvoices(): array {

		return \selling\Invoice::model()
			->select(['id', 'priceIncludingVat', 'status'])
			->whereCustomer($this->getCustomer())
			->sort(['id' => SORT_ASC])
			->getCollection()
			->makeArray(fn(\selling\Invoice $e) => [$e['id'], $e['priceIncludingVat'], $e['status']]);

	}

}
?>
