<?php
namespace pass;

/**
 * « Marquer livrée » rejouable, depuis la fiche d'un abonnement et la liste d'une date (`DeliveryLib::doneOnce()`,
 * route `delivery:doDone`) : un second geste sur une livraison faite n'écrit rien, une livraison faite ou annulée par un
 * autre geste entre la lecture et le verrou se dit sur l'état relu, et une vente née entre-temps par « Créer les
 * ventes » porte la livraison.
 *
 * Décor : un carnet de six paniers réglé par la cagnotte, 2,70 € la part, et un abonnement du jeudi dont la livraison
 * du 26 novembre n'est pas faite quand vient celle du 3 décembre, la forme de 26371 en dev. Un exercice clos se lit
 * sur la structure de référence (`ClosedYear`), où une livraison se date en 2025 par une écriture directe.
 *
 * Lancement : dev/test package=pass file=DeliveryDoneOnce
 */
class DeliveryDoneOnceTest extends WalletFixtureTest {

	const DATE = '2026-12-03';
	const CLOSED = '2025-12-20';

	// R1a : déjà faite, rien ne s'écrit, pas même une lecture
	public function testAlreadyDone(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer(['price' => 16.2]));
		$this->credit(9.6);

		$this->assertTrue($this->done($ePass, 1), 'décor : le premier panier fait');

		$eDelivery = $this->getPosition($ePass, 1);
		$balance = $this->balance();

		$this->setClock(self::TODAY.' 18:00:00');

		$this->assertEquals(0, $this->countQueries(fn() => $this->assertTrue($this->runOpen(fn() => DeliveryLib::doneOnce($eDelivery)), 'déjà faite : réussi')), 'aucune requête');
		$this->assertEquals([$eDelivery['doneAt'], $balance], [$this->getPosition($ePass, 1)['doneAt'], $this->balance()], 'ni l\'heure ni la cagnotte ne bougent');

	}

	// R1b : lue à faire, faite par un autre geste avant le sien, elle est faite une fois
	public function testDoneMeanwhile(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer(['price' => 16.2]));
		$this->credit(9.6);

		$eDelivery = $this->getPosition($ePass, 1);

		$this->assertTrue($this->runOpen(fn() => DeliveryLib::done($this->getPosition($ePass, 1))), 'un autre onglet la marque');
		$this->assertTrue($this->runOpen(fn() => DeliveryLib::doneOnce($eDelivery)), 'le second geste réussit');

		$this->assertEquals([Delivery::DONE, 1, 6.9], [$this->getPosition($ePass, 1)['status'], $this->countSales($ePass), $this->balance()], 'une vente, un seul débit de 2,70 €');

	}

	// R1c et R2 : annulée entre la lecture et le verrou, le refus se choisit sur l'état relu ; annulée lue, rien ne s'écrit
	public function testCanceledMeanwhile(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer(['price' => 16.2]));
		$this->credit(9.6);

		$eDelivery = $this->getPosition($ePass, 1);

		$this->assertTrue($this->runOpen(fn() => DeliveryLib::cancel($this->getPosition($ePass, 1))), 'décor : annulée ailleurs');

		$this->assertFalse($this->runOpen(fn() => DeliveryLib::doneOnce($eDelivery)), 'refusé');
		$this->assertEquals(Delivery::CANCELED, $eDelivery['status'], 'l\'élément porte l\'état relu');

		$eDeliveryCanceled = $this->getPosition($ePass, 1);

		$this->assertEquals(0, $this->countQueries(fn() => $this->assertFalse($this->runOpen(fn() => DeliveryLib::doneOnce($eDeliveryCanceled)), 'annulée lue : refusé')), 'sans passer par done()');
		$this->assertEquals([0, 9.6], [$this->countSales($ePass), $this->balance()], 'ni vente ni débit');

	}

	/**
	 * R2b : la vente née entre la lecture et le verrou par « Créer les ventes », la livraison passe par elle sous le
	 * verrou de `done()`, sans seconde vente.
	 */
	public function testSaleBornMeanwhile(): void {

		$this->setClock('2026-11-20');

		$ePass = $this->subscribe($this->createOffer(['name' => 'Panier du jeudi', 'deliveries' => 4, 'weekday' => 4]), ['startAt' => self::DATE] + $this->getPaid('2026-11-20'));

		$this->setClock(self::DATE);

		$eDelivery = $this->getPosition($ePass, 1);
		$this->assertTrue($eDelivery['sale']->empty(), 'décor : lue sans vente');

		$this->runOpen(fn() => DeliveryLib::createSales($this->eStructure, self::DATE));
		$eSaleBorn = $this->getPosition($ePass, 1)['sale'];
		$this->assertTrue($eSaleBorn->notEmpty(), 'décor : « Créer les ventes » l\'a fait naître');

		$this->assertTrue($this->runOpen(fn() => DeliveryLib::doneOnce($eDelivery)), 'faite');

		$eDeliveryDone = $this->getPosition($ePass, 1);

		$this->assertEquals([Delivery::DONE, 1, \selling\Sale::DELIVERED], [$eDeliveryDone['status'], $this->countSales($ePass), \selling\SaleLib::getById($eDeliveryDone['sale']['id'])['preparationStatus']], 'par la vente née, livrée, une seule');
		$this->assertTrue($eDeliveryDone['sale']->is($eSaleBorn), 'la vente née, pas celle construite avant le verrou');

	}

	/**
	 * R15 : la fiche et la liste d'une date passent par `doneOnce()`. Déjà faite, la route recharge sans rien écrire ;
	 * annulée ailleurs, elle le dit ; date à venir, elle le dit.
	 */
	public function testRecordRoute(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer(['price' => 16.2]));
		$this->credit(9.6);

		$this->setAdminOnline();

		$eDelivery = $this->getPosition($ePass, 1);

		$this->assertTrue($this->doDone($eDelivery) instanceof \ViewAction, 'marquée');
		$this->assertTrue($this->doDone($eDelivery) instanceof \ViewAction, 'second clic : la fiche se recharge');
		$this->assertEquals([1, 6.9], [$this->countSales($ePass), $this->balance()], 'une vente, un seul débit');

		$eDeliveryCanceled = $this->getPosition($ePass, 2);
		$this->assertTrue($this->runOpen(fn() => DeliveryLib::cancel($this->getPosition($ePass, 2))), 'décor : la 2e annulée ailleurs');

		$action = $this->doDone($eDeliveryCanceled);
		$this->assertTrue($action instanceof \FailAction and $action->getFailWatch()->has('Delivery::doneCanceled'), 'annulée : '.get_class($action));

		$eDeliveryFuture = $this->getPosition($this->subscribe($this->createOffer(['deliveries' => 4, 'weekday' => 4]), ['startAt' => '2026-12-10'] + $this->getPaid(self::TODAY)), 1);

		$action = $this->doDone($eDeliveryFuture);
		$this->assertTrue($action instanceof \FailAction and $action->getFailWatch()->has('Delivery::future'), 'à venir : '.get_class($action));

	}

	// R15 : le refus de l'exercice clos sur la fiche
	public function testRecordRouteFrozen(): void {

		if($this->requireClosedYear() === FALSE) {
			return;
		}

		$ePass = $this->createLate();
		$this->setDate($this->getPosition($ePass, 1), self::CLOSED);

		$this->setAdminOnline();

		$action = $this->doDone($this->getPosition($ePass, 1));
		$this->assertTrue($action instanceof \FailAction and $action->getFailWatch()->has('Delivery::frozen'), 'exercice clos : '.get_class($action));

	}

	// L'abonnement du jeudi dont le 26 novembre n'est pas fait le 3 décembre
	private function createLate(): Pass {

		$this->setClock('2026-11-20');

		$ePass = $this->subscribe($this->createOffer(['name' => 'Panier du jeudi', 'deliveries' => 4, 'weekday' => 4]), ['startAt' => '2026-11-26'] + $this->getPaid('2026-11-20'));

		$this->setClock(self::DATE.' 10:00:00');

		$this->assertEquals(['2026-11-26', self::DATE], [$this->getPosition($ePass, 1)['date'], $this->getPosition($ePass, 2)['date']], 'décor : le 26 et le 3');

		return $ePass;

	}

	private function doDone(Delivery $eDelivery): \Action {
		return $this->runOpen(fn() => $this->runPage('pass/delivery', 'doDone', 'POST', ['id' => $eDelivery['id']]));
	}

	private function requireClosedYear(): bool {

		$this->setClock('2026-11-29 10:00:00');

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate(self::CLOSED, \financialYear\FinancialYearLib::getAll());

		return $this->assertDecorPresent(
			$eFinancialYear->notEmpty() and $eFinancialYear->isClosed() and $this->eStructure->hasAccounting(),
			'la structure '.static::STRUCTURE.' porte un exercice clos le '.self::CLOSED
		);

	}

	private function setDate(Delivery $eDelivery, string $date): void {

		// Sans DeliveryLib : une livraison datée d'un exercice clos est l'état que le produit refuse d'écrire
		Delivery::model()->update($eDelivery, ['date' => $date]);

	}

	private function getPosition(Pass $ePass, int $position): Delivery {
		return $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first();
	}

	private function countSales(Pass $ePass): int {

		return Delivery::model()
			->wherePass($ePass)
			->where('sale IS NOT NULL')
			->count();

	}

}
?>
