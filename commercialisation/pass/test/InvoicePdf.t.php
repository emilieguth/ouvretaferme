<?php
namespace pass;

/**
 * « Reçu <moyen> de <montant> le <date> » sur la facture finale d'une souscription, pour chaque règlement qu'elle
 * constate elle-même quand il n'est pas du jour de la facture (`InvoiceUi::getPaymentsReceived()`), lu dans le HTML
 * que le PDF imprime (`\selling\PdfUi::getInvoice()`, après `\selling\SaleLib::fillForInvoice()`), sans construire le
 * PDF. Ni la facture d'acompte, ni l'avoir d'un abonnement, ni une facture hors abonnement ne le portent.
 *
 * Le jour du test est le dernier jour facturé de la structure, ou aujourd'hui, et jamais un mardi, jour des livraisons
 * de l'offre du décor : un règlement du jour donne alors une facture du jour (`PassLib::invoiceOnPayment()`).
 *
 * Lancement : dev/test package=pass file=InvoicePdf
 */
class InvoicePdfTest extends PassFixtureTest {

	public function testReceived(): void {

		$today = $this->setToday();
		$yesterday = $this->getDay(-1);

		// Une facture du jour : le règlement de la veille noté ensuite donne une finale datée du jour
		$eInvoiceOrdinary = $this->createInvoiceOrdinary();

		$ePass = $this->subscribe($this->createOffer());
		$eSale = $this->pay($ePass, 30.0, $yesterday);

		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

		if($this->assertDecorPresent($eInvoice['date'] === $today, 'la finale datée du jour, son règlement de la veille') === FALSE) {
			return;
		}

		$html = $this->render($eInvoice);

		$this->assertEquals(1, substr_count($html, 'Reçu '), 'une ligne « Reçu »');
		$this->assertTrue(str_contains($html, ' le '.\util\DateUi::numeric($yesterday)), 'datée du règlement');

		// Un remboursement de la veille noté sur la finale n'est pas un encaissement
		$eInvoice = $this->fill($eInvoice);
		$eInvoice['cPayment'] = new \Collection([$this->getPaymentOf($yesterday, 30.0), $this->getPaymentOf($yesterday, -10.0)]);

		$this->assertEquals(1, substr_count(InvoiceUi::getPaymentsReceived($eInvoice), 'Reçu '), 'le règlement seul, sans le remboursement');

		// Une facture qui regrouperait la souscription et une autre vente n'est pas la finale d'une souscription
		$eInvoice['cSale'] = new \Collection([$eInvoice['cSale']->first(), $this->fill($eInvoiceOrdinary)['cSale']->first()]);

		$this->assertEquals('', InvoiceUi::getPaymentsReceived($eInvoice), 'deux ventes');

	}

	public function testReceivedSameDay(): void {

		$today = $this->setToday();

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid($today));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

		if($this->assertDecorPresent($eInvoice['date'] === $today, 'la finale du jour de son règlement') === FALSE) {
			return;
		}

		$html = $this->render($eInvoice);

		$this->assertEquals(0, substr_count($html, 'Reçu '), 'rien le jour même');

	}

	/**
	 * Réglé en trois fois : la première échéance a sa facture d'acompte, qui garde son « Reçu », et la finale, réglée du
	 * reste la veille, ne cite que ce règlement-là, le premier restant sous « Acomptes versés ».
	 */
	public function testReceivedWithDeposit(): void {

		$today = $this->setToday();
		$yesterday = $this->getDay(-1);

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid($today));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$eInvoiceDeposit = \selling\Invoice::model()
			->select(\selling\Invoice::getSelection())
			->whereDepositSale($eSale)
			->get();

		if($this->assertDecorPresent($eInvoiceDeposit->notEmpty(), 'la facture d\'acompte de la première échéance') === FALSE) {
			return;
		}

		$eSale = $this->pay($ePass, 20.0, $yesterday);
		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

		if($this->assertDecorPresent($eInvoice->notEmpty() and $eInvoice['deposits'] !== [], 'la finale qui reprend l\'acompte') === FALSE) {
			return;
		}

		$html = $this->render($eInvoice);

		$this->assertEquals(1, substr_count($html, 'Reçu '), 'le seul règlement de la finale');
		$this->assertTrue(str_contains($html, \util\TextUi::money(20.0).' le '.\util\DateUi::numeric($yesterday)), 'celui de la veille');

		// Une ligne d'acompte reçu par taux, sous les produits de la commande (`InvoiceUi::getContentDeposit()`)
		$this->assertEquals(1, substr_count($this->render($eInvoiceDeposit), 'Reçu '), 'l\'acompte garde son « Reçu », une seule fois quel que soit le nombre de taux');

		// Son règlement d'un autre jour que la facture ne lui ajoute pas de seconde ligne
		$eInvoiceDeposit = $this->fill($eInvoiceDeposit);
		$eInvoiceDeposit['cPayment'] = new \Collection([$this->getPaymentOf($yesterday)]);

		$this->assertEquals('', InvoiceUi::getPaymentsReceived($eInvoiceDeposit), 'rien de pass sur la facture d\'acompte');

	}

	// Une facture hors abonnement et l'avoir d'un abonnement ne portent pas « Reçu », même avec un règlement d'un autre jour
	public function testOtherInvoices(): void {

		$this->setToday();

		$eInvoiceOrdinary = $this->createInvoiceOrdinary();

		$eOffer = $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]);
		$ePass = $this->subscribe($eOffer, ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first();
		$this->assertTrue(DeliveryLib::done($eDelivery), 'une livraison faite');

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 3)->first();
		$this->assertTrue(DeliveryLib::cancel($eDelivery), 'une livraison annulée');

		$eSaleCredit = \selling\SaleLib::getById($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 3)->first()['creditNote']['id']);

		if($this->assertDecorPresent($eSaleCredit['invoice']->notEmpty(), 'l\'avoir facturé') === FALSE) {
			return;
		}

		foreach([
			'facture hors abonnement' => $eInvoiceOrdinary,
			'avoir de l\'abonnement' => \selling\InvoiceLib::getById($eSaleCredit['invoice']['id']),
		] as $case => $eInvoice) {

			$eInvoice = $this->fill($eInvoice);
			$eInvoice['cPayment'] = new \Collection([$this->getPaymentOf($this->getDay(-1))]);

			$this->assertEquals('', InvoiceUi::getPaymentsReceived($eInvoice), $case);

		}

	}

	// La facture d'exemple de la configuration des documents passe par le même rendu (`\selling\SaleLib::getExample()`)
	public function testExample(): void {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		$eSaleExample = \selling\SaleLib::getExample($eStructure, \selling\Customer::PRO);

		$html = new \selling\PdfUi()->getInvoiceFromSale($eSaleExample['invoice'], $eSaleExample, $eStructure, $eSaleExample['cItem']);

		$this->assertEquals(0, substr_count($html, 'Reçu '), 'aucun « Reçu » sur l\'exemple, qui n\'est pas la finale d\'une souscription');

	}

	// Le jour du test : le dernier facturé de la structure, ou aujourd'hui, décalé d'un jour s'il tombe un mardi
	private function setToday(): string {

		$today = max(\Clock::date(), \selling\InvoiceLib::getLastDate($this->eStructure) ?? \Clock::date());

		if(date('N', strtotime($today)) === '2') {
			$today = date('Y-m-d', strtotime($today.' + 1 day'));
		}

		$this->setClock($today);

		return $today;

	}

	private function getDay(int $days): string {
		return date('Y-m-d', strtotime(\Clock::date().' '.$days.' days'));
	}

	// Un règlement noté par le rapprochement ou le cahier de caisse (`addCollection()`), qui fait la facture de la souscription
	private function pay(Pass $ePass, float $amount, string $paidAt): \selling\Sale {

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		\payment\PaymentTransactionLib::addCollection($eSale, new \Collection([$this->getPaymentOf($paidAt, $amount)]));

		return \selling\SaleLib::getById($eSale['id']);

	}

	private function getPaymentOf(string $paidAt, float $amount = 10.0): \payment\Payment {

		$eMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first();

		return new \payment\Payment([
			'structure' => $this->eStructure,
			'method' => $eMethod,
			'methodName' => $eMethod['name'],
			'amountIncludingVat' => $amount,
			'status' => \payment\Payment::PAID,
			'updatable' => FALSE,
			'paidAt' => $paidAt,
		]);

	}

	// Une facture de vente ordinaire, datée du jour par `getNew()`
	private function createInvoiceOrdinary(): \selling\Invoice {

		$eSale = $this->createSale();
		$this->createItem($eSale, unitPrice: 12.0);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$eInvoice = \selling\InvoiceLib::getNew($this->eStructure, \selling\Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $eSale['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'cSale' => new \Collection([$eSale]),
			'sales' => [$eSale['id']],
		]);

		\selling\InvoiceLib::create($eInvoice);

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	private function fill(\selling\Invoice $eInvoice): \selling\Invoice {

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id'], \selling\Invoice::getSelection());

		\selling\SaleLib::fillForInvoice($eInvoice);

		return $eInvoice;

	}

	private function render(\selling\Invoice $eInvoice): string {

		$eInvoice = $this->fill($eInvoice);

		return new \selling\PdfUi()->getInvoice($eInvoice, \structure\StructureLib::getById($this->eStructure['id']));

	}

}
?>
