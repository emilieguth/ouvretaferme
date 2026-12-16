<?php
namespace pass;

/**
 * Les produits d'un abonnement sur sa facture d'acompte et sa facture finale (`PassLib::getInvoiceContent()`, rendu par
 * `InvoiceUi` dans `\selling\PdfUi`) : pour chaque produit, la quantité sur toutes les livraisons, le prix unitaire et
 * le montant hors taxes, et le taux (CGI, annexe II, art. 242 nonies A, I, 8°), puis les dates de livraison
 * déterminées (10°) et le hors taxes de chaque taux (11°).
 *
 * Les valeurs attendues sont posées à la main depuis le décor, pas lues dans le code : l'offre du décor vaut 30 € TTC
 * pour six livraisons d'une courgette à 2,70 € (5,5 %) et de deux salades à 4,00 € (20 %), soit 10,70 € de contenu
 * par livraison. Part de la courgette, au centime inférieur : 30 × 2,70 / 10,70 = 7,5700… soit 7,57 € ; les salades
 * prennent le reste, 22,43 €. Hors taxes, 7,57 / 1,055 = 7,1753… soit 7,18 €, et 22,43 / 1,2 = 18,6916… soit 18,69 €.
 *
 * Le PDF et le XML Factur-X d'une même pièce disent les mêmes totaux, au centime. La finale y désigne les mêmes
 * produits, que son XML détaille livraison par livraison (`InvoiceLinesTest`) ; la facture d'acompte garde une ligne par
 * taux.
 *
 * Le jour du test est le dernier jour facturé de la structure, ou aujourd'hui, et jamais un mardi, jour des livraisons
 * de l'offre du décor.
 *
 * Lancement : dev/test package=pass file=InvoiceContent
 */
class InvoiceContentTest extends InvoiceContentFixtureTest {

	public function testTwoRates(): void {

		$this->setToday();

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));
		$content = PassLib::getInvoiceContent(\selling\SaleLib::getById($ePass['sale']['id']));

		$this->assertEquals(6, $content['deliveries'], 'six livraisons');
		$this->assertEquals(6, count($content['dates']), 'les six dates de l\'offre à rythme');
		$this->assertEquals([], $content['datesDone'], 'aucune livraison faite');

		$lines = $this->getLinesByName($content);

		$this->assertEquals([6.0, 1.1967, 7.18, 5.5], $this->getLineValues($lines['Courgette du décor']), 'courgette : 1 × 6, 7,18 € HT, 7,18 / 6 = 1,19666…');
		$this->assertEquals([12.0, 1.5575, 18.69, 20.0], $this->getLineValues($lines['Salade du décor']), 'salades : 2 × 6, 18,69 € HT, 18,69 / 12 = 1,5575');
		$this->assertEquals(25.87, $content['amount'], 'la commande, 7,18 + 18,69');

	}

	/**
	 * Une offre à dates fixe toutes ses livraisons au contrat, et la finale facture le contrat entier, que l'avoir de
	 * l'annulation corrige : elle liste les six dates, celle de la livraison annulée suivie de « annulée », et en compte
	 * six (décidé le 2026-12-10).
	 */
	public function testCanceledDeliveryStaysMarked(): void {

		$this->setToday();

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 3)->first();
		$this->assertTrue(DeliveryLib::cancel($eDelivery), 'la troisième livraison annulée');

		$content = PassLib::getInvoiceContent(\selling\SaleLib::getById($ePass['sale']['id']));

		$this->assertEquals(6, count($content['dates']), 'les six dates du contrat');
		$this->assertEquals([$eDelivery['date']], $content['datesCanceled'], 'la date de la livraison annulée, seule marquée');

		$html = InvoiceUi::getContentOffer($content, \selling\Invoice::FINAL, 6);

		$this->assertTrue(str_contains($html, '6 livraisons, les '), 'le décompte suit les six dates');
		$this->assertEquals(1, substr_count($html, ' annulée'), 'une seule date marquée');
		$this->assertTrue(str_contains($html, \util\DateUi::numeric($eDelivery['date']).' annulée'), 'la date annulée suivie de « annulée »');

	}

	/**
	 * Deux produits au même taux : le premier reçoit sa part du hors taxes du taux, le dernier le reste. Une courgette à
	 * 2,70 €, un radis à 3,00 € et une salade à 4,00 € (20 %), le radis avant la salade : 9,70 € de contenu. Parts au centime
	 * inférieur : courgette 30 × 2,70 / 9,70 = 8,3505… soit 8,35 €, radis 30 × 3 / 9,70 = 9,2783… soit 9,27 €, salade
	 * le reste, 12,38 €. Le taux de 20 % porte 21,65 € TTC, soit 21,65 / 1,2 = 18,0416… soit 18,04 € HT ; le radis en
	 * reçoit 9,27 × 18,04 / 21,65 = 7,7243… soit 7,72 €, la salade le reste, 10,32 €.
	 */
	public function testRestOnLastProduct(): void {

		$this->setToday();

		$eProductRadish = $this->createProduct('Radis du décor', ['privatePrice' => 3.0, 'vat' => $this->getVat(20.0)]);

		$eOffer = $this->createOffer([], [
			$this->getProduct()['id'] => 1,
			$this->getProductContent()['id'] => 1,
			$eProductRadish['id'] => 1,
		]);

		$ePass = $this->subscribe($eOffer, $this->getPaid(\Clock::date()));
		$content = PassLib::getInvoiceContent(\selling\SaleLib::getById($ePass['sale']['id']));

		$lines = $this->getLinesByName($content);

		$names = array_column($content['lines'], 'name');
		$this->assertTrue(array_search('Radis du décor', $names) < array_search('Salade du décor', $names), 'le radis avant la salade');
		$this->assertEquals(7.72, $lines['Radis du décor']['amount'], 'le radis, au prorata');
		$this->assertEquals(10.32, $lines['Salade du décor']['amount'], 'la salade, dernière du taux, prend le reste');
		$this->assertEquals(18.04, round($lines['Salade du décor']['amount'] + $lines['Radis du décor']['amount'], 2), 'les deux font le hors taxes du taux');

		$this->assertEquals(1.2867, $lines['Radis du décor']['unitPrice'], 'prix unitaire à 4 décimales, 7,72 / 6 = 1,28666…');

	}

	/**
	 * Le reste au dernier produit du taux tient le centime : pris au prorata un à un, les deux montants s'arrondissent
	 * dans le même sens et dépassent le hors taxes du taux. Une salade à 4,00 € et un radis à 3,00 €, tous deux à 20 %,
	 * sous deux prix d'offre dont chacun fait l'écart dans un des deux ordres du contenu :
	 * - 10,14 € TTC, soit 10,14 / 1,2 = 8,45 € HT ; salade d'abord, 5,79 € et 4,35 €, au prorata 4,82 € et 3,62 €,
	 *   8,44 € ;
	 * - 10,02 € TTC, soit 10,02 / 1,2 = 8,35 € HT ; radis d'abord, 4,29 € et 5,73 €, au prorata 3,58 € et 4,78 €,
	 *   8,36 €.
	 */
	public function testRestKeepsTheCent(): void {

		$this->setToday();

		$eProductRadish = $this->createProduct('Radis du décor', ['privatePrice' => 3.0, 'vat' => $this->getVat(20.0)]);

		foreach([[10.14, 8.45], [10.02, 8.35]] as [$price, $amountExcludingVat]) {

			$eOffer = $this->createOffer(['price' => $price], [
				$this->getProductContent()['id'] => 1,
				$eProductRadish['id'] => 1,
			]);

			$ePass = $this->subscribe($eOffer, $this->getPaid(\Clock::date()));
			$content = PassLib::getInvoiceContent(\selling\SaleLib::getById($ePass['sale']['id']));

			$this->assertEquals($amountExcludingVat, round(array_sum(array_column($content['lines'], 'amount')), 2), 'offre à '.$price.' € : les produits font le hors taxes du taux');

		}

	}

	/**
	 * Un produit du contenu qui a perdu son prix particulier depuis la création de l'offre y reste, figé à 0 € à la
	 * souscription (`PassLib::buildProducts()`), et ne reçoit aucune part du prix. Placé après deux produits du même taux, il prend le reste du hors taxes de ce taux, qui ne descend jamais
	 * sous zéro. Une offre à 5,17 € : radis 3,00 €, salade 4,00 €, le produit sans prix, tous trois à 20 %, et une
	 * courgette à 2,70 € (5,5 %). Arrondies au plus près, les parts hors taxes des deux premiers dépassaient de 0,01 €
	 * le hors taxes du taux, et le produit sans prix s'imprimait à -0,01 €.
	 */
	public function testProductWithoutPriceIsNeverNegative(): void {

		$this->setToday();

		// Créés dans l'ordre du contenu, que l'abonnement garde (`PassLib::getProducts()`, par identifiant)
		$eProductRadish = $this->createProduct('Radis du décor', ['privatePrice' => 3.0, 'vat' => $this->getVat(20.0)]);
		$eProductSalad = $this->createProduct('Laitue du décor', ['privatePrice' => 4.0, 'vat' => $this->getVat(20.0)]);
		$eProductFree = $this->createProduct('Sachet du décor', ['privatePrice' => 1.0, 'vat' => $this->getVat(20.0)]);
		$eProductZucchini = $this->createProduct('Courgette ronde du décor', ['privatePrice' => 2.7, 'vat' => $this->getVat(5.5)]);

		$eOffer = $this->createOffer(['price' => 5.17], [
			$eProductRadish['id'] => 1,
			$eProductSalad['id'] => 1,
			$eProductFree['id'] => 1,
			$eProductZucchini['id'] => 1,
		]);

		// Sans build() : le prix retiré n'est qu'une prémisse du cas, que la transaction de la méthode défait
		\product\Product::model()->update($eProductFree, ['privatePrice' => NULL]);

		foreach($eOffer['cOfferProduct'] as $eOfferProduct) {
			if($eOfferProduct['product']->is($eProductFree)) {
				$eOfferProduct['product']['privatePrice'] = NULL;
			}
		}

		$ePass = $this->subscribe($eOffer, $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$content = PassLib::getInvoiceContent($eSale);

		foreach($content['lines'] as $line) {
			$this->assertTrue($line['amount'] >= 0.0 and $line['unitPrice'] >= 0.0, $line['name'].' : montant et prix unitaire positifs ou nuls');
		}

		foreach($eSale['vatByRate'] as $vatByRate) {

			$lines = array_filter($content['lines'], fn(array $line) => $line['vatRate'] === (float)$vatByRate['vatRate']);

			$this->assertEquals($vatByRate['amountExcludingVat'], round(array_sum(array_column($lines, 'amount')), 2), 'taux '.$vatByRate['vatRate'].' % : les produits font le hors taxes du taux');

		}

	}

	// Un carnet ne date une livraison que quand elle est faite
	public function testCount(): void {

		$this->setToday();

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$content = PassLib::getInvoiceContent($eSale);

		$this->assertEquals([[], []], [$content['dates'], $content['datesDone']], 'aucune date avant la première livraison');

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first();
		$this->assertTrue(DeliveryLib::done($eDelivery), 'une livraison faite');

		$content = PassLib::getInvoiceContent($eSale);

		$this->assertEquals([\Clock::date()], $content['datesDone'], 'la livraison faite, à sa date');
		$this->assertEquals(Offer::COUNT, $content['eOffer']['type'], 'un carnet');

	}

	/**
	 * Une structure non assujettie : ni taux, ni TVA, le prix de l'offre est le montant. 30 × 2,70 / 10,70 donne 7,57 €
	 * à la courgette, 22,43 € aux salades.
	 */
	public function testWithoutVat(): void {

		$hasVat = $this->eStructure->conf()['hasVat'];

		$this->setHasVat(FALSE);

		try {

			$this->setToday();

			$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));
			$content = PassLib::getInvoiceContent(\selling\SaleLib::getById($ePass['sale']['id']));

			$lines = $this->getLinesByName($content);

			$this->assertEquals([6.0, 1.2617, 7.57, 0.0], $this->getLineValues($lines['Courgette du décor']), 'courgette, sans taux, 7,57 / 6 = 1,26166…');
			$this->assertEquals([12.0, 1.8692, 22.43, 0.0], $this->getLineValues($lines['Salade du décor']), 'salades, 22,43 / 12 = 1,86916…');
			$this->assertEquals(30.0, $content['amount'], 'le prix de l\'offre');

		}
		finally {
			$this->eStructure->conf()['hasVat'] = $hasVat;
		}

	}

	/**
	 * La facture d'acompte de la première de trois échéances, puis la finale : le PDF et le XML Factur-X, CII comme
	 * UBL, disent le même hors taxes, la même TVA de chaque taux, le même TTC et le même net à payer, au centime.
	 */
	public function testPdfAndXmlAgree(): void {

		$this->setToday();

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$eInvoiceDeposit = \selling\Invoice::model()
			->select('id')
			->whereDepositSale($eSale)
			->get();

		if($this->assertDecorPresent($eInvoiceDeposit->notEmpty(), 'la facture d\'acompte de la première échéance') === FALSE) {
			return;
		}

		\payment\PaymentTransactionLib::addCollection($eSale, new \Collection([$this->getPaymentOf(\Clock::date(), 20.0)]));

		$eSale = \selling\SaleLib::getById($eSale['id']);

		if($this->assertDecorPresent($eSale['invoice']->notEmpty(), 'la finale du règlement qui solde') === FALSE) {
			return;
		}

		foreach([
			'acompte' => $eInvoiceDeposit,
			'finale' => $eSale['invoice'],
		] as $case => $eInvoice) {

			$html = $this->render($eInvoice);
			$pdf = $this->readPdf($html);
			[$cii, $ubl] = $this->readXml($eInvoice);

			// Le taux d'une ligne s'écrit comme celui de la boite des taux, à la virgule
			preg_match_all('/<td class="pdf-document-vat">(.*?)<\/td>/', $html, $matches);
			$rates = array_values(array_unique(array_map(strip_tags(...), $matches[1])));
			sort($rates);

			$this->assertEquals(['20 %', '5,5 %'], $rates, $case.' : taux des lignes en « 5,5 % » et « 20 % »');

			if($case === 'acompte') {
				$this->assertEquals(1, substr_count($html, 'Reçu '), 'acompte : le règlement imprimé une fois, quel que soit le nombre de taux');
			}

			$this->assertEquals(2, count($pdf['byRate']), $case.' : deux taux au bas de la pièce');
			$this->assertEquals($cii, $pdf, $case.' : le PDF et le CII');
			$this->assertEquals($ubl, $pdf, $case.' : le PDF et l\'UBL');

		}

		$this->assertLinesAgree($eSale['invoice']);

	}

	// Les lignes du CII et de l'UBL de la finale, réunies par produit, sont celles que le PDF imprime
	private function assertLinesAgree(\selling\Invoice $eInvoice): void {

		[$eStructure, $eInvoiceElectronic] = $this->getElectronic($eInvoice);

		$content = $this->fill($eInvoice)['passContent'];

		foreach([
			'CII' => $this->readCiiLines($this->buildCii($eStructure, $eInvoiceElectronic)),
			'UBL' => $this->readUblLines($this->buildUbl($eStructure, $eInvoiceElectronic)),
		] as $format => ['lines' => $lines]) {

			$this->assertEquals(12, count($lines), $format.' : deux produits, six livraisons');

			foreach($this->getLinesByName($content) as $name => $line) {

				$linesProduct = array_filter($lines, fn(array $lineProduct) => $lineProduct['name'] === $name);
				$amounts = array_column($linesProduct, 'amount');

				$this->assertEquals($this->getLineValues($line), [
					round(array_sum(array_column($linesProduct, 'quantity')), 2),
					...array_unique(array_column($linesProduct, 'unitPrice')),
					round(array_sum($amounts), 2),
					...array_unique(array_column($linesProduct, 'vatRate')),
				], $format.', '.$name.' : quantité, prix, montant et taux du PDF');

				$this->assertEquals(0.01, round(max($amounts) - min($amounts), 2), $format.', '.$name.' : témoin, le montant ne se partage pas en six parts égales');

			}

			foreach($content['vatByRate'] as $vatByRate) {
				$this->assertEquals(
					(float)$vatByRate['amountExcludingVat'],
					round(array_sum(array_column(array_filter($lines, fn(array $line) => $line['vatRate'] === (float)$vatByRate['vatRate']), 'amount')), 2),
					$format.' : les lignes à '.$vatByRate['vatRate'].' % font la base du taux (BT-116)'
				);
			}

		}

	}

	// Une facture d'acompte hors abonnement garde son tableau d'avant G16, mot pour mot
	public function testOrdinaryDepositUnchanged(): void {

		$this->setToday();

		$eSale = $this->createSale();
		$this->createItem($eSale, unitPrice: 12.0);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$ePayment = $this->getPaymentOf(\Clock::date(), 5.0);
		\payment\PaymentTransactionLib::addCollection($eSale, new \Collection([$ePayment]));

		$ePayment = \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereSale($eSale)
			->get();

		$eInvoice = \selling\InvoiceLib::getNew($this->eStructure, \selling\Invoice::DEPOSIT)->merge([
			'customer' => $eSale['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'depositSale' => $eSale,
			'depositPayment' => $ePayment,
		]);

		\selling\InvoiceLib::create($eInvoice);

		$eInvoice = $this->fill($eInvoice);

		$this->assertFalse($eInvoice->offsetExists('passContent'), 'aucun contenu d\'abonnement');

		$html = new \selling\PdfUi()->getInvoice($eInvoice, \structure\StructureLib::getById($this->eStructure['id']));

		$table = substr($html, strpos($html, '<table class="table-unstyled pdf-document-items">'));
		$table = substr($table, 0, strpos($table, '<tr class="pdf-document-item-total">'));

		$expected = '<table class="table-unstyled pdf-document-items"><thead><tr><td class="pdf-document-item-header" colspan="6">Désignation</td></tr></thead><tbody><tr><td colspan="6"><div>Reçu '.encode($ePayment['methodName']).' de '.\util\TextUi::money(5.0).' le '.\util\DateUi::numeric(\Clock::date()).'</div></td></tr>';

		$this->assertEquals($expected, $table, 'le tableau d\'une facture d\'acompte hors abonnement');
		$this->assertTrue(str_contains($html, '<div class="pdf-document-vat-rates"><div>Taux TVA</div><div>Total TTC</div><div>TVA</div>'), 'la boite des taux d\'avant, en TTC');

	}

	private function getPaymentOf(string $paidAt, float $amount): \payment\Payment {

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

}
?>
