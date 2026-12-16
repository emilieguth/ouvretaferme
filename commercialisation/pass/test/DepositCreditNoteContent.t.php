<?php
namespace pass;

/**
 * L'avoir de la facture d'acompte d'une souscription (`\selling\InvoiceLib::createDepositCreditNote()`) désigne, comme
 * la facture d'acompte qu'il annule, les produits de la commande (`PassLib::getInvoiceContent()`), en positif et en
 * gris, sans les dates de livraison, sous la phrase qui cite cette facture (CGI, art. 289, I, 5). La ligne facturée est
 * l'acompte annulé, avec la date et le moyen du règlement de l'acompte, jamais ceux de l'avoir, et le hors taxes rendu
 * en négatif (CGI, annexe II, art. 242 nonies A, I, 8° et 11°). Le PDF et le XML disent les mêmes totaux, et l'avoir
 * d'un acompte hors abonnement garde son tableau, « Réglé » compris.
 *
 * Le jour du test est le dernier jour facturé de la structure, ou aujourd'hui, et jamais un mardi, jour des livraisons
 * de l'offre du décor.
 *
 * Lancement : dev/test package=pass file=DepositCreditNoteContent
 */
class DepositCreditNoteContentTest extends InvoiceContentFixtureTest {

	/**
	 * « Annuler un règlement » (`PassLib::cancelPayment()`) : l'acompte, reçu la veille et noté au panneau de la vente,
	 * facturé le jour même, après une facture du jour, puis annulé le lendemain. Seule la date de la réception
	 * s'imprime.
	 */
	public function testCanceledPayment(): void {

		$this->setToday();

		$received = $this->getDay(-1);
		$invoiced = \Clock::date();

		$ePass = $this->subscribe($this->createOffer([], [$this->getProduct()['id'] => 1]), ['payments' => 3]);

		// Une facture du jour : l'acompte du règlement de la veille prend sa date (`PassLib::getInvoiceDate()`)
		$this->createInvoiceOrdinary();

		$this->addPayment(\selling\SaleLib::getById($ePass['sale']['id']), \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(), 10.0, $received);

		$eInvoiceDeposit = $this->getDeposits($ePass)->first();

		if($this->assertDecorPresent($eInvoiceDeposit !== NULL and $eInvoiceDeposit['date'] === $invoiced and $eInvoiceDeposit['depositPayment']['paidAt'] === $received, 'l\'acompte reçu la veille, facturé le jour même') === FALSE) {
			return;
		}

		$this->setClock($this->getDay(1));

		$this->cancelPayment($ePass, $eInvoiceDeposit);

		$eInvoiceCredit = $this->getCreditNote($eInvoiceDeposit);

		if($this->assertDecorPresent($eInvoiceCredit['date'] === \Clock::date(), 'l\'avoir daté du lendemain') === FALSE) {
			return;
		}

		$html = $this->render($eInvoiceCredit);
		$content = $this->fill($eInvoiceCredit)['passContent'];

		$line = $this->getLine($received, $eInvoiceDeposit['depositPayment']['methodName']);

		$this->assertTrue(str_contains($html, '<td class="pdf-document-product" colspan="4">'.$line.'</td><td class="pdf-document-price">'.\util\TextUi::money(-$eInvoiceDeposit['priceExcludingVat']).'</td>'), 'l\'acompte annulé, reçu la veille, le hors taxes rendu en négatif');
		$this->assertEquals(0, substr_count($html, 'Réglé '), 'plus de règlement négatif');
		$this->assertEquals(0, substr_count($html, 'Reçu '), 'ni de « Reçu » de facture d\'acompte');

		$this->assertCallback($html, $eInvoiceDeposit);
		$this->assertOrder($html, $content);

		$this->assertTotals($html, $eInvoiceCredit, $eInvoiceDeposit);

	}

	/**
	 * Une offre à dates dont la dernière livraison est décalée après l'acompte : l'avoir n'imprime ni l'ancienne date, ni
	 * la nouvelle.
	 */
	public function testDeliveryMoved(): void {

		$this->setToday();

		$ePass = $this->subscribe($this->createOffer([], [$this->getProduct()['id'] => 1]), ['payments' => 3] + $this->getPaid(\Clock::date()));
		$eInvoiceDeposit = $this->getDeposits($ePass)->first();

		$eDelivery = $this->getDeliveries($ePass)->last();
		$dateInitial = $eDelivery['date'];

		$eDelivery['date'] = date('Y-m-d', strtotime($dateInitial.' + 3 days'));
		$this->assertTrue(DeliveryLib::move($eDelivery), 'la dernière livraison décalée');

		$this->cancelPayment($ePass, $eInvoiceDeposit);

		$html = $this->render($this->getCreditNote($eInvoiceDeposit));

		$this->assertEquals(['Commande de 6 livraisons'], $this->readDetails($html), 'la commande, sans ses dates');

		foreach([$dateInitial, $eDelivery['date']] as $date) {
			$this->assertFalse(str_contains($html, \util\DateUi::numeric($date)), 'ni la date d\'origine, ni la nouvelle');
		}

	}

	/**
	 * « Résilier » sans livraison prise (`PassLib::cancel()`) : deux règlements de la commande, reçus deux jours de
	 * suite, font deux acomptes, puis deux avoirs, remboursés le lendemain par un autre moyen. Chaque avoir dit la date et le moyen
	 * de son acompte. Un carnet : la commande ne dit pas non plus « à dater ».
	 */
	public function testCanceledWithoutDelivery(): void {

		$this->setToday();

		$cMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer());

		if($this->assertDecorPresent($cMethod->count() >= 2, 'deux moyens de paiement à la main') === FALSE) {
			return;
		}

		$eMethodRefund = $cMethod->first();
		$eMethodDeposit = $cMethod->find(fn(\payment\Method $eMethod) => $eMethod->is($eMethodRefund) === FALSE)->first();

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6], [$this->getProduct()['id'] => 1]), [
			'startAt' => NULL,
			'payments' => 3,
			'method' => $eMethodDeposit['id'],
			'paidAt' => \Clock::date(),
		]);

		$this->setClock($this->getDay(1));

		$this->addPayment(\selling\SaleLib::getById($ePass['sale']['id']), $eMethodDeposit, 10.0, \Clock::date());

		$cInvoiceDeposit = $this->getDeposits($ePass);

		if($this->assertDecorPresent($cInvoiceDeposit->count() === 2, 'deux acomptes, un par règlement') === FALSE) {
			return;
		}

		$this->setClock($this->getDay(1));

		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => 0]), new \payment\Payment([
			'method' => $eMethodRefund,
			'paidAt' => \Clock::date(),
		])), 'résilié sans livraison prise');

		$received = [];

		foreach($cInvoiceDeposit as $eInvoiceDeposit) {

			$html = $this->render($this->getCreditNote($eInvoiceDeposit));

			$received[] = $eInvoiceDeposit['depositPayment']['paidAt'];

			$this->assertTrue(str_contains($html, '>'.$this->getLine($eInvoiceDeposit['depositPayment']['paidAt'], $eMethodDeposit['name']).'</td>'), 'la date et le moyen de son acompte');
			$this->assertFalse(str_contains($html, '('.encode($eMethodRefund['name']).')'), 'pas le moyen du remboursement');
			$this->assertEquals(['Commande de 6 livraisons'], $this->readDetails($html), 'un carnet, sans « à dater »');

		}

		$this->assertEquals([$this->getDay(-2), $this->getDay(-1)], $received, 'témoin : deux jours de réception, avant celui de l\'avoir');

	}

	/**
	 * L'offre du décor, à deux taux : la ligne de l'acompte annulé n'a pas de montant, et chaque taux détaille dessous sa
	 * part hors taxes, en négatif. Le PDF, le CII et l'UBL disent les mêmes totaux.
	 */
	public function testTwoRates(): void {

		$this->setToday();

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));
		$eInvoiceDeposit = $this->getDeposits($ePass)->first();

		$this->cancelPayment($ePass, $eInvoiceDeposit);

		$eInvoiceCredit = $this->getCreditNote($eInvoiceDeposit);

		if($this->assertDecorPresent(count($eInvoiceCredit['vatByRate']) === 2, 'un avoir à deux taux') === FALSE) {
			return;
		}

		$html = $this->render($eInvoiceCredit);

		$this->assertTrue(str_contains($html, '<td class="pdf-document-product" colspan="6">'.$this->getLine(\Clock::date(), $eInvoiceDeposit['depositPayment']['methodName']).'</td>'), 'la ligne de l\'acompte annulé, sans montant');

		foreach($eInvoiceCredit['vatByRate'] as $vatByRate) {

			$this->assertTrue($vatByRate['amountExcludingVat'] < 0.0, 'témoin : un hors taxes rendu');
			$this->assertTrue(str_contains($html, '<td class="pdf-document-product" colspan="4">'.s("Hors taxes à {rate}", ['rate' => \util\TextUi::pc($vatByRate['vatRate'], 2)]).'</td><td class="pdf-document-price">'.\util\TextUi::money($vatByRate['amountExcludingVat']).'</td>'), 'le hors taxes à '.$vatByRate['vatRate'].' %, en négatif');

		}

		$this->assertEquals(1, substr_count($html, 'Acompte annulé'), 'la ligne une seule fois');

		$this->assertCallback($html, $eInvoiceDeposit);
		$this->assertOrder($html, $this->fill($eInvoiceCredit)['passContent']);

		$this->assertTotals($html, $eInvoiceCredit, $eInvoiceDeposit);

	}

	// Une structure non assujettie : cinq colonnes, la ligne de l'acompte annulé porte le montant rendu
	public function testWithoutVat(): void {

		$hasVat = $this->eStructure->conf()['hasVat'];

		$this->setHasVat(FALSE);

		try {

			$this->setToday();

			$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));
			$eInvoiceDeposit = $this->getDeposits($ePass)->first();

			$this->cancelPayment($ePass, $eInvoiceDeposit);

			$eInvoiceCredit = $this->getCreditNote($eInvoiceDeposit);
			$html = $this->render($eInvoiceCredit);

			$this->assertFalse(str_contains($html, 'pdf-document-vat'), 'ni colonne ni boite de TVA');
			$this->assertTrue(str_contains($html, '<td class="pdf-document-product" colspan="4">'.$this->getLine(\Clock::date(), $eInvoiceDeposit['depositPayment']['methodName']).'</td><td class="pdf-document-price">'.\util\TextUi::money($eInvoiceCredit['priceIncludingVat']).'</td></tr>'), 'le montant rendu, en négatif');
			$this->assertEquals(['Commande de 6 livraisons'], $this->readDetails($html), 'la commande, sans ses dates');

		}
		finally {
			$this->eStructure->conf()['hasVat'] = $hasVat;
		}

	}

	/**
	 * L'avoir d'un acompte hors abonnement garde son tableau d'avant, mot pour mot : la phrase qui cite la facture
	 * d'acompte dans le tableau, une seule fois, et « Réglé » sur son règlement négatif.
	 */
	public function testOrdinaryCreditNoteUnchanged(): void {

		$this->setToday();

		$eSale = $this->createSale();
		$this->createItem($eSale, unitPrice: 12.0);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$eMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first();

		\payment\PaymentTransactionLib::addCollection($eSale, new \Collection([$this->getPaymentOf($eMethod, 5.0, \Clock::date())]));

		$ePayment = \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereSale($eSale)
			->get();

		$eInvoiceDeposit = \selling\InvoiceLib::getNew($this->eStructure, \selling\Invoice::DEPOSIT)->merge([
			'customer' => $eSale['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'depositSale' => $eSale,
			'depositPayment' => $ePayment,
		]);

		\selling\InvoiceLib::create($eInvoiceDeposit);

		$eInvoiceDeposit = \selling\InvoiceLib::getById($eInvoiceDeposit['id'], \selling\Invoice::getSelection());

		\selling\InvoiceLib::createDepositCreditNote($eInvoiceDeposit, new \payment\Payment([
			'method' => $eMethod,
			'paidAt' => \Clock::date(),
		]), \Clock::date());

		$eInvoiceCredit = $this->fill($this->getCreditNote($eInvoiceDeposit));

		$this->assertFalse($eInvoiceCredit->offsetExists('passContent'), 'aucun contenu d\'abonnement');

		$html = new \selling\PdfUi()->getInvoice($eInvoiceCredit, \structure\StructureLib::getById($this->eStructure['id']));

		$table = substr($html, strpos($html, '<table class="table-unstyled pdf-document-items">'));
		$table = substr($table, 0, strpos($table, '<tr class="pdf-document-item-total">'));

		$expected = '<table class="table-unstyled pdf-document-items"><thead><tr><td class="pdf-document-item-header" colspan="6">Désignation</td></tr></thead><tbody><tr><td colspan="6">'
			.'<div>Avoir de la facture d\'acompte '.encode($eInvoiceDeposit['number']).' du '.\util\DateUi::numeric($eInvoiceDeposit['date']).'</div>'
			.'<div>Réglé '.encode($eMethod['name']).' de '.\util\TextUi::money(-5.0).' le '.\util\DateUi::numeric(\Clock::date()).'</div>'
			.'</td></tr>';

		$this->assertEquals($expected, $table, 'le tableau d\'un avoir d\'acompte hors abonnement');
		$this->assertEquals(1, substr_count($html, 'Avoir de la facture d\'acompte'), 'la phrase une seule fois, dans le tableau');
		$this->assertTrue(str_contains($html, '<div class="pdf-document-vat-rates"><div>Taux TVA</div><div>Total TTC</div><div>TVA</div>'), 'la boite des taux d\'avant, en TTC');

	}

	// La phrase qui cite la facture d'acompte, une seule fois, au-dessus du tableau
	private function assertCallback(string $html, \selling\Invoice $eInvoiceDeposit): void {

		$phrase = '<div class="pdf-document-callback"><div>'.s("Avoir de la facture d'acompte {number} du {date}", ['number' => encode($eInvoiceDeposit['number']), 'date' => \util\DateUi::numeric($eInvoiceDeposit['date'])]).'</div>';

		$this->assertTrue(str_contains($html, $phrase), 'la phrase qui cite la facture d\'acompte, son numéro et sa date');
		$this->assertEquals(1, substr_count($html, 'Avoir de la facture d\'acompte'), 'une seule fois');
		$this->assertTrue(strpos($html, $phrase) < strpos($html, '<table class="table-unstyled pdf-document-items">'), 'au-dessus du tableau');

	}

	/**
	 * La commande, comme sur la facture d'acompte : l'offre sans ses dates, chaque produit en gris et en positif, puis le
	 * total hors taxes de la commande, en positif.
	 */
	private function assertOrder(string $html, array $content): void {

		$this->assertEquals(['Commande de 6 livraisons'], $this->readDetails($html), 'la commande, sans ses dates');

		preg_match_all('#<tr class="pdf-document-item pdf-document-item-detail">.*?<td class="pdf-document-price">(.*?)</td>#s', $html, $matches);

		$this->assertTrue(array_sum(array_column($content['lines'], 'amount')) > 0.0, 'témoin : une commande en positif');
		$this->assertEquals(array_map(fn(array $line) => \util\TextUi::money($line['amount']), $content['lines']), $matches[1], 'chaque produit en gris, en positif');
		$this->assertTrue(str_contains($html, s("Total HT de la commande").'</td><td class="pdf-document-price">'.\util\TextUi::money($content['amount']).'</td>'), 'le total de la commande, en positif');

	}

	// Les totaux de l'avoir, ceux de son acompte en négatif, au PDF comme au CII et à l'UBL
	private function assertTotals(string $html, \selling\Invoice $eInvoiceCredit, \selling\Invoice $eInvoiceDeposit): void {

		$this->assertEquals(
			[-$eInvoiceDeposit['priceExcludingVat'], -$eInvoiceDeposit['vat'], -$eInvoiceDeposit['priceIncludingVat']],
			[$eInvoiceCredit['priceExcludingVat'], $eInvoiceCredit['vat'], $eInvoiceCredit['priceIncludingVat']],
			'témoin : l\'avoir, miroir de son acompte'
		);

		$pdf = $this->readPdf($html);

		$this->assertEquals([$eInvoiceCredit['priceExcludingVat'], $eInvoiceCredit['priceIncludingVat']], [$pdf['amountExcludingVat'], $pdf['amountIncludingVat']], 'le total hors taxes et le TTC de l\'avoir');

		foreach($eInvoiceCredit['vatByRate'] as $vatByRate) {
			$this->assertEquals(['amount' => $vatByRate['amountExcludingVat'], 'vat' => $vatByRate['vat']], $pdf['byRate'][(string)(float)$vatByRate['vatRate']], 'le hors taxes et la TVA à '.$vatByRate['vatRate'].' %');
		}

		// Un avoir s'écrit en positif au XML, son type disant le sens
		[$cii, $ubl] = $this->readXml($eInvoiceCredit);

		$this->assertEquals($this->getOpposite($cii), $pdf, 'le PDF et le CII');
		$this->assertEquals($this->getOpposite($ubl), $pdf, 'le PDF et l\'UBL');

	}

	private function getOpposite(array $values): array {
		return array_map(fn(array|float $value) => is_array($value) ? $this->getOpposite($value) : -1 * $value, $values);
	}

	private function readDetails(string $html): array {

		preg_match_all('#<div class="pdf-document-product-details">(.*?)</div>#s', $html, $matches);

		return $matches[1];

	}

	private function getLine(string $paidAt, string $methodName): string {
		return s("Acompte annulé, reçu le {date} ({method})", ['date' => \util\DateUi::numeric($paidAt), 'method' => encode($methodName)]);
	}

	// Les factures d'acompte de la souscription, avec la date et le moyen de leur règlement
	private function getDeposits(Pass $ePass): \Collection {

		$selection = \selling\Invoice::getSelection();
		$selection['depositPayment'] = ['paidAt', 'methodName'];

		return \selling\Invoice::model()
			->select($selection)
			->whereDepositSale($ePass['sale'])
			->whereCreditNoteOf(NULL)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	private function getCreditNote(\selling\Invoice $eInvoiceDeposit): \selling\Invoice {

		return \selling\Invoice::model()
			->select(\selling\Invoice::getSelection())
			->whereCreditNoteOf($eInvoiceDeposit)
			->get();

	}

	// « Annuler un règlement » sur l'acompte, comme la fiche le propose (`PassLib::fillDepositsToCancel()`)
	private function cancelPayment(Pass $ePass, \selling\Invoice $eInvoiceDeposit): void {

		$ePass = PassLib::getById($ePass['id']);

		PaymentLib::fill($ePass);
		PassLib::fillDepositsToCancel($ePass);

		$eInvoiceCancel = $ePass['cInvoiceDepositCancel']->find(fn(\selling\Invoice $e) => $e->is($eInvoiceDeposit))->first();

		if($this->assertDecorPresent($eInvoiceCancel !== NULL, 'l\'acompte, proposé à l\'annulation') === FALSE) {
			return;
		}

		$this->assertTrue(PassLib::cancelPayment($ePass, $eInvoiceCancel['depositPayment'], NULL), 'le règlement annulé');

	}

	// Un règlement noté au panneau de la vente, son acompte généré
	private function addPayment(\selling\Sale $eSale, \payment\Method $eMethod, float $amount, string $paidAt): void {
		self::runDepositsWithoutPdf($this->eStructure, fn() => \payment\PaymentTransactionLib::addCollection($eSale, new \Collection([$this->getPaymentOf($eMethod, $amount, $paidAt)])));
	}

	private function getPaymentOf(\payment\Method $eMethod, float $amount, string $paidAt): \payment\Payment {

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
	private function createInvoiceOrdinary(): void {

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

	}

	private function getDay(int $days): string {
		return date('Y-m-d', strtotime(\Clock::date().' '.$days.' days'));
	}

}
?>
