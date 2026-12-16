<?php
namespace pass;

/**
 * Le filtre « Reste dû » de la console (`/ferme/{id}/abonnements?filter=owed`, `PassLib::getOwed()`) : il garde les
 * abonnés qui doivent déjà quelque chose, terminés et résiliés compris, chacun avec son reste dû (`owed`, posé par
 * `PaymentLib::fillLate()`), et leur total. Une échéance à venir n'est pas une dette, et un abonnement clos qui ne doit
 * rien reste hors de la console.
 *
 * Les offres : 30 € pour six livraisons à la demande, 5 € par livraison, faites le jour du geste.
 *
 * Lancement : dev/test package=pass file=OwedFilter
 */
class OwedFilterTest extends PassFixtureTest {

	// Rien de réglé, deux livraisons faites, résilié après la 2e : il doit les 10 € des deux livraisons
	public function testCanceledOwed(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL]);
		$this->doneDeliveries($ePass, 2);
		$this->assertTrue(PassLib::cancel($this->getReason($ePass, 2)), 'résilié');

		$data = $this->getConsoleData(TRUE);

		$this->assertTrue($data->cPassEnded->offsetExists($ePass['id']), 'le résilié qui doit est sous le filtre');
		$this->assertEquals(Pass::CANCELED, $data->cPassEnded[$ePass['id']]['status']);
		$this->assertEquals(10.0, $data->cPassEnded[$ePass['id']]['owed'], 'il doit ses deux livraisons');

		$this->assertFalse($this->getConsoleData(FALSE)->cPassEnded->offsetExists($ePass['id']), 'sans filtre, la console ne le lit pas');

	}

	// Réglé en entier, ses deux livraisons faites : terminé, il ne doit rien et reste introuvable
	public function testClosedSettledAbsent(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 2]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$this->doneDeliveries($ePass, 2);

		$this->assertEquals(Pass::CLOSED, PassLib::getById($ePass['id'])['status'], 'décor : terminé');

		$data = $this->getConsoleData(TRUE);

		$this->assertFalse($data->cPassEnded->offsetExists($ePass['id']), 'le terminé soldé est absent du filtre');

	}

	/**
	 * En trois fois, rien de réglé, une échéance par mois depuis l'ajout : le jour de l'ajout, aucune n'est passée et il
	 * ne doit rien, même s'il reste à régler ; quarante jours plus tard, il doit les deux premières, pas la troisième.
	 */
	public function testUpcomingNotOwed(): void {

		$eOffer = $this->createCountOffer();
		$ePass = $this->subscribe($eOffer, ['startAt' => NULL, 'payments' => 3]);

		$data = $this->getConsoleData(FALSE);
		$ePassConsole = $data->ccPass[$eOffer['id']][$ePass['id']];

		$this->assertFalse($ePassConsole['isSettled'], 'témoin : il reste à régler');
		$this->assertTrue($ePassConsole->isUnsettled(), 'sans filtre, la console lui garde sa pastille');
		$this->assertEquals(0.0, $ePassConsole['owed'], 'aucune échéance passée, aucun reste dû');
		$this->assertFalse($this->getConsoleData(TRUE)->ccPass->offsetExists($eOffer['id']), 'son offre n\'a personne sous le filtre');

		$this->setClock(date('Y-m-d H:i:s', strtotime(\Clock::datetime().' + 40 days')));

		$data = $this->getConsoleData(TRUE);

		$this->assertTrue($data->ccPass->offsetExists($eOffer['id']), 'deux échéances passées : sous le filtre');
		$this->assertEquals(20.0, $data->ccPass[$eOffer['id']][$ePass['id']]['owed'], 'les deux premières échéances, pas la troisième');

	}

	/**
	 * En trois fois, rien de réglé, deux livraisons faites puis résilié après la 2e : ses échéances sont ramenées aux
	 * 10 € qu'il doit (`PaymentLib::truncate()`), et quarante jours plus tard le reste dû est celui de sa fiche.
	 */
	public function testCanceledScheduleOwed(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3]);
		$this->doneDeliveries($ePass, 2);
		$this->assertTrue(PassLib::cancel($this->getReason($ePass, 2)), 'résilié');

		$this->setClock(date('Y-m-d H:i:s', strtotime(\Clock::datetime().' + 40 days')));

		$ePassConsole = $this->getConsoleData(TRUE)->cPassEnded[$ePass['id']] ?? NULL;

		if($this->assertDecorPresent($ePassConsole !== NULL, 'le résilié à échéances sous le filtre') === FALSE) {
			return;
		}

		$this->assertEquals(10.0, $ePassConsole['owed'], 'ses deux livraisons');
		$this->assertEquals($ePassConsole->getSettledRemaining(), $ePassConsole['owed'], 'le reste dû de la fiche');

	}

	/**
	 * En trois fois, 20 € réglés, deux livraisons faites puis résilié après la 2e : le reçu dépassant le dû, la
	 * résiliation garde les échéances à 20 € (`PaymentLib::getTruncationTarget()`). Un règlement de -20 € noté ensuite
	 * sur la facture finale ramène le réglé à zéro sans toucher aux échéances : le reste dû reste celui de sa fiche, 10 €.
	 */
	public function testCanceledOverpaidThenWithdrawn(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3]);
		self::runDepositsWithoutPdf($this->eStructure, fn() => \payment\PaymentTransactionLib::addCollection(\selling\SaleLib::getById($ePass['sale']['id']), $this->getPayment(20.0)));
		$this->doneDeliveries($ePass, 2);
		$this->assertTrue(PassLib::cancel($this->getReason($ePass, 2)), 'résilié');

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		if($this->assertDecorPresent($eSale['invoice']->notEmpty(), 'la facture finale') === FALSE) {
			return;
		}

		self::runDepositsWithoutPdf($this->eStructure, fn() => \payment\PaymentTransactionLib::addCollection(\selling\InvoiceLib::getById($eSale['invoice']['id']), $this->getPayment(-20.0)));

		$this->setClock(date('Y-m-d H:i:s', strtotime(\Clock::datetime().' + 100 days')));

		$ePassConsole = $this->getConsoleData(TRUE)->cPassEnded[$ePass['id']] ?? NULL;

		if($this->assertDecorPresent($ePassConsole !== NULL, 'le résilié sous le filtre') === FALSE) {
			return;
		}

		$this->assertEquals(10.0, $ePassConsole->getSettledRemaining(), 'témoin : sa fiche dit 10 €');
		$this->assertEquals(10.0, $ePassConsole['owed'], 'le reste dû de la fiche, pas les 20 € des échéances gardées');

	}

	// Le total en tête du filtre est la somme des restes dus, terminés et résiliés compris
	public function testTotal(): void {

		$before = $this->getConsoleData(TRUE)->owed;

		$ePassCanceled = $this->subscribe($this->createCountOffer(), ['startAt' => NULL]);
		$this->doneDeliveries($ePassCanceled, 2);
		$this->assertTrue(PassLib::cancel($this->getReason($ePassCanceled, 2)), 'résilié');

		$this->subscribe($this->createCountOffer(), ['startAt' => NULL]);
		$this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3]);

		$data = $this->getConsoleData(TRUE);

		$this->assertEquals(round($before + 10.0 + 30.0, 2), $data->owed, 'le résilié 10 €, l\'abonné réglé en une fois 30 €, celui en trois fois rien encore');

		$sum = $data->cPassEnded->sum('owed');

		foreach($data->ccPass as $cPass) {
			$sum += $cPass->sum('owed');
		}

		$this->assertEquals(round($sum, 2), $data->owed, 'le total est celui des rangs');

	}

	private function createCountOffer(): Offer {
		return $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]);
	}

	// La « Dernière livraison prise », de rang `$end`
	private function getReason(Pass $ePass, int $end): Pass {

		$cancelEnd = DeliveryLib::getByPass($ePass)->find(fn(Delivery $e) => $e['rank'] === $end)->first()['id'];

		return new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $cancelEnd]);

	}

	private function doneDeliveries(Pass $ePass, int $number): void {

		foreach($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] <= $number and $e['status'] === Delivery::PLANNED) as $eDelivery) {
			$this->assertTrue(DeliveryLib::done($eDelivery));
		}

	}

	// Un règlement noté au panneau de la vente ou de la facture
	private function getPayment(float $amount): \Collection {

		return new \Collection([new \payment\Payment([
			'structure' => $this->eStructure,
			'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
			'amountIncludingVat' => $amount,
			'status' => \payment\Payment::PAID,
			'paidAt' => \Clock::date(),
		])]);

	}

	// Ce que la console prépare pour sa vue, sous le filtre « Reste dû » ou sans
	private function getConsoleData(bool $owedOnly): \stdClass {

		$input = ['id' => (string)$this->eStructure['id']] + ($owedOnly ? ['filter' => 'owed'] : []);

		return $this->getViewData($this->runOpen(fn() => $this->runPage('pass/index', '/ferme/{id}/abonnements', 'GET', $input)));

	}

}
?>
