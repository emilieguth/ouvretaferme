<?php
namespace pass;

/**
 * Un abonnement réglé en plusieurs fois (`PaymentLib`) : le prix découpé au centime inférieur, le reste sur la dernière
 * échéance, chacune un jour de livraison ; la garde qui n'accepte qu'une somme d'échéances, jugée sur toute la vente même
 * depuis la facture finale ; une facture d'acompte par règlement, du montant encaissé, puis la facture finale au solde,
 * qui reprend les acomptes ; l'export des ventes sans facture qui écarte la souscription.
 *
 * Lancement : dev/test package=pass file=Schedule
 */
class ScheduleTest extends PassFixtureTest {

	public function testBuild(): void {

		$eOffer = $this->createOffer();
		$dates = OfferLib::getDates($eOffer, OfferLib::getStarts($eOffer)[0]);

		$cPayment = PaymentLib::build(new Pass(['structure' => $this->eStructure, 'price' => 100.0, 'deliveries' => 6]), 3, $dates);

		$this->assertEquals([33.33, 33.33, 33.34], array_values($cPayment->getColumn('amount')), 'le reste va sur la dernière échéance');
		$this->assertEquals([$dates[0], $dates[2], $dates[4]], array_values($cPayment->getColumn('dueAt')), 'six livraisons en trois fois tombent aux livraisons 1, 3 et 5');

		$this->assertTrue(PaymentLib::build(new Pass(['structure' => $this->eStructure, 'price' => 30.0, 'deliveries' => 6]), 1, $dates)->empty(), 'en une fois, aucune échéance');

		$this->assertEquals(6, PaymentLib::getMax(6, 30.0));
		$this->assertEquals(Payment::model()->getPropertyRange('position')[1], PaymentLib::getMax(40, 30.0));
		$this->assertEquals(5, PaymentLib::getMax(6, 0.05), 'pas d\'échéance à 0 €');

	}

	// Une offre à nombre de livraisons, sans date : une échéance par mois, ramenée au dernier jour d'un mois plus court
	public function testBuildMonthly(): void {

		$this->setClock('2027-01-31 10:00:00');

		$cPayment = PaymentLib::build(new Pass(['structure' => $this->eStructure, 'price' => 30.0, 'deliveries' => 10]), 3, []);

		$this->assertEquals(['2027-01-31', '2027-02-28', '2027-03-31'], array_values($cPayment->getColumn('dueAt')));

	}

	public function testSubscribeTooMany(): void {

		$this->assertTrue($this->fails(fn() => $this->subscribe($this->createOffer(), ['payments' => 7])), 'pas plus d\'échéances que de livraisons');

	}

	public function testDepositsThenFinal(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));

		$cPayment = PaymentLib::getByPass($ePass);
		$this->assertEquals([10.0, 10.0, 10.0], array_values($cPayment->getColumn('amount')));

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertEquals(\selling\Sale::PARTIAL_PAID, $eSale['paymentStatus']);
		$this->assertTrue($eSale['invoice']->empty(), 'pas de facture finale avant le solde');
		$this->assertEquals([10.0], $this->getDepositAmounts($eSale), 'la première échéance reçoit sa facture d\'acompte');

		// Un montant qui ne couvre pas une échéance entière est refusé
		$this->assertTrue($this->addPayment($eSale, 5.0), 'un règlement qui n\'est pas une échéance est refusé');

		$this->assertFalse($this->addPayment($eSale, 10.0));
		$this->assertEquals([10.0, 10.0], $this->getDepositAmounts($eSale), 'chaque règlement reçoit sa facture d\'acompte');

		$ePass['sale'] = $eSale;
		PaymentLib::fill($ePass);
		$this->assertEquals([TRUE, TRUE, FALSE], array_values($ePass['cPayment']->getColumn('paid')), 'les échéances couvertes sont réglées, sans compter deux fois les acomptes');

		$this->assertFalse($this->addPayment($eSale, 10.0));

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$this->assertTrue($eSale['invoice']->notEmpty(), 'le solde reçoit la facture finale');

		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

		$this->assertEquals(2, count($eInvoice['deposits']), 'la facture finale reprend les deux acomptes');
		$this->assertEquals(20.0, $eInvoice['paymentDepositAmount']);

		// Depuis la facture finale, la garde voit aussi les règlements des acomptes
		$this->assertTrue(\payment\PaymentTransactionLib::acceptAmountAdded($eInvoice, 0.0), 'la facture finale soldée est acceptée telle quelle');

	}

	// Un acompte dont la génération a planté : le solde est validé sans finale, l'acompte repart en attente, et sa génération crée la finale
	public function testDepositFailedThenFinal(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertFalse($this->addPayment($eSale, 10.0));

		$eInvoiceFailed = \selling\Invoice::model()
			->select(['id'])
			->whereDepositSale($eSale)
			->sort(['id' => SORT_DESC])
			->get();

		\selling\Invoice::model()->update($eInvoiceFailed, [
			'status' => \selling\Invoice::CONFIRMED,
			'generation' => \selling\Invoice::PROCESSING,
			'generationAt' => date('Y-m-d H:i:s', strtotime(\Clock::datetime().' - 2 hours'))
		]);

		$this->assertFalse($this->addPayment($eSale, 10.0), 'le règlement qui solde n\'est pas refusé');

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(\selling\Sale::PAID, $eSale['paymentStatus']);
		$this->assertTrue($eSale['invoice']->empty(), 'la finale attend l\'acompte');

		\selling\InvoiceLib::failGeneration(\selling\InvoiceLib::getById($eInvoiceFailed['id'], \selling\Invoice::getSelection()));

		$eInvoiceFailed = \selling\InvoiceLib::getById($eInvoiceFailed['id'], \selling\Invoice::getSelection());

		$this->assertEquals(\selling\Invoice::CONFIRMED, $eInvoiceFailed['status'], 'l\'acompte n\'est pas remis au brouillon');
		$this->assertEquals(\selling\Invoice::WAITING, $eInvoiceFailed['generation']);

		$this->generateDeposits($eSale);

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$this->assertTrue($eSale['invoice']->notEmpty(), 'l\'acompte généré crée la finale');

		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

		$this->assertEquals(2, count($eInvoice['deposits']), 'la finale reprend les deux acomptes');
		$this->assertEquals(20.0, $eInvoice['paymentDepositAmount']);

		// Générée une seconde fois, la vente déjà facturée n'en reçoit pas d'autre
		\pass\PassLib::invoiceAfterDeposit($eSale);
		$this->assertEquals($eInvoice['id'], \selling\SaleLib::getById($eSale['id'])['invoice']['id']);

	}

	/**
	 * La vente soldée sans finale alors que ses acomptes sont générés, posée à la main comme la laisse une finale en échec
	 * à la génération du dernier acompte (`\pass\PassLib::invoiceAfterDeposit()`) : plus aucun acompte ni règlement ne
	 * la rappelle. La tâche horaire la crée à son passage suivant (`\pass\PassLib::invoiceMissing()`).
	 */
	public function testFinalFailedThenRelaunched(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertFalse($this->addPayment($eSale, 10.0));

		$eInvoiceDeposit = \selling\Invoice::model()
			->select(['id'])
			->whereDepositSale($eSale)
			->sort(['id' => SORT_DESC])
			->get();

		// L'acompte en cours de génération, pour que le solde laisse la finale à sa génération
		\selling\Invoice::model()->update($eInvoiceDeposit, [
			'status' => \selling\Invoice::CONFIRMED,
			'generation' => \selling\Invoice::PROCESSING
		]);

		$this->assertFalse($this->addPayment($eSale, 10.0));

		// Ce que laisse une finale en échec : l'acompte généré, commité avant elle, et rien d'autre
		\selling\Invoice::model()->update($eInvoiceDeposit, [
			'status' => \selling\Invoice::GENERATED,
			'generation' => \selling\Invoice::SUCCESS
		]);

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(\selling\Sale::PAID, $eSale['paymentStatus']);
		$this->assertTrue($eSale['invoice']->empty(), 'la vente soldée est sans finale');

		$this->runOpen(fn() => \pass\PassLib::invoiceMissing());

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$this->assertTrue($eSale['invoice']->notEmpty(), 'la passe crée la finale manquante');

		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

		$this->assertEquals(\selling\Invoice::FINAL, $eInvoice['profile']);
		$this->assertEquals(2, count($eInvoice['deposits']), 'la finale reprend les deux acomptes');
		$this->assertEquals(20.0, $eInvoice['paymentDepositAmount']);

		// Le passage suivant ne la refait pas
		$this->runOpen(fn() => \pass\PassLib::invoiceMissing());
		$this->assertEquals($eInvoice['id'], \selling\SaleLib::getById($eSale['id'])['invoice']['id']);

	}

	/**
	 * La finale manquante d'une souscription n'est retentée par la tâche horaire que 24 heures après la génération de
	 * son dernier acompte, et seulement pour une structure où le package est ouvert. Au-delà, la fiche porte
	 * « Émettre la facture » (`pass/pass:doInvoice`), réservé au gérant.
	 */
	public function testFinalMissingWindowThenButton(): void {

		$eSale = $this->createFinalMissing();

		// Hors de la liste des structures ouvertes, la tâche ne la voit pas
		\pass\PassLib::invoiceMissing();
		$this->assertTrue(\selling\SaleLib::getById($eSale['id'])['invoice']->empty(), 'une structure fermée au package n\'est pas touchée');

		// Le dernier acompte généré il y a plus de 24 heures : la tâche ne la retente plus. Écrit sans build() et en masse,
		// `generationAt` n'étant posé que par la génération, sur tous les acomptes de la vente
		\selling\Invoice::model()
			->whereDepositSale($eSale)
			->update(['generationAt' => date('Y-m-d H:i:s', strtotime(\Clock::datetime().' - 25 hours'))]);

		$this->runOpen(fn() => \pass\PassLib::invoiceMissing());
		$this->assertTrue(\selling\SaleLib::getById($eSale['id'])['invoice']->empty(), 'au-delà de 24 heures, la tâche ne retente plus');

		$ePass = PassLib::getById(Pass::model()->select(['id'])->whereSale($eSale)->get()['id']);
		PassLib::fillInvoiceMissing($ePass);
		$this->assertTrue($ePass['invoiceMissing'], 'la fiche voit la finale manquante');

		// Un compte qui ne gère pas la structure ne l'émet pas
		$eUserInitial = \user\ConnectionLib::getOnline();

		try {

			\user\ConnectionLib::setOnline(\user\User::model()->select('id')->whereEmail('decor.f1.planning@example.org')->get());
			$this->assertFalse($this->eStructure->canManage(), 'prémisse : la personne du planning ne gère pas la structure');

			$action = $this->runOpen(fn() => $this->runPage('pass/pass', 'doInvoice', 'POST', ['id' => $ePass['id']]));
			$this->assertFalse($action instanceof \ReloadAction, 'le geste est refusé à qui ne gère pas la structure');

		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

		$this->assertTrue(\selling\SaleLib::getById($eSale['id'])['invoice']->empty());

		$action = $this->runOpen(fn() => $this->runPage('pass/pass', 'doInvoice', 'POST', ['id' => $ePass['id']]));
		$this->assertTrue($action instanceof \ReloadAction, get_class($action));

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$this->assertTrue($eSale['invoice']->notEmpty(), 'le geste émet la finale');
		$this->assertEquals(2, count(\selling\InvoiceLib::getById($eSale['invoice']['id'])['deposits']), 'la finale reprend les deux acomptes');

		// Émise, la finale ne manque plus, et le geste est refusé
		$ePass = PassLib::getById($ePass['id']);
		PassLib::fillInvoiceMissing($ePass);
		$this->assertFalse($ePass['invoiceMissing']);

		$action = $this->runOpen(fn() => $this->runPage('pass/pass', 'doInvoice', 'POST', ['id' => $ePass['id']]));
		$this->assertFalse($action instanceof \ReloadAction, 'une seconde finale est refusée');

	}

	// Une souscription soldée sans finale, ses deux acomptes générés, comme la laisse une finale en échec
	private function createFinalMissing(): \selling\Sale {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertFalse($this->addPayment($eSale, 10.0));

		$eInvoiceDeposit = \selling\Invoice::model()
			->select(['id'])
			->whereDepositSale($eSale)
			->sort(['id' => SORT_DESC])
			->get();

		// Écrit sans build() : les états de génération ne sont posés que par la passe des factures, que le test remplace
		\selling\Invoice::model()->update($eInvoiceDeposit, [
			'status' => \selling\Invoice::CONFIRMED,
			'generation' => \selling\Invoice::PROCESSING
		]);

		$this->assertFalse($this->addPayment($eSale, 10.0));

		\selling\Invoice::model()->update($eInvoiceDeposit, [
			'status' => \selling\Invoice::GENERATED,
			'generation' => \selling\Invoice::SUCCESS
		]);

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$this->assertTrue($eSale['invoice']->empty(), 'la vente soldée est sans finale');

		return $eSale;

	}

	// Livrée sans facture finale, la souscription sous acompte n'entre pas dans l'export des ventes sans facture
	public function testPreaccountingExcluded(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));

		$search = new \Search(['ids' => [$ePass['sale']['id']]]);

		$this->assertEquals(0, \preaccounting\SaleLib::filterForAccountingCheck($this->eStructure, $search)->select(['id'])->getCollection()->count());

		$ePassOnce = $this->subscribe($this->createOffer(['name' => 'Panier en une fois']), $this->getPaid(\Clock::date()), $this->getCustomerOther());

		$this->assertTrue(\selling\SaleLib::getById($ePassOnce['sale']['id'])['invoice']->notEmpty(), 'en une fois, la facture finale suit le règlement, comme avant');

	}

	private function getDepositAmounts(\selling\Sale $eSale): array {

		return array_values(\selling\Invoice::model()
			->select(['priceIncludingVat'])
			->whereDepositSale($eSale)
			->whereProfile(\selling\Invoice::DEPOSIT)
			->sort(['id' => SORT_ASC])
			->getColumn('priceIncludingVat'));

	}

	// Un règlement noté au panneau de la vente ; rend TRUE s'il est refusé
	private function addPayment(\selling\Sale $eSale, float $amount): bool {

		$cMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer());

		return $this->fails(fn() => self::runDepositsWithoutPdf($this->eStructure, fn() => \payment\PaymentTransactionLib::addCollection($eSale, new \Collection([
			new \payment\Payment([
				'structure' => $this->eStructure,
				'method' => $cMethod->first(),
				'amountIncludingVat' => $amount,
				'status' => \payment\Payment::PAID,
				'paidAt' => \Clock::date(),
			])
		]))));

	}

	private function fails(\Closure $callback): bool {

		try {
			$callback();
		} catch(\FailAction) {
			return TRUE;
		}

		return FALSE;

	}

}
?>
