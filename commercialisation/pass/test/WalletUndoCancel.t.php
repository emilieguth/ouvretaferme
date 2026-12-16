<?php
namespace pass;

/**
 * Sur un abonnement réglé par la cagnotte, le réglé égale toujours les parts des livraisons faites : « Remettre à
 * livrer » rend tout de suite la part de la livraison (`DeliveryLib::undo()`, `PassLib::refundWallet()`), « Marquer
 * livrée » la redébite quand elle est refaite, et l'annulation ou la résiliation ne rendent plus rien de cette part.
 * Elles rendent seulement ce que la cagnotte a réglé au-delà des livraisons faites, le reste d'une livraison remise à
 * livrer avant que « Remettre à livrer » rende sa part.
 *
 * Lancement : dev/test package=pass file=WalletUndoCancel
 */
class WalletUndoCancelTest extends WalletFixtureTest {

	public function testUndoRefundsThenCancelRefundsNothing(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(25.0);

		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->done($ePass, 2));
		$this->assertEquals([10.0, 15.0], [$this->paid($ePass), $this->balance()], 'deux livraisons faites, deux parts débitées');

		$this->assertTrue($this->undo($ePass, 2));
		$this->assertEquals([5.0, 20.0], [$this->paid($ePass), $this->balance()], 'remise à livrer, sa part revient');

		$this->assertTrue($this->cancel($ePass, 2));
		$this->assertEquals([5.0, 20.0], [$this->paid($ePass), $this->balance()], 'annulée ensuite, rien de plus ne revient, l\'autre reste réglée');
		$this->assertEquals(Pass::ACTIVE, PassLib::getById($ePass['id'])['status']);

	}

	public function testUndoneRedoneDebitsAgain(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(25.0);

		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->undo($ePass, 1));
		$this->assertEquals([0.0, 25.0], [$this->paid($ePass), $this->balance()], 'remise à livrer, sa part revient');

		$this->assertTrue($this->done($ePass, 1));
		$this->assertEquals([5.0, 20.0], [$this->paid($ePass), $this->balance()], 'refaite, la livraison se redébite une fois');

	}

	public function testTerminateAfterUndoRefundsNothing(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(25.0);

		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->done($ePass, 2));
		$this->assertTrue($this->undo($ePass, 2));
		$this->assertEquals([5.0, 20.0], [$this->paid($ePass), $this->balance()], 'remise à livrer, sa part revient');

		$this->assertTrue($this->runOpen(fn() => PassLib::cancel($this->getReason($ePass))), 'résilié');

		$this->assertEquals([5.0, 20.0], [$this->paid($ePass), $this->balance()], 'résilié, rien de plus ne revient, la livraison faite reste réglée');

	}

	public function testTerminateAfterUndoNothingTaken(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(25.0);

		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->undo($ePass, 1));

		$this->assertTrue($this->runOpen(fn() => PassLib::cancel($this->getReason($ePass))), 'résilié');

		$this->assertEquals([0.0, 25.0], [$this->paid($ePass), $this->balance()], 'la cagnotte revient à son solde d\'avant le débit');
		$this->assertEquals(\selling\Sale::CANCELED, $this->getSale($ePass)['preparationStatus'], 'rien de pris : la souscription s\'annule');

	}

	public function testLegacyUndoneCancelRefundsOnce(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(25.0);

		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->done($ePass, 2));
		$this->undoLegacy($ePass, 2);
		$this->assertEquals([10.0, 15.0], [$this->paid($ePass), $this->balance()], 'remise à livrer avant le lot, sa part restait réglée');

		$this->assertTrue($this->cancel($ePass, 2));
		$this->assertEquals([5.0, 20.0], [$this->paid($ePass), $this->balance()], 'annulée, l\'excédent revient');

		$this->assertTrue($this->cancel($ePass, 3));
		$this->assertEquals([5.0, 20.0], [$this->paid($ePass), $this->balance()], 'une seconde annulation ne rend rien de plus');

	}

	public function testLegacyUndoneTerminateRefunds(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(25.0);

		$this->assertTrue($this->done($ePass, 1));
		$this->undoLegacy($ePass, 1);

		$this->assertTrue($this->runOpen(fn() => PassLib::cancel($this->getReason($ePass))), 'résilié');

		$this->assertEquals([0.0, 25.0], [$this->paid($ePass), $this->balance()], 'résilié, l\'excédent revient');

	}

	public function testPanelsSayRefund(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(25.0);

		$this->assertTrue($this->done($ePass, 1));
		$this->assertTrue($this->done($ePass, 2));

		$data = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'undo', 'GET', ['id' => (string)$this->getDelivery($ePass, 2)['id']])));
		$this->assertEquals(5.0, $data->e['pass']['walletRefunded'], 'le panneau « Remettre à livrer » dit la part qui revient');

		$this->assertTrue($this->undo($ePass, 2));

		$data = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'cancel', 'GET', ['id' => (string)$this->getDelivery($ePass, 2)['id']])));
		$this->assertEquals(0.0, $data->e['pass']['walletRefunded'], 'l\'annulation n\'a plus rien à rendre');

		$this->undoLegacy($ePass, 1);

		$data = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'cancel', 'GET', ['id' => (string)$this->getDelivery($ePass, 1)['id']])));
		$this->assertEquals(5.0, $data->e['pass']['walletRefunded'], 'l\'annulation dit l\'excédent d\'avant le lot');

		$ePassCancel = PassLib::getById($ePass['id']);
		PaymentLib::fill($ePassCancel);
		PassLib::fillCancel($ePassCancel);

		$this->assertEquals(5.0, $ePassCancel['cCancelEnd']->first()['effects']['walletRefunded'], 'la résiliation aussi');

	}

	/**
	 * L'état qu'a laissé « Remettre à livrer » avant ce lot : la livraison revenue à faire, sa part restée réglée.
	 */
	private function undoLegacy(Pass $ePass, int $position): void {

		$eDelivery = $this->getDelivery($ePass, $position);
		$eDelivery->merge([
			'status' => Delivery::PLANNED,
			'doneAt' => NULL,
			'doneBy' => new \user\User(),
		]);

		// Écriture directe : `DeliveryLib::undo()` rend désormais la part, et le test pose l'état qu'il laissait avant
		Delivery::model()
			->select(['status', 'doneAt', 'doneBy'])
			->update($eDelivery);

	}

	private function getDelivery(Pass $ePass, int $position): Delivery {
		return $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first();
	}

	private function cancel(Pass $ePass, int $position): bool {
		return $this->runOpen(fn() => DeliveryLib::cancel($this->getDelivery($ePass, $position)));
	}

	private function getReason(Pass $ePass): Pass {

		$cDeliveryDone = DeliveryLib::getByPass($ePass)->find(fn(Delivery $e) => $e['status'] === Delivery::DONE);

		return new Pass([
			'id' => $ePass['id'],
			'canceledReason' => 'Déménagement',
			'cancelEnd' => $cDeliveryDone->empty() ? 0 : $cDeliveryDone->last()['id'],
		]);

	}

}
?>
